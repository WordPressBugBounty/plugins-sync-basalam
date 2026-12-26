<?php

namespace SyncBasalam\Migration;

defined('ABSPATH') || exit;

final class HamsalamInstaller
{
    public const PLUGIN = 'hamsalam-for-woocommerce/hamsalam-for-woocommerce.php';

    // The direct-build release contract in Hamsalam's src/Update/Manifest.php.
    public const MANIFEST_URL = 'https://app.hamsalam.ir/downloads/hamsalam-for-woocommerce.json';
    private const PUBLIC_KEY = 'ezv4RMA/C+hyd/1HyaEqXivVxa0e+KFOAqPfsXe27+M=';
    private const PACKAGE_PREFIX = 'hamsalam-for-woocommerce-';
    public const MINIMUM_VERSION = '0.3.8';
    private const MAX_MANIFEST_BYTES = 8192;

    private $publicKey;

    public function __construct(string $publicKey = self::PUBLIC_KEY)
    {
        $this->publicKey = $publicKey;
    }

    public static function status(): string
    {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $plugins = get_plugins('/hamsalam-for-woocommerce');
        if (!isset($plugins[basename(self::PLUGIN)])) {
            return 'absent';
        }
        $version = (string) ($plugins[basename(self::PLUGIN)]['Version'] ?? '');
        if (!self::isCompatible($version)) {
            return 'outdated';
        }
        return is_plugin_active(self::PLUGIN) ? 'active' : 'inactive';
    }

    public static function hasCompatibleLoadedVersion(): bool
    {
        // Updating the files does not change the version already loaded in this request.
        return defined('HAMSALAM_WC_VERSION') && self::isCompatible((string) constant('HAMSALAM_WC_VERSION'));
    }

    private static function isCompatible(string $version): bool
    {
        return preg_match('/\A[0-9]+(\.[0-9]+){0,2}\z/', $version) === 1
            && version_compare($version, self::MINIMUM_VERSION, '>=');
    }

    public static function canActivate(): bool
    {
        return current_user_can('activate_plugins') && current_user_can('activate_plugin', self::PLUGIN);
    }

    /**
     * Install the signed release, or replace an outdated one when $replace is true.
     */
    public function install(bool $replace = false): bool
    {
        if (!current_user_can('install_plugins') || !self::canActivate()
            || ($replace && !current_user_can('update_plugins'))) {
            return false;
        }
        $http = ['timeout' => 10, 'redirection' => 0, 'sslverify' => true];
        $response = wp_remote_get(self::MANIFEST_URL, $http + ['limit_response_size' => self::MAX_MANIFEST_BYTES + 1]);
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
            return false;
        }
        $manifest = $this->verifyManifest((string) wp_remote_retrieve_body($response));
        if ($manifest === null || !self::isCompatible($manifest['version'])
            || version_compare(PHP_VERSION, $manifest['requires_php'], '<')
            || version_compare(get_bloginfo('version'), $manifest['requires'], '<')) {
            return false;
        }

        if (!function_exists('wp_tempnam')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $file = wp_tempnam('hamsalam-for-woocommerce.zip');
        if (!$file) {
            return false;
        }
        try {
            $response = wp_remote_get($manifest['package'], [
                'timeout' => 300, 'redirection' => 0, 'sslverify' => true,
                'stream' => true, 'filename' => $file,
            ]);
            if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
                return false;
            }
            $actual = is_file($file) ? hash_file('sha256', $file) : false;
            if (!is_string($actual) || !hash_equals($manifest['sha256'], $actual)) {
                return false;
            }

            if (!class_exists(\Plugin_Upgrader::class)) {
                require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
            }
            // Pass only the verified local ZIP. WordPress negotiates filesystem access.
            $upgrader = new \Plugin_Upgrader(new \WP_Ajax_Upgrader_Skin());
            // overwrite_package (WordPress 5.5+) replaces the outdated folder in place, as an upload does.
            return $upgrader->install($file, ['overwrite_package' => $replace]) === true
                && in_array(self::status(), ['active', 'inactive'], true);
        } finally {
            if (is_file($file)) {
                wp_delete_file($file);
            }
        }
    }

    public static function activate(): bool
    {
        return self::canActivate() && activate_plugin(self::PLUGIN) === null && is_plugin_active(self::PLUGIN);
    }

    private function verifyManifest(string $json): ?array
    {
        if ($json === '' || strlen($json) > self::MAX_MANIFEST_BYTES) {
            return null;
        }
        $manifest = json_decode($json, true);
        if (!is_array($manifest)) {
            return null;
        }
        foreach (['version', 'package', 'sha256', 'requires_php', 'requires', 'tested', 'signature'] as $field) {
            if (!is_string($manifest[$field] ?? null)) {
                return null;
            }
        }
        $package = dirname(self::MANIFEST_URL) . '/' . self::PACKAGE_PREFIX . $manifest['version'] . '.zip';
        if (!preg_match('/\A[0-9]{1,4}\.[0-9]{1,4}\.[0-9]{1,4}\z/', $manifest['version'])
            || !preg_match('/\A[0-9a-f]{64}\z/', $manifest['sha256']) || $manifest['package'] !== $package) {
            return null;
        }
        foreach (['requires_php', 'requires', 'tested'] as $field) {
            if (!preg_match('/\A[0-9]{1,4}(\.[0-9]{1,4}){0,2}\z/', $manifest[$field])) {
                return null;
            }
        }
        $signature = base64_decode($manifest['signature'], true);
        $key = base64_decode($this->publicKey, true);
        if (!is_string($signature) || strlen($signature) !== 64 || !is_string($key) || strlen($key) !== 32) {
            return null;
        }
        $message = $manifest['version'] . '|' . $manifest['package'] . '|' . $manifest['sha256'];
        try {
            return sodium_crypto_sign_verify_detached($signature, $message, $key) ? $manifest : null;
        } catch (\Throwable $error) {
            return null;
        }
    }
}
