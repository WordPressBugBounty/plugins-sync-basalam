<?php

use SyncBasalam\Admin\Pages\MigrationPage;

defined('ABSPATH') || exit;

$migrationVideoPreload = 'none';
?>
<dialog class="woosalam-migration woosalam-migration-dialog" id="woosalam-migration-dialog"
        <?php if ($autoShow) : ?>
            data-auto-show-action="<?php echo esc_attr(MigrationPage::ACTION_SHOW); ?>"
            data-auto-show-nonce="<?php echo esc_attr(wp_create_nonce(MigrationPage::ACTION_SHOW)); ?>"
        <?php endif; ?>
        dir="rtl" lang="fa" aria-labelledby="woosalam-migration-dialog-title">
    <header class="woosalam-migration-dialog-heading">
        <h2 id="woosalam-migration-dialog-title">انتقال به همسلام</h2>
        <form method="dialog">
            <button type="submit" class="woosalam-migration-icon-action" aria-label="بستن" autofocus>
                <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
            </button>
        </form>
    </header>
    <div class="woosalam-migration-content">
        <?php require __DIR__ . '/migration/Benefits.php'; ?>
    </div>
    <footer class="woosalam-migration-actions">
        <?php if ($canStartHamsalam) : ?>
            <?php require __DIR__ . '/migration/StartForm.php'; ?>
        <?php else : ?>
            <a class="woosalam-migration-button woosalam-migration-button--primary" href="<?php echo esc_url(MigrationPage::url()); ?>">
                رفتن به صفحهٔ انتقال
                <span class="dashicons dashicons-arrow-left-alt woosalam-migration-arrow" aria-hidden="true"></span>
            </a>
        <?php endif; ?>
        <form action="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" method="post" data-woosalam-migration-dismiss>
            <input type="hidden" name="action" value="<?php echo esc_attr(MigrationPage::ACTION_DISMISS); ?>">
            <?php wp_nonce_field(MigrationPage::ACTION_DISMISS, '_ajax_nonce', false); ?>
            <button type="submit" class="woosalam-migration-button">دیگر نشان نده</button>
            <p class="woosalam-migration-feedback woosalam-migration-dismiss-error" data-dismiss-error role="alert" hidden></p>
        </form>
    </footer>
</dialog>
