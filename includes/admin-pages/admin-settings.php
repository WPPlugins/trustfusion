<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!current_user_can('manage_options')) {
    wp_die(esc_html__('You do not have permission to access this page.', 'trustfusion'));
}

// Only ever require_once'd from an admin_menu callback — locals aren't reachable elsewhere, so PrefixAllGlobals doesn't apply.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$defaults = [
    'trustfusion_profile_enabled'  => 1,
    'trustfusion_default_layout'               => 'grid',
    'trustfusion_assets_on_demand'             => 1,
    'trustfusion_cron_enabled'     => 1,
    'trustfusion_places_api_key'   => '',
];

$values = [
    'trustfusion_profile_enabled'  => (int)    get_option('trustfusion_profile_enabled',  $defaults['trustfusion_profile_enabled']),
    'trustfusion_default_layout'               => (string) get_option('trustfusion_default_layout',               $defaults['trustfusion_default_layout']),
    'trustfusion_assets_on_demand'             => (int)    get_option('trustfusion_assets_on_demand',             $defaults['trustfusion_assets_on_demand']),
    'trustfusion_cron_enabled'     => (int)    get_option('trustfusion_cron_enabled',     $defaults['trustfusion_cron_enabled']),
    'trustfusion_places_api_key'   => (string) get_option('trustfusion_places_api_key',   $defaults['trustfusion_places_api_key']),
];

if (
    isset($_POST['trustfusion_settings_nonce']) &&
    wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['trustfusion_settings_nonce'])), 'trustfusion_save_settings')
) {
    $values['trustfusion_profile_enabled'] = !empty($_POST['trustfusion_profile_enabled']) ? 1 : 0;

    $posted_layout         = isset($_POST['trustfusion_default_layout']) ? sanitize_text_field(wp_unslash($_POST['trustfusion_default_layout'])) : '';
    $chosen_layout         = in_array($posted_layout, ['grid', 'list', 'carousel'], true)
        ? $posted_layout
        : 'grid';
    $values['trustfusion_default_layout'] = $chosen_layout;

    $values['trustfusion_assets_on_demand'] = !empty($_POST['trustfusion_assets_on_demand']) ? 1 : 0;
    $values['trustfusion_cron_enabled']     = !empty($_POST['trustfusion_cron_enabled'])     ? 1 : 0;

    $values['trustfusion_places_api_key'] = sanitize_text_field(wp_unslash($_POST['trustfusion_places_api_key'] ?? ''));

    foreach ($values as $key => $val) {
        update_option($key, $val, false);
    }

    // Cron scheduling toggle
    if ($values['trustfusion_cron_enabled']) {
        if (!wp_next_scheduled('trustfusion_cron_sync')) {
            $recurrence = isset(wp_get_schedules()['weekly']) ? 'weekly' : 'daily';
            wp_schedule_event(time(), $recurrence, 'trustfusion_cron_sync');
        }
    } else {
        wp_clear_scheduled_hook('trustfusion_cron_sync');
    }

    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Settings saved.', 'trustfusion') . '</p></div>';
}
?>
<div class="wrap">
    <h1><?php esc_html_e('TrustFusion — Settings', 'trustfusion'); ?></h1>

    <form method="post">
        <?php wp_nonce_field('trustfusion_save_settings', 'trustfusion_settings_nonce'); ?>

        <h2><?php esc_html_e('General', 'trustfusion'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e('Enable Plugin', 'trustfusion'); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="trustfusion_profile_enabled" value="1"
                            <?php checked(1, $values['trustfusion_profile_enabled']); ?>>
                        <?php esc_html_e('Allow fetching and rendering reviews', 'trustfusion'); ?>
                    </label>
                    <p class="description"><?php esc_html_e('Uncheck to disable output without uninstalling.', 'trustfusion'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Default Layout', 'trustfusion'); ?></th>
                <td>
                    <select name="trustfusion_default_layout">
                        <option value="grid"     <?php selected($values['trustfusion_default_layout'], 'grid');     ?>><?php esc_html_e('Grid',     'trustfusion'); ?></option>
                        <option value="list"     <?php selected($values['trustfusion_default_layout'], 'list');     ?>><?php esc_html_e('List',     'trustfusion'); ?></option>
                        <option value="carousel" <?php selected($values['trustfusion_default_layout'], 'carousel'); ?>><?php esc_html_e('Carousel', 'trustfusion'); ?></option>
                    </select>
                    <p class="description"><?php esc_html_e('Shortcode can override via layout="grid|list|carousel".', 'trustfusion'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Load Assets On Demand', 'trustfusion'); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="trustfusion_assets_on_demand" value="1"
                            <?php checked(1, $values['trustfusion_assets_on_demand']); ?>>
                        <?php esc_html_e('Load CSS only on pages where the shortcode is used (recommended).', 'trustfusion'); ?>
                    </label>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e('Auto-Sync', 'trustfusion'); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="trustfusion_cron_enabled" value="1"
                            <?php checked(1, $values['trustfusion_cron_enabled']); ?>>
                        <?php esc_html_e('Automatically refresh reviews about once a month via WP-Cron.', 'trustfusion'); ?>
                    </label>
                    <p class="description"><?php esc_html_e('Use the "Sync Reviews Now" button on the My Businesses page for an immediate refresh at any time.', 'trustfusion'); ?></p>
                </td>
            </tr>
        </table>

        <h2><?php esc_html_e('Google Maps API Key', 'trustfusion'); ?></h2>
        <p class="description" style="max-width:620px;margin-bottom:12px">
            <?php esc_html_e('Optional — TrustFusion Relay handles search and reviews automatically with no key needed. Add your own key here only if you want direct Google access (bypasses the relay).', 'trustfusion'); ?>
        </p>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">
                    <label for="trustfusion_places_api_key"><?php esc_html_e('API Key', 'trustfusion'); ?></label>
                </th>
                <td>
                    <input type="password" id="trustfusion_places_api_key" name="trustfusion_places_api_key"
                           class="regular-text" value="<?php echo esc_attr($values['trustfusion_places_api_key']); ?>"
                           autocomplete="new-password">
                    <p class="description">
                        <?php esc_html_e('If set: enable Places API (New) in Google Cloud Console and restrict key to your server IP. Leave blank to use TrustFusion Relay.', 'trustfusion'); ?>
                    </p>
                    <?php if ($values['trustfusion_places_api_key']): ?>
                        <p style="margin-top:6px;color:#166534;font-size:12px">&#10003; <?php esc_html_e('API key saved. Using direct Google access.', 'trustfusion'); ?></p>
                    <?php else: ?>
                        <p style="margin-top:6px;color:#2563eb;font-size:12px">&#10003; <?php esc_html_e('Using TrustFusion Relay — no API key needed.', 'trustfusion'); ?></p>
                    <?php endif; ?>
                </td>
            </tr>
        </table>

        <?php submit_button(); ?>
    </form>
</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
