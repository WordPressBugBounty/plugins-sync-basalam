<?php

namespace SyncBasalam\Migration;

use SyncBasalam\Admin\Settings\SettingsConfig as Settings;
use SyncBasalam\Utilities\PriceAdjustment;

defined('ABSPATH') || exit;

final class SourceSettings
{
    private const FLAGS = [
        Settings::SYNC_STATUS_PRODUCT,
        Settings::SYNC_STATUS_PRODUCT_CREATE,
        Settings::SYNC_STATUS_PRODUCT_UPDATE,
        Settings::SYNC_STATUS_ORDER,
        Settings::AUTO_CONFIRM_ORDER,
        Settings::CAP_PREPARATION_TO_CATEGORY_MAX,
        Settings::PRODUCT_ATTRIBUTE_SUFFIX_ENABLED,
        Settings::ADD_ATTR_TO_DESC_PRODUCT,
        Settings::ADD_SHORT_DESC_TO_DESC_PRODUCT,
        Settings::REVIEW_LATE_ORDER_STOCK,
        ...Settings::CUSTOM_PRODUCT_UPDATE_FIELDS,
    ];

    private const TEXT = [
        Settings::PRODUCT_PREFIX_TITLE,
        Settings::PRODUCT_SUFFIX_TITLE,
        Settings::SYNC_PRODUCT_FIELDS,
        Settings::ROUND_PRICE,
        Settings::PRODUCT_PRICE_FIELD,
        Settings::VARIABLE_PRODUCT_STOCK_SOURCE,
        Settings::ORDER_STATUES_TYPE,
        Settings::ORDER_SHIPPING_METHOD,
        Settings::ALL_PRODUCTS_WHOLESALE,
    ];

    private const NUMBERS = [
        Settings::AUTO_FULL_UPDATE_INTERVAL,
        Settings::SAFE_STOCK,
        Settings::DEFAULT_WEIGHT,
        Settings::DEFAULT_PACKAGE_WEIGHT,
        Settings::DEFAULT_PREPARATION,
        Settings::DEFAULT_STOCK_QUANTITY,
        Settings::DISCOUNT_DURATION,
        Settings::DISCOUNT_REDUCTION_PERCENT,
    ];

    private const PRODUCT_DEFAULTS = [
        Settings::DEFAULT_WEIGHT => 100,
        Settings::DEFAULT_PACKAGE_WEIGHT => 50,
        Settings::DEFAULT_PREPARATION => 1,
        Settings::DEFAULT_STOCK_QUANTITY => 1,
    ];

    /** Source values and local interpretation only. Neither is a target configuration payload. */
    public static function inspect(array $saved): array
    {
        $settings = [];
        $deferred = [];
        foreach ([...self::FLAGS, ...self::TEXT, ...self::NUMBERS, Settings::PRICE_CHANGE_VALUE] as $key) {
            if (!array_key_exists($key, $saved)) {
                continue;
            }

            $value = $saved[$key];
            if (in_array($key, self::FLAGS, true)) {
                $valid = self::flag($value) !== null;
            } elseif (in_array($key, self::TEXT, true)) {
                $valid = is_string($value) || ($value === null && in_array($key, [
                    Settings::PRODUCT_PREFIX_TITLE, Settings::PRODUCT_SUFFIX_TITLE,
                ], true));
            } else {
                $valid = (is_numeric($value) && is_finite((float) $value))
                    || ($key === Settings::PRICE_CHANGE_VALUE && PriceAdjustment::isCommission($value));
            }

            if ($valid) {
                $settings[$key] = $value;
            } else {
                $deferred[$key] = 'invalid_source_value';
            }
        }

        $candidates = [];
        foreach ([Settings::PRODUCT_PREFIX_TITLE, Settings::PRODUCT_SUFFIX_TITLE] as $key) {
            if (isset($settings[$key])) {
                $candidates[$key] = $settings[$key];
            }
        }

        // Match WooSalam's split toggles and the legacy fallback used by SettingsManager.
        $legacy = $settings[Settings::SYNC_STATUS_PRODUCT] ?? false;
        foreach ([Settings::SYNC_STATUS_PRODUCT_CREATE, Settings::SYNC_STATUS_PRODUCT_UPDATE] as $key) {
            if (!isset($deferred[$key])
                && (isset($settings[$key]) || !isset($deferred[Settings::SYNC_STATUS_PRODUCT]))) {
                $candidates[$key] = self::flag($settings[$key] ?? $legacy);
            }
        }
        foreach ([Settings::SYNC_STATUS_ORDER, Settings::AUTO_CONFIRM_ORDER] as $key) {
            if (!isset($deferred[$key])) {
                $candidates[$key] = (bool) ($settings[$key] ?? false);
            }
        }

        $interval = $settings[Settings::AUTO_FULL_UPDATE_INTERVAL] ?? 48;
        if (!isset($deferred[Settings::AUTO_FULL_UPDATE_INTERVAL])) {
            if (in_array((float) $interval, [0.0, 24.0, 48.0], true)) {
                $candidates[Settings::AUTO_FULL_UPDATE_INTERVAL] = (int) $interval;
            } else {
                $deferred[Settings::AUTO_FULL_UPDATE_INTERVAL] = 'invalid_source_value';
            }
        }

        foreach (self::PRODUCT_DEFAULTS as $key => $fallback) {
            if (!isset($deferred[$key])) {
                $candidates[$key] = (int) ($settings[$key] ?? $fallback);
            }
        }

        foreach ([
            Settings::ROUND_PRICE => ($settings[Settings::ROUND_PRICE] ?? 'none') !== 'none',
            Settings::PRODUCT_PRICE_FIELD => ($settings[Settings::PRODUCT_PRICE_FIELD] ?? 'original_price') !== 'original_price',
            Settings::SAFE_STOCK => (int) ($settings[Settings::SAFE_STOCK] ?? 0) !== 0,
            Settings::VARIABLE_PRODUCT_STOCK_SOURCE => ($settings[Settings::VARIABLE_PRODUCT_STOCK_SOURCE] ?? 'variation') !== 'variation',
            Settings::ALL_PRODUCTS_WHOLESALE => ($settings[Settings::ALL_PRODUCTS_WHOLESALE] ?? 'none') !== 'none',
            Settings::ORDER_STATUES_TYPE => !empty($candidates[Settings::SYNC_STATUS_ORDER])
                && ($settings[Settings::ORDER_STATUES_TYPE] ?? 'woosalam_statuses') === 'woosalam_statuses',
            Settings::ORDER_SHIPPING_METHOD => !empty($candidates[Settings::SYNC_STATUS_ORDER])
                && ($settings[Settings::ORDER_SHIPPING_METHOD] ?? 'basalam') !== 'basalam',
            Settings::REVIEW_LATE_ORDER_STOCK => !empty($candidates[Settings::SYNC_STATUS_ORDER])
                && ($settings[Settings::REVIEW_LATE_ORDER_STOCK] ?? 'no') === 'yes',
        ] as $key => $needsReview) {
            if ($needsReview && !isset($deferred[$key])) {
                $deferred[$key] = 'requires_target_review';
            }
        }

        $price = self::price($settings[Settings::PRICE_CHANGE_VALUE] ?? 0);
        if (!isset($deferred[Settings::PRICE_CHANGE_VALUE])) {
            if (isset($price['reason'])) {
                $deferred[Settings::PRICE_CHANGE_VALUE] = $price['reason'];
            } else {
                $candidates[Settings::PRICE_CHANGE_VALUE] = $price;
            }
        }

        $fields = [];
        $mode = isset($deferred[Settings::SYNC_PRODUCT_FIELDS]) ? null : ($settings[Settings::SYNC_PRODUCT_FIELDS] ?? 'all');
        if ($mode === 'custom') {
            if (!array_key_exists(Settings::SYNC_PRODUCT_FIELD_SKU, $saved)) {
                $settings[Settings::SYNC_PRODUCT_FIELD_SKU] = 1;
            }
            $selectionValid = false;
            foreach (Settings::CUSTOM_PRODUCT_UPDATE_FIELDS as $key) {
                if (!empty($settings[$key])) {
                    $fields[] = $key;
                }
                if (in_array($settings[$key] ?? null, [true, 1, '1'], true)) {
                    $selectionValid = true;
                }
            }
            $deferred[Settings::SYNC_PRODUCT_FIELDS] = $selectionValid ? 'requires_target_review' : 'empty_custom_fields';
            foreach ([
                Settings::SYNC_PRODUCT_FIELD_VARIANT_PRICE => Settings::SYNC_PRODUCT_FIELD_PRICE,
                Settings::SYNC_PRODUCT_FIELD_VARIANT_STOCK => Settings::SYNC_PRODUCT_FIELD_STOCK,
            ] as $variant => $product) {
                if (in_array($variant, $fields, true) !== in_array($product, $fields, true)) {
                    $deferred[$variant] = $deferred[$variant] ?? 'different_product_and_variant_controls';
                }
            }
        } elseif ($mode !== null && !in_array($mode, ['all', 'price_stock'], true)) {
            $deferred[Settings::SYNC_PRODUCT_FIELDS] = 'invalid_source_value';
            $mode = null;
        } elseif ($mode === 'price_stock') {
            $deferred[Settings::SYNC_PRODUCT_FIELDS] = 'requires_target_review';
        }

        return [
            'policy' => self::policy($settings, $deferred),
            'candidates' => $candidates,
            'update_fields' => ['mode' => $mode, 'selected' => $fields],
            'deferred' => $deferred,
        ];
    }

    /** The wire payload contains source units and exact types expected by Core. */
    private static function policy(array $settings, array $deferred): ?array
    {
        if (in_array('invalid_source_value', $deferred, true)
            || in_array('outside_core_bounds', $deferred, true)
            || in_array('empty_custom_fields', $deferred, true)) {
            return null;
        }

        foreach ($settings as $key => &$value) {
            if (in_array($key, [
                Settings::REVIEW_LATE_ORDER_STOCK, Settings::ADD_ATTR_TO_DESC_PRODUCT, Settings::ADD_SHORT_DESC_TO_DESC_PRODUCT,
            ], true)) {
                $value = $value === 'yes';
            } elseif ($key === Settings::CAP_PREPARATION_TO_CATEGORY_MAX) {
                $value = $value !== 'no';
            } elseif (in_array($key, [
                Settings::SYNC_STATUS_ORDER, Settings::AUTO_CONFIRM_ORDER, Settings::PRODUCT_ATTRIBUTE_SUFFIX_ENABLED,
                ...Settings::CUSTOM_PRODUCT_UPDATE_FIELDS,
            ], true)) {
                $value = (bool) $value;
            } elseif (in_array($key, self::FLAGS, true)) {
                $value = self::flag($value);
            } elseif (in_array($key, self::NUMBERS, true)) {
                if ((float) $value !== (float) (int) $value) {
                    return null;
                }
                $value = (int) $value;
            } elseif ($key === Settings::PRICE_CHANGE_VALUE && !PriceAdjustment::isCommission($value)) {
                $value = (int) PriceAdjustment::normalize($value);
            }
        }
        unset($value);

        // Preserve the effective defaults in the installed WooSalam version as well as
        // values explicitly saved by the merchant. Missing split toggles inherit the aggregate.
        foreach (self::PRODUCT_DEFAULTS + [Settings::ORDER_STATUES_TYPE => 'woosalam_statuses'] as $key => $default) {
            $settings[$key] = $settings[$key] ?? $default;
        }

        return ['version' => SourceExporter::VERSION, 'settings' => (object) $settings];
    }

    private static function flag($value): ?bool
    {
        if (in_array($value, [true, 1, '1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        return in_array($value, [false, 0, '0', 'false', 'no', 'off', ''], true) ? false : null;
    }

    private static function price($value): array
    {
        if (PriceAdjustment::isCommission($value)) {
            return ['reason' => 'commission'];
        }
        // Guard the integer cast in normalize, then apply the Core bounds in Toman before multiplying.
        $amount = (float) $value;
        if ($amount <= (float) PHP_INT_MIN || $amount >= (float) PHP_INT_MAX) {
            return ['reason' => 'outside_core_bounds'];
        }
        $amount = (int) PriceAdjustment::normalize($value);
        if (PriceAdjustment::isPercent($amount)) {
            return ['unit' => 'percent', 'value' => $amount];
        }
        if ($amount < -100000000000 || $amount > 1000000000) {
            return ['reason' => 'outside_core_bounds'];
        }
        return ['unit' => 'rial', 'value' => $amount * 10];
    }
}
