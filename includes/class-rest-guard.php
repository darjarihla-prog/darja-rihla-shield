<?php
/**
 * Optional restriction of the public REST index and unused namespaces.
 * Off by default so existing sites keep working.
 *
 * @package Darja_Rihla_Shield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_Rest_Guard {

	/**
	 * Namespaces that stay reachable for unauthenticated visitors when the
	 * restriction is on. Prefix match, so wc covers wc/v3 and wc/store.
	 *
	 * @return string[]
	 */
	public static function default_namespaces() {
		return array(
			'oembed/1.0',
			'wc',
			'wc/store',
			'fluentform',
			'complianz',
		);
	}

	/**
	 * Registers REST hooks when the toggle is on.
	 */
	public static function boot() {
		if ( ! self::enabled() ) {
			return;
		}

		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'restrict_dispatch' ), 8, 3 );
		add_filter( 'rest_index', array( __CLASS__, 'filter_index' ) );
	}

	/**
	 * @return bool
	 */
	public static function enabled() {
		if ( ! class_exists( 'Darja_Rihla_Shield_Plugin' ) ) {
			return false;
		}

		if ( ! class_exists( 'Darja_Rihla_Shield_Settings' ) || ! function_exists( 'get_option' ) ) {
			return false;
		}

		$saved  = get_option( Darja_Rihla_Shield_Settings::OPTION, array() );
		$merged = Darja_Rihla_Shield_Settings::merge_defaults( is_array( $saved ) ? $saved : array() );

		return ! empty( $merged['rest']['restrict_index'] );
	}

	/**
	 * @return string[]
	 */
	public static function allowed_namespaces() {
		$raw = '';
		if ( class_exists( 'Darja_Rihla_Shield_Settings' ) && function_exists( 'get_option' ) ) {
			$saved  = get_option( Darja_Rihla_Shield_Settings::OPTION, array() );
			$merged = Darja_Rihla_Shield_Settings::merge_defaults( is_array( $saved ) ? $saved : array() );
			if ( isset( $merged['rest']['allowed_namespaces'] ) ) {
				$raw = (string) $merged['rest']['allowed_namespaces'];
			}
		}

		$parsed = self::parse_namespaces( $raw );
		if ( empty( $parsed ) ) {
			return self::default_namespaces();
		}

		return $parsed;
	}

	/**
	 * @param mixed $raw
	 * @return string[]
	 */
	public static function parse_namespaces( $raw ) {
		if ( is_array( $raw ) ) {
			$lines = $raw;
		} elseif ( is_string( $raw ) ) {
			$lines = preg_split( '/\r\n|\r|\n/', $raw );
		} else {
			return array();
		}

		$out = array();
		if ( ! is_array( $lines ) ) {
			return $out;
		}

		foreach ( $lines as $line ) {
			$line = strtolower( trim( (string) $line ) );
			$line = trim( $line, '/' );
			if ( '' === $line ) {
				continue;
			}
			if ( ! preg_match( '/^[a-z0-9_\-\/]+$/', $line ) ) {
				continue;
			}
			$out[] = $line;
			if ( count( $out ) >= 40 ) {
				break;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Blocks unauthenticated requests to namespaces that are not allowlisted.
	 * The REST index itself stays reachable and is filtered separately.
	 *
	 * @param mixed           $result
	 * @param WP_REST_Server  $server
	 * @param WP_REST_Request $request
	 * @return mixed
	 */
	public static function restrict_dispatch( $result, $server, $request ) {
		unset( $server );

		if ( ! self::enabled() ) {
			return $result;
		}

		if ( self::is_logged_in() ) {
			return $result;
		}

		if ( ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) {
			return $result;
		}

		$route = $request->get_route();
		if ( ! is_string( $route ) ) {
			return $result;
		}

		if ( self::is_index_route( $route ) ) {
			return $result;
		}

		if ( self::route_is_allowed( $route, self::allowed_namespaces() ) ) {
			return $result;
		}

		$status = 401;
		if ( function_exists( 'rest_authorization_required_code' ) ) {
			$status = rest_authorization_required_code();
		}

		return new WP_Error(
			'rest_cannot_access',
			'Sorry, you are not allowed to access this REST route.',
			array( 'status' => $status )
		);
	}

	/**
	 * Hides namespaces that unauthenticated visitors are not allowed to use.
	 *
	 * @param mixed $response
	 * @return mixed
	 */
	public static function filter_index( $response ) {
		if ( ! self::enabled() || self::is_logged_in() ) {
			return $response;
		}

		if ( ! is_object( $response ) || ! method_exists( $response, 'get_data' ) || ! method_exists( $response, 'set_data' ) ) {
			return $response;
		}

		$data = $response->get_data();
		if ( ! is_array( $data ) ) {
			return $response;
		}

		$allowed = self::allowed_namespaces();

		if ( isset( $data['namespaces'] ) && is_array( $data['namespaces'] ) ) {
			$kept = array();
			foreach ( $data['namespaces'] as $namespace ) {
				if ( self::namespace_is_allowed( (string) $namespace, $allowed ) ) {
					$kept[] = $namespace;
				}
			}
			$data['namespaces'] = $kept;
		}

		if ( isset( $data['routes'] ) && is_array( $data['routes'] ) ) {
			foreach ( array_keys( $data['routes'] ) as $route ) {
				if ( self::is_index_route( (string) $route ) ) {
					continue;
				}
				if ( ! self::route_is_allowed( (string) $route, $allowed ) ) {
					unset( $data['routes'][ $route ] );
				}
			}
		}

		$response->set_data( $data );

		return $response;
	}

	/**
	 * @param string   $route
	 * @param string[] $allowed
	 * @return bool
	 */
	public static function route_is_allowed( $route, $allowed ) {
		$route = strtolower( trim( (string) $route ) );
		if ( '' === $route || '/' === $route ) {
			return true;
		}

		$route = '/' . ltrim( $route, '/' );
		$path  = trim( $route, '/' );

		foreach ( (array) $allowed as $namespace ) {
			$namespace = strtolower( trim( (string) $namespace, '/' ) );
			if ( '' === $namespace ) {
				continue;
			}
			if ( $path === $namespace || 0 === strpos( $path, $namespace . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string   $namespace
	 * @param string[] $allowed
	 * @return bool
	 */
	public static function namespace_is_allowed( $namespace, $allowed ) {
		return self::route_is_allowed( '/' . ltrim( (string) $namespace, '/' ), $allowed );
	}

	/**
	 * @param string $route
	 * @return bool
	 */
	public static function is_index_route( $route ) {
		$route = strtolower( trim( (string) $route ) );

		return '' === $route || '/' === $route;
	}

	/**
	 * @return bool
	 */
	private static function is_logged_in() {
		return function_exists( 'is_user_logged_in' ) && is_user_logged_in();
	}
}
