<?php
/**
 * Settings through the Settings API.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_Settings {

	const OPTION = 'darja_rihla_shield_settings';
	const GROUP  = 'darja_rihla_shield';

	/**
	 * Default values, including extra fields per module.
	 *
	 * @return array
	 */
	public static function defaults() {
		$modules = array();

		foreach ( Darja_Rihla_Shield_Plugin::bundled_modules() as $id => $info ) {
			$modules[ $id ] = Darja_Rihla_Shield_Plugin::default_enabled( $id, $info ) ? 1 : 0;
		}

		return array(
			'modules'          => $modules,
			'login_lockout'    => array(
				'max_attempts'    => 5,
				'window_minutes'  => 15,
				'lockout_minutes' => 30,
			),
			'security_headers' => array(
				'hsts'            => 0,
				'csp_report_only' => 0,
				'csp_presets'     => array(),
			),
			'bot_defense'      => self::bot_defense_defaults(),
			'privacy'          => array(
				'retention_days' => 30,
				'mask_ips'       => 0,
			),
			'rest'             => array(
				'restrict_index'     => 0,
				'allowed_namespaces' => implode( "\n", class_exists( 'Darja_Rihla_Shield_Rest_Guard' ) ? Darja_Rihla_Shield_Rest_Guard::default_namespaces() : array( 'oembed/1.0', 'wc', 'wc/store', 'fluentform', 'complianz' ) ),
			),
		);
	}

	/**
	 * @return array
	 */
	public static function bot_defense_defaults() {
		return array(
			'form_spam'             => 1,
			'decoys'                => 1,
			'ip_block'              => 0,
			'min_fill_seconds'      => 3,
			'block_hours'           => 24,
			'require_token'         => 1,
			'decoy_usernames'       => "admin2\nwpadmin",
			'fake_login_path'       => '/wp-login-old.php',
			'trap_path'             => '',
			'disposable_domains'    => self::default_disposable_domains(),
			'block_top_links'       => 1,
			'whitelist_ips'         => '',
			'abuseipdb_key'         => '',
			'abuseipdb_auto_report' => 0,
			'abuseipdb_check'       => 0,
			'abuseipdb_threshold'   => 75,
		);
	}

	/**
	 * @return string
	 */
	public static function default_disposable_domains() {
		return implode(
			"\n",
			array(
				'pokamail',
				'postlane',
				'letterio',
				'lettera',
				'kenzomail',
				'usmailerbox',
				'postnexa',
				'mailbox2000',
				'pokomail',
				'lettersboxmail',
				'avtovoz-av*',
			)
		);
	}

	/**
	 * Fills in missing keys without overwriting existing choices.
	 *
	 * @param mixed $saved
	 * @return array
	 */
	public static function merge_defaults( $saved ) {
		$defaults = self::defaults();
		if ( ! is_array( $saved ) ) {
			return $defaults;
		}

		if ( ! isset( $saved['modules'] ) || ! is_array( $saved['modules'] ) ) {
			$saved['modules'] = array();
		}

		foreach ( $defaults['modules'] as $id => $enabled ) {
			if ( ! array_key_exists( $id, $saved['modules'] ) ) {
				$saved['modules'][ $id ] = $enabled;
			} else {
				$saved['modules'][ $id ] = ! empty( $saved['modules'][ $id ] ) ? 1 : 0;
			}
		}

		foreach ( array( 'login_lockout', 'security_headers', 'bot_defense', 'privacy', 'rest' ) as $group ) {
			if ( ! isset( $saved[ $group ] ) || ! is_array( $saved[ $group ] ) ) {
				$saved[ $group ] = $defaults[ $group ];
				continue;
			}
			foreach ( $defaults[ $group ] as $key => $value ) {
				if ( ! array_key_exists( $key, $saved[ $group ] ) ) {
					$saved[ $group ][ $key ] = $value;
				}
			}
		}

		if ( isset( $saved['security_headers']['csp_presets'] ) && ! is_array( $saved['security_headers']['csp_presets'] ) ) {
			$saved['security_headers']['csp_presets'] = array();
		}

		$retention = isset( $saved['privacy']['retention_days'] ) ? (int) $saved['privacy']['retention_days'] : 30;
		if ( ! in_array( $retention, array( 7, 14, 30 ), true ) ) {
			$saved['privacy']['retention_days'] = 30;
		} else {
			$saved['privacy']['retention_days'] = $retention;
		}

		return $saved;
	}

	/**
	 * Creates the option on activation, or fills in missing keys. Generates a
	 * random trap path once, so no two sites share the same decoy URL.
	 *
	 * @return array
	 */
	public static function ensure_option() {
		$current = get_option( self::OPTION, false );
		$merged  = self::merge_defaults( is_array( $current ) ? $current : array() );

		if ( empty( $merged['bot_defense']['trap_path'] ) ) {
			$merged['bot_defense']['trap_path'] = self::generate_trap_path();
		}

		if ( false === $current ) {
			add_option( self::OPTION, $merged, '', false );
		} else {
			update_option( self::OPTION, $merged, false );
		}

		return $merged;
	}

	/**
	 * A random, site-specific trap path such as /hp-k3v9q2m7xa/.
	 *
	 * @return string
	 */
	public static function generate_trap_path() {
		$slug = strtolower( wp_generate_password( 10, false, false ) );
		$slug = preg_replace( '/[^a-z0-9]/', '', $slug );
		if ( ! is_string( $slug ) || strlen( $slug ) < 6 ) {
			$slug = substr( md5( uniqid( '', true ) ), 0, 10 );
		}

		return '/hp-' . $slug . '/';
	}

	/**
	 * @return array
	 */
	public function get() {
		$saved = get_option( self::OPTION, array() );

		return self::merge_defaults( $saved );
	}

	/**
	 * @param string $id
	 * @return bool
	 */
	public function is_enabled( $id ) {
		$all = $this->get();

		return ! empty( $all['modules'][ $id ] );
	}

	/**
	 * @param string $group
	 * @param string $key
	 * @param mixed  $fallback
	 * @return mixed
	 */
	public function get_value( $group, $key, $fallback = null ) {
		$all = $this->get();
		if ( isset( $all[ $group ] ) && is_array( $all[ $group ] ) && array_key_exists( $key, $all[ $group ] ) ) {
			return $all[ $group ][ $key ];
		}

		return $fallback;
	}

	/**
	 * Registers the setting. Called from the admin page.
	 */
	public function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Known keys only, with hard limits for numbers. Requires manage_options.
	 *
	 * @param mixed $input
	 * @return array
	 */
	public function sanitize( $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $this->get();
		}

		if ( ! is_array( $input ) ) {
			$input = array();
		}

		$known  = $this->known_module_ids();
		$posted = array();
		if ( isset( $input['modules'] ) && is_array( $input['modules'] ) ) {
			$posted = $input['modules'];
		}

		$modules = array();
		foreach ( $known as $id ) {
			$modules[ $id ] = empty( $posted[ $id ] ) ? 0 : 1;
		}

		$login_in = array();
		if ( isset( $input['login_lockout'] ) && is_array( $input['login_lockout'] ) ) {
			$login_in = $input['login_lockout'];
		}

		$headers_in = array();
		if ( isset( $input['security_headers'] ) && is_array( $input['security_headers'] ) ) {
			$headers_in = $input['security_headers'];
		}

		$bot_in = array();
		if ( isset( $input['bot_defense'] ) && is_array( $input['bot_defense'] ) ) {
			$bot_in = $input['bot_defense'];
		}

		$privacy_in = array();
		if ( isset( $input['privacy'] ) && is_array( $input['privacy'] ) ) {
			$privacy_in = $input['privacy'];
		}

		$rest_in = array();
		if ( isset( $input['rest'] ) && is_array( $input['rest'] ) ) {
			$rest_in = $input['rest'];
		}

		$existing = $this->get();
		$existing_bot = isset( $existing['bot_defense'] ) && is_array( $existing['bot_defense'] ) ? $existing['bot_defense'] : self::bot_defense_defaults();

		$existing_trap = isset( $existing_bot['trap_path'] ) && is_string( $existing_bot['trap_path'] ) && '' !== $existing_bot['trap_path'] ? $existing_bot['trap_path'] : self::generate_trap_path();

		$key = $this->sanitize_api_key( isset( $bot_in['abuseipdb_key'] ) ? $bot_in['abuseipdb_key'] : '', $existing_bot );

		if ( ! empty( $bot_in['abuseipdb_clear_key'] ) && ! self::abuseipdb_constant_defined() ) {
			$key = '';
		}

		if ( self::abuseipdb_constant_defined() ) {
			$key = isset( $existing_bot['abuseipdb_key'] ) && is_string( $existing_bot['abuseipdb_key'] ) ? $existing_bot['abuseipdb_key'] : '';
		}

		$retention = isset( $privacy_in['retention_days'] ) ? (int) $privacy_in['retention_days'] : 30;
		if ( ! in_array( $retention, array( 7, 14, 30 ), true ) ) {
			$retention = 30;
		}

		$namespaces = '';
		if ( class_exists( 'Darja_Rihla_Shield_Rest_Guard' ) ) {
			$parsed = Darja_Rihla_Shield_Rest_Guard::parse_namespaces( isset( $rest_in['allowed_namespaces'] ) ? $rest_in['allowed_namespaces'] : '' );
			$namespaces = implode( "\n", $parsed ? $parsed : Darja_Rihla_Shield_Rest_Guard::default_namespaces() );
		}

		return array(
			'modules'          => $modules,
			'login_lockout'    => array(
				'max_attempts'    => $this->clamp_int( isset( $login_in['max_attempts'] ) ? $login_in['max_attempts'] : 5, 1, 50, 5 ),
				'window_minutes'  => $this->clamp_int( isset( $login_in['window_minutes'] ) ? $login_in['window_minutes'] : 15, 1, 1440, 15 ),
				'lockout_minutes' => $this->clamp_int( isset( $login_in['lockout_minutes'] ) ? $login_in['lockout_minutes'] : 30, 1, 10080, 30 ),
			),
			'security_headers' => array(
				'hsts'            => empty( $headers_in['hsts'] ) ? 0 : 1,
				'csp_report_only' => empty( $headers_in['csp_report_only'] ) ? 0 : 1,
				'csp_presets'     => $this->sanitize_csp_presets( isset( $headers_in['csp_presets'] ) ? $headers_in['csp_presets'] : array() ),
			),
			'privacy'          => array(
				'retention_days' => $retention,
				'mask_ips'       => empty( $privacy_in['mask_ips'] ) ? 0 : 1,
			),
			'rest'             => array(
				'restrict_index'     => empty( $rest_in['restrict_index'] ) ? 0 : 1,
				'allowed_namespaces' => $namespaces,
			),
			'bot_defense'      => array(
				'form_spam'             => empty( $bot_in['form_spam'] ) ? 0 : 1,
				'decoys'                => empty( $bot_in['decoys'] ) ? 0 : 1,
				'ip_block'              => empty( $bot_in['ip_block'] ) ? 0 : 1,
				'min_fill_seconds'      => $this->clamp_int( isset( $bot_in['min_fill_seconds'] ) ? $bot_in['min_fill_seconds'] : 3, 1, 60, 3 ),
				'block_hours'           => $this->clamp_int( isset( $bot_in['block_hours'] ) ? $bot_in['block_hours'] : 24, 1, 168, 24 ),
				'require_token'         => empty( $bot_in['require_token'] ) ? 0 : 1,
				'decoy_usernames'       => $this->sanitize_lines( isset( $bot_in['decoy_usernames'] ) ? $bot_in['decoy_usernames'] : '', 20, 60 ),
				'fake_login_path'       => $this->sanitize_path( isset( $bot_in['fake_login_path'] ) ? $bot_in['fake_login_path'] : '/wp-login-old.php', '/wp-login-old.php' ),
				'trap_path'             => $this->sanitize_path( isset( $bot_in['trap_path'] ) ? $bot_in['trap_path'] : $existing_trap, $existing_trap ),
				'disposable_domains'    => $this->sanitize_lines( isset( $bot_in['disposable_domains'] ) ? $bot_in['disposable_domains'] : self::default_disposable_domains(), 200, 80 ),
				'block_top_links'       => empty( $bot_in['block_top_links'] ) ? 0 : 1,
				'whitelist_ips'         => $this->sanitize_ip_list( isset( $bot_in['whitelist_ips'] ) ? $bot_in['whitelist_ips'] : '' ),
				'abuseipdb_key'         => $key,
				'abuseipdb_auto_report' => empty( $bot_in['abuseipdb_auto_report'] ) ? 0 : 1,
				'abuseipdb_check'       => empty( $bot_in['abuseipdb_check'] ) ? 0 : 1,
				'abuseipdb_threshold'   => $this->clamp_int( isset( $bot_in['abuseipdb_threshold'] ) ? $bot_in['abuseipdb_threshold'] : 75, 1, 100, 75 ),
			),
		);
	}

	/**
	 * @return string[]
	 */
	public function known_module_ids() {
		$ids = array_keys( self::defaults()['modules'] );

		if ( class_exists( 'Darja_Rihla_Shield_Plugin' ) ) {
			$plugin = Darja_Rihla_Shield_Plugin::current();
			if ( $plugin && $plugin->registry() ) {
				$ids = array_unique( array_merge( $ids, $plugin->registry()->ids() ) );
			}
		}

		return $ids;
	}

	/**
	 * @param mixed  $value
	 * @param int    $min
	 * @param int    $max
	 * @param int    $default
	 * @return int
	 */
	private function clamp_int( $value, $min, $max, $default ) {
		if ( is_string( $value ) ) {
			$value = trim( $value );
		}
		if ( ! is_numeric( $value ) ) {
			return (int) $default;
		}

		$value = (int) $value;
		if ( $value < $min ) {
			return (int) $min;
		}
		if ( $value > $max ) {
			return (int) $max;
		}

		return $value;
	}

	/**
	 * @param mixed $value
	 * @param int   $max_lines
	 * @param int   $max_len
	 * @return string
	 */
	private function sanitize_lines( $value, $max_lines, $max_len ) {
		if ( ! is_string( $value ) ) {
			$value = '';
		}

		$lines  = preg_split( '/\r\n|\r|\n/', $value );
		$clean  = array();
		$count  = 0;
		if ( ! is_array( $lines ) ) {
			return '';
		}

		foreach ( $lines as $line ) {
			$line = sanitize_text_field( $line );
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$line = substr( $line, 0, $max_len );
			$clean[] = $line;
			$count++;
			if ( $count >= $max_lines ) {
				break;
			}
		}

		return implode( "\n", $clean );
	}

	/**
	 * @param mixed  $value
	 * @param string $default
	 * @return string
	 */
	private function sanitize_path( $value, $default ) {
		if ( ! is_string( $value ) ) {
			return $default;
		}

		$value = trim( $value );
		$value = wp_strip_all_tags( $value );
		$value = str_replace( array( ' ', '\\' ), '', $value );
		$value = preg_replace( '/[^a-zA-Z0-9\/._-]/', '', $value );
		if ( ! is_string( $value ) || '' === $value ) {
			return $default;
		}

		if ( 0 !== strpos( $value, '/' ) ) {
			$value = '/' . $value;
		}

		$reserved = array( '', '/wp-login.php', '/wp-admin', '/wp-json', '/wp-cron.php', '/xmlrpc.php', '/index.php', '/wp-content', '/wp-includes' );
		if ( in_array( strtolower( rtrim( $value, '/' ) ), $reserved, true ) ) {
			return $default;
		}

		if ( false !== strpos( $value, '..' ) ) {
			return $default;
		}

		if ( strlen( $value ) > 80 ) {
			return $default;
		}

		// Never turn an existing page or post into a decoy, or real visitors would get a 404.
		if ( function_exists( 'url_to_postid' ) && function_exists( 'home_url' ) && url_to_postid( home_url( $value ) ) > 0 ) {
			return $default;
		}

		return $value;
	}

	/**
	 * @param mixed $value
	 * @return string
	 */
	private function sanitize_ip_list( $value ) {
		if ( ! is_string( $value ) ) {
			$value = '';
		}

		$lines = preg_split( '/\r\n|\r|\n/', $value );
		$clean = array();
		if ( ! is_array( $lines ) ) {
			return '';
		}

		foreach ( $lines as $line ) {
			$line = trim( sanitize_text_field( $line ) );
			if ( '' === $line ) {
				continue;
			}

			if ( false !== strpos( $line, '/' ) ) {
				list( $ip, $bits ) = array_pad( explode( '/', $line, 2 ), 2, '' );
				$ip   = trim( $ip );
				$bits = (int) $bits;
				if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) && $bits >= 0 && $bits <= 32 ) {
					$clean[] = $ip . '/' . $bits;
				}
				continue;
			}

			if ( filter_var( $line, FILTER_VALIDATE_IP ) ) {
				$clean[] = $line;
			}

			if ( count( $clean ) >= 50 ) {
				break;
			}
		}

		return implode( "\n", $clean );
	}

	/**
	 * Whether the AbuseIPDB key is supplied from wp-config.php.
	 *
	 * @return bool
	 */
	public static function abuseipdb_constant_defined() {
		return defined( 'DARJA_RIHLA_SHIELD_ABUSEIPDB_KEY' );
	}

	/**
	 * Allowed CSP preset keys.
	 *
	 * @param mixed $value
	 * @return string[]
	 */
	private function sanitize_csp_presets( $value ) {
		$allowed = array( 'google_fonts', 'stripe', 'paypal', 'analytics' );
		$clean   = array();
		if ( ! is_array( $value ) ) {
			return $clean;
		}

		foreach ( $value as $item ) {
			$item = sanitize_key( (string) $item );
			if ( in_array( $item, $allowed, true ) ) {
				$clean[] = $item;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Stores a new key, or keeps the existing one when the field is empty or masked.
	 *
	 * @param mixed $posted
	 * @param array $existing_bot
	 * @return string
	 */
	private function sanitize_api_key( $posted, $existing_bot ) {
		$existing = '';
		if ( isset( $existing_bot['abuseipdb_key'] ) && is_string( $existing_bot['abuseipdb_key'] ) ) {
			$existing = $existing_bot['abuseipdb_key'];
		}

		if ( ! is_string( $posted ) ) {
			return $existing;
		}

		$posted = trim( $posted );
		if ( '' === $posted ) {
			return $existing;
		}

		if ( false !== strpos( $posted, '•' ) || 0 === strpos( $posted, '****' ) ) {
			return $existing;
		}

		$posted = sanitize_text_field( $posted );
		$posted = preg_replace( '/[^a-zA-Z0-9_-]/', '', $posted );
		if ( ! is_string( $posted ) || strlen( $posted ) < 8 || strlen( $posted ) > 128 ) {
			return $existing;
		}

		return $posted;
	}
}
