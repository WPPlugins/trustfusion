<?php
if (!defined('ABSPATH')) exit;
if (!current_user_can('manage_options')) {
    wp_die(esc_html__('You do not have permission to access this page.', 'trustfusion'));
}

// Only ever require_once'd from an admin_menu callback — locals aren't reachable elsewhere, so PrefixAllGlobals doesn't apply.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

require_once TRUSTFUSION_PATH . 'includes/class-trustfusion-repository.php';
require_once TRUSTFUSION_PATH . 'includes/class-trustfusion-api-client.php';

$repo    = new TrustFusion_Free_Repository();
$layout_options = trustfusion_layout_options();
$api_key = trim((string) get_option('trustfusion_places_api_key', ''));
$cap     = TrustFusion_Free_API_Client::REQUEST_CAP;

$msg      = sanitize_key($_GET['tf_msg'] ?? '');
$sync_err = '';

/* ── Per-business Disconnect ──────────────────────────────────────────────── */
if (isset($_POST['trustfusion_disconnect_place']) && check_admin_referer('trustfusion_disconnect_place')) {
    $pid = sanitize_text_field(wp_unslash($_POST['trustfusion_place_id'] ?? ''));
    if ($pid) {
        $repo->disconnect_profile($pid);
        if ((string) get_option('trustfusion_active_place_id', '') === $pid) {
            delete_option('trustfusion_active_place_id');
            delete_option('trustfusion_google_maps_place_id');
        }
    }
    wp_safe_redirect(admin_url('admin.php?page=trustfusion_overview&tf_msg=disconnected'));
    exit;
}

/* ── Per-business Sync ───────────────────────────────────────────────────── */
// The ONLY other time the Free plugin ever calls the API besides the one-off
// connect-time fetch and the one-off reactivation reconcile — there's still
// no background/automatic sync at all. Rate-limited to once a month per
// business so it can't be used to repeatedly hit the relay; that cadence is
// really just a client-side mirror of the relay's own once-a-month-per-IP
// cache (see TFLSS_API::handle_places_reviews()), which is what actually
// protects shared relay usage.
if (isset($_POST['trustfusion_sync_place']) && check_admin_referer('trustfusion_sync_now')) {
    $pid       = sanitize_text_field(wp_unslash($_POST['trustfusion_place_id'] ?? ''));
    $msg_type  = 'sync_error';
    $wait_left = 0;

    if ($pid) {
        $prof = $repo->get_profile($pid);

        $last_sync = $prof['last_sync'] ?? null;
        $wait_left = ($last_sync && !$api_key)
            ? TrustFusion_Free_Shortcode::MANUAL_SYNC_COOLDOWN - (current_time('timestamp') - strtotime($last_sync))
            : 0;

        if ($wait_left > 0) {
            $msg_type = 'sync_cooldown';
        } else {
            $api = new TrustFusion_Free_API_Client();
            $res = $api_key
                ? $api->maps_fetch_all($pid, $api_key, $cap)
                : $api->relay_fetch_all($pid, $cap);

            if (!empty($res['error'])) {
                $repo->set_profile_sync_status($pid, (string) $res['error']);
                $sync_err = (string) $res['error'];
                $msg_type = 'sync_error';
            } else {
                $upserted_ids = [];
                foreach (array_slice($res['reviews'] ?? [], 0, $cap) as $rev) {
                    $row = $api->map_places_review_to_row($pid, $rev);
                    $repo->upsert_review($row);
                    if (!empty($row['review_id'])) {
                        $upserted_ids[] = $row['review_id'];
                    }
                }
                // Only prune when we're confident we fetched the FULL set (never on a partial fetch).
                if (!empty($upserted_ids) && TrustFusion_Free_API_Client::is_complete_source($res['source'] ?? '')) {
                    $repo->delete_stale_reviews($pid, $upserted_ids);
                }
                $update = [
                    'place_id'           => $pid,
                    'name'               => $res['name']    ?: ($prof['name']             ?? ''),
                    'formatted_address'  => $res['address'] ?: ($prof['formatted_address'] ?? ''),
                    'rating'             => (float) ($res['rating'] ?: ($prof['rating'] ?? 0)),
                    'user_ratings_total' => (int)   ($res['total']  ?: ($prof['user_ratings_total'] ?? 0)),
                    'connected'          => 1,
                ];
                if (!empty($res['url'])) {
                    $update['google_url'] = $res['url'];
                }
                $repo->upsert_profile($update);
                $repo->set_profile_sync_status($pid, null);
                do_action('trustfusion_reviews_synced');
                $msg_type = 'synced';
            }
        }
    }

    $redir = admin_url('admin.php?page=trustfusion_overview&tf_msg=' . $msg_type . '&pid=' . urlencode($pid));
    if ($msg_type === 'sync_cooldown') {
        $redir = add_query_arg('wait', max(1, (int) ceil($wait_left / DAY_IN_SECONDS)), $redir);
    }
    wp_safe_redirect($redir);
    exit;
}

/* ── Load All Profiles ───────────────────────────────────────────────────── */
$profiles = $repo->get_all_profiles(true);
?>
<div class="wrap">
<h1 style="display:flex;align-items:center;gap:10px;margin-bottom:16px">
    <img src="<?php echo esc_url(TRUSTFUSION_URL . 'assets/img/google.svg'); ?>" width="22" height="22" alt="">
    <?php esc_html_e('TrustFusion — My Businesses', 'trustfusion'); ?>
    <a href="<?php echo esc_url(admin_url('admin.php?page=trustfusion_add_new')); ?>"
       class="button button-primary" style="margin-left:auto;font-size:13px">
        + <?php esc_html_e('Connect Another Business', 'trustfusion'); ?>
    </a>
</h1>

<?php if ($msg === 'disconnected'): ?>
    <div class="notice notice-info is-dismissible"><p><?php esc_html_e('Business disconnected.', 'trustfusion'); ?></p></div>
<?php elseif ($msg === 'synced'): ?>
    <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Reviews synced successfully.', 'trustfusion'); ?></p></div>
<?php elseif ($msg === 'sync_error'): ?>
    <div class="notice notice-error is-dismissible"><p><?php esc_html_e('Sync failed. Check your API key or try again.', 'trustfusion'); ?></p></div>
<?php elseif ($msg === 'sync_cooldown'):
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only, read from our own just-issued redirect.
    $wait_days = max(1, absint(wp_unslash($_GET['wait'] ?? 1)));
?>
    <div class="notice notice-warning is-dismissible"><p><?php
        printf(
            wp_kses(
                /* translators: %1$d: days until the next manual sync is allowed via the relay. %2$s: URL to the Settings page. */
                _n(
                    'Manual sync via the TrustFusion Relay is available once a month — try again in about %1$d day. Add your own <a href="%2$s">Google Maps API key</a> in Settings to sync anytime instead.',
                    'Manual sync via the TrustFusion Relay is available once a month — try again in about %1$d days. Add your own <a href="%2$s">Google Maps API key</a> in Settings to sync anytime instead.',
                    $wait_days,
                    'trustfusion'
                ),
                ['a' => ['href' => []]]
            ),
            absint($wait_days),
            esc_url(admin_url('admin.php?page=trustfusion_settings'))
        );
    ?></p></div>
<?php endif; ?>

<?php if (!$api_key): ?>
<div class="notice notice-info is-dismissible" style="margin-left:0">
    <p><?php
        printf(
            /* translators: %s: URL to the TrustFusion settings page. */
            wp_kses(__('<strong>Using TrustFusion Relay</strong> to fetch reviews &mdash; no API key needed. Optionally add your own <a href="%s">Google Maps API key</a> for direct access.', 'trustfusion'), ['a' => ['href' => []], 'strong' => []]),
            esc_url(admin_url('admin.php?page=trustfusion_settings'))
        );
    ?></p>
</div>
<?php endif; ?>

<?php if (empty($profiles)): ?>
<!-- ── No businesses yet ───────────────────────────────────────────────── -->
<div style="text-align:center;padding:60px 32px;border:2px dashed #e5e7eb;border-radius:12px;margin-top:20px">
    <div style="font-size:48px;margin-bottom:12px">🏢</div>
    <strong style="display:block;font-size:18px;color:#111827;margin-bottom:8px"><?php esc_html_e('No businesses connected yet', 'trustfusion'); ?></strong>
    <p style="color:#6b7280;margin-bottom:20px"><?php esc_html_e('Connect your Google Business Profile to start showing reviews on your website.', 'trustfusion'); ?></p>
    <a href="<?php echo esc_url(admin_url('admin.php?page=trustfusion_add_new')); ?>" class="button button-primary button-large">
        <?php esc_html_e('Connect Your First Business', 'trustfusion'); ?>
    </a>
</div>

<?php else: ?>
<!-- ── Business list ───────────────────────────────────────────────────── -->
<div style="display:grid;gap:16px;margin-top:8px">
<?php
$total_stored = 0; // running total across all businesses, for the "Reviews stored" tile below
foreach ($profiles as $p):
    $pid          = $p['place_id'] ?? '';
    $bname        = $p['name'] ?? '—';
    $addr         = $p['formatted_address'] ?? '';
    $rating       = isset($p['rating']) ? (float) $p['rating'] : null;
    $total        = (int) ($p['user_ratings_total'] ?? 0);
    $stored       = $pid ? $repo->count_reviews($pid) : 0;
    $total_stored += $stored;
    $last_sync    = !empty($p['last_sync']) ? substr($p['last_sync'], 0, 16) : null;
    $last_error   = $p['last_error'] ?? null;
    $db_id        = (int) ($p['id'] ?? 0);
    // No explicit `limit` attribute — the shortcode's own default applies;
    // how many reviews actually exist to show is decided by what got synced
    // (see class-trustfusion-api-client.php), not by anything set here.
    $sc_target    = $db_id ? 'id="' . $db_id . '"' : 'place_id="' . esc_attr($pid) . '"';
    $sc_layout    = (string) get_option('trustfusion_default_layout', 'grid');
    if (!isset($layout_options[$sc_layout])) {
        $sc_layout = 'grid';
    }
    $shortcode    = '[trustfusion_reviews ' . $sc_target . ' layout="' . $sc_layout . '" limit="10"]';
    $sc_field_id  = 'tf_sc_' . esc_attr($db_id ?: md5($pid));
?>
<div style="background:#fff;border:1.5px solid <?php echo $last_error ? '#fca5a5' : '#e5e7eb'; ?>;border-radius:12px;padding:0;overflow:hidden">

    <!-- Business header -->
    <div style="padding:18px 22px 14px;display:flex;align-items:flex-start;gap:14px">
        <?php
        $saved_logos = (array) get_option('trustfusion_business_logos', []);
        $logo_id     = (int) ($saved_logos[$pid] ?? 0);
        $logo_thumb  = $logo_id ? wp_get_attachment_image_url($logo_id, [88, 88]) : '';
        ?>
        <?php if ($logo_thumb): ?>
            <img src="<?php echo esc_url($logo_thumb); ?>" alt="" style="width:44px;height:44px;border-radius:10px;object-fit:contain;background:#fff;flex-shrink:0">
        <?php else: ?>
            <div style="width:44px;height:44px;border-radius:10px;background:#eff6ff;display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0">🏢</div>
        <?php endif; ?>
        <div style="flex:1;min-width:0">
            <div style="font-size:16px;font-weight:700;color:#111827;margin-bottom:3px"><?php echo esc_html($bname); ?></div>
            <?php if ($addr): ?><div style="font-size:13px;color:#6b7280;margin-bottom:4px"><?php echo esc_html($addr); ?></div><?php endif; ?>
            <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;font-size:13px;color:#374151">
                <?php if ($rating !== null): ?>
                <span><span style="color:#f59e0b">★</span> <strong><?php echo esc_html(number_format($rating, 1)); ?></strong> <span style="color:#9ca3af">(<?php echo esc_html(number_format($total)); ?> <?php esc_html_e('Google reviews', 'trustfusion'); ?>)</span></span>
                <span style="color:#d1d5db">|</span>
                <?php endif; ?>
                <span style="color:#16a34a;font-weight:600"><?php echo esc_html(number_format($stored)); ?> <?php esc_html_e('stored', 'trustfusion'); ?></span>
                <?php if ($last_sync): ?>
                <span style="color:#d1d5db">|</span>
                <span style="color:#9ca3af"><?php esc_html_e('Synced:', 'trustfusion'); ?> <?php echo esc_html($last_sync); ?></span>
                <?php endif; ?>
            </div>
        </div>
        <span style="background:#dcfce7;color:#166534;font-size:11px;font-weight:700;padding:3px 8px;border-radius:20px;flex-shrink:0">✓ <?php esc_html_e('Connected', 'trustfusion'); ?></span>
    </div>

    <?php if ($last_error): ?>
    <div style="margin:0 22px 14px;padding:8px 12px;background:#fef2f2;border-radius:6px;font-size:12px;color:#b91c1c">
        <strong><?php esc_html_e('Last sync issue:', 'trustfusion'); ?></strong> <?php echo wp_kses_post($last_error); ?>
    </div>
    <?php endif; ?>

    <!-- Shortcode builder -->
    <div class="tf-sc-builder" data-target-attr="<?php echo esc_attr($sc_target); ?>" data-input="<?php echo esc_attr($sc_field_id); ?>" style="padding:0 22px 14px">
        <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:8px">
            <label style="font-size:12px;color:#6b7280">
                <?php esc_html_e('Layout', 'trustfusion'); ?>
                <select class="tf-sc-layout" style="margin-left:6px">
                    <?php foreach ($layout_options as $slug => $opt): ?>
                        <option value="<?php echo esc_attr($slug); ?>" data-desc="<?php echo esc_attr($opt[1]); ?>" <?php selected($sc_layout, $slug); ?>><?php echo esc_html($opt[0]); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label style="font-size:12px;color:#6b7280">
                <?php esc_html_e('Reviews to show', 'trustfusion'); ?>
                <input type="number" class="tf-sc-limit small-text" min="1" max="500" value="10" style="margin-left:6px">
            </label>
        </div>
        <div style="display:flex;gap:6px 16px;flex-wrap:wrap;margin-bottom:8px;font-size:12px;color:#6b7280">
            <span><?php esc_html_e('Show:', 'trustfusion'); ?></span>
            <?php foreach (trustfusion_display_options() as $tf_key => $tf_opt):
                $tf_on = (bool) get_option('trustfusion_show_' . $tf_key, $tf_opt[1] ? 1 : 0); ?>
                <label>
                    <input type="checkbox" class="tf-sc-show" data-key="<?php echo esc_attr($tf_key); ?>" data-default="<?php echo $tf_on ? '1' : '0'; ?>" <?php checked($tf_on); ?>>
                    <?php echo esc_html($tf_opt[0]); ?>
                </label>
            <?php endforeach; ?>
        </div>
        <p class="tf-sc-desc" style="margin:0 0 8px;font-size:12px;color:#6b7280"><?php echo esc_html($layout_options[$sc_layout][1]); ?></p>
        <div style="display:flex;align-items:center;gap:8px">
            <span style="font-size:12px;color:#6b7280;flex-shrink:0"><?php esc_html_e('Shortcode:', 'trustfusion'); ?></span>
            <input type="text" id="<?php echo esc_attr($sc_field_id); ?>"
                   class="regular-text"
                   style="flex:1;font-family:monospace;font-size:12px;max-width:460px"
                   value="<?php echo esc_attr($shortcode); ?>" readonly>
            <button type="button" class="button tf-copy-sc" data-target="<?php echo esc_attr($sc_field_id); ?>"
                    style="flex-shrink:0"><?php esc_html_e('Copy', 'trustfusion'); ?></button>
        </div>
    </div>

    <?php
    // Without an own API key, manual sync through the relay is once a month.
    $next_sync = 0;
    if (!$api_key && !empty($p['last_sync'])) {
        $next_sync = strtotime($p['last_sync']) + TrustFusion_Free_Shortcode::MANUAL_SYNC_COOLDOWN;
        if ($next_sync <= current_time('timestamp')) {
            $next_sync = 0;
        }
    }
    ?>
    <!-- Action buttons -->
    <div style="padding:0 22px 18px;display:flex;gap:8px;flex-wrap:wrap">
        <form method="post" style="margin:0">
            <?php wp_nonce_field('trustfusion_sync_now'); ?>
            <input type="hidden" name="trustfusion_place_id" value="<?php echo esc_attr($pid); ?>">
            <button type="submit" name="trustfusion_sync_place" value="1" class="button" <?php disabled($next_sync > 0); ?>>
                &#8635; <?php esc_html_e('Sync Reviews Now', 'trustfusion'); ?>
            </button>
        </form>
        <form method="post" style="margin:0" class="tf-logo-form">
            <?php wp_nonce_field('trustfusion_save_logo'); ?>
            <input type="hidden" name="trustfusion_place_id" value="<?php echo esc_attr($pid); ?>">
            <input type="hidden" name="trustfusion_logo_id" class="tf-logo-id" value="<?php echo esc_attr($logo_id); ?>">
            <button type="button" class="button tf-logo-pick"><?php echo $logo_id ? esc_html__('Change Logo', 'trustfusion') : esc_html__('Set Logo', 'trustfusion'); ?></button>
            <?php if ($logo_id): ?>
                <button type="submit" name="trustfusion_save_logo" value="1" class="button tf-logo-remove" onclick="this.form.querySelector('.tf-logo-id').value=''"><?php esc_html_e('Remove Logo', 'trustfusion'); ?></button>
            <?php endif; ?>
        </form>
        <form method="post" style="margin:0"
              onsubmit="return confirm('<?php echo esc_js(__('Disconnect this business? Reviews will be kept in the database.', 'trustfusion')); ?>')">
            <?php wp_nonce_field('trustfusion_disconnect_place'); ?>
            <input type="hidden" name="trustfusion_place_id" value="<?php echo esc_attr($pid); ?>">
            <button type="submit" name="trustfusion_disconnect_place" value="1"
                    class="button" style="color:#dc2626">
                <?php esc_html_e('Disconnect', 'trustfusion'); ?>
            </button>
        </form>
        <?php if ($next_sync): ?>
            <p style="flex-basis:100%;margin:0;font-size:12px;color:#6b7280"><?php
                /* translators: %s: date when the next manual sync is possible. */
                printf(esc_html__('Next sync available on %s.', 'trustfusion'), esc_html(date_i18n(get_option('date_format'), $next_sync)));
            ?></p>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>
</div>

<!-- ── Merged shortcode (2+ locations) ────────────────────────────────────── -->
<?php if (count($profiles) >= 2):
    $all_ids     = implode(',', array_filter(array_column($profiles, 'id')));
    $merged_sc   = '[trustfusion_reviews ids="' . esc_attr($all_ids) . '" layout="grid"]';
    $merged_fid  = 'tf_sc_merged';
?>
<div style="margin-top:16px;padding:16px 20px;background:#eff6ff;border:1.5px solid #bfdbfe;border-radius:10px">
    <div style="font-size:13px;font-weight:600;color:#1e40af;margin-bottom:8px">
        📍 <?php esc_html_e('Merged Shortcode — all locations combined', 'trustfusion'); ?>
    </div>
    <div style="display:flex;align-items:center;gap:8px">
        <input type="text" id="<?php echo esc_attr($merged_fid); ?>"
               class="regular-text"
               style="flex:1;font-family:monospace;font-size:12px;max-width:560px"
               value="<?php echo esc_attr($merged_sc); ?>" readonly>
        <button type="button" class="button tf-copy-sc" data-target="<?php echo esc_attr($merged_fid); ?>">
            <?php esc_html_e('Copy', 'trustfusion'); ?>
        </button>
    </div>
    <p style="font-size:12px;color:#3b82f6;margin:6px 0 0">
        <?php esc_html_e('Shows reviews from all connected locations merged together, sorted newest first.', 'trustfusion'); ?>
    </p>
</div>
<?php endif; ?>

<!-- ── Sync info ──────────────────────────────────────────────────────────── -->
<div style="margin-top:24px;padding:14px 18px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;display:flex;align-items:center;gap:16px;flex-wrap:wrap">
    <div>
        <span style="font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:#6b7280"><?php esc_html_e('Reviews stored', 'trustfusion'); ?></span>
        <strong style="display:block;font-size:15px"><?php echo esc_html(number_format($total_stored)); ?></strong>
    </div>
    <div>
        <span style="font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:#6b7280"><?php esc_html_e('Businesses connected (branches)', 'trustfusion'); ?></span>
        <strong style="display:block;font-size:15px"><?php echo count($profiles); ?> <span style="font-weight:400;color:#9ca3af;font-size:12px">/ unlimited</span></strong>
    </div>
    <div>
        <span style="font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:#6b7280"><?php esc_html_e('Manual sync', 'trustfusion'); ?></span>
        <strong style="display:block;font-size:15px"><?php
            echo $api_key
                ? esc_html__('Anytime (your API key)', 'trustfusion')
                : esc_html__('Once a month (relay)', 'trustfusion');
        ?></strong>
    </div>
</div>

<?php endif; ?>
</div><!-- /wrap -->
<?php
// Copy-to-clipboard behavior lives in assets/js/admin-script.js (enqueued via
// admin_enqueue_scripts in trustfusion.php), not an inline script.
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
