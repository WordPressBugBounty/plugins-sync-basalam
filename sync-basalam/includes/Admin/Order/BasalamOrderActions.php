<?php

namespace SyncBasalam\Admin\Order;

use SyncBasalam\Migration\Attempt;
use SyncBasalam\Migration\WriterBlocked;
use SyncBasalam\Services\Orders\OrderManager;
use SyncBasalam\Services\Orders\OrderStockReview;
use SyncBasalam\Utilities\OrderManagerUtilities;
use SyncBasalam\Utilities\ProductMetaKey;

defined('ABSPATH') || exit;

final class BasalamOrderActions
{
    public static function register(): void
    {
        add_filter('woocommerce_order_actions', [self::class, 'addActions'], 10, 2);
        add_action('woocommerce_order_action_basalam_refresh_status', [self::class, 'refreshStatus']);
        add_action('woocommerce_order_action_basalam_reduce_reviewed_stock', [self::class, 'reduceReviewedStock']);
        add_action('woocommerce_order_action_basalam_stock_already_reduced', [self::class, 'recordReviewedStock']);
        add_action('woocommerce_process_shop_order_meta', [self::class, 'linkItems'], 45);
    }

    public static function addActions(array $actions, $order): array
    {
        if (!$order instanceof \WC_Order) {
            return $actions;
        }
        global $wpdb;
        if ($order->has_status(['bslm-wait-vendor', 'bslm-preparation', 'bslm-shipping'])
            && OrderManagerUtilities::getInvoiceId($wpdb, $order->get_id())) {
            $actions['basalam_refresh_status'] = 'تطبیق وضعیت با باسلام';
        }
        if (OrderStockReview::isPending($order)) {
            $actions['basalam_reduce_reviewed_stock'] = 'ووسلام: اکنون موجودی را کم کن';
            $actions['basalam_stock_already_reduced'] = 'ووسلام: موجودی قبلاً کم شده است';
        }
        return $actions;
    }

    public static function refreshStatus(\WC_Order $order): void
    {
        global $wpdb;
        try {
            $invoiceId = OrderManagerUtilities::getInvoiceId($wpdb, $order->get_id());
            if (!$invoiceId) {
                throw new \RuntimeException('شماره سفارش باسلام پیدا نشد.');
            }
            if (!OrderManager::reconcileStatus($invoiceId, (int) $order->get_id())) {
                $order->add_order_note('وضعیت سفارش در باسلام بررسی شد؛ وضعیت ووکامرس تغییر نکرد.');
            }
        } catch (WriterBlocked $blocked) {
            self::reportPaused($blocked);
        } catch (\Throwable $error) {
            $order->add_order_note('بررسی وضعیت سفارش از باسلام انجام نشد. دوباره تلاش کنید.');
        }
    }

    public static function reduceReviewedStock(\WC_Order $order): void
    {
        self::reviewStock($order, true);
    }

    public static function recordReviewedStock(\WC_Order $order): void
    {
        self::reviewStock($order, false);
    }

    private static function reviewStock(\WC_Order $order, bool $reduce): void
    {
        try {
            OrderStockReview::resolve((int) $order->get_id(), $reduce);
        } catch (WriterBlocked $blocked) {
            self::reportPaused($blocked);
        } catch (\Throwable $error) {
            $order->add_order_note('بررسی موجودی سفارش کامل نشد. ' . $error->getMessage());
        }
    }

    private static function reportPaused(WriterBlocked $blocked): void
    {
        $response = $blocked->response();
        wp_die(esc_html($response['message']), '', ['response' => $response['status'], 'back_link' => true]);
    }

    public static function linkItems(int $orderId): void
    {
        $links = $_POST['sync_basalam_order_item_product'] ?? null;
        if (!is_array($links) || !current_user_can('edit_shop_order', $orderId)) {
            return;
        }
        try {
            Attempt::withWriter(static fn () => self::linkOrderItems($orderId, $links));
        } catch (WriterBlocked $blocked) {
            if (class_exists('WC_Admin_Meta_Boxes')) {
                \WC_Admin_Meta_Boxes::add_error($blocked->getMessage());
            }
        }
    }

    private static function linkOrderItems(int $orderId, array $links): void
    {
        $order = wc_get_order($orderId);
        global $wpdb;
        if (!$order instanceof \WC_Order || !OrderManagerUtilities::getInvoiceId($wpdb, $orderId)) {
            return;
        }

        foreach ($order->get_items() as $itemId => $item) {
            $target = $links[$itemId] ?? '';
            if (!is_string($target) || !ctype_digit($target) || (int) $target < 1) {
                continue;
            }
            $original = $item->get_product();
            if (!$original || !OrderManager::isPlaceholderProduct($original) || $item->get_meta('_reduced_stock')) {
                continue;
            }
            $product = wc_get_product((int) $target);
            if (!$product || !$product->is_type(['simple', 'variation']) || $product->get_status() === 'trash'
                || OrderManager::isPlaceholderProduct($product)) {
                $order->add_order_note(sprintf('اتصال قلم %d انجام نشد. شناسه محصول ساده یا تنوع را بررسی کنید.', $itemId));
                continue;
            }

            $taxClass = $item->get_tax_class();
            $item->set_product($product);
            $item->set_tax_class($taxClass);
            $item->save();

            $marketUrl = $item->get_meta(OrderManager::BASALAM_ITEM_LINK_META_KEY);
            if ($product->is_type('simple') && $product->get_meta(ProductMetaKey::basalamProductId())
                && is_string($marketUrl) && preg_match('~^https://basalam\.com/p/([1-9][0-9]*)$~D', $marketUrl, $match)) {
                $aliasKey = ProductMetaKey::basalamOrderProductAlias();
                if (!in_array($match[1], array_map('strval', get_post_meta($product->get_id(), $aliasKey)), true)) {
                    add_post_meta($product->get_id(), $aliasKey, $match[1]);
                }
            }
            $order->add_order_note(sprintf('قلم %d به شناسه محصول ووکامرس %d متصل شد.', $itemId, $product->get_id()));
        }
    }
}
