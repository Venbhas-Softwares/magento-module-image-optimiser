<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Plugin\MediaStorage;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\MediaStorage\Model\File\Uploader;
use Psr\Log\LoggerInterface;
use Venbhas\ImageOptimiser\Model\Config;
use Venbhas\ImageOptimiser\Model\Queue\Publisher;

/**
 * After a file is saved via the MediaStorage uploader, queues variant generation
 * when one or more format/size variants are missing from disk.
 *
 * Accepts JPEG, PNG, WebP, and AVIF uploads — all need responsive fallback + modern variants.
 */
class FileUploaderSavePlugin
{
    private const ELIGIBLE_MIME_TYPES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/webp',
        'image/avif',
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
     * Queue variant generation after a supported image is saved to media storage,
     * unless all expected variants already exist on disk.
     *
     * @param Uploader    $subject
     * @param array|false $result
     * @return array|false
     */
    public function afterSave(Uploader $subject, array|false $result): array|false
    {
        if (!is_array($result) || empty($result['path']) || empty($result['file'])) {
            return $result;
        }

        if (!$this->config->isEnabled()) {
            return $result;
        }

        $mimeType = strtolower((string) ($result['type'] ?? ''));
        if (!in_array($mimeType, self::ELIGIBLE_MIME_TYPES, true)) {
            return $result;
        }

        $absPath = rtrim((string) $result['path'], '/') . '/' . ltrim((string) $result['file'], '/');

        if (!$this->driver->isExists($absPath)) {
            return $result;
        }

        try {
            $mediaDir     = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
            $mediaAbsPath = rtrim($mediaDir->getAbsolutePath(), '/');
            $relativePath = ltrim(str_replace($mediaAbsPath, '', $absPath), '/');

            if ($relativePath === '' || $relativePath === $absPath) {
                return $result;
            }

            // Product gallery images land in tmp/ first and are moved to their permanent
            // location only when the product is saved. Queuing the tmp/ path here causes
            // "source file not found" failures because the consumer runs after the file
            // has already moved. ProductGalleryCreatePlugin handles those paths instead.
            if (str_starts_with($relativePath, 'tmp/')) {
                return $result;
            }

            if ($this->publisher->allVariantsPresent($relativePath, $mimeType)) {
                return $result;
            }

            $this->publisher->publish($relativePath, $absPath);
        } catch (\Throwable $e) {
            $this->logger->error(
                'Venbhas ImageOptimiser: failed to queue upload ' . $absPath . ': ' . $e->getMessage()
            );
        }

        return $result;
    }
}
