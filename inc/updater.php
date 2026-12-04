<?php
/**
 * Plugin self-updater registration.
 *
 * Extracted from bootstrap.php so the full plugin and the dormant
 * sub-minimum-WordPress compatibility mode (see inc/wp-version-compat.php)
 * register the updater from one place.
 *
 * @package WPPluginBluehost
 */

namespace Bluehost;

use WP_Forge\WPUpdateHandler\PluginUpdater;

/**
 * Register the Bluehost plugin self-updater against the Hiive release API.
 *
 * Only the Composer-loaded WP_Forge\WPUpdateHandler\PluginUpdater class is
 * needed (not the module container), so this is safe to call from the dormant
 * compatibility-mode path as well as the full bootstrap.
 *
 * In the full bootstrap the Composer autoloader has already loaded the updater
 * classes. In the dormant path the Composer autoloader is deliberately NOT
 * loaded: its files-autoload eagerly boots the Newfold modules, which are
 * exactly the code that cannot run on a sub-minimum WordPress. So when the
 * class is not already available, the small set of files the updater needs is
 * loaded here via a scoped autoloader, without touching the modules.
 *
 * @return void
 */
function register_plugin_updater() {
	if ( ! class_exists( PluginUpdater::class ) ) {
		// Minimal, lazy autoloader scoped to just the two WP_Forge packages the
		// updater uses. Both map their namespace root to their includes/ dir.
		// Registered at most once per request so repeated calls cannot stack
		// duplicate closures.
		static $autoloader_registered = false;
		if ( ! $autoloader_registered ) {
			spl_autoload_register(
				function ( $class_name ) {
					$prefixes = array(
						'WP_Forge\\WPUpdateHandler\\' => BLUEHOST_PLUGIN_DIR . 'vendor/wp-forge/wp-update-handler/includes/',
						'WP_Forge\\Helpers\\'         => BLUEHOST_PLUGIN_DIR . 'vendor/wp-forge/helpers/includes/',
					);
					foreach ( $prefixes as $prefix => $dir ) {
						if ( 0 === strpos( $class_name, $prefix ) ) {
							$file = $dir . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
							if ( is_readable( $file ) ) {
								require_once $file;
							}
							return;
						}
					}
				}
			);
			$autoloader_registered = true;
		}

		// The WP_Forge helper functions (dataGet/dataSet) are a Composer "files"
		// autoload entry, not a class, so load them explicitly.
		$helper_functions = BLUEHOST_PLUGIN_DIR . 'vendor/wp-forge/helpers/includes/functions.php';
		if ( is_readable( $helper_functions ) ) {
			require_once $helper_functions;
		}

		// If the updater class still cannot be loaded (e.g. a partial update left
		// vendor files unwritten), skip silently rather than fatal.
		if ( ! class_exists( PluginUpdater::class ) ) {
			return;
		}
	}

	// Custom API GET endpoint.
	$update_url     = 'https://hiive.cloud/workers/release-api/plugins/newfold-labs/wp-plugin-bluehost?slug=bluehost-wordpress-plugin&file=bluehost-wordpress-plugin.php';
	$plugin_updater = new PluginUpdater( BLUEHOST_PLUGIN_FILE, $update_url );
	$plugin_updater->setDataMap(
		array(
			'version'       => 'version.latest',
			'download_link' => 'download',
			'last_updated'  => 'updated',
			'requires'      => 'requires.wp',
			'requires_php'  => 'requires.php',
			'tested'        => 'tested.wp',
		)
	);
	$plugin_updater->setDataOverrides(
		array(
			'banners' => array(
				'2x' => 'https://cdn.hiive.space/marketplace/vendors-assets/bluehost-banner.svg',
				'1x' => 'https://cdn.hiive.space/marketplace/vendors-assets/bluehost-banner.svg',
			),
			'icons'   => array(
				'2x' => 'https://cdn.hiive.space/marketplace/vendors-assets/bluehost-icon.svg',
				'1x' => 'https://cdn.hiive.space/marketplace/vendors-assets/bluehost-icon.svg',
			),
		)
	);
}
