<?php

namespace SyncBasalam\Migration;

use SyncBasalam\Admin\Settings\SettingsConfig;
use SyncBasalam\Jobs\LockManager;
use SyncBasalam\SalamGate\Infrastructure\AtomicOptionStore;
use SyncBasalam\SalamGate\Services\SiteActivation;
use SyncBasalam\SalamGate\Settings\SalamGateSettings;

defined('ABSPATH') || exit;

final class Attempt
{
    public const OPTION = 'sync_basalam_migration_attempt';
    public const VERIFY_ORCHESTRATOR = 'sync_basalam_migration_verify_orchestrator';
    private const PREPARATION_SECONDS = 1800;
    private const DRAIN_SECONDS = 2;

    private static $writers = [];
    private static $transitions = [];

    public static function sourcePlugin(): string
    {
        return plugin_basename(dirname(__DIR__, 2) . '/sync-basalam.php');
    }

    public static function current(): ?array
    {
        $raw = AtomicOptionStore::read(self::OPTION);
        if ($raw === null) {
            return null;
        }

        $state = maybe_unserialize($raw);
        $phases = ['started', 'bound', 'holding', 'held', 'resumed', 'completed'];
        if (!is_array($state) || !is_string($state['attempt_id'] ?? null)
            || !preg_match('/^[a-f0-9]{32}$/D', $state['attempt_id'])
            || !is_int($state['user_id'] ?? null) || $state['user_id'] < 1
            || !is_int($state['vendor_id'] ?? null) || $state['vendor_id'] < 1
            || (array_key_exists('site', $state) && (!is_string($state['site']) || $state['site'] === ''))
            || !in_array($state['phase'] ?? null, $phases, true)
            || !array_key_exists('cid', $state)
            || ($state['phase'] === 'started' ? $state['cid'] !== null : !self::isCid($state['cid']))
            || ($state['phase'] === 'started' && !is_int($state['expiry'] ?? null))) {
            throw new \RuntimeException('WooSalam migration state is unreadable.');
        }

        if ($state['phase'] !== 'started') {
            unset($state['expiry']);
        }
        // A completed move whose source plugin is active again is a resumed one.
        if ($state['phase'] === 'completed' && self::sourceActive()) {
            $state['phase'] = 'resumed';
        }
        return $state;
    }

    public static function needsFreshAttempt(?array $state): bool
    {
        return $state === null || $state['phase'] === 'resumed' || self::expired($state);
    }

    /** OAuth entry point called by Hamsalam before asking Basalam for consent. */
    public static function start(int $userId): array
    {
        if (!HamsalamInstaller::hasCompatibleLoadedVersion()) {
            throw new \RuntimeException('A compatible Hamsalam version is required to start a WooSalam migration.', 409);
        }
        return self::reserve($userId);
    }

    /** Reserve local setup while WooSalam installs or updates Hamsalam. */
    public static function reserve(int $userId, ?string $expectedAttemptId = null): array
    {
        return self::underLock(function (string $lock) use ($userId, $expectedAttemptId) {
            $state = self::current();
            $vendorId = self::vendorId();
            $site = self::site();
            if (is_multisite() || get_current_user_id() !== $userId || !self::eligibleUser($userId) || !$vendorId || $site === '') {
                throw new \RuntimeException('This administrator or store cannot start a WooSalam migration.', 403);
            }
            if ($expectedAttemptId !== null && (!self::matches($state, $expectedAttemptId) || $state['phase'] !== 'started')) {
                throw new \RuntimeException('The WooSalam migration attempt is no longer awaiting setup.', 409);
            }
            if (!self::needsFreshAttempt($state)) {
                if ($state['user_id'] !== $userId || $state['vendor_id'] !== $vendorId
                    || ($state['site'] ?? $site) !== $site
                    || self::fenced($state)) {
                    throw new \RuntimeException('A WooSalam migration already owns this store.', 409);
                }
                return $state['phase'] === 'started' && !isset($state['site'])
                    ? self::save($state + ['site' => $site], $lock)
                    : $state;
            }
            if (!self::sourceActive() || !self::ready()) {
                throw new \RuntimeException('This store is not ready to migrate.', 409);
            }
            return self::save([
                'attempt_id' => bin2hex(random_bytes(16)),
                'user_id' => $userId,
                'vendor_id' => $vendorId,
                'site' => $site,
                'cid' => null,
                'phase' => 'started',
                'expiry' => time() + self::PREPARATION_SECONDS,
            ], $lock);
        });
    }

    public static function bind(string $attemptId, int $userId, string $cid): bool
    {
        return self::underLock(function (string $lock) use ($attemptId, $userId, $cid) {
            $state = self::current();
            if (!self::matches($state, $attemptId) || $state['user_id'] !== $userId
                || $state['phase'] === 'resumed'
                || !self::isCid($cid) || ($state['cid'] !== null && !hash_equals($state['cid'], $cid))) {
                return false;
            }
            $state['cid'] = $cid;
            if (!self::verified('bind', $state) || !self::matches($state, $attemptId)) {
                return false;
            }
            if ($state['phase'] === 'started') {
                $state['phase'] = 'bound';
                unset($state['expiry']);
                self::save($state, $lock);
            }
            return true;
        });
    }

    public static function authorize(string $attemptId, string $cid): ?array
    {
        $state = self::current();
        if (!self::matchesCid($state, $attemptId, $cid)
            || !self::verified('authorize', $state)
            || !self::matches($state, $attemptId)) {
            return null;
        }
        // The relay reports the last completed phase while the fence drains.
        if ($state['phase'] === 'holding') {
            $state['phase'] = 'bound';
        }
        return $state;
    }

    public static function hold(string $attemptId, string $cid): array
    {
        return self::transition('hold', $attemptId, $cid, static function (array $state, string $lock) {
            if ($state['phase'] === 'held') {
                return $state;
            }
            if (in_array($state['phase'], ['bound', 'holding'], true) && !WriterLeases::available()) {
                throw new \RuntimeException('WooSalam synchronization lease storage is unavailable.', 503);
            }
            if ($state['phase'] !== 'holding') {
                if ($state['phase'] !== 'bound' || !self::sourceActive() || !self::ready()) {
                    throw new \RuntimeException('WooSalam cannot be held from its current state.', 409);
                }
                $state['phase'] = 'holding';
                $state = self::save($state, $lock);
            }

            $deadline = hrtime(true) + self::DRAIN_SECONDS * 1000000000;
            while (!WriterLeases::drained()) {
                if (hrtime(true) >= $deadline) {
                    // The relay maps 503 to busy, so Core retries the same hold.
                    throw new WriterBlocked();
                }
                usleep(100000);
            }

            $state['phase'] = 'held';
            return $state;
        });
    }

    public static function resume(string $attemptId, string $cid): array
    {
        // The verifier must confirm Core's irrevocable pre-activation abort.
        return self::transition('resume', $attemptId, $cid, static function (array $state) {
            if ($state['phase'] === 'resumed') {
                return $state;
            }
            // An abort can arrive before an earlier hold request. Close the
            // attempt under the transition lock in either case so a delayed hold
            // cannot stop the source after Core has recorded the abort.
            if (!in_array($state['phase'], ['bound', 'holding', 'held'], true)) {
                throw new \RuntimeException('WooSalam cannot resume from its current state.', 409);
            }
            $state['phase'] = 'resumed';
            return $state;
        });
    }

    public static function complete(string $attemptId, string $cid): array
    {
        return self::transition('complete', $attemptId, $cid, static function (array $state, string $lock) {
            if ($state['phase'] === 'completed' && !self::sourceActive()) {
                return $state;
            }
            if ($state['phase'] !== 'held') {
                throw new \RuntimeException('WooSalam must be held before it can be deactivated.', 409);
            }
            // If deactivation already committed, a retry can finish from held.
            if (self::sourceActive()) {
                if (!function_exists('deactivate_plugins')) {
                    require_once ABSPATH . 'wp-admin/includes/plugin.php';
                }
                self::assertLock($lock);
                wp_cache_delete('alloptions', 'options');
                wp_cache_delete('active_plugins', 'options');
                // WooSalam Pro and other add-ons require WooSalam: deactivate them first, so
                // none is left running without it. A retry finds them already inactive.
                $dependents = self::activeDependents();
                if ($dependents !== []) {
                    deactivate_plugins($dependents);
                }
                deactivate_plugins(self::sourcePlugin());
                if (self::sourceActive()) {
                    throw new \RuntimeException('WordPress did not deactivate WooSalam.', 503);
                }
            }
            $state['phase'] = 'completed';
            return $state;
        });
    }

    /**
     * Persist the resumed state after WooSalam is activated again. The activation hook
     * passes true because active_plugins does not list the plugin yet; every other caller
     * must see the source plugin active, so a request outliving deactivation cannot open the fence.
     */
    public static function reopenAfterReactivation(bool $activating = false): bool
    {
        $completed = static function (): bool {
            $raw = maybe_unserialize(AtomicOptionStore::read(self::OPTION));
            return is_array($raw) && ($raw['phase'] ?? null) === 'completed';
        };
        // Do not wait for the lock of a cutover that is still running.
        if (!$completed()) {
            return false;
        }
        return self::underLock(static function (string $lock) use ($activating, $completed): bool {
            if (!$completed()) {
                return false;
            }
            if (!$activating && !self::sourceActive()) {
                return false;
            }
            $state = self::current();
            $state['phase'] = 'resumed';
            self::save($state, $lock);
            return true;
        });
    }

    /**
     * Active plugins that require WooSalam: WooSalam Pro by its main file, and any plugin
     * whose "Requires Plugins" header names sync-basalam.
     */
    private static function activeDependents(): array
    {
        $active = maybe_unserialize(AtomicOptionStore::read('active_plugins'));
        if (!is_array($active)) {
            return [];
        }
        $installed = function_exists('get_plugins') ? get_plugins() : [];
        $dependents = [];
        foreach ($active as $plugin) {
            if (!is_string($plugin) || $plugin === self::sourcePlugin()) {
                continue;
            }
            $requires = array_map('trim', explode(',', (string) ($installed[$plugin]['RequiresPlugins'] ?? '')));
            if (basename($plugin) === 'sync-basalam-pro.php' || in_array('sync-basalam', $requires, true)) {
                $dependents[] = $plugin;
            }
        }
        return $dependents;
    }

    /** Register before reading the fence so a concurrent hold can see admitted writers. */
    public static function withWriter(callable $operation)
    {
        $table = WriterLeases::table();
        if (array_key_exists($table, self::$writers)) {
            return $operation();
        }

        $token = self::admitWriter();
        self::$writers[$table] = $token;
        try {
            return $operation();
        } finally {
            unset(self::$writers[$table]);
            if ($token !== null) {
                WriterLeases::release($token);
            }
        }
    }

    /** Keep a lease through a WooCommerce save and its later stock hooks. */
    public static function admitWriterUntilShutdown(): void
    {
        $table = WriterLeases::table();
        $token = self::admitWriter();
        if ($token !== null) {
            add_action('shutdown', static function () use ($token, $table) {
                WriterLeases::release($token, $table);
            }, PHP_INT_MAX);
        }
    }

    private static function admitWriter(): ?string
    {
        $token = WriterLeases::register();
        try {
            self::checkWriterFence();
            return $token;
        } catch (WriterBlocked $blocked) {
            if ($token !== null) {
                WriterLeases::release($token);
            }
            throw $blocked;
        }
    }

    public static function assertWriter(): void
    {
        $table = WriterLeases::table();
        if (!array_key_exists($table, self::$writers)) {
            throw new WriterBlocked();
        }
        $token = self::$writers[$table];
        if ($token !== null) {
            WriterLeases::renew($token);
        }
        self::checkWriterFence();
    }

    private static function checkWriterFence(): void
    {
        try {
            $state = self::current();
        } catch (\RuntimeException $exception) {
            throw new WriterBlocked($exception);
        }
        if (self::fenced($state)) {
            throw new WriterBlocked();
        }
    }

    /** Keep wpdb from replaying WooCommerce or WordPress CRUD on a new connection. */
    public static function persistWriter(callable $persist)
    {
        return self::withWriter(static function () use ($persist) {
            return self::withoutDatabaseReplay(static function () use ($persist) {
                self::assertWriter();
                return $persist();
            });
        });
    }

    private static function withoutDatabaseReplay(callable $persist)
    {
        global $wpdb;
        if (!$wpdb instanceof \wpdb || !($wpdb->dbh instanceof \mysqli)) {
            return $persist();
        }

        // Core wpdb calls mysqli_query() before its reconnect branch. An
        // exception there prevents wpdb from replaying an unguarded write.
        $driver = new \mysqli_driver();
        $previous = $driver->report_mode;
        $driver->report_mode = MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT;
        try {
            return $persist();
        } catch (\mysqli_sql_exception $error) {
            if (in_array($error->getCode(), [2006, 2013, 2055], true)) {
                throw new WriterBlocked($error);
            }
            throw $error;
        } finally {
            $driver->report_mode = $previous;
        }
    }

    /** Queue selection hint. Execution also checks the fence after registering its lease. */
    public static function writerHeld(): bool
    {
        try {
            return self::fenced(self::current());
        } catch (\RuntimeException $exception) {
            return true;
        }
    }

    private static function transition(string $action, string $attemptId, string $cid, callable $change): array
    {
        return self::underLock(function (string $lock) use ($action, $attemptId, $cid, $change) {
            $state = self::current();
            $terminal = in_array($action, ['resume', 'complete'], true);
            if (!self::matchesCid($state, $attemptId, $cid)
                || !self::verified($action, $state)
                || (!$terminal && !self::matches($state, $attemptId))) {
                throw new \RuntimeException('WooSalam migration authorization is invalid or expired.', 403);
            }
            $next = $change($state, $lock);
            return $next === $state ? $state : self::save($next, $lock);
        });
    }

    private static function verified(string $action, array $state): bool
    {
        // Trusted integration code verifies the active, scoped WP HSM grant.
        // A CID is a reference only. No verifier is registered by WooSalam.
        return apply_filters(self::VERIFY_ORCHESTRATOR, false, $action, $state) === true;
    }

    private static function matches(?array $state, string $attemptId): bool
    {
        return $state !== null && !is_multisite() && hash_equals($state['attempt_id'], $attemptId)
            && !self::expired($state) && self::vendorId() === $state['vendor_id']
            && (!isset($state['site']) || $state['site'] === self::site())
            && self::eligibleUser($state['user_id']);
    }

    private static function matchesCid(?array $state, string $attemptId, string $cid): bool
    {
        return $state !== null && hash_equals($state['attempt_id'], $attemptId)
            && $state['cid'] !== null && hash_equals($state['cid'], $cid);
    }

    private static function eligibleUser(int $userId): bool
    {
        if ($userId < 1) {
            return false;
        }
        // Resolve capabilities on a fresh user object, including for background requests.
        wp_cache_delete($userId, 'users');
        wp_cache_delete($userId, 'user_meta');
        $user = new \WP_User($userId);
        return $user->exists() && user_can($user, 'manage_options') && user_can($user, 'activate_plugin', self::sourcePlugin());
    }

    public static function vendorId(): ?int
    {
        $settings = maybe_unserialize(AtomicOptionStore::read('sync_basalam_settings'));
        $value = $settings[SettingsConfig::VENDOR_ID] ?? null;
        if (!is_int($value) && (!is_string($value) || !ctype_digit($value))) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    private static function site(): string
    {
        return rtrim((string) get_option('home'), '/');
    }

    private static function sourceActive(): bool
    {
        $plugins = maybe_unserialize(AtomicOptionStore::read('active_plugins'));
        return is_array($plugins) && in_array(self::sourcePlugin(), $plugins, true);
    }

    private static function ready(): bool
    {
        foreach (['alloptions', 'notoptions', 'sync_basalam_settings', 'woocommerce_salampay_settings',
            SiteActivation::OPTION_KEY, SalamGateSettings::OPTION_KEY] as $key) {
            wp_cache_delete($key, 'options');
        }
        return Readiness::runtimeBlockers() === [] && Readiness::dependencyBlockers() === [];
    }

    private static function isCid($cid): bool
    {
        return is_string($cid) && preg_match('/^gr_[A-Za-z0-9_-]{1,128}$/D', $cid) === 1;
    }

    private static function expired(array $state): bool
    {
        return $state['phase'] === 'started' && $state['expiry'] <= time();
    }

    private static function fenced(?array $state): bool
    {
        return in_array($state['phase'] ?? null, ['holding', 'held', 'completed'], true);
    }

    private static function underLock(callable $callback)
    {
        $name = LockManager::name('migration-writer');
        $locks = new LockManager();
        if (isset(self::$transitions[$name]) || !$locks->acquireNamedLock($name, 5)) {
            throw new WriterBlocked();
        }

        self::$transitions[$name] = true;
        try {
            $result = $callback($name);
            self::assertLock($name);
            return $result;
        } finally {
            unset(self::$transitions[$name]);
            $locks->releaseNamedLock($name);
        }
    }

    private static function assertLock(string $name): void
    {
        if (!(new LockManager())->ownsNamedLock($name)) {
            throw new WriterBlocked();
        }
    }

    private static function save(array $state, string $lock): array
    {
        global $wpdb;
        $value = maybe_serialize($state);
        // The SQL predicate also prevents an automatic wpdb reconnect from
        // replaying a transition on a connection which no longer owns the lock.
        $written = $wpdb->query($wpdb->prepare(
            "INSERT INTO `{$wpdb->options}` (option_name, option_value, autoload)
             SELECT %s, %s, 'no' WHERE IS_USED_LOCK(%s) = CONNECTION_ID()
             ON DUPLICATE KEY UPDATE option_value = %s, autoload = 'no'",
            self::OPTION, $value, $lock, $value
        ));
        if (!$written) {
            throw new \RuntimeException('WooSalam migration state could not be persisted.', 503);
        }
        wp_cache_delete(self::OPTION, 'options');
        wp_cache_delete('notoptions', 'options');
        return $state;
    }
}
