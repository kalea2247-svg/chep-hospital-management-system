<?php
require_once __DIR__ . '/_shared.php';
education_ensure_schema();

$categorySlug = trim($_GET['category'] ?? '');
$query = trim($_GET['search'] ?? '');
$watchId = (int)($_GET['watch'] ?? 0);
$sort = $_GET['sort'] ?? 'latest';

$where = ["hv.status = 'active'"];
$params = [];
$types = '';
if ($categorySlug !== '') { $where[] = 'hc.slug = ?'; $params[] = $categorySlug; $types .= 's'; }
if ($query !== '') {
    $where[] = '(hv.title LIKE ? OR hv.description LIKE ?)';
    $like = '%' . $query . '%';
    array_push($params, $like, $like);
    $types .= 'ss';
}
$whereSql = implode(' AND ', $where);
$orderBy = match ($sort) { 'popular' => 'hv.views DESC, hv.created_at DESC', 'title' => 'hv.title ASC', default => 'hv.created_at DESC' };
$sql = "SELECT hv.*, hc.name AS category_name, hc.slug AS category_slug FROM health_videos hv JOIN health_categories hc ON hc.id = hv.category_id WHERE $whereSql ORDER BY $orderBy";
$stmt = $conn->prepare($sql);
if ($params) { $stmt->bind_param($types, ...$params); }
$stmt->execute();
$videos = $stmt->get_result();
$categories = $conn->query("SELECT hc.*, COUNT(hv.id) AS video_count FROM health_categories hc LEFT JOIN health_videos hv ON hv.category_id = hc.id AND hv.status = 'active' GROUP BY hc.id ORDER BY hc.order_position ASC, hc.name ASC");
$watchVideo = null;
if ($watchId > 0) {
    $watchStmt = $conn->prepare("SELECT hv.*, hc.name AS category_name FROM health_videos hv JOIN health_categories hc ON hc.id = hv.category_id WHERE hv.id = ? AND hv.status = 'active' LIMIT 1");
    $watchStmt->bind_param('i', $watchId);
    $watchStmt->execute();
    $watchVideo = $watchStmt->get_result()->fetch_assoc();
    if ($watchVideo) {
        $conn->query('UPDATE health_videos SET views = views + 1 WHERE id = ' . (int)$watchId);
        $watchVideo['views'] = (int)$watchVideo['views'] + 1;
    }
}

education_render_start('Video Library', 'videos', 'Health education videos, explainers and preventive care walkthroughs.');
?>
<section class="mb-4"><div class="edu-card"><div class="edu-card-body"><div class="row g-4 align-items-center"><div class="col-lg-7"><span class="edu-chip mb-3"><i class="bi bi-play-btn"></i>Video learning</span><h1 class="edu-section-title mb-3" style="font-size:clamp(2rem, 4vw, 3rem);">Watch educational videos for clearer, faster patient understanding.</h1><p class="edu-muted mb-0">Open a video directly on this page and keep browsing the rest of the library by category.</p></div><div class="col-lg-5"><form method="get" class="row g-2"><div class="col-md-5"><input type="text" class="form-control form-control-lg rounded-pill" name="search" value="<?= education_escape($query) ?>" placeholder="Search videos"></div><div class="col-md-4"><select class="form-select form-select-lg rounded-pill" name="sort"><option value="latest" <?= $sort === 'latest' ? 'selected' : '' ?>>Latest</option><option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>>Popular</option><option value="title" <?= $sort === 'title' ? 'selected' : '' ?>>Title</option></select></div><div class="col-md-3 d-grid"><button class="btn btn-primary btn-lg rounded-pill" style="background:#2fb4ff;border:none;"><i class="bi bi-sliders me-2"></i>Apply</button></div></form></div></div></div></div></section>
<?php if ($watchVideo): ?><section class="mb-4"><div class="edu-card overflow-hidden"><div class="row g-0"><div class="col-lg-7"><div class="ratio ratio-16x9"><iframe src="https://www.youtube.com/embed/<?= education_escape($watchVideo['youtube_id']) ?>" title="<?= education_escape($watchVideo['title']) ?>" allowfullscreen></iframe></div></div><div class="col-lg-5"><div class="p-4 h-100 d-flex flex-column justify-content-center"><div class="edu-meta mb-3"><span><i class="bi bi-camera-reels me-1"></i><?= education_escape($watchVideo['category_name']) ?></span><span><i class="bi bi-eye me-1"></i><?= number_format((int)$watchVideo['views']) ?></span></div><h2 class="edu-section-title mb-3"><?= education_escape($watchVideo['title']) ?></h2><p class="edu-muted mb-3"><?= education_escape($watchVideo['description'] ?: 'Educational video resource from CHEP.') ?></p><div class="d-flex flex-wrap gap-2"><span class="edu-chip"><i class="bi bi-clock"></i><?= education_escape($watchVideo['duration'] ?: 'On demand') ?></span><a href="videos.php" class="btn btn-outline-secondary rounded-pill">Close player</a></div></div></div></div></div></section><?php endif; ?>
<section><div class="row g-4"><div class="col-lg-3"><div class="edu-card"><div class="edu-card-body"><h2 class="h5 mb-3"><i class="bi bi-grid me-2"></i>Categories</h2><div class="list-group list-group-flush"><a href="videos.php" class="list-group-item list-group-item-action border-0 rounded-3 mb-2 <?= $categorySlug === '' ? 'active' : '' ?>">All categories</a><?php while ($category = $categories->fetch_assoc()): ?><a href="videos.php?category=<?= education_escape($category['slug']) ?>" class="list-group-item list-group-item-action border-0 rounded-3 mb-2 <?= $categorySlug === $category['slug'] ? 'active' : '' ?> d-flex justify-content-between align-items-center"><span><?= education_escape($category['name']) ?></span><span class="badge text-bg-light"><?= (int)$category['video_count'] ?></span></a><?php endwhile; ?></div></div></div></div><div class="col-lg-9"><div class="row g-4"><?php if ($videos->num_rows === 0): ?><div class="col-12"><div class="edu-card"><div class="edu-card-body text-center py-5"><i class="bi bi-camera-video-off fs-1 text-secondary"></i><h2 class="h4 mt-3">No videos found</h2><p class="edu-muted mb-0">Try another category or search term.</p></div></div></div><?php endif; ?><?php while ($video = $videos->fetch_assoc()): ?><div class="col-md-6 col-xl-4"><div class="edu-video-card"><div class="position-relative"><img src="<?= education_escape($video['thumbnail_url'] ?: 'https://img.youtube.com/vi/' . $video['youtube_id'] . '/hqdefault.jpg') ?>" alt="<?= education_escape($video['title']) ?>" class="w-100" style="height: 210px; object-fit: cover;"><span class="position-absolute top-0 start-0 m-3 edu-chip bg-dark text-white"><i class="bi bi-play-circle"></i><?= education_escape($video['duration'] ?: 'Video') ?></span></div><div class="p-4"><div class="edu-meta mb-2"><span><i class="bi bi-bookmark-heart me-1"></i><?= education_escape($video['category_name']) ?></span><span><i class="bi bi-eye me-1"></i><?= number_format((int)$video['views']) ?></span></div><h3 class="h4 mb-3"><?= education_escape($video['title']) ?></h3><p class="edu-muted mb-3"><?= education_escape(education_excerpt($video['description'] ?: 'Video resource from CHEP.', 105)) ?></p><a href="videos.php?watch=<?= (int)$video['id'] ?>" class="btn btn-primary rounded-pill" style="background:#2fb4ff;border:none;"><i class="bi bi-play-btn me-2"></i>Watch now</a></div></div></div><?php endwhile; ?></div></div></div></section>
<?php education_render_end(); ?>
