<?php

namespace SyncBasalam\Services;

defined('ABSPATH') || exit;

final class ProductGifConverter
{
    private const MAX_IMAGES = 2;
    private const MAX_PIXELS = 8_000_000;
    private const MAX_DIMENSION = 2500;
    private const JPEG_QUALITY = 80;

    private array $attachments = [];

    public function allowsAttachment(int $attachmentId): bool
    {
        $path = get_attached_file($attachmentId);
        $isGif = is_string($path) && is_file($path)
            ? (@getimagesize($path)[2] ?? null) === IMAGETYPE_GIF
            : get_post_mime_type($attachmentId) === 'image/gif';

        return !$isGif || $this->reserve($attachmentId);
    }

    /** A null result means this GIF exceeds the product's allowance. */
    public function prepare(string $path, int $attachmentId): ?string
    {
        $info = @getimagesize($path);
        if (($info[2] ?? null) !== IMAGETYPE_GIF) return $path;
        if (!$this->reserve($attachmentId)) return null;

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
        if (count($this->attachments) >= self::MAX_IMAGES) return false;

        $this->attachments[$attachmentId] = true;
        return true;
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
