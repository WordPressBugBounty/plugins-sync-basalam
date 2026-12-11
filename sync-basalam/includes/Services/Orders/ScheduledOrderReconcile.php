<?php

namespace SyncBasalam\Services\Orders;

use SyncBasalam\Admin\Settings\SettingsConfig;
use SyncBasalam\JobManager;
use SyncBasalam\Jobs\LockManager;
use SyncBasalam\Jobs\Types\ReconcileOpenOrdersJob;

defined('ABSPATH') || exit;

/**
 * هر چند ساعت یک بار تطبیق وضعیت سفارش‌های باز باسلام را صف می‌کند تا تکمیل سفارش
 * بدون وابستگی به وب‌هوک یا دکمهٔ «بررسی سفارشات باسلام» در ووکامرس هم ثبت شود.
 * مثل بررسی روزانهٔ محصولات، فقط زمان اجرای بعدی اینجا نگه داشته می‌شود.
 */
class ScheduledOrderReconcile
{
    public const NEXT_RUN_OPTION = 'sync_basalam_order_reconcile_next_run';
    private const LOCK = 'sync_basalam_order_reconcile_schedule';
    private const DEFAULT_INTERVAL = 3 * HOUR_IN_SECONDS;

    private $jobManager;
    private $lockManager;

    public function __construct($jobManager = null, $lockManager = null)
    {
        $this->jobManager = $jobManager;
        $this->lockManager = $lockManager;
    }

    public static function interval(): int
    {
        return max(HOUR_IN_SECONDS, (int) apply_filters('sync_basalam_order_reconcile_interval', self::DEFAULT_INTERVAL));
    }

    public static function unschedule(): void
    {
        delete_option(self::NEXT_RUN_OPTION);
    }

    public function process(): bool
    {
        $nextRun = (int) get_option(self::NEXT_RUN_OPTION, 0);
        if ($nextRun > time()) return false;
        if (!syncBasalamSettings()->getSettings(SettingsConfig::SYNC_STATUS_ORDER)) return false;

        $lockManager = $this->lockManager ?: syncBasalamContainer()->get(LockManager::class);
        if (!$lockManager->acquire(self::LOCK, 0)) return false;

        try {
            // Another request may have advanced the schedule while we acquired the lock.
            wp_cache_delete(self::NEXT_RUN_OPTION, 'options');
            wp_cache_delete('notoptions', 'options');
            $now = time();
            if ((int) get_option(self::NEXT_RUN_OPTION, 0) > $now) return false;

            // Persist before createJob dispatches its synchronous job-created hook.
            if (!update_option(self::NEXT_RUN_OPTION, $now + self::interval(), false)) return false;

            $jobManager = $this->jobManager ?: syncBasalamContainer()->get(JobManager::class);
            $running = $jobManager->getCountJobs([
                'job_type' => ReconcileOpenOrdersJob::TYPE,
                'status' => ['pending', 'processing'],
            ]) > 0;
            if ($running) return false;

            return (bool) $jobManager->createJob(ReconcileOpenOrdersJob::TYPE, 'pending', json_encode(['checked' => []]));
        } finally {
            $lockManager->release(self::LOCK);
        }
    }
}
