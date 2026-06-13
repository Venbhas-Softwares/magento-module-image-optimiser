<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model\Converter;

/**
 * ImageMagick-based AVIF generation with per-width resize.
 *
 * Callers must check isAvailable() before calling generate().
 */
class AvifConverter
{
    /**
     * Return true if the Imagick extension is loaded and supports AVIF encoding.
     *
     * @return bool
     */
    public function isAvailable(): bool
    {
        if (!extension_loaded('imagick')) {
            return false;
        }
        return !empty(\Imagick::queryFormats('AVIF'));
    }

    /**
     * Return true when the source image uses the CMYK colour space.
     *
     * Uses pingImage (header-only read) to avoid loading full pixel data into memory.
     *
     * @param string $sourcePath Absolute path to the source image
     * @return bool
     */
    public function isCmyk(string $sourcePath): bool
    {
        if (!extension_loaded('imagick')) {
            return false;
        }
        try {
            $imagick = new \Imagick();
            $imagick->pingImage($sourcePath);
            $colorspace = $imagick->getImageColorspace();
            $imagick->clear();
            $imagick->destroy();
            return $colorspace === \Imagick::COLORSPACE_CMYK;
        } catch (\ImagickException $e) {
            return false;
        }
    }

    /**
     * Generate an AVIF variant of the source image at the given width.
     *
     * Resizes proportionally; width is capped to the original when the source is smaller.
     *
     * @param string $sourcePath Absolute path to the source image
     * @param string $targetPath Absolute path for the output file
     * @param int    $width      Target width in px
     * @param int    $quality    AVIF quality 0–100
     * @return void
     * @throws \RuntimeException|\ImagickException on conversion failure
     */
    public function generate(string $sourcePath, string $targetPath, int $width, int $quality): void
    {
        $imagick = new \Imagick($sourcePath);

        $origWidth = $imagick->getImageWidth();
        if ($width < $origWidth) {
            $origHeight   = $imagick->getImageHeight();
            $targetHeight = (int) round($origHeight * ($width / $origWidth));
            $imagick->resizeImage($width, $targetHeight, \Imagick::FILTER_LANCZOS, 1);
        }

        $imagick->setFormat('AVIF');
        $imagick->setCompressionQuality(max(0, min(100, $quality)));
        $imagick->writeImage($targetPath);
        $imagick->clear();
        $imagick->destroy();
    }
}
