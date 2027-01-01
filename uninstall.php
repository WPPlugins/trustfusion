<?php
/**
 * TrustFusion Uninstall
 *
 * Runs automatically when WordPress deletes the plugin.
 * Only drops DB tables/options if the user confirmed data deletion in the dialog.
 * If the user chose to keep data, everything is preserved for a future reinstall.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

// Same TRUSTFUSION_TABLE_* constants the activator uses, so this never drifts.
require_once __DIR__ . '/trustfusion-config.php';

// Only ever run directly by WP core's uninstall process, so PrefixAllGlobals doesn't apply.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$remove_data = (bool) get_option('trustfusion_remove_data_on_uninstall', false);

if ($remove_data) {
    // Drop all plugin tables
    $tables = [
        TRUSTFUSION_TABLE_REVIEWS,
        TRUSTFUSION_TABLE_PROFILES,
    ];
    // $table is hardcoded above, never user input.
    foreach ($tables as $table) {
        $wpdb->query("DROP TABLE IF EXISTS `{$table}`"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
    }

    // Delete all TrustFusion options in one query. {$wpdb->options} is WordPress
    // core's own options table name, never user input; no dynamic values to prepare.
    // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'trustfusion\_%'"
    );

    // Delete transients
    $wpdb->query(
        "DELETE FROM {$wpdb->options}
         WHERE option_name LIKE '\_transient\_trustfusion\_%'
            OR option_name LIKE '\_transient\_timeout\_trustfusion\_%'"
    );
    // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
}

// Always clear scheduled cron and the one-time preference flag regardless of choice
wp_clear_scheduled_hook('trustfusion_cron_sync');
delete_option('trustfusion_remove_data_on_uninstall');
delete_option('trustfusion_db_version');
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
