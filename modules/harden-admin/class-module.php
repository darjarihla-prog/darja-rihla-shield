<?php
/**
 * Module: harden the admin, hide the WP version and disable XML-RPC.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_Module_Harden_Admin {

	/**
	 * @return string
	 */
	public function get_id() {
		return 'harden_admin';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Harden admin', 'darja-rihla-shield' );
	}

	/**
	 * @return string
	 */
	public function get_description() {
		return __( 'Disables the file editor in the dashboard, hides the WordPress version in the generator meta tag and in ?ver= on core assets, and disables XML-RPC. Theme and plugin assets with their own ?ver are left alone.', 'darja-rihla-shield' );
	}

	/**
	 * Registers the hooks of this module.
	 */
	public function boot() {
		if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
			define( 'DISALLOW_FILE_EDIT', true );
		}

		add_filter( 'map_meta_cap', array( $this, 'deny_file_edit_caps' ), 10, 2 );
		add_filter( 'the_generator', array( $this, 'hide_generator' ) );
		add_filter( 'style_loader_src', array( $this, 'strip_core_asset_version' ), 999, 2 );
		add_filter( 'script_loader_src', array( $this, 'strip_core_asset_version' ), 999, 2 );
		add_filter( 'xmlrpc_enabled', array( $this, 'disable_xmlrpc' ) );
		add_action( 'init', array( $this, 'block_xmlrpc_request' ), 0 );
		add_action( 'init', array( $this, 'remove_generator_actions' ), 20 );
	}

	/**
	 * Blocks xmlrpc.php completely, including system.listMethods.
	 */
	public function block_xmlrpc_request() {
		if ( ! defined( 'XMLRPC_REQUEST' ) || ! XMLRPC_REQUEST ) {
			return;
		}

		if ( function_exists( 'status_header' ) ) {
			status_header( 403 );
		}

		if ( ! headers_sent() ) {
			header( 'Content-Type: text/plain; charset=utf-8' );
		}

		echo 'XML-RPC is disabled.';
		exit;
	}

	/**
	 * @return array
	 */
	public function get_status() {
		if ( ! $this->is_module_enabled() ) {
			return array(
				'ok'     => true,
				'label'  => __( 'Off', 'darja-rihla-shield' ),
				'detail' => __( 'File editor, version info and XML-RPC stay as WordPress ships them.', 'darja-rihla-shield' ),
			);
		}

		return array(
			'ok'     => true,
			'label'  => __( 'Active', 'darja-rihla-shield' ),
			'detail' => __( 'File editor off, WP version hidden on core assets, XML-RPC off.', 'darja-rihla-shield' ),
		);
	}

	/**
	 * Removes the generator meta tag from wp_head and feeds.
	 */
	public function remove_generator_actions() {
		if ( function_exists( 'remove_action' ) ) {
			remove_action( 'wp_head', 'wp_generator' );
		}
	}

	/**
	 * @param array  $caps
	 * @param string $cap
	 * @return array
	 */
	public function deny_file_edit_caps( $caps, $cap ) {
		if ( ! is_array( $caps ) ) {
			$caps = array();
		}

		if ( in_array( $cap, array( 'edit_themes', 'edit_plugins', 'edit_files' ), true ) ) {
			$caps[] = 'do_not_allow';
		}

		return $caps;
	}

	/**
	 * @param string $generator
	 * @return string
	 */
	public function hide_generator( $generator ) {
		unset( $generator );

		return '';
	}

	/**
	 * Removes ?ver= only when it equals the WP version and the asset is a core asset.
	 *
	 * @param string $src
	 * @param string $handle
	 * @return string
	 */
	public function strip_core_asset_version( $src, $handle ) {
		unset( $handle );

		if ( ! is_string( $src ) || '' === $src ) {
			return $src;
		}

		if ( ! $this->is_core_asset_url( $src ) ) {
			return $src;
		}

		$wp_ver = function_exists( 'get_bloginfo' ) ? get_bloginfo( 'version' ) : '';
		if ( ! is_string( $wp_ver ) || '' === $wp_ver ) {
			return $src;
		}

		$query = array();
		$parts = wp_parse_url( $src );
		if ( ! is_array( $parts ) || empty( $parts['query'] ) ) {
			return $src;
		}

		parse_str( $parts['query'], $query );
		if ( ! isset( $query['ver'] ) ) {
			return $src;
		}

		if ( (string) $query['ver'] !== (string) $wp_ver ) {
			return $src;
		}

		if ( function_exists( 'remove_query_arg' ) ) {
			return remove_query_arg( 'ver', $src );
		}

		return $src;
	}

	/**
	 * @return bool
	 */
	public function disable_xmlrpc() {
		return false;
	}

	/**
	 * Only paths in wp-includes or wp-admin, never wp-content themes or plugins.
	 *
	 * @param string $src
	 * @return bool
	 */
	private function is_core_asset_url( $src ) {
		$path = $src;
		if ( function_exists( 'wp_parse_url' ) ) {
			$parsed = wp_parse_url( $src, PHP_URL_PATH );
			if ( is_string( $parsed ) && '' !== $parsed ) {
				$path = $parsed;
			}
		}

		$path = str_replace( '\\', '/', $path );

		if ( false !== strpos( $path, '/wp-content/' ) ) {
			return false;
		}

		if ( false !== strpos( $path, '/wp-includes/' ) || false !== strpos( $path, '/wp-admin/' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * @return bool
	 */
	private function is_module_enabled() {
		if ( ! class_exists( 'Darja_Rihla_Shield_Plugin' ) ) {
			return false;
		}

		$plugin = Darja_Rihla_Shield_Plugin::instance();

		return $plugin && $plugin->settings() && $plugin->settings()->is_enabled( $this->get_id() );
	}
}
