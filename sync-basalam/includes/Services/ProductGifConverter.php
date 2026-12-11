<?php

namespace SyncBasalam\Services;

defined('ABSPATH') || exit;

final class ProductGifConverter
{
    /**
     * Only the first frame of an animated GIF reaches Basalam, so few of them are
     * converted per product. A single-frame GIF is an ordinary photo and is not limited.
     */
    private const MAX_ANIMATED_IMAGES = 2;
    private const MAX_PIXELS = 8_000_000;
    private const MAX_DIMENSION = 2500;
    private const JPEG_QUALITY = 80;

    private array $attachments = [];

    public function allowsAttachment(int $attachmentId): bool
    {
        $path = get_attached_file($attachmentId);
        // A remote file is checked by prepare() once it has been downloaded.
        if (!is_string($path) || !is_file($path)) return true;

        return !$this->isAnimatedGif($path) || $this->reserve($attachmentId);
    }

    /** A null result means this animated GIF exceeds the product's allowance. */
    public function prepare(string $path, int $attachmentId): ?string
    {
        $info = @getimagesize($path);
        if (($info[2] ?? null) !== IMAGETYPE_GIF) return $path;
        if ($this->isAnimatedGif($path) && !$this->reserve($attachmentId)) return null;

        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            throw new \RuntimeException('ابعاد تصویر GIF برای تبدیل به JPEG بیش از حد مجاز است.');
        }

        $ratio = min(1, self::MAX_DIMENSION / max($width, $height));
        $targetWidth = max(1, (int) round($width * $ratio));
        $targetHeight = max(1, (int) round($height * $ratio));
        $target = sys_get_temp_dir() . '/basalam-gif-' . bin2hex(random_bytes(12)) . '.jpg';

        try {
            $saved = function_exists('imagecreatefromgif') && function_exists('imagejpeg')
                ? $this->saveWithGd($path, $target, $targetWidth, $targetHeight)
                : $this->saveWithImagick($path, $target, $targetWidth, $targetHeight);

            if ($saved && is_file($target) && filesize($target) > 0) return $target;
        } catch (\Throwable $exception) {
            if (is_file($target)) unlink($target);
            throw new \RuntimeException('تبدیل تصویر GIF به JPEG ناموفق بود.', 0, $exception);
        }

        if (is_file($target)) unlink($target);
        throw new \RuntimeException('تبدیل تصویر GIF به JPEG ناموفق بود.');
    }

    private function reserve(int $attachmentId): bool
    {
        if (isset($this->attachments[$attachmentId])) return true;
        if (count($this->attachments) >= self::MAX_ANIMATED_IMAGES) return false;

        $this->attachments[$attachmentId] = true;
        return true;
    }

    /** Walks the GIF blocks until a second image is found; other files count as single images. */
    private function isAnimatedGif(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if (!$handle) return false;

        try {
            $header = fread($handle, 13);
            if (!is_string($header) || strlen($header) !== 13 || strncmp($header, 'GIF', 3) !== 0) return false;
            if (!$this->skipColorTable($handle, ord($header[10]))) return false;

            $images = 0;
            while (($introducer = fread($handle, 1)) !== false && $introducer !== '') {
                if ($introducer === "\x3B") return false;

                if ($introducer === "\x21") {
                    if (fread($handle, 1) === '' || !$this->skipSubBlocks($handle)) return false;
                    continue;
                }

                if ($introducer !== "\x2C") return false;
                if (++$images > 1) return true;

                $descriptor = fread($handle, 9);
                if (!is_string($descriptor) || strlen($descriptor) !== 9) return false;
                if (!$this->skipColorTable($handle, ord($descriptor[8]))) return false;
                // LZW minimum code size, then the image data sub-blocks.
                if (fread($handle, 1) === '' || !$this->skipSubBlocks($handle)) return false;
            }

            return false;
        } finally {
            fclose($handle);
        }
    }

    private function skipColorTable($handle, int $packedFields): bool
    {
        if (($packedFields & 0x80) === 0) return true;

        return fseek($handle, 3 * (2 << ($packedFields & 0x07)), SEEK_CUR) === 0;
    }

    private function skipSubBlocks($handle): bool
    {
        while (($size = fread($handle, 1)) !== false && $size !== '') {
            if ($size === "\x00") return true;
            if (fseek($handle, ord($size), SEEK_CUR) !== 0) return false;
        }

        return false;
    }

    private function saveWithGd(string $source, string $target, int $width, int $height): bool
    {
        $image = @imagecreatefromgif($source);
        if (!$image) return false;

        $sourceWidth = imagesx($image);
        $sourceHeight = imagesy($image);
        if ($sourceWidth === $width && $sourceHeight === $height && imagecolortransparent($image) === -1) {
            return imagejpeg($image, $target, self::JPEG_QUALITY);
        }

        $canvas = imagecreatetruecolor($width, $height);
        if (!$canvas) return false;

        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        if ($sourceWidth === $width && $sourceHeight === $height) {
            imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);
        } else {
            imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);
        }

        return imagejpeg($canvas, $target, self::JPEG_QUALITY);
    }

    private function saveWithImagick(string $source, string $target, int $width, int $height): bool
    {
        if (!class_exists(\Imagick::class)) return false;

        $image = new \Imagick();
        try {
            $image->readImage($source . '[0]');
            $image->setImageBackgroundColor('white');
            $image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
            if ($image->getImageWidth() !== $width || $image->getImageHeight() !== $height) {
                $image->thumbnailImage($width, $height);
            }
            $image->setImageFormat('jpeg');
            $image->setImageCompressionQuality(self::JPEG_QUALITY);
            return $image->writeImage($target);
        } finally {
            $image->clear();
        }
    }
}
