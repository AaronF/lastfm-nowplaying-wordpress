# Last.fm Recent — Plugin Notes

A WordPress plugin that displays the user's most recently played Last.fm track via a shortcode. Single PHP file + one JS file; no build step required.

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

## How It Works

1. Shortcode sets `$should_enqueue = true` and returns the `<span>`.
2. `wp_footer` hook fires `maybe_enqueue_scripts()` — only loads the JS if the shortcode was on the page.
3. `wp_localize_script` passes `ajax_url` and a `nonce` to the JS.
4. JS (`assets/js/lastfm-recent.js`) calls the AJAX endpoint via `fetch()` with the nonce, then writes the result into the span(s).
5. PHP AJAX handler (`lfm_currently_playing_ajax`) verifies the nonce, calls `lfm_api_getrecenttracks()`, and returns JSON via `wp_send_json()`.
6. `lfm_api_getrecenttracks()` checks a 60-second transient (`lfmrcnt_recent_tracks`) before hitting the Last.fm API, to avoid redundant requests.

## Key Identifiers

- **Class:** `lastFmRecent` (singleton via `getInstance()`)
- **AJAX action:** `lastfm_currently_playing`
- **Nonce action:** `lfmrcnt_ajax_nonce`
- **Transient key:** `lfmrcnt_recent_tracks` (TTL: 60 seconds)
- **Script handle:** `lastfm-recent-js`

## Last.fm API

- **Endpoint:** `https://ws.audioscrobbler.com/2.0/`
- **Method used:** `user.getrecenttracks`
- The first track in the response (`recenttracks.track[0]`) is the most recent.
- If `date.uts` is absent on the track, it means it's currently playing (no timestamp yet); `elapsed_time` will be `null`.
