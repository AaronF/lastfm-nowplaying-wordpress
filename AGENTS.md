# Last.fm Recent — Plugin Notes

A WordPress plugin that displays the user's most recently played Last.fm track via a shortcode. Single PHP file + one JS file + one CSS file; no build step required.

## Shortcode

```
[lfm_currently_playing]
```

Renders a `<span class="lfm_currently_playing">` that gets populated via AJAX on page load, then refreshes every 90 seconds.

## Admin Settings

Stored as WordPress options, editable at **Settings → General**:

| Option key | Purpose |
|---|---|
| `lfmrcnt_settings_apikey` | Last.fm API key |
| `lfmrcnt_settings_profilename` | Last.fm username |
| `lfmrcnt_settings_show_albumart` | `'1'`/`''` — show the album thumbnail next to the track |

## How It Works

1. Shortcode sets `$should_enqueue = true` and returns the `<span>`.
2. `wp_footer` hook fires `maybe_enqueue_scripts()` — only loads the JS/CSS if the shortcode was on the page. Assets are versioned by `filemtime()` (via `asset_version()`) so every edit changes the `?ver=` URL and busts the browser cache.
3. `wp_localize_script` passes `ajax_url` to the JS.
4. JS (`assets/js/lastfm-recent.js`) calls the AJAX endpoint via `fetch()`, then builds DOM nodes (album art `<img>` + text) into the span(s). It polls every 90s via a `setTimeout` chain, skips polling while the tab is hidden, and backs off after consecutive failures (3m, 6m, 12m, capped at 15m). A 404 or any failure with no track on screen shows "Nothing playing right now"; a failure keeps a track that is already showing. For crawlers and headless browsers (`lfm_bot_pattern`, tested against `navigator.userAgent`) it makes no request at all and hides the span.
5. PHP AJAX handler (`lfm_currently_playing_ajax`) calls `get_latest_track()` and returns JSON via `wp_send_json()`: 200 with `name`, `artist`, `now_playing`, `elapsed_time`, `image`; on a Last.fm failure it serves the last good track with `now_playing: false`; 404 when there are no scrobbles or nothing is stored yet. It never returns 503. The endpoint is public read-only data, so there is no nonce (removed in 1.1.1 to avoid stale-nonce 403s on cached pages).
6. `get_latest_track()` checks the transient (`lfmrcnt_latest_track`) before calling `fetch_latest_track()`, which requests `limit=1` with a 10s timeout and validates the response (HTTP 200, no Last.fm error envelope). The transient holds a normalised result (`status` = `ok` / `empty` / `error`): 60s for success or empty, 30s for errors, so an outage can't trigger one API call per page view. Each success also updates the `lfmrcnt_last_good_track` option. Each failure goes through `api_failure()`, which stores the reason (API key redacted) in `lfmrcnt_last_api_error`, shown under Settings → General, and writes it to the PHP error log (temporary diagnostic).

## Key Identifiers

- **Class:** `lastFmRecent` (singleton via `getInstance()`)
- **Version constant:** `LFMRCNT_VERSION` (plugin version; asset cache-busting uses `filemtime()` instead, with this as a fallback)
- **AJAX action:** `lastfm_currently_playing`
- **Transient key:** `lfmrcnt_latest_track` (TTL: 60s success or empty / 30s failure)
- **Options:** `lfmrcnt_last_good_track` (fallback track, not autoloaded), `lfmrcnt_last_api_error` (last failure time + reason, not autoloaded)
- **Script handle:** `lastfm-recent-js`
- **Style handle:** `lastfm-recent-css` (`assets/css/lastfm-recent.css` — chip surround, bold `.lfm_currently_playing_label`, `.lfm_currently_playing_track`, `.lfm_currently_playing_art`)

## Last.fm API

- **Endpoint:** `https://ws.audioscrobbler.com/2.0/`
- **Method used:** `user.getrecenttracks` (with `limit=1` — only the most recent track is needed).
- The first track in the response (`recenttracks.track[0]`) is the most recent.
- The currently playing track carries `@attr.nowplaying === "true"`; this drives the `now_playing` flag in the AJAX response (and the "♫ Now playing" vs "Last played" prefix in the UI). When now playing, `date.uts` is absent and `elapsed_time` is `null`.
- Each track includes an `image` array (sizes `small`/`medium`/`large`/`extralarge`). `get_album_art()` picks one (preferring `medium`) when the album-art setting is on; it degrades gracefully if the array is absent.
