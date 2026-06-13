<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Plugin\MediaStorage;

use Magento\Framework\File\Uploader;

/**
 * Declared on the base Magento\Framework\File\Uploader so it fires for ALL uploaders —
 * including PageBuilder (which uses the base class directly) and every admin image picker.
 * Appends webp/avif only when the existing extension list already contains at least one
 * image extension, preventing modification of non-image upload contexts.
 */
class FileUploaderExtensionsPlugin
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tiff', 'svg'];
    private const MODERN_EXTENSIONS = ['webp', 'avif'];

    public function aroundSetAllowedExtensions(
        Uploader $subject,
        callable $proceed,
        $extensions = []
    ): Uploader {
        $list = (array) $extensions;

        if ($this->isImageExtensionList($list)) {
            $list = array_values(array_unique(array_merge($list, self::MODERN_EXTENSIONS)));
        }

        return $proceed($list);
    }

    private function isImageExtensionList(array $extensions): bool
    {
        foreach ($extensions as $ext) {
            if (in_array(strtolower((string) $ext), self::IMAGE_EXTENSIONS, true)) {
                return true;
            }
        }
        return false;
    }
}
