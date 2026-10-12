<?php
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/class-trustfusion-repository.php';
require_once __DIR__ . '/class-trustfusion-api-client.php';

class TrustFusion_Free_Cron
{
    /**
     * The Free plugin never syncs reviews on its own schedule or via a manual
     * button — the only time it ever calls the API is the one-off fetch when
     * a business is first connected (see admin-add-new.php), plus this
     * class's reconcile_now(), fired once on plugin activation/reactivation
     * so existing connections reflect current data right away. There is
     * deliberately no recurring WP-Cron event here (unlike TrustFusion Pro's
     * weekly sync) — Free usage is unlimited in count but gets no ongoing
     * refresh, which is also what lets the relay's own once-a-month-per-IP
     * cache (see TFLSS_API::handle_places_reviews()) actually hold: nothing
     * here forces a fresh fetch outside of that.
     *
     * register() only clears a stale 'trustfusion_cron_sync' schedule left
     * over from versions prior to 2.1.0 that DID run a background job — a
     * site upgrading from one of those must not keep firing a hook nothing
     * now listens for.
     */
    public static function register(): void
    {
        if (wp_next_scheduled('trustfusion_cron_sync')) {
            wp_clear_scheduled_hook('trustfusion_cron_sync');
        }
    }

    /**
     * Re-sync every connected business right away. Fired once on plugin
     * activation (see TrustFusion_Free_Activator::activate()) so a fresh install
     * or reactivation reflects current data immediately — this and the
     * one-off fetch in admin-add-new.php when a business is first connected
     * are the ONLY two times the Free plugin ever calls the API.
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
        $repo     = new TrustFusion_Free_Repository();
        $api      = new TrustFusion_Free_API_Client();
        $cap      = TrustFusion_Free_API_Client::REQUEST_CAP;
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
            if (!empty($upserted_ids) && TrustFusion_Free_API_Client::is_complete_source($out['source'] ?? '')) {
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
