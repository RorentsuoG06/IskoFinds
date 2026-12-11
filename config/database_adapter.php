<?php

final class AppDatabaseConnection
{
    private PDO $pdo;
    private string $driver;
    private string $lastError = "";
    private int $lastInsertId = 0;

    public function __construct(PDO $pdo, string $driver)
    {
        $this->pdo = $pdo;
        $this->driver = $driver;
    }

    public function prepare(string $sql): AppDatabaseStatement|false
    {
        try {
            $statement = $this->pdo->prepare($sql);
            return $statement === false ? false : new AppDatabaseStatement($this, $statement, $sql);
        } catch (PDOException $exception) {
            $this->lastError = $exception->getMessage();
            return false;
        }
    }

    public function query(string $sql): AppDatabaseResult|bool
    {
        try {
            if (preg_match('/^\s*(SELECT|WITH|SHOW|PRAGMA)\b/i', $sql) === 1) {
                $statement = $this->pdo->query($sql);
                return $statement === false ? false : new AppDatabaseResult($statement);
            }

            $this->pdo->exec($sql);
            return true;
        } catch (PDOException $exception) {
            $this->lastError = $exception->getMessage();
            return false;
        }
    }

    public function beginTransaction(): bool
    {
        try {
            return $this->pdo->beginTransaction();
        } catch (PDOException $exception) {
            $this->lastError = $exception->getMessage();
            return false;
        }
    }

    public function commit(): bool
    {
        try {
            return $this->pdo->commit();
        } catch (PDOException $exception) {
            $this->lastError = $exception->getMessage();
            return false;
        }
    }

    public function rollBack(): bool
    {
        try {
            return $this->pdo->rollBack();
        } catch (PDOException $exception) {
            $this->lastError = $exception->getMessage();
            return false;
        }
    }

    public function close(): void
    {
    }

    public function driver(): string
    {
        return $this->driver;
    }

    public function error(): string
    {
        return $this->lastError;
    }

    public function setError(string $error): void
    {
        $this->lastError = $error;
    }

    public function recordInsertId(string $sql): void
    {
        if ($this->driver !== "pgsql") {
            $this->lastInsertId = (int) $this->pdo->lastInsertId();
            return;
        }

        $identityColumns = [
            "users" => "user_id",
            "inquiries" => "inquiry_id",
            "listing_categories" => "category_id",
            "listing_conditions" => "condition_id",
            "transaction_types" => "transaction_type_id",
            "marketplace_listings" => "listing_id",
            "marketplace_listing_images" => "image_id",
            "marketplace_comments" => "comment_id",
            "marketplace_seller_ratings" => "rating_id",
            "marketplace_reports" => "report_id",
            "chat_user_blocks" => "block_id",
            "chat_flagged_messages" => "flag_id",
            "moderation_keywords" => "keyword_id",
            "marketplace_transactions" => "transaction_id",
            "forum_posts" => "post_id",
            "forum_comments" => "comment_id",
            "user_notifications" => "notification_id",
            "auth_otps" => "otp_id",
            "email_otps" => "otp_id",
            "password_resets" => "reset_id",
        ];
        if (preg_match('/^\s*INSERT\s+INTO\s+"?([a-z_][a-z0-9_]*)"?/i', $sql, $matches) !== 1) {
            return;
        }

        $table = strtolower($matches[1]);
        if (!isset($identityColumns[$table])) {
            return;
        }

        try {
            $tableName = $this->pdo->quote($table);
            $columnName = $this->pdo->quote($identityColumns[$table]);
            $statement = $this->pdo->query(
                "SELECT currval(pg_get_serial_sequence({$tableName}, {$columnName}))"
            );
            $value = $statement->fetchColumn();
            $this->lastInsertId = $value === false || $value === null ? 0 : (int) $value;
        } catch (PDOException $exception) {
            $this->lastError = $exception->getMessage();
            $this->lastInsertId = 0;
        }
    }

    public function insertId(): int
    {
        return $this->lastInsertId;
    }
}

final class AppDatabaseStatement
{
    private AppDatabaseConnection $connection;
    private PDOStatement $statement;
    private string $sql;
    private array $parameters = [];
    private array $boundResults = [];
    private ?array $bufferedRows = null;
    private int $bufferedIndex = 0;
    private string $lastError = "";
    private string $lastErrorCode = "";

    public function __construct(AppDatabaseConnection $connection, PDOStatement $statement, string $sql)
    {
        $this->connection = $connection;
        $this->statement = $statement;
        $this->sql = $sql;
    }

    public function bind_param(string $types, &...$variables): bool
    {
        $this->parameters = [];
        foreach ($variables as &$variable) {
            $this->parameters[] = &$variable;
        }
        unset($variable);
        return true;
    }

    public function execute(): bool
    {
        try {
            $parameters = [];
            foreach ($this->parameters as &$parameter) {
                $parameters[] = $parameter;
            }
            unset($parameter);

            $this->bufferedRows = null;
            $this->bufferedIndex = 0;
            $result = $this->statement->execute($parameters);
            if ($result && preg_match('/^\s*INSERT\b/i', $this->sql) === 1) {
                $this->connection->recordInsertId($this->sql);
            }
            $this->lastError = "";
            $this->lastErrorCode = "";
            return $result;
        } catch (PDOException $exception) {
            $this->lastError = $exception->getMessage();
            $errorInfo = $exception->errorInfo;
            $this->lastErrorCode = is_array($errorInfo) && isset($errorInfo[0])
                ? (string) $errorInfo[0]
                : (string) $exception->getCode();
            $this->connection->setError($this->lastError);
            return false;
        }
    }

    public function bind_result(&...$variables): bool
    {
        $this->boundResults = [];
        foreach ($variables as &$variable) {
            $this->boundResults[] = &$variable;
        }
        unset($variable);
        return true;
    }

    public function fetch(): bool
    {
        if ($this->bufferedRows !== null) {
            if (!isset($this->bufferedRows[$this->bufferedIndex])) {
                return false;
            }
            $row = $this->bufferedRows[$this->bufferedIndex++];
        } else {
            $row = $this->statement->fetch(PDO::FETCH_NUM);
            if ($row === false) {
                return false;
            }
        }

        foreach ($this->boundResults as $index => &$result) {
            $result = $row[$index] ?? null;
        }
        unset($result);
        return true;
    }

    public function get_result(): AppDatabaseResult|false
    {
        if ($this->statement->columnCount() === 0) {
            return false;
        }
        return new AppDatabaseResult($this->statement);
    }

    public function store_result(): bool
    {
        if ($this->bufferedRows === null) {
            $this->bufferedRows = $this->statement->fetchAll(PDO::FETCH_NUM);
            $this->bufferedIndex = 0;
        }
        return true;
    }

    public function num_rows(): int
    {
        if ($this->bufferedRows === null) {
            $this->store_result();
        }
        return count($this->bufferedRows ?? []);
    }

    public function affected_rows(): int
    {
        return $this->statement->rowCount();
    }

    public function error(): string
    {
        return $this->lastError;
    }

    public function errno(): int
    {
        return $this->lastErrorCode === "23505" ? 1062 : (int) $this->lastErrorCode;
    }

    public function free_result(): bool
    {
        $this->bufferedRows = null;
        $this->bufferedIndex = 0;
        return $this->statement->closeCursor();
    }

    public function close(): bool
    {
        return $this->statement->closeCursor();
    }
}

final class AppDatabaseResult
{
    private array $rows;
    private int $index = 0;

    public function __construct(PDOStatement $statement)
    {
        $this->rows = $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function fetch_assoc(): array|null
    {
        if (!isset($this->rows[$this->index])) {
            return null;
        }
        return $this->rows[$this->index++];
    }

    public function num_rows(): int
    {
        return count($this->rows);
    }

    public function free(): void
    {
        $this->rows = [];
        $this->index = 0;
    }
}

function appdb_prepare(AppDatabaseConnection $connection, string $sql): AppDatabaseStatement|false
{
    return $connection->prepare($sql);
}

function appdb_query(AppDatabaseConnection $connection, string $sql): AppDatabaseResult|bool
{
    return $connection->query($sql);
}

function appdb_stmt_bind_param(AppDatabaseStatement $statement, string $types, &...$variables): bool
{
    return $statement->bind_param($types, ...$variables);
}

function appdb_stmt_execute(AppDatabaseStatement $statement): bool
{
    return $statement->execute();
}

function appdb_stmt_bind_result(AppDatabaseStatement $statement, &...$variables): bool
{
    return $statement->bind_result(...$variables);
}

function appdb_stmt_fetch(AppDatabaseStatement $statement): bool
{
    return $statement->fetch();
}

function appdb_stmt_get_result(AppDatabaseStatement $statement): AppDatabaseResult|false
{
    return $statement->get_result();
}

function appdb_stmt_store_result(AppDatabaseStatement $statement): bool
{
    return $statement->store_result();
}

function appdb_stmt_num_rows(AppDatabaseStatement $statement): int
{
    return $statement->num_rows();
}

function appdb_stmt_affected_rows(AppDatabaseStatement $statement): int
{
    return $statement->affected_rows();
}

function appdb_stmt_error(AppDatabaseStatement $statement): string
{
    return $statement->error();
}

function appdb_stmt_errno(AppDatabaseStatement $statement): int
{
    return $statement->errno();
}

function appdb_stmt_free_result(AppDatabaseStatement $statement): bool
{
    return $statement->free_result();
}

function appdb_stmt_close(AppDatabaseStatement $statement): bool
{
    return $statement->close();
}

function appdb_fetch_assoc(AppDatabaseResult $result): array|null
{
    return $result->fetch_assoc();
}

function appdb_num_rows(AppDatabaseResult $result): int
{
    return $result->num_rows();
}

function appdb_free_result(AppDatabaseResult $result): void
{
    $result->free();
}

function appdb_insert_id(AppDatabaseConnection $connection): int
{
    return $connection->insertId();
}

function appdb_close(AppDatabaseConnection $connection): void
{
    $connection->close();
}

function appdb_begin_transaction(AppDatabaseConnection $connection): bool
{
    return $connection->beginTransaction();
}

function appdb_commit(AppDatabaseConnection $connection): bool
{
    return $connection->commit();
}

function appdb_rollback(AppDatabaseConnection $connection): bool
{
    return $connection->rollBack();
}

?>
