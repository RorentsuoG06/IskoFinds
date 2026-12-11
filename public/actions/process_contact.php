<?php
require __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Services/ResendService.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../contact.php");
    exit;
}

$name = trim($_POST["name"] ?? "");
$email = trim($_POST["email"] ?? "");
$subject = trim($_POST["subject"] ?? "");
$message = trim($_POST["message"] ?? "");

if ($name === "" || $email === "" || $subject === "" || $message === "") {
    header("Location: ../contact.php?status=empty");
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header("Location: ../contact.php?status=email");
    exit;
}

$query = "INSERT INTO inquiries (name, email, subject, message)
          VALUES (?, ?, ?, ?)";

$stmt = appdb_prepare($conn, $query);

if (!$stmt) {
    header("Location: ../contact.php?status=failed");
    exit;
}

appdb_stmt_bind_param($stmt, "ssss", $name, $email, $subject, $message);

if (appdb_stmt_execute($stmt)) {
    appdb_stmt_close($stmt);
    if (isset($conn) && $conn instanceof AppDatabaseConnection) {
        appdb_close($conn);
    }
    $notify = sendContactInquiryEmailWithResend($name, $email, $subject, $message);
    if (!$notify["success"]) {
        error_log("Contact inquiry email notification failed: " . $notify["error"]);
    }
    header("Location: ../contact.php?status=success");
    exit;
}

appdb_stmt_close($stmt);
if (isset($conn) && $conn instanceof AppDatabaseConnection) {
    appdb_close($conn);
}
header("Location: ../contact.php?status=failed");
exit;
?>
