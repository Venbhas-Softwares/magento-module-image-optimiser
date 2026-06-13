<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Model\Image\Adapter;

use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Phrase;

/**
 * GD2 adapter extended with WebP read/write support.
 *
 * The core Gd2 class keeps $_callbacks private and does not include IMAGETYPE_WEBP.
 * We override open() and save() for WebP paths; all other formats delegate to parent.
 */
class Gd2 extends \Magento\Framework\Image\Adapter\Gd2
{
    /**
     * @param string $filename
     * @return void
     * @throws FileSystemException
     * @throws \InvalidArgumentException
     * @throws \OverflowException
     * @throws \RuntimeException
     */
    public function open($filename)
    {
        if (!file_exists($filename)) {
            throw new FileSystemException(new Phrase('File "%1" does not exist.', [$filename]));
        }
        if (filesize($filename) === 0) {
            throw new \InvalidArgumentException('Wrong file');
        }

        $imageInfo = getimagesize($filename);

        if ($imageInfo && $imageInfo[2] === IMAGETYPE_WEBP) {
            if (!function_exists('imagecreatefromwebp')) {
                throw new \RuntimeException('GD WebP support is not available on this server.');
            }
            $this->_fileName = $filename;
            $this->_reset();
            $this->getMimeType();
            $this->_getFileAttributes();
            if ($this->_isMemoryLimitReached()) {
                throw new \OverflowException('Memory limit has been reached.');
            }
            $this->_imageHandler = null;
            $handler = imagecreatefromwebp($filename);
            if ($handler === false) {
                throw new \InvalidArgumentException(
                    sprintf('Failed to open WebP image: %s', $filename)
                );
            }
            // WebP can be palette-mode; imagewebp() and imagejpeg() both require true color.
            imagepalettetotruecolor($handler);
            $this->_imageHandler = $handler;
            return;
        }

        parent::open($filename);
    }

    /**
     * @param null|string $destination
     * @param null|string $newName
     * @return void
     */
    public function save($destination = null, $newName = null)
    {
        $fileName = $this->_prepareDestination($destination, $newName);
        $ext      = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $quality  = min(100, max(0, (int) ($this->quality() ?: 85)));

        if ($ext === 'webp') {
            imagewebp($this->_imageHandler, $fileName, $quality);
            return;
        }

        // Parent dispatches save by _fileType; WebP is not in its callback map and throws
        // "Unsupported image format." Dispatch by output extension for JPEG/PNG targets.
        if ($this->_fileType === IMAGETYPE_WEBP) {
            match ($ext) {
                'jpg', 'jpeg' => imagejpeg($this->_imageHandler, $fileName, $quality),
                'png'         => imagepng($this->_imageHandler, $fileName),
                default       => parent::save($destination, $newName),
            };
            return;
        }

        parent::save($destination, $newName);
    }

    /**
     * @param string $filePath
     * @return bool
     * @throws \InvalidArgumentException
     */
    public function validateUploadFile($filePath)
    {
        // Core GD2 has no IMAGETYPE_AVIF in its private $_callbacks, so parent::open() would
        // throw "Unsupported image format." for every AVIF file. IMAGETYPE_AVIF was added in
        // PHP 8.1, so getimagesize() reliably identifies AVIF without needing to decode it.
        if (defined('IMAGETYPE_AVIF')) {
            try {
                $imageSize = getimagesize($filePath);
            } catch (\Exception $e) {
                $imageSize = false;
            }
            if ($imageSize && $imageSize[2] === IMAGETYPE_AVIF) {
                return true;
            }
        }

        return parent::validateUploadFile($filePath);
    }

    /**
     * @return string
     */
    public function getImage()
    {
        if ($this->_fileType === IMAGETYPE_WEBP) {
            ob_start();
            $quality = min(100, max(0, (int) ($this->quality() ?: 85)));
            imagewebp($this->_imageHandler, null, $quality);
            return (string) ob_get_clean();
        }

        return parent::getImage();
    }
}
