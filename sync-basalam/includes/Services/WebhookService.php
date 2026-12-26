<?php

namespace SyncBasalam\Services;

use SyncBasalam\Migration\Attempt;
use SyncBasalam\Migration\WriterBlocked;

use SyncBasalam\Admin\Settings\SettingsConfig;
use SyncBasalam\Admin\Settings;
use SyncBasalam\Config\Endpoints;
use SyncBasalam\Logger\Logger;

defined('ABSPATH') || exit;
class WebhookService
{
    private $apiService;
    public const TARGET_EVENT_IDS = [3, 5, 7];

    /** Activation must reconcile an already connected store's subscription. */
    public static function onActivation(): void
    {
        // A new installation receives its webhook after OAuth saves the token.
        if (!Settings::getSettings(SettingsConfig::TOKEN)) return;

        try {
            if ((new self())->setupWebhook()) {
                Logger::info('وبهوک سفارش‌های باسلام پس از فعال‌سازی افزونه با موفقیت تنظیم شد.');
            } else {
                Logger::error('تنظیم وبهوک سفارش‌های باسلام پس از فعال‌سازی افزونه ناموفق بود.');
            }
        } catch (\Throwable $e) {
            // A remote service failure must not prevent plugin activation.
            Logger::error('خطا در تنظیم وبهوک پس از فعال‌سازی افزونه: ' . $e->getMessage());
        }
    }

    public function __construct()
    {
        $this->apiService = syncBasalamContainer()->get(ApiServiceManager::class);
    }

    private function webhookToken(): string
    {
        $token = Settings::getSettings(SettingsConfig::WEBHOOK_HEADER_TOKEN);
        if (!$token) {
            $token = Settings::generateToken();
            Settings::updateSettings([SettingsConfig::WEBHOOK_HEADER_TOKEN => $token]);
        }
        return (string) $token;
    }

    public function setupWebhook()
    {
        try {
            return Attempt::withWriter(fn () => $this->reconcileWebhook());
        } catch (WriterBlocked $blocked) {
            return false;
        }
    }

    private function reconcileWebhook()
    {
        $basalamToken = Settings::getSettings(SettingsConfig::TOKEN);
        $webhookToken = $this->webhookToken();
        if (!$basalamToken || !$this->canCreateWebhook()) return false;
        $headers = ['Authorization' => 'Bearer ' . $basalamToken];

        try {
            $existingWebhooks = $this->fetchWebhooks($headers);
            if (!$existingWebhooks) return false;

            $existingWebhooks = json_decode($existingWebhooks, true);
            if (!is_array($existingWebhooks) || !isset($existingWebhooks['data']) || !is_array($existingWebhooks['data'])) {
                Logger::error('پاسخ نامعتبر از API وبهوک دریافت شد.');
                return false;
            }

            $webhookUrl = get_site_url() . "/wp-json/sync-basalam/v1/order-manager";

            $correctWebhook = null;
            $webhooksMarkedForDeletion = [];

            foreach ($existingWebhooks['data'] as $webhook) {
                // Another store can use the same app/account. Never overwrite or
                // remove its subscriptions while activating this installation.
                if (($webhook['url'] ?? '') !== $webhookUrl) continue;

                if (isset($webhook['events']) && is_array($webhook['events'])) {
                    $webhookEventIds = [];
                    foreach ($webhook['events'] as $event) {
                        if (isset($event['id'])) {
                            $webhookEventIds[] = $event['id'];
                        }
                    }

                    $hasTargetEvents = !empty(array_intersect($webhookEventIds, self::TARGET_EVENT_IDS));

                    if ($hasTargetEvents) {
                        $hasAllEvents = count(array_intersect($webhookEventIds, self::TARGET_EVENT_IDS)) == count(self::TARGET_EVENT_IDS);

                        if ($hasAllEvents) $correctWebhook = $webhook['id'];
                        else $webhooksMarkedForDeletion[] = $webhook['id'];
                    }
                }
            }

            foreach (array_unique($webhooksMarkedForDeletion) as $webhookId) {
                $this->removeCurrentWebhook($webhookId, $headers);
            }

            $data = [
                'event_ids'       => self::TARGET_EVENT_IDS,
                'request_headers' => json_encode(['token' => $webhookToken]),
                'request_method'  => 'POST',
                'url'             => $webhookUrl,
                'is_active'       => true,
            ];
            if ($correctWebhook) return $this->updateCurrentWebhook($correctWebhook, $data, $headers);

            return $this->createNewWebhook($data + ['register_me' => true], $headers);
        } catch (\Exception $e) {
            Logger::error('خطا در تنظیم وبهوک: ' . $e->getMessage());
            return false;
        }
    }

    private function fetchWebhooks(array $headers)
    {
        try {
            $response = $this->apiService->get(Endpoints::WEBHOOKS, $headers);
        } catch (\Exception $e) {
            Logger::error('خطا در دریافت لیست وبهوک‌ها: ' . $e->getMessage());
            return null;
        }

        if ($response && $response['status_code'] == 200) return $response['body'];

        return null;
    }

    private function createNewWebhook(array $data, array $headers)
    {
        try {
            $response = $this->apiService->post(Endpoints::WEBHOOKS, $data, $headers);
        } catch (\Exception $e) {
            Logger::error('خطا در ساخت وبهوک جدید: ' . $e->getMessage());
            return false;
        }

        if ($response && $response['status_code'] == 200) return true;
        else return false;
    }

    private function updateCurrentWebhook($webhookId, array $data, array $headers)
    {
        $updateWebhookUrl = Endpoints::WEBHOOKS . '/' . $webhookId;

        try {
            $response = $this->apiService->patch($updateWebhookUrl, $data, $headers);
        } catch (\Exception $e) {
            Logger::error('خطا در بروزرسانی وبهوک: ' . $e->getMessage());
            return false;
        }

        if ($response && $response['status_code'] == 200) return true;
        else return false;
    }

    private function removeCurrentWebhook($webhookId, array $headers)
    {
        $deleteWebhookUrl = Endpoints::WEBHOOKS . '/' . $webhookId;

        try {
            $response = $this->apiService->delete($deleteWebhookUrl, $headers);
        } catch (\Exception $e) {
            Logger::error('خطا در حذف وبهوک: ' . $e->getMessage());
            return false;
        }

        if ($response && ($response['status_code'] == 200 || $response['status_code'] == 204)) return true;
        else return false;
    }

    private function canCreateWebhook(): bool
    {
        $siteUrl = get_site_url();

        if (strpos($siteUrl, 'localhost') !== false) {
            Logger::error("وبهوک برای محیط لوکال تنظیم نمی‌شود.");
            return false;
        }

        return true;
    }
}
