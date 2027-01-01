<?php
if (!defined('ABSPATH')) {
    exit;
}

/** @var array  $reviews        — merged reviews from all locations */
/** @var array  $profiles_data  — profile rows, first = HQ */
/** @var string $place          — primary place_id */
/** @var string $layout         — 'grid' | 'list' | 'carousel' */
/** @var int    $limit          — max reviews to display */

// Only ever include()d from TrustFusion_Free_Shortcode::render() — locals aren't reachable elsewhere, so PrefixAllGlobals doesn't apply.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

if (!function_exists('trustfusion_review_text')) {
    require_once dirname(__DIR__) . '/includes/helpers.php';
}

$hq      = $profiles_data[0] ?? [];
$branches = array_slice($profiles_data, 1);

// Aggregate from visible (non-hidden) reviews only — uses schema_stats_map passed by shortcode
$rating_sum    = 0;
$rating_weight = 0;
foreach ($profiles_data as $p) {
    $pid   = $p['place_id'] ?? '';
    $stats = $schema_stats_map[$pid] ?? ['avg_rating' => 0, 'count' => 0];
    if ($stats['count'] > 0) {
        $rating_sum    += (float) $stats['avg_rating'] * (int) $stats['count'];
        $rating_weight += (int) $stats['count'];
    }
}
$avg_rating    = $rating_weight > 0 ? round($rating_sum / $rating_weight, 1) : 0;
$filled        = (int) round($avg_rating);
$total_visible = $rating_weight; // total visible reviews across all locations
$total_stored  = count($reviews); // visible reviews in the current display slice

// Schema.org JSON-LD — one LocalBusiness per location using visible-reviews stats
foreach ($profiles_data as $p) {
    $pid   = $p['place_id'] ?? '';
    $stats = $schema_stats_map[$pid] ?? ['avg_rating' => 0, 'count' => 0];
    if (empty($stats['avg_rating']) || empty($stats['count'])) continue;
    $schema = [
        '@context'        => 'https://schema.org',
        '@type'           => 'LocalBusiness',
        'name'            => $p['name'] ?? '',
        'aggregateRating' => [
            '@type'       => 'AggregateRating',
            'ratingValue' => number_format((float) $stats['avg_rating'], 1),
            'reviewCount' => (int) $stats['count'],
            'bestRating'  => '5',
            'worstRating' => '1',
        ],
    ];
    if (!empty($p['formatted_address'])) {
        $schema['address'] = ['@type' => 'PostalAddress', 'streetAddress' => $p['formatted_address']];
    }
    echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_UNICODE) . '</script>' . "\n";
}
$layout = in_array($layout ?? '', ['grid', 'list', 'carousel'], true) ? $layout : 'grid';
$uid    = 'tf-carousel-' . substr(md5(($place ?? '') . $limit), 0, 8);
?>
<div class="tf-wrap tf-layout-multi tf-layout-<?php echo esc_attr($layout); ?>">

    <!-- ── Company header ──────────────────────────────────────────── -->
    <div class="tf-multi-header">
        <div class="tf-multi-brand">
            <div class="tf-multi-name"><?php echo wp_kses(trustfusion_linked_name((string) ($hq['name'] ?? ''), trustfusion_place_reviews_url($hq, '')), ['a'=>['class'=>[],'href'=>[],'target'=>[],'rel'=>[]]]); ?></div>
            <?php if (!empty($hq['formatted_address'])): ?>
                <div class="tf-multi-hq-addr">
                    <span class="tf-pin">📍</span>
                    <?php echo esc_html($hq['formatted_address']); ?>
                    <span class="tf-hq-badge"><?php esc_html_e('Main Office', 'trustfusion'); ?></span>
                </div>
            <?php endif; ?>
            <?php
                $_hq_pid       = $hq['place_id'] ?? '';
                $_hq_maps_url  = !empty($hq['google_url']) ? $hq['google_url'] : ($_hq_pid ? 'https://www.google.com/maps/place/?q=place_id:' . rawurlencode($_hq_pid) : '');
                $_hq_write_url = $_hq_pid ? 'https://search.google.com/local/writereview?placeid=' . rawurlencode($_hq_pid) : '';
            ?>
            <?php if ($_hq_maps_url || $_hq_write_url): ?>
                <div class="tf-profile-actions tf-multi-actions">
                    <?php if ($_hq_maps_url): ?>
                        <a href="<?php echo esc_url($_hq_maps_url); ?>" target="_blank" rel="noopener" class="tf-action-btn tf-btn-maps">
                            <?php esc_html_e('View on Google', 'trustfusion'); ?> ↗
                        </a>
                    <?php endif; ?>
                    <?php if ($_hq_write_url): ?>
                        <a href="<?php echo esc_url($_hq_write_url); ?>" target="_blank" rel="noopener" class="tf-action-btn tf-btn-review">
                            ✏ <?php esc_html_e('Write a Review', 'trustfusion'); ?>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($avg_rating > 0): ?>
        <div class="tf-multi-agg">
            <div class="tf-multi-stars">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <span class="<?php echo $i <= $filled ? 'tf-star-full' : 'tf-star-empty'; ?>">★</span>
                <?php endfor; ?>
                <strong class="tf-agg-num"><?php echo esc_html(number_format($avg_rating, 1)); ?></strong>
            </div>
            <div class="tf-agg-sub">
                <?php echo esc_html(number_format($total_visible)); ?>
                <?php esc_html_e('reviews across', 'trustfusion'); ?>
                <?php echo count($profiles_data); ?>
                <?php esc_html_e('locations', 'trustfusion'); ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- ── All reviews ─────────────────────────────────────────────── -->
    <div class="tf-multi-reviews">
        <div class="tf-multi-reviews-title">
            <?php
                /* translators: %d: number of visible reviews across all locations. */
                echo esc_html(sprintf(__('All Reviews (%d)', 'trustfusion'), $total_visible));
            ?>
        </div>

        <?php
        // Shared per-review markup — matches review-grid.php/review-list.php/
        // review-carousel.php so the same CSS applies; only the wrapper varies.
        $render_google_badge = '<div class="tf-card-google-badge" aria-label="Google Review"><svg viewBox="0 0 24 24" width="13" height="13" xmlns="http://www.w3.org/2000/svg"><path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/><path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/><path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/><path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/></svg></div>';

        $render_review_body = function ($r) {
            if (isset($r['rating'])) {
                echo '<div class="tf-rating">' . esc_html(str_repeat('★', max(0, min(5, (int) $r['rating'])))) . '</div>';
            }
            if (!empty($r['text'])) {
                echo trustfusion_review_text($r['text']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trustfusion_review_text() runs the text through wp_kses_post()/esc_html() internally, see includes/helpers.php.
            }
            if (current_user_can('manage_options') && !empty($r['review_id'])) {
                echo '<button class="tf-hide-btn" data-review-id="' . esc_attr($r['review_id']) . '" data-place-id="' . esc_attr($r['place_id'] ?? $place) . '">'
                    . esc_html__('Hide review', 'trustfusion') . '</button>';
            }
        };
        ?>

        <?php if (empty($reviews)): ?>
            <div class="tf-empty"><?php esc_html_e('No reviews available yet.', 'trustfusion'); ?></div>

        <?php elseif ($layout === 'list'): ?>
            <div class="tf-list">
                <?php foreach ($reviews as $r): ?>
                    <div class="tf-row">
                        <?php echo $render_google_badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $render_google_badge is a static SVG string hardcoded above in this template, not user input. ?>
                        <div class="tf-row-head">
                            <?php if (!empty($r['profile_photo_url'])): ?>
                                <img class="tf-avatar" src="<?php echo esc_url($r['profile_photo_url']); ?>" alt="">
                            <?php endif; ?>
                            <div class="tf-author">
                                <strong><?php echo wp_kses(trustfusion_author_name_html($r), ['a'=>['class'=>[],'href'=>[],'target'=>[],'rel'=>[]]]); ?></strong>
                                <?php if (trustfusion_review_date($r) !== ''): ?>
                                    <span class="tf-time"><?php echo esc_html(trustfusion_review_date($r)); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if (isset($r['rating'])): ?>
                                <div class="tf-rating"><?php echo esc_html(str_repeat('★', max(0, min(5, (int) $r['rating'])))); ?></div>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($r['text'])): echo trustfusion_review_text($r['text']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trustfusion_review_text() runs the text through wp_kses_post()/esc_html() internally, see includes/helpers.php.
                        endif; ?>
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

        <?php elseif ($layout === 'carousel'): ?>
            <div class="tf-carousel-outer" id="<?php echo esc_attr($uid); ?>">
                <button class="tf-carousel-btn tf-carousel-prev" aria-label="<?php esc_attr_e('Previous', 'trustfusion'); ?>"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg></button>
                <div class="tf-carousel-wrapper">
                    <div class="tf-carousel-track">
                        <?php foreach ($reviews as $r): ?>
                            <div class="tf-card tf-carousel-slide">
                                <?php echo $render_google_badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $render_google_badge is a static SVG string hardcoded above in this template, not user input. ?>
                                <div class="tf-card-head">
                                    <?php if (!empty($r['profile_photo_url'])): ?>
                                        <img class="tf-avatar" src="<?php echo esc_url($r['profile_photo_url']); ?>" alt="" loading="lazy">
                                    <?php else: ?>
                                        <div class="tf-avatar tf-avatar-placeholder"><?php echo esc_html(mb_substr($r['author_name'] ?? 'A', 0, 1)); ?></div>
                                    <?php endif; ?>
                                    <div class="tf-author">
                                        <strong><?php echo wp_kses(trustfusion_author_name_html($r), ['a'=>['class'=>[],'href'=>[],'target'=>[],'rel'=>[]]]); ?></strong>
                                        <?php if (trustfusion_review_date($r) !== ''): ?>
                                            <span class="tf-time"><?php echo esc_html(trustfusion_review_date($r)); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php $render_review_body($r); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <button class="tf-carousel-btn tf-carousel-next" aria-label="<?php esc_attr_e('Next', 'trustfusion'); ?>"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg></button>
                <div class="tf-carousel-dots" aria-hidden="true"></div>
            </div>
            <?php // Carousel behavior is handled by the shared initCarousels() in
            // assets/js/trustfusion-frontend.js (enqueued below), not an inline script. ?>

        <?php else: /* grid */ ?>
            <div class="tf-grid">
                <?php foreach ($reviews as $r): ?>
                    <div class="tf-card">
                        <?php echo $render_google_badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $render_google_badge is a static SVG string hardcoded above in this template, not user input. ?>
                        <div class="tf-card-head">
                            <?php if (!empty($r['profile_photo_url'])): ?>
                                <img class="tf-avatar" src="<?php echo esc_url($r['profile_photo_url']); ?>" alt="" loading="lazy">
                            <?php else: ?>
                                <div class="tf-avatar tf-avatar-placeholder"><?php echo esc_html(mb_substr($r['author_name'] ?? 'A', 0, 1)); ?></div>
                            <?php endif; ?>
                            <div class="tf-author">
                                <strong><?php echo wp_kses(trustfusion_author_name_html($r), ['a'=>['class'=>[],'href'=>[],'target'=>[],'rel'=>[]]]); ?></strong>
                                <?php if (trustfusion_review_date($r) !== ''): ?>
                                    <span class="tf-time"><?php echo esc_html(trustfusion_review_date($r)); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php $render_review_body($r); ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- ── Location list with Write-a-Review links ─────────────────── -->
    <div class="tf-locations-list">
        <div class="tf-locations-title"><?php esc_html_e('Our Locations', 'trustfusion'); ?></div>
        <div class="tf-locations-grid">
            <?php foreach ($profiles_data as $idx => $p):
                $pid        = $p['place_id'] ?? '';
                $paddr      = $p['formatted_address'] ?? '';
                $pstats     = $schema_stats_map[$pid] ?? ['avg_rating' => 0, 'count' => 0];
                $prating    = (float) $pstats['avg_rating'];
                $ptotal     = (int)   $pstats['count'];
                $pfilled    = (int) round($prating);
                $write_url  = $pid ? 'https://search.google.com/local/writereview?placeid=' . rawurlencode($pid) : '';
                $maps_url   = !empty($p['google_url']) ? $p['google_url'] : ($pid ? 'https://www.google.com/maps/place/?q=place_id:' . rawurlencode($pid) : '');
                $is_hq      = ($idx === 0);
            ?>
            <div class="tf-loc-card <?php echo $is_hq ? 'tf-loc-hq' : ''; ?>">
                <div class="tf-loc-top">
                    <span class="tf-loc-pin">📍</span>
                    <div class="tf-loc-info">
                        <?php if ($is_hq): ?>
                            <span class="tf-hq-badge"><?php esc_html_e('Main', 'trustfusion'); ?></span>
                        <?php endif; ?>
                        <?php if ($paddr): ?>
                            <div class="tf-loc-addr"><?php echo esc_html($paddr); ?></div>
                        <?php endif; ?>
                        <?php if ($prating > 0): ?>
                            <div class="tf-loc-rating">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <span class="<?php echo $i <= $pfilled ? 'tf-star-full' : 'tf-star-empty'; ?>" style="font-size:13px">★</span>
                                <?php endfor; ?>
                                <span class="tf-loc-num"><?php echo esc_html(number_format($prating, 1)); ?></span>
                                <span class="tf-loc-total">(<?php echo esc_html(number_format($ptotal)); ?>)</span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="tf-loc-actions">
                    <?php if ($maps_url): ?>
                        <a href="<?php echo esc_url($maps_url); ?>" target="_blank" rel="noopener" class="tf-loc-btn tf-btn-view">
                            <?php esc_html_e('View on Google', 'trustfusion'); ?> ↗
                        </a>
                    <?php endif; ?>
                    <?php if ($write_url): ?>
                        <a href="<?php echo esc_url($write_url); ?>" target="_blank" rel="noopener" class="tf-loc-btn tf-btn-write">
                            ✏ <?php esc_html_e('Write a Review', 'trustfusion'); ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

</div><!-- /.tf-wrap.tf-layout-multi -->
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
