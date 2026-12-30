<?php
/**
 * Optional reports and scores through AbuseIPDB. Errors are handled silently.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_AbuseIPDB {

	const REPORT_URL = 'https://api.abuseipdb.com/api/v2/report';
	const CHECK_URL  = 'https://api.abuseipdb.com/api/v2/check';

	/**
	 * @param int $id
	 * @return bool
	 */
	public static function report_log_id( $id ) {
		if ( ! class_exists( 'Darja_Rihla_Shield_Logger' ) ) {
			return false;
		}

		$row = Darja_Rihla_Shield_Logger::get( (int) $id );
		if ( ! $row || empty( $row->ip ) ) {
			return false;
		}

		$type   = isset( $row->event_type ) ? $row->event_type : '';
		$detail = isset( $row->detail ) ? $row->detail : '';
		$ok     = self::report( $row->ip, $type, $detail );

		if ( $ok ) {
			Darja_Rihla_Shield_Logger::mark_reported( (int) $id );
		}

		return $ok;
	}

	/**
	 * @param string $ip
	 * @param string $type
	 * @param string $detail
	 * @return bool
	 */
	public static function report( $ip, $type, $detail = '' ) {
		$key = self::api_key();
		if ( ! $key || ! self::usable_ip( $ip ) ) {
			return false;
		}

		$response = wp_remote_post(
			self::REPORT_URL,
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => array(
					'Key'    => $key,
					'Accept' => 'application/json',
				),
				'body'        => array(
					'ip'         => $ip,
					'categories' => self::categories( $type ),
					'comment'    => self::comment( $type, $detail ),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		return $code >= 200 && $code < 300;
	}

	/**
	 * Fetches a cached or fresh abuseConfidenceScore. Returns null on error.
	 *
	 * @param string $ip
	 * @return int|null
	 */
	public static function check( $ip ) {
		if ( ! self::usable_ip( $ip ) ) {
			return null;
		}

		$cache_key = 'darja_rihla_shield_abip_' . md5( $ip );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached && is_numeric( $cached ) ) {
			return (int) $cached;
		}

		$key = self::api_key();
		if ( ! $key ) {
			return null;
		}

		$url      = add_query_arg(
			array(
				'ipAddress'    => $ip,
				'maxAgeInDays' => 90,
			),
			self::CHECK_URL
		);
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => array(
					'Key'    => $key,
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || ! isset( $body['data']['abuseConfidenceScore'] ) ) {
			return null;
		}

		$score = (int) $body['data']['abuseConfidenceScore'];
		set_transient( $cache_key, $score, DAY_IN_SECONDS );

		return $score;
	}

	/**
	 * @return bool
	 */
	public static function auto_report_enabled() {
		return ! empty( Darja_Rihla_Shield_Module_Bot_Defense::setting( 'abuseipdb_auto_report', 0 ) ) && self::api_key();
	}

	/**
	 * @return bool
	 */
	public static function check_enabled() {
		return ! empty( Darja_Rihla_Shield_Module_Bot_Defense::setting( 'abuseipdb_check', 0 ) ) && self::api_key();
	}

	/**
	 * @return int
	 */
	public static function threshold() {
		$n = (int) Darja_Rihla_Shield_Module_Bot_Defense::setting( 'abuseipdb_threshold', 75 );
		if ( $n < 1 || $n > 100 ) {
			return 75;
		}

		return $n;
	}

	/**
	 * Event types that are safe to report automatically.
	 *
	 * @param string $type
	 * @return bool
	 */
	public static function is_auto_reportable( $type ) {
		$allowed = array(
			'form_honeypot',
			'form_top_domain',
			'form_disposable',
			'decoy_username',
			'trap_path',
			'trap_link',
		);

		return in_array( $type, $allowed, true );
	}

	/**
	 * Whether the key is managed through wp-config.php.
	 *
	 * @return bool
	 */
	public static function constant_defined() {
		return defined( 'DARJA_RIHLA_SHIELD_ABUSEIPDB_KEY' );
	}

	/**
	 * Resolves the API key. The wp-config.php constant wins over wp_options.
	 * The secret value is never written to HTML.
	 *
	 * @return string
	 */
	public static function api_key() {
		if ( self::constant_defined() ) {
			$key = constant( 'DARJA_RIHLA_SHIELD_ABUSEIPDB_KEY' );

			return is_string( $key ) ? trim( $key ) : '';
		}

		if ( ! class_exists( 'Darja_Rihla_Shield_Module_Bot_Defense' ) ) {
			return '';
		}

		$key = (string) Darja_Rihla_Shield_Module_Bot_Defense::setting( 'abuseipdb_key', '' );

		return trim( $key );
	}

	/**
	 * @param string $ip
	 * @return bool
	 */
	private static function usable_ip( $ip ) {
		if ( ! is_string( $ip ) || '' === $ip ) {
			return false;
		}

		if ( class_exists( 'Darja_Rihla_Shield_IP' ) && Darja_Rihla_Shield_IP::is_masked( $ip ) && class_exists( 'Darja_Rihla_Shield_Logger' ) && Darja_Rihla_Shield_Logger::mask_ips_enabled() ) {
			return false;
		}

		if ( in_array( $ip, array( '0.0.0.0', '127.0.0.1', '::1' ), true ) ) {
			return false;
		}

		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}

		return true;
	}

	/**
	 * @param string $type
	 * @return string
	 */
	private static function categories( $type ) {
		$map = array(
			'form_honeypot'   => '19,21',
			'form_top_domain' => '19,21',
			'form_disposable' => '19,21',
			'form_speed'      => '19',
			'form_token'      => '19',
			'decoy_username'  => '18,19',
			'trap_path'       => '18,19',
			'trap_link'       => '19',
			'enumeration'     => '15,19',
			'abuseipdb_score' => '19',
		);

		return isset( $map[ $type ] ) ? $map[ $type ] : '19';
	}

	/**
	 * @param string $type
	 * @param string $detail
	 * @return string
	 */
	private static function comment( $type, $detail ) {
		$labels = array(
			'form_honeypot'   => 'WordPress form honeypot filled',
			'form_top_domain' => 'WordPress form contained a .top domain link',
			'form_disposable' => 'WordPress form used a disposable email domain',
			'form_speed'      => 'WordPress form submitted too quickly',
			'form_token'      => 'WordPress form submitted without a valid timing token',
			'decoy_username'  => 'Login attempt with a decoy username',
			'trap_path'       => 'Request to a decoy login path',
			'trap_link'       => 'Request to a hidden trap URL',
			'enumeration'     => 'WordPress user enumeration attempt',
		);

		$text = isset( $labels[ $type ] ) ? $labels[ $type ] : 'WordPress bot defense event';
		if ( is_string( $detail ) && '' !== $detail && 'form_disposable' !== $type ) {
			$text .= ' (' . substr( sanitize_text_field( $detail ), 0, 80 ) . ')';
		}

		return substr( $text, 0, 200 );
	}
}
