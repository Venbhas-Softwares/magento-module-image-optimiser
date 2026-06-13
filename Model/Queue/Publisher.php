<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model\Queue;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\MessageQueue\PublisherInterface;
use Venbhas\ImageOptimiser\Api\Data\QueueItemInterface;
use Venbhas\ImageOptimiser\Api\Data\VariantInterface;
use Venbhas\ImageOptimiser\Model\Config;
use Venbhas\ImageOptimiser\Model\Queue\Data\ImageMessage;
use Venbhas\ImageOptimiser\Model\Queue\Data\ImageMessageFactory;
use Venbhas\ImageOptimiser\Model\QueueItemFactory;
use Venbhas\ImageOptimiser\Model\ResourceModel\Queue as QueueResource;
use Venbhas\ImageOptimiser\Model\VariantPathResolver;

/**
 * Upserts a queue entry in the database and publishes a message to RabbitMQ.
 */
class Publisher
{
    private const TOPIC = 'venbhas.imageoptimiser.generate';

    public function __construct(
        private readonly PublisherInterface $publisher,
        private readonly ImageMessageFactory $messageFactory,
        private readonly QueueItemFactory $queueItemFactory,
        private readonly QueueResource $queueResource,
        private readonly Config $config,
        private readonly FileDriver $driver,
        private readonly Filesystem $filesystem,
        private readonly VariantPathResolver $pathResolver
    ) {
    }

    /**
     * Upsert a queue entry then publish a generation message to RabbitMQ.
     *
     * @param string $filePath Relative to pub/media/
     * @param string $absPath  Absolute filesystem path (used to read dimensions and size)
     * @return void
     */
    public function publish(string $filePath, string $absPath): void
    {
        [$origWidth, $origHeight, $originalSize] = $this->readImageMeta($absPath);

        $item = $this->queueItemFactory->create();
        $this->queueResource->load($item, $filePath, QueueItemInterface::FILE_PATH);

        $item->setFilePath($filePath)
            ->setOriginalSize($originalSize)
            ->setOriginalWidth($origWidth)
            ->setOriginalHeight($origHeight)
            ->setStatus(QueueItemInterface::STATUS_PENDING)
            ->setWebpStatus(QueueItemInterface::WEBP_STATUS_PENDING)
            ->setAvifStatus(QueueItemInterface::AVIF_STATUS_PENDING)
            ->setConfigHash($this->config->computeHash())
            ->setFailureReason(null)
            ->setProcessedAt(null);

        $this->queueResource->save($item);

        /** @var ImageMessage $message */
        $message = $this->messageFactory->create();
        $message->setFilePath($filePath);
        $this->publisher->publish(self::TOPIC, $message);
    }

    /**
     * Reset an existing queue item to pending and re-publish it to RabbitMQ.
     *
     * Unlike publish(), this does not re-read image metadata from disk — the
     * original dimensions and file size already stored in the record are preserved.
     *
     * @param QueueItemInterface $item Already-loaded queue item
     * @return void
     */
    public function requeue(QueueItemInterface $item): void
    {
        $item->setStatus(QueueItemInterface::STATUS_PENDING)
            ->setWebpStatus(QueueItemInterface::WEBP_STATUS_PENDING)
            ->setAvifStatus(QueueItemInterface::AVIF_STATUS_PENDING)
            ->setConfigHash($this->config->computeHash())
            ->setFailureReason(null)
            ->setProcessedAt(null);

        $this->queueResource->save($item);

        /** @var ImageMessage $message */
        $message = $this->messageFactory->create();
        $message->setFilePath($item->getFilePath());
        $this->publisher->publish(self::TOPIC, $message);
    }

    /**
     * Return true when every expected variant file (all widths × all enabled formats)
     * already exists on disk for the given source file.
     *
     * Used by the upload plugin and CLI to avoid unnecessary queue entries.
     *
     * @param string $filePath Relative path to the source file (pub/media/-relative)
     * @param string $mimeType MIME type of the source file (e.g. 'image/png')
     * @return bool
     */
    public function allVariantsPresent(string $filePath, string $mimeType): bool
    {
        $mediaAbsPath = rtrim(
            $this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->getAbsolutePath(),
            '/'
        );

        $fallbackFmt = $this->pathResolver->fallbackFormatFromMime($mimeType);

        $formats = [$fallbackFmt];
        if ($this->config->isGenerateWebp()) {
            $formats[] = VariantInterface::FORMAT_WEBP;
        }
        if ($this->config->isGenerateAvif()) {
            $formats[] = VariantInterface::FORMAT_AVIF;
        }

        foreach ($this->config->getGenerationWidths() as $width) {
            foreach ($formats as $format) {
                $abs = $mediaAbsPath . '/' . $this->pathResolver->getPath($filePath, $width, $format);
                if (!$this->driver->isExists($abs)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Read image dimensions and file size from an absolute path.
     *
     * Returns [0, 0, 0] when the file does not exist or cannot be read.
     *
     * @param string $absPath
     * @return array{int, int, int} [width, height, filesize]
     */
    private function readImageMeta(string $absPath): array
    {
        if (!$this->driver->isExists($absPath)) {
            return [0, 0, 0];
        }

        $contents = $this->driver->fileGetContents($absPath);
        $info     = getimagesizefromstring($contents);

        try {
            $size = (int) ($this->driver->stat($absPath)['size'] ?? 0);
        } catch (FileSystemException $e) {
            $size = 0;
        }

        return [
            (int) ($info[0] ?? 0),
            (int) ($info[1] ?? 0),
            $size,
        ];
    }
}
