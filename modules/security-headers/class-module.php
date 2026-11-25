<?php
/**
 * Module: send conservative security headers, without a CSP.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_Module_Security_Headers {

	/**
	 * @return string
	 */
	public function get_id() {
		return 'security_headers';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Security headers', 'darja-rihla-shield' );
	}

	/**
	 * @return string
	 */
	public function get_description() {
		return __( 'Sends X-Content-Type-Options, X-Frame-Options, Referrer-Policy and Permissions-Policy (camera, microphone and geolocation off). No CSP is sent, so ad, consent and analytics scripts keep working. Existing headers are not duplicated.', 'darja-rihla-shield' );
	}

	/**
	 * Registers the hooks of this module.
	 */
	public function boot() {
		add_filter( 'wp_headers', array( $this, 'filter_wp_headers' ) );
		add_action( 'send_headers', array( $this, 'send_raw_headers' ), 11 );
		add_action( 'admin_init', array( $this, 'send_raw_headers' ), 11 );
		add_action( 'login_init', array( $this, 'send_raw_headers' ), 11 );
		add_filter( 'rest_pre_serve_request', array( $this, 'send_rest_headers' ), 10, 1 );
	}

	/**
	 * @return array
	 */
	public function get_status() {
		if ( ! $this->is_module_enabled() ) {
			return array(
				'ok'     => true,
				'label'  => __( 'Off', 'darja-rihla-shield' ),
				'detail' => __( 'This module sends no extra headers.', 'darja-rihla-shield' ),
			);
		}

		if ( $this->hsts_enabled() ) {
			return array(
				'ok'     => true,
				'label'  => __( 'Including HSTS', 'darja-rihla-shield' ),
				'detail' => __( 'Standard headers plus HSTS on HTTPS. No CSP.', 'darja-rihla-shield' ),
			);
		}

		return array(
			'ok'     => true,
			'label'  => __( 'Without HSTS', 'darja-rihla-shield' ),
			'detail' => __( 'Standard headers on, HSTS off, no CSP.', 'darja-rihla-shield' ),
		);
	}

	/**
	 * @param Darja_Rihla_Shield_Settings $settings
	 */
	public function render_settings( $settings ) {
		$hsts  = ! empty( $settings->get_value( 'security_headers', 'hsts', 0 ) );
		$field = Darja_Rihla_Shield_Settings::OPTION . '[security_headers][hsts]';
		?>
		<label class="darja-rihla-check" for="darja-rihla-hsts">
			<input type="hidden" name="<?php echo esc_attr( $field ); ?>" value="0" />
			<input type="checkbox" id="darja-rihla-hsts" name="<?php echo esc_attr( $field ); ?>" value="1" <?php checked( $hsts, true ); ?> />
			<span><?php echo esc_html__( 'Enable HSTS (HTTPS only)', 'darja-rihla-shield' ); ?></span>
		</label>
		<p class="darja-rihla-help">
			<?php echo esc_html__( 'HSTS tells browsers to use HTTPS only. Turn it on only when the whole site is reliably available over HTTPS. Enabling it by mistake can lock visitors out for a while, which is why it is off by default. There is deliberately no CSP, because a strict CSP easily breaks ad, consent and analytics scripts.', 'darja-rihla-shield' ); ?>
		</p>
		<?php
	}

	/**
	 * @param array $headers
	 * @return array
	 */
	public function filter_wp_headers( $headers ) {
		if ( ! is_array( $headers ) ) {
			$headers = array();
		}

		foreach ( $this->desired_headers() as $name => $value ) {
			if ( ! $this->array_has_header( $headers, $name ) ) {
				$headers[ $name ] = $value;
			}
		}

		return $headers;
	}

	/**
	 * For admin, login, ajax and cases where wp_headers does not run.
	 */
	public function send_raw_headers() {
		if ( headers_sent() ) {
			return;
		}

		foreach ( $this->desired_headers() as $name => $value ) {
			if ( ! $this->header_already_sent( $name ) ) {
				header( $name . ': ' . $value );
			}
		}
	}

	/**
	 * @param bool $served
	 * @return bool
	 */
	public function send_rest_headers( $served ) {
		$this->send_raw_headers();

		return $served;
	}

	/**
	 * @return array
	 */
	private function desired_headers() {
		$headers = array(
			'X-Content-Type-Options' => 'nosniff',
			'X-Frame-Options'        => 'SAMEORIGIN',
			'Referrer-Policy'        => 'strict-origin-when-cross-origin',
			'Permissions-Policy'     => 'camera=(), microphone=(), geolocation=()',
		);

		if ( $this->hsts_enabled() && function_exists( 'is_ssl' ) && is_ssl() ) {
			$headers['Strict-Transport-Security'] = 'max-age=31536000';
		}

		return $headers;
	}

	/**
	 * @param array  $headers
	 * @param string $name
	 * @return bool
	 */
	private function array_has_header( $headers, $name ) {
		foreach ( $headers as $key => $value ) {
			unset( $value );
			if ( 0 === strcasecmp( (string) $key, $name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string $name
	 * @return bool
	 */
	private function header_already_sent( $name ) {
		if ( ! function_exists( 'headers_list' ) ) {
			return false;
		}

		$list = headers_list();
		if ( ! is_array( $list ) ) {
			return false;
		}

		$prefix = strtolower( $name ) . ':';
		foreach ( $list as $line ) {
			if ( 0 === strpos( strtolower( (string) $line ), $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return bool
	 */
	private function hsts_enabled() {
		if ( ! class_exists( 'Darja_Rihla_Shield_Plugin' ) ) {
			return false;
		}

		$plugin = Darja_Rihla_Shield_Plugin::instance();
		if ( ! $plugin || ! $plugin->settings() ) {
			return false;
		}

		return ! empty( $plugin->settings()->get_value( 'security_headers', 'hsts', 0 ) );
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
