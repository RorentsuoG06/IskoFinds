<?php
declare(strict_types=1);

if (!function_exists("appTimezone")) {
    function appTimezone(): DateTimeZone
    {
        static $timezone = null;
        if ($timezone instanceof DateTimeZone) {
            return $timezone;
        }

        $configured = function_exists("env")
            ? trim((string) env("APP_TIMEZONE", "Asia/Manila"))
            : "Asia/Manila";

        if ($configured === "") {
            $configured = "Asia/Manila";
        }

        try {
            $timezone = new DateTimeZone($configured);
        } catch (Throwable) {
            $timezone = new DateTimeZone("Asia/Manila");
        }

        return $timezone;
    }
}

if (!function_exists("formatUtcTimestamp")) {
    function formatUtcTimestamp(?string $utcTimestamp, string $format = "M j, Y · g:i A"): string
    {
        $raw = trim((string) ($utcTimestamp ?? ""));
        if ($raw === "") {
            return "";
        }

        try {
            $dt = new DateTimeImmutable($raw, new DateTimeZone("UTC"));
            return $dt->setTimezone(appTimezone())->format($format);
        } catch (Throwable) {
            return $raw;
        }
    }
}

if (!function_exists("formatNowInAppTimezone")) {
    function formatNowInAppTimezone(string $format = "M j, Y · g:i A"): string
    {
        return (new DateTimeImmutable("now", appTimezone()))->format($format);
    }
}
