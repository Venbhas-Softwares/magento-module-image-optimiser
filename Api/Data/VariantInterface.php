<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Api\Data;

interface VariantInterface
{
    public const TABLE = 'venbhas_imageoptimiser_variant';

    public const ENTITY_ID     = 'entity_id';
    public const QUEUE_ITEM_ID = 'queue_item_id';
    public const WIDTH         = 'width';
    public const FORMAT        = 'format';
    public const FILE_PATH     = 'file_path';
    public const FILE_SIZE     = 'file_size';
    public const STATUS        = 'status';
    public const FAILURE_REASON = 'failure_reason';
    public const PROCESSED_AT  = 'processed_at';

    public const FORMAT_JPEG = 'jpeg';
    public const FORMAT_PNG  = 'png';
    public const FORMAT_WEBP = 'webp';
    public const FORMAT_AVIF = 'avif';

    public const STATUS_PENDING = 'pending';
    public const STATUS_DONE    = 'done';
    public const STATUS_FAILED  = 'failed';
    public const STATUS_SKIPPED = 'skipped';

    public function getEntityId(): ?int;

    public function getQueueItemId(): int;
    public function setQueueItemId(int $id): self;

    public function getWidth(): int;
    public function setWidth(int $px): self;

    public function getFormat(): string;
    public function setFormat(string $format): self;

    public function getFilePath(): string;
    public function setFilePath(string $filePath): self;

    public function getFileSize(): ?int;
    public function setFileSize(?int $bytes): self;

    public function getStatus(): string;
    public function setStatus(string $status): self;

    public function getFailureReason(): ?string;
    public function setFailureReason(?string $reason): self;

    public function getProcessedAt(): ?string;
    public function setProcessedAt(?string $datetime): self;
}
