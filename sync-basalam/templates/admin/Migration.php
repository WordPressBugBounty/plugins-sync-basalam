<?php

defined('ABSPATH') || exit;
?>
<div class="wrap woosalam-migration" dir="rtl" lang="fa">
    <header class="woosalam-migration-heading">
        <a class="woosalam-migration-icon-action" href="<?php echo esc_url(admin_url('admin.php?page=sync_basalam')); ?>" aria-label="بازگشت به ووسلام">
            <span class="dashicons dashicons-arrow-right-alt" aria-hidden="true"></span>
        </a>
        <h1 id="woosalam-migration-title">انتقال به همسلام</h1>
    </header>

    <section class="woosalam-migration-card" aria-labelledby="woosalam-migration-title">
        <div class="woosalam-migration-content">
            <?php require __DIR__ . '/migration/Benefits.php'; ?>

            <?php if ($blockers) : ?>
                <div class="woosalam-migration-feedback">
                    <ul class="ul-disc">
                        <?php foreach ($blockers as $blocker) : ?>
                            <li><?php echo esc_html($blocker); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ($preparationStatus !== '') : ?>
                <p class="woosalam-migration-message" role="status"><?php echo esc_html($preparationStatus); ?></p>
            <?php endif; ?>
        </div>

        <?php if ($canStartHamsalam || $showFallback) : ?>
            <div class="woosalam-migration-actions">
                <?php if ($canStartHamsalam) : ?>
                    <?php require __DIR__ . '/migration/StartForm.php'; ?>
                <?php else : ?>
                    <div class="woosalam-migration-feedback">
                        <p>برای شروع انتقال، دسترسی مدیریت فروشگاه و افزونه‌ها لازم است.</p>
                        <?php require __DIR__ . '/migration/ZipFallback.php'; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
