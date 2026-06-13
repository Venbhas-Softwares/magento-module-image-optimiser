<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Venbhas\ImageOptimiser\Api\Data\VariantInterface;

class Variant extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init(VariantInterface::TABLE, VariantInterface::ENTITY_ID);
    }

    /**
     * Upsert a variant row; consumer calls this after each width×format file is written.
     *
     * @param array<string, mixed> $data Keys must match VariantInterface column constants.
     */
    public function upsert(array $data): void
    {
        $connection = $this->getConnection();
        $table = $this->getMainTable();

        $connection->insertOnDuplicate(
            $table,
            $data,
            [
                VariantInterface::FILE_PATH,
                VariantInterface::FILE_SIZE,
                VariantInterface::STATUS,
                VariantInterface::FAILURE_REASON,
                VariantInterface::PROCESSED_AT,
            ]
        );
    }
}
