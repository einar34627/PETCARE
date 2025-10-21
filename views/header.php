<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../config/database.php';
// reCAPTCHA secret key
$recaptcha_secret = '6LfKI-0rAAAAACWfJpLGIOhfXPn7HorBiwZVUhkB';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
$error = '';
$mailErrorInfo = '';
$otp_modal = false;

if (!function_exists('sendOTPEmail')) {
    require_once dirname(__DIR__).'/PHPMailer/src/OAuthTokenProvider.php';
    require_once dirname(__DIR__).'/PHPMailer/src/OAuth.php';
    require_once dirname(__DIR__).'/PHPMailer/src/PHPMailer.php';
    require_once dirname(__DIR__).'/PHPMailer/src/SMTP.php';
    require_once dirname(__DIR__).'/PHPMailer/src/Exception.php';
    function sendOTPEmail($toEmail, $otp, &$mailErrorInfo = null) {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com';
            $mail->SMTPAuth = true;
            $mail->Username = 'aleisterleigh@gmail.com';
            $mail->Password = 'mqsrzsgmgteyrvtz';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = 587;
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true,
                    'cafile' => 'C:/xampp/php/extras/ssl/cacert.pem'
                ]
            ];
            $mail->setFrom('aleisterleigh@gmail.com', 'Care Vet Center');
            $mail->addAddress($toEmail);
            $logoHtml = '<div style="text-align:center;margin-bottom:12px;">
                <span style="font-size:2.5em;">🐾</span><br>
                <div style="font-size:1.14em;color:#3876e0;font-family:\'Poppins\',sans-serif;font-weight:600;">Care Vet Center</div>
            </div>';
            $mail->isHTML(true);
            $mail->Subject = 'Your Care Vet Center Login Verification Code';
            $mail->Body = '
                <div style="background:#f5f7fa;border-radius:12px;padding:24px 20px;color:#232736;font-family:\'Poppins\',sans-serif;">
                    ' . $logoHtml . '
                    <p style="color:#2d3748;text-align:center;margin-bottom:18px;font-size:1em;">
                        Login Verification<br>Your OTP code is:
                    </p>
                    <div style="font-size:1.3em;letter-spacing:6px;font-weight:700;color:#4e73df;background:#e2e8f0;padding:10px 0;border-radius:8px;text-align:center;">
                        ' . htmlspecialchars($otp) . '
                    </div>
                    <p style="color:#2d3748;text-align:center;margin-top:16px;">
                        This code expires in 5 minutes.<br>
                        Please do not share this code with anyone.
                    </p>
                </div>
            ';
            $mail->send();
            return true;
        } catch (Exception $e) {
            $mailErrorInfo = $mail->ErrorInfo;
            error_log('PHPMailer error: ' . $mail->ErrorInfo);
            return false;
        }
    }
}

if (isset($_POST['login_submit'])) {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    if (empty($username) || empty($password)) {
        $error = "All fields are required";
    } else {
        $stmt = $conn->prepare("SELECT user_id, username, password, email, role FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                // Check settings table for otp_enabled for this user
                $otp_enabled = true; // default assume OTP required (conservative)
                $stmt2 = $conn->prepare("SELECT otp_enabled FROM settings WHERE user_id = ? LIMIT 1");
                if ($stmt2) {
                    $stmt2->bind_param("i", $user['user_id']);
                    $stmt2->execute();
                    $r = $stmt2->get_result()->fetch_assoc();
                    $stmt2->close();
                    $otp_enabled = ($r && (int)($r['otp_enabled'] ?? 0) === 1);
                }

                if (!$otp_enabled) {
                    // 2FA disabled for this user -> log in directly (no OTP)
                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role'] = $user['role'];
                    session_regenerate_id(true);

                    // Redirect to dashboard depending on role
                    $roleLower = strtolower($user['role'] ?? '');
                    if ($roleLower === 'admin') {
                        header('Location: ../admin/dashboard.php');
                        exit;
                    } elseif ($roleLower === 'staff') {
                        header('Location: ../staff/dashboard.php');
                        exit;
                    } else {
                        header('Location: ../user/dashboard.php');
                        exit;
                    }
                } else {
                    // OTP still required -> do NOT set full session yet; create otp_data and send email
                    $_SESSION['otp_data'] = [
                        'email' => $user['email'],
                        'otp' => str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT),
                        'expires_at' => time() + 300,
                        'attempts' => 0
                    ];
                    $mailErrorInfo = null;
                    $otpSent = sendOTPEmail($user['email'], $_SESSION['otp_data']['otp'], $mailErrorInfo);
                    if (!$otpSent) {
                        $error = 'Failed to send OTP. Reason: ' . $mailErrorInfo;
                        unset($_SESSION['otp_data']);
                    } else {
                        $otp_modal = true;
                    }
                }
            } else {
                $error = "Invalid password";
            }
        } else {
            $error = "Username not found";
        }
    }
}

if (isset($_SESSION['otp_data'])) {
    $otp_modal = true;
}

if (isset($_POST['ajax_register'])) {
    $username = trim($_POST['reg_username']);
    $email = trim($_POST['reg_email']);
    $password = trim($_POST['reg_password']);
    $confirm_password = trim($_POST['reg_confirm_password']);
    $recaptcha_response = $_POST['g-recaptcha-response'] ?? '';
    $response = [
        "success" => false,
        "errors" => [],
        "success_msg" => "",
        "fields" => [
            "reg_username" => false,
            "reg_email" => false,
            "reg_password" => false,
            "reg_confirm_password" => false
        ]
    ];

    if (empty($recaptcha_response)) {
        $response["errors"]["recaptcha"] = "Please complete the reCAPTCHA.";
    } else {
        $recaptcha_verify = file_get_contents(
            "https://www.google.com/recaptcha/api/siteverify?secret=" . $recaptcha_secret . "&response=" . $recaptcha_response
        );
        $recaptcha_verify = json_decode($recaptcha_verify, true);
        if (!$recaptcha_verify["success"]) {
            $response["errors"]["recaptcha"] = "reCAPTCHA verification failed.";
        }
    }

    if (empty($username) || strlen($username) < 3) {
        $response["errors"]["reg_username"] = "Please choose a valid username (minimum 3 characters)";
    }
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $response["errors"]["reg_email"] = "Please enter a valid email address";
    }
    if (empty($password) || strlen($password) < 6) {
        $response["errors"]["reg_password"] = "Password must be at least 6 characters long";
    }
    if ($password !== $confirm_password) {
        $response["errors"]["reg_confirm_password"] = "Passwords must match";
    }
    if (count($response["errors"]) === 0) {
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $response["errors"]["reg_username"] = "Username already exists";
        } else {
            $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $response["errors"]["reg_email"] = "Email already exists";
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (username, email, password) VALUES (?, ?, ?)");
                $stmt->bind_param("sss", $username, $email, $hashed_password);
                if ($stmt->execute()) {
                    $response["success"] = true;
                    $response["success_msg"] = "Registration successful! You can now login.";
                } else {
                    $response["errors"]["main"] = "Registration failed. Please try again.";
                }
            }
        }
    }

    foreach (["reg_username","reg_email","reg_password","reg_confirm_password"] as $field) {
        if ($response["success"]) {
            $response["fields"][$field] = false;
            $response["errors"][$field] = "";
        } else if (empty($response["errors"][$field])) {
            $response["fields"][$field] = true;
        }
    }

    header("Content-Type: application/json");
    echo json_encode($response);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../assets/index.css">
    <link rel="icon" type="image/svg+xml" href="../images/paw-solid-full.svg">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    <style>
     body { font-family: 'Poppins', sans-serif; }
.redirect-blur-bg {
    position: fixed;
    top: 0; left: 0; width: 100vw; height: 100vh;
    background: rgba(56, 118, 224, 0.26);
    backdrop-filter: blur(8px);
    z-index: 1040;
}
.redirect-modal-custom {
    border-radius: 20px !important;
    background: #f5f9ff !important;
    box-shadow: 0 8px 38px rgba(56, 118, 224, 0.21) !important;
    padding: 0 !important;
    text-align: center;
    font-family: 'Poppins',sans-serif;
    min-width: 280px;
    max-width: 400px;
    margin: 0 auto;
}
.redirect-modal-custom .modal-body {
    padding: 32px 18px 28px 18px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}
.redirect-modal-custom .check-circle {
    font-size: 2.2em;
    color: #1bb934;
    margin-bottom: 12px;
    animation: popIn .5s;
}
.redirect-modal-custom .title {
    font-size: 1.08em;
    color: #3876e0;
    font-weight: 700;
    margin-bottom: 8px;
    margin-top: 0;
}
.redirect-modal-custom .desc {
    font-size: 1.04em;
    color: #232736;
    margin-bottom: 18px;
}
.redirect-modal-custom .dashboard-loader {
    display: inline-block;
    border: 4px solid #e2e8f0;
    border-top: 4px solid #3876e0;
    border-radius: 50%;
    width: 32px;
    height: 32px;
    animation: spin 1s linear infinite;
    margin: 0 auto;
    margin-top: 0;
}
@media (max-width: 500px) {
    .redirect-modal-custom { min-width: 200px; max-width: 96vw; }
    .redirect-modal-custom .modal-body { padding: 22px 2vw 22px 2vw; }
}
@keyframes spin {
    0% { transform:rotate(0deg);}
    100% { transform:rotate(360deg);}
}
@keyframes popIn {
    0% { transform: scale(0.3); }
    80% { transform: scale(1.2);}
    100% { transform: scale(1); }
}
.navbar {
    padding: 1rem 0;
    background: rgba(255, 255, 255, 0.95);
    box-shadow: 0 2px 15px rgba(0, 0, 0, 0.1);
}
.navbar-brand { font-size: 1.5rem; font-weight: 600; color: #4e73df; }
.navbar-brand i { font-size: 1.8rem; }
.nav-link { font-weight: 500; color: #2c3e50; padding: 0.5rem 1rem; margin: 0 0.2rem; border-radius: 5px; transition: all 0.3s ease; }
.nav-link:hover { color: #4e73df; background: rgba(78, 115, 223, 0.1); }
.nav-link.active { color: #4e73df; background: rgba(78, 115, 223, 0.1); }
.navbar-nav .btn { padding: 0.5rem 1.5rem; border-radius: 25px; font-weight: 500; margin-left: 0.5rem; }
.btn-login { color: #4e73df; border: 2px solid #4e73df; }
.btn-login:hover { background: #4e73df; color: white; }
.btn-register { background: #4e73df; color: white; border: 2px solid #4e73df; }
.btn-register:hover { background: #2e59d9; border-color: #2e59d9; }
.modal-content { border-radius: 18px; }
.modal-header { border-bottom: none; }
.modal-title { font-weight: 600; }
.form-control:focus { border-color: #4e73df; box-shadow: 0 0 0 0.2rem rgba(78,115,223,0.25); }
.btn-primary { background: #4e73df; border: none; transition: all 0.3s; font-weight: 500; }
.btn-primary:hover { background: #2e59d9; }
.login-modal-header { background: #3876e0; border-top-left-radius: 18px; border-top-right-radius: 18px; padding: 32px 0 18px 0; text-align: center; }
.login-modal-header .fa-paw { color: #fff; margin-right: 10px; font-size: 2em; vertical-align: middle; }
.login-modal-header .modal-title { color: #fff; font-size: 1.32em; font-weight: 600; letter-spacing: 0.01em; display: inline-block; vertical-align: middle; margin: 0; }
.login-modal-close { position: absolute; right: 28px; top: 24px; background: none; border: none; font-size: 1.6em; color: #fff; z-index: 9; transition: color 0.2s; }
.login-modal-close:hover { color: #e2e2e2; }
.login-modal-body { padding: 36px 38px 28px 38px; background: #fff; border-bottom-left-radius: 18px; border-bottom-right-radius: 18px; }
@media (max-width: 450px) { .login-modal-body { padding: 18px 8px 18px 8px; } }
.register-modal-header { background: #3876e0; border-top-left-radius: 18px; border-top-right-radius: 18px; padding: 32px 0 18px 0; text-align: center; }
.register-modal-header .fa-paw { color: #fff; margin-right: 10px; font-size: 2em; vertical-align: middle; }
.register-modal-header .modal-title { color: #fff; font-size: 1.32em; font-weight: 600; letter-spacing: 0.01em; display: inline-block; vertical-align: middle; margin: 0; }
.register-modal-close { position: absolute; right: 28px; top: 24px; background: none; border: none; font-size: 1.6em; color: #fff; z-index: 9; transition: color 0.2s; }
.register-modal-close:hover { color: #e2e2e2; }
.register-modal-body { padding: 36px 38px 28px 38px; background: #fff; border-bottom-left-radius: 18px; border-bottom-right-radius: 18px; }
@media (max-width: 450px) { .register-modal-body { padding: 18px 8px 18px 8px; } }
@media (max-width: 650px) {
    .modal-content, .otp-modal-card { border-radius: 0; }
    .login-modal-header, .register-modal-header { border-radius: 0; }
    .login-modal-body, .register-modal-body { padding: 18px 8px 18px 8px; }
}
@media (max-width: 400px) {
    .modal-content, .otp-modal-card { border-radius: 0; }
    .login-modal-header, .register-modal-header { border-radius: 0; }
    .login-modal-body, .register-modal-body { padding: 8px 2vw 8px 2vw; }
}

/* --- ALIGNMENT FIX FOR VALIDATION ICONS (✔/⚠) --- */
.form-group-flex {
    position: relative;
    display: flex;
    align-items: center;
    width: 100%;
}
.form-group-flex input.form-control {
    width: 100%;
    padding-right: 44px !important;
    box-sizing: border-box;
}
/* Validation icons wrap with fixed width, align to right, icons overlap in one spot */
.validation-icons-flex {
    position: absolute;
    top: 0;
    right: 0;
    height: 100%;
    width: 34px;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0;
    z-index: 10;
    pointer-events: none;
}
/* Individual validation icons, always in same spot */
.input-checkmark,
.input-error {
    position: absolute;
    right: 8px;
    top: 50%;
    transform: translateY(-50%);
    margin: 0;
    width: 18px;
    height: 18px;
    font-size: 12px;
    border-radius: 50%;
    background: none;
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.22s, transform 0.22s;
    pointer-events: none;
}
.input-checkmark.visible {
    opacity: 1;
    background: #1bb934;
    color: #fff;
    box-shadow: 0 0 0 0.5px #1bb934;
    transform: scale(1.0) translateY(-50%);
}
.input-checkmark i { color: #fff; font-size: 12px; margin: 0; }
.input-error.visible {
    opacity: 1;
    background: #fff;
    color: #e05555;
    border: 2px solid #e05555;
    box-shadow: 0 0 0 0.5px #e05555;
    transform: scale(1.0) translateY(-50%);
}
.input-error i { color: #e05555; font-size: 12px; margin: 0; }
/* Responsive fix for icon flush right */
@media (max-width: 650px) {
    .form-group-flex input.form-control { padding-right: 38px !important;}
    .validation-icons-flex { width: 30px; }
    .input-checkmark,
    .input-error { right: 6px; }
}
@media (max-width: 450px) {
    .form-group-flex input.form-control { padding-right: 34px !important;}
    .validation-icons-flex { width: 26px; }
    .input-checkmark,
    .input-error { right: 4px; }
}
@media (max-width: 350px) {
    .form-group-flex input.form-control { padding-right: 22px !important;}
    .validation-icons-flex { width: 20px; }
    .input-checkmark,
    .input-error { right: 2px; }
}
/* --- END VALIDATION ICON ALIGNMENT PATCH --- */

.form-check-success { border-color: #1bb934 !important; box-shadow: 0 0 0 0.14rem rgba(27,185,52,.15); transition: border-color 0.18s, box-shadow 0.18s; }
.form-check-error { border-color: #d23d34 !important; box-shadow: 0 0 0 0.14rem rgba(210,61,52,.10); transition: border-color 0.18s, box-shadow 0.18s; }
.field-error-text {
    margin-top: 7px;
    font-size: 0.98em;
    color: #d23d34;
    transition: opacity 0.25s;
    opacity: 0;
}
.field-error-text.visible {
    opacity: 1;
}
.field-success-text {
    margin-top: 7px;
    font-size: 0.98em;
    color: #1bb934;
    transition: opacity 0.25s;
    opacity: 1;
}
.register-modal-body .alert-danger, .register-modal-body .alert-success {
    margin-bottom: 18px;
    padding-left: 18px;
    font-size:1em;
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.5s;
}
.register-modal-body .alert-danger.show, .register-modal-body .alert-success.show {
    opacity: 1;
    pointer-events: all;
}
.register-modal-body .alert-close {
    background: none;
    border: none;
    font-size: 1.2em;
    color: #333;
    position: absolute;
    right: 14px;
    top: 14px;
    cursor: pointer;
}
.otp-modal-card {
    background: #fff;
    border-radius: 18px;
    padding: 38px 36px 32px 36px;
    max-width: 420px;
    box-shadow: 0 4px 32px rgba(0,0,0,0.10);
    text-align: center;
    position: relative;
    margin: 60px auto;
    animation: fadeIn 0.4s;
}
.otp-modal-card .paw-logo {
    font-size: 2.3em;
    color: #3876e0;
    margin-bottom: 0px;
    display: block;
    line-height: 1;
}
.otp-modal-card .paw-logo-text {
    font-size: 1.11em;
    color: #3876e0;
    margin-bottom: 10px;
    font-weight: 600;
    font-family:'Poppins',sans-serif;
    display: block;
}
.otp-modal-card .close-btn {
    position: absolute;
    top: 18px;
    right: 18px;
    background: #f2f4f7;
    border-radius: 50%;
    border: none;
    width: 32px;
    height: 32px;
    font-size: 1.3em;
    color: #3876e0;
    cursor: pointer;
    z-index: 2;
    box-shadow: 0 2px 6px rgba(78,115,223,0.09);
    transition: background .15s;
}
.otp-modal-card .close-btn:hover {
    background: #c3cfe2;
}
.otp-modal-card h4 {
    color:#232736;
    margin-bottom:10px;
    font-family:'Poppins',sans-serif;
    font-weight:700;
    font-size:1.20em;
    letter-spacing: 0.02em;
}
.otp-modal-card .otp-info {
    color: #3876e0;
    font-size: 1.02em;
    margin-bottom: 8px;
    font-weight: 500;
    line-height: 1.6;
}
.otp-modal-card .otp-info .bold {
    font-weight:700;
    color:#3876e0;
    letter-spacing:0.04em;
}
.otp-modal-card input[type="text"] {
    border-radius: 13px;
    padding: 15px;
    border: 1px solid #e2e8f0;
    margin-bottom: 18px;
    font-size: 1.18em;
    text-align: center;
    letter-spacing: 3px;
    width: 100%;
    background: #f5f7fa;
    font-family:'Poppins',sans-serif;
}
.otp-modal-card .btn-primary {
    padding: 13px 0;
    font-size: 1.10em;
    border-radius: 9px;
    width: 100%;
    box-shadow: none;
    margin-bottom: 8px;
    font-weight:700;
    letter-spacing:0.03em;
    position:relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
}
.otp-modal-card .btn-primary .loader {
    border: 4px solid #e2e8f0;
    border-top: 4px solid #fff;
    border-radius: 50%;
    width: 19px;
    height: 19px;
    animation: spin 1s linear infinite;
    display: none;
    vertical-align: middle;
}
.otp-modal-card .btn-primary .btn-text {
    transition: opacity 0.18s;
}
.otp-modal-card .btn-primary.loading .loader {
    display: inline-block;
}
.otp-modal-card .btn-primary.loading .btn-text {
    opacity: 0.6;
}
.otp-modal-card .btn-primary.loading .login-label {
    display: none;
}
.otp-modal-card .btn-primary.loading .logging-label {
    display: inline-block;
    color: #fff;
    font-weight: 500;
    font-size: 1.10em;
}
.otp-modal-card .btn-primary .logging-label {
    display: none;
    font-size: 1.10em;
}
.otp-modal-card .btn-link {
    color: #3876e0;
    font-weight: 500;
    text-decoration: underline;
    font-size: 0.98em;
    padding: 0;
    background: none;
    border: none;
    cursor: pointer;
    display: inline-block;
    margin-bottom: 0;
    margin-top: 8px;
    font-family:'Poppins',sans-serif;
}
.otp-modal-card .btn-link:focus,
.otp-modal-card .btn-link:hover {
    color: #2e59d9;
    text-decoration: underline;
}
.otp-modal-card .success-msg {
    color: #1bb934;
    font-size: 0.98em;
    font-weight: 500;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-top: 16px;
    margin-bottom: -4px;
    animation: fadeIn 0.5s;
}
.otp-modal-card .danger-msg {
    color: #d23d34;
    font-size: 0.98em;
    font-weight: 500;
    display: block;
    margin-top: 16px;
    margin-bottom: -4px;
}
.otp-modal-card .loading-msg {
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.01em;
    color: #3876e0;
    margin-top: 18px;
    font-weight: 500;
    letter-spacing: 0.01em;
}
.otp-modal-card .loader {
    border: 4px solid #e2e8f0;
    border-top: 4px solid #3876e0;
    border-radius: 50%;
    width: 20px;
    height: 20px;
    animation: spin 1s linear infinite;
    margin-right: 10px;
    display: inline-block;
}
.otp-modal-card .checkmark {
    width: 19px;
    height: 19px;
    display: inline-block;
    border-radius: 50%;
    background: #1bb934;
    position: relative;
    margin-right: 10px;
    vertical-align: middle;
    animation: popIn .4s;
}
.otp-modal-card .checkmark:before {
    content: '';
    position: absolute;
    left: 6px;
    top: 3px;
    width: 5px;
    height: 9px;
    border-right: 2.2px solid #fff;
    border-bottom: 2.2px solid #fff;
    transform: rotate(45deg);
}
@keyframes fadeIn {
    0% { opacity: 0; }
    100% { opacity: 1; }
}
.btn-loading {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    opacity: 0.9;
}
.btn-loading .loader {
    display: inline-block;
    width: 19px;
    height: 19px;
    border: 4px solid #e2e8f0;
    border-top: 4px solid #fff;
    border-radius: 50%;
    animation: spin 1s linear infinite;
    margin-right:0;
}
.btn-loading .btn-text {
    opacity: 0.7;
}
.otp-modal-card .otp-input-success {
    border: 2px solid #1bb934 !important;
    box-shadow: 0 0 0 1.3px #1bb934;
    transition: border-color 0.18s, box-shadow 0.18s;
}
.otp-modal-card .otp-check-success {
    display: inline-block !important;
    color: #1bb934 !important;
    font-size: 1.4em !important;
    position: absolute;
    right: 18px;
    top: 50%;
    transform: translateY(-50%);
    background: #fff;
    border-radius: 50%;
}

.form-group-flex {
    position: relative;
}
.form-group-flex input.form-control {
    padding-right: 38px !important;
}
.toggle-eye {
    position: absolute;
    right: 14px;
    top: 50%;
    transform: translateY(-50%);
    border: none;
    background: none;
    width: 28px;
    height: 28px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    color: #4e73df;
}
.toggle-eye i {
    font-size: 1.2em;
}

/* Hide browser default password reveal button (Chrome, Edge, Opera, Brave, etc) */
input[type="password"]::-ms-reveal,
input[type="password"]::-ms-clear {
  display: none;
}
input[type="password"]::-webkit-credentials-auto-fill-button,
input[type="password"]::-webkit-input-password-reveal-button,
input[type="password"]::-webkit-input-password-reveal {
  display: none !important;
}
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg sticky-top">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-paw me-2"></i>
                Care Vet Center
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="#home">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#services">Services</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#about">About Us</a>
                    </li>
                </ul>
                <div class="d-flex align-items-center">
                    <button class="btn btn-login me-2" id="openLoginModal" type="button">Login</button>
                    <button class="btn btn-register" id="openRegisterModal" type="button">Register</button>
                </div>
            </div>
        </div>
    </nav>

    <div class="modal fade" id="loginModal" tabindex="-1" aria-labelledby="loginModalLabel" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content position-relative">
          <div class="login-modal-header position-relative">
            <span><i class="fas fa-paw"></i></span>
            <span class="modal-title" id="loginModalLabel">Login</span>
            <button type="button" class="login-modal-close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
          </div>
          <div class="login-modal-body">
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <form method="POST" action="" class="needs-validation" novalidate id="loginForm">
                <div class="mb-4 position-relative">
                    <label for="username" class="form-label">
                        <i class="fas fa-user me-2"></i>Username
                    </label>
                    <input type="text" class="form-control" id="username" name="username" required
                           placeholder="Enter your username">
                    <div class="invalid-feedback">
                        Please enter your username
                    </div>
                </div>
                <div class="mb-4 position-relative">
                    <label for="password" class="form-label">
                        <i class="fas fa-lock me-2"></i>Password
                    </label>
                    <div class="form-group-flex">
                        <input type="password" class="form-control" id="password" name="password" required
                               placeholder="Enter your password" autocomplete="current-password">
                        <button type="button" class="toggle-eye" id="toggleLoginPassword" style="display:none;"><i class="fas fa-eye-slash" id="loginShowEye"></i></button>
                    </div>
                    <div class="invalid-feedback">
                        Please enter your password
                    </div>
                </div>
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary btn-lg" id="loginBtn" name="login_submit">
                        <span class="loader" style="display:none;"></span>
                        <span class="btn-text">
                            <span class="login-label"><i class="fas fa-sign-in-alt me-2"></i>Login</span>
                            <span class="logging-label" style="display:none;">Logging in...</span>
                        </span>
                    </button>
                </div>
                <div class="text-center mt-4">
                    <p class="mb-0">Don't have an account? 
                        <a href="#" id="switchToRegisterModal" class="text-primary fw-bold" data-bs-dismiss="modal">Register here</a>
                    </p>
                </div>
            </form>
          </div>
        </div>
      </div>
    </div>

    <div class="modal fade" id="registerModal" tabindex="-1" aria-labelledby="registerModalLabel" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content position-relative">
          <div class="register-modal-header position-relative">
            <span><i class="fas fa-paw"></i></span>
            <span class="modal-title" id="registerModalLabel">Register</span>
            <button type="button" class="register-modal-close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
          </div>
          <div class="register-modal-body">
            <form class="needs-validation" novalidate id="registerForm" autocomplete="off">
                <div id="registerAlert" style="position:relative;"></div>
                <div class="mb-4 position-relative">
                    <label for="reg_username" class="form-label">
                        <i class="fas fa-user me-2"></i>Username
                    </label>
                    <div class="form-group-flex">
                        <input type="text" class="form-control" id="reg_username" name="reg_username" required
                            pattern="[A-Za-z0-9]{3,}" placeholder="Choose a username" autocomplete="off">
                        <span class="validation-icons-flex">
                            <span class="input-checkmark"><i class="fas fa-check"></i></span>
                            <span class="input-error"><i class="fas fa-exclamation"></i></span>
                        </span>
                    </div>
                    <div class="field-error-text" id="usernameError"></div>
                </div>
                <div class="mb-4 position-relative">
                    <label for="reg_email" class="form-label">
                        <i class="fas fa-envelope me-2"></i>Email address
                    </label>
                    <div class="form-group-flex">
                        <input type="email" class="form-control" id="reg_email" name="reg_email" required
                            placeholder="Enter your email" autocomplete="off">
                        <span class="validation-icons-flex">
                            <span class="input-checkmark"><i class="fas fa-check"></i></span>
                            <span class="input-error"><i class="fas fa-exclamation"></i></span>
                        </span>
                    </div>
                    <div class="field-error-text" id="emailError"></div>
                </div>
                <div class="mb-4 position-relative">
                    <label for="reg_password" class="form-label">
                        <i class="fas fa-lock me-2"></i>Password
                    </label>
                    <div class="form-group-flex">
                        <input type="password" class="form-control" id="reg_password" name="reg_password" required
                            minlength="6" placeholder="Create a password" autocomplete="new-password">
                        <span class="validation-icons-flex">
                            <span class="input-checkmark"><i class="fas fa-check"></i></span>
                            <span class="input-error"><i class="fas fa-exclamation"></i></span>
                        </span>
                    </div>
                    <div class="field-error-text" id="passwordError"></div>
                </div>
                <div class="mb-4 position-relative">
                    <label for="reg_confirm_password" class="form-label">
                        <i class="fas fa-lock me-2"></i>Confirm Password
                    </label>
                    <div class="form-group-flex">
                        <input type="password" class="form-control" id="reg_confirm_password" name="reg_confirm_password"
                            required placeholder="Confirm your password" autocomplete="new-password">
                        <span class="validation-icons-flex">
                            <span class="input-checkmark"><i class="fas fa-check"></i></span>
                            <span class="input-error"><i class="fas fa-exclamation"></i></span>
                        </span>
                    </div>
                    <div class="field-error-text" id="confirmPasswordError"></div>
                </div>
                <div class="mb-4">
                    <div class="g-recaptcha" data-sitekey="6LfKI-0rAAAAANgmdTh6d_1Ed9hV4QqWtEwkYbbg"></div>
                    <div class="field-error-text" id="recaptchaError"></div>
                </div>
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary btn-lg" id="registerBtn" name="register_submit">
                        <span class="loader" style="display:none;"></span>
                        <span class="btn-text">
                            <span class="register-label">Register</span>
                            <span class="registering-label" style="display:none;">Registering...</span>
                        </span>
                    </button>
                </div>
                <div class="text-center mt-4">
                    <p class="mb-0">Already have an account? 
                        <a href="#" id="switchToLoginModal" class="text-primary fw-bold" data-bs-dismiss="modal">Login here</a>
                    </p>
                </div>
            </form>
          </div>
        </div>
      </div>
    </div>

    <?php if ($otp_modal): ?>
    <div class="modal fade show" id="otpModalBackdrop" tabindex="-1" aria-modal="true" style="display: block; background:rgba(0,0,0,0.35);">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content otp-modal-card">
            <button type="button" class="close-btn" id="closeOtpModal" data-bs-dismiss="modal">&times;</button>
            <span class="paw-logo"><i class="fas fa-paw"></i></span>
            <span class="paw-logo-text">Care Vet Center</span>
            <h4>Verify Your Account</h4>
            <div class="otp-info">
                We've sent a verification code to your email.<br>
                Please enter the <span class="bold">6-digit code</span> to continue.
            </div>
            <form id="otpForm" autocomplete="off" style="position:relative;">
                <input type="text" class="form-control" id="otpInput" name="otp" placeholder="Enter 6-digit code" maxlength="6" required pattern="\d{6}" style="padding-right:38px;">
                <span id="otpCheckIcon" class="input-checkmark" style="position:absolute;right:22px;top:57px;display:none;">
                    <i class="fas fa-check-circle"></i>
                </span>
                <button type="submit" class="btn btn-primary" id="verifyOtpBtn">
                    <span class="loader"></span>
                    <span class="btn-text">
                        <span class="login-label">Verify OTP</span>
                        <span class="logging-label">Authorizing...</span>
                    </span>
                </button>
            </form>
            <button class="btn-link" id="resendOtpBtn" type="button">Resend OTP</button>
            <div id="otpMsg"></div>
            <div id="loadingState" class="loading-msg" style="display:none;">
                <span class="loader"></span> Redirecting to dashboard...
            </div>
            <div id="resendState" class="loading-msg" style="display:none;">
                <span class="loader"></span> Resending...
            </div>
            <div id="resendCheck" class="success-msg" style="display:none;">
                <span class="checkmark"></span> A new verification code has been sent to your email.
            </div>
            <?php if (isset($mailErrorInfo) && isset($otpSent) && !$otpSent && !empty($mailErrorInfo)): ?>
                <div class="danger-msg mt-3"><?php echo htmlspecialchars($mailErrorInfo); ?></div>
            <?php endif; ?>
        </div>
      </div>
    </div>
    <div id="redirectBlurBg" class="redirect-blur-bg" style="display:none;"></div>
    <div class="modal fade" id="redirectModal" tabindex="-1" aria-modal="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content redirect-modal-custom">
            <div class="modal-body">
                <div class="check-circle"><i class="fas fa-check-circle"></i></div>
                <div class="title">OTP Verified</div>
                <div class="desc">Redirecting to dashboard...</div>
                <div class="dashboard-loader"></div>
            </div>
        </div>
      </div>
    </div>
    <script>document.body.classList.add('modal-open');</script>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('openLoginModal').onclick = function() {
            var loginModal = new bootstrap.Modal(document.getElementById('loginModal'), {});
            loginModal.show();
        };
        document.getElementById('openRegisterModal').onclick = function() {
            var registerModal = new bootstrap.Modal(document.getElementById('registerModal'), {});
            registerModal.show();
        };
        document.getElementById('switchToRegisterModal').onclick = function() {
            var registerModal = new bootstrap.Modal(document.getElementById('registerModal'), {});
            registerModal.show();
        };
        document.getElementById('switchToLoginModal').onclick = function() {
            var loginModal = new bootstrap.Modal(document.getElementById('loginModal'), {});
            loginModal.show();
        };

        // LOGIN MODAL TOGGLE EYE SHOW/HIDE ONLY WHEN TYPING
        const loginPassword = document.getElementById('password');
        const loginEyeBtn = document.getElementById('toggleLoginPassword');
        const loginEyeIcon = document.getElementById('loginShowEye');

        loginPassword.addEventListener('input', function() {
            if (this.value.length > 0) {
                loginEyeBtn.style.display = 'inline-block';
            } else {
                loginEyeBtn.style.display = 'none';
                loginPassword.type = "password";
                loginEyeIcon.classList.remove('fa-eye');
                loginEyeIcon.classList.add('fa-eye-slash');
            }
        });

        loginEyeBtn.onclick = function() {
            if (loginPassword.type === "password") {
                loginPassword.type = "text";
                loginEyeIcon.classList.remove('fa-eye-slash');
                loginEyeIcon.classList.add('fa-eye');
            } else {
                loginPassword.type = "password";
                loginEyeIcon.classList.remove('fa-eye');
                loginEyeIcon.classList.add('fa-eye-slash');
            }
        };

        const regForm = document.getElementById('registerForm');
        const regFields = {
            reg_username: {
                element: document.getElementById('reg_username'),
                errorDiv: document.getElementById('usernameError'),
                iconCheck: document.getElementById('reg_username').parentElement.querySelector('.input-checkmark'),
                iconErr: document.getElementById('reg_username').parentElement.querySelector('.input-error'),
                validate: function(val) {
                    if (!val || val.length < 3) return "Please choose a valid username (minimum 3 characters)";
                    if (!/^[A-Za-z0-9]{3,}$/.test(val)) return "Please choose a valid username (minimum 3 characters)";
                    return "";
                }
            },
            reg_email: {
                element: document.getElementById('reg_email'),
                errorDiv: document.getElementById('emailError'),
                iconCheck: document.getElementById('reg_email').parentElement.querySelector('.input-checkmark'),
                iconErr: document.getElementById('reg_email').parentElement.querySelector('.input-error'),
                validate: function(val) {
                    if (!val) return "Please enter a valid email address";
                    const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                    if (!re.test(val)) return "Please enter a valid email address";
                    return "";
                }
            },
            reg_password: {
                element: document.getElementById('reg_password'),
                errorDiv: document.getElementById('passwordError'),
                iconCheck: document.getElementById('reg_password').parentElement.querySelector('.input-checkmark'),
                iconErr: document.getElementById('reg_password').parentElement.querySelector('.input-error'),
                validate: function(val) {
                    if (!val || val.length < 6) return "Password must be at least 6 characters long";
                    return "";
                }
            },
            reg_confirm_password: {
                element: document.getElementById('reg_confirm_password'),
                errorDiv: document.getElementById('confirmPasswordError'),
                iconCheck: document.getElementById('reg_confirm_password').parentElement.querySelector('.input-checkmark'),
                iconErr: document.getElementById('reg_confirm_password').parentElement.querySelector('.input-error'),
                validate: function(val) {
                    const pw = regFields.reg_password.element.value;
                    if (!val) return "Passwords must match";
                    if (pw !== val) return "Passwords must match";
                    return "";
                }
            }
        };

        function fieldUIUpdate(field, errorMsg) {
            const el = field.element;
            const iconCheck = field.iconCheck;
            const iconErr = field.iconErr;
            const errorDiv = field.errorDiv;

            if (errorMsg) {
                el.classList.remove('form-check-success');
                el.classList.add('form-check-error');
                iconCheck.classList.remove('visible');
                iconErr.classList.add('visible');
                errorDiv.innerText = errorMsg;
                errorDiv.classList.add('visible');
            } else if (el.value) {
                el.classList.remove('form-check-error');
                el.classList.add('form-check-success');
                iconCheck.classList.add('visible');
                iconErr.classList.remove('visible');
                errorDiv.innerText = "";
                errorDiv.classList.remove('visible');
            } else {
                el.classList.remove('form-check-error', 'form-check-success');
                iconCheck.classList.remove('visible');
                iconErr.classList.remove('visible');
                errorDiv.innerText = "";
                errorDiv.classList.remove('visible');
            }
        }

        function clearFieldUI(field) {
            field.element.classList.remove('form-check-error', 'form-check-success');
            field.iconCheck.classList.remove('visible');
            field.iconErr.classList.remove('visible');
            field.errorDiv.innerText = "";
            field.errorDiv.classList.remove('visible');
        }

        Object.keys(regFields).forEach(function(fieldName){
            regFields[fieldName].element.addEventListener('input', function(){
                let err = regFields[fieldName].validate(this.value);
                fieldUIUpdate(regFields[fieldName], err);
                if(fieldName === 'reg_password') {
                    let confirmErr = regFields.reg_confirm_password.validate(regFields.reg_confirm_password.element.value);
                    fieldUIUpdate(regFields.reg_confirm_password, confirmErr);
                }
            });
        });

        regForm.addEventListener('submit', function(e){
            e.preventDefault();
            Object.values(regFields).forEach(clearFieldUI);

            var btn = document.getElementById('registerBtn');
            btn.classList.add('btn-loading');
            btn.querySelector('.loader').style.display = 'inline-block';
            btn.querySelector('.register-label').style.display = 'none';
            btn.querySelector('.registering-label').style.display = 'inline-block';
            btn.querySelector('.btn-text').style.opacity = '0.8';

            var form = this;
            var xhr = new XMLHttpRequest();
            xhr.open("POST", "", true);
            xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
            var params = [
                "ajax_register=1",
                "reg_username=" + encodeURIComponent(form.reg_username.value),
                "reg_email=" + encodeURIComponent(form.reg_email.value),
                "reg_password=" + encodeURIComponent(form.reg_password.value),
                "reg_confirm_password=" + encodeURIComponent(form.reg_confirm_password.value),
                "g-recaptcha-response=" + encodeURIComponent(document.querySelector('textarea[name=\"g-recaptcha-response\"]') ? document.querySelector('textarea[name=\"g-recaptcha-response\"]').value : '')
            ];
            xhr.onload = function() {
                btn.classList.remove('btn-loading');
                btn.querySelector('.loader').style.display = 'none';
                btn.querySelector('.register-label').style.display = 'inline-block';
                btn.querySelector('.registering-label').style.display = 'none';
                btn.querySelector('.btn-text').style.opacity = '1';

                var res = {};
                try { res = JSON.parse(this.responseText); } catch(e) {}

                var alertBox = document.getElementById('registerAlert');
                alertBox.innerHTML = '';
                alertBox.style.position = 'relative';

                if (res.errors && (
                    res.errors.main || res.errors.reg_username || res.errors.reg_email ||
                    res.errors.reg_password || res.errors.reg_confirm_password || res.errors.recaptcha
                )) {
                    let errorMsgArr = [];
                    if (res.errors.main) errorMsgArr.push(res.errors.main);
                    Object.keys(regFields).forEach(function(field){
                        if (res.errors[field]) errorMsgArr.push(res.errors[field]);
                    });
                    if (res.errors.recaptcha) {
                        errorMsgArr.push(res.errors.recaptcha);
                        document.getElementById('recaptchaError').innerText = res.errors.recaptcha;
                        document.getElementById('recaptchaError').classList.add('visible');
                    } else {
                        document.getElementById('recaptchaError').innerText = '';
                        document.getElementById('recaptchaError').classList.remove('visible');
                    }
                    let errorMsg = errorMsgArr.join('<br>');
                    let alert = document.createElement('div');
                    alert.className = 'alert alert-danger show';
                    alert.role = 'alert';
                    alert.innerHTML = '<i class="fas fa-exclamation-circle me-2"></i>' + errorMsg + '<button type="button" class="alert-close" aria-label="Close">&times;</button>';
                    alertBox.appendChild(alert);

                    alert.querySelector('.alert-close').onclick = function() {
                        alert.classList.remove('show');
                        setTimeout(()=>alert.remove(), 500);
                    };
                }
                if (res.success) {
                    let alert = document.createElement('div');
                    alert.className = 'alert alert-success show';
                    alert.role = 'alert';
                    alert.innerHTML = '<i class="fas fa-check-circle me-2"></i>' + res.success_msg + '<button type="button" class="alert-close" aria-label="Close">&times;</button>';
                    alertBox.appendChild(alert);

                    setTimeout(function(){
                        alert.classList.remove('show');
                        setTimeout(()=>alert.remove(), 450);
                    }, 3500);

                    alert.querySelector('.alert-close').onclick = function() {
                        alert.classList.remove('show');
                        setTimeout(()=>alert.remove(), 500);
                    };

                    Object.values(regFields).forEach(function(field){
                        field.element.value = '';
                        clearFieldUI(field);
                    });
                    document.getElementById('recaptchaError').innerText = '';
                    document.getElementById('recaptchaError').classList.remove('visible');
                    regForm.classList.remove('was-validated');
                    if (window.grecaptcha) window.grecaptcha.reset();
                } else {
                    Object.keys(regFields).forEach(function(field){
                        let err = (res.errors && res.errors[field]) ? res.errors[field] : regFields[field].validate(regFields[field].element.value);
                        fieldUIUpdate(regFields[field], err);
                    });
                }
            };
            xhr.send(params.join("&"));
        });

        (function () {
            'use strict'
            var forms = document.querySelectorAll('.needs-validation')
            Array.prototype.slice.call(forms)
                .forEach(function (form) {
                    if (form.id !== 'registerForm') {
                        form.addEventListener('submit', function (event) {
                            if (!form.checkValidity()) {
                                event.preventDefault()
                                event.stopPropagation()
                            }
                            form.classList.add('was-validated')
                        }, false)
                    }
                })
        })();

        document.getElementById('loginForm').addEventListener('submit', function(e){
            var btn = document.getElementById('loginBtn');
            btn.classList.add('btn-loading');
            btn.querySelector('.loader').style.display = 'inline-block';
            btn.querySelector('.login-label').style.display = 'none';
            btn.querySelector('.logging-label').style.display = 'inline-block';
            btn.querySelector('.btn-text').style.opacity = '0.8';
        });

        var otpInput = document.getElementById('otpInput');
        var otpCheckIcon = document.getElementById('otpCheckIcon');
        if (otpInput) {
            otpInput.addEventListener('input', function(e) {
                this.value = this.value.replace(/\D/g, '').slice(0,6);
                this.classList.remove('otp-input-success');
                otpCheckIcon.style.display = 'none';
            });
        }

        var otpForm = document.getElementById('otpForm');
        if (otpForm) {
            otpForm.onsubmit = function(e) {
                e.preventDefault();
                var otp = document.getElementById('otpInput').value.trim();
                var otpMsg = document.getElementById('otpMsg');
                var loadingState = document.getElementById('loadingState');
                otpMsg.innerHTML = '';
                document.getElementById('resendOtpBtn').style.display = 'none';
                document.getElementById('resendCheck').style.display = 'none';

                var btn = document.getElementById('verifyOtpBtn');
                btn.classList.add('loading');
                btn.querySelector('.loader').style.display = 'inline-block';
                btn.querySelector('.login-label').style.display = 'none';
                btn.querySelector('.logging-label').style.display = 'inline-block';
                btn.querySelector('.btn-text').style.opacity = '0.6';
                loadingState.style.display = 'flex';

                var xhr = new XMLHttpRequest();
                xhr.open('POST', 'verify_otp.php', true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.onload = function() {
                    btn.classList.remove('loading');
                    btn.querySelector('.loader').style.display = 'none';
                    btn.querySelector('.login-label').style.display = 'inline-block';
                    btn.querySelector('.logging-label').style.display = 'none';
                    btn.querySelector('.btn-text').style.opacity = '1';
                    loadingState.style.display = 'none';
                    var res = {};
                    try { res = JSON.parse(this.responseText); } catch(e) {}
                    if(res.status === 'success') {
                        otpMsg.innerHTML = '';
                        otpInput.classList.add('otp-input-success');
                        otpCheckIcon.classList.add('otp-check-success');
                        otpCheckIcon.style.display = 'inline-block';

                        document.getElementById('redirectBlurBg').style.display = 'block';
                        var redirectModal = new bootstrap.Modal(document.getElementById('redirectModal'), {});
                        redirectModal.show();
                        document.getElementById('otpModalBackdrop').style.display = 'none';
                        setTimeout(function(){
                            document.getElementById('redirectBlurBg').style.display = 'none';
                            if (res.role === 'admin') window.location.href = '../admin/dashboard.php';
                            else if (res.role === 'staff') window.location.href = '../staff/dashboard.php';
                            else window.location.href = '../user/dashboard.php';
                        }, 1800);
                    } else {
                        otpMsg.innerHTML = '<span class="danger-msg">'+(res.message||'Invalid OTP')+'</span>';
                        otpInput.classList.remove('otp-input-success');
                        otpCheckIcon.classList.remove('otp-check-success');
                        otpCheckIcon.style.display = 'none';
                        document.getElementById('resendOtpBtn').style.display = 'inline-block';
                    }
                };
                xhr.send("email=<?php echo htmlspecialchars($_SESSION['otp_data']['email'] ?? ''); ?>&otp=" + encodeURIComponent(otp));
            };
        }

        var resendOtpBtn = document.getElementById('resendOtpBtn');
        if (resendOtpBtn) {
            resendOtpBtn.onclick = function() {
                var otpMsg = document.getElementById('otpMsg');
                var resendState = document.getElementById('resendState');
                var resendCheck = document.getElementById('resendCheck');
                document.getElementById('resendOtpBtn').style.display = 'none';
                resendState.style.display = 'flex';
                resendCheck.style.display = 'none';
                otpMsg.innerHTML = '';
                var xhr = new XMLHttpRequest();
                xhr.open('POST', 'resend_otp.php', true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.onload = function() {
                    resendState.style.display = 'none';
                    var res = {};
                    try { res = JSON.parse(this.responseText); } catch(e) {}
                    if(res.status === 'success') {
                        resendCheck.style.display = 'flex';
                        setTimeout(function() {
                            resendCheck.style.display = 'none';
                            document.getElementById('resendOtpBtn').innerText = 'Resend OTP';
                             document.getElementById('resendOtpBtn').style.display = 'inline-block';
                        }, 1600);
                    } else {
                        otpMsg.innerHTML = '<span class="danger-msg">'+res.message+'</span>';
                        document.getElementById('resendOtpBtn').innerText = 'Resend OTP';
                        document.getElementById('resendOtpBtn').style.display = 'inline-block';
                    }
                };
                xhr.send("email=<?php echo htmlspecialchars($_SESSION['otp_data']['email'] ?? ''); ?>");
            };
        }

        var closeOtpModal = document.getElementById('closeOtpModal');
        if (closeOtpModal) {
            closeOtpModal.onclick = function() {
                var otpModalBackdrop = document.getElementById('otpModalBackdrop');
                if (otpModalBackdrop) otpModalBackdrop.style.display = 'none';
                document.body.classList.remove('modal-open');
            };
        }
    </script>
</body>
</html>