<?php
/**
 * Temporary site-wide IP block through transients, on REMOTE_ADDR only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_IP_Block {

	const OPTION = 'darja_rihla_shield_ipblocks';
	const PREFIX = 'darja_rihla_shield_ipblock_';

	/**
	 * Registers the early block.
	 */
	public function boot() {
		add_action( 'init', array( $this, 'maybe_block' ), -1 );
	}

	/**
	 * Blocks a flagged IP with a 403, never for logged-in administrators or allowlisted addresses.
	 */
	public function maybe_block() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}

		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return;
		}

		if ( function_exists( 'wp_get_current_user' ) ) {
			wp_get_current_user();
		}

		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() && function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) {
			return;
		}

		$ip = class_exists( 'Darja_Rihla_Shield_IP' ) ? Darja_Rihla_Shield_IP::get() : '0.0.0.0';
		if ( '0.0.0.0' === $ip ) {
			return;
		}

		if ( self::is_whitelisted( $ip ) ) {
			return;
		}

		if ( ! self::is_blocked( $ip ) ) {
			return;
		}

		$this->send_403();
	}

	/**
	 * @param string $ip
	 * @param int    $hours
	 * @param string $reason
	 * @return bool
	 */
	public static function block( $ip, $hours = 24, $reason = '' ) {
		if ( ! self::valid_ip( $ip ) ) {
			return false;
		}

		if ( self::is_whitelisted( $ip ) ) {
			return false;
		}

		$hours = (int) $hours;
		if ( $hours < 1 ) {
			$hours = 24;
		}
		if ( $hours > 168 ) {
			$hours = 168;
		}

		$seconds = $hours * HOUR_IN_SECONDS;
		$until   = time() + $seconds;

		set_transient( self::transient_key( $ip ), $until, $seconds );

		$list         = self::read_list();
		$list[ $ip ]  = $until;
		self::write_list( $list );

		if ( class_exists( 'Darja_Rihla_Shield_Logger' ) ) {
			$detail = sprintf(
				/* translators: 1: hours, 2: reason */
				__( 'Blocked for %1$d hours (%2$s).', 'darja-rihla-shield' ),
				$hours,
				$reason ? $reason : 'flag'
			);
			Darja_Rihla_Shield_Logger::add( 'ip_block', $detail );
		}

		return true;
	}

	/**
	 * @param string $ip
	 */
	public static function unblock( $ip ) {
		$ip = is_string( $ip ) ? trim( $ip ) : '';
		if ( '' === $ip ) {
			return;
		}

		delete_transient( self::transient_key( $ip ) );

		$list = self::read_list();
		if ( isset( $list[ $ip ] ) ) {
			unset( $list[ $ip ] );
			self::write_list( $list );
		}
	}

	/**
	 * @param string $ip
	 * @return bool
	 */
	public static function is_blocked( $ip ) {
		if ( ! self::valid_ip( $ip ) ) {
			return false;
		}

		$until = get_transient( self::transient_key( $ip ) );
		if ( ! empty( $until ) && (int) $until > time() ) {
			return true;
		}

		$list = self::read_list();
		if ( isset( $list[ $ip ] ) && (int) $list[ $ip ] > time() ) {
			set_transient( self::transient_key( $ip ), (int) $list[ $ip ], (int) $list[ $ip ] - time() );
			return true;
		}

		if ( isset( $list[ $ip ] ) ) {
			unset( $list[ $ip ] );
			self::write_list( $list );
		}

		return false;
	}

	/**
	 * @return array ip => unix expiry
	 */
	public static function active_blocks() {
		$list   = self::read_list();
		$now    = time();
		$active = array();
		$dirty  = false;

		foreach ( $list as $ip => $until ) {
			if ( (int) $until > $now && self::valid_ip( $ip ) ) {
				$active[ $ip ] = (int) $until;
			} else {
				delete_transient( self::transient_key( $ip ) );
				$dirty = true;
			}
		}

		if ( $dirty ) {
			self::write_list( $active );
		}

		return $active;
	}

	/**
	 * @param string $ip
	 * @return bool
	 */
	public static function is_whitelisted( $ip ) {
		if ( ! class_exists( 'Darja_Rihla_Shield_IP' ) || ! class_exists( 'Darja_Rihla_Shield_Module_Bot_Defense' ) ) {
			return false;
		}

		$raw   = (string) Darja_Rihla_Shield_Module_Bot_Defense::setting( 'whitelist_ips', '' );
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$lines = is_array( $lines ) ? $lines : array();

		return Darja_Rihla_Shield_IP::is_whitelisted( $ip, $lines );
	}

	/**
	 * @param string $ip
	 * @return bool
	 */
	private static function valid_ip( $ip ) {
		if ( ! is_string( $ip ) || '' === $ip || '0.0.0.0' === $ip ) {
			return false;
		}

		return (bool) filter_var( $ip, FILTER_VALIDATE_IP );
	}

	/**
	 * @param string $ip
	 * @return string
	 */
	private static function transient_key( $ip ) {
		return self::PREFIX . md5( $ip );
	}

	/**
	 * @return array
	 */
	private static function read_list() {
		$list = get_option( self::OPTION, array() );

		return is_array( $list ) ? $list : array();
	}

	/**
	 * @param array $list
	 */
	private static function write_list( $list ) {
		update_option( self::OPTION, is_array( $list ) ? $list : array(), false );
	}

	/**
	 * Site-wide 403.
	 */
	private function send_403() {
		if ( function_exists( 'status_header' ) ) {
			status_header( 403 );
		}

		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}

		if ( ! headers_sent() ) {
			header( 'Content-Type: text/plain; charset=utf-8' );
		}

		echo 'Forbidden.';
		exit;
	}
}
