<?php
require_once __DIR__ . '/_shared.php';
education_ensure_schema();

$slug = trim($_GET['slug'] ?? '');
if ($slug === '') {
    redirect('education/articles.php');
}

$articleStmt = $conn->prepare("SELECT ha.*, hc.name AS category_name, hc.slug AS category_slug, u.name AS author_name FROM health_articles ha JOIN health_categories hc ON hc.id = ha.category_id LEFT JOIN users u ON u.id = ha.author_id WHERE ha.slug = ? AND ha.status = 'published' LIMIT 1");
$articleStmt->bind_param('s', $slug);
$articleStmt->execute();
$article = $articleStmt->get_result()->fetch_assoc();
if (!$article) {
    redirect('education/articles.php', 'Article not found.', 'warning');
}

$conn->query('UPDATE health_articles SET views = views + 1 WHERE id = ' . (int)$article['id']);
$article['views'] = (int)$article['views'] + 1;
$userId = education_current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_bookmark']) && $userId > 0) {
    $checkStmt = $conn->prepare('SELECT id FROM article_bookmarks WHERE user_id = ? AND article_id = ? LIMIT 1');
    $checkStmt->bind_param('ii', $userId, $article['id']);
    $checkStmt->execute();
    $existing = $checkStmt->get_result()->fetch_assoc();
    if ($existing) {
        $deleteStmt = $conn->prepare('DELETE FROM article_bookmarks WHERE user_id = ? AND article_id = ?');
        $deleteStmt->bind_param('ii', $userId, $article['id']);
        $deleteStmt->execute();
    } else {
        $insertStmt = $conn->prepare('INSERT IGNORE INTO article_bookmarks (user_id, article_id) VALUES (?, ?)');
        $insertStmt->bind_param('ii', $userId, $article['id']);
        $insertStmt->execute();
    }
    header('Location: article_view.php?slug=' . urlencode($slug));
    exit;
}

$isBookmarked = false;
if ($userId > 0) {
    $bookmarkStmt = $conn->prepare('SELECT id FROM article_bookmarks WHERE user_id = ? AND article_id = ? LIMIT 1');
    $bookmarkStmt->bind_param('ii', $userId, $article['id']);
    $bookmarkStmt->execute();
    $isBookmarked = (bool)$bookmarkStmt->get_result()->fetch_assoc();
}

$relatedStmt = $conn->prepare("SELECT id, title, slug, excerpt, content, views FROM health_articles WHERE status = 'published' AND category_id = ? AND id <> ? ORDER BY COALESCE(published_at, created_at) DESC LIMIT 3");
$relatedStmt->bind_param('ii', $article['category_id'], $article['id']);
$relatedStmt->execute();
$related = $relatedStmt->get_result();
$image = education_article_image($article['featured_image']);

education_render_start($article['title'], 'articles', $article['excerpt'] ?: education_excerpt($article['content'], 155));
?>
<section class="mb-4"><div class="edu-card overflow-hidden"><div class="row g-0 align-items-stretch"><div class="col-lg-7"><div class="p-4 p-lg-5 h-100 d-flex flex-column justify-content-center"><div class="edu-meta mb-3"><span><i class="bi bi-bookmark-heart me-1"></i><?= education_escape($article['category_name']) ?></span><span><i class="bi bi-eye me-1"></i><?= number_format((int)$article['views']) ?> views</span><span><i class="bi bi-calendar3 me-1"></i><?= date('M d, Y', strtotime($article['published_at'] ?: $article['created_at'])) ?></span></div><h1 class="edu-hero-title mb-3" style="font-size:clamp(2rem, 4vw, 3.4rem);"><?= education_escape($article['title']) ?></h1><p class="edu-muted fs-5 mb-4"><?= education_escape($article['excerpt'] ?: education_excerpt($article['content'], 200)) ?></p><div class="d-flex flex-wrap gap-2 mb-4"><?php foreach (array_filter(array_map('trim', explode(',', (string)$article['tags']))) as $tag): ?><span class="edu-tag">#<?= education_escape($tag) ?></span><?php endforeach; ?></div><div class="d-flex flex-wrap gap-2"><?php if ($userId > 0): ?><form method="post"><button type="submit" name="toggle_bookmark" class="btn <?= $isBookmarked ? 'btn-dark' : 'btn-outline-dark' ?> rounded-pill"><i class="bi <?= $isBookmarked ? 'bi-bookmark-check-fill' : 'bi-bookmark-plus' ?> me-2"></i><?= $isBookmarked ? 'Saved' : 'Save article' ?></button></form><?php endif; ?><a href="articles.php?category=<?= education_escape($article['category_slug']) ?>" class="btn btn-outline-secondary rounded-pill"><i class="bi bi-grid me-2"></i>More in <?= education_escape($article['category_name']) ?></a></div></div></div><div class="col-lg-5"><div class="h-100" style="min-height: 320px; background: linear-gradient(135deg, #ff89c1, #55befd);"><?php if ($image): ?><img src="<?= education_escape($image) ?>" alt="<?= education_escape($article['title']) ?>" class="w-100 h-100" style="object-fit:cover; min-height:320px;"><?php else: ?><div class="h-100 d-flex align-items-center justify-content-center text-white p-5 text-center"><div><i class="bi bi-journal-medical" style="font-size:4rem;"></i><div class="mt-3 fs-5 fw-bold">CHEP article guide</div></div></div><?php endif; ?></div></div></div></div></section>
<section><div class="row g-4"><div class="col-lg-8"><div class="edu-card"><div class="edu-card-body"><h2 class="edu-section-title mb-4">Article content</h2><div class="edu-muted" style="line-height:1.9; font-size:1.05rem;"><?= nl2br(education_escape($article['content'])) ?></div></div></div></div><div class="col-lg-4"><div class="edu-card mb-4"><div class="edu-card-body"><h3 class="h5 mb-3"><i class="bi bi-person-badge me-2"></i>Article details</h3><ul class="edu-list-clean"><li><strong>Author:</strong> <?= education_escape($article['author_name'] ?: 'CHEP Team') ?></li><li><strong>Category:</strong> <?= education_escape($article['category_name']) ?></li><li><strong>Published:</strong> <?= date('M d, Y', strtotime($article['published_at'] ?: $article['created_at'])) ?></li><li><strong>Views:</strong> <?= number_format((int)$article['views']) ?></li></ul></div></div><div class="edu-card"><div class="edu-card-body"><h3 class="h5 mb-3"><i class="bi bi-arrow-repeat me-2"></i>Related articles</h3><?php if ($related->num_rows === 0): ?><p class="edu-muted mb-0">More articles in this category will appear here.</p><?php else: ?><ul class="edu-list-clean"><?php while ($item = $related->fetch_assoc()): ?><li><a href="article_view.php?slug=<?= education_escape($item['slug']) ?>" class="d-block text-dark fw-semibold mb-1"><?= education_escape($item['title']) ?></a><p class="edu-muted small mb-0"><?= education_escape($item['excerpt'] ?: education_excerpt($item['content'], 90)) ?></p></li><?php endwhile; ?></ul><?php endif; ?></div></div></div></div></section>
<?php education_render_end(); ?>
