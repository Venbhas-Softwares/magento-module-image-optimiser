<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Controller\Adminhtml\Queue;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Venbhas\ImageOptimiser\Model\Queue\Publisher;
use Venbhas\ImageOptimiser\Model\ResourceModel\Queue\CollectionFactory;

class RegenerateAll extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Venbhas_ImageOptimiser::queue';

    public function __construct(
        Context $context,
        private readonly CollectionFactory $collectionFactory,
        private readonly Publisher $publisher
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create();
        $redirect->setPath('*/*/index');

        try {
            $collection = $this->collectionFactory->create();
            $count = 0;
            foreach ($collection as $item) {
                $this->publisher->requeue($item);
                $count++;
            }
            $this->messageManager->addSuccessMessage(
                __('%1 item(s) have been re-queued for regeneration.', $count)
            );
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage(
                __('An error occurred while regenerating all items: %1', $e->getMessage())
            );
        }

        return $redirect;
    }
}
