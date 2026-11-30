<?php
declare(strict_types=1);

/**
 * Handles image uploads and deletions using Supabase Storage when configured
 * (SUPABASE_URL + SUPABASE_SERVICE_ROLE_KEY), with automatic fallback to local
 * public/uploads/ for XAMPP development.
 */

function storageSupabaseConfig(): ?array
{
    $url = rtrim(trim((string) env("SUPABASE_URL", "")), "/");
    $key = trim((string) env("SUPABASE_SERVICE_ROLE_KEY", ""));
    $bucket = trim((string) env("SUPABASE_STORAGE_BUCKET", "pupmarket-uploads"));
    if ($url === "" || $key === "" || $bucket === "") {
        return null;
    }

    return [
        "url" => $url,
        "key" => $key,
        "bucket" => $bucket,
    ];
}

/**
 * Optionally resizes and converts an uploaded image to WebP using GD to keep
 * storage usage low. Returns [bytes, mimeType, extension].
 */
function storagePrepareImagePayload(
    string $tmpPath,
    string $mimeType,
    string $extension,
    int $maxWidth = 1200
): array {
    $rawBytes = @file_get_contents($tmpPath);
    if (!is_string($rawBytes) || $rawBytes === "") {
        return ["bytes" => null, "mime" => $mimeType, "ext" => $extension];
    }

    if (!function_exists("imagewebp") || !function_exists("imagecreatetruecolor")) {
        return ["bytes" => $rawBytes, "mime" => $mimeType, "ext" => $extension];
    }

    $source = match ($mimeType) {
        "image/jpeg" => @imagecreatefromjpeg($tmpPath),
        "image/png" => @imagecreatefrompng($tmpPath),
        "image/webp" => function_exists("imagecreatefromwebp") ? @imagecreatefromwebp($tmpPath) : false,
        default => false,
    };

    if (!$source) {
        return ["bytes" => $rawBytes, "mime" => $mimeType, "ext" => $extension];
    }

    $origW = imagesx($source);
    $origH = imagesy($source);
    $targetW = $origW;
    $targetH = $origH;

    if ($origW > $maxWidth && $maxWidth > 0) {
        $targetW = $maxWidth;
        $targetH = max(1, (int) round($origH * ($maxWidth / $origW)));
    }

    $canvas = imagecreatetruecolor($targetW, $targetH);
    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);
    $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
    imagefill($canvas, 0, 0, $transparent);
    imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetW, $targetH, $origW, $origH);
    imagedestroy($source);

    ob_start();
    $encoded = @imagewebp($canvas, null, 80);
    $webpBytes = ob_get_clean();
    imagedestroy($canvas);

    if ($encoded && is_string($webpBytes) && $webpBytes !== "" && strlen($webpBytes) <= strlen($rawBytes)) {
        return ["bytes" => $webpBytes, "mime" => "image/webp", "ext" => "webp"];
    }

    return ["bytes" => $rawBytes, "mime" => $mimeType, "ext" => $extension];
}

/**
 * Uploads an image to Supabase Storage (if configured) or local public/uploads/<folder>.
 * Returns ["url" => string, "diskPath" => ?string] on success, or null on failure.
 */
function storageUploadImage(
    string $tmpPath,
    string $mimeType,
    string $extension,
    string $folder,
    string $baseName,
    int $maxWidth = 1200
): ?array {
    $folder = trim($folder, "/");
    $prepared = storagePrepareImagePayload($tmpPath, $mimeType, $extension, $maxWidth);
    if (!is_string($prepared["bytes"]) || $prepared["bytes"] === "") {
        return null;
    }

    $fileName = $baseName . "." . $prepared["ext"];
    $supabase = storageSupabaseConfig();

    if ($supabase !== null) {
        $objectPath = $folder . "/" . $fileName;
        $endpoint = $supabase["url"] . "/storage/v1/object/" . rawurlencode($supabase["bucket"]) . "/" . $objectPath;

        $curl = curl_init($endpoint);
        if ($curl === false) {
            error_log("Unable to initialize Supabase Storage upload request.");
            return null;
        }

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $prepared["bytes"],
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer " . $supabase["key"],
                "apikey: " . $supabase["key"],
                "Content-Type: " . $prepared["mime"],
                "x-upsert: true",
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
        ]);

        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($curl);
        curl_close($curl);

        if ($body === false || $status < 200 || $status >= 300) {
            error_log("Supabase Storage upload failed (HTTP {$status}): " . ($curlErr ?: (string) $body));
            return null;
        }

        $publicUrl = $supabase["url"] . "/storage/v1/object/public/" . rawurlencode($supabase["bucket"]) . "/" . $objectPath;
        return [
            "url" => $publicUrl,
            "diskPath" => null,
        ];
    }

    // Local filesystem fallback for XAMPP / persistent disk hosting
    $uploadDir = dirname(__DIR__, 2) . "/public/uploads/" . $folder;
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        error_log("Unable to create local upload directory: " . $uploadDir);
        return null;
    }

    $diskPath = $uploadDir . "/" . $fileName;
    if (@file_put_contents($diskPath, $prepared["bytes"]) === false) {
        error_log("Unable to write uploaded image to local disk: " . $diskPath);
        return null;
    }

    return [
        "url" => "uploads/" . $folder . "/" . $fileName,
        "diskPath" => $diskPath,
    ];
}

/**
 * Deletes an uploaded image from Supabase Storage or local public/uploads/.
 */
function storageDeleteImage(string $imageUrlOrPath): void
{
    $normalized = str_replace("\\", "/", trim($imageUrlOrPath));
    if ($normalized === "") {
        return;
    }

    $supabase = storageSupabaseConfig();
    if ($supabase !== null) {
        $publicPrefix = $supabase["url"] . "/storage/v1/object/public/" . rawurlencode($supabase["bucket"]) . "/";
        if (str_starts_with($normalized, $publicPrefix)) {
            $objectPath = substr($normalized, strlen($publicPrefix));
            if ($objectPath === "" || str_contains($objectPath, "..")) {
                return;
            }
            $endpoint = $supabase["url"] . "/storage/v1/object/" . rawurlencode($supabase["bucket"]) . "/" . $objectPath;
            $curl = curl_init($endpoint);
            if ($curl !== false) {
                curl_setopt_array($curl, [
                    CURLOPT_CUSTOMREQUEST => "DELETE",
                    CURLOPT_HTTPHEADER => [
                        "Authorization: Bearer " . $supabase["key"],
                        "apikey: " . $supabase["key"],
                    ],
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 4,
                    CURLOPT_TIMEOUT => 8,
                ]);
                curl_exec($curl);
                curl_close($curl);
            }
            return;
        }
    }

    if (preg_match('#^uploads/(products|avatars)/([a-zA-Z0-9._-]+)$#', $normalized, $matches) === 1) {
        $filePath = dirname(__DIR__, 2) . "/public/uploads/" . $matches[1] . "/" . $matches[2];
        if (is_file($filePath)) {
            @unlink($filePath);
        }
    }
}
