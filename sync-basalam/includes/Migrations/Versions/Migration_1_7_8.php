<?php

namespace SyncBasalam\Migrations\Versions;

use SyncBasalam\Migrations\MigrationInterface;

defined('ABSPATH') || exit;

class Migration_1_7_8 implements MigrationInterface
{
    public function up()
    {
        global $wpdb;
        $tableName = $wpdb->prefix . 'sync_basalam_job_manager';

        if (!$this->addNewColumns($wpdb, $tableName)) {
            return false;
        }
        $this->removeProductOperationTypeSetting();
    }

    private function addNewColumns($wpdb, $tableName): bool
    {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Read the current schema of the plugin-owned table.
        $columns = $wpdb->get_col("SHOW COLUMNS FROM `{$tableName}`");
        if ($wpdb->last_error !== '' || $columns === []) {
            return false;
        }
        $added = [
            'attempts' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
            'max_attempts' => 'TINYINT UNSIGNED NOT NULL DEFAULT 3',
            'failed_at' => 'INT NULL',
        ];
        foreach ($added as $name => $definition) {
            if (in_array($name, $columns, true)) {
                continue;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed column definitions on the plugin-owned table.
            if ($wpdb->query("ALTER TABLE `{$tableName}` ADD COLUMN `{$name}` {$definition}") === false) {
                return false;
            }
        }
        return true;
    }

    private function removeProductOperationTypeSetting()
    {
        $settings = (array) get_option('sync_basalam_settings', []);

        if (is_array($settings) && isset($settings['product_operation_type'])) {
            unset($settings['product_operation_type']);
            update_option('sync_basalam_settings', $settings);
        }
    }
}
