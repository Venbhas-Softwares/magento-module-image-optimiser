<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Plugin\Ui;

use Magento\MediaGalleryUi\Ui\Component\ImageUploader;

/**
 * After prepare() has set acceptFileTypes and allowedExtensions from private constants,
 * we extend both to include webp and avif. The regex and space-separated extension string
 * must match exactly what the Uppy/jQuery fileupload plugins expect.
 */
class MediaGalleryUploaderPlugin
{
    public function afterPrepare(ImageUploader $subject): void
    {
        $config = (array) $subject->getData('config');
        $config['acceptFileTypes'] = '/(\.|\/)(gif|jpe?g|png|webp|avif)$/i';
        $config['allowedExtensions'] = 'jpg jpeg png gif webp avif';
        $subject->setData('config', $config);
    }
}
