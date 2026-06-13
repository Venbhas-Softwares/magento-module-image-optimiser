<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model\ResourceModel\Variant;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Venbhas\ImageOptimiser\Model\Variant;
use Venbhas\ImageOptimiser\Model\ResourceModel\Variant as VariantResource;

class Collection extends AbstractCollection
{
    protected function _construct(): void
    {
        $this->_init(Variant::class, VariantResource::class);
    }
}
