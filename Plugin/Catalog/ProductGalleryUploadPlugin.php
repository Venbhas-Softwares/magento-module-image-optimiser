<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Plugin\Catalog;

use Magento\Catalog\Controller\Adminhtml\Product\Gallery\Upload;
use Magento\Framework\Controller\Result\Raw;

/**
 * The product gallery Upload controller builds its allowed-extension list from the private
 * $allowedMimeTypes property. FileUploaderExtensionsPlugin intercepts the resulting
 * setAllowedExtensions() call on the Uploader, and the Gd2 preference handles WebP validation.
 * This plugin exists as the documented interception point for the product gallery upload path
 * and provides a location to add future gallery-specific logic.
 */
class ProductGalleryUploadPlugin
{
    public function aroundExecute(Upload $subject, callable $proceed): Raw
    {
        return $proceed();
    }
}
