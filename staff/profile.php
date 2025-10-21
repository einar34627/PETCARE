<?php
if (session_status() === PHP_SESSION_NONE) session_start();

// Access control: staff-only (was general logged-in or admin-only in original)
if (!isset($_SESSION['user_id'])) {
    header("Location: ../views/header.php");
    exit();
}
if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'staff') {
    // If you prefer redirecting to a specific unauthorized page, replace this with a Location header.
    http_response_code(403);
    echo "<!doctype html><html><head><meta charset='utf-8'><title>403 Forbidden</title></head><body><h1>403 Forbidden</h1><p>Access restricted to staff users.</p></body></html>";
    exit();
}

// Database connection (must set $conn as mysqli)
require_once __DIR__ . '/../config/database.php';
if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Database connection missing. Please check ../config/database.php");
}

$uid = (int) ($_SESSION['user_id']);
$errors = [];
$success = null;
$openModal = false;

$uploadWebDir = '../images/avatars/';
$uploadFsDir  = __DIR__ . '/../images/avatars/';
$maxBytes     = 2 * 1024 * 1024; // 2MB

if (!is_dir($uploadFsDir)) @mkdir($uploadFsDir, 0755, true);

// Helper: safe value display for simple fields (keeps N/A for phone/address if desired)
function showVal($v) {
    return ($v === null || $v === '') ? 'N/A' : htmlspecialchars($v);
}

// Helper: format date for display
function showDate($date) {
    if (empty($date) || $date === '0000-00-00') return 'N/A';
    return date('F j, Y', strtotime($date));
}

// Helper: capitalize first letter for display
function displayRole($role) {
    return ucfirst(strtolower($role));
}

// Helper: capitalize first letter for relation
function displayRelation($relation) {
    return $relation ? ucwords(strtolower($relation)) : 'N/A';
}

// Helper: format phone number to Philippine format
function formatPhoneNumber($phone) {
    if (empty($phone) || $phone === 'N/A') return 'N/A';
    
    // Remove all non-digit characters
    $clean = preg_replace('/[^\d\+]/', '', $phone);
    
    // Normalize '+' presence for checking
    $digitsOnly = preg_replace('/[^\d]/', '', $phone);
    
    // If it's 10 digits starting with 9, add +63
    if (preg_match('/^9\d{9}$/', $digitsOnly)) {
        return '+63 ' . preg_replace('/(\d{3})(\d{3})(\d{4})/', '$1 $2 $3', $digitsOnly);
    }
    // If it's 11 digits starting with 09, add +63
    elseif (preg_match('/^09\d{9}$/', $digitsOnly)) {
        return '+63 ' . preg_replace('/(\d{3})(\d{3})(\d{4})/', '$1 $2 $3', substr($digitsOnly, 1));
    }
    // If it's 12 digits starting with 639, format as +63
    elseif (preg_match('/^639\d{9}$/', $digitsOnly)) {
        return '+63 ' . preg_replace('/(\d{3})(\d{3})(\d{4})/', '$1 $2 $3', substr($digitsOnly, 2));
    }
    // If it's already in +63 format with digits after +, format accordingly
    elseif (preg_match('/^\+63\d{10}$/', $clean)) {
        $d = preg_replace('/^\+63/', '', $clean);
        return '+63 ' . preg_replace('/(\d{3})(\d{3})(\d{4})/', '$1 $2 $3', $d);
    }
    // For other formats, return as-is (escaped)
    return htmlspecialchars($phone);
}

// Helper: capitalize first letter of each word for display names
function displayName($name) {
    if (empty($name) || $name === 'N/A') return 'N/A';
    return ucwords(strtolower($name));
}

// Helper: format phone for database (convert to 09 format)
function formatPhoneForDB($phone) {
    if (empty($phone)) return null;
    
    $clean = preg_replace('/[^\d\+]/', '', $phone);
    $digitsOnly = preg_replace('/[^\d]/', '', $phone);
    
    // If starts with 9 and is 10 digits, add 0
    if (preg_match('/^9\d{9}$/', $digitsOnly)) {
        return '0' . $digitsOnly;
    }
    // If starts with 63 and has 11-12 digits after country code, convert to 09...
    elseif (preg_match('/^63(\d{10})$/', $digitsOnly, $matches)) {
        return '0' . $matches[1];
    }
    // If starts with +63, convert to 09...
    elseif (preg_match('/^\+63(\d{10})$/', $clean, $matches)) {
        return '0' . $matches[1];
    }
    // If already 09 format, return as is
    elseif (preg_match('/^09\d{9}$/', $digitsOnly)) {
        return $digitsOnly;
    }
    
    // Fallback: return digits-only as-is if reasonable length, else original
    if (strlen($digitsOnly) >= 10 && strlen($digitsOnly) <= 12) {
        return $digitsOnly;
    }
    return $phone;
}

// Simple relations for emergency contacts
$relations = [
    '' => 'Select Relation',
    'father' => 'Father',
    'mother' => 'Mother',
    'spouse' => 'Spouse',
    'sibling' => 'Sibling',
    'child' => 'Child',
    'friend' => 'Friend',
    'relative' => 'Relative',
    'guardian' => 'Guardian',
    'other' => 'Other'
];

// Load basic user info (username, email, avatar)
$current = [
    'username' => $_SESSION['username'] ?? '',
    'email'    => $_SESSION['email'] ?? '',
    // default role to session or 'staff' for staff users
    'role'     => $_SESSION['role'] ?? 'staff',
    'full_name'=> null,
    'phone'    => null,
    'address'  => null,
    'bio'      => null,
    'birthday' => null,
    'avatar'   => $uploadWebDir . 'default-avatar.png',
];

$stmt = $conn->prepare("SELECT username, email, avatar, role FROM users WHERE user_id = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param("i", $uid);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $current['username'] = $row['username'] ?? $current['username'];
            $current['email']    = $row['email'] ?? $current['email'];
            if (!empty($row['avatar'])) $current['avatar'] = $row['avatar'];
            if (!empty($row['role'])) $current['role'] = $row['role'];
        }
        if ($res) $res->free();
    }
    $stmt->close();
}

// Load profile fields
$stmt = $conn->prepare("SELECT full_name, phone, address, bio, birthday FROM profiles WHERE user_id = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param("i", $uid);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $current['full_name'] = $row['full_name'] ?? $current['full_name'];
            $current['phone']     = $row['phone'] ?? $current['phone'];
            $current['address']   = $row['address'] ?? $current['address'];
            $current['bio']       = $row['bio'] ?? $current['bio'];
            $current['birthday']  = $row['birthday'] ?? $current['birthday'];
        }
        if ($res) $res->free();
    }
    $stmt->close();
}

// Load emergency contacts (up to 2)
$emergency_contacts = [];
$stmt = $conn->prepare("SELECT id, full_name, relation, phone, email, address FROM emergency_contacts WHERE user_id = ? ORDER BY id ASC LIMIT 2");
if ($stmt) {
    $stmt->bind_param("i", $uid);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) $emergency_contacts[] = $row;
        if ($res) $res->free();
    }
    $stmt->close();
}

// Handle POST (modal submit)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Profile fields
    $full_name = trim($_POST['full_name'] ?? '');
    $phone     = trim($_POST['phone'] ?? '');
    $address   = trim($_POST['address'] ?? '');
    $bio       = trim($_POST['bio'] ?? '');
    $birthday  = trim($_POST['birthday'] ?? '');

    // Emergency contact inputs (2)
    $ec = [];
    for ($i = 1; $i <= 2; $i++) {
        $ec[$i] = [
            'full_name' => trim($_POST["ec_full_name_$i"] ?? ''),
            'relation'  => trim($_POST["ec_relation_$i"] ?? ''),
            'phone'     => trim($_POST["ec_phone_$i"] ?? ''),
            'email'     => trim($_POST["ec_email_$i"] ?? ''),
            'address'   => trim($_POST["ec_address_$i"] ?? ''),
        ];
    }

    // Basic validation
    if ($full_name !== '' && mb_strlen($full_name) > 191) $errors[] = "Full name must be 191 characters or less.";
    if ($phone !== '' && mb_strlen($phone) > 40) $errors[] = "Phone must be 40 characters or less.";
    if (mb_strlen($bio) > 4000) $errors[] = "Bio is too long.";

    // Phone number validation - Only accept 09 format (11 digits) or 9 format (10 digits)
    if ($phone !== '') {
        $clean_phone = preg_replace('/[^\d]/', '', $phone);
        
        // Validate Philippine phone number format (09XXXXXXXXX or 9XXXXXXXXX)
        if (!preg_match('/^(09\d{9}|9\d{9})$/', $clean_phone)) {
            $errors[] = "Please enter a valid Philippine phone number (09XXXXXXXXX or 9XXXXXXXXX).";
        } else {
            // Convert to 09 format for database
            $phone = formatPhoneForDB($phone);
        }
    }

    foreach ($ec as $idx => $c) {
        if ($c['full_name'] !== '' && mb_strlen($c['full_name']) > 191) $errors[] = "Emergency contact $idx name too long.";
        if ($c['phone'] !== '' && mb_strlen($c['phone']) > 40) $errors[] = "Emergency contact $idx phone too long.";
        if ($c['email'] !== '' && mb_strlen($c['email']) > 200) $errors[] = "Emergency contact $idx email too long.";
        
        // Emergency contact phone validation
        if ($c['phone'] !== '') {
            $clean_phone = preg_replace('/[^\d]/', '', $c['phone']);
            if (!preg_match('/^(09\d{9}|9\d{9})$/', $clean_phone)) {
                $errors[] = "Emergency contact $idx: Please enter a valid Philippine phone number (09XXXXXXXXX or 9XXXXXXXXX).";
            } else {
                // Convert to 09 format for database
                $ec[$idx]['phone'] = formatPhoneForDB($c['phone']);
            }
        }
    }

    // Birthday validation
    if ($birthday !== '') {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthday)) {
            $errors[] = "Please enter a valid birthday date.";
        } else {
            $birthday_date = DateTime::createFromFormat('Y-m-d', $birthday);
            $today = new DateTime();
            if ($birthday_date > $today) {
                $errors[] = "Birthday cannot be in the future.";
            }
        }
    }

    // Avatar upload
    $avatar_web_path = null;
    if (!empty($_FILES['avatar']['name'])) {
        $file = $_FILES['avatar'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = "Error uploading avatar (code {$file['error']}).";
        } else {
            if ($file['size'] > $maxBytes) $errors[] = "Avatar must be 2MB or smaller.";
            else {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);
                $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
                if (!array_key_exists($mime, $allowed)) $errors[] = "Avatar must be JPG, PNG or WEBP.";
                else {
                    $ext = $allowed[$mime];
                    $filename = 'avatar_u' . $uid . '_' . time() . '.' . $ext;
                    $dest = rtrim($uploadFsDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename;
                    if (!move_uploaded_file($file['tmp_name'], $dest)) {
                        $errors[] = "Failed to save avatar file.";
                    } else {
                        @chmod($dest, 0644);
                        $avatar_web_path = rtrim($uploadWebDir, '/') . '/' . $filename;
                        if (!empty($current['avatar']) && strpos($current['avatar'], $uploadWebDir) === 0) {
                            $oldFs = $uploadFsDir . basename($current['avatar']);
                            if (file_exists($oldFs) && is_writable($oldFs)) @unlink($oldFs);
                        }
                    }
                }
            }
        }
    }

    // If errors, reopen modal
    if (!empty($errors)) {
        $openModal = true;
    } else {
        // Normalize values
        $fn = ($full_name !== '') ? $full_name : null;
        $ph = ($phone !== '') ? $phone : null;
        $ad = ($address !== '') ? $address : null;
        $bi = ($bio !== '') ? $bio : null;
        $bd = ($birthday !== '') ? $birthday : null;

        $conn->begin_transaction();
        $ok = true;

        // Upsert profiles
        $up = $conn->prepare("
            INSERT INTO profiles (user_id, full_name, phone, address, bio, birthday)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), phone = VALUES(phone), address = VALUES(address), bio = VALUES(bio), birthday = VALUES(birthday), updated_at = NOW()
        ");
        if ($up) {
            $up->bind_param("isssss", $uid, $fn, $ph, $ad, $bi, $bd);
            if (!$up->execute()) {
                $errors[] = "Failed saving profile: " . htmlspecialchars($up->error);
                $ok = false;
            }
            $up->close();
        } else {
            $errors[] = "DB prepare error for profile upsert.";
            $ok = false;
        }

        // Update avatar if uploaded
        if ($ok && $avatar_web_path !== null) {
            $u = $conn->prepare("UPDATE users SET avatar = ? WHERE user_id = ?");
            if ($u) {
                $u->bind_param("si", $avatar_web_path, $uid);
                if (!$u->execute()) {
                    $errors[] = "Failed updating avatar: " . htmlspecialchars($u->error);
                    $ok = false;
                } else {
                    $current['avatar'] = $avatar_web_path;
                }
                $u->close();
            } else {
                $errors[] = "DB prepare error for avatar update.";
                $ok = false;
            }
        }

        // Replace emergency contacts: delete existing then insert provided
        if ($ok) {
            $d = $conn->prepare("DELETE FROM emergency_contacts WHERE user_id = ?");
            if ($d) {
                $d->bind_param("i", $uid);
                if (!$d->execute()) {
                    $errors[] = "Failed clearing emergency contacts.";
                    $ok = false;
                }
                $d->close();
            } else {
                $errors[] = "DB prepare error for emergency delete.";
                $ok = false;
            }
        }

        if ($ok) {
            $insEC = $conn->prepare("INSERT INTO emergency_contacts (user_id, full_name, relation, phone, email, address) VALUES (?, ?, ?, ?, ?, ?)");
            if ($insEC) {
                foreach ($ec as $c) {
                    if ($c['full_name'] !== '' || $c['phone'] !== '' || $c['email'] !== '') {
                        $fnc = $c['full_name'] !== '' ? $c['full_name'] : null;
                        $rel = $c['relation'] !== '' ? $c['relation'] : null;
                        $phc = $c['phone'] !== '' ? $c['phone'] : null;
                        $emc = $c['email'] !== '' ? $c['email'] : null;
                        $adc = $c['address'] !== '' ? $c['address'] : null;
                        $insEC->bind_param("isssss", $uid, $fnc, $rel, $phc, $emc, $adc);
                        if (!$insEC->execute()) {
                            $errors[] = "Failed inserting emergency contact: " . htmlspecialchars($insEC->error);
                            $ok = false;
                            break;
                        }
                    }
                }
                $insEC->close();
            } else {
                $errors[] = "DB prepare error for emergency insert.";
                $ok = false;
            }
        }

        if ($ok) {
            $conn->commit();
            $success = "Profile updated successfully.";

            // reload profile and emergency contacts
            $stmt = $conn->prepare("SELECT full_name, phone, address, bio, birthday FROM profiles WHERE user_id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("i", $uid);
                if ($stmt->execute()) {
                    $r = $stmt->get_result()->fetch_assoc();
                    if ($r) {
                        $current['full_name'] = $r['full_name'] ?? null;
                        $current['phone'] = $r['phone'] ?? null;
                        $current['address'] = $r['address'] ?? null;
                        $current['bio'] = $r['bio'] ?? null;
                        $current['birthday'] = $r['birthday'] ?? null;
                    }
                }
                $stmt->close();
            }

            $emergency_contacts = [];
            $stmt = $conn->prepare("SELECT id, full_name, relation, phone, email, address FROM emergency_contacts WHERE user_id = ? ORDER BY id ASC LIMIT 2");
            if ($stmt) {
                $stmt->bind_param("i", $uid);
                if ($stmt->execute()) {
                    $res = $stmt->get_result();
                    while ($row = $res->fetch_assoc()) $emergency_contacts[] = $row;
                    if ($res) $res->free();
                }
                $stmt->close();
            }
        } else {
            $conn->rollback();
            $openModal = true;
        }
    }
}
include 'header.php';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Staff Profile — Care Vet Center</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
  <link rel="stylesheet" href="../assets/profile.css">
  <style>
    /* override any global capitalization for email/username displays where we want the true stored value */
    .no-cap {
      text-transform: none !important;
      /* ensure stored case is preserved */
    }

    /* if global .info-value applies capitalization, this prevents it for specific items */
    .info-value.no-cap {
      text-transform: none !important;
    }

    /* header email (if .email class is used elsewhere) */
    .profile-header .email.no-cap {
      text-transform: none !important;
    }

    /* Toast styles */
    .toast-success { background-color: #198754; }
    .toast-error { background-color: #dc3545; }
  </style>
</head>
<body>
  <div class="page-container">
    <div class="profile-card">
      <!-- Header Section -->
      <div class="profile-header">
        <div class="header-content">
          <img id="currentAvatar" src="<?php echo htmlspecialchars($current['avatar']); ?>" alt="avatar" class="avatar-large">
          <div class="user-info">
            <!-- header shows a prettified username for presentation -->
            <h1><?php echo displayName($current['username']); ?></h1>
            <!-- header email: preserve stored case -->
            <div class="email no-cap"><?php echo htmlspecialchars($current['email']); ?></div>
            <div class="role-badge">
              <i class="fas fa-user-tie" aria-hidden="true"></i>
              <span><?php echo displayRole($current['role']); ?></span>
            </div>
          </div>
          <button id="editProfileBtn" class="btn btn-edit" type="button">
            <i class="fas fa-edit me-2"></i>Edit Staff Profile
          </button>
        </div>
      </div>

      <!-- Content Section -->
      <div class="profile-content">
        <!-- Bio Section at the Top -->
        <div class="bio-section">
          <h3 class="section-title"><i class="fas fa-file-alt"></i>Bio</h3>
          <div class="bio-content">
            <?php if (!empty($current['bio'])): ?>
              <?php echo nl2br(htmlspecialchars($current['bio'])); ?>
            <?php else: ?>
              <div class="text-muted">No bio provided yet. Click "Edit Staff Profile" to add one.</div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Personal and Account Information -->
        <div class="info-grid">
          <!-- Personal Information -->
          <div class="info-section equal-height">
            <h3 class="section-title"><i class="fas fa-user-circle"></i>Personal Information</h3>
            <div class="info-card">
              <div class="info-items">
                <div class="info-item">
                  <span class="info-label"><i class="fas fa-user"></i> Full Name</span>
                  <span class="info-value"><?php echo displayName(showVal($current['full_name'])); ?></span>
                </div>
                <div class="info-item">
                  <span class="info-label"><i class="fas fa-phone"></i> Phone</span>
                  <span class="info-value"><?php echo formatPhoneNumber($current['phone']); ?></span>
                </div>
                <div class="info-item">
                  <span class="info-label"><i class="fas fa-calendar"></i> Birthday</span>
                  <span class="info-value"><?php echo showDate($current['birthday']); ?></span>
                </div>
                <div class="info-item">
                  <span class="info-label"><i class="fas fa-home"></i> Address</span>
                  <span class="info-value"><?php echo showVal($current['address']); ?></span>
                </div>
              </div>
            </div>
          </div>

          <!-- Account Information -->
          <div class="info-section equal-height">
            <h3 class="section-title"><i class="fas fa-key"></i>Account Information</h3>
            <div class="info-card">
              <div class="info-items">
                <div class="info-item">
                  <span class="info-label"><i class="fas fa-user-circle"></i> Username</span>
                  <!-- show stored username exactly (no auto capitalization) -->
                  <span class="info-value no-cap"><?php echo htmlspecialchars($current['username']); ?></span>
                </div>
                <div class="info-item">
                  <span class="info-label"><i class="fas fa-envelope"></i> Email</span>
                  <!-- show stored email exactly (no auto capitalization) -->
                  <span class="info-value no-cap"><?php echo htmlspecialchars($current['email']); ?></span>
                </div>
                <div class="info-item">
                  <span class="info-label"><i class="fas fa-user"></i> Role</span>
                  <span class="info-value"><?php echo displayRole($current['role']); ?></span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Emergency Contacts -->
        <div class="emergency-section">
          <h3 class="section-title"><i class="fas fa-address-book"></i>Emergency Contacts</h3>
          <div class="emergency-contacts">
            <?php for ($i=0;$i<2;$i++): $c = $emergency_contacts[$i] ?? null; ?>
            <div class="contact-card">
              <div class="contact-name">
                <i class="fas fa-user-circle"></i>
                <?php echo $c ? displayName(htmlspecialchars($c['full_name'])) : 'N/A'; ?>
              </div>
              <div class="contact-relation">
                <?php echo $c ? displayRelation($c['relation']) : 'N/A'; ?>
              </div>
              <div class="contact-details">
                <div class="contact-detail">
                  <i class="fas fa-phone"></i>
                  <span><?php echo $c && $c['phone'] ? formatPhoneNumber($c['phone']) : 'N/A'; ?></span>
                </div>
                <div class="contact-detail">
                  <i class="fas fa-envelope"></i>
                  <span><?php echo $c && $c['email'] ? htmlspecialchars($c['email']) : 'N/A'; ?></span>
                </div>
                <div class="contact-detail">
                  <i class="fas fa-home"></i>
                  <span><?php echo $c && $c['address'] ? htmlspecialchars($c['address']) : 'N/A'; ?></span>
                </div>
              </div>
            </div>
            <?php endfor; ?>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Edit Profile Modal -->
  <div class="modal fade" id="editProfileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content">
        <form method="post" enctype="multipart/form-data" id="editProfileForm" class="needs-validation" novalidate>
          <div class="modal-header">
            <h5 class="modal-title"><i class="fas fa-user-edit me-2"></i>Edit Staff Profile</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <div class="row g-4">
              <!-- Avatar Section -->
              <div class="col-md-4">
                <div class="avatar-preview-container">
                  <img id="modalAvatarPreview" src="<?php echo htmlspecialchars($current['avatar']); ?>" alt="avatar" class="avatar-preview">
                  <input type="file" name="avatar" id="modalAvatarInput" accept="image/png,image/jpeg,image/webp" class="form-control">
                  <div class="form-text text-center mt-2">Max 2MB, JPG/PNG/WEBP</div>
                </div>
              </div>

              <!-- Personal Information -->
              <div class="col-md-8">
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label">Full Name</label>
                    <input type="text" name="full_name" class="form-control" maxlength="191" value="<?php echo $current['full_name'] !== null ? htmlspecialchars($current['full_name']) : ''; ?>">
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">Phone</label>
                    <input type="tel" name="phone" class="form-control" maxlength="11" 
                           placeholder="09XXXXXXXXX or 9XXXXXXXXX" 
                           value="<?php echo $current['phone'] !== null ? htmlspecialchars($current['phone']) : ''; ?>">
                    <div class="form-text">Enter 10-11 digit Philippine number</div>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">Birthday</label>
                    <input type="date" name="birthday" class="form-control" 
                           value="<?php echo $current['birthday'] !== null ? htmlspecialchars($current['birthday']) : ''; ?>">
                  </div>
                  <div class="col-12">
                    <label class="form-label">Address</label>
                    <input type="text" name="address" class="form-control" value="<?php echo $current['address'] !== null ? htmlspecialchars($current['address']) : ''; ?>">
                  </div>
                  <div class="col-12">
                    <label class="form-label">Bio</label>
                    <textarea name="bio" class="form-control" rows="4" maxlength="4000" placeholder="Tell us about yourself..."><?php echo $current['bio'] !== null ? htmlspecialchars($current['bio']) : ''; ?></textarea>
                  </div>
                </div>
              </div>

              <!-- Emergency Contacts -->
              <div class="col-12">
                <h6 class="section-title mb-3"><i class="fas fa-address-book"></i>Emergency Contacts</h6>
                <?php
                  $ec_f = [
                    ['full_name'=>'','relation'=>'','phone'=>'','email'=>'','address'=>''],
                    ['full_name'=>'','relation'=>'','phone'=>'','email'=>'','address'=>'']
                  ];
                  foreach ($emergency_contacts as $i => $c) {
                    if ($i < 2) {
                      $ec_f[$i]['full_name'] = $c['full_name'] ?? '';
                      $ec_f[$i]['relation']  = $c['relation'] ?? '';
                      $ec_f[$i]['phone']     = $c['phone'] ?? '';
                      $ec_f[$i]['email']     = $c['email'] ?? '';
                      $ec_f[$i]['address']   = $c['address'] ?? '';
                    }
                  }
                ?>

                <div class="row g-3">
                  <?php for ($i=0;$i<2;$i++): $n=$i+1; ?>
                    <div class="col-md-6">
                      <div class="contact-input-group">
                        <h6 class="mb-3">Contact <?php echo $n; ?></h6>
                        <div class="row g-2">
                          <div class="col-12">
                            <label class="form-label small">Full Name</label>
                            <input type="text" name="ec_full_name_<?php echo $n; ?>" class="form-control" value="<?php echo htmlspecialchars($ec_f[$i]['full_name']); ?>">
                          </div>
                          <div class="col-12">
                            <label class="form-label small">Relation</label>
                            <select name="ec_relation_<?php echo $n; ?>" class="form-select">
                              <?php foreach ($relations as $value => $label): ?>
                                <option value="<?php echo $value; ?>" <?php echo ($ec_f[$i]['relation'] === $value) ? 'selected' : ''; ?>>
                                  <?php echo $label; ?>
                                </option>
                              <?php endforeach; ?>
                            </select>
                          </div>
                          <div class="col-12">
                            <label class="form-label small">Phone</label>
                            <input type="tel" name="ec_phone_<?php echo $n; ?>" class="form-control" maxlength="11" 
                                   placeholder="09XXXXXXXXX or 9XXXXXXXXX" 
                                   value="<?php echo htmlspecialchars($ec_f[$i]['phone']); ?>">
                            <div class="form-text small">Enter 10-11 digit Philippine number</div>
                          </div>
                          <div class="col-12">
                            <label class="form-label small">Email</label>
                            <input type="email" name="ec_email_<?php echo $n; ?>" class="form-control" value="<?php echo htmlspecialchars($ec_f[$i]['email']); ?>">
                          </div>
                          <div class="col-12">
                            <label class="form-label small">Address</label>
                            <input type="text" name="ec_address_<?php echo $n; ?>" class="form-control" value="<?php echo htmlspecialchars($ec_f[$i]['address']); ?>">
                          </div>
                        </div>
                      </div>
                    </div>
                  <?php endfor; ?>
                </div>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Save Changes</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Toast Container -->
  <div id="toastContainer" class="position-fixed top-0 end-0 p-3" style="z-index:1080;"></div>

  <!-- Bootstrap JS bundle -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // Show modal
    document.getElementById('editProfileBtn')?.addEventListener('click', function(){
      const modal = new bootstrap.Modal(document.getElementById('editProfileModal'));
      modal.show();
    });

    // Preview avatar in modal
    document.getElementById('modalAvatarInput')?.addEventListener('change', function(){
      const f = this.files && this.files[0];
      if (!f) return;
      const max = <?php echo $maxBytes; ?>;
      if (f.size > max) { alert('Avatar must be <= 2MB'); this.value=''; return; }
      const allowed = ['image/jpeg','image/png','image/webp'];
      if (!allowed.includes(f.type)) { alert('Allowed types: JPG, PNG, WEBP'); this.value=''; return; }
      const r = new FileReader();
      r.onload = function(e){ document.getElementById('modalAvatarPreview').src = e.target.result; }
      r.readAsDataURL(f);
    });

    // Phone number input restriction
    document.querySelectorAll('input[type="tel"]').forEach(function(input) {
      input.addEventListener('input', function(e) {
        let value = e.target.value.replace(/\D/g, '');
        
        // Auto-add 0 if starting with 9 and length is 10
        if (value.startsWith('9') && value.length === 10) {
          value = '0' + value;
        }
        
        // Limit to 11 digits maximum
        value = value.substring(0, 11);
        
        // Update the input value
        e.target.value = value;
      });
    });

    // Open modal if server validation required
    <?php if ($openModal): ?>
    document.addEventListener('DOMContentLoaded', function(){
      var m = new bootstrap.Modal(document.getElementById('editProfileModal'));
      m.show();
    });
    <?php endif; ?>

    // Render server messages as Bootstrap toasts
    (function(){
      const toastContainer = document.getElementById('toastContainer');

      // Server-sent messages
      const server = {
        success: <?php echo json_encode($success); ?>,
        errors: <?php echo json_encode(array_values($errors)); ?>
      };

      function createToast(message, variant) {
        const toastEl = document.createElement('div');
        const bgClass = variant === 'success' ? 'toast-success' : 'toast-error';
        toastEl.className = 'toast align-items-center ' + bgClass + ' border-0 mb-2';
        toastEl.setAttribute('role', 'alert');
        toastEl.setAttribute('aria-live', 'assertive');
        toastEl.setAttribute('aria-atomic', 'true');

        toastEl.innerHTML = `
          <div class="d-flex">
            <div class="toast-body text-white" style="white-space:pre-line;">${message}</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
          </div>
        `;
        toastContainer.appendChild(toastEl);

        const bsToast = new bootstrap.Toast(toastEl, { autohide: true, delay: 5000 });
        bsToast.show();
      }

      document.addEventListener('DOMContentLoaded', function(){
        if (server.success) {
          createToast(String(server.success), 'success');
        }
        if (Array.isArray(server.errors) && server.errors.length) {
          server.errors.forEach(function(e){
            if (e) createToast(String(e), 'error');
          });
        }
      });
    })();
  </script>
</body>
</html>