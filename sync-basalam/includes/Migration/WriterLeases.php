<?php

namespace SyncBasalam\Migration;

defined('ABSPATH') || exit;

final class WriterLeases
{
    private const TTL = 600;

    public static function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'sync_basalam_writer_leases';
    }

    public static function available(): bool
    {
        global $wpdb;
        $table = self::table();
        $suppress = $wpdb->suppress_errors(true);
        try {
            return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
        } finally {
            $wpdb->suppress_errors($suppress);
        }
    }

    public static function ensureTable(): bool
    {
        global $wpdb;
        if (self::available()) {
            return true;
        }
        $table = self::table();
        $charset = $wpdb->get_charset_collate();
        $suppress = $wpdb->suppress_errors(true);
        try {
            return $wpdb->query("CREATE TABLE IF NOT EXISTS `{$table}` (
                token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                expires_at DATETIME(6) NOT NULL,
                PRIMARY KEY (token),
                KEY expires_at (expires_at)
            ) ENGINE=InnoDB {$charset}") !== false;
        } finally {
            $wpdb->suppress_errors($suppress);
        }
    }

    /** A null token means the lease table has yet to be installed. */
    public static function register(): ?string
    {
        global $wpdb;
        $table = self::table();
        $token = bin2hex(random_bytes(16));
        $suppress = $wpdb->suppress_errors(true);
        try {
            $inserted = $wpdb->query($wpdb->prepare(
                "INSERT INTO `{$table}` (token, expires_at) VALUES (%s, UTC_TIMESTAMP(6) + INTERVAL %d SECOND)",
                $token, self::TTL
            ));
            if ($inserted === 1) {
                return $token;
            }

            $existing = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
            if ($existing === null && $wpdb->last_error === '') {
                return null;
            }
            throw new WriterBlocked();
        } finally {
            $wpdb->suppress_errors($suppress);
        }
    }

    public static function renew(string $token): void
    {
        global $wpdb;
        $table = self::table();
        // Always change a live row, including repeated checks in the same clock tick.
        try {
            $renewed = $wpdb->query($wpdb->prepare(
                "UPDATE `{$table}`
                 SET expires_at = GREATEST(expires_at + INTERVAL 1 MICROSECOND, UTC_TIMESTAMP(6) + INTERVAL %d SECOND)
                 WHERE token = %s AND expires_at > UTC_TIMESTAMP(6)",
                self::TTL, $token
            ));
        } catch (\mysqli_sql_exception $error) {
            throw new WriterBlocked($error);
        }
        if ($renewed !== 1) {
            throw new WriterBlocked();
        }
    }

    public static function release(string $token, ?string $table = null): void
    {
        global $wpdb;
        $table = $table ?? self::table();
        try {
            $wpdb->query($wpdb->prepare("DELETE FROM `{$table}` WHERE token = %s", $token));
        } catch (\mysqli_sql_exception $error) {
            // The lease expires if the connection is unavailable for cleanup.
        }
    }

    public static function drained(): bool
    {
        global $wpdb;
        $table = self::table();
        $live = "SELECT 1 FROM `{$table}` WHERE expires_at > UTC_TIMESTAMP(6) LIMIT 1";
        $active = $wpdb->get_var($live);
        if ($wpdb->last_error !== '') {
            throw new WriterBlocked();
        }
        if ($active !== null) {
            return false;
        }

        // A writer may have renewed a lease inside a transaction since the
        // last committed expiry. Wait briefly for that row, then recheck.
        $timeout = (int) $wpdb->get_var('SELECT @@SESSION.innodb_lock_wait_timeout');
        if (!$timeout || $wpdb->query('SET SESSION innodb_lock_wait_timeout = 1') === false) {
            throw new WriterBlocked();
        }
        try {
            if ($wpdb->query("DELETE FROM `{$table}` WHERE expires_at <= UTC_TIMESTAMP(6)") === false) {
                throw new WriterBlocked();
            }
        } finally {
            $wpdb->query($wpdb->prepare('SET SESSION innodb_lock_wait_timeout = %d', $timeout));
        }

        $active = $wpdb->get_var($live);
        if ($wpdb->last_error !== '') {
            throw new WriterBlocked();
        }
        return $active === null;
    }
}
