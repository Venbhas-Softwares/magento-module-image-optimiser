<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Plugin\Catalog;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product\Gallery\CreateHandler;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Psr\Log\LoggerInterface;
use Venbhas\ImageOptimiser\Model\Config;
use Venbhas\ImageOptimiser\Model\Queue\Publisher;

/**
 * Queues product gallery images for optimisation after CreateHandler moves them
 * from pub/media/tmp/catalog/product/ to their permanent pub/media/catalog/product/ path.
 *
 * FileUploaderSavePlugin skips tmp/ paths, so this plugin is the sole queuing
 * trigger for product gallery uploads.
 */
class ProductGalleryCreatePlugin
{
    private const GALLERY_MEDIA_BASE = 'catalog/product';

    private const EXTENSION_MIME_MAP = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
    ];

    public function __construct(
        private readonly Config $config,
        private readonly Publisher $publisher,
        private readonly Filesystem $filesystem,
        private readonly FileDriver $driver,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param CreateHandler    $subject
     * @param mixed            $result
     * @param ProductInterface $product
     * @param array            $arguments
     * @return mixed
     */
    public function afterExecute(
        CreateHandler $subject,
        mixed $result,
        ProductInterface $product,
        array $arguments = []
    ): mixed {
        if (!$this->config->isEnabled()) {
            return $result;
        }

        $images = $product->getMediaGallery('images');
        if (!is_array($images) || $images === []) {
            return $result;
        }

        $mediaAbsPath = rtrim(
            $this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->getAbsolutePath(),
            '/'
        );

        foreach ($images as $image) {
            if (!empty($image['removed'])) {
                continue;
            }

            $file = (string) ($image['file'] ?? '');
            if ($file === '') {
                continue;
            }

            $ext      = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $mimeType = self::EXTENSION_MIME_MAP[$ext] ?? null;
            if ($mimeType === null) {
                continue;
            }

            $relativePath = self::GALLERY_MEDIA_BASE . '/' . ltrim($file, '/');
            $absPath      = $mediaAbsPath . '/' . $relativePath;

            if (!$this->driver->isExists($absPath)) {
                continue;
            }

            try {
                if ($this->publisher->allVariantsPresent($relativePath, $mimeType)) {
                    continue;
                }
                $this->publisher->publish($relativePath, $absPath);
            } catch (\Throwable $e) {
                $this->logger->error(
                    'Venbhas ImageOptimiser: failed to queue gallery image '
                    . $relativePath . ': ' . $e->getMessage()
                );
            }
        }

        return $result;
    }
}
