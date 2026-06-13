<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model\ResourceModel\Queue\Grid;

use Magento\Framework\Data\Collection\Db\FetchStrategyInterface;
use Magento\Framework\Data\Collection\EntityFactory;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;
use Psr\Log\LoggerInterface;
use Venbhas\ImageOptimiser\Api\Data\QueueItemInterface;
use Venbhas\ImageOptimiser\Api\Data\VariantInterface;
use Venbhas\ImageOptimiser\Model\ResourceModel\Queue as QueueResource;
use Zend_Db_Expr;

class Collection extends SearchResult
{
    public function __construct(
        EntityFactory $entityFactory,
        LoggerInterface $logger,
        FetchStrategyInterface $fetchStrategy,
        ManagerInterface $eventManager,
        string $mainTable = QueueItemInterface::TABLE,
        string $resourceModel = QueueResource::class,
        ?AdapterInterface $connection = null,
        ?AbstractDb $resource = null
    ) {
        parent::__construct(
            $entityFactory,
            $logger,
            $fetchStrategy,
            $eventManager,
            $mainTable,
            $resourceModel,
            $connection,
            $resource
        );
    }

    protected function _initSelect(): static
    {
        parent::_initSelect();
        $this->joinVariantAggregates();
        $this->addFilterToMap('variant_count', 'va.variant_count');
        $this->addFilterToMap('webp_total_size', 'va.webp_total_size');
        $this->addFilterToMap('avif_total_size', 'va.avif_total_size');
        $this->addFilterToMap('status_order', 'status_order');
        return $this;
    }

    private function joinVariantAggregates(): void
    {
        $variantTable = $this->getTable(VariantInterface::TABLE);
        $conn         = $this->getConnection();

        $subquery = $conn->select()
            ->from(
                ['v' => $variantTable],
                [
                    'queue_item_id',
                    'variant_count'   => new Zend_Db_Expr('COUNT(*)'),
                    'webp_total_size' => new Zend_Db_Expr(
                        "SUM(CASE WHEN v.format = 'webp' AND v.status = 'done'"
                        . ' THEN COALESCE(v.file_size, 0) ELSE 0 END)'
                    ),
                    'avif_total_size' => new Zend_Db_Expr(
                        "SUM(CASE WHEN v.format = 'avif' AND v.status = 'done'"
                        . ' THEN COALESCE(v.file_size, 0) ELSE 0 END)'
                    ),
                ]
            )
            ->group('v.queue_item_id');

        $this->getSelect()->joinLeft(
            ['va' => $subquery],
            'va.queue_item_id = main_table.entity_id',
            ['variant_count', 'webp_total_size', 'avif_total_size']
        );

        // Computed column so the grid can default-sort with failed rows first.
        $this->getSelect()->columns([
            'status_order' => new Zend_Db_Expr(
                "CASE main_table.status"
                . " WHEN 'failed' THEN 0"
                . " WHEN 'processing' THEN 1"
                . " WHEN 'pending' THEN 2"
                . " WHEN 'done' THEN 3"
                . ' ELSE 4 END'
            ),
        ]);
    }
}
