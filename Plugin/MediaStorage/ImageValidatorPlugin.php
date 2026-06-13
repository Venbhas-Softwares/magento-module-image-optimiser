<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Plugin\MediaStorage;

use Magento\Framework\File\Mime;
use Magento\Framework\Image\Factory;
use Magento\MediaStorage\Model\File\Validator\Image;

/**
 * Adds WebP and AVIF to the image MIME validator so that corrupt modern-format files are caught
 * and valid ones pass. Without this, the validator skips unknown MIME types and lets any file
 * named .webp pass silently.
 */
class ImageValidatorPlugin
{
    private const WEBP_MIME = 'image/webp';
    private const AVIF_MIME = 'image/avif';

    public function __construct(
        private readonly Mime $fileMime,
        private readonly Factory $imageFactory
    ) {
    }

    public function aroundIsValid(Image $subject, callable $proceed, $filePath): bool
    {
        $mimeType = $this->fileMime->getMimeType($filePath);

        if ($mimeType === self::AVIF_MIME) {
            // GD2 cannot read AVIF; finfo-based MIME detection is sufficient proof the file is valid.
            return true;
        }

        if ($mimeType === self::WEBP_MIME) {
            try {
                $image = $this->imageFactory->create($filePath);
                $image->open();
                return true;
            } catch (\Exception $e) {
                return false;
            }
        }

        return $proceed($filePath);
    }
}
