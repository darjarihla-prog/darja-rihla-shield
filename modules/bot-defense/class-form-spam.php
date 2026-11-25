<?php
/**
 * Honeypot, minimum fill time, token and blocklist for Fluent Forms and WPForms.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_Form_Spam {

	const FIELD_HP = 'drs_hp_name';
	const FIELD_TS = 'drs_hp_ts';

	/**
	 * @var bool
	 */
	private $already_rejected = false;

	/**
	 * Registers hooks for supported form plugins.
	 */
	public function boot() {
		add_action( 'fluentform/render_item_submit_button', array( $this, 'print_fields' ), 5, 2 );
		add_filter( 'fluentform/validation_errors', array( $this, 'fluent_errors' ), 10, 3 );
		add_action( 'fluentform/before_insert_submission', array( $this, 'fluent_before_insert' ), 10, 3 );

		add_action( 'wpforms_display_submit_before', array( $this, 'print_fields' ), 5, 1 );
		add_filter( 'wpforms_process_initial_errors', array( $this, 'wpforms_errors' ), 10, 2 );
	}

	/**
	 * Judges a submission. Returns a friendly error message, or an empty string.
	 *
	 * @param mixed $data
	 * @return string
	 */
	public function reject_reason( $data ) {
		$reason = $this->inspect( $data );
		if ( ! $reason ) {
			return '';
		}

		$this->handle_hit( $reason );

		return $this->friendly_error();
	}

	/**
	 * Hidden honeypot and timing token inside the form.
	 *
	 * @param mixed $unused_one
	 * @param mixed $unused_two
	 */
	public function print_fields( $unused_one = null, $unused_two = null ) {
		unset( $unused_one, $unused_two );

		$token = $this->make_token();
		$hp    = self::FIELD_HP;
		$ts    = self::FIELD_TS;
		?>
		<div class="drs-hp-wrap" aria-hidden="true">
			<label for="<?php echo esc_attr( $hp ); ?>"><?php echo esc_html__( 'Website (leave this field empty)', 'darja-rihla-shield' ); ?></label>
			<input type="text" name="<?php echo esc_attr( $hp ); ?>" id="<?php echo esc_attr( $hp ); ?>" value="" autocomplete="off" tabindex="-1" />
			<input type="hidden" name="<?php echo esc_attr( $ts ); ?>" value="<?php echo esc_attr( $token ); ?>" />
		</div>
		<style>
			.drs-hp-wrap{position:absolute!important;left:-10000px!important;top:auto!important;width:1px!important;height:1px!important;overflow:hidden!important;}
		</style>
		<?php
	}

	/**
	 * @param mixed $errors
	 * @param mixed $form_data
	 * @param mixed $form
	 * @return mixed
	 */
	public function fluent_errors( $errors, $form_data, $form ) {
		unset( $form );

		// Fluent Forms can run validation more than once per request. Log once.
		if ( ! $this->already_rejected ) {
			$reason = $this->inspect( $form_data );
			if ( ! $reason ) {
				return $errors;
			}

			$this->handle_hit( $reason );
		}

		if ( ! is_array( $errors ) ) {
			$errors = array();
		}

		$errors['drs_bot'] = array( $this->friendly_error() );

		return $errors;
	}

	/**
	 * Catches submissions that slipped past the validation filter, without a white screen.
	 *
	 * @param mixed $insert_data
	 * @param mixed $data
	 * @param mixed $form
	 */
	public function fluent_before_insert( $insert_data, $data, $form ) {
		unset( $insert_data, $form );

		if ( $this->already_rejected ) {
			return;
		}

		$reason = $this->inspect( $data );
		if ( ! $reason ) {
			return;
		}

		$this->handle_hit( $reason );

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			wp_send_json(
				array(
					'success' => false,
					'message' => $this->friendly_error(),
					'errors'  => array(
						'drs_bot' => array( $this->friendly_error() ),
					),
				),
				422
			);
		}

		wp_die(
			esc_html( $this->friendly_error() ),
			esc_html__( 'Form not sent', 'darja-rihla-shield' ),
			array( 'response' => 403 )
		);
	}

	/**
	 * @param mixed $errors
	 * @param mixed $form_data
	 * @return mixed
	 */
	public function wpforms_errors( $errors, $form_data ) {
		$reason = $this->inspect( isset( $_POST ) ? wp_unslash( $_POST ) : array() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! $reason ) {
			return $errors;
		}

		$this->handle_hit( $reason );

		if ( ! is_array( $errors ) ) {
			$errors = array();
		}

		$form_id = 0;
		if ( is_array( $form_data ) && isset( $form_data['id'] ) ) {
			$form_id = $form_data['id'];
		}

		if ( ! isset( $errors[ $form_id ] ) || ! is_array( $errors[ $form_id ] ) ) {
			$errors[ $form_id ] = array();
		}

		$errors[ $form_id ]['header'] = $this->friendly_error();

		return $errors;
	}

	/**
	 * @param mixed $data
	 * @return array|null
	 */
	private function inspect( $data ) {
		$post = array();
		// Public form submissions: the form plugin checks its own nonce; this only reads values to reject spam.
		if ( isset( $_POST ) && is_array( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		// Fluent Forms posts the whole form as one serialized "data" string and passes only
		// its own known fields to the validation filter. Read the raw string as well, or the
		// honeypot and token are never seen and every submission looks tokenless.
		if ( isset( $post['data'] ) && is_string( $post['data'] ) && isset( $post['form_id'] ) ) {
			$parsed = array();
			parse_str( $post['data'], $parsed );
			unset( $post['data'] );
			if ( is_array( $parsed ) ) {
				$post = array_merge( $parsed, $post );
			}
		}

		$hp = $this->find_field( $post, $data, self::FIELD_HP );
		if ( is_string( $hp ) && '' !== trim( $hp ) ) {
			return array(
				'type'   => 'form_honeypot',
				'detail' => '',
			);
		}

		$token  = $this->find_field( $post, $data, self::FIELD_TS );
		$timing = $this->validate_token( is_string( $token ) ? $token : '' );
		if ( 'missing' === $timing && ! empty( $this->setting( 'require_token', 1 ) ) ) {
			return array(
				'type'   => 'form_token',
				'detail' => '',
			);
		}
		if ( 'fast' === $timing ) {
			return array(
				'type'   => 'form_speed',
				'detail' => '',
			);
		}

		$values = array_merge( $this->collect_values( $data ), $this->collect_values( $post ) );
		$block_top = $this->setting( 'block_top_links', 1 );

		foreach ( $values as $item ) {
			if ( ! empty( $block_top ) ) {
				$top = $this->extract_top_domain( $item );
				if ( $top ) {
					return array(
						'type'   => 'form_top_domain',
						'detail' => $top,
					);
				}
			}

			$disposable = $this->disposable_hit( $item );
			if ( $disposable ) {
				return array(
					'type'   => 'form_disposable',
					'detail' => $disposable,
				);
			}
		}

		return null;
	}

	/**
	 * @param array $reason
	 */
	private function handle_hit( $reason ) {
		$this->already_rejected = true;

		$type   = isset( $reason['type'] ) ? $reason['type'] : 'form_honeypot';
		$detail = isset( $reason['detail'] ) ? $reason['detail'] : '';
		$log_id = 0;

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
	private function friendly_error() {
		return __( 'This form could not be sent. Please check your details and try again.', 'darja-rihla-shield' );
	}

	/**
	 * @return string
	 */
	private function make_token() {
		$stamp = (string) time();
		$hmac  = hash_hmac( 'sha256', $stamp, wp_salt( 'nonce' ) );

		return $stamp . '.' . $hmac;
	}

	/**
	 * @param string $token
	 * @return string ok|fast|missing
	 */
	private function validate_token( $token ) {
		if ( ! is_string( $token ) || '' === $token || false === strpos( $token, '.' ) ) {
			return 'missing';
		}

		$parts = explode( '.', $token, 2 );
		$stamp = $parts[0];
		$hmac  = isset( $parts[1] ) ? $parts[1] : '';

		if ( ! ctype_digit( $stamp ) || strlen( $hmac ) < 32 ) {
			return 'missing';
		}

		$expected = hash_hmac( 'sha256', $stamp, wp_salt( 'nonce' ) );
		if ( ! hash_equals( $expected, $hmac ) ) {
			return 'missing';
		}

		$age = time() - (int) $stamp;
		if ( $age < -60 ) {
			return 'missing';
		}

		// No upper age limit on purpose: page caches can serve form HTML that is days or
		// weeks old. A valid signature proves the form was rendered by this site; only the
		// lower bound (too fast) is a useful bot signal.

		$min = (int) $this->setting( 'min_fill_seconds', 3 );
		if ( $min < 1 ) {
			$min = 3;
		}

		if ( $age < $min ) {
			return 'fast';
		}

		return 'ok';
	}

	/**
	 * @param mixed  $post
	 * @param mixed  $data
	 * @param string $key
	 * @return mixed
	 */
	private function find_field( $post, $data, $key ) {
		if ( is_array( $post ) && array_key_exists( $key, $post ) ) {
			return $post[ $key ];
		}

		if ( is_array( $data ) && array_key_exists( $key, $data ) ) {
			return $data[ $key ];
		}

		if ( is_array( $data ) ) {
			foreach ( $data as $value ) {
				if ( is_array( $value ) && array_key_exists( $key, $value ) ) {
					return $value[ $key ];
				}
			}
		}

		return '';
	}

	/**
	 * @param mixed $data
	 * @return string[]
	 */
	private function collect_values( $data ) {
		$out = array();
		if ( is_array( $data ) ) {
			foreach ( $data as $key => $value ) {
				if ( in_array( $key, array( self::FIELD_HP, self::FIELD_TS ), true ) ) {
					continue;
				}
				$out = array_merge( $out, $this->collect_values( $value ) );
			}
			return $out;
		}

		if ( is_string( $data ) && '' !== $data ) {
			$out[] = $data;
		}

		return $out;
	}

	/**
	 * @param string $text
	 * @return string
	 */
	private function extract_top_domain( $text ) {
		if ( ! is_string( $text ) || false === stripos( $text, '.top' ) ) {
			return '';
		}

		if ( preg_match( '/(?:https?:\/\/|www\.)[^\s"\'<>]*\.top(?=[\/:?#\s"\'<>]|$)/i', $text, $m ) ) {
			return $this->host_from_match( $m[0] );
		}

		if ( preg_match( '/(?<![a-z0-9.-])[a-z0-9-]+(?:\.[a-z0-9-]+)*\.top(?![a-z0-9.-])/i', $text, $m ) ) {
			return strtolower( $m[0] );
		}

		return '';
	}

	/**
	 * @param string $match
	 * @return string
	 */
	private function host_from_match( $match ) {
		$match = preg_replace( '/^www\./i', 'http://www.', $match );
		$host  = wp_parse_url( $match, PHP_URL_HOST );
		if ( is_string( $host ) && '' !== $host ) {
			return strtolower( $host );
		}

		return strtolower( $match );
	}

	/**
	 * @param string $text
	 * @return string Matched email domain, or empty.
	 */
	private function disposable_hit( $text ) {
		if ( ! is_string( $text ) || false === strpos( $text, '@' ) ) {
			return '';
		}

		$patterns = $this->disposable_patterns();
		if ( empty( $patterns ) ) {
			return '';
		}

		if ( preg_match_all( '/[A-Z0-9._%+\-]+@([A-Z0-9.\-]+\.[A-Z]{2,})/i', $text, $matches ) ) {
			foreach ( $matches[1] as $domain ) {
				$domain = strtolower( $domain );
				if ( $this->domain_is_disposable( $domain, $patterns ) ) {
					return $domain;
				}
			}
		}

		return '';
	}

	/**
	 * @param string   $domain
	 * @param string[] $patterns
	 * @return bool
	 */
	private function domain_is_disposable( $domain, $patterns ) {
		foreach ( $patterns as $pattern ) {
			$wildcard = false;
			if ( substr( $pattern, -1 ) === '*' ) {
				$wildcard = true;
				$pattern  = rtrim( $pattern, '*' );
			}

			$pattern = ltrim( $pattern, '@' );
			if ( '' === $pattern ) {
				continue;
			}

			if ( $wildcard ) {
				if ( 0 === strpos( $domain, $pattern ) ) {
					return true;
				}
				continue;
			}

			if ( $domain === $pattern ) {
				return true;
			}

			if ( false === strpos( $pattern, '.' ) && 0 === strpos( $domain, $pattern . '.' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return string[]
	 */
	private function disposable_patterns() {
		$raw  = (string) $this->setting( 'disposable_domains', '' );
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$out   = array();
		if ( ! is_array( $lines ) ) {
			return $out;
		}

		foreach ( $lines as $line ) {
			$line = strtolower( trim( $line ) );
			$line = ltrim( $line, '@' );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}

		return $out;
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
