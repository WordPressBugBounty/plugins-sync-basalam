<?php

namespace SyncBasalam\Services\Products;

use SyncBasalam\Migration\Attempt;

use SyncBasalam\Utilities\ProductMetaKey;

class ConnectSingleProductService
{
    public static function connectProductById($wooProductId, $syncBasalamProductId)
    {
        return Attempt::withWriter(static fn () => self::connectProduct($wooProductId, $syncBasalamProductId));
    }

    private static function connectProduct($wooProductId, $syncBasalamProductId)
    {
        (new ProductOwnership())->assertOwned($syncBasalamProductId);

        $existingPosts = get_posts([
            'post_type'  => 'product',
            'meta_query' => [
                [
                    'key'   => ProductMetaKey::basalamProductId(),
                    'value' => $syncBasalamProductId,
                ],
            ],
            'posts_per_page' => 1,
            'fields'         => 'ids',
        ]);

        if ($existingPosts) {
            return false;
        }

        ProductConnection::persistMetadata([$wooProductId], static function () use ($wooProductId, $syncBasalamProductId) {
            ProductConnection::setMappingMetadata($wooProductId, $syncBasalamProductId);
        });
        return true;
    }
}
