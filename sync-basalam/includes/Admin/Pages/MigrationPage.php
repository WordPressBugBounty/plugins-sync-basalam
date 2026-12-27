<?php

namespace SyncBasalam\Admin\Pages;

use Hamsalam\WooCommerce\Admin\Connections_Screen;
use Hamsalam\WooCommerce\Connection\WooSalam_Migration;
use SyncBasalam\Jobs\LockManager;
use SyncBasalam\Migration\Attempt;
use SyncBasalam\Migration\HamsalamInstaller;
use SyncBasalam\Migration\Readiness;
use SyncBasalam\Migration\WriterBlocked;
use SyncBasalam\Migration\WriterLeases;

defined('ABSPATH') || exit;

final class MigrationPage
{
    public const SLUG = 'woosalam-migration';
    public const ACTION_START = 'woosalam_migration_start';
    public const ACTION_SHOW = 'woosalam_migration_show';
    public const ACTION_DISMISS = 'woosalam_migration_dismiss';
    public const TARGET_PLUGIN = HamsalamInstaller::PLUGIN;
    private const DISMISSED_OPTION = 'sync_basalam_dismiss_migration';
    private const LAST_SHOWN_OPTION = 'sync_basalam_migration_last_shown';
    private const PROMOTION_INTERVAL = 3 * DAY_IN_SECONDS;
    private const DOWNLOAD_URL = 'https://connect.hamsalam.ir/downloads/hamsalam-for-woocommerce.zip';
    /**
     * The checklist the start form shows, in the order the steps run. Each answer of
     * ajaxStart names the plan (`steps`) and the step that runs next (`step`).
     */
    public const STEPS = [
        'prepare' => 'بررسی فروشگاه و آماده‌سازی انتقال',
        'install' => 'دریافت و نصب افزونهٔ همسلام',
        'update' => 'به‌روزرسانی افزونهٔ همسلام',
        'activate' => 'فعال‌سازی افزونهٔ همسلام',
        'connect' => 'آماده‌سازی اتصال همسلام',
        'approve' => 'انتقال به صفحهٔ تأیید باسلام',
    ];
    /** The admin notice hooks WordPress prints before a page's own content. */
    private const NOTICE_HOOKS = ['admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices'];
    private const MISSING_LEASES = 'جدول کنترل همگام‌سازی ووسلام در دسترس نیست. از مدیر پایگاه داده بخواهید مجوز ساخت جدول را بررسی کند، سپس این صفحه را دوباره باز کنید.';

    /**
     * The migration page shows only its own messages. Runs on in_admin_header with
     * the last priority, after every plugin could register a notice and right
     * before WordPress prints them: the notices of WordPress (update nags
     * included), WooCommerce, other plugins and WooSalam itself are removed for
     * this request only.
     */
    public static function suppressAdminNotices(): void
    {
        if (!self::isCurrentPage()) {
            return;
        }
        foreach (self::NOTICE_HOOKS as $hook) {
            remove_all_actions($hook);
        }
    }

    /** Lets the page's stylesheet also hide notices printed outside the notice hooks. */
    public static function bodyClass($classes)
    {
        return self::isCurrentPage() ? trim($classes . ' woosalam-migration-screen') : $classes;
    }

    private static function isCurrentPage(): bool
    {
        return ($_GET['page'] ?? '') === self::SLUG;
    }

    public static function url(): string
    {
        return admin_url('admin.php?page=' . self::SLUG);
    }

    public static function showsPromotion(): bool
    {
        return is_blog_admin()
            && !in_array($_GET['page'] ?? '', [self::SLUG, 'hamsalam-for-woocommerce'], true)
            && current_user_can('manage_options') && self::promotionIsEligible();
    }

    private static function promotionIsEligible(): bool
    {
        if (get_user_option(self::DISMISSED_OPTION) || Readiness::runtimeBlockers()) {
            return false;
        }
        try {
            return Attempt::vendorId() !== null
                && Attempt::current() === null && Readiness::dependencyBlockers() === [];
        } catch (\RuntimeException $exception) {
            return false;
        }
    }

    private static function promotionIsDue(int $userId, int $now): bool
    {
        return (int) get_user_option(self::LAST_SHOWN_OPTION, $userId) <= $now - self::PROMOTION_INTERVAL;
    }

    public static function renderPromotionLauncher(): void
    {
        if (!self::showsPromotion()) {
            return;
        }
        ?>
        <aside class="woosalam-migration-entry" dir="rtl" lang="fa">
            <a id="woosalam-migration-launcher" class="woosalam-migration-button" href="<?php echo esc_url(self::url()); ?>">
                <img src="<?php echo esc_url(syncBasalamPlugin()->assetsUrl('images/hamsalam-black.png')); ?>" alt="" width="14" height="15">
                انتقال به همسلام
            </a>
        </aside>
        <?php
    }

    public static function renderPromotion(): void
    {
        if (!self::showsPromotion()) {
            return;
        }
        $canStartHamsalam = self::canPrepare();
        $autoShow = self::promotionIsDue(get_current_user_id(), time());
        require dirname(__DIR__, 3) . '/templates/admin/MigrationPrompt.php';
    }

    private static function authorizePromotionAction(string $action): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_send_json_error([], 405);
        }
        check_ajax_referer($action);
        if (!current_user_can('manage_options')) {
            wp_send_json_error([], 403);
        }
    }

    public static function ajaxShowPromotion(): void
    {
        self::authorizePromotionAction(self::ACTION_SHOW);
        $userId = get_current_user_id();
        $locks = new LockManager();
        $lock = LockManager::name('migration-promotion:' . $userId);
        if (!$locks->acquireNamedLock($lock)) {
            wp_send_json_success(['show' => false]);
        }

        try {
            // Another tab may have claimed the prompt after this request loaded the user's metadata.
            wp_cache_delete($userId, 'user_meta');
            $now = time();
            $show = self::promotionIsDue($userId, $now) && self::promotionIsEligible()
                && (bool) update_user_option($userId, self::LAST_SHOWN_OPTION, $now);
        } finally {
            $locks->releaseNamedLock($lock);
        }
        wp_send_json_success(['show' => $show]);
    }

    public static function ajaxDismissPromotion(): void
    {
        self::authorizePromotionAction(self::ACTION_DISMISS);

        $userId = get_current_user_id();
        if (!update_user_option($userId, self::DISMISSED_OPTION, '1')
            && !get_user_option(self::DISMISSED_OPTION, $userId)) {
            wp_send_json_error([], 500);
        }
        wp_send_json_success([]);
    }

    private static function hamsalamStartHook(): ?string
    {
        if (!class_exists(Connections_Screen::class)) {
            return null;
        }
        $hook = 'admin_post_' . Connections_Screen::ACTION_START;
        return has_action($hook, [Connections_Screen::class, 'post_start']) !== false ? $hook : null;
    }

    public static function registerHamsalamStartFallback(): void
    {
        if (($hook = self::hamsalamStartHook()) !== null) {
            add_action($hook, [self::class, 'redirectBlockedHamsalamStart'], 5);
        }
    }

    public static function redirectBlockedHamsalamStart(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || ($_POST['action'] ?? '') !== Connections_Screen::ACTION_START
            || ($_POST['intent'] ?? '') !== WooSalam_Migration::INTENT
            || ($_POST['cid'] ?? '') !== '' || !self::canPrepare()) {
            return;
        }
        $nonce = $_POST['_wpnonce'] ?? null;
        if (is_string($nonce) && wp_verify_nonce(wp_unslash($nonce), Connections_Screen::ACTION_START)
            && self::requiresHamsalamUpgrade() && wp_safe_redirect(self::url(), 303)) {
            exit;
        }
    }

    public static function renderHamsalamStartCompatibility(): void
    {
        if (($_GET['page'] ?? '') !== 'hamsalam-for-woocommerce' || !is_blog_admin()
            || !self::canPrepare() || self::hamsalamStartHook() === null || !self::requiresHamsalamUpgrade()) {
            return;
        }
        $script = 'js/hamsalam-migration-start.js';
        wp_enqueue_script(
            'woosalam-hamsalam-migration-start',
            syncBasalamPlugin()->assetsUrl($script),
            [],
            (string) filemtime(dirname(__DIR__, 3) . '/assets/' . $script),
            true
        );
        ?>
        <template id="woosalam-hamsalam-migration-start">
            <?php self::renderHamsalamUpgradeNotice(); ?>
        </template>
        <noscript>
            <style>
                .hamsalam-wc-inline-form input[type=hidden][name=action][value=hamsalam_wc_start]
                    ~ input[type=hidden][name=intent][value=migrate_woosalam] ~ button[type=submit] {
                    display: none;
                }
            </style>
            <?php self::renderHamsalamUpgradeNotice(); ?>
        </noscript>
        <?php
    }

    private static function renderHamsalamUpgradeNotice(): void
    {
        ?>
        <p role="status">
            برای ادامهٔ انتقال، افزونهٔ همسلام را به‌روزرسانی کنید.
            <a href="<?php echo esc_url(self::url()); ?>">رفتن به صفحهٔ انتقال ووسلام</a>
        </p>
        <?php
    }

    private static function requiresHamsalamUpgrade(): bool
    {
        if (HamsalamInstaller::hasCompatibleLoadedVersion()) {
            return false;
        }
        try {
            $attempt = Attempt::current();
            $vendor = Attempt::vendorId();
        } catch (\RuntimeException $exception) {
            return false;
        }
        if ($vendor === null) {
            return false;
        }
        if (!Attempt::needsFreshAttempt($attempt) && ($attempt['phase'] !== 'started'
            || $attempt['user_id'] !== get_current_user_id() || $attempt['vendor_id'] !== $vendor
            || (isset($attempt['site']) && $attempt['site'] !== rtrim((string) get_option('home'), '/')))) {
            return false;
        }
        return true;
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('دسترسی مجاز نیست.', '', ['response' => 403]);
        }

        $blockers = array_merge(Readiness::runtimeBlockers(), Readiness::dependencyBlockers());
        $canStartHamsalam = false;
        $showFallback = false;
        $preparationStatus = '';
        try {
            $vendor = Attempt::vendorId();
            $attempt = Attempt::current();
            if ($vendor === null) {
                $blockers[] = 'شناسهٔ غرفه در تنظیمات ووسلام ثبت نشده یا معتبر نیست.';
            }
            if (!WriterLeases::ensureTable()) {
                $blockers[] = self::MISSING_LEASES;
            }

            $canStartHamsalam = $blockers === [] && self::canPrepare();
            $showFallback = $blockers === [] && !$canStartHamsalam;
            if (in_array($attempt['phase'] ?? null, ['holding', 'held', 'completed'], true)) {
                $preparationStatus = 'همگام‌سازی ووسلام برای انتقال متوقف است.';
                $canStartHamsalam = false;
            } elseif (($attempt['phase'] ?? null) === 'resumed') {
                $preparationStatus = 'همگام‌سازی ووسلام از سر گرفته شده است.';
            } elseif (($attempt['phase'] ?? null) === 'bound' || ($attempt['expiry'] ?? 0) > time()) {
                $owned = $attempt['user_id'] === get_current_user_id()
                    && $attempt['vendor_id'] === $vendor;
                $preparationStatus = $owned
                    ? ($attempt['phase'] === 'bound' ? 'انتقال در همسلام در حال انجام است.' : 'آماده‌سازی در همین سایت ثبت شد.')
                    : 'آماده‌سازی دیگری برای این فروشگاه ثبت شده است.';
                $canStartHamsalam = $canStartHamsalam && $owned && $attempt['phase'] === 'started';
            }
        } catch (\RuntimeException $exception) {
            $canStartHamsalam = false;
            $preparationStatus = 'وضعیت آماده‌سازی قابل خواندن نیست.';
        }

        require dirname(__DIR__, 3) . '/templates/admin/Migration.php';
    }

    private static function canPrepare(): bool
    {
        return !is_multisite() && current_user_can('manage_options') && current_user_can('manage_woocommerce')
            && current_user_can('activate_plugin', Attempt::sourcePlugin());
    }

    private static function hasHamsalamEntryPoint(): bool
    {
        return HamsalamInstaller::hasCompatibleLoadedVersion()
            && class_exists(WooSalam_Migration::class) && WooSalam_Migration::available()
            && class_exists(Connections_Screen::class)
            && has_action('admin_post_' . Connections_Screen::ACTION_START) !== false;
    }

    public static function ajaxStart(): void
    {
        check_ajax_referer(self::ACTION_START);
        try {
            if (!self::canPrepare()) {
                wp_send_json_error([
                    'message' => 'برای شروع انتقال، دسترسی مدیریت فروشگاه و افزونه‌ها لازم است.',
                    'fallback' => current_user_can('manage_options'),
                ], 403);
            }
            $expectedAttempt = $_POST['attempt_id'] ?? null;
            if ($expectedAttempt !== null && (!is_string($expectedAttempt) || !preg_match('/\A[a-f0-9]{32}\z/', $expectedAttempt))) {
                wp_send_json_error(['message' => 'درخواست انتقال معتبر نیست.'], 400);
            }
            $result = self::advance($expectedAttempt);
        } catch (WriterBlocked $blocked) {
            wp_send_json_error($blocked->response(), 503);
        } catch (\RuntimeException $exception) {
            $result = ['message' => 'آماده‌سازی انتقال ممکن نیست. وضعیت فروشگاه را بررسی و دوباره تلاش کنید.'];
        }
        if (!isset($result['attempt_id'])) {
            wp_send_json_error($result, 409);
        }
        wp_send_json_success($result);
    }

    private static function advance(?string $expectedAttempt): array
    {
        if (Readiness::runtimeBlockers() || Readiness::dependencyBlockers()) {
            return ['message' => 'فروشگاه آمادهٔ انتقال نیست. پیش‌نیازها را در صفحهٔ انتقال بررسی کنید.'];
        }
        if (!WriterLeases::ensureTable()) {
            return ['message' => self::MISSING_LEASES];
        }
        $status = HamsalamInstaller::status();
        if (($status !== 'active' && !HamsalamInstaller::canActivate())
            || (in_array($status, ['absent', 'outdated'], true) && !current_user_can('install_plugins'))
            || ($status === 'outdated' && !current_user_can('update_plugins'))) {
            return self::fallback('برای نصب، به‌روزرسانی و فعال‌سازی همسلام، دسترسی مدیریت افزونه‌ها لازم است.');
        }
        if ($status === 'active' && !self::hasHamsalamEntryPoint()) {
            return self::fallback('برای شروع انتقال، نسخهٔ سازگار افزونهٔ همسلام لازم است.');
        }

        $attempt = Attempt::reserve(get_current_user_id(), $expectedAttempt);
        if ($attempt['phase'] !== 'started') {
            return ['message' => 'انتقال در همسلام در حال انجام است.'];
        }
        $result = ['attempt_id' => $attempt['attempt_id'], 'steps' => self::steps($status)];
        if ($status === 'active') {
            return $result + [
                'message' => 'در حال انتقال به صفحهٔ تأیید باسلام…',
                'step' => 'approve',
                'handoff' => [
                    'action' => Connections_Screen::ACTION_START,
                    'intent' => WooSalam_Migration::INTENT,
                    '_wpnonce' => wp_create_nonce(Connections_Screen::ACTION_START),
                ],
            ];
        }
        if ($expectedAttempt === null) {
            $messages = [
                'absent' => 'در حال دریافت و نصب افزونهٔ همسلام…',
                'outdated' => 'در حال به‌روزرسانی افزونهٔ همسلام…',
            ];
            $next = ['absent' => 'install', 'outdated' => 'update'];
            return $result + [
                'message' => $messages[$status] ?? 'در حال فعال‌سازی افزونهٔ همسلام…',
                'step' => $next[$status] ?? 'activate',
            ];
        }
        return self::prepareHamsalam($attempt, $result);
    }

    /** The steps a start runs for the current Hamsalam installation. */
    private static function steps(string $status): array
    {
        $steps = ['prepare'];
        if ($status === 'absent' || $status === 'outdated') {
            $steps[] = $status === 'absent' ? 'install' : 'update';
        }
        // A replaced release keeps its activation state; an inactive one is activated next.
        if ($status === 'absent' || $status === 'inactive'
            || ($status === 'outdated' && !is_plugin_active(HamsalamInstaller::PLUGIN))) {
            $steps[] = 'activate';
        }
        // An already active Hamsalam hands off on the first request.
        if ($status !== 'active') {
            $steps[] = 'connect';
        }
        $steps[] = 'approve';
        return $steps;
    }

    private static function prepareHamsalam(array $attempt, array $result): array
    {
        // Serialize plugin changes after the setup reservation releases the transition lock.
        $locks = new LockManager();
        $lock = LockManager::name('migration-start');
        if (!$locks->acquireNamedLock($lock)) {
            return ['message' => 'آماده‌سازی در حال انجام است. کمی بعد دوباره تلاش کنید.'];
        }
        try {
            if (Attempt::current() !== $attempt || $attempt['expiry'] <= time()) {
                return ['message' => 'وضعیت انتقال تغییر کرده است. دوباره تلاش کنید.'];
            }
            wp_cache_delete('plugins', 'plugins');
            wp_cache_delete('alloptions', 'options');
            wp_cache_delete('active_plugins', 'options');
            $status = HamsalamInstaller::status();
            if ($status === 'absent') {
                return (new HamsalamInstaller())->install()
                    ? $result + ['message' => 'در حال فعال‌سازی افزونهٔ همسلام…', 'step' => 'activate']
                    : self::fallback('نصب خودکار همسلام ممکن نشد. از راهنمای نصب دستی استفاده کنید.');
            }
            if ($status === 'outdated') {
                // Replace the files in place. The next request loads the updated release.
                if (!(new HamsalamInstaller())->install(true)) {
                    return self::fallback('به‌روزرسانی خودکار همسلام ممکن نشد. نسخهٔ تازه را از راهنمای نصب دستی بارگذاری کنید.');
                }
                return is_plugin_active(HamsalamInstaller::PLUGIN)
                    ? $result + ['message' => 'در حال آماده‌سازی اتصال همسلام…', 'step' => 'connect']
                    : $result + ['message' => 'در حال فعال‌سازی افزونهٔ همسلام…', 'step' => 'activate'];
            }
            if ($status === 'inactive' && !HamsalamInstaller::activate()) {
                return self::fallback('فعال‌سازی خودکار همسلام ممکن نشد. از راهنمای نصب دستی استفاده کنید.');
            }
            return $result + ['message' => 'در حال آماده‌سازی اتصال همسلام…', 'step' => 'connect'];
        } finally {
            $locks->releaseNamedLock($lock);
        }
    }

    private static function fallback(string $message): array
    {
        return ['message' => $message, 'fallback' => true];
    }

    public static function fallbackLinks(): array
    {
        return [
            'upload' => current_user_can('upload_plugins') ? admin_url('plugin-install.php?tab=upload') : '',
            'plugins' => HamsalamInstaller::canActivate() ? admin_url('plugins.php') : '',
            'download' => self::DOWNLOAD_URL,
        ];
    }
}
