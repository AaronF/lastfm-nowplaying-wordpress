<?php
/**
 * Plugin Name:			Last.fm recent
 * Plugin URI:			https://github.com/AaronF/lastfm-nowplaying-wordpress
 * Description:			Display your currently playing last.fm item via a shortcode
 * Version:				1.2.1
 * Requires at least:	5.0
 * Requires PHP:		7.4
 * Author:				Aaron Fisher
 * Author URI:			https://aaronfisher.net
 * Text Domain:			last-fm-recent
 * Domain Path:			/languages
 */


if(!defined('LFMRCNT_VERSION')){
	define('LFMRCNT_VERSION', '1.2.1');
}

if(!class_exists("lastFmRecent")){
	class lastFmRecent {
		private static $instance = false;
		private $base_api_url = "https://ws.audioscrobbler.com/2.0/";
		private $transient_key = "lfmrcnt_latest_track";
		private $last_good_key = "lfmrcnt_last_good_track";
		private $last_error_key = "lfmrcnt_last_api_error";
		private $should_enqueue = false;

		private function __construct(){
			add_action('admin_init',	array($this, 'register_settings'));
			add_action('init',			array($this, 'register_shortcodes'));
			add_action('wp_footer',		array($this, 'maybe_enqueue_scripts'));

			//Register front end ajax endpoints
			add_action('wp_ajax_lastfm_currently_playing',			array($this, 'lfm_currently_playing_ajax'));
			add_action('wp_ajax_nopriv_lastfm_currently_playing',	array($this, 'lfm_currently_playing_ajax'));
		}

		public static function getInstance() {
			if (!self::$instance)
				self::$instance = new self;
			return self::$instance;
		}

		/**
		 * Register admin settings
		 */
		public function register_settings(){
			add_settings_section(
				'lfmrcnt_settings_section',
				'Last.fm Settings',
				array($this, 'lfmrcnt_settings_section_cb'),
				'general'
			);

			register_setting('general', 'lfmrcnt_settings_apikey', array(
				'sanitize_callback' => 'sanitize_text_field',
			));
			add_settings_field(
				'lfmrcnt_settings_apikey',
				'Last.fm API Key',
				array($this, 'lfmrcnt_settings_apikey_cb'),
				'general',
				'lfmrcnt_settings_section'
			);

			register_setting('general', 'lfmrcnt_settings_profilename', array(
				'sanitize_callback' => 'sanitize_text_field',
			));
			add_settings_field(
				'lfmrcnt_settings_profilename',
				'Last.fm Profile Name',
				array($this, 'lfmrcnt_settings_profilename_cb'),
				'general',
				'lfmrcnt_settings_section'
			);

			register_setting('general', 'lfmrcnt_settings_show_albumart', array(
				'sanitize_callback' => array($this, 'sanitize_checkbox'),
			));
			add_settings_field(
				'lfmrcnt_settings_show_albumart',
				'Show Album Art',
				array($this, 'lfmrcnt_settings_show_albumart_cb'),
				'general',
				'lfmrcnt_settings_section'
			);
		}

		//Normalise a checkbox option to '1' (on) or '' (off)
		public function sanitize_checkbox($value){
			return !empty($value) ? '1' : '';
		}

		//Show the most recent Last.fm failure, so it can be diagnosed without server log access
		public function lfmrcnt_settings_section_cb(){
			$last_error = get_option($this->last_error_key);
			if(!is_array($last_error) || empty($last_error['reason'])) return;

			$when = wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int)$last_error['time']);
			?>
			<p><strong>Last API error:</strong> <?php echo esc_html($when); ?> (<?php echo esc_html(human_time_diff((int)$last_error['time'])); ?> ago)<br>
			<code><?php echo esc_html($last_error['reason']); ?></code></p>
			<?php
		}

		//Setting - Last.fm API key
		public function lfmrcnt_settings_apikey_cb(){
			$setting = get_option('lfmrcnt_settings_apikey');
			?>
			<input type="text" name="lfmrcnt_settings_apikey" value="<?php echo isset( $setting ) ? esc_attr( $setting ) : ''; ?>">
			<?php
		}

		//Setting - Last.fm profile name
		public function lfmrcnt_settings_profilename_cb(){
			$setting = get_option('lfmrcnt_settings_profilename');
			?>
			<input type="text" name="lfmrcnt_settings_profilename" value="<?php echo isset( $setting ) ? esc_attr( $setting ) : ''; ?>">
			<?php
		}

		//Setting - Show album art alongside the track
		public function lfmrcnt_settings_show_albumart_cb(){
			$setting = get_option('lfmrcnt_settings_show_albumart');
			?>
			<label>
				<input type="checkbox" name="lfmrcnt_settings_show_albumart" value="1" <?php checked('1', $setting); ?>>
				Display the album thumbnail next to the track
			</label>
			<?php
		}

		/**
		 * Register front-end shortcodes
		 */
		public function register_shortcodes(){
			add_shortcode("lfm_currently_playing", array($this, "lfm_currently_playing_shortcode"));
		}

		//Shortcode - Display currently playing
		public function lfm_currently_playing_shortcode(){
			$this->should_enqueue = true;
			return "<span class='lfm_currently_playing'>Loading...</span>";
		}

		/**
		 * Enqueues scripts in wp_footer, but only if the shortcode was used on this page.
		 */
		public function maybe_enqueue_scripts(){
			if(!$this->should_enqueue) return;

			wp_enqueue_style('lastfm-recent-css',
				plugins_url('/assets/css/lastfm-recent.css', __FILE__),
				array(),
				$this->asset_version('/assets/css/lastfm-recent.css')
			);
			wp_enqueue_script('lastfm-recent-js',
				plugins_url('/assets/js/lastfm-recent.js', __FILE__),
				array(),
				$this->asset_version('/assets/js/lastfm-recent.js'),
				true
			);
			wp_localize_script('lastfm-recent-js', 'lastfm_recent', array(
				'ajax_url' => admin_url('admin-ajax.php'),
			));
		}

		/**
		 * Cache-busting version for a bundled asset: its file modification time,
		 * so every edit changes the `?ver=` query string and browsers can't serve
		 * a stale copy. Falls back to the plugin version if the file is missing.
		 */
		private function asset_version($relative_path){
			$file = plugin_dir_path(__FILE__) . ltrim($relative_path, '/');
			return file_exists($file) ? filemtime($file) : LFMRCNT_VERSION;
		}



		/**
		 * Latest track, shared by all visitors through a transient.
		 *
		 * Returns array('status' => 'ok', 'track' => array(...)), array('status' => 'empty')
		 * when the profile has no scrobbles, or array('status' => 'error') when Last.fm
		 * could not be reached. Successes are cached for 60s, failures for 30s, so the
		 * site makes at most one outbound call per window whatever the traffic.
		 */
		private function get_latest_track(){
			$cached = get_transient($this->transient_key);
			if(is_array($cached) && isset($cached['status'])){
				return $cached;
			}

			$result = $this->fetch_latest_track();

			if($result['status'] === 'error'){
				set_transient($this->transient_key, $result, 30);
				return $result;
			}

			set_transient($this->transient_key, $result, 60);
			if($result['status'] === 'ok'){
				update_option($this->last_good_key, $result['track'], false);
			}
			return $result;
		}

		//Call Last.fm and normalise the most recent track
		private function fetch_latest_track(){
			$api_key		= get_option('lfmrcnt_settings_apikey');
			$profile_name	= get_option('lfmrcnt_settings_profilename');
			if(!$api_key || !$profile_name){
				return $this->api_failure('Not configured: API key or profile name is empty', $api_key);
			}

			$url = add_query_arg(
				array(
					'method'	=> 'user.getrecenttracks',
					'user'		=> rawurlencode($profile_name),
					'api_key'	=> rawurlencode($api_key),
					'limit'		=> 1,
					'format'	=> 'json',
				),
				$this->base_api_url
			);

			$response = wp_remote_get(
				$url,
				array(
					'timeout' => 10,
				)
			);

			if(is_wp_error($response)){
				return $this->api_failure('WP_Error ' . $response->get_error_code() . ': ' . $response->get_error_message(), $api_key);
			}

			$code = (int)wp_remote_retrieve_response_code($response);
			$body = wp_remote_retrieve_body($response);
			$json = json_decode($body, true);

			// Never treat an HTTP error or a Last.fm error envelope (e.g. {"error":29,...})
			// as a valid payload: it would be served to every visitor for the cache window.
			if(isset($json['error'])){
				$message = isset($json['message']) ? $json['message'] : '';
				return $this->api_failure('HTTP ' . $code . ', Last.fm error ' . $json['error'] . ': ' . $message, $api_key);
			}
			if($code !== 200 || !isset($json['recenttracks'])){
				return $this->api_failure('HTTP ' . $code . ', unexpected body: ' . substr($body, 0, 200), $api_key);
			}

			$tracks = isset($json['recenttracks']['track']) ? $json['recenttracks']['track'] : array();
			// Last.fm returns a bare object instead of a list when there is only one track.
			if(isset($tracks['name'])){
				$tracks = array($tracks);
			}
			if(empty($tracks) || empty($tracks[0]['name'])){
				return array(
					'status' => 'empty',
				);
			}

			$last_track = $tracks[0];
			$now_playing = (isset($last_track['@attr']['nowplaying']) && $last_track['@attr']['nowplaying'] === 'true');

			return array(
				'status'	=> 'ok',
				'track'		=> array(
					'name'			=> sanitize_text_field($last_track['name']),
					'artist'		=> sanitize_text_field(isset($last_track['artist']['#text']) ? $last_track['artist']['#text'] : ''),
					'image'			=> $this->get_album_art($last_track),
					'now_playing'	=> $now_playing,
					// A now-playing track has no timestamp; record when it was seen so the
					// last-good fallback can still say roughly how long ago it was.
					'uts'			=> isset($last_track['date']['uts']) ? (int)$last_track['date']['uts'] : time(),
				),
			);
		}

		//Record why a call failed and return the error result
		private function api_failure($reason, $api_key = ''){
			if($api_key){
				$reason = str_replace($api_key, '***', $reason);
			}

			update_option(
				$this->last_error_key,
				array(
					'time'		=> time(),
					'reason'	=> $reason,
				),
				false
			);

			// TEMP diagnostic: remove once the cause of the failures is confirmed.
			error_log('[lastfm-recent] Last.fm request failed: ' . $reason);

			return array(
				'status' => 'error',
			);
		}

		//Shape a stored track into the JSON the front end expects
		private function format_track($track, $now_playing){
			return array(
				'name'			=> $track['name'],
				'artist'		=> $track['artist'],
				'now_playing'	=> $now_playing,
				'elapsed_time'	=> ($now_playing || empty($track['uts'])) ? null : $this->get_elapsed_time((int)$track['uts']),
				'image'			=> isset($track['image']) ? $track['image'] : null,
			);
		}

		public function lfm_currently_playing_ajax(){
			$result = $this->get_latest_track();

			if($result['status'] === 'ok'){
				wp_send_json($this->format_track($result['track'], !empty($result['track']['now_playing'])));
			}

			if($result['status'] === 'error'){
				// Last.fm is unavailable: serve the last good track instead of an error.
				$last_good = get_option($this->last_good_key);
				if(is_array($last_good) && !empty($last_good['name'])){
					wp_send_json($this->format_track($last_good, false));
				}
			}

			// No scrobbles, or a failure with nothing stored yet: "Nothing playing right now".
			wp_send_json_error(null, 404);
		}

		/**
		 * Pick an album thumbnail URL for a track, or null.
		 * Returns null when the album-art setting is off, the image array is
		 * absent (the API sometimes omits it), or no usable URL is present.
		 */
		private function get_album_art($track){
			if(get_option('lfmrcnt_settings_show_albumart') !== '1'){
				return null;
			}
			if(empty($track["image"]) || !is_array($track["image"])){
				return null;
			}

			$by_size = array();
			foreach($track["image"] as $img){
				if(!empty($img["#text"]) && isset($img["size"])){
					$by_size[$img["size"]] = $img["#text"];
				}
			}

			// Prefer medium, fall back through the other sizes.
			foreach(array("medium", "large", "small", "extralarge") as $size){
				if(!empty($by_size[$size])){
					return esc_url_raw($by_size[$size]);
				}
			}

			return null;
		}

		/**
		 * Credit: https://stackoverflow.com/a/9619947
		 */
		private function get_elapsed_time($time){
			if(!is_numeric($time)){
				$time = strtotime($time);
			}

			$periods = array("second", "minute", "hour", "day", "week", "month", "year", "age");
			$lengths = array("60","60","24","7","4.35","12","100");

			$now = time();

			$difference = $now - $time;
			if ($difference <= 10 && $difference >= 0){
				return $tense = 'just now';
			} elseif($difference > 0) {
				$tense = 'ago';
			} elseif($difference < 0) {
				$tense = 'later';
			}

			for($j = 0; $difference >= $lengths[$j] && $j < count($lengths)-1; $j++) {
				$difference /= $lengths[$j];
			}

			$difference = round($difference);

			$period = $periods[$j] . ($difference >1 ? 's' :'');
			return "{$difference} {$period} {$tense} ";
		}
	}

	lastFmRecent::getInstance();
}
?>
