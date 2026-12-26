<?php

namespace SyncBasalam\Services\Orders;

use SyncBasalam\Migration\Attempt;
use SyncBasalam\Migration\WriterBlocked;
use SyncBasalam\Jobs\LockManager;

use SyncBasalam\Admin\Settings\SettingsConfig;
use SyncBasalam\Config\Endpoints;
use SyncBasalam\Logger\Logger;
use SyncBasalam\Migrations\Versions\Migration_1_10_52;
use SyncBasalam\Utilities\GetProvincesData;
use SyncBasalam\Utilities\ProductMetaKey;
use SyncBasalam\Services\ApiServiceManager;

defined('ABSPATH') || exit;

class OrderManager
{

    private static function shouldBypassWccfOrderHooks()
    {
        return class_exists('WCCF_WC_Order') && !class_exists('RightPress_Product_Price_Shop');
    }

    private static function removeWccfOrderSaveHooks()
    {
        global $wp_filter;

        $removedHooks = [];

        if (!is_array($wp_filter) && !($wp_filter instanceof \ArrayAccess)) {
            return $removedHooks;
        }

        foreach ($wp_filter as $hookName => $hook) {
            if (!isset($hook->callbacks) || !is_array($hook->callbacks)) {
                continue;
            }

            foreach ($hook->callbacks as $priority => $callbacks) {
                foreach ($callbacks as $callbackConfig) {
                    $callback = $callbackConfig['function'] ?? null;

                    if (!is_array($callback) || !is_object($callback[0] ?? null) || !isset($callback[1])) {
                        continue;
                    }

                    if (!($callback[0] instanceof \WCCF_WC_Order) || $callback[1] !== 'save_order_field_values') {
                        continue;
                    }

                    if (remove_filter($hookName, $callback, $priority)) {
                        $removedHooks[] = [
                            'hook' => $hookName,
                            'callback' => $callback,
                            'priority' => $priority,
                            'accepted_args' => $callbackConfig['accepted_args'] ?? 1,
                        ];
                    }
                }
            }
        }

        return $removedHooks;
    }

    private static function restoreWccfOrderSaveHooks(array $removedHooks)
    {
        foreach ($removedHooks as $hookConfig) {
            add_filter(
                $hookConfig['hook'],
                $hookConfig['callback'],
                $hookConfig['priority'],
                $hookConfig['accepted_args']
            );
        }
    }

    private static function executeWithoutWccfOrderSaveHooks(callable $callback, $invoice_id, $contextLabel)
    {
        $removedWccfHooks = [];

        if (self::shouldBypassWccfOrderHooks()) {
            $removedWccfHooks = self::removeWccfOrderSaveHooks();
        }

        try {
            return $callback();
        } finally {
            if (!empty($removedWccfHooks)) {
                self::restoreWccfOrderSaveHooks($removedWccfHooks);
            }
        }
    }

    public static function createOrderWooFromRequest(\WP_REST_Request $request)
    {
        return self::createRestResponse(
            self::createOrderWoo($request->get_params())
        );
    }

    public static function orderManger(\WP_REST_Request $request, $checkSyncStatus = true)
    {
        try {
            return Attempt::withWriter(static fn () => self::handleOrderEvent($request, $checkSyncStatus));
        } catch (WriterBlocked $blocked) {
            return self::createRestResponse($blocked->response());
        }
    }

    private static function handleOrderEvent(\WP_REST_Request $request, $checkSyncStatus)
    {
        $parsedParams = $request->get_params();

        if ($checkSyncStatus && !syncBasalamSettings()->getSettings(SettingsConfig::SYNC_STATUS_ORDER)) {
            return self::createRestResponse([
                'success' => true,
                'message' => 'Order sync is disabled.',
                'status'  => 200,
            ]);
        }

        Logger::debug("دریافت رویداد سفارش: " . json_encode($parsedParams));

        if (isset($parsedParams['event_id']) && $parsedParams['event_id'] == 7) {
            if ($parsedParams['type'] == 'shipped') {
                return self::createRestResponse(self::shippedOrderWoo($parsedParams['invoice_id']));
            } elseif ($parsedParams['type'] == 'cancelled') {
                return self::createRestResponse(self::cancelOrderWoo($parsedParams['invoice_id']));
            } elseif ($parsedParams['type'] == 'preparation') {
                return self::createRestResponse(self::confirmOrderWoo($parsedParams['invoice_id']));
            }
        } elseif (isset($parsedParams['event_id']) && $parsedParams['event_id'] == 3) {
            if ($parsedParams['status'] == '3195') {
                return self::createRestResponse(self::completeOrderWoo($parsedParams['more_data']['invoice_id']));
            } elseif ($parsedParams['status'] == '3067' || $parsedParams['status'] == '3233') {
                return self::createRestResponse(self::cancelOrderWoo($parsedParams['more_data']['invoice_id']));
            }
        } else {
            return self::createOrderWooFromRequest($request);
        }

        return self::createRestResponse([
            'success' => false,
            'message' => 'Unsupported order event.',
            'error'   => 'The incoming event did not match any supported order action.',
            'status'  => 400,
        ]);
    }

    public static function createOrderWoo($params, ?string $eventStatus = null)
    {
        if (empty($params['invoice_id'])) {
            return [
                'success' => false,
                'message' => 'Missing invoice_id.',
                'error' => 'invoice_id is required to create an order.',
                'status' => 400,
            ];
        }
        try {
            return Attempt::withWriter(static fn () => self::importOrder($params, $eventStatus));
        } catch (WriterBlocked $blocked) {
            return $blocked->response();
        }
    }

    private static function importOrder($params, ?string $eventStatus)
    {
        $payment_id = $params['payment_id'] ?? null;
        $invoice_id = $params['invoice_id'];
        $user_id = $params['user_id'] ?? null;
        $city_id = $params['city_id'] ?? null;
        $province_id = $params['province_id'] ?? null;

        global $wpdb;
        $table_name = $wpdb->prefix . 'sync_basalam_payments';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table; identifier from $wpdb->prefix, not user input.
        $existingOrderId = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT order_id FROM {$table_name} WHERE invoice_id = %d LIMIT 1",
                $invoice_id
            )
        );

        // A failed lookup is not proof that the invoice is new. In particular,
        // missing plugin tables must never cause another stock-reducing order.
        if ($wpdb->last_error !== '') {
            return self::orderStorageUnavailable($wpdb->last_error);
        }

        try {
            $existingOrderIsValid = $existingOrderId && self::persistedOrderExists($existingOrderId);
        } catch (\Throwable $error) {
            return self::orderStorageUnavailable($error->getMessage());
        }

        if ($existingOrderIsValid) {
            return [
                'success'  => true,
                'message'  => 'Order already exists.',
                'order_id' => (int) $existingOrderId,
                'created'  => false,
                'status'   => 200,
            ];
        }

        $lockName = self::invoiceLockName($invoice_id);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Named MySQL advisory lock; no object cache applicable.
        $gotLock = $wpdb->get_var(
            $wpdb->prepare("SELECT GET_LOCK(%s, 0)", $lockName)
        );

        if ($wpdb->last_error !== '' || $gotLock === null) {
            return self::orderStorageUnavailable($wpdb->last_error ?: 'Could not acquire the invoice lock.');
        }

        if ($gotLock !== '1' && $gotLock !== 1) {
            Logger::debug("ریکوئست تکراری webhook برای invoice_id {$invoice_id} ـ نادیده گرفته شد (در حال پردازش توسط ریکوئست دیگر).");
            return [
                'success' => false,
                'message' => 'Order is already being processed by another request.',
                'error'   => 'Retry after the current invoice import finishes.',
                'status'  => 409,
            ];
        }

        try {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table; identifier from $wpdb->prefix, not user input.
            $existingOrderId = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT order_id FROM {$table_name} WHERE invoice_id = %d LIMIT 1",
                    $invoice_id
                )
            );

            if ($wpdb->last_error !== '') {
                return self::orderStorageUnavailable($wpdb->last_error);
            }

            try {
                $existingOrderIsValid = $existingOrderId && self::persistedOrderExists($existingOrderId);
            } catch (\Throwable $error) {
                return self::orderStorageUnavailable($error->getMessage());
            }

            if ($existingOrderIsValid) {
                return [
                    'success'  => true,
                    'message'  => 'Order already exists.',
                    'order_id' => (int) $existingOrderId,
                    'created'  => false,
                    'status'   => 200,
                ];
            }

            if (version_compare((string) get_option('sync_basalam_version', '0.0.0'), Migration_1_10_52::VERSION, '<')) {
                return self::orderStorageUnavailable('The order mapping schema migration has not completed.');
            }

            return self::createOrderWooLocked($invoice_id, $payment_id, $user_id, $city_id, $province_id, $table_name, $existingOrderId, $eventStatus);
        } finally {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Named MySQL advisory lock; no object cache applicable.
            $wpdb->query(
                $wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName)
            );
        }
    }

    private static function invoiceLockName($invoiceId): string
    {
        return 'sync_basalam_invoice_' . (int) $invoiceId;
    }

    private static function assertInvoiceWriter($invoiceId): string
    {
        Attempt::assertWriter();
        $lock = self::invoiceLockName($invoiceId);
        if (!(new LockManager())->ownsNamedLock($lock)) {
            throw new WriterBlocked();
        }
        return $lock;
    }

    private static function orderStorageUnavailable($databaseError)
    {
        Logger::error('امکان بررسی سفارش‌های ثبت‌شده در جدول sync_basalam_payments وجود ندارد: ' . $databaseError);

        return [
            'success' => false,
            'message' => 'Order synchronization storage is unavailable.',
            'error'   => 'Existing invoices could not be checked. Repair the order mapping table before retrying.',
            'status'  => 503,
        ];
    }

    /** Read the authoritative store, bypassing objects cached before a rollback. */
    private static function persistedOrderExists($orderId): bool
    {
        global $wpdb;
        $hpos = class_exists('Automattic\\WooCommerce\\Utilities\\OrderUtil')
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        $table = $hpos ? $wpdb->prefix . 'wc_orders' : $wpdb->posts;
        $typeColumn = $hpos ? 'type' : 'post_type';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Identifiers selected from core storage names; fresh read is required after rollback.
        $type = $wpdb->get_var($wpdb->prepare("SELECT {$typeColumn} FROM {$table} WHERE id = %d", $orderId));
        if ($wpdb->last_error !== '') {
            throw new \RuntimeException($wpdb->last_error);
        }
        if ($type !== null && $type !== 'shop_order') {
            // A refund, HPOS placeholder or another post is not evidence of a deleted order.
            throw new \RuntimeException('Mapped order ID belongs to another record type.');
        }
        return $type === 'shop_order';
    }

    private static function assertOrderPersisted($orderId, int $expectedItems): void
    {
        global $wpdb;
        if (!$orderId || !self::persistedOrderExists($orderId)) {
            throw new \RuntimeException('The WooCommerce order was not persisted.');
        }
        $itemsTable = $wpdb->prefix . 'woocommerce_order_items';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Core WooCommerce table, count persisted product lines rather than the in-memory order.
        $count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$itemsTable} WHERE order_id = %d AND order_item_type = 'line_item'", $orderId));
        if ($wpdb->last_error !== '' || (int) $count !== $expectedItems) {
            throw new \RuntimeException('The WooCommerce order items were not fully persisted. ' . $wpdb->last_error);
        }
    }

    private static function assertMappingPersisted($table, $invoiceId, $orderId): void
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom mapping table; verify the write, including after COMMIT.
        $count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE invoice_id = %d AND order_id = %d", $invoiceId, $orderId));
        if ($wpdb->last_error !== '' || (int) $count !== 1) {
            throw new \RuntimeException('The invoice mapping was not persisted. ' . $wpdb->last_error);
        }
    }

    /**
     * Recover the invoice mapping when a third-party callback implicitly
     * commits the WooCommerce order before the import transaction reaches the
     * mapping insert. The import lock is still held by the caller, so this
     * autocommit write cannot race another import for the same invoice.
     */
    private static function recoverPersistedOrderMapping(
        string $table,
        int $invoiceId,
        int $orderId,
        int $expectedItems,
        $paymentId,
        $userId,
        $cityId,
        $provinceId
    ): ?array {
        global $wpdb;

        try {
            if (!self::persistedOrderExists($orderId)) {
                return null;
            }

            self::assertOrderPersisted($orderId, $expectedItems);

            // A mapping may already have been committed immediately before
            // the savepoint disappeared. Reuse it only when it points to the
            // same durable order; never overwrite another order's identity.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom mapping table; invoice is held by the advisory lock and the result is re-verified below.
            $row = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT order_id FROM {$table} WHERE invoice_id = %d LIMIT 1",
                    $invoiceId
                )
            );

            if ($wpdb->last_error !== '') {
                throw new \RuntimeException($wpdb->last_error);
            }

            if ($row && $row->order_id !== null && (int) $row->order_id !== $orderId) {
                return null;
            }

            $lock = self::assertInvoiceWriter($invoiceId);
            if ($row) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Repair only this invoice's dangling mapping while its lock is held.
                $updated = $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$table} SET order_id = %d WHERE invoice_id = %d AND order_id IS NULL
                         AND IS_USED_LOCK(%s) = CONNECTION_ID()",
                        $orderId,
                        $invoiceId,
                        $lock
                    )
                );
                if ($updated === false) {
                    throw new \RuntimeException($wpdb->last_error);
                }
            } else {
                self::insertPaymentMapping($table, $invoiceId, $orderId, $paymentId, $userId, $cityId, $provinceId);
            }

            self::assertMappingPersisted($table, $invoiceId, $orderId);
            Logger::warning("اتصال فاکتور {$invoiceId} پس از commit ضمنی تراکنش بازیابی شد؛ سفارش {$orderId} دوباره ساخته نمی‌شود.");

            return [
                'success'  => true,
                'message'  => 'Order created successfully',
                'order_id' => $orderId,
                'created'  => true,
                'status'   => 200,
            ];
        } catch (WriterBlocked $blocked) {
            throw $blocked;
        } catch (\Throwable $error) {
            Logger::warning("بازیابی اتصال فاکتور {$invoiceId} ناموفق بود: " . $error->getMessage());
            return null;
        }
    }

    private static function createOrderWooLocked($invoice_id, $payment_id, $user_id, $city_id, $province_id, $table_name, $staleOrderId, ?string $eventStatus)
    {
        try {
            $response = self::fetchInvoice($invoice_id);

            if (isset($response['success']) && !$response['success']) {
                Logger::error("درخواست API ناموفق بود: " . ($response['error'] ?? 'خطای نامشخص'));

                return [
                    'success' => false,
                    'message' => 'Failed to fetch invoice details.',
                    'error'   => $response['error'] ?? 'Unknown error',
                    'status'  => 500,
                ];
            }

            $api_response = $response['body'] ?? '';
            $data = json_decode($api_response, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return [
                    'success' => false,
                    'message' => 'Failed to parse API response.',
                    'error'   => 'Invalid JSON response: ' . json_last_error_msg(),
                    'status'  => 500,
                ];
            }

            if (empty($data)) {
                Logger::error("پاسخ خالی از API برای فاکتور دریافت شد: $invoice_id");

                return [
                    'success' => false,
                    'message' => 'Empty API response.',
                    'error'   => 'No data received from API',
                    'status'  => 500,
                ];
            }

            $user_id = $user_id ?? ($data['customer_data']['user']['id'] ?? null);
            $city_id = $city_id ?? ($data['customer_data']['city']['id'] ?? null);
            $province_id = $province_id ?? ($data['customer_data']['city']['parent']['id'] ?? null);

            if (empty($data['items']) || !is_array($data['items'])) {
                throw new \RuntimeException('The invoice has no product items.');
            }
            foreach ($data['items'] as $item) {
                if (!is_array($item) || empty($item['product']['id']) || (int) ($item['quantity'] ?? 1) < 1) {
                    throw new \RuntimeException('The invoice contains an invalid product item.');
                }
            }

            return Attempt::persistWriter(static fn () => self::persistImportedOrder(
                $data, $invoice_id, $payment_id, $user_id, $city_id, $province_id, $table_name, $staleOrderId, $eventStatus
            ));
        } catch (WriterBlocked $blocked) {
            throw $blocked;
        } catch (\Throwable $error) {
            Logger::error($error->getMessage());
            return self::orderImportFailure();
        }
    }

    private static function persistImportedOrder(array $data, $invoice_id, $payment_id, $user_id, $city_id, $province_id, $table_name, $staleOrderId, ?string $eventStatus): array
    {
        global $wpdb;

        $transaction = new OrderImportTransaction($wpdb);
        $order = null;
        $recoveryCandidate = null;
        $completed = false;
        $lock = self::assertInvoiceWriter($invoice_id);
        try {
            // Fetching the invoice must not keep a database transaction open over HTTP.
            $transaction->begin();
            // Only remove a proven missing mapping, under the invoice lock and in the same transaction as its replacement.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table; invoice and prior order are prepared.
            if ($wpdb->query($wpdb->prepare("DELETE FROM {$table_name} WHERE invoice_id = %d AND (order_id = %d OR order_id IS NULL) AND IS_USED_LOCK(%s) = CONNECTION_ID()", $invoice_id, (int) $staleOrderId, $lock)) === false) {
                throw new \RuntimeException('The stale invoice mapping could not be replaced.');
            }

            $order = self::executeWithoutWccfOrderSaveHooks(function () use ($invoice_id) {
                self::assertInvoiceWriter($invoice_id);
                return wc_create_order();
            }, $invoice_id, 'wc_create_order');

            if (is_wp_error($order)) {
                throw new \RuntimeException('wc_create_order failed: ' . $order->get_error_message());
            }

            if (!$order instanceof \WC_Order) {
                throw new \RuntimeException('wc_create_order did not return a valid WC_Order instance.');
            }
            if (isset($data['items']) && is_array($data['items'])) {
                foreach ($data['items'] as $item) {
                    self::addBasalamItemToOrder($order, $item, true);
                }
            }

            if (isset($data['customer_data']['recipient']) && is_array($data['customer_data']['recipient'])) {
                $recipient = $data['customer_data']['recipient'];
                $province = $data['customer_data']['city']['parent']['title'] ?? '';
                $city = $data['customer_data']['city']['title'] ?? '';

                $full_name = $recipient['name'] ?? '';
                $first_name = '';
                $last_name = '';
                if (!empty($full_name)) {
                    $parts = explode(' ', trim($full_name));
                    $parts = array_filter($parts);

                    if (count($parts) === 1) {
                        $first_name = $parts[0];
                        $last_name = $parts[0];
                    } else {
                        $first_name = array_shift($parts);
                        $last_name = implode(' ', $parts);
                    }
                }

                $prefix = syncBasalamSettings()->getSettings(SettingsConfig::CUSTOMER_PREFIX_NAME);
                $suffix = syncBasalamSettings()->getSettings(SettingsConfig::CUSTOMER_SUFFIX_NAME);

                if (!empty($prefix)) $first_name = $prefix . ' ' . $first_name;
                if (!empty($suffix)) $last_name = $last_name . ' ' . $suffix;

                // Set basic billing info
                $order->set_billing_first_name($first_name);
                $order->set_billing_last_name($last_name);
                $order->set_billing_address_1($recipient['postal_address'] ?? '');
                $order->set_billing_postcode($recipient['postal_code'] ?? '');
                $order->set_billing_country('IR');
                $order->set_billing_phone($recipient['mobile'] ?? '');

                // Set basic shipping info
                $order->set_shipping_first_name($first_name);
                $order->set_shipping_last_name($last_name);
                $order->set_shipping_address_1($recipient['postal_address'] ?? '');
                $order->set_shipping_postcode($recipient['postal_code'] ?? '');
                $order->set_shipping_phone($recipient['mobile'] ?? '');
                $order->set_shipping_country('IR');

                // Set state and city with PWS compatibility
                $addressData = [
                        'province' => $province,
                    'city'     => $city,
                ];
                GetProvincesData::setOrderAddress($order, $addressData, 'billing');
                GetProvincesData::setOrderAddress($order, $addressData, 'shipping');

                // Add shipping method based on settings
                $shipping_method_setting = syncBasalamSettings()->getSettings(SettingsConfig::ORDER_SHIPPING_METHOD);

                if (isset($data['financial_report']['shipping_submit']['total']['amount'])) {
                    $shipping_cost = $data['financial_report']['shipping_submit']['total']['amount'];

                    $currency = get_woocommerce_currency();
                    if ($currency === 'IRT') {
                        $shipping_cost = $shipping_cost / 10;
                    } elseif ($currency === 'IRHT') {
                        $shipping_cost = $shipping_cost / 10000;
                    } elseif ($currency === 'IRHR') {
                        $shipping_cost = $shipping_cost / 1000;
                    }

                    $shipping_item = new \WC_Order_Item_Shipping();

                    if ($shipping_method_setting === 'basalam') {
                        // Use Basalam shipping method title from API
                        if (isset($data['parcel_detail']['shipping_method']['title'])) {
                            $shipping_method_title = $data['parcel_detail']['shipping_method']['title'];
                            $shipping_item->set_method_title($shipping_method_title);
                        }
                        $shipping_item->set_method_id('basalam_shipping');
                    } elseif (strpos($shipping_method_setting, 'wc_') === 0) {
                        // Use WooCommerce shipping method
                        $wc_method_id = substr($shipping_method_setting, 3); // Remove 'wc_' prefix

                        // Find the shipping method instance
                        $method_instance_id = self::findShippingMethodInstanceId($wc_method_id);
                        if ($method_instance_id) {
                            $shipping_item->set_method_id($wc_method_id . ':' . $method_instance_id);

                            // Get the method title from WooCommerce
                            $method_title = self::getShippingMethodTitle($wc_method_id, $method_instance_id);
                            if ($method_title) {
                                $shipping_item->set_method_title($method_title);
                            }
                        } else {
                            // Fallback to method id without instance
                            $shipping_item->set_method_id($wc_method_id);
                            $shipping_item->set_method_title($wc_method_id);
                        }
                    }

                    $shipping_item->set_total(floatval($shipping_cost));
                    $shipping_item->set_taxes([]);
                    $order->add_item($shipping_item);
                }
            }

            $order->calculate_totals();

            $total_price = 0;
            $products_total = 0;

            if (isset($data['items']) && is_array($data['items'])) {
                foreach ($data['items'] as $item) {
                    if (isset($item['financial_report']['report_items']) && is_array($item['financial_report']['report_items'])) {
                        foreach ($item['financial_report']['report_items'] as $report_item) {
                            if (isset($report_item['title']) && $report_item['title'] === 'قیمت محصول' && isset($report_item['amount'])) {
                                $products_total += (int) $report_item['amount'];
                                break;
                            }
                        }
                    }
                }
            }

            if ($products_total > 0) {
                $total_price = $products_total;
            } else {
                if (isset($data['financial_report']['product_cost']['report_items'][0]['amount'])) {
                    $total_price += $data['financial_report']['product_cost']['report_items'][0]['amount'];
                }
            }

            if (isset($data['financial_report']['shipping_cost']['total']['amount'])) {
                $total_price += $data['financial_report']['shipping_cost']['total']['amount'];
            }

            if ($total_price > 0) {
                $currency = get_woocommerce_currency();
                if ($currency === 'IRT') {
                    $total_price = $total_price / 10;
                } elseif ($currency === 'IRHT') {
                    $total_price = $total_price / 10000;
                } elseif ($currency === 'IRHR') {
                    $total_price = $total_price / 1000;
                }
                $order->set_total($total_price);
            }

            $order->set_payment_method('basalam payment method');
            $order->set_payment_method_title('Basalam Payment');

            $orderStatusType = syncBasalamSettings()->getSettings(SettingsConfig::ORDER_STATUES_TYPE);

            $marketStatus = self::statusFromBasalam($data['status']['id'] ?? null);
            $lateStatuses = ['bslm-shipping', 'bslm-completed'];
            if (syncBasalamSettings()->getSettings(SettingsConfig::REVIEW_LATE_ORDER_STOCK) === 'yes'
                && (in_array($marketStatus, $lateStatuses, true) || in_array($eventStatus, $lateStatuses, true))) {
                OrderStockReview::hold($order);
            }

            if ($orderStatusType == 'woocommerce_statuses') {
                $order->set_status('processing');
            } else {
                $order->set_status($marketStatus ?? 'bslm-wait-vendor');
            }

            $purchase_count = $data['customer_data']['purchase_count'] ?? 0;
            $fee_amount = $data['financial_report']['product_cost']['report_items'][2]['amount'] ?? 0;
            $balance_amount = $data['financial_report']['product_cost']['total']['amount'] ?? 0;


            $order->update_meta_data('_basalam_fee_amount', intval($fee_amount / 10));
            $order->update_meta_data('_basalam_balance_amount', intval($balance_amount / 10));
            $order->update_meta_data('_basalam_purchase_count', $purchase_count);
            $order->update_meta_data('_is_sync_basalam_order', true);

            if (isset($data['hash_id'])) {
                $order->update_meta_data('_sync_basalam_hash_id', $data['hash_id']);
            }

            self::executeWithoutWccfOrderSaveHooks(function () use ($order, $invoice_id) {
                self::assertInvoiceWriter($invoice_id);
                $order->save();
            }, $invoice_id, 'order->save()');

            $order_id = $order->get_id();
            if ($order_id) {

                $transaction->assertActive();
                self::assertOrderPersisted($order_id, count($data['items']));

                self::insertPaymentMapping($table_name, $invoice_id, $order_id, $payment_id, $user_id, $city_id, $province_id);

                self::assertMappingPersisted($table_name, $invoice_id, $order_id);
                self::assertInvoiceWriter($invoice_id);
                $transaction->commit();
                self::assertOrderPersisted($order_id, count($data['items']));
                self::assertMappingPersisted($table_name, $invoice_id, $order_id);
                $completed = true;

                return [
                    'success'  => true,
                    'message'  => 'Order created successfully',
                    'order_id' => $order_id,
                    'created'  => true,
                    'status'   => 200,
                ];
            } else {
                throw new \Exception("خطا در ایجاد سفارش با شناسه $invoice_id ، از گزینه بررسی سفارشات استفاده نمایید.");
            }
        } catch (\Throwable $e) {
            if ($e instanceof WriterBlocked) {
                throw $e;
            }
            self::assertInvoiceWriter($invoice_id);
            Logger::error($e->getMessage());

            if ($order instanceof \WC_Order && $order->get_id() && !empty($data['items']) && is_array($data['items'])) {
                $recoveryCandidate = [
                    'order_id'       => (int) $order->get_id(),
                    'expected_items' => count($data['items']),
                ];
            }
        } finally {
            $transaction->finish();
            if (!$completed && $order instanceof \WC_Order) {
                // A hook may have rolled back immediately before INSERT, leaving that INSERT in autocommit.
                // Remove only this attempt's mapping and only when its order is proven absent.
                try {
                    if (!self::persistedOrderExists($order->get_id())) {
                        self::assertInvoiceWriter($invoice_id);
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Guarded cleanup of this failed attempt; never deletes a surviving order or another mapping.
                        if ($wpdb->query($wpdb->prepare(
                            "DELETE FROM {$table_name} WHERE invoice_id = %d AND order_id = %d AND IS_USED_LOCK(%s) = CONNECTION_ID()",
                            $invoice_id, $order->get_id(), $lock
                        )) === false) {
                            Logger::error('Could not remove the failed import mapping: ' . $wpdb->last_error);
                        }
                    }
                } catch (\Throwable $error) {
                    Logger::warning('Could not verify the failed import mapping: ' . $error->getMessage());
                }
                self::clearRolledBackOrderCaches($order);
            }
        }

        if ($recoveryCandidate !== null) {
            $recovered = self::recoverPersistedOrderMapping(
                $table_name,
                (int) $invoice_id,
                $recoveryCandidate['order_id'],
                $recoveryCandidate['expected_items'],
                $payment_id,
                $user_id,
                $city_id,
                $province_id
            );
            if ($recovered !== null) {
                return $recovered;
            }
        }

        return self::orderImportFailure();
    }

    private static function insertPaymentMapping($table, $invoiceId, $orderId, $paymentId, $userId, $cityId, $provinceId): void
    {
        global $wpdb;
        $lock = self::assertInvoiceWriter($invoiceId);
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT INTO `{$table}` (payment_id, invoice_id, user_id, city_id, province_id, order_id)
             SELECT NULLIF(%s, ''), %d, NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), %d
             WHERE IS_USED_LOCK(%s) = CONNECTION_ID()",
            $paymentId === null ? '' : (int) $paymentId,
            $invoiceId,
            $userId === null ? '' : (int) $userId,
            $cityId === null ? '' : (int) $cityId,
            $provinceId === null ? '' : (int) $provinceId,
            $orderId,
            $lock
        ));
        if ($inserted !== 1) {
            self::assertInvoiceWriter($invoiceId);
            throw new \RuntimeException('The invoice mapping could not be stored.');
        }
    }

    private static function orderImportFailure(): array
    {
        return [
            'success' => false,
            'message' => 'Failed to create order.',
            'error'   => 'The order could not be fully stored. Retry the invoice import.',
            'status'  => 500,
        ];
    }

    private static function clearRolledBackOrderCaches(\WC_Order $order): void
    {
        try {
            clean_post_cache($order->get_id());
            if (class_exists('Automattic\\WooCommerce\\Caches\\OrderCache')) {
                wc_get_container()->get(\Automattic\WooCommerce\Caches\OrderCache::class)->remove($order->get_id());
            }
            $hposStore = 'Automattic\\WooCommerce\\Internal\\DataStores\\Orders\\OrdersTableDataStore';
            if (class_exists($hposStore) && method_exists($hposStore, 'clear_cached_data')) {
                wc_get_container()->get($hposStore)->clear_cached_data([$order->get_id()]);
            }
            foreach ($order->get_items() as $item) {
                foreach (array_filter([$item->get_product_id(), $item->get_variation_id()]) as $productId) {
                    clean_post_cache($productId);
                    wc_delete_product_transients($productId);
                    \WC_Cache_Helper::invalidate_cache_group('product_' . $productId);
                }
            }
        } catch (\Throwable $error) {
            Logger::warning('Could not clear rolled-back order caches: ' . $error->getMessage());
        }
    }

    private static function fetchInvoice($invoiceId): array
    {
        $vendorId = syncBasalamSettings()->getSettings(SettingsConfig::VENDOR_ID);
        $api = syncBasalamContainer()->get(ApiServiceManager::class);
        return $api->get(sprintf(Endpoints::ORDER_DETAIL, $vendorId, $invoiceId));
    }

    private static function statusFromBasalam($id): ?string
    {
        $statuses = [
            '3067' => 'bslm-rejected',
            '3739' => 'bslm-wait-vendor',
            '3237' => 'bslm-preparation',
            '3238' => 'bslm-shipping',
            '3195' => 'bslm-completed',
            '3233' => 'bslm-rejected',
        ];
        return is_scalar($id) ? ($statuses[(string) $id] ?? null) : null;
    }

    public static function reconcileStatus($invoiceId, int $orderId): bool
    {
        return Attempt::withWriter(static fn () => self::reconcileOrder($invoiceId, $orderId));
    }

    private static function reconcileOrder($invoiceId, int $orderId): bool
    {
        $order = wc_get_order($orderId);
        if (!$order instanceof \WC_Order) {
            throw new \RuntimeException('سفارش ووکامرس پیدا نشد.');
        }
        $from = $order->get_status();
        if (!in_array($from, ['bslm-wait-vendor', 'bslm-preparation', 'bslm-shipping'], true)) {
            return false;
        }

        // The parcel list can describe only one shipment of a multi-parcel order.
        $response = self::fetchInvoice($invoiceId);
        $invoice = json_decode($response['body'] ?? '', true);
        $target = self::statusFromBasalam($invoice['status']['id'] ?? null);
        if (empty($response['success']) || (string) ($invoice['id'] ?? '') !== (string) $invoiceId || $target === null) {
            throw new \RuntimeException('وضعیت فاکتور از باسلام تأیید نشد.');
        }
        if ($from === $target) {
            return false;
        }

        // An intermediate response may be stale. Also avoid overwriting a status
        // that changed while the marketplace request was in flight.
        $order->get_data_store()->read($order);
        if ($order->get_status() !== $from || self::isEarlierActiveStatus($from, $target)) {
            return false;
        }
        if (!Attempt::persistWriter(static fn () => $order->update_status($target, 'وضعیت سفارش از باسلام بررسی و همگام شد.'))) {
            throw new \RuntimeException('ذخیره وضعیت سفارش ووکامرس انجام نشد.');
        }
        return true;
    }

    private static function isEarlierActiveStatus(string $current, string $target): bool
    {
        $progress = [
            'bslm-wait-vendor' => 0,
            'bslm-preparation' => 1,
            'bslm-shipping' => 2,
            'bslm-completed' => 3,
            'bslm-rejected' => 3,
        ];
        return isset($progress[$current], $progress[$target])
            && $progress[$target] < $progress[$current]
            && $progress[$target] < 3;
    }

    public static function cancelOrderWoo($invoice_id)
    {
        return self::updateOrderStatus($invoice_id, 'bslm-rejected', 'bslm-rejected');
    }

    public static function completeOrderWoo($invoice_id)
    {
        return self::updateOrderStatus($invoice_id, 'bslm-completed', 'bslm-completed');
    }

    public static function confirmOrderWoo($invoice_id)
    {
        return self::updateOrderStatus($invoice_id, 'bslm-preparation', 'bslm-preparation');
    }

    public static function shippedOrderWoo($invoice_id)
    {
        return self::updateOrderStatus($invoice_id, 'bslm-shipping', 'bslm-shipping');
    }

    public static function updateOrderStatus($invoice_id, $status, $job = null)
    {
        try {
            return Attempt::withWriter(static fn () => self::applyOrderStatus($invoice_id, $status, $job));
        } catch (WriterBlocked $blocked) {
            return $blocked->response();
        }
    }

    private static function applyOrderStatus($invoice_id, $status, $job)
    {
        $create_result = self::createOrderWoo(['invoice_id' => $invoice_id], $status);
        if (empty($create_result['success'])) {
            return $create_result;
        }
        $order_id = $create_result['order_id'] ?? null;

        if (!$order_id) {
            return [
                'success'    => false,
                'message'    => 'Order not found.',
                'error'      => "No WooCommerce order found for invoice_id {$invoice_id}.",
                'invoice_id' => $invoice_id,
                'status'     => 404,
            ];
        }

        try {
            $order = wc_get_order($order_id);

            if ($order && $order instanceof \WC_Order) {
                $preserveWooStatus = $status === 'bslm-preparation'
                    && syncBasalamSettings()->getSettings(SettingsConfig::ORDER_STATUES_TYPE) === 'woocommerce_statuses';

                $preserveWooStatus = $preserveWooStatus || self::isEarlierActiveStatus($order->get_status(), $status);
                if ($preserveWooStatus) {
                    $status = $order->get_status();
                } elseif ($order->get_status() !== $status && !$order->update_status($status)) {
                    throw new \RuntimeException('WooCommerce could not save the order status.');
                }
                return [
                    'success'    => true,
                    'message'    => $preserveWooStatus ? 'Order retained its WooCommerce status.' : 'Order status updated successfully.',
                    'order_id'   => $order_id,
                    'invoice_id' => $invoice_id,
                    'job'        => $job,
                    'status_key' => $status,
                    'status'     => 200,
                ];
            }
        } catch (\Throwable $error) {
            Logger::error('Order status update failed: ' . $error->getMessage());
            return [
                'success' => false,
                'message' => 'Order status could not be saved.',
                'error' => 'Retry the order status update.',
                'order_id' => $order_id,
                'invoice_id' => $invoice_id,
                'status' => 500,
            ];
        }

        Logger::error("آبجکت سفارش ووکامرس برای order_id {$order_id} و invoice_id {$invoice_id} معتبر نیست");
        return [
            'success'    => false,
            'message'    => 'Invalid WooCommerce order object.',
            'error'      => "Invalid WooCommerce order object for order_id {$order_id} and invoice_id {$invoice_id}.",
            'order_id'   => $order_id,
            'invoice_id' => $invoice_id,
            'status'     => 500,
        ];
    }

    public static function getPlaceholderProductId()
    {
        $product_id = wc_get_product_id_by_sku(self::PLACEHOLDER_SKU)
            ?: self::productExistsByTitle(self::PLACEHOLDER_NAME);
        if (!$product_id) {
            $product = new \WC_Product_Simple();
            $product->set_name(self::PLACEHOLDER_NAME);
            $product->set_status('draft');
            $product->set_sku(self::PLACEHOLDER_SKU);
            $product->save();
            $product_id = $product->get_id();
        }

        return $product_id;
    }

    public static function getWooProductSimpleId($sync_basalam_product_id)
    {
        $key = ProductMetaKey::basalamProductId();
        $lookup = [
            'post_type'      => 'product',
            'meta_value'     => $sync_basalam_product_id,
            'posts_per_page' => 2,
        ];
        $current = get_posts($lookup + ['meta_key' => $key]);
        if ($current) {
            return count($current) === 1 ? $current[0]->ID : null;
        }

        $aliases = get_posts($lookup + ['meta_key' => ProductMetaKey::basalamOrderProductAlias()]);
        if (count($aliases) !== 1 || !get_post_meta($aliases[0]->ID, $key, true)) {
            return null;
        }
        $product = wc_get_product($aliases[0]->ID);
        return $product && $product->is_type('simple') ? $product->get_id() : null;
    }

    public static function getWooProductVariableId($sync_basalam_product_variant_id)
    {
        $args = [
            'post_type'      => 'product_variation',
            'posts_per_page' => 1,
            'meta_key'       => 'sync_basalam_variation_id',
            'meta_value'     => $sync_basalam_product_variant_id,
            'fields'         => 'ids',
        ];

        $variation = get_posts($args);

        return !empty($variation) ? $variation[0] : null;
    }

    public static function productExistsByTitle($title)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct lookup on core posts table; no cache key available for this title match.
        $product_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status != 'private' AND post_title = %s LIMIT 1",
                $title
            )
        );

        return $product_id ? $product_id : false;
    }

    public const PLACEHOLDER_SKU = 'placeholder-basalam-product';
    private const PLACEHOLDER_NAME = 'این محصول در سایت شما تعریف نشده است ، برای مشاهده جزییات به باسلام مراجعه کنید';

    public static function isPlaceholderProduct(\WC_Product $product): bool
    {
        return $product->get_sku() === self::PLACEHOLDER_SKU
            || ($product->is_type('simple') && $product->get_status() === 'draft'
                && $product->get_name() === self::PLACEHOLDER_NAME && !$product->managing_stock()
                && !$product->get_meta(ProductMetaKey::basalamProductId()));
    }

    public const BASALAM_ITEM_NAME_META_KEY = '_sync_basalam_item_name';
    public const BASALAM_ITEM_LINK_META_KEY = '_sync_basalam_item_url';
    public const LEGACY_BASALAM_ITEM_NAME_META_KEY = 'نام محصول در باسلام';
    public const LEGACY_BASALAM_ITEM_LINK_META_KEY = 'لینک محصول در باسلام';

    public static function addBasalamItemToOrder(\WC_Order $order, array $item, bool $strict = false)
    {
        $sync_basalam_product_id = $item['product']['id'] ?? null;
        $quantity = $item['quantity'] ?? 1;
        $item_id = $item['id'] ?? null;

        if (!$sync_basalam_product_id) {
            return;
        }

        try {
            $basalam_item_name = self::extractBasalamItemName($item);

            if (!empty($item['variation']['id'])) {
                $woo_product_id = self::getWooProductVariableId($item['variation']['id']);
            } else {
                $woo_product_id = self::getWooProductSimpleId($sync_basalam_product_id);
            }

            $product = null;

            if ($woo_product_id) {
                $product = wc_get_product($woo_product_id);
            }


            
            if (!$product) {
                $placeholder_product_id = self::getPlaceholderProductId();

                if ($placeholder_product_id) {
                    $product = wc_get_product($placeholder_product_id);
                }
            }

            if (!$product) {
                if ($strict) {
                    throw new \RuntimeException('The invoice product could not be loaded.');
                }
                return;
            }

            $order_item_id = $order->add_product($product, $quantity);
            if ($strict && !$order_item_id) {
                throw new \RuntimeException('The invoice product could not be added to the order.');
            }

            if ($item_id && $order_item_id) {
                $order->update_meta_data('_sync_basalam_item_id_' . $order_item_id, $item_id);
            }

            self::setBasalamItemNameOnOrderItem($order, $order_item_id, $basalam_item_name, $sync_basalam_product_id);
            self::set_item_price_from_financial_report($order, $order_item_id, $item, $quantity);
        } catch (\Exception $e) {
            Logger::error('خطا در ایجاد سفارش: ' . $e->getMessage());
            if ($strict) {
                throw $e;
            }
        }
    }

    public static function extractBasalamItemName(array $item): string
    {
        $product = is_array($item['product'] ?? null) ? $item['product'] : [];
        $productTitle = trim((string) ($product['title'] ?? ($product['name'] ?? '')));

        if ($productTitle === '') {
            return '';
        }

        $variationTitle = '';
        if (is_array($item['variation'] ?? null)) {
            $variationTitle = trim((string) ($item['variation']['title'] ?? ($item['variation']['name'] ?? '')));
        }

        if ($variationTitle !== '' && mb_stripos($productTitle, $variationTitle) === false) {
            return $productTitle . ' - ' . $variationTitle;
        }

        return $productTitle;
    }

    public static function setBasalamItemNameOnOrderItem($order, $order_item_id, $basalam_item_name, $basalam_product_id = null)
    {
        $basalam_item_name = trim((string) $basalam_item_name);

        if (empty($order_item_id) || $basalam_item_name === '' || !$order instanceof \WC_Order) {
            return false;
        }

        $order_item = $order->get_item($order_item_id);
        if (!$order_item instanceof \WC_Order_Item_Product) {
            return false;
        }

        $order_item->update_meta_data(self::BASALAM_ITEM_NAME_META_KEY, $basalam_item_name);
        $order_item->delete_meta_data(self::LEGACY_BASALAM_ITEM_NAME_META_KEY);
        $order_item->delete_meta_data(self::LEGACY_BASALAM_ITEM_LINK_META_KEY);

        if ($basalam_product_id) {
            $link = 'https://basalam.com/p/' . (int) $basalam_product_id;
            $order_item->update_meta_data(
                self::BASALAM_ITEM_LINK_META_KEY,
                $link
            );
        }

        $order_item->save();

        return true;
    }

    private static function set_item_price_from_financial_report($order, $order_item_id, $item, $quantity)
    {
        $product_price = 0;
        if (isset($item['financial_report']['report_items']) && is_array($item['financial_report']['report_items'])) {
            foreach ($item['financial_report']['report_items'] as $report_item) {
                if (isset($report_item['title']) && $report_item['title'] === 'قیمت محصول' && isset($report_item['amount'])) {
                    $product_price = (int) $report_item['amount'];
                    break;
                }
            }
        }

        if ($product_price > 0) {
            $currency = get_woocommerce_currency();
            if ($currency === 'IRT') {
                $product_price = $product_price / 10;
            } elseif ($currency === 'IRHT') {
                $product_price = $product_price / 10000;
            } elseif ($currency === 'IRHR') {
                $product_price = $product_price / 1000;
            }

            $order_item = $order->get_item($order_item_id);
            if ($order_item) {
                $order_item->set_subtotal($product_price);
                $order_item->set_total($product_price);
                $order_item->save();
            }
        }
    }

    private static function findShippingMethodInstanceId($method_id)
    {
        if (!class_exists('WC_Shipping_Zones')) {
            return null;
        }

        $shipping_zones = \WC_Shipping_Zones::get_zones();

        foreach ($shipping_zones as $zone) {
            $zone_id = $zone['id'] ?? 0;
            $shipping_zone = new \WC_Shipping_Zone($zone_id);
            $methods = $shipping_zone->get_shipping_methods(true);

            foreach ($methods as $method) {
                if ($method->id === $method_id) {
                    return $method->instance_id;
                }
            }
        }

        return null;
    }

    private static function getShippingMethodTitle($method_id, $instance_id)
    {
        if (!class_exists('WC_Shipping_Zones')) {
            return null;
        }

        $shipping_zones = \WC_Shipping_Zones::get_zones();

        foreach ($shipping_zones as $zone) {
            $zone_id = $zone['id'] ?? 0;
            $shipping_zone = new \WC_Shipping_Zone($zone_id);
            $methods = $shipping_zone->get_shipping_methods(true);

            foreach ($methods as $method) {
                if ($method->id === $method_id && $method->instance_id == $instance_id) {
                    return $method->get_title() ?: $method->get_method_title();
                }
            }
        }

        return null;
    }

    private static function createRestResponse(array $result)
    {
        $status = (int) ($result['status'] ?? (!empty($result['success']) ? 200 : 500));
        unset($result['status']);

        $response = new \WP_REST_Response($result, $status);
        if (($result['error'] ?? '') === 'sync_basalam_writer_blocked') {
            $response->header('Retry-After', '60');
        }
        return $response;
    }
}
