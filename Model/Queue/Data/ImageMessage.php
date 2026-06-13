<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model\Queue\Data;

/**
 * Message DTO published to the venbhas.imageoptimiser.generate queue.
 *
 * Magento's MessageEncoder serialises this via DataObjectProcessor:
 * getFilePath() → {"file_path": "..."} → setFilePath() on decode.
 */
class ImageMessage
{
    /**
     * @var string
     */
    private string $filePath = '';

    /**
     * Get the file path relative to pub/media/.
     *
     * @return string
     */
    public function getFilePath(): string
    {
        return $this->filePath;
    }

    /**
     * Set the file path relative to pub/media/.
     *
     * @param string $filePath
     * @return void
     */
    public function setFilePath(string $filePath): void
    {
        $this->filePath = $filePath;
    }
}
