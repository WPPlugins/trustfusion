<?php
if (!defined('ABSPATH')) {
    exit;
}

/** @var array  $reviews  Rows from TrustFusion_Free_Repository::get_reviews() */
/** @var string $place    Place ID */
/** @var int    $limit    Review count */
/** @var array  $atts     Shortcode attributes (uses `photo`) */

// Only ever include()d from TrustFusion_Free_Shortcode::render() — locals aren't reachable elsewhere, so PrefixAllGlobals doesn't apply.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

if (!function_exists('trustfusion_business_logo_url')) {
    require_once dirname(__DIR__) . '/includes/helpers.php';
}

if (!isset($show)) {
    $show = trustfusion_resolve_display([]);
}

$profile = null;
if (class_exists('TrustFusion_Free_Repository') && !empty($place)) {
    $repo    = new TrustFusion_Free_Repository();
    $profile = $repo->get_profile($place);
}

// Schema.org JSON-LD — reflects only visible (non-hidden) reviews
if (!empty($schema_rating) && !empty($schema_count)):
    $schema = [
        '@context'        => 'https://schema.org',
        '@type'           => 'LocalBusiness',
        'name'            => $profile['name'] ?? '',
        'aggregateRating' => [
            '@type'       => 'AggregateRating',
            'ratingValue' => number_format((float) $schema_rating, 1),
            'reviewCount' => (int) $schema_count,
            'bestRating'  => '5',
            'worstRating' => '1',
        ],
    ];
    echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_UNICODE) . '</script>' . "\n";
endif;

$uid = 'tf-inline-' . substr(md5($place . $limit), 0, 8);

// Company logo: shortcode photo="https://…", else the logo chosen on the Overview page / site logo (see trustfusion_business_logo_url()); the trustfusion_profile_photo filter can override. Last resort is the business's first letter.
$photo = esc_url_raw((string) ($atts['photo'] ?? ''));
if (!$photo) {
    $photo = trustfusion_business_logo_url((string) $place);
}
$photo = apply_filters('trustfusion_profile_photo', $photo, $profile, $place);

$google_svg = '<svg viewBox="0 0 24 24" width="%1$d" height="%1$d" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/><path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/><path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/><path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/></svg>';
$allowed_svg = [
    'svg'  => ['viewbox' => true, 'width' => true, 'height' => true, 'xmlns' => true, 'aria-hidden' => true],
    'path' => ['d' => true, 'fill' => true],
];
?>
<div class="tf-wrap tf-layout-carousel-inline-option-main" id="<?php echo esc_attr($uid); ?>">

    <?php if ($profile && $show['header']):
        $_pid       = $profile['place_id'] ?? $place ?? '';
        $_write_url = $_pid ? 'https://search.google.com/local/writereview?placeid=' . rawurlencode($_pid) : '';
        $_name      = (string) ($profile['name'] ?? '');
    ?>
        <div class="tf-inline-profile">
            <?php if ($photo): ?>
                <img class="tf-inline-photo" src="<?php echo esc_url($photo); ?>" alt="<?php echo esc_attr($_name); ?>" loading="lazy">
            <?php else: ?>
                <div class="tf-inline-photo tf-inline-photo-placeholder"><?php echo esc_html(mb_substr($_name ?: 'G', 0, 1)); ?></div>
            <?php endif; ?>
            <div class="tf-inline-name"><?php echo wp_kses(trustfusion_linked_name($_name, trustfusion_place_reviews_url($profile, (string) $_pid)), ['a'=>['class'=>[],'href'=>[],'target'=>[],'rel'=>[]]]); ?></div>
            <?php if ($show['rating'] && !empty($schema_rating)): ?>
                <div class="tf-inline-rating">
                    <span class="tf-rating-num"><?php echo esc_html(number_format_i18n((float) $schema_rating, 1)); ?></span>
                    <span class="tf-stars" aria-hidden="true"><?php echo esc_html(str_repeat('★', (int) round((float) $schema_rating))); ?></span>
                </div>
                <?php if (!empty($schema_count)): ?>
                    <div class="tf-inline-count"><?php
                        /* translators: %d: number of Google reviews. */
                        printf(esc_html__('Based on %d reviews', 'trustfusion'), (int) $schema_count);
                    ?></div>
                <?php endif; ?>
            <?php endif; ?>
            <?php if (!empty($show['powered_by'])): ?>
            <div class="tf-inline-powered"><?php esc_html_e('powered by', 'trustfusion'); ?>
                <span class="tf-google-word" aria-label="Google"><span>G</span><span>o</span><span>o</span><span>g</span><span>l</span><span>e</span></span>
            </div>
            <?php endif; ?>
            <?php if ($show['review_button'] && $_write_url): ?>
                <a href="<?php echo esc_url($_write_url); ?>" target="_blank" rel="noopener" class="tf-inline-review-btn">
                    <span class="tf-inline-btn-text"><?php esc_html_e('Review us on', 'trustfusion'); ?></span>
                    <?php echo wp_kses(sprintf($google_svg, 18), $allowed_svg); ?>
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="tf-inline-main">
    <?php if (empty($reviews)): ?>
        <div class="tf-empty"><?php esc_html_e('No reviews available at the moment.', 'trustfusion'); ?></div>
    <?php else: ?>
        <div class="tf-carousel-outer">
            <button class="tf-carousel-btn tf-carousel-prev" aria-label="<?php esc_attr_e('Previous', 'trustfusion'); ?>"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg></button>
            <div class="tf-carousel-wrapper">
                <div class="tf-carousel-track">
                    <?php foreach ($reviews as $r): ?>
                        <div class="tf-card tf-carousel-slide tf-inline-card">
                            <div class="tf-card-google-badge" aria-label="Google Review"><?php echo wp_kses(sprintf($google_svg, 13), $allowed_svg); ?></div>
                            <div class="tf-card-head">
                                <?php if (!empty($r['profile_photo_url'])): ?>
                                    <img class="tf-avatar"
                                         src="<?php echo esc_url($r['profile_photo_url']); ?>"
                                         alt="<?php echo esc_attr($r['author_name'] ?? ''); ?>"
                                         loading="lazy">
                                <?php else: ?>
                                    <div class="tf-avatar tf-avatar-placeholder">
                                        <?php echo esc_html(mb_substr($r['author_name'] ?? 'A', 0, 1)); ?>
                                    </div>
                                <?php endif; ?>
                                <div class="tf-author">
                                    <strong><?php echo wp_kses(trustfusion_author_name_html($r), ['a'=>['class'=>[],'href'=>[],'target'=>[],'rel'=>[]]]); ?></strong>
                                    <?php if (!$show['date']): ?>
<?php elseif (!empty($r['relative_time'])): ?>
                                        <span class="tf-time"><?php echo esc_html($r['relative_time']); ?></span>
                                    <?php elseif (!empty($r['created_at'])): ?>
                                        <span class="tf-time"><?php echo esc_html(date_i18n(get_option('date_format'), strtotime($r['created_at']))); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="tf-rating" aria-label="<?php echo esc_attr((int) ($r['rating'] ?? 0)); ?> out of 5">
                                <?php
                                $stars = max(0, min(5, (int) ($r['rating'] ?? 0)));
                                echo wp_kses(str_repeat('<span class="tf-star tf-star-filled">★</span>', $stars), ['span' => ['class' => []]]);
                                echo wp_kses(str_repeat('<span class="tf-star tf-star-empty">☆</span>', 5 - $stars), ['span' => ['class' => []]]);
                                ?>
                            </div>

                            <?php if (!empty($r['text'])): ?>
                                <?php /* Full text, scrolls vertically inside the card — no "Read more" needed. */ ?>
                                <div class="tf-text tf-inline-text" tabindex="0"><?php echo wp_kses_post(nl2br(esc_html($r['text']))); ?></div>
                            <?php endif; ?>
                            <?php if (current_user_can('manage_options') && !empty($r['review_id'])): ?>
                                <button class="tf-hide-btn"
                                        data-review-id="<?php echo esc_attr($r['review_id']); ?>"
                                        data-place-id="<?php echo esc_attr($r['place_id'] ?? $place); ?>">
                                    <?php esc_html_e('Hide review', 'trustfusion'); ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <button class="tf-carousel-btn tf-carousel-next" aria-label="<?php esc_attr_e('Next', 'trustfusion'); ?>"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg></button>
            <div class="tf-carousel-dots" aria-hidden="true"></div>
        </div>
    <?php endif; ?>
    </div>

</div>
<?php
// Slide behaviour comes from the shared initCarousels() in assets/js/trustfusion-frontend.js.
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
