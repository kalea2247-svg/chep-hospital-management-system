<?php
require_once '../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('telemedicine/index.php');
}

$doctor_id = (int) ($_POST['doctor_id'] ?? 0);
$patient_id = (int) ($_POST['patient_id'] ?? 0);
$patient_name = trim($_POST['patient_name'] ?? '');
$join_name = trim($_POST['join_name'] ?? '');
$participant_role = trim($_POST['participant_role'] ?? 'doctor');
$schedule_input = trim($_POST['schedule_date'] ?? '');
$chief_complaint = trim($_POST['chief_complaint'] ?? '');

if ($doctor_id <= 0 || $join_name === '') {
    redirect('telemedicine/index.php', 'Doctor and display name are required.', 'warning');
}

$doctor_stmt = $conn->prepare("SELECT id, name FROM users WHERE id = ? AND role = 'doctor' LIMIT 1");
$doctor_stmt->bind_param('i', $doctor_id);
$doctor_stmt->execute();
$doctor = $doctor_stmt->get_result()->fetch_assoc();
if (!$doctor) {
    redirect('telemedicine/index.php', 'Selected doctor was not found.', 'danger');
}

$resolved_patient_name = $patient_name;
if ($patient_id > 0) {
    $patient_stmt = $conn->prepare("SELECT id, name FROM patients WHERE id = ? LIMIT 1");
    $patient_stmt->bind_param('i', $patient_id);
    $patient_stmt->execute();
    $patient = $patient_stmt->get_result()->fetch_assoc();
    if ($patient) {
        $resolved_patient_name = $patient['name'];
    } else {
        $patient_id = 0;
    }
}

if ($resolved_patient_name === '') {
    $resolved_patient_name = 'Guest Patient';
}

$schedule_date = date('Y-m-d H:i:s');
if ($schedule_input !== '') {
    $timestamp = strtotime($schedule_input);
    if ($timestamp !== false) {
        $schedule_date = date('Y-m-d H:i:s', $timestamp);
    }
}

$meeting_id = uniqid('tele_');
$status = 'scheduled';
$notes = $chief_complaint !== '' ? "Chief complaint: " . $chief_complaint : null;

$stmt = $conn->prepare("
    INSERT INTO telemedicine_appointments (patient_id, doctor_id, meeting_id, schedule_date, status, notes)
    VALUES (?, ?, ?, ?, ?, ?)
");
$stmt->bind_param('iissss', $patient_id, $doctor_id, $meeting_id, $schedule_date, $status, $notes);

if (!$stmt->execute()) {
    redirect('telemedicine/index.php', 'Failed to create telemedicine session: ' . $conn->error, 'danger');
}

$query = http_build_query([
    'meeting_id' => $meeting_id,
    'name' => $join_name,
    'role' => $participant_role,
    'patient_name' => $resolved_patient_name
]);

header('Location: ' . BASE_URL . 'telemedicine/room.php?' . $query);
exit;
?>
