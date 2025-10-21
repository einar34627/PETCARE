<?php
session_start();
require_once '../config/database.php';
require_once '../includes/notification_helper.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$showEditToast = false;
$showDeleteToast = false;
// Create staff feedback
$showCreateToast = false;
$createToastType = '';
$createToastMessage = '';
$createError = '';

$showEditErrorToast = false;
$editErrorMessage = '';
$adminPasswordHash = null;
try {
    $stmtAdm = $conn->prepare("SELECT password FROM users WHERE user_id = ? LIMIT 1");
    $stmtAdm->bind_param("i", $_SESSION['user_id']);
    $stmtAdm->execute();
    $rowAdm = $stmtAdm->get_result()->fetch_assoc();
    if ($rowAdm && !empty($rowAdm['password'])) $adminPasswordHash = $rowAdm['password'];
    $stmtAdm->close();
} catch (Exception $e) {}

if (isset($_POST['action']) && $_POST['action'] === 'verify_admin_password') {
    $adminConfirm = $_POST['admin_password'] ?? '';
    $ok = ($adminPasswordHash && $adminConfirm && password_verify($adminConfirm, $adminPasswordHash));
    if ($ok) $_SESSION['admin_edit_verified_at'] = time();
    header('Content-Type: application/json');
    echo json_encode(['ok' => $ok]);
    exit();
}

// Ensure 'staff' role exists in enum
function ensureStaffRole($conn) {
    try {
        $stmt = $conn->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'");
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        if ($res) {
            $type = $res['COLUMN_TYPE'] ?? '';
            if (strpos($type, "'staff'") === false) {
                $conn->query("ALTER TABLE users MODIFY role ENUM('admin','user','staff') DEFAULT 'user'");
            }
        }
    } catch (Exception $e) {}
}

if (isset($_POST['delete_user'])) {
    $user_id = $_POST['user_id'];
    $stmt = $conn->prepare("DELETE FROM users WHERE user_id = ? AND role != 'admin'");
    $stmt->bind_param("i", $user_id);
    if ($stmt->execute()) {
        $showDeleteToast = true;
    }
}

if (isset($_POST['edit_user'])) {
    $user_id = (int)($_POST['user_id'] ?? 0);
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $adminConfirm = $_POST['admin_password'] ?? '';

    // Fetch previous data for comparison
    $prev = null;
    if ($user_id > 0) {
        $sPrev = $conn->prepare("SELECT username, email, role FROM users WHERE user_id = ? LIMIT 1");
        $sPrev->bind_param("i", $user_id);
        $sPrev->execute();
        $prev = $sPrev->get_result()->fetch_assoc();
        $sPrev->close();
    }

    if (!isset($_SESSION['admin_edit_verified_at']) || (time() - $_SESSION['admin_edit_verified_at']) > 300) {
        $showEditErrorToast = true;
        $editErrorMessage = 'Please authenticate with admin password before editing.';
    } else {
        $stmt = $conn->prepare("UPDATE users SET username = ?, email = ? WHERE user_id = ? AND role != 'admin'");
        $stmt->bind_param("ssi", $username, $email, $user_id);
        if ($stmt->execute()) {
            $showEditToast = true;

            // Notify affected regular user if username/email changed
            if ($prev) {
                $changedUsername = ($prev['username'] ?? '') !== $username;
                $changedEmail = ($prev['email'] ?? '') !== $email;
                if (($changedUsername || $changedEmail) && (($prev['role'] ?? '') === 'user')) {
                    $parts = [];
                    if ($changedUsername) $parts[] = "username updated to '$username'";
                    if ($changedEmail) $parts[] = "email updated to '$email'";
                    $msg = "Your account information was updated by admin: " . implode(', ', $parts) . ".";
                    // Use 'settings' type so clicking goes to user settings page
                    createUserNotification($conn, $user_id, 'settings', $msg, $user_id);
                }
            }
        }
    }
    unset($_SESSION['admin_edit_verified_at']);
}

// Handle create staff from modal
if (isset($_POST['create_staff'])) {
    ensureStaffRole($conn);
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');
    if ($username === '' || strlen($username) < 3) {
        $createError = 'Username must be at least 3 characters.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $createError = 'Please provide a valid email address.';
    } elseif (strlen($password) < 6) {
        $createError = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirm_password) {
        $createError = 'Passwords do not match.';
    } else {
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE username = ? OR email = ? LIMIT 1");
        $stmt->bind_param('ss', $username, $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $createError = 'Username or email already exists.';
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO users (username, password, email, role) VALUES (?, ?, ?, 'staff')");
            $stmt->bind_param('sss', $username, $hashed, $email);
            if ($stmt->execute()) {
                $showCreateToast = true;
                $createToastType = 'success';
                $createToastMessage = 'Staff account created successfully!';
            } else {
                $createError = 'Error creating staff account. Please try again.';
            }
        }
    }
}

include 'header.php';

// Separate queries for staff and users
$stmtStaff = $conn->prepare("SELECT * FROM users WHERE role = 'staff' ORDER BY created_at DESC");
$stmtStaff->execute();
$staffs = $stmtStaff->get_result();

$stmtUsers = $conn->prepare("SELECT * FROM users WHERE role = 'user' ORDER BY created_at DESC");
$stmtUsers->execute();
$users = $stmtUsers->get_result();
?>

<style>
    .user-table {
        background: white;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    }
    .table-responsive {
        border-radius: 15px;
    }
    .action-buttons .btn {
        padding: 5px 10px;
        margin: 0 2px;
    }
    .modal-content {
        border-radius: 15px;
        border: none;
    }
    .modal-header {
        background: linear-gradient(45deg, #4e73df, #2e59d9);
        color: white;
        border-radius: 15px 15px 0 0;
    }
    .status-badge {
        min-width: 100px;
        width: 100px;
        display: inline-block;
        text-align: center;
        font-size: 12px;
        font-weight: 500;
        padding: 7px 0;
        border-radius: 8px;
        letter-spacing: 0.5px;
    }
    .toast-success {
        background: #198754;
        color: white;
        border-radius: 8px;
        font-family: 'Poppins', sans-serif;
        font-size: 1rem;
        box-shadow: 0 4px 20px rgba(0,0,0,0.15);
    }
    .toast-danger {
        background: #dc3545;
        color: white;
        border-radius: 8px;
        font-family: 'Poppins', sans-serif;
        font-size: 1rem;
        box-shadow: 0 4px 20px rgba(0,0,0,0.15);
    }
    .toast-info {
        background: #0d6efd;
        color: white;
        border-radius: 8px;
        font-family: 'Poppins', sans-serif;
        font-size: 1rem;
        box-shadow: 0 4px 20px rgba(0,0,0,0.15);
    }
    .toast-body i {
        font-size: 1.3rem;
        vertical-align: middle;
    }
</style>

<div class="container-fluid px-4">
    <h1 class="mt-4">User Management</h1>
    <ol class="breadcrumb mb-4">
        <li class="breadcrumb-item active">Manage System Users</li>
    </ol>

    <!-- Staff List + Create Staff Button -->
    <div class="card mb-4 user-table">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div><i class="fas fa-user-tie me-1"></i> Staff List</div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createStaffModal">
                <i class="fas fa-plus me-2"></i>Create Staff
            </button>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Created At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($staff = $staffs->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($staff['username']); ?></td>
                            <td><?php echo htmlspecialchars($staff['email']); ?></td>
                            <td><?php echo date('M d, Y', strtotime($staff['created_at'])); ?></td>
                            <td class="action-buttons">
                                <button class="btn btn-primary btn-sm" onclick="handleEditClick('staff', <?php echo $staff['user_id']; ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-danger btn-sm" data-bs-toggle="modal" 
                                        data-bs-target="#deleteModalStaff<?php echo $staff['user_id']; ?>">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                        <div class="modal fade" id="editModalStaff<?php echo $staff['user_id']; ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Edit Staff</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <form method="POST">
                                        <div class="modal-body">
                                            <input type="hidden" name="user_id" value="<?php echo $staff['user_id']; ?>">
                                            <div class="mb-3">
                                                <label class="form-label">Username</label>
                                                <input type="text" class="form-control" name="username" 
                                                       value="<?php echo htmlspecialchars($staff['username']); ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Email</label>
                                                <input type="email" class="form-control" name="email" 
                                                       value="<?php echo htmlspecialchars($staff['email']); ?>" required>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                            <button type="submit" name="edit_user" class="btn btn-primary">Save Changes</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="modal fade" id="deleteModalStaff<?php echo $staff['user_id']; ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Delete Staff</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        Are you sure you want to delete staff: <?php echo htmlspecialchars($staff['username']); ?>?
                                    </div>
                                    <div class="modal-footer">
                                        <form method="POST">
                                            <input type="hidden" name="user_id" value="<?php echo $staff['user_id']; ?>">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" name="delete_user" class="btn btn-danger">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Users List -->
    <div class="card mb-4 user-table">
        <div class="card-header">
            <i class="fas fa-users me-1"></i>
            Users List
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Created At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($user = $users->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($user['username']); ?></td>
                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                            <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                            <td class="action-buttons">
                                <button class="btn btn-primary btn-sm" onclick="handleEditClick('user', <?php echo $user['user_id']; ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-danger btn-sm" data-bs-toggle="modal" 
                                        data-bs-target="#deleteModalUser<?php echo $user['user_id']; ?>">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                        <div class="modal fade" id="editModalUser<?php echo $user['user_id']; ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Edit User</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <form method="POST">
                                        <div class="modal-body">
                                            <input type="hidden" name="user_id" value="<?php echo $user['user_id']; ?>">
                                            <div class="mb-3">
                                                <label class="form-label">Username</label>
                                                <input type="text" class="form-control" name="username" 
                                                       value="<?php echo htmlspecialchars($user['username']); ?>" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Email</label>
                                                <input type="email" class="form-control" name="email" 
                                                       value="<?php echo htmlspecialchars($user['email']); ?>" required>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                            <button type="submit" name="edit_user" class="btn btn-primary">Save Changes</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="modal fade" id="deleteModalUser<?php echo $user['user_id']; ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Delete User</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        Are you sure you want to delete user: <?php echo htmlspecialchars($user['username']); ?>?
                                    </div>
                                    <div class="modal-footer">
                                        <form method="POST">
                                            <input type="hidden" name="user_id" value="<?php echo $user['user_id']; ?>">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" name="delete_user" class="btn btn-danger">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Create Staff Modal -->
<div class="modal fade" id="createStaffModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="fas fa-user-tie me-2"></i>Create Staff Account</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST">
        <div class="modal-body">
          <?php if ($createError): ?>
            <div class="alert alert-danger" role="alert">
              <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($createError); ?>
            </div>
          <?php endif; ?>
          <div class="mb-3">
            <label class="form-label">Username</label>
            <input type="text" class="form-control" name="username" required minlength="3">
          </div>
          <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" class="form-control" name="email" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Password</label>
            <input type="password" class="form-control" name="password" required minlength="6">
          </div>
          <div class="mb-3">
            <label class="form-label">Confirm Password</label>
            <input type="password" class="form-control" name="confirm_password" required minlength="6">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
          <button type="submit" class="btn btn-primary" name="create_staff">Create Staff</button>
        </div>
      </form>
    </div>
</div>
</div>

<!-- Confirm Admin Modal -->
<div class="modal fade" id="confirmAdminModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Confirm Admin Authentication</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="confirmAdminForm">
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Admin Password</label>
            <input type="password" class="form-control" name="admin_password" placeholder="Enter admin password" required autocomplete="current-password">
          </div>
          <div class="form-text">Enter your admin password to proceed with editing.</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Authenticate</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Bootstrap Toasts -->
<div class="position-fixed top-0 end-0 p-3" style="z-index: 1200;">
    <div id="successEditToast" class="toast toast-info align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-edit me-2"></i>
                User successfully updated!
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
    <div id="successDeleteToast" class="toast toast-danger align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-trash-alt me-2"></i>
                User successfully deleted!
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
    <div id="successCreateToast" class="toast toast-success align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $createToastMessage ?: 'Staff account created!'; ?>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
    <div id="errorEditToast" class="toast toast-danger align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php echo htmlspecialchars($editErrorMessage ?: 'Update failed.'); ?>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<script>
var pendingModalId = null;
function handleEditClick(type, id) {
    pendingModalId = (type === 'staff' ? 'editModalStaff' : 'editModalUser') + id;
    var cm = document.getElementById('confirmAdminModal');
    if (cm) {
        var cmi = new bootstrap.Modal(cm);
        try { document.getElementById('confirmAdminForm').reset(); } catch(e) {}
        cmi.show();
    }
}

document.addEventListener("DOMContentLoaded", function() {
    var confirmForm = document.getElementById('confirmAdminForm');
    if (confirmForm) {
        confirmForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(confirmForm);
            fd.append('action', 'verify_admin_password');
            fetch('users.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res && res.ok) {
                        var cmEl = document.getElementById('confirmAdminModal');
                        if (cmEl) {
                            var cmInst = bootstrap.Modal.getInstance(cmEl);
                            if (cmInst) cmInst.hide();
                        }
                        if (pendingModalId) {
                            var targetEl = document.getElementById(pendingModalId);
                            if (targetEl) {
                                var editInst = new bootstrap.Modal(targetEl);
                                editInst.show();
                            }
                        }
                    } else {
                        var errToast = document.getElementById('errorEditToast');
                        if (errToast) {
                            var t = new bootstrap.Toast(errToast, { delay: 3500 });
                            t.show();
                        }
                    }
                })
                .catch(function() {
                    var errToast = document.getElementById('errorEditToast');
                    if (errToast) {
                        var t = new bootstrap.Toast(errToast, { delay: 3500 });
                        t.show();
                    }
                });
        });
    }
    <?php if ($showEditToast): ?>
        var toastElem = document.getElementById('successEditToast');
        if (toastElem) {
            var toast = new bootstrap.Toast(toastElem, { delay: 3500 });
            toast.show();
        }
        // Hide all edit modals
        <?php
        $staffs->data_seek(0);
        while ($staff = $staffs->fetch_assoc()) {
            echo "var m1 = document.getElementById('editModalStaff{$staff['user_id']}');";
            echo "if (m1) { var i1 = bootstrap.Modal.getInstance(m1); if (i1) i1.hide(); }";
        }
        $users->data_seek(0);
        while ($user = $users->fetch_assoc()) {
            echo "var m2 = document.getElementById('editModalUser{$user['user_id']}');";
            echo "if (m2) { var i2 = bootstrap.Modal.getInstance(m2); if (i2) i2.hide(); }";
        }
        ?>
    <?php endif; ?>
    <?php if ($showEditErrorToast): ?>
        var errToast = document.getElementById('errorEditToast');
        if (errToast) {
            var t = new bootstrap.Toast(errToast, { delay: 3500 });
            t.show();
        }
    <?php endif; ?>
    <?php if ($showDeleteToast): ?>
        var toastElem2 = document.getElementById('successDeleteToast');
        if (toastElem2) {
            var toast2 = new bootstrap.Toast(toastElem2, { delay: 3500 });
            toast2.show();
        }
        // Hide all delete modals
        <?php
        $staffs->data_seek(0);
        while ($staff = $staffs->fetch_assoc()) {
            echo "var dm1 = document.getElementById('deleteModalStaff{$staff['user_id']}');";
            echo "if (dm1) { var di1 = bootstrap.Modal.getInstance(dm1); if (di1) di1.hide(); }";
        }
        $users->data_seek(0);
        while ($user = $users->fetch_assoc()) {
            echo "var dm2 = document.getElementById('deleteModalUser{$user['user_id']}');";
            echo "if (dm2) { var di2 = bootstrap.Modal.getInstance(dm2); if (di2) di2.hide(); }";
        }
        ?>
    <?php endif; ?>
    <?php if ($showCreateToast): ?>
        var toastElem3 = document.getElementById('successCreateToast');
        if (toastElem3) {
            var toast3 = new bootstrap.Toast(toastElem3, { delay: 3500 });
            toast3.show();
        }
        var csModal = document.getElementById('createStaffModal');
        if (csModal) { var csInst = bootstrap.Modal.getInstance(csModal); if (csInst) csInst.hide(); }
    <?php endif; ?>
});
</script>

<?php include '../views/handler.php'; ?>