<?php
/**
 * Darja Rihla Shield standalone tests. No WordPress database required.
 *
 * @package Darja_Rihla_Shield
 */

error_reporting( E_ALL );
set_error_handler(
	function ( $no, $str, $file, $line ) {
		if ( ! ( error_reporting() & $no ) ) {
			return false;
		}
		throw new ErrorException( $str, 0, $no, $file, $line );
	}
);

$ROOT = dirname( __DIR__ );
define( 'ABSPATH', $ROOT . '/' );
define( 'DARJA_RIHLA_SHIELD_VERSION', '2.1.0' );
define( 'DARJA_RIHLA_SHIELD_FILE', $ROOT . '/darja-rihla-shield.php' );
define( 'DARJA_RIHLA_SHIELD_DIR', $ROOT . '/' );
define( 'DARJA_RIHLA_SHIELD_URL', 'https://example.test/wp-content/plugins/darja-rihla-shield/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opts']       = array();
$GLOBALS['hooks']      = array();
$GLOBALS['events']     = array();
$GLOBALS['t_can']      = true;
$GLOBALS['t_logged']   = false;
$GLOBALS['transients'] = array();

function add_action( $tag, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $tag ][ $prio ][] = array( $cb, $args );
	return true;
}
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) {
	return add_action( $tag, $cb, $prio, $args );
}
function do_action( $tag, ...$args ) {
	if ( 'darja_rihla_shield_event' === $tag && isset( $args[0] ) ) {
		$GLOBALS['events'][] = $args[0];
	}
	if ( empty( $GLOBALS['hooks'][ $tag ] ) ) {
		return;
	}
	ksort( $GLOBALS['hooks'][ $tag ] );
	foreach ( $GLOBALS['hooks'][ $tag ] as $list ) {
		foreach ( $list as $hook ) {
			call_user_func_array( $hook[0], array_slice( $args, 0, $hook[1] ) );
		}
	}
}
function apply_filters( $tag, $value, ...$args ) {
	if ( empty( $GLOBALS['hooks'][ $tag ] ) ) {
		return $value;
	}
	ksort( $GLOBALS['hooks'][ $tag ] );
	foreach ( $GLOBALS['hooks'][ $tag ] as $list ) {
		foreach ( $list as $hook ) {
			$value = call_user_func_array( $hook[0], array_slice( array_merge( array( $value ), $args ), 0, $hook[1] ) );
		}
	}
	return $value;
}
function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $key ] : $default;
}
function update_option( $key, $value, $autoload = null ) {
	unset( $autoload );
	$GLOBALS['opts'][ $key ] = $value;
	return true;
}
function add_option( $key, $value = '', $deprecated = '', $autoload = null ) {
	unset( $deprecated, $autoload );
	if ( ! array_key_exists( $key, $GLOBALS['opts'] ) ) {
		$GLOBALS['opts'][ $key ] = $value;
	}
	return true;
}
function delete_option( $key ) {
	unset( $GLOBALS['opts'][ $key ] );
	return true;
}
function current_user_can( $cap ) {
	unset( $cap );
	return ! empty( $GLOBALS['t_can'] );
}
function is_user_logged_in() {
	return ! empty( $GLOBALS['t_logged'] );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function sanitize_text_field( $str ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $str ) ) );
}
function sanitize_textarea_field( $str ) {
	return trim( strip_tags( (string) $str ) );
}
function wp_unslash( $value ) {
	return $value;
}
function wp_strip_all_tags( $str ) {
	return strip_tags( (string) $str );
}
function wp_generate_password( $length = 12, $special = true, $extra = false ) {
	unset( $special, $extra );
	return substr( bin2hex( random_bytes( 8 ) ), 0, $length );
}
function __( $text, $domain = '' ) {
	unset( $domain );
	return $text;
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_html__( $text, $domain = '' ) {
	return esc_html( __( $text, $domain ) );
}
function esc_attr( $text ) {
	return esc_html( $text );
}
function esc_textarea( $text ) {
	return esc_html( $text );
}
function esc_attr__( $text, $domain = '' ) {
	return esc_attr( __( $text, $domain ) );
}
function esc_url( $url ) {
	return esc_html( $url );
}
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
}
function wp_kses( $text, $allowed ) {
	unset( $allowed );
	return $text;
}
function checked( $a, $b = true ) {
	if ( $a == $b ) {
		echo ' checked';
	}
}
function current_time( $type ) {
	unset( $type );
	return gmdate( 'Y-m-d H:i:s' );
}
function plugin_dir_path( $file ) {
	return dirname( $file ) . '/';
}
function plugin_dir_url( $file ) {
	unset( $file );
	return DARJA_RIHLA_SHIELD_URL;
}
function plugin_basename( $file ) {
	unset( $file );
	return 'darja-rihla-shield/darja-rihla-shield.php';
}
function is_multisite() {
	return false;
}
function home_url( $path = '' ) {
	return 'https://example.test' . $path;
}
function url_to_postid( $url ) {
	unset( $url );
	return 0;
}

class FakeWpdb {
	public $prefix    = 'wp_';
	public $insert_id = 0;
	public $rows      = array();

	public function insert( $table, $data, $format = null ) {
		unset( $table, $format );
		$this->insert_id = count( $this->rows ) + 1;
		$data['id']      = $this->insert_id;
		$this->rows[]    = $data;
		return 1;
	}

	public function prepare( $query, ...$args ) {
		unset( $args );
		return $query;
	}

	public function get_row( $sql ) {
		unset( $sql );
		return null;
	}
}

$GLOBALS['wpdb'] = new FakeWpdb();
$_SERVER['REMOTE_ADDR'] = '203.0.113.44';

require_once $ROOT . '/includes/class-ip.php';
require_once $ROOT . '/includes/class-events.php';
require_once $ROOT . '/includes/class-logger.php';
require_once $ROOT . '/includes/class-settings.php';
require_once $ROOT . '/includes/class-registry.php';
require_once $ROOT . '/includes/class-rest-guard.php';
require_once $ROOT . '/includes/class-admin.php';
require_once $ROOT . '/includes/class-plugin.php';
require_once $ROOT . '/modules/security-headers/class-module.php';
require_once $ROOT . '/modules/bot-defense/class-abuseipdb.php';
require_once $ROOT . '/modules/bot-defense/class-module.php';

$RESULTS = array();
function t( $name, $ok, $detail = '' ) {
	$GLOBALS['RESULTS'][] = array( $name, (bool) $ok );
	echo ( $ok ? 'PASS' : 'FAIL' ) . ' | ' . $name . ( $detail ? ' | ' . $detail : '' ) . "\n";
}

Darja_Rihla_Shield_Settings::ensure_option();

// IP handling and masking.
t( 'REMOTE_ADDR is used and X-Forwarded-For is ignored', '203.0.113.44' === Darja_Rihla_Shield_IP::get() );
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.9';
t( 'Spoofed X-Forwarded-For does not change the client IP', '203.0.113.44' === Darja_Rihla_Shield_IP::get() );
unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
t( 'IPv4 masking zeros the last octet', '203.0.113.0' === Darja_Rihla_Shield_IP::mask( '203.0.113.44' ) );
t( 'IPv6 masking keeps the /64 prefix', '2001:db8:85a3:8d3::' === Darja_Rihla_Shield_IP::mask( '2001:db8:85a3:8d3:1319:8a2e:370:7348' ) );
t( 'Masked IPv4 is detected', Darja_Rihla_Shield_IP::is_masked( '203.0.113.0' ) && ! Darja_Rihla_Shield_IP::is_masked( '203.0.113.44' ) );

// Settings guards and new defaults.
$settings = new Darja_Rihla_Shield_Settings();
$defaults = Darja_Rihla_Shield_Settings::defaults();
t( 'REST restriction is off by default', empty( $defaults['rest']['restrict_index'] ) );
t( 'Default retention is 30 days', 30 === (int) $defaults['privacy']['retention_days'] );
t( 'IP masking is off by default', empty( $defaults['privacy']['mask_ips'] ) );
t( 'CSP Report-Only is off by default', empty( $defaults['security_headers']['csp_report_only'] ) );
t( 'Default REST allowlist includes WooCommerce, Fluent Forms and Complianz', false !== strpos( $defaults['rest']['allowed_namespaces'], 'wc' ) && false !== strpos( $defaults['rest']['allowed_namespaces'], 'fluentform' ) && false !== strpos( $defaults['rest']['allowed_namespaces'], 'complianz' ) );

$GLOBALS['t_can'] = false;
$denied           = $settings->sanitize(
	array(
		'privacy' => array(
			'retention_days' => 7,
			'mask_ips'       => 1,
		),
	)
);
t( 'Settings sanitize requires manage_options', 30 === (int) $denied['privacy']['retention_days'] && empty( $denied['privacy']['mask_ips'] ) );
$GLOBALS['t_can'] = true;

$saved = $settings->sanitize(
	array(
		'modules'          => array(
			'hide_users'       => 1,
			'login_lockout'    => 1,
			'security_headers' => 1,
			'harden_admin'     => 1,
			'bot_defense'      => 1,
		),
		'privacy'          => array(
			'retention_days' => 14,
			'mask_ips'       => 1,
		),
		'rest'             => array(
			'restrict_index'     => 1,
			'allowed_namespaces' => "wc\nfluentform\ncomplianz\nbad namespace!",
		),
		'security_headers' => array(
			'hsts'            => 0,
			'csp_report_only' => 1,
			'csp_presets'     => array( 'google_fonts', 'stripe', 'not-a-preset' ),
		),
		'bot_defense'      => array(
			'form_spam' => 1,
			'decoys'    => 1,
		),
		'login_lockout'    => array(
			'max_attempts'    => 5,
			'window_minutes'  => 15,
			'lockout_minutes' => 30,
		),
	)
);
update_option( Darja_Rihla_Shield_Settings::OPTION, $saved, false );
t( 'Retention accepts 14 days', 14 === (int) $saved['privacy']['retention_days'] );
t( 'Invalid retention falls back to 30', 30 === (int) $settings->sanitize( array( 'privacy' => array( 'retention_days' => 9 ) ) )['privacy']['retention_days'] );
t( 'CSP presets keep only known keys', array( 'google_fonts', 'stripe' ) === $saved['security_headers']['csp_presets'] );
t( 'REST allowlist drops invalid namespace tokens', false === strpos( $saved['rest']['allowed_namespaces'], 'bad' ) );

// Logger masking, retention and suite events.
$GLOBALS['events'] = array();
$log_id            = Darja_Rihla_Shield_Logger::add( 'form_honeypot', 'hp', '/contact/' );
t( 'Logger stores a honeypot row', $log_id > 0 );
t( 'Masked log row stores the masked IP', isset( $GLOBALS['wpdb']->rows[0]['ip'] ) && '203.0.113.0' === $GLOBALS['wpdb']->rows[0]['ip'] );
t( 'Honeypot hit fires darja_rihla_shield_event', 1 === count( $GLOBALS['events'] ) );
$event = $GLOBALS['events'][0];
t(
	'Suite event payload has the required keys',
	is_array( $event )
	&& 'shield' === $event['source']
	&& 'form_honeypot' === $event['event_type']
	&& 'high' === $event['severity']
	&& '203.0.113.44' === $event['ip']
	&& '/contact/' === $event['path']
	&& isset( $event['detail'], $event['occurred_at'] )
	&& (bool) preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $event['occurred_at'] )
);
$GLOBALS['events'] = array();
Darja_Rihla_Shield_Logger::add( 'form_speed', '', '/contact/' );
t( 'Non-forwarded events do not fire the suite hook', 0 === count( $GLOBALS['events'] ) );
$GLOBALS['events'] = array();
Darja_Rihla_Shield_Logger::add( 'trap_path', '/wp-login-old.php', '/wp-login-old.php' );
Darja_Rihla_Shield_Logger::add( 'decoy_username', 'admin2', '/wp-login.php' );
Darja_Rihla_Shield_Logger::add( 'ip_block', 'blocked', '/' );
Darja_Rihla_Shield_Logger::add( 'login_lockout', 'lock', '/wp-login.php' );
$types = array_map(
	function ( $item ) {
		return $item['event_type'];
	},
	$GLOBALS['events']
);
t( 'Decoy, block and lockout events are forwarded', array( 'trap_path', 'decoy_username', 'ip_block', 'login_lockout' ) === $types );
t( 'Configured retention is read from settings', 14 === Darja_Rihla_Shield_Logger::retention_days() );

$saved_off                      = $saved;
$saved_off['privacy']['mask_ips'] = 0;
update_option( Darja_Rihla_Shield_Settings::OPTION, $saved_off, false );
$GLOBALS['wpdb']->rows = array();
Darja_Rihla_Shield_Logger::add( 'form_honeypot', '', '/x/' );
t( 'Unmasked log row keeps the full IP', '203.0.113.44' === $GLOBALS['wpdb']->rows[0]['ip'] );

// AbuseIPDB constant override. Option key must not win, and must not be required.
update_option(
	Darja_Rihla_Shield_Settings::OPTION,
	array_merge(
		$saved_off,
		array(
			'bot_defense' => array_merge( $saved_off['bot_defense'], array( 'abuseipdb_key' => 'option-key-value' ) ),
		)
	),
	false
);
t( 'Option key is used when the constant is absent', 'option-key-value' === Darja_Rihla_Shield_AbuseIPDB::api_key() );

$const_script = sys_get_temp_dir() . '/drs-const-' . bin2hex( random_bytes( 3 ) ) . '.php';
file_put_contents(
	$const_script,
	'<?php
define( "ABSPATH", ' . var_export( ABSPATH, true ) . ' );
define( "DARJA_RIHLA_SHIELD_ABUSEIPDB_KEY", "constant-secret-key" );
$GLOBALS["opts"] = array(
	"darja_rihla_shield_settings" => array(
		"bot_defense" => array( "abuseipdb_key" => "option-key-value" ),
	),
);
function get_option( $k, $d = false ) { return $GLOBALS["opts"][ $k ] ?? $d; }
require ' . var_export( $ROOT . '/modules/bot-defense/class-abuseipdb.php', true ) . ';
echo Darja_Rihla_Shield_AbuseIPDB::api_key();
'
);
$const_out = trim( (string) shell_exec( 'php ' . escapeshellarg( $const_script ) ) );
unlink( $const_script );
t( 'wp-config constant overrides the option key', 'constant-secret-key' === $const_out, $const_out );

$lock_html = '';
$bot       = new Darja_Rihla_Shield_Module_Bot_Defense();
ob_start();
$bot->render_settings( $settings );
$lock_html = (string) ob_get_clean();
t( 'Admin key field is present when the constant is absent', false !== strpos( $lock_html, 'name="darja_rihla_shield_settings[bot_defense][abuseipdb_key]"' ) );

$lock_script = sys_get_temp_dir() . '/drs-lock-' . bin2hex( random_bytes( 3 ) ) . '.php';
file_put_contents(
	$lock_script,
	'<?php
define( "ABSPATH", ' . var_export( ABSPATH, true ) . ' );
define( "DARJA_RIHLA_SHIELD_ABUSEIPDB_KEY", "constant-secret-key" );
define( "DARJA_RIHLA_SHIELD_VERSION", "2.1.0" );
$GLOBALS["opts"] = array();
$GLOBALS["t_can"] = true;
function get_option( $k, $d = false ) { return $GLOBALS["opts"][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS["opts"][ $k ] = $v; return true; }
function add_option( $k, $v = "", $d = "", $a = null ) { $GLOBALS["opts"][ $k ] = $v; return true; }
function __( $t, $d = "" ) { return $t; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, "UTF-8" ); }
function esc_html__( $t, $d = "" ) { return esc_html( $t ); }
function esc_attr( $t ) { return esc_html( $t ); }
function esc_attr__( $t, $d = "" ) { return esc_html( $t ); }
function esc_textarea( $t ) { return esc_html( $t ); }
function esc_url( $t ) { return esc_html( $t ); }
function admin_url( $p = "" ) { return "https://example.test/wp-admin/" . $p; }
function wp_kses( $t, $a ) { return $t; }
function checked( $a, $b = true ) { if ( $a == $b ) echo " checked"; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function sanitize_key( $k ) { return preg_replace( "/[^a-z0-9_\-]/", "", strtolower( (string) $k ) ); }
function wp_generate_password( $l = 12 ) { return "abcdefghij"; }
function home_url( $p = "" ) { return "https://example.test" . $p; }
function url_to_postid( $u ) { return 0; }
function is_multisite() { return false; }
function apply_filters( $t, $v ) { return $v; }
require ' . var_export( $ROOT . '/includes/class-settings.php', true ) . ';
require ' . var_export( $ROOT . '/includes/class-plugin.php', true ) . ';
require ' . var_export( $ROOT . '/includes/class-logger.php', true ) . ';
require ' . var_export( $ROOT . '/modules/bot-defense/class-abuseipdb.php', true ) . ';
require ' . var_export( $ROOT . '/modules/bot-defense/class-module.php', true ) . ';
Darja_Rihla_Shield_Settings::ensure_option();
$bot = new Darja_Rihla_Shield_Module_Bot_Defense();
$settings = new Darja_Rihla_Shield_Settings();
ob_start();
$bot->render_settings( $settings );
$html = ob_get_clean();
echo ( false === strpos( $html, "constant-secret-key" ) && false !== strpos( $html, "disabled" ) && false !== strpos( $html, "wp-config.php" ) ) ? "LOCKED" : "OPEN";
'
);
$lock_out = trim( (string) shell_exec( 'php ' . escapeshellarg( $lock_script ) ) );
unlink( $lock_script );
t( 'Constant lock disables the field and never echoes the secret', 'LOCKED' === $lock_out, $lock_out );

// Headers, CSP helper and .htaccess generator.
$snippet = Darja_Rihla_Shield_Module_Security_Headers::htaccess_snippet(
	Darja_Rihla_Shield_Module_Security_Headers::headers_for_snippet( false, false, array() )
);
t( '.htaccess snippet wraps mod_headers', false !== strpos( $snippet, '<IfModule mod_headers.c>' ) && false !== strpos( $snippet, '</IfModule>' ) );
t(
	'.htaccess snippet unsets then sets each header',
	false !== strpos( $snippet, 'Header unset X-Content-Type-Options' )
	&& false !== strpos( $snippet, 'Header always unset X-Content-Type-Options' )
	&& false !== strpos( $snippet, 'Header always set X-Content-Type-Options "nosniff"' )
	&& false !== strpos( $snippet, 'Header always set X-Frame-Options "SAMEORIGIN"' )
);
t( '.htaccess snippet omits HSTS when HSTS is off', false === strpos( $snippet, 'Strict-Transport-Security' ) );
$snippet_hsts = Darja_Rihla_Shield_Module_Security_Headers::htaccess_snippet(
	Darja_Rihla_Shield_Module_Security_Headers::headers_for_snippet( true, true, array( 'google_fonts', 'analytics' ) )
);
t( '.htaccess snippet includes HSTS and CSP Report-Only when requested', false !== strpos( $snippet_hsts, 'Strict-Transport-Security' ) && false !== strpos( $snippet_hsts, 'Content-Security-Policy-Report-Only' ) );
$csp = Darja_Rihla_Shield_Module_Security_Headers::build_csp_report_only( array( 'google_fonts', 'stripe', 'paypal', 'analytics' ) );
t( 'CSP helper includes Google Fonts, Stripe, PayPal and analytics hosts', false !== strpos( $csp, 'fonts.googleapis.com' ) && false !== strpos( $csp, 'js.stripe.com' ) && false !== strpos( $csp, 'www.paypal.com' ) && false !== strpos( $csp, 'www.googletagmanager.com' ) );
t( 'CSP helper stays Report-Only material and keeps object-src none', false !== strpos( $csp, "object-src 'none'" ) );

$headers_mod = new Darja_Rihla_Shield_Module_Security_Headers();
$notices     = $headers_mod->get_notices();
t( 'Security headers view explains PHP versus webserver delivery', isset( $notices[0]['text'] ) && false !== strpos( $notices[0]['text'], 'WP Fastest Cache' ) );

// REST allowlist helpers.
t( 'REST index route is recognised', Darja_Rihla_Shield_Rest_Guard::is_index_route( '/' ) && Darja_Rihla_Shield_Rest_Guard::is_index_route( '' ) );
t( 'Allowlisted WooCommerce route stays open', Darja_Rihla_Shield_Rest_Guard::route_is_allowed( '/wc/v3/products', array( 'wc', 'fluentform', 'complianz' ) ) );
t( 'Unlisted namespace is not allowed', ! Darja_Rihla_Shield_Rest_Guard::route_is_allowed( '/wp/v2/posts', array( 'wc', 'fluentform', 'complianz' ) ) );
t( 'REST restriction setting can be turned on', Darja_Rihla_Shield_Rest_Guard::enabled() );

// Suite menu detection. Standalone stays standalone unless Watch or the filter says otherwise.
t( 'Suite is inactive without Watch or the filter', ! Darja_Rihla_Shield_Admin::suite_active() );
add_filter(
	'darja_rihla_security_suite_active',
	function () {
		return true;
	}
);
t( 'Suite filter can activate the shared menu', Darja_Rihla_Shield_Admin::suite_active() );

// Direct access guards and source hygiene.
$guard_script = sys_get_temp_dir() . '/drs-guard-' . bin2hex( random_bytes( 3 ) ) . '.php';
file_put_contents(
	$guard_script,
	'<?php
require ' . var_export( $ROOT . '/includes/class-ip.php', true ) . ';
echo "LOADED";
'
);
$guard_out = (string) shell_exec( 'php ' . escapeshellarg( $guard_script ) );
unlink( $guard_script );
t( 'Class files refuse to load without ABSPATH', false === strpos( $guard_out, 'LOADED' ) );

$src   = '';
$files = array();
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $ROOT, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	$path = $file->getPathname();
	if ( false !== strpos( $path, '/.git/' ) || false !== strpos( $path, '/tests/' ) ) {
		continue;
	}
	$files[] = $path;
	$src    .= file_get_contents( $path );
}
t( 'No em dashes or en dashes in plugin files', ! preg_match( '/\x{2014}|\x{2013}/u', $src ) );
t( 'No emoji in plugin files', ! preg_match( '/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{FE0F}]/u', $src ) );
t( 'Author attribution stays Darja Rihla', false !== strpos( file_get_contents( $ROOT . '/darja-rihla-shield.php' ), 'Author:            Darja Rihla' ) );
t( 'Plugin version is 2.1.0', false !== strpos( file_get_contents( $ROOT . '/darja-rihla-shield.php' ), "Version:           2.1.0" ) );
t( 'uninstall.php still removes the settings option', false !== strpos( file_get_contents( $ROOT . '/uninstall.php' ), "delete_option( 'darja_rihla_shield_settings' )" ) );
$ip_src = file_get_contents( $ROOT . '/includes/class-ip.php' );
t( 'IP getter never trusts forwarded headers', false !== strpos( $ip_src, "\$_SERVER['REMOTE_ADDR']" ) && ! preg_match( '/\$_SERVER\[\s*[\'"]HTTP_X_FORWARDED_FOR/', $ip_src ) );

$fail = count(
	array_filter(
		$RESULTS,
		function ( $row ) {
			return ! $row[1];
		}
	)
);
echo "\nTOTAL: " . count( $RESULTS ) . ' tests, ' . ( count( $RESULTS ) - $fail ) . ' passed, ' . $fail . " failed\n";
exit( $fail ? 1 : 0 );
