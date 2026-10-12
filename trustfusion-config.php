<?php
/**
 * TrustFusion - Configuration File
 *
 * Constants used across the plugin: version, paths, and DB table names.
 *
 * @package TrustFusion
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('TRUSTFUSION_VERSION')) {
    define('TRUSTFUSION_VERSION', '2.0.9');
}

if (!defined('TRUSTFUSION_PATH')) {
    define('TRUSTFUSION_PATH', plugin_dir_path(__FILE__));
}

if (!defined('TRUSTFUSION_URL')) {
    define('TRUSTFUSION_URL', plugin_dir_url(__FILE__));
}

// The relay service (reviews.webcitylab.com) that fetches Google review data
// when no local Google API key is configured — see "External services" in
// readme.txt. Used unauthenticated; no license key.
if (!defined('TRUSTFUSION_API_BASE')) {
    define('TRUSTFUSION_API_BASE', 'https://reviews.webcitylab.com/wp-json/tf/v1');
}

global $wpdb;

if (!defined('TRUSTFUSION_TABLE_REVIEWS')) {
    define('TRUSTFUSION_TABLE_REVIEWS', $wpdb->prefix . 'trustfusion_reviews');
}

if (!defined('TRUSTFUSION_TABLE_PROFILES')) {
    define('TRUSTFUSION_TABLE_PROFILES', $wpdb->prefix . 'trustfusion_profiles');
}
