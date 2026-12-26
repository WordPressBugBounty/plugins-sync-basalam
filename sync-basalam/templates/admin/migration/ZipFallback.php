<?php

defined('ABSPATH') || exit;

$links = \SyncBasalam\Admin\Pages\MigrationPage::fallbackLinks();
?>
<p>افزونهٔ همسلام را دستی نصب و فعال کنید، سپس دوباره همین دکمه را بزنید.</p>
<div class="woosalam-migration-actions">
    <a class="woosalam-migration-button" href="<?php echo esc_url($links['download']); ?>">دریافت فایل ZIP</a>
    <?php if ($links['upload']) : ?>
        <a class="woosalam-migration-button" href="<?php echo esc_url($links['upload']); ?>">بارگذاری در وردپرس</a>
    <?php endif; ?>
    <?php if ($links['plugins']) : ?>
        <a class="woosalam-migration-button" href="<?php echo esc_url($links['plugins']); ?>">افزونه‌های نصب‌شده</a>
    <?php endif; ?>
</div>
<?php if (!$links['upload'] || !$links['plugins']) : ?>
    <p>اگر دسترسی لازم را ندارید، از مدیر وردپرس بخواهید افزونه را نصب و فعال کند.</p>
<?php endif; ?>
