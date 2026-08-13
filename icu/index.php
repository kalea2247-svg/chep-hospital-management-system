
<?php
require_once __DIR__ . '/../config.php';
date_default_timezone_set('Asia/Kolkata');

$conn->query("CREATE TABLE IF NOT EXISTS icu_risk_predictions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    patient_id INT NOT NULL,
    reviewing_doctor_id INT NULL,
    chief_complaint VARCHAR(255) NOT NULL,
    symptoms TEXT NOT NULL,
    medical_history TEXT NULL,
    systolic_bp SMALLINT NULL,
    diastolic_bp SMALLINT NULL,
    heart_rate SMALLINT NULL,
    spo2 DECIMAL(5,2) NULL,
    temperature DECIMAL(4,1) NULL,
    respiratory_rate SMALLINT NULL,
    gcs_score TINYINT NULL,
    age_years SMALLINT NOT NULL,
    lactate_level DECIMAL(4,1) NULL,
    creatinine_level DECIMAL(4,2) NULL,
    oxygen_support ENUM('none','nasal','mask','high_flow','ventilator') DEFAULT 'none',
    icu_risk_percent DECIMAL(5,2) NOT NULL,
    confidence_score DECIMAL(5,2) NOT NULL,
    risk_band ENUM('low','moderate','high','critical') NOT NULL,
    alert_status ENUM('pending','acknowledged','escalated','resolved') DEFAULT 'pending',
    warning_flags TEXT NULL,
    model_summary TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_icu_patient (patient_id),
    INDEX idx_icu_band (risk_band),
    INDEX idx_icu_status (alert_status),
    INDEX idx_icu_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS icu_prediction_notes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    prediction_id INT NOT NULL,
    note_type ENUM('system','clinical','reassessment','plan') DEFAULT 'system',
    note_text TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_icu_prediction_notes_prediction (prediction_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

function icu_ensure_column(mysqli $conn, string $table, string $column, string $definition): void
{
    $safeTable = $conn->real_escape_string($table);
    $safeColumn = $conn->real_escape_string($column);
    $exists = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");
    if ($exists instanceof mysqli_result && $exists->num_rows === 0) {
        $conn->query("ALTER TABLE `{$safeTable}` ADD COLUMN {$definition}");
    }
}

icu_ensure_column($conn, 'icu_risk_predictions', 'risk_delta', 'risk_delta DECIMAL(6,2) NULL AFTER confidence_score');
icu_ensure_column($conn, 'icu_risk_predictions', 'reassessment_count', 'reassessment_count INT NOT NULL DEFAULT 0 AFTER risk_delta');
icu_ensure_column($conn, 'icu_risk_predictions', 'next_review_at', 'next_review_at DATETIME NULL AFTER alert_status');
icu_ensure_column($conn, 'icu_risk_predictions', 'acknowledged_at', 'acknowledged_at DATETIME NULL AFTER next_review_at');
icu_ensure_column($conn, 'icu_risk_predictions', 'disposition', 'disposition VARCHAR(100) NULL AFTER acknowledged_at');
icu_ensure_column($conn, 'icu_risk_predictions', 'intervention_plan', 'intervention_plan TEXT NULL AFTER disposition');
icu_ensure_column($conn, 'icu_risk_predictions', 'escalation_notes', 'escalation_notes TEXT NULL AFTER intervention_plan');

function icu_flash(?string $message, string $type = 'success'): void
{
    if ($message !== null && $message !== '') {
        $_SESSION['icu_flash'] = ['message' => $message, 'type' => $type];
    }
}

function icu_redirect(string $query = ''): void
{
    header('Location: index.php' . ($query !== '' ? '?' . $query : ''));
    exit;
}

function icu_predict(array $input): array
{
    $score = 0.0;
    $flags = [];
    $reasons = [];

    $age = (int)($input['age_years'] ?? 0);
    $systolic = $input['systolic_bp'] !== '' ? (int)$input['systolic_bp'] : null;
    $diastolic = $input['diastolic_bp'] !== '' ? (int)$input['diastolic_bp'] : null;
    $heartRate = $input['heart_rate'] !== '' ? (int)$input['heart_rate'] : null;
    $spo2 = $input['spo2'] !== '' ? (float)$input['spo2'] : null;
    $temperature = $input['temperature'] !== '' ? (float)$input['temperature'] : null;
    $respRate = $input['respiratory_rate'] !== '' ? (int)$input['respiratory_rate'] : null;
    $gcs = $input['gcs_score'] !== '' ? (int)$input['gcs_score'] : null;
    $lactate = $input['lactate_level'] !== '' ? (float)$input['lactate_level'] : null;
    $creatinine = $input['creatinine_level'] !== '' ? (float)$input['creatinine_level'] : null;
    $oxygen = (string)($input['oxygen_support'] ?? 'none');
    $symptoms = strtolower(trim((string)($input['symptoms'] ?? '')));
    $history = strtolower(trim((string)($input['medical_history'] ?? '')));

    if ($age >= 75) { $score += 12; $reasons[] = 'advanced age'; }
    elseif ($age >= 60) { $score += 8; $reasons[] = 'senior age'; }

    if ($spo2 !== null) {
        if ($spo2 < 85) { $score += 32; $flags[] = 'critical hypoxia'; $reasons[] = 'SpO2 < 85'; }
        elseif ($spo2 < 90) { $score += 24; $flags[] = 'severe hypoxia'; $reasons[] = 'SpO2 < 90'; }
        elseif ($spo2 < 94) { $score += 10; $reasons[] = 'oxygen desaturation'; }
    }

    if ($heartRate !== null) {
        if ($heartRate >= 140 || $heartRate <= 40) { $score += 20; $flags[] = 'unstable heart rate'; $reasons[] = 'extreme HR'; }
        elseif ($heartRate >= 120 || $heartRate <= 50) { $score += 12; $reasons[] = 'abnormal HR'; }
    }

    if ($systolic !== null) {
        if ($systolic < 80) { $score += 24; $flags[] = 'shock risk'; $reasons[] = 'systolic BP < 80'; }
        elseif ($systolic < 90) { $score += 16; $reasons[] = 'low systolic BP'; }
        elseif ($systolic >= 180) { $score += 12; $flags[] = 'hypertensive emergency'; $reasons[] = 'systolic BP >= 180'; }
    }

    if ($respRate !== null) {
        if ($respRate >= 30 || $respRate <= 8) { $score += 18; $flags[] = 'respiratory distress'; $reasons[] = 'critical respiratory rate'; }
        elseif ($respRate >= 24) { $score += 10; $reasons[] = 'elevated respiratory rate'; }
    }

    if ($temperature !== null) {
        if ($temperature >= 39.5) { $score += 10; $reasons[] = 'high fever'; }
        elseif ($temperature < 35.0) { $score += 12; $flags[] = 'hypothermia risk'; $reasons[] = 'low temperature'; }
    }

    if ($gcs !== null) {
        if ($gcs <= 8) { $score += 28; $flags[] = 'low GCS'; $reasons[] = 'GCS <= 8'; }
        elseif ($gcs <= 12) { $score += 16; $reasons[] = 'reduced GCS'; }
    }

    if ($lactate !== null) {
        if ($lactate >= 4.0) { $score += 18; $flags[] = 'high lactate'; $reasons[] = 'lactate >= 4'; }
        elseif ($lactate >= 2.0) { $score += 8; $reasons[] = 'elevated lactate'; }
    }

    if ($creatinine !== null) {
        if ($creatinine >= 2.5) { $score += 14; $flags[] = 'renal dysfunction'; $reasons[] = 'creatinine >= 2.5'; }
        elseif ($creatinine >= 1.5) { $score += 7; $reasons[] = 'kidney stress'; }
    }

    $oxygenWeights = ['none' => 0, 'nasal' => 4, 'mask' => 8, 'high_flow' => 14, 'ventilator' => 26];
    $score += $oxygenWeights[$oxygen] ?? 0;
    if ($oxygen === 'high_flow' || $oxygen === 'ventilator') {
        $flags[] = 'advanced respiratory support';
        $reasons[] = 'advanced oxygen support';
    }

    $symptomMap = [
        'sepsis' => 20,
        'shock' => 20,
        'chest pain' => 14,
        'shortness of breath' => 16,
        'stroke' => 18,
        'seizure' => 18,
        'confusion' => 12,
        'unconscious' => 28,
        'bleeding' => 15,
        'multi organ' => 20,
    ];
    foreach ($symptomMap as $keyword => $weight) {
        if ($symptoms !== '' && str_contains($symptoms, $keyword)) {
            $score += $weight;
            $reasons[] = 'symptom: ' . $keyword;
            if ($weight >= 18) {
                $flags[] = 'critical symptom cluster';
            }
        }
    }

    $historyMap = [
        'copd' => 8,
        'heart failure' => 10,
        'chronic kidney disease' => 9,
        'stroke' => 7,
        'diabetes' => 4,
        'hypertension' => 4,
        'cancer' => 6,
        'immunocompromised' => 10,
    ];
    foreach ($historyMap as $keyword => $weight) {
        if ($history !== '' && str_contains($history, $keyword)) {
            $score += $weight;
            $reasons[] = 'history: ' . $keyword;
        }
    }

    $riskPercent = min(99, max(4, round($score, 1)));
    if ($riskPercent >= 80) {
        $band = 'critical';
    } elseif ($riskPercent >= 60) {
        $band = 'high';
    } elseif ($riskPercent >= 35) {
        $band = 'moderate';
    } else {
        $band = 'low';
    }

    $confidence = 52;
    foreach (['systolic_bp','diastolic_bp','heart_rate','spo2','temperature','respiratory_rate','gcs_score','lactate_level','creatinine_level'] as $field) {
        if (($input[$field] ?? '') !== '') {
            $confidence += 4.5;
        }
    }
    if ($symptoms !== '') { $confidence += 4; }
    if ($history !== '') { $confidence += 3; }
    $confidence = min(98, round($confidence, 1));

    $summary = 'ICU probability ' . number_format($riskPercent, 1) . '% with ' . number_format($confidence, 1) . '% confidence based on ' . (empty($reasons) ? 'baseline clinical profile.' : implode(', ', array_slice($reasons, 0, 6)) . '.');

    return [
        'risk_percent' => $riskPercent,
        'confidence_score' => $confidence,
        'risk_band' => $band,
        'summary' => $summary,
        'flags' => array_values(array_unique($flags)),
    ];
}

function icu_badge(string $band): string
{
    return match ($band) {
        'critical' => 'danger',
        'high' => 'warning',
        'moderate' => 'info',
        'low' => 'success',
        default => 'secondary',
    };
}

function icu_status_badge(string $status): string
{
    return match ($status) {
        'pending' => 'danger',
        'acknowledged' => 'warning',
        'escalated' => 'primary',
        'resolved' => 'success',
        default => 'secondary',
    };
}

function icu_next_review_minutes(string $band): int
{
    return match ($band) {
        'critical' => 15,
        'high' => 30,
        'moderate' => 90,
        'low' => 240,
        default => 120,
    };
}

function icu_data_completeness(array $prediction): int
{
    $fields = ['systolic_bp','diastolic_bp','heart_rate','spo2','temperature','respiratory_rate','gcs_score','lactate_level','creatinine_level','symptoms','medical_history','oxygen_support'];
    $filled = 0;
    foreach ($fields as $field) {
        if (isset($prediction[$field]) && $prediction[$field] !== null && $prediction[$field] !== '') {
            $filled++;
        }
    }

    return (int)round(($filled / count($fields)) * 100);
}

function icu_recommendations(array $prediction, array $flags): array
{
    $recommendations = [];
    $band = $prediction['risk_band'] ?? 'low';
    $spo2 = isset($prediction['spo2']) ? (float)$prediction['spo2'] : null;
    $gcs = isset($prediction['gcs_score']) ? (int)$prediction['gcs_score'] : null;
    $lactate = isset($prediction['lactate_level']) ? (float)$prediction['lactate_level'] : null;
    $creatinine = isset($prediction['creatinine_level']) ? (float)$prediction['creatinine_level'] : null;
    $oxygen = (string)($prediction['oxygen_support'] ?? 'none');

    if ($band === 'critical') {
        $recommendations[] = 'Escalate to ICU team immediately and prepare a critical care bed.';
    } elseif ($band === 'high') {
        $recommendations[] = 'Initiate senior doctor review now and keep ICU transfer pathway ready.';
    } else {
        $recommendations[] = 'Continue close monitoring and repeat reassessment on schedule.';
    }
    if ($spo2 !== null && $spo2 < 90) {
        $recommendations[] = 'Optimize oxygenation and obtain arterial blood gas assessment.';
    }
    if ($gcs !== null && $gcs <= 8) {
        $recommendations[] = 'Protect airway and consider ventilatory support immediately.';
    }
    if ($lactate !== null && $lactate >= 4.0) {
        $recommendations[] = 'Follow shock and sepsis bundle with urgent perfusion review.';
    }
    if ($creatinine !== null && $creatinine >= 2.5) {
        $recommendations[] = 'Assess renal injury severity and fluid balance without delay.';
    }
    if ($oxygen === 'ventilator' || $oxygen === 'high_flow') {
        $recommendations[] = 'Maintain continuous respiratory monitoring and critical care observation.';
    }
    if (in_array('critical symptom cluster', $flags, true)) {
        $recommendations[] = 'Keep patient under one-to-one observation until escalation is complete.';
    }

    return array_values(array_unique($recommendations));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_prediction') {
        $patientId = (int)($_POST['patient_id'] ?? 0);
        $doctorId = (int)($_POST['reviewing_doctor_id'] ?? 0);
        if ($patientId <= 0) {
            icu_flash('Select a patient to run ICU prediction.', 'danger');
            icu_redirect();
        }

        $patient = $conn->query("SELECT * FROM patients WHERE id = {$patientId} LIMIT 1")->fetch_assoc();
        if (!$patient) {
            icu_flash('Patient record not found.', 'danger');
            icu_redirect();
        }

        $ageYears = !empty($patient['dob']) ? (int)date_diff(date_create($patient['dob']), date_create('now'))->y : (int)($_POST['age_years'] ?? 0);
        $prediction = icu_predict([
            'age_years' => $ageYears,
            'systolic_bp' => $_POST['systolic_bp'] ?? '',
            'diastolic_bp' => $_POST['diastolic_bp'] ?? '',
            'heart_rate' => $_POST['heart_rate'] ?? '',
            'spo2' => $_POST['spo2'] ?? '',
            'temperature' => $_POST['temperature'] ?? '',
            'respiratory_rate' => $_POST['respiratory_rate'] ?? '',
            'gcs_score' => $_POST['gcs_score'] ?? '',
            'lactate_level' => $_POST['lactate_level'] ?? '',
            'creatinine_level' => $_POST['creatinine_level'] ?? '',
            'oxygen_support' => $_POST['oxygen_support'] ?? 'none',
            'symptoms' => $_POST['symptoms'] ?? '',
            'medical_history' => $_POST['medical_history'] ?? '',
        ]);

        $flagsJson = json_encode($prediction['flags']);
        $chiefComplaint = trim($_POST['chief_complaint'] ?? 'Critical care assessment');
        $symptoms = trim($_POST['symptoms'] ?? '');
        $history = trim($_POST['medical_history'] ?? '');
        $systolic = $_POST['systolic_bp'] !== '' ? (int)$_POST['systolic_bp'] : null;
        $diastolic = $_POST['diastolic_bp'] !== '' ? (int)$_POST['diastolic_bp'] : null;
        $heartRate = $_POST['heart_rate'] !== '' ? (int)$_POST['heart_rate'] : null;
        $spo2 = $_POST['spo2'] !== '' ? (float)$_POST['spo2'] : null;
        $temperature = $_POST['temperature'] !== '' ? (float)$_POST['temperature'] : null;
        $respRate = $_POST['respiratory_rate'] !== '' ? (int)$_POST['respiratory_rate'] : null;
        $gcs = $_POST['gcs_score'] !== '' ? (int)$_POST['gcs_score'] : null;
        $lactate = $_POST['lactate_level'] !== '' ? (float)$_POST['lactate_level'] : null;
        $creatinine = $_POST['creatinine_level'] !== '' ? (float)$_POST['creatinine_level'] : null;
        $oxygen = $_POST['oxygen_support'] ?? 'none';
        $risk = (float)$prediction['risk_percent'];
        $confidence = (float)$prediction['confidence_score'];
        $band = $prediction['risk_band'];
        $summary = $prediction['summary'];
        $alertStatus = in_array($band, ['high', 'critical'], true) ? 'pending' : 'resolved';
        $reviewDoctorId = $doctorId > 0 ? $doctorId : null;

        $stmt = $conn->prepare("INSERT INTO icu_risk_predictions (patient_id, reviewing_doctor_id, chief_complaint, symptoms, medical_history, systolic_bp, diastolic_bp, heart_rate, spo2, temperature, respiratory_rate, gcs_score, age_years, lactate_level, creatinine_level, oxygen_support, icu_risk_percent, confidence_score, risk_band, alert_status, warning_flags, model_summary) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('iisssiiiddiiiddsddssss', $patientId, $reviewDoctorId, $chiefComplaint, $symptoms, $history, $systolic, $diastolic, $heartRate, $spo2, $temperature, $respRate, $gcs, $ageYears, $lactate, $creatinine, $oxygen, $risk, $confidence, $band, $alertStatus, $flagsJson, $summary);
        $stmt->execute();
        $predictionId = (int)$stmt->insert_id;
        $stmt->close();

        $nextReviewAt = date('Y-m-d H:i:s', time() + (icu_next_review_minutes($band) * 60));
        $initialPlan = implode("\n", icu_recommendations([
            'risk_band' => $band,
            'spo2' => $spo2,
            'gcs_score' => $gcs,
            'lactate_level' => $lactate,
            'creatinine_level' => $creatinine,
            'oxygen_support' => $oxygen,
        ], $prediction['flags']));
        $disposition = $band === 'critical' ? 'Immediate ICU Review' : ($band === 'high' ? 'Rapid Critical Care Assessment' : 'Enhanced Monitoring');
        $stmt = $conn->prepare("UPDATE icu_risk_predictions SET next_review_at = ?, disposition = ?, intervention_plan = ? WHERE id = ?");
        $stmt->bind_param('sssi', $nextReviewAt, $disposition, $initialPlan, $predictionId);
        $stmt->execute();
        $stmt->close();

        $noteText = 'Initial ICU prediction created. ' . $summary;
        $stmt = $conn->prepare("INSERT INTO icu_prediction_notes (prediction_id, note_type, note_text) VALUES (?, 'system', ?)");
        $stmt->bind_param('is', $predictionId, $noteText);
        $stmt->execute();
        $stmt->close();

        icu_flash('ICU risk prediction generated successfully.', 'success');
        icu_redirect('prediction=' . $predictionId . '&tab=dashboard');
    }

    if ($action === 'update_alert_status') {
        $predictionId = (int)($_POST['prediction_id'] ?? 0);
        $status = $_POST['alert_status'] ?? 'pending';
        $allowed = ['pending', 'acknowledged', 'escalated', 'resolved'];
        if (!in_array($status, $allowed, true)) {
            $status = 'pending';
        }
        $stmt = $conn->prepare("UPDATE icu_risk_predictions SET alert_status = ?, acknowledged_at = CASE WHEN ? IN ('acknowledged','escalated','resolved') THEN IFNULL(acknowledged_at, NOW()) ELSE acknowledged_at END WHERE id = ?");
        $stmt->bind_param('ssi', $status, $status, $predictionId);
        $stmt->execute();
        $stmt->close();

        $noteText = 'Alert workflow changed to ' . $status . '.';
        $stmt = $conn->prepare("INSERT INTO icu_prediction_notes (prediction_id, note_type, note_text) VALUES (?, 'system', ?)");
        $stmt->bind_param('is', $predictionId, $noteText);
        $stmt->execute();
        $stmt->close();

        icu_flash('Alert status updated.', 'success');
        icu_redirect('prediction=' . $predictionId . '&tab=alerts');
    }

    if ($action === 'save_management_plan') {
        $predictionId = (int)($_POST['prediction_id'] ?? 0);
        $nextReviewAt = trim($_POST['next_review_at'] ?? '');
        $disposition = trim($_POST['disposition'] ?? '');
        $plan = trim($_POST['intervention_plan'] ?? '');
        $escalationNotes = trim($_POST['escalation_notes'] ?? '');

        $stmt = $conn->prepare("UPDATE icu_risk_predictions SET next_review_at = ?, disposition = ?, intervention_plan = ?, escalation_notes = ? WHERE id = ?");
        $stmt->bind_param('ssssi', $nextReviewAt, $disposition, $plan, $escalationNotes, $predictionId);
        $stmt->execute();
        $stmt->close();

        $noteText = 'Management plan saved.' . ($disposition !== '' ? ' Disposition: ' . $disposition . '.' : '');
        $stmt = $conn->prepare("INSERT INTO icu_prediction_notes (prediction_id, note_type, note_text) VALUES (?, 'plan', ?)");
        $stmt->bind_param('is', $predictionId, $noteText);
        $stmt->execute();
        $stmt->close();

        icu_flash('Management plan updated.', 'success');
        icu_redirect('prediction=' . $predictionId . '&tab=alerts');
    }

    if ($action === 'reassess_prediction') {
        $predictionId = (int)($_POST['prediction_id'] ?? 0);
        $case = $conn->query("SELECT * FROM icu_risk_predictions WHERE id = {$predictionId} LIMIT 1")->fetch_assoc();
        if ($case) {
            $prediction = icu_predict([
                'age_years' => $case['age_years'],
                'systolic_bp' => $_POST['systolic_bp'] ?? '',
                'diastolic_bp' => $_POST['diastolic_bp'] ?? '',
                'heart_rate' => $_POST['heart_rate'] ?? '',
                'spo2' => $_POST['spo2'] ?? '',
                'temperature' => $_POST['temperature'] ?? '',
                'respiratory_rate' => $_POST['respiratory_rate'] ?? '',
                'gcs_score' => $_POST['gcs_score'] ?? '',
                'lactate_level' => $_POST['lactate_level'] ?? '',
                'creatinine_level' => $_POST['creatinine_level'] ?? '',
                'oxygen_support' => $_POST['oxygen_support'] ?? $case['oxygen_support'],
                'symptoms' => $_POST['symptoms'] ?? $case['symptoms'],
                'medical_history' => $_POST['medical_history'] ?? $case['medical_history'],
            ]);

            $symptoms = trim($_POST['symptoms'] ?? $case['symptoms']);
            $history = trim($_POST['medical_history'] ?? $case['medical_history']);
            $systolic = $_POST['systolic_bp'] !== '' ? (int)$_POST['systolic_bp'] : null;
            $diastolic = $_POST['diastolic_bp'] !== '' ? (int)$_POST['diastolic_bp'] : null;
            $heartRate = $_POST['heart_rate'] !== '' ? (int)$_POST['heart_rate'] : null;
            $spo2 = $_POST['spo2'] !== '' ? (float)$_POST['spo2'] : null;
            $temperature = $_POST['temperature'] !== '' ? (float)$_POST['temperature'] : null;
            $respRate = $_POST['respiratory_rate'] !== '' ? (int)$_POST['respiratory_rate'] : null;
            $gcs = $_POST['gcs_score'] !== '' ? (int)$_POST['gcs_score'] : null;
            $lactate = $_POST['lactate_level'] !== '' ? (float)$_POST['lactate_level'] : null;
            $creatinine = $_POST['creatinine_level'] !== '' ? (float)$_POST['creatinine_level'] : null;
            $oxygen = $_POST['oxygen_support'] ?? $case['oxygen_support'];
            $risk = (float)$prediction['risk_percent'];
            $confidence = (float)$prediction['confidence_score'];
            $band = $prediction['risk_band'];
            $summary = $prediction['summary'];
            $flagsJson = json_encode($prediction['flags']);
            $riskDelta = round($risk - (float)$case['icu_risk_percent'], 2);
            $reassessmentCount = (int)($case['reassessment_count'] ?? 0) + 1;
            $nextReviewAt = date('Y-m-d H:i:s', time() + (icu_next_review_minutes($band) * 60));
            $status = $case['alert_status'];
            if (in_array($band, ['high', 'critical'], true) && $status === 'resolved') {
                $status = 'acknowledged';
            }

            $stmt = $conn->prepare("UPDATE icu_risk_predictions SET symptoms = ?, medical_history = ?, systolic_bp = ?, diastolic_bp = ?, heart_rate = ?, spo2 = ?, temperature = ?, respiratory_rate = ?, gcs_score = ?, lactate_level = ?, creatinine_level = ?, oxygen_support = ?, icu_risk_percent = ?, confidence_score = ?, risk_delta = ?, reassessment_count = ?, risk_band = ?, alert_status = ?, next_review_at = ?, warning_flags = ?, model_summary = ? WHERE id = ?");
            $stmt->bind_param('ssiiiddiidddssiisssssi', $symptoms, $history, $systolic, $diastolic, $heartRate, $spo2, $temperature, $respRate, $gcs, $lactate, $creatinine, $oxygen, $risk, $confidence, $riskDelta, $reassessmentCount, $band, $status, $nextReviewAt, $flagsJson, $summary, $predictionId);
            $stmt->execute();
            $stmt->close();

            $noteText = 'ICU prediction reassessed. Risk delta ' . number_format($riskDelta, 1) . ' points. ' . $summary;
            $stmt = $conn->prepare("INSERT INTO icu_prediction_notes (prediction_id, note_type, note_text) VALUES (?, 'reassessment', ?)");
            $stmt->bind_param('is', $predictionId, $noteText);
            $stmt->execute();
            $stmt->close();

            icu_flash('ICU prediction reassessed.', 'success');
        }
        icu_redirect('prediction=' . $predictionId . '&tab=alerts');
    }
}

$flash = $_SESSION['icu_flash'] ?? null;
unset($_SESSION['icu_flash']);
$activeTab = $_GET['tab'] ?? 'dashboard';
$selectedPredictionId = isset($_GET['prediction']) ? (int)$_GET['prediction'] : 0;

$patients = [];
$patientResult = $conn->query("SELECT id, name, contact, dob, blood_group FROM patients ORDER BY created_at DESC LIMIT 200");
while ($row = $patientResult->fetch_assoc()) {
    $patients[] = $row;
}

$doctors = [];
$doctorResult = $conn->query("SELECT id, name, specialization FROM users WHERE role = 'doctor' AND status = 'active' ORDER BY name ASC");
while ($row = $doctorResult->fetch_assoc()) {
    $doctors[] = $row;
}

$predictions = [];
$predictionResult = $conn->query("SELECT irp.*, p.name AS patient_name, p.contact, p.blood_group, u.name AS doctor_name, u.specialization FROM icu_risk_predictions irp JOIN patients p ON p.id = irp.patient_id LEFT JOIN users u ON u.id = irp.reviewing_doctor_id ORDER BY irp.created_at DESC LIMIT 150");
while ($row = $predictionResult->fetch_assoc()) {
    $predictions[] = $row;
}

$selectedPrediction = null;
if ($selectedPredictionId > 0) {
    foreach ($predictions as $prediction) {
        if ((int)$prediction['id'] === $selectedPredictionId) {
            $selectedPrediction = $prediction;
            break;
        }
    }
}
if ($selectedPrediction === null && !empty($predictions)) {
    $selectedPrediction = $predictions[0];
}

$totalPredictions = count($predictions);
$criticalPredictions = count(array_filter($predictions, static fn($row) => $row['risk_band'] === 'critical'));
$pendingAlerts = count(array_filter($predictions, static fn($row) => in_array($row['alert_status'], ['pending', 'acknowledged', 'escalated'], true)));
$avgRisk = $totalPredictions > 0 ? array_sum(array_map(static fn($row) => (float)$row['icu_risk_percent'], $predictions)) / $totalPredictions : 0;
$avgConfidence = $totalPredictions > 0 ? array_sum(array_map(static fn($row) => (float)$row['confidence_score'], $predictions)) / $totalPredictions : 0;
$activeAlerts = array_values(array_filter($predictions, static fn($row) => in_array($row['alert_status'], ['pending', 'acknowledged', 'escalated'], true)));
$recentCritical = array_values(array_filter($predictions, static fn($row) => in_array($row['risk_band'], ['high', 'critical'], true)));
$trendRows = [];
$trendResult = $conn->query("SELECT DATE(created_at) AS day_label, COUNT(*) AS total_predictions, AVG(icu_risk_percent) AS avg_risk, AVG(confidence_score) AS avg_confidence, SUM(CASE WHEN risk_band = 'critical' THEN 1 ELSE 0 END) AS critical_count FROM icu_risk_predictions WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(created_at) ORDER BY day_label ASC");
while ($row = $trendResult->fetch_assoc()) {
    $trendRows[] = $row;
}

$escalatedAlerts = count(array_filter($predictions, static fn($row) => $row['alert_status'] === 'escalated'));
$avgReassessments = $totalPredictions > 0 ? array_sum(array_map(static fn($row) => (int)($row['reassessment_count'] ?? 0), $predictions)) / $totalPredictions : 0;
$dueReviews = count(array_filter($predictions, static fn($row) => !empty($row['next_review_at']) && strtotime($row['next_review_at']) <= time() && $row['alert_status'] !== 'resolved'));

$selectedFlags = [];
$selectedRecommendations = [];
$predictionNotes = [];
if ($selectedPrediction && !empty($selectedPrediction['warning_flags'])) {
    $selectedFlags = json_decode((string)$selectedPrediction['warning_flags'], true);
    if (!is_array($selectedFlags)) {
        $selectedFlags = [];
    }
}
$selectedDataCompleteness = null;
if ($selectedPrediction) {
    $selectedDataCompleteness = icu_data_completeness($selectedPrediction);
    $selectedRecommendations = icu_recommendations($selectedPrediction, $selectedFlags);
    $noteResult = $conn->query("SELECT * FROM icu_prediction_notes WHERE prediction_id = " . (int)$selectedPrediction['id'] . " ORDER BY created_at DESC LIMIT 20");
    while ($row = $noteResult->fetch_assoc()) {
        $predictionNotes[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ICU Risk Prediction - CHEP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(180deg, #fff8f1 0%, #f8fafc 100%); color: #1f2937; font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; }
        .page-shell { max-width: 1380px; }
        .hero { background: linear-gradient(135deg, #b45309, #f59e0b); color: #fff; border-radius: 28px; padding: 32px; box-shadow: 0 24px 60px rgba(180, 83, 9, .18); }
        .panel-card { border: 0; border-radius: 24px; box-shadow: 0 18px 45px rgba(15, 23, 42, .08); }
        .tab-pills .nav-link { border-radius: 999px; color: #334155; font-weight: 600; padding: 12px 18px; }
        .tab-pills .nav-link.active { background: #f59e0b; color: #111827; }
        .metric-box { background: #f8fafc; border-radius: 18px; padding: 16px; height: 100%; }
        .mini-label { color: #64748b; font-size: .85rem; text-transform: uppercase; letter-spacing: .05em; }
        .risk-card { border: 1px solid #e5e7eb; border-left-width: 6px; border-radius: 18px; padding: 16px; background: #fff; }
        .risk-critical { border-left-color: #dc2626; }
        .risk-high { border-left-color: #f59e0b; }
        .risk-moderate { border-left-color: #0ea5e9; }
        .risk-low { border-left-color: #16a34a; }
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
                <div class="text-uppercase small fw-bold opacity-75 mb-2">CHEP ICU / Critical Risk Prediction</div>
                <h1 class="display-5 fw-bold mb-3">Predict ICU probability early and flag unstable patients before clinical deterioration accelerates.</h1>
                <p class="mb-0 fs-5 opacity-90">The engine evaluates vitals, oxygen support, GCS, symptoms, history and lab indicators to generate ICU risk percentage, confidence score and early warning alerts for faster escalation.</p>
            </div>
            <div class="col-lg-4">
                <div class="row g-3">
                    <div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">Predictions</div><div class="fs-2 fw-bold"><?= $totalPredictions ?></div></div></div>
                    <div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">Critical</div><div class="fs-2 fw-bold"><?= $criticalPredictions ?></div></div></div>
                    <div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">Pending Alerts</div><div class="fs-2 fw-bold"><?= $pendingAlerts ?></div></div></div>
                    <div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">Avg Risk</div><div class="fs-2 fw-bold"><?= number_format($avgRisk, 1) ?>%</div></div></div><div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">Escalated</div><div class="fs-2 fw-bold"><?= $escalatedAlerts ?></div></div></div><div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">Due Review</div><div class="fs-2 fw-bold"><?= $dueReviews ?></div></div></div><div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">Reassess Avg</div><div class="fs-2 fw-bold"><?= number_format($avgReassessments, 1) ?></div></div></div>
                </div>
            </div>
        </div>
    </div>

    <ul class="nav nav-pills tab-pills flex-wrap gap-2 mb-4">
        <li class="nav-item"><a class="nav-link <?= $activeTab === 'dashboard' ? 'active' : '' ?>" href="?tab=dashboard"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeTab === 'new' ? 'active' : '' ?>" href="?tab=new"><i class="bi bi-plus-square me-2"></i>New Prediction</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeTab === 'alerts' ? 'active' : '' ?>" href="?tab=alerts"><i class="bi bi-bell-fill me-2"></i>Early Alerts</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeTab === 'analytics' ? 'active' : '' ?>" href="?tab=analytics"><i class="bi bi-bar-chart-line me-2"></i>Analytics</a></li>
        <li class="nav-item ms-auto"><a class="nav-link" href="../index.php"><i class="bi bi-house-door me-2"></i>Back to Home</a></li>
    </ul>

    <?php if ($activeTab === 'dashboard'): ?>
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="panel-card card p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <h3 class="mb-1"><i class="bi bi-heart-pulse me-2"></i>High-Risk Patients</h3>
                            <div class="text-muted">Patients with highest ICU requirement probability appear first.</div>
                        </div>
                        <a href="?tab=new" class="btn btn-warning"><i class="bi bi-plus-circle me-2"></i>Run Prediction</a>
                    </div>
                    <div class="row g-3">
                        <?php if ($recentCritical): ?>
                            <?php foreach (array_slice($recentCritical, 0, 8) as $prediction): ?>
                                <div class="col-12">
                                    <div class="risk-card risk-<?= htmlspecialchars($prediction['risk_band']) ?>">
                                        <div class="d-flex flex-wrap justify-content-between gap-3 align-items-start">
                                            <div>
                                                <h5 class="mb-1"><?= htmlspecialchars($prediction['patient_name']) ?></h5>
                                                <div class="text-muted small mb-2">Prediction #<?= (int)$prediction['id'] ?> � <?= htmlspecialchars($prediction['chief_complaint']) ?></div><div class="small text-muted mb-2"><?= !empty($prediction['next_review_at']) ? 'Next review ' . date('d M, h:i A', strtotime($prediction['next_review_at'])) : 'No review scheduled' ?></div>
                                                <div class="d-flex flex-wrap gap-2">
                                                    <span class="badge bg-<?= icu_badge($prediction['risk_band']) ?>"><?= ucfirst($prediction['risk_band']) ?></span>
                                                    <span class="badge bg-dark">Risk <?= number_format((float)$prediction['icu_risk_percent'], 1) ?>%</span>
                                                    <span class="badge bg-secondary">Confidence <?= number_format((float)$prediction['confidence_score'], 1) ?>%</span>
                                                </div>
                                            </div>
                                            <div class="text-end">
                                                <div class="small text-muted">Doctor</div>
                                                <div class="fw-semibold"><?= !empty($prediction['doctor_name']) ? 'Dr. ' . htmlspecialchars($prediction['doctor_name']) : 'Unassigned' ?></div>
                                                <a href="?prediction=<?= (int)$prediction['id'] ?>&tab=alerts" class="btn btn-outline-warning btn-sm mt-2">Open Alert</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="col-12"><div class="alert alert-light border mb-0">No high-risk ICU predictions yet.</div></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="panel-card card p-4">
                    <h3 class="mb-3"><i class="bi bi-clock-history me-2"></i>Recent Predictions</h3>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Patient</th><th>Risk</th><th>Confidence</th><th>Alert</th><th>Doctor</th><th>Action</th></tr></thead>
                            <tbody>
                                <?php foreach (array_slice($predictions, 0, 10) as $prediction): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($prediction['patient_name']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($prediction['chief_complaint']) ?></small></td>
                                        <td><span class="badge bg-<?= icu_badge($prediction['risk_band']) ?>"><?= number_format((float)$prediction['icu_risk_percent'], 1) ?>%</span></td>
                                        <td><?= number_format((float)$prediction['confidence_score'], 1) ?>%</td>
                                        <td><span class="badge bg-<?= icu_status_badge($prediction['alert_status']) ?>"><?= ucwords($prediction['alert_status']) ?></span></td>
                                        <td><?= !empty($prediction['doctor_name']) ? 'Dr. ' . htmlspecialchars($prediction['doctor_name']) : '-' ?></td>
                                        <td><a href="?prediction=<?= (int)$prediction['id'] ?>&tab=alerts" class="btn btn-sm btn-outline-dark">Review</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="panel-card card p-4 sticky-panel">
                    <h3 class="mb-3"><i class="bi bi-cpu me-2"></i>Prediction Logic</h3>
                    <div class="metric-box mb-3"><div class="mini-label">Model Inputs</div><div class="fw-semibold mt-2">Age, BP, HR, SpO2, respiratory rate, GCS, lactate, creatinine, symptoms, history and oxygen support.</div></div>
                    <div class="metric-box mb-3"><div class="mini-label">Outputs</div><div class="fw-semibold mt-2">ICU probability percentage, confidence score, warning flags and alert workflow status.</div></div>
                    <div class="metric-box"><div class="mini-label">Clinical Value</div><div class="fw-semibold mt-2">Doctors can identify unstable patients earlier and escalate care before overt ICU collapse.</div></div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'new'): ?>
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="panel-card card p-4">
                    <h3 class="mb-3"><i class="bi bi-activity me-2"></i>Run ICU Risk Prediction</h3>
                    <form method="post" class="row g-3">
                        <input type="hidden" name="action" value="create_prediction">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Patient</label>
                            <select class="form-select" name="patient_id" required>
                                <option value="">Choose patient</option>
                                <?php foreach ($patients as $patient): ?>
                                    <option value="<?= (int)$patient['id'] ?>"><?= htmlspecialchars($patient['name']) ?> � <?= htmlspecialchars($patient['contact']) ?><?= !empty($patient['dob']) ? ' � Age ' . date_diff(date_create($patient['dob']), date_create('now'))->y : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Reviewing Doctor</label>
                            <select class="form-select" name="reviewing_doctor_id">
                                <option value="0">Assign later</option>
                                <?php foreach ($doctors as $doctor): ?>
                                    <option value="<?= (int)$doctor['id'] ?>">Dr. <?= htmlspecialchars($doctor['name']) ?><?= !empty($doctor['specialization']) ? ' � ' . htmlspecialchars($doctor['specialization']) : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6"><label class="form-label fw-semibold">Chief Complaint</label><input class="form-control" name="chief_complaint" required></div>
                        <div class="col-md-6"><label class="form-label fw-semibold">Symptoms</label><input class="form-control" name="symptoms" placeholder="Sepsis, shortness of breath, confusion" required></div>
                        <div class="col-12"><label class="form-label fw-semibold">Medical History</label><textarea class="form-control" rows="3" name="medical_history" placeholder="COPD, CKD, heart failure, diabetes"></textarea></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Sys BP</label><input class="form-control" type="number" name="systolic_bp"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Dia BP</label><input class="form-control" type="number" name="diastolic_bp"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">HR</label><input class="form-control" type="number" name="heart_rate"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">SpO2</label><input class="form-control" type="number" step="0.1" name="spo2"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Temp</label><input class="form-control" type="number" step="0.1" name="temperature"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">RR</label><input class="form-control" type="number" name="respiratory_rate"></div>
                        <div class="col-md-3"><label class="form-label fw-semibold">GCS</label><input class="form-control" type="number" min="3" max="15" name="gcs_score"></div>
                        <div class="col-md-3"><label class="form-label fw-semibold">Lactate</label><input class="form-control" type="number" step="0.1" name="lactate_level"></div>
                        <div class="col-md-3"><label class="form-label fw-semibold">Creatinine</label><input class="form-control" type="number" step="0.01" name="creatinine_level"></div>
                        <div class="col-md-3"><label class="form-label fw-semibold">Oxygen Support</label><select class="form-select" name="oxygen_support"><option value="none">None</option><option value="nasal">Nasal Cannula</option><option value="mask">Face Mask</option><option value="high_flow">High Flow</option><option value="ventilator">Ventilator</option></select></div>
                        <div class="col-12 d-grid"><button class="btn btn-warning btn-lg"><i class="bi bi-graph-up-arrow me-2"></i>Generate ICU Prediction</button></div>
                    </form>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="panel-card card p-4 sticky-panel">
                    <h3 class="mb-3"><i class="bi bi-sliders me-2"></i>Clinical Inputs</h3>
                    <div class="metric-box mb-3"><div class="mini-label">Respiratory Deterioration</div><div class="mt-2 fw-semibold">SpO2, RR and oxygen support intensity raise ICU probability quickly.</div></div>
                    <div class="metric-box mb-3"><div class="mini-label">Neurologic Instability</div><div class="mt-2 fw-semibold">Reduced GCS and confusion indicators trigger early warning alerts.</div></div>
                    <div class="metric-box"><div class="mini-label">Shock / Organ Stress</div><div class="mt-2 fw-semibold">Hypotension, lactate and creatinine push the model toward critical risk bands.</div></div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'alerts'): ?>
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="panel-card card p-4">
                    <h3 class="mb-3"><i class="bi bi-exclamation-triangle me-2"></i>Early Warning Alerts</h3>
                    <div class="row g-3">
                        <?php if ($activeAlerts): ?>
                            <?php foreach ($activeAlerts as $prediction): ?>
                                <?php $flags = json_decode((string)$prediction['warning_flags'], true); if (!is_array($flags)) { $flags = []; } ?>
                                <div class="col-12">
                                    <div class="risk-card risk-<?= htmlspecialchars($prediction['risk_band']) ?>">
                                        <div class="d-flex justify-content-between gap-3 flex-wrap align-items-start">
                                            <div>
                                                <h5 class="mb-1"><?= htmlspecialchars($prediction['patient_name']) ?></h5>
                                                <div class="text-muted small mb-2">Prediction #<?= (int)$prediction['id'] ?> � <?= htmlspecialchars($prediction['chief_complaint']) ?></div><div class="small text-muted mb-2"><?= !empty($prediction['next_review_at']) ? 'Next review ' . date('d M, h:i A', strtotime($prediction['next_review_at'])) : 'No review scheduled' ?></div>
                                                <div class="d-flex flex-wrap gap-2 mb-2">
                                                    <span class="badge bg-<?= icu_badge($prediction['risk_band']) ?>">Risk <?= number_format((float)$prediction['icu_risk_percent'], 1) ?>%</span>
                                                    <span class="badge bg-dark">Confidence <?= number_format((float)$prediction['confidence_score'], 1) ?>%</span>
                                                    <span class="badge bg-<?= icu_status_badge($prediction['alert_status']) ?>"><?= ucwords($prediction['alert_status']) ?></span>
                                                </div>
                                                <?php if ($flags): ?>
                                                    <div class="d-flex flex-wrap gap-2">
                                                        <?php foreach ($flags as $flag): ?>
                                                            <span class="badge text-bg-light border"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $flag))) ?></span>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-end">
                                                <div class="small text-muted">Doctor</div>
                                                <div class="fw-semibold mb-2"><?= !empty($prediction['doctor_name']) ? 'Dr. ' . htmlspecialchars($prediction['doctor_name']) : 'Unassigned' ?></div>
                                                <a href="?prediction=<?= (int)$prediction['id'] ?>&tab=alerts" class="btn btn-outline-warning btn-sm">Review</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="col-12"><div class="alert alert-light border mb-0">No active early warning alerts.</div></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="panel-card card p-4 sticky-panel">
                    <h3 class="mb-3"><i class="bi bi-journal-medical me-2"></i>Prediction Review</h3>
                    <?php if ($selectedPrediction): ?>
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h4 class="mb-1"><?= htmlspecialchars($selectedPrediction['patient_name']) ?></h4>
                                <div class="text-muted small">Prediction #<?= (int)$selectedPrediction['id'] ?> � <?= htmlspecialchars($selectedPrediction['chief_complaint']) ?></div>
                            </div>
                            <span class="badge bg-<?= icu_badge($selectedPrediction['risk_band']) ?>"><?= ucfirst($selectedPrediction['risk_band']) ?></span>
                        </div>
                        <div class="d-flex gap-2 mb-3">
                            <a href="print.php?prediction=<?= (int)$selectedPrediction['id'] ?>" target="_blank" class="btn btn-outline-dark btn-sm"><i class="bi bi-printer me-2"></i>Print ICU Assessment</a>
                            <a href="?tab=alerts" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-clockwise me-2"></i>Refresh Alerts</a>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Risk Percentage</div><div class="fs-3 fw-bold"><?= number_format((float)$selectedPrediction['icu_risk_percent'], 1) ?>%</div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Confidence</div><div class="fs-3 fw-bold"><?= number_format((float)$selectedPrediction['confidence_score'], 1) ?>%</div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Alert Status</div><div class="fs-5 fw-bold"><?= ucwords($selectedPrediction['alert_status']) ?></div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Reviewing Doctor</div><div class="fw-semibold"><?= !empty($selectedPrediction['doctor_name']) ? 'Dr. ' . htmlspecialchars($selectedPrediction['doctor_name']) : 'Unassigned' ?></div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Risk Delta</div><div class="fs-5 fw-bold"><?= $selectedPrediction['risk_delta'] !== null ? number_format((float)$selectedPrediction['risk_delta'], 1) . ' pts' : 'Baseline' ?></div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Reassessments</div><div class="fs-5 fw-bold"><?= (int)($selectedPrediction['reassessment_count'] ?? 0) ?></div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Next Review</div><div class="fw-semibold"><?= !empty($selectedPrediction['next_review_at']) ? date('d M, h:i A', strtotime($selectedPrediction['next_review_at'])) : 'Not set' ?></div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Disposition</div><div class="fw-semibold"><?= htmlspecialchars($selectedPrediction['disposition'] ?: 'Not defined') ?></div></div></div><div class="col-6"><div class="metric-box"><div class="mini-label">Data Completeness</div><div class="fs-5 fw-bold"><?= $selectedDataCompleteness !== null ? $selectedDataCompleteness . '%' : '-' ?></div></div></div>
                        </div>
                        <div class="alert alert-light border"><strong>Model Summary:</strong> <?= htmlspecialchars($selectedPrediction['model_summary']) ?></div>
                        <?php if ($selectedFlags): ?>
                            <div class="mb-3 d-flex flex-wrap gap-2">
                                <?php foreach ($selectedFlags as $flag): ?>
                                    <span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $flag))) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <p><strong>Symptoms:</strong> <?= nl2br(htmlspecialchars($selectedPrediction['symptoms'])) ?></p>
                        <p><strong>Medical History:</strong> <?= nl2br(htmlspecialchars($selectedPrediction['medical_history'] ?: 'None recorded')) ?></p>
                        <?php if ($selectedRecommendations): ?>
                            <div class="alert alert-warning border">
                                <strong>Recommended Actions:</strong>
                                <ul class="mb-0 mt-2">
                                    <?php foreach ($selectedRecommendations as $recommendation): ?>
                                        <li><?= htmlspecialchars($recommendation) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <form method="post" class="row g-2 mb-3">
                            <input type="hidden" name="action" value="save_management_plan">
                            <input type="hidden" name="prediction_id" value="<?= (int)$selectedPrediction['id'] ?>">
                            <div class="col-md-6"><input class="form-control" type="datetime-local" name="next_review_at" value="<?= !empty($selectedPrediction['next_review_at']) ? date('Y-m-d\TH:i', strtotime($selectedPrediction['next_review_at'])) : '' ?>"></div>
                            <div class="col-md-6"><input class="form-control" name="disposition" value="<?= htmlspecialchars($selectedPrediction['disposition'] ?? '') ?>" placeholder="ICU transfer, HDU observe, ward monitor"></div>
                            <div class="col-12"><textarea class="form-control" rows="3" name="intervention_plan" placeholder="Immediate intervention plan"><?= htmlspecialchars($selectedPrediction['intervention_plan'] ?? '') ?></textarea></div>
                            <div class="col-12"><textarea class="form-control" rows="2" name="escalation_notes" placeholder="Escalation notes and handoff details"><?= htmlspecialchars($selectedPrediction['escalation_notes'] ?? '') ?></textarea></div>
                            <div class="col-12"><button class="btn btn-outline-dark w-100"><i class="bi bi-clipboard2-check me-2"></i>Save Management Plan</button></div>
                        </form>

                        <form method="post" class="row g-2 mb-3">
                            <input type="hidden" name="action" value="reassess_prediction">
                            <input type="hidden" name="prediction_id" value="<?= (int)$selectedPrediction['id'] ?>">
                            <div class="col-md-4"><input class="form-control" type="number" name="systolic_bp" value="<?= htmlspecialchars((string)$selectedPrediction['systolic_bp']) ?>" placeholder="Sys BP"></div>
                            <div class="col-md-4"><input class="form-control" type="number" name="diastolic_bp" value="<?= htmlspecialchars((string)$selectedPrediction['diastolic_bp']) ?>" placeholder="Dia BP"></div>
                            <div class="col-md-4"><input class="form-control" type="number" name="heart_rate" value="<?= htmlspecialchars((string)$selectedPrediction['heart_rate']) ?>" placeholder="HR"></div>
                            <div class="col-md-4"><input class="form-control" type="number" step="0.1" name="spo2" value="<?= htmlspecialchars((string)$selectedPrediction['spo2']) ?>" placeholder="SpO2"></div>
                            <div class="col-md-4"><input class="form-control" type="number" step="0.1" name="temperature" value="<?= htmlspecialchars((string)$selectedPrediction['temperature']) ?>" placeholder="Temp"></div>
                            <div class="col-md-4"><input class="form-control" type="number" name="respiratory_rate" value="<?= htmlspecialchars((string)$selectedPrediction['respiratory_rate']) ?>" placeholder="RR"></div>
                            <div class="col-md-4"><input class="form-control" type="number" min="3" max="15" name="gcs_score" value="<?= htmlspecialchars((string)$selectedPrediction['gcs_score']) ?>" placeholder="GCS"></div>
                            <div class="col-md-4"><input class="form-control" type="number" step="0.1" name="lactate_level" value="<?= htmlspecialchars((string)$selectedPrediction['lactate_level']) ?>" placeholder="Lactate"></div>
                            <div class="col-md-4"><input class="form-control" type="number" step="0.01" name="creatinine_level" value="<?= htmlspecialchars((string)$selectedPrediction['creatinine_level']) ?>" placeholder="Creatinine"></div>
                            <div class="col-md-6"><select class="form-select" name="oxygen_support"><option value="none" <?= $selectedPrediction['oxygen_support'] === 'none' ? 'selected' : '' ?>>None</option><option value="nasal" <?= $selectedPrediction['oxygen_support'] === 'nasal' ? 'selected' : '' ?>>Nasal Cannula</option><option value="mask" <?= $selectedPrediction['oxygen_support'] === 'mask' ? 'selected' : '' ?>>Face Mask</option><option value="high_flow" <?= $selectedPrediction['oxygen_support'] === 'high_flow' ? 'selected' : '' ?>>High Flow</option><option value="ventilator" <?= $selectedPrediction['oxygen_support'] === 'ventilator' ? 'selected' : '' ?>>Ventilator</option></select></div>
                            <div class="col-12"><textarea class="form-control" rows="2" name="symptoms" placeholder="Updated symptoms"><?= htmlspecialchars($selectedPrediction['symptoms']) ?></textarea></div>
                            <div class="col-12"><textarea class="form-control" rows="2" name="medical_history" placeholder="Updated medical history"><?= htmlspecialchars($selectedPrediction['medical_history']) ?></textarea></div>
                            <div class="col-12"><button class="btn btn-outline-warning w-100"><i class="bi bi-arrow-repeat me-2"></i>Reassess ICU Risk</button></div>
                        </form>

                        <h5 class="mt-4 mb-3">Prediction Notes</h5>
                        <div class="d-grid gap-2 mb-3">
                            <?php foreach ($predictionNotes as $note): ?>
                                <div class="border rounded-3 p-3 bg-light-subtle">
                                    <div class="small text-uppercase text-muted fw-semibold mb-1"><?= htmlspecialchars($note['note_type']) ?> � <?= date('d M Y, h:i A', strtotime($note['created_at'])) ?></div>
                                    <div><?= nl2br(htmlspecialchars($note['note_text'])) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if (!empty($selectedPrediction['escalation_notes']) || !empty($selectedPrediction['intervention_plan'])): ?>
                            <div class="alert alert-secondary border">
                                <div><strong>Intervention Plan:</strong> <?= nl2br(htmlspecialchars($selectedPrediction['intervention_plan'] ?: 'Not entered')) ?></div>
                                <div class="mt-2"><strong>Escalation Notes:</strong> <?= nl2br(htmlspecialchars($selectedPrediction['escalation_notes'] ?: 'Not entered')) ?></div>
                            </div>
                        <?php endif; ?>
                        <form method="post" class="row g-2">
                            <input type="hidden" name="action" value="update_alert_status">
                            <input type="hidden" name="prediction_id" value="<?= (int)$selectedPrediction['id'] ?>">
                            <div class="col-md-8">
                                <select class="form-select" name="alert_status">
                                    <option value="pending" <?= $selectedPrediction['alert_status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                    <option value="acknowledged" <?= $selectedPrediction['alert_status'] === 'acknowledged' ? 'selected' : '' ?>>Acknowledged</option>
                                    <option value="escalated" <?= $selectedPrediction['alert_status'] === 'escalated' ? 'selected' : '' ?>>Escalated</option>
                                    <option value="resolved" <?= $selectedPrediction['alert_status'] === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                                </select>
                            </div>
                            <div class="col-md-4"><button class="btn btn-warning w-100">Update</button></div>
                        </form>
                    <?php else: ?>
                        <div class="alert alert-light border mb-0">Select a prediction to review its alert details.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'analytics'): ?>
        <div class="row g-4">
            <div class="col-lg-3"><div class="panel-card card p-4 h-100"><h3 class="mb-3"><i class="bi bi-pie-chart me-2"></i>Risk Overview</h3><div class="metric-box mb-3"><div class="mini-label">Average Risk</div><div class="fs-2 fw-bold"><?= number_format($avgRisk, 1) ?>%</div></div><div class="metric-box mb-3"><div class="mini-label">Average Confidence</div><div class="fs-2 fw-bold"><?= number_format($avgConfidence, 1) ?>%</div></div><div class="metric-box mb-3"><div class="mini-label">Critical Cases</div><div class="fs-2 fw-bold text-danger"><?= $criticalPredictions ?></div></div><div class="metric-box"><div class="mini-label">Due Reviews</div><div class="fs-2 fw-bold text-warning"><?= $dueReviews ?></div></div></div></div>
            <div class="col-lg-9"><div class="panel-card card p-4 h-100"><h3 class="mb-3"><i class="bi bi-graph-up-arrow me-2"></i>Seven-Day Prediction Trend</h3><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Day</th><th>Total Predictions</th><th>Critical Cases</th><th>Average Risk</th><th>Confidence</th></tr></thead><tbody><?php if ($trendRows): ?><?php foreach ($trendRows as $row): ?><tr><td><strong><?= date('d M Y', strtotime($row['day_label'])) ?></strong></td><td><?= (int)$row['total_predictions'] ?></td><td><span class="badge bg-danger"><?= (int)$row['critical_count'] ?></span></td><td><div class="fw-semibold"><?= number_format((float)$row['avg_risk'], 1) ?>%</div><div class="progress mt-2" style="height:8px;"><div class="progress-bar bg-warning" style="width: <?= min(100, max(6, (int)round($row['avg_risk']))) ?>%"></div></div></td><td><?= number_format((float)$row['avg_confidence'], 1) ?>%</td></tr><?php endforeach; ?><?php else: ?><tr><td colspan="5" class="text-muted">Trend analytics will appear after prediction records are created.</td></tr><?php endif; ?></tbody></table></div><div class="row g-3 mt-2"><div class="col-md-4"><div class="metric-box"><div class="mini-label">Escalated Alerts</div><div class="fs-3 fw-bold"><?= $escalatedAlerts ?></div></div></div><div class="col-md-4"><div class="metric-box"><div class="mini-label">Avg Reassessments</div><div class="fs-3 fw-bold"><?= number_format($avgReassessments, 1) ?></div></div></div><div class="col-md-4"><div class="metric-box"><div class="mini-label">Pending Review</div><div class="fs-3 fw-bold"><?= $dueReviews ?></div></div></div></div></div></div>
        </div>
    <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

























