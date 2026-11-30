<?php
require_once __DIR__ . "/env.php";
require_once __DIR__ . "/database_adapter.php";
require_once __DIR__ . "/../src/Core/Database.php";

try {
    $database = \App\Core\Database::getInstance();
    $conn = new AppDatabaseConnection($database->getConnection(), $database->getDriver());
} catch (RuntimeException $exception) {
    die("Unable to connect to the database.");
}
?>
