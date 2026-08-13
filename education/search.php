<?php
require_once __DIR__ . '/_shared.php';
education_ensure_schema();

$query = trim($_GET['q'] ?? '');
$scope = $_GET['scope'] ?? 'all';
$scope = in_array($scope, ['all', 'articles', 'videos', 'tips'], true) ? $scope : 'all';
$results = ['articles' => [], 'videos' => [], 'tips' => []];
$totalResults = 0;

if ($query !== '') {
    $like = '%' . $query . '%';
    if (in_array($scope, ['all', 'articles'], true)) {
        $stmt = $conn->prepare("SELECT ha.title, ha.slug, ha.excerpt, ha.content, ha.views, hc.name AS category_name, COALESCE(ha.published_at, ha.created_at) AS sort_date FROM health_articles ha JOIN health_categories hc ON hc.id = ha.category_id WHERE ha.status = 'published' AND (ha.title LIKE ? OR ha.content LIKE ? OR ha.tags LIKE ? OR ha.excerpt LIKE ?) ORDER BY sort_date DESC LIMIT 12");
        $stmt->bind_param('ssss', $like, $like, $like, $like);
        $stmt->execute();
        $results['articles'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
    if (in_array($scope, ['all', 'videos'], true)) {
        $stmt = $conn->prepare("SELECT hv.id, hv.title, hv.description, hv.youtube_id, hv.thumbnail_url, hv.views, hc.name AS category_name FROM health_videos hv JOIN health_categories hc ON hc.id = hv.category_id WHERE hv.status = 'active' AND (hv.title LIKE ? OR hv.description LIKE ?) ORDER BY hv.views DESC, hv.created_at DESC LIMIT 12");
        $stmt->bind_param('ss', $like, $like);
        $stmt->execute();
        $results['videos'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
    if (in_array($scope, ['all', 'tips'], true)) {
        $stmt = $conn->prepare("SELECT ht.title, ht.content, ht.tip_type, ht.priority, hc.name AS category_name FROM health_tips ht JOIN health_categories hc ON hc.id = ht.category_id WHERE ht.title LIKE ? OR ht.content LIKE ? ORDER BY ht.is_featured DESC, ht.priority DESC, ht.created_at DESC LIMIT 12");
        $stmt->bind_param('ss', $like, $like);
        $stmt->execute();
        $results['tips'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
    $totalResults = count($results['articles']) + count($results['videos']) + count($results['tips']);
}

education_render_start('Search', 'search', 'Search across article guides, educational videos and preventive care tips.');
?>
<section class="mb-4"><div class="edu-card"><div class="edu-card-body"><h1 class="edu-section-title mb-3">Search the health library</h1><form method="get" class="row g-3 align-items-center"><div class="col-lg-7"><input type="text" class="form-control form-control-lg rounded-pill" name="q" value="<?= education_escape($query) ?>" placeholder="Search a disease, symptom, prevention topic, video or tip"></div><div class="col-lg-3"><select class="form-select form-select-lg rounded-pill" name="scope"><option value="all" <?= $scope === 'all' ? 'selected' : '' ?>>All resources</option><option value="articles" <?= $scope === 'articles' ? 'selected' : '' ?>>Articles</option><option value="videos" <?= $scope === 'videos' ? 'selected' : '' ?>>Videos</option><option value="tips" <?= $scope === 'tips' ? 'selected' : '' ?>>Tips</option></select></div><div class="col-lg-2 d-grid"><button class="btn btn-primary btn-lg rounded-pill edu-primary-btn"><i class="bi bi-search-heart me-2"></i>Search</button></div></form></div></div></section>
<?php if ($query === ''): ?><div class="edu-card"><div class="edu-card-body text-center py-5"><i class="bi bi-search fs-1 text-secondary"></i><h2 class="h4 mt-3">Start with a search term</h2><p class="edu-muted mb-0">Search across all article, video and tip content from one page.</p></div></div><?php else: ?><div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><div class="edu-muted">Found <?= number_format($totalResults) ?> result<?= $totalResults === 1 ? '' : 's' ?> for <strong><?= education_escape($query) ?></strong></div><a href="search.php" class="btn btn-outline-secondary rounded-pill"><i class="bi bi-x-circle me-2"></i>Reset</a></div><div class="row g-4"><div class="col-lg-4"><div class="edu-card"><div class="edu-card-body"><h2 class="h5 mb-3"><i class="bi bi-journal-text me-2"></i>Articles</h2><?php if (!$results['articles']): ?><p class="edu-muted mb-0">No matching articles.</p><?php endif; ?><ul class="edu-list-clean"><?php foreach ($results['articles'] as $item): ?><li><a href="article_view.php?slug=<?= education_escape($item['slug']) ?>" class="d-block text-dark fw-semibold mb-1"><?= education_escape($item['title']) ?></a><p class="edu-muted small mb-1"><?= education_escape($item['excerpt'] ?: education_excerpt($item['content'], 100)) ?></p><span class="edu-chip"><i class="bi bi-bookmark-heart"></i><?= education_escape($item['category_name']) ?></span></li><?php endforeach; ?></ul></div></div></div><div class="col-lg-4"><div class="edu-card"><div class="edu-card-body"><h2 class="h5 mb-3"><i class="bi bi-play-btn me-2"></i>Videos</h2><?php if (!$results['videos']): ?><p class="edu-muted mb-0">No matching videos.</p><?php endif; ?><ul class="edu-list-clean"><?php foreach ($results['videos'] as $item): ?><li><a href="videos.php?watch=<?= (int)$item['id'] ?>" class="d-block text-dark fw-semibold mb-1"><?= education_escape($item['title']) ?></a><p class="edu-muted small mb-1"><?= education_escape(education_excerpt($item['description'] ?: 'Educational video resource.', 100)) ?></p><span class="edu-chip"><i class="bi bi-camera-video"></i><?= education_escape($item['category_name']) ?></span></li><?php endforeach; ?></ul></div></div></div><div class="col-lg-4"><div class="edu-card"><div class="edu-card-body"><h2 class="h5 mb-3"><i class="bi bi-lightbulb me-2"></i>Tips</h2><?php if (!$results['tips']): ?><p class="edu-muted mb-0">No matching tips.</p><?php endif; ?><ul class="edu-list-clean"><?php foreach ($results['tips'] as $item): ?><li><div class="fw-semibold mb-1"><?= education_escape($item['title']) ?></div><p class="edu-muted small mb-1"><?= education_escape($item['content']) ?></p><span class="edu-chip"><i class="bi bi-heart-pulse"></i><?= education_escape($item['category_name']) ?></span></li><?php endforeach; ?></ul></div></div></div></div><?php endif; ?>
<?php education_render_end(); ?>
