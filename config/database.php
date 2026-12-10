<?php
require_once __DIR__ . "/env.php";
require_once __DIR__ . "/datetime.php";
require_once __DIR__ . "/database_adapter.php";
require_once __DIR__ . "/../src/Core/Database.php";

try {
    $database = \App\Core\Database::getInstance();
    $conn = new AppDatabaseConnection($database->getConnection(), $database->getDriver());
} catch (RuntimeException $exception) {
    http_response_code(503);
    $scriptName = (string) ($_SERVER["SCRIPT_NAME"] ?? "");
    $accept = (string) ($_SERVER["HTTP_ACCEPT"] ?? "");
    if (str_contains($scriptName, "/api/") || str_contains($accept, "application/json")) {
        header("Content-Type: application/json; charset=UTF-8");
        echo json_encode([
            "success" => false,
            "message" => "Unable to connect to the database."
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }
    die("Unable to connect to the database.");
}
?>
