<?php
if (!defined('ABSPATH')) {
    exit;
}
if (!current_user_can('manage_options')) {
    wp_die(esc_html__('Unauthorized', 'trustfusion'));
}

// Only ever require_once'd from an admin_menu callback — locals aren't reachable elsewhere, so PrefixAllGlobals doesn't apply.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$repo     = new TrustFusion_Free_Repository();
$profiles = $repo->get_all_profiles(true);
$hidden   = (array) get_option('trustfusion_hidden_reviews', []);

// Gather all reviews across all connected locations
$all_reviews = [];
foreach ($profiles as $p) {
    $revs = $repo->get_reviews($p['place_id'], 500, 0);
    foreach ($revs as $r) {
        $r['_location_name'] = $p['name'] ?? '';
        $all_reviews[]       = $r;
    }
}
usort($all_reviews, fn($a, $b) => (int) $b['id'] - (int) $a['id']);

$hidden_count = count($hidden);
?>
<div class="wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e('Manage Reviews', 'trustfusion'); ?></h1>
    <hr class="wp-header-end">

    <?php if ($hidden_count > 0): ?>
        <div class="notice notice-warning inline">
            <p><?php
                echo esc_html(sprintf(
                    /* translators: %d: number of currently hidden reviews. */
                    __('%d review(s) currently hidden from display. Hidden reviews are excluded from the star rating and JSON-LD Schema shown in Google Search.', 'trustfusion'),
                    $hidden_count
                ));
            ?></p>
        </div>
    <?php endif; ?>

    <?php if (empty($all_reviews)): ?>
        <p><?php esc_html_e('No reviews found. Connect a business first.', 'trustfusion'); ?></p>
    <?php else: ?>
    <p style="color:#6b7280;font-size:13px">
        <?php esc_html_e('Hide low-quality or irrelevant reviews. Hidden reviews are removed from display and excluded from the aggregate rating shown in Google Search rich snippets.', 'trustfusion'); ?>
    </p>

    <table class="wp-list-table widefat fixed striped" id="tf-manage-reviews-table">
        <thead>
            <tr>
                <th style="width:70px"><?php esc_html_e('Rating', 'trustfusion'); ?></th>
                <th style="width:150px"><?php esc_html_e('Reviewer', 'trustfusion'); ?></th>
                <th><?php esc_html_e('Review', 'trustfusion'); ?></th>
                <th style="width:140px"><?php esc_html_e('Location', 'trustfusion'); ?></th>
                <th style="width:70px"><?php esc_html_e('Status', 'trustfusion'); ?></th>
                <th style="width:80px"><?php esc_html_e('Action', 'trustfusion'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($all_reviews as $r):
                $is_hidden    = in_array($r['review_id'], $hidden, true);
                $stars        = str_repeat('★', max(0, min(5, (int) ($r['rating'] ?? 0))));
                $excerpt      = wp_trim_words($r['text'] ?? '', 25, '…');
            ?>
            <tr data-review-id="<?php echo esc_attr($r['review_id']); ?>"
                style="<?php echo $is_hidden ? 'opacity:.5' : ''; ?>">
                <td style="color:#f59e0b;font-size:14px"><?php echo esc_html($stars); ?></td>
                <td>
                    <strong><?php echo esc_html($r['author_name'] ?? '—'); ?></strong><br>
                    <small style="color:#6b7280"><?php echo esc_html(trustfusion_review_date($r)); ?></small>
                </td>
                <td style="font-size:13px"><?php echo esc_html($excerpt); ?></td>
                <td style="font-size:12px;color:#6b7280"><?php echo esc_html($r['_location_name']); ?></td>
                <td>
                    <span class="tf-status-label" style="font-weight:600;font-size:12px;color:<?php echo $is_hidden ? '#dc2626' : '#16a34a'; ?>">
                        <?php echo $is_hidden ? esc_html__('Hidden', 'trustfusion') : esc_html__('Visible', 'trustfusion'); ?>
                    </span>
                </td>
                <td>
                    <button type="button"
                            class="button tf-admin-toggle-btn"
                            data-review-id="<?php echo esc_attr($r['review_id']); ?>"
                            data-place-id="<?php echo esc_attr($r['place_id']); ?>">
                        <?php echo $is_hidden ? esc_html__('Show', 'trustfusion') : esc_html__('Hide', 'trustfusion'); ?>
                    </button>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php
// Hide/show toggle behavior lives in assets/js/admin-script.js (enqueued via
// admin_enqueue_scripts in trustfusion.php), not an inline script.
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
