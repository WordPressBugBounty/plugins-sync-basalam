<?php

defined('ABSPATH') || exit;
?>
<form action="<?php echo esc_url(\SyncBasalam\Admin\Pages\MigrationPage::url()); ?>" method="post" data-woosalam-migration-start
      data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-handoff-url="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="action" value="<?php echo esc_attr(\SyncBasalam\Admin\Pages\MigrationPage::ACTION_START); ?>">
    <?php wp_nonce_field(\SyncBasalam\Admin\Pages\MigrationPage::ACTION_START, '_ajax_nonce', false); ?>
    <?php if (syncBasalamSettings()->getSettings(\SyncBasalam\Admin\Settings\SettingsConfig::SYNC_STATUS_ORDER)) : ?>
        <p class="woosalam-migration-note">
            پس از انتقال، همسلام مثل ووسلام سفارش‌های باسلام را در ووکامرس ثبت می‌کند و ووکامرس موجودی همان سفارش‌ها را کم می‌کند.
        </p>
    <?php endif; ?>
    <button type="submit" class="woosalam-migration-button woosalam-migration-button--primary">
        شروع انتقال به همسلام
        <span class="dashicons dashicons-arrow-left-alt woosalam-migration-arrow" aria-hidden="true"></span>
    </button>
    <p class="woosalam-migration-message screen-reader-text" data-migration-progress role="status"></p>
    <ol class="woosalam-migration-steps" data-migration-steps aria-label="مراحل انتقال" tabindex="-1" hidden
        data-pending="در انتظار" data-active="در حال انجام" data-done="انجام شد" data-failed="انجام نشد">
        <?php foreach (\SyncBasalam\Admin\Pages\MigrationPage::STEPS as $step => $label) : ?>
            <li class="woosalam-migration-step" data-step="<?php echo esc_attr($step); ?>" data-state="pending" hidden>
                <span class="woosalam-migration-step-mark" aria-hidden="true"></span>
                <span class="woosalam-migration-step-body">
                    <span class="woosalam-migration-step-label"><?php echo esc_html($label); ?></span>
                    <span class="screen-reader-text" data-step-state></span>
                    <span class="woosalam-migration-step-error" data-step-error hidden></span>
                </span>
            </li>
        <?php endforeach; ?>
    </ol>
    <div class="woosalam-migration-feedback" data-migration-fallback hidden>
        <?php require __DIR__ . '/ZipFallback.php'; ?>
    </div>
    <noscript>
        <div class="woosalam-migration-feedback">
            <p>برای شروع انتقال، جاوااسکریپت را فعال کنید.</p>
            <?php require __DIR__ . '/ZipFallback.php'; ?>
        </div>
    </noscript>
</form>
