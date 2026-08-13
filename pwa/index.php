<?php
require_once __DIR__ . '/../config.php';
date_default_timezone_set('Asia/Kolkata');

$conn->query("
    CREATE TABLE IF NOT EXISTS patient_reminders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        patient_id INT NOT NULL,
        title VARCHAR(150) NOT NULL,
        category ENUM('medicine','appointment','test','wellness','custom') DEFAULT 'custom',
        reminder_date DATE NOT NULL,
        reminder_time TIME NOT NULL,
        notes TEXT NULL,
        status ENUM('active','done') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_patient_reminders_patient (patient_id),
        INDEX idx_patient_reminders_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$conn->query("
    CREATE TABLE IF NOT EXISTS patient_health_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        patient_id INT NOT NULL,
        log_date DATE NOT NULL,
        systolic_bp SMALLINT NULL,
        diastolic_bp SMALLINT NULL,
        pulse SMALLINT NULL,
        blood_sugar DECIMAL(6,2) NULL,
        weight DECIMAL(6,2) NULL,
        temperature DECIMAL(4,1) NULL,
        symptoms TEXT NULL,
        notes TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_patient_health_logs_patient (patient_id),
        INDEX idx_patient_health_logs_date (log_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$conn->query("
    CREATE TABLE IF NOT EXISTS patient_pwa_preferences (
        id INT AUTO_INCREMENT PRIMARY KEY,
        patient_id INT NOT NULL,
        notification_opt_in TINYINT(1) DEFAULT 0,
        reminder_channel ENUM('browser','dashboard','both') DEFAULT 'dashboard',
        reminder_lead_minutes INT DEFAULT 30,
        theme_mode ENUM('light','system') DEFAULT 'light',
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_patient_prefs (patient_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

function pwa_flash(?string $message, string $type = 'success'): void
{
    if ($message !== null && $message !== '') {
        $_SESSION['pwa_flash'] = ['message' => $message, 'type' => $type];
    }
}

function pwa_redirect(string $query = ''): void
{
    $target = 'index.php' . ($query !== '' ? '?' . $query : '');
    header('Location: ' . $target);
    exit;
}

function pwa_status_class(string $status): string
{
    return match ($status) {
        'confirmed', 'paid', 'completed', 'done', 'active', 'dispensed' => 'success',
        'pending' => 'warning',
        'cancelled', 'rejected' => 'danger',
        default => 'secondary',
    };
}

function pwa_money(float $amount): string
{
    return 'Rs ' . number_format($amount, 2);
}

function pwa_active(string $activeTab, string $tab): string
{
    return $activeTab === $tab ? ' active' : '';
}

function pwa_trimmed(?string $value, string $fallback = '-'): string
{
    $value = trim((string)$value);
    return $value !== '' ? $value : $fallback;
}

if (isset($_GET['logout'])) {
    unset($_SESSION['pwa_patient_id']);
    pwa_flash('You have been signed out.', 'info');
    pwa_redirect();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'login') {
        $identifier = trim($_POST['identifier'] ?? '');
        $dob = trim($_POST['dob'] ?? '');

        $stmt = $conn->prepare("SELECT id FROM patients WHERE (id = ? OR contact = ?) AND dob = ? LIMIT 1");
        $stmt->bind_param('sss', $identifier, $identifier, $dob);
        $stmt->execute();
        $patientRow = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($patientRow) {
            $_SESSION['pwa_patient_id'] = (int)$patientRow['id'];
            pwa_flash('Welcome back. Your patient workspace is ready.');
            pwa_redirect();
        }

        pwa_flash('Invalid patient ID or mobile number with date of birth.', 'danger');
        pwa_redirect();
    }

    if (!isset($_SESSION['pwa_patient_id'])) {
        pwa_flash('Please log in to continue.', 'warning');
        pwa_redirect();
    }

    $patientId = (int)$_SESSION['pwa_patient_id'];

    if ($action === 'book_appointment') {
        $doctorId = (int)($_POST['doctor_id'] ?? 0);
        $appointmentDate = trim($_POST['appointment_date'] ?? '');
        $timeSlot = trim($_POST['time_slot'] ?? '');
        $reason = trim($_POST['reason'] ?? '');

        if ($doctorId > 0 && $appointmentDate !== '' && $timeSlot !== '') {
            $stmt = $conn->prepare("
                INSERT INTO appointments (patient_id, doctor_id, date, time_slot, problem, status, created_at)
                VALUES (?, ?, ?, ?, ?, 'confirmed', NOW())
            ");
            $stmt->bind_param('iisss', $patientId, $doctorId, $appointmentDate, $timeSlot, $reason);
            $ok = $stmt->execute();
            $stmt->close();

            pwa_flash($ok ? 'Appointment booked successfully.' : 'Unable to book the appointment right now.', $ok ? 'success' : 'danger');
            pwa_redirect('tab=appointments');
        }

        pwa_flash('Doctor, appointment date and time slot are required.', 'warning');
        pwa_redirect('tab=appointments');
    }

    if ($action === 'add_reminder') {
        $title = trim($_POST['title'] ?? '');
        $category = $_POST['category'] ?? 'custom';
        $reminderDate = trim($_POST['reminder_date'] ?? '');
        $reminderTime = trim($_POST['reminder_time'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        $allowedCategories = ['medicine', 'appointment', 'test', 'wellness', 'custom'];
        if (!in_array($category, $allowedCategories, true)) {
            $category = 'custom';
        }

        if ($title !== '' && $reminderDate !== '' && $reminderTime !== '') {
            $stmt = $conn->prepare("
                INSERT INTO patient_reminders (patient_id, title, category, reminder_date, reminder_time, notes)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('isssss', $patientId, $title, $category, $reminderDate, $reminderTime, $notes);
            $ok = $stmt->execute();
            $stmt->close();

            pwa_flash($ok ? 'Reminder saved.' : 'Unable to save reminder.', $ok ? 'success' : 'danger');
            pwa_redirect('tab=reminders');
        }

        pwa_flash('Reminder title, date and time are required.', 'warning');
        pwa_redirect('tab=reminders');
    }

    if ($action === 'toggle_reminder') {
        $reminderId = (int)($_POST['reminder_id'] ?? 0);
        $nextStatus = ($_POST['next_status'] ?? '') === 'done' ? 'done' : 'active';
        $stmt = $conn->prepare("UPDATE patient_reminders SET status = ? WHERE id = ? AND patient_id = ?");
        $stmt->bind_param('sii', $nextStatus, $reminderId, $patientId);
        $stmt->execute();
        $stmt->close();
        pwa_flash('Reminder updated.');
        pwa_redirect('tab=reminders');
    }

    if ($action === 'delete_reminder') {
        $reminderId = (int)($_POST['reminder_id'] ?? 0);
        $stmt = $conn->prepare("DELETE FROM patient_reminders WHERE id = ? AND patient_id = ?");
        $stmt->bind_param('ii', $reminderId, $patientId);
        $stmt->execute();
        $stmt->close();
        pwa_flash('Reminder removed.', 'info');
        pwa_redirect('tab=reminders');
    }

    if ($action === 'log_health') {
        $logDate = trim($_POST['log_date'] ?? date('Y-m-d'));
        $systolic = $_POST['systolic_bp'] !== '' ? (int)$_POST['systolic_bp'] : null;
        $diastolic = $_POST['diastolic_bp'] !== '' ? (int)$_POST['diastolic_bp'] : null;
        $pulse = $_POST['pulse'] !== '' ? (int)$_POST['pulse'] : null;
        $sugar = $_POST['blood_sugar'] !== '' ? (float)$_POST['blood_sugar'] : null;
        $weight = $_POST['weight'] !== '' ? (float)$_POST['weight'] : null;
        $temperature = $_POST['temperature'] !== '' ? (float)$_POST['temperature'] : null;
        $symptoms = trim($_POST['symptoms'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        $stmt = $conn->prepare("
            INSERT INTO patient_health_logs (
                patient_id, log_date, systolic_bp, diastolic_bp, pulse, blood_sugar, weight, temperature, symptoms, notes
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param('isiiidddss', $patientId, $logDate, $systolic, $diastolic, $pulse, $sugar, $weight, $temperature, $symptoms, $notes);
        $ok = $stmt->execute();
        $stmt->close();

        pwa_flash($ok ? 'Health log saved.' : 'Unable to save health log.', $ok ? 'success' : 'danger');
        pwa_redirect('tab=health');
    }

    if ($action === 'save_preferences') {
        $notificationOptIn = isset($_POST['notification_opt_in']) ? 1 : 0;
        $reminderChannel = $_POST['reminder_channel'] ?? 'dashboard';
        $leadMinutes = max(0, (int)($_POST['reminder_lead_minutes'] ?? 30));
        $themeMode = $_POST['theme_mode'] ?? 'light';
        $allowedChannels = ['browser', 'dashboard', 'both'];
        $allowedThemes = ['light', 'system'];
        if (!in_array($reminderChannel, $allowedChannels, true)) {
            $reminderChannel = 'dashboard';
        }
        if (!in_array($themeMode, $allowedThemes, true)) {
            $themeMode = 'light';
        }

        $stmt = $conn->prepare("
            INSERT INTO patient_pwa_preferences (patient_id, notification_opt_in, reminder_channel, reminder_lead_minutes, theme_mode)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                notification_opt_in = VALUES(notification_opt_in),
                reminder_channel = VALUES(reminder_channel),
                reminder_lead_minutes = VALUES(reminder_lead_minutes),
                theme_mode = VALUES(theme_mode)
        ");
        $stmt->bind_param('iisis', $patientId, $notificationOptIn, $reminderChannel, $leadMinutes, $themeMode);
        $ok = $stmt->execute();
        $stmt->close();

        pwa_flash($ok ? 'Preferences updated.' : 'Unable to save preferences.', $ok ? 'success' : 'danger');
        pwa_redirect('tab=profile');
    }
}

$flash = $_SESSION['pwa_flash'] ?? null;
unset($_SESSION['pwa_flash']);

$activeTab = $_GET['tab'] ?? 'overview';
$validTabs = ['overview', 'appointments', 'prescriptions', 'reports', 'billing', 'reminders', 'health', 'profile'];
if (!in_array($activeTab, $validTabs, true)) {
    $activeTab = 'overview';
}

$patient = null;
$stats = [
    'upcoming' => 0,
    'pending_bills' => 0,
    'reports' => 0,
    'active_reminders' => 0,
    'prescriptions' => 0,
    'telemedicine' => 0,
];
$appointments = [];
$appointmentsByStatus = ['confirmed' => 0, 'completed' => 0, 'cancelled' => 0];
$bills = [];
$reports = [];
$prescriptions = [];
$prescriptionItems = [];
$reminders = [];
$healthLogs = [];
$telemedicineVisits = [];
$doctors = [];
$nextAppointment = null;
$careTimeline = [];
$latestHealthLog = null;
$preferences = [
    'notification_opt_in' => 0,
    'reminder_channel' => 'dashboard',
    'reminder_lead_minutes' => 30,
    'theme_mode' => 'light',
];
$financialSummary = ['total' => 0.0, 'pending' => 0.0, 'paid' => 0.0];
$reportSummary = ['completed' => 0, 'pending' => 0, 'urgent' => 0];
$adherenceSummary = ['active' => 0, 'done' => 0];

if (isset($_SESSION['pwa_patient_id'])) {
    $patientId = (int)$_SESSION['pwa_patient_id'];

    $stmt = $conn->prepare("SELECT * FROM patients WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $patientId);
    $stmt->execute();
    $patient = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$patient) {
        unset($_SESSION['pwa_patient_id']);
        pwa_flash('Patient session expired. Please log in again.', 'warning');
        pwa_redirect();
    }

    $stats['upcoming'] = (int)$conn->query("SELECT COUNT(*) FROM appointments WHERE patient_id = {$patientId} AND date >= CURDATE() AND status = 'confirmed'")->fetch_row()[0];
    $stats['pending_bills'] = (int)$conn->query("SELECT COUNT(*) FROM bills WHERE patient_id = {$patientId} AND status = 'pending'")->fetch_row()[0];
    $stats['reports'] = (int)$conn->query("SELECT COUNT(*) FROM lab_tests WHERE patient_id = {$patientId}")->fetch_row()[0];
    $stats['active_reminders'] = (int)$conn->query("SELECT COUNT(*) FROM patient_reminders WHERE patient_id = {$patientId} AND status = 'active'")->fetch_row()[0];
    $stats['prescriptions'] = (int)$conn->query("SELECT COUNT(*) FROM prescriptions WHERE patient_id = {$patientId}")->fetch_row()[0];
    $stats['telemedicine'] = (int)$conn->query("SELECT COUNT(*) FROM telemedicine_appointments WHERE patient_id = {$patientId}")->fetch_row()[0];

    $appointmentResult = $conn->query("
        SELECT a.*, u.name AS doctor_name, u.specialization
        FROM appointments a
        LEFT JOIN users u ON u.id = a.doctor_id
        WHERE a.patient_id = {$patientId}
        ORDER BY a.date DESC, a.time_slot DESC
        LIMIT 20
    ");
    while ($row = $appointmentResult->fetch_assoc()) {
        $appointments[] = $row;
        if (isset($appointmentsByStatus[$row['status']])) {
            $appointmentsByStatus[$row['status']]++;
        }
    }

    foreach (array_reverse($appointments) as $row) {
        if ($row['status'] === 'confirmed' && $row['date'] >= date('Y-m-d')) {
            $nextAppointment = $row;
            break;
        }
    }

    $billResult = $conn->query("
        SELECT *
        FROM bills
        WHERE patient_id = {$patientId}
        ORDER BY created_at DESC
        LIMIT 12
    ");
    while ($row = $billResult->fetch_assoc()) {
        $bills[] = $row;
        $financialSummary['total'] += (float)$row['total_amount'];
        if ($row['status'] === 'pending') {
            $financialSummary['pending'] += (float)$row['total_amount'];
        } else {
            $financialSummary['paid'] += (float)$row['total_amount'];
        }
    }

    $reportResult = $conn->query("
        SELECT lt.*, u.name AS doctor_name
        FROM lab_tests lt
        LEFT JOIN users u ON u.id = lt.doctor_id
        WHERE lt.patient_id = {$patientId}
        ORDER BY COALESCE(lt.completed_at, lt.request_date) DESC
        LIMIT 12
    ");
    while ($row = $reportResult->fetch_assoc()) {
        $reports[] = $row;
        if ($row['status'] === 'completed') {
            $reportSummary['completed']++;
        } else {
            $reportSummary['pending']++;
        }
        if (($row['priority'] ?? 'normal') === 'urgent') {
            $reportSummary['urgent']++;
        }
    }

    $prescriptionResult = $conn->query("
        SELECT p.*, u.name AS doctor_name, u.specialization
        FROM prescriptions p
        LEFT JOIN users u ON u.id = p.doctor_id
        WHERE p.patient_id = {$patientId}
        ORDER BY p.created_at DESC
        LIMIT 10
    ");
    while ($row = $prescriptionResult->fetch_assoc()) {
        $prescriptions[] = $row;
        $prescriptionId = (int)$row['id'];
        $itemRows = [];
        $itemResult = $conn->query("
            SELECT medicine_name, dosage, frequency, duration
            FROM prescription_items
            WHERE prescription_id = {$prescriptionId}
            ORDER BY id ASC
        ");
        while ($item = $itemResult->fetch_assoc()) {
            $itemRows[] = $item;
        }
        $prescriptionItems[$prescriptionId] = $itemRows;
    }

    $reminderResult = $conn->query("
        SELECT *
        FROM patient_reminders
        WHERE patient_id = {$patientId}
        ORDER BY reminder_date ASC, reminder_time ASC
        LIMIT 25
    ");
    while ($row = $reminderResult->fetch_assoc()) {
        $reminders[] = $row;
        if ($row['status'] === 'active') {
            $adherenceSummary['active']++;
        } else {
            $adherenceSummary['done']++;
        }
    }

    $healthResult = $conn->query("
        SELECT *
        FROM patient_health_logs
        WHERE patient_id = {$patientId}
        ORDER BY log_date DESC, id DESC
        LIMIT 12
    ");
    while ($row = $healthResult->fetch_assoc()) {
        $healthLogs[] = $row;
    }
    $latestHealthLog = $healthLogs[0] ?? null;

    $telemedicineResult = $conn->query("
        SELECT t.*, u.name AS doctor_name, u.specialization
        FROM telemedicine_appointments t
        LEFT JOIN users u ON u.id = t.doctor_id
        WHERE t.patient_id = {$patientId}
        ORDER BY t.schedule_date DESC
        LIMIT 6
    ");
    while ($row = $telemedicineResult->fetch_assoc()) {
        $telemedicineVisits[] = $row;
    }

    $prefResult = $conn->query("
        SELECT *
        FROM patient_pwa_preferences
        WHERE patient_id = {$patientId}
        LIMIT 1
    ");
    if ($prefResult && $prefResult->num_rows > 0) {
        $preferences = array_merge($preferences, $prefResult->fetch_assoc());
    }

    foreach (array_slice($appointments, 0, 4) as $appointment) {
        $careTimeline[] = [
            'title' => 'Appointment ' . ucfirst($appointment['status']),
            'meta' => date('d M Y', strtotime($appointment['date'])) . ' at ' . $appointment['time_slot'],
            'detail' => 'Dr. ' . pwa_trimmed($appointment['doctor_name'], 'Doctor') . (!empty($appointment['problem']) ? ' � ' . $appointment['problem'] : ''),
        ];
    }
    foreach (array_slice($reports, 0, 2) as $report) {
        $careTimeline[] = [
            'title' => 'Lab Test ' . ucfirst($report['status']),
            'meta' => date('d M Y', strtotime($report['completed_at'] ?: $report['request_date'])),
            'detail' => pwa_trimmed($report['test_name']) . ' � ' . pwa_trimmed($report['doctor_name'], 'Doctor'),
        ];
    }
    foreach (array_slice($reminders, 0, 2) as $reminder) {
        $careTimeline[] = [
            'title' => ucfirst($reminder['category']) . ' Reminder',
            'meta' => date('d M Y', strtotime($reminder['reminder_date'])) . ' at ' . date('h:i A', strtotime($reminder['reminder_time'])),
            'detail' => $reminder['title'],
        ];
    }
}

$doctorResult = $conn->query("
    SELECT id, name, specialization
    FROM users
    WHERE role = 'doctor' AND status = 'active'
    ORDER BY name ASC
");
while ($row = $doctorResult->fetch_assoc()) {
    $doctors[] = $row;
}

$appVersion = '3.0.0';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#f59e0b">
    <meta name="description" content="Advanced CHEP patient app for appointments, telemedicine, prescriptions, reports, billing, reminders and health tracking.">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="CHEP Patient App">
    <title>CHEP Patient App</title>
    <link rel="manifest" href="manifest.json">
    <link rel="icon" href="img/icon.svg">
    <link rel="apple-touch-icon" href="img/icon.svg">
    <link rel="stylesheet" href="app.css?v=<?= $appVersion ?>">
</head>
<body data-theme="<?= htmlspecialchars($preferences['theme_mode']) ?>">
    <div class="install-banner" id="installBanner" hidden>
        <div>
            <strong>Install CHEP Patient App</strong>
            <p>Add this workspace to the home screen for instant patient access.</p>
        </div>
        <div class="install-actions">
            <button type="button" class="ghost-button" id="dismissInstall">Later</button>
            <button type="button" class="primary-button small-button" id="installAppBtn">Install</button>
        </div>
    </div>

    <header class="app-header">
        <div class="brand">
            <div class="brand-mark">+</div>
            <div>
                <p class="eyebrow">CHEP</p>
                <h1><i class="bi bi-phone-fill me-2"></i>Patient App</h1>
            </div>
        </div>
        <div class="header-actions">
            <button type="button" class="icon-button" id="refreshApp" title="Refresh"><i class="bi bi-arrow-clockwise"></i></button>
            <?php if ($patient): ?>
                <span class="mini-chip">Patient #<?= str_pad((string)$patient['id'], 4, '0', STR_PAD_LEFT) ?></span>
                <a class="ghost-button" href="?logout=1"><i class="bi bi-box-arrow-right me-2"></i>Logout</a>
            <?php else: ?>
                <a class="ghost-button" href="../index.php"><i class="bi bi-house-door me-2"></i>Home</a>
            <?php endif; ?>
        </div>
    </header>

    <main class="app-shell">
        <?php if ($flash): ?>
            <div class="flash flash-<?= htmlspecialchars($flash['type']) ?>">
                <?= htmlspecialchars($flash['message']) ?>
            </div>
        <?php endif; ?>

        <?php if (!$patient): ?>
            <section class="hero-card">
                <div class="hero-copy">
                    <p class="eyebrow accent">Advanced Patient Access</p>
                    <h2>Appointments, telemedicine, prescriptions, reports, billing, reminders and health tracking in one app.</h2>
                    <p>Use your patient record to open a full mobile workspace connected directly to CHEP data.</p>
                </div>
                <div class="badge-row">
                    <span class="chip chip-amber">Installable</span>
                    <span class="chip chip-sky">Telemedicine</span>
                    <span class="chip chip-green">Prescriptions</span>
                    <span class="chip chip-red">Billing</span>
                    <span class="chip chip-slate">Health Logs</span>
                </div>
            </section>

            <section class="dual-grid">
                <article class="panel">
                    <div class="panel-heading">
                        <h3><i class="bi bi-shield-lock me-2"></i>Secure Patient Sign In</h3>
                        <p>Use patient ID or mobile number with date of birth.</p>
                    </div>
                    <form method="post" class="form-grid">
                        <input type="hidden" name="action" value="login">
                        <label>
                            <span>Patient ID or Mobile Number</span>
                            <input type="text" name="identifier" required placeholder="Enter patient ID or contact number">
                        </label>
                        <label>
                            <span>Date of Birth</span>
                            <input type="date" name="dob" required>
                        </label>
                        <button type="submit" class="primary-button"><i class="bi bi-phone-fill me-2"></i>Open Patient App</button>
                    </form>
                </article>

                <article class="panel">
                    <div class="panel-heading">
                        <h3><i class="bi bi-grid-3x3-gap me-2"></i>What This PWA Includes</h3>
                    </div>
                    <div class="feature-grid">
                        <div class="feature-card"><strong>Appointments</strong><p>Book and track visits with live hospital doctors.</p></div>
                        <div class="feature-card"><strong>Telemedicine</strong><p>See recent online consultations linked to your patient record.</p></div>
                        <div class="feature-card"><strong>Medication</strong><p>Review prescriptions and turn medicines into reminders.</p></div>
                        <div class="feature-card"><strong>Billing</strong><p>Monitor pending amounts and printable invoices.</p></div>
                        <div class="feature-card"><strong>Reports</strong><p>Open report files and track pending tests.</p></div>
                        <div class="feature-card"><strong>Health Journal</strong><p>Log BP, sugar, pulse, weight and symptoms over time.</p></div>
                    </div>
                </article>
            </section>
        <?php else: ?>
            <section class="hero-card dashboard-hero">
                <div class="hero-copy">
                    <p class="eyebrow accent">Patient Workspace</p>
                    <h2><?= htmlspecialchars($patient['name']) ?></h2>
                    <p>
                        <?= htmlspecialchars($patient['contact'] ?: 'No contact saved') ?>
                        <?= !empty($patient['city']) ? ' � ' . htmlspecialchars($patient['city']) : '' ?>
                        <?= !empty($patient['blood_group']) ? ' � Blood ' . htmlspecialchars($patient['blood_group']) : '' ?>
                    </p>
                    <?php if ($nextAppointment): ?>
                        <div class="next-appointment">
                            <strong>Next visit</strong>
                            <span><?= date('d M Y', strtotime($nextAppointment['date'])) ?> at <?= htmlspecialchars($nextAppointment['time_slot']) ?> with Dr. <?= htmlspecialchars($nextAppointment['doctor_name'] ?? 'Assigned Doctor') ?></span>
                        </div>
                    <?php else: ?>
                        <div class="next-appointment">
                            <strong>No upcoming appointment</strong>
                            <span>Use the appointment planner below to schedule the next consultation.</span>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="stats-grid">
                    <article class="stat-card"><span>Upcoming</span><strong><?= $stats['upcoming'] ?></strong></article>
                    <article class="stat-card"><span>Prescriptions</span><strong><?= $stats['prescriptions'] ?></strong></article>
                    <article class="stat-card"><span>Reports</span><strong><?= $stats['reports'] ?></strong></article>
                    <article class="stat-card"><span>Pending Bills</span><strong><?= $stats['pending_bills'] ?></strong></article>
                    <article class="stat-card"><span>Active Reminders</span><strong><?= $stats['active_reminders'] ?></strong></article>
                    <article class="stat-card"><span>Telemedicine</span><strong><?= $stats['telemedicine'] ?></strong></article>
                </div>
            </section>

            <nav class="tab-nav" aria-label="Patient sections">
                <a class="tab-link<?= pwa_active($activeTab, 'overview') ?>" href="?tab=overview">Overview</a>
                <a class="tab-link<?= pwa_active($activeTab, 'appointments') ?>" href="?tab=appointments">Appointments</a>
                <a class="tab-link<?= pwa_active($activeTab, 'prescriptions') ?>" href="?tab=prescriptions">Prescriptions</a>
                <a class="tab-link<?= pwa_active($activeTab, 'reports') ?>" href="?tab=reports">Reports</a>
                <a class="tab-link<?= pwa_active($activeTab, 'billing') ?>" href="?tab=billing">Billing</a>
                <a class="tab-link<?= pwa_active($activeTab, 'reminders') ?>" href="?tab=reminders">Reminders</a>
                <a class="tab-link<?= pwa_active($activeTab, 'health') ?>" href="?tab=health">Health</a>
                <a class="tab-link<?= pwa_active($activeTab, 'profile') ?>" href="?tab=profile">Profile</a>
            </nav>

            <section class="section-stack<?= pwa_active($activeTab, 'overview') ?>">
                <div class="triple-grid">
                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-heart-pulse me-2"></i>Care Summary</h3>
                            <p>Live view of appointments, medication, tests and dues.</p>
                        </div>
                        <div class="metric-list">
                            <div><span>Confirmed Appointments</span><strong><?= $appointmentsByStatus['confirmed'] ?></strong></div>
                            <div><span>Completed Appointments</span><strong><?= $appointmentsByStatus['completed'] ?></strong></div>
                            <div><span>Pending Test Reports</span><strong><?= $reportSummary['pending'] ?></strong></div>
                            <div><span>Urgent Test Requests</span><strong><?= $reportSummary['urgent'] ?></strong></div>
                            <div><span>Reminder Completion</span><strong><?= $adherenceSummary['done'] ?></strong></div>
                            <div><span>Outstanding Bills</span><strong><?= pwa_money($financialSummary['pending']) ?></strong></div>
                        </div>
                    </article>

                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-camera-video me-2"></i>Recent Telemedicine</h3>
                            <p>Linked video consultations already recorded in CHEP.</p>
                        </div>
                        <div class="list-stack">
                            <?php if ($telemedicineVisits): ?>
                                <?php foreach ($telemedicineVisits as $visit): ?>
                                    <article class="list-card compact">
                                        <strong><?= date('d M Y, h:i A', strtotime($visit['schedule_date'])) ?></strong>
                                        <span>Dr. <?= htmlspecialchars($visit['doctor_name'] ?? 'Doctor') ?><?= !empty($visit['specialization']) ? ' � ' . htmlspecialchars($visit['specialization']) : '' ?></span>
                                        <small>Meeting ID <?= htmlspecialchars($visit['meeting_id']) ?> � <?= ucfirst($visit['status']) ?></small>
                                    </article>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="empty-note">No telemedicine visits found.</p>
                            <?php endif; ?>
                        </div>
                    </article>

                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-activity me-2"></i>Health Snapshot</h3>
                            <p>Most recent self-recorded vitals.</p>
                        </div>
                        <?php if ($latestHealthLog): ?>
                            <div class="snapshot-grid">
                                <div><span>Blood Pressure</span><strong><?= $latestHealthLog['systolic_bp'] ?: '-' ?>/<?= $latestHealthLog['diastolic_bp'] ?: '-' ?></strong></div>
                                <div><span>Pulse</span><strong><?= $latestHealthLog['pulse'] ?: '-' ?></strong></div>
                                <div><span>Sugar</span><strong><?= $latestHealthLog['blood_sugar'] ?: '-' ?></strong></div>
                                <div><span>Weight</span><strong><?= $latestHealthLog['weight'] ?: '-' ?></strong></div>
                            </div>
                            <p class="health-note"><?= !empty($latestHealthLog['symptoms']) ? htmlspecialchars($latestHealthLog['symptoms']) : 'No symptoms recorded.' ?></p>
                        <?php else: ?>
                            <p class="empty-note">No health logs added yet.</p>
                        <?php endif; ?>
                    </article>
                </div>

                <div class="dual-grid">
                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-clock-history me-2"></i>Care Timeline</h3>
                            <p>Latest care events across appointments, tests and reminders.</p>
                        </div>
                        <div class="timeline">
                            <?php if ($careTimeline): ?>
                                <?php foreach ($careTimeline as $event): ?>
                                    <div class="timeline-item">
                                        <strong><?= htmlspecialchars($event['title']) ?></strong>
                                        <span><?= htmlspecialchars($event['meta']) ?></span>
                                        <small><?= htmlspecialchars($event['detail']) ?></small>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="empty-note">Timeline will appear as records are added.</p>
                            <?php endif; ?>
                        </div>
                    </article>

                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-cash-stack me-2"></i>Financial Snapshot</h3>
                            <p>Billing totals from your current hospital records.</p>
                        </div>
                        <div class="snapshot-grid">
                            <div><span>Total Billed</span><strong><?= pwa_money($financialSummary['total']) ?></strong></div>
                            <div><span>Total Paid</span><strong><?= pwa_money($financialSummary['paid']) ?></strong></div>
                            <div><span>Pending</span><strong><?= pwa_money($financialSummary['pending']) ?></strong></div>
                            <div><span>Reports Completed</span><strong><?= $reportSummary['completed'] ?></strong></div>
                        </div>
                    </article>
                </div>
            </section>

            <section class="section-stack<?= pwa_active($activeTab, 'appointments') ?>">
                <div class="dual-grid">
                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-calendar2-check me-2"></i>Appointment Planner</h3>
                            <p>Schedule in-person or follow-up consultations directly from the patient app.</p>
                        </div>
                        <form method="post" class="form-grid">
                            <input type="hidden" name="action" value="book_appointment">
                            <label>
                                <span>Select Doctor</span>
                                <select name="doctor_id" required>
                                    <option value="">Choose doctor</option>
                                    <?php foreach ($doctors as $doctor): ?>
                                        <option value="<?= (int)$doctor['id'] ?>">
                                            Dr. <?= htmlspecialchars($doctor['name']) ?><?= $doctor['specialization'] ? ' - ' . htmlspecialchars($doctor['specialization']) : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                <span>Appointment Date</span>
                                <input type="date" name="appointment_date" min="<?= date('Y-m-d') ?>" required>
                            </label>
                            <label>
                                <span>Time Slot</span>
                                <select name="time_slot" required>
                                    <option value="">Choose time</option>
                                    <option>09:00 AM</option>
                                    <option>09:30 AM</option>
                                    <option>10:00 AM</option>
                                    <option>10:30 AM</option>
                                    <option>11:00 AM</option>
                                    <option>11:30 AM</option>
                                    <option>02:00 PM</option>
                                    <option>02:30 PM</option>
                                    <option>03:00 PM</option>
                                    <option>03:30 PM</option>
                                    <option>04:00 PM</option>
                                    <option>04:30 PM</option>
                                </select>
                            </label>
                            <label class="full-width">
                                <span>Reason for Visit</span>
                                <textarea name="reason" rows="3" placeholder="Describe symptoms, check-up reason or treatment follow-up"></textarea>
                            </label>
                            <button type="submit" class="primary-button">Book Appointment</button>
                        </form>
                    </article>

                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-graph-up me-2"></i>Appointment Insights</h3>
                            <p>Filter visit history instantly on the device.</p>
                        </div>
                        <div class="toolbar">
                            <input type="search" id="appointmentSearch" placeholder="Search by doctor, reason or date">
                            <select id="appointmentFilter">
                                <option value="all">All statuses</option>
                                <option value="confirmed">Confirmed</option>
                                <option value="completed">Completed</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>
                        <div class="list-stack" id="appointmentList">
                            <?php if ($appointments): ?>
                                <?php foreach ($appointments as $appointment): ?>
                                    <article class="list-card searchable-card" data-status="<?= htmlspecialchars($appointment['status']) ?>" data-search="<?= htmlspecialchars(strtolower($appointment['date'] . ' ' . $appointment['time_slot'] . ' ' . ($appointment['doctor_name'] ?? '') . ' ' . ($appointment['problem'] ?? ''))) ?>">
                                        <div class="list-head">
                                            <div>
                                                <strong><?= date('d M Y', strtotime($appointment['date'])) ?></strong>
                                                <span><?= htmlspecialchars($appointment['time_slot']) ?></span>
                                            </div>
                                            <span class="status-badge status-<?= pwa_status_class($appointment['status']) ?>"><?= ucfirst($appointment['status']) ?></span>
                                        </div>
                                        <p>Dr. <?= htmlspecialchars($appointment['doctor_name'] ?? 'Doctor') ?><?= !empty($appointment['specialization']) ? ' � ' . htmlspecialchars($appointment['specialization']) : '' ?></p>
                                        <small><?= !empty($appointment['problem']) ? htmlspecialchars($appointment['problem']) : 'General consultation' ?></small>
                                    </article>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="empty-note">No appointments available yet.</p>
                            <?php endif; ?>
                        </div>
                    </article>
                </div>
            </section>

            <section class="section-stack<?= pwa_active($activeTab, 'prescriptions') ?>">
                <div class="panel">
                    <div class="panel-heading">
                        <h3><i class="bi bi-capsule-pill me-2"></i>Medication and Prescriptions</h3>
                        <p>Review diagnosis, treatment notes and medicine instructions saved by doctors.</p>
                    </div>
                    <div class="toolbar">
                        <input type="search" id="prescriptionSearch" placeholder="Search diagnosis, doctor or medicine">
                    </div>
                    <div class="list-stack" id="prescriptionList">
                        <?php if ($prescriptions): ?>
                            <?php foreach ($prescriptions as $prescription): ?>
                                <?php $items = $prescriptionItems[(int)$prescription['id']] ?? []; ?>
                                <?php $searchText = strtolower(($prescription['doctor_name'] ?? '') . ' ' . ($prescription['diagnosis'] ?? '') . ' ' . implode(' ', array_map(static fn($item) => $item['medicine_name'], $items))); ?>
                                <article class="list-card searchable-card" data-search="<?= htmlspecialchars($searchText) ?>">
                                    <div class="list-head">
                                        <div>
                                            <strong>Prescription #<?= str_pad((string)$prescription['id'], 4, '0', STR_PAD_LEFT) ?></strong>
                                            <span><?= date('d M Y, h:i A', strtotime($prescription['created_at'])) ?></span>
                                        </div>
                                        <span class="status-badge status-<?= pwa_status_class($prescription['status']) ?>"><?= ucfirst($prescription['status']) ?></span>
                                    </div>
                                    <p>Dr. <?= htmlspecialchars($prescription['doctor_name'] ?? 'Doctor') ?><?= !empty($prescription['specialization']) ? ' � ' . htmlspecialchars($prescription['specialization']) : '' ?></p>
                                    <small><strong>Diagnosis:</strong> <?= pwa_trimmed($prescription['diagnosis'], 'Not specified') ?></small>
                                    <?php if ($items): ?>
                                        <div class="medicine-grid">
                                            <?php foreach ($items as $item): ?>
                                                <div class="medicine-chip">
                                                    <strong><?= htmlspecialchars($item['medicine_name']) ?></strong>
                                                    <span><?= pwa_trimmed($item['dosage']) ?> � <?= pwa_trimmed($item['frequency']) ?> � <?= pwa_trimmed($item['duration']) ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <p class="empty-note">No medicine items attached.</p>
                                    <?php endif; ?>
                                    <?php if (!empty($prescription['notes'])): ?>
                                        <div class="note-box"><?= nl2br(htmlspecialchars($prescription['notes'])) ?></div>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="empty-note">No prescriptions found.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <section class="section-stack<?= pwa_active($activeTab, 'reports') ?>">
                <div class="dual-grid">
                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-file-earmark-medical me-2"></i>Report Summary</h3>
                            <p>Monitor pending, completed and urgent lab activity.</p>
                        </div>
                        <div class="snapshot-grid">
                            <div><span>Completed</span><strong><?= $reportSummary['completed'] ?></strong></div>
                            <div><span>Pending</span><strong><?= $reportSummary['pending'] ?></strong></div>
                            <div><span>Urgent</span><strong><?= $reportSummary['urgent'] ?></strong></div>
                            <div><span>Total</span><strong><?= count($reports) ?></strong></div>
                        </div>
                    </article>

                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-file-earmark-bar-graph me-2"></i>Lab Reports</h3>
                            <p>Search and open completed report files.</p>
                        </div>
                        <div class="toolbar">
                            <input type="search" id="reportSearch" placeholder="Search report name or doctor">
                        </div>
                        <div class="list-stack" id="reportList">
                            <?php if ($reports): ?>
                                <?php foreach ($reports as $report): ?>
                                    <article class="list-card searchable-card" data-search="<?= htmlspecialchars(strtolower(($report['test_name'] ?? '') . ' ' . ($report['doctor_name'] ?? ''))) ?>">
                                        <div class="list-head">
                                            <div>
                                                <strong><?= htmlspecialchars($report['test_name']) ?></strong>
                                                <span><?= date('d M Y', strtotime($report['completed_at'] ?: $report['request_date'])) ?></span>
                                            </div>
                                            <span class="status-badge status-<?= pwa_status_class($report['status']) ?>"><?= ucfirst($report['status']) ?></span>
                                        </div>
                                        <p>Requested by Dr. <?= htmlspecialchars($report['doctor_name'] ?? 'Doctor') ?></p>
                                        <small><?= !empty($report['comments']) ? htmlspecialchars($report['comments']) : 'Lab update available in your record.' ?></small>
                                        <?php if (!empty($report['report_path'])): ?>
                                            <a class="text-link" href="../<?= htmlspecialchars($report['report_path']) ?>" target="_blank" rel="noopener">Download report</a>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="empty-note">No reports found.</p>
                            <?php endif; ?>
                        </div>
                    </article>
                </div>
            </section>

            <section class="section-stack<?= pwa_active($activeTab, 'billing') ?>">
                <div class="dual-grid">
                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-receipt-cutoff me-2"></i>Billing Overview</h3>
                            <p>Understand paid and unpaid balances at a glance.</p>
                        </div>
                        <div class="snapshot-grid">
                            <div><span>Total Billed</span><strong><?= pwa_money($financialSummary['total']) ?></strong></div>
                            <div><span>Paid</span><strong><?= pwa_money($financialSummary['paid']) ?></strong></div>
                            <div><span>Pending</span><strong><?= pwa_money($financialSummary['pending']) ?></strong></div>
                            <div><span>Invoices</span><strong><?= count($bills) ?></strong></div>
                        </div>
                    </article>

                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-receipt me-2"></i>Invoice Records</h3>
                            <p>Search and open printable bill copies.</p>
                        </div>
                        <div class="toolbar">
                            <input type="search" id="billSearch" placeholder="Search bill number, amount or date">
                        </div>
                        <div class="list-stack" id="billList">
                            <?php if ($bills): ?>
                                <?php foreach ($bills as $bill): ?>
                                    <article class="list-card searchable-card" data-search="<?= htmlspecialchars(strtolower($bill['id'] . ' ' . $bill['created_at'] . ' ' . $bill['total_amount'])) ?>">
                                        <div class="list-head">
                                            <div>
                                                <strong>Bill #<?= str_pad((string)$bill['id'], 4, '0', STR_PAD_LEFT) ?></strong>
                                                <span><?= date('d M Y', strtotime($bill['created_at'])) ?></span>
                                            </div>
                                            <span class="status-badge status-<?= pwa_status_class($bill['status']) ?>"><?= ucfirst($bill['status']) ?></span>
                                        </div>
                                        <p>Total <?= pwa_money((float)$bill['total_amount']) ?></p>
                                        <small>Subtotal <?= pwa_money((float)$bill['subtotal']) ?> � Discount <?= pwa_money((float)$bill['discount']) ?></small>
                                        <a class="text-link" href="../billing/bill_print.php?id=<?= (int)$bill['id'] ?>" target="_blank" rel="noopener">Open printable bill</a>
                                    </article>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="empty-note">No billing records found.</p>
                            <?php endif; ?>
                        </div>
                    </article>
                </div>
            </section>

            <section class="section-stack<?= pwa_active($activeTab, 'reminders') ?>">
                <div class="dual-grid">
                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-alarm me-2"></i>Reminder Center</h3>
                            <p>Create appointment, medicine, test and wellness reminders.</p>
                        </div>
                        <form method="post" class="form-grid">
                            <input type="hidden" name="action" value="add_reminder">
                            <label>
                                <span>Reminder Title</span>
                                <input type="text" name="title" required placeholder="Medicine, test or follow-up">
                            </label>
                            <label>
                                <span>Category</span>
                                <select name="category">
                                    <option value="medicine">Medicine</option>
                                    <option value="appointment">Appointment</option>
                                    <option value="test">Test</option>
                                    <option value="wellness">Wellness</option>
                                    <option value="custom">Custom</option>
                                </select>
                            </label>
                            <label>
                                <span>Date</span>
                                <input type="date" name="reminder_date" min="<?= date('Y-m-d') ?>" required>
                            </label>
                            <label>
                                <span>Time</span>
                                <input type="time" name="reminder_time" required>
                            </label>
                            <label class="full-width">
                                <span>Notes</span>
                                <textarea name="notes" rows="3" placeholder="Dose, instructions or care note"></textarea>
                            </label>
                            <div class="button-row">
                                <button type="submit" class="primary-button">Save Reminder</button>
                                <button type="button" class="ghost-button" id="enableNotifications">Enable Browser Notifications</button>
                            </div>
                        </form>
                    </article>

                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-list-check me-2"></i>Reminder Queue</h3>
                            <p>Search and update reminder status.</p>
                        </div>
                        <div class="toolbar">
                            <input type="search" id="reminderSearch" placeholder="Search title or category">
                            <select id="reminderFilter">
                                <option value="all">All statuses</option>
                                <option value="active">Active</option>
                                <option value="done">Done</option>
                            </select>
                        </div>
                        <div class="list-stack" id="reminderList">
                            <?php if ($reminders): ?>
                                <?php foreach ($reminders as $reminder): ?>
                                    <article class="list-card searchable-card" data-status="<?= htmlspecialchars($reminder['status']) ?>" data-search="<?= htmlspecialchars(strtolower($reminder['title'] . ' ' . $reminder['category'] . ' ' . ($reminder['notes'] ?? ''))) ?>">
                                        <div class="list-head">
                                            <div>
                                                <strong><?= htmlspecialchars($reminder['title']) ?></strong>
                                                <span><?= date('d M Y', strtotime($reminder['reminder_date'])) ?> at <?= date('h:i A', strtotime($reminder['reminder_time'])) ?></span>
                                            </div>
                                            <span class="status-badge status-<?= pwa_status_class($reminder['status']) ?>"><?= ucfirst($reminder['status']) ?></span>
                                        </div>
                                        <p><?= ucfirst($reminder['category']) ?> reminder</p>
                                        <?php if (!empty($reminder['notes'])): ?>
                                            <small><?= nl2br(htmlspecialchars($reminder['notes'])) ?></small>
                                        <?php endif; ?>
                                        <div class="button-row">
                                            <form method="post">
                                                <input type="hidden" name="action" value="toggle_reminder">
                                                <input type="hidden" name="reminder_id" value="<?= (int)$reminder['id'] ?>">
                                                <input type="hidden" name="next_status" value="<?= $reminder['status'] === 'done' ? 'active' : 'done' ?>">
                                                <button type="submit" class="ghost-button"><?= $reminder['status'] === 'done' ? 'Mark Active' : 'Mark Done' ?></button>
                                            </form>
                                            <form method="post">
                                                <input type="hidden" name="action" value="delete_reminder">
                                                <input type="hidden" name="reminder_id" value="<?= (int)$reminder['id'] ?>">
                                                <button type="submit" class="ghost-button danger-button">Delete</button>
                                            </form>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="empty-note">No reminders saved yet.</p>
                            <?php endif; ?>
                        </div>
                    </article>
                </div>
            </section>

            <section class="section-stack<?= pwa_active($activeTab, 'health') ?>">
                <div class="dual-grid">
                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-journal-medical me-2"></i>Health Journal</h3>
                            <p>Track vitals, symptoms and follow-up notes over time.</p>
                        </div>
                        <form method="post" class="form-grid">
                            <input type="hidden" name="action" value="log_health">
                            <label>
                                <span>Log Date</span>
                                <input type="date" name="log_date" value="<?= date('Y-m-d') ?>" required>
                            </label>
                            <label>
                                <span>Systolic BP</span>
                                <input type="number" name="systolic_bp" min="0" placeholder="120">
                            </label>
                            <label>
                                <span>Diastolic BP</span>
                                <input type="number" name="diastolic_bp" min="0" placeholder="80">
                            </label>
                            <label>
                                <span>Pulse</span>
                                <input type="number" name="pulse" min="0" placeholder="72">
                            </label>
                            <label>
                                <span>Blood Sugar</span>
                                <input type="number" name="blood_sugar" min="0" step="0.01" placeholder="98">
                            </label>
                            <label>
                                <span>Weight (kg)</span>
                                <input type="number" name="weight" min="0" step="0.01" placeholder="63.5">
                            </label>
                            <label>
                                <span>Temperature (C)</span>
                                <input type="number" name="temperature" min="0" step="0.1" placeholder="36.8">
                            </label>
                            <label class="full-width">
                                <span>Symptoms</span>
                                <textarea name="symptoms" rows="2" placeholder="Describe symptoms if any"></textarea>
                            </label>
                            <label class="full-width">
                                <span>Care Notes</span>
                                <textarea name="notes" rows="2" placeholder="Medication response, hydration, sleep, recovery notes"></textarea>
                            </label>
                            <button type="submit" class="primary-button">Save Health Log</button>
                        </form>
                    </article>

                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-clock-history me-2"></i>Recent Health Entries</h3>
                            <p>View the most recent self-tracked patient metrics.</p>
                        </div>
                        <div class="list-stack">
                            <?php if ($healthLogs): ?>
                                <?php foreach ($healthLogs as $log): ?>
                                    <article class="list-card">
                                        <div class="list-head">
                                            <div>
                                                <strong><?= date('d M Y', strtotime($log['log_date'])) ?></strong>
                                                <span>Health entry</span>
                                            </div>
                                            <span class="status-badge status-secondary">Logged</span>
                                        </div>
                                        <div class="snapshot-grid small-snapshot">
                                            <div><span>BP</span><strong><?= $log['systolic_bp'] ?: '-' ?>/<?= $log['diastolic_bp'] ?: '-' ?></strong></div>
                                            <div><span>Pulse</span><strong><?= $log['pulse'] ?: '-' ?></strong></div>
                                            <div><span>Sugar</span><strong><?= $log['blood_sugar'] ?: '-' ?></strong></div>
                                            <div><span>Weight</span><strong><?= $log['weight'] ?: '-' ?></strong></div>
                                        </div>
                                        <?php if (!empty($log['symptoms'])): ?><small><strong>Symptoms:</strong> <?= htmlspecialchars($log['symptoms']) ?></small><?php endif; ?>
                                        <?php if (!empty($log['notes'])): ?><div class="note-box"><?= nl2br(htmlspecialchars($log['notes'])) ?></div><?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="empty-note">No health logs saved yet.</p>
                            <?php endif; ?>
                        </div>
                    </article>
                </div>
            </section>

            <section class="section-stack<?= pwa_active($activeTab, 'profile') ?>">
                <div class="dual-grid">
                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-person-vcard me-2"></i>Patient Profile</h3>
                            <p>Reference data pulled directly from the patient record.</p>
                        </div>
                        <div class="profile-grid">
                            <div><span>Name</span><strong><?= htmlspecialchars($patient['name']) ?></strong></div>
                            <div><span>Mobile</span><strong><?= htmlspecialchars(pwa_trimmed($patient['contact'])) ?></strong></div>
                            <div><span>Email</span><strong><?= htmlspecialchars(pwa_trimmed($patient['email'])) ?></strong></div>
                            <div><span>Date of Birth</span><strong><?= !empty($patient['dob']) ? date('d M Y', strtotime($patient['dob'])) : '-' ?></strong></div>
                            <div><span>Gender</span><strong><?= htmlspecialchars(pwa_trimmed($patient['gender'])) ?></strong></div>
                            <div><span>Blood Group</span><strong><?= htmlspecialchars(pwa_trimmed($patient['blood_group'])) ?></strong></div>
                            <div><span>City</span><strong><?= htmlspecialchars(pwa_trimmed($patient['city'])) ?></strong></div>
                            <div><span>Pincode</span><strong><?= htmlspecialchars(pwa_trimmed($patient['pincode'])) ?></strong></div>
                            <div><span>Emergency Contact</span><strong><?= htmlspecialchars(pwa_trimmed($patient['emergency_contact'])) ?></strong></div>
                            <div class="wide"><span>Address</span><strong><?= htmlspecialchars(pwa_trimmed($patient['address'])) ?></strong></div>
                        </div>
                    </article>

                    <article class="panel">
                        <div class="panel-heading">
                            <h3><i class="bi bi-sliders me-2"></i>PWA Preferences</h3>
                            <p>Control notification behavior and patient dashboard preferences.</p>
                        </div>
                        <form method="post" class="form-grid">
                            <input type="hidden" name="action" value="save_preferences">
                            <label class="toggle-row">
                                <span>Notification Opt-In</span>
                                <input type="checkbox" name="notification_opt_in" value="1" <?= (int)$preferences['notification_opt_in'] === 1 ? 'checked' : '' ?>>
                            </label>
                            <label>
                                <span>Reminder Channel</span>
                                <select name="reminder_channel">
                                    <option value="dashboard" <?= $preferences['reminder_channel'] === 'dashboard' ? 'selected' : '' ?>>Dashboard only</option>
                                    <option value="browser" <?= $preferences['reminder_channel'] === 'browser' ? 'selected' : '' ?>>Browser only</option>
                                    <option value="both" <?= $preferences['reminder_channel'] === 'both' ? 'selected' : '' ?>>Dashboard and browser</option>
                                </select>
                            </label>
                            <label>
                                <span>Reminder Lead Time (minutes)</span>
                                <input type="number" name="reminder_lead_minutes" min="0" step="5" value="<?= (int)$preferences['reminder_lead_minutes'] ?>">
                            </label>
                            <label>
                                <span>Theme Mode</span>
                                <select name="theme_mode">
                                    <option value="light" <?= $preferences['theme_mode'] === 'light' ? 'selected' : '' ?>>Light</option>
                                    <option value="system" <?= $preferences['theme_mode'] === 'system' ? 'selected' : '' ?>>System</option>
                                </select>
                            </label>
                            <div class="button-row">
                                <button type="submit" class="primary-button">Save Preferences</button>
                                <button type="button" class="ghost-button" id="saveSubscription">Sync Push Subscription</button>
                            </div>
                        </form>
                    </article>
                </div>
            </section>

            <footer class="app-footer">
                <span id="connectionStatus">Checking connection...</span>
                <span>Updated <?= date('d M Y | h:i A') ?></span>
            </footer>
        <?php endif; ?>
    </main>

    <script>
    const patientId = <?= isset($_SESSION['pwa_patient_id']) ? (int)$_SESSION['pwa_patient_id'] : 0 ?>;
    let deferredPrompt = null;

    function bindSearch(searchId, listId, filterId = null) {
        const searchNode = document.getElementById(searchId);
        const listNode = document.getElementById(listId);
        const filterNode = filterId ? document.getElementById(filterId) : null;
        if (!searchNode || !listNode) {
            return;
        }

        const cards = Array.from(listNode.querySelectorAll('.searchable-card'));
        const apply = () => {
            const searchValue = searchNode.value.trim().toLowerCase();
            const filterValue = filterNode ? filterNode.value : 'all';

            cards.forEach((card) => {
                const haystack = card.dataset.search || '';
                const status = card.dataset.status || 'all';
                const searchMatch = haystack.includes(searchValue);
                const filterMatch = filterValue === 'all' || status === filterValue;
                card.hidden = !(searchMatch && filterMatch);
            });
        };

        searchNode.addEventListener('input', apply);
        if (filterNode) {
            filterNode.addEventListener('change', apply);
        }
    }

    bindSearch('appointmentSearch', 'appointmentList', 'appointmentFilter');
    bindSearch('prescriptionSearch', 'prescriptionList');
    bindSearch('reportSearch', 'reportList');
    bindSearch('billSearch', 'billList');
    bindSearch('reminderSearch', 'reminderList', 'reminderFilter');

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt = event;
        const banner = document.getElementById('installBanner');
        if (banner) {
            banner.hidden = false;
        }
    });

    const installAppBtn = document.getElementById('installAppBtn');
    if (installAppBtn) {
        installAppBtn.addEventListener('click', async () => {
            if (!deferredPrompt) return;
            deferredPrompt.prompt();
            await deferredPrompt.userChoice;
            deferredPrompt = null;
            document.getElementById('installBanner').hidden = true;
        });
    }

    const dismissInstall = document.getElementById('dismissInstall');
    if (dismissInstall) {
        dismissInstall.addEventListener('click', () => {
            document.getElementById('installBanner').hidden = true;
        });
    }

    const refreshApp = document.getElementById('refreshApp');
    if (refreshApp) {
        refreshApp.addEventListener('click', () => window.location.reload());
    }

    const updateConnectionState = () => {
        const statusNode = document.getElementById('connectionStatus');
        if (!statusNode) return;
        statusNode.textContent = navigator.onLine ? 'Online and synced with CHEP' : 'Offline mode active';
    };
    window.addEventListener('online', updateConnectionState);
    window.addEventListener('offline', updateConnectionState);
    updateConnectionState();

    async function requestNotifications() {
        if (!('Notification' in window)) {
            alert('Notifications are not supported in this browser.');
            return false;
        }

        const permission = await Notification.requestPermission();
        if (permission !== 'granted') {
            alert('Notification permission was not granted.');
            return false;
        }
        return true;
    }

    const enableNotifications = document.getElementById('enableNotifications');
    if (enableNotifications) {
        enableNotifications.addEventListener('click', async () => {
            const ok = await requestNotifications();
            if (ok) {
                alert('Browser notifications are enabled for this device.');
            }
        });
    }

    const saveSubscription = document.getElementById('saveSubscription');
    if (saveSubscription) {
        saveSubscription.addEventListener('click', async () => {
            const ok = await requestNotifications();
            if (!ok || !patientId) {
                return;
            }

            try {
                const subscriptionPayload = {
                    endpoint: 'browser-notifications',
                    userAgent: navigator.userAgent,
                    createdAt: new Date().toISOString()
                };

                const response = await fetch('../api/save_push_subscription.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        patient_id: patientId,
                        subscription: subscriptionPayload
                    })
                });
                const result = await response.json();
                alert(result.success ? 'Push subscription synced.' : 'Unable to sync push subscription.');
            } catch (error) {
                alert('Push subscription sync failed.');
            }
        });
    }

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('sw.js').catch(() => {});
        });
    }
    </script>
</body>
</html>
