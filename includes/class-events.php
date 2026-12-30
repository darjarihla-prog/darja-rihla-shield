<?php
/**
 * Decoupled suite event bridge. Shield keeps working when nothing listens.
 *
 * @package Darja_Rihla_Shield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_Events {

	/**
	 * Event types that are forwarded to the suite hook.
	 *
	 * @return string[]
	 */
	public static function forwarded_types() {
		return array(
			'ip_block',
			'form_honeypot',
			'decoy_username',
			'trap_path',
			'trap_link',
			'login_lockout',
		);
	}

	/**
	 * @param string $type
	 * @return bool
	 */
	public static function should_forward( $type ) {
		return in_array( (string) $type, self::forwarded_types(), true );
	}

	/**
	 * @param string $type
	 * @return string
	 */
	public static function severity_for( $type ) {
		$map = array(
			'ip_block'       => 'high',
			'form_honeypot'  => 'high',
			'decoy_username' => 'high',
			'trap_path'      => 'high',
			'trap_link'      => 'high',
			'login_lockout'  => 'medium',
		);

		$type = (string) $type;

		return isset( $map[ $type ] ) ? $map[ $type ] : 'low';
	}

	/**
	 * Builds the associative array passed to darja_rihla_shield_event.
	 *
	 * @param string $type
	 * @param string $ip
	 * @param string $path
	 * @param string $detail
	 * @return array
	 */
	public static function payload( $type, $ip, $path, $detail ) {
		return array(
			'source'      => 'shield',
			'event_type'  => (string) $type,
			'severity'    => self::severity_for( $type ),
			'ip'          => (string) $ip,
			'path'        => (string) $path,
			'detail'      => (string) $detail,
			'occurred_at' => gmdate( 'c' ),
		);
	}

	/**
	 * Fires the suite hook when the event type is one Shield shares.
	 * Listeners are optional. Shield never depends on a listener being present.
	 *
	 * @param string $type
	 * @param string $ip
	 * @param string $path
	 * @param string $detail
	 * @return array|null The payload when fired, otherwise null.
	 */
	public static function emit( $type, $ip, $path, $detail ) {
		if ( ! self::should_forward( $type ) ) {
			return null;
		}

		$event = self::payload( $type, $ip, $path, $detail );

		if ( function_exists( 'do_action' ) ) {
			do_action( 'darja_rihla_shield_event', $event );
		}

		return $event;
	}
}
