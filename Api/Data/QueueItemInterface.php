<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Api\Data;

interface QueueItemInterface
{
    public const TABLE = 'venbhas_imageoptimiser_queue';

    public const ENTITY_ID      = 'entity_id';
    public const FILE_PATH      = 'file_path';
    public const ORIGINAL_SIZE  = 'original_size';
    public const ORIGINAL_WIDTH = 'original_width';
    public const ORIGINAL_HEIGHT = 'original_height';
    public const WEBP_STATUS    = 'webp_status';
    public const AVIF_STATUS    = 'avif_status';
    public const STATUS         = 'status';
    public const FAILURE_REASON = 'failure_reason';
    public const CONFIG_HASH    = 'config_hash';
    public const QUEUED_AT      = 'queued_at';
    public const PROCESSED_AT   = 'processed_at';

    public const STATUS_PENDING    = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_DONE       = 'done';
    public const STATUS_FAILED     = 'failed';

    public const WEBP_STATUS_PENDING = 'pending';
    public const WEBP_STATUS_DONE    = 'done';
    public const WEBP_STATUS_FAILED  = 'failed';

    public const AVIF_STATUS_PENDING          = 'pending';
    public const AVIF_STATUS_DONE             = 'done';
    public const AVIF_STATUS_FAILED           = 'failed';
    public const AVIF_STATUS_SKIPPED_CMYK     = 'skipped (cmyk)';
    public const AVIF_STATUS_SKIPPED_NO_IMAGICK = 'skipped (no imagick)';

    public function getEntityId(): ?int;

    public function getFilePath(): string;
    public function setFilePath(string $filePath): self;

    public function getOriginalSize(): int;
    public function setOriginalSize(int $bytes): self;

    public function getOriginalWidth(): int;
    public function setOriginalWidth(int $px): self;

    public function getOriginalHeight(): int;
    public function setOriginalHeight(int $px): self;

    public function getWebpStatus(): string;
    public function setWebpStatus(string $status): self;

    public function getAvifStatus(): string;
    public function setAvifStatus(string $status): self;

    public function getStatus(): string;
    public function setStatus(string $status): self;

    public function getFailureReason(): ?string;
    public function setFailureReason(?string $reason): self;

    public function getConfigHash(): string;
    public function setConfigHash(string $hash): self;

    public function getQueuedAt(): ?string;

    public function getProcessedAt(): ?string;
    public function setProcessedAt(?string $datetime): self;
}
