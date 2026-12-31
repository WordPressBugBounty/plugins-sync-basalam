<?php

namespace SyncBasalam;

use SyncBasalam\Migration\Attempt;
use SyncBasalam\Migration\WriterBlocked;
use SyncBasalam\Migrations\MigrationManager;
use SyncBasalam\Migrations\Versions\Migration_1_10_61;
use SyncBasalam\Registrar\AdminRegistrar;
use SyncBasalam\Registrar\ListenerRegistrar;
use SyncBasalam\Registrar\OrderRegistrar;
use SyncBasalam\Registrar\ProductRegistrar;
use SyncBasalam\Registrar\QueueRegistrar;
use SyncBasalam\Services\Api\CircuitBreaker;
use SyncBasalam\Services\FetchVersionDetail;
use SyncBasalam\Services\WebhookService;

defined('ABSPATH') || exit;

class Plugin
{
    public const VERSION = '1.10.65';

    public function __construct()
    {
        $this->onboarding();
        $this->handleVersionUpdate();
        $this->registrars();
        $this->notices();
    }

    private function onboarding()
    {
        if (get_transient('sync_basalam_just_activated')) {
            delete_transient('sync_basalam_just_activated');
            if (!syncBasalamSettings()->hasToken()) {
                wp_safe_redirect(admin_url('admin.php?page=basalam-onboarding'));
                exit();
            }
        }
    }

    private function handleVersionUpdate()
    {
        $currentVersion = \get_option('sync_basalam_version') ?: '0.0.0';
        if (version_compare($currentVersion, self::VERSION, '<')) {

            $fetchVersionDetail = new FetchVersionDetail(self::VERSION);
            $fetchVersionDetail->checkForceUpdate();

            // A store reactivated before this fix is fenced as completed; heal it and restore the webhook.
            try {
                if (Attempt::reopenAfterReactivation()) {
                    WebhookService::onActivation();
                }
            } catch (\Exception $e) {
                // Fence busy or state unreadable: writers stay fenced; the next activation retries.
            }

            try {
                Attempt::withWriter(static function () {
                    $installed = (string) get_option('sync_basalam_version', '0.0.0');
                    (new MigrationManager())->runMigrations($installed, self::VERSION);
                });
            } catch (WriterBlocked $blocked) {
                // Retry installing the lease table when the fence defers the remaining upgrades.
                if (version_compare($currentVersion, Migration_1_10_61::VERSION, '<')) {
                    (new Migration_1_10_61())->up();
                }
            }
        }
    }

    private function notices()
    {
        if (!get_option('sync_basalam_review_never_remind')) {
            add_action('admin_notices', function () {
                if (!AdminRegistrar::isWoosalamRelatedAdminScreen()) return;

                $template = syncBasalamPlugin()->templatePath("notifications/LikeAlert.php");
                require_once $template;
            });
        }

        if (!syncBasalamSettings()->hasToken()) {
            $accessNotice = static function () {
                if (AdminRegistrar::isPluginAdminPage()) return;
                if (doing_action('admin_notices') && \SyncBasalam\SalamPay\AdminPromotion::isPaymentScreen()) return;

                $template = syncBasalamPlugin()->templatePath("notifications/AccessAlert.php");
                require_once($template);
            };
            add_action('admin_notices', $accessNotice);
            // React payment settings suppress the regular admin notices.
            add_action('woocommerce_settings_checkout', $accessNotice, 6);
        }
        add_action('admin_notices', function () {
            if (!AdminRegistrar::isWoosalamRelatedAdminScreen()) return;

            $template = syncBasalamPlugin()->templatePath("notifications/HttpBlock.php");
            require_once($template);
        });
        add_action('admin_notices', function () {
            if (!AdminRegistrar::isWoosalamRelatedAdminScreen()) return;

            $circuitBreaker = new CircuitBreaker();

            if ($circuitBreaker->getState() === CircuitBreaker::STATE_CLOSED) return;

            $template = syncBasalamPlugin()->templatePath("notifications/CircuitBreakerAlert.php");
            require $template;
        });
    }

    private function registrars()
    {
        (new \SyncBasalam\Services\MonitoringClient())->registerHooks();
        (new \SyncBasalam\Services\MonitoringDashboard())->registerHooks();
        $registrars = [
            AdminRegistrar::class,
            ProductRegistrar::class,
            OrderRegistrar::class,
            ListenerRegistrar::class,
            QueueRegistrar::class,
        ];

        foreach ($registrars as $registrarClass) {
            $registrar = syncBasalamContainer()->get($registrarClass);
            $registrar->register();
        }
    }

    public function pluginPath()
    {
        return untrailingslashit(str_replace("includes", "", \plugin_dir_path(__FILE__)));
    }

    public function templatePath($path = null)
    {

        $path = $path ? "/" . $path : null;

        return $this->pluginPath() . "/templates" . $path;
    }

    public function assetsUrl($path = null)
    {
        return plugin_dir_url(dirname(__FILE__, 1)) . "assets/" . $path;
    }

    public function getVersion()
    {
        return self::VERSION;
    }
}
