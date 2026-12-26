<?php

namespace SyncBasalam\Migration;

defined('ABSPATH') || exit;

final class Readiness
{
    public static function runtimeBlockers(): array
    {
        $blockers = [];
        if (version_compare(PHP_VERSION, '7.4', '<')) {
            $blockers[] = 'همسلام به PHP نسخهٔ ۷٫۴ یا بالاتر نیاز دارد.';
        }
        if (version_compare(get_bloginfo('version'), '6.0', '<')) {
            $blockers[] = 'همسلام به وردپرس نسخهٔ ۶٫۰ یا بالاتر نیاز دارد.';
        }
        if (!defined('WC_VERSION') || version_compare(WC_VERSION, '7.1', '<')) {
            $blockers[] = 'ووکامرس باید فعال و نسخهٔ آن ۷٫۱ یا بالاتر باشد.';
        }
        if (is_multisite()) {
            $blockers[] = 'انتقال خودکار فعلاً برای نصب تک‌سایتی وردپرس در نظر گرفته شده است.';
        }
        return $blockers;
    }

    public static function dependencyBlockers(): array
    {
        $blockers = [];
        if (function_exists('get_woocommerce_currency')
            && !in_array(strtoupper(get_woocommerce_currency()), ['IRR', 'IRT', 'IRHR', 'IRHT'], true)) {
            $blockers[] = 'واحد پول فروشگاه برای همگام‌سازی همسلام باید ریال، تومان، هزار ریال یا هزار تومان باشد.';
        }

        // Salam Pay, SalamGate and WooSalam Pro never block the move (owner decision,
        // PTT-53795 pilot): nothing about them is shown, and Attempt::complete deactivates
        // WooSalam Pro and any other plugin that requires WooSalam together with WooSalam.
        return $blockers;
    }
}
