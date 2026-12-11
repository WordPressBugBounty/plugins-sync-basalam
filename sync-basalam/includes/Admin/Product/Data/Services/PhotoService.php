<?php

namespace SyncBasalam\Admin\Product\Data\Services;

use SyncBasalam\Logger\Logger;
use SyncBasalam\Services\FileUploader;
use SyncBasalam\Services\ProductGifConverter;
use SyncBasalam\Jobs\Exceptions\JobException;

defined('ABSPATH') || exit;

class PhotoService
{
    /** Basalam rejects a product with more than 20 gallery photos. */
    private const MAX_GALLERY_PHOTOS = 20;

    private $fileUploader;
    private ProductGifConverter $gifConverter;

    public function __construct()
    {
        $this->fileUploader = new FileUploader();
        $this->gifConverter = new ProductGifConverter();
    }

    public function getMainPhotoId($product): ?int
    {
        $mainImageId = $product->get_image_id();
        if (!$mainImageId || !$this->gifConverter->allowsAttachment($mainImageId)) return null;

        $existingPhoto = $this->getExistingPhoto($mainImageId);
        if ($existingPhoto) return $existingPhoto['file_id'];

        $uploadedPhoto = $this->uploadPhoto($mainImageId);
        if ($uploadedPhoto) {
            $this->storePhotoRecord($mainImageId, $uploadedPhoto);
            return $uploadedPhoto['file_id'];
        }

        return null;
    }

    public function getGalleryPhotoIds($product)
    {
        $galleryPhotoIds = [];
        $galleryImageIds = $this->getGalleryImageIds($product);

        if (empty($galleryImageIds)) return [];

        foreach ($galleryImageIds as $imageId) {
            if (!$this->gifConverter->allowsAttachment($imageId)) continue;

            $existingPhoto = $this->getExistingPhoto($imageId);

            if ($existingPhoto) {
                $galleryPhotoIds[] = $existingPhoto['file_id'];
            } else {
                $uploadedPhoto = $this->uploadPhoto($imageId);
                if ($uploadedPhoto) {
                    $this->storePhotoRecord($imageId, $uploadedPhoto);
                    $galleryPhotoIds[] = $uploadedPhoto['file_id'];
                }
            }
        }

        return $galleryPhotoIds;
    }

    /**
     * Basalam variants have no photo field, so the images of published variations
     * that are not already the main or a gallery image follow the gallery.
     */
    private function getGalleryImageIds($product): array
    {
        $imageIds = array_values((array) $product->get_gallery_image_ids());
        if (!$product->is_type('variable')) return array_slice($imageIds, 0, self::MAX_GALLERY_PHOTOS);

        $knownImageIds = array_flip(array_map('intval', array_merge([$product->get_image_id()], $imageIds)));
        foreach ($product->get_children() as $variationId) {
            $variation = wc_get_product($variationId);
            if (!$variation || $variation->get_status() !== 'publish') continue;

            // The edit context does not fall back to the parent image.
            $imageId = (int) $variation->get_image_id('edit');
            if ($imageId <= 0 || isset($knownImageIds[$imageId])) continue;

            $knownImageIds[$imageId] = true;
            $imageIds[] = $imageId;
        }

        return array_slice($imageIds, 0, self::MAX_GALLERY_PHOTOS);
    }

    private function uploadPhoto(int $imageId)
    {
        $imagePathOrUrl = $this->getImagePathOrUrl($imageId);
        if (!$imagePathOrUrl) return null;

        try {
            return $this->fileUploader->upload($imagePathOrUrl, $this->gifConverter, $imageId);
        } catch (JobException $e) {
            // Preserve retry classification and API details for the queue executor.
            // Wrapping a temporary upload error makes the product operation swallow
            // it as an ordinary failure and the queue then removes the job.
            throw $e;
        } catch (\Throwable $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Message is escaped; $e is the previous Throwable passed for exception chaining, not output.
            throw new \RuntimeException(esc_html('آپلود تصویر محصول به باسلام ناموفق بود: ' . $e->getMessage()), 0, $e);
        }
    }

    private function getImagePathOrUrl(int $imageId): ?string
    {
        $url = wp_get_attachment_url($imageId);
        $path = get_attached_file($imageId);

        if ($path && file_exists($path)) return $path;

        return $url;
    }

    private function getExistingPhoto(int $wooPhotoId)
    {
        global $wpdb;
        $tableName = $wpdb->prefix . 'sync_basalam_uploaded_media';
        $sourceIdentity = 'attachment:' . $wooPhotoId;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table; identifier from $wpdb->prefix, not user input.
        $result = $wpdb->get_row($wpdb->prepare(
            "SELECT media_id AS file_id, media_url AS url, created_at
            FROM $tableName
            WHERE type = %s AND source_identity = %s",
            'photo',
            $sourceIdentity
        ), ARRAY_A);

        if (!$result) return null;

        $createdAt = strtotime($result['created_at']);
        $now = current_time('timestamp');
        $fourteenDays = 14 * DAY_IN_SECONDS;

        $age = $now - $createdAt;

        if ($age >= $fourteenDays) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; no object cache for these operational queries.
            $wpdb->delete(
                $tableName,
                ['type' => 'photo', 'source_identity' => $sourceIdentity],
                ['%s', '%s']
            );
            return null;
        }

        return $result;
    }

    private function storePhotoRecord(int $wooPhotoId, array $basalamPhoto): void
    {
        global $wpdb;
        $tableName = $wpdb->prefix . 'sync_basalam_uploaded_media';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; no object cache for these operational queries.
        $wpdb->replace(
            $tableName,
            [
                'type' => 'photo',
                'source_identity' => 'attachment:' . $wooPhotoId,
                'media_id' => (int) $basalamPhoto['file_id'],
                'media_url' => $basalamPhoto['url'] ?? '',
                'created_at' => current_time('mysql'),
            ],
            ['%s', '%s', '%d', '%s', '%s']
        );
    }
}
