

<?php
require_once '../config.php';
require_role(['receptionist', 'admin']);
require_once '../includes/header.php';

$search = $_GET['search'] ?? '';
$where = $search ? "WHERE name LIKE '%$search%' OR contact LIKE '%$search%'" : '';
$patients = $conn->query("SELECT * FROM patients $where ORDER BY created_at DESC");
?>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2><i class="bi bi-people me-2"></i>Patients List</h2>
            <small class="text-muted"><?php echo $patients->num_rows; ?> patients found</small>
        </div>
        <div class="d-flex gap-2">
            <input type="text" id="searchInput" class="form-control" style="width: 300px;" placeholder="Search by name/contact...">
            <a href="add_patient.php" class="btn btn-success"><i class="bi bi-person-plus me-1"></i>Add Patient</a>
        </div>
    </div>

    <div class="card shadow">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Photo</th>
                            <th>Patient Details</th>
                            <th>Contact</th>
                            <th>Age</th>
                            <th>Blood Group</th>
                            <th>City</th>
                            <th>Last Visit</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($patient = $patients->fetch_assoc()): ?>
                        <tr>
                            <td><strong>#<?php echo str_pad($patient['id'], 4, '0', STR_PAD_LEFT); ?></strong></td>
                            <td>
                                <div class="avatar-sm rounded-circle bg-light d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                                    <i class="bi bi-person text-muted"></i>
                                </div>
                            </td>
                            <td>
                                <strong><?php echo htmlspecialchars($patient['name']); ?></strong><br>
                                <small class="text-muted"><?php echo htmlspecialchars($patient['email'] ?: 'No email'); ?></small>
                            </td>
                            <td><strong><?php echo htmlspecialchars($patient['contact']); ?></strong></td>
                            <td>
                                <?php echo $patient['dob'] ? calculate_age($patient['dob']) . ' yrs' : '-'; ?>
                            </td>
                            <td><span class="badge bg-secondary"><?php echo $patient['blood_group'] ?: '-'; ?></span></td>
                            <td><?php echo htmlspecialchars($patient['city'] ?: '-'); ?></td>
                            <td><?php echo $patient['created_at'] ? date('d M Y', strtotime($patient['created_at'])) : '-'; ?></td>
                            <td>
                                <div class="btn-group" role="group">
                                    <a href="book_appointment.php?patient_id=<?php echo $patient['id']; ?>" class="btn btn-sm btn-outline-primary" title="Book Appointment">
                                        <i class="bi bi-calendar-plus"></i>
                                    </a>
                                    <a href="../billing/bill_generate.php?patient_id=<?php echo $patient['id']; ?>" class="btn btn-sm btn-outline-success" title="Generate Bill">
                                        <i class="bi bi-receipt"></i>
                                    </a>
                                    <a href="../public/patient_portal.php?id=<?php echo $patient['id']; ?>" class="btn btn-sm btn-outline-info" title="Patient Portal" target="_blank">
                                        <i class="bi bi-box-arrow-up-right"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    $('#searchInput').on('keyup', function() {
        let value = $(this).val();
        window.location.href = `patients_list.php?search=${value}`;
    });
});
</script>

<?php require_once '../includes/footer.php'; ?>
