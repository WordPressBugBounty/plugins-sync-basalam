<?php

namespace SyncBasalam\Services\Orders;

use SyncBasalam\Migration\Attempt;

defined('ABSPATH') || exit;

final class OrderStockReview
{
    private const META = '_sync_basalam_stock_review';
    private static $approvedOrderId = 0;

    public static function hold(\WC_Order $order): void
    {
        $order->update_meta_data(self::META, 'pending');
    }

    public static function isPending(\WC_Order $order): bool
    {
        return $order->get_meta(self::META) === 'pending';
    }

    public static function allowReduction($allowed, $order)
    {
        if (!$order instanceof \WC_Order) {
            $order = wc_get_order($order);
        }
        if (!$order instanceof \WC_Order || self::$approvedOrderId === (int) $order->get_id()) {
            return $allowed;
        }
        return $allowed && $order->get_meta(self::META) === '';
    }

    public static function resolve(int $orderId, bool $reduce): void
    {
        Attempt::withWriter(static fn () => self::resolveReview($orderId, $reduce));
    }

    private static function resolveReview(int $orderId, bool $reduce): void
    {
        global $wpdb;
        $lock = 'sync_basalam_stock_review_' . $orderId;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Serialize competing decisions for the same order.
        $acquired = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock));
        if ((int) $acquired !== 1) {
            throw new \RuntimeException('بررسی موجودی هم‌اکنون در حال انجام است.');
        }
        try {
            $order = wc_get_order($orderId);
            if (!$order instanceof \WC_Order || !self::isPending($order)) {
                return;
            }

            if ($reduce) {
                self::reduce($order);
                $order->delete_meta_data(self::META);
            } else {
                // No WooCommerce stock flag: a cancellation must not restore
                // inventory based on an adjustment made outside the order.
                if ($order->get_data_store()->get_stock_reduced($orderId)) {
                    throw new \RuntimeException('کسر موجودی این سفارش قبلاً آغاز شده است. کسر اقلام باقی‌مانده را تکمیل کنید.');
                }
                $order->update_meta_data(self::META, 'recorded');
            }
            $order->save_meta_data();
            $order->add_order_note($reduce
                ? 'پس از بررسی، کسر موجودی این سفارش در ووکامرس انجام شد.'
                : 'مدیر فروشگاه تأیید کرد موجودی این سفارش قبلاً کسر شده است.');
        } finally {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release this review's advisory lock.
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    private static function reduce(\WC_Order $order): void
    {
        if (!$order->has_status(['bslm-preparation', 'bslm-shipping', 'bslm-completed', 'processing', 'completed', 'on-hold'])) {
            throw new \RuntimeException('وضعیت فعلی سفارش اجازه کسر موجودی نمی‌دهد.');
        }
        if (get_option('woocommerce_manage_stock') !== 'yes') {
            throw new \RuntimeException('مدیریت موجودی در تنظیمات ووکامرس غیرفعال است.');
        }

        $managed = [];
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if (!$product || OrderManager::isPlaceholderProduct($product)) {
                throw new \RuntimeException('ابتدا اقلام بدون اتصال را به محصول یا تنوع ووکامرس وصل کنید.');
            }
            if ($product->managing_stock()) {
                $managed[] = $item;
            }
        }

        self::$approvedOrderId = (int) $order->get_id();
        try {
            wc_reduce_stock_levels($order);
        } finally {
            self::$approvedOrderId = 0;
        }
        $reducedCount = count(array_filter($managed, static function ($item) {
            return (bool) $item->get_meta('_reduced_stock', true);
        }));
        $order->get_data_store()->set_stock_reduced($order->get_id(), $reducedCount > 0);
        if ($reducedCount !== count($managed)) {
            throw new \RuntimeException('موجودی بعضی اقلام کسر نشد. یادداشت‌های سفارش را بررسی کنید و دوباره تلاش کنید.');
        }
    }
}
