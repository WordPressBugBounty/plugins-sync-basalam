<?php

namespace SyncBasalam\Migration;

defined('ABSPATH') || exit;

/**
 * Refuses to activate WooSalam while Hamsalam is active.
 *
 * Only a new activation is refused. WooSalam that is already running stays active when
 * Hamsalam is activated, because moving to Hamsalam needs both plugins until it completes.
 * WordPress skips activation hooks while updating a plugin, so updates are unaffected.
 */
final class ActivationGuard
{
    private const MESSAGE = 'افزونه همسلام روی این سایت فعال است؛ بنابراین ووسلام فعال نشد. برای استفاده از ووسلام، ابتدا افزونه همسلام را غیرفعال کنید.';

    public static function onActivation(): void
    {
        if (!self::hamsalamActive()) {
            return;
        }

        // WordPress marks the plugin active only after its activation hooks return.
        if (wp_doing_ajax()) {
            // The shape wp_ajax_activate_plugin() uses, so the plugin screen shows the reason.
            wp_send_json_error([
                'activate' => 'plugin',
                'slug' => sanitize_key(wp_unslash($_POST['slug'] ?? '')),
                'plugin' => sanitize_text_field(wp_unslash($_POST['plugin'] ?? '')),
                'errorCode' => 'hamsalam_active',
                'errorMessage' => self::MESSAGE,
            ]);
        }

        wp_die(esc_html(self::MESSAGE), 'ووسلام فعال نشد', ['response' => 409, 'back_link' => true]);
    }

    private static function hamsalamActive(): bool
    {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        // Also true for a network-wide activation on multisite.
        return is_plugin_active(HamsalamInstaller::PLUGIN);
    }
}
