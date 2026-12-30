<?php
/**
 * Module: send conservative security headers. CSP stays Report-Only and optional.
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
		return __( 'Sends X-Content-Type-Options, X-Frame-Options, Referrer-Policy and Permissions-Policy (camera, microphone and geolocation off). An optional Content-Security-Policy-Report-Only helper can list Google Fonts, Stripe, PayPal or analytics. Existing headers are not duplicated.', 'darja-rihla-shield' );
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
				'detail' => __( 'Standard headers plus HSTS on HTTPS. PHP delivery only, unless you also add the .htaccess rules.', 'darja-rihla-shield' ),
			);
		}

		return array(
			'ok'     => true,
			'label'  => __( 'Without HSTS', 'darja-rihla-shield' ),
			'detail' => __( 'Standard headers on, HSTS off. PHP delivery only, unless you also add the .htaccess rules.', 'darja-rihla-shield' ),
		);
	}

	/**
	 * @return array
	 */
	public function get_notices() {
		return array(
			array(
				'type' => 'info',
				'text' => __( 'PHP can only add headers to responses that WordPress generates. Page caches that serve HTML straight from disk, such as WP Fastest Cache, skip PHP, so those files never receive the headers. Copy the Apache snippet below into .htaccess if you use such a cache.', 'darja-rihla-shield' ),
			),
		);
	}

	/**
	 * @param Darja_Rihla_Shield_Settings $settings
	 */
	public function render_settings( $settings ) {
		$hsts     = ! empty( $settings->get_value( 'security_headers', 'hsts', 0 ) );
		$csp_on   = ! empty( $settings->get_value( 'security_headers', 'csp_report_only', 0 ) );
		$presets  = $settings->get_value( 'security_headers', 'csp_presets', array() );
		$presets  = is_array( $presets ) ? $presets : array();
		$field    = Darja_Rihla_Shield_Settings::OPTION . '[security_headers][hsts]';
		$csp_f    = Darja_Rihla_Shield_Settings::OPTION . '[security_headers][csp_report_only]';
		$preset_f = Darja_Rihla_Shield_Settings::OPTION . '[security_headers][csp_presets][]';
		$snippet  = self::htaccess_snippet( self::headers_for_snippet( $hsts, $csp_on, $presets ) );
		$csp      = self::build_csp_report_only( $presets );
		?>
		<label class="darja-rihla-check" for="darja-rihla-hsts">
			<input type="hidden" name="<?php echo esc_attr( $field ); ?>" value="0" />
			<input type="checkbox" id="darja-rihla-hsts" name="<?php echo esc_attr( $field ); ?>" value="1" <?php checked( $hsts, true ); ?> />
			<span><?php echo esc_html__( 'Enable HSTS (HTTPS only)', 'darja-rihla-shield' ); ?></span>
		</label>
		<p class="darja-rihla-help">
			<?php echo esc_html__( 'HSTS tells browsers to use HTTPS only. Turn it on only when the whole site is reliably available over HTTPS. Enabling it by mistake can lock visitors out for a while, which is why it is off by default.', 'darja-rihla-shield' ); ?>
		</p>

		<details class="darja-rihla-advanced">
			<summary><?php echo esc_html__( 'Advanced', 'darja-rihla-shield' ); ?></summary>

			<h3 class="darja-rihla-subhead"><?php echo esc_html__( 'PHP headers and webserver headers', 'darja-rihla-shield' ); ?></h3>
			<p class="darja-rihla-help">
				<?php echo esc_html__( 'This module sends headers from PHP. That covers normal WordPress pages, the dashboard and the login screen. Static cache files never run PHP, so they need the same headers at webserver level. The snippet is read-only: copy it yourself. Each header is unset first, then set, so duplicates do not pile up.', 'darja-rihla-shield' ); ?>
			</p>
			<label class="darja-rihla-field-stack" for="darja-rihla-htaccess">
				<span><?php echo esc_html__( 'Apache .htaccess snippet (mod_headers)', 'darja-rihla-shield' ); ?></span>
				<textarea id="darja-rihla-htaccess" rows="14" cols="40" readonly="readonly"><?php echo esc_textarea( $snippet ); ?></textarea>
			</label>

			<h3 class="darja-rihla-subhead"><?php echo esc_html__( 'CSP Report-Only helper', 'darja-rihla-shield' ); ?></h3>
			<p class="darja-rihla-help">
				<?php echo esc_html__( 'Report-Only does not block anything. Browsers only report violations. Use it to learn which sources a strict policy would need, then decide later whether a blocking CSP is safe for this site.', 'darja-rihla-shield' ); ?>
			</p>
			<label class="darja-rihla-check" for="darja-rihla-csp-ro">
				<input type="hidden" name="<?php echo esc_attr( $csp_f ); ?>" value="0" />
				<input type="checkbox" id="darja-rihla-csp-ro" name="<?php echo esc_attr( $csp_f ); ?>" value="1" <?php checked( $csp_on, true ); ?> />
				<span><?php echo esc_html__( 'Send Content-Security-Policy-Report-Only', 'darja-rihla-shield' ); ?></span>
			</label>
			<?php foreach ( self::csp_preset_labels() as $key => $label ) : ?>
				<label class="darja-rihla-check" for="darja-rihla-csp-<?php echo esc_attr( $key ); ?>">
					<input type="checkbox" id="darja-rihla-csp-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $preset_f ); ?>" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $presets, true ), true ); ?> />
					<span><?php echo esc_html( $label ); ?></span>
				</label>
			<?php endforeach; ?>
			<label class="darja-rihla-field-stack" for="darja-rihla-csp-preview">
				<span><?php echo esc_html__( 'Generated Report-Only policy', 'darja-rihla-shield' ); ?></span>
				<textarea id="darja-rihla-csp-preview" rows="6" cols="40" readonly="readonly"><?php echo esc_textarea( $csp ); ?></textarea>
			</label>
		</details>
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
	 * Read-only Apache snippet. Header unset plus Header always unset prevent
	 * duplicates, including on error responses and cached static files.
	 *
	 * @param array $headers Name to value.
	 * @return string
	 */
	public static function htaccess_snippet( $headers ) {
		$lines   = array();
		$lines[] = '<IfModule mod_headers.c>';

		if ( is_array( $headers ) ) {
			foreach ( $headers as $name => $value ) {
				$name  = self::sanitize_header_name( $name );
				$value = self::sanitize_header_value( $value );
				if ( '' === $name || '' === $value ) {
					continue;
				}
				$lines[] = "\tHeader unset " . $name;
				$lines[] = "\tHeader always unset " . $name;
				$lines[] = "\tHeader always set " . $name . ' "' . $value . '"';
			}
		}

		$lines[] = '</IfModule>';

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * @param bool  $hsts
	 * @param bool  $csp_on
	 * @param array $presets
	 * @return array
	 */
	public static function headers_for_snippet( $hsts, $csp_on, $presets ) {
		$headers = array(
			'X-Content-Type-Options' => 'nosniff',
			'X-Frame-Options'        => 'SAMEORIGIN',
			'Referrer-Policy'        => 'strict-origin-when-cross-origin',
			'Permissions-Policy'     => 'camera=(), microphone=(), geolocation=()',
		);

		if ( $hsts ) {
			$headers['Strict-Transport-Security'] = 'max-age=31536000';
		}

		if ( $csp_on ) {
			$headers['Content-Security-Policy-Report-Only'] = self::build_csp_report_only( $presets );
		}

		return $headers;
	}

	/**
	 * @return array
	 */
	public static function csp_preset_labels() {
		return array(
			'google_fonts' => __( 'Google Fonts', 'darja-rihla-shield' ),
			'stripe'       => __( 'Stripe', 'darja-rihla-shield' ),
			'paypal'       => __( 'PayPal', 'darja-rihla-shield' ),
			'analytics'    => __( 'Analytics (Google Tag Manager and Analytics)', 'darja-rihla-shield' ),
		);
	}

	/**
	 * Builds a conservative Report-Only policy from selected presets.
	 *
	 * @param mixed $presets
	 * @return string
	 */
	public static function build_csp_report_only( $presets ) {
		$presets = is_array( $presets ) ? $presets : array();
		$script  = array( "'self'" );
		$style   = array( "'self'", "'unsafe-inline'" );
		$font    = array( "'self'" );
		$img     = array( "'self'", 'data:' );
		$connect = array( "'self'" );
		$frame   = array( "'self'" );

		if ( in_array( 'google_fonts', $presets, true ) ) {
			$style[] = 'https://fonts.googleapis.com';
			$font[]  = 'https://fonts.gstatic.com';
		}

		if ( in_array( 'stripe', $presets, true ) ) {
			$script[]  = 'https://js.stripe.com';
			$frame[]   = 'https://js.stripe.com';
			$frame[]   = 'https://hooks.stripe.com';
			$connect[] = 'https://api.stripe.com';
		}

		if ( in_array( 'paypal', $presets, true ) ) {
			$script[] = 'https://www.paypal.com';
			$script[] = 'https://www.paypalobjects.com';
			$frame[]  = 'https://www.paypal.com';
			$img[]    = 'https://www.paypalobjects.com';
		}

		if ( in_array( 'analytics', $presets, true ) ) {
			$script[]  = 'https://www.googletagmanager.com';
			$script[]  = 'https://www.google-analytics.com';
			$connect[] = 'https://www.google-analytics.com';
			$connect[] = 'https://www.googletagmanager.com';
			$img[]     = 'https://www.google-analytics.com';
			$img[]     = 'https://www.googletagmanager.com';
		}

		$parts = array(
			"default-src 'self'",
			'script-src ' . implode( ' ', array_unique( $script ) ),
			'style-src ' . implode( ' ', array_unique( $style ) ),
			'font-src ' . implode( ' ', array_unique( $font ) ),
			'img-src ' . implode( ' ', array_unique( $img ) ),
			'connect-src ' . implode( ' ', array_unique( $connect ) ),
			'frame-src ' . implode( ' ', array_unique( $frame ) ),
			"object-src 'none'",
			"base-uri 'self'",
		);

		return implode( '; ', $parts );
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

		if ( $this->csp_report_only_enabled() ) {
			$headers['Content-Security-Policy-Report-Only'] = self::build_csp_report_only( $this->csp_presets() );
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
	private function csp_report_only_enabled() {
		if ( ! class_exists( 'Darja_Rihla_Shield_Plugin' ) ) {
			return false;
		}

		$plugin = Darja_Rihla_Shield_Plugin::instance();
		if ( ! $plugin || ! $plugin->settings() ) {
			return false;
		}

		return ! empty( $plugin->settings()->get_value( 'security_headers', 'csp_report_only', 0 ) );
	}

	/**
	 * @return array
	 */
	private function csp_presets() {
		if ( ! class_exists( 'Darja_Rihla_Shield_Plugin' ) ) {
			return array();
		}

		$plugin = Darja_Rihla_Shield_Plugin::instance();
		if ( ! $plugin || ! $plugin->settings() ) {
			return array();
		}

		$presets = $plugin->settings()->get_value( 'security_headers', 'csp_presets', array() );

		return is_array( $presets ) ? $presets : array();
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
	 * @param mixed $name
	 * @return string
	 */
	private static function sanitize_header_name( $name ) {
		$name = (string) $name;
		if ( ! preg_match( '/^[A-Za-z0-9\-]+$/', $name ) ) {
			return '';
		}

		return $name;
	}

	/**
	 * @param mixed $value
	 * @return string
	 */
	private static function sanitize_header_value( $value ) {
		$value = (string) $value;
		$value = str_replace( array( "\r", "\n", '"' ), '', $value );

		return trim( $value );
	}
}
