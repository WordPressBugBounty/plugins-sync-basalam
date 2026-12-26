<?php

defined('ABSPATH') || exit;

$benefits = [
    'overview' => 'محصول، موجودی و سفارش یک‌جا',
    'link' => 'حفظ اتصال ووکامرس و باسلام',
    'channels' => 'افزودن کانال‌های فروش',
];
?>
<div class="woosalam-migration-benefits">
    <div class="woosalam-migration-brand">
        <img src="<?php echo esc_url(syncBasalamPlugin()->assetsUrl('images/hamsalam-black.png')); ?>" alt="" width="24" height="26">
    </div>
    <ul role="list">
        <?php foreach ($benefits as $icon => $label) : ?>
            <li>
                <img class="woosalam-migration-benefit-icon" src="<?php echo esc_url(syncBasalamPlugin()->assetsUrl('icons/migration/' . $icon . '.svg')); ?>" alt="" width="18" height="18">
                <span><?php echo esc_html($label); ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
