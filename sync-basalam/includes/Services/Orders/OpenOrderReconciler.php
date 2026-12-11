<?php

namespace SyncBasalam\Services\Orders;

use SyncBasalam\Logger\Logger;
use SyncBasalam\Utilities\OrderManagerUtilities;

defined('ABSPATH') || exit;

/**
 * وضعیت سفارش‌های باز باسلام در ووکامرس را مستقیم از فاکتور باسلام تطبیق می‌دهد.
 *
 * وب‌هوک تکمیل سفارش ممکن است نرسد؛ بدون این بررسی دوره‌ای، سفارش تکمیل‌شده در
 * «ارسال سفارش برای مشتری» می‌ماند. فقط سفارش‌هایی بررسی می‌شوند که هنوز باز هستند.
 */
class OpenOrderReconciler
{
    public const OPEN_STATUSES = ['bslm-wait-vendor', 'bslm-preparation', 'bslm-shipping'];
    public const MAX_AGE_DAYS = 60;

    private $reconcile;
    private $invoiceLookup;
    private $orderQuery;

    public function __construct(?callable $reconcile = null, ?callable $invoiceLookup = null, ?callable $orderQuery = null)
    {
        $this->reconcile = $reconcile ?: [OrderManager::class, 'reconcileStatus'];
        $this->invoiceLookup = $invoiceLookup ?: static function (int $orderId) {
            global $wpdb;
            return OrderManagerUtilities::getInvoiceId($wpdb, $orderId);
        };
        $this->orderQuery = $orderQuery ?: static function (array $exclude, int $limit): array {
            // Newest first: recent orders are the ones Basalam completes. Very old open
            // orders (another booth, deleted invoices) must not starve them every run.
            return array_map('intval', (array) wc_get_orders([
                'status' => self::OPEN_STATUSES,
                'limit' => $limit,
                'orderby' => 'ID',
                'order' => 'DESC',
                'date_created' => '>' . (time() - self::MAX_AGE_DAYS * DAY_IN_SECONDS),
                'exclude' => $exclude,
                'return' => 'ids',
            ]));
        };
    }

    /**
     * @param int[] $exclude سفارش‌هایی که در همین دور بررسی شده‌اند.
     * @return array{checked:int[], updated:int, failed:int}
     */
    public function reconcileBatch(array $exclude, int $limit): array
    {
        $orderIds = call_user_func($this->orderQuery, array_values(array_map('intval', $exclude)), max(1, $limit));
        $checked = [];
        $updated = 0;
        $failed = 0;

        foreach ($orderIds as $orderId) {
            $checked[] = (int) $orderId;
            $invoiceId = call_user_func($this->invoiceLookup, (int) $orderId);
            if (!$invoiceId) continue;

            try {
                if (call_user_func($this->reconcile, $invoiceId, (int) $orderId)) $updated++;
            } catch (\Throwable $e) {
                // یک فاکتور ناخوانا نباید بقیهٔ سفارش‌ها را متوقف کند.
                $failed++;
                Logger::warning('تطبیق دوره‌ای وضعیت سفارش با باسلام انجام نشد.', [
                    'order_id' => (int) $orderId,
                    'invoice_id' => $invoiceId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return ['checked' => $checked, 'updated' => $updated, 'failed' => $failed];
    }
}
