<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Ui\Component\Listing\Column;

use Magento\Framework\Data\OptionSourceInterface;
use Venbhas\ImageOptimiser\Api\Data\QueueItemInterface;

class StatusOptions implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => QueueItemInterface::STATUS_FAILED,     'label' => __('Failed')],
            ['value' => QueueItemInterface::STATUS_PROCESSING,  'label' => __('Processing')],
            ['value' => QueueItemInterface::STATUS_PENDING,     'label' => __('Pending')],
            ['value' => QueueItemInterface::STATUS_DONE,        'label' => __('Done')],
        ];
    }
}
