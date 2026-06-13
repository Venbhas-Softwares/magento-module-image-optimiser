<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Ui\Component\Listing\Column;

use Magento\Ui\Component\Listing\Columns\Column;

/**
 * Renders a raw-byte integer as a human-readable size (e.g. "1.2 MB").
 * When an 'original_size_field' config key is set on the column, a savings
 * percentage is appended (e.g. "320 KB  −52%").
 */
class FileSize extends Column
{
    public function prepareDataSource(array $dataSource): array
    {
        if (!isset($dataSource['data']['items'])) {
            return $dataSource;
        }

        $field        = $this->getData('name');
        $origField    = $this->getData('original_size_field') ?: 'original_size';

        foreach ($dataSource['data']['items'] as &$item) {
            $bytes = isset($item[$field]) ? (int) $item[$field] : 0;

            if ($bytes === 0) {
                $item[$field] = '—';
                continue;
            }

            $formatted = $this->formatBytes($bytes);

            if ($origField && isset($item[$origField]) && (int) $item[$origField] > 0) {
                $savings = (int) round((1 - $bytes / (int) $item[$origField]) * 100);
                if ($savings > 0) {
                    $formatted .= '  −' . $savings . '%';
                }
            }

            $item[$field] = $formatted;
        }

        return $dataSource;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1_048_576) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return round($bytes / 1_048_576, 2) . ' MB';
    }
}
