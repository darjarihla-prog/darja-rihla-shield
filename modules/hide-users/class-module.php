<?php
/**
 * Module: hide user names from visitors who are not logged in.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_Module_Hide_Users {

	/**
	 * @return string
	 */
	public function get_id() {
		return 'hide_users';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Hide user names', 'darja-rihla-shield' );
	}

	/**
	 * @return string
	 */
	public function get_description() {
		return __( 'Hides login names from visitors who are not logged in. Closes the REST users endpoints, blocks enumeration through ?author=, redirects author archives to the home page and disables the user sitemap of WordPress and Rank Math. author_name and author_url are removed from oEmbed. Logged-in administrators, the block editor, WooCommerce and Rank Math keep working.', 'darja-rihla-shield' );
	}

	/**
	 * Registers the hooks of this module.
	 */
	public function boot() {
		add_filter( 'rest_pre_dispatch', array( $this, 'rest_pre_dispatch' ), 10, 3 );
		add_action( 'template_redirect', array( $this, 'block_author_requests' ), 0 );
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'disable_core_users_sitemap' ), 10, 2 );
		add_filter( 'option_rank-math-options-sitemap', array( $this, 'disable_rank_math_author_sitemap' ) );
		add_filter( 'oembed_response_data', array( $this, 'filter_oembed_response' ) );
	}

	/**
	 * Live self-check: is /wp-json/wp/v2/users protected for a logged-out request?
	 *
	 * @return array
	 */
	public function get_status() {
		// The built-in PHP server handles one request at a time.
		// An HTTP loopback would hang there, so only check internally.
		if ( function_exists( 'php_sapi_name' ) && 'cli-server' === php_sapi_name() ) {
			return $this->probe_users_via_internal_rest();
		}

		$http = $this->probe_users_via_http();
		if ( is_array( $http ) ) {
			return $http;
		}

		return $this->probe_users_via_internal_rest();
	}

	/**
	 * External HTTP check without login cookies. Better at revealing cache problems.
	 * Returns null when the site cannot reach itself.
	 *
	 * @return array|null
	 */
	private function probe_users_via_http() {
		if ( ! function_exists( 'wp_remote_get' ) || ! function_exists( 'rest_url' ) ) {
			return null;
		}

		$url = add_query_arg( 'darja_rihla_shield_check', (string) time(), rest_url( 'wp/v2/users' ) );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 3,
				'redirection' => 0,
				'headers'     => array(
					'Cache-Control' => 'no-cache',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 100 ) {
			return null;
		}

		return $this->status_from_code( $code, true );
	}

	/**
	 * Internal REST request as a logged-out visitor, without an HTTP loopback.
	 * Also works when the server cannot call itself.
	 *
	 * @return array
	 */
	private function probe_users_via_internal_rest() {
		if ( ! function_exists( 'rest_do_request' ) || ! class_exists( 'WP_REST_Request' ) ) {
			return array(
				'ok'     => false,
				'label'  => __( 'Could not check', 'darja-rihla-shield' ),
				'detail' => __( 'The check function is not available.', 'darja-rihla-shield' ),
			);
		}

		$user_id = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;

		if ( function_exists( 'wp_set_current_user' ) ) {
			wp_set_current_user( 0 );
		}

		$code = 0;
		try {
			$request  = new WP_REST_Request( 'GET', '/wp/v2/users' );
			$response = rest_do_request( $request );
			if ( is_object( $response ) && method_exists( $response, 'get_status' ) ) {
				$code = (int) $response->get_status();
			}
		} catch ( Exception $e ) {
			$code = 0;
		} catch ( Error $e ) {
			$code = 0;
		}

		if ( function_exists( 'wp_set_current_user' ) ) {
			wp_set_current_user( $user_id );
		}

		if ( $code < 100 ) {
			return array(
				'ok'     => false,
				'label'  => __( 'Could not check', 'darja-rihla-shield' ),
				'detail' => __( 'The internal check returned no valid status. Verify with curl or a private browser window.', 'darja-rihla-shield' ),
			);
		}

		return $this->status_from_code( $code, false );
	}

	/**
	 * @param int  $code HTTP or REST status code.
	 * @param bool $via_http Whether the code comes from a real HTTP request.
	 * @return array
	 */
	private function status_from_code( $code, $via_http ) {
		unset( $via_http );

		if ( $code >= 400 && $code < 500 ) {
			return array(
				'ok'     => true,
				'label'  => __( 'Protected', 'darja-rihla-shield' ),
				'detail' => sprintf(
					/* translators: %d: HTTP status code */
					__( 'Logged out, /wp-json/wp/v2/users returns HTTP %d.', 'darja-rihla-shield' ),
					$code
				),
			);
		}

		if ( 200 === $code ) {
			return array(
				'ok'     => false,
				'label'  => __( 'Not protected', 'darja-rihla-shield' ),
				'detail' => __( 'The user list is still public. Clear the cache of your host or cache plugin first and check again.', 'darja-rihla-shield' ),
			);
		}

		return array(
			'ok'     => false,
			'label'  => __( 'Unexpected response', 'darja-rihla-shield' ),
			'detail' => sprintf(
				/* translators: %d: HTTP status code */
				__( 'The check received HTTP %d.', 'darja-rihla-shield' ),
				$code
			),
		);
	}

	/**
	 * Blocks /wp/v2/users and /wp/v2/users/<id> for visitors who are not logged in.
	 *
	 * @param mixed           $result  Result so far.
	 * @param WP_REST_Server  $server  REST server.
	 * @param WP_REST_Request $request Current request.
	 * @return mixed
	 */
	public function rest_pre_dispatch( $result, $server, $request ) {
		unset( $server );

		if ( $this->is_logged_in() ) {
			return $result;
		}

		if ( ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) {
			return $result;
		}

		if ( ! $this->is_users_rest_route( $request->get_route() ) ) {
			return $result;
		}

		$status = 401;
		if ( function_exists( 'rest_authorization_required_code' ) ) {
			$status = rest_authorization_required_code();
		}

		return new WP_Error(
			'rest_user_cannot_view',
			'Sorry, you are not allowed to list users.',
			array( 'status' => $status )
		);
	}

	/**
	 * Redirects ?author=N, ?author_name=slug and /author/<slug>/ to home
	 * before redirect_canonical can leak the slug in the Location header.
	 */
	public function block_author_requests() {
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return;
		}

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return;
		}

		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return;
		}

		if ( $this->is_rest_request() ) {
			return;
		}

		if ( $this->is_logged_in() ) {
			return;
		}

		$block = false;

		if ( isset( $_GET['author'] ) || isset( $_GET['author_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$block = true;
		}

		if ( function_exists( 'is_author' ) && is_author() ) {
			$block = true;
		}

		if ( ! $block ) {
			return;
		}

		if ( ! function_exists( 'wp_safe_redirect' ) || ! function_exists( 'home_url' ) ) {
			return;
		}

		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}

	/**
	 * Disables the core WordPress user sitemap.
	 *
	 * @param object|false $provider Provider-object.
	 * @param string       $name     Provider name.
	 * @return object|false
	 */
	public function disable_core_users_sitemap( $provider, $name ) {
		if ( 'users' === $name ) {
			return false;
		}

		return $provider;
	}

	/**
	 * Disables the Rank Math author sitemap without overwriting saved settings.
	 *
	 * @param mixed $options Sitemap options.
	 * @return mixed
	 */
	public function disable_rank_math_author_sitemap( $options ) {
		if ( is_array( $options ) ) {
			$options['authors_sitemap'] = 'off';
		}

		return $options;
	}

	/**
	 * Removes author_name and author_url from oEmbed, so /author/<slug>/ does not leak.
	 *
	 * @param mixed $data oEmbed data.
	 * @return mixed
	 */
	public function filter_oembed_response( $data ) {
		if ( is_array( $data ) ) {
			unset( $data['author_name'], $data['author_url'] );
		}

		return $data;
	}

	/**
	 * @return bool
	 */
	private function is_logged_in() {
		return function_exists( 'is_user_logged_in' ) && is_user_logged_in();
	}

	/**
	 * @param mixed $route
	 * @return bool
	 */
	private function is_users_rest_route( $route ) {
		if ( ! is_string( $route ) || '' === $route ) {
			return false;
		}

		// The REST server matches routes case-insensitively, so /wp/v2/Users must be caught too.
		$route = strtolower( $route );

		if ( '/wp/v2/users' === $route ) {
			return true;
		}

		return 0 === strpos( $route, '/wp/v2/users/' );
	}

	/**
	 * @return bool
	 */
	private function is_rest_request() {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		if ( isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		if ( empty( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}

		$path = wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared, never output or stored.
		if ( function_exists( 'wp_parse_url' ) ) {
			$parsed = wp_parse_url( $path, PHP_URL_PATH );
			if ( is_string( $parsed ) ) {
				$path = $parsed;
			}
		} else {
			$qpos = strpos( $path, '?' );
			if ( false !== $qpos ) {
				$path = substr( $path, 0, $qpos );
			}
		}

		return ( '/wp-json' === $path || 0 === strpos( $path, '/wp-json/' ) );
	}
}
