<?php
require_once '../config.php';
date_default_timezone_set('Asia/Kolkata');

function payroll_redirect(string $message, string $type = 'success', array $extra = []): void
{
    $_SESSION['payroll_flash'] = ['message' => $message, 'type' => $type];
    $query = $extra ? ('?' . http_build_query($extra)) : '';
    header('Location: ' . BASE_URL . 'payroll/index.php' . $query);
    exit;
}

function payroll_currency($amount): string
{
    return 'Rs. ' . number_format((float) $amount, 2);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_attendance') {
        $user_id = (int) ($_POST['user_id'] ?? 0);
        $attendance_action = $_POST['attendance_action'] ?? '';
        $date = date('Y-m-d');
        $time = date('H:i:s');

        if ($user_id <= 0 || !in_array($attendance_action, ['check_in', 'check_out'], true)) {
            payroll_redirect('Choose a staff member and a valid attendance action.', 'danger');
        }

        $stmt = $conn->prepare("SELECT * FROM staff_attendance WHERE user_id = ? AND date = ?");
        $stmt->bind_param('is', $user_id, $date);
        $stmt->execute();
        $record = $stmt->get_result()->fetch_assoc();

        if ($attendance_action === 'check_in') {
            if ($record) {
                payroll_redirect('This user is already checked in for today.', 'warning', ['tab' => 'attendance']);
            }

            $insert = $conn->prepare("INSERT INTO staff_attendance (user_id, date, check_in, status) VALUES (?, ?, ?, 'present')");
            $insert->bind_param('iss', $user_id, $date, $time);

            if ($insert->execute()) {
                payroll_redirect('Check-in saved successfully.', 'success', ['tab' => 'attendance']);
            }

            payroll_redirect('Failed to save check-in.', 'danger', ['tab' => 'attendance']);
        }

        if (!$record) {
            payroll_redirect('No check-in record found for today.', 'warning', ['tab' => 'attendance']);
        }

        if (!empty($record['check_out'])) {
            payroll_redirect('This user is already checked out for today.', 'warning', ['tab' => 'attendance']);
        }

        $check_in = strtotime($record['check_in']);
        $check_out = strtotime($time);
        $work_hours = max(0, round(($check_out - $check_in) / 3600, 2));

        $update = $conn->prepare("UPDATE staff_attendance SET check_out = ?, work_hours = ? WHERE user_id = ? AND date = ?");
        $update->bind_param('sdis', $time, $work_hours, $user_id, $date);

        if ($update->execute()) {
            payroll_redirect('Check-out saved successfully.', 'success', ['tab' => 'attendance']);
        }

        payroll_redirect('Failed to save check-out.', 'danger', ['tab' => 'attendance']);
    }

    if ($action === 'apply_leave') {
        $user_id = (int) ($_POST['user_id'] ?? 0);
        $leave_type = trim($_POST['leave_type'] ?? '');
        $start_date = trim($_POST['start_date'] ?? '');
        $end_date = trim($_POST['end_date'] ?? '');
        $reason = trim($_POST['reason'] ?? '');

        if ($user_id <= 0 || $leave_type === '' || $start_date === '' || $end_date === '' || $reason === '') {
            payroll_redirect('All leave request fields are required.', 'danger', ['tab' => 'leave']);
        }

        $start = new DateTime($start_date);
        $end = new DateTime($end_date);
        if ($end < $start) {
            payroll_redirect('End date cannot be earlier than start date.', 'warning', ['tab' => 'leave']);
        }

        $total_days = $start->diff($end)->days + 1;
        $insert = $conn->prepare("INSERT INTO leave_requests (user_id, leave_type, start_date, end_date, total_days, reason) VALUES (?, ?, ?, ?, ?, ?)");
        $insert->bind_param('isssis', $user_id, $leave_type, $start_date, $end_date, $total_days, $reason);

        if ($insert->execute()) {
            payroll_redirect('Leave request submitted successfully.', 'success', ['tab' => 'leave']);
        }

        payroll_redirect('Failed to submit leave request.', 'danger', ['tab' => 'leave']);
    }

    if ($action === 'update_leave_status') {
        $leave_id = (int) ($_POST['leave_id'] ?? 0);
        $leave_status = trim($_POST['leave_status'] ?? '');

        if ($leave_id <= 0 || !in_array($leave_status, ['approved', 'rejected'], true)) {
            payroll_redirect('Invalid leave status update request.', 'danger', ['tab' => 'leave']);
        }

        $approved_by = isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null;
        $approved_at = date('Y-m-d H:i:s');
        $remarks = $leave_status === 'approved' ? 'Approved from payroll dashboard' : 'Rejected from payroll dashboard';

        $update = $conn->prepare("UPDATE leave_requests SET status = ?, approved_by = ?, approved_at = ?, remarks = ? WHERE id = ?");
        $update->bind_param('sissi', $leave_status, $approved_by, $approved_at, $remarks, $leave_id);

        if ($update->execute()) {
            payroll_redirect('Leave request updated successfully.', 'success', ['tab' => 'leave']);
        }

        payroll_redirect('Failed to update leave request.', 'danger', ['tab' => 'leave']);
    }

    if ($action === 'save_salary') {
        $user_id = (int) ($_POST['user_id'] ?? 0);
        $basic_salary = (float) ($_POST['basic_salary'] ?? 0);
        $hra = (float) ($_POST['hra'] ?? 0);
        $medical_allowance = (float) ($_POST['medical_allowance'] ?? 0);
        $transport_allowance = (float) ($_POST['transport_allowance'] ?? 0);
        $other_allowance = (float) ($_POST['other_allowance'] ?? 0);
        $provident_fund = (float) ($_POST['provident_fund'] ?? 0);
        $professional_tax = (float) ($_POST['professional_tax'] ?? 0);
        $income_tax = (float) ($_POST['income_tax'] ?? 0);
        $effective_from = trim($_POST['effective_from'] ?? '');

        if ($user_id <= 0 || $basic_salary <= 0 || $effective_from === '') {
            payroll_redirect('User, basic salary and effective date are required.', 'danger', ['tab' => 'salary']);
        }

        $insert = $conn->prepare("
            INSERT INTO salary_structure
            (user_id, basic_salary, hra, medical_allowance, transport_allowance, other_allowance, provident_fund, professional_tax, income_tax, effective_from)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insert->bind_param('idddddddds', $user_id, $basic_salary, $hra, $medical_allowance, $transport_allowance, $other_allowance, $provident_fund, $professional_tax, $income_tax, $effective_from);

        if ($insert->execute()) {
            payroll_redirect('Salary structure saved successfully.', 'success', ['tab' => 'salary', 'user_id' => $user_id]);
        }

        payroll_redirect('Failed to save salary structure.', 'danger', ['tab' => 'salary']);
    }

    if ($action === 'calculate_payroll') {
        $user_id = (int) ($_POST['user_id'] ?? 0);
        $month = (int) ($_POST['month'] ?? date('n'));
        $year = (int) ($_POST['year'] ?? date('Y'));

        if ($user_id <= 0) {
            payroll_redirect('Select a staff member for payroll calculation.', 'danger', ['tab' => 'payroll']);
        }

        $salary_stmt = $conn->prepare("SELECT * FROM salary_structure WHERE user_id = ? ORDER BY effective_from DESC LIMIT 1");
        $salary_stmt->bind_param('i', $user_id);
        $salary_stmt->execute();
        $salary = $salary_stmt->get_result()->fetch_assoc();

        if (!$salary) {
            payroll_redirect('Please save a salary structure before calculating payroll.', 'warning', ['tab' => 'salary', 'user_id' => $user_id]);
        }

        $attendance_stmt = $conn->prepare("
            SELECT
                SUM(CASE WHEN status IN ('present', 'late', 'half_day') THEN 1 ELSE 0 END) AS present_days,
                SUM(CASE WHEN status = 'leave' THEN 1 ELSE 0 END) AS leave_days,
                SUM(COALESCE(overtime_hours, 0)) AS overtime_hours
            FROM staff_attendance
            WHERE user_id = ? AND MONTH(date) = ? AND YEAR(date) = ?
        ");
        $attendance_stmt->bind_param('iii', $user_id, $month, $year);
        $attendance_stmt->execute();
        $attendance = $attendance_stmt->get_result()->fetch_assoc() ?: [];

        $working_days = cal_days_in_month(CAL_GREGORIAN, $month, $year);
        $present_days = (int) ($attendance['present_days'] ?? 0);
        $leave_days = (int) ($attendance['leave_days'] ?? 0);
        $overtime_hours = (float) ($attendance['overtime_hours'] ?? 0);
        $absent_days = max(0, $working_days - $present_days - $leave_days);

        $basic_salary = (float) $salary['basic_salary'];
        $allowances = (float) $salary['hra'] + (float) $salary['medical_allowance'] + (float) $salary['transport_allowance'] + (float) $salary['other_allowance'];
        $per_day_salary = $working_days > 0 ? ($basic_salary / $working_days) : 0;
        $absent_deduction = $per_day_salary * $absent_days;
        $overtime_pay = $working_days > 0 ? (($basic_salary / ($working_days * 8)) * $overtime_hours * 1.5) : 0;

        $gross_salary = $basic_salary + $allowances + $overtime_pay;
        $deductions = (float) $salary['provident_fund'] + (float) $salary['professional_tax'] + (float) $salary['income_tax'] + $absent_deduction;
        $net_salary = $gross_salary - $deductions;

        $insert = $conn->prepare("
            INSERT INTO payroll
            (user_id, month, year, basic_salary, allowances, overtime_pay, deductions, gross_salary, net_salary, working_days, present_days, leave_days, absent_days, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
            ON DUPLICATE KEY UPDATE
                basic_salary = VALUES(basic_salary), allowances = VALUES(allowances), overtime_pay = VALUES(overtime_pay),
                deductions = VALUES(deductions), gross_salary = VALUES(gross_salary), net_salary = VALUES(net_salary),
                working_days = VALUES(working_days), present_days = VALUES(present_days), leave_days = VALUES(leave_days), absent_days = VALUES(absent_days), status = 'pending'
        ");
        $insert->bind_param('iiidddddiiiii', $user_id, $month, $year, $basic_salary, $allowances, $overtime_pay, $deductions, $gross_salary, $net_salary, $working_days, $present_days, $leave_days, $absent_days);

        if ($insert->execute()) {
            $_SESSION['payroll_result'] = [
                'user_id' => $user_id, 'month' => $month, 'year' => $year, 'basic_salary' => $basic_salary,
                'allowances' => $allowances, 'overtime_pay' => $overtime_pay, 'gross_salary' => $gross_salary,
                'deductions' => $deductions, 'net_salary' => $net_salary, 'working_days' => $working_days,
                'present_days' => $present_days, 'leave_days' => $leave_days, 'absent_days' => $absent_days, 'overtime_hours' => $overtime_hours
            ];
            payroll_redirect('Payroll calculated successfully.', 'success', ['tab' => 'payroll', 'user_id' => $user_id, 'month' => $month, 'year' => $year]);
        }

        payroll_redirect('Failed to calculate payroll.', 'danger', ['tab' => 'payroll']);
    }

    if ($action === 'update_payroll_status') {
        $payroll_id = (int) ($_POST['payroll_id'] ?? 0);
        $payroll_status = trim($_POST['payroll_status'] ?? 'pending');

        if ($payroll_id <= 0 || !in_array($payroll_status, ['pending', 'paid', 'hold'], true)) {
            payroll_redirect('Invalid payroll status update request.', 'danger', ['tab' => 'payroll']);
        }

        $paid_date = $payroll_status === 'paid' ? date('Y-m-d') : null;
        $update = $conn->prepare("UPDATE payroll SET status = ?, paid_date = ? WHERE id = ?");
        $update->bind_param('ssi', $payroll_status, $paid_date, $payroll_id);

        if ($update->execute()) {
            payroll_redirect('Payroll status updated successfully.', 'success', ['tab' => 'payroll']);
        }

        payroll_redirect('Failed to update payroll status.', 'danger', ['tab' => 'payroll']);
    }
}

$active_tab = $_GET['tab'] ?? 'attendance';
$selected_user_id = (int) ($_GET['user_id'] ?? 0);
$selected_month = (int) ($_GET['month'] ?? date('n'));
$selected_year = (int) ($_GET['year'] ?? date('Y'));
$flash = $_SESSION['payroll_flash'] ?? null;
$payroll_result = $_SESSION['payroll_result'] ?? null;
unset($_SESSION['payroll_flash'], $_SESSION['payroll_result']);

$staff_users = $conn->query("SELECT id, name, role, status FROM users WHERE role IN ('doctor', 'receptionist', 'pharmacist', 'lab_technician', 'billing_staff', 'admin') ORDER BY name ASC");
$today = date('Y-m-d');
$today_attendance = $conn->query("SELECT a.*, u.name AS user_name, u.role FROM staff_attendance a JOIN users u ON a.user_id = u.id WHERE a.date = '$today' ORDER BY u.name ASC");
$recent_leaves = $conn->query("SELECT l.*, u.name AS user_name FROM leave_requests l JOIN users u ON l.user_id = u.id ORDER BY l.created_at DESC LIMIT 12");
$recent_payroll = $conn->query("SELECT p.*, u.name AS user_name FROM payroll p JOIN users u ON p.user_id = u.id ORDER BY p.year DESC, p.month DESC, u.name ASC LIMIT 12");
$salary_snapshots = $conn->query("SELECT s.*, u.name AS user_name FROM salary_structure s JOIN users u ON s.user_id = u.id ORDER BY s.effective_from DESC, u.name ASC LIMIT 12");
$month_summary = $conn->query("SELECT COUNT(*) AS attendance_rows, SUM(CASE WHEN status IN ('present', 'late', 'half_day') THEN 1 ELSE 0 END) AS present_rows, SUM(CASE WHEN status = 'leave' THEN 1 ELSE 0 END) AS leave_rows, SUM(COALESCE(work_hours, 0)) AS total_hours FROM staff_attendance WHERE MONTH(date) = $selected_month AND YEAR(date) = $selected_year")->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Attendance & Payroll | CHEP</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root { --payroll-primary: #0f766e; --payroll-ink: #17324d; --payroll-border: #d8e4ee; --payroll-soft: #eef8f5; }
        body { background: linear-gradient(180deg, #edf8f4 0%, #fff 100%); color: var(--payroll-ink); }
        .payroll-nav { background: #fff; border-bottom: 3px solid #10b981; box-shadow: 0 4px 18px rgba(17, 41, 69, 0.06); }
        .payroll-nav-inner { max-width: 1320px; margin: 0 auto; padding: 0.7rem 1.25rem; }
        .payroll-brand { display: inline-flex; align-items: center; gap: 0.6rem; color: var(--payroll-ink); text-decoration: none; font-size: 1.35rem; font-weight: 500; line-height: 1; }
        .payroll-brand i { font-size: 1.45rem; }
        .shell { max-width: 1320px; }
        .hero, .panel { background: #fff; border: 1px solid var(--payroll-border); border-radius: 24px; box-shadow: 0 18px 40px rgba(20, 47, 77, 0.08); }
        .hero { background: linear-gradient(135deg, #0f766e 0%, #10b981 55%, #0d5c55 100%); color: #fff; overflow: hidden; position: relative; }
        .hero::after { content: ""; position: absolute; width: 260px; height: 260px; right: -80px; bottom: -120px; border-radius: 50%; background: rgba(255,255,255,0.12); }
        .stat-card { background: rgba(255,255,255,0.14); border: 1px solid rgba(255,255,255,0.24); border-radius: 18px; padding: 1rem; }
        .stat-card .value { font-size: 1.8rem; font-weight: 800; line-height: 1; }
        .tab-chip { border: 1px solid var(--payroll-border); background: #fff; color: var(--payroll-ink); border-radius: 999px; padding: 0.65rem 1rem; font-weight: 700; text-decoration: none; }
        .tab-chip.active { background: var(--payroll-primary); color: #fff; border-color: var(--payroll-primary); }
        .section-title { font-weight: 800; color: #0f5a55; }
        .mini-card { background: var(--payroll-soft); border: 1px solid #cdebe3; border-radius: 18px; padding: 1rem; height: 100%; }
        .table-shell { border: 1px solid var(--payroll-border); border-radius: 18px; overflow: hidden; }
        .table thead th { background: #f4fbf8; border-bottom: 1px solid var(--payroll-border); color: #0f5a55; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.04em; }
        .result-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; }
        .result-box { border: 1px solid var(--payroll-border); border-radius: 16px; padding: 0.9rem; background: #fff; }
        .live-clock { display: inline-flex; align-items: center; gap: 0.6rem; padding: 0.7rem 1rem; border-radius: 16px; background: rgba(255,255,255,0.14); border: 1px solid rgba(255,255,255,0.24); font-weight: 700; }
        .live-clock .small { opacity: 0.85; }
    </style>
</head>
<body>
<nav class="payroll-nav"><div class="payroll-nav-inner"><a href="../index.php" class="payroll-brand"><i class="bi bi-hospital"></i><span>CHEP</span></a></div></nav>
<div class="container py-4 py-lg-5 shell">
    <div class="hero p-4 p-lg-5 mb-4"><div class="row g-4 align-items-center"><div class="col-lg-7"><div class="text-uppercase small fw-bold mb-2 opacity-75">Attendance and Payroll</div><h1 class="display-6 fw-bold mb-3">Manage staff attendance, leave and payroll in one dashboard.</h1><p class="lead mb-3 mb-lg-0">Mark attendance, submit leave requests, maintain salary structures and calculate monthly payroll directly from MySQL-backed records.</p><div class="live-clock"><i class="bi bi-clock-history"></i><div><div id="liveDateTime"><?= htmlspecialchars(date('d M Y, h:i:s A')) ?></div><div class="small">Current system time</div></div></div></div><div class="col-lg-5"><div class="row g-3"><div class="col-6"><div class="stat-card"><div class="value"><?= (int) ($month_summary['attendance_rows'] ?? 0) ?></div><div class="small">Attendance Rows</div></div></div><div class="col-6"><div class="stat-card"><div class="value"><?= (int) ($month_summary['present_rows'] ?? 0) ?></div><div class="small">Present Entries</div></div></div><div class="col-6"><div class="stat-card"><div class="value"><?= (int) ($month_summary['leave_rows'] ?? 0) ?></div><div class="small">Leave Entries</div></div></div><div class="col-6"><div class="stat-card"><div class="value"><?= number_format((float) ($month_summary['total_hours'] ?? 0), 1) ?></div><div class="small">Work Hours</div></div></div></div></div></div></div>
    <?php if ($flash): ?><div class="alert alert-<?= htmlspecialchars($flash['type']) ?>"><?= htmlspecialchars($flash['message']) ?></div><?php endif; ?>
    <div class="d-flex flex-wrap gap-2 mb-4"><a href="?tab=attendance" class="tab-chip <?= $active_tab === 'attendance' ? 'active' : '' ?>"><i class="bi bi-fingerprint me-2"></i>Attendance</a><a href="?tab=leave" class="tab-chip <?= $active_tab === 'leave' ? 'active' : '' ?>"><i class="bi bi-calendar-check me-2"></i>Leave</a><a href="?tab=salary" class="tab-chip <?= $active_tab === 'salary' ? 'active' : '' ?>"><i class="bi bi-wallet2 me-2"></i>Salary Structure</a><a href="?tab=payroll" class="tab-chip <?= $active_tab === 'payroll' ? 'active' : '' ?>"><i class="bi bi-cash-stack me-2"></i>Payroll</a></div>
    <?php if ($active_tab === 'attendance'): ?>
    <div class="row g-4"><div class="col-lg-4"><div class="panel p-4"><h2 class="section-title h4 mb-3"><i class="bi bi-fingerprint me-2"></i>Mark Attendance</h2><form method="post" class="row g-3"><input type="hidden" name="action" value="mark_attendance"><div class="col-12"><label class="form-label fw-semibold">Staff Member</label><select name="user_id" class="form-select" required><option value="">Select staff</option><?php if ($staff_users): mysqli_data_seek($staff_users, 0); while ($user = $staff_users->fetch_assoc()): ?><option value="<?= (int) $user['id'] ?>"><?= htmlspecialchars($user['name']) ?> (<?= htmlspecialchars($user['role']) ?>)</option><?php endwhile; endif; ?></select></div><div class="col-12"><label class="form-label fw-semibold">Action</label><select name="attendance_action" class="form-select" required><option value="check_in">Check In</option><option value="check_out">Check Out</option></select></div><div class="col-12 d-grid"><button type="submit" class="btn btn-success btn-lg"><i class="bi bi-fingerprint me-2"></i>Save Attendance</button></div></form><div class="mini-card mt-4"><div class="fw-semibold mb-2">How it works</div><div class="small text-muted">Choose a staff member, record check-in or check-out, and the page updates today's attendance directly in MySQL.</div></div></div></div><div class="col-lg-8"><div class="panel p-4"><div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><h2 class="section-title h4 mb-0"><i class="bi bi-calendar-day me-2"></i>Today's Attendance</h2><span class="badge text-bg-light border"><?= htmlspecialchars($today) ?></span></div><div class="table-shell"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Name</th><th>Role</th><th>Check In</th><th>Check Out</th><th>Status</th><th>Hours</th></tr></thead><tbody><?php if ($today_attendance && $today_attendance->num_rows > 0): ?><?php while ($row = $today_attendance->fetch_assoc()): ?><tr><td><?= htmlspecialchars($row['user_name']) ?></td><td><?= htmlspecialchars($row['role']) ?></td><td><?= htmlspecialchars($row['check_in'] ?: '-') ?></td><td><?= htmlspecialchars($row['check_out'] ?: '-') ?></td><td><span class="badge text-bg-success"><?= htmlspecialchars($row['status']) ?></span></td><td><?= htmlspecialchars($row['work_hours']) ?></td></tr><?php endwhile; ?><?php else: ?><tr><td colspan="6" class="text-center text-muted py-4">No attendance recorded for today.</td></tr><?php endif; ?></tbody></table></div></div></div></div></div>
    <?php endif; ?>

    <?php if ($active_tab === 'leave'): ?>
    <div class="row g-4"><div class="col-lg-4"><div class="panel p-4"><h2 class="section-title h4 mb-3"><i class="bi bi-send-check me-2"></i>Apply Leave</h2><form method="post" class="row g-3"><input type="hidden" name="action" value="apply_leave"><div class="col-12"><label class="form-label fw-semibold">Staff Member</label><select name="user_id" class="form-select" required><option value="">Select staff</option><?php if ($staff_users): mysqli_data_seek($staff_users, 0); while ($user = $staff_users->fetch_assoc()): ?><option value="<?= (int) $user['id'] ?>"><?= htmlspecialchars($user['name']) ?> (<?= htmlspecialchars($user['role']) ?>)</option><?php endwhile; endif; ?></select></div><div class="col-12"><label class="form-label fw-semibold">Leave Type</label><select name="leave_type" class="form-select" required><option value="casual">Casual</option><option value="sick">Sick</option><option value="earned">Earned</option><option value="maternity">Maternity</option><option value="unpaid">Unpaid</option></select></div><div class="col-md-6"><label class="form-label fw-semibold">Start Date</label><input type="date" name="start_date" class="form-control" required></div><div class="col-md-6"><label class="form-label fw-semibold">End Date</label><input type="date" name="end_date" class="form-control" required></div><div class="col-12"><label class="form-label fw-semibold">Reason</label><textarea name="reason" class="form-control" rows="4" required></textarea></div><div class="col-12 d-grid"><button type="submit" class="btn btn-primary btn-lg"><i class="bi bi-send me-2"></i>Submit Leave Request</button></div></form></div></div><div class="col-lg-8"><div class="panel p-4"><h2 class="section-title h4 mb-3"><i class="bi bi-clock-history me-2"></i>Recent Leave Requests</h2><div class="table-shell"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Name</th><th>Type</th><th>Dates</th><th>Days</th><th>Status</th><th>Reason</th><th>Action</th></tr></thead><tbody><?php if ($recent_leaves && $recent_leaves->num_rows > 0): ?><?php while ($leave = $recent_leaves->fetch_assoc()): ?><tr><td><?= htmlspecialchars($leave['user_name']) ?></td><td><?= htmlspecialchars($leave['leave_type']) ?></td><td><?= htmlspecialchars($leave['start_date']) ?> to <?= htmlspecialchars($leave['end_date']) ?></td><td><?= (int) $leave['total_days'] ?></td><td><span class="badge text-bg-warning"><?= htmlspecialchars($leave['status']) ?></span></td><td><?= htmlspecialchars($leave['reason']) ?></td><td><?php if ($leave['status'] === 'pending'): ?><div class="d-flex gap-2"><form method="post" class="m-0"><input type="hidden" name="action" value="update_leave_status"><input type="hidden" name="leave_id" value="<?= (int) $leave['id'] ?>"><input type="hidden" name="leave_status" value="approved"><button type="submit" class="btn btn-sm btn-success"><i class="bi bi-check2-circle me-1"></i>Approve</button></form><form method="post" class="m-0"><input type="hidden" name="action" value="update_leave_status"><input type="hidden" name="leave_id" value="<?= (int) $leave['id'] ?>"><input type="hidden" name="leave_status" value="rejected"><button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle me-1"></i>Reject</button></form></div><?php else: ?><span class="text-muted small">Updated</span><?php endif; ?></td></tr><?php endwhile; ?><?php else: ?><tr><td colspan="7" class="text-center text-muted py-4">No leave requests found.</td></tr><?php endif; ?></tbody></table></div></div></div></div></div>
    <?php endif; ?>

    <?php if ($active_tab === 'salary'): ?>
    <div class="row g-4"><div class="col-lg-5"><div class="panel p-4"><h2 class="section-title h4 mb-3"><i class="bi bi-wallet2 me-2"></i>Salary Structure</h2><form method="post" class="row g-3"><input type="hidden" name="action" value="save_salary"><div class="col-12"><label class="form-label fw-semibold">Staff Member</label><select name="user_id" class="form-select" required><option value="">Select staff</option><?php if ($staff_users): mysqli_data_seek($staff_users, 0); while ($user = $staff_users->fetch_assoc()): ?><option value="<?= (int) $user['id'] ?>" <?= $selected_user_id === (int) $user['id'] ? 'selected' : '' ?>><?= htmlspecialchars($user['name']) ?> (<?= htmlspecialchars($user['role']) ?>)</option><?php endwhile; endif; ?></select></div><div class="col-md-6"><label class="form-label fw-semibold">Basic Salary</label><input type="number" step="0.01" min="0" name="basic_salary" class="form-control" required></div><div class="col-md-6"><label class="form-label fw-semibold">HRA</label><input type="number" step="0.01" min="0" name="hra" class="form-control" value="0"></div><div class="col-md-6"><label class="form-label fw-semibold">Medical Allowance</label><input type="number" step="0.01" min="0" name="medical_allowance" class="form-control" value="0"></div><div class="col-md-6"><label class="form-label fw-semibold">Transport Allowance</label><input type="number" step="0.01" min="0" name="transport_allowance" class="form-control" value="0"></div><div class="col-md-6"><label class="form-label fw-semibold">Other Allowance</label><input type="number" step="0.01" min="0" name="other_allowance" class="form-control" value="0"></div><div class="col-md-6"><label class="form-label fw-semibold">Provident Fund</label><input type="number" step="0.01" min="0" name="provident_fund" class="form-control" value="0"></div><div class="col-md-6"><label class="form-label fw-semibold">Professional Tax</label><input type="number" step="0.01" min="0" name="professional_tax" class="form-control" value="0"></div><div class="col-md-6"><label class="form-label fw-semibold">Income Tax</label><input type="number" step="0.01" min="0" name="income_tax" class="form-control" value="0"></div><div class="col-12"><label class="form-label fw-semibold">Effective From</label><input type="date" name="effective_from" class="form-control" value="<?= date('Y-m-d') ?>" required></div><div class="col-12 d-grid"><button type="submit" class="btn btn-success btn-lg"><i class="bi bi-save me-2"></i>Save Salary Structure</button></div></form></div></div><div class="col-lg-7"><div class="panel p-4"><h2 class="section-title h4 mb-3"><i class="bi bi-clock-history me-2"></i>Recent Salary Structures</h2><div class="table-shell"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Name</th><th>Effective From</th><th>Basic</th><th>Allowances</th><th>Deductions</th></tr></thead><tbody><?php if ($salary_snapshots && $salary_snapshots->num_rows > 0): ?><?php while ($salary_row = $salary_snapshots->fetch_assoc()): ?><?php $allowance_total = $salary_row['hra'] + $salary_row['medical_allowance'] + $salary_row['transport_allowance'] + $salary_row['other_allowance']; ?><?php $deduction_total = $salary_row['provident_fund'] + $salary_row['professional_tax'] + $salary_row['income_tax']; ?><tr><td><?= htmlspecialchars($salary_row['user_name']) ?></td><td><?= htmlspecialchars($salary_row['effective_from']) ?></td><td><?= payroll_currency($salary_row['basic_salary']) ?></td><td><?= payroll_currency($allowance_total) ?></td><td><?= payroll_currency($deduction_total) ?></td></tr><?php endwhile; ?><?php else: ?><tr><td colspan="5" class="text-center text-muted py-4">No salary structures saved yet.</td></tr><?php endif; ?></tbody></table></div></div></div></div></div>
    <?php endif; ?>
    <?php if ($active_tab === 'payroll'): ?>
    <div class="row g-4"><div class="col-lg-4"><div class="panel p-4"><h2 class="section-title h4 mb-3"><i class="bi bi-calculator me-2"></i>Calculate Payroll</h2><form method="post" class="row g-3"><input type="hidden" name="action" value="calculate_payroll"><div class="col-12"><label class="form-label fw-semibold">Staff Member</label><select name="user_id" class="form-select" required><option value="">Select staff</option><?php if ($staff_users): mysqli_data_seek($staff_users, 0); while ($user = $staff_users->fetch_assoc()): ?><option value="<?= (int) $user['id'] ?>" <?= $selected_user_id === (int) $user['id'] ? 'selected' : '' ?>><?= htmlspecialchars($user['name']) ?> (<?= htmlspecialchars($user['role']) ?>)</option><?php endwhile; endif; ?></select></div><div class="col-md-6"><label class="form-label fw-semibold">Month</label><select name="month" class="form-select"><?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= $selected_month === $m ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option><?php endfor; ?></select></div><div class="col-md-6"><label class="form-label fw-semibold">Year</label><input type="number" name="year" class="form-control" value="<?= $selected_year ?>" min="2020" max="2100"></div><div class="col-12 d-grid"><button type="submit" class="btn btn-dark btn-lg"><i class="bi bi-calculator me-2"></i>Calculate Payroll</button></div></form><div class="mini-card mt-4"><div class="fw-semibold mb-2">Payroll logic</div><div class="small text-muted">Net pay is calculated from salary structure, attendance, leave count, overtime and deduction fields for the selected month.</div></div></div></div><div class="col-lg-8"><div class="panel p-4 mb-4"><h2 class="section-title h4 mb-3"><i class="bi bi-graph-up me-2"></i>Latest Calculation Result</h2><?php if ($payroll_result): ?><div class="result-grid"><div class="result-box"><div class="small text-muted">Basic</div><div class="fw-bold"><?= payroll_currency($payroll_result['basic_salary']) ?></div></div><div class="result-box"><div class="small text-muted">Allowances</div><div class="fw-bold"><?= payroll_currency($payroll_result['allowances']) ?></div></div><div class="result-box"><div class="small text-muted">Overtime Pay</div><div class="fw-bold"><?= payroll_currency($payroll_result['overtime_pay']) ?></div></div><div class="result-box"><div class="small text-muted">Gross</div><div class="fw-bold"><?= payroll_currency($payroll_result['gross_salary']) ?></div></div><div class="result-box"><div class="small text-muted">Deductions</div><div class="fw-bold"><?= payroll_currency($payroll_result['deductions']) ?></div></div><div class="result-box"><div class="small text-muted">Net Salary</div><div class="fw-bold text-success"><?= payroll_currency($payroll_result['net_salary']) ?></div></div><div class="result-box"><div class="small text-muted">Working Days</div><div class="fw-bold"><?= (int) $payroll_result['working_days'] ?></div></div><div class="result-box"><div class="small text-muted">Present Days</div><div class="fw-bold"><?= (int) $payroll_result['present_days'] ?></div></div><div class="result-box"><div class="small text-muted">Leave Days</div><div class="fw-bold"><?= (int) $payroll_result['leave_days'] ?></div></div><div class="result-box"><div class="small text-muted">Absent Days</div><div class="fw-bold"><?= (int) $payroll_result['absent_days'] ?></div></div><div class="result-box"><div class="small text-muted">Overtime Hours</div><div class="fw-bold"><?= number_format((float) $payroll_result['overtime_hours'], 2) ?></div></div></div><?php else: ?><div class="text-muted">No payroll calculation has been run in this session yet.</div><?php endif; ?></div><div class="panel p-4"><h2 class="section-title h4 mb-3"><i class="bi bi-receipt-cutoff me-2"></i>Recent Payroll Records</h2><div class="table-shell"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Name</th><th>Month</th><th>Gross</th><th>Net</th><th>Status</th><th>Action</th><th>Payslip</th></tr></thead><tbody><?php if ($recent_payroll && $recent_payroll->num_rows > 0): ?><?php while ($payroll = $recent_payroll->fetch_assoc()): ?><tr><td><?= htmlspecialchars($payroll['user_name']) ?></td><td><?= date('F', mktime(0, 0, 0, (int) $payroll['month'], 1)) ?> <?= (int) $payroll['year'] ?></td><td><?= payroll_currency($payroll['gross_salary']) ?></td><td><?= payroll_currency($payroll['net_salary']) ?></td><td><span class="badge text-bg-secondary"><?= htmlspecialchars($payroll['status']) ?></span></td><td><form method="post" class="d-flex gap-2 align-items-center m-0"><input type="hidden" name="action" value="update_payroll_status"><input type="hidden" name="payroll_id" value="<?= (int) $payroll['id'] ?>"><select name="payroll_status" class="form-select form-select-sm" style="min-width:110px;"><option value="pending" <?= $payroll['status'] === 'pending' ? 'selected' : '' ?>>Pending</option><option value="paid" <?= $payroll['status'] === 'paid' ? 'selected' : '' ?>>Paid</option><option value="hold" <?= $payroll['status'] === 'hold' ? 'selected' : '' ?>>Hold</option></select><button type="submit" class="btn btn-sm btn-outline-dark"><i class="bi bi-save me-1"></i>Save</button></form></td><td><a href="payslip.php?id=<?= (int) $payroll['id'] ?>" class="btn btn-sm btn-outline-primary" target="_blank"><i class="bi bi-file-earmark-text me-1"></i>View</a></td></tr><?php endwhile; ?><?php else: ?><tr><td colspan="7" class="text-center text-muted py-4">No payroll records found.</td></tr><?php endif; ?></tbody></table></div></div></div></div></div>
    <?php endif; ?>
</div>
<script>
function updateLiveDateTime() {
    const el = document.getElementById('liveDateTime');
    if (!el) return;
    const now = new Date();
    el.textContent = now.toLocaleString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true,
        timeZone: 'Asia/Kolkata'
    }).replace(',', '');
}

updateLiveDateTime();
setInterval(updateLiveDateTime, 1000);
</script>
</body>
</html>



