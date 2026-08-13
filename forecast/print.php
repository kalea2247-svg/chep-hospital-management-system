<?php
require_once __DIR__ . '/../config.php';
date_default_timezone_set('Asia/Kolkata');

$runId = isset($_GET['run']) ? (int)$_GET['run'] : 0;
$run = null;
$details = [];
if ($runId > 0) {
    $run = $conn->query("SELECT * FROM bed_forecast_runs WHERE id = {$runId} LIMIT 1")->fetch_assoc();
    if ($run) {
        $result = $conn->query("SELECT * FROM bed_forecast_details WHERE forecast_run_id = {$runId} ORDER BY forecast_date ASC, FIELD(ward,'overall','icu','emergency','general','private')");
        while ($row = $result->fetch_assoc()) { $details[] = $row; }
    }
}
if (!$run) { http_response_code(404); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Bed Forecast Report - CHEP</title>
<style>
body{font-family:Arial,sans-serif;margin:0;background:#f5f5f5;color:#111827}.page{max-width:980px;margin:24px auto;background: #fff;padding:28px;box-shadow:0 12px 30px rgba(0,0,0,.08)}
.top{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #38bdf8;padding-bottom:16px;margin-bottom:20px}.title{font-size:30px;font-weight:700;margin:0}.sub{color:#6b7280;margin-top:6px}
.table{width:100%;border-collapse:collapse}.table th,.table td{border:1px solid #e5e7eb;padding:10px;text-align:left}.table th{background:#f0f9ff}.actions{display:flex;gap:10px;margin-bottom:16px}.btn{display:inline-block;padding:10px 14px;border-radius:10px;border:1px solid #d1d5db;text-decoration:none;color:#111827;background:#fff}.btn.primary{background:#38bdf8;border-color:#38bdf8;color:#fff}
@media print{body{background:#fff}.page{box-shadow:none;margin:0;max-width:none}.actions{display:none}}
</style>
</head>
<body><div class="page"><div class="actions"><a class="btn" href="index.php?run=<?= $run ? (int)$run['id'] : 0 ?>&tab=dashboard">Back to Forecast</a><?php if ($run): ?><button class="btn primary" onclick="window.print()">Print Report</button><?php endif; ?></div>
<?php if (!$run): ?><h1 class="title">Forecast Not Found</h1><p class="sub">The requested forecast report could not be loaded.</p><?php else: ?>
<div class="top"><div><h1 class="title">CHEP Bed Forecast Report</h1><div class="sub"><?= htmlspecialchars($run['run_name']) ?> · <?= htmlspecialchars(ucwords(str_replace('_',' ',$run['scenario_type']))) ?></div></div><div style="text-align:right"><div class="sub">Generated <?= date('d M Y, h:i A', strtotime($run['created_at'])) ?></div><div class="sub">Forecast Days: <?= (int)$run['forecast_days'] ?></div></div></div>
<table class="table"><thead><tr><th>Date</th><th>Ward</th><th>Predicted Occupied</th><th>Rate</th><th>Risk</th><th>Staffing</th><th>Action</th></tr></thead><tbody><?php foreach ($details as $row): ?><tr><td><?= date('d M Y', strtotime($row['forecast_date'])) ?></td><td><?= strtoupper($row['ward']) ?></td><td><?= (int)$row['predicted_occupied'] ?>/<?= (int)$row['total_beds'] ?></td><td><?= number_format((float)$row['predicted_rate'],1) ?>%</td><td><?= htmlspecialchars(ucfirst($row['overload_risk'])) ?></td><td><?= htmlspecialchars($row['staffing_need']) ?></td><td><?= htmlspecialchars($row['recommended_action']) ?></td></tr><?php endforeach; ?></tbody></table>
<?php endif; ?></div></body></html>


