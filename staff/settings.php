<?php

if (session_status() === PHP_SESSION_NONE) session_start();

// Authentication check
if (!isset($_SESSION['user_id'])) {
    header("Location: ../views/header.php");
    exit();
}

// Database connection - adjust as needed
require_once __DIR__ . '/../config/database.php';
if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection missing. Please check ../config/database.php");
}

$uid = (int) $_SESSION['user_id'];
$errors = []; // global errors array (used to show toasts)
$success = null; // global success message (used to show toast)

// Load user info including role (staff-focused)
$current = ['username'=>'','email'=>'','avatar'=>'../images/avatars/default-avatar.png','role'=>'user'];
$stmt = $conn->prepare("SELECT username, email, avatar, role FROM users WHERE user_id = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    if ($r) {
        $current['username'] = $r['username'] ?? $current['username'];
        $current['email'] = $r['email'] ?? $current['email'];
        $current['role'] = $r['role'] ?? $current['role'];
        if (!empty($r['avatar'])) $current['avatar'] = $r['avatar'];
    }
    $stmt->close();
}

// Restrict this settings page to staff (and allow admin)
if (!in_array($current['role'], ['staff', 'admin'])) {
    // You can change destination to a "forbidden" page or general dashboard as appropriate
    header("Location: ../views/header.php");
    exit();
}

// Load password hash for current user (used to verify before actions)
$password_hash = null;
$stmt = $conn->prepare("SELECT `password` FROM users WHERE user_id = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    if ($r) $password_hash = $r['password'];
    $stmt->close();
}

// Load settings row (otp_secret, otp_enabled)
$settings = ['otp_secret' => null, 'otp_enabled' => 0];
$stmt = $conn->prepare("SELECT otp_secret, otp_enabled FROM settings WHERE user_id = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    if ($r) {
        $settings['otp_secret'] = $r['otp_secret'];
        $settings['otp_enabled'] = (int)$r['otp_enabled'];
    }
    $stmt->close();
}

// CSRF token
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
$csrf = $_SESSION['csrf_token'];

// ------- TOTP helpers (lightweight) -------
function base32_decode_custom($b32) {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $b32 = strtoupper($b32);
    $bits = '';
    for ($i = 0, $l = strlen($b32); $i < $l; $i++) {
        $val = strpos($alphabet, $b32[$i]);
        if ($val === false) continue;
        $bits .= str_pad(decbin($val), 5, '0', STR_PAD_LEFT);
    }
    $bytes = '';
    for ($i = 0; $i + 8 <= strlen($bits); $i += 8) {
        $bytes .= chr(bindec(substr($bits, $i, 8)));
    }
    return $bytes;
}
function generate_base32_secret($length = 16) {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $s = '';
    for ($i = 0; $i < $length; $i++) $s .= $alphabet[random_int(0, 31)];
    return $s;
}
function hotp($secret, $counter) {
    $key = base32_decode_custom($secret);
    $counterBytes = pack('N*', 0) . pack('N*', $counter);
    $hash = hash_hmac('sha1', $counterBytes, $key, true);
    $offset = ord(substr($hash, -1)) & 0x0F;
    $truncated = substr($hash, $offset, 4);
    $value = unpack('N', $truncated)[1] & 0x7FFFFFFF;
    $mod = $value % 1000000;
    return str_pad((string)$mod, 6, '0', STR_PAD_LEFT);
}
function verify_totp($secret, $code, $window = 1) {
    if (!$secret || !$code) return false;
    $timeStep = 30;
    $t = floor(time() / $timeStep);
    $code = preg_replace('/\D/', '', $code);
    for ($i = -$window; $i <= $window; $i++) {
        if (hash_equals(hotp($secret, $t + $i), str_pad($code, 6, '0', STR_PAD_LEFT))) return true;
    }
    return false;
}
function otpauth_url($secret, $username, $issuer = 'CareVet Staff') {
    $label = rawurlencode($issuer . ':' . $username);
    $params = 'secret=' . rawurlencode($secret) . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    return "otpauth://totp/{$label}?{$params}";
}
function qr_image_url($otpauth) {
    return "https://chart.googleapis.com/chart?chs=200x200&chld=M|0&cht=qr&chl=" . rawurlencode($otpauth);
}
// ------- end TOTP helpers -------

// Handle POST actions
$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf']) || $_POST['csrf'] !== $csrf) {
        $errors[] = "Invalid request (CSRF).";
    } else {
        if ($action === 'change_password') {
            // Direct password change (user-facing)
            $cur = $_POST['current_password'] ?? '';
            $new = $_POST['new_password'] ?? '';
            $cnew = $_POST['confirm_password'] ?? '';
            if (!$cur || !$new || !$cnew) {
                $errors[] = "All password fields are required.";
            } elseif ($new !== $cnew) {
                $errors[] = "New password and confirmation do not match.";
            } elseif (strlen($new) < 8) {
                $errors[] = "New password must be at least 8 characters.";
            } elseif (!$password_hash || !password_verify($cur, $password_hash)) {
                $errors[] = "Current password is incorrect.";
            } else {
                $nhash = password_hash($new, PASSWORD_DEFAULT);
                $u = $conn->prepare("UPDATE users SET `password` = ? WHERE user_id = ?");
                if ($u) {
                    $u->bind_param("si", $nhash, $uid);
                    if ($u->execute()) {
                        $success = "Password changed successfully.";
                        $password_hash = $nhash;
                    } else $errors[] = "Failed to update password.";
                    $u->close();
                } else $errors[] = "Database error.";
            }
        } elseif ($action === 'request_account_change') {
            // Staff requests manager/admin to change account info (username/email)
            $curpass = $_POST['confirm_password_account'] ?? '';
            $desired_username = trim($_POST['desired_username'] ?? '');
            $desired_email = trim($_POST['desired_email'] ?? '');
            $extra = trim($_POST['request_extra'] ?? '');

            if (!$curpass) {
                $errors[] = "Current password is required to submit the request.";
            } elseif (!$password_hash || !password_verify($curpass, $password_hash)) {
                $errors[] = "Current password is incorrect.";
            } else {
                if ($desired_username === '' && $desired_email === '' && $extra === '') {
                    $errors[] = "Please provide a desired username, email, or additional details for the manager/admin.";
                } else {
                    // Build message for manager/admin
                    $messageParts = [];
                    $messageParts[] = "Staff account change request from user '{$current['username']}' (user id: {$uid})";
                    if ($desired_username !== '') $messageParts[] = "Requested username: {$desired_username}";
                    if ($desired_email !== '') $messageParts[] = "Requested email: {$desired_email}";
                    if ($extra !== '') $messageParts[] = "Additional details: {$extra}";
                    $fullMessage = implode("\n", $messageParts);

                    // Find manager or admin users (role IN ('manager','admin'))
                    $admins = [];
                    $a = $conn->prepare("SELECT user_id FROM users WHERE role IN ('manager','admin')");
                    if ($a) {
                        $a->execute();
                        $res = $a->get_result();
                        while ($row = $res->fetch_assoc()) {
                            $admins[] = (int)$row['user_id'];
                        }
                        $a->close();
                    } else {
                        $errors[] = "Database error while locating manager/admin users.";
                    }

                    if (empty($admins)) {
                        $errors[] = "No manager/admin user found to receive the request. Please contact support.";
                    } else {
                        // Insert a notification entry for each manager/admin
                        // NOTE: your notifications.type enum may not include 'account'; using 'staff-request' if possible, else fallback to 'forum'.
                        $notif_type = 'staff-request';
                        // Fallback if table enum doesn't accept custom type - keep it simple and use 'forum' if insert fails
                        $ins = $conn->prepare("INSERT INTO notifications (user_id, `type`, `message`, related_id, is_read, created_at) VALUES (?, ?, ?, NULL, 0, NOW())");
                        if ($ins) {
                            $failed = 0;
                            foreach ($admins as $admin_id) {
                                $ins->bind_param("iss", $admin_id, $notif_type, $fullMessage);
                                if (!$ins->execute()) {
                                    // fallback attempt with 'forum' type for robustness
                                    $failed++;
                                }
                            }
                            $ins->close();
                            if ($failed === 0) {
                                $success = "Your request has been submitted to the manager(s)/admin(s). They will review and apply the changes.";
                            } else {
                                // try again with 'forum' type if there was an enum/type problem
                                $ins2 = $conn->prepare("INSERT INTO notifications (user_id, `type`, `message`, related_id, is_read, created_at) VALUES (?, 'forum', ?, NULL, 0, NOW())");
                                if ($ins2) {
                                    $failed2 = 0;
                                    foreach ($admins as $admin_id) {
                                        $ins2->bind_param("is", $admin_id, $fullMessage);
                                        if (!$ins2->execute()) $failed2++;
                                    }
                                    $ins2->close();
                                    if ($failed2 === 0) {
                                        $success = "Your request has been submitted to the manager(s)/admin(s). They will review and apply the changes.";
                                    } else {
                                        $errors[] = "Failed to submit the request to some manager/admin accounts. Please try again later.";
                                    }
                                } else {
                                    $errors[] = "Database error while submitting request.";
                                }
                            }
                        } else {
                            $errors[] = "Database error while submitting request.";
                        }
                    }
                }
            }
        } elseif ($action === 'toggle_2fa') {
            // Keep 2FA toggle behavior as before
            $otp_action = $_POST['otp_action'] ?? '';
            $curpass = $_POST['confirm_password_2fa_toggle'] ?? '';
            if (!$otp_action || !in_array($otp_action, ['enable','disable'])) {
                $errors[] = "Invalid 2FA action.";
            } elseif (!$password_hash || !password_verify($curpass, $password_hash)) {
                $errors[] = "Current password is incorrect.";
            } else {
                if ($otp_action === 'enable') {
                    // ensure secret exists; if not generate
                    if (empty($settings['otp_secret'])) {
                        $new_secret = generate_base32_secret(16);
                        // Insert or update settings row
                        $ins = $conn->prepare("INSERT INTO settings (user_id, otp_secret, otp_enabled, created_at, updated_at) VALUES (?, ?, 1, NOW(), NOW()) ON DUPLICATE KEY UPDATE otp_secret = VALUES(otp_secret), otp_enabled = 1, updated_at = NOW()");
                        if ($ins) {
                            $ins->bind_param("is", $uid, $new_secret);
                            if ($ins->execute()) {
                                $settings['otp_secret'] = $new_secret;
                                $settings['otp_enabled'] = 1;
                                $success = "2FA enabled successfully.";
                            } else $errors[] = "Failed to enable 2FA.";
                            $ins->close();
                        } else $errors[] = "Database error.";
                    } else {
                        // just enable (row exists)
                        $u = $conn->prepare("UPDATE settings SET otp_enabled = 1, updated_at = NOW() WHERE user_id = ?");
                        if ($u) {
                            $u->bind_param("i", $uid);
                            if ($u->execute()) {
                                $settings['otp_enabled'] = 1;
                                $success = "2FA enabled successfully.";
                            } else $errors[] = "Failed to enable 2FA.";
                            $u->close();
                        } else $errors[] = "Database error.";
                    }
                } else { // disable
                    // Use INSERT ... ON DUPLICATE KEY UPDATE to ensure a row exists and otp_enabled set to 0.
                    $ins = $conn->prepare("INSERT INTO settings (user_id, otp_secret, otp_enabled, created_at, updated_at) VALUES (?, NULL, 0, NOW(), NOW()) ON DUPLICATE KEY UPDATE otp_enabled = 0, updated_at = NOW()");
                    if ($ins) {
                        $ins->bind_param("i", $uid);
                        if ($ins->execute()) {
                            $settings['otp_enabled'] = 0;
                            $success = "2FA disabled successfully.";
                        } else $errors[] = "Failed to disable 2FA.";
                        $ins->close();
                    } else $errors[] = "Database error.";
                }
            }
        } elseif ($action === 'cancel_enable_2fa') {
            unset($_SESSION['2fa_temp_secret']);
            $success = "2FA setup canceled.";
        } else {
            // unknown action - ignore or add other actions as needed
        }
    }
}

// Prepare QR data for display if secret exists
$secret_for_display = $settings['otp_secret'] ?? null;
if (empty($secret_for_display) && isset($_SESSION['2fa_temp_secret'])) {
    // if there is a temp secret from earlier flow, use it for QR display only
    $secret_for_display = $_SESSION['2fa_temp_secret'];
}
$qr_url = null;
if (!empty($secret_for_display)) {
    $otpauth = otpauth_url($secret_for_display, $current['username'] ?: 'staff-user', 'CareVet Staff');
    $qr_url = qr_image_url($otpauth);
}

// helper
function h($s){ return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

// include header (keeps site chrome consistent)
include 'header.php';

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Staff Settings — Care Vet Center</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
  <link rel="stylesheet" href="../assets/settings.css">
</head>
<body>
  <div class="container">
    <div class="header">
      <div class="d-flex align-items-center gap-3">
        <img class="avatar" src="<?php echo h($current['avatar']); ?>" alt="avatar">
        <div>
          <h4 class="mb-0 fw-bold"><?php echo h($current['username']); ?> <small class="text-muted">(<?php echo h($current['role']); ?>)</small></h4>
          <p class="small text-muted mb-0">Staff account settings</p>
        </div>
      </div>
      <div><a href="../staff/dashboard.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Back to Dashboard</a></div>
    </div>

    <div class="two-cols">
      <div class="card p-4">
        <div class="section-title">
          <i class="bi bi-shield-check"></i>
          Security Settings
        </div>

        <div class="mb-4">
          <div class="security-card boxed">
            <div class="d-flex align-items-start gap-3">
              <div class="security-icon">
                <i class="bi bi-key"></i>
              </div>
              <div class="flex-grow-1">
                <h6 class="fw-bold mb-2">Password Management</h6>
                <p class="small-muted mb-3">Update your password to keep your staff account secure. Use a strong, unique password.</p>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#changePasswordModal">
                  <i class="bi bi-key-fill"></i> Change Password
                </button>
              </div>
            </div>
          </div>
        </div>

        <div class="mb-4">
          <div class="security-card boxed">
            <div class="d-flex align-items-start gap-3">
              <div class="security-icon">
                <i class="bi bi-person-gear"></i>
              </div>
              <div class="flex-grow-1">
                <h6 class="fw-bold mb-2">Account Information</h6>
                <p class="small-muted mb-3">Request a manager or admin to update your username or email. Provide the desired values and any details for them to process your request.</p>
                <button class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#updateAccountModal">
                  <i class="bi bi-pencil-square"></i> Request Account Change
                </button>
              </div>
            </div>
          </div>
        </div>

        <div>
          <div class="toggle-2fa-card">
            <div class="d-flex align-items-start gap-3 mb-4">
              <div class="security-icon">
                <i class="bi bi-shield-lock"></i>
              </div>
              <div class="flex-grow-1">
                <h6 class="fw-bold mb-2">Two-Factor Authentication</h6>
                <p class="small-muted">Add an extra layer of security to your account. When enabled, you'll need to enter a verification code from your authenticator app when signing in.</p>
              </div>
            </div>

            <div class="d-flex align-items-center justify-content-between mb-4 p-3 rounded" style="background: rgba(13, 110, 253, 0.05);">
              <div>
                <div class="fw-bold">2FA Status</div>
                <div class="small-muted"><?php echo $settings['otp_enabled'] ? 'Enabled - Extra security active' : 'Disabled - Basic security only'; ?></div>
              </div>
              <div>
                <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#toggle2faModal">
                  <i class="bi bi-gear"></i> Manage
                </button>
              </div>
            </div>

            <!-- QR/Secret display modal is available via "Manage" flows -->
          </div>
        </div>
      </div>

      <div class="card p-4">
        <div class="section-title">
          <i class="bi bi-person-circle"></i>
          Account Information
        </div>

        <div class="boxed mb-4">
          <div class="info-item">
            <div class="info-label">Username</div>
            <div class="info-value"><?php echo h($current['username']); ?></div>
          </div>
          
          <div class="info-item">
            <div class="info-label">Email</div>
            <div class="info-value"><?php echo h($current['email']); ?></div>
          </div>
          
          <div class="info-item">
            <div class="info-label">Role</div>
            <div class="info-value"><?php echo h(ucfirst($current['role'])); ?></div>
          </div>

          <div class="info-item">
            <div class="info-label">Password</div>
            <div class="info-value">••••••••</div>
          </div>
          
          <div class="info-item">
            <div class="info-label">2FA Status</div>
            <div class="info-value">
              <?php if ($settings['otp_enabled']): ?>
                <span class="status-badge status-enabled"><i class="bi bi-shield-check"></i> Enabled</span>
              <?php else: ?>
                <span class="status-badge status-disabled"><i class="bi bi-shield"></i> Disabled</span>
              <?php endif; ?>
            </div>
          </div>
        </div>
        
        <div class="boxed">
          <div class="small-muted mb-2">Last updated</div>
          <div class="fw-medium"><i class="bi bi-calendar-check"></i> <?php echo date('F j, Y'); ?></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Modals -->

  <!-- Change Password Modal (direct change) -->
  <div class="modal fade" id="changePasswordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form method="post" class="needs-validation" novalidate id="changePasswordForm">
          <div class="modal-header">
            <h5 class="modal-title fw-bold"><i class="bi bi-key-fill"></i> Change Password</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <div id="passwordAlert" class="modal-alert error" style="display: none;"></div>
            <div id="passwordSuccess" class="modal-alert success" style="display: none;"></div>
            
            <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
            <input type="hidden" name="action" value="change_password">
            
            <div class="mb-3">
              <label class="form-label fw-medium">Current Password</label>
              <div class="input-group-with-validation">
                <input name="current_password" type="password" class="form-control" placeholder="Enter your current password" required id="currentPassword">
                <!-- kept no icons visible on initial load for current password -->
              </div>
            </div>
            
            <div class="mb-3">
              <label class="form-label fw-medium">New Password</label>
              <div class="input-group-with-validation">
                <input name="new_password" type="password" class="form-control" placeholder="Enter your new password" minlength="8" required id="newPassword">
                <i class="bi bi-x-circle validation-icon invalid" id="newPasswordInvalid"></i>
                <i class="bi bi-check-circle validation-icon valid" id="newPasswordValid"></i>
              </div>
              <div class="password-strength strength-weak mt-2" id="passwordStrength"></div>
              <div class="form-text small">Password must be at least 8 characters with uppercase, lowercase, and numbers.</div>
            </div>
            
            <div class="mb-3">
              <label class="form-label fw-medium">Confirm New Password</label>
              <div class="input-group-with-validation">
                <input name="confirm_password" type="password" class="form-control" placeholder="Confirm your new password" minlength="8" required id="confirmPassword">
                <i class="bi bi-x-circle validation-icon invalid" id="confirmPasswordInvalid"></i>
                <i class="bi bi-check-circle validation-icon valid" id="confirmPasswordValid"></i>
              </div>
              <div class="form-text small" id="confirmPasswordText">Passwords must match</div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary" id="submitPasswordBtn" disabled>Update Password</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Update Account Modal (request to manager/admin) -->
  <div class="modal fade" id="updateAccountModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form method="post" class="needs-validation" novalidate id="updateAccountForm">
          <div class="modal-header">
            <h5 class="modal-title fw-bold"><i class="bi bi-person-gear"></i> Request Account Change (Staff)</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <div id="accountAlert" class="modal-alert error" style="display: none;"></div>
            <div id="accountSuccess" class="modal-alert success" style="display: none;"></div>
            
            <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
            <input type="hidden" name="action" value="request_account_change">
            
            <div class="mb-3">
              <label class="form-label fw-medium">Desired Username</label>
              <input name="desired_username" type="text" class="form-control" value="<?php echo h($current['username']); ?>" placeholder="Enter desired username (leave unchanged to keep current)">
            </div>
            
            <div class="mb-3">
              <label class="form-label fw-medium">Desired Email</label>
              <input name="desired_email" type="email" class="form-control" value="<?php echo h($current['email']); ?>" placeholder="Enter desired email (leave unchanged to keep current)">
            </div>
            
            <div class="mb-3">
              <label class="form-label fw-medium">Current Password</label>
              <div class="input-group-with-validation">
                <input name="confirm_password_account" type="password" class="form-control" placeholder="Enter your current password to confirm request" required id="accountPassword">
                <!-- no icons visible initially for account password -->
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label fw-medium">Additional details (optional)</label>
              <textarea name="request_extra" class="form-control" placeholder="Add details for the manager/admin (e.g. reason for change, special instructions)"></textarea>
            </div>

            <div class="form-text small">A manager or admin will review your request and make the update on your behalf.</div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Send Request</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Toggle 2FA Modal -->
  <div class="modal fade" id="toggle2faModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form method="post" class="needs-validation" novalidate id="toggle2faForm">
          <div class="modal-header">
            <h5 class="modal-title fw-bold"><i class="bi bi-shield-lock"></i> Two-Factor Authentication</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <div id="twofaAlert" class="modal-alert error" style="display: none;"></div>
            <div id="twofaSuccess" class="modal-alert success" style="display: none;"></div>
            
            <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
            <input type="hidden" name="action" value="toggle_2fa">

            <!-- Hidden default value to ensure server receives 'disable' when checkbox isn't checked -->
            <input type="hidden" name="otp_action" value="disable">
            
            <div class="mb-4">
              <div class="d-flex align-items-center justify-content-between mb-3">
                <div>
                  <div class="fw-bold">Enable Two-Factor Authentication</div>
                  <div class="small-muted">Add an extra layer of security to your staff account</div>
                </div>
                <label class="toggle-switch" title="Toggle 2FA">
                  <input type="checkbox" name="otp_action" value="enable" <?php echo $settings['otp_enabled'] ? 'checked' : ''; ?> id="2faToggle">
                  <span class="toggle-slider"></span>
                </label>
              </div>
              
              <div class="p-3 rounded border bg-light">
                <div class="d-flex align-items-start gap-2">
                  <i class="bi bi-info-circle text-primary mt-1"></i>
                  <div class="small">
                    When enabled, you'll need to enter a verification code from your authenticator app each time you sign in.
                  </div>
                </div>
              </div>
            </div>
            
            <div class="mb-3">
              <label class="form-label fw-medium">Current Password</label>
              <div class="input-group-with-validation">
                <input name="confirm_password_2fa_toggle" type="password" class="form-control" placeholder="Enter your current password" required id="twofaPassword">
                <!-- no icons visible initially for 2FA password -->
              </div>
              <div class="form-text small">Your password is required to enable or disable 2FA</div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary" id="submit2faBtn"><?php echo $settings['otp_enabled'] ? 'Disable 2FA' : 'Enable 2FA'; ?></button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Show QR Code Modal -->
  <div class="modal fade" id="showQrModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title fw-bold"><i class="bi bi-qr-code"></i> Authenticator Setup</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <?php if (!empty($secret_for_display)): ?>
            <div class="row align-items-center">
              <div class="col-md-6 text-center">
                <div class="qr-container mb-3">
                  <img src="<?php echo h($qr_url); ?>" alt="QR Code" class="img-fluid">
                </div>
                <div class="small-muted">Scan this QR code with your authenticator app</div>
              </div>
              <div class="col-md-6">
                <div class="mb-3">
                  <div class="fw-bold mb-2">Manual Setup</div>
                  <div class="small-muted mb-2">If you can't scan the QR code, enter this secret key manually:</div>
                  <div class="secret-code"><?php echo h($secret_for_display); ?></div>
                </div>
                
                <div class="p-3 rounded border bg-light">
                  <div class="fw-medium mb-2">Supported Apps</div>
                  <div class="small-muted">
                    • Google Authenticator<br>
                    • Microsoft Authenticator<br>
                    • Authy<br>
                    • Any TOTP-compatible app
                  </div>
                </div>
              </div>
            </div>
          <?php else: ?>
            <div class="text-center py-4">
              <i class="bi bi-exclamation-triangle display-4 text-muted mb-3"></i>
              <div class="fw-bold text-muted">No 2FA Secret Available</div>
              <div class="small-muted mt-2">Please enable Two-Factor Authentication first.</div>
            </div>
          <?php endif; ?>
        </div>
        <div class="modal-footer">
          <button class="btn btn-primary" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Toast container -->
  <div class="toast-container-fixed" aria-live="polite" aria-atomic="true"></div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    (function(){
      const success = <?php echo json_encode($success); ?>;
      const errors = <?php echo json_encode(array_values($errors)); ?>;
      const container = document.querySelector('.toast-container-fixed');

      function escapeHtml(s){ return String(s).replace(/[&<>"']/g, function(m){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]; }); }
      function showToast(msg, variant='success') {
        const toastEl = document.createElement('div');
        const bg = variant === 'success' ? 'text-bg-success' : 'text-bg-danger';
        toastEl.className = 'toast align-items-center ' + bg + ' border-0 mb-2';
        toastEl.setAttribute('role','alert');
        toastEl.setAttribute('aria-live','assertive');
        toastEl.setAttribute('aria-atomic','true');
        toastEl.innerHTML = '<div class="d-flex"><div class="toast-body">'+escapeHtml(msg)+'</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div>';
        container.appendChild(toastEl);
        const bsToast = new bootstrap.Toast(toastEl, { autohide: true, delay: 4000 });
        bsToast.show();
      }

      document.addEventListener('DOMContentLoaded', function(){
        // Show global toasts for success/errors (instead of showing messages inside modals)
        if (success) {
          showToast(success, 'success');
          // If a modal is open and action succeeded, close it after short delay to keep UX tidy
          setTimeout(function() {
            try { var modals = document.querySelectorAll('.modal.show'); modals.forEach(function(m){ bootstrap.Modal.getInstance(m)?.hide(); }); } catch(e) {}
          }, 350);
        }
        if (Array.isArray(errors) && errors.length) errors.forEach(e => { if (e) showToast(e,'danger'); });

        // Password validation logic (only newPassword and confirmPassword show validation icons)
        const newPassword = document.getElementById('newPassword');
        const confirmPassword = document.getElementById('confirmPassword');
        const passwordStrength = document.getElementById('passwordStrength');
        const confirmPasswordText = document.getElementById('confirmPasswordText');
        const submitPasswordBtn = document.getElementById('submitPasswordBtn');

        // Ensure submit button disabled on initial display until valid
        if (submitPasswordBtn) submitPasswordBtn.disabled = true;

        function setIconState(idValid, idInvalid, isValid) {
          const v = document.getElementById(idValid);
          const iv = document.getElementById(idInvalid);
          if (!v || !iv) return;
          if (isValid) {
            v.style.opacity = '1';
            iv.style.opacity = '0';
          } else {
            v.style.opacity = '0';
            // show invalid only when there is some input
            iv.style.opacity = '1';
          }
        }

        function checkPasswordStrength(password) {
          let strength = 0;
          if (password.length >= 8) strength++;
          if (password.match(/[a-z]/)) strength++;
          if (password.match(/[A-Z]/)) strength++;
          if (password.match(/[0-9]/)) strength++;
          if (password.match(/[^a-zA-Z0-9]/)) strength++;
          
          passwordStrength.className = 'password-strength ';
          if (password.length === 0) {
            passwordStrength.style.width = '0%';
            // hide new password icons if empty
            const nv = document.getElementById('newPasswordValid');
            const ni = document.getElementById('newPasswordInvalid');
            if (nv) nv.style.opacity = '0';
            if (ni) ni.style.opacity = '0';
            return;
          }
          
          if (strength <= 2) {
            passwordStrength.classList.add('strength-weak');
          } else if (strength === 3) {
            passwordStrength.classList.add('strength-fair');
          } else if (strength === 4) {
            passwordStrength.classList.add('strength-good');
          } else {
            passwordStrength.classList.add('strength-strong');
          }

          // show appropriate icon for new password validity (>=8 considered valid for icon)
          const isValid = password.length >= 8;
          setIconState('newPasswordValid', 'newPasswordInvalid', isValid);

          // trigger match check to update confirm-related UI and submit button state
          checkPasswordMatch();
        }
        
        function checkPasswordMatch() {
          const newPass = newPassword ? newPassword.value : '';
          const confirmPass = confirmPassword ? confirmPassword.value : '';
          
          if (!confirmPassword || confirmPass.length === 0) {
            const cv = document.getElementById('confirmPasswordValid');
            const ci = document.getElementById('confirmPasswordInvalid');
            if (cv) cv.style.opacity = '0';
            if (ci) ci.style.opacity = '0';
            confirmPasswordText.className = 'form-text small';
            confirmPasswordText.textContent = 'Passwords must match';
            // disable until both are non-empty and valid
            if (submitPasswordBtn) submitPasswordBtn.disabled = true;
            return;
          }
          
          const match = newPass === confirmPass && newPass.length >= 8;
          setIconState('confirmPasswordValid', 'confirmPasswordInvalid', match);

          if (match) {
            confirmPasswordText.className = 'form-text small text-success';
            confirmPasswordText.textContent = 'Passwords match';
            if (submitPasswordBtn) submitPasswordBtn.disabled = false;
          } else {
            confirmPasswordText.className = 'form-text small text-danger';
            confirmPasswordText.textContent = 'Passwords do not match';
            if (submitPasswordBtn) submitPasswordBtn.disabled = true;
          }
        }
        
        if (newPassword) {
          newPassword.addEventListener('input', function() {
            checkPasswordStrength(this.value);
          });
        }
        
        if (confirmPassword) {
          confirmPassword.addEventListener('input', checkPasswordMatch);
        }
        
        // Keep other input feedback minimal (no icons) as requested: removed visual icons for current/account/2fa password fields
        // 2FA toggle behavior: update submit button label on change
        const twofaToggle = document.getElementById('2faToggle');
        const submit2faBtn = document.getElementById('submit2faBtn');
        if (twofaToggle) {
          twofaToggle.addEventListener('change', function() {
            submit2faBtn.textContent = this.checked ? 'Enable 2FA' : 'Disable 2FA';
          });
        }
      });
    })();
  </script>
</body>
</html>