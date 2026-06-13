<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Plugin\PageBuilder;

use Magento\Framework\Controller\ResultInterface;
use Magento\PageBuilder\Controller\Adminhtml\ContentType\Image\Upload;

/**
 * The PageBuilder Upload controller hard-codes setAllowedExtensions(['jpeg','jpg','png','gif'])
 * and checkMimeType(['image/png','image/jpeg','image/gif']). Both calls are intercepted at
 * the base-class level by FileUploaderExtensionsPlugin and FileUploaderMimeTypePlugin, which
 * transparently append webp/avif. This plugin is the controller-level documentation point
 * and provides a hook for future PageBuilder-specific logic.
 */
class ImageUploadPlugin
{
    public function aroundExecute(Upload $subject, callable $proceed): ResultInterface
    {
        return $proceed();
    }
}
