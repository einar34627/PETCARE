<?php
// verify_otp.php
// Replaces the existing verify endpoint with logic that:
// - If settings.otp_enabled has been disabled while OTP pending -> allow login without OTP
// - Otherwise validate OTP stored in session and complete login.
//
// Expected POST: email, otp
// Output: JSON { status: 'success'|'error'|'mfa_not_required', ... }

require_once __DIR__ . '/../config/database.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

$input = $_POST;
if (empty($input) && (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false)) {
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
}
$email = trim($input['email'] ?? '');
$otp   = trim($input['otp'] ?? '');

if ($email === '' || $otp === '') {
    echo json_encode(['status' => 'error', 'message' => 'Email and OTP are required.']);
    exit;
}

if (!isset($_SESSION['otp_data'])) {
    echo json_encode(['status' => 'error', 'message' => 'No OTP session found. Please login again.']);
    exit;
}

$otp_data = $_SESSION['otp_data'];
// ensure the request email matches the session
if (($otp_data['email'] ?? '') !== $email) {
    echo json_encode(['status' => 'error', 'message' => 'OTP was not requested for this email.']);
    exit;
}

try {
    // Load user record
    $stmt = $conn->prepare("SELECT user_id, username, role, status FROM users WHERE email = ? LIMIT 1");
    if (!$stmt) throw new Exception('DB prepare failed (users)');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) {
        unset($_SESSION['otp_data']);
        echo json_encode(['status' => 'error', 'message' => 'User not found.']);
        exit;
    }
    if (($user['status'] ?? '') !== 'active') {
        unset($_SESSION['otp_data']);
        echo json_encode(['status' => 'error', 'message' => 'Account inactive.']);
        exit;
    }

    // Re-check settings: if otp_enabled is now 0, allow login without OTP
    $stmt = $conn->prepare("SELECT otp_enabled FROM settings WHERE user_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('i', $user['user_id']);
        $stmt->execute();
        $r = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $otp_enabled_now = ($r && (int)($r['otp_enabled'] ?? 0) === 1);
    } else {
        // if settings table not available, assume OTP required (conservative) — but fallback to allow if session OTP exists
        $otp_enabled_now = true;
    }

    if (!$otp_enabled_now) {
        // 2FA disabled after OTP issued -> allow login without OTP
        unset($_SESSION['otp_data']);
        $_SESSION['user_id'] = (int)$user['user_id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        session_regenerate_id(true);
        echo json_encode(['status' => 'success', 'message' => 'Login successful (2FA disabled).', 'username' => $user['username'], 'role' => $user['role']]);
        exit;
    }

    // OTP still required => check expiry
    if (time() > (int)($otp_data['expires_at'] ?? 0)) {
        unset($_SESSION['otp_data']);
        echo json_encode(['status' => 'error', 'message' => 'OTP expired. Please login again.']);
        exit;
    }

    // attempts protection
    $_SESSION['otp_data']['attempts'] = ($_SESSION['otp_data']['attempts'] ?? 0) + 1;
    if ($_SESSION['otp_data']['attempts'] > 10) {
        unset($_SESSION['otp_data']);
        echo json_encode(['status' => 'error', 'message' => 'Too many attempts. Please login again.']);
        exit;
    }

    // validate otp
    if (!hash_equals((string)($_SESSION['otp_data']['otp'] ?? ''), (string)$otp)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid OTP.']);
        exit;
    }

    // OTP valid -> create full session and complete login
    unset($_SESSION['otp_data']);
    $_SESSION['user_id'] = (int)$user['user_id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    session_regenerate_id(true);

    echo json_encode(['status' => 'success', 'message' => 'OTP verified. Login successful.', 'username' => $user['username'], 'role' => $user['role']]);
    exit;

} catch (Exception $e) {
    error_log("verify_otp.php error: " . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Internal error.']);
    exit;
}