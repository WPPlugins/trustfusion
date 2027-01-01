<?php
if (!defined('ABSPATH')) {
    exit;
}

class TrustFusion_Free_Shortcode
{
    /**
     * Safety ceiling for the shortcode's `limit` attribute — guards against a
     * pathological `limit="999999"` triggering an oversized query/render. How
     * many reviews actually exist to display is determined by what was
     * synced from Google, not by this constant.
     */
    const MAX_DISPLAY_LIMIT = 500;

    /**
     * Minimum time between manual "Sync Reviews Now" clicks per business —
     * the only API call the Free plugin ever makes beyond the one-off
     * connect-time fetch (there's no background/automatic sync at all on
     * Free, by design). Matches the relay's own once-a-month-per-IP cache
     * (see TFLSS_API::handle_places_reviews() in tf-license-server), so this
     * is belt-and-suspenders on the client side rather than the thing
     * actually protecting shared relay usage.
     */
    const MANUAL_SYNC_COOLDOWN = 30 * DAY_IN_SECONDS;

    public static function register(): void
    {
        add_shortcode('trustfusion_reviews', [__CLASS__, 'render']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'maybe_enqueue_assets']);
    }

    /**
     * If assets_on_demand=false, load CSS on every page.
     * Otherwise we'll enqueue inside render() only when shortcode is present.
     */
    public static function maybe_enqueue_assets(): void
    {
        $assets_on_demand = (bool) get_option('trustfusion_assets_on_demand', true);
        if ($assets_on_demand) {
            return; // defer to render()
        }
        $assets = plugin_dir_url(dirname(__FILE__)) . 'assets/';
        wp_enqueue_style('trustfusion-frontend', $assets . 'css/trustfusion-frontend.css', [], TRUSTFUSION_VERSION . '.' . (int) @filemtime(TRUSTFUSION_PATH . 'assets/css/trustfusion-frontend.css'));
        wp_enqueue_script('trustfusion-frontend', $assets . 'js/trustfusion-frontend.js', [], TRUSTFUSION_VERSION . '.' . (int) @filemtime(TRUSTFUSION_PATH . 'assets/js/trustfusion-frontend.js'), true);
        if (current_user_can('manage_options')) {
            wp_localize_script('trustfusion-frontend', 'trustfusionFrontend', [
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce'   => wp_create_nonce('trustfusion_toggle_hidden_review'),
            ]);
        }
    }

    /**
     * [trustfusion_reviews layout="grid|list" limit="10" place_id="..."]
     * - Reads from DB only (TrustFusion_Free_Repository)
     * - Uses templates/templates: review-grid.php, review-list.php
     */
    public static function render($atts): string
    {
        $defaults = [
            'layout'   => get_option('trustfusion_default_layout', 'grid'),
            'limit'    => 10,
            'id'       => 0,        // DB profile id  e.g. id="1"
            'place_id' => '',       // raw place_id   e.g. place_id="ChIJ..."
            'ids'      => '',       // merged multi-location e.g. ids="1,2,3"
            'show_header'        => '',  // yes|no — each falls back to the matching Settings option
            'show_rating'        => '',
            'show_address'       => '',
            'show_view_button'   => '',
            'show_review_button' => '',
            'show_date'          => '',
            'show_powered_by'    => '',
            'photo'    => '',       // company photo URL for layout="carousel-inline-option-main"
        ];
        $atts = shortcode_atts($defaults, $atts, 'trustfusion_reviews');

        $requested_layout = sanitize_key($atts['layout']);
        $layout = in_array($requested_layout, array_keys(trustfusion_layout_options()), true) ? $requested_layout : 'grid';

        // Clamp to a sane ceiling — see MAX_DISPLAY_LIMIT docblock above.
        $limit = max(1, min(self::MAX_DISPLAY_LIMIT, (int) $atts['limit']));

        global $wpdb;
        $profiles_table = defined('TRUSTFUSION_TABLE_PROFILES') ? TRUSTFUSION_TABLE_PROFILES : $wpdb->prefix . 'trustfusion_profiles';

        if (!class_exists('TrustFusion_Free_Repository')) {
            return '<div class="tf-notice">Repository not available.</div>';
        }
        $repo = new TrustFusion_Free_Repository();

        // Multi-location merged mode: ids="1,2,3"
        $ids_raw       = sanitize_text_field($atts['ids']);
        $profiles_data = [];  // populated only in multi-location mode
        if ($ids_raw !== '') {
            $db_ids = array_filter(array_map('intval', explode(',', $ids_raw)));
            $places = [];
            foreach ($db_ids as $did) {
                // $profiles_table is a hardcoded table name (constant or $wpdb->prefix.'...'),
                // never user input.
                // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$profiles_table} WHERE id = %d AND connected = 1 LIMIT 1",
                    $did
                ), ARRAY_A);
                // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
                if ($row) {
                    $profiles_data[] = $row;
                    $places[]        = (string) $row['place_id'];
                }
            }
            if (empty($places)) {
                return '<div class="tf-notice">No connected locations found.</div>';
            }
            // Filter hidden reviews from merged list
            $hidden_ids = trustfusion_hidden_review_ids();
            $merged = [];
            foreach ($places as $pid) {
                $merged = array_merge($merged, $repo->get_reviews($pid, 1000, 0));
            }
            if (!empty($hidden_ids)) {
                $merged = array_values(array_filter($merged, fn($r) => !in_array($r['review_id'], $hidden_ids, true)));
            }
            usort($merged, fn($a, $b) => [(string) ($b['published_at'] ?? ''), (int) $b['id']] <=> [(string) ($a['published_at'] ?? ''), (int) $a['id']]);
            $reviews = array_slice($merged, 0, $limit);
            $place   = $places[0];
            // Prefer each business's real Google totals over counting only the reviews stored locally.
            $schema_stats_map = [];
            foreach ($profiles_data as $row) {
                $pid = (string) $row['place_id'];
                $schema_stats_map[$pid] = (!empty($row['rating']) && !empty($row['user_ratings_total']))
                    ? ['avg_rating' => (float) $row['rating'], 'count' => (int) $row['user_ratings_total']]
                    : $repo->get_visible_review_stats($pid, $hidden_ids); // fallback: no Google totals stored yet
            }
            $schema_rating = 0;
            $schema_count  = 0;
        } else {
            // Single location: id param → place_id param → first connected business
            $place = '';
            $db_id = (int) $atts['id'];
            // $profiles_table is a hardcoded table name (constant or $wpdb->prefix.'...'),
            // never user input.
            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
            if ($db_id > 0) {
                $place = (string) $wpdb->get_var($wpdb->prepare(
                    "SELECT place_id FROM {$profiles_table} WHERE id = %d AND connected = 1 LIMIT 1",
                    $db_id
                ));
            }
            if (!$place) {
                $place = sanitize_text_field((string) $atts['place_id']);
            }
            if (!$place) {
                $place = (string) $wpdb->get_var(
                    "SELECT place_id FROM {$profiles_table} WHERE connected = 1 ORDER BY updated_at DESC LIMIT 1"
                );
            }
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
            if (!$place) {
                return '<div class="tf-notice">No location connected.</div>';
            }
            // Filter hidden reviews
            $hidden_ids = trustfusion_hidden_review_ids();
            $all        = $repo->get_reviews($place, 1000, 0);
            if (!empty($hidden_ids)) {
                $all = array_values(array_filter($all, fn($r) => !in_array($r['review_id'], $hidden_ids, true)));
            }
            $reviews = array_slice($all, 0, $limit);
            // Prefer the business's real Google totals over just counting the reviews actually rendered here (which may be fewer, per the shortcode's own `limit` attribute).
            $profile = $repo->get_profile($place);
            if (!empty($profile['rating']) && !empty($profile['user_ratings_total'])) {
                $schema_rating = (float) $profile['rating'];
                $schema_count  = (int) $profile['user_ratings_total'];
            } else {
                // Fallback: no Google totals stored yet (e.g. a fresh manual Place ID).
                $stats         = $repo->get_visible_review_stats($place, $hidden_ids);
                $schema_rating = $stats['avg_rating'];
                $schema_count  = $stats['count'];
            }
            $schema_stats_map = [];
        }

        // On-demand CSS + JS
        if ((bool) get_option('trustfusion_assets_on_demand', true)) {
            $assets = plugin_dir_url(dirname(__FILE__)) . 'assets/';
            wp_enqueue_style('trustfusion-frontend', $assets . 'css/trustfusion-frontend.css', [], TRUSTFUSION_VERSION . '.' . (int) @filemtime(TRUSTFUSION_PATH . 'assets/css/trustfusion-frontend.css'));
            wp_enqueue_script('trustfusion-frontend', $assets . 'js/trustfusion-frontend.js', [], TRUSTFUSION_VERSION . '.' . (int) @filemtime(TRUSTFUSION_PATH . 'assets/js/trustfusion-frontend.js'), true);
            if (current_user_can('manage_options')) {
                wp_localize_script('trustfusion-frontend', 'trustfusionFrontend', [
                    'ajaxurl' => admin_url('admin-ajax.php'),
                    'nonce'   => wp_create_nonce('trustfusion_toggle_hidden_review'),
                ]);
            }
        }

        $show = trustfusion_resolve_display($atts);

        // Render template — multi-location gets its own template
        ob_start();
        $template_name = !empty($profiles_data) ? 'multi' : $layout;
        $template      = plugin_dir_path(__DIR__) . 'templates/review-' . $template_name . '.php';
        if (file_exists($template)) {
            // Shares this method's local scope with the template — see each
            // template's own @var docblock for the variables it expects.
            include $template;
        } else {
            echo '<div class="tf-notice">Template missing.</div>';
        }
        // Flatten line breaks so the_content's wpautop can't inject empty <p> tags between the
        // markup (they add stray gaps inside flex rows when the shortcode sits in a template or post).
        return trim((string) preg_replace('/\s*[\r\n]+\s*/', ' ', (string) ob_get_clean()));
    }
}
