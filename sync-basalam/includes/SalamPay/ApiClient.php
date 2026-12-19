<?php

namespace SyncBasalam\SalamPay;

defined('ABSPATH') || exit;

final class ApiClient
{
    private string $secret;
    private bool $debug;

    public function __construct(string $secret, bool $debug = false)
    {
        $this->secret = $secret;
        $this->debug = $debug;
    }

    public function createSession(array $payload)
    {
        return $this->request('POST', '/public-api/v1/sessions', $payload);
    }

    public function payment(int $reference)
    {
        return $this->request('GET', '/public-api/v1/payments/references/' . $reference);
    }

    public function session(string $key)
    {
        return $this->request('GET', '/public-api/v1/sessions/' . rawurlencode($key));
    }

    public function refund(array $payload)
    {
        return $this->request('POST', '/public-api/v1/refunds', $payload);
    }

    public function refundStatus(int $reference, int $timeout = 30)
    {
        // Never follow a provider-supplied status_url with merchant credentials.
        return $this->request('GET', '/public-api/v1/refunds/' . $reference . '/status', null, $timeout);
    }

    public function refundsForPayment(int $reference, int $paymentId, string $cursor)
    {
        return $this->request('GET', '/public-api/v1/refunds?pay_reference_id=' . $reference . '&pay_id=' . $paymentId
            . '&per_page=50' . ($cursor === '' ? '' : '&cursor=' . rawurlencode($cursor)), null, 3);
    }

    public function canRefund(int $reference, int $amount)
    {
        return $this->request('GET', '/public-api/v1/refunds/can-refund?pay_reference_id=' . $reference . '&amount=' . $amount, null, 3);
    }

    public static function hasProviderStatus($response, int $status): bool
    {
        return is_wp_error($response) && !empty($response->get_error_data()['provider_json'])
            && ($response->get_error_data()['status_code'] ?? null) === $status;
    }

    public static function definitiveRejection(\WP_Error $error): bool
    {
        $data = $error->get_error_data();
        return !empty($data['provider_json']) && in_array($data['status_code'] ?? 0, [400, 401, 403, 404, 405, 422], true);
    }

    private function request(string $method, string $path, ?array $payload = null, int $timeout = 30)
    {
        if (trim($this->secret) === '') {
            return new \WP_Error('salampay_missing_secret', __('درگاه سلام‌پی تنظیم نشده است.', 'sync-basalam'));
        }
        $base = 'https://salam-pay-api.basalam.com';
        // Local simulations use real WP HTTP. Production cannot override the host.
        if (wp_get_environment_type() === 'local' && defined('SYNC_BASALAM_SALAMPAY_TEST_API_URL')) {
            $base = rtrim(SYNC_BASALAM_SALAMPAY_TEST_API_URL, '/');
        }
        $args = [
            'method' => $method, 'timeout' => $timeout, 'redirection' => 0,
            'headers' => ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'X-Client-Secret' => $this->secret],
        ];
        if ($payload !== null) {
            $args['body'] = wp_json_encode($payload);
        }
        $response = wp_remote_request($base . $path, $args);
        $status = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
        if ($this->debug && function_exists('wc_get_logger')) {
            // Do not log bodies, URLs with identifiers, headers, keys or customer data.
            $operation = explode('?', $path, 2)[0];
            $operation = preg_replace('~/sessions/[^/]+$~D', '/sessions/{key}', $operation);
            wc_get_logger()->debug('Salam Pay HTTP result', [
                'source' => 'woosalam-salampay', 'method' => $method,
                'operation' => preg_replace('~/(?=\d+(?:/|$))\d+~D', '/{id}', $operation), 'status_code' => $status,
            ]);
        }
        if (is_wp_error($response)) {
            return new \WP_Error('salampay_transport', __('ارتباط با سلام‌پی برقرار نشد؛ نتیجه نیاز به بررسی دارد.', 'sync-basalam'), ['status_code' => 0]);
        }
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ($status < 200 || $status >= 300) {
            // An intermediary's error page does not say anything about the financial operation.
            $errors = is_array($body['errors'] ?? null) ? $body['errors'] : [];
            $detail = $body['detail'] ?? null;
            $data = ['status_code' => $status, 'provider_json' => $errors !== []
                || (is_string($detail) && trim($detail) !== '') || (is_array($detail) && $detail !== [])];
            foreach ($errors as $error) {
                $code = $error['message'] ?? null;
                if (is_string($code) && preg_match('/^v[0-9]+(?:\.[a-z0-9_]+){1,4}$/D', $code)) {
                    $data['provider_error'] = $code;
                    break;
                }
            }
            return new \WP_Error('salampay_api', __('دریافت نتیجه از سلام‌پی ممکن نشد.', 'sync-basalam'), $data);
        }
        if (!is_array($body) || json_last_error() !== JSON_ERROR_NONE) {
            return new \WP_Error('salampay_invalid_response', __('پاسخ سلام‌پی معتبر نیست؛ نتیجه نیاز به بررسی دارد.', 'sync-basalam'), ['status_code' => $status]);
        }
        return $body;
    }
}
