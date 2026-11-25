<?php
/**
 * Decoys: fake login, hidden link and enumeration as signals.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_Decoys {

	/**
	 * @var bool
	 */
	private static $flagged = false;

	/**
	 * Registers hooks.
	 */
	public function boot() {
		add_action( 'init', array( $this, 'intercept_paths' ), 0 );
		add_filter( 'authenticate', array( $this, 'check_username_auth' ), 20, 3 );
		add_action( 'wp_login_failed', array( $this, 'check_username_failed' ) );
		add_action( 'template_redirect', array( $this, 'check_author_enumeration' ), -1 );
		add_filter( 'rest_pre_dispatch', array( $this, 'check_rest_users' ), 5, 3 );
		add_action( 'wp_footer', array( $this, 'print_trap_link' ), 99 );
		add_filter( 'robots_txt', array( $this, 'filter_robots' ), 10, 2 );
		add_filter( 'wp_speculation_rules_href_exclude_paths', array( $this, 'exclude_from_speculation' ) );
	}

	/**
	 * Keeps browsers from prefetching the decoy paths (WordPress 6.8+ speculative loading).
	 *
	 * @param mixed $paths
	 * @return mixed
	 */
	public function exclude_from_speculation( $paths ) {
		if ( ! is_array( $paths ) ) {
			return $paths;
		}

		foreach ( array( 'fake_login_path', 'trap_path' ) as $key ) {
			$path = $this->normalized_path( (string) $this->setting( $key, '' ) );
			if ( $path ) {
				$paths[] = $path . '*';
			}
		}

		return $paths;
	}

	/**
	 * Catches the fake login path and the hidden trap link.
	 */
	public function intercept_paths() {
		if ( function_exists( 'wp_get_current_user' ) ) {
			wp_get_current_user();
		}

		if ( $this->is_privileged() ) {
			return;
		}

		$path  = $this->request_path();
		$fake  = $this->normalized_path( (string) $this->setting( 'fake_login_path', '/wp-login-old.php' ) );
		$trap  = $this->normalized_path( (string) $this->setting( 'trap_path', '' ) );

		if ( $fake && $this->paths_match( $path, $fake ) ) {
			$this->flag( 'trap_path', $path );
			$this->send_404();
		}

		if ( $trap && $this->paths_match( $path, $trap ) ) {
			$this->flag( 'trap_link', $path );
			$this->send_404();
		}
	}

	/**
	 * @param mixed  $user
	 * @param string $username
	 * @param string $password
	 * @return mixed
	 */
	public function check_username_auth( $user, $username, $password ) {
		unset( $password );
		$this->maybe_flag_username( $username );

		return $user;
	}

	/**
	 * @param string $username
	 */
	public function check_username_failed( $username ) {
		$this->maybe_flag_username( $username );
	}

	/**
	 * ?author= and author archives count as enumeration.
	 */
	public function check_author_enumeration() {
		if ( $this->is_privileged() ) {
			return;
		}

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return;
		}

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return;
		}

		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		$hit = false;
		if ( isset( $_GET['author'] ) || isset( $_GET['author_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$hit = true;
		}

		if ( function_exists( 'is_author' ) && is_author() ) {
			$hit = true;
		}

		if ( $hit ) {
			$this->flag( 'enumeration', 'author' );
		}
	}

	/**
	 * REST users endpoints count as enumeration for visitors who are not logged in.
	 *
	 * @param mixed           $result
	 * @param WP_REST_Server  $server
	 * @param WP_REST_Request $request
	 * @return mixed
	 */
	public function check_rest_users( $result, $server, $request ) {
		unset( $server );

		if ( $this->is_privileged() || ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) ) {
			return $result;
		}

		// Internal REST probes from the settings page are not public enumeration.
		if ( $this->is_internal_admin_request() ) {
			return $result;
		}

		if ( ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) {
			return $result;
		}

		$route = $request->get_route();
		if ( ! is_string( $route ) ) {
			return $result;
		}

		$route = strtolower( $route );
		if ( '/wp/v2/users' === $route || 0 === strpos( $route, '/wp/v2/users/' ) ) {
			$this->flag( 'enumeration', 'rest_users' );
		}

		return $result;
	}

	/**
	 * Hidden link that typically only bots follow.
	 */
	public function print_trap_link() {
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return;
		}

		if ( $this->is_privileged() ) {
			return;
		}

		$trap = $this->normalized_path( (string) $this->setting( 'trap_path', '' ) );
		if ( ! $trap ) {
			return;
		}

		$url = home_url( $trap );
		echo '<p class="drs-sc" style="position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden;" aria-hidden="true">';
		echo '<a href="' . esc_url( $url ) . '" rel="nofollow" tabindex="-1">' . esc_html__( 'Session check', 'darja-rihla-shield' ) . '</a>';
		echo '</p>';
	}

	/**
	 * @param string $output
	 * @param mixed  $public
	 * @return string
	 */
	public function filter_robots( $output, $public ) {
		unset( $public );

		if ( ! is_string( $output ) ) {
			$output = '';
		}

		$paths = array(
			$this->normalized_path( (string) $this->setting( 'fake_login_path', '/wp-login-old.php' ) ),
			$this->normalized_path( (string) $this->setting( 'trap_path', '' ) ),
		);

		$lines = '';
		foreach ( $paths as $path ) {
			if ( $path ) {
				$lines .= 'Disallow: ' . $path . "\n";
			}
		}

		if ( '' === $lines ) {
			return $output;
		}

		// Keep the rules inside the user-agent group: insert them before a Sitemap line.
		$pos = stripos( $output, "\nSitemap:" );
		if ( false !== $pos ) {
			$before = rtrim( substr( $output, 0, $pos ), "\n" ) . "\n";
			return $before . $lines . "\n" . ltrim( substr( $output, $pos ), "\n" );
		}

		if ( false === stripos( $output, 'User-agent:' ) ) {
			$lines = "User-agent: *\n" . $lines;
		}

		return rtrim( $output, "\n" ) . ( '' !== $output ? "\n" : '' ) . $lines;
	}

	/**
	 * @param string $username
	 */
	private function maybe_flag_username( $username ) {
		if ( $this->is_privileged() ) {
			return;
		}

		if ( ! is_string( $username ) ) {
			return;
		}

		$username = trim( $username );
		if ( '' === $username ) {
			return;
		}

		if ( function_exists( 'username_exists' ) && username_exists( $username ) ) {
			return;
		}

		if ( function_exists( 'email_exists' ) && is_email( $username ) && email_exists( $username ) ) {
			return;
		}

		$decoys = $this->decoy_usernames();
		foreach ( $decoys as $decoy ) {
			if ( 0 === strcasecmp( $username, $decoy ) ) {
				$this->flag( 'decoy_username', $decoy );
				return;
			}
		}
	}

	/**
	 * @return string[]
	 */
	private function decoy_usernames() {
		$raw   = (string) $this->setting( 'decoy_usernames', '' );
		$parts = preg_split( '/[\r\n,]+/', $raw );
		$out   = array();
		if ( ! is_array( $parts ) ) {
			return array();
		}

		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' !== $part ) {
				$out[] = $part;
			}
		}

		return $out;
	}

	/**
	 * @param string $type
	 * @param string $detail
	 */
	private function flag( $type, $detail = '' ) {
		if ( self::$flagged ) {
			return;
		}

		self::$flagged = true;
		$log_id        = 0;

		if ( class_exists( 'Darja_Rihla_Shield_Logger' ) ) {
			$log_id = Darja_Rihla_Shield_Logger::add( $type, $detail );
		}

		if ( class_exists( 'Darja_Rihla_Shield_Module_Bot_Defense' ) ) {
			Darja_Rihla_Shield_Module_Bot_Defense::after_flag( $type, $log_id );
		}
	}

	/**
	 * @return string
	 */
	private function request_path() {
		if ( empty( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
			return '/';
		}

		$uri  = wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only parsed and compared.
		$path = $uri;
		if ( function_exists( 'wp_parse_url' ) ) {
			$parsed = wp_parse_url( $uri, PHP_URL_PATH );
			if ( is_string( $parsed ) && '' !== $parsed ) {
				$path = $parsed;
			}
		} else {
			$qpos = strpos( $path, '?' );
			if ( false !== $qpos ) {
				$path = substr( $path, 0, $qpos );
			}
		}

		$path      = rawurldecode( $path );
		$home_path = '/';
		if ( function_exists( 'home_url' ) && function_exists( 'wp_parse_url' ) ) {
			$parsed_home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
			if ( is_string( $parsed_home ) && '' !== $parsed_home ) {
				$home_path = $parsed_home;
			}
		}

		$home_trim = untrailingslashit( $home_path );
		if ( '' !== $home_trim && '/' !== $home_trim && 0 === strpos( $path, $home_trim ) ) {
			$path = substr( $path, strlen( $home_trim ) );
			if ( '' === $path ) {
				$path = '/';
			}
		}

		if ( '' === $path || '/' !== substr( $path, 0, 1 ) ) {
			$path = '/' . ltrim( $path, '/' );
		}

		return $this->normalized_path( $path );
	}

	/**
	 * @param string $path
	 * @return string
	 */
	private function normalized_path( $path ) {
		$path = trim( (string) $path );
		if ( '' === $path ) {
			return '';
		}

		if ( 0 !== strpos( $path, '/' ) ) {
			$path = '/' . $path;
		}

		if ( substr( $path, -1 ) === '/' && '/' !== $path && ! preg_match( '/\.[a-z0-9]+$/i', $path ) ) {
			$path = untrailingslashit( $path ) . '/';
		}

		return $path;
	}

	/**
	 * @param string $request
	 * @param string $configured
	 * @return bool
	 */
	private function paths_match( $request, $configured ) {
		if ( $request === $configured ) {
			return true;
		}

		return untrailingslashit( $request ) === untrailingslashit( $configured );
	}

	/**
	 * Sends a plain 404 after the attempt has been logged.
	 */
	private function send_404() {
		if ( function_exists( 'status_header' ) ) {
			status_header( 404 );
		}

		if ( ! headers_sent() ) {
			header( 'Content-Type: text/plain; charset=utf-8' );
		}

		echo 'Not found.';
		exit;
	}


	/**
	 * Internal calls from wp-admin, such as the self-check of Hide user names.
	 *
	 * @return bool
	 */
	private function is_internal_admin_request() {
		if ( empty( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}

		$uri  = wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only parsed and compared.
		$path = $uri;
		if ( function_exists( 'wp_parse_url' ) ) {
			$parsed = wp_parse_url( $uri, PHP_URL_PATH );
			if ( is_string( $parsed ) && '' !== $parsed ) {
				$path = $parsed;
			}
		}

		if ( false !== strpos( $path, '/wp-json/' ) || '/wp-json' === $path ) {
			return false;
		}

		return false !== strpos( $path, '/wp-admin/' );
	}

	/**
	 * @return bool
	 */
	private function is_privileged() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}

		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() && function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * @param string $key
	 * @param mixed  $fallback
	 * @return mixed
	 */
	private function setting( $key, $fallback = null ) {
		if ( class_exists( 'Darja_Rihla_Shield_Module_Bot_Defense' ) ) {
			return Darja_Rihla_Shield_Module_Bot_Defense::setting( $key, $fallback );
		}

		return $fallback;
	}
}
