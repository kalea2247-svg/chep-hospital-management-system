
<?php
require_once __DIR__ . '/../config.php';
date_default_timezone_set('Asia/Kolkata');

$conn->query("CREATE TABLE IF NOT EXISTS bed_occupancy_snapshots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    snapshot_date DATE NOT NULL,
    ward ENUM('general','icu','private','emergency','overall') NOT NULL,
    total_beds INT NOT NULL,
    occupied_beds INT NOT NULL,
    occupancy_rate DECIMAL(6,2) NOT NULL,
    admissions_pressure DECIMAL(5,2) DEFAULT 1.00,
    discharge_efficiency DECIMAL(5,2) DEFAULT 1.00,
    staff_availability DECIMAL(5,2) DEFAULT 1.00,
    outbreak_level DECIMAL(5,2) DEFAULT 0.00,
    event_multiplier DECIMAL(5,2) DEFAULT 1.00,
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_snapshot_ward_date (snapshot_date, ward)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS bed_forecast_runs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    run_name VARCHAR(120) NOT NULL,
    scenario_type VARCHAR(50) NOT NULL,
    forecast_days INT NOT NULL,
    seasonal_index DECIMAL(5,2) DEFAULT 1.00,
    admissions_pressure DECIMAL(5,2) DEFAULT 1.00,
    discharge_efficiency DECIMAL(5,2) DEFAULT 1.00,
    staff_availability DECIMAL(5,2) DEFAULT 1.00,
    outbreak_level DECIMAL(5,2) DEFAULT 0.00,
    event_multiplier DECIMAL(5,2) DEFAULT 1.00,
    summary_json LONGTEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS bed_forecast_details (
    id INT AUTO_INCREMENT PRIMARY KEY,
    forecast_run_id INT NOT NULL,
    forecast_date DATE NOT NULL,
    ward ENUM('general','icu','private','emergency','overall') NOT NULL,
    total_beds INT NOT NULL,
    predicted_occupied INT NOT NULL,
    predicted_rate DECIMAL(6,2) NOT NULL,
    overload_risk VARCHAR(20) NOT NULL,
    staffing_need VARCHAR(50) NOT NULL,
    recommended_action TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_forecast_run (forecast_run_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

function forecast_flash(?string $message, string $type = 'success'): void
{
    if ($message !== null && $message !== '') {
        $_SESSION['forecast_flash'] = ['message' => $message, 'type' => $type];
    }
}

function forecast_redirect(string $query = ''): void
{
    header('Location: index.php' . ($query !== '' ? '?' . $query : ''));
    exit;
}

function forecast_risk_label(float $rate): string
{
    if ($rate >= 95) { return 'critical'; }
    if ($rate >= 85) { return 'high'; }
    if ($rate >= 70) { return 'moderate'; }
    return 'stable';
}

function forecast_risk_badge(string $risk): string
{
    return match ($risk) {
        'critical' => 'danger',
        'high' => 'warning',
        'moderate' => 'info',
        'stable' => 'success',
        default => 'secondary',
    };
}

function forecast_staffing_need(float $rate): string
{
    if ($rate >= 95) { return 'Critical surge staffing'; }
    if ($rate >= 85) { return 'Add one extra shift'; }
    if ($rate >= 70) { return 'Monitor roster closely'; }
    return 'Normal roster';
}

function forecast_action(string $ward, float $rate, float $delta): string
{
    if ($rate >= 95) {
        return 'Trigger escalation plan, reserve overflow capacity and redeploy staff to ' . strtoupper($ward) . '.';
    }
    if ($rate >= 85) {
        return 'Increase discharge coordination and hold contingency beds for ' . strtoupper($ward) . '.';
    }
    if ($delta > 4) {
        return 'Prepare for rising demand by pre-allocating cleaning and admission teams.';
    }
    return 'Maintain standard bed operations and continue daily monitoring.';
}

function forecast_capture_today(mysqli $conn, array $factors, string $notes = ''): void
{
    $wards = [];
    $wardResult = $conn->query("SELECT ward, COUNT(*) AS total_beds, SUM(CASE WHEN status = 'occupied' THEN 1 ELSE 0 END) AS occupied_beds FROM beds GROUP BY ward");
    while ($row = $wardResult->fetch_assoc()) {
        $wards[] = $row;
    }

    $snapshotDate = date('Y-m-d');
    $overallTotal = 0;
    $overallOccupied = 0;

    foreach ($wards as $row) {
        $totalBeds = (int)$row['total_beds'];
        $occupiedBeds = (int)$row['occupied_beds'];
        $overallTotal += $totalBeds;
        $overallOccupied += $occupiedBeds;
        $rate = $totalBeds > 0 ? round(($occupiedBeds / $totalBeds) * 100, 2) : 0;
        $stmt = $conn->prepare("INSERT INTO bed_occupancy_snapshots (snapshot_date, ward, total_beds, occupied_beds, occupancy_rate, admissions_pressure, discharge_efficiency, staff_availability, outbreak_level, event_multiplier, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE total_beds = VALUES(total_beds), occupied_beds = VALUES(occupied_beds), occupancy_rate = VALUES(occupancy_rate), admissions_pressure = VALUES(admissions_pressure), discharge_efficiency = VALUES(discharge_efficiency), staff_availability = VALUES(staff_availability), outbreak_level = VALUES(outbreak_level), event_multiplier = VALUES(event_multiplier), notes = VALUES(notes)");
        $stmt->bind_param('ssiidddddds', $snapshotDate, $row['ward'], $totalBeds, $occupiedBeds, $rate, $factors['admissions_pressure'], $factors['discharge_efficiency'], $factors['staff_availability'], $factors['outbreak_level'], $factors['event_multiplier'], $notes);
        $stmt->execute();
        $stmt->close();
    }

    $overallRate = $overallTotal > 0 ? round(($overallOccupied / $overallTotal) * 100, 2) : 0;
    $overallWard = 'overall';
    $stmt = $conn->prepare("INSERT INTO bed_occupancy_snapshots (snapshot_date, ward, total_beds, occupied_beds, occupancy_rate, admissions_pressure, discharge_efficiency, staff_availability, outbreak_level, event_multiplier, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE total_beds = VALUES(total_beds), occupied_beds = VALUES(occupied_beds), occupancy_rate = VALUES(occupancy_rate), admissions_pressure = VALUES(admissions_pressure), discharge_efficiency = VALUES(discharge_efficiency), staff_availability = VALUES(staff_availability), outbreak_level = VALUES(outbreak_level), event_multiplier = VALUES(event_multiplier), notes = VALUES(notes)");
    $stmt->bind_param('ssiidddddds', $snapshotDate, $overallWard, $overallTotal, $overallOccupied, $overallRate, $factors['admissions_pressure'], $factors['discharge_efficiency'], $factors['staff_availability'], $factors['outbreak_level'], $factors['event_multiplier'], $notes);
    $stmt->execute();
    $stmt->close();
}

function forecast_build_run(mysqli $conn, array $config): int
{
    $runName = $config['run_name'];
    $scenarioType = $config['scenario_type'];
    $days = (int)$config['forecast_days'];
    $summary = [];

    $stmt = $conn->prepare("INSERT INTO bed_forecast_runs (run_name, scenario_type, forecast_days, seasonal_index, admissions_pressure, discharge_efficiency, staff_availability, outbreak_level, event_multiplier, summary_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, '')");
    $stmt->bind_param('ssidddddd', $runName, $scenarioType, $days, $config['seasonal_index'], $config['admissions_pressure'], $config['discharge_efficiency'], $config['staff_availability'], $config['outbreak_level'], $config['event_multiplier']);
    $stmt->execute();
    $runId = (int)$stmt->insert_id;
    $stmt->close();

    $snapshots = [];
    $snapshotResult = $conn->query("SELECT * FROM bed_occupancy_snapshots ORDER BY snapshot_date ASC, ward ASC");
    while ($row = $snapshotResult->fetch_assoc()) {
        $snapshots[$row['ward']][] = $row;
    }

    foreach ($snapshots as $ward => $rows) {
        $last = end($rows);
        $first = reset($rows);
        $totalBeds = (int)$last['total_beds'];
        $baseOccupied = (float)$last['occupied_beds'];
        $trend = count($rows) > 1 ? (((float)$last['occupied_beds'] - (float)$first['occupied_beds']) / max(1, count($rows) - 1)) : 0.0;
        $pressureEffect = (($config['seasonal_index'] - 1.0) * 0.20) + (($config['admissions_pressure'] - 1.0) * 0.38) - (($config['discharge_efficiency'] - 1.0) * 0.28) - (($config['staff_availability'] - 1.0) * 0.14) + ($config['outbreak_level'] * 0.09) + (($config['event_multiplier'] - 1.0) * 0.24);

        for ($day = 1; $day <= $days; $day++) {
            $drift = $trend * $day;
            $scenarioShift = $totalBeds * $pressureEffect * min(1.8, $day / 3);
            $predictedOccupied = (int)max(0, min($totalBeds, round($baseOccupied + $drift + $scenarioShift)));
            $predictedRate = $totalBeds > 0 ? round(($predictedOccupied / $totalBeds) * 100, 2) : 0;
            $risk = forecast_risk_label($predictedRate);
            $staffingNeed = forecast_staffing_need($predictedRate);
            $action = forecast_action($ward, $predictedRate, $predictedRate - (float)$last['occupancy_rate']);
            $forecastDate = date('Y-m-d', strtotime('+' . $day . ' day'));

            $stmt = $conn->prepare("INSERT INTO bed_forecast_details (forecast_run_id, forecast_date, ward, total_beds, predicted_occupied, predicted_rate, overload_risk, staffing_need, recommended_action) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('issiidsss', $runId, $forecastDate, $ward, $totalBeds, $predictedOccupied, $predictedRate, $risk, $staffingNeed, $action);
            $stmt->execute();
            $stmt->close();
        }

        $summary[$ward] = [
            'current_rate' => (float)$last['occupancy_rate'],
            'trend_per_day' => round($trend, 2),
            'forecast_pressure' => round($pressureEffect, 2),
        ];
    }

    $summaryJson = json_encode($summary);
    $stmt = $conn->prepare("UPDATE bed_forecast_runs SET summary_json = ? WHERE id = ?");
    $stmt->bind_param('si', $summaryJson, $runId);
    $stmt->execute();
    $stmt->close();

    return $runId;
}

forecast_capture_today($conn, [
    'admissions_pressure' => 1.00,
    'discharge_efficiency' => 1.00,
    'staff_availability' => 1.00,
    'outbreak_level' => 0.00,
    'event_multiplier' => 1.00,
], 'Automatic system snapshot');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'capture_snapshot') {
        $factors = [
            'admissions_pressure' => (float)($_POST['admissions_pressure'] ?? 1.00),
            'discharge_efficiency' => (float)($_POST['discharge_efficiency'] ?? 1.00),
            'staff_availability' => (float)($_POST['staff_availability'] ?? 1.00),
            'outbreak_level' => (float)($_POST['outbreak_level'] ?? 0.00),
            'event_multiplier' => (float)($_POST['event_multiplier'] ?? 1.00),
        ];
        $notes = trim($_POST['notes'] ?? '');
        forecast_capture_today($conn, $factors, $notes);
        forecast_flash('Bed occupancy snapshot captured from live bed data.', 'success');
        forecast_redirect('tab=snapshots');
    }

    if ($action === 'run_forecast') {
        $config = [
            'run_name' => trim($_POST['run_name'] ?? ('Forecast ' . date('d M Y H:i'))),
            'scenario_type' => trim($_POST['scenario_type'] ?? 'balanced'),
            'forecast_days' => max(3, min(14, (int)($_POST['forecast_days'] ?? 7))),
            'seasonal_index' => (float)($_POST['seasonal_index'] ?? 1.00),
            'admissions_pressure' => (float)($_POST['admissions_pressure'] ?? 1.00),
            'discharge_efficiency' => (float)($_POST['discharge_efficiency'] ?? 1.00),
            'staff_availability' => (float)($_POST['staff_availability'] ?? 1.00),
            'outbreak_level' => (float)($_POST['outbreak_level'] ?? 0.00),
            'event_multiplier' => (float)($_POST['event_multiplier'] ?? 1.00),
        ];
        $runId = forecast_build_run($conn, $config);
        forecast_flash('Bed occupancy forecast generated successfully.', 'success');
        forecast_redirect('run=' . $runId . '&tab=dashboard');
    }
}

$flash = $_SESSION['forecast_flash'] ?? null;
unset($_SESSION['forecast_flash']);
$activeTab = $_GET['tab'] ?? 'dashboard';
$selectedRunId = isset($_GET['run']) ? (int)$_GET['run'] : 0;

$latestSnapshots = [];
$snapshotRows = $conn->query("SELECT * FROM bed_occupancy_snapshots ORDER BY snapshot_date DESC, FIELD(ward,'overall','icu','emergency','general','private')");
while ($row = $snapshotRows->fetch_assoc()) {
    if (!isset($latestSnapshots[$row['ward']])) {
        $latestSnapshots[$row['ward']] = $row;
    }
}

$runs = [];
$runResult = $conn->query("SELECT * FROM bed_forecast_runs ORDER BY created_at DESC LIMIT 30");
while ($row = $runResult->fetch_assoc()) {
    $runs[] = $row;
}
$selectedRun = $runs[0] ?? null;
foreach ($runs as $run) {
    if ((int)$run['id'] === $selectedRunId) { $selectedRun = $run; break; }
}

$forecastDetails = [];
if ($selectedRun) {
    $detailResult = $conn->query("SELECT * FROM bed_forecast_details WHERE forecast_run_id = " . (int)$selectedRun['id'] . " ORDER BY forecast_date ASC, FIELD(ward,'overall','icu','emergency','general','private')");
    while ($row = $detailResult->fetch_assoc()) { $forecastDetails[] = $row; }
}

$wardSummary = [];
foreach ($forecastDetails as $row) {
    $wardSummary[$row['ward']][] = $row;
}

$totalBedsNow = isset($latestSnapshots['overall']) ? (int)$latestSnapshots['overall']['total_beds'] : 0;
$occupiedNow = isset($latestSnapshots['overall']) ? (int)$latestSnapshots['overall']['occupied_beds'] : 0;
$currentRate = isset($latestSnapshots['overall']) ? (float)$latestSnapshots['overall']['occupancy_rate'] : 0;
$criticalForecasts = count(array_filter($forecastDetails, static fn($row) => $row['overload_risk'] === 'critical'));
$highForecasts = count(array_filter($forecastDetails, static fn($row) => $row['overload_risk'] === 'high'));
$avgPredictedRate = count($forecastDetails) > 0 ? array_sum(array_map(static fn($row) => (float)$row['predicted_rate'], $forecastDetails)) / count($forecastDetails) : 0;
$latestOverallForecast = $wardSummary['overall'][0] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bed Occupancy Forecasting - CHEP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(180deg, #eef9ff 0%, #f8fcff 100%); color: #1f2937; font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; }
        .page-shell { max-width: 1400px; }
        .hero { background: linear-gradient(135deg, #38bdf8, #0ea5e9); color: white; border-radius: 28px; padding: 32px; box-shadow: 0 24px 60px rgba(14,165,233,.18); }
        .panel-card { border: 0; border-radius: 24px; box-shadow: 0 18px 45px rgba(15,23,42,.08); }
        .metric-box { background: #f8fbff; border-radius: 18px; padding: 16px; height: 100%; }
        .mini-label { color: #64748b; font-size: .85rem; text-transform: uppercase; letter-spacing: .05em; }
        .tab-pills .nav-link { border-radius: 999px; color: #334155; font-weight: 600; padding: 12px 18px; }
        .tab-pills .nav-link.active { background: #0ea5e9; color: #fff; }
        .forecast-card { border: 1px solid #dbeafe; border-left-width: 6px; border-radius: 18px; padding: 16px; background: #fff; }
        .risk-critical { border-left-color: #ef4444; }
        .risk-high { border-left-color: #f59e0b; }
        .risk-moderate { border-left-color: #38bdf8; }
        .risk-stable { border-left-color: #10b981; }
        .sticky-panel { position: sticky; top: 20px; }
    </style>
</head>
<body>
<div class="container-fluid page-shell py-4">
    <?php if ($flash): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="hero mb-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <div class="text-uppercase small fw-bold opacity-75 mb-2">CHEP Bed Occupancy Forecasting</div>
                <h1 class="display-5 fw-bold mb-3">Predict future bed demand trends and turn hospital capacity planning into an intelligent forecasting workflow.</h1>
                <p class="mb-0 fs-5 opacity-90">The forecasting engine uses live bed occupancy, regression-style demand shifts, seasonal factors, discharge efficiency, staff availability and outbreak pressure to predict overcrowding risk, staffing needs and ward-specific resource pressure.</p>
            </div>
            <div class="col-lg-4">
                <div class="row g-3">
                    <div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">Beds Now</div><div class="fs-2 fw-bold"><?= $totalBedsNow ?></div></div></div>
                    <div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">Occupied</div><div class="fs-2 fw-bold"><?= $occupiedNow ?></div></div></div>
                    <div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">Current Rate</div><div class="fs-2 fw-bold"><?= number_format($currentRate, 1) ?>%</div></div></div>
                    <div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">Critical Forecasts</div><div class="fs-2 fw-bold"><?= $criticalForecasts ?></div></div></div>
                </div>
            </div>
        </div>
    </div>

    <ul class="nav nav-pills tab-pills flex-wrap gap-2 mb-4">
        <li class="nav-item"><a class="nav-link <?= $activeTab === 'dashboard' ? 'active' : '' ?>" href="?tab=dashboard<?= $selectedRun ? '&run=' . (int)$selectedRun['id'] : '' ?>"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeTab === 'snapshots' ? 'active' : '' ?>" href="?tab=snapshots"><i class="bi bi-camera2 me-2"></i>Capture Snapshot</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeTab === 'scenario' ? 'active' : '' ?>" href="?tab=scenario"><i class="bi bi-graph-up-arrow me-2"></i>Forecast Scenario</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeTab === 'analytics' ? 'active' : '' ?>" href="?tab=analytics<?= $selectedRun ? '&run=' . (int)$selectedRun['id'] : '' ?>"><i class="bi bi-bar-chart-line me-2"></i>Analytics</a></li>
        <li class="nav-item ms-auto"><a class="nav-link" href="../index.php"><i class="bi bi-house-door me-2"></i>Back to Home</a></li>
    </ul>

    <?php if ($activeTab === 'dashboard'): ?>
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="panel-card card p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <div>
                            <h3 class="mb-1"><i class="bi bi-activity me-2"></i>Latest Forecast Run</h3>
                            <div class="text-muted"><?= $selectedRun ? htmlspecialchars($selectedRun['run_name']) . ' - ' . htmlspecialchars($selectedRun['scenario_type']) : 'Run a scenario to generate future bed demand.' ?></div>
                        </div>
                        <div class="d-flex gap-2">
                            <?php if ($selectedRun): ?>
                                <a href="print.php?run=<?= (int)$selectedRun['id'] ?>" target="_blank" class="btn btn-outline-info"><i class="bi bi-printer me-2"></i>Print Report</a>
                            <?php endif; ?>
                            <a href="?tab=scenario" class="btn btn-info text-white"><i class="bi bi-graph-up me-2"></i>Run Forecast</a>
                        </div>
                    </div>
                    <div class="row g-3">
                        <?php if ($wardSummary): ?>
                            <?php foreach ($wardSummary as $ward => $rows): $first = $rows[0]; ?>
                                <div class="col-md-6">
                                    <div class="forecast-card risk-<?= htmlspecialchars($first['overload_risk']) ?>">
                                        <div class="d-flex justify-content-between align-items-start gap-3">
                                            <div>
                                                <h5 class="mb-1"><?= strtoupper($ward) ?></h5>
                                                <div class="text-muted small mb-2">Day 1 demand outlook</div>
                                                <div class="d-flex flex-wrap gap-2">
                                                    <span class="badge bg-<?= forecast_risk_badge($first['overload_risk']) ?>"><?= ucfirst($first['overload_risk']) ?></span>
                                                    <span class="badge bg-dark"><?= number_format((float)$first['predicted_rate'], 1) ?>%</span>
                                                    <span class="badge bg-light text-dark border"><?= htmlspecialchars($first['staffing_need']) ?></span>
                                                </div>
                                            </div>
                                            <div class="text-end">
                                                <div class="small text-muted">Predicted Occupied</div>
                                                <div class="fs-4 fw-bold"><?= (int)$first['predicted_occupied'] ?>/<?= (int)$first['total_beds'] ?></div>
                                            </div>
                                        </div>
                                        <div class="small text-muted mt-3"><?= htmlspecialchars($first['recommended_action']) ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="col-12"><div class="alert alert-light border mb-0">No forecast run yet. Capture a snapshot and generate a scenario forecast.</div></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="panel-card card p-4">
                    <h3 class="mb-3"><i class="bi bi-clock-history me-2"></i>Scenario History</h3>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Run</th><th>Scenario</th><th>Days</th><th>Created</th><th>Action</th></tr></thead>
                            <tbody>
                                <?php foreach ($runs as $run): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($run['run_name']) ?></strong></td>
                                        <td><?= htmlspecialchars(ucwords(str_replace('_',' ',$run['scenario_type']))) ?></td>
                                        <td><?= (int)$run['forecast_days'] ?></td>
                                        <td><?= date('d M Y, h:i A', strtotime($run['created_at'])) ?></td>
                                        <td class="d-flex gap-2"><a href="?run=<?= (int)$run['id'] ?>&tab=dashboard" class="btn btn-sm btn-outline-info">Open</a><a href="print.php?run=<?= (int)$run['id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary">Print</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="panel-card card p-4 sticky-panel">
                    <h3 class="mb-3"><i class="bi bi-stars me-2"></i>Impact</h3>
                    <div class="metric-box mb-3"><div class="mini-label">Resource Allocation</div><div class="fw-semibold mt-2">Forecast occupancy early so admins can allocate beds, cleaners, and ward teams before congestion starts.</div></div>
                    <div class="metric-box mb-3"><div class="mini-label">Overcrowding Reduction</div><div class="fw-semibold mt-2">Spot overload risk in ICU and emergency earlier to reduce emergency misprioritization and ICU spillover.</div></div>
                    <div class="metric-box"><div class="mini-label">Data-Driven Management</div><div class="fw-semibold mt-2">Turn routine bed data into staffing, discharge, and contingency planning decisions.</div></div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'snapshots'): ?>
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="panel-card card p-4">
                    <h3 class="mb-3"><i class="bi bi-camera2 me-2"></i>Capture Bed Snapshot</h3>
                    <form method="post" class="row g-3">
                        <input type="hidden" name="action" value="capture_snapshot">
                        <div class="col-md-6"><label class="form-label fw-semibold">Admissions Pressure</label><input class="form-control" type="number" step="0.01" min="0.50" max="2.00" name="admissions_pressure" value="1.00"></div>
                        <div class="col-md-6"><label class="form-label fw-semibold">Discharge Efficiency</label><input class="form-control" type="number" step="0.01" min="0.50" max="2.00" name="discharge_efficiency" value="1.00"></div>
                        <div class="col-md-6"><label class="form-label fw-semibold">Staff Availability</label><input class="form-control" type="number" step="0.01" min="0.50" max="2.00" name="staff_availability" value="1.00"></div>
                        <div class="col-md-6"><label class="form-label fw-semibold">Outbreak Level</label><input class="form-control" type="number" step="0.01" min="0.00" max="1.50" name="outbreak_level" value="0.00"></div>
                        <div class="col-md-6"><label class="form-label fw-semibold">Event Multiplier</label><input class="form-control" type="number" step="0.01" min="0.80" max="2.00" name="event_multiplier" value="1.00"></div>
                        <div class="col-12"><label class="form-label fw-semibold">Operational Notes</label><textarea class="form-control" rows="3" name="notes" placeholder="Weekend surge, elective admissions expected, delayed discharges"></textarea></div>
                        <div class="col-12 d-grid"><button class="btn btn-info text-white btn-lg"><i class="bi bi-camera-reels me-2"></i>Capture Live Occupancy Snapshot</button></div>
                    </form>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="panel-card card p-4 sticky-panel">
                    <h3 class="mb-3"><i class="bi bi-hospital me-2"></i>Current Snapshot</h3>
                    <div class="row g-3">
                        <?php foreach ($latestSnapshots as $ward => $snapshot): ?>
                            <div class="col-12">
                                <div class="metric-box">
                                    <div class="mini-label"><?= strtoupper($ward) ?></div>
                                    <div class="fs-5 fw-bold"><?= (int)$snapshot['occupied_beds'] ?>/<?= (int)$snapshot['total_beds'] ?> occupied</div>
                                    <div class="text-muted"><?= number_format((float)$snapshot['occupancy_rate'],1) ?>% occupancy</div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'scenario'): ?>
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="panel-card card p-4">
                    <h3 class="mb-3"><i class="bi bi-graph-up-arrow me-2"></i>Run Forecast Scenario</h3>
                    <form method="post" class="row g-3">
                        <input type="hidden" name="action" value="run_forecast">
                        <div class="col-md-6"><label class="form-label fw-semibold">Run Name</label><input class="form-control" name="run_name" value="Forecast <?= date('d M Y H:i') ?>"></div>
                        <div class="col-md-6"><label class="form-label fw-semibold">Scenario Type</label><select class="form-select" name="scenario_type"><option value="balanced">Balanced</option><option value="surge">Surge</option><option value="holiday">Holiday Pressure</option><option value="outbreak">Outbreak Alert</option><option value="recovery">Recovery / Discharge Push</option></select></div>
                        <div class="col-md-4"><label class="form-label fw-semibold">Forecast Days</label><input class="form-control" type="number" min="3" max="14" name="forecast_days" value="7"></div>
                        <div class="col-md-4"><label class="form-label fw-semibold">Seasonal Index</label><input class="form-control" type="number" step="0.01" min="0.80" max="1.50" name="seasonal_index" value="1.00"></div>
                        <div class="col-md-4"><label class="form-label fw-semibold">Admissions Pressure</label><input class="form-control" type="number" step="0.01" min="0.70" max="2.00" name="admissions_pressure" value="1.00"></div>
                        <div class="col-md-4"><label class="form-label fw-semibold">Discharge Efficiency</label><input class="form-control" type="number" step="0.01" min="0.70" max="1.50" name="discharge_efficiency" value="1.00"></div>
                        <div class="col-md-4"><label class="form-label fw-semibold">Staff Availability</label><input class="form-control" type="number" step="0.01" min="0.70" max="1.30" name="staff_availability" value="1.00"></div>
                        <div class="col-md-4"><label class="form-label fw-semibold">Outbreak Level</label><input class="form-control" type="number" step="0.01" min="0.00" max="1.50" name="outbreak_level" value="0.00"></div>
                        <div class="col-12"><label class="form-label fw-semibold">Event Multiplier</label><input class="form-control" type="number" step="0.01" min="0.80" max="2.00" name="event_multiplier" value="1.00"></div>
                        <div class="col-12 d-grid"><button class="btn btn-info text-white btn-lg"><i class="bi bi-stars me-2"></i>Generate Bed Forecast</button></div>
                    </form>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="panel-card card p-4 sticky-panel">
                    <h3 class="mb-3"><i class="bi bi-sliders me-2"></i>Expert Controls</h3>
                    <div class="metric-box mb-3"><div class="mini-label">Basic</div><div class="fw-semibold mt-2">Forecast future occupancy using current bed counts and recent snapshots.</div></div>
                    <div class="metric-box mb-3"><div class="mini-label">Advanced</div><div class="fw-semibold mt-2">Model admissions pressure, staffing shortages, discharge efficiency and seasonal shifts.</div></div>
                    <div class="metric-box"><div class="mini-label">Expert</div><div class="fw-semibold mt-2">Stress-test ICU overload, emergency crowding and ward spillover with outbreak and event multipliers.</div></div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'analytics'): ?>
        <div class="row g-4">
            <div class="col-lg-3"><div class="panel-card card p-4 h-100"><h3 class="mb-3"><i class="bi bi-exclamation-triangle me-2"></i>Forecast Risk</h3><div class="metric-box mb-3"><div class="mini-label">Critical Days</div><div class="fs-2 fw-bold text-danger"><?= $criticalForecasts ?></div></div><div class="metric-box mb-3"><div class="mini-label">High Days</div><div class="fs-2 fw-bold text-warning"><?= $highForecasts ?></div></div><div class="metric-box"><div class="mini-label">Avg Predicted Rate</div><div class="fs-2 fw-bold"><?= number_format($avgPredictedRate,1) ?>%</div></div></div></div>
            <div class="col-lg-9"><div class="panel-card card p-4 h-100"><h3 class="mb-3"><i class="bi bi-table me-2"></i>Forecast Detail Matrix</h3><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Date</th><th>Ward</th><th>Predicted Occupied</th><th>Rate</th><th>Risk</th><th>Staffing</th></tr></thead><tbody><?php if ($forecastDetails): ?><?php foreach ($forecastDetails as $row): ?><tr><td><strong><?= date('d M Y', strtotime($row['forecast_date'])) ?></strong></td><td><?= strtoupper($row['ward']) ?></td><td><?= (int)$row['predicted_occupied'] ?>/<?= (int)$row['total_beds'] ?></td><td><?= number_format((float)$row['predicted_rate'],1) ?>%</td><td><span class="badge bg-<?= forecast_risk_badge($row['overload_risk']) ?>"><?= ucfirst($row['overload_risk']) ?></span></td><td><?= htmlspecialchars($row['staffing_need']) ?></td></tr><?php endforeach; ?><?php else: ?><tr><td colspan="6" class="text-muted">Run a forecast to view occupancy analytics.</td></tr><?php endif; ?></tbody></table></div></div></div>
        </div>
    <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>




