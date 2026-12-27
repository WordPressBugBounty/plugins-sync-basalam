<?php

defined('ABSPATH') || exit;
?>
<section class="woosalam-migration-benefits" aria-labelledby="woosalam-migration-benefits-title">
    <div class="woosalam-migration-about">
        <div class="woosalam-migration-brand">
            <img src="<?php echo esc_url(syncBasalamPlugin()->assetsUrl('images/hamsalam-black.png')); ?>" alt="" width="24" height="26">
        </div>
        <h2 id="woosalam-migration-benefits-title">تفاوت همسلام با ووسلام</h2>
    </div>
    <p>ووسلام ووکامرس را به باسلام وصل می‌کند؛ با همسلام <strong>در دیجی‌کالا و اسنپ‌شاپ هم بفروشید</strong>.</p>
    <p>محصولات و تنظیمات سازگار همگام‌سازی خودکار منتقل می‌شوند و اتصال به باسلام حفظ می‌شود.</p>
    <video class="woosalam-migration-video" controls playsinline width="960" height="540"
           preload="<?php echo esc_attr($migrationVideoPreload ?? 'metadata'); ?>"
           aria-label="ویدیوی معرفی همسلام"
           poster="https://hamsalam.ir/media/woosalam-migration-v1.jpg"
           src="https://hamsalam.ir/media/woosalam-migration-v1.mp4"></video>
</section>
