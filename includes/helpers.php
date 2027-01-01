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
        'author_url'        => isset($review['author_url'])        ? esc_url_raw($review['author_url'])                : null,
        'created_at'        => isset($review['created_at'])        ? sanitize_text_field($review['created_at'])        : current_time('mysql'),
        'updated_at'        => isset($review['updated_at'])        ? sanitize_text_field($review['updated_at'])        : current_time('mysql'),
    ];

    $out['published_at'] = !empty($review['published_at']) ? sanitize_text_field($review['published_at']) : null;

    $out['rating'] = max(0, min(5, $out['rating']));

    return $out;
}

/**
 * Age of a review, worked out now so it does not freeze at the last sync.
 * Falls back to Google's text for reviews synced before publish times were stored.
 */
function trustfusion_review_date(array $r): string
{
    $time = !empty($r['published_at']) ? strtotime($r['published_at'] . ' UTC') : 0;
    if ($time) {
        /* translators: %s: time span, for example "2 months". */
        return sprintf(__('%s ago', 'trustfusion'), human_time_diff($time, time()));
    }
    if (!empty($r['relative_time'])) {
        return (string) $r['relative_time'];
    }
    return !empty($r['created_at']) ? date_i18n(get_option('date_format'), strtotime($r['created_at'])) : '';
}

/**
 * Google Maps page for a business: the stored Google URL, else a place_id link.
 */
function trustfusion_place_maps_url($profile, string $place_id = ''): string
{
    if (is_array($profile) && !empty($profile['google_url'])) {
        return (string) $profile['google_url'];
    }
    $pid = is_array($profile) && !empty($profile['place_id']) ? (string) $profile['place_id'] : $place_id;
    return $pid ? 'https://www.google.com/maps/place/?q=place_id:' . rawurlencode($pid) : '';
}

/**
 * Google's public reviews page for a business (lists its reviews and lets visitors read them).
 */
function trustfusion_place_reviews_url($profile, string $place_id = ''): string
{
    $pid = is_array($profile) && !empty($profile['place_id']) ? (string) $profile['place_id'] : $place_id;
    return $pid ? 'https://search.google.com/local/reviews?placeid=' . rawurlencode($pid) : '';
}

/**
 * Wrap a name in a new-tab link when a URL is given; otherwise return it escaped.
 */
function trustfusion_linked_name(string $name, string $url): string
{
    if ($url === '') {
        return esc_html($name);
    }
    return '<a class="tf-name-link" href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html($name) . '</a>';
}

/**
 * Reviewer name linked to their own Google profile, else to the business's Google reviews page.
 */
function trustfusion_author_name_html(array $r): string
{
    $name = (string) ($r['author_name'] ?? '');
    if ($name === '') {
        $name = __('Anonymous', 'trustfusion');
    }
    $url = !empty($r['author_url']) ? (string) $r['author_url'] : trustfusion_place_reviews_url(null, (string) ($r['place_id'] ?? ''));
    return trustfusion_linked_name($name, $url);
}

/**
 * Render review text with a "Read more" toggle after 100 words, or — with
 * $scroll — the full text in a fixed-height box that scrolls vertically.
 */
function trustfusion_review_text(string $text, int $word_limit = 100, bool $scroll = false): string
{
    if ($scroll) {
        return '<div class="tf-text tf-inline-text" tabindex="0">' . wp_kses_post(nl2br(esc_html($text))) . '</div>';
    }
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

/**
 * Logo/photo URL for a connected business.
 *
 * Google's review sync carries no business logo, so it's chosen per business
 * on the Overview page (stored as place_id => attachment ID). Falls back to
 * the site's own logo, then the site icon; '' when none exist.
 */
function trustfusion_business_logo_url(string $place_id, int $size = 128): string
{
    $logos = (array) get_option('trustfusion_business_logos', []);
    $id    = (int) ($logos[$place_id] ?? 0);
    if (!$id) {
        $id = (int) get_theme_mod('custom_logo');
    }
    if ($id) {
        $url = wp_get_attachment_image_url($id, [$size, $size]);
        if ($url) {
            return $url;
        }
    }
    return (string) get_site_icon_url($size);
}


/**
 * Every layout the shortcode accepts: slug => [label, plain-language description].
 * Single source of truth for the settings page and the Overview shortcode builder.
 *
 * @return array<string,array{0:string,1:string}>
 */
function trustfusion_layout_options(): array
{
    return [
        'grid'                        => [__('Grid', 'trustfusion'), __('Review cards in a responsive grid. Long reviews have a "Read more" link.', 'trustfusion')],
        'grid-scroll-excerpt'         => [__('Grid – Scroll Excerpt', 'trustfusion'), __('Same grid, but each review scrolls inside its card instead of "Read more".', 'trustfusion')],
        'list'                        => [__('List', 'trustfusion'), __('One review per row, stacked. Long reviews have a "Read more" link.', 'trustfusion')],
        'list-scroll-excerpt'         => [__('List – Scroll Excerpt', 'trustfusion'), __('Same list, but each review scrolls inside its row instead of "Read more".', 'trustfusion')],
        'carousel'                    => [__('Carousel', 'trustfusion'), __('Full-width slider with a business header on top. Drag or use the arrows. Reviews scroll inside each card.', 'trustfusion')],
        'carousel-inline-option-main' => [__('Carousel – Inline', 'trustfusion'), __('Slider with the business logo, rating and review button to the left of the cards.', 'trustfusion')],
    ];
}


/**
 * Show/hide switches for the business header and review cards:
 * key => [label, default]. Each has a global option (trustfusion_show_<key>) and a
 * shortcode attribute (show_<key>="yes|no") that overrides it.
 *
 * @return array<string,array{0:string,1:bool}>
 */
function trustfusion_display_options(): array
{
    return [
        'header'        => [__('Business header', 'trustfusion'), true],
        'rating'        => [__('Rating and review count', 'trustfusion'), true],
        'address'       => [__('Company address', 'trustfusion'), true],
        'view_button'   => [__('"View on Google" button', 'trustfusion'), true],
        'review_button' => [__('"Write a Review" button', 'trustfusion'), true],
        'date'          => [__('Review date', 'trustfusion'), true],
        'powered_by'    => [__('"Powered by Google" text', 'trustfusion'), true],
    ];
}

/**
 * Resolve the show/hide switches for one shortcode: attribute first, then the global option.
 *
 * @param array $atts Shortcode attributes (show_header, show_rating, …).
 * @return array<string,bool>
 */
function trustfusion_resolve_display(array $atts): array
{
    $out = [];
    foreach (trustfusion_display_options() as $key => $opt) {
        $out[$key] = (bool) get_option('trustfusion_show_' . $key, $opt[1] ? 1 : 0);
        $raw = isset($atts['show_' . $key]) ? strtolower(trim((string) $atts['show_' . $key])) : '';
        if (in_array($raw, ['no', 'false', '0', 'off', 'hide'], true)) {
            $out[$key] = false;
        } elseif (in_array($raw, ['yes', 'true', '1', 'on', 'show'], true)) {
            $out[$key] = true;
        }
    }
    return $out;
}
