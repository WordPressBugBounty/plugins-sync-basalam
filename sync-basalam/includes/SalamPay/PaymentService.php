<?php

namespace SyncBasalam\SalamPay;

defined('ABSPATH') || exit;

final class PaymentService
{
    private const HOOK = 'sync_basalam_salampay_reconcile_payment';
    private const CLOSED_STATUSES = ['cancelled', 'bslm-rejected', 'refunded'];
    private const EXPIRY_VERSION = 2; // Shared with the standalone plugin.
    private const EXPIRY_GRACE = 600;

    public static function start(int $orderId)
    {
        $lease = OrderLock::acquire($orderId);
        if (!$lease) {
            return self::error('busy', __('درخواست قبلی سفارش در حال بررسی است؛ کمی بعد دوباره تلاش کنید.', 'sync-basalam'));
        }
        try {
            $order = wc_get_order($orderId);
            if (!self::canStart($order)) {
                return self::error('order', __('سفارش برای پرداخت سلام‌پی معتبر نیست.', 'sync-basalam'));
            }
            if (!Settings::configured()) {
                return self::error('config', __('درگاه سلام‌پی تنظیم نشده است.', 'sync-basalam'));
            }
            $previous = (string) $order->get_meta('_salampay_session_state');
            if ($previous === 'conflict') {
                return self::referenceConflict();
            }
            $key = (string) $order->get_meta('_salampay_session_key');
            if ($key !== '' && $previous !== 'declined') {
                $expiry = (int) $order->get_meta('_salampay_session_expires');
                if ((int) $order->get_meta('_salampay_session_expiry_v') < self::EXPIRY_VERSION
                    && ($expiry === 0 || $expiry > time())) {
                    // An older version may have stored an expiry in the wrong time zone.
                    $snapshot = self::sessionSnapshot($order);
                    if ($snapshot) {
                        $expiry = $snapshot['expired'] ? min($snapshot['expiry'], time()) : $snapshot['expiry'];
                        $order->update_meta_data('_salampay_session_expires', $expiry);
                        $order->update_meta_data('_salampay_session_expiry_v', self::EXPIRY_VERSION);
                        $order->save_meta_data();
                    }
                }
                if ($expiry <= time()) {
                    $outcome = self::verifyLocked($orderId);
                    if ($outcome === 'paid') {
                        return ['result' => 'success', 'redirect' => wc_get_order($orderId)->get_checkout_order_received_url()];
                    }
                    if (is_wp_error($outcome) && $outcome->get_error_code() !== 'salampay_inquiry') {
                        return $outcome;
                    }
                    if (!in_array($outcome, ['failed', 'unpaid'], true)) {
                        return self::error('expired', __('مهلت لینک سلام‌پی پایان یافته و نتیجهٔ پرداخت هنوز قطعی نیست؛ با شماره همین سفارش از فروشگاه پیگیری کنید.', 'sync-basalam'));
                    }
                    $order = wc_get_order($orderId);
                    if (!self::canStart($order) || $order->get_meta('_salampay_session_state') !== 'declined') {
                        return self::error('order', __('این سفارش برای پرداخت دوباره باز نیست.', 'sync-basalam'));
                    }
                    $previous = 'declined';
                }
            }
            $payload = self::payload($order);
            if (is_wp_error($payload)) {
                return $payload;
            }
            if ($key !== '' && $previous !== 'declined') {
                $expected = (int) $order->get_meta('_salampay_expected_amount');
                $currency = (string) $order->get_meta('_salampay_currency');
                if (($expected > 0 && $expected !== $payload['amount']) || ($currency !== '' && $currency !== $order->get_currency())) {
                    return self::error('changed', __('مبلغ سفارش پس از شروع پرداخت تغییر کرده است؛ بررسی پشتیبانی لازم است.', 'sync-basalam'));
                }
                return self::redirect($key);
            }
            if ($previous !== 'declined' && (in_array($previous, ['creating', 'unknown', 'ready', 'paid_after_close', 'unbound'], true)
                || $order->get_meta('_salampay_reference_id'))) {
                return self::error('uncertain', __('پرداخت قبلی این سفارش نیاز به بررسی دارد؛ درخواست تکراری ارسال نشد.', 'sync-basalam'));
            }
            $minimum = Settings::minimumRial();
            if ($payload['amount'] < $minimum) {
                return self::error('amount', sprintf(__('حداقل مبلغ سفارش برای پرداخت با سلام‌پی %s ریال است.', 'sync-basalam'), number_format_i18n($minimum)));
            }
            // Local order numbers can already belong to another payment at the
            // provider. Persist an independent reference before the only POST;
            // Session references must fit the provider's signed int32 limit.
            $reference = random_int(1000000000, 2147483647);
            if ((int) $order->get_meta('_salampay_reference_id') === $reference) {
                return self::referenceConflict();
            }
            foreach (['_salampay_session_id', '_salampay_session_key', '_salampay_session_expires', '_salampay_session_expiry_v',
                '_salampay_session_status', '_salampay_inquiry_attempts', '_salampay_inquiry', '_salampay_amount_unit'] as $field) {
                $order->delete_meta_data($field);
            }
            $payload['reference_id'] = $reference;
            // A lost POST reply might have been a conflict. Require this attempt marker
            // before using a terminal result when there is no saved session ID.
            $payload['metadata']->salampay_attempt = bin2hex(random_bytes(16));
            $order->update_meta_data('_salampay_attempt', $payload['metadata']->salampay_attempt);
            $order->update_meta_data('_salampay_reference_id', $reference);
            $order->update_meta_data('_salampay_expected_amount', $payload['amount']);
            $order->update_meta_data('_salampay_currency', $order->get_currency());
            $order->update_meta_data('_salampay_session_state', 'creating');
            $order->save();
            self::schedule($orderId);
            $result = Settings::client()->createSession($payload);
            $order = wc_get_order($orderId);
            if (!$order || $order->get_payment_method() !== 'salampay' || (int) $order->get_meta('_salampay_reference_id') !== $reference) {
                return self::error('changed', __('سفارش هنگام ایجاد نشست تغییر کرده است؛ نتیجه پرداخت نیاز به بررسی دارد.', 'sync-basalam'), 409);
            }
            if (is_wp_error($result)) {
                if ((int) ($result->get_error_data()['status_code'] ?? 0) === 409) {
                    // This reference may identify somebody else's successful
                    // payment. Never inquire it into this order or retry it.
                    $order->update_meta_data('_salampay_session_state', 'conflict');
                    $order->save();
                    wp_clear_scheduled_hook(self::HOOK, [$orderId]);
                    return self::referenceConflict();
                }
                $rejected = ApiClient::definitiveRejection($result);
                $order->update_meta_data('_salampay_session_state', $rejected ? 'rejected' : 'unknown');
                if ($rejected) {
                    $order->delete_meta_data('_salampay_reference_id');
                    wp_clear_scheduled_hook(self::HOOK, [$orderId]);
                }
                $order->save();
                return self::error('create', $rejected
                    ? __('شروع پرداخت سلام‌پی ممکن نشد؛ تنظیمات درگاه و اطلاعات سفارش را بررسی کنید.', 'sync-basalam')
                    : __('نتیجه شروع پرداخت مشخص نیست و خودکار بررسی می‌شود؛ درخواست را دوباره ارسال نکنید.', 'sync-basalam'));
            }
            $session = $result['session'] ?? null;
            $expires = is_array($session) ? self::sessionExpiry($session['expires_at'] ?? null) : null;
            if (!is_array($session) || !is_string($session['key'] ?? null) || $session['key'] === ''
                || !self::positiveInteger($session['id'] ?? null)
                || !self::integerEquals($session['amount'] ?? null, $payload['amount'])
                || !self::integerEquals($session['reference_id'] ?? null, $reference)
                || !$expires) {
                $order->update_meta_data('_salampay_session_state', 'unknown');
                $order->save();
                return self::error('session', __('پاسخ نشست سلام‌پی معتبر نیست؛ نتیجه پرداخت نیاز به بررسی دارد.', 'sync-basalam'));
            }
            $order->update_meta_data('_salampay_session_id', (int) $session['id']);
            $order->update_meta_data('_salampay_session_key', $session['key']);
            $order->update_meta_data('_salampay_session_expires', $expires);
            $order->update_meta_data('_salampay_session_expiry_v', self::EXPIRY_VERSION);
            $order->update_meta_data('_salampay_session_state', 'ready');
            $order->save();
            if ($expires <= time()) {
                return self::error('expired', __('مهلت نشست سلام‌پی پایان یافته است؛ نتیجه در استعلام بعدی بررسی می‌شود.', 'sync-basalam'));
            }
            if (!self::canStart($order)) {
                return self::error('changed', __('سفارش هنگام ایجاد نشست دیگر قابل پرداخت نیست؛ نتیجه نیاز به بررسی دارد.', 'sync-basalam'), 409);
            }
            $order->update_status('pending', __('مشتری به صفحه پرداخت سلام‌پی منتقل شد.', 'sync-basalam'));
            return self::redirect($session['key']);
        } finally {
            OrderLock::release($orderId, $lease);
        }
    }

    public static function payload($order)
    {
        try {
            $currency = $order->get_currency();
            $amount = Money::rial($order->get_total(), $currency);
            if ($amount <= 1000) {
                return self::error('amount', __('مبلغ پرداخت سلام‌پی باید بیشتر از ۱۰۰۰ ریال باشد.', 'sync-basalam'));
            }
            $mobile = self::mobile($order->get_billing_phone());
            if ($mobile !== '' && !preg_match('/^09[0-9]{9}$/D', $mobile)) {
                return self::error('mobile', __('شماره موبایل صورتحساب برای پرداخت سلام‌پی معتبر نیست.', 'sync-basalam'));
            }
            $items = [];
            $itemsTotal = 0;
            foreach ($order->get_items() as $itemId => $item) {
                $quantity = (int) $item->get_quantity();
                if ($quantity < 1 || (float) $item->get_quantity() !== (float) $quantity) {
                    return self::error('quantity', __('تعداد محصول برای پرداخت سلام‌پی باید عدد صحیح مثبت باشد.', 'sync-basalam'));
                }
                $subtotal = Money::rial((float) $item->get_subtotal() + (float) $item->get_subtotal_tax(), $currency);
                $unit = intdiv($subtotal, $quantity);
                $remainder = $subtotal % $quantity;
                $base = [
                    'id' => $item->get_variation_id() ?: ($item->get_product_id() ?: $itemId),
                    'title' => $item->get_name(), 'category' => ['id' => 1, 'title' => __('محصول ووکامرس', 'sync-basalam')],
                    'metadata' => ['order_item_id' => $itemId],
                ];
                // Split only the rounding remainder, keeping exact Rial totals.
                if ($quantity > $remainder) {
                    $items[] = $base + ['unit_price' => $unit, 'quantity' => $quantity - $remainder];
                }
                if ($remainder) {
                    $items[] = $base + ['unit_price' => $unit + 1, 'quantity' => $remainder];
                }
                $itemsTotal += $subtotal;
            }
            $discount = Money::rial((float) $order->get_discount_total() + (float) $order->get_discount_tax(), $currency);
            $difference = $amount + $discount - $itemsTotal;
            if ($difference > 0) {
                $items[] = ['id' => 0, 'title' => __('هزینه ارسال و سایر هزینه‌های سفارش', 'sync-basalam'),
                    'unit_price' => $difference, 'quantity' => 1, 'category' => ['id' => 1, 'title' => __('هزینه سفارش', 'sync-basalam')]];
            } elseif ($difference < 0) {
                $discount -= $difference; // Negative fees are an additional discount.
            }
            $payload = [
                'amount' => $amount, 'reference_id' => (int) ($order->get_meta('_salampay_reference_id') ?: $order->get_id()),
                'callback_url' => add_query_arg(['order_id' => $order->get_id(), 'key' => $order->get_order_key()], rest_url('salampay/v1/callback')),
                'items' => $items, 'discount' => $discount,
                'metadata' => (object) ['integration' => 'woosalam'],
            ];
            // The provider accepts an omitted optional mobile, but rejects "".
            if ($mobile !== '') {
                $payload['mobile'] = $mobile;
            }
            return $payload;
        } catch (\InvalidArgumentException $e) {
            return self::error('currency', __('مبلغ یا واحد پول سفارش برای سلام‌پی معتبر نیست.', 'sync-basalam'));
        }
    }

    public static function verify(int $orderId)
    {
        $lease = OrderLock::acquire($orderId);
        if (!$lease) {
            return self::error('busy', __('پرداخت سفارش در حال بررسی است.', 'sync-basalam'), 409);
        }
        try {
            return self::verifyLocked($orderId);
        } finally {
            OrderLock::release($orderId, $lease);
        }
    }

    private static function verifyLocked(int $orderId)
    {
        try {
            $order = wc_get_order($orderId);
            if (!$order || $order->get_payment_method() !== 'salampay' || !$order->get_meta('_salampay_reference_id')) {
                return self::error('order', __('سابقه پرداخت سلام‌پی پیدا نشد.', 'sync-basalam'), 404);
            }
            if ($order->get_meta('_salampay_session_state') === 'conflict') {
                return self::referenceConflict();
            }
            // Never overwrite an administrator's later completion/refund/cancellation.
            if ($order->get_meta('_salampay_paid') || $order->get_date_paid()) {
                return 'paid';
            }
            if ($order->get_meta('_salampay_session_state') === 'paid_after_close' && $order->has_status(self::CLOSED_STATUSES)) {
                return self::closedPayment();
            }
            if ($order->get_meta('_salampay_session_state') === 'declined') {
                return (($order->get_meta('_salampay_inquiry')['result'] ?? '') === 'unpaid') ? 'unpaid' : 'failed';
            }
            $reference = (int) $order->get_meta('_salampay_reference_id');
            $client = Settings::client();
            $payment = $client->payment($reference);
            if (ApiClient::hasProviderStatus($payment, 404) && self::canConfirmExpiry($order)) {
                // Read the payment again after confirming that the hosted link is closed.
                $payment = $client->payment($reference);
                if (ApiClient::hasProviderStatus($payment, 404)) {
                    $fresh = wc_get_order($orderId);
                    if ($fresh && $fresh->get_payment_method() === 'salampay' && !$fresh->get_date_paid()
                        && !$fresh->get_meta('_salampay_paid') && (int) $fresh->get_meta('_salampay_reference_id') === $reference) {
                        self::closeAttempt($fresh, 'unpaid');
                        $fresh->add_order_note(sprintf(__('مهلت لینک سلام‌پی با مرجع %s پایان یافت و استعلام سلام‌پی پرداختی برای آن پیدا نکرد (HTTP 404).', 'sync-basalam'), $reference));
                        return 'unpaid';
                    }
                }
            }
            $order = wc_get_order($orderId);
            if (!$order || $order->get_payment_method() !== 'salampay' || (int) $order->get_meta('_salampay_reference_id') !== $reference) {
                return self::error('changed', __('سفارش هنگام استعلام پرداخت تغییر کرده است؛ بررسی پشتیبانی لازم است.', 'sync-basalam'), 409);
            }
            if ($order->get_meta('_salampay_paid') || $order->get_date_paid()) {
                return 'paid';
            }
            if (is_wp_error($payment)) {
                $data = $payment->get_error_data();
                $diagnostic = trim('HTTP ' . ((int) ($data['status_code'] ?? 0) ?: '—') . ' ' . ($data['provider_error'] ?? ''));
                return self::error('inquiry', sprintf(__('نتیجه پرداخت سلام‌پی هنوز قابل تأیید نیست؛ دوباره بررسی کنید (%s).', 'sync-basalam'), $diagnostic), 503);
            }
            $expected = (int) $order->get_meta('_salampay_expected_amount');
            $current = Money::rial($order->get_total(), $order->get_currency());
            $expected = $expected ?: $current; // Existing standalone orders have no snapshot.
            if (!self::positiveInteger($payment['id'] ?? null)
                || !self::integerEquals($payment['reference_id'] ?? null, $reference)
                || !self::integerEquals($payment['amount'] ?? null, $expected)
                || $current !== $expected
                || ($order->get_meta('_salampay_currency') && $order->get_meta('_salampay_currency') !== $order->get_currency())
                || ($order->get_meta('_salampay_session_id') && isset($payment['session_id'])
                    && !self::integerEquals($payment['session_id'], (int) $order->get_meta('_salampay_session_id')))) {
                return self::error('mismatch', __('اطلاعات یا مبلغ پرداخت سلام‌پی با سفارش مطابقت ندارد؛ بررسی پشتیبانی لازم است.', 'sync-basalam'), 409);
            }
            $status = self::statusValue($payment['status'] ?? null);
            $name = self::statusName($payment['status'] ?? null);
            $failed = in_array($name, ['FAILED', 'CANCELLED', 'CANCELED', 'EXPIRED'], true);
            if ($status === '3' && $failed) {
                return self::error('status', __('وضعیت پرداخت در پاسخ سلام‌پی متناقض است؛ بررسی مجدد لازم است.', 'sync-basalam'), 503);
            }
            $state = (string) $order->get_meta('_salampay_session_state');
            if (in_array($state, ['creating', 'unknown', 'unbound'], true) && !$order->get_meta('_salampay_session_id')
                && ($status === '3' || $failed)) {
                $marker = (string) $order->get_meta('_salampay_attempt');
                $echo = $payment['metadata']['salampay_attempt'] ?? $payment['session']['metadata']['salampay_attempt'] ?? null;
                if ($marker === '' || !is_string($echo) || !hash_equals($marker, $echo)) {
                    if ($state !== 'unbound') {
                        $order->update_meta_data('_salampay_session_state', 'unbound');
                        $order->save_meta_data();
                        $order->add_order_note(__('پاسخ ایجاد نشست سلام‌پی دریافت نشد و تعلق نتیجهٔ استعلام به این سفارش قابل تأیید نیست؛ سوابق پذیرنده را بررسی کنید.', 'sync-basalam'));
                    }
                    wp_clear_scheduled_hook(self::HOOK, [$orderId]);
                    return self::error('unbound', __('تعلق پرداخت سلام‌پی به این سفارش قابل تأیید نیست؛ بررسی پشتیبانی لازم است.', 'sync-basalam'), 409);
                }
            }
            if ($status === '3') {
                if ($order->has_status(self::CLOSED_STATUSES)) {
                    $order->update_meta_data('_salampay_payment_id', (int) $payment['id']);
                    $order->update_meta_data('_salampay_session_state', 'paid_after_close');
                    $order->save_meta_data();
                    $order->add_order_note(sprintf(__('سلام‌پی پرداخت %1$s ریال با شناسهٔ %2$s و مرجع %3$s را برای سفارش بسته‌شده تأیید کرد. وضعیت سفارش حفظ شد؛ پرداخت را بررسی کنید.', 'sync-basalam'), $payment['amount'], $payment['id'], $reference));
                    wp_clear_scheduled_hook(self::HOOK, [$orderId]);
                    return self::closedPayment();
                }
                $order->update_meta_data('_salampay_payment_id', (int) $payment['id']);
                $order->save();
                $order->payment_complete((string) $payment['id']);
                if (!$order->get_date_paid()) {
                    return self::error('completion', __('ثبت نتیجه پرداخت در سفارش کامل نشد؛ بررسی مجدد لازم است.', 'sync-basalam'), 503);
                }
                $order->update_meta_data('_salampay_paid', 'yes');
                $order->update_meta_data('_salampay_session_state', 'paid');
                $order->save();
                $configured = Settings::all()['success_order_status'] ?? 'auto';
                $configured = str_replace('wc-', '', (string) $configured);
                if (in_array($configured, ['processing', 'completed'], true) && !$order->has_status($configured)) {
                    $order->update_status($configured, __('پرداخت سلام‌پی تأیید شد.', 'sync-basalam'));
                }
                $order->add_order_note(__('پرداخت سلام‌پی پس از استعلام مبلغ و شناسه تأیید شد.', 'sync-basalam'));
                wp_clear_scheduled_hook(self::HOOK, [$orderId]);
                return 'paid';
            }
            if ($failed) {
                $failedStatus = str_replace('wc-', '', (string) (Settings::all()['failed_order_status'] ?? 'failed'));
                $failedStatus = in_array($failedStatus, ['failed', 'cancelled'], true) ? $failedStatus : 'failed';
                if (!$order->has_status(self::CLOSED_STATUSES) && !$order->has_status($failedStatus)) {
                    $order->update_status($failedStatus, __('سلام‌پی ناموفق بودن پرداخت را اعلام کرد.', 'sync-basalam'));
                }
                self::closeAttempt($order, 'failed');
                return 'failed';
            }
            // Unknown or in-progress statuses are never treated as failed payments.
            return 'pending';
        } catch (\InvalidArgumentException $e) {
            return self::error('currency', __('واحد پول سفارش با پرداخت سلام‌پی سازگار نیست.', 'sync-basalam'), 409);
        }
    }

    public static function reconcile(int $orderId): void
    {
        if (!Module::ownsPayments()) {
            return;
        }
        $lease = OrderLock::acquire($orderId);
        if (!$lease) {
            self::schedule($orderId);
            return;
        }
        try {
            $result = self::verifyLocked($orderId);
            if (in_array($result, ['paid', 'failed', 'unpaid'], true) || (is_wp_error($result)
                && in_array($result->get_error_code(), ['salampay_order', 'salampay_reference_conflict', 'salampay_unbound', 'salampay_closed'], true))) {
                return;
            }
            $order = wc_get_order($orderId);
            if (!$order || $order->get_payment_method() !== 'salampay' || !$order->get_meta('_salampay_reference_id')) {
                return;
            }
            $attempts = (int) $order->get_meta('_salampay_inquiry_attempts') + 1;
            $order->update_meta_data('_salampay_inquiry_attempts', $attempts);
            $order->save_meta_data();
            if ($attempts < 96) {
                self::schedule($orderId, 900);
            } elseif ($attempts === 96) {
                $order->add_order_note(__('پیگیری خودکار پرداخت سلام‌پی به نتیجه قطعی نرسید؛ از عملیات سفارش دوباره بررسی کنید.', 'sync-basalam'));
            }
        } finally {
            OrderLock::release($orderId, $lease);
        }
    }

    public static function resume($order): void
    {
        if ($order->get_payment_method() === 'salampay'
            && !in_array($order->get_meta('_salampay_session_state'), ['conflict', 'declined', 'unbound', 'paid_after_close'], true)
            && $order->get_meta('_salampay_reference_id') && !$order->get_date_paid()
            && (int) $order->get_meta('_salampay_inquiry_attempts') < 96) {
            self::schedule($order->get_id());
        }
    }

    private static function canStart($order): bool
    {
        return $order && $order->get_payment_method() === 'salampay' && $order->needs_payment()
            && !$order->get_date_paid() && !$order->get_meta('_salampay_paid') && !$order->has_status(self::CLOSED_STATUSES);
    }

    private static function sessionExpiry($raw): ?int
    {
        if (!is_string($raw) || !preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:?\d{2})?$/D', $raw)) {
            return null;
        }
        try {
            $time = new \DateTimeImmutable($raw, new \DateTimeZone('Asia/Tehran'));
            $errors = \DateTimeImmutable::getLastErrors();
            return !empty($errors['warning_count']) || !empty($errors['error_count']) ? null : $time->getTimestamp();
        } catch (\Exception $e) {
            return null;
        }
    }

    /** Look up only the stored session key; a missing key is not evidence of expiry. */
    private static function sessionSnapshot($order): ?array
    {
        $key = (string) $order->get_meta('_salampay_session_key');
        if ($key === '') {
            return null;
        }
        $result = Settings::client()->session($key);
        if (ApiClient::hasProviderStatus($result, 410)) {
            return ['expiry' => time(), 'expired' => true, 'progress' => false];
        }
        if (!is_array($result)) {
            return null;
        }
        $session = $result['session'] ?? $result;
        $reference = (int) $order->get_meta('_salampay_reference_id');
        $expected = (int) $order->get_meta('_salampay_expected_amount');
        $sessionId = (int) $order->get_meta('_salampay_session_id');
        $expiry = self::sessionExpiry($session['expires_at'] ?? null);
        if (!is_string($session['key'] ?? null) || $session['key'] !== $key || !$expiry
            || !self::integerEquals($session['reference_id'] ?? null, $reference)
            || ($sessionId > 0 && !self::integerEquals($session['id'] ?? null, $sessionId))
            || ($expected > 0 && !self::integerEquals($session['amount'] ?? null, $expected))) {
            return null;
        }
        $status = $session['status'] ?? null;
        $name = is_string($status) ? strtoupper($status) : self::statusName($status);
        return [
            'expiry' => $expiry,
            'expired' => in_array($name, ['EXPIRED', 'TIMED_OUT', 'TIMEOUT'], true),
            'progress' => in_array($name, ['PAID', 'SUCCEEDED', 'SUCCESS', 'COMPLETED', 'SETTLED', 'PROCESSING', 'IN_PROGRESS'], true),
        ];
    }

    private static function canConfirmExpiry($order): bool
    {
        if (!in_array((string) $order->get_meta('_salampay_session_state'), ['', 'ready'], true)) {
            return false;
        }
        if ((int) $order->get_meta('_salampay_session_expiry_v') >= self::EXPIRY_VERSION
            && (int) $order->get_meta('_salampay_session_expires') > time()) {
            return false;
        }
        $snapshot = self::sessionSnapshot($order);
        return $snapshot && !$snapshot['progress']
            && ($snapshot['expired'] || $snapshot['expiry'] + self::EXPIRY_GRACE <= time());
    }

    private static function closeAttempt($order, string $result): void
    {
        $order->update_meta_data('_salampay_session_state', 'declined');
        $order->update_meta_data('_salampay_inquiry', ['result' => $result, 'checked_at' => time()]);
        $order->save_meta_data();
        wp_clear_scheduled_hook(self::HOOK, [$order->get_id()]);
    }

    private static function schedule(int $orderId, int $delay = 60): void
    {
        if (!wp_next_scheduled(self::HOOK, [$orderId])) {
            wp_schedule_single_event(time() + $delay, self::HOOK, [$orderId]);
        }
    }

    private static function mobile(string $mobile): string
    {
        $mobile = strtr($mobile, array_combine(preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY), str_split('01234567890123456789')));
        $mobile = preg_replace('/[^0-9+]/', '', $mobile);
        return preg_replace('/^(?:\+98|0098|98)/', '0', $mobile);
    }

    public static function statusValue($status): string
    {
        $value = is_array($status) ? ($status['value'] ?? $status['id'] ?? '') : $status;
        return is_int($value) || is_string($value) ? (string) $value : '';
    }

    public static function statusName($status): string
    {
        return is_array($status) && is_string($status['name'] ?? null) ? strtoupper($status['name']) : '';
    }

    public static function positiveInteger($value): bool
    {
        return (is_int($value) && $value > 0)
            || (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) && strlen($value) <= 16 && (int) $value > 0);
    }

    public static function integerEquals($value, int $expected): bool
    {
        return self::positiveInteger($value) && (string) $value === (string) $expected;
    }

    private static function redirect(string $key): array
    {
        return ['result' => 'success', 'redirect' => 'https://salampay.basalam.com/payment-interface/' . rawurlencode($key)];
    }

    private static function referenceConflict(): \WP_Error
    {
        return self::error('reference_conflict', __('شناسه مرجع پرداخت سلام‌پی با پرداخت دیگری تداخل دارد؛ برای بررسی با پشتیبانی تماس بگیرید.', 'sync-basalam'), 409);
    }

    private static function closedPayment(): \WP_Error
    {
        return self::error('closed', __('پرداخت برای سفارش بسته‌شده دریافت شده است؛ بررسی پشتیبانی لازم است.', 'sync-basalam'), 409);
    }

    private static function error(string $code, string $message, int $status = 400): \WP_Error
    {
        return new \WP_Error('salampay_' . $code, $message, ['status' => $status]);
    }
}
