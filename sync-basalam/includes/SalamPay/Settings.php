<?php

namespace SyncBasalam\SalamPay;

defined('ABSPATH') || exit;

final class Settings
{
    // Keep the original option and gateway ID so installed stores need no migration.
    public static function all(): array
    {
        $settings = get_option('woocommerce_salampay_settings', []);
        return is_array($settings) ? $settings : [];
    }

    public static function configured(): bool
    {
        $settings = self::all();
        return ($settings['enabled'] ?? 'no') === 'yes' && trim((string) ($settings['client_secret'] ?? '')) !== '';
    }

    public static function minimumRial(): int
    {
        return self::parseMinimumRial(self::all()['minimum_rial'] ?? '') ?? Money::MINIMUM_RIAL;
    }

    public static function parseMinimumRial($value): ?int
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $digits = preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY);
        $value = strtr(trim((string) $value), array_combine($digits, str_split('01234567890123456789')));
        $value = str_replace([',', '٬', '،', ' ', "\u{00A0}", "\u{202F}"], '', $value);
        $minimum = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => Money::MINIMUM_RIAL]]);
        return $minimum === false ? null : $minimum;
    }

    public static function client(): ApiClient
    {
        $settings = self::all();
        return new ApiClient((string) ($settings['client_secret'] ?? ''), ($settings['debug_log'] ?? 'no') === 'yes');
    }
}
