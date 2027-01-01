=== TrustFusion — Show Reviews from Google Business Profile ===
Contributors: forkanhossain
Donate link: https://wise.com/pay/me/mdforkanh
Tags: google reviews, reviews slider, google business profile, review widget, testimonials
Requires at least: 5.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show Google reviews on your site with grid, list, carousel & slider layouts, review schema markup and multi-location support. No API key needed.

== Description ==

**TrustFusion is a free Google reviews plugin for WordPress.** Connect your Google Business Profile, choose a layout, copy the shortcode, and display your Google reviews and star rating on any page. No Google API key and no coding required.

Reviews are stored on your own server instead of being loaded from Google on every page view, so pages stay fast. TrustFusion also adds **JSON-LD `AggregateRating` schema markup** using your business's real Google rating and review count, which can help your listing qualify for star ratings in search results.

= Video guide =

Watch how to connect your business, choose a layout and add the shortcode to a page:

https://youtu.be/47akSQqBohU

= Google review layouts =

Use a different layout in every shortcode:

* **Grid** — responsive review cards, with "Read more" on long reviews.
* **Grid – Scroll Excerpt** — the same grid, with each review scrolling inside its card.
* **List** — one review per row, with "Read more" on long reviews.
* **List – Scroll Excerpt** — the same list, with scrolling review text.
* **Carousel** — a full-width review slider with your business header, arrows, dots and auto-play, moving one review at a time. Drag with the mouse or swipe on touch screens.
* **Carousel – Inline** — a slider with your business logo, star rating and "review us on Google" button on the left, and scrollable review cards on the right.

= Features =

* Connect a Google Business Profile through the built-in relay, with no Google API key. You can add your own Google Maps/Places API key for direct access.
* **Shortcode builder** on the Overview page: choose a layout and the number of reviews, tick what to show, then copy the finished shortcode.
* **Show or hide** the business header, rating, company address, "View on Google" button, "Write a Review" button and review date, globally in Settings or per shortcode.
* **Business logo** — pick one per business from the Media Library. It falls back to your site logo, then your site icon.
* **Multi-location support** — show each business separately or merge several into one review feed.
* **Hide or show individual reviews** without deleting them.
* **Lightweight** — CSS and JavaScript load only on pages that use the shortcode (default setting).
* Works with any theme and any editor that supports shortcodes.
* Reviews are fetched when you connect a business, when you reactivate the plugin, or when you click "Sync Reviews Now" (up to once a month per business). The Free plan has no background sync. [TrustFusion Pro](https://reviews.webcitylab.com/) adds weekly automatic syncing and unlimited manual sync.

= Shortcode examples =

Default layout: `[trustfusion_reviews]`

Carousel: `[trustfusion_reviews id="1" layout="carousel" limit="10"]`

Carousel with business logo: `[trustfusion_reviews id="1" layout="carousel-inline-option-main"]`

Grid or list with scrolling reviews: `[trustfusion_reviews id="1" layout="grid-scroll-excerpt"]` or `[trustfusion_reviews id="1" layout="list-scroll-excerpt"]`

Hide the address and the buttons: `[trustfusion_reviews id="1" show_address="no" show_view_button="no" show_review_button="no"]`

Several locations in one feed: `[trustfusion_reviews ids="1,2,3"]`

Attributes: `id`, `place_id`, `ids`, `layout`, `limit`, `show_header`, `show_rating`, `show_address`, `show_view_button`, `show_review_button`, `show_date` (each `yes` or `no`). Layouts: `grid`, `grid-scroll-excerpt`, `list`, `list-scroll-excerpt`, `carousel`, `carousel-inline-option-main`.

[TrustFusion Pro](https://reviews.webcitylab.com/) is a separate plugin, sold directly at reviews.webcitylab.com (not listed on or distributed through WordPress.org), with official Google OAuth connect and a higher review-sync ceiling for licensed sites.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or search for "TrustFusion" under **Plugins → Add New**.
2. Activate the plugin.
3. Go to **TrustFusion → Add New** and connect your Google Business Profile.
4. Open **TrustFusion → Overview**, choose a **Layout** and the number of reviews, then click **Copy**.
5. Paste the shortcode into a page, post or widget. In the block editor, use a **Shortcode** block.
6. Optional: click **Set Logo** on the Overview page to show your business logo in the carousel layouts.

== Frequently Asked Questions ==

= How do I show Google reviews on my WordPress site? =
Connect your Google Business Profile under **TrustFusion → Add New**, choose a layout in the shortcode builder on the **Overview** page, and paste the shortcode into any page or post.

= Do I need a Google API key? =
No. The built-in TrustFusion relay fetches reviews without one. You can optionally add your own Google Maps/Places API key in Settings.

= Which layouts are available? =
Grid, Grid – Scroll Excerpt, List, List – Scroll Excerpt, Carousel and Carousel – Inline.

= What are the Scroll Excerpt layouts? =
Grid and List shorten long reviews with "Read more". The Scroll Excerpt layouts keep cards the same height and let visitors scroll inside the review to read it in full.

= Can visitors drag or swipe the carousel? =
Yes. Both carousel layouts support mouse drag, touch swipe, arrows and dots, and move one review at a time. Auto-play pauses while the visitor hovers over them or uses the keyboard, and is off for visitors who prefer reduced motion.

= How do I add my business logo? =
Go to **TrustFusion → Overview**, click **Set Logo** and choose an image from the Media Library. Without one, TrustFusion uses your site logo, then your site icon.

= How do I hide the address, "View on Google" or "Write a Review"? =
Untick them under **TrustFusion → Settings → Display Options** to change the default everywhere, or untick them in the shortcode builder on the **Overview** page to change one shortcode. You can also add `show_address="no"`, `show_view_button="no"` or `show_review_button="no"` to the shortcode yourself.

= Does it add review schema markup? =
Yes. It outputs JSON-LD `AggregateRating` markup using your business's real Google rating and review count. Google decides whether to show rich results, so they can't be guaranteed.

= How often are reviews synced? =
When you connect a business and when you reactivate the plugin. "Sync Reviews Now" refreshes a business up to once a month through the relay, and the Overview page shows when the next sync is available. With your own Google Maps/Places API key, manual sync works anytime on your own Google quota.

= How many reviews can I display? =
The plugin sets no limit of its own. It shows what the relay or your own API key returns, and you can set `limit` in the shortcode. Without a TrustFusion Pro license, the shared relay currently returns up to 10 reviews per business.

= Can I show reviews from multiple locations? =
Yes. Connect as many businesses as you like and show them separately, or merge several with the `ids` attribute.

= Can I hide a review? =
Yes, from **Manage Reviews**, or with the "Hide review" button administrators see on the front end (in carousels it appears when you point at a card). Hidden reviews are excluded from the page and from the schema rating.

= Will it slow down my site? =
No. Reviews are stored in your database, and the plugin's CSS and JavaScript load only on pages that use the shortcode.

= Does it work with page builders? =
Yes, wherever shortcodes are supported, including the block editor's Shortcode block.

= Is it free? =
Yes. TrustFusion Free has no license key. [TrustFusion Pro](https://reviews.webcitylab.com/) is an optional separate plugin with official Google OAuth connect and weekly automatic syncing.

== Screenshots ==

1. Carousel – Inline layout with business logo and scrollable review cards.
2. Full-width Carousel layout.
3. Grid layout.
4. Grid – Scroll Excerpt layout.
5. List layout.
6. Shortcode builder on the Overview page.
7. Connect a Google Business Profile.
8. Overview page with the Set Logo option.

== External services ==

This plugin connects to external services to fetch and display your Google reviews. Details below.

1. **Google Business Profile API / Google Places API**
Used to search for your business and fetch its reviews, rating, and business details for display on your site. This happens when: you search for a business on the "Add New" admin page, you connect a business (via the TrustFusion relay, or your own Google Maps/Places API key if you've added one), you reactivate the plugin, or you click "Sync Reviews Now" (up to once a month per business). Data sent to Google includes your search query and/or the connected business's Google Place ID.
This service is provided by Google LLC — [Google APIs Terms of Service](https://developers.google.com/terms) — [Google Privacy Policy](https://policies.google.com/privacy).

2. **TrustFusion Relay (reviews.webcitylab.com)**
When you connect a business without entering your own Google API key (the default, key-free path), this plugin sends your site URL and the connected business's Google Place ID to reviews.webcitylab.com — a service operated by Web City Lab (this plugin's developer) — which fetches the review data on your behalf. This plugin doesn't impose any review-count limit of its own; the relay itself currently returns up to 10 reviews per business for requests without a paid TrustFusion Pro license, to keep the shared, free service sustainable.
This service is provided by Web City Lab — [Terms of Service](https://reviews.webcitylab.com/terms-of-service-trustfusion/) — [Privacy Policy](https://reviews.webcitylab.com/privacy-policy-trustfusion/) — [Data Deletion Policy](https://reviews.webcitylab.com/data-deletion-policy-trustfusion/).

== Changelog ==

= 2.2.0 =
* Improved: both carousel layouts now line up with the edges of your page content. The arrows sit on the card edges, and move inside automatically where there is no room.
* Changed: the carousel arrows, auto-play and swipe now move one review at a time.
* New: the Overview page shows when the next manual sync is available.
* Fixed: a failed sync no longer starts the one-month wait.
* Fixed: review dates such as "a month ago" stayed the same until the next sync. They are now worked out from the date the review was written (after your next sync).
* Improved: reviews are listed newest first by the date they were written, including in the merged multi-location feed.
* Fixed: the last line of a long review could be cut in half inside its card.
* Fixed: the carousel could speed up after using the arrows. It now also pauses for keyboard users, and does not auto-play for visitors who prefer reduced motion.
* Fixed: carousel arrows are hidden when all reviews already fit.
* Improved: the administrator "Hide review" button in carousels appears only when you point at a card.
* Improved: faster page loads — the database structure is now checked only after an update instead of on every request.
* Fixed: a changed business logo now shows right away on sites with a page cache.

= 2.1.2 =
* New: **"Powered by Google" text** can be shown or hidden in the Carousel – Inline layout (TrustFusion → Settings → Display Options, or `show_powered_by="no"` on the shortcode).
* New: company names and reviewer names are now links. The company name opens the business's Google reviews page; a reviewer's name opens their Google profile (or the business's reviews page when Google doesn't provide one). Reviewer profile links appear after the next review sync.
* Improved: all layouts now use the same orange star colour, and carousel dots and arrow hover use it too; the active review dot stands out.
* Improved: the Carousel – Inline layout stays side by side on tablets and large phones, shows one review at a time on tablet and smaller, and only stacks on small phones. Other layouts were tuned for small screens too.
* Improved: on phones the Carousel – Inline company logo sits beside the name and rating, and the review card uses the full width with the arrows on its edges.
* Changed: the inline layout button now reads "Review us on".
* Fixed: stray gaps between the reviewer name, date and stars (and in the company panel) when the shortcode sits in a theme template or post; the "Review us on" button text and Google icon now stay on one line.

= 2.1.1 =
* New: **Display Options** — show or hide the business header, rating, company address, "View on Google" button, "Write a Review" button and review date. Set the defaults under TrustFusion → Settings, or override them per shortcode (`show_address="no"` and so on) with the shortcode builder.
* Fixed: reviewer photo, name, date and star rating are now consistently aligned in every layout, even when the theme restyles headings, links or spacing, and in narrow cards.
* Fixed: carousels showed a blank last page in narrow containers. The number of cards per view now follows the carousel's own width, and the last page lines up with the final card.
* Fixed: business logos are shown in full, never cropped.
* Fixed: "View on Google" and "Write a Review" buttons keep their proportions on themes with large button or link styles.

= 2.1.0 =
* New: **Carousel – Inline** layout (`layout="carousel-inline-option-main"`) — business logo, star rating, "Based on N reviews" and a "review us on Google" button on the left, with scrollable review cards on the right.
* New: **Grid – Scroll Excerpt** and **List – Scroll Excerpt** layouts (`grid-scroll-excerpt`, `list-scroll-excerpt`) — full reviews scroll inside the card instead of using "Read more".
* New: **Shortcode builder** on the Overview page — pick a layout and the number of reviews, see a short description of the layout, and copy the finished shortcode. The Default Layout setting uses the same list.
* New: **Business logo** — choose a logo per business from the Media Library (TrustFusion → Overview → Set Logo). Used in the carousel layouts; falls back to the site logo, then the site icon.
* New: **Drag and swipe** navigation on both carousel layouts (mouse drag and touch swipe), alongside arrows and dots.
* Improved: the Carousel layout now shows full reviews in scrollable cards (no "Read more"), has a smooth slide transition, and uses refreshed, vertically-centred arrow buttons.
* Improved: consistent, thin rounded scrollbars in Chrome/Edge (no more old-style arrow buttons), and respect for the "reduce motion" accessibility setting.
* Improved: updated readme, tags and documentation, plus a video setup guide.

= 2.0.9 =
* Fixed: running TrustFusion Free and TrustFusion Pro active on the same site at once caused a fatal PHP error (both plugins declared identically-named internal classes). Free's internal classes are now uniquely named so this can never collide, regardless of which plugin happens to load first.
* Added: if TrustFusion Pro is detected active, Free now automatically deactivates itself with an explanatory notice — the two aren't meant to run together, and Pro is a full superset, so there's nothing Free adds once Pro is active. Connected businesses and reviews are untouched.

= 2.0.8 =
* Brought back: the "Sync Reviews Now" button, removed in 2.0.7 — it's limited to once a month per business (matching the relay's own once-a-month-per-IP cache) so it still can't be used to repeatedly hit the shared relay. There's still no automatic/background sync at all; this is the only on-demand refresh option on the Free plan.

= 2.0.7 =
* Removed: the "Sync Reviews Now" manual button and the monthly background WP-Cron sync. The Free plugin now only ever fetches reviews once when you connect a business, plus once more if you reactivate the plugin — ongoing/on-demand syncing is a TrustFusion Pro feature. Sites upgrading from an older version with the background sync already scheduled have it cleared automatically.
* Removed: the "Auto-Sync" toggle from Settings, since there's no background sync left to toggle.

= 2.0.6 =
* Removed the remaining promotional links to TrustFusion Pro from the admin UI (Plugins list row action and dashboard banner).
* Reworded the "Connect & Fetch Reviews" helper text for accuracy.
* Plugin activation now re-syncs connected businesses immediately, instead of waiting on the throttled background/manual sync.

= 2.0.5 =
* Removed the plugin's own hardcoded 10-review cap on fetching, storing, and displaying reviews (`TrustFusion_Shortcode::REVIEW_CAP`). This plugin no longer imposes any review-count limit of its own; it fetches and shows whatever the TrustFusion Relay returns, and the relay independently caps unlicensed/free requests to keep the shared service sustainable (see the "External services" section below). Site owners can still set an explicit `limit` on the `[trustfusion_reviews]` shortcode.
* Reworded the description and readme to reflect the above — the review-count limit was never something this plugin's own code needs to enforce.
* Removed the "Connect Official Google Business Profile (TrustFusion Pro)" upsell link from the Add New page for this submission — to be reintroduced later.

= 2.0.4 =
* Author changed from "Web City Lab" to a personal name (matches the WordPress.org account/Contributors); Author URI now points to a personal GitHub profile. The previous Author URI/Donate link (webcitylab.com) was unreachable during a plugin review check.
* Donate link changed to a personal Wise payment link, for the same reason.
* Manual "Sync Reviews Now" via the TrustFusion relay is now limited to once a month per business, matching the automatic sync cadence (was once a day), to keep shared relay usage sustainable. Add your own free Google Maps/Places API key in Settings to sync manually anytime instead — that path was always immediate and still is.
* Fixed a stale reference to "OAuth tokens" in the plugin-delete confirmation dialog; this plugin hasn't stored any since Google OAuth moved to TrustFusion Pro in v2.0.0.
* Corrected a docblock on an internal repository method that inaccurately described a 10-review cap it doesn't itself enforce (the cap is applied by the caller).

= 2.0.3 =
* Removed the "Powered by Google" attribution feature entirely (was an opt-in Settings toggle; not needed).
* Removed the optional async-CSS preload toggle — it rewrote an already-enqueued stylesheet's tag via `style_loader_tag`, which repeatedly triggered plugin-review false positives for unenqueued CSS. Not worth the friction for an optional perf toggle.

= 2.0.2 =
* Fixed Plugin Check warnings on the `wait` query parameter (uses `absint( wp_unslash( ... ) )` now, the recognized WP sanitization pattern).

= 2.0.1 =
* Manual "Sync Reviews Now" is now limited to once a day per business, to keep shared relay API usage sustainable across every Free install. Automatic background sync (about once a month) is unaffected. TrustFusion Pro has no such limit.
* Tested up to WordPress 7.1.

= 2.0.0 =
* This plugin is now Free-only and fully self-contained — no license key, no locked/limited built-in features. TrustFusion Pro is a separate plugin distributed outside WordPress.org.
* Official Google OAuth connect moved to TrustFusion Pro; this plugin uses the key-free TrustFusion relay only.
* Fixed: JSON-LD review text could contain a literal `</script>` sequence, breaking out of the schema markup.
* "Powered by Google" credit is now an opt-in Settings toggle instead of always-on.
* "Based on X reviews" and the JSON-LD rating now reflect the business's real Google review count, not just the reviews stored locally.
* Renamed all AJAX actions/nonces to a `trustfusion_` prefix; removed an unused, unreachable secondary OAuth code path.
* Plugin renamed to "TrustFusion — Show Reviews from Google Business Profile".

= 1.2.5 =
* Fixed: an invalid or expired license key saved in Settings couldn't be cleared from the admin UI — the "Deactivate" button only appeared for a currently-valid license, so a stale/rejected key would keep reappearing in the field after every save. A "Clear" button is now shown next to "Activate" whenever a key is saved, regardless of its current validity.

= 1.2.4 =
* Free plan's automatic background sync now runs about once a month instead of weekly, to keep unattended Google API usage sustainable on a plan with no associated revenue. Paid plans are unaffected (still weekly). The manual "Sync Reviews Now" button works immediately on any plan regardless of this schedule.

= 1.2.3 =
* Removed a leftover developer debug tool from the My Businesses admin page (reachable via an undocumented query string) that dumped internal diagnostics and wrote to the reviews table on a plain, un-nonced GET request.

= 1.2.2 =
* Removed a Google Maps internal-endpoint fallback used for fetching extra reviews via a user-supplied API key; the plugin now only calls Google's official, public Places API endpoints.
* Fixed `uninstall.php` referencing incorrect database table names (data removal on uninstall now actually removes all plugin tables).
* Added "External services" disclosure section to this readme.

= 1.2.1 =
* Code-quality pass: prepared-statement corrections, input sanitization/escaping fixes, gated debug logging behind WP_DEBUG, corrected readme metadata.

= 1.2.0 =
* Multi-location connect and merged shortcode display.
* Hide/show individual reviews from the admin.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 2.2.0 =
Carousels now line up with your content and move one review at a time, with fixes for auto-play and failed syncs, and faster page loads. Review dates update after your next sync.

= 2.1.2 =
Adds a Powered by Google toggle, linked company and reviewer names, consistent orange stars and dots, tighter card spacing and better tablet and phone layouts. Reviewer profile links appear after the next review sync.

= 2.1.1 =
Adds options to show or hide the address and buttons, and fixes review card alignment, cropped logos and blank carousel pages. No settings changes required.

= 2.1.0 =
Adds the Carousel – Inline layout, scrollable Grid/List layouts, a shortcode builder, per-business logos and drag/swipe carousels. No settings changes required; existing shortcodes keep working.

= 2.0.5 =
Removed the plugin's own 10-review cap on fetch/store/display — the relay enforces its own limit for unlicensed requests server-side. No settings changes required.

= 2.0.4 =
Author/Donate links updated. Manual "Sync Reviews Now" via the relay is now once a month (was once a day), matching automatic sync — add your own free Google API key in Settings for anytime manual sync.

= 2.0.1 =
Manual "Sync Reviews Now" is now limited to once a day per business on the Free plan. No settings changes required.

= 2.0.0 =
License key/Pro features removed from this plugin — install TrustFusion Pro separately for unlimited reviews and official OAuth connect.

= 1.2.2 =
Removed a non-public Google endpoint call and fixed uninstall data cleanup. No settings changes required.

= 1.2.1 =
Code-quality and security hardening update. No settings changes required.
