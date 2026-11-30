<?php

namespace SyncBasalam\Services;

defined('ABSPATH') || exit;

class FileUploader
{
    private const PHOTO_EXTENSIONS = ['jpg', 'png', 'webp', 'gif', 'bmp', 'jfif', 'jpeg', 'avif'];
    private const PHOTO_MAX_SIZE = 5 * 1024 * 1024;

    private const VIDEO_EXTENSIONS = ['mp4', 'mov', '3gp', 'm4v', 'mkv', 'flv', 'mpg', 'webm', 'mpeg', 'ts', 'avi', 'qt', 'm4a'];
    private const VIDEO_MAX_SIZE = 120 * 1024 * 1024;

    public function upload($filePath, ?ProductGifConverter $gifConverter = null, int $attachmentId = 0)
    {
        return $this->uploadMedia($filePath, [
            'file_type' => 'product.photo',
            'allowed_extensions' => self::PHOTO_EXTENSIONS,
            'max_size' => self::PHOTO_MAX_SIZE,
            'error_label' => 'تصویر',
        ], $gifConverter, $attachmentId);
    }

    public function uploadVideo($filePath)
    {
        return $this->uploadMedia($filePath, [
            'file_type' => 'product.video',
            'allowed_extensions' => self::VIDEO_EXTENSIONS,
            'max_size' => self::VIDEO_MAX_SIZE,
            'error_label' => 'ویدیو',
        ]);
    }

    private function uploadMedia(
        string $filePath,
        array $config,
        ?ProductGifConverter $gifConverter = null,
        int $attachmentId = 0
    ): ?array
    {
        // WordPress's socket transport can leave HTTP chunk framing in streamed files.
        // Keep photo downloads bounded in memory when cURL is unavailable.
        $stream = $config['file_type'] !== 'product.photo' || function_exists('curl_init');
        $preparedFile = $this->prepare($filePath, $config['allowed_extensions'], $config['max_size'], $stream);

        if ($preparedFile === false) {
            throw new \RuntimeException('فایل ' . esc_html($config['error_label']) . ' برای آپلود معتبر یا در دسترس نیست.');
        }

        $pathToUpload = $preparedFile['path'];
        $tmpFile = $preparedFile['tmpFile'] ?? null;
        $gifFile = null;
        $normalizedFile = null;

        try {
            if (!$this->checkFileSize($pathToUpload, $config['max_size'])) {
                throw new \RuntimeException('حجم فایل ' . esc_html($config['error_label']) . ' بیش از حد مجاز است.');
            }

            if ($gifConverter !== null) {
                $jpeg = $gifConverter->prepare($pathToUpload, $attachmentId);
                if ($jpeg === null) return null;
                if ($jpeg !== $pathToUpload) {
                    $gifFile = $jpeg;
                    $pathToUpload = $jpeg;
                }
            }

            if ($config['file_type'] === 'product.photo') {
                $normalizedFile = (new ImageFormatNormalizer())->normalize($pathToUpload, $config['max_size']);
                if ($normalizedFile !== null) $pathToUpload = $normalizedFile;
            }

            if (!$this->checkFileSize($pathToUpload, $config['max_size'])) {
                throw new \RuntimeException('حجم فایل ' . esc_html($config['error_label']) . ' بیش از حد مجاز است.');
            }

            $options = [
                'allowed_extensions' => $config['file_type'] === 'product.photo'
                    ? ImageFormatNormalizer::SUPPORTED_EXTENSIONS
                    : $config['allowed_extensions'],
                'max_size' => $config['max_size'],
                'timeout' => $config['file_type'] === 'product.video' ? 600 : 120,
            ];

            $mediaUploader = new MediaUploadService();

            if ($config['file_type'] === 'product.video') {
                return $mediaUploader->uploadVideo($pathToUpload, $options);
            }

            return $mediaUploader->uploadPhoto($pathToUpload, $options);
        } finally {
            if ($normalizedFile && file_exists($normalizedFile)) unlink($normalizedFile);
            if ($gifFile && file_exists($gifFile)) unlink($gifFile);
            if (!empty($preparedFile['isTemp']) && $tmpFile && file_exists($tmpFile)) unlink($tmpFile);
        }
    }

    private function prepare($filePath, array $allowedExtensions, int $maxSize, bool $stream)
    {
        if (filter_var($filePath, FILTER_VALIDATE_URL)) {
            $parsedUrl = parse_url($filePath);
            $path = $parsedUrl['path'] ?? $filePath;
            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

            if (!in_array($extension, $allowedExtensions, true)) return false;

            $tmpFile = sys_get_temp_dir() . '/' . uniqid('upload_', true) . '.' . $extension;
            $response = wp_safe_remote_get($filePath, [
                'timeout' => 600,
                'stream' => $stream,
                'filename' => $stream ? $tmpFile : null,
                'limit_response_size' => $maxSize + 1,
            ]);

            if (is_wp_error($response)) {
                if (file_exists($tmpFile)) unlink($tmpFile);
                throw new \RuntimeException('دانلود فایل از آدرس مبدا ناموفق بود: ' . esc_html($response->get_error_message()));
            }

            $statusCode = (int) wp_remote_retrieve_response_code($response);
            if ($statusCode >= 200 && $statusCode < 300 && !$stream) {
                $body = wp_remote_retrieve_body($response);
                if (file_put_contents($tmpFile, $body) !== strlen($body) && file_exists($tmpFile)) unlink($tmpFile);
            }

            if ($statusCode < 200 || $statusCode >= 300 || !file_exists($tmpFile)) {
                if (file_exists($tmpFile)) unlink($tmpFile);
                throw new \RuntimeException('دانلود فایل از آدرس مبدا ناموفق بود.');
            }

            return [
                'path' => $tmpFile,
                'isTemp' => true,
                'tmpFile' => $tmpFile
            ];
        }

        if (!file_exists($filePath)) return false;

        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if (!in_array($extension, $allowedExtensions, true)) return false;

        return [
            'path' => $filePath,
            'isTemp' => false,
            'tmpFile' => null
        ];
    }

    public function checkFileSize($path, int $maxSize = self::PHOTO_MAX_SIZE): bool
    {
        if (!file_exists($path)) return false;

        $fileSize = filesize($path);
        return $fileSize !== false && $fileSize <= $maxSize;
    }

    public function FileExtensionValidator($extension)
    {
        return in_array($extension, self::PHOTO_EXTENSIONS, true);
    }
}
