<?php

require __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../src/Middleware/auth.php";


if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../login.php");
    exit;
}


$email = strtolower(trim($_POST["email"] ?? ""));
$password = $_POST["password"] ?? "";


if ($email === "" || $password === "") {
    header("Location: ../login.php?status=empty");
    exit;
}

if (
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !str_ends_with($email, "@iskolarngbayan.pup.edu.ph")
) {
    header("Location: ../login.php?status=email");
    exit;
}

$query = "SELECT user_id, full_name, username, password
          FROM users
          WHERE email = ?
          LIMIT 1";


$stmt = appdb_prepare($conn, $query);

if (!$stmt) {
    header("Location: ../login.php?status=failed");
    exit;
}


appdb_stmt_bind_param(
    $stmt,
    "s",
    $email
);

appdb_stmt_execute($stmt);

$userId = 0;
$fullName = "";
$dbUsername = "";
$passwordHash = "";

appdb_stmt_bind_result(
    $stmt,
    $userId,
    $fullName,
    $dbUsername,
    $passwordHash
);


if (
    appdb_stmt_fetch($stmt) &&
    password_verify($password, $passwordHash)
) {

    appdb_stmt_close($stmt);

    $rememberMe = ($_POST["remember_me"] ?? "") === "1";
    if ($rememberMe) {
        if (!issueRememberedLogin($conn, (int) $userId)) {
            appdb_close($conn);
            header("Location: ../login.php?status=remember_failed");
            exit;
        }
    } elseif (isset($_COOKIE["pupmarket_remember"]) && !forgetRememberedLogin($conn)) {
        appdb_close($conn);
        header("Location: ../login.php?status=remember_failed");
        exit;
    }

    session_regenerate_id(true);

    $_SESSION["user_id"] = $userId;
    $_SESSION["full_name"] = $fullName;
    $_SESSION["username"] = $dbUsername;
    $_SESSION["login_success"] = true;


    appdb_close($conn);


    header("Location: ../index.php");
    exit;
}


appdb_stmt_close($stmt);
appdb_close($conn);

header("Location: ../login.php?status=invalid");
exit;

?>