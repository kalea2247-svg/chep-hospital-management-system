<?php
require_once '../config.php';

$selected_doctor_id = isset($_GET['doctor_id']) ? (int) $_GET['doctor_id'] : 0;
$meeting_to_join = trim($_GET['meeting_id'] ?? '');

$doctor_result = $conn->query("
    SELECT id, name, specialization
    FROM users
    WHERE role = 'doctor' AND status = 'active'
    ORDER BY name ASC
");

$patient_result = $conn->query("
    SELECT id, name, contact
    FROM patients
    ORDER BY id DESC
    LIMIT 100
");

$recent_sessions = $conn->query("
    SELECT t.meeting_id, t.schedule_date, t.status, u.name AS doctor_name, p.name AS patient_name
    FROM telemedicine_appointments t
    LEFT JOIN users u ON t.doctor_id = u.id
    LEFT JOIN patients p ON t.patient_id = p.id
    ORDER BY t.id DESC
    LIMIT 8
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Telemedicine | MediConnect360</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(180deg, #edf5fb 0%, #fff 100%); color: #163047; }
        .tele-nav { background: #fff; border-bottom: 3px solid #6b7cff; box-shadow: 0 4px 18px rgba(17, 41, 69, 0.06); }
        .tele-nav-inner { max-width: 1180px; margin: 0 auto; padding: 0.7rem 1.25rem; }
        .tele-brand { display: inline-flex; align-items: center; gap: 0.6rem; color: #163047; text-decoration: none; font-size: 1.35rem; font-weight: 500; line-height: 1; }
        .tele-brand i { font-size: 1.45rem; }
        .shell { max-width: 1180px; }
        .panel { background: #fff; border: 1px solid #d8e4ee; border-radius: 24px; box-shadow: 0 18px 40px rgba(20, 47, 77, 0.08); }
        .hero { background: linear-gradient(135deg, #0f4c81 0%, #17768d 55%, #0d2f4f 100%); color: #fff; overflow: hidden; position: relative; }
        .hero::after { content: ""; position: absolute; inset: auto -100px -100px auto; width: 260px; height: 260px; background: rgba(255,255,255,0.08); border-radius: 50%; }
        .step-box { border-radius: 18px; border: 1px solid #d8e4ee; background: #f8fbfd; padding: 1rem; height: 100%; }
        .step-box .num { width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; border-radius: 50%; background: #0f4c81; color: #fff; font-weight: 700; margin-bottom: 0.75rem; }
        .session-row { border-bottom: 1px solid #ebf1f6; padding: 0.85rem 0; }
        .session-row:last-child { border-bottom: 0; padding-bottom: 0; }
    </style>
</head>
<body>
<nav class="tele-nav">
    <div class="tele-nav-inner">
        <a href="../index.php" class="tele-brand">
            <i class="bi bi-hospital"></i>
            <span>CHEP</span>
        </a>
    </div>
</nav>
<div class="container py-4 py-lg-5 shell">
    <div class="panel hero p-4 p-lg-5 mb-4">
        <div class="row g-4 align-items-center position-relative">
            <div class="col-lg-8">
                <div class="text-uppercase small fw-bold mb-2 opacity-75">CHEP Telemedicine</div>
                <h1 class="display-6 fw-bold mb-3"><i class="bi bi-camera-video-fill me-2"></i>CHEP Telemedicine for real consultations.</h1>
                <p class="lead mb-0">
                    Create the session in PHP/MySQL, open the video room, and keep notes, prescription JSON and uploaded files linked to the same meeting.
                </p>
            </div>
            <div class="col-lg-4">
                <div class="bg-white bg-opacity-10 rounded-4 p-3">
                    <div class="fw-bold mb-2"><i class="bi bi-diagram-3-fill me-2"></i>Workflow</div>
                    <ul class="small mb-0 ps-3">
                        <li>Create session</li>
                        <li>Join room</li>
                        <li>Save notes and prescription</li>
                        <li>Upload consultation files</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="panel p-4 p-lg-5 h-100">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
                    <div>
                        <h2 class="h3 mb-1"><i class="bi bi-plus-circle-fill me-2"></i>Create Telemedicine Session</h2>
                        <div class="text-muted">Choose doctor and patient, then launch the consultation room.</div>
                    </div>
                    
                </div>

                <form action="start.php" method="post" class="row g-3">
                    <div class="col-md-6">
                        <label for="doctor_id" class="form-label fw-semibold">Doctor</label>
                        <select name="doctor_id" id="doctor_id" class="form-select" required>
                            <option value="">Select doctor</option>
                            <?php if ($doctor_result): ?>
                                <?php while ($doctor = $doctor_result->fetch_assoc()): ?>
                                    <option value="<?= (int) $doctor['id'] ?>" <?= $selected_doctor_id === (int) $doctor['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($doctor['name']) ?><?= $doctor['specialization'] ? ' - ' . htmlspecialchars($doctor['specialization']) : '' ?>
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="participant_role" class="form-label fw-semibold">Joining as</label>
                        <select name="participant_role" id="participant_role" class="form-select">
                            <option value="doctor">Doctor</option>
                            <option value="patient">Patient</option>
                            <option value="receptionist">Receptionist</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="patient_id" class="form-label fw-semibold">Existing Patient</label>
                        <select name="patient_id" id="patient_id" class="form-select">
                            <option value="">Guest / not in patient master</option>
                            <?php if ($patient_result): ?>
                                <?php while ($patient = $patient_result->fetch_assoc()): ?>
                                    <option value="<?= (int) $patient['id'] ?>">
                                        <?= htmlspecialchars($patient['name']) ?><?= $patient['contact'] ? ' (' . htmlspecialchars($patient['contact']) . ')' : '' ?>
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="patient_name" class="form-label fw-semibold">Guest Patient Name</label>
                        <input type="text" name="patient_name" id="patient_name" class="form-control" placeholder="Use only if patient is not selected above">
                    </div>
                    <div class="col-md-6">
                        <label for="join_name" class="form-label fw-semibold">Your Display Name</label>
                        <input type="text" name="join_name" id="join_name" class="form-control" value="<?= isset($_SESSION['user']['name']) ? htmlspecialchars($_SESSION['user']['name']) : '' ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label for="schedule_date" class="form-label fw-semibold">Scheduled Date and Time</label>
                        <input type="datetime-local" name="schedule_date" id="schedule_date" class="form-control" value="<?= date('Y-m-d\TH:i') ?>">
                    </div>
                    <div class="col-12">
                        <label for="chief_complaint" class="form-label fw-semibold">Reason for Consultation</label>
                        <textarea name="chief_complaint" id="chief_complaint" rows="3" class="form-control" placeholder="Fever, follow-up review, medication counselling, lab report discussion..."></textarea>
                    </div>
                    <div class="col-12 d-flex flex-wrap gap-3">
                        <button type="submit" class="btn btn-primary btn-lg"><i class="bi bi-camera-video-fill me-2"></i>Create and Open Session</button>
                        <a href="room.php?meeting_id=<?= urlencode($meeting_to_join) ?>" class="btn btn-outline-secondary btn-lg <?= $meeting_to_join === '' ? 'disabled' : '' ?>">
                            <i class="bi bi-box-arrow-in-right me-2"></i>Open Existing Meeting
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="panel p-4 p-lg-5 h-100">
                <h2 class="h3 mb-3"><i class="bi bi-clock-history me-2"></i>Recent Sessions</h2>
                <?php if ($recent_sessions && $recent_sessions->num_rows > 0): ?>
                    <?php while ($session = $recent_sessions->fetch_assoc()): ?>
                        <div class="session-row">
                            <div class="fw-semibold"><?= htmlspecialchars($session['meeting_id']) ?></div>
                            <div class="small text-muted">
                                Doctor: <?= htmlspecialchars($session['doctor_name'] ?: 'Unknown') ?> |
                                Patient: <?= htmlspecialchars($session['patient_name'] ?: 'Guest') ?>
                            </div>
                            <div class="small text-muted mb-2"><?= htmlspecialchars($session['schedule_date']) ?> | Status: <?= htmlspecialchars($session['status']) ?></div>
                            <a href="room.php?meeting_id=<?= urlencode($session['meeting_id']) ?>" class="small text-decoration-none"><i class="bi bi-box-arrow-up-right me-1"></i>Open this room</a>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="alert alert-light border mb-0">No telemedicine sessions found yet.</div>
                <?php endif; ?>

                <div class="row g-3 mt-1">
                    <div class="col-md-6"><div class="step-box"><div class="num">1</div><div class="fw-semibold">Create</div><div class="small text-muted">Insert a tele-visit in MySQL with a unique meeting ID.</div></div></div>
                    <div class="col-md-6"><div class="step-box"><div class="num">2</div><div class="fw-semibold">Join</div><div class="small text-muted">Doctor and patient enter the same room.</div></div></div>
                    <div class="col-md-6"><div class="step-box"><div class="num">3</div><div class="fw-semibold">Document</div><div class="small text-muted">Save notes and prescription data back to the tele-visit.</div></div></div>
                    <div class="col-md-6"><div class="step-box"><div class="num">4</div><div class="fw-semibold">Share Files</div><div class="small text-muted">Upload reports or PDFs into the consultation folder.</div></div></div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>



