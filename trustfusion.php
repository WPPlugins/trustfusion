<?php
/**
 * Plugin Name:       TrustFusion — Show Reviews from Google Business Profile
 * Plugin URI:        https://reviews.webcitylab.com
 * Description:       Show Google reviews on WordPress with grid, list, carousel and slider layouts, JSON-LD review schema and multi-location support. No API key needed.
 * Version:           2.2.0
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Forkan Hossain
 * Author URI:        https://github.com/forkanhossain
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       trustfusion
 * Domain Path:       /languages/
 *
 * @package TrustFusion
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once plugin_dir_path(__FILE__) . 'trustfusion-config.php';

require_once TRUSTFUSION_PATH . 'includes/helpers.php';
require_once TRUSTFUSION_PATH . 'includes/class-trustfusion-activator.php';
if (file_exists(TRUSTFUSION_PATH . 'includes/class-trustfusion-deactivator.php')) {
    require_once TRUSTFUSION_PATH . 'includes/class-trustfusion-deactivator.php';
}
require_once TRUSTFUSION_PATH . 'includes/class-trustfusion-repository.php';
require_once TRUSTFUSION_PATH . 'includes/class-trustfusion-api-client.php';
require_once TRUSTFUSION_PATH . 'includes/class-trustfusion-shortcode.php';
require_once TRUSTFUSION_PATH . 'includes/class-trustfusion-cron.php';

register_activation_hook(__FILE__, function () {
    TrustFusion_Free_Activator::activate();
});
if (class_exists('TrustFusion_Free_Deactivator')) {
    register_deactivation_hook(__FILE__, function () {
        TrustFusion_Free_Deactivator::deactivate();
    });
}

// Upgrades existing installs to the latest DB schema; no-ops if nothing changed.
add_action('plugins_loaded', ['TrustFusion_Free_Activator', 'maybe_upgrade_schema']);

add_action('init', ['TrustFusion_Free_Shortcode', 'register']);
add_action('plugins_loaded', ['TrustFusion_Free_Cron', 'register']);

/**
 * Running Free alongside TrustFusion Pro on the same site isn't supported —
 * Pro is a full standalone superset, not an add-on, so there's nothing Free
 * contributes once Pro is active. Pro always wins: if both are active, Free
 * deactivates itself and leaves a notice explaining why, rather than the two
 * silently fighting over the same admin menu, options, and DB tables.
 */
add_action('admin_init', function () {
    if (!function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    if (!is_plugin_active('trustfusion-pro/trustfusion.php')) {
        return;
    }
    deactivate_plugins(plugin_basename(__FILE__));
    set_transient('trustfusion_free_auto_deactivated', 1, MINUTE_IN_SECONDS);
    unset($_GET['activate']); // suppress WP's own "Plugin activated" notice on this request
});

add_action('admin_notices', function () {
    if (!get_transient('trustfusion_free_auto_deactivated')) {
        return;
    }
    delete_transient('trustfusion_free_auto_deactivated');
    ?>
    <div class="notice notice-warning is-dismissible">
        <p><?php esc_html_e('TrustFusion (Free) was automatically deactivated because TrustFusion Pro is already active on this site — the two aren\'t meant to run together. Your connected businesses and reviews are untouched; manage them from TrustFusion Pro\'s "My Businesses" page instead.', 'trustfusion'); ?></p>
    </div>
    <?php
});

/**
 * Admin assets — TrustFusion pages, plus plugins.php (delete-confirmation dialog).
 */
add_action('admin_enqueue_scripts', function (string $hook): void {
    $on_trustfusion = strpos($hook, 'trustfusion') !== false;
    $on_plugins     = ($hook === 'plugins.php');

    if (!$on_trustfusion && !$on_plugins) {
        return;
    }

    if ($on_trustfusion) {
        wp_enqueue_media();
        wp_enqueue_style('trustfusion-admin', TRUSTFUSION_URL . 'assets/css/admin-style.css', [], TRUSTFUSION_VERSION);
    }

    wp_enqueue_script('trustfusion-admin', TRUSTFUSION_URL . 'assets/js/admin-script.js', ['jquery'], TRUSTFUSION_VERSION, true);
    wp_localize_script('trustfusion-admin', 'trustfusionAdmin', [
        'ajaxurl'           => admin_url('admin-ajax.php'),
        'nonce'             => wp_create_nonce('trustfusion_delete_pref'),
        'plugin'            => plugin_basename(__FILE__),
        'toggleReviewNonce' => wp_create_nonce('trustfusion_toggle_hidden_review'),
        'searchPlacesNonce' => wp_create_nonce('trustfusion_search_places'),
        'connectPlaceNonce' => wp_create_nonce('trustfusion_connect_place'),
        'i18n'              => [
            'copied'          => __('Copied!', 'trustfusion'),
            'noResults'       => __('No results found. Try a more specific name or address.', 'trustfusion'),
            'connecting'      => __('Connecting…', 'trustfusion'),
            'connectFailed'   => __('Connection failed. Please try again.', 'trustfusion'),
            'requestFailed'   => __('Request failed. Please try again.', 'trustfusion'),
            'requestTimedOut' => __('Request timed out. Please try again.', 'trustfusion'),
            'enterPlaceId'    => __('Please enter a Place ID.', 'trustfusion'),
            'connect'         => __('Connect', 'trustfusion'),
            'chooseLogo'      => __('Choose business logo', 'trustfusion'),
            'useLogo'         => __('Use as logo', 'trustfusion'),
            'checkPlaceId'    => __('Connection failed. Check the Place ID and try again.', 'trustfusion'),
        ],
    ]);
});

/**
 * Save a business logo (Overview page). Runs on admin_init, before the admin
 * header is printed, so the redirect afterwards doesn't hit "headers already sent".
 */
add_action('admin_init', function (): void {
    if (!isset($_POST['trustfusion_save_logo']) || !current_user_can('manage_options')) {
        return;
    }
    check_admin_referer('trustfusion_save_logo');

    $pid   = sanitize_text_field(wp_unslash($_POST['trustfusion_place_id'] ?? ''));
    $att   = absint($_POST['trustfusion_logo_id'] ?? 0);
    $logos = (array) get_option('trustfusion_business_logos', []);
    if ($pid) {
        if ($att && wp_attachment_is_image($att)) {
            $logos[$pid] = $att;
        } else {
            unset($logos[$pid]);
        }
        update_option('trustfusion_business_logos', $logos, false);
        trustfusion_purge_page_cache();
    }
    wp_safe_redirect(admin_url('admin.php?page=trustfusion_overview'));
    exit;
});

/**
 * AJAX — save delete-data preference before WordPress uninstalls the plugin.
 */
add_action('wp_ajax_trustfusion_set_delete_pref', function (): void {
    check_ajax_referer('trustfusion_delete_pref', 'nonce');
    if (!current_user_can('delete_plugins')) {
        wp_send_json_error('Unauthorized');
    }
    $remove = !empty($_POST['remove_data']) && $_POST['remove_data'] === '1';
    update_option('trustfusion_remove_data_on_uninstall', (int) $remove, false);
    wp_send_json_success();
});

add_action('admin_menu', function () {
    add_menu_page(
        __('TrustFusion', 'trustfusion'),
        'TrustFusion',
        'manage_options',
        'trustfusion_overview',
        function () {
            require_once TRUSTFUSION_PATH . 'includes/admin-pages/admin-overview.php';
        },
        'dashicons-star-filled',
        58
    );

    add_submenu_page(
        'trustfusion_overview',
        __('Add New', 'trustfusion'),
        __('Add New', 'trustfusion'),
        'manage_options',
        'trustfusion_add_new',
        function () {
            require_once TRUSTFUSION_PATH . 'includes/admin-pages/admin-add-new.php';
        }
    );

    add_submenu_page(
        'trustfusion_overview',
        __('Manage Reviews', 'trustfusion'),
        __('Manage Reviews', 'trustfusion'),
        'manage_options',
        'trustfusion_manage_reviews',
        function () {
            require_once TRUSTFUSION_PATH . 'includes/admin-pages/admin-manage-reviews.php';
        }
    );

    add_submenu_page(
        'trustfusion_overview',
        __('Settings', 'trustfusion'),
        __('Settings', 'trustfusion'),
        'manage_options',
        'trustfusion_settings',
        function () {
            require_once TRUSTFUSION_PATH . 'includes/admin-pages/admin-settings.php';
        }
    );
});

/**
 * AJAX — toggle a review's hidden state.
 */
add_action('wp_ajax_trustfusion_toggle_hidden_review', function (): void {
    check_ajax_referer('trustfusion_toggle_hidden_review', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    $review_id = sanitize_text_field(wp_unslash($_POST['review_id'] ?? ''));
    $place_id  = sanitize_text_field(wp_unslash($_POST['place_id']  ?? ''));

    if (!$review_id) {
        wp_send_json_error('Missing review_id');
    }

    $hidden     = (array) get_option('trustfusion_hidden_reviews', []);
    $was_hidden = in_array($review_id, $hidden, true);

    if ($was_hidden) {
        $hidden = array_values(array_diff($hidden, [$review_id]));
        $action = 'shown';
    } else {
        $hidden[] = $review_id;
        $action   = 'hidden';
    }
    update_option('trustfusion_hidden_reviews', $hidden, false);
    wp_cache_delete('trustfusion_hidden_reviews', 'options');

    $avg_rating = 0;
    $count      = 0;
    if ($place_id) {
        $repo  = new TrustFusion_Free_Repository();
        $stats = $repo->get_visible_review_stats($place_id, $hidden);
        $avg_rating = $stats['avg_rating'];
        $count      = $stats['count'];
    }

    wp_send_json_success([
        'action'     => $action,
        'review_id'  => $review_id,
        'place_id'   => $place_id,
        'avg_rating' => round($avg_rating, 1),
        'count'      => $count,
    ]);
});

/**
 * AJAX — business search (Add New page search box).
 */
add_action('wp_ajax_trustfusion_search_places', function (): void {
    check_ajax_referer('trustfusion_search_places', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    $q       = sanitize_text_field(wp_unslash($_POST['q'] ?? ''));
    $api_key = trim((string) get_option('trustfusion_places_api_key', ''));

    if (!$q) {
        wp_send_json_error('Empty query.');
    }

    $api = new TrustFusion_Free_API_Client();

    if ($api_key) {
        $result = $api->places_text_search($q, $api_key);
        if (!empty($result['error'])) {
            wp_send_json_error($result['error']);
        }
        wp_send_json_success($result['places']);
    } else {
        $result = $api->relay_search($q);
        if (!empty($result['error'])) {
            wp_send_json_error(__('Business search is currently unavailable. Please add your Google Maps API key in TrustFusion → Settings.', 'trustfusion'));
        } else {
            wp_send_json_success($result['places'] ?? []);
        }
    }
});

/**
 * AJAX — connect a business and fetch its initial reviews.
 */
add_action('wp_ajax_trustfusion_connect_place', function (): void {
    check_ajax_referer('trustfusion_connect_place', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized'], 403);
    }

    $place_id = sanitize_text_field(wp_unslash($_POST['place_id'] ?? ''));
    $name     = sanitize_text_field(wp_unslash($_POST['name']     ?? ''));
    $address  = sanitize_text_field(wp_unslash($_POST['address']  ?? ''));
    $rating   = isset($_POST['rating']) ? (float) sanitize_text_field(wp_unslash($_POST['rating'])) : 0.0;
    $total    = isset($_POST['total'])  ? (int)   sanitize_text_field(wp_unslash($_POST['total']))  : 0;
    $api_key  = trim((string) get_option('trustfusion_places_api_key', ''));

    if (!$place_id) {
        wp_send_json_error(['message' => __('No business selected.', 'trustfusion')]);
    }

    $repo = new TrustFusion_Free_Repository();

    $repo->upsert_profile([
        'place_id'           => $place_id,
        'name'               => $name,
        'formatted_address'  => $address,
        'rating'             => $rating ?: null,
        'user_ratings_total' => $total,
        'connected'          => 1,
    ]);
    update_option('trustfusion_active_place_id',      $place_id, false);
    update_option('trustfusion_google_maps_place_id', $place_id, false);

    $reviews_count = 0;
    $sync_error    = '';

    // @ — some hosts disable set_time_limit(); this fetch can be slow on scrape fallback.
    // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
    @set_time_limit(120);
    $api = new TrustFusion_Free_API_Client();
    $cap = TrustFusion_Free_API_Client::REQUEST_CAP;

    $res = $api_key
        ? $api->maps_fetch_all($place_id, $api_key, $cap)
        : $api->relay_fetch_all($place_id, $cap);

    if (!empty($res['error'])) {
        $sync_error = (string) $res['error'];
        $repo->set_profile_sync_status($place_id, $sync_error);
    } else {
        foreach (array_slice($res['reviews'] ?? [], 0, $cap) as $rev) {
            $repo->upsert_review($api->map_places_review_to_row($place_id, $rev));
            $reviews_count++;
        }
        $update = [
            'place_id'           => $place_id,
            'name'               => $res['name']    ?: $name,
            'formatted_address'  => $res['address'] ?: $address,
            'rating'             => (float) ($res['rating'] ?: $rating),
            'user_ratings_total' => (int)   ($res['total']  ?: $total),
            'connected'          => 1,
        ];
        if (!empty($res['url'])) {
            $update['google_url'] = $res['url'];
        }
        $repo->upsert_profile($update);
        $repo->set_profile_sync_status($place_id, null);
        do_action('trustfusion_reviews_synced');
    }

    wp_send_json_success([
        'reviews'  => $reviews_count,
        'error'    => $sync_error,
        'redirect' => admin_url('admin.php?page=trustfusion_overview'),
    ]);
});
