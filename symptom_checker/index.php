<?php
require_once __DIR__ . '/../config.php';
date_default_timezone_set('Asia/Kolkata');

$conn->query("CREATE TABLE IF NOT EXISTS symptom_checker_assessments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    patient_id INT UNSIGNED NULL,
    patient_name VARCHAR(150) NOT NULL,
    age_years INT NOT NULL,
    gender VARCHAR(20) NOT NULL,
    symptom_text TEXT NOT NULL,
    symptom_days INT NOT NULL DEFAULT 1,
    severity_level VARCHAR(20) NOT NULL,
    temperature_c DECIMAL(4,1) DEFAULT NULL,
    systolic_bp INT DEFAULT NULL,
    heart_rate INT DEFAULT NULL,
    spo2 DECIMAL(5,2) DEFAULT NULL,
    predicted_condition VARCHAR(150) NOT NULL,
    confidence_score DECIMAL(5,2) NOT NULL,
    urgency_level VARCHAR(20) NOT NULL,
    risk_score DECIMAL(5,2) NOT NULL,
    heart_risk_score DECIMAL(5,2) NOT NULL,
    triage_note TEXT NULL,
    recommendation_json LONGTEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_patient (patient_id),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

function sc_badge(string $level): string
{
    return match ($level) {
        'critical' => 'danger',
        'high' => 'warning',
        'moderate' => 'info',
        'low' => 'success',
        default => 'secondary',
    };
}

function sc_probability_badge(float $probability): string
{
    if ($probability >= 75) {
        return 'danger';
    }
    if ($probability >= 55) {
        return 'warning';
    }
    if ($probability >= 35) {
        return 'info';
    }
    return 'secondary';
}

function sc_safe_query(mysqli $conn, string $sql): array
{
    $rows = [];
    $result = $conn->query($sql);
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $result->free();
    }
    return $rows;
}

function sc_post(string $key, string $default = ''): string
{
    return htmlspecialchars($_POST[$key] ?? $default);
}

function sc_normalize_yes_no(string $value): string
{
    $value = strtolower(trim($value));
    return in_array($value, ['yes', 'no'], true) ? $value : 'no';
}

function sc_analyze(array $input): array
{
    $symptoms = strtolower(trim((string)($input['symptom_text'] ?? '')));
    $notes = strtolower(trim((string)($input['symptom_notes'] ?? '')));
    $analysisText = trim($symptoms . ' ' . $notes);
    $severityLevel = strtolower((string)($input['severity_level'] ?? 'mild'));
    $days = max(1, (int)($input['symptom_days'] ?? 1));
    $age = max(1, (int)($input['age_years'] ?? 1));
    $temp = $input['temperature_c'] !== '' ? (float)$input['temperature_c'] : null;
    $systolic = $input['systolic_bp'] !== '' ? (int)$input['systolic_bp'] : null;
    $diastolic = $input['diastolic_bp'] !== '' ? (int)$input['diastolic_bp'] : null;
    $heartRate = $input['heart_rate'] !== '' ? (int)$input['heart_rate'] : null;
    $respRate = $input['respiratory_rate'] !== '' ? (int)$input['respiratory_rate'] : null;
    $spo2 = $input['spo2'] !== '' ? (float)$input['spo2'] : null;
    $painScale = max(0, min(10, (int)($input['pain_scale'] ?? 0)));
    $allergyNotes = trim((string)($input['allergy_notes'] ?? ''));
    $currentMeds = trim((string)($input['current_meds'] ?? ''));
    $pregnancyStatus = strtolower(trim((string)($input['pregnancy_status'] ?? 'not_applicable')));
    $smokerStatus = strtolower(trim((string)($input['smoker_status'] ?? 'no')));
    $diabeticStatus = sc_normalize_yes_no((string)($input['diabetic_status'] ?? 'no'));
    $familyHistoryHeart = sc_normalize_yes_no((string)($input['family_history_heart'] ?? 'no'));
    $hypertensionHistory = sc_normalize_yes_no((string)($input['hypertension_history'] ?? 'no'));
    $heartHistory = sc_normalize_yes_no((string)($input['heart_history'] ?? 'no'));
    $exerciseTolerance = strtolower(trim((string)($input['exercise_tolerance'] ?? 'normal')));

    $conditions = [
        'Common Viral Infection' => 10,
        'Respiratory Infection' => 10,
        'Gastrointestinal Disturbance' => 8,
        'Possible Cardiac Stress' => 6,
        'Allergic Reaction' => 6,
        'Metabolic / General Fatigue Pattern' => 5,
        'Hypertensive / Cardiovascular Risk Pattern' => 5,
        'Anxiety / Stress Response Pattern' => 4,
    ];
    $symptomHighlights = [];
    $alerts = [];
    $suggestions = [];
    $matchedKeywords = [];
    $riskScore = 12.0;
    $heartRisk = 8.0;

    $map = [
        'fever' => ['Common Viral Infection', 18, 'Fever pattern captured in symptom analysis.'],
        'cough' => ['Respiratory Infection', 18, 'Cough points toward a respiratory disease pattern.'],
        'cold' => ['Common Viral Infection', 10, 'Cold symptoms strengthen viral disease prediction.'],
        'throat' => ['Respiratory Infection', 8, 'Throat symptoms support an upper-airway pattern.'],
        'breath' => ['Respiratory Infection', 22, 'Breathing-related symptoms raise respiratory urgency.'],
        'shortness of breath' => ['Possible Cardiac Stress', 18, 'Shortness of breath contributes to cardiac risk assessment.'],
        'chest pain' => ['Possible Cardiac Stress', 35, 'Chest pain is a major heart disease risk signal.'],
        'pressure' => ['Possible Cardiac Stress', 18, 'Chest pressure is treated as a possible cardiac symptom.'],
        'palpitation' => ['Possible Cardiac Stress', 20, 'Palpitations raise cardiovascular concern.'],
        'dizzy' => ['Possible Cardiac Stress', 10, 'Dizziness may indicate perfusion or cardiac instability.'],
        'vomit' => ['Gastrointestinal Disturbance', 16, 'Vomiting supports a gastrointestinal disease pattern.'],
        'nausea' => ['Gastrointestinal Disturbance', 14, 'Nausea is included in gastrointestinal analysis.'],
        'stomach' => ['Gastrointestinal Disturbance', 14, 'Abdominal symptom language points to gastrointestinal causes.'],
        'diarrhea' => ['Gastrointestinal Disturbance', 18, 'Diarrhea strongly supports gastrointestinal prediction.'],
        'rash' => ['Allergic Reaction', 22, 'Rash suggests an allergic or inflammatory pattern.'],
        'itch' => ['Allergic Reaction', 16, 'Itching increases allergic reaction probability.'],
        'sneez' => ['Allergic Reaction', 12, 'Sneezing supports allergy-focused disease prediction.'],
        'fatigue' => ['Metabolic / General Fatigue Pattern', 14, 'Fatigue is included in systemic symptom analysis.'],
        'weakness' => ['Metabolic / General Fatigue Pattern', 10, 'Weakness raises general illness burden.'],
        'headache' => ['Common Viral Infection', 8, 'Headache is factored into the current disease model.'],
        'anxious' => ['Anxiety / Stress Response Pattern', 10, 'Anxiety language is tracked as a stress-related pattern.'],
        'stress' => ['Anxiety / Stress Response Pattern', 8, 'Stress symptoms may influence palpitations and heart-rate interpretation.'],
        'wheeze' => ['Respiratory Infection', 18, 'Wheezing increases airway-related disease probability.'],
        'burning' => ['Gastrointestinal Disturbance', 10, 'Burning discomfort may indicate gastrointestinal irritation.'],
    ];

    foreach ($map as $keyword => [$condition, $weight, $highlight]) {
        if ($analysisText !== '' && str_contains($analysisText, $keyword)) {
            $conditions[$condition] += $weight;
            $riskScore += $weight * 0.55;
            $symptomHighlights[] = $highlight;
            $matchedKeywords[] = $keyword;
            if ($condition === 'Possible Cardiac Stress') {
                $heartRisk += $weight * 0.9;
            }
        }
    }

    if ($severityLevel === 'mild') { $riskScore += 6; }
    if ($severityLevel === 'moderate') { $riskScore += 14; }
    if ($severityLevel === 'severe') { $riskScore += 28; }
    if ($days >= 5) { $riskScore += 7; }
    if ($days >= 10) { $riskScore += 8; }
    if ($age >= 60) { $riskScore += 10; $heartRisk += 8; }
    if ($age >= 75) { $riskScore += 6; $heartRisk += 6; }
    if ($painScale >= 4) { $riskScore += 6; }
    if ($painScale >= 7) { $riskScore += 10; $heartRisk += 8; $symptomHighlights[] = 'High pain score adds urgency and clinical review priority.'; }

    if ($temp !== null && $temp >= 100.4) {
        $conditions['Common Viral Infection'] += 14;
        $riskScore += 10;
        $alerts[] = 'Fever above 100.4 F equivalent noted.';
        $symptomHighlights[] = 'Elevated temperature adds infectious-disease weight.';
    }
    if ($systolic !== null && $systolic >= 160) {
        $conditions['Possible Cardiac Stress'] += 20;
        $conditions['Hypertensive / Cardiovascular Risk Pattern'] += 24;
        $riskScore += 18;
        $heartRisk += 18;
        $alerts[] = 'Elevated systolic blood pressure needs clinician review.';
    }
    if ($systolic !== null && $systolic >= 140) {
        $conditions['Hypertensive / Cardiovascular Risk Pattern'] += 12;
        $heartRisk += 10;
        $symptomHighlights[] = 'Raised systolic blood pressure contributes to heart-risk scoring.';
    }
    if ($diastolic !== null && $diastolic >= 100) {
        $conditions['Hypertensive / Cardiovascular Risk Pattern'] += 16;
        $heartRisk += 12;
        $alerts[] = 'High diastolic blood pressure strengthens cardiovascular concern.';
    }
    if ($heartRate !== null && $heartRate >= 110) {
        $riskScore += 12;
        $heartRisk += 10;
        $alerts[] = 'Fast heart rate may need urgent review.';
        $symptomHighlights[] = 'Tachycardia is included in both symptom and heart-risk analysis.';
    }
    if ($respRate !== null && $respRate >= 24) {
        $conditions['Respiratory Infection'] += 14;
        $riskScore += 12;
        $alerts[] = 'Fast breathing rate suggests respiratory strain.';
    }
    if ($spo2 !== null && $spo2 <= 92) {
        $conditions['Respiratory Infection'] += 18;
        $riskScore += 26;
        $alerts[] = 'Low SpO2 detected.';
        $symptomHighlights[] = 'Low oxygen saturation raises respiratory disease probability.';
    }
    if ($spo2 !== null && $spo2 <= 88) {
        $riskScore += 18;
        $alerts[] = 'Critical oxygen saturation range.';
    }
    if ($smokerStatus === 'yes') {
        $conditions['Respiratory Infection'] += 10;
        $conditions['Possible Cardiac Stress'] += 8;
        $heartRisk += 10;
        $symptomHighlights[] = 'Active smoking increases both respiratory and heart-risk weighting.';
    } elseif ($smokerStatus === 'former') {
        $heartRisk += 5;
    }
    if ($diabeticStatus === 'yes') {
        $conditions['Metabolic / General Fatigue Pattern'] += 10;
        $conditions['Hypertensive / Cardiovascular Risk Pattern'] += 10;
        $heartRisk += 12;
        $symptomHighlights[] = 'Diabetes history increases metabolic and cardiovascular sensitivity.';
    }
    if ($familyHistoryHeart === 'yes') {
        $heartRisk += 8;
        $symptomHighlights[] = 'Family history of heart disease raises cardiovascular baseline risk.';
    }
    if ($hypertensionHistory === 'yes') {
        $conditions['Hypertensive / Cardiovascular Risk Pattern'] += 16;
        $heartRisk += 12;
    }
    if ($heartHistory === 'yes') {
        $conditions['Possible Cardiac Stress'] += 18;
        $heartRisk += 16;
        $alerts[] = 'Known heart-disease history raises the threshold for urgent review.';
    }
    if ($exerciseTolerance === 'reduced') {
        $heartRisk += 6;
        $conditions['Possible Cardiac Stress'] += 6;
    }
    if ($exerciseTolerance === 'poor') {
        $heartRisk += 12;
        $conditions['Possible Cardiac Stress'] += 10;
        $symptomHighlights[] = 'Poor exercise tolerance is treated as a functional cardiovascular warning sign.';
    }
    if ($age >= 45 && in_array('chest pain', $matchedKeywords, true)) {
        $conditions['Hypertensive / Cardiovascular Risk Pattern'] += 10;
        $heartRisk += 12;
    }
    if ($age >= 55 && ($systolic !== null && $systolic >= 140)) {
        $heartRisk += 8;
        $symptomHighlights[] = 'Age plus elevated blood pressure increases cardiovascular concern.';
    }

    arsort($conditions);
    $predictedCondition = (string)array_key_first($conditions);
    $topScore = (float)reset($conditions);
    $secondScore = (float)(array_values($conditions)[1] ?? 0);
    $confidence = min(96, max(52, 55 + (($topScore - $secondScore) * 0.9)));

    $conditionTotal = array_sum($conditions);
    $diseasePredictions = [];
    $rank = 0;
    foreach ($conditions as $condition => $score) {
        $rank++;
        if ($rank > 5) {
            break;
        }
        $probability = $conditionTotal > 0 ? round(($score / $conditionTotal) * 100, 1) : 0.0;
        $diseasePredictions[] = [
            'condition' => $condition,
            'probability' => $probability,
            'rationale' => match ($condition) {
                'Common Viral Infection' => 'Triggered by fever, headache, cold symptoms and general infectious features.',
                'Respiratory Infection' => 'Strengthened by cough, breathlessness, fast breathing, wheeze or low SpO2.',
                'Gastrointestinal Disturbance' => 'Driven by nausea, vomiting, diarrhea, abdominal discomfort or burning symptoms.',
                'Possible Cardiac Stress' => 'Raised by chest pain, pressure, palpitations, dizziness, poor exertion or unstable vitals.',
                'Allergic Reaction' => 'Built from rash, sneezing, itching and allergy-style symptom terms.',
                'Metabolic / General Fatigue Pattern' => 'Represents fatigue, weakness and systemic low-energy complaints.',
                'Hypertensive / Cardiovascular Risk Pattern' => 'Driven by blood-pressure elevation, diabetes, age and cardiac history.',
                default => 'Generated from the weighted symptom, history and vital-sign model.',
            },
        ];
    }

    $urgency = 'low';
    if ($riskScore >= 80 || ($spo2 !== null && $spo2 <= 88) || str_contains($analysisText, 'chest pain')) {
        $urgency = 'critical';
    } elseif ($riskScore >= 60) {
        $urgency = 'high';
    } elseif ($riskScore >= 35) {
        $urgency = 'moderate';
    }

    if ($urgency === 'critical') {
        $suggestions[] = 'Immediate doctor review recommended now.';
        $suggestions[] = 'Do not delay emergency or ICU evaluation if symptoms worsen.';
    } elseif ($urgency === 'high') {
        $suggestions[] = 'Priority same-day consultation recommended.';
        $suggestions[] = 'Monitor vitals closely and escalate if breathing, chest pain or weakness increases.';
    } elseif ($urgency === 'moderate') {
        $suggestions[] = 'Clinical assessment advised within 24 hours.';
    } else {
        $suggestions[] = 'Supportive monitoring and a routine consultation may be sufficient.';
    }

    if ($predictedCondition === 'Respiratory Infection') {
        $suggestions[] = 'Encourage hydration, symptom tracking and respiratory review.';
    }
    if ($predictedCondition === 'Possible Cardiac Stress') {
        $suggestions[] = 'Cardiac evaluation, ECG and physician review should be considered.';
    }
    if ($predictedCondition === 'Hypertensive / Cardiovascular Risk Pattern') {
        $suggestions[] = 'Repeat blood-pressure measurements and cardiovascular review are advised.';
    }
    if ($predictedCondition === 'Gastrointestinal Disturbance') {
        $suggestions[] = 'Assess hydration, vomiting frequency and abdominal red flags.';
    }
    if ($pregnancyStatus === 'pregnant') {
        $suggestions[] = 'Pregnancy status should be considered before any drug is selected.';
    }

    $triage = match ($urgency) {
        'critical' => 'Red triage: immediate intervention required.',
        'high' => 'Orange triage: priority review and quick escalation path.',
        'moderate' => 'Yellow triage: observation and urgent outpatient review.',
        default => 'Green triage: low immediate risk, continue structured follow-up.',
    };

    $heartRiskLevel = 'low';
    if ($heartRisk >= 70 || str_contains($analysisText, 'chest pain')) {
        $heartRiskLevel = 'critical';
    } elseif ($heartRisk >= 50) {
        $heartRiskLevel = 'high';
    } elseif ($heartRisk >= 30) {
        $heartRiskLevel = 'moderate';
    }

    $heartRiskFactors = [];
    if (in_array('chest pain', $matchedKeywords, true)) {
        $heartRiskFactors[] = 'Chest pain is a high-priority cardiovascular warning sign.';
    }
    if (in_array('palpitation', $matchedKeywords, true)) {
        $heartRiskFactors[] = 'Palpitations increase arrhythmia-style concern.';
    }
    if ($systolic !== null && $systolic >= 140) {
        $heartRiskFactors[] = 'Elevated systolic blood pressure raises near-term cardiac risk.';
    }
    if ($diastolic !== null && $diastolic >= 100) {
        $heartRiskFactors[] = 'High diastolic blood pressure increases vascular stress.';
    }
    if ($heartRate !== null && $heartRate >= 110) {
        $heartRiskFactors[] = 'Heart rate above 110 bpm is treated as a cardiovascular stress signal.';
    }
    if ($familyHistoryHeart === 'yes') {
        $heartRiskFactors[] = 'Family history adds inherited cardiovascular risk weight.';
    }
    if ($heartHistory === 'yes') {
        $heartRiskFactors[] = 'Known heart disease significantly raises risk interpretation.';
    }
    if ($smokerStatus === 'yes') {
        $heartRiskFactors[] = 'Active smoking increases both immediate and long-term heart risk.';
    }
    if ($exerciseTolerance === 'poor') {
        $heartRiskFactors[] = 'Poor exercise tolerance suggests reduced cardiac reserve.';
    }
    if (!$heartRiskFactors) {
        $heartRiskFactors[] = 'No strong cardiac red flags were detected from the current inputs.';
    }

    return [
        'predicted_condition' => $predictedCondition,
        'confidence_score' => round($confidence, 1),
        'urgency_level' => $urgency,
        'risk_score' => round(min(99, $riskScore), 1),
        'heart_risk_score' => round(min(99, $heartRisk), 1),
        'heart_risk_level' => $heartRiskLevel,
        'triage_note' => $triage,
        'symptom_highlights' => array_values(array_unique($symptomHighlights)),
        'matched_keywords' => array_values(array_unique($matchedKeywords)),
        'disease_predictions' => $diseasePredictions,
        'heart_risk_factors' => $heartRiskFactors,
        'alerts' => array_values(array_unique($alerts)),
        'suggestions' => array_values(array_unique($suggestions)),
        'input_profile' => [
            'allergy_notes' => $allergyNotes,
            'current_meds' => $currentMeds,
            'pregnancy_status' => $pregnancyStatus,
            'smoker_status' => $smokerStatus,
            'diabetic_status' => $diabeticStatus,
            'family_history_heart' => $familyHistoryHeart,
            'hypertension_history' => $hypertensionHistory,
            'heart_history' => $heartHistory,
            'exercise_tolerance' => $exerciseTolerance,
            'symptom_notes' => trim((string)($input['symptom_notes'] ?? '')),
            'pain_scale' => $painScale,
        ],
    ];
}

$flash = null;
$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patientId = (int)($_POST['patient_id'] ?? 0);
    $patientName = trim($_POST['patient_name'] ?? 'Walk-in Patient');
    $ageYears = max(1, (int)($_POST['age_years'] ?? 1));
    $gender = trim($_POST['gender'] ?? 'other');
    $symptomText = trim($_POST['symptom_text'] ?? '');
    $symptomDays = max(1, (int)($_POST['symptom_days'] ?? 1));
    $severityLevel = trim($_POST['severity_level'] ?? 'mild');
    $temperature = trim($_POST['temperature_c'] ?? '');
    $systolic = trim($_POST['systolic_bp'] ?? '');
    $diastolic = trim($_POST['diastolic_bp'] ?? '');
    $heartRate = trim($_POST['heart_rate'] ?? '');
    $respiratoryRate = trim($_POST['respiratory_rate'] ?? '');
    $spo2 = trim($_POST['spo2'] ?? '');
    $symptomNotes = trim($_POST['symptom_notes'] ?? '');
    $painScale = trim($_POST['pain_scale'] ?? '0');
    $allergyNotes = trim($_POST['allergy_notes'] ?? '');
    $currentMeds = trim($_POST['current_meds'] ?? '');
    $pregnancyStatus = trim($_POST['pregnancy_status'] ?? 'not_applicable');
    $smokerStatus = trim($_POST['smoker_status'] ?? 'no');
    $diabeticStatus = trim($_POST['diabetic_status'] ?? 'no');
    $familyHistoryHeart = trim($_POST['family_history_heart'] ?? 'no');
    $hypertensionHistory = trim($_POST['hypertension_history'] ?? 'no');
    $heartHistory = trim($_POST['heart_history'] ?? 'no');
    $exerciseTolerance = trim($_POST['exercise_tolerance'] ?? 'normal');

    if ($symptomText !== '') {
        $result = sc_analyze([
            'symptom_text' => $symptomText,
            'symptom_notes' => $symptomNotes,
            'symptom_days' => $symptomDays,
            'severity_level' => $severityLevel,
            'age_years' => $ageYears,
            'temperature_c' => $temperature,
            'systolic_bp' => $systolic,
            'diastolic_bp' => $diastolic,
            'heart_rate' => $heartRate,
            'respiratory_rate' => $respiratoryRate,
            'spo2' => $spo2,
            'pain_scale' => $painScale,
            'allergy_notes' => $allergyNotes,
            'current_meds' => $currentMeds,
            'pregnancy_status' => $pregnancyStatus,
            'smoker_status' => $smokerStatus,
            'diabetic_status' => $diabeticStatus,
            'family_history_heart' => $familyHistoryHeart,
            'hypertension_history' => $hypertensionHistory,
            'heart_history' => $heartHistory,
            'exercise_tolerance' => $exerciseTolerance,
        ]);

        $recommendationJson = json_encode($result);
        $stmt = $conn->prepare("INSERT INTO symptom_checker_assessments (patient_id, patient_name, age_years, gender, symptom_text, symptom_days, severity_level, temperature_c, systolic_bp, heart_rate, spo2, predicted_condition, confidence_score, urgency_level, risk_score, heart_risk_score, triage_note, recommendation_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $patientIdValue = $patientId > 0 ? $patientId : null;
            $tempValue = $temperature !== '' ? (float)$temperature : null;
            $systolicValue = $systolic !== '' ? (int)$systolic : null;
            $hrValue = $heartRate !== '' ? (int)$heartRate : null;
            $spo2Value = $spo2 !== '' ? (float)$spo2 : null;
            $stmt->bind_param('isissisdiiddsddsss', $patientIdValue, $patientName, $ageYears, $gender, $symptomText, $symptomDays, $severityLevel, $tempValue, $systolicValue, $hrValue, $spo2Value, $result['predicted_condition'], $result['confidence_score'], $result['urgency_level'], $result['risk_score'], $result['heart_risk_score'], $result['triage_note'], $recommendationJson);
            $stmt->execute();
            $stmt->close();
        }
        $flash = 'Symptom analysis completed and stored successfully.';
    }
}

$patients = sc_safe_query($conn, "SELECT id, name, contact, TIMESTAMPDIFF(YEAR, dob, CURDATE()) AS age_years, gender FROM patients ORDER BY name ASC LIMIT 200");
$medicineBank = sc_safe_query($conn, "SELECT name, generic_name, dosage_form, strength FROM medicines ORDER BY stock_quantity DESC, name ASC LIMIT 120");
$history = sc_safe_query($conn, "SELECT * FROM symptom_checker_assessments ORDER BY created_at DESC LIMIT 12");

$latest = $result;
if ($latest === null && !empty($history)) {
    $latest = json_decode((string)$history[0]['recommendation_json'], true);
}

function sc_medicine_suggestions(array $analysis, array $medicines): array
{
    $condition = strtolower((string)($analysis['predicted_condition'] ?? ''));
    $urgency = strtolower((string)($analysis['urgency_level'] ?? 'low'));
    $heartRiskLevel = strtolower((string)($analysis['heart_risk_level'] ?? 'low'));
    $profile = (array)($analysis['input_profile'] ?? []);
    $allergyText = strtolower((string)($profile['allergy_notes'] ?? ''));
    $currentMedText = strtolower((string)($profile['current_meds'] ?? ''));
    $pregnancyStatus = strtolower((string)($profile['pregnancy_status'] ?? 'not_applicable'));

    $matches = [];
    foreach ($medicines as $medicine) {
        $name = (string)($medicine['name'] ?? '');
        $generic = (string)($medicine['generic_name'] ?? '');
        $hay = strtolower(trim($name . ' ' . $generic));
        $score = 0;
        $reason = '';

        if (str_contains($condition, 'respiratory') && (str_contains($hay, 'cough') || str_contains($hay, 'cold') || str_contains($hay, 'cetirizine') || str_contains($hay, 'montelukast'))) {
            $score = 82;
            $reason = 'Matched against respiratory symptoms and medicine-bank stock for airway support.';
        } elseif (str_contains($condition, 'gastro') && (str_contains($hay, 'pantoprazole') || str_contains($hay, 'ondansetron') || str_contains($hay, 'oral rehydration'))) {
            $score = 80;
            $reason = 'Matched against nausea, vomiting or hydration-related gastrointestinal symptoms.';
        } elseif (str_contains($condition, 'allergic') && (str_contains($hay, 'cetirizine') || str_contains($hay, 'loratadine') || str_contains($hay, 'levocetirizine'))) {
            $score = 84;
            $reason = 'Matched against allergy-style symptoms such as rash, itching or sneezing.';
        } elseif (str_contains($condition, 'viral') && (str_contains($hay, 'paracetamol') || str_contains($hay, 'acetaminophen'))) {
            $score = 76;
            $reason = 'Matched as supportive fever and viral-symptom relief stock.';
        } elseif ((str_contains($condition, 'cardiac') || str_contains($condition, 'cardiovascular') || str_contains($condition, 'hypertensive')) && (str_contains($hay, 'aspirin') || str_contains($hay, 'sorbitrate') || str_contains($hay, 'atorvastatin') || str_contains($hay, 'amlodipine'))) {
            $score = 86;
            $reason = 'Matched against cardiovascular-style symptom and heart-risk patterns.';
        }

        if ($score === 0) {
            continue;
        }

        $cautions = [];
        if ($allergyText !== '' && (($name !== '' && str_contains($allergyText, strtolower($name))) || ($generic !== '' && str_contains($allergyText, strtolower($generic))))) {
            $cautions[] = 'Potential allergy overlap with recorded allergy notes.';
            $score -= 25;
        }
        if ($currentMedText !== '' && (($name !== '' && str_contains($currentMedText, strtolower($name))) || ($generic !== '' && str_contains($currentMedText, strtolower($generic))))) {
            $cautions[] = 'Possible duplication with current medicines list.';
            $score -= 15;
        }
        if ($pregnancyStatus === 'pregnant') {
            $cautions[] = 'Pregnancy requires clinician confirmation before medicine selection.';
            $score -= 8;
        }

        $matches[] = [
            'name' => $name,
            'details' => trim($generic . ' ' . ($medicine['strength'] ?? '') . ' ' . ($medicine['dosage_form'] ?? '')),
            'reason' => $reason,
            'fit_score' => max(25, $score),
            'cautions' => $cautions,
        ];
    }

    usort($matches, static fn(array $a, array $b): int => ($b['fit_score'] <=> $a['fit_score']));
    $matches = array_slice($matches, 0, 4);

    if (!$matches) {
        if ($urgency === 'critical' || $heartRiskLevel === 'critical') {
            return [[
                'name' => 'Immediate clinician review',
                'details' => 'No automatic medicine recommendation',
                'reason' => 'High-risk presentations should be escalated for doctor confirmation before drug advice.',
                'fit_score' => 100,
                'cautions' => ['High-acuity case: avoid unsupervised medication decisions.'],
            ]];
        }
        return [[
            'name' => 'Supportive treatment review',
            'details' => 'Use local formulary and clinician judgment',
            'reason' => 'No close medicine-bank match was found for the current symptom cluster.',
            'fit_score' => 40,
            'cautions' => [],
        ]];
    }

    return $matches;
}

$medSuggestions = $latest ? sc_medicine_suggestions($latest, $medicineBank) : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AI Symptom Checker - CHEP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(180deg, #fffdf2 0%, #fff9db 100%); color: #1f2937; font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; }
        .page-shell { max-width: 1450px; }
        .hero { background: linear-gradient(135deg, #ffd54f, #ffca28); color: #3b2f00; border-radius: 28px; padding: 32px; box-shadow: 0 24px 60px rgba(255,193,7,.18); }
        .panel-card { border: 0; border-radius: 24px; box-shadow: 0 18px 45px rgba(15,23,42,.08); }
        .metric-box { background: #fffdf5; border: 1px solid #ffe082; border-radius: 18px; padding: 16px; height: 100%; }
        .analysis-list li { margin-bottom: 10px; }
        .mini-label { color: #7c6f37; font-size: .85rem; text-transform: uppercase; letter-spacing: .05em; }
        .sticky-panel { position: sticky; top: 20px; }
        .brand-link { text-decoration: none; color: #7a5d00; font-weight: 700; }
        .prediction-item { border: 1px solid #fde68a; border-radius: 16px; padding: 14px; background: #fffef7; }
        .feature-tile { background: rgba(255,255,255,.88); border: 1px solid #ffe082; border-radius: 20px; padding: 18px; height: 100%; box-shadow: 0 12px 28px rgba(255,193,7,.08); }
        .feature-tile h5 { color: #624a00; margin-bottom: 8px; }
        .empty-feature { border: 1px dashed #facc15; border-radius: 18px; padding: 16px; background: #fffef8; }
        .empty-feature h6 { color: #6b5300; margin-bottom: 8px; }
        .flow-section { border: 1px solid #f6d465; border-radius: 22px; padding: 22px; background: #fffef8; box-shadow: inset 0 0 0 1px rgba(255,213,79,.18); }
        .flow-kicker { display: inline-flex; align-items: center; gap: 8px; font-size: .8rem; text-transform: uppercase; letter-spacing: .08em; color: #8a6700; font-weight: 700; margin-bottom: 10px; }
        .flow-title { font-size: 1.55rem; font-weight: 700; color: #1f2937; margin-bottom: 6px; }
        .flow-copy { color: #6b7280; margin-bottom: 18px; }
        .subtle-note { background: #fff9dc; border: 1px solid #fde68a; border-radius: 16px; padding: 12px 14px; font-size: .95rem; color: #6b5300; }
        .result-section { border-top: 1px solid #f3e2a1; padding-top: 18px; margin-top: 18px; }
        .score-pill { display: inline-block; min-width: 86px; text-align: center; padding: 6px 10px; border-radius: 999px; background: #fff3c4; color: #7a5d00; font-weight: 700; }
        textarea.form-control { min-height: 110px; }
    </style>
    <script>
        function fillPatient() {
            const select = document.getElementById('patient_id');
            const option = select.options[select.selectedIndex];
            document.getElementById('patient_name').value = option.dataset.name || '';
            document.getElementById('age_years').value = option.dataset.age || '';
            document.getElementById('gender').value = option.dataset.gender || 'other';
        }
    </script>
</head>
<body>
<div class="container-fluid page-shell py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <a class="brand-link fs-4" href="../index.php"><i class="bi bi-hospital me-2"></i>CHEP</a>
        <a href="../index.php" class="btn btn-outline-dark"><i class="bi bi-house-door me-2"></i>Back to Home</a>
    </div>

    <?php if ($flash): ?>
        <div class="alert alert-success"><?= htmlspecialchars($flash) ?></div>
    <?php endif; ?>

    <div class="hero mb-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <div class="text-uppercase small fw-bold opacity-75 mb-2">CHEP AI Symptom Checker</div>
                <h1 class="display-5 fw-bold mb-3">Feature-by-feature clinical flow for symptoms, disease prediction, drug guidance and heart risk.</h1>
                <p class="mb-0 fs-5 opacity-90">Move through symptom intake, disease modeling, drug-safety checks and heart-risk screening in one continuous workflow. Each section affects the final AI output.</p>
            </div>
            <div class="col-lg-4">
                <div class="row g-3">
                    <div class="col-6"><div class="bg-white rounded-4 p-3 h-100"><div class="mini-label">Patients</div><div class="fs-2 fw-bold"><?= count($patients) ?></div></div></div>
                    <div class="col-6"><div class="bg-white rounded-4 p-3 h-100"><div class="mini-label">Medicines</div><div class="fs-2 fw-bold"><?= count($medicineBank) ?></div></div></div>
                    <div class="col-6"><div class="bg-white rounded-4 p-3 h-100"><div class="mini-label">Assessments</div><div class="fs-2 fw-bold"><?= count($history) ?></div></div></div>
                    <div class="col-6"><div class="bg-white rounded-4 p-3 h-100"><div class="mini-label">Latest Urgency</div><div class="fs-5 fw-bold"><?= htmlspecialchars(ucfirst($latest['urgency_level'] ?? 'low')) ?></div></div></div>
                </div>
            </div>
        </div>
    </div>

    <div id="feature-overview" class="row g-3 mb-4">
        <div class="col-md-6 col-xl-3"><div class="feature-tile"><h5><i class="bi bi-clipboard2-pulse me-2"></i>Symptom Analysis</h5><div class="small text-muted">Captures symptoms, pain, severity, duration and clinical notes to build the first assessment layer.</div></div></div>
        <div class="col-md-6 col-xl-3"><div class="feature-tile"><h5><i class="bi bi-diagram-3 me-2"></i>Disease Prediction</h5><div class="small text-muted">Uses vitals and symptom language to rank likely disease patterns with probability-style scores.</div></div></div>
        <div class="col-md-6 col-xl-3"><div class="feature-tile"><h5><i class="bi bi-capsule-pill me-2"></i>Drug Suggestions</h5><div class="small text-muted">Checks medicine-bank matches against allergies, current drugs and pregnancy status before suggesting support options.</div></div></div>
        <div class="col-md-6 col-xl-3"><div class="feature-tile"><h5><i class="bi bi-heart-pulse me-2"></i>Heart Risk Assessment</h5><div class="small text-muted">Adds blood pressure, history, smoking and exercise tolerance to produce a clearer cardiovascular risk view.</div></div></div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="panel-card card p-4 mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h3 class="mb-0"><i class="bi bi-stars me-2"></i>Run Symptom Assessment</h3>
                    <span class="badge text-bg-warning">NEW</span>
                </div>
                <form method="post" class="d-grid gap-4">
                    <section class="flow-section">
                        <div class="flow-kicker"><i class="bi bi-1-circle"></i>Symptom Analysis</div>
                        <div class="flow-title">Capture the patient profile and symptom story</div>
                        <div class="flow-copy">This first step builds the symptom-analysis base that the prediction engine uses.</div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Select Patient</label>
                                <select id="patient_id" name="patient_id" class="form-select" onchange="fillPatient()">
                                    <option value="0" data-name="Walk-in Patient" data-age="" data-gender="other">Walk-in / Manual Entry</option>
                                    <?php foreach ($patients as $patient): ?>
                                        <option value="<?= (int)$patient['id'] ?>" data-name="<?= htmlspecialchars($patient['name']) ?>" data-age="<?= htmlspecialchars((string)($patient['age_years'] ?? '')) ?>" data-gender="<?= htmlspecialchars((string)($patient['gender'] ?? 'other')) ?>"><?= htmlspecialchars($patient['name']) ?> - <?= htmlspecialchars($patient['contact']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Patient Name</label>
                                <input id="patient_name" name="patient_name" class="form-control" required value="<?= sc_post('patient_name', 'Walk-in Patient') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Age</label>
                                <input id="age_years" name="age_years" type="number" min="1" class="form-control" required value="<?= sc_post('age_years') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Gender</label>
                                <?php $gender = $_POST['gender'] ?? 'other'; ?>
                                <select id="gender" name="gender" class="form-select">
                                    <option value="male" <?= $gender === 'male' ? 'selected' : '' ?>>Male</option>
                                    <option value="female" <?= $gender === 'female' ? 'selected' : '' ?>>Female</option>
                                    <option value="other" <?= $gender === 'other' ? 'selected' : '' ?>>Other</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Symptom Days</label>
                                <input name="symptom_days" type="number" min="1" class="form-control" required value="<?= sc_post('symptom_days', '1') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Severity</label>
                                <?php $sev = $_POST['severity_level'] ?? 'mild'; ?>
                                <select name="severity_level" class="form-select">
                                    <option value="mild" <?= $sev === 'mild' ? 'selected' : '' ?>>Mild</option>
                                    <option value="moderate" <?= $sev === 'moderate' ? 'selected' : '' ?>>Moderate</option>
                                    <option value="severe" <?= $sev === 'severe' ? 'selected' : '' ?>>Severe</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Pain Scale</label>
                                <select name="pain_scale" class="form-select">
                                    <?php $painScaleValue = (int)($_POST['pain_scale'] ?? 0); ?>
                                    <?php for ($p = 0; $p <= 10; $p++): ?>
                                        <option value="<?= $p ?>" <?= $painScaleValue === $p ? 'selected' : '' ?>><?= $p ?> / 10</option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Primary Symptoms</label>
                                <textarea name="symptom_text" class="form-control" placeholder="fever, cough, chest pain, fatigue, nausea" required><?= sc_post('symptom_text') ?></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-semibold">Additional Symptom Notes</label>
                                <textarea name="symptom_notes" class="form-control" placeholder="timing, triggers, meal relation, exertion relation, night symptoms, side of pain"><?= sc_post('symptom_notes') ?></textarea>
                            </div>
                        </div>
                    </section>

                    <section class="flow-section">
                        <div class="flow-kicker"><i class="bi bi-2-circle"></i>Disease Prediction</div>
                        <div class="flow-title">Feed the predictor with vital signs and clinical instability markers</div>
                        <div class="flow-copy">These values change the disease ranking, urgency level and confidence score.</div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Temperature (F)</label>
                                <input name="temperature_c" class="form-control" placeholder="e.g. 101.2" value="<?= sc_post('temperature_c') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Systolic BP</label>
                                <input name="systolic_bp" class="form-control" placeholder="e.g. 140" value="<?= sc_post('systolic_bp') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Diastolic BP</label>
                                <input name="diastolic_bp" class="form-control" placeholder="e.g. 90" value="<?= sc_post('diastolic_bp') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Heart Rate</label>
                                <input name="heart_rate" class="form-control" placeholder="e.g. 96" value="<?= sc_post('heart_rate') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Respiratory Rate</label>
                                <input name="respiratory_rate" class="form-control" placeholder="e.g. 18" value="<?= sc_post('respiratory_rate') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">SpO2</label>
                                <input name="spo2" class="form-control" placeholder="e.g. 97" value="<?= sc_post('spo2') ?>">
                            </div>
                        </div>
                        <div class="subtle-note mt-3">Low SpO2, tachycardia, hypertension and high temperature push the model toward higher-risk disease patterns.</div>
                    </section>

                    <section class="flow-section">
                        <div class="flow-kicker"><i class="bi bi-3-circle"></i>Drug Suggestions</div>
                        <div class="flow-title">Add medication-safety context before any suggestion appears</div>
                        <div class="flow-copy">The medicine suggestions panel now checks for allergy overlap, current medication duplication and pregnancy caution.</div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Allergy Notes</label>
                                <textarea name="allergy_notes" class="form-control" placeholder="aspirin allergy, penicillin rash, no known drug allergy"><?= sc_post('allergy_notes') ?></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Current Medicines</label>
                                <textarea name="current_meds" class="form-control" placeholder="amlodipine, metformin, cetirizine"><?= sc_post('current_meds') ?></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Pregnancy Status</label>
                                <?php $pregnancy = $_POST['pregnancy_status'] ?? 'not_applicable'; ?>
                                <select name="pregnancy_status" class="form-select">
                                    <option value="not_applicable" <?= $pregnancy === 'not_applicable' ? 'selected' : '' ?>>Not Applicable</option>
                                    <option value="not_pregnant" <?= $pregnancy === 'not_pregnant' ? 'selected' : '' ?>>Not Pregnant</option>
                                    <option value="pregnant" <?= $pregnancy === 'pregnant' ? 'selected' : '' ?>>Pregnant</option>
                                    <option value="unknown" <?= $pregnancy === 'unknown' ? 'selected' : '' ?>>Unknown</option>
                                </select>
                            </div>
                        </div>
                    </section>

                    <section class="flow-section">
                        <div class="flow-kicker"><i class="bi bi-4-circle"></i>Heart Risk Assessment</div>
                        <div class="flow-title">Screen cardiovascular history and lifestyle risk</div>
                        <div class="flow-copy">This stage strengthens the heart-risk score using history, smoking and exercise tolerance.</div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Smoking Status</label>
                                <?php $smoking = $_POST['smoker_status'] ?? 'no'; ?>
                                <select name="smoker_status" class="form-select">
                                    <option value="no" <?= $smoking === 'no' ? 'selected' : '' ?>>No</option>
                                    <option value="former" <?= $smoking === 'former' ? 'selected' : '' ?>>Former Smoker</option>
                                    <option value="yes" <?= $smoking === 'yes' ? 'selected' : '' ?>>Current Smoker</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Diabetes History</label>
                                <?php $diabetes = $_POST['diabetic_status'] ?? 'no'; ?>
                                <select name="diabetic_status" class="form-select">
                                    <option value="no" <?= $diabetes === 'no' ? 'selected' : '' ?>>No</option>
                                    <option value="yes" <?= $diabetes === 'yes' ? 'selected' : '' ?>>Yes</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Family History of Heart Disease</label>
                                <?php $familyHeart = $_POST['family_history_heart'] ?? 'no'; ?>
                                <select name="family_history_heart" class="form-select">
                                    <option value="no" <?= $familyHeart === 'no' ? 'selected' : '' ?>>No</option>
                                    <option value="yes" <?= $familyHeart === 'yes' ? 'selected' : '' ?>>Yes</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Known Hypertension</label>
                                <?php $hypertension = $_POST['hypertension_history'] ?? 'no'; ?>
                                <select name="hypertension_history" class="form-select">
                                    <option value="no" <?= $hypertension === 'no' ? 'selected' : '' ?>>No</option>
                                    <option value="yes" <?= $hypertension === 'yes' ? 'selected' : '' ?>>Yes</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Known Heart Disease</label>
                                <?php $heartHistoryValue = $_POST['heart_history'] ?? 'no'; ?>
                                <select name="heart_history" class="form-select">
                                    <option value="no" <?= $heartHistoryValue === 'no' ? 'selected' : '' ?>>No</option>
                                    <option value="yes" <?= $heartHistoryValue === 'yes' ? 'selected' : '' ?>>Yes</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Exercise Tolerance</label>
                                <?php $exercise = $_POST['exercise_tolerance'] ?? 'normal'; ?>
                                <select name="exercise_tolerance" class="form-select">
                                    <option value="normal" <?= $exercise === 'normal' ? 'selected' : '' ?>>Normal</option>
                                    <option value="reduced" <?= $exercise === 'reduced' ? 'selected' : '' ?>>Reduced</option>
                                    <option value="poor" <?= $exercise === 'poor' ? 'selected' : '' ?>>Poor</option>
                                </select>
                            </div>
                        </div>
                        <div class="subtle-note mt-3">Known hypertension, known heart disease, smoking, diabetes and poor exercise tolerance all raise heart-risk scoring.</div>
                    </section>

                    <div class="d-flex gap-2">
                        <button class="btn btn-warning px-4" type="submit"><i class="bi bi-stars me-2"></i>Run Full AI Workflow</button>
                        <a href="index.php" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>

            <div class="panel-card card p-4">
                <h3 class="mb-3"><i class="bi bi-clock-history me-2"></i>Recent Assessments</h3>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead><tr><th>Patient</th><th>Condition</th><th>Urgency</th><th>Confidence</th><th>Heart Risk</th><th>Time</th></tr></thead>
                        <tbody>
                        <?php if ($history): foreach ($history as $item): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($item['patient_name']) ?></strong><div class="small text-muted"><?= htmlspecialchars($item['symptom_text']) ?></div></td>
                                <td><?= htmlspecialchars($item['predicted_condition']) ?></td>
                                <td><span class="badge bg-<?= sc_badge($item['urgency_level']) ?>"><?= htmlspecialchars(ucfirst($item['urgency_level'])) ?></span></td>
                                <td><?= number_format((float)$item['confidence_score'], 1) ?>%</td>
                                <td><?= number_format((float)$item['heart_risk_score'], 1) ?>%</td>
                                <td><?= date('d M Y, h:i A', strtotime($item['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="6" class="text-muted">No symptom assessments yet.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="panel-card card p-4 sticky-panel">
                <h3 class="mb-3"><i class="bi bi-cpu me-2"></i>Latest AI Output</h3>
                <?php if ($latest): ?>
                    <div class="metric-box mb-3">
                        <div class="mini-label">Primary Disease Prediction</div>
                        <div class="fs-4 fw-bold mt-2"><?= htmlspecialchars($latest['predicted_condition']) ?></div>
                        <div class="small text-muted mt-2">This leading prediction is based on the full multi-step workflow, not just the symptom text.</div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6"><div class="metric-box"><div class="mini-label">Confidence</div><div class="fs-4 fw-bold mt-2"><?= number_format((float)$latest['confidence_score'], 1) ?>%</div></div></div>
                        <div class="col-6"><div class="metric-box"><div class="mini-label">Urgency</div><div class="fs-5 fw-bold mt-2 text-capitalize"><?= htmlspecialchars($latest['urgency_level']) ?></div></div></div>
                        <div class="col-6"><div class="metric-box"><div class="mini-label">Risk Score</div><div class="fs-4 fw-bold mt-2"><?= number_format((float)$latest['risk_score'], 1) ?>%</div></div></div>
                        <div class="col-6"><div class="metric-box"><div class="mini-label">Heart Risk</div><div class="fs-4 fw-bold mt-2"><?= number_format((float)$latest['heart_risk_score'], 1) ?>%</div><div class="small text-muted text-capitalize mt-1"><?= htmlspecialchars($latest['heart_risk_level'] ?? 'low') ?></div></div></div>
                    </div>
                    <div class="alert alert-light border"><strong>Triage Note:</strong> <?= htmlspecialchars($latest['triage_note']) ?></div>

                    <div class="result-section">
                        <h5><i class="bi bi-clipboard2-pulse me-2"></i>Symptom Analysis</h5>
                        <ul class="analysis-list mb-0">
                            <?php foreach (($latest['symptom_highlights'] ?? []) as $item): ?>
                                <li><?= htmlspecialchars($item) ?></li>
                            <?php endforeach; ?>
                            <?php if (empty($latest['symptom_highlights'])): ?>
                                <li>No detailed symptom markers were extracted from the current text.</li>
                            <?php endif; ?>
                        </ul>
                    </div>

                    <div class="result-section">
                        <h5><i class="bi bi-diagram-3 me-2"></i>Disease Prediction</h5>
                        <div class="d-grid gap-2 mb-0">
                            <?php foreach (($latest['disease_predictions'] ?? []) as $prediction): ?>
                                <div class="prediction-item">
                                    <div class="d-flex justify-content-between align-items-center gap-3">
                                        <strong><?= htmlspecialchars($prediction['condition']) ?></strong>
                                        <span class="badge bg-<?= sc_probability_badge((float)$prediction['probability']) ?>"><?= number_format((float)$prediction['probability'], 1) ?>%</span>
                                    </div>
                                    <div class="small text-muted mt-2"><?= htmlspecialchars($prediction['rationale']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="result-section">
                        <h5><i class="bi bi-capsule-pill me-2"></i>Drug Suggestions</h5>
                        <div class="list-group mb-0">
                            <?php foreach ($medSuggestions as $medicine): ?>
                                <div class="list-group-item">
                                    <div class="d-flex justify-content-between gap-3 align-items-start">
                                        <div>
                                            <strong><?= htmlspecialchars($medicine['name']) ?></strong>
                                            <div class="small text-muted"><?= htmlspecialchars($medicine['details']) ?></div>
                                        </div>
                                        <span class="score-pill"><?= (int)($medicine['fit_score'] ?? 0) ?>% fit</span>
                                    </div>
                                    <div class="small mt-2"><?= htmlspecialchars($medicine['reason']) ?></div>
                                    <?php foreach (($medicine['cautions'] ?? []) as $caution): ?>
                                        <div class="small text-danger mt-1"><i class="bi bi-exclamation-triangle me-1"></i><?= htmlspecialchars($caution) ?></div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="result-section">
                        <h5><i class="bi bi-heart-pulse me-2"></i>Heart Risk Assessment</h5>
                        <div class="alert alert-<?= sc_badge($latest['heart_risk_level'] ?? 'low') ?>">
                            <strong>Risk Level:</strong> <?= htmlspecialchars(ucfirst($latest['heart_risk_level'] ?? 'low')) ?>
                            <div class="mt-1">Score: <?= number_format((float)$latest['heart_risk_score'], 1) ?>%</div>
                        </div>
                        <ul class="analysis-list mb-0">
                            <?php foreach (($latest['heart_risk_factors'] ?? []) as $factor): ?>
                                <li><?= htmlspecialchars($factor) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <div class="result-section">
                        <h5><i class="bi bi-journal-check me-2"></i>Clinical Suggestions</h5>
                        <ul class="analysis-list mb-0">
                            <?php foreach (($latest['suggestions'] ?? []) as $tip): ?>
                                <li><?= htmlspecialchars($tip) ?></li>
                            <?php endforeach; ?>
                            <?php foreach (($latest['alerts'] ?? []) as $tip): ?>
                                <li class="text-danger"><?= htmlspecialchars($tip) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <div class="alert alert-warning mt-4 mb-0">This is a decision-support workflow. Final diagnosis and prescription must be confirmed by a qualified doctor.</div>
                <?php else: ?>
                    <div class="d-grid gap-3">
                        <div class="empty-feature"><h6><i class="bi bi-clipboard2-pulse me-2"></i>Symptom Analysis</h6><div class="small text-muted">Run step 1 to generate symptom highlights, matched markers and severity observations.</div></div>
                        <div class="empty-feature"><h6><i class="bi bi-diagram-3 me-2"></i>Disease Prediction</h6><div class="small text-muted">Run step 2 to view top probable conditions, percentages and rationale.</div></div>
                        <div class="empty-feature"><h6><i class="bi bi-capsule-pill me-2"></i>Drug Suggestions</h6><div class="small text-muted">Run step 3 to view medicine-bank matches with cautions for allergy and current medication overlap.</div></div>
                        <div class="empty-feature"><h6><i class="bi bi-heart-pulse me-2"></i>Heart Risk Assessment</h6><div class="small text-muted">Run step 4 to view the heart-risk level, score and contributing cardiovascular factors.</div></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>



