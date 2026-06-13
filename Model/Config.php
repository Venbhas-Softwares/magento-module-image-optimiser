<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    public const XML_PATH_ENABLED         = 'venbhas_imageoptimiser/general/enabled';
    public const XML_PATH_GENERATE_WEBP   = 'venbhas_imageoptimiser/general/generate_webp';
    public const XML_PATH_GENERATE_AVIF   = 'venbhas_imageoptimiser/general/generate_avif';
    public const XML_PATH_WEBP_QUALITY    = 'venbhas_imageoptimiser/general/webp_quality';
    public const XML_PATH_AVIF_QUALITY    = 'venbhas_imageoptimiser/general/avif_quality';
    public const XML_PATH_ENABLE_PICTURE  = 'venbhas_imageoptimiser/general/enable_picture_tags';
    public const XML_PATH_WIDTHS          = 'venbhas_imageoptimiser/general/generation_widths';

    public const XML_PATH_SIZES_SMALL_IMAGE  = 'venbhas_imageoptimiser/sizes/catalog_product_small_image';
    public const XML_PATH_SIZES_THUMBNAIL    = 'venbhas_imageoptimiser/sizes/catalog_product_thumbnail';
    public const XML_PATH_SIZES_IMAGE        = 'venbhas_imageoptimiser/sizes/catalog_product_image';
    public const XML_PATH_SIZES_CATEGORY     = 'venbhas_imageoptimiser/sizes/category_page_grid';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isEnabled(?string $scopeCode = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $scopeCode
        );
    }

    public function isGenerateWebp(?string $scopeCode = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_GENERATE_WEBP,
            ScopeInterface::SCOPE_STORE,
            $scopeCode
        );
    }

    public function isGenerateAvif(?string $scopeCode = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_GENERATE_AVIF,
            ScopeInterface::SCOPE_STORE,
            $scopeCode
        );
    }

    public function getWebpQuality(?string $scopeCode = null): int
    {
        return (int) $this->scopeConfig->getValue(
            self::XML_PATH_WEBP_QUALITY,
            ScopeInterface::SCOPE_STORE,
            $scopeCode
        );
    }

    public function getAvifQuality(?string $scopeCode = null): int
    {
        return (int) $this->scopeConfig->getValue(
            self::XML_PATH_AVIF_QUALITY,
            ScopeInterface::SCOPE_STORE,
            $scopeCode
        );
    }

    public function isEnablePictureTags(?string $scopeCode = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_ENABLE_PICTURE,
            ScopeInterface::SCOPE_STORE,
            $scopeCode
        );
    }

    /**
     * Returns sorted array of generation widths in px, e.g. [240, 480, 768].
     *
     * @return int[]
     */
    public function getGenerationWidths(?string $scopeCode = null): array
    {
        $raw = (string) $this->scopeConfig->getValue(
            self::XML_PATH_WIDTHS,
            ScopeInterface::SCOPE_STORE,
            $scopeCode
        );

        $widths = array_filter(
            array_map('intval', explode(',', $raw)),
            static fn(int $w): bool => $w > 0
        );

        sort($widths);
        return array_values($widths);
    }

    public function getSizesForRole(string $role, ?string $scopeCode = null): string
    {
        $map = [
            'catalog_product_small_image' => self::XML_PATH_SIZES_SMALL_IMAGE,
            'catalog_product_thumbnail'   => self::XML_PATH_SIZES_THUMBNAIL,
            'catalog_product_image'       => self::XML_PATH_SIZES_IMAGE,
            'category_page_grid'          => self::XML_PATH_SIZES_CATEGORY,
        ];

        if (!isset($map[$role])) {
            return '';
        }

        return (string) $this->scopeConfig->getValue(
            $map[$role],
            ScopeInterface::SCOPE_STORE,
            $scopeCode
        );
    }

    /**
     * MD5 of all generation-affecting settings. Stamped on every queue entry at processing time.
     * When this changes, done entries are considered stale (D10).
     */
    public function computeHash(?string $scopeCode = null): string
    {
        $parts = [
            implode(',', $this->getGenerationWidths($scopeCode)),
            (string) $this->getWebpQuality($scopeCode),
            (string) $this->getAvifQuality($scopeCode),
            $this->getSizesForRole('catalog_product_small_image', $scopeCode),
            $this->getSizesForRole('catalog_product_thumbnail', $scopeCode),
            $this->getSizesForRole('catalog_product_image', $scopeCode),
            $this->getSizesForRole('category_page_grid', $scopeCode),
        ];

        return hash('md5', implode('|', $parts));
    }
}
