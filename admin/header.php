<?php

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../views/header.php");
    exit();
}

// Use an inline data URI as a default avatar to prevent 404 console errors when ../images/default-avatar.png is missing.
// This is a tiny 1x1 transparent GIF data URI — it's guaranteed to exist and will stop repeated network 404s.
// If you prefer a visible placeholder, replace this with a data URI for a small SVG or PNG.
$defaultAvatar = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==';

// Load current user info from DB (username, email, role, avatar) using session user_id
$currentUser = [
    'username' => $_SESSION['username'] ?? 'admin',
    'email' => $_SESSION['email'] ?? 'admin@carevet.local',
    'role' => $_SESSION['role'] ?? 'admin',
    // default avatar path (used when DB/avatar not available)
    'avatar' => $defaultAvatar
];

if (isset($conn) && $conn) {
    $stmtUser = $conn->prepare("SELECT username, email, role, avatar FROM users WHERE user_id = ? LIMIT 1");
    if ($stmtUser) {
        $stmtUser->bind_param("i", $_SESSION['user_id']);
        if ($stmtUser->execute()) {
            $res = $stmtUser->get_result();
            if ($res && $res->num_rows > 0) {
                $rowUser = $res->fetch_assoc();
                if (!empty($rowUser['username'])) $currentUser['username'] = $rowUser['username'];
                if (!empty($rowUser['email'])) $currentUser['email'] = $rowUser['email'];
                if (!empty($rowUser['role'])) $currentUser['role'] = $rowUser['role'];
                // Use avatar if present and non-empty; otherwise keep default
                if (!empty($rowUser['avatar'])) {
                    $currentUser['avatar'] = $rowUser['avatar'];
                }
            }
            if ($res) $res->free();
        }
        $stmtUser->close();
    }
}

$showToast = false;
$toastType = '';
$toastMessage = '';

function truncate_message($text, $max = 60) {
    if (!is_string($text)) return $text;
    if ($max <= 3) return mb_substr($text, 0, $max); // defensive
    if (mb_strlen($text) <= $max) return $text;
    return mb_substr($text, 0, $max - 3) . '...';
}

if (isset($_POST['create_reminder'])) {
    $user_id = (int) ($_POST['user_id'] ?? 0);
    $reminder_type = trim($_POST['reminder_type'] ?? '');
    $reminder_date = $_POST['reminder_date'] ?? '';
    // Limit description to 40 characters max (UI enforces maxlength=40 too)
    $description = mb_substr(trim($_POST['description'] ?? ''), 0, 40);
    $is_recurring = isset($_POST['is_recurring']) ? 1 : 0;
    $recurring_interval = $_POST['recurring_interval'] ?? null;

    // Build notification message
    $message = "Reminder: $reminder_type";
    if (!empty($description)) {
        $message .= " - $description";
    }
    if ($is_recurring && $recurring_interval) {
        $message .= " (Recurring: " . ucfirst($recurring_interval) . ")";
    }

    // Insert into notifications table
    if (isset($conn) && $conn) {
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, message, related_id, is_read, created_at) VALUES (?, ?, ?, NULL, 0, NOW())");
        $notif_type = 'reminder';
        if ($stmt) {
            $stmt->bind_param("iss", $user_id, $notif_type, $message);
            if ($stmt->execute()) {
                $showToast = true;
                $toastType = 'success';
                $toastMessage = 'Reminder notification created successfully!';
            } else {
                $showToast = true;
                $toastType = 'danger';
                $toastMessage = 'Error creating reminder notification. Please try again.';
            }
            $stmt->close();
        } else {
            $showToast = true;
            $toastType = 'danger';
            $toastMessage = 'Database error. Please try again later.';
        }
    } else {
        $showToast = true;
        $toastType = 'danger';
        $toastMessage = 'Database connection not available.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard - Care Vet Center System</title>
    <link rel="icon" type="image/svg+xml" href="../images/paw-solid-full.svg">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Poppins', sans-serif; }

        .sidebar {
            min-height: 100vh;
            background: #4e73df;
            color: white;
        }
        .sidebar .nav-link {
            color: rgba(255,255,255,.8);
            padding: 1rem;
            transition: all 0.3s;
        }
        .sidebar .nav-link:hover {
            color: white;
            background: rgba(255,255,255,.1);
        }
        .sidebar .nav-link.active {
            color: white;
            background: rgba(255,255,255,.2);
        }

        .topbar {
            background: white;
            box-shadow: 0 .15rem 1.75rem 0 rgba(58,59,69,.15);
            position: relative;
            z-index: 1050;
        }

        /* Make modal overlay appear above header and toast */
        .modal-backdrop {
            z-index: 2090 !important;
        }
        .modal {
            z-index: 2100 !important;
        }

        /* Toast container should be above the header but below the modal */
        .toast-container.position-absolute {
            z-index: 2060 !important;
        }

        .dropdown-menu {
            box-shadow: 0 .15rem 1.75rem 0 rgba(58,59,69,.15);
        }
        .notification-item {
            transition: background-color 0.2s ease;
            border: none;
            padding: 10px 15px;
        }
        .notification-item:hover {
            background-color: rgba(78,115,223,0.1);
            text-decoration: none;
        }
        .notification-item.unread {
            background-color: rgba(78,115,223,0.05);
        }
        .notification-item.read {
            opacity: 0.8;
        }
        .notification-item .badge {
            font-size: 0.7rem;
        }

        /* Toast appearance (kept as-is) */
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
        .toast-body i {
            font-size: 1.3rem;
            vertical-align: middle;
        }

        /* User dropdown styles (compact card) */
        .user-dropdown {
            width: 320px;
            border-radius: 12px;
            overflow: hidden;
            z-index: 3000 !important; /* dropdown menu itself above header */
        }
        .user-dropdown .user-card {
            background: linear-gradient(90deg, rgba(78,115,223,0.06), rgba(33,150,243,0.03));
            padding: 14px;
        }
        .user-avatar {
            width: 56px;
            height: 56px;
            object-fit: cover;
            border-radius: 50%;
            box-shadow: 0 6px 18px rgba(0,0,0,0.08);
            border: 2px solid rgba(255,255,255,0.85);
            background: #fff;
        }
        .user-name {
            font-weight: 600;
            font-size: 0.95rem;
            margin-bottom: 2px;
        }
        .user-email {
            font-size: 0.82rem;
            color: #6c757d;
        }
        .user-role-badge {
            font-size: 0.70rem;
            text-transform: capitalize;
        }
        .user-dropdown .dropdown-item {
            border-radius: 8px;
            transition: background .15s ease, transform .08s ease;
        }
        .user-dropdown .dropdown-item:hover {
            background: rgba(0,0,0,0.03);
            transform: translateY(-1px);
        }
        .user-dropdown .action-row {
            padding: 10px 14px 14px 14px;
        }
        .user-dropdown .btn-logout {
            background: linear-gradient(90deg,#dc3545,#c82333);
            border: none;
            color: #fff;
        }
        .user-dropdown .btn-logout:hover {
            opacity: 0.95;
        }

        /* small avatar button */
        .profile-toggle-btn {
            width: 40px;
            height: 40px;
            padding: 0;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            border: none;
            background: transparent;
        }
        .profile-toggle-btn img {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            object-fit: cover;
            display: block;
        }

        /* Modal theme and spinner styles for logout confirmation */
        .modal-header.theme-primary {
            background: linear-gradient(90deg, #4e73df, #2e59d9);
            color: #fff;
            border-bottom: none;
        }
        .btn-logout-confirm {
            background: linear-gradient(90deg,#dc3545,#c82333);
            border: none;
            color: #fff;
        }
        .btn-logout-confirm .spinner-border {
            width: 1rem;
            height: 1rem;
            margin-right: 0.5rem;
            vertical-align: text-bottom;
        }

        @media (max-width: 575px) {
            .user-dropdown { width: 100%; }
        }

        /* Small avatar preview next to user select */
        .user-select-preview {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #e9ecef;
            background: #fff;
        }
    </style>
</head>
<body>

<!-- Toast for reminder creation -->
<div class="position-fixed top-0 end-0 p-3" style="z-index: 2060;">
    <div id="reminderToast" class="toast toast-<?php echo htmlspecialchars($toastType); ?> align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true" <?php if(!$showToast) echo 'style="display:none"'; ?>>
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas fa-<?php echo $toastType === 'success' ? 'check-circle' : 'exclamation-circle'; ?> me-2"></i>
                <?php echo htmlspecialchars($toastMessage); ?>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<div class="container-fluid">
    <div class="row">
        <div class="col-md-3 col-lg-2 sidebar px-0 position-fixed">
            <div class="mt-3 flex-column">
                <a class="navbar-brand fs-5 text-center text-white p-4" href="dashboard.php">
                    <i class="fas fa-paw me-2"></i>Admin Panel
                </a>
                <hr class="mx-3 bg-white">
                <ul class="nav flex-column">
                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php">
                            <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="users.php">
                            <i class="fas fa-users me-2"></i>Users
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="pets.php">
                            <i class="fas fa-paw me-2"></i>Pets
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="appointments.php">
                            <i class="fas fa-calendar me-2"></i>Appointments
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="medical_records.php">
                            <i class="fas fa-notes-medical me-2"></i>Medical Records
                        </a>
                    </li>
                     <li class="nav-item">
                        <a class="nav-link" href="medicine.php">
                            <i class="fas fa-tablets me-2"></i>Pet Pharmacy
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="billing.php">
                            <i class="fas fa-money-bill me-2"></i>Billing
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="analytic.php">
                            <i class="fas fa-chart-pie me-2"></i>Billing Analytic
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="vaccinations.php">
                            <i class="fas fa-syringe me-2"></i>Vaccinations
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="messages.php">
                            <i class="fas fa-comments me-2"></i>Messages
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <div class="col-md-9 col-lg-10 ms-auto">
            <nav class="navbar navbar-expand navbar-light topbar mb-4 px-4">
                <div class="ms-auto d-flex align-items-center">
                    <button class="btn btn-primary me-3" data-bs-toggle="modal" data-bs-target="#createReminderModal">
                        <i class="fas fa-plus me-2"></i>Create Reminder
                    </button>

                    <!-- Notification Dropdown -->
                    <div class="dropdown me-3">
                        <button class="btn btn-light position-relative" type="button" id="notificationDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fas fa-bell" style="font-size: 1.5rem; color: #2196f3;"></i>
                            <?php
                            if (isset($conn) && $conn) {
                                $stmt = $conn->prepare("SELECT COUNT(*) as unread_count FROM notifications WHERE user_id = ? AND is_read = FALSE");
                                if ($stmt) {
                                    $stmt->bind_param("i", $_SESSION['user_id']);
                                    $stmt->execute();
                                    $unread_result = $stmt->get_result()->fetch_assoc();
                                    $unread_count = $unread_result['unread_count'] ?? 0;
                                    $stmt->close();
                                } else {
                                    $unread_count = 0;
                                }
                            } else {
                                $unread_count = 0;
                            }
                            ?>
                            <?php if ($unread_count > 0): ?>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="notificationBadge">
                                    <?php echo (int)$unread_count; ?>
                                </span>
                            <?php endif; ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="notificationDropdown" style="min-width: 350px; max-height: 320px; overflow-y: auto; overscroll-behavior: contain; z-index: 3000;">
                            <li class="dropdown-header fw-bold">Notifications</li>
                            <?php
                            $notifications = [];
                            if (isset($conn) && $conn) {
                                $stmt = $conn->prepare("
                                    SELECT notification_id, type, message, related_id, is_read, created_at
                                    FROM notifications
                                    WHERE user_id = ?
                                    ORDER BY created_at DESC
                                    LIMIT 5
                                ");
                                if ($stmt) {
                                    $stmt->bind_param("i", $_SESSION['user_id']);
                                    $stmt->execute();
                                    $notifications_result = $stmt->get_result();
                                    while ($row = $notifications_result->fetch_assoc()) {
                                        $notifications[] = $row;
                                    }
                                    $notifications_result->free();
                                    $stmt->close();
                                }
                            }
                            if (count($notifications) === 0): ?>
                                <li><span class="dropdown-item-text text-muted">No new notifications</span></li>
                            <?php else: ?>
                                <?php foreach ($notifications as $note): ?>
                                    <?php
                                        $targetUrl = '#';
                                        switch ($note['type']) {
                                            case 'pet': $targetUrl = 'pets.php'; break;
                                            case 'appointment': $targetUrl = 'appointments.php'; break;
                                            case 'settings': $targetUrl = 'settings.php'; break;
                                            case 'vaccination': $targetUrl = 'vaccinations.php'; break;
                                            case 'message': $targetUrl = 'messages.php'; break;
                                            case 'reminder': $targetUrl = '#'; break;
                                            default: $targetUrl = '#';
                                        }

                                        // Prepare truncated message for the bell dropdown (max 70 visible characters)
                                        $displayMessage = truncate_message($note['message'], 60);
                                    ?>
                                    <li>
                                        <a href="<?php echo htmlspecialchars($targetUrl); ?>" class="dropdown-item notification-item <?php echo $note['is_read'] ? 'read' : 'unread'; ?>"
                                           data-notification-id="<?php echo (int)$note['notification_id']; ?>"
                                           data-type="<?php echo htmlspecialchars($note['type']); ?>"
                                           data-related-id="<?php echo htmlspecialchars($note['related_id']); ?>">
                                            <div class="d-flex align-items-start">
                                                <div class="flex-shrink-0 me-2">
                                                    <?php if ($note['type'] === 'pet'): ?>
                                                        <i class="fas fa-paw text-primary"></i>
                                                    <?php elseif ($note['type'] === 'appointment'): ?>
                                                        <i class="fas fa-calendar text-info"></i>
                                                    <?php elseif ($note['type'] === 'settings'): ?>
                                                        <i class="fas fa-user-cog text-primary"></i>
                                                    <?php elseif ($note['type'] === 'vaccination'): ?>
                                                        <i class="fas fa-syringe text-warning"></i>
                                                    <?php elseif ($note['type'] === 'message'): ?>
                                                        <i class="fas fa-envelope text-secondary"></i>
                                                    <?php elseif ($note['type'] === 'reminder'): ?>
                                                        <i class="fas fa-bell text-info"></i>
                                                    <?php else: ?>
                                                        <i class="fas fa-info-circle text-muted"></i>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <div class="<?php echo $note['is_read'] ? 'text-muted' : 'fw-bold'; ?>">
                                                        <?php echo htmlspecialchars($displayMessage); ?>
                                                    </div>
                                                    <small class="text-muted"><?php echo date('M d, Y H:i', strtotime($note['created_at'])); ?></small>
                                                </div>
                                                <?php if (!$note['is_read']): ?>
                                                    <div class="flex-shrink-0 ms-2">
                                                        <span class="badge bg-primary rounded-pill">New</span>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-center" href="notifications.php">See all</a></li>
                        </ul>
                    </div>

                    <!-- Profile icon only (click to open dropdown) -->
                    <div class="dropdown">
                        <button
                            class="profile-toggle-btn dropdown-toggle"
                            id="userDropdownBtn"
                            type="button"
                            data-bs-toggle="dropdown"
                            aria-expanded="false"
                            aria-haspopup="true"
                            title="<?php echo htmlspecialchars($currentUser['username']); ?>">
                            <img src="<?php echo htmlspecialchars($currentUser['avatar']); ?>" alt="profile" onerror="this.onerror=null; this.src='<?php echo $defaultAvatar; ?>'">
                        </button>

                        <div class="dropdown-menu dropdown-menu-end user-dropdown shadow" aria-labelledby="userDropdownBtn">
                            <div class="user-card d-flex align-items-center p-3">
                                <img src="<?php echo htmlspecialchars($currentUser['avatar']); ?>" alt="avatar" class="user-avatar me-3" onerror="this.onerror=null; this.src='<?php echo $defaultAvatar; ?>'">
                                <div class="flex-grow-1">
                                    <div class="user-name"><?php echo htmlspecialchars($currentUser['username']); ?></div>
                                    <div class="user-email"><?php echo htmlspecialchars($currentUser['email']); ?></div>
                                    <div class="mt-1">
                                        <span class="badge bg-info user-role-badge"><?php echo htmlspecialchars($currentUser['role']); ?></span>
                                    </div>
                                </div>
                            </div>

                            <div class="px-3">
                                <hr class="my-2">
                                <a class="dropdown-item d-flex align-items-center mb-1" href="profile.php">
                                    <i class="fas fa-user me-2 text-primary"></i>
                                    <div>
                                        <div class="small-action">Profile</div>
                                        <small class="text-muted">Manage personal info</small>
                                    </div>
                                </a>
                                <a class="dropdown-item d-flex align-items-center mb-1" href="settings.php">
                                    <i class="fas fa-cog me-2 text-secondary"></i>
                                    <div>
                                        <div class="small-action">Settings</div>
                                        <small class="text-muted">Preferences & account</small>
                                    </div>
                                </a>

                                <div class="action-row d-flex gap-2">
                                    <a class="btn btn-logout btn-sm flex-fill" href="../logout.php" id="logoutBtn">
                                        <i class="fas fa-sign-out-alt me-1"></i>Logout
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>


                </div>
            </nav>

<div class="modal fade" id="createReminderModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered"> <!-- centered to avoid header overlap -->
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create Reminder</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">User Type</label>
                        <select class="form-select" name="recipient_type" id="recipientType" required>
                            <option value="user" selected>User</option>
                            <option value="staff">Staff</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Select Recipient</label>
                        <div class="d-flex align-items-center mb-2">
                            <img id="userSelectAvatar" src="<?php echo $defaultAvatar; ?>" alt="avatar preview" class="user-select-preview" onerror="this.onerror=null; this.src='<?php echo $defaultAvatar; ?>'">
                            <small class="ms-2 text-muted">Selected User's avatar</small>
                        </div>
                        <select class="form-select" name="user_id" id="userSelect" required data-visible-count="5">
                            <option value="">Choose a User</option>
                            <?php
                            if (isset($conn) && $conn) {
                                // Load Users
                                $stmtUsers = $conn->prepare("SELECT user_id, username, avatar FROM users WHERE role = 'user' ORDER BY username ASC");
                                if ($stmtUsers) {
                                    $stmtUsers->execute();
                                    $users = $stmtUsers->get_result();
                                    while ($user = $users->fetch_assoc()):
                                        $avatarPath = !empty($user['avatar']) ? $user['avatar'] : $defaultAvatar;
                            ?>
                            <option value="<?php echo (int)$user['user_id']; ?>" data-role="user" data-avatar="<?php echo htmlspecialchars($avatarPath); ?>">
                                <?php echo htmlspecialchars($user['username']); ?>
                            </option>
                            <?php
                                    endwhile;
                                    $users->free();
                                    $stmtUsers->close();
                                }
                                // Load Staff
                                $stmtStaff = $conn->prepare("SELECT user_id, username, avatar FROM users WHERE role = 'staff' ORDER BY username ASC");
                                if ($stmtStaff) {
                                    $stmtStaff->execute();
                                    $staffs = $stmtStaff->get_result();
                                    while ($staff = $staffs->fetch_assoc()):
                                        $avatarPath = !empty($staff['avatar']) ? $staff['avatar'] : $defaultAvatar;
                            ?>
                            <option value="<?php echo (int)$staff['user_id']; ?>" data-role="staff" data-avatar="<?php echo htmlspecialchars($avatarPath); ?>">
                                <?php echo htmlspecialchars($staff['username']); ?>
                            </option>
                            <?php
                                    endwhile;
                                    $staffs->free();
                                    $stmtStaff->close();
                                }
                            }
                            ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reminder Type</label>
                        <select class="form-select" name="reminder_type" required>
                            <option value="">Select reminder type</option>
                            <option value="Vaccination">Vaccination Due</option>
                            <option value="Checkup">Regular Checkup</option>
                            <option value="Medication">Medication</option>
                            <option value="Grooming">Grooming</option>
                            <option value="Deworming">Deworming</option>
                            <option value="Diet">Diet Change</option>
                            <option value="Exercise">Exercise Schedule</option>
                            <option value="Training">Training Session</option>
                            <option value="Insurance">Insurance Renewal</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Date & Time</label>
                        <input type="datetime-local" class="form-control" name="reminder_date" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="3" maxlength="40" required></textarea>
                        <small class="form-text text-muted">Maximum 40 characters only.</small>
                    </div>
                    <div class="mb-3" id="recurringCheckboxDiv">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_recurring" id="isRecurring">
                            <label class="form-check-label" for="isRecurring">
                                Recurring Reminder
                            </label>
                        </div>
                    </div>
                    <div class="mb-3" id="recurringIntervalDiv" style="display: none;">
                        <label class="form-label">Recurring Interval</label>
                        <select class="form-select" name="recurring_interval">
                            <option value="daily">Daily</option>
                            <option value="weekly">Weekly</option>
                            <option value="monthly">Monthly</option>
                            <option value="yearly">Yearly</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" name="create_reminder" class="btn btn-primary">Create Reminder</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Logout confirmation modal (centered) -->
<div class="modal fade" id="logoutConfirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header theme-primary">
        <h5 class="modal-title"><i class="fas fa-sign-out-alt me-2"></i>Confirm Logout</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="mb-0">Are you sure you want to logout?</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal" id="logoutCancelBtn">Cancel</button>
        <button type="button" class="btn btn-logout-confirm" id="logoutConfirmBtn" data-logout-url="../logout.php">
            <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
            <span class="btn-text">Logout</span>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Bootstrap + JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('isRecurring')?.addEventListener('change', function() {
    document.getElementById('recurringIntervalDiv').style.display = this.checked ? 'block' : 'none';
});

document.addEventListener('DOMContentLoaded', function() {
    // Show toast if created (server-side flag)
    <?php if ($showToast): ?>
        (function() {
            var toastElem = document.getElementById('reminderToast');
            if (toastElem) {
                toastElem.style.display = "";
                // Update ARIA text if needed
                // Use bootstrap's Toast API to show
                var bsToast = new bootstrap.Toast(toastElem, { delay: 3500 });
                bsToast.show();
            }
            // Hide the create modal in case it was open
            var createModalEl = document.getElementById('createReminderModal');
            if (createModalEl) {
                try {
                    var modalInstance = bootstrap.Modal.getInstance(createModalEl);
                    if (modalInstance) modalInstance.hide();
                } catch (e) {
                    // ignore
                }
            }
        })();
    <?php endif; ?>

    // Initialize & reliably toggle the notification dropdown (fixes unclickable bell)
    const notificationDropdownBtn = document.getElementById('notificationDropdown');
    if (notificationDropdownBtn && typeof bootstrap !== 'undefined') {
        // Use existing instance if present, otherwise create one with fixed popper strategy to avoid clipping
        let notifDropdown = bootstrap.Dropdown.getInstance(notificationDropdownBtn);
        if (!notifDropdown) {
            notifDropdown = new bootstrap.Dropdown(notificationDropdownBtn, { popperConfig: { strategy: 'fixed' } });
        }
        // Force toggle on click to avoid event conflicts and ensure responsiveness even when other UI overlays exist.
        // Also keep event passive false so we can preventDefault
        notificationDropdownBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            notifDropdown.toggle();
        }, { passive: false });
    }

    // Notification click handling (mark read)
    const notificationItems = document.querySelectorAll('.notification-item');
    notificationItems.forEach(function(item) {
        item.addEventListener('click', function(e) {
            e.preventDefault();
            const notificationId = this.getAttribute('data-notification-id');
            const type = this.getAttribute('data-type');
            const relatedId = this.getAttribute('data-related-id');
            const targetHref = this.getAttribute('href') || '#';
            fetch('mark_notification_read.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'notification_id=' + encodeURIComponent(notificationId)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const badge = document.getElementById('notificationBadge');
                    if (badge) {
                        if (data.unread_count > 0) {
                            badge.textContent = data.unread_count;
                        } else {
                            // remove badge entirely so it doesn't occupy space
                            badge.remove();
                        }
                    }
                    this.classList.remove('unread');
                    this.classList.add('read');
                    const boldElement = this.querySelector('.fw-bold');
                    if (boldElement) {
                        boldElement.classList.remove('fw-bold');
                        boldElement.classList.add('text-muted');
                    }
                    const newBadge = this.querySelector('.badge');
                    if (newBadge) {
                        newBadge.remove();
                    }
                    setTimeout(() => {
                        let targetUrl = targetHref;
                        if (!targetUrl || targetUrl === '#') {
                            switch(type) {
                                case 'pet': targetUrl = 'pets.php'; break;
                                case 'appointment': targetUrl = 'appointments.php'; break;
                                case 'settings': targetUrl = 'settings.php'; break;
                                case 'vaccination': targetUrl = 'vaccinations.php'; break;
                                case 'message': targetUrl = 'messages.php'; break;
                                case 'reminder': targetUrl = '#'; break;
                                default: targetUrl = '#';
                            }
                        }
                        if (targetUrl && targetUrl !== '#') window.location.href = targetUrl;
                    }, 200);
                }
            })
            .catch(error => {
                console.error('Error:', error);
            });
        });
    });

    // LOGOUT: show confirmation modal and loading state
    const logoutBtn = document.getElementById('logoutBtn'); // anchor in dropdown
    const logoutModalEl = document.getElementById('logoutConfirmModal');
    const logoutConfirmBtn = document.getElementById('logoutConfirmBtn');
    const logoutCancelBtn = document.getElementById('logoutCancelBtn');
    let bsLogoutModal = null;
    if (logoutModalEl && typeof bootstrap !== 'undefined') bsLogoutModal = new bootstrap.Modal(logoutModalEl);

    if (logoutBtn) {
        logoutBtn.addEventListener('click', function(e) {
            // Prevent immediate navigation and show confirmation modal
            e.preventDefault();
            const href = this.getAttribute('href') || '../logout.php';
            if (logoutConfirmBtn) logoutConfirmBtn.setAttribute('data-logout-url', href);
            if (bsLogoutModal) bsLogoutModal.show();
        });
    }

    if (logoutConfirmBtn) {
        logoutConfirmBtn.addEventListener('click', function() {
            const btn = this;
            const logoutUrl = btn.getAttribute('data-logout-url') || '../logout.php';
            const spinner = btn.querySelector('.spinner-border');
            const text = btn.querySelector('.btn-text');

            // Show inline spinner and change text (loading state)
            if (spinner && text) {
                spinner.classList.remove('d-none');
                text.textContent = 'Logging out...';
            } else {
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Logging out...';
            }

            // Disable confirm and cancel to prevent double-clicks
            btn.disabled = true;
            if (logoutCancelBtn) logoutCancelBtn.disabled = true;

            // Keep the modal visible during the loading period.
            // After loading completes, hide the modal, then redirect.
            var loadingDuration = 800; // milliseconds (adjust as needed)
            setTimeout(function() {
                try { if (bsLogoutModal) bsLogoutModal.hide(); } catch (e) {}
                setTimeout(function() {
                    window.location.href = logoutUrl;
                }, 300);
            }, loadingDuration);
        });
    }

    // Fallback: ensure dropdown toggle works even if some JS error prevents data-bs initialization
    try {
        var userBtn = document.getElementById('userDropdownBtn');
        if (userBtn && typeof bootstrap !== 'undefined' && bootstrap.Dropdown) {
            userBtn.addEventListener('click', function (ev) {
                var inst = bootstrap.Dropdown.getOrCreateInstance(userBtn);
                var expanded = userBtn.getAttribute('aria-expanded') === 'true';
                if (!expanded) inst.show();
            });
        }
    } catch (e) {
        console.warn('Dropdown fallback setup error', e);
    }

    // Update recipient filtering and avatar preview inside the Create Reminder modal
    (function() {
        const userSelect = document.getElementById('userSelect');
        const recipientType = document.getElementById('recipientType');
        const avatarPreview = document.getElementById('userSelectAvatar');
        const defaultAvatar = '<?php echo $defaultAvatar; ?>';

        function setPreview(src) {
            if (!avatarPreview) return;
            avatarPreview.src = src || defaultAvatar;
        }

        function filterRecipientOptions(role) {
            if (!userSelect) return;
            let firstVisibleOpt = null;
            for (let i = 0; i < userSelect.options.length; i++) {
                const opt = userSelect.options[i];
                if (!opt.value) { // keep placeholder visible
                    opt.hidden = false;
                    continue;
                }
                const optRole = opt.getAttribute('data-role') || 'user';
                const visible = optRole === role;
                opt.hidden = !visible;
                if (visible && !firstVisibleOpt) firstVisibleOpt = opt;
            }
            // Reset selection to placeholder and update preview
            userSelect.value = '';
            const av = firstVisibleOpt ? (firstVisibleOpt.getAttribute('data-avatar') || defaultAvatar) : defaultAvatar;
            setPreview(av);
        }

        if (userSelect) {
            // initialize based on current recipient type
            const roleInit = recipientType ? recipientType.value : 'user';
            filterRecipientOptions(roleInit);

            userSelect.addEventListener('change', function() {
                const selected = this.options[this.selectedIndex];
                const av = (selected && selected.getAttribute('data-avatar')) ? selected.getAttribute('data-avatar') : defaultAvatar;
                setPreview(av);
            });
        } else {
            // ensure preview uses default if select not present
            if (avatarPreview) avatarPreview.src = defaultAvatar;
        }

        if (recipientType) {
            recipientType.addEventListener('change', function() {
                filterRecipientOptions(this.value);
            });
        }

        // Limit visible options to a small set and enable scrolling
        const visibleCount = parseInt((userSelect && userSelect.getAttribute('data-visible-count')) || '5', 10);
        function expandSelect() {
            if (!userSelect) return;
            userSelect.setAttribute('size', String(visibleCount));
            userSelect.classList.add('select-expanded');
        }
        function collapseSelect() {
            if (!userSelect) return;
            userSelect.removeAttribute('size');
            userSelect.classList.remove('select-expanded');
        }
        if (userSelect) {
            userSelect.addEventListener('focus', expandSelect);
            userSelect.addEventListener('mousedown', expandSelect);
            userSelect.addEventListener('blur', collapseSelect);
            userSelect.addEventListener('change', collapseSelect);
            userSelect.addEventListener('keydown', function(e){ if (e.key === 'Escape') collapseSelect(); });
        }

        // Ensure preview falls back to default on load error
        if (avatarPreview) {
            avatarPreview.addEventListener('error', function() {
                this.onerror = null;
                this.src = defaultAvatar;
            });
        }
    })();
});
</script>
</body>
</html>