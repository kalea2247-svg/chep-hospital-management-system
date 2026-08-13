<?php
require_once __DIR__ . '/../config.php';
date_default_timezone_set('Asia/Kolkata');

$predictionId = isset($_GET['prediction']) ? (int)$_GET['prediction'] : 0;
$prediction = null;
$notes = [];
$flags = [];

if ($predictionId > 0) {
    $sql = "SELECT irp.*, p.name AS patient_name, p.contact, p.gender, p.dob, p.blood_group, u.name AS doctor_name, u.specialization FROM icu_risk_predictions irp JOIN patients p ON p.id = irp.patient_id LEFT JOIN users u ON u.id = irp.reviewing_doctor_id WHERE irp.id = {$predictionId} LIMIT 1";
    $prediction = $conn->query($sql)->fetch_assoc();
    if ($prediction) {
        $noteResult = $conn->query("SELECT note_type, note_text, created_at FROM icu_prediction_notes WHERE prediction_id = {$predictionId} ORDER BY created_at DESC LIMIT 20");
        while ($row = $noteResult->fetch_assoc()) {
            $notes[] = $row;
        }
        if (!empty($prediction['warning_flags'])) {
            $flags = json_decode((string)$prediction['warning_flags'], true);
            if (!is_array($flags)) {
                $flags = [];
            }
        }
    }
}

if (!$prediction) {
    http_response_code(404);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ICU Assessment - CHEP</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; background: #f5f5f5; color: #111827; }
        .page { max-width: 980px; margin: 24px auto; background: #fff; padding: 28px; box-shadow: 0 12px 30px rgba(0,0,0,.08); }
        .top { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #f59e0b; padding-bottom: 16px; margin-bottom: 20px; }
        .title { font-size: 30px; font-weight: 700; margin: 0; }
        .sub { color: #6b7280; margin-top: 6px; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; margin-bottom: 20px; }
        .box { border: 1px solid #e5e7eb; border-radius: 12px; padding: 14px; }
        .label { font-size: 12px; text-transform: uppercase; color: #6b7280; letter-spacing: .06em; }
        .value { margin-top: 6px; font-size: 18px; font-weight: 600; }
        .section { margin-bottom: 20px; }
        .section h2 { font-size: 18px; margin: 0 0 10px; }
        .flag { display: inline-block; padding: 6px 10px; background: #fff3cd; color: #7c2d12; border-radius: 999px; margin: 0 8px 8px 0; font-size: 13px; }
        .note { border-left: 4px solid #f59e0b; background: #fffbeb; padding: 10px 12px; margin-bottom: 10px; }
        .actions { display: flex; gap: 10px; margin-bottom: 16px; }
        .btn { display: inline-block; padding: 10px 14px; border-radius: 10px; border: 1px solid #d1d5db; text-decoration: none; color: #111827; background: #fff; }
        .btn.primary { background: #f59e0b; border-color: #f59e0b; color: #111827; }
        @media print {
            body { background: #fff; }
            .page { box-shadow: none; margin: 0; max-width: none; }
            .actions { display: none; }
        }
    </style>
</head>
<body>
<div class="page">
    <div class="actions">
        <a class="btn" href="index.php?prediction=<?= $prediction ? (int)$prediction['id'] : 0 ?>&tab=alerts">Back to ICU Prediction</a>
        <?php if ($prediction): ?><button class="btn primary" onclick="window.print()">Print Assessment</button><?php endif; ?>
    </div>

    <?php if (!$prediction): ?>
        <h1 class="title">Prediction Not Found</h1>
        <p class="sub">The requested ICU assessment could not be loaded.</p>
    <?php else: ?>
        <div class="top">
            <div>
                <h1 class="title">CHEP ICU Assessment Sheet</h1>
                <div class="sub">Prediction #<?= (int)$prediction['id'] ?> � Created <?= date('d M Y, h:i A', strtotime($prediction['created_at'])) ?></div>
            </div>
            <div style="text-align:right;">
                <div class="label">Risk</div>
                <div class="value"><?= number_format((float)$prediction['icu_risk_percent'], 1) ?>%</div>
                <div class="sub">Confidence <?= number_format((float)$prediction['confidence_score'], 1) ?>% � <?= htmlspecialchars(ucfirst($prediction['risk_band'])) ?></div>
            </div>
        </div>

        <div class="grid">
            <div class="box"><div class="label">Patient</div><div class="value"><?= htmlspecialchars($prediction['patient_name']) ?></div><div class="sub"><?= htmlspecialchars($prediction['contact']) ?><?= !empty($prediction['blood_group']) ? ' � ' . htmlspecialchars($prediction['blood_group']) : '' ?></div></div>
            <div class="box"><div class="label">Chief Complaint</div><div class="value"><?= htmlspecialchars($prediction['chief_complaint']) ?></div><div class="sub">Alert: <?= htmlspecialchars(ucwords($prediction['alert_status'])) ?></div></div>
            <div class="box"><div class="label">Reviewing Doctor</div><div class="value"><?= !empty($prediction['doctor_name']) ? 'Dr. ' . htmlspecialchars($prediction['doctor_name']) : 'Unassigned' ?></div><div class="sub"><?= !empty($prediction['specialization']) ? htmlspecialchars($prediction['specialization']) : 'Critical care review pending' ?></div></div>
            <div class="box"><div class="label">Disposition</div><div class="value"><?= htmlspecialchars($prediction['disposition'] ?: 'Not defined') ?></div><div class="sub"><?= !empty($prediction['next_review_at']) ? 'Next review ' . date('d M Y, h:i A', strtotime($prediction['next_review_at'])) : 'No review scheduled' ?></div></div>
        </div>

        <div class="section">
            <h2>Vitals and Critical Inputs</h2>
            <div class="grid">
                <div class="box"><div class="label">Blood Pressure</div><div class="value"><?= $prediction['systolic_bp'] ?: '-' ?>/<?= $prediction['diastolic_bp'] ?: '-' ?></div></div>
                <div class="box"><div class="label">Heart Rate</div><div class="value"><?= $prediction['heart_rate'] ?: '-' ?></div></div>
                <div class="box"><div class="label">SpO2 / Resp Rate</div><div class="value"><?= $prediction['spo2'] ?: '-' ?> / <?= $prediction['respiratory_rate'] ?: '-' ?></div></div>
                <div class="box"><div class="label">GCS / Temp</div><div class="value"><?= $prediction['gcs_score'] ?: '-' ?> / <?= $prediction['temperature'] ?: '-' ?></div></div>
                <div class="box"><div class="label">Lactate / Creatinine</div><div class="value"><?= $prediction['lactate_level'] ?: '-' ?> / <?= $prediction['creatinine_level'] ?: '-' ?></div></div>
                <div class="box"><div class="label">Oxygen Support</div><div class="value"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $prediction['oxygen_support'] ?: 'none'))) ?></div></div>
            </div>
        </div>

        <div class="section">
            <h2>Clinical Summary</h2>
            <p><strong>Symptoms:</strong> <?= nl2br(htmlspecialchars($prediction['symptoms'])) ?></p>
            <p><strong>Medical History:</strong> <?= nl2br(htmlspecialchars($prediction['medical_history'] ?: 'None recorded')) ?></p>
            <p><strong>Model Summary:</strong> <?= htmlspecialchars($prediction['model_summary']) ?></p>
            <p><strong>Intervention Plan:</strong> <?= nl2br(htmlspecialchars($prediction['intervention_plan'] ?: 'Not entered')) ?></p>
            <p><strong>Escalation Notes:</strong> <?= nl2br(htmlspecialchars($prediction['escalation_notes'] ?: 'Not entered')) ?></p>
        </div>

        <?php if ($flags): ?>
            <div class="section">
                <h2>Warning Flags</h2>
                <?php foreach ($flags as $flag): ?>
                    <span class="flag"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $flag))) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="section">
            <h2>Assessment Timeline</h2>
            <?php if ($notes): ?>
                <?php foreach ($notes as $note): ?>
                    <div class="note">
                        <div class="label"><?= htmlspecialchars($note['note_type']) ?> � <?= date('d M Y, h:i A', strtotime($note['created_at'])) ?></div>
                        <div style="margin-top:6px;"><?= nl2br(htmlspecialchars($note['note_text'])) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="sub">No assessment notes recorded yet.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
</body>
</html>


