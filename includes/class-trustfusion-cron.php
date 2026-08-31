<?php
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/class-trustfusion-repository.php';
require_once __DIR__ . '/class-trustfusion-api-client.php';

class TrustFusion_Cron
{
    /** How often the automatic (unattended) background sync actually does work. */
    const FREE_SYNC_INTERVAL = 30 * DAY_IN_SECONDS;

    public static function register(): void
    {
        add_filter('cron_schedules', [__CLASS__, 'add_weekly_interval']);
        add_action('trustfusion_cron_sync', [__CLASS__, 'run']);
    }

    public static function add_weekly_interval(array $schedules): array
    {
        if (empty($schedules['weekly'])) {
            $schedules['weekly'] = [
                'interval' => 7 * DAY_IN_SECONDS,
                'display'  => __('Once Weekly', 'trustfusion'),
            ];
        }
        return $schedules;
    }

    /**
     * Automatic sync — the WP-Cron event itself still fires weekly for every
     * site (unchanged), but this only actually does work about once a month,
     * to keep unattended background Google API usage sustainable via the
     * relay. The initial connect-a-business fetch always works immediately,
     * since that's a deliberate, one-off, user-initiated action. The manual
     * "Sync Reviews Now" button also works immediately when the site has its
     * own Google API key configured (its own quota, not the shared relay);
     * otherwise it's limited to the same once-a-month cadence as this job —
     * see TrustFusion_Shortcode::MANUAL_SYNC_COOLDOWN.
     */
    public static function run(): void
    {
        if (!(int) get_option('trustfusion_cron_enabled', 1)) {
            return;
        }

        $last_sync = (int) get_option('trustfusion_last_free_sync', 0);
        if ($last_sync && (time() - $last_sync) < self::FREE_SYNC_INTERVAL) {
            return; // too soon since the last sync — skip this run entirely, no API calls made
        }

        if (self::sync_all_profiles()) {
            update_option('trustfusion_last_free_sync', time(), false);
        }
    }

    /**
     * Re-sync every connected business right away, bypassing the once-a-month
     * cooldown that gates run() and the manual "Sync Reviews Now" button.
     * Fired once on plugin activation (see TrustFusion_Activator::activate())
     * so a fresh install or reactivation always reflects current data
     * immediately, instead of waiting on the normal cooldown.
     *
     * Deliberately does NOT touch trustfusion_last_free_sync — this is a
     * one-off pass, not a "sync happened" event, so it shouldn't push out the
     * normal weekly-cron/manual-sync cadence.
     */
    public static function reconcile_now(): void
    {
        self::sync_all_profiles();
    }

    /**
     * Shared fetch → upsert → prune loop used by both run() (throttled,
     * scheduled) and reconcile_now() (unthrottled, one-off). Returns true if
     * at least one connected business was successfully synced.
     */
    private static function sync_all_profiles(): bool
    {
        $api_key  = trim((string) get_option('trustfusion_places_api_key', ''));
        $repo     = new TrustFusion_Repository();
        $api      = new TrustFusion_API_Client();
        $cap      = TrustFusion_API_Client::REQUEST_CAP;
        $profiles = $repo->get_all_profiles(true);
        $any_synced = false;

        foreach ($profiles as $profile) {
            $place_id = (string) ($profile['place_id'] ?? '');
            if (!$place_id) {
                continue;
            }

            $out = $api_key
                ? $api->maps_fetch_all($place_id, $api_key, $cap)
                : $api->relay_fetch_all($place_id, $cap);

            if (!empty($out['error'])) {
                $repo->set_profile_sync_status($place_id, (string) $out['error']);
                continue;
            }

            $upserted_ids = [];
            foreach (array_slice($out['reviews'] ?? [], 0, $cap) as $rev) {
                $row = $api->map_places_review_to_row($place_id, $rev);
                $repo->upsert_review($row);
                if (!empty($row['review_id'])) {
                    $upserted_ids[] = $row['review_id'];
                }
            }
            // Only prune deleted reviews when we're confident we fetched the FULL set.
            if (!empty($upserted_ids) && TrustFusion_API_Client::is_complete_source($out['source'] ?? '')) {
                $repo->delete_stale_reviews($place_id, $upserted_ids);
            }

            if (!empty($out['rating'])) {
                $update = [
                    'place_id'           => $place_id,
                    'name'               => $out['name']    ?: ($profile['name']              ?? ''),
                    'formatted_address'  => $out['address'] ?: ($profile['formatted_address'] ?? ''),
                    'rating'             => (float) $out['rating'],
                    'user_ratings_total' => (int)   ($out['total'] ?? 0),
                    'connected'          => 1,
                ];
                if (!empty($out['url'])) {
                    $update['google_url'] = $out['url'];
                }
                $repo->upsert_profile($update);
            }

            $repo->set_profile_sync_status($place_id, null);
            $any_synced = true;
        }

        if ($any_synced) {
            do_action('trustfusion_reviews_synced');
        }

        return $any_synced;
    }
}
