<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Plugin\MediaStorage;

use Magento\Framework\File\Uploader;

/**
 * Intercepts checkMimeType() on the base Uploader so WebP and AVIF pass the explicit MIME
 * type whitelist in PageBuilder's Upload controller (which calls checkMimeType with only
 * image/jpeg, image/png, image/gif). The injection is skipped for non-image lists so that
 * document or CSV uploaders are not affected.
 */
class FileUploaderMimeTypePlugin
{
    private const IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/bmp', 'image/jpg'];
    private const MODERN_MIME_TYPES = ['image/webp', 'image/avif'];

    public function aroundCheckMimeType(
        Uploader $subject,
        callable $proceed,
        array $validTypes = []
    ): bool {
        if (!empty($validTypes) && $this->isImageMimeTypeList($validTypes)) {
            $validTypes = array_values(array_unique(array_merge($validTypes, self::MODERN_MIME_TYPES)));
        }

        return $proceed($validTypes);
    }

    private function isImageMimeTypeList(array $mimeTypes): bool
    {
        foreach ($mimeTypes as $mime) {
            if (in_array(strtolower((string) $mime), self::IMAGE_MIME_TYPES, true)) {
                return true;
            }
        }
        return false;
    }
}
