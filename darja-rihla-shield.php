<?php
/**
 * Plugin Name:       Darja Rihla Shield
 * Plugin URI:        https://github.com/darjarihla-prog/darja-rihla-shield
 * Description:       Defensive security modules for WordPress: hide user names, optional login limiting, security headers, admin hardening and bot defense for Fluent Forms and WPForms (honeypot, minimum fill time, token, domain blocklist, decoys and a log with configurable retention).
 * Version:           2.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Darja Rihla
 * Author URI:        https://darjarihla.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       darja-rihla-shield
 * Domain Path:       /languages
 *
 * @package Darja_Rihla_Shield
 */

/*
 * Darja Rihla Shield is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * (at your option) any later version.
 *
 * Darja Rihla Shield is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DARJA_RIHLA_SHIELD_VERSION', '2.1.0' );
define( 'DARJA_RIHLA_SHIELD_FILE', __FILE__ );
define( 'DARJA_RIHLA_SHIELD_DIR', plugin_dir_path( __FILE__ ) );
define( 'DARJA_RIHLA_SHIELD_URL', plugin_dir_url( __FILE__ ) );

$darja_rihla_shield_includes = array(
	'includes/class-ip.php',
	'includes/class-events.php',
	'includes/class-logger.php',
	'includes/class-settings.php',
	'includes/class-registry.php',
	'includes/class-rest-guard.php',
	'includes/class-admin.php',
	'includes/class-plugin.php',
);

foreach ( $darja_rihla_shield_includes as $darja_rihla_shield_file ) {
	$darja_rihla_shield_path = DARJA_RIHLA_SHIELD_DIR . $darja_rihla_shield_file;
	if ( is_readable( $darja_rihla_shield_path ) ) {
		require_once $darja_rihla_shield_path;
	}
}

if ( class_exists( 'Darja_Rihla_Shield_Plugin' ) ) {
	register_activation_hook( __FILE__, array( 'Darja_Rihla_Shield_Plugin', 'activate' ) );
	register_deactivation_hook( __FILE__, array( 'Darja_Rihla_Shield_Plugin', 'deactivate' ) );
	add_action( 'init', array( 'Darja_Rihla_Shield_Plugin', 'load_textdomain' ), -1000 );
	add_action( 'plugins_loaded', array( 'Darja_Rihla_Shield_Plugin', 'instance' ) );
}
