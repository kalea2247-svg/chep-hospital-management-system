<?php
require_once __DIR__ . '/../config.php';
date_default_timezone_set('Asia/Kolkata');

$conn->query("CREATE TABLE IF NOT EXISTS triage_cases (
    id INT AUTO_INCREMENT PRIMARY KEY,
    patient_id INT NOT NULL,
    registration_source ENUM('existing','walk_in') DEFAULT 'existing',
    chief_complaint VARCHAR(255) NOT NULL,
    symptoms TEXT NOT NULL,
    medical_history TEXT NULL,
    systolic_bp SMALLINT NULL,
    diastolic_bp SMALLINT NULL,
    heart_rate SMALLINT NULL,
    spo2 DECIMAL(5,2) NULL,
    temperature DECIMAL(4,1) NULL,
    respiratory_rate SMALLINT NULL,
    pain_score TINYINT DEFAULT 0,
    age_years SMALLINT NOT NULL,
    severity_score DECIMAL(6,2) NOT NULL,
    priority_level ENUM('critical','high','moderate','low') NOT NULL,
    triage_band VARCHAR(30) NOT NULL,
    queue_status ENUM('waiting','in_treatment','completed','cancelled') DEFAULT 'waiting',
    ml_summary TEXT NULL,
    emergency_flags TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_triage_status (queue_status),
    INDEX idx_triage_priority (priority_level),
    INDEX idx_triage_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS triage_case_notes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    triage_case_id INT NOT NULL,
    note_type ENUM('intake','reassessment','treatment','system') DEFAULT 'system',
    note_text TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_triage_case_notes_case (triage_case_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

function triage_ensure_column(mysqli $conn, string $table, string $column, string $definition): void
{
    $safeTable = $conn->real_escape_string($table);
    $safeColumn = $conn->real_escape_string($column);
    $exists = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");
    if ($exists instanceof mysqli_result && $exists->num_rows === 0) {
        $conn->query("ALTER TABLE `{$safeTable}` ADD COLUMN {$definition}");
    }
}

triage_ensure_column($conn, 'triage_cases', 'assigned_doctor_id', 'assigned_doctor_id INT NULL AFTER queue_status');
triage_ensure_column($conn, 'triage_cases', 'bed_id', 'bed_id INT NULL AFTER assigned_doctor_id');
triage_ensure_column($conn, 'triage_cases', 'assigned_at', 'assigned_at DATETIME NULL AFTER bed_id');
triage_ensure_column($conn, 'triage_cases', 'treatment_started_at', 'treatment_started_at DATETIME NULL AFTER assigned_at');
triage_ensure_column($conn, 'triage_cases', 'completed_at', 'completed_at DATETIME NULL AFTER treatment_started_at');
triage_ensure_column($conn, 'triage_cases', 'disposition', 'disposition VARCHAR(100) NULL AFTER completed_at');

function triage_flash(?string $message, string $type = 'success'): void
{
    if ($message !== null && $message !== '') {
        $_SESSION['triage_flash'] = ['message' => $message, 'type' => $type];
    }
}

function triage_redirect(string $query = ''): void
{
    header('Location: index.php' . ($query !== '' ? '?' . $query : ''));
    exit;
}

function triage_score(array $input): array
{
    $age = (int)($input['age_years'] ?? 0);
    $systolic = $input['systolic_bp'] !== '' ? (int)$input['systolic_bp'] : null;
    $diastolic = $input['diastolic_bp'] !== '' ? (int)$input['diastolic_bp'] : null;
    $heartRate = $input['heart_rate'] !== '' ? (int)$input['heart_rate'] : null;
    $spo2 = $input['spo2'] !== '' ? (float)$input['spo2'] : null;
    $temperature = $input['temperature'] !== '' ? (float)$input['temperature'] : null;
    $respRate = $input['respiratory_rate'] !== '' ? (int)$input['respiratory_rate'] : null;
    $painScore = (int)($input['pain_score'] ?? 0);
    $symptoms = strtolower(trim((string)($input['symptoms'] ?? '')));
    $history = strtolower(trim((string)($input['medical_history'] ?? '')));

    $score = 0.0;
    $flags = [];
    $reasons = [];

    if ($age >= 75) { $score += 12; $reasons[] = 'advanced age risk'; }
    elseif ($age >= 60) { $score += 8; $reasons[] = 'senior age risk'; }
    elseif ($age <= 5) { $score += 10; $reasons[] = 'pediatric high-risk age'; }

    if ($spo2 !== null) {
        if ($spo2 < 85) { $score += 35; $flags[] = 'critical hypoxia'; $reasons[] = 'SpO2 below 85'; }
        elseif ($spo2 < 90) { $score += 24; $flags[] = 'severe oxygen risk'; $reasons[] = 'SpO2 below 90'; }
        elseif ($spo2 < 94) { $score += 12; $reasons[] = 'mild oxygen desaturation'; }
    }

    if ($heartRate !== null) {
        if ($heartRate >= 140 || $heartRate <= 40) { $score += 24; $flags[] = 'critical heart rate'; $reasons[] = 'extreme heart rate'; }
        elseif ($heartRate >= 120 || $heartRate <= 50) { $score += 14; $reasons[] = 'abnormal heart rate'; }
        elseif ($heartRate >= 100) { $score += 6; $reasons[] = 'elevated heart rate'; }
    }

    if ($systolic !== null) {
        if ($systolic < 80) { $score += 28; $flags[] = 'shock risk'; $reasons[] = 'very low systolic BP'; }
        elseif ($systolic < 90) { $score += 18; $reasons[] = 'low systolic BP'; }
        elseif ($systolic >= 180) { $score += 18; $flags[] = 'hypertensive crisis risk'; $reasons[] = 'very high systolic BP'; }
        elseif ($systolic >= 160) { $score += 9; $reasons[] = 'high systolic BP'; }
    }

    if ($diastolic !== null) {
        if ($diastolic >= 120) { $score += 14; $reasons[] = 'very high diastolic BP'; }
        elseif ($diastolic >= 100) { $score += 6; $reasons[] = 'high diastolic BP'; }
    }

    if ($temperature !== null) {
        if ($temperature >= 39.5) { $score += 12; $reasons[] = 'high fever'; }
        elseif ($temperature >= 38.0) { $score += 5; $reasons[] = 'fever'; }
        elseif ($temperature < 35.0) { $score += 14; $flags[] = 'possible hypothermia'; $reasons[] = 'low temperature'; }
    }

    if ($respRate !== null) {
        if ($respRate >= 30 || $respRate <= 8) { $score += 18; $flags[] = 'respiratory distress'; $reasons[] = 'critical respiratory rate'; }
        elseif ($respRate >= 22) { $score += 8; $reasons[] = 'elevated respiratory rate'; }
    }

    if ($painScore >= 9) { $score += 10; $reasons[] = 'extreme pain'; }
    elseif ($painScore >= 7) { $score += 6; $reasons[] = 'severe pain'; }

    $symptomMap = [
        'chest pain' => 24,
        'shortness of breath' => 22,
        'breathing difficulty' => 22,
        'stroke' => 30,
        'seizure' => 28,
        'unconscious' => 35,
        'bleeding' => 20,
        'pregnancy bleeding' => 26,
        'head injury' => 18,
        'confusion' => 18,
        'weakness' => 10,
        'fever' => 6,
        'vomiting' => 6,
        'dehydration' => 8,
        'abdominal pain' => 10,
        'fracture' => 12,
    ];

    foreach ($symptomMap as $keyword => $value) {
        if ($symptoms !== '' && str_contains($symptoms, $keyword)) {
            $score += $value;
            $reasons[] = 'symptom match: ' . $keyword;
            if ($value >= 20) {
                $flags[] = 'high-risk symptom';
            }
        }
    }

    $historyMap = [
        'heart disease' => 10,
        'copd' => 10,
        'asthma' => 6,
        'diabetes' => 6,
        'hypertension' => 5,
        'kidney disease' => 8,
        'stroke' => 10,
        'cancer' => 8,
        'pregnancy' => 8,
        'immunocompromised' => 10,
    ];

    foreach ($historyMap as $keyword => $value) {
        if ($history !== '' && str_contains($history, $keyword)) {
            $score += $value;
            $reasons[] = 'history risk: ' . $keyword;
        }
    }

    $score = min($score, 100);

    if ($score >= 70) {
        $priority = 'critical';
        $band = 'Red - Immediate';
    } elseif ($score >= 50) {
        $priority = 'high';
        $band = 'Orange - Very Urgent';
    } elseif ($score >= 25) {
        $priority = 'moderate';
        $band = 'Yellow - Urgent';
    } else {
        $priority = 'low';
        $band = 'Green - Stable';
    }

    $summary = 'Severity score ' . number_format($score, 1) . ' based on ' . (empty($reasons) ? 'baseline intake.' : implode(', ', array_slice($reasons, 0, 6)) . '.');

    return [
        'score' => $score,
        'priority' => $priority,
        'band' => $band,
        'summary' => $summary,
        'flags' => array_values(array_unique($flags)),
    ];
}

function triage_status_badge(string $status): string
{
    return match ($status) {
        'waiting' => 'warning',
        'in_treatment' => 'primary',
        'completed' => 'success',
        'cancelled' => 'secondary',
        default => 'dark',
    };
}

function triage_priority_badge(string $priority): string
{
    return match ($priority) {
        'critical' => 'danger',
        'high' => 'warning',
        'moderate' => 'info',
        'low' => 'success',
        default => 'secondary',
    };
}

function triage_priority_rank(string $priority): int
{
    return match ($priority) {
        'critical' => 4,
        'high' => 3,
        'moderate' => 2,
        'low' => 1,
        default => 0,
    };
}

function triage_wait_estimate(string $priority, int $queuePosition): int
{
    $base = match ($priority) {
        'critical' => 0,
        'high' => 8,
        'moderate' => 20,
        'low' => 35,
        default => 25,
    };

    $step = match ($priority) {
        'critical' => 2,
        'high' => 5,
        'moderate' => 7,
        'low' => 10,
        default => 6,
    };

    return max(0, $base + max(0, $queuePosition - 1) * $step);
}

function triage_release_bed(mysqli $conn, ?int $bedId): void
{
    if ($bedId !== null && $bedId > 0) {
        $stmt = $conn->prepare("UPDATE beds SET status = 'available', patient_id = NULL WHERE id = ?");
        $stmt->bind_param('i', $bedId);
        $stmt->execute();
        $stmt->close();
    }
}

function triage_format_minutes(?float $minutes): string
{
    if ($minutes === null) {
        return '-';
    }

    if ($minutes < 60) {
        return (string)round($minutes) . ' min';
    }

    $hours = floor($minutes / 60);
    $remaining = round($minutes % 60);
    return $hours . 'h ' . $remaining . 'm';
}

function triage_recommendations(array $case, array $flags): array
{
    $recommendations = [];
    $priority = $case['priority_level'] ?? 'low';
    $spo2 = isset($case['spo2']) ? (float)$case['spo2'] : null;
    $systolic = isset($case['systolic_bp']) ? (int)$case['systolic_bp'] : null;
    $heartRate = isset($case['heart_rate']) ? (int)$case['heart_rate'] : null;
    $symptoms = strtolower((string)($case['symptoms'] ?? ''));

    if ($priority === 'critical') {
        $recommendations[] = 'Move patient to immediate emergency bay and alert senior clinician now.';
    } elseif ($priority === 'high') {
        $recommendations[] = 'Fast-track patient to urgent review and keep monitoring vitals continuously.';
    } else {
        $recommendations[] = 'Maintain active observation and recheck vitals while waiting.';
    }

    if ($spo2 !== null && $spo2 < 90) {
        $recommendations[] = 'Start oxygen support protocol and prioritize respiratory assessment.';
    }
    if ($systolic !== null && $systolic < 90) {
        $recommendations[] = 'Assess for shock, initiate IV access and prepare resuscitation support.';
    }
    if ($heartRate !== null && ($heartRate >= 140 || $heartRate <= 40)) {
        $recommendations[] = 'Obtain ECG and continuous cardiac monitoring immediately.';
    }
    if (str_contains($symptoms, 'chest pain')) {
        $recommendations[] = 'Trigger chest pain pathway with ECG and cardiac marker review.';
    }
    if (str_contains($symptoms, 'stroke') || str_contains($symptoms, 'weakness') || str_contains($symptoms, 'confusion')) {
        $recommendations[] = 'Consider stroke protocol and urgent neurological assessment.';
    }
    if (in_array('high-risk symptom', $flags, true)) {
        $recommendations[] = 'Keep patient under direct observation until definitive medical review.';
    }

    return array_values(array_unique($recommendations));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_case') {
        $patientId = (int)($_POST['patient_id'] ?? 0);
        $source = $_POST['registration_source'] ?? 'existing';

        if ($source === 'walk_in') {
            $name = trim($_POST['patient_name'] ?? '');
            $contact = trim($_POST['patient_contact'] ?? '');
            $gender = trim($_POST['patient_gender'] ?? 'other');
            $dob = trim($_POST['patient_dob'] ?? '');
            $bloodGroup = trim($_POST['blood_group'] ?? '');
            $address = trim($_POST['patient_address'] ?? '');
            $city = trim($_POST['patient_city'] ?? '');
            $pincode = trim($_POST['patient_pincode'] ?? '');
            $historyEmergency = trim($_POST['emergency_contact'] ?? '');

            if ($name === '' || $contact === '' || $dob === '') {
                triage_flash('Walk-in registration requires patient name, contact and date of birth.', 'danger');
                triage_redirect();
            }

            $stmt = $conn->prepare("INSERT INTO patients (name, email, contact, gender, dob, blood_group, address, city, pincode, emergency_contact) VALUES (?, '', ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('sssssssss', $name, $contact, $gender, $dob, $bloodGroup, $address, $city, $pincode, $historyEmergency);
            $stmt->execute();
            $patientId = (int)$stmt->insert_id;
            $stmt->close();
        }

        if ($patientId <= 0) {
            triage_flash('Select an existing patient or complete walk-in registration.', 'danger');
            triage_redirect();
        }

        $patient = $conn->query("SELECT * FROM patients WHERE id = {$patientId} LIMIT 1")->fetch_assoc();
        if (!$patient) {
            triage_flash('Patient record not found.', 'danger');
            triage_redirect();
        }

        $existingOpenCase = $conn->query("
            SELECT id, priority_level, severity_score
            FROM triage_cases
            WHERE patient_id = {$patientId}
              AND queue_status IN ('waiting', 'in_treatment')
            ORDER BY created_at DESC
            LIMIT 1
        ")->fetch_assoc();
        if ($existingOpenCase) {
            triage_flash(
                'This patient already has an active triage case (#' . $existingOpenCase['id'] .
                ') with ' . $existingOpenCase['priority_level'] . ' priority.',
                'warning'
            );
            triage_redirect('case=' . (int)$existingOpenCase['id'] . '&tab=queue');
        }

        $ageYears = !empty($patient['dob']) ? (int)date_diff(date_create($patient['dob']), date_create('now'))->y : (int)($_POST['age_years'] ?? 0);
        $scoreData = triage_score([
            'age_years' => $ageYears,
            'systolic_bp' => $_POST['systolic_bp'] ?? '',
            'diastolic_bp' => $_POST['diastolic_bp'] ?? '',
            'heart_rate' => $_POST['heart_rate'] ?? '',
            'spo2' => $_POST['spo2'] ?? '',
            'temperature' => $_POST['temperature'] ?? '',
            'respiratory_rate' => $_POST['respiratory_rate'] ?? '',
            'pain_score' => $_POST['pain_score'] ?? 0,
            'symptoms' => $_POST['symptoms'] ?? '',
            'medical_history' => $_POST['medical_history'] ?? '',
        ]);

        $stmt = $conn->prepare("INSERT INTO triage_cases (patient_id, registration_source, chief_complaint, symptoms, medical_history, systolic_bp, diastolic_bp, heart_rate, spo2, temperature, respiratory_rate, pain_score, age_years, severity_score, priority_level, triage_band, ml_summary, emergency_flags) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $flagsJson = json_encode($scoreData['flags']);
        $chiefComplaint = trim($_POST['chief_complaint'] ?? 'Emergency evaluation');
        $symptoms = trim($_POST['symptoms'] ?? '');
        $history = trim($_POST['medical_history'] ?? '');
        $systolic = $_POST['systolic_bp'] !== '' ? (int)$_POST['systolic_bp'] : null;
        $diastolic = $_POST['diastolic_bp'] !== '' ? (int)$_POST['diastolic_bp'] : null;
        $heartRate = $_POST['heart_rate'] !== '' ? (int)$_POST['heart_rate'] : null;
        $spo2 = $_POST['spo2'] !== '' ? (float)$_POST['spo2'] : null;
        $temperature = $_POST['temperature'] !== '' ? (float)$_POST['temperature'] : null;
        $respRate = $_POST['respiratory_rate'] !== '' ? (int)$_POST['respiratory_rate'] : null;
        $pain = (int)($_POST['pain_score'] ?? 0);
        $sev = (float)$scoreData['score'];
        $priority = $scoreData['priority'];
        $band = $scoreData['band'];
        $summary = $scoreData['summary'];
        $stmt->bind_param('issssiiiddiiidssss', $patientId, $source, $chiefComplaint, $symptoms, $history, $systolic, $diastolic, $heartRate, $spo2, $temperature, $respRate, $pain, $ageYears, $sev, $priority, $band, $summary, $flagsJson);
        $stmt->execute();
        $caseId = (int)$stmt->insert_id;
        $stmt->close();

        $note = 'Initial triage completed. ' . $summary;
        $stmt = $conn->prepare("INSERT INTO triage_case_notes (triage_case_id, note_type, note_text) VALUES (?, 'intake', ?)");
        $stmt->bind_param('is', $caseId, $note);
        $stmt->execute();
        $stmt->close();

        triage_flash('Triage case created and inserted into the emergency queue.', 'success');
        triage_redirect('case=' . $caseId);
    }

    if ($action === 'assign_resources') {
        $caseId = (int)($_POST['case_id'] ?? 0);
        $doctorId = (int)($_POST['assigned_doctor_id'] ?? 0);
        $bedId = (int)($_POST['bed_id'] ?? 0);
        $assignmentNote = trim($_POST['assignment_note'] ?? '');

        $case = $conn->query("SELECT * FROM triage_cases WHERE id = {$caseId} LIMIT 1")->fetch_assoc();
        if (!$case) {
            triage_flash('Triage case not found.', 'danger');
            triage_redirect('tab=queue');
        }

        if ($doctorId > 0) {
            $doctorCheck = $conn->query("SELECT id FROM users WHERE id = {$doctorId} AND role = 'doctor' AND status = 'active' LIMIT 1");
            if (!$doctorCheck || $doctorCheck->num_rows === 0) {
                triage_flash('Selected doctor is not available for triage assignment.', 'danger');
                triage_redirect('case=' . $caseId . '&tab=queue');
            }
        }

        if ($bedId > 0) {
            $bedCheck = $conn->query("SELECT id, status, patient_id FROM beds WHERE id = {$bedId} AND ward = 'emergency' LIMIT 1")->fetch_assoc();
            if (!$bedCheck) {
                triage_flash('Selected emergency bed was not found.', 'danger');
                triage_redirect('case=' . $caseId . '&tab=queue');
            }
            if ($bedCheck['status'] === 'occupied' && (int)($bedCheck['patient_id'] ?? 0) !== (int)$case['patient_id']) {
                triage_flash('Selected emergency bed is already occupied.', 'danger');
                triage_redirect('case=' . $caseId . '&tab=queue');
            }
        }

        $currentBedId = !empty($case['bed_id']) ? (int)$case['bed_id'] : null;
        if ($currentBedId !== null && ($bedId === 0 || $bedId !== $currentBedId)) {
            triage_release_bed($conn, $currentBedId);
        }

        if ($bedId > 0) {
            $stmt = $conn->prepare("UPDATE beds SET status = 'occupied', patient_id = ? WHERE id = ?");
            $stmt->bind_param('ii', $case['patient_id'], $bedId);
            $stmt->execute();
            $stmt->close();
        }

        $assignedDoctorId = $doctorId > 0 ? $doctorId : null;
        $linkedBedId = $bedId > 0 ? $bedId : null;
        $status = $case['queue_status'];
        if (($assignedDoctorId !== null || $linkedBedId !== null) && $status === 'waiting') {
            $status = 'in_treatment';
        }

        $stmt = $conn->prepare("UPDATE triage_cases SET assigned_doctor_id = ?, bed_id = ?, queue_status = ?, assigned_at = IFNULL(assigned_at, NOW()), treatment_started_at = CASE WHEN ? = 'in_treatment' THEN IFNULL(treatment_started_at, NOW()) ELSE treatment_started_at END WHERE id = ?");
        $stmt->bind_param('iissi', $assignedDoctorId, $linkedBedId, $status, $status, $caseId);
        $stmt->execute();
        $stmt->close();

        $parts = [];
        if ($assignedDoctorId !== null) { $parts[] = 'doctor assigned'; }
        if ($linkedBedId !== null) { $parts[] = 'emergency bed linked'; }
        if ($assignedDoctorId === null && $linkedBedId === null) { $parts[] = 'resource links cleared'; }
        $systemNote = ucfirst(implode(' and ', $parts)) . '.';
        if ($assignmentNote !== '') {
            $systemNote .= ' ' . $assignmentNote;
        }
        $stmt = $conn->prepare("INSERT INTO triage_case_notes (triage_case_id, note_type, note_text) VALUES (?, 'treatment', ?)");
        $stmt->bind_param('is', $caseId, $systemNote);
        $stmt->execute();
        $stmt->close();

        triage_flash('Doctor assignment and emergency bed linkage updated.', 'success');
        triage_redirect('case=' . $caseId . '&tab=queue');
    }

    if ($action === 'update_status') {
        $caseId = (int)($_POST['case_id'] ?? 0);
        $status = $_POST['queue_status'] ?? 'waiting';
        $noteText = trim($_POST['status_note'] ?? '');
        $allowed = ['waiting', 'in_treatment', 'completed', 'cancelled'];
        if (!in_array($status, $allowed, true)) {
            $status = 'waiting';
        }

        $case = $conn->query("SELECT * FROM triage_cases WHERE id = {$caseId} LIMIT 1")->fetch_assoc();
        if ($case) {
            if (in_array($status, ['completed', 'cancelled'], true)) {
                triage_release_bed($conn, !empty($case['bed_id']) ? (int)$case['bed_id'] : null);
            }

            $stmt = $conn->prepare("UPDATE triage_cases SET queue_status = ?, treatment_started_at = CASE WHEN ? = 'in_treatment' THEN IFNULL(treatment_started_at, NOW()) ELSE treatment_started_at END, completed_at = CASE WHEN ? = 'completed' THEN IFNULL(completed_at, NOW()) WHEN ? <> 'completed' THEN NULL ELSE completed_at END, disposition = CASE WHEN ? = 'completed' THEN 'stabilized' WHEN ? = 'cancelled' THEN 'cancelled' ELSE disposition END WHERE id = ?");
            $stmt->bind_param('ssssssi', $status, $status, $status, $status, $status, $status, $caseId);
            $stmt->execute();
            $stmt->close();

            $systemNote = $noteText !== '' ? $noteText : 'Queue status changed to ' . str_replace('_', ' ', $status) . '.';
            $stmt = $conn->prepare("INSERT INTO triage_case_notes (triage_case_id, note_type, note_text) VALUES (?, 'system', ?)");
            $stmt->bind_param('is', $caseId, $systemNote);
            $stmt->execute();
            $stmt->close();
        }

        triage_flash('Queue status updated.');
        triage_redirect('case=' . $caseId . '&tab=queue');
    }

    if ($action === 'reassess_case') {
        $caseId = (int)($_POST['case_id'] ?? 0);
        $case = $conn->query("SELECT * FROM triage_cases WHERE id = {$caseId} LIMIT 1")->fetch_assoc();
        if ($case) {
            $scoreData = triage_score([
                'age_years' => $case['age_years'],
                'systolic_bp' => $_POST['systolic_bp'] ?? '',
                'diastolic_bp' => $_POST['diastolic_bp'] ?? '',
                'heart_rate' => $_POST['heart_rate'] ?? '',
                'spo2' => $_POST['spo2'] ?? '',
                'temperature' => $_POST['temperature'] ?? '',
                'respiratory_rate' => $_POST['respiratory_rate'] ?? '',
                'pain_score' => $_POST['pain_score'] ?? 0,
                'symptoms' => $_POST['symptoms'] ?? $case['symptoms'],
                'medical_history' => $_POST['medical_history'] ?? $case['medical_history'],
            ]);

            $flagsJson = json_encode($scoreData['flags']);
            $stmt = $conn->prepare("UPDATE triage_cases SET symptoms = ?, medical_history = ?, systolic_bp = ?, diastolic_bp = ?, heart_rate = ?, spo2 = ?, temperature = ?, respiratory_rate = ?, pain_score = ?, severity_score = ?, priority_level = ?, triage_band = ?, ml_summary = ?, emergency_flags = ? WHERE id = ?");
            $symptoms = trim($_POST['symptoms'] ?? $case['symptoms']);
            $history = trim($_POST['medical_history'] ?? $case['medical_history']);
            $systolic = $_POST['systolic_bp'] !== '' ? (int)$_POST['systolic_bp'] : null;
            $diastolic = $_POST['diastolic_bp'] !== '' ? (int)$_POST['diastolic_bp'] : null;
            $heartRate = $_POST['heart_rate'] !== '' ? (int)$_POST['heart_rate'] : null;
            $spo2 = $_POST['spo2'] !== '' ? (float)$_POST['spo2'] : null;
            $temperature = $_POST['temperature'] !== '' ? (float)$_POST['temperature'] : null;
            $respRate = $_POST['respiratory_rate'] !== '' ? (int)$_POST['respiratory_rate'] : null;
            $pain = (int)($_POST['pain_score'] ?? 0);
            $sev = (float)$scoreData['score'];
            $priority = $scoreData['priority'];
            $band = $scoreData['band'];
            $summary = $scoreData['summary'];
            $stmt->bind_param('ssiiiddiidssssi', $symptoms, $history, $systolic, $diastolic, $heartRate, $spo2, $temperature, $respRate, $pain, $sev, $priority, $band, $summary, $flagsJson, $caseId);
            $stmt->execute();
            $stmt->close();

            $note = 'Reassessment completed. ' . $summary;
            $stmt = $conn->prepare("INSERT INTO triage_case_notes (triage_case_id, note_type, note_text) VALUES (?, 'reassessment', ?)");
            $stmt->bind_param('is', $caseId, $note);
            $stmt->execute();
            $stmt->close();

            triage_flash('Case reassessed and queue priority updated.', 'success');
        }
        triage_redirect('case=' . $caseId);
    }
}

$flash = $_SESSION['triage_flash'] ?? null;
unset($_SESSION['triage_flash']);
$activeTab = $_GET['tab'] ?? 'dashboard';
$selectedCaseId = isset($_GET['case']) ? (int)$_GET['case'] : 0;

$patients = [];
$patientResult = $conn->query("SELECT id, name, contact, dob, blood_group, city FROM patients ORDER BY created_at DESC LIMIT 200");
while ($row = $patientResult->fetch_assoc()) {
    $patients[] = $row;
}

$doctors = [];
$doctorResult = $conn->query("SELECT id, name, specialization FROM users WHERE role = 'doctor' AND status = 'active' ORDER BY name ASC");
while ($row = $doctorResult->fetch_assoc()) {
    $doctors[] = $row;
}

$emergencyBeds = [];
$bedResult = $conn->query("SELECT id, bed_number, type, status, patient_id FROM beds WHERE ward = 'emergency' ORDER BY bed_number ASC");
while ($row = $bedResult->fetch_assoc()) {
    $emergencyBeds[] = $row;
}

$cases = [];
$caseResult = $conn->query("SELECT tc.*, p.name AS patient_name, p.contact, p.blood_group, u.name AS doctor_name, u.specialization AS doctor_specialization, b.bed_number, b.type AS bed_type FROM triage_cases tc JOIN patients p ON p.id = tc.patient_id LEFT JOIN users u ON u.id = tc.assigned_doctor_id LEFT JOIN beds b ON b.id = tc.bed_id ORDER BY tc.created_at DESC LIMIT 100");
while ($row = $caseResult->fetch_assoc()) {
    $cases[] = $row;
}

$waitingCases = array_values(array_filter($cases, static fn($case) => $case['queue_status'] === 'waiting'));
$queue = new SplPriorityQueue();
foreach ($waitingCases as $case) {
    $timestamp = strtotime($case['created_at']);
    $priorityWeight = match ($case['priority_level']) {
        'critical' => 400,
        'high' => 300,
        'moderate' => 200,
        'low' => 100,
        default => 0,
    };
    $queue->insert($case, ($priorityWeight * 1000000) + ((float)$case['severity_score'] * 1000) - ($timestamp % 1000000));
}

$priorityQueue = [];
$position = 1;
$queueClone = clone $queue;
while (!$queueClone->isEmpty()) {
    $item = $queueClone->extract();
    $item['queue_position'] = $position;
    $item['estimated_wait_minutes'] = triage_wait_estimate($item['priority_level'], $position);
    $item['current_wait_minutes'] = max(0, round((time() - strtotime($item['created_at'])) / 60));
    $priorityQueue[] = $item;
    $position++;
}

$selectedCase = null;
if ($selectedCaseId > 0) {
    foreach ($cases as $case) {
        if ((int)$case['id'] === $selectedCaseId) {
            $selectedCase = $case;
            break;
        }
    }
}
if ($selectedCase === null && !empty($cases)) {
    $selectedCase = $cases[0];
}

$selectedQueueEntry = null;
foreach ($priorityQueue as $queuedCase) {
    if ($selectedCase && (int)$queuedCase['id'] === (int)$selectedCase['id']) {
        $selectedQueueEntry = $queuedCase;
        break;
    }
}

$caseNotes = [];
if ($selectedCase) {
    $noteResult = $conn->query("SELECT * FROM triage_case_notes WHERE triage_case_id = " . (int)$selectedCase['id'] . " ORDER BY created_at DESC");
    while ($row = $noteResult->fetch_assoc()) {
        $caseNotes[] = $row;
    }
}

$totalCases = count($cases);
$criticalCount = count(array_filter($cases, static fn($case) => $case['priority_level'] === 'critical' && $case['queue_status'] === 'waiting'));
$inTreatmentCount = count(array_filter($cases, static fn($case) => $case['queue_status'] === 'in_treatment'));
$completedCount = count(array_filter($cases, static fn($case) => $case['queue_status'] === 'completed'));
$avgSeverity = $totalCases > 0 ? array_sum(array_map(static fn($case) => (float)$case['severity_score'], $cases)) / $totalCases : 0;

$doctorAssignedCount = count(array_filter($cases, static fn($case) => !empty($case['assigned_doctor_id'])));
$bedLinkedCount = count(array_filter($cases, static fn($case) => !empty($case['bed_id'])));
$avgWaitToTreatment = null;
$avgWaitToTreatmentValues = array_values(array_filter(array_map(static function ($case) {
    if (!empty($case['treatment_started_at'])) {
        return (strtotime($case['treatment_started_at']) - strtotime($case['created_at'])) / 60;
    }
    return null;
}, $cases), static fn($value) => $value !== null));
if ($avgWaitToTreatmentValues) {
    $avgWaitToTreatment = array_sum($avgWaitToTreatmentValues) / count($avgWaitToTreatmentValues);
}

$dailyAnalytics = [];
$dailyAnalyticsResult = $conn->query("SELECT DATE(created_at) AS case_day, COUNT(*) AS total_cases, SUM(CASE WHEN priority_level = 'critical' THEN 1 ELSE 0 END) AS critical_cases, AVG(severity_score) AS avg_severity, AVG(CASE WHEN treatment_started_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, created_at, treatment_started_at) END) AS avg_wait_minutes, AVG(CASE WHEN completed_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, created_at, completed_at) END) AS avg_resolution_minutes FROM triage_cases WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(created_at) ORDER BY case_day ASC");
while ($row = $dailyAnalyticsResult->fetch_assoc()) {
    $dailyAnalytics[] = $row;
}

$selectedCurrentWait = null;
$selectedTreatmentWait = null;
if ($selectedCase) {
    $selectedCurrentWait = max(0, round((time() - strtotime($selectedCase['created_at'])) / 60));
    if (!empty($selectedCase['treatment_started_at'])) {
        $selectedTreatmentWait = (strtotime($selectedCase['treatment_started_at']) - strtotime($selectedCase['created_at'])) / 60;
    }
}

$selectedFlags = [];
$selectedRecommendations = [];
if ($selectedCase) {
    $selectedFlags = json_decode((string)$selectedCase['emergency_flags'], true);
    if (!is_array($selectedFlags)) {
        $selectedFlags = [];
    }
    $selectedRecommendations = triage_recommendations($selectedCase, $selectedFlags);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Smart Triage Engine - CHEP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(180deg, #fff6f5 0%, #f8fafc 100%);
            color: #1f2937;
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
        }
        .page-shell { max-width: 1380px; }
        .hero {
            background: linear-gradient(135deg, #991b1b, #ef4444);
            color: white;
            border-radius: 28px;
            padding: 32px;
            box-shadow: 0 24px 60px rgba(153, 27, 27, 0.18);
        }
        .stat-card, .panel-card {
            border: 0;
            border-radius: 24px;
            box-shadow: 0 18px 45px rgba(15, 23, 42, 0.08);
        }
        .stat-card .stat-value { font-size: 2rem; font-weight: 700; }
        .tab-pills .nav-link {
            border-radius: 999px;
            color: #334155;
            font-weight: 600;
            padding: 12px 18px;
        }
        .tab-pills .nav-link.active { background: #dc2626; }
        .queue-card {
            border: 1px solid #e5e7eb;
            border-left-width: 6px;
            border-radius: 18px;
            padding: 16px;
            background: #fff;
        }
        .priority-critical { border-left-color: #dc2626; }
        .priority-high { border-left-color: #f59e0b; }
        .priority-moderate { border-left-color: #0ea5e9; }
        .priority-low { border-left-color: #16a34a; }
        .queue-position {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #111827;
            color: white;
            font-weight: 700;
        }
        .mini-label { color: #64748b; font-size: 0.85rem; text-transform: uppercase; letter-spacing: .05em; }
        .metric-box {
            background: #f8fafc;
            border-radius: 18px;
            padding: 16px;
            height: 100%;
        }
        .sticky-panel { position: sticky; top: 20px; }
        .search-box, .form-select, .form-control { border-radius: 14px; }
        .note-item {
            border-left: 4px solid #dc2626;
            background: #fff7f7;
            border-radius: 12px;
            padding: 12px 14px;
        }
        .walkin-fields { display: none; }
        .walkin-fields.show { display: flex; }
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
                <div class="text-uppercase small fw-bold opacity-75 mb-2">CHEP Smart Triage Engine</div>
                <h1 class="display-5 fw-bold mb-3">Emergency prioritization with severity scoring, live queue ordering and reassessment.</h1>
                <p class="mb-0 fs-5 opacity-90">The intake engine evaluates age, BP, heart rate, SpO2, respiratory rate, pain, symptoms and medical history, then inserts patients into an emergency priority queue so the most critical cases rise first.</p>
            </div>
            <div class="col-lg-4">
                <div class="row g-3">
                    <div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">Queue Waiting</div><div class="fs-2 fw-bold"><?= count($priorityQueue) ?></div></div></div>
                    <div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">Critical</div><div class="fs-2 fw-bold"><?= $criticalCount ?></div></div></div>
                    <div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">In Treatment</div><div class="fs-2 fw-bold"><?= $inTreatmentCount ?></div></div></div>
                    <div class="col-6"><div class="bg-white text-dark rounded-4 p-3 h-100"><div class="mini-label">Avg Severity</div><div class="fs-2 fw-bold"><?= number_format($avgSeverity, 1) ?></div></div></div>
                </div>
            </div>
        </div>
    </div>

    <ul class="nav nav-pills tab-pills flex-wrap gap-2 mb-4">
        <li class="nav-item"><a class="nav-link <?= $activeTab === 'dashboard' ? 'active' : '' ?>" href="?tab=dashboard"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeTab === 'new' ? 'active' : '' ?>" href="?tab=new"><i class="bi bi-plus-square me-2"></i>New Triage</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeTab === 'queue' ? 'active' : '' ?>" href="?tab=queue"><i class="bi bi-activity me-2"></i>Live Queue</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeTab === 'analytics' ? 'active' : '' ?>" href="?tab=analytics"><i class="bi bi-bar-chart-line me-2"></i>Analytics</a></li>
        <li class="nav-item ms-auto"><a class="nav-link" href="../index.php"><i class="bi bi-house-door me-2"></i>Back to Home</a></li>
    </ul>

    <?php if ($activeTab === 'dashboard'): ?>
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="panel-card card p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <h3 class="mb-1"><i class="bi bi-diagram-3 me-2"></i>Priority Queue</h3>
                            <div class="text-muted">Ordered using severity score plus criticality band.</div>
                        </div>
                        <a href="?tab=new" class="btn btn-danger"><i class="bi bi-plus-circle me-2"></i>New Triage</a>
                    </div>
                    <div class="row g-3">
                        <?php if ($priorityQueue): ?>
                            <?php foreach ($priorityQueue as $item): ?>
                                <div class="col-12">
                                    <div class="queue-card priority-<?= htmlspecialchars($item['priority_level']) ?>">
                                        <div class="d-flex flex-wrap justify-content-between gap-3 align-items-start">
                                            <div class="d-flex gap-3 align-items-start">
                                                <div class="queue-position"><?= (int)$item['queue_position'] ?></div>
                                                <div>
                                                    <h5 class="mb-1"><?= htmlspecialchars($item['patient_name']) ?></h5>
                                                    <div class="text-muted small mb-2">Case #<?= (int)$item['id'] ?> · <?= htmlspecialchars($item['chief_complaint']) ?></div>
                                                    <div class="d-flex flex-wrap gap-2">
                                                        <span class="badge bg-<?= triage_priority_badge($item['priority_level']) ?>"><?= ucfirst($item['priority_level']) ?></span>
                                                        <span class="badge bg-dark">Score <?= number_format((float)$item['severity_score'], 1) ?></span>
                                                        <span class="badge bg-secondary"><?= htmlspecialchars($item['triage_band']) ?></span>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="text-end">
                                                <div class="small text-muted">Arrived</div>
                                                <div class="fw-semibold"><?= date('d M Y, h:i A', strtotime($item['created_at'])) ?></div>
                                                <a href="?case=<?= (int)$item['id'] ?>&tab=queue" class="btn btn-outline-danger btn-sm mt-2">Open Case</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="col-12"><div class="alert alert-light border mb-0">No patients are currently waiting in the emergency priority queue.</div></div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="panel-card card p-4">
                    <h3 class="mb-3"><i class="bi bi-clipboard2-pulse me-2"></i>Recent Triage Cases</h3>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th>Patient</th>
                                    <th>Complaint</th>
                                    <th>Severity</th>
                                    <th>Priority</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($cases, 0, 8) as $case): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($case['patient_name']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($case['contact']) ?></small></td>
                                        <td><?= htmlspecialchars($case['chief_complaint']) ?></td>
                                        <td><?= number_format((float)$case['severity_score'], 1) ?></td>
                                        <td><span class="badge bg-<?= triage_priority_badge($case['priority_level']) ?>"><?= ucfirst($case['priority_level']) ?></span></td>
                                        <td><span class="badge bg-<?= triage_status_badge($case['queue_status']) ?>"><?= ucwords(str_replace('_', ' ', $case['queue_status'])) ?></span></td>
                                        <td><a href="?case=<?= (int)$case['id'] ?>&tab=queue" class="btn btn-sm btn-outline-dark">Open</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="panel-card card p-4 sticky-panel">
                    <h3 class="mb-3"><i class="bi bi-cpu me-2"></i>Engine Logic</h3>
                    <div class="metric-box mb-3">
                        <div class="mini-label">Input Factors</div>
                        <div class="fw-semibold mt-2">Age, BP, HR, SpO2, temperature, respiratory rate, pain score, symptoms and medical history.</div>
                    </div>
                    <div class="metric-box mb-3">
                        <div class="mini-label">ML-Style Severity Output</div>
                        <div class="fw-semibold mt-2">Critical, High, Moderate and Low urgency bands with numeric severity score.</div>
                    </div>
                    <div class="metric-box mb-0">
                        <div class="mini-label">Queue Strategy</div>
                        <div class="fw-semibold mt-2">PHP priority queue orders the waiting list by urgency first and arrival time second.</div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'new'): ?>
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="panel-card card p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <h3 class="mb-1"><i class="bi bi-plus-circle me-2"></i>Create Triage Case</h3>
                            <div class="text-muted">Register a patient or select an existing patient, then compute severity instantly.</div>
                        </div>
                    </div>
                    <form method="post" class="row g-3">
                        <input type="hidden" name="action" value="create_case">
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Registration Source</label>
                            <select class="form-select" name="registration_source" id="registrationSource">
                                <option value="existing">Existing Patient</option>
                                <option value="walk_in">Walk-in Registration</option>
                            </select>
                        </div>
                        <div class="col-md-8 existing-patient-block">
                            <label class="form-label fw-semibold">Select Patient</label>
                            <select class="form-select" name="patient_id">
                                <option value="">Choose patient</option>
                                <?php foreach ($patients as $patient): ?>
                                    <option value="<?= (int)$patient['id'] ?>"><?= htmlspecialchars($patient['name']) ?> · <?= htmlspecialchars($patient['contact']) ?><?= !empty($patient['dob']) ? ' · Age ' . date_diff(date_create($patient['dob']), date_create('now'))->y : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row g-3 walkin-fields m-0" id="walkinFields">
                            <div class="col-md-4"><label class="form-label fw-semibold">Patient Name</label><input class="form-control" name="patient_name"></div>
                            <div class="col-md-4"><label class="form-label fw-semibold">Contact</label><input class="form-control" name="patient_contact"></div>
                            <div class="col-md-4"><label class="form-label fw-semibold">Date of Birth</label><input type="date" class="form-control" name="patient_dob"></div>
                            <div class="col-md-4"><label class="form-label fw-semibold">Gender</label><select class="form-select" name="patient_gender"><option value="male">Male</option><option value="female">Female</option><option value="other">Other</option></select></div>
                            <div class="col-md-4"><label class="form-label fw-semibold">Blood Group</label><input class="form-control" name="blood_group"></div>
                            <div class="col-md-4"><label class="form-label fw-semibold">Emergency Contact</label><input class="form-control" name="emergency_contact"></div>
                            <div class="col-md-6"><label class="form-label fw-semibold">City</label><input class="form-control" name="patient_city"></div>
                            <div class="col-md-6"><label class="form-label fw-semibold">Pincode</label><input class="form-control" name="patient_pincode"></div>
                            <div class="col-12"><label class="form-label fw-semibold">Address</label><textarea class="form-control" rows="2" name="patient_address"></textarea></div>
                        </div>
                        <div class="col-md-6"><label class="form-label fw-semibold">Chief Complaint</label><input class="form-control" name="chief_complaint" required></div>
                        <div class="col-md-6"><label class="form-label fw-semibold">Symptoms</label><input class="form-control" name="symptoms" placeholder="Chest pain, shortness of breath, fever" required></div>
                        <div class="col-12"><label class="form-label fw-semibold">Medical History</label><textarea class="form-control" rows="3" name="medical_history" placeholder="Diabetes, hypertension, asthma, stroke history"></textarea></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Sys BP</label><input class="form-control" type="number" name="systolic_bp"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Dia BP</label><input class="form-control" type="number" name="diastolic_bp"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Heart Rate</label><input class="form-control" type="number" name="heart_rate"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">SpO2</label><input class="form-control" type="number" step="0.1" name="spo2"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Temp</label><input class="form-control" type="number" step="0.1" name="temperature"></div>
                        <div class="col-md-2"><label class="form-label fw-semibold">Resp Rate</label><input class="form-control" type="number" name="respiratory_rate"></div>
                        <div class="col-md-3"><label class="form-label fw-semibold">Pain Score</label><input class="form-control" type="number" min="0" max="10" name="pain_score" value="0"></div>
                        <div class="col-12 d-grid"><button class="btn btn-danger btn-lg"><i class="bi bi-heart-pulse-fill me-2"></i>Run Smart Triage</button></div>
                    </form>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="panel-card card p-4 sticky-panel">
                    <h3 class="mb-3"><i class="bi bi-sliders me-2"></i>Severity Model Inputs</h3>
                    <div class="metric-box mb-3"><div class="mini-label">Primary Vitals</div><div class="mt-2 fw-semibold">Blood pressure, heart rate, SpO2, temperature and respiratory rate.</div></div>
                    <div class="metric-box mb-3"><div class="mini-label">Clinical Context</div><div class="mt-2 fw-semibold">Age, symptoms, chronic disease history and pain intensity.</div></div>
                    <div class="metric-box"><div class="mini-label">Engine Output</div><div class="mt-2 fw-semibold">Numeric severity score, triage band, queue position and emergency flags.</div></div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'queue'): ?>
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="panel-card card p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <h3 class="mb-1"><i class="bi bi-broadcast-pin me-2"></i>Live Emergency Queue</h3>
                            <div class="text-muted">The highest severity cases surface first.</div>
                        </div>
                    </div>
                    <div class="row g-3">
                        <?php if ($priorityQueue): ?>
                            <?php foreach ($priorityQueue as $queueCase): ?>
                                <div class="col-12">
                                    <div class="queue-card priority-<?= htmlspecialchars($queueCase['priority_level']) ?>">
                                        <div class="row g-3 align-items-center">
                                            <div class="col-md-1 text-center"><div class="queue-position"><?= (int)$queueCase['queue_position'] ?></div></div>
                                            <div class="col-md-7">
                                                <h5 class="mb-1"><?= htmlspecialchars($queueCase['patient_name']) ?></h5>
                                                <div class="small text-muted mb-2"><?= htmlspecialchars($queueCase['chief_complaint']) ?> · <?= htmlspecialchars($queueCase['contact']) ?></div>
                                                <div class="d-flex flex-wrap gap-2">
                                                    <span class="badge bg-<?= triage_priority_badge($queueCase['priority_level']) ?>"><?= ucfirst($queueCase['priority_level']) ?></span>
                                                    <span class="badge bg-dark">Score <?= number_format((float)$queueCase['severity_score'], 1) ?></span>
                                                    <span class="badge bg-secondary"><?= htmlspecialchars($queueCase['triage_band']) ?></span>
                                                </div>
                                                <div class="small text-muted mt-2">Wait <?= (int)$queueCase['current_wait_minutes'] ?> min<?= !empty($queueCase['doctor_name']) ? ' · Dr. ' . htmlspecialchars($queueCase['doctor_name']) : '' ?><?= !empty($queueCase['bed_number']) ? ' · Bed ' . htmlspecialchars($queueCase['bed_number']) : '' ?></div>
                                            </div>
                                            <div class="col-md-4 text-md-end">
                                                <a href="?case=<?= (int)$queueCase['id'] ?>&tab=queue" class="btn btn-outline-danger btn-sm">Review Case</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="col-12"><div class="alert alert-light border mb-0">No active queue cases.</div></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="panel-card card p-4 sticky-panel">
                    <h3 class="mb-3"><i class="bi bi-journal-medical me-2"></i>Case Review</h3>
                    <?php if ($selectedCase): ?>
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h4 class="mb-1"><?= htmlspecialchars($selectedCase['patient_name']) ?></h4>
                                <div class="text-muted small">Case #<?= (int)$selectedCase['id'] ?> · <?= htmlspecialchars($selectedCase['chief_complaint']) ?></div>
                            </div>
                            <span class="badge bg-<?= triage_priority_badge($selectedCase['priority_level']) ?>"><?= ucfirst($selectedCase['priority_level']) ?></span>
                        </div>
                        <div class="d-flex gap-2 mb-3">
                            <a href="print.php?case=<?= (int)$selectedCase['id'] ?>" target="_blank" class="btn btn-outline-dark btn-sm"><i class="bi bi-printer me-2"></i>Print Triage Slip</a>
                            <a href="?tab=queue" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-clockwise me-2"></i>Refresh Queue</a>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Severity</div><div class="fs-4 fw-bold"><?= number_format((float)$selectedCase['severity_score'], 1) ?></div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Queue Status</div><div class="fs-5 fw-bold"><?= ucwords(str_replace('_', ' ', $selectedCase['queue_status'])) ?></div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Vitals</div><div class="fw-semibold"><?= $selectedCase['systolic_bp'] ?: '-' ?>/<?= $selectedCase['diastolic_bp'] ?: '-' ?> BP · HR <?= $selectedCase['heart_rate'] ?: '-' ?></div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Oxygen</div><div class="fw-semibold">SpO2 <?= $selectedCase['spo2'] ?: '-' ?> · RR <?= $selectedCase['respiratory_rate'] ?: '-' ?></div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Queue Position</div><div class="fs-5 fw-bold"><?= $selectedQueueEntry ? (int)$selectedQueueEntry['queue_position'] : '-' ?></div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Estimated Wait</div><div class="fs-5 fw-bold"><?= $selectedQueueEntry ? (int)$selectedQueueEntry['estimated_wait_minutes'] . ' min' : 'Not waiting' ?></div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Current Wait</div><div class="fs-5 fw-bold"><?= triage_format_minutes($selectedCurrentWait) ?></div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Treatment Start</div><div class="fw-semibold"><?= !empty($selectedCase['treatment_started_at']) ? date('d M, h:i A', strtotime($selectedCase['treatment_started_at'])) : 'Pending' ?></div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Assigned Doctor</div><div class="fw-semibold"><?= !empty($selectedCase['doctor_name']) ? 'Dr. ' . htmlspecialchars($selectedCase['doctor_name']) : 'Unassigned' ?></div></div></div>
                            <div class="col-6"><div class="metric-box"><div class="mini-label">Emergency Bed</div><div class="fw-semibold"><?= !empty($selectedCase['bed_number']) ? htmlspecialchars($selectedCase['bed_number']) . ' · ' . htmlspecialchars($selectedCase['bed_type'] ?: 'Bed') : 'Not linked' ?></div></div></div>
                        </div>
                        <div class="alert alert-light border"><strong>Engine Summary:</strong> <?= htmlspecialchars($selectedCase['ml_summary']) ?></div>
                        <?php if ($selectedFlags): ?>
                            <div class="mb-3 d-flex flex-wrap gap-2">
                                <?php foreach ($selectedFlags as $flag): ?>
                                    <span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $flag))) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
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
                        <p><strong>Symptoms:</strong> <?= nl2br(htmlspecialchars($selectedCase['symptoms'])) ?></p>
                        <p><strong>Medical History:</strong> <?= nl2br(htmlspecialchars($selectedCase['medical_history'] ?: 'None recorded')) ?></p>

                        <form method="post" class="row g-2 mb-3">
                            <input type="hidden" name="action" value="assign_resources">
                            <input type="hidden" name="case_id" value="<?= (int)$selectedCase['id'] ?>">
                            <div class="col-md-6">
                                <select class="form-select" name="assigned_doctor_id">
                                    <option value="0">Assign Doctor</option>
                                    <?php foreach ($doctors as $doctor): ?>
                                        <option value="<?= (int)$doctor['id'] ?>" <?= (int)($selectedCase['assigned_doctor_id'] ?? 0) === (int)$doctor['id'] ? 'selected' : '' ?>>Dr. <?= htmlspecialchars($doctor['name']) ?><?= !empty($doctor['specialization']) ? ' · ' . htmlspecialchars($doctor['specialization']) : '' ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <select class="form-select" name="bed_id">
                                    <option value="0">Link Emergency Bed</option>
                                    <?php foreach ($emergencyBeds as $bed): ?>
                                        <?php $bedInUse = $bed['status'] === 'occupied' && (int)($bed['patient_id'] ?? 0) !== (int)$selectedCase['patient_id']; ?>
                                        <option value="<?= (int)$bed['id'] ?>" <?= (int)($selectedCase['bed_id'] ?? 0) === (int)$bed['id'] ? 'selected' : '' ?> <?= $bedInUse ? 'disabled' : '' ?>><?= htmlspecialchars($bed['bed_number']) ?> · <?= htmlspecialchars($bed['type']) ?> · <?= $bedInUse ? 'Occupied' : ucfirst($bed['status']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12"><textarea class="form-control" rows="2" name="assignment_note" placeholder="Doctor handoff, treatment bay note, bed allocation details"></textarea></div>
                            <div class="col-12"><button class="btn btn-outline-danger w-100"><i class="bi bi-person-workspace me-2"></i>Assign Doctor and Bed</button></div>
                        </form>
                        <form method="post" class="row g-2 mb-3">
                            <input type="hidden" name="action" value="update_status">
                            <input type="hidden" name="case_id" value="<?= (int)$selectedCase['id'] ?>">
                            <div class="col-md-6"><select class="form-select" name="queue_status"><option value="waiting" <?= $selectedCase['queue_status'] === 'waiting' ? 'selected' : '' ?>>Waiting</option><option value="in_treatment" <?= $selectedCase['queue_status'] === 'in_treatment' ? 'selected' : '' ?>>In Treatment</option><option value="completed" <?= $selectedCase['queue_status'] === 'completed' ? 'selected' : '' ?>>Completed</option><option value="cancelled" <?= $selectedCase['queue_status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option></select></div>
                            <div class="col-md-6"><button class="btn btn-primary w-100">Update Queue Status</button></div>
                            <div class="col-12"><textarea class="form-control" rows="2" name="status_note" placeholder="Add treatment or queue note"></textarea></div>
                        </form>

                        <form method="post" class="row g-2 mb-3">
                            <input type="hidden" name="action" value="reassess_case">
                            <input type="hidden" name="case_id" value="<?= (int)$selectedCase['id'] ?>">
                            <div class="col-md-4"><input class="form-control" type="number" name="systolic_bp" value="<?= htmlspecialchars((string)$selectedCase['systolic_bp']) ?>" placeholder="Sys BP"></div>
                            <div class="col-md-4"><input class="form-control" type="number" name="diastolic_bp" value="<?= htmlspecialchars((string)$selectedCase['diastolic_bp']) ?>" placeholder="Dia BP"></div>
                            <div class="col-md-4"><input class="form-control" type="number" name="heart_rate" value="<?= htmlspecialchars((string)$selectedCase['heart_rate']) ?>" placeholder="HR"></div>
                            <div class="col-md-4"><input class="form-control" type="number" step="0.1" name="spo2" value="<?= htmlspecialchars((string)$selectedCase['spo2']) ?>" placeholder="SpO2"></div>
                            <div class="col-md-4"><input class="form-control" type="number" step="0.1" name="temperature" value="<?= htmlspecialchars((string)$selectedCase['temperature']) ?>" placeholder="Temp"></div>
                            <div class="col-md-4"><input class="form-control" type="number" name="respiratory_rate" value="<?= htmlspecialchars((string)$selectedCase['respiratory_rate']) ?>" placeholder="RR"></div>
                            <div class="col-md-4"><input class="form-control" type="number" min="0" max="10" name="pain_score" value="<?= htmlspecialchars((string)$selectedCase['pain_score']) ?>" placeholder="Pain"></div>
                            <div class="col-12"><textarea class="form-control" rows="2" name="symptoms" placeholder="Updated symptoms"><?= htmlspecialchars($selectedCase['symptoms']) ?></textarea></div>
                            <div class="col-12"><textarea class="form-control" rows="2" name="medical_history" placeholder="Updated medical history"><?= htmlspecialchars($selectedCase['medical_history']) ?></textarea></div>
                            <div class="col-12"><button class="btn btn-danger w-100"><i class="bi bi-arrow-repeat me-2"></i>Reassess Severity</button></div>
                        </form>

                        <h5 class="mt-4 mb-3">Case Notes</h5>
                        <div class="d-grid gap-2">
                            <?php foreach ($caseNotes as $note): ?>
                                <div class="note-item">
                                    <div class="small text-uppercase text-muted fw-semibold mb-1"><?= htmlspecialchars($note['note_type']) ?> · <?= date('d M Y, h:i A', strtotime($note['created_at'])) ?></div>
                                    <div><?= nl2br(htmlspecialchars($note['note_text'])) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-light border mb-0">Select or create a case to review its details.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'analytics'): ?>
        <div class="row g-4">
            <div class="col-lg-3"><div class="panel-card card p-4 h-100"><h3 class="mb-3"><i class="bi bi-pie-chart me-2"></i>Priority Distribution</h3><div class="metric-box mb-3"><div class="mini-label">Critical Waiting</div><div class="fs-2 fw-bold text-danger"><?= $criticalCount ?></div></div><div class="metric-box mb-3"><div class="mini-label">Doctor Assigned</div><div class="fs-2 fw-bold text-primary"><?= $doctorAssignedCount ?></div></div><div class="metric-box"><div class="mini-label">Emergency Beds Linked</div><div class="fs-2 fw-bold text-success"><?= $bedLinkedCount ?></div></div></div></div>
            <div class="col-lg-3"><div class="panel-card card p-4 h-100"><h3 class="mb-3"><i class="bi bi-broadcast me-2"></i>Operational Signals</h3><div class="metric-box mb-3"><div class="mini-label">Cases Created</div><div class="fs-2 fw-bold"><?= $totalCases ?></div></div><div class="metric-box mb-3"><div class="mini-label">In Treatment</div><div class="fs-2 fw-bold text-primary"><?= $inTreatmentCount ?></div></div><div class="metric-box"><div class="mini-label">Avg Severity</div><div class="fs-2 fw-bold"><?= number_format($avgSeverity, 1) ?></div></div></div></div>
            <div class="col-lg-3"><div class="panel-card card p-4 h-100"><h3 class="mb-3"><i class="bi bi-stopwatch me-2"></i>Wait Performance</h3><div class="metric-box mb-3"><div class="mini-label">Avg Wait To Treatment</div><div class="fs-2 fw-bold"><?= triage_format_minutes($avgWaitToTreatment) ?></div></div><div class="metric-box mb-3"><div class="mini-label">Queue Waiting</div><div class="fs-2 fw-bold text-warning"><?= count($priorityQueue) ?></div></div><div class="metric-box"><div class="mini-label">Resolved Cases</div><div class="fs-2 fw-bold text-success"><?= $completedCount ?></div></div></div></div>
            <div class="col-lg-3"><div class="panel-card card p-4 h-100"><h3 class="mb-3"><i class="bi bi-bell me-2"></i>Clinical Triggers</h3><div class="metric-box mb-3"><div class="mini-label">Flags</div><div class="fw-semibold text-muted">Hypoxia, shock risk, hypertensive crisis, respiratory distress and high-risk symptom triggers are surfaced automatically.</div></div><div class="metric-box"><div class="mini-label">Response Goal</div><div class="fw-semibold text-muted">Critical cases should reach treatment first with doctor assignment and emergency bed linking recorded in the same case timeline.</div></div></div></div>
        </div>
        <div class="panel-card card p-4 mt-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h3 class="mb-1"><i class="bi bi-graph-up me-2"></i>Waiting-Time Trend Analytics</h3>
                    <div class="text-muted">Seven-day trend of case intake, critical load and average wait to treatment.</div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Day</th>
                            <th>Total Cases</th>
                            <th>Critical</th>
                            <th>Avg Severity</th>
                            <th>Avg Wait</th>
                            <th>Avg Resolution</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($dailyAnalytics): ?>
                            <?php foreach ($dailyAnalytics as $day): ?>
                                <?php $waitValue = $day['avg_wait_minutes'] !== null ? (float)$day['avg_wait_minutes'] : null; ?>
                                <tr>
                                    <td><strong><?= date('d M Y', strtotime($day['case_day'])) ?></strong></td>
                                    <td><?= (int)$day['total_cases'] ?></td>
                                    <td><span class="badge bg-danger"><?= (int)$day['critical_cases'] ?></span></td>
                                    <td><?= number_format((float)$day['avg_severity'], 1) ?></td>
                                    <td>
                                        <div class="fw-semibold"><?= triage_format_minutes($waitValue) ?></div>
                                        <?php if ($waitValue !== null): ?>
                                            <div class="progress mt-2" role="progressbar" aria-label="Average wait bar" aria-valuenow="<?= min(100, (int)round($waitValue)) ?>" aria-valuemin="0" aria-valuemax="100" style="height: 8px;">
                                                <div class="progress-bar bg-danger" style="width: <?= min(100, max(6, (int)round($waitValue))) ?>%"></div>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= triage_format_minutes($day['avg_resolution_minutes'] !== null ? (float)$day['avg_resolution_minutes'] : null) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6" class="text-muted">Waiting-time trends will appear after cases move into treatment and completion.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
const registrationSource = document.getElementById('registrationSource');
const walkinFields = document.getElementById('walkinFields');
const existingBlock = document.querySelector('.existing-patient-block');

function syncRegistrationMode() {
    if (!registrationSource || !walkinFields || !existingBlock) return;
    const isWalkIn = registrationSource.value === 'walk_in';
    walkinFields.classList.toggle('show', isWalkIn);
    existingBlock.style.display = isWalkIn ? 'none' : 'block';
}
if (registrationSource) {
    registrationSource.addEventListener('change', syncRegistrationMode);
    syncRegistrationMode();
}
</script>
</body>
</html>






