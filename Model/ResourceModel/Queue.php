<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Venbhas\ImageOptimiser\Api\Data\QueueItemInterface;

class Queue extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init(QueueItemInterface::TABLE, QueueItemInterface::ENTITY_ID);
    }
}
