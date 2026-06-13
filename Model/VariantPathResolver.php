<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model;

use Venbhas\ImageOptimiser\Api\Data\VariantInterface;

/**
 * Computes variant file paths and determines the appropriate fallback format for a source image.
 */
class VariantPathResolver
{
    private const EXT_MAP = [
        VariantInterface::FORMAT_JPEG => 'jpg',
        VariantInterface::FORMAT_PNG  => 'png',
        VariantInterface::FORMAT_WEBP => 'webp',
        VariantInterface::FORMAT_AVIF => 'avif',
    ];

    /**
     * Build the relative pub/media path for a generated variant file.
     *
     * Example: "catalog/product/a/b/image.jpg" @240 webp → "catalog/product/a/b/image_240.webp"
     * Example: "catalog/product/a/b/image.webp" @480 jpeg → "catalog/product/a/b/image_480.jpg"
     *
     * @param string $relPath Source file path relative to pub/media/
     * @param int    $width   Target width in px
     * @param string $format  One of the FORMAT_* constants
     * @return string
     */
    public function getPath(string $relPath, int $width, string $format): string
    {
        $ext      = self::EXT_MAP[$format] ?? $format;
        $dir      = dirname($relPath);
        $basename = pathinfo($relPath, PATHINFO_FILENAME);
        $prefix   = ($dir !== '' && $dir !== '.') ? $dir . '/' : '';
        return $prefix . $basename . '_' . $width . '.' . $ext;
    }

    /**
     * Determine the fallback format (jpeg or png) from an upload MIME type.
     *
     * PNG sources produce PNG variants to preserve transparency.
     * All other formats (JPEG, WebP, AVIF) produce JPEG variants.
     *
     * @param string $mimeType e.g. 'image/png', 'image/jpeg', 'image/webp'
     * @return string FORMAT_PNG or FORMAT_JPEG
     */
    public function fallbackFormatFromMime(string $mimeType): string
    {
        return strtolower($mimeType) === 'image/png'
            ? VariantInterface::FORMAT_PNG
            : VariantInterface::FORMAT_JPEG;
    }

    /**
     * Determine the fallback format (jpeg or png) from a file path extension.
     *
     * Used when only the relative path is available (e.g. in Publisher checks, CLI scans).
     *
     * @param string $filePath Relative or absolute file path
     * @return string FORMAT_PNG or FORMAT_JPEG
     */
    public function fallbackFormatFromPath(string $filePath): string
    {
        return strtolower(pathinfo($filePath, PATHINFO_EXTENSION)) === 'png'
            ? VariantInterface::FORMAT_PNG
            : VariantInterface::FORMAT_JPEG;
    }
}
