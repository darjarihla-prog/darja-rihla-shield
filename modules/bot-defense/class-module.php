<?php
/**
 * Module: bot defense for forms, decoys, logging and optional IP blocking.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$darja_rihla_shield_bot_helpers = array(
	'class-form-spam.php',
	'class-decoys.php',
	'class-ip-block.php',
	'class-abuseipdb.php',
);

foreach ( $darja_rihla_shield_bot_helpers as $darja_rihla_shield_bot_helper ) {
	$darja_rihla_shield_bot_path = __DIR__ . '/' . $darja_rihla_shield_bot_helper;
	if ( is_readable( $darja_rihla_shield_bot_path ) ) {
		require_once $darja_rihla_shield_bot_path;
	}
}

class Darja_Rihla_Shield_Module_Bot_Defense {

	/**
	 * @return string
	 */
	public function get_id() {
		return 'bot_defense';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'Bot defense', 'darja-rihla-shield' );
	}

	/**
	 * @return string
	 */
	public function get_description() {
		return __( 'Intercepts form spam and decoy hits, keeps a log and can block IP addresses temporarily. Form spam checks and decoys are on by default; they only log and reject. IP blocking is off by default.', 'darja-rihla-shield' );
	}

	/**
	 * Starts only the parts that are enabled.
	 */
	public function boot() {
		if ( ! empty( self::setting( 'form_spam', 1 ) ) && class_exists( 'Darja_Rihla_Shield_Form_Spam' ) ) {
			$form_spam = new Darja_Rihla_Shield_Form_Spam();
			$form_spam->boot();
		}

		if ( ! empty( self::setting( 'decoys', 1 ) ) && class_exists( 'Darja_Rihla_Shield_Decoys' ) ) {
			$decoys = new Darja_Rihla_Shield_Decoys();
			$decoys->boot();
		}

		if ( ! empty( self::setting( 'ip_block', 0 ) ) && class_exists( 'Darja_Rihla_Shield_IP_Block' ) ) {
			$block = new Darja_Rihla_Shield_IP_Block();
			$block->boot();
		}
	}

	/**
	 * @return array
	 */
	public function get_status() {
		if ( ! $this->is_module_enabled() ) {
			return array(
				'ok'     => true,
				'label'  => __( 'Off', 'darja-rihla-shield' ),
				'detail' => __( 'No form or decoy checks are running.', 'darja-rihla-shield' ),
			);
		}

		$parts = array();
		$parts[] = ! empty( self::setting( 'form_spam', 1 ) ) ? __( 'form spam on', 'darja-rihla-shield' ) : __( 'form spam off', 'darja-rihla-shield' );
		$parts[] = ! empty( self::setting( 'decoys', 1 ) ) ? __( 'decoys on', 'darja-rihla-shield' ) : __( 'decoys off', 'darja-rihla-shield' );
		$parts[] = ! empty( self::setting( 'ip_block', 0 ) ) ? __( 'IP blocking on', 'darja-rihla-shield' ) : __( 'IP blocking off', 'darja-rihla-shield' );

		return array(
			'ok'     => true,
			'label'  => __( 'Active', 'darja-rihla-shield' ),
			'detail' => implode( ', ', $parts ) . '.',
		);
	}

	/**
	 * @return array
	 */
	public function get_notices() {
		$notices = array();

		if ( class_exists( 'Darja_Rihla_Shield_Plugin' ) && Darja_Rihla_Shield_Plugin::has_overlapping_login_security() ) {
			$notices[] = array(
				'type' => 'info',
				'text' => sprintf(
					/* translators: %s: comma separated list of security plugin names */
					__( 'Another security plugin with login blocking is active (%s). Leave IP blocking in this module off unless you deliberately want an extra, site-wide block after a decoy or form spam hit.', 'darja-rihla-shield' ),
					implode( ', ', Darja_Rihla_Shield_Plugin::overlapping_security_plugins() )
				),
			);
		}

		if ( class_exists( 'Darja_Rihla_Shield_IP' ) && Darja_Rihla_Shield_IP::proxy_headers_present() ) {
			$notices[] = array(
				'type' => 'warning',
				'text' => __( 'This request carries reverse proxy or CDN headers. Behind a proxy, REMOTE_ADDR can be the proxy address, so every visitor would share one IP. Do not turn on IP blocking until the darja_rihla_shield_client_ip filter returns the real visitor IP.', 'darja-rihla-shield' ),
			);
		}

		$days      = class_exists( 'Darja_Rihla_Shield_Logger' ) ? Darja_Rihla_Shield_Logger::retention_days() : 30;
		$notices[] = array(
			'type' => 'info',
			'text' => sprintf(
				/* translators: %d: retention period in days */
				__( 'IP addresses in the log are personal data. Entries are deleted automatically after %d days. Mention this processing in your privacy policy.', 'darja-rihla-shield' ),
				$days
			),
		);

		return $notices;
	}

	/**
	 * @param Darja_Rihla_Shield_Settings $settings
	 */
	public function render_settings( $settings ) {
		$base = Darja_Rihla_Shield_Settings::OPTION . '[bot_defense]';
		$bot  = $settings->get_value( 'bot_defense', 'form_spam', 1 );

		$form_spam  = ! empty( $settings->get_value( 'bot_defense', 'form_spam', 1 ) );
		$decoys     = ! empty( $settings->get_value( 'bot_defense', 'decoys', 1 ) );
		$ip_block   = ! empty( $settings->get_value( 'bot_defense', 'ip_block', 0 ) );
		$min_fill   = (int) $settings->get_value( 'bot_defense', 'min_fill_seconds', 3 );
		$hours      = (int) $settings->get_value( 'bot_defense', 'block_hours', 24 );
		$decoy_users = (string) $settings->get_value( 'bot_defense', 'decoy_usernames', '' );
		$fake_path  = (string) $settings->get_value( 'bot_defense', 'fake_login_path', '/wp-login-old.php' );
		$trap_path  = (string) $settings->get_value( 'bot_defense', 'trap_path', '' );
		$req_token  = ! empty( $settings->get_value( 'bot_defense', 'require_token', 1 ) );
		$domains    = (string) $settings->get_value( 'bot_defense', 'disposable_domains', '' );
		$block_top  = ! empty( $settings->get_value( 'bot_defense', 'block_top_links', 1 ) );
		$whitelist  = (string) $settings->get_value( 'bot_defense', 'whitelist_ips', '' );
		$key        = (string) $settings->get_value( 'bot_defense', 'abuseipdb_key', '' );
		$auto_rep   = ! empty( $settings->get_value( 'bot_defense', 'abuseipdb_auto_report', 0 ) );
		$do_check   = ! empty( $settings->get_value( 'bot_defense', 'abuseipdb_check', 0 ) );
		$threshold  = (int) $settings->get_value( 'bot_defense', 'abuseipdb_threshold', 75 );
		$from_const = class_exists( 'Darja_Rihla_Shield_AbuseIPDB' ) && Darja_Rihla_Shield_AbuseIPDB::constant_defined();
		$masked     = $from_const ? '' : $this->mask_key( $key );
		$log_url    = admin_url( 'admin.php?page=darja-rihla-shield-log' );
		unset( $bot );
		?>
		<p class="darja-rihla-help">
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: log page URL */
					__( 'You can find the log under <a href="%s">Darja Rihla Shield, Log</a>.', 'darja-rihla-shield' ),
					esc_url( $log_url )
				),
				array( 'a' => array( 'href' => array() ) )
			);
			?>
		</p>

		<h3 class="darja-rihla-subhead"><?php echo esc_html__( 'Form spam', 'darja-rihla-shield' ); ?></h3>
		<?php $this->render_toggle( $base, 'form_spam', 'darja-rihla-bot-form-spam', $form_spam, __( 'Intercept form spam', 'darja-rihla-shield' ) ); ?>
		<p class="darja-rihla-help"><?php echo esc_html__( 'Adds a hidden honeypot, a signed token and a minimum fill time to Fluent Forms and WPForms. Submissions with a link to a .top domain or a known disposable email domain are rejected with a friendly error message.', 'darja-rihla-shield' ); ?></p>
		<div class="darja-rihla-field-row">
			<label for="darja-rihla-bot-min-fill"><?php echo esc_html__( 'Minimum fill time in seconds', 'darja-rihla-shield' ); ?></label>
			<input type="number" id="darja-rihla-bot-min-fill" name="<?php echo esc_attr( $base . '[min_fill_seconds]' ); ?>" value="<?php echo esc_attr( (string) $min_fill ); ?>" min="1" max="60" step="1" />
		</div>
		<?php $this->render_toggle( $base, 'require_token', 'darja-rihla-bot-token', $req_token, __( 'Reject submissions without a valid form token', 'darja-rihla-shield' ) ); ?>
		<p class="darja-rihla-help"><?php echo esc_html__( 'Bots that post straight to the form endpoint never load the form and have no token. Turn this off only if a form type (for example a conversational or multi-step form) does not print the hidden fields.', 'darja-rihla-shield' ); ?></p>
		<?php $this->render_toggle( $base, 'block_top_links', 'darja-rihla-bot-top', $block_top, __( 'Reject links to .top domains', 'darja-rihla-shield' ) ); ?>
		<details class="darja-rihla-advanced">
			<summary><?php echo esc_html__( 'Advanced', 'darja-rihla-shield' ); ?></summary>
		<div class="darja-rihla-field-stack">
			<label for="darja-rihla-bot-domains"><?php echo esc_html__( 'Disposable email domains (one per line)', 'darja-rihla-shield' ); ?></label>
			<textarea id="darja-rihla-bot-domains" name="<?php echo esc_attr( $base . '[disposable_domains]' ); ?>" rows="8" cols="40"><?php echo esc_textarea( $domains ); ?></textarea>
			<p class="darja-rihla-help"><?php echo esc_html__( 'A name without a dot (such as pokamail) matches every TLD. A trailing asterisk (such as avtovoz-av*) is a prefix. You can extend or shorten this list yourself.', 'darja-rihla-shield' ); ?></p>
		</div>
		</details>

		<h3 class="darja-rihla-subhead"><?php echo esc_html__( 'Decoys', 'darja-rihla-shield' ); ?></h3>
		<?php $this->render_toggle( $base, 'decoys', 'darja-rihla-bot-decoys', $decoys, __( 'Enable decoys', 'darja-rihla-shield' ) ); ?>
		<p class="darja-rihla-help"><?php echo esc_html__( 'A login attempt with a decoy user name, a visit to the fake login path or following the hidden link is logged. Enumeration through ?author= or /wp-json/wp/v2/users is logged too. Real accounts are never treated as decoys. Both paths are listed as Disallow in robots.txt. The hidden link path is generated randomly on activation.', 'darja-rihla-shield' ); ?></p>
		<details class="darja-rihla-advanced">
			<summary><?php echo esc_html__( 'Advanced', 'darja-rihla-shield' ); ?></summary>
		<div class="darja-rihla-field-stack">
			<label for="darja-rihla-bot-decoy-users"><?php echo esc_html__( 'Decoy user names (one per line)', 'darja-rihla-shield' ); ?></label>
			<textarea id="darja-rihla-bot-decoy-users" name="<?php echo esc_attr( $base . '[decoy_usernames]' ); ?>" rows="3" cols="40"><?php echo esc_textarea( $decoy_users ); ?></textarea>
		</div>
		<div class="darja-rihla-field-row darja-rihla-field-row-wide">
			<label for="darja-rihla-bot-fake-path"><?php echo esc_html__( 'Fake login path', 'darja-rihla-shield' ); ?></label>
			<input type="text" id="darja-rihla-bot-fake-path" name="<?php echo esc_attr( $base . '[fake_login_path]' ); ?>" value="<?php echo esc_attr( $fake_path ); ?>" />
		</div>
		<div class="darja-rihla-field-row darja-rihla-field-row-wide">
			<label for="darja-rihla-bot-trap-path"><?php echo esc_html__( 'Hidden link path', 'darja-rihla-shield' ); ?></label>
			<input type="text" id="darja-rihla-bot-trap-path" name="<?php echo esc_attr( $base . '[trap_path]' ); ?>" value="<?php echo esc_attr( $trap_path ); ?>" />
		</div>
		</details>

		<h3 class="darja-rihla-subhead"><?php echo esc_html__( 'IP blocking', 'darja-rihla-shield' ); ?></h3>
		<?php $this->render_toggle( $base, 'ip_block', 'darja-rihla-bot-ip-block', $ip_block, __( 'Block flagged IP addresses site-wide', 'darja-rihla-shield' ) ); ?>
		<p class="darja-rihla-help"><?php echo esc_html__( 'Off by default. When on, a flagged IP gets a 403 on the whole site for 24 hours (adjustable). Only REMOTE_ADDR is used, not X-Forwarded-For. Logged-in administrators are never blocked. Only strong signals lead to a block: the honeypot, a decoy user name and the decoy paths. Leave this off when another security plugin already blocks, or when the site runs behind a proxy or CDN.', 'darja-rihla-shield' ); ?></p>
		<details class="darja-rihla-advanced">
			<summary><?php echo esc_html__( 'Advanced', 'darja-rihla-shield' ); ?></summary>
		<div class="darja-rihla-field-row">
			<label for="darja-rihla-bot-block-hours"><?php echo esc_html__( 'Block duration in hours', 'darja-rihla-shield' ); ?></label>
			<input type="number" id="darja-rihla-bot-block-hours" name="<?php echo esc_attr( $base . '[block_hours]' ); ?>" value="<?php echo esc_attr( (string) $hours ); ?>" min="1" max="168" step="1" />
		</div>
		<div class="darja-rihla-field-stack">
			<label for="darja-rihla-bot-whitelist"><?php echo esc_html__( 'Allowlist (one IP per line)', 'darja-rihla-shield' ); ?></label>
			<textarea id="darja-rihla-bot-whitelist" name="<?php echo esc_attr( $base . '[whitelist_ips]' ); ?>" rows="3" cols="40" placeholder="192.0.2.10"><?php echo esc_textarea( $whitelist ); ?></textarea>
			<p class="darja-rihla-help"><?php echo esc_html__( 'These addresses are never blocked. IPv4 CIDR such as 192.168.1.0/24 is allowed too.', 'darja-rihla-shield' ); ?></p>
		</div>
		</details>

		<details class="darja-rihla-advanced">
			<summary><?php echo esc_html__( 'Advanced', 'darja-rihla-shield' ); ?></summary>
		<h3 class="darja-rihla-subhead"><?php echo esc_html__( 'AbuseIPDB', 'darja-rihla-shield' ); ?></h3>
		<p class="darja-rihla-help"><?php echo esc_html__( 'Optional and off by default. With an API key you can report an IP from the log, or report clear decoy and spam hits automatically. An optional score lookup enriches the log. Failed requests are ignored silently.', 'darja-rihla-shield' ); ?></p>
		<?php if ( $from_const ) : ?>
			<p class="darja-rihla-help"><?php echo esc_html__( 'The API key is managed safely via wp-config.php (DARJA_RIHLA_SHIELD_ABUSEIPDB_KEY). The value is never shown here.', 'darja-rihla-shield' ); ?></p>
			<div class="darja-rihla-field-row darja-rihla-field-row-wide">
				<label for="darja-rihla-bot-abip-key"><?php echo esc_html__( 'API key', 'darja-rihla-shield' ); ?></label>
				<input type="text" id="darja-rihla-bot-abip-key" value="" autocomplete="off" disabled="disabled" placeholder="<?php echo esc_attr__( 'Managed in wp-config.php', 'darja-rihla-shield' ); ?>" />
			</div>
		<?php else : ?>
		<div class="darja-rihla-field-row darja-rihla-field-row-wide">
			<label for="darja-rihla-bot-abip-key"><?php echo esc_html__( 'API key', 'darja-rihla-shield' ); ?></label>
			<input type="text" id="darja-rihla-bot-abip-key" name="<?php echo esc_attr( $base . '[abuseipdb_key]' ); ?>" value="" autocomplete="off" placeholder="<?php echo esc_attr( $masked ? $masked : __( 'Paste a key here', 'darja-rihla-shield' ) ); ?>" />
		</div>
		<?php if ( $masked ) : ?>
			<p class="darja-rihla-help"><?php echo esc_html( sprintf( /* translators: %s: masked key */ __( 'A key is already stored: %s. Leave the field empty to keep it, or paste a new key.', 'darja-rihla-shield' ), $masked ) ); ?></p>
			<label class="darja-rihla-check" for="darja-rihla-bot-abip-clear">
				<input type="checkbox" id="darja-rihla-bot-abip-clear" name="<?php echo esc_attr( $base . '[abuseipdb_clear_key]' ); ?>" value="1" />
				<span><?php echo esc_html__( 'Delete stored key', 'darja-rihla-shield' ); ?></span>
			</label>
		<?php endif; ?>
		<?php endif; ?>
		<?php $this->render_toggle( $base, 'abuseipdb_auto_report', 'darja-rihla-bot-abip-auto', $auto_rep, __( 'Report clear hits automatically', 'darja-rihla-shield' ) ); ?>
		<?php $this->render_toggle( $base, 'abuseipdb_check', 'darja-rihla-bot-abip-check', $do_check, __( 'Look up the score of a flagged IP', 'darja-rihla-shield' ) ); ?>
		<div class="darja-rihla-field-row">
			<label for="darja-rihla-bot-abip-threshold"><?php echo esc_html__( 'Score threshold (0-100)', 'darja-rihla-shield' ); ?></label>
			<input type="number" id="darja-rihla-bot-abip-threshold" name="<?php echo esc_attr( $base . '[abuseipdb_threshold]' ); ?>" value="<?php echo esc_attr( (string) $threshold ); ?>" min="1" max="100" step="1" />
		</div>
		</details>
		<?php
	}

	/**
	 * Actions after a logged hit: optional score lookup, block and report.
	 *
	 * @param string $type
	 * @param int    $log_id
	 */
	public static function after_flag( $type, $log_id = 0 ) {
		$ip = class_exists( 'Darja_Rihla_Shield_IP' ) ? Darja_Rihla_Shield_IP::get() : '0.0.0.0';

		if ( class_exists( 'Darja_Rihla_Shield_AbuseIPDB' ) && Darja_Rihla_Shield_AbuseIPDB::check_enabled() ) {
			$score = Darja_Rihla_Shield_AbuseIPDB::check( $ip );
			if ( is_int( $score ) && $score >= Darja_Rihla_Shield_AbuseIPDB::threshold() && class_exists( 'Darja_Rihla_Shield_Logger' ) ) {
				Darja_Rihla_Shield_Logger::add(
					'abuseipdb_score',
					sprintf(
						/* translators: %d: abuse confidence score */
						__( 'Score %d.', 'darja-rihla-shield' ),
						$score
					)
				);
			}
		}

		if ( ! empty( self::setting( 'ip_block', 0 ) ) && class_exists( 'Darja_Rihla_Shield_IP_Block' ) && self::is_blockable( $type ) ) {
			$hours = (int) self::setting( 'block_hours', 24 );
			Darja_Rihla_Shield_IP_Block::block( $ip, $hours, $type );
		}

		if ( $log_id && class_exists( 'Darja_Rihla_Shield_AbuseIPDB' ) && Darja_Rihla_Shield_AbuseIPDB::auto_report_enabled() && Darja_Rihla_Shield_AbuseIPDB::is_auto_reportable( $type ) ) {
			// Use the live request IP. The stored log value may be masked.
			$ok = Darja_Rihla_Shield_AbuseIPDB::report( $ip, $type, '' );
			if ( $ok && class_exists( 'Darja_Rihla_Shield_Logger' ) ) {
				Darja_Rihla_Shield_Logger::mark_reported( (int) $log_id );
			}
		}
	}

	/**
	 * Only strong signals lead to an IP block. A fast submission, a missing token or an
	 * author query can come from a real visitor (stale cache, a curious reader), so those
	 * are logged but never blocked.
	 *
	 * @param string $type
	 * @return bool
	 */
	public static function is_blockable( $type ) {
		$strong = array( 'form_honeypot', 'decoy_username', 'trap_path', 'trap_link' );

		/**
		 * Filters which event types may lead to a temporary IP block.
		 *
		 * @param string[] $strong Event types.
		 */
		$strong = apply_filters( 'darja_rihla_shield_blockable_events', $strong );

		return is_array( $strong ) && in_array( (string) $type, $strong, true );
	}

	/**
	 * @param string $key
	 * @param mixed  $fallback
	 * @return mixed
	 */
	public static function setting( $key, $fallback = null ) {
		if ( class_exists( 'Darja_Rihla_Shield_Plugin' ) ) {
			$plugin = Darja_Rihla_Shield_Plugin::current();
			if ( $plugin && $plugin->settings() ) {
				return $plugin->settings()->get_value( 'bot_defense', $key, $fallback );
			}
		}

		if ( class_exists( 'Darja_Rihla_Shield_Settings' ) && function_exists( 'get_option' ) ) {
			$saved  = get_option( Darja_Rihla_Shield_Settings::OPTION, array() );
			$merged = Darja_Rihla_Shield_Settings::merge_defaults( is_array( $saved ) ? $saved : array() );
			if ( isset( $merged['bot_defense'] ) && is_array( $merged['bot_defense'] ) && array_key_exists( $key, $merged['bot_defense'] ) ) {
				return $merged['bot_defense'][ $key ];
			}
		}

		return $fallback;
	}

	/**
	 * @param string $base
	 * @param string $key
	 * @param string $id
	 * @param bool   $checked
	 * @param string $label
	 */
	private function render_toggle( $base, $key, $id, $checked, $label ) {
		$field = $base . '[' . $key . ']';
		?>
		<label class="darja-rihla-check" for="<?php echo esc_attr( $id ); ?>">
			<input type="hidden" name="<?php echo esc_attr( $field ); ?>" value="0" />
			<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field ); ?>" value="1" <?php checked( $checked, true ); ?> />
			<span><?php echo esc_html( $label ); ?></span>
		</label>
		<?php
	}

	/**
	 * @param string $key
	 * @return string
	 */
	private function mask_key( $key ) {
		if ( ! is_string( $key ) || strlen( $key ) < 8 ) {
			return $key ? str_repeat( '•', 8 ) : '';
		}

		return str_repeat( '•', 8 ) . substr( $key, -4 );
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
