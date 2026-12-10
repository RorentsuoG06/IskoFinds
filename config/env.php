<?php
/* Lightweight .env loader for IskoFinds */

if (!function_exists("loadEnvFile")) {
    function loadEnvFile(string $path): void
    {
        if (!is_file($path)) {
            return;
        }

        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === "" || str_starts_with($trimmed, "#")) {
                continue;
            }

            $parts = explode("=", $trimmed, 2);
            if (count($parts) !== 2) {
                continue;
            }

            $name = trim($parts[0]);
            $value = trim($parts[1]);

            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            if ($name === "") {
                continue;
            }

            if (str_starts_with($name, "\xEF\xBB\xBF")) {
                $name = substr($name, 3);
            }

            // Populate request-scoped $_ENV only (never putenv(), which races across threads on Apache mpm_winnt).
            if (
                $name !== "" &&
                !array_key_exists($name, $_ENV) &&
                !array_key_exists($name, $_SERVER) &&
                getenv($name) === false
            ) {
                $_ENV[$name] = $value;
            }
        }
    }

    function env(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, $_ENV)) {
            return (string) $_ENV[$key];
        }
        if (array_key_exists($key, $_SERVER)) {
            return (string) $_SERVER[$key];
        }
        $val = getenv($key);
        if ($val !== false) {
            return (string) $val;
        }
        return $default;
    }

    loadEnvFile(dirname(__DIR__) . "/.env");
}
?>
