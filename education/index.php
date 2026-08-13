<?php
require_once __DIR__ . '/_shared.php';
education_ensure_schema();

$stats = [
    'articles' => (int)($conn->query("SELECT COUNT(*) AS total FROM health_articles WHERE status = 'published'")->fetch_assoc()['total'] ?? 0),
    'videos' => (int)($conn->query("SELECT COUNT(*) AS total FROM health_videos WHERE status = 'active'")->fetch_assoc()['total'] ?? 0),
    'tips' => (int)($conn->query("SELECT COUNT(*) AS total FROM health_tips")->fetch_assoc()['total'] ?? 0),
    'views' => (int)($conn->query("SELECT COALESCE(SUM(views), 0) AS total FROM health_articles")->fetch_assoc()['total'] ?? 0),
];
$categories = $conn->query("SELECT hc.*, (SELECT COUNT(*) FROM health_articles ha WHERE ha.category_id = hc.id AND ha.status = 'published') AS article_count, (SELECT COUNT(*) FROM health_videos hv WHERE hv.category_id = hc.id AND hv.status = 'active') AS video_count FROM health_categories hc ORDER BY hc.order_position ASC, hc.name ASC LIMIT 8");
$featuredArticles = $conn->query("SELECT ha.*, hc.name AS category_name FROM health_articles ha JOIN health_categories hc ON hc.id = ha.category_id WHERE ha.status = 'published' ORDER BY COALESCE(ha.published_at, ha.created_at) DESC, ha.views DESC LIMIT 6");
$featuredVideos = $conn->query("SELECT hv.*, hc.name AS category_name FROM health_videos hv JOIN health_categories hc ON hc.id = hv.category_id WHERE hv.status = 'active' ORDER BY hv.views DESC, hv.created_at DESC LIMIT 3");
$featuredTips = $conn->query("SELECT ht.*, hc.name AS category_name FROM health_tips ht JOIN health_categories hc ON hc.id = ht.category_id ORDER BY ht.is_featured DESC, ht.priority DESC, ht.created_at DESC LIMIT 4");

education_render_start('Health Education Center', 'home', 'Doctor-authored health education with articles, videos and preventive care tips.');
?>
<section class="edu-hero mb-5">
    <div class="row g-4 align-items-center">
        <div class="col-lg-7">
            <span class="edu-chip mb-3"><i class="bi bi-journal-medical"></i> Patient learning hub</span>
            <h1 class="edu-hero-title mb-3">Completely rebuilt health education for patients, families and care teams.</h1>
            <p class="edu-muted fs-5 mb-4">Browse doctor-authored articles, educational videos, preventive tips and topic-based guides from one clean PHP + MySQL knowledge center inside CHEP.</p>
            <form action="search.php" method="get" class="edu-search-box row g-2 align-items-center">
                <div class="col-md-6"><input type="text" class="form-control form-control-lg" name="q" placeholder="Search symptoms, diseases, prevention, wellness..."></div>
                <div class="col-md-3"><select class="form-select form-select-lg" name="scope"><option value="all">All resources</option><option value="articles">Articles</option><option value="videos">Videos</option><option value="tips">Tips</option></select></div>
                <div class="col-md-3 d-grid"><button class="btn btn-lg btn-primary edu-primary-btn rounded-pill"><i class="bi bi-search-heart me-2"></i>Find Resources</button></div>
            </form>
        </div>
        <div class="col-lg-5"><div class="row g-3">
            <div class="col-6"><div class="edu-stat"><small class="text-uppercase text-secondary fw-bold">Published Articles</small><span class="edu-stat-value"><?= number_format($stats['articles']) ?></span><span class="edu-muted">Evidence-based and patient-friendly</span></div></div>
            <div class="col-6"><div class="edu-stat"><small class="text-uppercase text-secondary fw-bold">Video Guides</small><span class="edu-stat-value"><?= number_format($stats['videos']) ?></span><span class="edu-muted">Short explainers and care walkthroughs</span></div></div>
            <div class="col-6"><div class="edu-stat"><small class="text-uppercase text-secondary fw-bold">Health Tips</small><span class="edu-stat-value"><?= number_format($stats['tips']) ?></span><span class="edu-muted">Preventive guidance for daily care</span></div></div>
            <div class="col-6"><div class="edu-stat"><small class="text-uppercase text-secondary fw-bold">Article Views</small><span class="edu-stat-value"><?= number_format($stats['views']) ?></span><span class="edu-muted">Engagement across education content</span></div></div>
        </div></div>
    </div>
</section>

<section class="mb-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div><h2 class="edu-section-title mb-2">Explore by category</h2><p class="edu-muted mb-0">Topic collections for high-demand patient education areas.</p></div>
        <a href="articles.php" class="btn btn-outline-dark rounded-pill"><i class="bi bi-grid me-2"></i>View all articles</a>
    </div>
    <div class="row g-4">
        <?php while ($category = $categories->fetch_assoc()): ?>
            <div class="col-md-6 col-xl-3"><a href="articles.php?category=<?= education_escape($category['slug']) ?>" class="edu-category d-block">
                <div class="d-flex align-items-center gap-3 mb-3"><div class="edu-category-icon"><i class="bi <?= education_escape($category['icon'] ?: 'bi-heart-pulse') ?>"></i></div><div><h3 class="h5 mb-1 text-dark"><?= education_escape($category['name']) ?></h3><div class="edu-muted small"><?= (int)$category['article_count'] ?> articles • <?= (int)$category['video_count'] ?> videos</div></div></div>
                <p class="edu-muted mb-0"><?= education_escape($category['description']) ?></p>
            </a></div>
        <?php endwhile; ?>
    </div>
</section>

<section class="mb-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div><h2 class="edu-section-title mb-2">Featured articles</h2><p class="edu-muted mb-0">Recently published resources built for clear patient understanding.</p></div>
        <a href="articles.php" class="btn btn-outline-secondary rounded-pill"><i class="bi bi-arrow-right-circle me-2"></i>Open library</a>
    </div>
    <div class="row g-4">
        <?php while ($article = $featuredArticles->fetch_assoc()): ?>
            <div class="col-lg-4"><article class="edu-article-card"><?php $image = education_article_image($article['featured_image']); ?><div class="edu-cover <?= $image ? 'p-0' : '' ?>"><?php if ($image): ?><img src="<?= education_escape($image) ?>" alt="<?= education_escape($article['title']) ?>"><?php else: ?><div><span class="edu-chip bg-white text-dark"><i class="bi bi-heart-pulse"></i><?= education_escape($article['category_name']) ?></span><h3 class="h4 fw-bold mt-3 mb-0"><?= education_escape($article['title']) ?></h3></div><?php endif; ?></div><div class="p-4"><div class="edu-meta mb-3"><span><i class="bi bi-bookmark-heart me-1"></i><?= education_escape($article['category_name']) ?></span><span><i class="bi bi-eye me-1"></i><?= number_format((int)$article['views']) ?> views</span><span><i class="bi bi-calendar3 me-1"></i><?= date('M d, Y', strtotime($article['published_at'] ?: $article['created_at'])) ?></span></div><h3 class="h4 mb-3"><?= education_escape($article['title']) ?></h3><p class="edu-muted mb-3"><?= education_escape($article['excerpt'] ?: education_excerpt($article['content'])) ?></p><a href="article_view.php?slug=<?= education_escape($article['slug']) ?>" class="btn btn-dark rounded-pill"><i class="bi bi-journal-text me-2"></i>Read article</a></div></article></div>
        <?php endwhile; ?>
    </div>
</section>

<section class="mb-5"><div class="row g-4"><div class="col-lg-7"><div class="edu-card h-100"><div class="edu-card-header d-flex justify-content-between align-items-center"><div><h2 class="edu-section-title mb-2">Video learning library</h2><p class="edu-muted mb-0">Short explainers for recovery, prevention and long-term condition support.</p></div><a href="videos.php" class="btn btn-outline-secondary rounded-pill">Browse videos</a></div><div class="edu-card-body"><div class="row g-4"><?php while ($video = $featuredVideos->fetch_assoc()): ?><div class="col-md-6 col-xl-4"><div class="edu-video-card"><div class="position-relative"><img src="<?= education_escape($video['thumbnail_url'] ?: 'https://img.youtube.com/vi/' . $video['youtube_id'] . '/hqdefault.jpg') ?>" alt="<?= education_escape($video['title']) ?>" class="w-100" style="height: 180px; object-fit: cover;"><span class="position-absolute top-0 end-0 m-3 badge text-bg-dark"><?= education_escape($video['duration'] ?: 'Video') ?></span></div><div class="p-3"><div class="edu-meta mb-2"><span><i class="bi bi-camera-video me-1"></i><?= education_escape($video['category_name']) ?></span><span><i class="bi bi-eye me-1"></i><?= number_format((int)$video['views']) ?></span></div><h3 class="h5 mb-2"><?= education_escape($video['title']) ?></h3><p class="edu-muted small mb-3"><?= education_escape(education_excerpt($video['description'] ?: 'Educational video from CHEP.', 100)) ?></p><a href="videos.php?watch=<?= (int)$video['id'] ?>" class="btn btn-sm btn-primary rounded-pill" style="background:#2fb4ff;border:none;"><i class="bi bi-play-circle me-1"></i>Watch</a></div></div></div><?php endwhile; ?></div></div></div></div>
<div class="col-lg-5"><div class="edu-card h-100"><div class="edu-card-header"><h2 class="edu-section-title mb-2">Daily health tips</h2><p class="edu-muted mb-0">Fast advice patients can follow today.</p></div><div class="edu-card-body"><ul class="edu-list-clean"><?php while ($tip = $featuredTips->fetch_assoc()): ?><li><div class="edu-tip-card p-3"><div class="d-flex justify-content-between align-items-start gap-3 mb-2"><div><h3 class="h5 mb-1"><?= education_escape($tip['title']) ?></h3><span class="edu-chip"><i class="bi bi-lightbulb"></i><?= education_escape(ucwords(str_replace('_', ' ', $tip['tip_type']))) ?></span></div><span class="badge text-bg-light border"><?= education_escape($tip['category_name']) ?></span></div><p class="edu-muted mb-0"><?= education_escape($tip['content']) ?></p></div></li><?php endwhile; ?></ul></div></div></div></div></section>

<section class="edu-card"><div class="edu-card-body"><div class="row g-4 align-items-center"><div class="col-lg-8"><span class="edu-chip mb-3"><i class="bi bi-stars"></i>How this center works</span><h2 class="edu-section-title mb-3">From basic education to expert guidance, all in one place.</h2><div class="row g-3"><div class="col-md-4"><div class="edu-stat"><strong>Basic</strong><div class="edu-muted mt-2">Easy-to-read articles, preventive tips and care instructions for patients and families.</div></div></div><div class="col-md-4"><div class="edu-stat"><strong>Advanced</strong><div class="edu-muted mt-2">Video explainers, category libraries and searchable condition-based learning paths.</div></div></div><div class="col-md-4"><div class="edu-stat"><strong>Staff-ready</strong><div class="edu-muted mt-2">Doctors and admins can publish new content, update videos and maintain the knowledge base.</div></div></div></div></div><div class="col-lg-4"><div class="edu-tip-card p-4 h-100"><h3 class="h4 mb-3">Quick actions</h3><div class="d-grid gap-3"><a href="articles.php" class="btn btn-dark rounded-pill"><i class="bi bi-journal-text me-2"></i>Browse articles</a><a href="videos.php" class="btn btn-outline-primary rounded-pill"><i class="bi bi-play-btn me-2"></i>Open videos</a><?php if (education_is_staff()): ?><a href="manage_articles.php" class="btn btn-outline-secondary rounded-pill"><i class="bi bi-pencil-square me-2"></i>Manage content</a><?php endif; ?></div></div></div></div></div></section>
<?php education_render_end(); ?>
