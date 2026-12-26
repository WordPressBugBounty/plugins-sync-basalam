<?php

namespace SyncBasalam\Migration;

defined('ABSPATH') || exit;

final class OrderStatusFence
{
    public static function register(): void
    {
        add_action('woocommerce_before_order_object_save', [self::class, 'beforeOrderSave'], PHP_INT_MAX);
        add_filter('wp_insert_post_data', [self::class, 'beforePostSave'], PHP_INT_MAX, 2);

        add_action('woocommerce_order_status_bslm-rejected', 'wc_maybe_increase_stock_levels');
        foreach (['bslm-preparation', 'bslm-shipping', 'bslm-completed'] as $status) {
            add_action('woocommerce_order_status_' . $status, 'wc_maybe_reduce_stock_levels');
        }
    }

    public static function beforeOrderSave(\WC_Order $order): void
    {
        if (self::isBasalamStatus($order->get_status('edit'))
            && (!$order->get_id() || array_key_exists('status', $order->get_changes()))) {
            self::guard();
        }
    }

    public static function beforePostSave(array $data, array $post): array
    {
        if ($data['post_type'] === 'shop_order' && self::isBasalamStatus($data['post_status'])
            && (empty($post['ID']) || get_post_status((int) $post['ID']) !== $data['post_status'])) {
            self::guard();
        }
        return $data;
    }

    private static function isBasalamStatus(string $status): bool
    {
        return strpos($status, 'bslm-') === 0 || strpos($status, 'wc-bslm-') === 0;
    }

    private static function guard(): void
    {
        try {
            Attempt::admitWriterUntilShutdown();
        } catch (WriterBlocked $blocked) {
            // WC_Order::save() catches exceptions from its before-save hook.
            // End the request before it can dispatch the status and stock hooks.
            $response = $blocked->response();
            if (wp_doing_ajax()) {
                wp_send_json_error($response, $response['status']);
            }
            wp_die(new \WP_Error($response['error'], $response['message'], $response), '', ['response' => $response['status']]);
        }
    }
}
