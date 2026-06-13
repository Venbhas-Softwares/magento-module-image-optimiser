<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model;

use Magento\Framework\Model\AbstractModel;
use Venbhas\ImageOptimiser\Api\Data\QueueItemInterface;
use Venbhas\ImageOptimiser\Model\ResourceModel\Queue as QueueResource;

class QueueItem extends AbstractModel implements QueueItemInterface
{
    protected function _construct(): void
    {
        $this->_init(QueueResource::class);
    }

    public function getEntityId(): ?int
    {
        $id = $this->getData(self::ENTITY_ID);
        return $id !== null ? (int) $id : null;
    }

    public function getFilePath(): string
    {
        return (string) $this->getData(self::FILE_PATH);
    }

    public function setFilePath(string $filePath): self
    {
        return $this->setData(self::FILE_PATH, $filePath);
    }

    public function getOriginalSize(): int
    {
        return (int) $this->getData(self::ORIGINAL_SIZE);
    }

    public function setOriginalSize(int $bytes): self
    {
        return $this->setData(self::ORIGINAL_SIZE, $bytes);
    }

    public function getOriginalWidth(): int
    {
        return (int) $this->getData(self::ORIGINAL_WIDTH);
    }

    public function setOriginalWidth(int $px): self
    {
        return $this->setData(self::ORIGINAL_WIDTH, $px);
    }

    public function getOriginalHeight(): int
    {
        return (int) $this->getData(self::ORIGINAL_HEIGHT);
    }

    public function setOriginalHeight(int $px): self
    {
        return $this->setData(self::ORIGINAL_HEIGHT, $px);
    }

    public function getWebpStatus(): string
    {
        return (string) $this->getData(self::WEBP_STATUS);
    }

    public function setWebpStatus(string $status): self
    {
        return $this->setData(self::WEBP_STATUS, $status);
    }

    public function getAvifStatus(): string
    {
        return (string) $this->getData(self::AVIF_STATUS);
    }

    public function setAvifStatus(string $status): self
    {
        return $this->setData(self::AVIF_STATUS, $status);
    }

    public function getStatus(): string
    {
        return (string) $this->getData(self::STATUS);
    }

    public function setStatus(string $status): self
    {
        return $this->setData(self::STATUS, $status);
    }

    public function getFailureReason(): ?string
    {
        $value = $this->getData(self::FAILURE_REASON);
        return $value !== null ? (string) $value : null;
    }

    public function setFailureReason(?string $reason): self
    {
        return $this->setData(self::FAILURE_REASON, $reason);
    }

    public function getConfigHash(): string
    {
        return (string) $this->getData(self::CONFIG_HASH);
    }

    public function setConfigHash(string $hash): self
    {
        return $this->setData(self::CONFIG_HASH, $hash);
    }

    public function getQueuedAt(): ?string
    {
        $value = $this->getData(self::QUEUED_AT);
        return $value !== null ? (string) $value : null;
    }

    public function getProcessedAt(): ?string
    {
        $value = $this->getData(self::PROCESSED_AT);
        return $value !== null ? (string) $value : null;
    }

    public function setProcessedAt(?string $datetime): self
    {
        return $this->setData(self::PROCESSED_AT, $datetime);
    }
}
