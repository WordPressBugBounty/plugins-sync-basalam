<?php

namespace SyncBasalam\Migration;

use SyncBasalam\Admin\Settings\SettingsConfig;
use SyncBasalam\Plugin;
use SyncBasalam\Utilities\ProductMetaKey;

defined('ABSPATH') || exit;

/** Internal, read-only source contract. Callers must authorize access before invoking it. */
final class SourceExporter
{
    public const VERSION = 1;
    private const VARIATION_MAP = 'sync_basalam_variation_map';
    private const MAX_VARIATION_ROWS = 5000;

    /**
     * Capture the configured booth, source settings and a high-water ID for a bounded export.
     * The high-water ID bounds new inserts. Individual rows are read live.
     */
    public function manifest(): array
    {
        global $wpdb;
        $saved = $this->readSettings();
        $vendorId = self::positiveId($saved[SettingsConfig::VENDOR_ID] ?? null);
        $maxId = $vendorId === null ? 0 : $wpdb->get_var(
            "SELECT MAX(ID) FROM {$wpdb->posts}
             WHERE post_type IN ('product', 'product_variation') AND post_status NOT IN ('trash', 'auto-draft')"
        );
        $this->checkQuery();
        $payments = $wpdb->prefix . 'sync_basalam_payments';
        $maxOrderLink = $vendorId === null ? 0 : $wpdb->get_var("SELECT MAX(id) FROM {$payments}");
        $this->checkQuery();

        return [
            'contract_version' => self::VERSION,
            'source_version' => Plugin::VERSION,
            'vendor_id' => $vendorId,
            'through_id' => self::positiveId($maxId) ?? 0,
            'orders_through_id' => self::positiveId($maxOrderLink) ?? 0,
        ] + SourceSettings::inspect($saved);
    }

    /**
     * Pass the booth and high-water ID from manifest(). Start after ID 0 and continue
     * with next_after_id until null (an empty products list can still have a next page).
     * Every ID is a candidate. The importer must verify remote ownership and variant
     * membership and reject duplicate claims across the ENTIRE export before applying links.
     * Unscoped legacy claims always require review, even when locally unique.
     */
    public function exportChunk(int $vendorId, int $throughId, int $afterId = 0, int $limit = 50): array
    {
        global $wpdb;
        if ($vendorId < 1 || $throughId < 0 || $afterId < 0 || $afterId > $throughId || $limit < 1 || $limit > 100) {
            throw new \InvalidArgumentException('Invalid WooSalam export cursor or chunk size.');
        }

        $this->requireBooth($vendorId);
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts}
             WHERE ID > %d AND ID <= %d AND post_type = 'product' AND post_status NOT IN ('trash', 'auto-draft')
             ORDER BY ID ASC LIMIT %d",
            $afterId, $throughId, $limit + 1
        ));
        $this->checkQuery();
        $hasMore = count($ids) > $limit;
        $ids = array_map('intval', array_slice($ids, 0, $limit));

        $products = $ids ? $this->productMappings($ids, $vendorId, $throughId) : [];
        $this->requireBooth($vendorId);

        return [
            'contract_version' => self::VERSION,
            'vendor_id' => $vendorId,
            'through_id' => $throughId,
            'next_after_id' => $hasMore ? end($ids) : null,
            'products_scanned' => count($ids),
            'products' => array_values($products),
        ];
    }

    /**
     * Reads exact order identities regardless of the local order status.
     * The payments table does not record booth ownership.
     * Verify the invoice against the destination's authorized booth and validate
     * order identity and uniqueness across pages before binding an order.
     */
    public function exportOrderChunk(int $vendorId, int $throughId, int $afterId = 0, int $limit = 50): array
    {
        global $wpdb;
        if ($vendorId < 1 || $throughId < 0 || $afterId < 0 || $afterId > $throughId || $limit < 1 || $limit > 100) {
            throw new \InvalidArgumentException('Invalid WooSalam order export cursor or chunk size.');
        }

        $this->requireBooth($vendorId);
        $payments = $wpdb->prefix . 'sync_basalam_payments';
        $rows = $this->rows(
            "SELECT id, order_id, invoice_id FROM {$payments}
             WHERE id > %d AND id <= %d ORDER BY id LIMIT %d",
            [$afterId, $throughId, $limit + 1]
        );
        $hasMore = count($rows) > $limit;
        $rows = array_slice($rows, 0, $limit);
        $orders = [];
        $candidates = [];
        $lastId = null;
        foreach ($rows as $row) {
            $lastId = (int) $row['id'];
            $wooId = self::positiveId($row['order_id']);
            $invoiceId = self::positiveId($row['invoice_id']);
            $reasons = [];
            if ($wooId === null) {
                $reasons[] = 'missing_woo_order_id';
            }
            if ($invoiceId === null) {
                $reasons[] = 'invalid_basalam_invoice_id';
            }
            if ($wooId !== null && $invoiceId !== null) {
                $candidates[$lastId] = count($orders);
            }
            $orders[] = [
                'woo_order_id' => $wooId,
                'basalam_invoice_id' => $invoiceId,
                'review_reasons' => $reasons,
            ];
        }
        $this->verifyOrderMappings($payments, $orders, $candidates);
        $this->requireBooth($vendorId);

        return [
            'contract_version' => self::VERSION,
            'vendor_id' => $vendorId,
            'through_id' => $throughId,
            'next_after_id' => $hasMore ? $lastId : null,
            'orders' => $orders,
        ];
    }

    private function verifyOrderMappings(string $payments, array &$orders, array $candidates): void
    {
        if ($candidates === []) {
            return;
        }
        $wooIds = [];
        $invoiceIds = [];
        foreach ($candidates as $index) {
            $wooIds[] = $orders[$index]['woo_order_id'];
            $invoiceIds[] = $orders[$index]['basalam_invoice_id'];
        }
        $idsSql = implode(', ', array_fill(0, count($candidates), '%d'));
        // Check both sides of the mapping across the whole table, including rows past the page's high-water mark.
        $matches = $this->rows(
            "SELECT p.id, p.order_id, p.invoice_id FROM {$payments} p
             INNER JOIN (
                 SELECT MIN(id) AS id FROM {$payments} WHERE order_id IN ($idsSql)
                 GROUP BY order_id HAVING COUNT(*) = 1
             ) w ON w.id = p.id
             INNER JOIN (
                 SELECT MIN(id) AS id FROM {$payments} WHERE invoice_id IN ($idsSql)
                 GROUP BY invoice_id HAVING COUNT(*) = 1
             ) b ON b.id = p.id",
            [...$wooIds, ...$invoiceIds]
        );
        $mappings = array_column($matches, null, 'id');
        foreach ($candidates as $id => $index) {
            $row = $mappings[$id] ?? [];
            if (self::positiveId($row['order_id'] ?? null) !== $orders[$index]['woo_order_id']
                || self::positiveId($row['invoice_id'] ?? null) !== $orders[$index]['basalam_invoice_id']) {
                $orders[$index]['woo_order_id'] = null;
                $orders[$index]['basalam_invoice_id'] = null;
                $orders[$index]['review_reasons'][] = 'payment_mapping_not_exact';
            }
        }
    }

    private function productMappings(array $ids, int $vendorId, int $throughId): array
    {
        global $wpdb;
        $scoped = ProductMetaKey::basalamProductId($vendorId);
        $legacy = ProductMetaKey::PRODUCT_ID;
        $idsSql = implode(', ', array_fill(0, count($ids), '%d'));
        $rows = $this->rows(
            "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
             WHERE post_id IN ($idsSql) AND meta_key IN (%s, %s) ORDER BY post_id, meta_id",
            [...$ids, $scoped, $legacy]
        );
        $meta = [];
        foreach ($rows as $row) {
            if (in_array($row['meta_key'], [$scoped, $legacy], true)) {
                $meta[(int) $row['post_id']][$row['meta_key']][] = $row['meta_value'];
            }
        }

        $products = [];
        $claims = [];
        foreach ($meta as $wooId => $keys) {
            $key = isset($keys[$scoped]) ? $scoped : $legacy;
            $reasons = $key === $legacy ? ['legacy_product_ownership_unverified'] : [];
            $productIds = self::idCandidates($keys[$key], 'product_id', $reasons);
            if (count($productIds) > 1) {
                $reasons[] = 'conflicting_product_ids';
            }
            $alternateLegacyIds = [];
            if (isset($keys[$scoped], $keys[$legacy])) {
                $legacyReasons = [];
                $legacyIds = self::idCandidates($keys[$legacy], 'legacy_product_id', $legacyReasons);
                $alternateLegacyIds = array_values(array_diff($legacyIds, $productIds));
                if ($legacyReasons || $alternateLegacyIds) {
                    $reasons[] = 'conflicting_legacy_product_mapping';
                }
            }
            foreach (array_merge($productIds, $alternateLegacyIds) as $id) {
                $claims[$id][] = $wooId;
            }
            $products[$wooId] = [
                'woo_product_id' => $wooId,
                'mapping_source' => $key === $scoped ? 'vendor' : 'legacy',
                'basalam_product_ids' => $productIds,
                'alternate_legacy_basalam_product_ids' => $alternateLegacyIds,
                'variations' => [],
                'review_reasons' => $reasons,
            ];
        }

        foreach ($claims as $wooIds) {
            if (count($wooIds) > 1) {
                foreach ($wooIds as $wooId) {
                    $products[$wooId]['review_reasons'][] = 'basalam_product_claimed_by_multiple_woo_products';
                }
            }
        }

        if ($products) {
            $this->addVariations($products, $throughId);
        }
        return $products;
    }

    private function addVariations(array &$products, int $throughId): void
    {
        global $wpdb;
        $mappedIds = array_keys(array_filter($products, static fn (array $row): bool => $row['basalam_product_ids'] !== []));
        if (!$mappedIds) {
            return;
        }

        $variationKey = ProductMetaKey::basalamVariationId();
        $parentsSql = implode(', ', array_fill(0, count($mappedIds), '%d'));
        $rows = $this->rows(
            "SELECT p.post_parent, p.ID, m.meta_key, m.meta_value
             FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN (%s, %s)
             WHERE p.post_parent IN ($parentsSql) AND p.post_type = 'product_variation' AND p.ID <= %d
             AND p.post_status NOT IN ('trash', 'auto-draft') ORDER BY p.ID, m.meta_id LIMIT %d",
            [$variationKey, self::VARIATION_MAP, ...$mappedIds, $throughId, self::MAX_VARIATION_ROWS + 1]
        );
        if (count($rows) > self::MAX_VARIATION_ROWS) {
            foreach ($mappedIds as $wooId) {
                $products[$wooId]['review_reasons'][] = 'variation_batch_exceeds_limit';
            }
            return;
        }

        $meta = [];
        foreach ($rows as $row) {
            $wooId = (int) $row['post_parent'];
            $variationId = (int) $row['ID'];
            $meta[$wooId][$variationId] = $meta[$wooId][$variationId] ?? [];
            if (in_array($row['meta_key'], [$variationKey, self::VARIATION_MAP], true)) {
                $meta[$wooId][$variationId][$row['meta_key']][] = $row['meta_value'];
            }
        }

        foreach ($meta as $wooId => $variations) {
            $claims = [];
            $records = [];
            foreach ($variations as $variationId => $keys) {
                $record = self::variation($variationId, $keys[$variationKey] ?? [], $keys[self::VARIATION_MAP] ?? []);
                foreach (array_unique(array_merge($record['basalam_variation_ids'], array_column($record['property_mappings'], 'basalam_variation_id'))) as $id) {
                    $claims[$id][] = $variationId;
                }
                $records[$variationId] = $record;
            }
            foreach ($claims as $variationIds) {
                if (count($variationIds) > 1) {
                    foreach ($variationIds as $variationId) {
                        $records[$variationId]['review_reasons'][] = 'basalam_variation_claimed_by_multiple_woo_variations';
                    }
                }
            }
            $products[$wooId]['variations'] = array_values($records);
        }
    }

    private static function variation(int $wooId, array $idRows, array $mapRows): array
    {
        $reasons = [];
        $ids = self::idCandidates($idRows, 'variation_id', $reasons);
        $mappings = [];
        $properties = [];
        if (count($mapRows) > 1) {
            $reasons[] = 'multiple_variation_map_rows';
        }
        foreach ($mapRows as $raw) {
            // Postmeta stores an associative array from VariantService. Never instantiate objects.
            $map = is_string($raw) && strpos($raw, 'a:') === 0
                ? @unserialize($raw, ['allowed_classes' => false]) : false;
            if (!is_array($map) || $map === [] || serialize($map) !== $raw) {
                $reasons[] = 'invalid_variation_map';
                continue;
            }
            foreach ($map as $key => $value) {
                $id = self::positiveId($value);
                $attributes = is_string($key) ? json_decode($key, false, 8) : null;
                if ($id === null || !(($attributes instanceof \stdClass && array_filter((array) $attributes, 'is_string') === (array) $attributes)
                        || $attributes === [])) {
                    $reasons[] = 'invalid_variation_map';
                    continue;
                }
                if (isset($properties[$key])) {
                    $reasons[] = $properties[$key] === $id ? 'duplicate_variation_property' : 'conflicting_variation_property';
                }
                $properties[$key] = $id;
                $mappings[] = ['property_key' => $key, 'basalam_variation_id' => $id];
            }
        }
        $mapIds = array_unique(array_column($mappings, 'basalam_variation_id'));
        if ($ids && $mapIds && (array_diff($ids, $mapIds) || array_diff($mapIds, $ids))) {
            $reasons[] = 'conflicting_variation_formats';
        }
        if (count($ids) > 1 || count($properties) > 1 || count($mapIds) > 1) {
            $reasons[] = 'one_to_many_variation';
        }
        if (!$ids && !$mapIds) {
            $reasons[] = 'missing_variation_mapping';
        }

        return [
            'woo_variation_id' => $wooId,
            'basalam_variation_ids' => $ids,
            'property_mappings' => $mappings,
            'review_reasons' => array_values(array_unique($reasons)),
        ];
    }

    private static function idCandidates(array $values, string $label, array &$reasons): array
    {
        $ids = [];
        foreach ($values as $value) {
            $id = self::positiveId($value);
            if ($id === null) {
                $reasons[] = 'invalid_' . $label;
            } elseif (isset($ids[$id])) {
                $reasons[] = 'duplicate_' . $label;
            } else {
                $ids[$id] = $id;
            }
        }
        $reasons = array_values(array_unique($reasons));
        return array_values($ids);
    }

    private static function positiveId($value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && (int) $value > 0 && (string) (int) $value === $value) {
            return (int) $value;
        }
        return null;
    }

    private function requireBooth(int $vendorId): void
    {
        $settings = $this->readSettings();
        if (self::positiveId($settings[SettingsConfig::VENDOR_ID] ?? null) !== $vendorId) {
            throw new \RuntimeException('The configured WooSalam booth has changed.');
        }
    }

    private function readSettings(): array
    {
        global $wpdb;
        // Read directly so a reconnection is visible even with a primed options cache.
        $raw = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            'sync_basalam_settings'
        ));
        $this->checkQuery();
        $settings = $raw === null ? [] : (is_string($raw) ? @unserialize($raw, ['allowed_classes' => false]) : false);
        if (!is_array($settings)) {
            throw new \RuntimeException('Invalid WooSalam source settings.');
        }
        return $settings;
    }

    private function rows(string $sql, array $args): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare($sql, $args), ARRAY_A);
        $this->checkQuery();
        return $rows;
    }

    private function checkQuery(): void
    {
        global $wpdb;
        if ($wpdb->last_error) {
            throw new \RuntimeException('WooSalam source data could not be read.');
        }
    }
}
