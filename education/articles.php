<?php
require_once __DIR__ . '/_shared.php';
education_ensure_schema();

$categorySlug = trim($_GET['category'] ?? '');
$query = trim($_GET['q'] ?? '');
$sort = $_GET['sort'] ?? 'latest';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 9;
$offset = ($page - 1) * $perPage;

$where = ["ha.status = 'published'"];
$params = [];
$types = '';
if ($categorySlug !== '') { $where[] = 'hc.slug = ?'; $params[] = $categorySlug; $types .= 's'; }
if ($query !== '') {
    $where[] = '(ha.title LIKE ? OR ha.content LIKE ? OR ha.tags LIKE ? OR ha.excerpt LIKE ?)';
    $like = '%' . $query . '%';
    array_push($params, $like, $like, $like, $like);
    $types .= 'ssss';
}
$orderBy = match ($sort) { 'popular' => 'ha.views DESC, COALESCE(ha.published_at, ha.created_at) DESC', 'title' => 'ha.title ASC', default => 'COALESCE(ha.published_at, ha.created_at) DESC' };
$whereSql = implode(' AND ', $where);

$countSql = "SELECT COUNT(*) AS total FROM health_articles ha JOIN health_categories hc ON hc.id = ha.category_id WHERE $whereSql";
$countStmt = $conn->prepare($countSql);
if ($params) { $countStmt->bind_param($types, ...$params); }
$countStmt->execute();
$total = (int)($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
$totalPages = max(1, (int)ceil($total / $perPage));

$sql = "SELECT ha.*, hc.name AS category_name, hc.slug AS category_slug, u.name AS author_name FROM health_articles ha JOIN health_categories hc ON hc.id = ha.category_id LEFT JOIN users u ON u.id = ha.author_id WHERE $whereSql ORDER BY $orderBy LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$paramsWithPaging = $params;
$paramsWithPaging[] = $perPage;
$paramsWithPaging[] = $offset;
$stmt->bind_param($types . 'ii', ...$paramsWithPaging);
$stmt->execute();
$articles = $stmt->get_result();
$categories = $conn->query("SELECT hc.*, COUNT(ha.id) AS article_count FROM health_categories hc LEFT JOIN health_articles ha ON ha.category_id = hc.id AND ha.status = 'published' GROUP BY hc.id ORDER BY hc.order_position ASC, hc.name ASC");

education_render_start('Articles', 'articles', 'Browse doctor-authored health education articles.');
?>
<section class="mb-4"><div class="edu-card"><div class="edu-card-body"><div class="row g-4 align-items-center"><div class="col-lg-7"><span class="edu-chip mb-3"><i class="bi bi-journal-richtext"></i>Knowledge library</span><h1 class="edu-section-title mb-3" style="font-size:clamp(2rem, 4vw, 3rem);">Health articles for prevention, recovery and long-term care.</h1><p class="edu-muted mb-0">Search by condition, category or topic and open full article details with related guidance.</p></div><div class="col-lg-5"><form method="get" class="row g-2"><div class="col-md-6"><input type="text" class="form-control form-control-lg rounded-pill" name="q" value="<?= education_escape($query) ?>" placeholder="Search articles"></div><div class="col-md-3"><select class="form-select form-select-lg rounded-pill" name="sort"><option value="latest" <?= $sort === 'latest' ? 'selected' : '' ?>>Latest</option><option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>>Popular</option><option value="title" <?= $sort === 'title' ? 'selected' : '' ?>>Title</option></select></div><div class="col-md-3 d-grid"><button class="btn btn-primary btn-lg rounded-pill edu-primary-btn"><i class="bi bi-filter-circle me-2"></i>Apply</button></div></form></div></div></div></div></section>

<section><div class="row g-4"><div class="col-lg-3"><div class="edu-card"><div class="edu-card-body"><h2 class="h5 mb-3"><i class="bi bi-grid me-2"></i>Categories</h2><div class="list-group list-group-flush"><a href="articles.php" class="list-group-item list-group-item-action border-0 rounded-3 mb-2 <?= $categorySlug === '' ? 'active' : '' ?>">All categories</a><?php while ($category = $categories->fetch_assoc()): ?><a href="articles.php?category=<?= education_escape($category['slug']) ?>" class="list-group-item list-group-item-action border-0 rounded-3 mb-2 <?= $categorySlug === $category['slug'] ? 'active' : '' ?> d-flex justify-content-between align-items-center"><span><?= education_escape($category['name']) ?></span><span class="badge text-bg-light"><?= (int)$category['article_count'] ?></span></a><?php endwhile; ?></div></div></div></div>
<div class="col-lg-9"><div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><div class="edu-muted">Showing <?= number_format($total) ?> article<?= $total === 1 ? '' : 's' ?></div><?php if ($query !== '' || $categorySlug !== ''): ?><a href="articles.php" class="btn btn-outline-secondary rounded-pill"><i class="bi bi-x-circle me-2"></i>Clear filters</a><?php endif; ?></div><div class="row g-4"><?php if ($articles->num_rows === 0): ?><div class="col-12"><div class="edu-card"><div class="edu-card-body text-center py-5"><i class="bi bi-search fs-1 text-secondary"></i><h2 class="h4 mt-3">No articles found</h2><p class="edu-muted mb-0">Try a different keyword or category.</p></div></div></div><?php endif; ?><?php while ($article = $articles->fetch_assoc()): ?><div class="col-md-6 col-xl-4"><article class="edu-article-card"><?php $image = education_article_image($article['featured_image']); ?><div class="edu-cover <?= $image ? 'p-0' : '' ?>"><?php if ($image): ?><img src="<?= education_escape($image) ?>" alt="<?= education_escape($article['title']) ?>"><?php else: ?><div><span class="edu-chip bg-white text-dark"><i class="bi bi-bookmark-heart"></i><?= education_escape($article['category_name']) ?></span><h3 class="h4 fw-bold mt-3 mb-0"><?= education_escape($article['title']) ?></h3></div><?php endif; ?></div><div class="p-4"><div class="edu-meta mb-3"><span><i class="bi bi-bookmark-heart me-1"></i><?= education_escape($article['category_name']) ?></span><span><i class="bi bi-eye me-1"></i><?= number_format((int)$article['views']) ?></span></div><h3 class="h4 mb-3"><?= education_escape($article['title']) ?></h3><p class="edu-muted mb-3"><?= education_escape($article['excerpt'] ?: education_excerpt($article['content'])) ?></p><div class="edu-tags mb-3"><?php foreach (array_filter(array_map('trim', explode(',', (string)$article['tags']))) as $tag): ?><span class="edu-tag">#<?= education_escape($tag) ?></span><?php endforeach; ?></div><div class="d-flex justify-content-between align-items-center gap-2 flex-wrap"><small class="edu-muted">By <?= education_escape($article['author_name'] ?: 'CHEP Team') ?></small><a href="article_view.php?slug=<?= education_escape($article['slug']) ?>" class="btn btn-dark rounded-pill"><i class="bi bi-arrow-right-circle me-2"></i>Read more</a></div></div></article></div><?php endwhile; ?></div><?php if ($totalPages > 1): ?><nav class="mt-4"><ul class="pagination justify-content-center"><?php for ($i = 1; $i <= $totalPages; $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= http_build_query(array_filter(['q' => $query, 'category' => $categorySlug, 'sort' => $sort, 'page' => $i])) ?>"><?= $i ?></a></li><?php endfor; ?></ul></nav><?php endif; ?></div></div></section>
<?php education_render_end(); ?>
