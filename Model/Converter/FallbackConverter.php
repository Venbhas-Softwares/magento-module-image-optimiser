<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model\Converter;

use Magento\Framework\Image\Adapter\AbstractAdapter;
use Magento\Framework\Image\Adapter\AdapterInterface;
use Magento\Framework\Image\AdapterFactory;

/**
 * Generates a JPEG or PNG fallback variant from any supported source format.
 *
 * JPEG, PNG, and WebP sources are handled by the GD2 adapter (our Gd2 preference
 * adds WebP read support). AVIF sources require ImageMagick because GD cannot
 * decode AVIF reliably across all hosting environments.
 */
class FallbackConverter
{
    public function __construct(
        private readonly AdapterFactory $adapterFactory
    ) {
    }

    /**
     * Generate a JPEG or PNG variant at the given width.
     *
     * The output format is determined by $targetPath's extension (.jpg or .png).
     * Width is capped to the source width when the source is smaller.
     *
     * @param string $sourcePath Absolute path to the source image
     * @param string $targetPath Absolute path for the output file (.jpg or .png)
     * @param int    $width      Target width in px
     * @param int    $quality    Quality 0–100 (used for JPEG output; PNG ignores it)
     * @return void
     * @throws \RuntimeException|\ImagickException on conversion failure
     */
    public function generate(string $sourcePath, string $targetPath, int $width, int $quality): void
    {
        if ($this->isAvif($sourcePath)) {
            $this->generateWithImageMagick($sourcePath, $targetPath, $width, $quality);
            return;
        }

        /** @var AbstractAdapter $adapter */
        $adapter = $this->adapterFactory->create(AdapterInterface::ADAPTER_GD2);
        $adapter->open($sourcePath);
        $adapter->keepAspectRatio(true);
        $adapter->keepFrame(false);
        $adapter->constrainOnly(true);
        $adapter->quality($quality);
        $adapter->resize($width);
        $adapter->save($targetPath);
    }

    /**
     * @param string $path
     * @return bool
     */
    private function isAvif(string $path): bool
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'avif';
    }

    /**
     * @param string $sourcePath
     * @param string $targetPath
     * @param int    $width
     * @param int    $quality
     * @return void
     */
    private function generateWithImageMagick(
        string $sourcePath,
        string $targetPath,
        int $width,
        int $quality
    ): void {
        if (!extension_loaded('imagick')) {
            throw new \RuntimeException(
                'ImageMagick is required to convert AVIF sources but is not available.'
            );
        }

        $imagick   = new \Imagick($sourcePath);
        $origWidth = $imagick->getImageWidth();

        if ($width < $origWidth) {
            $origHeight   = $imagick->getImageHeight();
            $targetHeight = (int) round($origHeight * ($width / $origWidth));
            $imagick->resizeImage($width, $targetHeight, \Imagick::FILTER_LANCZOS, 1);
        }

        $ext = strtolower(pathinfo($targetPath, PATHINFO_EXTENSION));
        $imagick->setFormat($ext === 'png' ? 'PNG' : 'JPEG');
        $imagick->setCompressionQuality(max(0, min(100, $quality)));
        $imagick->writeImage($targetPath);
        $imagick->clear();
        $imagick->destroy();
    }
}
