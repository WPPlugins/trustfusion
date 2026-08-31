<?php
if (!defined('ABSPATH')) exit;
if (!current_user_can('manage_options')) {
    wp_die(esc_html__('You do not have permission to access this page.', 'trustfusion'));
}

// Only ever require_once'd from an admin_menu callback — locals aren't reachable elsewhere, so PrefixAllGlobals doesn't apply.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

require_once TRUSTFUSION_PATH . 'includes/class-trustfusion-api-client.php';
require_once TRUSTFUSION_PATH . 'includes/class-trustfusion-repository.php';

$api_key        = trim((string) get_option('trustfusion_places_api_key', ''));
$just_connected = isset($_GET['tf_connected']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag, no state change.
?>
<div class="wrap">
<h1 style="display:flex;align-items:center;gap:10px">
    <img src="<?php echo esc_url(TRUSTFUSION_URL . 'assets/img/google.svg'); ?>" width="22" height="22" alt="">
    <?php esc_html_e('Connect Google Business', 'trustfusion'); ?>
    <a href="<?php echo esc_url(admin_url('admin.php?page=trustfusion_overview')); ?>"
       class="button" style="margin-left:auto;font-size:13px">
        ← <?php esc_html_e('Back to My Businesses', 'trustfusion'); ?>
    </a>
</h1>

<?php if ($just_connected): ?>
    <div class="notice notice-success is-dismissible">
        <p><?php esc_html_e('Business connected and reviews synced. You can connect another location below, or go back to My Businesses.', 'trustfusion'); ?></p>
    </div>
<?php endif; ?>

<?php if (!$api_key): ?>
    <div class="notice notice-info is-dismissible" style="margin-left:0">
        <p>
            <strong><?php esc_html_e('Powered by TrustFusion Relay', 'trustfusion'); ?></strong>
            &mdash; <?php
                printf(
                    wp_kses(
                        /* translators: %s: URL to the TrustFusion settings page. */
                        __('No Google API key needed. Optionally, add your own key in <a href="%s">Settings</a> for direct access.', 'trustfusion'),
                        ['a' => ['href' => []]]
                    ),
                    esc_url(admin_url('admin.php?page=trustfusion_settings'))
                );
            ?>
        </p>
    </div>
<?php endif; ?>

<div style="max-width:700px;margin-top:16px">

    <!-- Step indicator -->
    <div style="display:flex;gap:0;margin-bottom:28px">
        <?php
        $steps = [
            __('Search Business', 'trustfusion'),
            __('Select Location', 'trustfusion'),
            __('Connect', 'trustfusion'),
        ];
        foreach ($steps as $i => $label):
        ?>
        <div style="flex:1;text-align:center">
            <div style="width:28px;height:28px;border-radius:50%;background:<?php echo $i === 0 ? '#4f46e5' : '#e5e7eb'; ?>;color:<?php echo $i === 0 ? '#fff' : '#9ca3af'; ?>;font-size:13px;font-weight:700;display:inline-flex;align-items:center;justify-content:center;margin-bottom:4px"><?php echo esc_html($i + 1); ?></div>
            <div style="font-size:11px;color:<?php echo $i === 0 ? '#4f46e5' : '#9ca3af'; ?>;font-weight:<?php echo $i === 0 ? '600' : '400'; ?>"><?php echo esc_html($label); ?></div>
        </div>
        <?php if ($i < count($steps) - 1): ?>
        <div style="flex:1;height:14px;margin-top:7px;border-top:2px dashed #e5e7eb"></div>
        <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <!-- Search box -->
    <div style="position:relative;margin-bottom:24px">
        <div style="display:flex;align-items:center;border:2px solid #e5e7eb;border-radius:10px;background:#fff;transition:border-color .2s" id="tf-search-wrap">
            <span style="padding:0 14px;color:#9ca3af;font-size:20px;flex-shrink:0">🔍</span>
            <input
                type="text"
                id="tf-search-input"
                placeholder="<?php esc_attr_e('Type your business name or address…', 'trustfusion'); ?>"
                autocomplete="off"
                style="flex:1;border:none;outline:none;padding:13px 8px 13px 0;font-size:15px;background:transparent;color:#111827"
            >
            <div id="tf-search-spinner" style="display:none;padding:0 14px">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="2.5"><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"><animateTransform attributeName="transform" type="rotate" from="0 12 12" to="360 12 12" dur=".8s" repeatCount="indefinite"/></path></svg>
            </div>
        </div>

        <!-- Search results dropdown -->
        <div id="tf-search-results" style="display:none;position:absolute;top:calc(100% + 4px);left:0;right:0;z-index:9999;background:#fff;border:1.5px solid #e5e7eb;border-radius:10px;box-shadow:0 10px 30px rgba(0,0,0,.12);overflow:hidden"></div>
    </div>

    <!-- Manual Place ID entry — fallback when search returns nothing -->
    <div style="margin-top:4px;text-align:right">
        <button type="button" id="tf-manual-toggle"
            style="background:none;border:none;cursor:pointer;color:#6b7280;font-size:12px;padding:0;text-decoration:underline;text-underline-offset:2px">
            <?php esc_html_e("Can't find your business? Enter Place ID manually", 'trustfusion'); ?>
        </button>
    </div>
    <div id="tf-manual-wrap" style="display:none;margin-top:12px;border:1.5px dashed #d1d5db;border-radius:10px;padding:18px 20px;background:#f9fafb">
        <p style="margin:0 0 10px;font-size:13px;color:#374151;line-height:1.6">
            <strong><?php esc_html_e('Find your Google Place ID:', 'trustfusion'); ?></strong><br>
            <?php esc_html_e('1. Go to', 'trustfusion'); ?>
            <a href="https://developers.google.com/maps/documentation/javascript/examples/places-placeid-finder" target="_blank" rel="noopener" style="color:#4f46e5">
                <?php esc_html_e('Google Place ID Finder ↗', 'trustfusion'); ?>
            </a><br>
            <?php esc_html_e('2. Search your business name and click on it.', 'trustfusion'); ?><br>
            <?php esc_html_e('3. Copy the Place ID (starts with ChIJ…) and paste it below.', 'trustfusion'); ?>
        </p>
        <div style="display:flex;gap:8px">
            <input type="text" id="tf-manual-pid"
                placeholder="ChIJ…"
                style="flex:1;border:1.5px solid #d1d5db;border-radius:8px;padding:10px 12px;font-size:13px;font-family:monospace;outline:none;background:#fff">
            <button type="button" id="tf-manual-connect" class="button button-primary" style="white-space:nowrap;padding:0 16px">
                <?php esc_html_e('Connect', 'trustfusion'); ?>
            </button>
        </div>
        <div id="tf-manual-error" style="display:none;margin-top:8px;padding:8px 12px;background:#fef2f2;border-radius:6px;font-size:13px;color:#b91c1c"></div>
    </div>

    <!-- Business card (hidden until a result is selected) -->
    <div id="tf-biz-card" style="display:none;margin-bottom:20px">
        <input type="hidden" id="tf-place-id">
        <input type="hidden" id="tf-biz-name">
        <input type="hidden" id="tf-biz-addr">
        <input type="hidden" id="tf-biz-rating">
        <input type="hidden" id="tf-biz-total">

        <div style="border:1.5px solid #e5e7eb;border-radius:10px;padding:20px 22px;background:#fff">
            <div style="display:flex;gap:14px;align-items:flex-start;margin-bottom:18px">
                <div style="width:46px;height:46px;border-radius:10px;background:#e0e7ff;display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0">📍</div>
                <div style="flex:1;min-width:0">
                    <div id="tf-card-name"    style="font-size:16px;font-weight:700;color:#111827;margin-bottom:3px;word-break:break-word"></div>
                    <div id="tf-card-address" style="font-size:13px;color:#6b7280;margin-bottom:5px"></div>
                    <div id="tf-card-rating"  style="font-size:13px;color:#374151"></div>
                </div>
                <button type="button" id="tf-card-clear"
                    style="border:none;background:none;cursor:pointer;color:#9ca3af;font-size:18px;padding:0;line-height:1;flex-shrink:0"
                    title="<?php esc_attr_e('Clear selection', 'trustfusion'); ?>">×</button>
            </div>

            <button type="button" id="tf-connect-btn"
                class="button button-primary"
                style="width:100%;padding:11px;font-size:14px;font-weight:700;border-radius:8px;display:flex;align-items:center;justify-content:center;gap:8px">
                <img src="<?php echo esc_url(TRUSTFUSION_URL . 'assets/img/google.svg'); ?>" width="18" height="18" alt="">
                <?php esc_html_e('Connect & Fetch Reviews', 'trustfusion'); ?>
            </button>

            <div id="tf-connect-error" style="display:none;margin-top:10px;padding:8px 12px;background:#fef2f2;border-radius:6px;font-size:13px;color:#b91c1c"></div>

            <p style="text-align:center;font-size:12px;color:#9ca3af;margin:10px 0 0">
                <?php esc_html_e('Fetches your Google reviews via the TrustFusion relay — no login required.', 'trustfusion'); ?>
            </p>
        </div>
    </div>

</div><!-- /max-width -->
</div><!-- /wrap -->
<?php
// Search box + connect button behavior lives in assets/js/admin-script.js
// (enqueued via admin_enqueue_scripts in trustfusion.php), not an inline script.
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

