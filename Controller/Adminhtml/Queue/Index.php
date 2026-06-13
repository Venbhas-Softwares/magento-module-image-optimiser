<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Controller\Adminhtml\Queue;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Venbhas_ImageOptimiser::queue';

    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory
    ) {
        parent::__construct($context);
    }

    public function execute(): Page
    {
        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Venbhas_ImageOptimiser::imageoptimiser_queue');
        $resultPage->getConfig()->getTitle()->prepend(__('Image Optimiser Queue'));
        return $resultPage;
    }
}
