<?php

namespace SyncBasalam\Registrar\ProductListeners;

use SyncBasalam\JobManager;
use SyncBasalam\Services\Products\AutomaticCreateGuard;
use SyncBasalam\Utilities\ProductMetaKey;
use SyncBasalam\Services\VendorSyncPolicy;

defined('ABSPATH') || exit;

class CreateWooProduct extends ProductListenerAbstract
{
    private $jobManager;

    public function __construct($jobManager = null)
    {
        $this->jobManager = $jobManager ?: syncBasalamContainer()->get(JobManager::class);
    }

    public function handle($productId)
    {
        if (!$this->isProductCreationSyncEnabled()) return;
        if (!syncBasalamContainer()->get(VendorSyncPolicy::class)->canCreate()) return;
        if (!$this->isAvailableProduct($productId)) return;

        if (!$this->jobManager->hasProductJobInProgress($productId, 'sync_basalam_create_single_product')) {
            // A product that was already on Basalam must not get a second listing.
            $decision = (new AutomaticCreateGuard(null, null, $this->jobManager))
                ->decide((int) $productId, (string) get_post_field('post_title', $productId, 'raw'));
            if ($decision !== AutomaticCreateGuard::CREATE) return;

            $this->jobManager->createJob(
                'sync_basalam_create_single_product',
                'pending',
                json_encode(['product_id' => $productId, 'automatic' => true]),
            );
        }
    }

    private function isAvailableProduct($productId)
    {
        $product = wc_get_product($productId);
        $postType = get_post_type($productId);
        $postStatus = get_post_status($productId);
        $syncBasalamProductId = get_post_meta($productId, ProductMetaKey::basalamProductId(), true);

        if (!$product || $product->is_type('variation') || $postType !== 'product' || $syncBasalamProductId || $postStatus !== 'publish') return false;

        return true;
    }
}
