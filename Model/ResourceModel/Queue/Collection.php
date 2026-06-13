<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model\ResourceModel\Queue;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Venbhas\ImageOptimiser\Model\QueueItem;
use Venbhas\ImageOptimiser\Model\ResourceModel\Queue as QueueResource;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(QueueItem::class, QueueResource::class);
    }
}
