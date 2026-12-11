<?php

namespace SyncBasalam\Utilities;

defined('ABSPATH') || exit;

/**
 * نام محصول را برای مقایسهٔ «همان محصول» ساده می‌کند.
 *
 * فروشنده‌ها معمولاً ایموجی، علامت یا فاصله‌ها را در نام عوض می‌کنند؛ این تغییرها
 * نباید یک محصول را محصول دیگری نشان دهند. اعداد (مثل «طرح ۱» و «طرح ۲») حفظ
 * می‌شوند. ابعاد (مثل «۶٠*۳٠*۳۵ mm») فقط وقتی حذف می‌شوند که صریحاً خواسته شود،
 * چون «تابلو ۳۰×۴۰» و «تابلو ۵۰×۷۰» دو محصول متفاوت‌اند.
 */
final class ProductTitleNormalizer
{
    private const MIN_LENGTH = 4;

    public static function normalize(?string $title, bool $stripDimensions = false): string
    {
        $title = html_entity_decode((string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (class_exists('\Normalizer')) {
            $normalized = \Normalizer::normalize($title, \Normalizer::FORM_KC);
            if (is_string($normalized)) $title = $normalized;
        }

        $title = strtr($title, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            'ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ة' => 'ه', 'ـ' => '',
            "\u{200C}" => ' ', "\u{200D}" => '', "\u{FE0F}" => '',
        ]);

        if ($stripDimensions) {
            // Dimensions such as 60*30*35 mm or 100×60 (with an optional unit).
            $title = preg_replace(
                '/\d+(?:[.\/]\d+)?\s*[*×xX]\s*\d+(?:[.\/]\d+)?(?:\s*[*×xX]\s*\d+(?:[.\/]\d+)?)?\s*(?:mm|cm|میلی\s*متر|سانتی\s*متر|سانت)?/u',
                ' ',
                $title
            );
            $title = preg_replace('/(?<![\p{L}\p{N}])(?:mm|cm)(?![\p{L}\p{N}])/iu', ' ', $title);
        }

        // Emoji, pictographs and punctuation do not identify a product.
        $title = preg_replace('/[\p{So}\p{Sk}\p{Cs}\p{Co}\p{P}\p{Sm}]+/u', ' ', $title);
        $title = preg_replace('/\s+/u', ' ', $title);
        $title = trim(function_exists('mb_strtolower') ? mb_strtolower($title, 'UTF-8') : strtolower($title));

        return (function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title)) >= self::MIN_LENGTH ? $title : '';
    }
}
