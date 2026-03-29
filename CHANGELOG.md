# Changelog

All notable changes to this project will be documented in this file.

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
