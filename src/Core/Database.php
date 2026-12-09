<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

class Database
{
    private static ?self $instance = null;
    private PDO $pdo;
    private string $driver;

    private function __construct()
    {
        $driver = strtolower((string) env("DB_CONNECTION", "mysql"));
        if (in_array($driver, ["pgsql", "postgres", "postgresql"], true)) {
            $this->driver = "pgsql";
        } elseif ($driver === "mysql") {
            $this->driver = "mysql";
        } else {
            throw new RuntimeException("Unsupported DB_CONNECTION value.");
        }

        if ($this->driver === "pgsql") {
            $host = (string) env("SUPABASE_DB_HOST", env("DB_HOST", "localhost"));
            $port = (string) env("SUPABASE_DB_PORT", env("DB_PORT", "5432"));
            $dbname = (string) env("SUPABASE_DB_NAME", env("DB_NAME", "postgres"));
            $user = (string) env("SUPABASE_DB_USER", env("DB_USER", "postgres"));
            $pass = (string) env("SUPABASE_DB_PASSWORD", env("DB_PASSWORD", ""));
            $sslmode = (string) env("SUPABASE_DB_SSLMODE", "require");
            $dsn = "pgsql:host={$host};port={$port};dbname={$dbname};sslmode={$sslmode}";
        } else {
            $host = (string) env("DB_HOST", "localhost");
            $port = (string) env("DB_PORT", "3306");
            $dbname = (string) env("DB_NAME", "db_pupmarket");
            $user = (string) env("DB_USER", "root");
            $pass = (string) env("DB_PASS", "");
            $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
        }

        $pdoOptions = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        try {
            $this->pdo = $this->connectWithFallback($dsn, $user, $pass, $pdoOptions, $host, $port, $dbname, $sslmode ?? null);
            $this->pdo->exec(
                $this->driver === "pgsql"
                ? "SET TIME ZONE 'UTC'"
                : "SET time_zone = '+00:00'"
            );
        } catch (PDOException $e) {
            error_log("Database connection failed: " . $e->getMessage());
            throw new RuntimeException("Unable to connect to the database.", 0, $e);
        }
    }

    private function connectWithFallback(
        string $dsn,
        string $user,
        string $pass,
        array $options,
        string $host,
        string $port,
        string $dbname,
        ?string $sslmode
    ): PDO {
        try {
            return new PDO($dsn, $user, $pass, $options);
        } catch (PDOException $firstError) {
            if (
                $this->driver !== "pgsql" ||
                filter_var($host, FILTER_VALIDATE_IP) !== false ||
                stripos($firstError->getMessage(), "could not translate host name") === false
            ) {
                throw $firstError;
            }

            $ips = [];
            $records = @dns_get_record($host, DNS_A);
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (!empty($record["ip"]) && filter_var($record["ip"], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                        $ips[] = (string) $record["ip"];
                    }
                }
            }
            if ($ips === []) {
                $resolved = gethostbyname($host);
                if ($resolved !== $host && filter_var($resolved, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    $ips[] = $resolved;
                }
            }

            $lastError = $firstError;
            foreach (array_values(array_unique($ips)) as $ip) {
                $fallbackDsn = "pgsql:host={$host};hostaddr={$ip};port={$port};dbname={$dbname};sslmode=" . ($sslmode ?? "require");
                try {
                    return new PDO($fallbackDsn, $user, $pass, $options);
                } catch (PDOException $retryError) {
                    $lastError = $retryError;
                }
            }

            throw $lastError;
        }
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection(): PDO
    {
        return $this->pdo;
    }

    public function getDriver(): string
    {
        return $this->driver;
    }
}
