<?php
require_once __DIR__ . '/_shared.php';
require_role(['admin', 'doctor']);
education_ensure_schema();

$message = null;
$messageType = 'success';
$uploadDir = education_upload_dir();
if (!is_dir($uploadDir)) { mkdir($uploadDir, 0755, true); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_article') {
        $title = trim($_POST['title'] ?? '');
        $slug = education_slugify($_POST['slug'] ?? $title);
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $excerpt = trim($_POST['excerpt'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $tags = trim($_POST['tags'] ?? '');
        $status = in_array($_POST['status'] ?? 'draft', ['draft', 'published', 'archived'], true) ? $_POST['status'] : 'draft';
        $featuredPath = '';
        if (!empty($_FILES['featured_image']['name']) && is_uploaded_file($_FILES['featured_image']['tmp_name'])) {
            $ext = strtolower(pathinfo($_FILES['featured_image']['name'], PATHINFO_EXTENSION));
            $filename = 'article_' . time() . '_' . mt_rand(1000, 9999) . '.' . ($ext ?: 'jpg');
            $target = $uploadDir . '/' . $filename;
            if (move_uploaded_file($_FILES['featured_image']['tmp_name'], $target)) { $featuredPath = 'uploads/articles/' . $filename; }
        }
        $authorId = education_current_user_id() ?: education_primary_author_id();
        $stmt = $conn->prepare("INSERT INTO health_articles (title, slug, category_id, author_id, content, excerpt, tags, featured_image, status, published_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, CASE WHEN ? = 'published' THEN NOW() ELSE NULL END)");
        $stmt->bind_param('ssiissssss', $title, $slug, $categoryId, $authorId, $content, $excerpt, $tags, $featuredPath, $status, $status);
        $stmt->execute();
        log_activity(education_current_user_id(), 'create_article', 'Created health article: ' . $title);
        $message = 'Article created successfully.';
    }
    if ($action === 'save_video') {
        $title = trim($_POST['title'] ?? '');
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $youtubeId = education_extract_youtube_id($_POST['youtube_input'] ?? '');
        $duration = trim($_POST['duration'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
        $thumbnail = $youtubeId !== '' ? 'https://img.youtube.com/vi/' . $youtubeId . '/hqdefault.jpg' : '';
        $userId = education_current_user_id() ?: education_primary_author_id();
        $stmt = $conn->prepare("INSERT INTO health_videos (title, category_id, youtube_id, thumbnail_url, duration, description, uploaded_by, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('sissssis', $title, $categoryId, $youtubeId, $thumbnail, $duration, $description, $userId, $status);
        $stmt->execute();
        log_activity(education_current_user_id(), 'create_video', 'Created health video: ' . $title);
        $message = 'Video created successfully.';
    }
    if ($action === 'save_tip') {
        $title = trim($_POST['title'] ?? '');
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $content = trim($_POST['content'] ?? '');
        $tipType = in_array($_POST['tip_type'] ?? 'general', ['preventive', 'nutrition', 'exercise', 'mental_health', 'general'], true) ? $_POST['tip_type'] : 'general';
        $priority = max(0, (int)($_POST['priority'] ?? 0));
        $featured = isset($_POST['is_featured']) ? 1 : 0;
        $userId = education_current_user_id() ?: education_primary_author_id();
        $stmt = $conn->prepare("INSERT INTO health_tips (title, content, category_id, tip_type, priority, is_featured, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('ssisiii', $title, $content, $categoryId, $tipType, $priority, $featured, $userId);
        $stmt->execute();
        log_activity(education_current_user_id(), 'create_tip', 'Created health tip: ' . $title);
        $message = 'Tip created successfully.';
    }
    if ($action === 'delete_item') {
        $type = $_POST['type'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($type === 'article') { $stmt = $conn->prepare('DELETE FROM health_articles WHERE id = ?'); }
        elseif ($type === 'video') { $stmt = $conn->prepare('DELETE FROM health_videos WHERE id = ?'); }
        else { $stmt = $conn->prepare('DELETE FROM health_tips WHERE id = ?'); }
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $message = 'Content item removed.';
        $messageType = 'warning';
    }
}

$categories = $conn->query('SELECT id, name FROM health_categories ORDER BY order_position ASC, name ASC')->fetch_all(MYSQLI_ASSOC);
$articles = $conn->query("SELECT ha.*, hc.name AS category_name FROM health_articles ha JOIN health_categories hc ON hc.id = ha.category_id ORDER BY ha.created_at DESC LIMIT 30")->fetch_all(MYSQLI_ASSOC);
$videos = $conn->query("SELECT hv.*, hc.name AS category_name FROM health_videos hv JOIN health_categories hc ON hc.id = hv.category_id ORDER BY hv.created_at DESC LIMIT 30")->fetch_all(MYSQLI_ASSOC);
$tips = $conn->query("SELECT ht.*, hc.name AS category_name FROM health_tips ht JOIN health_categories hc ON hc.id = ht.category_id ORDER BY ht.is_featured DESC, ht.priority DESC, ht.created_at DESC LIMIT 30")->fetch_all(MYSQLI_ASSOC);

education_render_start('Manage Content', 'manage', 'Create and maintain health education articles, videos and tips.');
?>
<section class="mb-4"><div class="edu-card"><div class="edu-card-body"><div class="d-flex justify-content-between align-items-center flex-wrap gap-3"><div><span class="edu-chip mb-2"><i class="bi bi-shield-lock"></i>Staff content studio</span><h1 class="edu-section-title mb-2">Manage articles, videos and health tips.</h1><p class="edu-muted mb-0">Everything in the education center can now be maintained from one PHP + MySQL workspace.</p></div><div class="d-flex gap-2 flex-wrap"><a href="index.php" class="btn btn-outline-secondary rounded-pill"><i class="bi bi-house-door me-2"></i>Public view</a><a href="search.php" class="btn btn-dark rounded-pill"><i class="bi bi-search me-2"></i>Search library</a></div></div></div></div></section>
<?php if ($message): ?><div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert"><?= education_escape($message) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
<section><div class="row g-4 mb-4"><div class="col-lg-4"><div class="edu-card"><div class="edu-card-body"><h2 class="h4 mb-3"><i class="bi bi-journal-plus me-2"></i>Article editor</h2><form method="post" enctype="multipart/form-data" class="row g-3"><input type="hidden" name="action" value="save_article"><div class="col-12"><input type="text" class="form-control" name="title" placeholder="Article title" required></div><div class="col-12"><input type="text" class="form-control" name="slug" placeholder="Custom slug (optional)"></div><div class="col-12"><select name="category_id" class="form-select" required><?php foreach ($categories as $category): ?><option value="<?= (int)$category['id'] ?>"><?= education_escape($category['name']) ?></option><?php endforeach; ?></select></div><div class="col-12"><textarea name="excerpt" class="form-control" rows="2" placeholder="Short excerpt"></textarea></div><div class="col-12"><textarea name="content" class="form-control" rows="8" placeholder="Full article content" required></textarea></div><div class="col-12"><input type="text" class="form-control" name="tags" placeholder="Tags separated by commas"></div><div class="col-md-6"><input type="file" class="form-control" name="featured_image" accept="image/*"></div><div class="col-md-6"><select name="status" class="form-select"><option value="draft">Draft</option><option value="published">Published</option><option value="archived">Archived</option></select></div><div class="col-12 d-grid"><button class="btn btn-dark rounded-pill"><i class="bi bi-save me-2"></i>Save article</button></div></form></div></div></div>
<div class="col-lg-4"><div class="edu-card"><div class="edu-card-body"><h2 class="h4 mb-3"><i class="bi bi-camera-reels me-2"></i>Video editor</h2><form method="post" class="row g-3"><input type="hidden" name="action" value="save_video"><div class="col-12"><input type="text" class="form-control" name="title" placeholder="Video title" required></div><div class="col-12"><select name="category_id" class="form-select" required><?php foreach ($categories as $category): ?><option value="<?= (int)$category['id'] ?>"><?= education_escape($category['name']) ?></option><?php endforeach; ?></select></div><div class="col-12"><input type="text" class="form-control" name="youtube_input" placeholder="YouTube URL or video ID" required></div><div class="col-md-6"><input type="text" class="form-control" name="duration" placeholder="Duration e.g. 08:30"></div><div class="col-md-6"><select name="status" class="form-select"><option value="active">Active</option><option value="inactive">Inactive</option></select></div><div class="col-12"><textarea name="description" class="form-control" rows="6" placeholder="Video description"></textarea></div><div class="col-12 d-grid"><button class="btn btn-primary rounded-pill" style="background:#2fb4ff;border:none;"><i class="bi bi-upload me-2"></i>Save video</button></div></form></div></div></div>
<div class="col-lg-4"><div class="edu-card"><div class="edu-card-body"><h2 class="h4 mb-3"><i class="bi bi-lightbulb me-2"></i>Tip editor</h2><form method="post" class="row g-3"><input type="hidden" name="action" value="save_tip"><div class="col-12"><input type="text" class="form-control" name="title" placeholder="Tip title" required></div><div class="col-12"><select name="category_id" class="form-select" required><?php foreach ($categories as $category): ?><option value="<?= (int)$category['id'] ?>"><?= education_escape($category['name']) ?></option><?php endforeach; ?></select></div><div class="col-md-6"><select name="tip_type" class="form-select"><option value="general">General</option><option value="preventive">Preventive</option><option value="nutrition">Nutrition</option><option value="exercise">Exercise</option><option value="mental_health">Mental health</option></select></div><div class="col-md-3"><input type="number" min="0" max="10" class="form-control" name="priority" value="5"></div><div class="col-md-3 d-flex align-items-center"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_featured" value="1" id="is_featured"><label class="form-check-label" for="is_featured">Featured</label></div></div><div class="col-12"><textarea name="content" class="form-control" rows="6" placeholder="Health tip content" required></textarea></div><div class="col-12 d-grid"><button class="btn btn-outline-dark rounded-pill"><i class="bi bi-check2-circle me-2"></i>Save tip</button></div></form></div></div></div></div>
<div class="edu-card mb-4"><div class="edu-card-body"><h2 class="h4 mb-3"><i class="bi bi-journal-text me-2"></i>Recent articles</h2><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Title</th><th>Category</th><th>Status</th><th>Views</th><th>Actions</th></tr></thead><tbody><?php foreach ($articles as $item): ?><tr><td><strong><?= education_escape($item['title']) ?></strong><div class="small text-secondary"><?= education_escape($item['slug']) ?></div></td><td><?= education_escape($item['category_name']) ?></td><td><span class="badge text-bg-<?= $item['status'] === 'published' ? 'success' : ($item['status'] === 'draft' ? 'warning' : 'secondary') ?>"><?= education_escape(ucfirst($item['status'])) ?></span></td><td><?= number_format((int)$item['views']) ?></td><td><a href="article_view.php?slug=<?= education_escape($item['slug']) ?>" class="btn btn-sm btn-outline-dark rounded-pill">View</a><form method="post" class="d-inline" onsubmit="return confirm('Delete this article?');"><input type="hidden" name="action" value="delete_item"><input type="hidden" name="type" value="article"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><button class="btn btn-sm btn-outline-danger rounded-pill">Delete</button></form></td></tr><?php endforeach; ?></tbody></table></div></div></div>
<div class="row g-4"><div class="col-lg-6"><div class="edu-card"><div class="edu-card-body"><h2 class="h4 mb-3"><i class="bi bi-play-btn me-2"></i>Recent videos</h2><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Title</th><th>Category</th><th>Status</th><th></th></tr></thead><tbody><?php foreach ($videos as $item): ?><tr><td><strong><?= education_escape($item['title']) ?></strong><div class="small text-secondary"><?= education_escape($item['duration'] ?: 'Duration not set') ?></div></td><td><?= education_escape($item['category_name']) ?></td><td><span class="badge text-bg-<?= $item['status'] === 'active' ? 'success' : 'secondary' ?>"><?= education_escape(ucfirst($item['status'])) ?></span></td><td><a href="videos.php?watch=<?= (int)$item['id'] ?>" class="btn btn-sm btn-outline-dark rounded-pill">Watch</a><form method="post" class="d-inline" onsubmit="return confirm('Delete this video?');"><input type="hidden" name="action" value="delete_item"><input type="hidden" name="type" value="video"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><button class="btn btn-sm btn-outline-danger rounded-pill">Delete</button></form></td></tr><?php endforeach; ?></tbody></table></div></div></div></div><div class="col-lg-6"><div class="edu-card"><div class="edu-card-body"><h2 class="h4 mb-3"><i class="bi bi-lightbulb me-2"></i>Recent tips</h2><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Title</th><th>Type</th><th>Priority</th><th></th></tr></thead><tbody><?php foreach ($tips as $item): ?><tr><td><strong><?= education_escape($item['title']) ?></strong><div class="small text-secondary"><?= education_escape($item['category_name']) ?></div></td><td><?= education_escape(ucwords(str_replace('_', ' ', $item['tip_type']))) ?></td><td><?= (int)$item['priority'] ?></td><td><form method="post" class="d-inline" onsubmit="return confirm('Delete this tip?');"><input type="hidden" name="action" value="delete_item"><input type="hidden" name="type" value="tip"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><button class="btn btn-sm btn-outline-danger rounded-pill">Delete</button></form></td></tr><?php endforeach; ?></tbody></table></div></div></div></div></div></section>
<?php education_render_end(); ?>
