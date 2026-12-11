<?php

namespace SyncBasalam\Services\Orders;

use SyncBasalam\Logger\Logger;

defined('ABSPATH') || exit;

class SyncOrderService
{
    public function syncOrders(array $orders): array
    {
        $synced = 0;
        $skipped = 0;
        $errors = [];

        if (empty($orders)) {
            return [
                'synced' => 0,
                'skipped' => 0,
                'errors' => []
            ];
        }

        foreach ($orders as $order) {
            $invoiceId = $order['order']['id'] ?? null;

            if (!$invoiceId) {
                $message = "سفارش بدون شناسه فاکتور پیدا شد: " . wp_json_encode($order, JSON_UNESCAPED_UNICODE);
                Logger::warning($message);
                continue;
            }

            try {
                $result = OrderManager::createOrderWoo([
                    'invoice_id'  => $order['order']['id'],
                    'user_id'     => $order['order']['customer']['user']['id'] ?? null,
                    'city_id'     => $order['order']['customer']['city']['id'] ?? null,
                    'province_id' => $order['order']['customer']['city']['parent']['id'] ?? null,
                ]);

                if (empty($result['success'])) {
                    $errorMsg = $result['error'] ?? 'خطای نامشخص';
                    Logger::error("خطا در ایجاد سفارش {$invoiceId}: " . $errorMsg);
                    $errors[] = "سفارش {$invoiceId}: " . $errorMsg;
                } elseif (empty($result['created'])) {
                    // The order is already saved. A status that cannot be confirmed now is
                    // retried by the scheduled reconcile; it must not replay the whole page.
                    try {
                        if (OrderManager::reconcileStatus($invoiceId, (int) $result['order_id'])) {
                            $synced++;
                        } else {
                            $skipped++;
                        }
                    } catch (\Throwable $e) {
                        $skipped++;
                        Logger::warning("وضعیت سفارش {$invoiceId} از باسلام تطبیق داده نشد: " . $e->getMessage());
                    }
                } else {
                    $synced++;
                    Logger::info("سفارش {$invoiceId} با موفقیت ایجاد شد.");
                }
            } catch (\Throwable $e) {
                Logger::error("خطا در ایجاد سفارش {$invoiceId}: " . $e->getMessage());
                $errors[] = "سفارش {$invoiceId}: " . $e->getMessage();
            }
        }

        return [
            'synced' => $synced,
            'skipped' => $skipped,
            'errors' => $errors
        ];
    }
}
