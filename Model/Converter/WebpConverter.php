<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model\Converter;

use Magento\Framework\Image\Adapter\AbstractAdapter;
use Magento\Framework\Image\Adapter\AdapterInterface;
use Magento\Framework\Image\AdapterFactory;

/**
 * WebP generation using Magento's GD2 adapter for JPEG/PNG/WebP sources,
 * or ImageMagick for AVIF sources (GD cannot decode AVIF reliably).
 */
class WebpConverter
{
    public function __construct(
        private readonly AdapterFactory $adapterFactory
    ) {
    }

    /**
     * Generate a WebP variant of the source image at the given width.
     *
     * Width is capped to the source width when the source is smaller.
     * AVIF sources use an ImageMagick path; all others use the GD2 adapter.
     *
     * @param string $sourcePath Absolute path to the source image
     * @param string $targetPath Absolute path for the output WebP file
     * @param int    $width      Target width in px
     * @param int    $quality    WebP quality 0–100
     * @return void
     * @throws \Exception|\ImagickException on open, resize, or save failure
     */
    public function generate(string $sourcePath, string $targetPath, int $width, int $quality): void
    {
        if ($this->isAvif($sourcePath)) {
            $this->generateFromAvif($sourcePath, $targetPath, $width, $quality);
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
    private function generateFromAvif(
        string $sourcePath,
        string $targetPath,
        int $width,
        int $quality
    ): void {
        if (!extension_loaded('imagick')) {
            throw new \RuntimeException(
                'ImageMagick is required to convert AVIF sources to WebP but is not available.'
            );
        }

        $imagick   = new \Imagick($sourcePath);
        $origWidth = $imagick->getImageWidth();

        if ($width < $origWidth) {
            $origHeight   = $imagick->getImageHeight();
            $targetHeight = (int) round($origHeight * ($width / $origWidth));
            $imagick->resizeImage($width, $targetHeight, \Imagick::FILTER_LANCZOS, 1);
        }

        $imagick->setFormat('WEBP');
        $imagick->setCompressionQuality(max(0, min(100, $quality)));
        $imagick->writeImage($targetPath);
        $imagick->clear();
        $imagick->destroy();
    }
}
