<?php
if (!defined('ABSPATH')) {
    exit;
}

class TrustFusion_Free_Repository
{

    private string $reviews_table;
    private string $profiles_table;

    public function __construct()
    {
        global $wpdb;

        $this->reviews_table = defined('TRUSTFUSION_TABLE_REVIEWS') ? TRUSTFUSION_TABLE_REVIEWS : $wpdb->prefix . 'trustfusion_reviews';
        $this->profiles_table = defined('TRUSTFUSION_TABLE_PROFILES') ? TRUSTFUSION_TABLE_PROFILES : $wpdb->prefix . 'trustfusion_profiles';
    }

    /* =========================
     * Reviews
     * ========================= */

    /**
     * Upsert a single review row.
     * Expects keys: place_id, review_id, author_name, rating, text, relative_time, profile_photo_url
     */
    public function upsert_review(array $row): bool
    {
        global $wpdb;

        $place_id = sanitize_text_field($row['place_id'] ?? '');
        $review_id = sanitize_text_field($row['review_id'] ?? '');
        if (!$place_id || !$review_id) {
            return false;
        }

        $author_name = sanitize_text_field($row['author_name'] ?? '');
        $rating = isset($row['rating']) ? (int) $row['rating'] : 0;
        $text = isset($row['text']) ? wp_kses_post($row['text']) : '';
        $relative_time = isset($row['relative_time']) && $row['relative_time'] !== '' ? sanitize_text_field($row['relative_time']) : null;
        $profile_photo_url = isset($row['profile_photo_url']) && $row['profile_photo_url'] !== '' ? esc_url_raw($row['profile_photo_url']) : null;

        $author_url = isset($row['author_url']) && $row['author_url'] !== '' ? esc_url_raw($row['author_url']) : null;

        $now = current_time('mysql');
        $published_at = !empty($row['published_at']) ? sanitize_text_field($row['published_at']) : '';

        // Table name is hardcoded; every value below is a placeholder.
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $res = $wpdb->query($wpdb->prepare(
            "
            INSERT INTO {$this->reviews_table}
                (place_id, review_id, author_name, rating, text, relative_time, profile_photo_url, author_url, published_at, created_at, updated_at)
            VALUES
                (%s, %s, %s, %d, %s, %s, %s, %s, NULLIF(%s, ''), %s, %s)
            ON DUPLICATE KEY UPDATE
                author_name = VALUES(author_name),
                rating = VALUES(rating),
                text = VALUES(text),
                relative_time = VALUES(relative_time),
                profile_photo_url = VALUES(profile_photo_url),
                author_url = VALUES(author_url),
                published_at = COALESCE(VALUES(published_at), published_at),
                updated_at = VALUES(updated_at)
        ",
            $place_id,
            $review_id,
            $author_name,
            $rating,
            $text,
            $relative_time,
            $profile_photo_url,
            $author_url,
            $published_at,
            $now,
            $now
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $res !== false;
    }

    /**
     * Get reviews (newest first), lowest floor 1. Callers pass whatever limit
     * they need (e.g. admin pages fetch a high limit to list everything
     * stored); how many reviews actually exist to return depends on what was
     * synced from Google.
     */
    public function get_reviews(string $place_id, int $limit = 10, int $offset = 0): array
    {
        global $wpdb;
        $place_id = sanitize_text_field($place_id);
        $limit = max(1, (int) $limit);
        $offset = max(0, (int) $offset);

        // Table name is hardcoded, not user input.
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, place_id, review_id, author_name, rating, text, relative_time, profile_photo_url, author_url, published_at, created_at, updated_at
             FROM {$this->reviews_table}
             WHERE place_id = %s
             ORDER BY published_at DESC, id DESC
             LIMIT %d OFFSET %d",
            $place_id,
            $limit,
            $offset
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $rows ?: [];
    }

    /**
     * Aggregate rating stats for visible (non-hidden) reviews.
     * Used to build Schema JSON-LD that reflects only shown reviews.
     *
     * @param string   $place_id
     * @param string[] $hidden_ids review_id values to exclude
     * @return array{avg_rating: float, count: int}
     */
    public function get_visible_review_stats(string $place_id, array $hidden_ids = []): array
    {
        global $wpdb;
        $place_id = sanitize_text_field($place_id);

        // Table name is hardcoded; $ph's %s count always matches the spread args.
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        if (empty($hidden_ids)) {
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT ROUND(AVG(rating),1) AS avg_rating, COUNT(*) AS cnt
                 FROM {$this->reviews_table}
                 WHERE place_id = %s",
                $place_id
            ), ARRAY_A);
        } else {
            $ph  = implode(',', array_fill(0, count($hidden_ids), '%s'));
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT ROUND(AVG(rating),1) AS avg_rating, COUNT(*) AS cnt
                 FROM {$this->reviews_table}
                 WHERE place_id = %s AND review_id NOT IN ($ph)",
                $place_id,
                ...$hidden_ids
            ), ARRAY_A);
        }
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        return [
            'avg_rating' => round((float) ($row['avg_rating'] ?? 0), 1),
            'count'      => (int)          ($row['cnt']        ?? 0),
        ];
    }

    /**
     * Count stored reviews for a place.
     */
    public function count_reviews(string $place_id): int
    {
        global $wpdb;
        $place_id = sanitize_text_field($place_id);
        // Table name is hardcoded, not user input.
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$this->reviews_table} WHERE place_id = %s", $place_id));
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $count;
    }

    /**
     * Delete reviews for a place whose review_id is no longer in $keep_ids.
     * Call after a full sync to remove reviews deleted from Google.
     */
    public function delete_stale_reviews(string $place_id, array $keep_ids): int
    {
        global $wpdb;
        $keep_ids = array_values(array_filter(array_map('strval', $keep_ids)));
        if (empty($keep_ids)) return 0;

        $place_id     = sanitize_text_field($place_id);
        $placeholders = implode(',', array_fill(0, count($keep_ids), '%s'));
        // Table name is hardcoded; $placeholders' %s count always matches the spread args.
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$this->reviews_table} WHERE place_id = %s AND review_id NOT IN ($placeholders)",
                $place_id,
                ...$keep_ids
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        return (int) $wpdb->rows_affected;
    }

    /* =========================
     * Profiles
     * ========================= */

    /**
     * Upsert a business profile row.
     * Expected keys: place_id, name, formatted_address, rating, user_ratings_total, google_url,
     *                connected, account_id, location_name, last_sync, last_error
     */
    public function upsert_profile(array $p): bool
    {
        global $wpdb;

        $place_id = sanitize_text_field($p['place_id'] ?? '');
        if (!$place_id) {
            return false;
        }

        $name = sanitize_text_field($p['name'] ?? '');
        $formatted_address = isset($p['formatted_address']) ? sanitize_text_field($p['formatted_address']) : null;
        $rating = isset($p['rating']) ? (float) $p['rating'] : null;
        $user_ratings_total = isset($p['user_ratings_total']) ? (int) $p['user_ratings_total'] : null;
        $google_url = isset($p['google_url']) ? esc_url_raw($p['google_url']) : null;
        $connected = isset($p['connected']) ? (int) (bool) $p['connected'] : 0;
        $account_id = isset($p['account_id']) ? sanitize_text_field($p['account_id']) : null;
        $location_name = isset($p['location_name']) ? sanitize_text_field($p['location_name']) : null;
        $last_sync = isset($p['last_sync']) ? sanitize_text_field($p['last_sync']) : null;
        $last_error = isset($p['last_error']) ? wp_kses_post($p['last_error']) : null;

        $author_url = isset($row['author_url']) && $row['author_url'] !== '' ? esc_url_raw($row['author_url']) : null;

        $now = current_time('mysql');

        // Table name is hardcoded; every value below is a placeholder.
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $res = $wpdb->query($wpdb->prepare(
            "
            INSERT INTO {$this->profiles_table}
                (place_id, name, formatted_address, rating, user_ratings_total, google_url, connected, account_id, location_name, last_sync, last_error, created_at, updated_at)
            VALUES
                (%s,%s,%s,%s,%s,%s,%d,%s,%s,%s,%s,%s,%s)
            ON DUPLICATE KEY UPDATE
                name = VALUES(name),
                formatted_address = VALUES(formatted_address),
                rating = VALUES(rating),
                user_ratings_total = VALUES(user_ratings_total),
                google_url = VALUES(google_url),
                connected = VALUES(connected),
                account_id = VALUES(account_id),
                location_name = VALUES(location_name),
                last_sync = VALUES(last_sync),
                last_error = VALUES(last_error),
                updated_at = VALUES(updated_at)
        ",
            $place_id,
            $name,
            $formatted_address,
            $rating,
            $user_ratings_total,
            $google_url,
            $connected,
            $account_id,
            $location_name,
            $last_sync,
            $last_error,
            $now,
            $now
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $res !== false;
    }

    /**
     * Get a business profile by place_id.
     */
    public function get_profile(string $place_id): ?array
    {
        global $wpdb;
        $place_id = sanitize_text_field($place_id);
        // Table name is hardcoded, not user input.
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->profiles_table} WHERE place_id = %s LIMIT 1", $place_id), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $row ?: null;
    }

    /**
     * Get all business profiles, newest first.
     */
    public function get_all_profiles(bool $connected_only = true): array
    {
        global $wpdb;
        $where = $connected_only ? 'WHERE connected = 1' : '';
        // Table name and $where are both hardcoded, not user input.
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $rows = $wpdb->get_results("SELECT * FROM {$this->profiles_table} {$where} ORDER BY updated_at DESC", ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return $rows ?: [];
    }

    /**
     * Disconnect (mark connected=0) for a specific place_id.
     */
    public function disconnect_profile(string $place_id): bool
    {
        global $wpdb;
        $place_id = sanitize_text_field($place_id);
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- array-based $wpdb->update(), not raw SQL.
        $res = $wpdb->update($this->profiles_table, ['connected' => 0, 'updated_at' => current_time('mysql')], ['place_id' => $place_id], ['%d', '%s'], ['%s']);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $res !== false;
    }

    /**
     * Update sync status (time and optional error message).
     */
    public function set_profile_sync_status(string $place_id, ?string $error = null): bool
    {
        global $wpdb;
        $place_id = sanitize_text_field($place_id);
        $data = [
            'last_error' => $error ? wp_kses_post($error) : null,
            'updated_at' => current_time('mysql'),
        ];
        // Only a successful sync counts: a failed one must not start the monthly wait.
        if (!$error) {
            $data['last_sync'] = current_time('mysql');
        }
        $formats = array_fill(0, count($data), '%s');
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- array-based $wpdb->update(), not raw SQL.
        $res = $wpdb->update($this->profiles_table, $data, ['place_id' => $place_id], $formats, ['%s']);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $res !== false;
    }
}
