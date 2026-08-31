<?php
/**
 * TrustFusion - Helper Functions
 *
 * @package TrustFusion
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Sanitize a review row for DB insertion.
 *
 * @param array $review
 * @return array
 */
function trustfusion_sanitize_review(array $review): array
{
    $out = [
        'place_id'          => isset($review['place_id'])          ? sanitize_text_field($review['place_id'])          : '',
        'review_id'         => isset($review['review_id'])         ? sanitize_text_field($review['review_id'])         : '',
        'author_name'       => isset($review['author_name'])       ? sanitize_text_field($review['author_name'])       : '',
        'rating'            => isset($review['rating'])            ? (int) $review['rating']                           : 0,
        'text'              => isset($review['text'])              ? sanitize_textarea_field($review['text'])           : '',
        'relative_time'     => isset($review['relative_time'])     ? sanitize_text_field($review['relative_time'])     : null,
        'profile_photo_url' => isset($review['profile_photo_url']) ? esc_url_raw($review['profile_photo_url'])         : null,
        'created_at'        => isset($review['created_at'])        ? sanitize_text_field($review['created_at'])        : current_time('mysql'),
        'updated_at'        => isset($review['updated_at'])        ? sanitize_text_field($review['updated_at'])        : current_time('mysql'),
    ];

    $out['rating'] = max(0, min(5, $out['rating']));

    return $out;
}

/**
 * Render review text with a "Read more" toggle after 100 words.
 */
function trustfusion_review_text(string $text, int $word_limit = 100): string
{
    $text  = wp_kses_post($text);
    $plain = wp_strip_all_tags($text);
    if (str_word_count($plain) <= $word_limit) {
        return '<div class="tf-text">' . $text . '</div>';
    }
    $short = wp_trim_words($plain, $word_limit, '');
    return '<div class="tf-text">'
        . '<span class="tf-text-short">' . esc_html($short)
        . '… <button type="button" class="tf-read-more-btn">' . esc_html__('Read more', 'trustfusion') . '</button></span>'
        . '<span class="tf-text-full" hidden>' . $text
        . ' <button type="button" class="tf-read-less-btn">' . esc_html__('Show less', 'trustfusion') . '</button></span>'
        . '</div>';
}

/**
 * Review IDs manually hidden by the admin. Bypasses the object cache so a
 * hide/show AJAX call is reflected immediately, even with a persistent cache.
 * @return string[]
 */
function trustfusion_hidden_review_ids(): array
{
    wp_cache_delete('trustfusion_hidden_reviews', 'options');
    return (array) get_option('trustfusion_hidden_reviews', []);
}

/**
 * Purge common full-page cache plugins after a sync, so stale reviews don't
 * linger past the cache's own TTL. Full-site flush only — sync is infrequent
 * enough that targeting specific pages isn't worth the complexity. Each
 * branch is a no-op if that plugin isn't installed.
 */
function trustfusion_purge_page_cache(): void
{
    if (function_exists('rocket_clean_domain')) {
        rocket_clean_domain(); // WP Rocket
    }
    if (function_exists('wp_cache_clear_cache')) {
        wp_cache_clear_cache(); // WP Super Cache
    }
    if (function_exists('w3tc_flush_all')) {
        w3tc_flush_all(); // W3 Total Cache
    }
    if (has_action('litespeed_purge_all')) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- litespeed_purge_all is LiteSpeed Cache's own hook name (third-party plugin), not one this plugin defines.
        do_action('litespeed_purge_all'); // LiteSpeed Cache
    }
    if (function_exists('sg_cachepress_purge_cache')) {
        sg_cachepress_purge_cache(); // SiteGround SG Optimizer
    }
    if (class_exists('WpeCommon')) {
        if (method_exists('WpeCommon', 'purge_memcached')) {
            WpeCommon::purge_memcached(); // WP Engine
        }
        if (method_exists('WpeCommon', 'purge_varnish_cache')) {
            WpeCommon::purge_varnish_cache();
        }
    }

    // Generic escape hatch for anything else (Cloudflare purge via a
    // site-specific integration, custom Nginx/Varnish setups, etc.).
    do_action('trustfusion_cache_purged');
}
add_action('trustfusion_reviews_synced', 'trustfusion_purge_page_cache');
