<?php
/**
 * Bluehost WordPress Plugin
 *
 * @package           WPPluginBluehost
 * @author            Newfold Digital
 * @copyright         Copyright 2024 by Newfold Digital - All rights reserved.
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       The Bluehost Plugin
 * Plugin URI:        https://bluehost.com
 * Update URI:        https://github.com/bluehost/bluehost-wordpress-plugin
 * Description:       WordPress plugin that integrates a WordPress site with the Bluehost control panel, including performance, security, and update features.
 * Version:           5.1.2
 * Requires PHP:      7.4
 * Requires at least: 5.9
 * Tested up to:      7.1.5
 * Author:            Bluehost
 * Author URI:        https://bluehost.com
 * Text Domain:       wp-plugin-bluehost
 * Domain Path:       /languages
 * License:           GPL 2.0 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

namespace Bluehost;

// Do not allow multiple copies of the Bluehost Plugin to be active
if ( defined( 'BLUEHOST_PLUGIN_VERSION' ) ) {
	return;
}

// Define constants
define( 'BLUEHOST_PLUGIN_VERSION', '5.1.2' );
define( 'BLUEHOST_PLUGIN_FILE', __FILE__ );
define( 'BLUEHOST_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'BLUEHOST_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'BLUEHOST_BUILD_DIR', BLUEHOST_PLUGIN_DIR . 'build/' . BLUEHOST_PLUGIN_VERSION );
define( 'BLUEHOST_BUILD_URL', BLUEHOST_PLUGIN_URL . 'build/' . BLUEHOST_PLUGIN_VERSION );
if ( ! defined( 'NFD_HIIVE_URL' ) ) {
	define( 'NFD_HIIVE_URL', 'https://hiive.cloud/api' );
}

// Real minimum WordPress version. The "Requires at least" header is set lower
// so WordPress core allows install and self-update on legacy sites (e.g. the
// frozen WordPress 5.9 Managed-WordPress migration fleet); the true minimum is
// enforced at runtime by the gate below. See PRESS0-5328.
define( 'BLUEHOST_PLUGIN_MIN_WP_VERSION', '6.9' );

// WordPress version gate. The full plugin's dependency tree (bundled Jetpack
// packages, Newfold modules) calls WordPress APIs that do not exist before
// BLUEHOST_PLUGIN_MIN_WP_VERSION, so on an older site the plugin cannot boot.
// Rather than fatal or self-deactivate, stay resident but dormant: load only the
// self-updater and a stub admin page, so updates keep flowing and the full
// plugin boots automatically once WordPress is updated. See PRESS0-5328.
//
// This runs before the BURST_SAFETY_MODE branch on purpose: burst mode loads a
// Newfold performance-module file, which is exactly the kind of module code
// that cannot run on an older WordPress, so a sub-minimum site must go dormant
// even when burst mode is active. (Dormant mode keeps the updater running,
// which burst mode would otherwise kill, so the site can still self-recover.)
require_once BLUEHOST_PLUGIN_DIR . 'inc/wp-version-compat.php';
global $wp_version;
// Fully qualified on purpose: these are Bluehost\ functions, and an unqualified
// function call would fall back to the global namespace if the definition were
// ever missing or loaded late (WordPress core even defines a global
// is_wp_version_compatible()). Qualifying removes any resolution ambiguity.
if ( ! \Bluehost\meets_minimum_wp_version( $wp_version, BLUEHOST_PLUGIN_MIN_WP_VERSION ) ) {
	\Bluehost\load_wp_version_compat_mode();
	return;
}

if ( defined( 'BURST_SAFETY_MODE' ) && BURST_SAFETY_MODE ) {
	require __DIR__ . '/inc/simple-ui/init.php';
	return;
}

global $pagenow;
if ( 'plugins.php' === $pagenow ) {

	require BLUEHOST_PLUGIN_DIR . '/inc/plugin-php-compat-check.php';

	// The WordPress-version minimum is enforced earlier by the runtime gate
	// above (a sub-minimum site never reaches this point), so this pre-flight
	// check only guards the PHP version on the Plugins screen.
	$plugin_check = new Plugin_PHP_Compat_Check( __FILE__ );

	$plugin_check->min_php_version = '7.4';

	$plugin_check->check_plugin_requirements();
}

// Check NFD plugin incompatibilities
require_once BLUEHOST_PLUGIN_DIR . '/inc/plugin-nfd-compat-check.php';
$nfd_plugins_check = new NFD_Plugin_Compat_Check( BLUEHOST_PLUGIN_FILE );
// Defer to Incompatible plugin, self-deactivate
$nfd_plugins_check->incompatible_plugins = array();
// Deactivate legacy plugin
$nfd_plugins_check->legacy_plugins = array(
	'The MOJO Marketplace'     => 'mojo-marketplace-wp-plugin/mojo-marketplace.php',
	'The MOJO Plugin'          => 'wp-plugin-mojo/wp-plugin-mojo.php',
	'The HostGator Plugin'     => 'wp-plugin-hostgator/wp-plugin-hostgator.php',
	'The Web.com Plugin'       => 'wp-plugin-web/wp-plugin-web.php',
	'The Crazy Domains Plugin' => 'wp-plugin-web/wp-plugin-crazy-domains.php',
);
// Check plugin requirements
$pass_nfd_check = $nfd_plugins_check->check_plugin_requirements();

// Check PHP version before initializing to prevent errors if plugin is incompatible.
if ( $pass_nfd_check && version_compare( PHP_VERSION, '7.4', '>=' ) ) {
	require __DIR__ . '/bootstrap.php';
}
