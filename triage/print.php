<?php
require_once __DIR__ . '/../config.php';
date_default_timezone_set('Asia/Kolkata');

$caseId = isset($_GET['case']) ? (int)$_GET['case'] : 0;
$case = null;
$notes = [];

if ($caseId > 0) {
    $sql = "SELECT tc.*, p.name AS patient_name, p.contact, p.gender, p.dob, p.blood_group, p.address, p.city, u.name AS doctor_name, u.specialization AS doctor_specialization, b.bed_number, b.type AS bed_type FROM triage_cases tc JOIN patients p ON p.id = tc.patient_id LEFT JOIN users u ON u.id = tc.assigned_doctor_id LEFT JOIN beds b ON b.id = tc.bed_id WHERE tc.id = {$caseId} LIMIT 1";
    $case = $conn->query($sql)->fetch_assoc();

    if ($case) {
        $noteResult = $conn->query("SELECT note_type, note_text, created_at FROM triage_case_notes WHERE triage_case_id = {$caseId} ORDER BY created_at DESC LIMIT 10");
        while ($row = $noteResult->fetch_assoc()) {
            $notes[] = $row;
        }
    }
}

if (!$case) {
    http_response_code(404);
}

$flags = [];
if ($case && !empty($case['emergency_flags'])) {
    $flags = json_decode((string)$case['emergency_flags'], true);
    if (!is_array($flags)) {
        $flags = [];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Triage Slip - CHEP</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; background: #f5f5f5; color: #111827; }
        .page { max-width: 900px; margin: 24px auto; background: #fff; padding: 28px; box-shadow: 0 12px 30px rgba(0,0,0,.08); }
        .top { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #dc2626; padding-bottom: 16px; margin-bottom: 20px; }
        .title { font-size: 30px; font-weight: 700; margin: 0; }
        .sub { color: #6b7280; margin-top: 6px; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; margin-bottom: 20px; }
        .box { border: 1px solid #e5e7eb; border-radius: 12px; padding: 14px; }
        .label { font-size: 12px; text-transform: uppercase; color: #6b7280; letter-spacing: .06em; }
        .value { margin-top: 6px; font-size: 18px; font-weight: 600; }
        .section { margin-bottom: 20px; }
        .section h2 { font-size: 18px; margin: 0 0 10px; }
        .flag { display: inline-block; padding: 6px 10px; background: #fee2e2; color: #991b1b; border-radius: 999px; margin: 0 8px 8px 0; font-size: 13px; }
        .note { border-left: 4px solid #dc2626; background: #fff7f7; padding: 10px 12px; margin-bottom: 10px; }
        .actions { display: flex; gap: 10px; margin-bottom: 16px; }
        .btn { display: inline-block; padding: 10px 14px; border-radius: 10px; border: 1px solid #d1d5db; text-decoration: none; color: #111827; }
        .btn.primary { background: #dc2626; border-color: #dc2626; color: #fff; }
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
        <a class="btn" href="index.php?case=<?= $case ? (int)$case['id'] : 0 ?>&tab=queue">Back to Triage</a>
        <?php if ($case): ?><button class="btn primary" onclick="window.print()">Print Slip</button><?php endif; ?>
    </div>

    <?php if (!$case): ?>
        <h1 class="title">Triage Case Not Found</h1>
        <p class="sub">The requested triage slip could not be loaded.</p>
    <?php else: ?>
        <div class="top">
            <div>
                <h1 class="title">CHEP Smart Triage Slip</h1>
                <div class="sub">Case #<?= (int)$case['id'] ?> · Created <?= date('d M Y, h:i A', strtotime($case['created_at'])) ?></div>
            </div>
            <div style="text-align:right;">
                <div class="label">Priority</div>
                <div class="value"><?= htmlspecialchars(ucfirst($case['priority_level'])) ?></div>
                <div class="sub">Score <?= number_format((float)$case['severity_score'], 1) ?> · <?= htmlspecialchars($case['triage_band']) ?></div>
            </div>
        </div>

        <div class="grid">
            <div class="box"><div class="label">Patient</div><div class="value"><?= htmlspecialchars($case['patient_name']) ?></div><div class="sub"><?= htmlspecialchars($case['contact']) ?><?= !empty($case['blood_group']) ? ' · ' . htmlspecialchars($case['blood_group']) : '' ?></div></div>
            <div class="box"><div class="label">Chief Complaint</div><div class="value"><?= htmlspecialchars($case['chief_complaint']) ?></div><div class="sub">Status: <?= htmlspecialchars(ucwords(str_replace('_', ' ', $case['queue_status']))) ?></div></div>
            <div class="box"><div class="label">Assigned Doctor</div><div class="value"><?= !empty($case['doctor_name']) ? 'Dr. ' . htmlspecialchars($case['doctor_name']) : 'Unassigned' ?></div><div class="sub"><?= !empty($case['doctor_specialization']) ? htmlspecialchars($case['doctor_specialization']) : 'Emergency coverage pending' ?></div></div>
            <div class="box"><div class="label">Emergency Bed</div><div class="value"><?= !empty($case['bed_number']) ? htmlspecialchars($case['bed_number']) : 'Not linked' ?></div><div class="sub"><?= !empty($case['bed_type']) ? htmlspecialchars($case['bed_type']) : 'No bed allocation yet' ?></div></div>
        </div>

        <div class="section">
            <h2>Vital Snapshot</h2>
            <div class="grid">
                <div class="box"><div class="label">Blood Pressure</div><div class="value"><?= $case['systolic_bp'] ?: '-' ?>/<?= $case['diastolic_bp'] ?: '-' ?></div></div>
                <div class="box"><div class="label">Heart Rate</div><div class="value"><?= $case['heart_rate'] ?: '-' ?></div></div>
                <div class="box"><div class="label">SpO2 / Resp Rate</div><div class="value"><?= $case['spo2'] ?: '-' ?> / <?= $case['respiratory_rate'] ?: '-' ?></div></div>
                <div class="box"><div class="label">Temperature / Pain</div><div class="value"><?= $case['temperature'] ?: '-' ?> / <?= $case['pain_score'] ?: '0' ?></div></div>
            </div>
        </div>

        <div class="section">
            <h2>Clinical Summary</h2>
            <p><strong>Symptoms:</strong> <?= nl2br(htmlspecialchars($case['symptoms'])) ?></p>
            <p><strong>Medical History:</strong> <?= nl2br(htmlspecialchars($case['medical_history'] ?: 'None recorded')) ?></p>
            <p><strong>Engine Summary:</strong> <?= htmlspecialchars($case['ml_summary']) ?></p>
        </div>

        <?php if ($flags): ?>
            <div class="section">
                <h2>Emergency Flags</h2>
                <?php foreach ($flags as $flag): ?>
                    <span class="flag"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $flag))) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="section">
            <h2>Recent Case Notes</h2>
            <?php if ($notes): ?>
                <?php foreach ($notes as $note): ?>
                    <div class="note">
                        <div class="label"><?= htmlspecialchars($note['note_type']) ?> · <?= date('d M Y, h:i A', strtotime($note['created_at'])) ?></div>
                        <div style="margin-top:6px;"><?= nl2br(htmlspecialchars($note['note_text'])) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="sub">No case notes recorded yet.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
</body>
</html>


