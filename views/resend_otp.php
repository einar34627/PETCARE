<?php
require_once '../config/database.php';
require_once dirname(__DIR__) . '/PHPMailer/src/OAuthTokenProvider.php';
require_once dirname(__DIR__) . '/PHPMailer/src/OAuth.php';
require_once dirname(__DIR__) . '/PHPMailer/src/PHPMailer.php';
require_once dirname(__DIR__) . '/PHPMailer/src/SMTP.php';
require_once dirname(__DIR__) . '/PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

session_start();
header('Content-Type: application/json');

// Accept both form POST and raw JSON
$input = $_POST;
if (empty($input) && (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false)) {
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
}
$email = trim($input['email'] ?? '');

function sendOTPEmail($toEmail, $otp, &$mailErrorInfo = null) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'aleisterleigh@gmail.com'; 
        $mail->Password   = 'mqsrzsgmgteyrvtz';   
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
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

        // Use Unicode paw emoji and Care Vet Center text
        $logoHtml = '<div style="text-align:center;margin-bottom:12px;">
            <span style="font-size:2.5em;">🐾</span><br>
            <div style="font-size:1.14em;color:#3876e0;font-family:\'Poppins\',sans-serif;font-weight:600;">Care Vet Center</div>
        </div>';

        $mail->isHTML(true);
        $mail->Subject = 'Your Care Vet Center Login Verification Code';
        $mail->Body = '
            <div style="background:#f5f7fa;border-radius:14px;padding:24px 20px;color:#232736;font-family:\'Poppins\',sans-serif;box-shadow:0 0 20px rgba(0,0,0,0.07);">
                ' . $logoHtml . '
                <p style="color:#2d3748;text-align:center;margin-bottom:18px;font-size:1.08em;">
                    Login Verification<br>
                    Your OTP code is:
                </p>
                <div style="font-size:2em;letter-spacing:6px;font-weight:700;
                            color:#4e73df;background:#e2e8f0;padding:12px 0;border-radius:8px;text-align:center;">
                    ' . htmlspecialchars($otp) . '
                </div>
                <p style="color:#2d3748;text-align:center;margin-top:16px;">
                    This code expires in 5 minutes.<br>
                    Please do not share this code with anyone.
                </p>
                <hr style="margin:24px 0;border:0;border-top:1px solid #4e73df;">
                <div style="text-align:center;color:#a5a5a5;">
                    Care Vet Center Automated System
                </div>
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

if (empty($email)) {
    echo json_encode(['status' => 'error', 'message' => 'Email is required.']);
    exit;
}
if (!isset($_SESSION['otp_data']) || $_SESSION['otp_data']['email'] !== $email) {
    echo json_encode(['status' => 'error', 'message' => 'No OTP session found for this email. Please login again.']);
    exit;
}
$new_otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
$_SESSION['otp_data']['otp'] = $new_otp;
$_SESSION['otp_data']['expires_at'] = time() + 300;

$mailErrorInfo = null;
$sent = sendOTPEmail($email, $new_otp, $mailErrorInfo);
if (!$sent) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to resend OTP. Reason: ' . $mailErrorInfo
    ]);
    exit;
}
echo json_encode([
    'status' => 'success',
    'message' => 'A new verification code has been sent to your email.'
]);
?>