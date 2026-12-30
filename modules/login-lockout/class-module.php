<?php
/**
 * Module: limit failed logins per IP.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_Module_Login_Lockout {

	const TRANSIENT_FAIL = 'darja_rihla_shield_lfail_';
	const TRANSIENT_LOCK = 'darja_rihla_shield_llock_';

	/**
	 * @return string
	 */
	public function get_id() {
		return 'login_lockout';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Login protection', 'darja-rihla-shield' );
	}

	/**
	 * @return string
	 */
	public function get_description() {
		return __( 'Limits failed logins per IP address, including XML-RPC and REST authentication. The error message does not reveal whether a user name exists. A lockout always expires automatically. The IP comes from REMOTE_ADDR; X-Forwarded-For is not trusted.', 'darja-rihla-shield' );
	}

	/**
	 * Registers the hooks of this module.
	 */
	public function boot() {
		// Priority 100: after core (20) has checked the password and after normalize_auth_error (99).
		// At an earlier priority, core would replace the error with a valid WP_User again.
		add_filter( 'authenticate', array( $this, 'block_if_locked' ), 100, 3 );
		add_filter( 'authenticate', array( $this, 'normalize_auth_error' ), 99, 3 );
		add_action( 'wp_login_failed', array( $this, 'record_failure' ) );
		add_action( 'wp_login', array( $this, 'clear_failures' ), 10, 2 );
		add_filter( 'login_errors', array( $this, 'generic_login_errors' ) );
		add_filter( 'xmlrpc_login_error', array( $this, 'generic_xmlrpc_error' ) );
		add_action( 'application_password_failed_authentication', array( $this, 'record_application_password_failure' ) );
		add_filter( 'rest_authentication_errors', array( $this, 'block_rest_if_locked' ) );
	}

	/**
	 * @return array
	 */
	public function get_status() {
		$settings = $this->settings();
		$detail   = sprintf(
			/* translators: 1: attempts, 2: window minutes, 3: lockout minutes */
			__( 'At most %1$d attempts per %2$d minutes, then a %3$d minute lockout.', 'darja-rihla-shield' ),
			$settings['max_attempts'],
			$settings['window_minutes'],
			$settings['lockout_minutes']
		);

		if ( Darja_Rihla_Shield_Plugin::has_overlapping_login_security() ) {
			return array(
				'ok'     => false,
				'label'  => __( 'Overlap', 'darja-rihla-shield' ),
				'detail' => sprintf(
					/* translators: %s: comma separated list of security plugin names */
					__( 'Already handled by %s. Two lockout systems at once can be stricter than intended.', 'darja-rihla-shield' ),
					implode( ', ', Darja_Rihla_Shield_Plugin::overlapping_security_plugins() )
				),
			);
		}

		if ( ! $this->is_module_enabled() ) {
			return array(
				'ok'     => true,
				'label'  => __( 'Off', 'darja-rihla-shield' ),
				'detail' => $detail,
			);
		}

		return array(
			'ok'     => true,
			'label'  => __( 'Active', 'darja-rihla-shield' ),
			'detail' => $detail,
		);
	}

	/**
	 * @return string[]
	 */
	public function get_notices() {
		$notices = array();

		if ( Darja_Rihla_Shield_Plugin::has_overlapping_login_security() ) {
			$notices[] = sprintf(
				/* translators: %s: comma separated list of security plugin names */
				__( '%s is active and already limits logins. This module is therefore off by default. Only turn it on if you deliberately do not use the login limit in that plugin, otherwise both plugins can reinforce each other.', 'darja-rihla-shield' ),
				implode( ', ', Darja_Rihla_Shield_Plugin::overlapping_security_plugins() )
			);
		}

		$notices[] = __( 'A lockout expires on its own. If you do lock yourself out, rename the folder wp-content/plugins/darja-rihla-shield to darja-rihla-shield.off over SFTP and log in. Then rename the folder back and adjust the settings.', 'darja-rihla-shield' );

		return $notices;
	}

	/**
	 * @param Darja_Rihla_Shield_Settings $settings
	 */
	public function render_settings( $settings ) {
		$max    = (int) $settings->get_value( 'login_lockout', 'max_attempts', 5 );
		$window = (int) $settings->get_value( 'login_lockout', 'window_minutes', 15 );
		$lock   = (int) $settings->get_value( 'login_lockout', 'lockout_minutes', 30 );
		$base   = Darja_Rihla_Shield_Settings::OPTION . '[login_lockout]';
		?>
		<div class="darja-rihla-field-row">
			<label for="darja-rihla-lock-attempts"><?php echo esc_html__( 'Failed attempts', 'darja-rihla-shield' ); ?></label>
			<input type="number" id="darja-rihla-lock-attempts" name="<?php echo esc_attr( $base . '[max_attempts]' ); ?>" value="<?php echo esc_attr( (string) $max ); ?>" min="1" max="50" step="1" />
		</div>
		<div class="darja-rihla-field-row">
			<label for="darja-rihla-lock-window"><?php echo esc_html__( 'Time window in minutes', 'darja-rihla-shield' ); ?></label>
			<input type="number" id="darja-rihla-lock-window" name="<?php echo esc_attr( $base . '[window_minutes]' ); ?>" value="<?php echo esc_attr( (string) $window ); ?>" min="1" max="1440" step="1" />
		</div>
		<div class="darja-rihla-field-row">
			<label for="darja-rihla-lock-duration"><?php echo esc_html__( 'Lockout in minutes', 'darja-rihla-shield' ); ?></label>
			<input type="number" id="darja-rihla-lock-duration" name="<?php echo esc_attr( $base . '[lockout_minutes]' ); ?>" value="<?php echo esc_attr( (string) $lock ); ?>" min="1" max="10080" step="1" />
		</div>
		<p class="darja-rihla-help"><?php echo esc_html__( 'Default: 5 attempts per 15 minutes, then a 30 minute lockout. A lockout is never permanent.', 'darja-rihla-shield' ); ?></p>
		<?php
	}

	/**
	 * @param mixed  $user
	 * @param string $username
	 * @param string $password
	 * @return mixed
	 */
	public function block_if_locked( $user, $username, $password ) {
		unset( $username, $password );

		if ( $this->is_locked() ) {
			return new WP_Error( 'darja_rihla_shield_locked', $this->locked_message() );
		}

		return $user;
	}

	/**
	 * Replaces errors that reveal whether an account exists.
	 *
	 * @param mixed  $user
	 * @param string $username
	 * @param string $password
	 * @return mixed
	 */
	public function normalize_auth_error( $user, $username, $password ) {
		if ( ! is_wp_error( $user ) ) {
			return $user;
		}

		$codes = $user->get_error_codes();
		if ( in_array( 'darja_rihla_shield_locked', $codes, true ) ) {
			return new WP_Error( 'darja_rihla_shield_locked', $this->locked_message() );
		}

		$sensitive = array( 'invalid_username', 'incorrect_password', 'invalid_email', 'authentication_failed', 'invalid_combo' );
		if ( array_intersect( $codes, $sensitive ) ) {
			return new WP_Error( 'authentication_failed', $this->generic_message() );
		}

		unset( $username, $password );

		return $user;
	}

	/**
	 * @param string $username
	 */
	public function record_failure( $username ) {
		unset( $username );
		$this->add_failure();
	}

	/**
	 * @param mixed $unused
	 */
	public function record_application_password_failure( $unused = null ) {
		unset( $unused );
		$this->add_failure();
	}

	/**
	 * @param string  $user_login
	 * @param WP_User $user
	 */
	public function clear_failures( $user_login, $user ) {
		unset( $user_login, $user );
		$ip = $this->get_ip();
		delete_transient( $this->fail_key( $ip ) );
		delete_transient( $this->lock_key( $ip ) );
	}

	/**
	 * @param string $errors
	 * @return string
	 */
	public function generic_login_errors( $errors ) {
		if ( $this->is_locked() ) {
			return $this->locked_message();
		}

		if ( is_string( $errors ) && '' !== trim( wp_strip_all_tags( $errors ) ) ) {
			return $this->generic_message();
		}

		return $errors;
	}

	/**
	 * @param IXR_Error $error
	 * @return IXR_Error|WP_Error
	 */
	public function generic_xmlrpc_error( $error ) {
		if ( $this->is_locked() ) {
			if ( class_exists( 'IXR_Error' ) ) {
				return new IXR_Error( 403, $this->locked_message() );
			}
			return new WP_Error( 'darja_rihla_shield_locked', $this->locked_message() );
		}

		if ( class_exists( 'IXR_Error' ) ) {
			return new IXR_Error( 403, $this->generic_message() );
		}

		unset( $error );

		return new WP_Error( 'authentication_failed', $this->generic_message() );
	}

	/**
	 * @param mixed $result
	 * @return mixed
	 */
	public function block_rest_if_locked( $result ) {
		if ( $result ) {
			return $result;
		}

		if ( ! $this->is_locked() ) {
			return $result;
		}

		if ( ! $this->request_has_basic_auth() ) {
			return $result;
		}

		return new WP_Error(
			'darja_rihla_shield_locked',
			$this->locked_message(),
			array( 'status' => 429 )
		);
	}

	/**
	 * Only REST requests with HTTP Basic or Authorization (application passwords).
	 * Public REST and cookie plus nonce requests stay reachable.
	 *
	 * @return bool
	 */
	private function request_has_basic_auth() {
		if ( ! empty( $_SERVER['HTTP_AUTHORIZATION'] ) || ! empty( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			return true;
		}

		if ( ! empty( $_SERVER['PHP_AUTH_USER'] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * @return bool
	 */
	private function is_locked() {
		$ip  = $this->get_ip();
		$val = get_transient( $this->lock_key( $ip ) );

		return ! empty( $val );
	}

	/**
	 * Counts a failed attempt and sets a temporary lockout when needed.
	 */
	private function add_failure() {
		if ( $this->is_locked() ) {
			return;
		}

		$settings = $this->settings();
		$ip       = $this->get_ip();
		$key      = $this->fail_key( $ip );
		$window   = max( 60, (int) $settings['window_minutes'] * 60 );
		$data     = get_transient( $key );

		if ( ! is_array( $data ) || empty( $data['start'] ) || ( time() - (int) $data['start'] ) > $window ) {
			$data = array(
				'count' => 0,
				'start' => time(),
			);
		}

		$data['count'] = (int) $data['count'] + 1;
		set_transient( $key, $data, $window );

		if ( $data['count'] >= (int) $settings['max_attempts'] ) {
			$lockout = max( 60, (int) $settings['lockout_minutes'] * 60 );
			set_transient( $this->lock_key( $ip ), time() + $lockout, $lockout );
			// Start a new series after the lockout instead of locking out again right away.
			delete_transient( $key );

			if ( class_exists( 'Darja_Rihla_Shield_Logger' ) ) {
				Darja_Rihla_Shield_Logger::add(
					'login_lockout',
					sprintf(
						/* translators: %d: lockout duration in minutes */
						__( 'Locked out for %d minutes.', 'darja-rihla-shield' ),
						(int) $settings['lockout_minutes']
					)
				);
			}
		}
	}

	/**
	 * Client IP from REMOTE_ADDR (see Darja_Rihla_Shield_IP). X-Forwarded-For is never trusted.
	 *
	 * @return string
	 */
	private function get_ip() {
		if ( class_exists( 'Darja_Rihla_Shield_IP' ) ) {
			return Darja_Rihla_Shield_IP::get();
		}

		return '0.0.0.0';
	}

	/**
	 * @param string $ip
	 * @return string
	 */
	private function fail_key( $ip ) {
		return self::TRANSIENT_FAIL . md5( $ip );
	}

	/**
	 * @param string $ip
	 * @return string
	 */
	private function lock_key( $ip ) {
		return self::TRANSIENT_LOCK . md5( $ip );
	}

	/**
	 * @return array
	 */
	private function settings() {
		$defaults = array(
			'max_attempts'    => 5,
			'window_minutes'  => 15,
			'lockout_minutes' => 30,
		);

		if ( ! class_exists( 'Darja_Rihla_Shield_Plugin' ) ) {
			return $defaults;
		}

		$plugin = Darja_Rihla_Shield_Plugin::instance();
		if ( ! $plugin || ! $plugin->settings() ) {
			return $defaults;
		}

		$store = $plugin->settings();
		foreach ( $defaults as $key => $value ) {
			$defaults[ $key ] = (int) $store->get_value( 'login_lockout', $key, $value );
			if ( $defaults[ $key ] < 1 ) {
				$defaults[ $key ] = $value;
			}
		}

		return $defaults;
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

	/**
	 * @return string
	 */
	private function generic_message() {
		return __( 'The combination of user name and password is incorrect.', 'darja-rihla-shield' );
	}

	/**
	 * @return string
	 */
	private function locked_message() {
		return __( 'Too many failed attempts. Please try again later.', 'darja-rihla-shield' );
	}
}
