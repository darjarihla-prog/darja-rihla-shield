<?php
/**
 * IP address from REMOTE_ADDR, never from X-Forwarded-For or similar headers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_IP {

	/**
	 * @return string
	 */
	public static function get() {
		$raw = '';
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ) {
			$raw = trim( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) );
		}

		if ( '' === $raw ) {
			return '0.0.0.0';
		}

		if ( false !== strpos( $raw, ',' ) ) {
			$parts = explode( ',', $raw );
			$raw   = trim( $parts[0] );
		}

		$validated = filter_var( $raw, FILTER_VALIDATE_IP );
		if ( ! $validated ) {
			$validated = '0.0.0.0';
		}

		/**
		 * Filters the client IP. Only use this behind a reverse proxy or CDN that you
		 * control, and only read a header that the proxy itself overwrites.
		 *
		 * @param string $validated IP from REMOTE_ADDR.
		 */
		$filtered = apply_filters( 'darja_rihla_shield_client_ip', $validated );
		if ( is_string( $filtered ) && filter_var( $filtered, FILTER_VALIDATE_IP ) ) {
			return $filtered;
		}

		return $validated;
	}

	/**
	 * Masks an IP for log storage: last IPv4 octet becomes 0, IPv6 keeps the /64 prefix.
	 *
	 * @param string $ip
	 * @return string
	 */
	public static function mask( $ip ) {
		if ( ! is_string( $ip ) || '' === $ip ) {
			return '0.0.0.0';
		}

		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$parts = explode( '.', $ip );
			if ( 4 !== count( $parts ) ) {
				return '0.0.0.0';
			}
			$parts[3] = '0';

			return implode( '.', $parts );
		}

		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = inet_pton( $ip );
			if ( false === $packed || 16 !== strlen( $packed ) ) {
				return '::';
			}
			$packed = substr( $packed, 0, 8 ) . str_repeat( "\0", 8 );
			$masked = inet_ntop( $packed );

			return is_string( $masked ) ? $masked : '::';
		}

		return '0.0.0.0';
	}

	/**
	 * Whether an address looks like a masked log value.
	 *
	 * @param string $ip
	 * @return bool
	 */
	public static function is_masked( $ip ) {
		if ( ! is_string( $ip ) || '' === $ip ) {
			return false;
		}

		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return '.0' === substr( $ip, -2 );
		}

		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = inet_pton( $ip );
			if ( false === $packed || 16 !== strlen( $packed ) ) {
				return false;
			}

			return str_repeat( "\0", 8 ) === substr( $packed, 8 );
		}

		return false;
	}

	/**
	 * Whether the current request carries typical reverse proxy or CDN headers.
	 * Used for an admin warning: behind a proxy, REMOTE_ADDR may be the proxy itself.
	 *
	 * @return bool
	 */
	public static function proxy_headers_present() {
		foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_FORWARDED' ) as $header ) {
			if ( ! empty( $_SERVER[ $header ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string $ip
	 * @param string[] $whitelist
	 * @return bool
	 */
	public static function is_whitelisted( $ip, $whitelist ) {
		if ( ! is_string( $ip ) || '' === $ip || ! is_array( $whitelist ) ) {
			return false;
		}

		foreach ( $whitelist as $entry ) {
			$entry = trim( (string) $entry );
			if ( '' === $entry ) {
				continue;
			}
			if ( 0 === strcasecmp( $ip, $entry ) ) {
				return true;
			}
			if ( self::cidr_match( $ip, $entry ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Simple CIDR match for IPv4, such as 192.168.1.0/24.
	 *
	 * @param string $ip
	 * @param string $cidr
	 * @return bool
	 */
	private static function cidr_match( $ip, $cidr ) {
		if ( false === strpos( $cidr, '/' ) ) {
			return false;
		}

		list( $subnet, $bits ) = explode( '/', $cidr, 2 );
		$bits = (int) $bits;

		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) || ! filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return false;
		}

		if ( $bits < 0 || $bits > 32 ) {
			return false;
		}

		$ip_long     = ip2long( $ip );
		$subnet_long = ip2long( $subnet );
		if ( false === $ip_long || false === $subnet_long ) {
			return false;
		}

		$mask = $bits === 0 ? 0 : ( -1 << ( 32 - $bits ) );

		return ( $ip_long & $mask ) === ( $subnet_long & $mask );
	}
}
