<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once '../config.php';

$data = json_decode(file_get_contents("php://input"), true);

if (!isset($data['meeting_id'])) {
    echo json_encode(['success' => false, 'error' => 'Invalid data']);
    exit;
}

$meeting_id = trim($data['meeting_id']);
$notes = trim($data['notes'] ?? '');
$prescription = json_encode($data['prescription'] ?? [], JSON_UNESCAPED_UNICODE);

if ($meeting_id === '') {
    echo json_encode(['success' => false, 'error' => 'Meeting ID is required']);
    exit;
}

$stmt = $conn->prepare("
    UPDATE telemedicine_appointments
    SET notes = ?, prescription_data = ?, status = 'completed'
    WHERE meeting_id = ?
");
$stmt->bind_param('sss', $notes, $prescription, $meeting_id);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => $conn->error]);
}
?>
