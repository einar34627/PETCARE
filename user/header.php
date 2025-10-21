<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header("Location: ../views/header.php");
    exit();
}

// Database connection (needed to load user email/avatar)
require_once '../config/database.php';

// Build a small currentUser array from session (used by the profile dropdown).
// Load from DB when possible so email is always available.
$currentUser = [
    'username' => $_SESSION['username'] ?? 'user',
    'email'    => $_SESSION['email'] ?? '',
    'role'     => $_SESSION['role'] ?? 'user',
    // default avatar path (admin used default-avatar.png too)
    'avatar'   => '../images/default-avatar.png'
];

// If DB connection available, prefer DB-stored values (more reliable)
if (isset($conn) && $conn instanceof mysqli) {
    $stmtUser = $conn->prepare("SELECT username, email, role, avatar FROM users WHERE user_id = ? LIMIT 1");
    if ($stmtUser) {
        $uid = (int) ($_SESSION['user_id']);
        $stmtUser->bind_param("i", $uid);
        if ($stmtUser->execute()) {
            $res = $stmtUser->get_result();
            if ($res && $res->num_rows > 0) {
                $rowUser = $res->fetch_assoc();
                if (!empty($rowUser['username'])) $currentUser['username'] = $rowUser['username'];
                if (!empty($rowUser['email']))    $currentUser['email']    = $rowUser['email'];
                if (!empty($rowUser['role']))     $currentUser['role']     = $rowUser['role'];
                if (!empty($rowUser['avatar']))   $currentUser['avatar']   = $rowUser['avatar'];
            }
            if ($res) $res->free();
        }
        $stmtUser->close();
    }
}

// Ensure avatar fallback (so onerror can re-generate or show default)
if (empty($currentUser['avatar'])) {
    $currentUser['avatar'] = '../images/default-avatar.png';
}

/**
 * Truncate a UTF-8 string to $max visible characters.
 * If truncated, append "..." so total visible characters equal $max.
 * Safe for multibyte characters (uses mbstring).
 */
function truncate_message($text, $max = 60) {
    if (!is_string($text)) return $text;
    if ($max <= 3) return mb_substr($text, 0, $max);
    if (mb_strlen($text) <= $max) return $text;
    return mb_substr($text, 0, $max - 3) . '...';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Care Vet Center System - User Dashboard</title>
    <link rel="icon" type="image/svg+xml" href="../images/paw-solid-full.svg">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: #f8f9fc;
        }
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
        }
        .dropdown-menu {
            box-shadow: 0 .15rem 1.75rem 0 rgba(58,59,69,.15);
        }

        /* START: Profile dropdown (admin-style) CSS - applied to user header only */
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
        .user-dropdown {
            width: 320px;
            border-radius: 12px;
            overflow: hidden;
            z-index: 3000 !important;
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
        .user-dropdown .btn-logout:hover { opacity: 0.95; }

        /* Logout modal theme and spinner styles */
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
        /* END: Profile dropdown CSS */
    </style>
</head>
<body>

<div class="container-fluid">
    <div class="row">
        <div class="col-md-3 col-lg-2 sidebar px-0 position-fixed">
            <div class="d-flex flex-column">
                <a class="navbar-brand text-white p-4" href="dashboard.php">
                    <i class="fas fa-paw me-2"></i>Care Vet Center
                </a>
                <hr class="mx-3 bg-white">
                <ul class="nav flex-column">
                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php">
                            <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="pets.php">
                            <i class="fas fa-paw me-2"></i>My Pets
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
                        <a class="nav-link" href="vaccinations.php">
                            <i class="fas fa-syringe me-2"></i>Vaccinations
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="billing.php">
                           <i class="fas fa-money-bill me-2"></i>Billing
                        </a>
                    </li>            
                </ul>
            </div>
        </div>

        <div class="col-md-9 col-lg-10 ms-auto">
            <nav class="navbar navbar-expand navbar-light topbar mb-4 px-4">
                <div class="ms-auto d-flex align-items-center">
                    <!-- Notification Dropdown (unchanged) -->
                    <div class="dropdown me-3">
                        <button class="btn btn-light position-relative" type="button" id="notificationDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fas fa-bell" style="font-size: 1.5rem; color: #4e73df;"></i>
                            <?php 
                            // Get unread notification count
                            $unread_count = 0;
                            if (isset($conn) && $conn instanceof mysqli) {
                                $stmt = $conn->prepare("SELECT COUNT(*) as unread_count FROM notifications WHERE user_id = ? AND is_read = FALSE");
                                if ($stmt) {
                                    $uid = (int)$_SESSION['user_id'];
                                    $stmt->bind_param("i", $uid);
                                    $stmt->execute();
                                    $r = $stmt->get_result();
                                    if ($r) {
                                        $row = $r->fetch_assoc();
                                        $unread_count = (int)($row['unread_count'] ?? 0);
                                        $r->free();
                                    }
                                    $stmt->close();
                                }
                            }
                            ?>
                            <?php if ($unread_count > 0): ?>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="notificationBadge">
                                    <?php echo $unread_count; ?>
                                </span>
                            <?php endif; ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="notificationDropdown" style="min-width: 350px; max-height: 320px; overflow-y: auto; overscroll-behavior: contain; z-index: 2000;">
                            <li class="dropdown-header fw-bold">Notifications</li>
                            <?php 
                            // Fetch notifications
                            $stmt = $conn->prepare("
                                SELECT notification_id, type, message, related_id, is_read, created_at 
                                FROM notifications 
                                WHERE user_id = ? 
                                ORDER BY created_at DESC 
                                LIMIT 5
                            ");
                            if ($stmt) {
                                $uid = (int)$_SESSION['user_id'];
                                $stmt->bind_param("i", $uid);
                                $stmt->execute();
                                $notifications_result = $stmt->get_result();
                                $notifications = [];
                                while ($row = $notifications_result->fetch_assoc()) {
                                    $notifications[] = $row;
                                }
                                if ($notifications_result) $notifications_result->free();
                                $stmt->close();
                            } else {
                                $notifications = [];
                            }
                            ?>
                            <?php if (count($notifications) === 0): ?>
                                <li><span class="dropdown-item-text text-muted">No new notifications</span></li>
                            <?php else: ?>
                                <?php foreach ($notifications as $note): ?>
                                    <?php
                                        // Map notification type to target URLs
                                        $targetUrl = '#';
                                        $isSettingsByMessage = (stripos($note['message'], 'account information was updated by admin') !== false);
                                        switch ($note['type']) {
                                            case 'pet':
                                                $targetUrl = 'pets.php';
                                                break;
                                            case 'appointment':
                                                $targetUrl = 'appointments.php';
                                                break;
                                            case 'forum':
                                                $targetUrl = 'forum.php';
                                                break;
                                            case 'vaccination':
                                                $targetUrl = 'vaccinations.php';
                                                break;
                                            case 'message':
                                                $targetUrl = 'messages.php';
                                                break;
                                            case 'settings':
                                                $targetUrl = 'settings.php';
                                                break;
                                            default:
                                                $targetUrl = '#';
                                        }
                                        // Ensure settings redirect for admin-updated account messages
                                        if ($isSettingsByMessage) {
                                            $targetUrl = 'settings.php';
                                        }

                                        // Truncate message for bell dropdown to 70 characters (UTF-8 safe)
                                        $displayMessage = truncate_message($note['message'], 60);
                                    ?>
                                    <li>
                                        <a href="<?php echo htmlspecialchars($targetUrl); ?>" class="dropdown-item notification-item <?php echo $note['is_read'] ? 'read' : 'unread'; ?>" 
                                           data-notification-id="<?php echo (int)$note['notification_id']; ?>" 
                                           data-type="<?php echo htmlspecialchars($note['type']); ?>" 
                                           data-related-id="<?php echo htmlspecialchars($note['related_id']); ?>">
                                            <div class="d-flex align-items-start">
                                                <div class="flex-shrink-0">
                                                    <?php if ($note['type'] === 'pet'): ?>
                                                        <i class="fas fa-paw text-primary me-2"></i>
                                                    <?php elseif ($note['type'] === 'appointment'): ?>
                                                        <i class="fas fa-calendar text-info me-2"></i>
                                                    <?php elseif ($note['type'] === 'forum'): ?>
                                                        <i class="fas fa-comments text-success me-2"></i>
                                                    <?php elseif ($note['type'] === 'vaccination'): ?>
                                                        <i class="fas fa-syringe text-warning me-2"></i>
                                                    <?php elseif ($note['type'] === 'message'): ?>
                                                        <i class="fas fa-envelope text-secondary me-2"></i>
                                                    <?php elseif ($note['type'] === 'settings' || $isSettingsByMessage): ?>
                                                        <i class="fas fa-user-cog text-success me-2"></i>
                                                    <?php else: ?>
                                                        <i class="fas fa-info-circle text-muted me-2"></i>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <div class="<?php echo $note['is_read'] ? 'text-muted' : 'fw-bold'; ?>">
                                                        <?php echo htmlspecialchars($displayMessage); ?>
                                                    </div>
                                                    <small class="text-muted"><?php echo date('M d, Y H:i', strtotime($note['created_at'])); ?></small>
                                                </div>
                                                <?php if (!$note['is_read']): ?>
                                                    <div class="flex-shrink-0">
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
                    
                    <!-- REPLACED: admin-style profile dropdown (applied to user header only) -->
                    <div class="dropdown">
                        <button
                            class="profile-toggle-btn dropdown-toggle"
                            id="userDropdownBtn"
                            type="button"
                            data-bs-toggle="dropdown"
                            aria-expanded="false"
                            aria-haspopup="true"
                            title="<?php echo htmlspecialchars($currentUser['username']); ?>">
                            <img src="<?php echo htmlspecialchars($currentUser['avatar']); ?>" alt="profile" onerror="this.onerror=null; this.src='../images/default-avatar.png'">
                        </button>

                        <div class="dropdown-menu dropdown-menu-end user-dropdown shadow" aria-labelledby="userDropdownBtn">
                            <div class="user-card d-flex align-items-center p-3">
                                <img src="<?php echo htmlspecialchars($currentUser['avatar']); ?>" alt="avatar" class="user-avatar me-3" onerror="this.onerror=null; this.src='../images/default-avatar.png'">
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
                    <!-- END profile dropdown replacement -->
                </div>
            </nav>

<!-- Bootstrap JS (required for Toast and Dropdowns) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- Logout confirmation modal (inserted for profile behavior) -->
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

<script>
 // Check if Bootstrap is loaded
 console.log('Bootstrap loaded:', typeof bootstrap !== 'undefined' ? 'Yes' : 'No');

 // Notification handling + dropdown init
document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM loaded - initializing notification & user dropdowns');

    // Notification dropdown element
    const notificationDropdownBtn = document.getElementById('notificationDropdown');
    if (notificationDropdownBtn) {
        let notifDropdown = bootstrap.Dropdown.getInstance(notificationDropdownBtn);
        if (!notifDropdown) {
            notifDropdown = new bootstrap.Dropdown(notificationDropdownBtn, { popperConfig: { strategy: 'fixed' } });
        }
        // Force toggle to avoid event conflicts
        notificationDropdownBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            notifDropdown.toggle();
        });
    }

    // User dropdown init & toggle (admin-like)
    const userDropdownBtn = document.getElementById('userDropdownBtn');
    if (userDropdownBtn) {
        let userDropdown = bootstrap.Dropdown.getInstance(userDropdownBtn);
        if (!userDropdown) {
            userDropdown = new bootstrap.Dropdown(userDropdownBtn, { popperConfig: { strategy: 'fixed' } });
        }
        userDropdownBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            userDropdown.toggle();
        });
    }

    // Notification item click handling (mark read via AJAX)
    const notificationItems = document.querySelectorAll('.notification-item');
    notificationItems.forEach(function(item) {
        item.addEventListener('click', function(e) {
            e.preventDefault();
            const notificationId = this.getAttribute('data-notification-id');
            const type = this.getAttribute('data-type');
            let targetUrl = this.getAttribute('href') || '#';
            const textContent = (this.textContent || '').toLowerCase();
            const isSettingsByMessage = textContent.includes('account information was updated by admin');

            fetch('mark_notification_read.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'notification_id=' + encodeURIComponent(notificationId)
            })
            .then(response => response.json())
            .then(data => {
                if (data && data.success) {
                    const badge = document.getElementById('notificationBadge');
                    if (badge) {
                        if (data.unread_count > 0) badge.textContent = data.unread_count;
                        else badge.remove();
                    }

                    this.classList.remove('unread');
                    this.classList.add('read');

                    const boldText = this.querySelector('.fw-bold');
                    if (boldText) {
                        boldText.classList.remove('fw-bold');
                        boldText.classList.add('text-muted');
                    }
                    const smallBadge = this.querySelector('.badge');
                    if (smallBadge) smallBadge.remove();
                }

                // Compute final target URL regardless of mark-read success
                if (!targetUrl || targetUrl === '#') {
                    if (type === 'settings' || isSettingsByMessage) {
                        targetUrl = '/user/settings.php';
                    } else {
                        switch(type) {
                            case 'pet': targetUrl = 'pets.php'; break;
                            case 'appointment': targetUrl = 'appointments.php'; break;
                            case 'forum': targetUrl = 'forum.php'; break;
                            case 'vaccination': targetUrl = 'vaccinations.php'; break;
                            case 'message': targetUrl = 'messages.php'; break;
                            case 'settings': targetUrl = 'settings.php'; break;
                            default: targetUrl = '#'; break;
                        }
                    }
                } else if (isSettingsByMessage) {
                    // Force settings redirect when message indicates admin updated account
                    targetUrl = 'settings.php';
                }
            })
            .catch(error => {
                console.error('Error:', error);
            })
            .finally(() => {
                if (targetUrl && targetUrl !== '#') window.location.href = targetUrl;
            });
        });
    });

    // LOGOUT FLOW: intercept dropdown logout anchor, show modal, handle confirm with loading state
    const logoutBtn = document.getElementById('logoutBtn'); // anchor in dropdown
    const logoutModalEl = document.getElementById('logoutConfirmModal');
    const logoutConfirmBtn = document.getElementById('logoutConfirmBtn');
    const logoutCancelBtn = document.getElementById('logoutCancelBtn');
    let bsLogoutModal = null;
    if (logoutModalEl && typeof bootstrap !== 'undefined') bsLogoutModal = new bootstrap.Modal(logoutModalEl);

    if (logoutBtn) {
        logoutBtn.addEventListener('click', function(e) {
            // prevent immediate navigation and show the modal instead
            e.preventDefault();
            const href = this.getAttribute('href') || this.dataset.logoutUrl || '../logout.php';
            if (logoutConfirmBtn) logoutConfirmBtn.setAttribute('data-logout-url', href);
            if (bsLogoutModal) bsLogoutModal.show();
        }, { passive: false });
    }

    if (logoutConfirmBtn) {
        logoutConfirmBtn.addEventListener('click', function() {
            const btn = this;
            const logoutUrl = btn.getAttribute('data-logout-url') || '../logout.php';
            const spinner = btn.querySelector('.spinner-border');
            const text = btn.querySelector('.btn-text');

            // show spinner and change text
            if (spinner && text) {
                spinner.classList.remove('d-none');
                text.textContent = 'Logging out...';
            } else {
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Logging out...';
            }

            // disable confirm and cancel
            btn.disabled = true;
            if (logoutCancelBtn) logoutCancelBtn.disabled = true;

            // keep the modal visible during loading then hide and redirect
            setTimeout(function() {
                try { if (bsLogoutModal) bsLogoutModal.hide(); } catch (e) {}
                setTimeout(function() {
                    window.location.href = logoutUrl;
                }, 300);
            }, 800);
        });
    }
});
</script>

<?php if (isset($_SESSION['toast_message']) && !empty($_SESSION['toast_message'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const el = document.getElementById('successToast');
    const tm = document.getElementById('toastMessage');
    if (el && tm) {
        tm.textContent = '<?php echo addslashes($_SESSION['toast_message']); ?>';
        new bootstrap.Toast(el, { animation: true, autohide: true, delay: 2500 }).show();
    }
});
</script>
<?php unset($_SESSION['toast_message']); endif; ?>

<!-- Toast Container - Positioned near username -->
<div class="toast-container position-absolute" style="top: 70px; right: 20px; z-index: 9999">
  <div id="successToast" class="toast align-items-center text-white bg-success border-0" role="alert" aria-live="assertive" aria-atomic="true">
    <div class="d-flex">
      <div class="toast-body">
        <i class="fas fa-check-circle me-2"></i>
        <span id="toastMessage"></span>
      </div>
      <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
    </div>
  </div>
</div>

</body>
</html>