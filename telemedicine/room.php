<?php
require_once '../config.php';

$meeting_id = trim($_GET['meeting_id'] ?? '');
if ($meeting_id === '') {
    redirect('telemedicine/index.php', 'Meeting ID is required.', 'warning');
}

$stmt = $conn->prepare("
    SELECT t.*, u.name AS doctor_name, u.specialization, p.name AS patient_name, p.contact
    FROM telemedicine_appointments t
    LEFT JOIN users u ON t.doctor_id = u.id
    LEFT JOIN patients p ON t.patient_id = p.id
    WHERE t.meeting_id = ?
    LIMIT 1
");
$stmt->bind_param('s', $meeting_id);
$stmt->execute();
$meeting = $stmt->get_result()->fetch_assoc();

if (!$meeting) {
    redirect('telemedicine/index.php', 'Meeting not found.', 'danger');
}

$participant_name = trim($_GET['name'] ?? '');
if ($participant_name === '' && isset($_SESSION['user']['name'])) {
    $participant_name = $_SESSION['user']['name'];
}
if ($participant_name === '') {
    $participant_name = $meeting['patient_name'] ?: ($_GET['patient_name'] ?? 'Guest');
}

$participant_role = trim($_GET['role'] ?? '');
if ($participant_role === '' && isset($_SESSION['user']['role'])) {
    $participant_role = $_SESSION['user']['role'];
}
if ($participant_role === '') {
    $participant_role = 'patient';
}

$doctor_name = $meeting['doctor_name'] ?: 'Assigned Doctor';
$patient_name = $meeting['patient_name'] ?: trim($_GET['patient_name'] ?? 'Guest Patient');
$room_name = 'MediConnect360-' . $meeting_id;
$share_link = BASE_URL . 'telemedicine/room.php?meeting_id=' . urlencode($meeting_id) . '&role=patient&name=' . urlencode($patient_name);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Telemedicine Room | <?= htmlspecialchars($meeting_id) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root { --room-bg: #eef5fb; --room-panel: #ffffff; --room-border: #d8e4ee; --room-ink: #17324d; --room-brand: #0f4c81; }
        body { margin: 0; background: var(--room-bg); color: var(--room-ink); }
        .tele-nav { background: #fff; border-bottom: 3px solid #6b7cff; box-shadow: 0 4px 18px rgba(17, 41, 69, 0.06); }
        .tele-nav-inner { max-width: 1380px; margin: 0 auto; padding: 0.7rem 1.25rem; }
        .tele-brand { display: inline-flex; align-items: center; gap: 0.6rem; color: #163047; text-decoration: none; font-size: 1.35rem; font-weight: 500; line-height: 1; }
        .tele-brand i { font-size: 1.45rem; }
        .layout { display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(360px, 0.9fr); gap: 20px; min-height: 100vh; padding: 20px; }
        .panel { background: var(--room-panel); border: 1px solid var(--room-border); border-radius: 22px; box-shadow: 0 16px 40px rgba(17, 41, 69, 0.08); }
        .video-shell { display: flex; flex-direction: column; min-height: calc(100vh - 40px); }
        .video-header { padding: 18px 22px; border-bottom: 1px solid var(--room-border); display: flex; justify-content: space-between; gap: 16px; align-items: center; flex-wrap: wrap; }
        #jitsi-frame { flex: 1; min-height: 620px; border-radius: 0 0 22px 22px; overflow: hidden; background: #092033; }
        .sidebar { padding: 22px; }
        .chip { display: inline-flex; align-items: center; gap: 6px; padding: 0.42rem 0.8rem; border-radius: 999px; font-size: 0.8rem; font-weight: 700; background: #ebf6ff; color: var(--room-brand); }
        .status-box, .meta-box, .upload-box { border: 1px solid var(--room-border); border-radius: 18px; padding: 1rem; background: #f9fcff; }
        .files-list a { text-decoration: none; }
        @media (max-width: 1100px) { .layout { grid-template-columns: 1fr; } .video-shell { min-height: auto; } #jitsi-frame { min-height: 70vh; } }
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
<div class="layout" style="padding-top: 20px;">
    <section class="panel video-shell">
        <div class="video-header">
            <div>
                <div class="d-flex flex-wrap gap-2 mb-2">
                    <span class="chip"><i class="bi bi-camera-video-fill"></i><?= htmlspecialchars($meeting_id) ?></span>
                    <span class="chip"><i class="bi bi-person-badge"></i><?= htmlspecialchars($participant_role) ?></span>
                    <span class="chip"><i class="bi bi-shield-check"></i>CHEP Telemedicine Room</span>
                </div>
                <h1 class="h4 mb-1">Dr. <?= htmlspecialchars($doctor_name) ?> with <?= htmlspecialchars($patient_name) ?></h1>
                <div class="text-muted small">Room: <?= htmlspecialchars($room_name) ?> | Scheduled: <?= htmlspecialchars($meeting['schedule_date']) ?></div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                
                <button type="button" class="btn btn-primary btn-sm" id="copyLinkBtn"><i class="bi bi-link-45deg me-1"></i>Copy Patient Link</button>
            </div>
        </div>
        <div id="jitsi-frame"></div>
    </section>

    <aside class="panel sidebar">
        <div class="status-box mb-3">
            <div class="fw-bold mb-1">Session Status</div>
            <div id="roomStatus" class="text-muted small">Loading telemedicine room...</div>
        </div>

        <div class="meta-box mb-3">
            <h2 class="h6 mb-3">Consultation Details</h2>
            <div class="small mb-2"><strong>Doctor:</strong> <?= htmlspecialchars($doctor_name) ?></div>
            <div class="small mb-2"><strong>Patient:</strong> <?= htmlspecialchars($patient_name) ?></div>
            <div class="small mb-2"><strong>Contact:</strong> <?= htmlspecialchars($meeting['contact'] ?: 'Not available') ?></div>
            <div class="small mb-2"><strong>Specialization:</strong> <?= htmlspecialchars($meeting['specialization'] ?: 'General Medicine') ?></div>
            <div class="small mb-0"><strong>Meeting ID:</strong> <?= htmlspecialchars($meeting_id) ?></div>
        </div>

        <div class="meta-box mb-3">
            <h2 class="h6 mb-3">Clinical Notes</h2>
            <form id="consultationForm">
                <div class="mb-3">
                    <label for="notes" class="form-label small fw-semibold">Notes</label>
                    <textarea id="notes" class="form-control" rows="4"><?= htmlspecialchars($meeting['notes'] ?? '') ?></textarea>
                </div>
                <div class="mb-3">
                    <label for="prescription" class="form-label small fw-semibold">Prescription JSON</label>
                    <textarea id="prescription" class="form-control font-monospace" rows="6"><?= htmlspecialchars($meeting['prescription_data'] ?: '[]') ?></textarea>
                </div>
                <button type="submit" class="btn btn-success w-100" <?= $participant_role !== 'doctor' ? 'disabled' : '' ?>><i class="bi bi-floppy me-2"></i>Save Consultation</button>
                <?php if ($participant_role !== 'doctor'): ?>
                    <div class="small text-muted mt-2">Only the doctor view can save consultation notes.</div>
                <?php endif; ?>
            </form>
        </div>

        <div class="upload-box mb-3">
            <h2 class="h6 mb-3">Upload Consultation Files</h2>
            <form id="uploadForm">
                <input type="file" name="file" id="file" class="form-control mb-3">
                <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-upload me-2"></i>Upload File</button>
            </form>
        </div>

        <div class="meta-box">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 mb-0">Shared Files</h2>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="refreshFilesBtn">Refresh</button>
            </div>
            <div id="filesList" class="files-list small text-muted">Loading files...</div>
        </div>
    </aside>
</div>

<script>
const meetingId = <?= json_encode($meeting_id) ?>;
const roomName = <?= json_encode($room_name) ?>;
const participantName = <?= json_encode($participant_name) ?>;
const participantRole = <?= json_encode($participant_role) ?>;
const shareLink = <?= json_encode($share_link) ?>;
const jitsiDomain = <?= json_encode(JITSI_DOMAIN) ?>;
const baseUrl = <?= json_encode(BASE_URL) ?>;
const statusEl = document.getElementById('roomStatus');
const filesList = document.getElementById('filesList');
const notesInput = document.getElementById('notes');
const prescriptionInput = document.getElementById('prescription');

function setStatus(message, isError = false) {
    statusEl.textContent = message;
    statusEl.className = isError ? 'small text-danger' : 'small text-muted';
}

function getJitsiScriptUrl(domain) {
    if (/^https?:\/\//i.test(domain)) {
        return domain.replace(/\/$/, '') + '/external_api.js';
    }
    return 'https://' + domain.replace(/\/$/, '') + '/external_api.js';
}

async function loadJitsi() {
    setStatus('Loading video room...');
    const tokenResponse = await fetch(baseUrl + 'api/jitsi_token.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ meeting_id: meetingId, name: participantName, role: participantRole })
    });
    const tokenPayload = await tokenResponse.json();
    const jwt = tokenPayload.success ? tokenPayload.token : undefined;
    const activeDomain = tokenPayload.domain || jitsiDomain;

    await new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = getJitsiScriptUrl(activeDomain);
        script.onload = resolve;
        script.onerror = reject;
        document.head.appendChild(script);
    });

    const options = {
        roomName,
        parentNode: document.getElementById('jitsi-frame'),
        userInfo: { displayName: participantName },
        configOverwrite: { startWithAudioMuted: false, startWithVideoMuted: false, prejoinPageEnabled: false },
        interfaceConfigOverwrite: { MOBILE_APP_PROMO: false }
    };

    if (jwt) {
        options.jwt = jwt;
    }

    const api = new JitsiMeetExternalAPI(activeDomain, options);

    api.addEventListener('videoConferenceJoined', () => { setStatus('Connected to telemedicine room.'); logEvent('joined'); });
    api.addEventListener('videoConferenceLeft', () => { setStatus('You left the consultation room.'); logEvent('left'); });
}

async function logEvent(action, details = {}) {
    try {
        await fetch(baseUrl + 'api/telemedicine_log.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ meeting_id: meetingId, actor: participantName, role: participantRole, action, details })
        });
    } catch (error) {
        console.error(error);
    }
}

async function loadFiles() {
    filesList.textContent = 'Loading files...';
    try {
        const response = await fetch(baseUrl + 'api/list_consultation_files.php?meeting_id=' + encodeURIComponent(meetingId));
        const payload = await response.json();
        if (!payload.success || !payload.files.length) {
            filesList.textContent = 'No consultation files uploaded yet.';
            return;
        }
        filesList.innerHTML = payload.files.map((file) => `
            <div class="border rounded-3 p-2 mb-2">
                <div class="fw-semibold">${file.name}</div>
                <div class="text-muted mb-1">${file.size_kb} KB | ${file.mtime}</div>
                <a href="${file.url}" target="_blank" rel="noopener">Open file</a>
            </div>
        `).join('');
    } catch (error) {
        filesList.textContent = 'Failed to load files.';
    }
}

document.getElementById('consultationForm').addEventListener('submit', async (event) => {
    event.preventDefault();
    let parsedPrescription = [];
    try {
        parsedPrescription = JSON.parse(prescriptionInput.value.trim() || '[]');
    } catch (error) {
        alert('Prescription JSON is invalid.');
        return;
    }

    const response = await fetch(baseUrl + 'api/save_consultation.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ meeting_id: meetingId, notes: notesInput.value, prescription: parsedPrescription, doctor_name: participantName })
    });
    const payload = await response.json();
    if (!payload.success) {
        alert(payload.error || 'Failed to save consultation.');
        return;
    }
    alert('Consultation saved successfully.');
    logEvent('consultation_saved');
});

document.getElementById('uploadForm').addEventListener('submit', async (event) => {
    event.preventDefault();
    const fileInput = document.getElementById('file');
    if (!fileInput.files.length) {
        alert('Choose a file first.');
        return;
    }
    const formData = new FormData();
    formData.append('meeting_id', meetingId);
    formData.append('actor', participantName);
    formData.append('file', fileInput.files[0]);

    const response = await fetch(baseUrl + 'api/upload_consultation_file.php', { method: 'POST', body: formData });
    const payload = await response.json();
    if (!payload.success) {
        alert(payload.error || 'Upload failed.');
        return;
    }
    fileInput.value = '';
    loadFiles();
    logEvent('file_uploaded', { name: payload.name });
});

document.getElementById('refreshFilesBtn').addEventListener('click', loadFiles);
document.getElementById('copyLinkBtn').addEventListener('click', async () => {
    try {
        await navigator.clipboard.writeText(shareLink);
        alert('Patient join link copied.');
    } catch (error) {
        prompt('Copy this patient link:', shareLink);
    }
});

loadFiles();
loadJitsi().catch((error) => {
    console.error(error);
    setStatus('Video room could not be loaded. Check telemedicine Jitsi settings in config.php.', true);
    document.getElementById('jitsi-frame').innerHTML = `
        <div class="p-4 text-white">
            <h2 class="h4">Room initialization failed</h2>
            <p>The PHP telemedicine module is ready, but the active Jitsi server is not reachable from the browser.</p>
            <p class="mb-0">Configured domain: ${jitsiDomain}</p>
        </div>
    `;
});
</script>
</body>
</html>



