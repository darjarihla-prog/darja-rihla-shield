<?php
/**
 * Boots the plugin, the module registry and the admin screens.
 *
 * @package Darja_Rihla_Shield
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_Plugin {

	/**
	 * @var Darja_Rihla_Shield_Plugin|null
	 */
	private static $instance = null;

	/**
	 * @var Darja_Rihla_Shield_Registry
	 */
	private $registry;

	/**
	 * @var Darja_Rihla_Shield_Settings
	 */
	private $settings;

	/**
	 * @var Darja_Rihla_Shield_Admin
	 */
	private $admin;

	/**
	 * Bundled modules. Add new modules here.
	 *
	 * @return array
	 */
	public static function bundled_modules() {
		return array(
			'hide_users'       => array(
				'file'            => 'modules/hide-users/class-module.php',
				'class'           => 'Darja_Rihla_Shield_Module_Hide_Users',
				'default_enabled' => true,
			),
			'login_lockout'    => array(
				'file'            => 'modules/login-lockout/class-module.php',
				'class'           => 'Darja_Rihla_Shield_Module_Login_Lockout',
				'default_enabled' => 'auto',
			),
			'security_headers' => array(
				'file'            => 'modules/security-headers/class-module.php',
				'class'           => 'Darja_Rihla_Shield_Module_Security_Headers',
				'default_enabled' => true,
			),
			'harden_admin'     => array(
				'file'            => 'modules/harden-admin/class-module.php',
				'class'           => 'Darja_Rihla_Shield_Module_Harden_Admin',
				'default_enabled' => true,
			),
			'bot_defense'      => array(
				'file'            => 'modules/bot-defense/class-module.php',
				'class'           => 'Darja_Rihla_Shield_Module_Bot_Defense',
				'default_enabled' => true,
			),
		);
	}

	/**
	 * Default on/off state per module. Login protection starts off when another
	 * security plugin with login limiting is already active.
	 *
	 * @param string $id
	 * @param array  $info
	 * @return bool
	 */
	public static function default_enabled( $id, $info ) {
		if ( 'login_lockout' === $id || ( isset( $info['default_enabled'] ) && 'auto' === $info['default_enabled'] ) ) {
			return ! self::has_overlapping_login_security();
		}

		return ! empty( $info['default_enabled'] );
	}

	/**
	 * Whether another plugin that already limits logins is active.
	 *
	 * @return bool
	 */
	public static function has_overlapping_login_security() {
		$found = self::overlapping_security_plugins();

		return ! empty( $found );
	}

	/**
	 * Names of active security plugins that already limit or lock out logins.
	 * Detection is cheap: known classes, constants and plugin basenames.
	 * Kadence Security, iThemes Security and Solid Security share one code base (ITSEC_Core).
	 *
	 * @return string[]
	 */
	public static function overlapping_security_plugins() {
		$known = array(
			'Solid Security / iThemes Security / Kadence Security' => array(
				'classes'   => array( 'ITSEC_Core', 'ITSEC_Modules' ),
				'constants' => array( 'ITSEC_VERSION', 'SOLID_SECURITY_PLUGIN_FILE' ),
				'plugins'   => array( 'better-wp-security/better-wp-security.php', 'ithemes-security-pro/ithemes-security-pro.php' ),
			),
			'Wordfence'                     => array(
				'classes'   => array( 'wordfence' ),
				'constants' => array( 'WORDFENCE_VERSION' ),
				'plugins'   => array( 'wordfence/wordfence.php' ),
			),
			'Limit Login Attempts Reloaded' => array(
				'classes'   => array( 'LLAR\Core\LimitLoginAttempts', 'Limit_Login_Attempts' ),
				'constants' => array( 'LLA_PLUGIN_DIR', 'LLA_PLUGIN_URL' ),
				'plugins'   => array( 'limit-login-attempts-reloaded/limit-login-attempts-reloaded.php' ),
			),
			'All-In-One Security (AIOS)'    => array(
				'classes'   => array( 'AIO_WP_Security' ),
				'constants' => array( 'AIO_WP_SECURITY_VERSION' ),
				'plugins'   => array( 'all-in-one-wp-security-and-firewall/wp-security.php' ),
			),
			'Loginizer'                     => array(
				'classes'   => array(),
				'constants' => array( 'LOGINIZER_VERSION' ),
				'plugins'   => array( 'loginizer/loginizer.php' ),
			),
			'Shield Security (WP Simple Firewall)' => array(
				'classes'   => array(),
				'constants' => array(),
				'plugins'   => array( 'wp-simple-firewall/icwp-wpsf.php' ),
			),
			'Defender'                      => array(
				'classes'   => array(),
				'constants' => array( 'DEFENDER_VERSION' ),
				'plugins'   => array( 'defender-security/wp-defender.php', 'wp-defender/wp-defender.php' ),
			),
		);

		$found = array();
		foreach ( $known as $name => $signals ) {
			foreach ( $signals['classes'] as $class ) {
				if ( class_exists( $class, false ) ) {
					$found[] = $name;
					continue 2;
				}
			}
			foreach ( $signals['constants'] as $constant ) {
				if ( defined( $constant ) ) {
					$found[] = $name;
					continue 2;
				}
			}
			foreach ( $signals['plugins'] as $plugin ) {
				if ( self::is_plugin_active( $plugin ) ) {
					$found[] = $name;
					continue 2;
				}
			}
		}

		/**
		 * Filters the list of detected security plugins that already limit logins.
		 *
		 * @param string[] $found Human readable plugin names.
		 */
		$found = apply_filters( 'darja_rihla_shield_overlapping_plugins', $found );

		return is_array( $found ) ? array_values( array_unique( array_map( 'strval', $found ) ) ) : array();
	}

	/**
	 * @param string $plugin Relative path, such as folder/file.php.
	 * @return bool
	 */
	public static function is_plugin_active( $plugin ) {
		$active = array();
		$blog   = get_option( 'active_plugins', array() );
		if ( is_array( $blog ) ) {
			$active = array_merge( $active, $blog );
		}

		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) {
			$network = get_site_option( 'active_sitewide_plugins', array() );
			if ( is_array( $network ) ) {
				$active = array_merge( $active, array_keys( $network ) );
			}
		}

		return in_array( $plugin, $active, true );
	}

	/**
	 * @return Darja_Rihla_Shield_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}

		return self::$instance;
	}

	/**
	 * Returns the booted plugin, or null when it has not started yet.
	 * Does not boot the plugin.
	 *
	 * @return Darja_Rihla_Shield_Plugin|null
	 */
	public static function current() {
		return self::$instance;
	}

	/**
	 * Loads the translations from the languages folder.
	 */
	public static function load_textdomain() {
		load_plugin_textdomain( 'darja-rihla-shield', false, dirname( plugin_basename( DARJA_RIHLA_SHIELD_FILE ) ) . '/languages' );
	}

	/**
	 * Stores default settings, creates the log table and schedules the purge.
	 */
	public static function activate() {
		if ( class_exists( 'Darja_Rihla_Shield_Settings' ) ) {
			Darja_Rihla_Shield_Settings::ensure_option();
		}

		if ( class_exists( 'Darja_Rihla_Shield_Logger' ) ) {
			Darja_Rihla_Shield_Logger::install();
			Darja_Rihla_Shield_Logger::schedule();
		}
	}

	/**
	 * Stops the cron job. Settings and logs are kept.
	 */
	public static function deactivate() {
		if ( class_exists( 'Darja_Rihla_Shield_Logger' ) ) {
			Darja_Rihla_Shield_Logger::unschedule();
		}
	}

	/**
	 * @return Darja_Rihla_Shield_Registry
	 */
	public function registry() {
		return $this->registry;
	}

	/**
	 * @return Darja_Rihla_Shield_Settings
	 */
	public function settings() {
		return $this->settings;
	}

	/**
	 * Loads the modules and boots only the enabled ones.
	 */
	private function boot() {
		if ( ! class_exists( 'Darja_Rihla_Shield_Settings' ) || ! class_exists( 'Darja_Rihla_Shield_Registry' ) ) {
			return;
		}

		$this->settings = new Darja_Rihla_Shield_Settings();
		$this->registry = new Darja_Rihla_Shield_Registry();

		// Sites that received the files without running the activation hook still get a trap path.
		if ( '' === (string) $this->settings->get_value( 'bot_defense', 'trap_path', '' ) ) {
			Darja_Rihla_Shield_Settings::ensure_option();
		}

		if ( class_exists( 'Darja_Rihla_Shield_Logger' ) ) {
			Darja_Rihla_Shield_Logger::hooks();
			Darja_Rihla_Shield_Logger::maybe_upgrade();
		}

		$this->load_modules();
		$this->boot_enabled_modules();

		if ( class_exists( 'Darja_Rihla_Shield_Rest_Guard' ) ) {
			Darja_Rihla_Shield_Rest_Guard::boot();
		}

		if ( is_admin() && class_exists( 'Darja_Rihla_Shield_Admin' ) ) {
			$this->admin = new Darja_Rihla_Shield_Admin( $this->registry, $this->settings );
			$this->admin->hooks();
		}
	}

	/**
	 * Loads the bundled modules. A missing file or a broken class is skipped.
	 */
	private function load_modules() {
		$bundled = self::bundled_modules();

		foreach ( $bundled as $id => $info ) {
			if ( ! is_array( $info ) || empty( $info['file'] ) || empty( $info['class'] ) ) {
				continue;
			}

			$path = DARJA_RIHLA_SHIELD_DIR . ltrim( $info['file'], '/' );
			if ( ! is_readable( $path ) ) {
				continue;
			}

			require_once $path;

			if ( ! class_exists( $info['class'] ) ) {
				continue;
			}

			try {
				$module = new $info['class']();
				$this->registry->register( $module );
			} catch ( Exception $e ) {
				$this->log( 'Module ' . $id . ' could not be loaded.' );
			} catch ( Error $e ) {
				$this->log( 'Module ' . $id . ' could not be loaded.' );
			}
		}
	}

	/**
	 * Calls boot() only for enabled, working modules.
	 */
	private function boot_enabled_modules() {
		$modules = $this->registry->all();

		foreach ( $modules as $id => $module ) {
			if ( ! $this->settings->is_enabled( $id ) ) {
				continue;
			}

			if ( ! is_object( $module ) || ! method_exists( $module, 'boot' ) ) {
				continue;
			}

			try {
				$module->boot();
			} catch ( Exception $e ) {
				$this->log( 'Module ' . $id . ' failed to start and was skipped.' );
			} catch ( Error $e ) {
				$this->log( 'Module ' . $id . ' failed to start and was skipped.' );
			}
		}
	}

	/**
	 * @param string $message
	 */
	private function log( $message ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && function_exists( 'error_log' ) ) {
			error_log( 'Darja Rihla Shield: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
