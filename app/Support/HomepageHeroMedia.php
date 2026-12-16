<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class HomepageHeroMedia
{
    public static function webRoot(): string
    {
        if ($configured = config('homepage_hero.public_root')) {
            return rtrim($configured, '/\\');
        }

        // On split Laravel/public_html hosting, upload to the HTTP document
        // root when it contains this site's real entry point and assets.
        $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
        if (is_string($documentRoot) && $documentRoot !== '') {
            $resolvedRoot = realpath($documentRoot);
            if ($resolvedRoot !== false && is_file($resolvedRoot . '/index.php') &&
                is_dir($resolvedRoot . '/frontend/assets')) {
                return $resolvedRoot;
            }
        }

        return WebsiteMedia::webRoot();
    }

    /**
     * Resolve hero URLs against the same public root used when uploading.
     * The optional HERO_PUBLIC_ROOT must affect both writes and reads.
     */
    private static function relativePath(?string $path): ?string
    {
        if (!is_string($path)) {
            return null;
        }

        $path = ltrim(str_replace('\\', '/', trim($path)), '/');
        if ($path === '' || str_contains($path, '..') || str_contains($path, '//') ||
            !preg_match('~^(?:media|frontend|backend)/[A-Za-z0-9 _./()\-]+$~D', $path)) {
            return null;
        }

        return $path;
    }

    public static function exists(?string $path): bool
    {
        $relative = self::relativePath($path);
        if ($relative === null) {
            return false;
        }

        $pathOnConfiguredRoot = self::webRoot() . DIRECTORY_SEPARATOR .
            str_replace('/', DIRECTORY_SEPARATOR, $relative);

        // The fallback preserves images saved under the original web root.
        return is_file($pathOnConfiguredRoot) || WebsiteMedia::exists($relative);
    }

    public static function url(?string $path): string
    {
        $relative = self::relativePath($path);
        return asset($relative !== null && self::exists($relative)
            ? $relative
            : WebsiteMedia::PLACEHOLDER);
    }

    public static function upload(UploadedFile $file): string
    {
        $relativeDirectory = 'media/homepage/hero';
        $directory = self::webRoot() . DIRECTORY_SEPARATOR .
            str_replace('/', DIRECTORY_SEPARATOR, $relativeDirectory);

        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create hero image directory.');
        }
        if (!is_writable($directory)) {
            throw new RuntimeException('Hero image directory is not writable.');
        }

        $name = (string) Str::uuid() . '.' . strtolower($file->extension());
        $savedPath = $directory . DIRECTORY_SEPARATOR . $name;

        try {
            $file->move($directory, $name);
        } catch (Throwable $exception) {
            throw new RuntimeException('Hero image upload failed.', 0, $exception);
        }

        if (!is_file($savedPath) || filesize($savedPath) === 0) {
            throw new RuntimeException('Uploaded hero image could not be verified.');
        }

        // Some shared hosts retain restrictive temporary upload permissions.
        @chmod($savedPath, 0644);
        if (!is_readable($savedPath)) {
            throw new RuntimeException('Uploaded hero image is not readable.');
        }

        return $relativeDirectory . '/' . $name;
    }

    // Keep previous image files for safe rollback; never delete automatically.
}
