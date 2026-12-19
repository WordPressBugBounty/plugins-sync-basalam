<?php

namespace SyncBasalam\SalamPay;

defined('ABSPATH') || exit;

/** Reserve refund references across orders and preserve the standalone counter on handover. */
final class RefundReference
{
    private const OPTION = 'salampay_last_refund_reference';
    private const MIN_REFERENCE = 100;
    private const MAX_REFERENCE = 2147483646;

    public static function reserve(ApiClient $client, array $records)
    {
        global $wpdb;

        $deadline = microtime(true) + 12;
        for ($i = 0; $i < 50 && microtime(true) < $deadline; $i++) {
            $previous = $wpdb->get_var($wpdb->prepare(
                "SELECT option_value FROM `{$wpdb->options}` WHERE option_name = %s",
                self::OPTION
            ));
            if ($wpdb->last_error || ($previous !== null && (!ctype_digit($previous)
                || (string) (int) $previous !== $previous || (int) $previous < self::MIN_REFERENCE || (int) $previous >= self::MAX_REFERENCE))) {
                break;
            }
            $candidate = $previous === null ? self::MIN_REFERENCE : (int) $previous + 1;
            if ($candidate >= 100000000 && $candidate <= 999999999) {
                $candidate = 1000000000; // Range used by older standalone releases for random references.
            }

            $available = false;
            $legacy = wc_get_order($candidate);
            if (!isset($records[$candidate]) && (!$legacy || (int) $legacy->get_meta('_salampay_refund_reference_id') !== $candidate)) {
                $status = $client->refundStatus($candidate, 3);
                $available = ApiClient::hasProviderStatus($status, 404);
                if (!$available && (!is_array($status)
                    || !PaymentService::integerEquals($status['adjustment']['reference_id'] ?? null, $candidate))) {
                    // A timeout, proxy error or malformed reply does not establish availability.
                    break;
                }
            }

            // Advance past an occupied reference too, so a bounded scan can resume next time.
            $written = $previous === null
                ? $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO `{$wpdb->options}` (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
                    self::OPTION,
                    (string) $candidate
                ))
                : $wpdb->query($wpdb->prepare(
                    "UPDATE `{$wpdb->options}` SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s",
                    (string) $candidate,
                    self::OPTION,
                    $previous
                ));
            if ($written === false) {
                break;
            }
            if ($written === 1) {
                wp_cache_delete(self::OPTION, 'options');
                wp_cache_delete('notoptions', 'options');
                if ($available) {
                    return $candidate;
                }
            }
        }
        return new \WP_Error('salampay_refund_sequence', __('شماره پیگیری بازگشت وجه سلام‌پی رزرو نشد؛ درخواست بازگشت وجه ارسال نشد.', 'sync-basalam'));
    }
}
