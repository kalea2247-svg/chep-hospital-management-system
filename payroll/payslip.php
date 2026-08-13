<?php
require_once '../config.php';
date_default_timezone_set('Asia/Kolkata');

function money($amount): string
{
    return 'Rs. ' . number_format((float) $amount, 2);
}

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    die('Invalid payroll record.');
}

$stmt = $conn->prepare("SELECT p.*, u.name AS user_name, u.role FROM payroll p JOIN users u ON p.user_id = u.id WHERE p.id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$payroll = $stmt->get_result()->fetch_assoc();

if (!$payroll) {
    die('Payroll record not found.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payslip | <?= htmlspecialchars($payroll['user_name']) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body { background: #f3f7fb; color: #163047; }
        .slip { max-width: 900px; margin: 32px auto; background: #fff; border: 1px solid #d8e4ee; border-radius: 24px; box-shadow: 0 18px 40px rgba(20, 47, 77, 0.08); overflow: hidden; }
        .slip-header { background: linear-gradient(135deg, #0f766e 0%, #10b981 100%); color: #fff; padding: 28px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; }
        .box { border: 1px solid #d8e4ee; border-radius: 16px; padding: 16px; background: #fff; }
        .label { font-size: 0.82rem; text-transform: uppercase; letter-spacing: 0.04em; color: #5f748b; }
        .value { font-size: 1.1rem; font-weight: 700; }
        @media print { .no-print { display: none !important; } body { background: #fff; } .slip { box-shadow: none; margin: 0; max-width: 100%; border: 0; } }
    </style>
</head>
<body>
<div class="slip">
    <div class="slip-header d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <div class="fs-2 fw-bold">CHEP Payslip</div>
            <div>Payroll period: <?= date('F', mktime(0, 0, 0, (int) $payroll['month'], 1)) ?> <?= (int) $payroll['year'] ?></div>
        </div>
        <div class="no-print d-flex gap-2">
            <button onclick="window.print()" class="btn btn-light">Print</button>
            <a href="index.php?tab=payroll" class="btn btn-outline-light">Back</a>
        </div>
    </div>
    <div class="p-4 p-lg-5">
        <div class="grid mb-4">
            <div class="box"><div class="label">Employee</div><div class="value"><?= htmlspecialchars($payroll['user_name']) ?></div></div>
            <div class="box"><div class="label">Role</div><div class="value"><?= htmlspecialchars($payroll['role']) ?></div></div>
            <div class="box"><div class="label">Status</div><div class="value"><?= htmlspecialchars($payroll['status']) ?></div></div>
            <div class="box"><div class="label">Paid Date</div><div class="value"><?= htmlspecialchars($payroll['paid_date'] ?: 'Not paid') ?></div></div>
        </div>
        <div class="grid mb-4">
            <div class="box"><div class="label">Basic Salary</div><div class="value"><?= money($payroll['basic_salary']) ?></div></div>
            <div class="box"><div class="label">Allowances</div><div class="value"><?= money($payroll['allowances']) ?></div></div>
            <div class="box"><div class="label">Overtime Pay</div><div class="value"><?= money($payroll['overtime_pay']) ?></div></div>
            <div class="box"><div class="label">Gross Salary</div><div class="value"><?= money($payroll['gross_salary']) ?></div></div>
            <div class="box"><div class="label">Deductions</div><div class="value"><?= money($payroll['deductions']) ?></div></div>
            <div class="box"><div class="label">Net Salary</div><div class="value text-success"><?= money($payroll['net_salary']) ?></div></div>
        </div>
        <div class="grid">
            <div class="box"><div class="label">Working Days</div><div class="value"><?= (int) $payroll['working_days'] ?></div></div>
            <div class="box"><div class="label">Present Days</div><div class="value"><?= (int) $payroll['present_days'] ?></div></div>
            <div class="box"><div class="label">Leave Days</div><div class="value"><?= (int) $payroll['leave_days'] ?></div></div>
            <div class="box"><div class="label">Absent Days</div><div class="value"><?= (int) $payroll['absent_days'] ?></div></div>
        </div>
    </div>
</div>
</body>
</html>



