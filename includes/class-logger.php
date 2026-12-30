<?php
/**
 * Bot defense log, purged automatically after the configured retention period.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_Logger {

	const TABLE_VERSION = '1.0.0';
	const CRON_HOOK     = 'darja_rihla_shield_purge_logs';
	const RETENTION     = 30;

	/**
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;

		return $wpdb->prefix . 'darja_rihla_shield_logs';
	}

	/**
	 * Creates or updates the log table.
	 */
	public static function install() {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			ip varchar(45) NOT NULL DEFAULT '',
			event_type varchar(40) NOT NULL DEFAULT '',
			path varchar(255) NOT NULL DEFAULT '',
			user_agent varchar(255) NOT NULL DEFAULT '',
			detail text NULL,
			reported tinyint(1) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY ip (ip),
			KEY event_type (event_type)
		) {$charset};";

		dbDelta( $sql );
		update_option( 'darja_rihla_shield_db_version', self::TABLE_VERSION, false );
	}

	/**
	 * Creates the table and the purge job when the plugin files were updated
	 * without running the activation hook.
	 */
	public static function maybe_upgrade() {
		if ( self::TABLE_VERSION !== get_option( 'darja_rihla_shield_db_version', '' ) ) {
			self::install();
		}

		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			self::schedule();
		}
	}

	/**
	 * Schedules the daily purge.
	 */
	public static function schedule() {
		if ( ! function_exists( 'wp_next_scheduled' ) ) {
			return;
		}

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Stops the cron job on deactivation.
	 */
	public static function unschedule() {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * Registers the cron hook.
	 */
	public static function hooks() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'purge_expired' ) );
	}

	/**
	 * @param string $type
	 * @param string $detail
	 * @param string $path
	 * @return int
	 */
	public static function add( $type, $detail = '', $path = '' ) {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return 0;
		}

		$type = sanitize_key( (string) $type );
		if ( '' === $type ) {
			return 0;
		}

		$ip = '0.0.0.0';
		if ( class_exists( 'Darja_Rihla_Shield_IP' ) ) {
			$ip = Darja_Rihla_Shield_IP::get();
		}

		$live_ip = $ip;
		if ( self::mask_ips_enabled() && class_exists( 'Darja_Rihla_Shield_IP' ) ) {
			$ip = Darja_Rihla_Shield_IP::mask( $ip );
		}

		if ( '' === $path ) {
			$path = self::current_path();
		}

		$ua = '';
		if ( ! empty( $_SERVER['HTTP_USER_AGENT'] ) && is_string( $_SERVER['HTTP_USER_AGENT'] ) ) {
			$ua = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
		}

		$ok = $wpdb->insert(
			self::table_name(),
			array(
				'created_at' => current_time( 'mysql' ),
				'ip'         => substr( $ip, 0, 45 ),
				'event_type' => substr( $type, 0, 40 ),
				'path'       => substr( sanitize_text_field( $path ), 0, 255 ),
				'user_agent' => substr( $ua, 0, 255 ),
				'detail'     => sanitize_textarea_field( (string) $detail ),
				'reported'   => 0,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%d' )
		);

		if ( ! $ok ) {
			return 0;
		}

		if ( class_exists( 'Darja_Rihla_Shield_Events' ) ) {
			Darja_Rihla_Shield_Events::emit(
				$type,
				$live_ip,
				substr( sanitize_text_field( $path ), 0, 255 ),
				sanitize_textarea_field( (string) $detail )
			);
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * @param int $id
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;

		$id = (int) $id;
		if ( $id < 1 ) {
			return null;
		}

		$table = self::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is built from $wpdb->prefix.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );

		return $row ? $row : null;
	}

	/**
	 * @param array $args
	 * @return object[]
	 */
	public static function query( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'page'     => 1,
			'per_page' => 20,
		);
		$args     = array_merge( $defaults, is_array( $args ) ? $args : array() );
		$page     = max( 1, (int) $args['page'] );
		$per_page = max( 1, min( 100, (int) $args['per_page'] ) );
		$offset   = ( $page - 1 ) * $per_page;
		$table    = self::table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset ) );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @return int
	 */
	public static function count() {
		global $wpdb;

		$table = self::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n = $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

		return (int) $n;
	}

	/**
	 * @param int $id
	 * @return bool
	 */
	public static function mark_reported( $id ) {
		global $wpdb;

		$id = (int) $id;
		if ( $id < 1 ) {
			return false;
		}

		$ok = $wpdb->update(
			self::table_name(),
			array( 'reported' => 1 ),
			array( 'id' => $id ),
			array( '%d' ),
			array( '%d' )
		);

		return false !== $ok;
	}

	/**
	 * Deletes rows older than the retention period.
	 */
	public static function purge_expired() {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return;
		}

		$table  = self::table_name();
		$days   = self::retention_days();
		$cutoff = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( $days * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );
	}

	/**
	 * Clears the whole log.
	 */
	public static function clear_all() {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return;
		}

		$table = self::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$table}" );
	}

	/**
	 * @return string
	 */
	public static function current_path() {
		if ( empty( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
			return '/';
		}

		$uri  = wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in add() before storage.
		$path = $uri;
		if ( function_exists( 'wp_parse_url' ) ) {
			$parsed = wp_parse_url( $uri, PHP_URL_PATH );
			if ( is_string( $parsed ) && '' !== $parsed ) {
				$path = $parsed;
			}
		}

		// Data minimisation: keep only the query keys that explain an event.
		$query = '';
		if ( function_exists( 'wp_parse_url' ) ) {
			$q = wp_parse_url( $uri, PHP_URL_QUERY );
			if ( is_string( $q ) && '' !== $q ) {
				parse_str( $q, $args );
				$keep = array();
				foreach ( array( 'author', 'author_name', 'rest_route' ) as $allowed ) {
					if ( isset( $args[ $allowed ] ) && is_string( $args[ $allowed ] ) ) {
						$keep[ $allowed ] = substr( $args[ $allowed ], 0, 60 );
					}
				}
				if ( ! empty( $keep ) ) {
					$query = '?' . http_build_query( $keep );
				}
			}
		}

		return $path . $query;
	}

	/**
	 * Translatable labels for event types.
	 *
	 * @param string $type
	 * @return string
	 */
	public static function type_label( $type ) {
		$labels = array(
			'form_honeypot'    => __( 'Form: honeypot', 'darja-rihla-shield' ),
			'form_speed'       => __( 'Form: too fast', 'darja-rihla-shield' ),
			'form_top_domain'  => __( 'Form: .top link', 'darja-rihla-shield' ),
			'form_disposable'  => __( 'Form: disposable email', 'darja-rihla-shield' ),
			'form_token'       => __( 'Form: missing token', 'darja-rihla-shield' ),
			'decoy_username'   => __( 'Decoy: user name', 'darja-rihla-shield' ),
			'trap_path'        => __( 'Decoy: fake login path', 'darja-rihla-shield' ),
			'trap_link'        => __( 'Decoy: hidden link', 'darja-rihla-shield' ),
			'enumeration'      => __( 'Enumeration', 'darja-rihla-shield' ),
			'ip_block'         => __( 'IP block set', 'darja-rihla-shield' ),
			'login_lockout'    => __( 'Login lockout', 'darja-rihla-shield' ),
			'abuseipdb_score'  => __( 'AbuseIPDB: high score', 'darja-rihla-shield' ),
			'abuseipdb_report' => __( 'AbuseIPDB: reported', 'darja-rihla-shield' ),
		);

		$type = (string) $type;
		if ( isset( $labels[ $type ] ) ) {
			return $labels[ $type ];
		}

		return $type;
	}

	/**
	 * Retention in days: 7, 14 or 30. Default 30.
	 *
	 * @return int
	 */
	public static function retention_days() {
		$days = self::RETENTION;
		if ( class_exists( 'Darja_Rihla_Shield_Settings' ) && function_exists( 'get_option' ) ) {
			$saved  = get_option( Darja_Rihla_Shield_Settings::OPTION, array() );
			$merged = Darja_Rihla_Shield_Settings::merge_defaults( is_array( $saved ) ? $saved : array() );
			if ( isset( $merged['privacy']['retention_days'] ) ) {
				$days = (int) $merged['privacy']['retention_days'];
			}
		}

		if ( ! in_array( $days, array( 7, 14, 30 ), true ) ) {
			return self::RETENTION;
		}

		return $days;
	}

	/**
	 * @return bool
	 */
	public static function mask_ips_enabled() {
		if ( ! class_exists( 'Darja_Rihla_Shield_Settings' ) || ! function_exists( 'get_option' ) ) {
			return false;
		}

		$saved  = get_option( Darja_Rihla_Shield_Settings::OPTION, array() );
		$merged = Darja_Rihla_Shield_Settings::merge_defaults( is_array( $saved ) ? $saved : array() );

		return ! empty( $merged['privacy']['mask_ips'] );
	}
}
