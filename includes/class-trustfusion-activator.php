<?php
/**
 * TrustFusion - Activator Class
 *
 * Creates/Upgrades DB tables, seeds defaults, and schedules cron.
 *
 * @package TrustFusion
 */
if (!defined('ABSPATH')) {
    exit;
}

class TrustFusion_Free_Activator
{

    /**
     * Runs on plugin activation.
     */
    public static function activate(): void
    {
        delete_option('trustfusion_db_version');
        self::maybe_upgrade_schema();

        // No recurring background sync is scheduled here — the Free plugin
        // only ever calls the API once at connect-time (admin-add-new.php)
        // and once more here on activation/reactivation (reconcile_now()
        // below). See TrustFusion_Free_Cron's class docblock.

        // A fresh install or reactivation may land on a site whose tables
        // already hold older review data — re-sync every connected business
        // via the relay right away so it reflects current data immediately,
        // rather than waiting on the throttled weekly cron/manual sync.
        // See TrustFusion_Free_Cron::reconcile_now().
        if (class_exists('TrustFusion_Free_Cron') && method_exists('TrustFusion_Free_Cron', 'reconcile_now')) {
            TrustFusion_Free_Cron::reconcile_now();
        }
    }

    /**
     * CREATE TABLE via dbDelta() — safe to call on every request. dbDelta()
     * creates a table if it's missing and adds missing columns/indexes if it
     * already exists, so this alone keeps the schema correct without relying
     * solely on the one-time activation hook (which a renamed table constant,
     * for example, would otherwise silently fall out of sync with).
     */
    private static function create_tables(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();

        $reviews_table = defined('TRUSTFUSION_TABLE_REVIEWS') ? TRUSTFUSION_TABLE_REVIEWS : $wpdb->prefix . 'trustfusion_reviews';
        $sql_reviews = "CREATE TABLE {$reviews_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            place_id VARCHAR(255) NOT NULL,
            review_id VARCHAR(100) NOT NULL,
            author_name VARCHAR(255) DEFAULT '',
            rating TINYINT(1) UNSIGNED DEFAULT 0,
            text TEXT,
            relative_time VARCHAR(100) DEFAULT NULL,
            profile_photo_url VARCHAR(500) DEFAULT NULL,
            author_url VARCHAR(500) DEFAULT NULL,
            published_at DATETIME NULL DEFAULT NULL,
            created_at DATETIME NULL DEFAULT NULL,
            updated_at DATETIME NULL DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY review_unique (place_id, review_id),
            KEY place_id (place_id)
        ) {$charset_collate};";

        $profiles_table = defined('TRUSTFUSION_TABLE_PROFILES') ? TRUSTFUSION_TABLE_PROFILES : $wpdb->prefix . 'trustfusion_profiles';
        $sql_profiles = "CREATE TABLE {$profiles_table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            place_id VARCHAR(255) NOT NULL,
            name VARCHAR(255) NOT NULL,
            formatted_address VARCHAR(500) DEFAULT NULL,
            rating DECIMAL(3,2) DEFAULT NULL,
            user_ratings_total INT(11) DEFAULT 0,
            google_url VARCHAR(500) DEFAULT NULL,
            account_id VARCHAR(100) DEFAULT NULL,
            location_name VARCHAR(255) DEFAULT NULL,
            connected TINYINT(1) NOT NULL DEFAULT 0,
            last_sync DATETIME NULL DEFAULT NULL,
            last_error TEXT NULL,
            created_at DATETIME NULL DEFAULT NULL,
            updated_at DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_place_id (place_id),
            KEY idx_connected (connected),
            KEY idx_account (account_id)
        ) {$charset_collate};";

        dbDelta($sql_reviews);
        dbDelta($sql_profiles);
    }

    /**
     * Upgrade existing installs to the new schema — creates either table if
     * missing (e.g. after a table-name change), then adds any missing
     * columns/indexes. Runs on every request via plugins_loaded.
     */
    public static function maybe_upgrade_schema(): void
    {
        global $wpdb;

        // The checks below query the database structure, so they only run after an update.
        if (get_option('trustfusion_db_version') === TRUSTFUSION_VERSION) {
            return;
        }

        self::create_tables();

        // ---- Profiles table columns/indexes
        $profiles = defined('TRUSTFUSION_TABLE_PROFILES') ? TRUSTFUSION_TABLE_PROFILES : $wpdb->prefix . 'trustfusion_profiles';
        if (self::table_exists($profiles)) {
            $have = self::columns($profiles);

            $to_add = array();
            if (!in_array('place_id', $have, true))
                $to_add[] = "ADD COLUMN place_id VARCHAR(255) NOT NULL";
            if (!in_array('formatted_address', $have, true))
                $to_add[] = "ADD COLUMN formatted_address VARCHAR(500) DEFAULT NULL";
            if (!in_array('rating', $have, true))
                $to_add[] = "ADD COLUMN rating DECIMAL(3,2) DEFAULT NULL";
            if (!in_array('user_ratings_total', $have, true))
                $to_add[] = "ADD COLUMN user_ratings_total INT(11) DEFAULT 0";
            if (!in_array('google_url', $have, true))
                $to_add[] = "ADD COLUMN google_url VARCHAR(500) DEFAULT NULL";
            if (!in_array('account_id', $have, true))
                $to_add[] = "ADD COLUMN account_id VARCHAR(100) DEFAULT NULL";
            if (!in_array('location_name', $have, true))
                $to_add[] = "ADD COLUMN location_name VARCHAR(255) DEFAULT NULL";
            if (!in_array('connected', $have, true))
                $to_add[] = "ADD COLUMN connected TINYINT(1) NOT NULL DEFAULT 0";
            if (!in_array('last_sync', $have, true))
                $to_add[] = "ADD COLUMN last_sync DATETIME NULL DEFAULT NULL";
            if (!in_array('last_error', $have, true))
                $to_add[] = "ADD COLUMN last_error TEXT NULL";
            if (!in_array('created_at', $have, true))
                $to_add[] = "ADD COLUMN created_at DATETIME NULL DEFAULT NULL";
            if (!in_array('updated_at', $have, true))
                $to_add[] = "ADD COLUMN updated_at DATETIME NULL DEFAULT NULL";
            if (!empty($to_add)) {
                $wpdb->query("ALTER TABLE {$profiles} " . implode(', ', $to_add)); // phpcs:ignore
            }

            // Ensure unique key on place_id (for ON DUPLICATE KEY)
            if (!self::has_unique_index_on($profiles, 'place_id')) {
                // Drop any non-unique index on place_id to avoid conflict
                self::drop_non_unique_index_on($profiles, 'place_id');
                $wpdb->query("ALTER TABLE {$profiles} ADD UNIQUE KEY uniq_place_id (place_id)"); // phpcs:ignore
            }
        }

        // ---- Reviews table: ensure composite unique(place_id, review_id) exists
        $reviews = defined('TRUSTFUSION_TABLE_REVIEWS') ? TRUSTFUSION_TABLE_REVIEWS : $wpdb->prefix . 'trustfusion_reviews';
        if (self::table_exists($reviews)) {
            if (!self::has_index($reviews, 'review_unique')) {
                // drop any legacy single-key unique review_id to allow composite
                self::drop_index_if_exists($reviews, 'review_id');
                $wpdb->query("ALTER TABLE {$reviews} ADD UNIQUE KEY review_unique (place_id, review_id)"); // phpcs:ignore
            }
        }

        // Record success only; if a column is still missing, try again on the next request.
        if (self::table_exists($reviews) && in_array('published_at', self::columns($reviews), true)) {
            update_option('trustfusion_db_version', TRUSTFUSION_VERSION, true);
        }
    }

    // ---------- helpers ----------

    private static function table_exists(string $table): bool
    {
        global $wpdb;
        $db = DB_NAME;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- querying information_schema, not one of this plugin's own tables; a schema-existence check must always hit the DB.
        $exists = (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=%s AND table_name=%s",
            $db,
            $table
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $exists;
    }

    private static function columns(string $table): array
    {
        global $wpdb;
        $cols = $wpdb->get_results("SHOW COLUMNS FROM {$table}", ARRAY_A); // phpcs:ignore
        return $cols ? array_map(fn($c) => $c['Field'], $cols) : array();
    }

    private static function has_index(string $table, string $key_name): bool
    {
        global $wpdb;
        $idx = $wpdb->get_results("SHOW INDEX FROM {$table}", ARRAY_A); // phpcs:ignore
        if (!$idx)
            return false;
        foreach ($idx as $i) {
            if ((string) $i['Key_name'] === $key_name)
                return true;
        }
        return false;
    }

    private static function has_unique_index_on(string $table, string $column): bool
    {
        global $wpdb;
        $idx = $wpdb->get_results("SHOW INDEX FROM {$table}", ARRAY_A); // phpcs:ignore
        if (!$idx)
            return false;
        foreach ($idx as $i) {
            if ((string) $i['Column_name'] === $column && (int) $i['Non_unique'] === 0) {
                return true;
            }
        }
        return false;
    }

    private static function drop_non_unique_index_on(string $table, string $column): void
    {
        global $wpdb;
        $idx = $wpdb->get_results("SHOW INDEX FROM {$table}", ARRAY_A); // phpcs:ignore
        if (!$idx)
            return;
        foreach ($idx as $i) {
            if ((string) $i['Column_name'] === $column && (int) $i['Non_unique'] === 1) {
                $wpdb->query("ALTER TABLE {$table} DROP INDEX " . esc_sql($i['Key_name'])); // phpcs:ignore
            }
        }
    }

    private static function drop_index_if_exists(string $table, string $key_name): void
    {
        global $wpdb;
        if (self::has_index($table, $key_name)) {
            $wpdb->query("ALTER TABLE {$table} DROP INDEX " . esc_sql($key_name)); // phpcs:ignore
        }
    }
}
