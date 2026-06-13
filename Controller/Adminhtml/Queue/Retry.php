<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Controller\Adminhtml\Queue;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Venbhas\ImageOptimiser\Model\Queue\Publisher;
use Venbhas\ImageOptimiser\Model\QueueItemFactory;
use Venbhas\ImageOptimiser\Model\ResourceModel\Queue as QueueResource;

class Retry extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Venbhas_ImageOptimiser::queue';

    public function __construct(
        Context $context,
        private readonly QueueItemFactory $queueItemFactory,
        private readonly QueueResource $queueResource,
        private readonly Publisher $publisher
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $redirect = $this->resultRedirectFactory->create();
        $redirect->setPath('*/*/index');

        $id = (int) $this->getRequest()->getParam('id');
        if (!$id) {
            $this->messageManager->addErrorMessage(__('Invalid queue item ID.'));
            return $redirect;
        }

        $item = $this->queueItemFactory->create();
        $this->queueResource->load($item, $id);

        if (!$item->getEntityId()) {
            $this->messageManager->addErrorMessage(__('Queue item not found.'));
            return $redirect;
        }

        $this->publisher->requeue($item);
        $this->messageManager->addSuccessMessage(__('Item has been re-queued for regeneration.'));
        return $redirect;
    }
}
