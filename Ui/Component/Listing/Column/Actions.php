<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Ui\Component\Listing\Column;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;

class Actions extends Column
{
    private const URL_PATH_RETRY = 'venbhas_imageoptimiser/queue/retry';

    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly UrlInterface $urlBuilder,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    public function prepareDataSource(array $dataSource): array
    {
        if (!isset($dataSource['data']['items'])) {
            return $dataSource;
        }

        $name = $this->getData('name');
        foreach ($dataSource['data']['items'] as &$item) {
            if (!isset($item['entity_id'])) {
                continue;
            }
            $item[$name]['retry'] = [
                'href'    => $this->urlBuilder->getUrl(
                    self::URL_PATH_RETRY,
                    ['id' => $item['entity_id']]
                ),
                'label'   => __('Retry'),
                'post'    => true,
                'confirm' => [
                    'title'   => __('Retry Item'),
                    'message' => __('Re-queue this image for regeneration?'),
                ],
            ];
        }

        return $dataSource;
    }
}
