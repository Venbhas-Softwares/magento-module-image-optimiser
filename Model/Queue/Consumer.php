<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model\Queue;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Psr\Log\LoggerInterface;
use Venbhas\ImageOptimiser\Api\Data\QueueItemInterface;
use Venbhas\ImageOptimiser\Api\Data\VariantInterface;
use Venbhas\ImageOptimiser\Model\Config;
use Venbhas\ImageOptimiser\Model\Converter\AvifConverter;
use Venbhas\ImageOptimiser\Model\Converter\FallbackConverter;
use Venbhas\ImageOptimiser\Model\Converter\WebpConverter;
use Venbhas\ImageOptimiser\Model\Queue\Data\ImageMessage;
use Venbhas\ImageOptimiser\Model\QueueItem;
use Venbhas\ImageOptimiser\Model\QueueItemFactory;
use Venbhas\ImageOptimiser\Model\ResourceModel\Queue as QueueResource;
use Venbhas\ImageOptimiser\Model\ResourceModel\Variant as VariantResource;
use Venbhas\ImageOptimiser\Model\VariantPathResolver;

/**
 * Processes image generation messages from the RabbitMQ queue.
 *
 * For each source image, generates all missing format variants (JPEG/PNG fallback,
 * WebP, AVIF) at every configured width. Variants that already exist on disk are
 * recorded as done without re-generating.
 */
class Consumer
{
    private const FALLBACK_QUALITY = 85;

    public function __construct(
        private readonly Config $config,
        private readonly FallbackConverter $fallbackConverter,
        private readonly WebpConverter $webpConverter,
        private readonly AvifConverter $avifConverter,
        private readonly QueueItemFactory $queueItemFactory,
        private readonly QueueResource $queueResource,
        private readonly VariantResource $variantResource,
        private readonly VariantPathResolver $pathResolver,
        private readonly Filesystem $filesystem,
        private readonly DateTime $dateTime,
        private readonly LoggerInterface $logger,
        private readonly FileDriver $driver
    ) {
    }

    /**
     * Process a single image generation message.
     *
     * Generates all configured width × format variants that do not yet exist on disk.
     * Upserts a row in the variant table for each, then updates the parent queue item
     * with the final composite status.
     *
     * @param ImageMessage $message
     * @return void
     */
    public function process(ImageMessage $message): void
    {
        $filePath = $message->getFilePath();

        /** @var QueueItem $item */
        $item = $this->queueItemFactory->create();
        $this->queueResource->load($item, $filePath, QueueItemInterface::FILE_PATH);

        if (!$item->getEntityId()) {
            $this->logger->error('Venbhas ImageOptimiser: queue entry not found for ' . $filePath);
            return;
        }

        $mediaDir  = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
        $absSource = $mediaDir->getAbsolutePath($filePath);

        if (!$this->driver->isExists($absSource)) {
            $this->failItem($item, 'Source file not found: ' . $filePath);
            return;
        }

        $item->setStatus(QueueItemInterface::STATUS_PROCESSING);
        $this->queueResource->save($item);

        $widths      = $this->config->getGenerationWidths();
        $webpQuality = $this->config->getWebpQuality();
        $avifQuality = $this->config->getAvifQuality();
        $doWebp      = $this->config->isGenerateWebp();
        $doAvif      = $this->config->isGenerateAvif();
        $avifReady   = $doAvif && $this->avifConverter->isAvailable();
        $isCmyk      = $avifReady && $this->avifConverter->isCmyk($absSource);
        $fallbackFmt = $this->detectFallbackFormat($absSource);
        $now         = $this->dateTime->gmtDate();

        $fallbackFailed      = false;
        $webpFailed          = false;
        $avifFailed          = false;
        $firstFailureReason  = null;

        foreach ($widths as $width) {
            // 1. Fallback (JPEG or PNG) — required for all browsers and email clients.
            $variantRel = $this->pathResolver->getPath($filePath, $width, $fallbackFmt);
            $absVariant = $mediaDir->getAbsolutePath($variantRel);
            $this->ensureDir($absVariant);

            if ($this->driver->isExists($absVariant)) {
                $fileSize = $this->safeFileSize($absVariant);
                $this->upsertVariant(
                    (int) $item->getEntityId(),
                    $width,
                    $fallbackFmt,
                    $variantRel,
                    VariantInterface::STATUS_DONE,
                    $fileSize,
                    null,
                    $now
                );
            } else {
                try {
                    $this->fallbackConverter->generate($absSource, $absVariant, $width, self::FALLBACK_QUALITY);
                    $fileSize = $this->safeFileSize($absVariant);
                    $this->upsertVariant(
                        (int) $item->getEntityId(),
                        $width,
                        $fallbackFmt,
                        $variantRel,
                        VariantInterface::STATUS_DONE,
                        $fileSize,
                        null,
                        $now
                    );
                } catch (\Throwable $e) {
                    $this->logger->error(
                        'Venbhas ImageOptimiser fallback failed ['
                        . $filePath . ' @' . $width . 'px]: ' . $e->getMessage()
                    );
                    $this->upsertVariant(
                        (int) $item->getEntityId(),
                        $width,
                        $fallbackFmt,
                        $variantRel,
                        VariantInterface::STATUS_FAILED,
                        null,
                        $e->getMessage(),
                        $now
                    );
                    $firstFailureReason ??= $e->getMessage();
                    $fallbackFailed = true;
                }
            }

            // 2. WebP
            if ($doWebp) {
                $variantRel = $this->pathResolver->getPath($filePath, $width, VariantInterface::FORMAT_WEBP);
                $absVariant = $mediaDir->getAbsolutePath($variantRel);
                $this->ensureDir($absVariant);

                if ($this->driver->isExists($absVariant)) {
                    $fileSize = $this->safeFileSize($absVariant);
                    $this->upsertVariant(
                        (int) $item->getEntityId(),
                        $width,
                        VariantInterface::FORMAT_WEBP,
                        $variantRel,
                        VariantInterface::STATUS_DONE,
                        $fileSize,
                        null,
                        $now
                    );
                } else {
                    try {
                        $this->webpConverter->generate($absSource, $absVariant, $width, $webpQuality);
                        $fileSize = $this->safeFileSize($absVariant);
                        $this->upsertVariant(
                            (int) $item->getEntityId(),
                            $width,
                            VariantInterface::FORMAT_WEBP,
                            $variantRel,
                            VariantInterface::STATUS_DONE,
                            $fileSize,
                            null,
                            $now
                        );
                    } catch (\Throwable $e) {
                        $this->logger->error(
                            'Venbhas ImageOptimiser WebP failed ['
                            . $filePath . ' @' . $width . 'px]: ' . $e->getMessage()
                        );
                        $this->upsertVariant(
                            (int) $item->getEntityId(),
                            $width,
                            VariantInterface::FORMAT_WEBP,
                            $variantRel,
                            VariantInterface::STATUS_FAILED,
                            null,
                            $e->getMessage(),
                            $now
                        );
                        $firstFailureReason ??= $e->getMessage();
                        $webpFailed = true;
                    }
                }
            }

            // 3. AVIF
            if ($doAvif) {
                $variantRel = $this->pathResolver->getPath($filePath, $width, VariantInterface::FORMAT_AVIF);
                $absVariant = $mediaDir->getAbsolutePath($variantRel);

                if (!$avifReady) {
                    $this->upsertVariant(
                        (int) $item->getEntityId(),
                        $width,
                        VariantInterface::FORMAT_AVIF,
                        $variantRel,
                        VariantInterface::STATUS_SKIPPED,
                        null,
                        QueueItemInterface::AVIF_STATUS_SKIPPED_NO_IMAGICK,
                        $now
                    );
                } elseif ($isCmyk) {
                    $this->upsertVariant(
                        (int) $item->getEntityId(),
                        $width,
                        VariantInterface::FORMAT_AVIF,
                        $variantRel,
                        VariantInterface::STATUS_SKIPPED,
                        null,
                        QueueItemInterface::AVIF_STATUS_SKIPPED_CMYK,
                        $now
                    );
                } elseif ($this->driver->isExists($absVariant)) {
                    $fileSize = $this->safeFileSize($absVariant);
                    $this->upsertVariant(
                        (int) $item->getEntityId(),
                        $width,
                        VariantInterface::FORMAT_AVIF,
                        $variantRel,
                        VariantInterface::STATUS_DONE,
                        $fileSize,
                        null,
                        $now
                    );
                } else {
                    $this->ensureDir($absVariant);
                    try {
                        $this->avifConverter->generate($absSource, $absVariant, $width, $avifQuality);
                        $fileSize = $this->safeFileSize($absVariant);
                        $this->upsertVariant(
                            (int) $item->getEntityId(),
                            $width,
                            VariantInterface::FORMAT_AVIF,
                            $variantRel,
                            VariantInterface::STATUS_DONE,
                            $fileSize,
                            null,
                            $now
                        );
                    } catch (\Throwable $e) {
                        $this->logger->error(
                            'Venbhas ImageOptimiser AVIF failed ['
                            . $filePath . ' @' . $width . 'px]: ' . $e->getMessage()
                        );
                        $this->upsertVariant(
                            (int) $item->getEntityId(),
                            $width,
                            VariantInterface::FORMAT_AVIF,
                            $variantRel,
                            VariantInterface::STATUS_FAILED,
                            null,
                            $e->getMessage(),
                            $now
                        );
                        $firstFailureReason ??= $e->getMessage();
                        $avifFailed = true;
                    }
                }
            }
        }

        $webpStatus = match (true) {
            !$doWebp    => QueueItemInterface::WEBP_STATUS_DONE,
            $webpFailed => QueueItemInterface::WEBP_STATUS_FAILED,
            default     => QueueItemInterface::WEBP_STATUS_DONE,
        };

        $avifStatus = match (true) {
            !$doAvif    => QueueItemInterface::AVIF_STATUS_SKIPPED_NO_IMAGICK,
            !$avifReady => QueueItemInterface::AVIF_STATUS_SKIPPED_NO_IMAGICK,
            $isCmyk     => QueueItemInterface::AVIF_STATUS_SKIPPED_CMYK,
            $avifFailed => QueueItemInterface::AVIF_STATUS_FAILED,
            default     => QueueItemInterface::AVIF_STATUS_DONE,
        };

        $compositeStatus = ($fallbackFailed || $webpFailed || $avifFailed)
            ? QueueItemInterface::STATUS_FAILED
            : QueueItemInterface::STATUS_DONE;

        $item->setWebpStatus($webpStatus)
            ->setAvifStatus($avifStatus)
            ->setStatus($compositeStatus)
            ->setConfigHash($this->config->computeHash())
            ->setProcessedAt($now)
            ->setFailureReason($compositeStatus === QueueItemInterface::STATUS_FAILED ? $firstFailureReason : null);

        $this->queueResource->save($item);
    }

    /**
     * Determine the fallback format (jpeg or png) from the actual image type on disk.
     *
     * PNG images produce PNG variants to preserve transparency.
     * All other formats produce JPEG variants.
     *
     * @param string $absSource Absolute path to the source image
     * @return string FORMAT_PNG or FORMAT_JPEG
     */
    private function detectFallbackFormat(string $absSource): string
    {
        try {
            $contents = $this->driver->fileGetContents($absSource);
            $info     = getimagesizefromstring($contents);
        } catch (\Exception $e) {
            $info = false;
        }
        if ($info && $info[2] === IMAGETYPE_PNG) {
            return VariantInterface::FORMAT_PNG;
        }
        return VariantInterface::FORMAT_JPEG;
    }

    /**
     * Mark a queue item as failed and log the reason.
     *
     * @param QueueItem $item
     * @param string    $reason
     * @return void
     */
    private function failItem(QueueItem $item, string $reason): void
    {
        $item->setStatus(QueueItemInterface::STATUS_FAILED)
            ->setWebpStatus(QueueItemInterface::WEBP_STATUS_FAILED)
            ->setAvifStatus(QueueItemInterface::AVIF_STATUS_FAILED)
            ->setFailureReason($reason)
            ->setProcessedAt($this->dateTime->gmtDate());
        $this->queueResource->save($item);
        $this->logger->error('Venbhas ImageOptimiser: ' . $reason);
    }

    /**
     * Upsert a single variant row via the resource model's INSERT … ON DUPLICATE KEY UPDATE.
     *
     * @param int         $queueItemId
     * @param int         $width
     * @param string      $format
     * @param string      $filePath
     * @param string      $status
     * @param int|null    $fileSize
     * @param string|null $failureReason
     * @param string      $processedAt
     * @return void
     */
    private function upsertVariant(
        int $queueItemId,
        int $width,
        string $format,
        string $filePath,
        string $status,
        ?int $fileSize,
        ?string $failureReason,
        string $processedAt
    ): void {
        $this->variantResource->upsert([
            VariantInterface::QUEUE_ITEM_ID  => $queueItemId,
            VariantInterface::WIDTH          => $width,
            VariantInterface::FORMAT         => $format,
            VariantInterface::FILE_PATH      => $filePath,
            VariantInterface::STATUS         => $status,
            VariantInterface::FILE_SIZE      => $fileSize,
            VariantInterface::FAILURE_REASON => $failureReason,
            VariantInterface::PROCESSED_AT   => $processedAt,
        ]);
    }

    /**
     * Create the parent directory of an absolute file path if it does not exist.
     *
     * @param string $absFilePath
     * @return void
     */
    private function ensureDir(string $absFilePath): void
    {
        $dir = $this->driver->getParentDirectory($absFilePath);
        if (!$this->driver->isDirectory($dir)) {
            $this->driver->createDirectory($dir, 0755);
        }
    }

    /**
     * Return the file size in bytes, or null when the file is unreadable.
     *
     * @param string $absPath
     * @return int|null
     */
    private function safeFileSize(string $absPath): ?int
    {
        try {
            $size = (int) ($this->driver->stat($absPath)['size'] ?? 0);
            return $size > 0 ? $size : null;
        } catch (FileSystemException $e) {
            return null;
        }
    }
}
