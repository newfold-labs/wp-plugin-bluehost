<?php
/**
 * Sub-minimum WordPress compatibility mode.
 *
 * The Bluehost plugin declares a low "Requires at least" header so WordPress
 * core will install and update it on legacy sites (notably the frozen
 * WordPress 5.9 Managed-WordPress fleet being migrated off CentOS 7). The
 * plugin's real minimum WordPress version is BLUEHOST_PLUGIN_MIN_WP_VERSION,
 * enforced at runtime: on a site below that version the full plugin cannot boot
 * because its dependency tree (bundled Jetpack packages, Newfold modules) calls
 * WordPress APIs that do not exist on older cores.
 *
 * Instead of fataling or self-deactivating, the plugin stays resident but
 * dormant. Only two things run:
 *   1. the self-updater, so the site keeps receiving plugin updates and boots
 *      the full plugin automatically once WordPress is updated to a supported
 *      version, with nothing required from the site owner; and
 *   2. a minimal admin page telling the user to update WordPress.
 *
 * See PRESS0-5328.
 *
 * @package WPPluginBluehost
 */

namespace Bluehost;

/**
 * Determine whether the current WordPress version can run the full plugin.
 *
 * Named distinctly from WordPress core's global is_wp_version_compatible()
 * (which takes a single argument) so an unqualified call can never silently
 * bind to core's function with different arity.
 *
 * @param string $wp_version  The running WordPress version (usually $GLOBALS['wp_version']).
 * @param string $min_version The plugin's real minimum WordPress version.
 *
 * @return bool True when $wp_version is at least $min_version.
 */
function meets_minimum_wp_version( $wp_version, $min_version ) {
	// Strip any pre-release suffix (e.g. "6.9-beta1", "6.9-RC1", "6.9-alpha"),
	// matching WordPress core: a pre-release of the minimum version counts as
	// that version, not as something older. Without this, version_compare ranks
	// "6.9-beta1" below "6.9" and a tester on the minimum build goes dormant.
	list( $wp_version ) = explode( '-', (string) $wp_version );

	return version_compare( $wp_version, $min_version, '>=' );
}

/**
 * Load the dormant compatibility mode: self-updater + stub admin page only.
 *
 * Deliberately does NOT load the Composer autoloader or bootstrap.php: the
 * Composer files-autoload eagerly boots the Newfold modules, which are exactly
 * the code that cannot run on a sub-minimum WordPress. The updater loads only
 * the few files it needs itself (see register_plugin_updater()).
 *
 * @return void
 */
function load_wp_version_compat_mode() {
	// Signal that the plugin is active but dormant, so host/migration tooling can
	// tell this apart from a fully booted plugin (is_plugin_active() is true for
	// both). Guarded so repeated calls in tests don't redefine it.
	if ( ! defined( 'BLUEHOST_PLUGIN_COMPAT_MODE' ) ) {
		define( 'BLUEHOST_PLUGIN_COMPAT_MODE', true );
	}

	// Register the self-updater so plugin updates keep flowing on sub-minimum
	// WordPress and the full plugin returns automatically after a core update.
	require_once BLUEHOST_PLUGIN_DIR . 'inc/updater.php';
	register_plugin_updater();

	// Minimal admin page explaining why the plugin is dormant.
	add_action( 'admin_menu', __NAMESPACE__ . '\\register_wp_version_compat_admin_page' );
}

/**
 * Register the dormant-mode admin menu page.
 *
 * @return void
 */
function register_wp_version_compat_admin_page() {
	add_menu_page(
		'Bluehost',
		'Bluehost',
		'manage_options',
		'bluehost',
		__NAMESPACE__ . '\\render_wp_version_compat_admin_page',
		'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIGZpbGw9Im5vbmUiIHZpZXdCb3g9IjAgMCA0MCA0MCI+CiAgICA8cGF0aCBmaWxsPSIjYTdhYWFkIiBkPSJNNCA0aDguOTMzdjguOTIzSDRWNFptMTEuNTMgMGg4Ljk0djguOTIzaC04Ljk0VjRabTExLjUzMSAwSDM2djguOTIzaC04LjkzOVY0Wk00IDE1LjUzOGg4LjkzM3Y4LjkyNEg0di04LjkyNFptMTEuNTMgMGg4Ljk0djguOTI0aC04Ljk0di04LjkyNFptMTEuNTMxIDBIMzZ2OC45MjRoLTguOTM5di04LjkyNFpNNCAyNy4wNzdoOC45MzNWMzZINHYtOC45MjNabTExLjUzIDBoOC45NFYzNmgtOC45NHYtOC45MjNabTExLjUzMSAwSDM2VjM2aC04LjkzOXYtOC45MjNaIi8+Cjwvc3ZnPg==',
		1
	);
}

/**
 * Render the dormant-mode admin page.
 *
 * @return void
 */
function render_wp_version_compat_admin_page() {
	global $wp_version;

	$min = defined( 'BLUEHOST_PLUGIN_MIN_WP_VERSION' ) ? BLUEHOST_PLUGIN_MIN_WP_VERSION : '';

	echo '<div class="wrap">';
	printf( '<h1>%s</h1>', esc_html__( 'The Bluehost Plugin', 'wp-plugin-bluehost' ) );
	echo '<div class="notice notice-warning inline"><p>';
	printf(
		/* translators: 1: minimum required WordPress version, 2: current WordPress version */
		esc_html__( 'The Bluehost Plugin needs WordPress %1$s or newer to run. This site is on WordPress %2$s, so the plugin is installed but paused.', 'wp-plugin-bluehost' ),
		esc_html( $min ),
		esc_html( $wp_version )
	);
	echo '</p><p>';
	printf(
		'<a class="button button-primary" href="%s">%s</a>',
		esc_url( admin_url( 'update-core.php' ) ),
		esc_html__( 'Update WordPress', 'wp-plugin-bluehost' )
	);
	echo ' ';
	echo esc_html__( 'Updating unlocks the full plugin automatically, with nothing else for you to do.', 'wp-plugin-bluehost' );
	echo '</p></div></div>';
}
