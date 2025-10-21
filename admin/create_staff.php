<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../views/header.php");
    exit();
}

$showToast = false;
$toastType = '';
$toastMessage = '';
$error = '';

// Ensure users.role includes 'staff'
function ensureStaffRole($conn) {
    $stmt = $conn->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'");
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    if ($res) {
        $type = $res['COLUMN_TYPE']; // e.g., enum('admin','user')
        if (strpos($type, "'staff'") === false) {
            // Modify enum to include 'staff'
            $conn->query("ALTER TABLE users MODIFY role ENUM('admin','user','staff') DEFAULT 'user'");
        }
    }
}

ensureStaffRole($conn);

if (isset($_POST['create_staff'])) {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');

    // Basic validations
    if ($username === '' || strlen($username) < 3) {
        $error = 'Username must be at least 3 characters.';
        goto render_page;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please provide a valid email address.';
        goto render_page;
    }
    if (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
        goto render_page;
    }
    if ($password !== $confirm_password) {
        $error = 'Passwords do not match.';
        goto render_page;
    }

    // Unique checks
    $stmt = $conn->prepare("SELECT user_id FROM users WHERE username = ? OR email = ? LIMIT 1");
    $stmt->bind_param('ss', $username, $email);
    $stmt->execute();
    $exists = $stmt->get_result()->num_rows > 0;
    if ($exists) {
        $error = 'Username or email already exists.';
        goto render_page;
    }

    $hashed = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (username, password, email, role) VALUES (?, ?, ?, 'staff')");
    $stmt->bind_param('sss', $username, $hashed, $email);

    if ($stmt->execute()) {
        $showToast = true;
        $toastType = 'success';
        $toastMessage = 'Staff account created successfully!';
    } else {
        $error = 'Error creating staff account. Please try again.';
    }
}

render_page:
include 'header.php';
?>

<div class="container-fluid px-4">
    <h1 class="mt-4">Create Staff Account</h1>
    <ol class="breadcrumb mb-4">
        <li class="breadcrumb-item active">Add new staff to the system</li>
    </ol>

    <div class="row">
        <div class="col-xl-6 col-lg-7">
            <div class="card mb-4" style="border:none; border-radius:15px; box-shadow:0 4px 20px rgba(0,0,0,0.1);">
                <div class="card-header" style="border-radius:15px 15px 0 0; background:linear-gradient(45deg, #4e73df, #2e59d9); color:white;">
                    <i class="fas fa-user-tie me-2"></i>Staff Details
                </div>
                <div class="card-body">
                    <?php if ($error): ?>
                        <div class="alert alert-danger" role="alert">
                            <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?>
                        </div>
                    <?php endif; ?>
                    <form method="POST">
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
                        <div class="d-flex justify-content-end">
                            <button type="submit" name="create_staff" class="btn btn-primary">
                                <i class="fas fa-plus me-2"></i>Create Staff
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Toast for staff creation -->
<div class="position-fixed top-0 end-0 p-3" style="z-index: 1200;">
    <div id="staffCreateToast" class="toast toast-<?php echo $toastType; ?> align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true" <?php if(!$showToast) echo 'style="display:none"'; ?>>
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-<?php echo $toastType === 'success' ? 'check-circle' : 'exclamation-circle'; ?> me-2"></i>
                <?php echo $toastMessage; ?>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    <?php if ($showToast): ?>
    var toastElem = document.getElementById('staffCreateToast');
    if (toastElem) {
        toastElem.style.display = '';
        var toast = new bootstrap.Toast(toastElem, { delay: 3500 });
        toast.show();
    }
    <?php endif; ?>
});
</script>

<?php include '../views/handler.php'; ?>