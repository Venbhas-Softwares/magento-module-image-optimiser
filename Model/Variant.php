<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model;

use Magento\Framework\Model\AbstractModel;
use Venbhas\ImageOptimiser\Api\Data\VariantInterface;
use Venbhas\ImageOptimiser\Model\ResourceModel\Variant as VariantResource;

class Variant extends AbstractModel implements VariantInterface
{
    protected function _construct(): void
    {
        $this->_init(VariantResource::class);
    }

    public function getEntityId(): ?int
    {
        $id = $this->getData(self::ENTITY_ID);
        return $id !== null ? (int) $id : null;
    }

    public function getQueueItemId(): int
    {
        return (int) $this->getData(self::QUEUE_ITEM_ID);
    }

    public function setQueueItemId(int $id): self
    {
        return $this->setData(self::QUEUE_ITEM_ID, $id);
    }

    public function getWidth(): int
    {
        return (int) $this->getData(self::WIDTH);
    }

    public function setWidth(int $px): self
    {
        return $this->setData(self::WIDTH, $px);
    }

    public function getFormat(): string
    {
        return (string) $this->getData(self::FORMAT);
    }

    public function setFormat(string $format): self
    {
        return $this->setData(self::FORMAT, $format);
    }

    public function getFilePath(): string
    {
        return (string) $this->getData(self::FILE_PATH);
    }

    public function setFilePath(string $filePath): self
    {
        return $this->setData(self::FILE_PATH, $filePath);
    }

    public function getFileSize(): ?int
    {
        $value = $this->getData(self::FILE_SIZE);
        return $value !== null ? (int) $value : null;
    }

    public function setFileSize(?int $bytes): self
    {
        return $this->setData(self::FILE_SIZE, $bytes);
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
