<?php
require_once dirname(__DIR__) . '/config.php';

function education_escape(?string $value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function education_slugify(string $text): string {
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9\s-]/', '', $text);
    $text = preg_replace('/[\s-]+/', '-', $text);
    return trim($text, '-') ?: 'health-resource';
}

function education_current_user_id(): int {
    return (int)($_SESSION['user']['id'] ?? $_SESSION['user_id'] ?? 0);
}

function education_user_role(): string {
    return (string)($_SESSION['user']['role'] ?? 'guest');
}

function education_is_staff(): bool {
    return in_array(education_user_role(), ['admin', 'doctor'], true);
}

function education_primary_author_id(): int {
    global $conn;
    $result = $conn->query("SELECT id FROM users ORDER BY id ASC LIMIT 1");
    $row = $result ? $result->fetch_assoc() : null;
    return (int)($row['id'] ?? 0);
}

function education_upload_dir(): string {
    return dirname(__DIR__) . '/uploads/articles';
}

function education_extract_youtube_id(string $input): string {
    $input = trim($input);
    if ($input === '') {
        return '';
    }
    if (preg_match('~(?:youtu\.be/|v=|embed/)([A-Za-z0-9_-]{6,})~', $input, $matches)) {
        return $matches[1];
    }
    return preg_replace('/[^A-Za-z0-9_-]/', '', $input);
}

function education_article_image(?string $path): string {
    if ($path && preg_match('~^https?://~', $path)) {
        return $path;
    }
    return $path ? BASE_URL . ltrim($path, '/') : '';
}

function education_excerpt(string $text, int $limit = 150): string {
    $text = trim(strip_tags($text));
    if (mb_strlen($text) <= $limit) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, $limit - 1)) . '…';
}

function education_ensure_schema(): void {
    global $conn;
    $queries = [
        "CREATE TABLE IF NOT EXISTS health_categories (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, slug VARCHAR(100) NOT NULL UNIQUE, description TEXT NULL, icon VARCHAR(50) NULL, parent_id INT UNSIGNED NULL, order_position INT DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS health_articles (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255) NOT NULL, slug VARCHAR(255) NOT NULL UNIQUE, category_id INT UNSIGNED NOT NULL, author_id INT UNSIGNED NOT NULL, content LONGTEXT NOT NULL, excerpt TEXT NULL, featured_image VARCHAR(500) NULL, tags VARCHAR(500) NULL, views INT DEFAULT 0, status ENUM('draft','published','archived') DEFAULT 'draft', published_at TIMESTAMP NULL DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_health_articles_category (category_id), INDEX idx_health_articles_status (status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS health_videos (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255) NOT NULL, category_id INT UNSIGNED NOT NULL, youtube_id VARCHAR(50) NOT NULL, thumbnail_url VARCHAR(500) NULL, duration VARCHAR(20) NULL, description TEXT NULL, views INT DEFAULT 0, uploaded_by INT UNSIGNED NOT NULL, status ENUM('active','inactive') DEFAULT 'active', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_health_videos_category (category_id), INDEX idx_health_videos_status (status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS health_tips (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255) NOT NULL, content TEXT NOT NULL, category_id INT UNSIGNED NOT NULL, tip_type ENUM('preventive','nutrition','exercise','mental_health','general') DEFAULT 'general', priority INT DEFAULT 0, is_featured TINYINT(1) DEFAULT 0, created_by INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_health_tips_category (category_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS article_bookmarks (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, article_id INT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uniq_user_article (user_id, article_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    ];
    foreach ($queries as $sql) {
        $conn->query($sql);
    }

    $categoryCount = (int)($conn->query("SELECT COUNT(*) AS total FROM health_categories")->fetch_assoc()['total'] ?? 0);
    if ($categoryCount === 0) {
        $seedCategories = [
            ['Heart Health', 'heart-health', 'Heart care, blood pressure awareness and recovery planning.', 'bi-heart-pulse', 1],
            ['Diabetes Care', 'diabetes-care', 'Monitoring sugar, diet planning and medication discipline.', 'bi-droplet-half', 2],
            ['Mental Health', 'mental-health', 'Stress, anxiety, counselling and emotional resilience.', 'bi-emoji-smile', 3],
            ['Nutrition', 'nutrition', 'Food choices, meal plans and recovery nutrition.', 'bi-egg-fried', 4],
            ['Women Health', 'women-health', 'Women-focused screening, maternity and wellness guidance.', 'bi-gender-female', 5],
            ['Child Health', 'child-health', 'Vaccination, growth and pediatric care information.', 'bi-balloon-heart', 6],
            ['Preventive Care', 'preventive-care', 'Checkups, screening and prevention campaigns.', 'bi-shield-check', 7],
            ['Senior Care', 'senior-care', 'Aging, mobility, memory and chronic care support.', 'bi-person-standing', 8]
        ];
        $stmt = $conn->prepare("INSERT INTO health_categories (name, slug, description, icon, order_position) VALUES (?, ?, ?, ?, ?)");
        foreach ($seedCategories as $item) {
            $stmt->bind_param('ssssi', $item[0], $item[1], $item[2], $item[3], $item[4]);
            $stmt->execute();
        }
    }

    $authorId = education_primary_author_id();
    if ($authorId > 0) {
        $articleCount = (int)($conn->query("SELECT COUNT(*) AS total FROM health_articles")->fetch_assoc()['total'] ?? 0);
        if ($articleCount === 0) {
            $conn->query("INSERT INTO health_articles (title, slug, category_id, author_id, content, excerpt, tags, status, published_at) VALUES
            ('Understanding High Blood Pressure', 'understanding-high-blood-pressure', 1, {$authorId}, 'High blood pressure often causes no obvious symptoms, which is why routine monitoring matters.\n\nCheck your pressure regularly, reduce salt, stay active and follow the treatment plan exactly as prescribed. Seek urgent care if a high reading comes with chest pain, weakness or severe headache.', 'Learn what high blood pressure means and how to reduce risk early.', 'blood pressure, hypertension, heart care', 'published', NOW()),
            ('Diabetes Meal Planning Basics', 'diabetes-meal-planning-basics', 2, {$authorId}, 'Successful diabetes meal planning starts with consistency.\n\nUse balanced plates with vegetables, lean protein and measured carbohydrates. Keep track of sugary drinks, avoid skipping meals after medication and discuss unusual readings with your doctor.', 'A practical guide to balancing meals, hydration and portion control.', 'diabetes, sugar, meal plan', 'published', NOW()),
            ('When Stress Starts Affecting Sleep', 'when-stress-starts-affecting-sleep', 3, {$authorId}, 'Poor sleep and ongoing stress often reinforce each other.\n\nCreate a wind-down routine, limit caffeine late in the day, reduce late-night screen exposure and ask for support if anxiety begins to affect work, appetite or relationships.', 'Stress can quickly affect sleep quality, concentration and recovery.', 'stress, sleep, mental health', 'published', NOW())");
        }
        $videoCount = (int)($conn->query("SELECT COUNT(*) AS total FROM health_videos")->fetch_assoc()['total'] ?? 0);
        if ($videoCount === 0) {
            $conn->query("INSERT INTO health_videos (title, category_id, youtube_id, thumbnail_url, duration, description, uploaded_by, status) VALUES
            ('Heart-Healthy Daily Habits', 1, '7sxpKhIbr0E', 'https://img.youtube.com/vi/7sxpKhIbr0E/hqdefault.jpg', '10:42', 'Simple daily habits that help reduce cardiac risk.', {$authorId}, 'active'),
            ('Healthy Plate for Diabetes', 2, 'da1vvigy5tQ', 'https://img.youtube.com/vi/da1vvigy5tQ/hqdefault.jpg', '08:15', 'Portion planning and smart food swaps for diabetes care.', {$authorId}, 'active'),
            ('Breathing Exercises for Stress Relief', 3, 'odADwWzHR24', 'https://img.youtube.com/vi/odADwWzHR24/hqdefault.jpg', '06:30', 'Short breathing routines to reduce stress and calm the body.', {$authorId}, 'active')");
        }
        $tipCount = (int)($conn->query("SELECT COUNT(*) AS total FROM health_tips")->fetch_assoc()['total'] ?? 0);
        if ($tipCount === 0) {
            $conn->query("INSERT INTO health_tips (title, content, category_id, tip_type, priority, is_featured, created_by) VALUES
            ('Hydration Check', 'Drink water regularly through the day instead of waiting until you feel extremely thirsty.', 4, 'general', 5, 1, {$authorId}),
            ('Medication Discipline', 'Take long-term medicines at the same time daily and never stop them without medical advice.', 7, 'preventive', 5, 1, {$authorId}),
            ('Move Every Day', 'A brisk 20 to 30 minute walk can improve blood sugar, blood pressure and mood.', 8, 'exercise', 4, 1, {$authorId})");
        }
    }
}

function education_render_start(string $title, string $active = '', string $description = 'Patient-friendly health learning resources from CHEP.'): void {
    $pageTitle = education_escape($title);
    $descriptionText = education_escape($description);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> | CHEP Health Education Center</title>
    <meta name="description" content="<?= $descriptionText ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="theme.css" rel="stylesheet">
</head>
<body>
<div class="edu-shell">
    <nav class="edu-nav">
        <div class="container py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <a href="index.php" class="edu-brand"><span class="edu-brand-mark"><i class="bi bi-book-half"></i></span><span>Health Education Center</span></a>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a class="edu-nav-link <?= $active === 'home' ? 'active' : '' ?>" href="index.php">Home</a>
                <a class="edu-nav-link <?= $active === 'articles' ? 'active' : '' ?>" href="articles.php">Articles</a>
                <a class="edu-nav-link <?= $active === 'videos' ? 'active' : '' ?>" href="videos.php">Video Library</a>
                <a class="edu-nav-link <?= $active === 'search' ? 'active' : '' ?>" href="search.php">Search</a>
                <?php if (education_is_staff()): ?>
                    <a class="edu-nav-link <?= $active === 'manage' ? 'active' : '' ?>" href="manage_articles.php">Manage Content</a>
                <?php endif; ?>
            </div>
            <div class="edu-nav-actions d-flex gap-2 align-items-center">
                <a href="../index.php" class="btn btn-outline-secondary rounded-pill"><i class="bi bi-house-door me-2"></i>Home</a>
                <a href="search.php" class="btn btn-primary edu-primary-btn rounded-pill"><i class="bi bi-search-heart me-2"></i>Explore</a>
            </div>
        </div>
    </nav>
    <main class="edu-main"><div class="container">
<?php }

function education_render_end(string $script = ''): void {
    ?>
    </div></main>
    <footer class="edu-footer">
        <div class="container d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div><strong>CHEP Health Education Center</strong><br><small>Doctor-authored education for patients, families and staff awareness.</small></div>
            <div class="d-flex gap-3 flex-wrap"><a href="articles.php" class="text-secondary">Articles</a><a href="videos.php" class="text-secondary">Videos</a><a href="search.php" class="text-secondary">Search</a><a href="../index.php" class="text-secondary">Main Portal</a></div>
        </div>
    </footer>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?= $script ?>
</body>
</html>
<?php }
