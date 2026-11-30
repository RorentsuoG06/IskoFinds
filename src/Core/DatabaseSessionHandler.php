<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use SessionHandlerInterface;
use Throwable;

/**
 * Stores PHP sessions in PostgreSQL/MySQL so serverless deployments (e.g. Vercel)
 * preserve logins and CSRF tokens across container invocations.
 */
class DatabaseSessionHandler implements SessionHandlerInterface
{
    private PDO $pdo;
    private string $driver;
    private int $ttl;
    private ?string $lastReadId = null;
    private ?string $lastReadPayload = null;
    private bool $rowExisted = false;

    public function __construct(PDO $pdo, string $driver, int $ttl = 86400)
    {
        $this->pdo = $pdo;
        $this->driver = $driver;
        $this->ttl = max(300, $ttl);
    }

    public static function registerIfNeeded(): void
    {
        static $registered = false;
        if ($registered || session_status() !== PHP_SESSION_NONE) {
            return;
        }

        $vercelFlag = (string) (getenv("VERCEL") ?: ($_ENV["VERCEL"] ?? $_SERVER["VERCEL"] ?? ""));
        $vercelEnv = (string) (getenv("VERCEL_ENV") ?: ($_ENV["VERCEL_ENV"] ?? $_SERVER["VERCEL_ENV"] ?? ""));
        $isVercel = $vercelFlag === "1" || $vercelEnv !== "";
        $sessionDriver = strtolower((string) (getenv("SESSION_DRIVER") ?: ($_ENV["SESSION_DRIVER"] ?? $_SERVER["SESSION_DRIVER"] ?? "")));
        if (!$isVercel && $sessionDriver !== "database") {
            return;
        }

        try {
            $isHttps = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
                || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https");
            session_set_cookie_params([
                "lifetime" => 86400,
                "path" => "/",
                "secure" => $isHttps,
                "httponly" => true,
                "samesite" => "Lax",
            ]);
            $db = Database::getInstance();
            $handler = new self($db->getConnection(), $db->getDriver());
            session_set_save_handler($handler, true);
            $registered = true;
        } catch (Throwable $e) {
            error_log("DatabaseSessionHandler registration skipped: " . $e->getMessage());
        }
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        try {
            $stmt = $this->pdo->prepare(
                "SELECT payload FROM php_sessions WHERE session_id = :id AND expires_at >= :now LIMIT 1"
            );
            $stmt->execute([
                "id" => $id,
                "now" => time(),
            ]);
            $data = $stmt->fetchColumn();
            $payload = is_string($data) ? $data : "";
            $this->lastReadId = $id;
            $this->lastReadPayload = $payload;
            $this->rowExisted = is_string($data);
            return $payload;
        } catch (Throwable $e) {
            error_log("Session read failed: " . $e->getMessage());
            return "";
        }
    }

    public function write(string $id, string $data): bool
    {
        // Skip redundant DB writes when session payload did not change (or is empty and didn't exist).
        if ($this->lastReadId === $id && $this->lastReadPayload === $data) {
            if ($this->rowExisted || $data === "") {
                return true;
            }
        }

        try {
            $expiresAt = time() + $this->ttl;
            if ($this->driver === "pgsql") {
                $sql = "INSERT INTO php_sessions (session_id, payload, expires_at)
                        VALUES (:id, :payload, :expires_at)
                        ON CONFLICT (session_id) DO UPDATE
                        SET payload = EXCLUDED.payload, expires_at = EXCLUDED.expires_at";
            } else {
                $sql = "INSERT INTO php_sessions (session_id, payload, expires_at)
                        VALUES (:id, :payload, :expires_at)
                        ON DUPLICATE KEY UPDATE payload = VALUES(payload), expires_at = VALUES(expires_at)";
            }

            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                "id" => $id,
                "payload" => $data,
                "expires_at" => $expiresAt,
            ]);
        } catch (Throwable $e) {
            error_log("Session write failed: " . $e->getMessage());
            return false;
        }
    }

    public function destroy(string $id): bool
    {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM php_sessions WHERE session_id = :id");
            return $stmt->execute(["id" => $id]);
        } catch (Throwable $e) {
            error_log("Session destroy failed: " . $e->getMessage());
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false
    {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM php_sessions WHERE expires_at < :now");
            $stmt->execute(["now" => time()]);
            return $stmt->rowCount();
        } catch (Throwable $e) {
            error_log("Session gc failed: " . $e->getMessage());
            return false;
        }
    }
}
