<?php

use SyncBasalam\Admin\Pages\MigrationPage;

defined('ABSPATH') || exit;
?>
<dialog class="woosalam-migration woosalam-migration-dialog" id="woosalam-migration-dialog"
        data-promotion-user="<?php echo esc_attr((string) get_current_user_id()); ?>"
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
                انتقال به همسلام
                <span class="dashicons dashicons-arrow-left-alt woosalam-migration-arrow" aria-hidden="true"></span>
            </a>
        <?php endif; ?>
    </footer>
</dialog>
