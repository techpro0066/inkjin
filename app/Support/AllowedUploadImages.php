<?php

namespace App\Support;

/**
 * Shared allow-list for user-uploaded images (includes HEIC/HEIF).
 */
final class AllowedUploadImages
{
    /** @return list<string> */
    public static function extensions(bool $includeGif = false): array
    {
        $ext = ['jpeg', 'jpg', 'png', 'webp', 'heic', 'heif', 'hif'];
        if ($includeGif) {
            $ext[] = 'gif';
        }

        return $ext;
    }

    public static function mimesRule(bool $includeGif = false): string
    {
        return 'mimes:'.implode(',', self::extensions($includeGif));
    }

    /** @return list<string> */
    public static function mimeTypes(bool $includeGif = false): array
    {
        $mimes = [
            'image/jpeg',
            'image/jpg',
            'image/pjpeg',
            'image/png',
            'image/webp',
            'image/heic',
            'image/heif',
            'image/heic-sequence',
            'image/heif-sequence',
        ];
        if ($includeGif) {
            $mimes[] = 'image/gif';
        }

        return $mimes;
    }

    public static function mimetypesRule(bool $includeGif = false): string
    {
        return 'mimetypes:'.implode(',', self::mimeTypes($includeGif));
    }

    /**
     * Extension + MIME checks so HEIC/HEIF work even when the browser reports odd types.
     *
     * @return list<string>
     */
    public static function validationRules(bool $includeGif = false): array
    {
        return [
            self::mimesRule($includeGif),
            self::mimetypesRule($includeGif),
        ];
    }

    public static function isAllowedExtension(?string $ext): bool
    {
        $ext = strtolower(trim((string) $ext));

        return in_array($ext, self::extensions(true), true);
    }

    public static function isHeic(?string $mime, ?string $ext = null): bool
    {
        $mime = strtolower(trim((string) $mime));
        $ext = strtolower(trim((string) $ext));

        return str_contains($mime, 'heic')
            || str_contains($mime, 'heif')
            || in_array($ext, ['heic', 'heif', 'hif'], true);
    }
}
