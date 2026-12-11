<?php

namespace SyncBasalam\Jobs\Types;

use SyncBasalam\Admin\Settings\SettingsConfig;
use SyncBasalam\Jobs\AbstractJobType;
use SyncBasalam\Jobs\JobResult;
use SyncBasalam\Services\Orders\OpenOrderReconciler;

defined('ABSPATH') || exit;

/** یک صفحه از سفارش‌های باز باسلام را تطبیق می‌دهد و در صورت نیاز صفحهٔ بعد را صف می‌کند. */
class ReconcileOpenOrdersJob extends AbstractJobType
{
    public const TYPE = 'sync_basalam_reconcile_orders';
    public const BATCH_SIZE = 20;
    public const MAX_ORDERS_PER_RUN = 300;

    private $reconciler;

    public function __construct($jobManager, ?OpenOrderReconciler $reconciler = null)
    {
        parent::__construct($jobManager);
        $this->reconciler = $reconciler ?: new OpenOrderReconciler();
    }

    public function getType(): string
    {
        return self::TYPE;
    }

    public function getPriority(): int
    {
        return 1;
    }

    public function execute(array $payload): JobResult
    {
        if (!syncBasalamSettings()->getSettings(SettingsConfig::SYNC_STATUS_ORDER)) {
            return $this->success(['skipped' => true, 'reason' => 'order sync is off']);
        }

        $exclude = array_values(array_filter(array_map('intval', (array) ($payload['checked'] ?? []))));
        $result = $this->reconciler->reconcileBatch($exclude, self::BATCH_SIZE);
        $checked = array_merge($exclude, $result['checked']);

        $hasMore = count($result['checked']) >= self::BATCH_SIZE && count($checked) < self::MAX_ORDERS_PER_RUN;
        if ($hasMore) {
            $this->jobManager->createJob(self::TYPE, 'pending', json_encode(['checked' => $checked]));
        }

        return $this->success([
            'checked' => count($result['checked']),
            'updated' => $result['updated'],
            'failed' => $result['failed'],
            'has_more' => $hasMore,
        ]);
    }
}
