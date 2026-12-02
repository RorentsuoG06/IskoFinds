<?php
require_once __DIR__ . "/../../config/resend.php";

/**
 * Sends a 6-digit OTP verification email via the Resend REST API.
 *
 * @return array{success: bool, error: string}
 */
function sendOtpEmailWithResend(string $toEmail, string $otp, string $purpose = "register"): array
{
    $apiKey = RESEND_API_KEY;
    if ($apiKey === "") {
        return [
            "success" => false,
            "error" => "Resend API key is not configured. Set RESEND_API_KEY in .env."
        ];
    }

    if (!function_exists("curl_init")) {
        return [
            "success" => false,
            "error" => "PHP cURL extension is required to send verification emails."
        ];
    }

    if ($purpose === "reset") {
        $heading = "IskoFinds Password Reset";
        $intro = "Use the reset code below to set a new password for your IskoFinds student account:";
        $subject = "IskoFinds Password Reset Code: {$otp}";
        $textBody = "Your IskoFinds password reset code is: {$otp}. This code expires in 10 minutes.";
    } elseif ($purpose === "login") {
        $heading = "IskoFinds Sign-In Code";
        $intro = "Use the one-time code below to sign in to your IskoFinds student account:";
        $subject = "IskoFinds Sign-In Code: {$otp}";
        $textBody = "Your IskoFinds sign-in code is: {$otp}. This code expires in 10 minutes.";
    } else {
        $heading = "IskoFinds Email Verification";
        $intro = "Use the verification code below to complete your IskoFinds student account registration:";
        $subject = "IskoFinds Verification Code: {$otp}";
        $textBody = "Your IskoFinds verification code is: {$otp}. This code expires in 10 minutes.";
    }

    $safeOtp = htmlspecialchars($otp, ENT_QUOTES, "UTF-8");
    $htmlBody = <<<HTML
<div style="font-family: Arial, sans-serif; max-width: 480px; margin: 0 auto; padding: 24px; border: 1px solid #e5e7eb; border-radius: 12px;">
    <h2 style="color: #800000; margin-top: 0;">{$heading}</h2>
    <p style="color: #374151; font-size: 15px; line-height: 1.5;">
        {$intro}
    </p>
    <div style="background: #f9fafb; border: 1px dashed #800000; border-radius: 8px; padding: 16px; text-align: center; margin: 20px 0;">
        <span style="font-size: 28px; font-weight: 700; letter-spacing: 6px; color: #800000;">{$safeOtp}</span>
    </div>
    <p style="color: #6b7280; font-size: 13px; line-height: 1.5; margin-bottom: 0;">
        This code expires in 10 minutes. If you did not request this, you can safely ignore this email.
    </p>
</div>
HTML;

    $payload = json_encode([
        "from" => RESEND_FROM_EMAIL,
        "to" => [$toEmail],
        "subject" => $subject,
        "html" => $htmlBody,
        "text" => $textBody
    ]);

    $ch = curl_init("https://api.resend.com/emails");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer " . $apiKey,
            "Content-Type: application/json"
        ],
        CURLOPT_POSTFIELDS => $payload
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        return [
            "success" => false,
            "error" => "Failed to reach Resend API: " . $curlError
        ];
    }

    if ($httpCode < 200 || $httpCode >= 300) {
        $decoded = json_decode($response, true);
        $apiMessage = is_array($decoded) && isset($decoded["message"])
            ? (string) $decoded["message"]
            : "Resend API returned HTTP {$httpCode}.";
        return [
            "success" => false,
            "error" => $apiMessage
        ];
    }

    return [
        "success" => true,
        "error" => ""
    ];
}

/**
 * Forwards a Contact Us inquiry to the IskoFinds support inbox via Resend.
 *
 * @return array{success: bool, error: string}
 */
function sendContactInquiryEmailWithResend(
    string $senderName,
    string $senderEmail,
    string $subject,
    string $message
): array {
    $apiKey = RESEND_API_KEY;
    if ($apiKey === "" || !function_exists("curl_init")) {
        return ["success" => false, "error" => "Resend is not configured."];
    }

    $toEmail = trim((string) env("CONTACT_NOTIFY_EMAIL", "support_iskofinds@gercayo.dev"));
    if ($toEmail === "") {
        $toEmail = "support_iskofinds@gercayo.dev";
    }

    $safeName = htmlspecialchars($senderName, ENT_QUOTES, "UTF-8");
    $safeEmail = htmlspecialchars($senderEmail, ENT_QUOTES, "UTF-8");
    $safeSubject = htmlspecialchars($subject, ENT_QUOTES, "UTF-8");
    $safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES, "UTF-8"));

    $htmlBody = <<<HTML
<div style="font-family: Arial, sans-serif; max-width: 560px; margin: 0 auto; padding: 24px; border: 1px solid #e5e7eb; border-radius: 12px;">
    <h2 style="color: #800000; margin-top: 0;">New IskoFinds Contact Inquiry</h2>
    <p style="color: #374151; font-size: 14px; margin: 0 0 8px;"><strong>From:</strong> {$safeName} ({$safeEmail})</p>
    <p style="color: #374151; font-size: 14px; margin: 0 0 16px;"><strong>Subject:</strong> {$safeSubject}</p>
    <div style="background: #f9fafb; border-left: 4px solid #800000; border-radius: 6px; padding: 14px; color: #1f2937; font-size: 14px; line-height: 1.6;">
        {$safeMessage}
    </div>
</div>
HTML;

    $textBody = "New IskoFinds Contact Inquiry\n\nFrom: {$senderName} ({$senderEmail})\nSubject: {$subject}\n\n{$message}";

    $payload = json_encode([
        "from" => RESEND_FROM_EMAIL,
        "to" => [$toEmail],
        "reply_to" => $senderEmail,
        "subject" => "[IskoFinds Contact] " . $subject,
        "html" => $htmlBody,
        "text" => $textBody,
    ]);

    $ch = curl_init("https://api.resend.com/emails");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer " . $apiKey,
            "Content-Type: application/json",
        ],
        CURLOPT_POSTFIELDS => $payload,
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false || $httpCode < 200 || $httpCode >= 300) {
        return [
            "success" => false,
            "error" => $curlError !== "" ? $curlError : "HTTP {$httpCode}",
        ];
    }

    return ["success" => true, "error" => ""];
}
?>
