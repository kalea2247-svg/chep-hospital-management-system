<?php
date_default_timezone_set('Asia/Kolkata');

$features = [
    [
        'title' => 'Video Telemedicine',
        'icon' => 'camera-video-fill',
        'accent' => '#5b7cff',
        'surface' => 'linear-gradient(135deg, #eef2ff 0%, #ffffff 58%, #f5f7ff 100%)',
        'description' => 'Launch secure HD consultations with built-in chat, screen sharing, digital prescriptions and clinician notes without leaving CHEP.',
        'category' => 'Patient Care',
        'status' => 'Live Now',
        'href' => 'telemedicine/index.php',
        'cta' => 'Start Consultation',
        'highlights' => ['Live Video Calls', 'Digital Prescriptions', 'Screen Sharing', 'Patient Notes'],
        'details' => [
            'Connect doctors and patients in real time with secure audio and video.',
            'Support guided consultations using chat, notes and live report explanation.',
            'Keep consultations linked to the hospital workflow instead of external apps.',
        ],
    ],
    [
        'title' => 'Attendance & Payroll',
        'icon' => 'cash-coin',
        'accent' => '#00b86f',
        'surface' => 'linear-gradient(135deg, #ecfdf5 0%, #ffffff 58%, #f4fff9 100%)',
        'description' => 'Manage attendance, leave, salary structures, payroll processing and payslip generation inside one staff operations workspace.',
        'category' => 'Workforce',
        'status' => 'Live Now',
        'href' => 'payroll/index.php',
        'cta' => 'Open Payroll',
        'highlights' => ['Time Tracking', 'Leave Control', 'Payslips', 'Monthly Payroll'],
        'details' => [
            'Track working days, leave status and monthly staff payroll activity.',
            'Generate structured payslips for hospital staff with a consistent audit trail.',
            'Reduce manual spreadsheet dependency across payroll operations.',
        ],
    ],
    [
        'title' => 'Patient Mobile App',
        'icon' => 'phone-fill',
        'accent' => '#f59e0b',
        'surface' => 'linear-gradient(135deg, #fff7ed 0%, #ffffff 58%, #fffbf3 100%)',
        'description' => 'Give patients an installable mobile experience for appointments, bills, reminders and access to hospital-linked records.',
        'category' => 'Patient Engagement',
        'status' => 'Live Now',
        'href' => 'pwa/index.php',
        'cta' => 'Open PWA',
        'highlights' => ['Installable', 'Appointments', 'Reminders', 'Bills & Reports'],
        'details' => [
            'Provide a mobile-first front door for common patient interactions.',
            'Surface bills, reports, appointments and reminders from CHEP data.',
            'Extend hospital convenience beyond the physical visit.',
        ],
    ],
    [
        'title' => 'Smart Triage Engine',
        'icon' => 'activity',
        'accent' => '#d7263d',
        'surface' => 'linear-gradient(135deg, #fff1f2 0%, #ffffff 58%, #fff7f8 100%)',
        'description' => 'Score severity from age, symptoms, vital signs and history to place patients in a clearer emergency priority flow.',
        'category' => 'Critical Intake',
        'status' => 'Live Now',
        'href' => 'triage/index.php',
        'cta' => 'View Triage Flow',
        'highlights' => ['Severity Score', 'Emergency Queue', 'Priority Queue', 'Risk-Aware Intake'],
        'details' => [
            'Structure the first assessment point for high-pressure front-desk workflows.',
            'Move beyond manual urgency judgment with assisted prioritization.',
            'Support faster escalation for unstable or higher-risk presentations.',
        ],
    ],
    [
        'title' => 'ICU / Critical Risk Prediction',
        'icon' => 'clipboard2-pulse-fill',
        'accent' => '#111827',
        'surface' => 'linear-gradient(135deg, #f3f4f6 0%, #ffffff 58%, #f8fafc 100%)',
        'description' => 'Estimate ICU escalation probability with risk percentage, confidence score and early warning alerts for critical-care planning.',
        'category' => 'Predictive Care',
        'status' => 'Live Now',
        'href' => 'icu/index.php',
        'cta' => 'Open ICU Prediction',
        'highlights' => ['Risk %', 'Confidence', 'Early Alerts', 'Escalation Signals'],
        'details' => [
            'Support earlier ICU planning for unstable or deteriorating patients.',
            'Translate clinical indicators into clearer risk-aware action support.',
            'Surface early warning patterns before care pressure intensifies.',
        ],
    ],
    [
        'title' => 'Bed Occupancy Forecasting',
        'icon' => 'bar-chart-line-fill',
        'accent' => '#08a4ef',
        'surface' => 'linear-gradient(135deg, #eff6ff 0%, #ffffff 58%, #f3fbff 100%)',
        'description' => 'Forecast bed demand trends so leadership can plan capacity, reduce overload and align staffing before pressure builds.',
        'category' => 'Operations Intelligence',
        'status' => 'Live Now',
        'href' => 'forecast/index.php',
        'cta' => 'Open Forecasting',
        'highlights' => ['Demand Trend', 'Capacity Planning', 'Overload Risk', 'Resource Planning'],
        'details' => [
            'Turn occupancy data into forward-looking planning signals.',
            'Support proactive decisions instead of reactive bed management.',
            'Highlight likely pressure periods for better operational readiness.',
        ],
    ],
    [
        'title' => 'Health Education Center',
        'icon' => 'book-half',
        'accent' => '#ff4f93',
        'surface' => 'linear-gradient(135deg, #fff1f7 0%, #ffffff 58%, #fff7fb 100%)',
        'description' => 'Create a centralized health knowledge hub with articles, videos, prevention guidance and disease-specific educational resources.',
        'category' => 'Content & Education',
        'status' => 'Live Now',
        'href' => 'education/index.php',
        'cta' => 'Browse Library',
        'highlights' => ['Article CMS', 'Video Library', 'Health Tips', 'Patient Education'],
        'details' => [
            'Strengthen patient communication with reusable educational content.',
            'Organize doctor-authored resources inside the CHEP ecosystem.',
            'Support awareness, prevention and follow-up understanding.',
        ],
    ],
    [
        'title' => 'AI Symptom Checker',
        'icon' => 'robot',
        'accent' => '#f6c500',
        'surface' => 'linear-gradient(135deg, #fff9da 0%, #ffffff 58%, #fffef4 100%)',
        'description' => 'Guide staff through symptom analysis, disease prediction, drug suggestions and heart-risk review inside one structured workflow.',
        'category' => 'Clinical Intelligence',
        'status' => 'Live Now',
        'href' => 'symptom_checker/index.php',
        'cta' => 'Check Symptoms with AI',
        'highlights' => ['Symptom Analysis', 'Disease Prediction', 'Drug Suggestions', 'Heart Risk Assessment'],
        'details' => [
            'Bring structured AI-assisted decision support into the intake workflow.',
            'Combine symptom capture, urgency logic and medicine-aware guidance.',
            'Create a scalable base for future predictive modules.',
        ],
    ],
];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>All Features - CHEP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --page-ink: #162033;
            --page-muted: #607089;
            --page-line: #dde6f0;
            --page-shell: #f7f8fb;
            --hero-dark: #111827;
            --hero-warm: #1e293b;
            --panel-shadow: 0 22px 54px rgba(15, 23, 42, 0.08);
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background:
                radial-gradient(circle at top left, rgba(255, 224, 130, 0.18), transparent 24%),
                radial-gradient(circle at top right, rgba(59, 130, 246, 0.12), transparent 28%),
                linear-gradient(180deg, #fffdf7 0%, var(--page-shell) 42%, #f9fafb 100%);
            color: var(--page-ink);
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
        }

        .page-shell {
            max-width: 1380px;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 8px;
        }

        .brand-link {
            text-decoration: none;
            color: var(--page-ink);
            font-size: 2rem;
            font-weight: 800;
            letter-spacing: -0.03em;
        }

        .hero {
            position: relative;
            overflow: hidden;
            border-radius: 36px;
            padding: 42px;
            background:
                radial-gradient(circle at 80% 20%, rgba(255,255,255,0.18), transparent 20%),
                linear-gradient(135deg, var(--hero-dark) 0%, var(--hero-warm) 58%, #334155 100%);
            color: #fff;
            box-shadow: 0 30px 80px rgba(15, 23, 42, 0.22);
        }

        .hero::after {
            content: "";
            position: absolute;
            width: 260px;
            height: 260px;
            right: -80px;
            top: -60px;
            border-radius: 50%;
            background: rgba(255,255,255,0.08);
        }

        .hero-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            border-radius: 999px;
            background: rgba(255,255,255,0.08);
            border: 1px solid rgba(255,255,255,0.14);
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            font-weight: 700;
            margin-bottom: 18px;
        }

        .hero-title {
            font-size: clamp(2.4rem, 5vw, 4.3rem);
            line-height: 0.95;
            letter-spacing: -0.05em;
            font-weight: 900;
            max-width: 860px;
            margin-bottom: 18px;
        }

        .hero-copy {
            font-size: 1.1rem;
            line-height: 1.75;
            color: rgba(255,255,255,0.82);
            max-width: 840px;
            margin-bottom: 0;
        }

        .hero-stat-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-top: 28px;
        }

        .hero-stat {
            border-radius: 22px;
            background: rgba(255,255,255,0.08);
            border: 1px solid rgba(255,255,255,0.14);
            padding: 18px;
            backdrop-filter: blur(6px);
        }

        .hero-stat .label {
            color: rgba(255,255,255,0.7);
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
        }

        .hero-stat .value {
            font-size: 2rem;
            font-weight: 800;
            margin-top: 6px;
        }

        .section-head {
            display: flex;
            align-items: end;
            justify-content: space-between;
            gap: 16px;
            margin: 34px 0 22px;
        }

        .section-title {
            font-size: clamp(1.8rem, 3vw, 2.5rem);
            line-height: 1;
            font-weight: 900;
            letter-spacing: -0.04em;
            margin: 0;
        }

        .section-copy {
            color: var(--page-muted);
            margin: 0;
            max-width: 760px;
        }

        .feature-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 24px;
        }

        .feature-card {
            position: relative;
            overflow: hidden;
            min-height: 100%;
            border-radius: 30px;
            border: 1px solid var(--page-line);
            box-shadow: var(--panel-shadow);
            background: #fff;
        }

        .feature-inner {
            display: flex;
            flex-direction: column;
            height: 100%;
            padding: 28px;
        }

        .feature-topline {
            display: flex;
            align-items: start;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 18px;
        }

        .feature-icon-wrap {
            width: 68px;
            height: 68px;
            flex: 0 0 68px;
            border-radius: 22px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 1px solid rgba(15, 23, 42, 0.08);
            background: rgba(255,255,255,0.82);
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.7);
            font-size: 1.7rem;
        }

        .feature-status {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            border-radius: 999px;
            background: rgba(255,255,255,0.9);
            border: 1px solid rgba(15,23,42,0.08);
            color: #334155;
            font-size: 0.82rem;
            font-weight: 700;
        }

        .feature-category {
            text-transform: uppercase;
            letter-spacing: 0.08em;
            font-size: 0.78rem;
            font-weight: 800;
            color: #64748b;
            margin-bottom: 10px;
        }

        .feature-title {
            font-size: 2rem;
            line-height: 0.96;
            letter-spacing: -0.04em;
            font-weight: 900;
            margin-bottom: 14px;
        }

        .feature-description {
            color: #526176;
            line-height: 1.75;
            margin-bottom: 18px;
        }

        .highlight-cloud {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 18px;
        }

        .highlight-chip {
            display: inline-flex;
            align-items: center;
            padding: 7px 11px;
            border-radius: 999px;
            background: rgba(255,255,255,0.85);
            border: 1px solid rgba(15,23,42,0.08);
            font-size: 0.82rem;
            color: #475569;
            font-weight: 700;
        }

        .detail-list {
            list-style: none;
            padding: 0;
            margin: 0 0 20px;
            display: grid;
            gap: 10px;
        }

        .detail-list li {
            display: flex;
            align-items: start;
            gap: 10px;
            color: #425466;
            line-height: 1.55;
        }

        .detail-list li i {
            color: currentColor;
            margin-top: 2px;
        }

        .feature-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            margin-top: auto;
            padding-top: 18px;
            border-top: 1px solid rgba(15, 23, 42, 0.08);
        }

        .feature-index {
            color: #64748b;
            font-size: 0.86rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.1em;
        }

        .feature-cta {
            border: none;
            border-radius: 999px;
            padding: 12px 18px;
            font-weight: 800;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: #111827;
            transition: transform 0.2s ease, box-shadow 0.2s ease, opacity 0.2s ease;
            box-shadow: 0 14px 28px rgba(15, 23, 42, 0.1);
        }

        .feature-cta:hover {
            transform: translateY(-1px);
            opacity: 0.95;
        }

        @media (max-width: 1199px) {
            .hero-stat-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .feature-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 767px) {
            .topbar,
            .section-head,
            .feature-footer {
                flex-direction: column;
                align-items: start;
            }

            .hero {
                padding: 28px 22px;
                border-radius: 28px;
            }

            .hero-stat-grid {
                grid-template-columns: 1fr;
            }

            .feature-inner {
                padding: 22px;
            }

            .feature-title {
                font-size: 1.7rem;
            }
        }
    </style>
</head>
<body>
<div class="container page-shell py-1 py-lg-2">
    <div class="topbar">
        <a href="index.php" class="brand-link">
            <i class="bi bi-hospital me-2"></i>CHEP
        </a>
        <a href="index.php" class="btn btn-outline-dark btn-lg rounded-pill px-4">
            <i class="bi bi-arrow-left me-2"></i>Back to Home
        </a>
    </div>

    <section class="hero">
        <div class="hero-eyebrow">
            <i class="bi bi-stars"></i>CHEP Feature Showcase
        </div>
        <h1 class="hero-title">All Features, Presented Like A Product Platform</h1>
        <p class="hero-copy">
            This page is built to be your expandable feature directory. It highlights every current module with stronger presentation, cleaner hierarchy and enough room to keep growing as CHEP gains more advanced products.
        </p>
        <div class="hero-stat-grid">
            <div class="hero-stat">
                <div class="label">Total Features</div>
                <div class="value"><?= count($features) ?></div>
            </div>
            <div class="hero-stat">
                <div class="label">Live Modules</div>
                <div class="value"><?= count($features) ?></div>
            </div>
            <div class="hero-stat">
                <div class="label">Open Directory</div>
                <div class="value">8 Cards</div>
            </div>
            <div class="hero-stat">
                <div class="label">Scalable Directory</div>
                <div class="value">Ready</div>
            </div>
        </div>
    </section>

    <div class="section-head">
        <div>
            <h2 class="section-title">Feature Directory</h2>
        </div>
    </div>

    <div class="feature-grid">
        <?php foreach ($features as $index => $feature): ?>
            <article class="feature-card" style="background: <?= htmlspecialchars($feature['surface']) ?>;">
                <div class="feature-inner">
                    <div class="feature-topline">
                        <div class="feature-icon-wrap">
                            <i class="bi bi-<?= htmlspecialchars($feature['icon']) ?>" style="color: <?= htmlspecialchars($feature['accent']) ?>;"></i>
                        </div>
                        <span class="feature-status">
                            <i class="bi bi-lightning-charge-fill" style="color: <?= htmlspecialchars($feature['accent']) ?>;"></i><?= htmlspecialchars($feature['status']) ?>
                        </span>
                    </div>

                    <div class="feature-category"><?= htmlspecialchars($feature['category']) ?></div>
                    <h3 class="feature-title"><?= htmlspecialchars($feature['title']) ?></h3>
                    <p class="feature-description"><?= htmlspecialchars($feature['description']) ?></p>

                    <div class="highlight-cloud">
                        <?php foreach ($feature['highlights'] as $highlight): ?>
                            <span class="highlight-chip"><?= htmlspecialchars($highlight) ?></span>
                        <?php endforeach; ?>
                    </div>

                    <ul class="detail-list">
                        <?php foreach ($feature['details'] as $detail): ?>
                            <li>
                                <i class="bi bi-check-circle-fill" style="color: <?= htmlspecialchars($feature['accent']) ?>;"></i>
                                <span><?= htmlspecialchars($detail) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <div class="feature-footer">
                        <div class="feature-index">Feature <?= str_pad((string)($index + 1), 2, '0', STR_PAD_LEFT) ?></div>
                        <a href="<?= htmlspecialchars($feature['href']) ?>" class="feature-cta" style="background: <?= htmlspecialchars($feature['accent']) ?>; color: <?= $feature['accent'] === '#f6c500' ? '#3f3000' : '#ffffff' ?>;">
                            <i class="bi bi-arrow-right-circle"></i><?= htmlspecialchars($feature['cta']) ?>
                        </a>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

</div>
</body>
</html>
