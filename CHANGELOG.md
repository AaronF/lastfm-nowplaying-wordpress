# Changelog

All notable changes to this project will be documented in this file.

## [1.2.2] - 2026-12-20

### Performance
- The widget no longer runs for crawlers and headless browsers (Googlebot, Bingbot, Lighthouse and the like, detected from the user agent). Each widget request is an uncacheable call that starts all of WordPress, and search engines triggered one every time they rendered a page. For them the `<span>` is hidden instead, so "Loading..." is not what gets indexed

## [1.2.1] - 2026-12-13

### Fixed
- The AJAX endpoint no longer returns HTTP 503 when Last.fm can't be reached. It now serves the last good track (with `now_playing: false`), or a 404 ("Nothing playing right now") if no track has been stored yet
- The widget no longer stays on "Loading..." after a failed request: it shows "Nothing playing right now", or keeps the track already on screen
- A single track returned by Last.fm as a bare object (not a list) is now handled

### Changed
- `wp_remote_get` now uses an explicit 10-second timeout
- The transient now stores the normalised track (key `lfmrcnt_latest_track`) instead of the raw API body; the last good track is kept in the `lfmrcnt_last_good_track` option
- Front-end polling backs off after consecutive failures (3m, 6m, 12m, capped at 15m) and resets to 90s on success; overlapping requests are skipped

### Added
- The most recent Last.fm failure reason is stored in `lfmrcnt_last_api_error` and shown under Settings → General → Last.fm Settings. Failures are also written to the PHP error log (temporary, until the cause is confirmed)

## [1.2.0] - 2026-06-11

### Added
- "♫ Currently listening to" vs "Last listened to" indicator, driven by Last.fm's `@attr.nowplaying` flag rather than inferring from a missing timestamp
- Optional album art — a "Show Album Art" setting (Settings → General) renders the album thumbnail next to the track
- Bundled front-end stylesheet (`assets/css/lastfm-recent.css`): the output now renders as a bordered, padded chip with a bold label inline with the album thumbnail. Uses neutral translucent tints so it stays legible on both light and dark backgrounds.

### Fixed
- Front-end assets (JS + CSS) are now cache-busted by their file modification time instead of a hardcoded `1.0.0`, so any edit changes the `?ver=` URL and browsers can't serve a stale copy
- Front-end init no longer depends on the `window` `load` event — it runs on `readyState`/`DOMContentLoaded` instead, so the widget still initialises when an optimiser (e.g. LiteSpeed JS defer/delay) injects the script after `load` has already fired
- Last.fm/HTTP error responses are no longer cached as if they were valid — the handler checks for HTTP 200 and rejects Last.fm error envelopes before caching, so a transient API error no longer sticks for the full cache window
- Removed nonce verification from the AJAX handler to prevent 403 errors on cached pages. The nonce was being embedded in cached HTML and would become stale before the cache expired, causing all subsequent requests to fail with `-1`. The endpoint is read-only public data, so CSRF protection provides no meaningful security benefit here. The now-unused `$nonce_action` property was removed along with it.

### Performance
- API request now sends `limit=1` — only the most recent track is fetched instead of the default 50
- Added a 30-second negative cache so an API outage triggers at most one outbound request per window instead of one per page view
- Front-end polling pauses while the browser tab is hidden and refreshes on return

### Changed
- Render the output via DOM nodes (`textContent` / `createElement`) instead of `innerHTML` string concatenation, wrapping the label and track text in their own `.lfm_currently_playing_label` / `.lfm_currently_playing_track` elements for styling hooks

## [1.1.0] - 2026-03-29

### Fixed
- `class_exists()` guard now correctly checks for `"lastFmRecent"` — singleton protection was silently not working
- `$instance` property now has explicit `private static` visibility modifier

### Security
- API requests now use HTTPS instead of HTTP
- AJAX endpoint now requires a nonce (`check_ajax_referer`) to prevent CSRF
- Both `register_setting()` calls now include `sanitize_text_field` as a sanitize callback
- API response fields are sanitized with `sanitize_text_field()` before being returned
- Replaced `echo json_encode()` + `die()` with `wp_send_json()` / `wp_send_json_error()`

### Changed
- Script enqueue moved out of shortcode callback and into a `wp_footer` hook — scripts only load when the shortcode is present on the page
- `wp_remote_get()` result is now checked with `is_wp_error()` before use
- API URL built with `add_query_arg()` instead of string interpolation
- Removed jQuery dependency; frontend now uses native `fetch()`
- Updated `var` to `const`/`let` in JavaScript
- Bumped minimum PHP requirement from 7.0 to 7.4

### Performance
- Added 60-second transient cache for Last.fm API responses — all visitors share one API call per cache window

## [1.0.0] - Initial release

- `[lfm_currently_playing]` shortcode to display most recently played Last.fm track
- Admin settings for API key and profile name (Settings → General)
- Auto-refreshes every 90 seconds via AJAX
