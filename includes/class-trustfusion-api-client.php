<?php
if (!defined('ABSPATH')) {
    exit;
}

class TrustFusion_Free_API_Client
{
    /**
     * Sanity ceiling for a single fetch/store batch — a technical guard
     * against processing an unbounded response, nothing more. How many
     * reviews actually come back is decided by the relay, or by Google's own
     * Places API response limits when using your own API key.
     */
    const REQUEST_CAP = 500;

    /**
     * Single call to the classic Places Details API.
     * Returns up to 5 reviews in the specified sort order.
     *
     * @param string $sort  'most_relevant' | 'newest'
     */
    public function places_old_details(string $place_id, string $api_key, string $sort = 'most_relevant'): array
    {
        $url = add_query_arg([
            'placeid'      => $place_id,
            'key'          => $api_key,
            'fields'       => 'place_id,name,rating,user_ratings_total,formatted_address,url,reviews,photos',
            'reviews_sort' => $sort,
        ], 'https://maps.googleapis.com/maps/api/place/details/json');

        $r = wp_remote_get($url, ['timeout' => 20]);

        if (is_wp_error($r)) {
            return ['error' => $r->get_error_message()];
        }

        $code = (int) wp_remote_retrieve_response_code($r);
        $body = wp_remote_retrieve_body($r);
        $d    = json_decode($body, true) ?: [];

        if ($code >= 400 || !isset($d['result'])) {
            $msg = $d['error_message'] ?? ($d['status'] ?? ('Places API HTTP ' . $code));
            return ['error' => 'Google Places API: ' . $msg];
        }

        $res = $d['result'];

        // Normalize reviews to a simple flat shape
        $reviews = [];
        foreach ($res['reviews'] ?? [] as $rev) {
            $reviews[] = [
                'author_name'       => $rev['author_name']             ?? '',
                'author_url'        => $rev['author_url']              ?? '',
                'profile_photo_url' => $rev['profile_photo_url']       ?? '',
                'rating'            => (int) ($rev['rating']           ?? 0),
                'text'              => $rev['text']                     ?? '',
                'time'              => (int) ($rev['time']             ?? 0),
                'relative_time'     => $rev['relative_time_description'] ?? '',
                'language'          => $rev['language']                ?? '',
            ];
        }

        return [
            'reviews' => $reviews,
            'name'    => $res['name']                  ?? '',
            'rating'  => (float) ($res['rating']       ?? 0),
            'total'   => (int)   ($res['user_ratings_total'] ?? 0),
            'address' => $res['formatted_address']     ?? '',
            'url'     => $res['url']                   ?? '',
        ];
    }

    /**
     * Map a flat Places API review (from places_old_details) to a DB-schema row.
     */
    public function map_places_review_to_row(string $place_id, array $rev): array
    {
        // Prefer the real reviewId; fall back to a stable hash — not keyed on
        // 'time', which can drift slightly across re-fetches and would otherwise
        // insert the same review again as a "new" duplicate.
        $review_id = !empty($rev['review_id'])
            ? sanitize_text_field($rev['review_id'])
            : (!empty($rev['author_url'])
                ? md5($rev['author_url'])
                : md5(($rev['author_name'] ?? '') . '|' . substr((string) ($rev['text'] ?? ''), 0, 80)));

        $row = [
            'place_id'          => $place_id,
            'review_id'         => $review_id,
            'author_name'       => $rev['author_name']       ?? '',
            'rating'            => (int) ($rev['rating']     ?? 0),
            'text'              => $rev['text']               ?? '',
            'relative_time'     => $rev['relative_time']      ?? null,
            'profile_photo_url' => $rev['profile_photo_url'] ?? null,
            'author_url'        => $rev['author_url']        ?? null,
            // UTC. Lets "2 months ago" stay correct long after the sync.
            'published_at'      => !empty($rev['time']) ? gmdate('Y-m-d H:i:s', (int) $rev['time']) : null,
            'created_at'        => current_time('mysql'),
            'updated_at'        => current_time('mysql'),
        ];

        return trustfusion_sanitize_review($row);
    }

    /**
     * Search for businesses via the TrustFusion relay (no API key needed from user).
     * Relay uses its own Google Places API key.
     *
     * @return array {places: [{place_id, name, address, rating, total}]}|{error: string}
     */
    public function relay_search(string $query, int $limit = 5): array
    {
        $api_base = defined('TRUSTFUSION_API_BASE')
            ? TRUSTFUSION_API_BASE
            : 'https://reviews.webcitylab.com/wp-json/tf/v1';

        $r = wp_remote_get(
            add_query_arg(['q' => $query, 'limit' => $limit, 'site_url' => home_url()], $api_base . '/search'),
            ['timeout' => 15]
        );

        if (is_wp_error($r)) {
            return ['error' => 'Relay unavailable: ' . $r->get_error_message()];
        }

        $code = (int) wp_remote_retrieve_response_code($r);
        $d    = json_decode(wp_remote_retrieve_body($r), true) ?: [];

        if ($code !== 200 || empty($d['success'])) {
            return ['error' => $d['message'] ?? ('Relay search error HTTP ' . $code)];
        }

        return ['places' => $d['places'] ?? [], 'source' => 'relay'];
    }

    /**
     * Fetch reviews via relay (no user API key needed). Returns same flat shape as
     * maps_fetch_all so map_places_review_to_row() can process the result unchanged.
     * $cap is a sanity ceiling (see REQUEST_CAP); the relay decides how many
     * reviews are actually returned for a given request.
     *
     * @return array {reviews, name, rating, total, address, url, source:'gbp_relay'|'relay_full'|'relay_partial'}|{error: string}
     */
    public function relay_fetch_all(string $place_id, int $cap = 500): array
    {
        $api_base = defined('TRUSTFUSION_API_BASE')
            ? TRUSTFUSION_API_BASE
            : 'https://reviews.webcitylab.com/wp-json/tf/v1';

        $r = wp_remote_post($api_base . '/places-reviews', [
            'timeout' => 60,
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => wp_json_encode([
                'place_id' => $place_id,
                'cap'      => $cap,
                'site_url' => home_url(),
            ]),
        ]);

        if (is_wp_error($r)) {
            return ['error' => 'Relay unavailable: ' . $r->get_error_message()];
        }

        $code = (int) wp_remote_retrieve_response_code($r);
        $d    = json_decode(wp_remote_retrieve_body($r), true) ?: [];

        if ($code !== 200 || empty($d['success'])) {
            return ['error' => $d['message'] ?? ('Relay review error HTTP ' . $code)];
        }

        // Only 'gbp_relay'/'relay_full' mean the FULL set came back — safe to prune against.
        $source = ($d['source'] ?? '') === 'gbp_relay'
            ? 'gbp_relay'
            : (!empty($d['complete']) ? 'relay_full' : 'relay_partial');

        return [
            'reviews'  => $d['reviews']  ?? [],
            'name'     => $d['name']     ?? '',
            'rating'   => (float) ($d['rating']  ?? 0),
            'total'    => (int)   ($d['total']   ?? 0),
            'address'  => $d['address']  ?? '',
            'url'      => $d['url']      ?? '',
            'cid'      => $d['cid']      ?? '',
            'rs_debug' => $d['rs_debug'] ?? [],
            'source'   => $source,
        ];
    }

    /**
     * True if $source represents a fetch known to contain the COMPLETE review set
     * for a place, i.e. safe to prune local reviews not present in it. Partial
     * fetches (small API seeds where full pagination wasn't possible) must never
     * be used to prune — that would delete real reviews outside the fetched subset.
     */
    public static function is_complete_source(string $source): bool
    {
        return in_array($source, ['gbp_relay', 'relay_full'], true);
    }

    /**
     * Search for businesses by name using Places API (New) Text Search.
     * Returns up to 5 results. Requires a Maps/Places API key.
     *
     * @param string $query   Business name (e.g. "Les Anges Gardiennes")
     * @param string $api_key Google Maps / Places API key
     * @return array {places: [{place_id, name, address, rating, total}]}|{error: string}
     */
    public function places_text_search(string $query, string $api_key): array
    {
        if (!$query || !$api_key) {
            return ['error' => 'Missing query or API key.'];
        }

        $r = wp_remote_post('https://places.googleapis.com/v1/places:searchText', [
            'headers' => [
                'Content-Type'     => 'application/json',
                'X-Goog-Api-Key'   => $api_key,
                'X-Goog-FieldMask' => 'places.id,places.displayName,places.formattedAddress,places.rating,places.userRatingCount',
            ],
            'body'    => wp_json_encode(['textQuery' => $query, 'maxResultCount' => 5]),
            'timeout' => 15,
        ]);

        if (is_wp_error($r)) {
            return ['error' => $r->get_error_message()];
        }

        $code = (int) wp_remote_retrieve_response_code($r);
        $d    = json_decode(wp_remote_retrieve_body($r), true) ?: [];

        if ($code >= 400) {
            return ['error' => $d['error']['message'] ?? 'Places API error ' . $code];
        }

        $results = [];
        foreach ($d['places'] ?? [] as $p) {
            $results[] = [
                'place_id' => $p['id']                     ?? '',
                'name'     => $p['displayName']['text']     ?? '',
                'address'  => $p['formattedAddress']         ?? '',
                'rating'   => (float) ($p['rating']         ?? 0),
                'total'    => (int)   ($p['userRatingCount'] ?? 0),
            ];
        }

        return ['places' => $results];
    }

    /**
     * Fetch business details + up to 5 reviews from the New Places API (v1).
     * Uses the same API key and endpoint that powers the search box.
     */
    public function places_new_fetch(string $place_id, string $api_key): array
    {
        $fields = 'id,displayName,formattedAddress,rating,userRatingCount,googleMapsUri,reviews';
        $r = wp_remote_get(
            'https://places.googleapis.com/v1/places/' . rawurlencode($place_id),
            [
                'timeout' => 20,
                'headers' => [
                    'X-Goog-Api-Key'   => $api_key,
                    'X-Goog-FieldMask' => $fields,
                ],
            ]
        );

        if (is_wp_error($r)) {
            return ['error' => $r->get_error_message()];
        }

        $code = (int) wp_remote_retrieve_response_code($r);
        $d    = json_decode(wp_remote_retrieve_body($r), true) ?: [];

        if ($code >= 400) {
            $msg = $d['error']['message'] ?? ('Places API (New) HTTP ' . $code);
            return ['error' => $msg];
        }

        $reviews = [];
        foreach ($d['reviews'] ?? [] as $rev) {
            $auth = $rev['authorAttribution'] ?? [];
            $time = isset($rev['publishTime']) ? strtotime($rev['publishTime']) : 0;
            $reviews[] = [
                'author_name'       => $auth['displayName']              ?? '',
                'author_url'        => $auth['uri']                      ?? '',
                'profile_photo_url' => $auth['photoUri']                 ?? '',
                'rating'            => (int) ($rev['rating']             ?? 0),
                'text'              => $rev['text']['text']               ?? '',
                'time'              => $time,
                'relative_time'     => $rev['relativePublishTimeDescription'] ?? '',
            ];
        }

        return [
            'reviews' => $reviews,
            'name'    => $d['displayName']['text'] ?? '',
            'rating'  => (float) ($d['rating']         ?? 0),
            'total'   => (int)   ($d['userRatingCount'] ?? 0),
            'address' => $d['formattedAddress']         ?? '',
            'url'     => $d['googleMapsUri']            ?? '',
        ];
    }

    public function maps_fetch_all(string $place_id, string $api_key, int $cap = PHP_INT_MAX): array
    {
        // Primary: New Places API — same endpoint as search, guaranteed to work
        $base = $this->places_new_fetch($place_id, $api_key);
        if (!empty($base['error'])) {
            // Fallback: Old Places API
            $base = $this->places_old_details($place_id, $api_key, 'most_relevant');
        }
        if (!empty($base['error'])) {
            return $base;
        }

        $meta = [
            'name'    => $base['name']    ?? '',
            'rating'  => $base['rating']  ?? 0,
            'total'   => $base['total']   ?? 0,
            'address' => $base['address'] ?? '',
            'url'     => $base['url']     ?? '',
        ];

        // The public Places API only returns a handful per call; combine New +
        // Old API (newest sort), deduped — the relay covers the rest.
        $reviews = $base['reviews'] ?? [];
        $seen    = [];
        foreach ($reviews as $r) {
            $key = !empty($r['author_url']) ? $r['author_url'] : ($r['author_name'] . '|' . $r['time']);
            $seen[$key] = true;
        }
        $extra = $this->places_old_details($place_id, $api_key, 'newest');
        foreach ($extra['reviews'] ?? [] as $r) {
            $key = !empty($r['author_url']) ? $r['author_url'] : ($r['author_name'] . '|' . $r['time']);
            if (!isset($seen[$key])) {
                $reviews[] = $r;
                $seen[$key] = true;
            }
        }

        return array_merge($meta, [
            'reviews' => array_slice($reviews, 0, $cap),
            'source'  => 'places_new',
        ]);
    }

}
