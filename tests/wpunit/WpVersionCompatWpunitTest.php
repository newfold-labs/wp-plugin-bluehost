<?php

namespace Bluehost;

/**
 * WPUnit tests for the sub-minimum WordPress compatibility mode.
 *
 * Covers the runtime gate that keeps the plugin resident but dormant on a
 * WordPress version below BLUEHOST_PLUGIN_MIN_WP_VERSION: only the self-updater
 * and a stub admin page run, and the full bootstrap is not loaded. See
 * PRESS0-5328.
 */
class WpVersionCompatWpunitTest extends \lucatume\WPBrowser\TestCase\WPTestCase {

	protected function setUp(): void {
		parent::setUp();
		require_once codecept_root_dir( 'inc/wp-version-compat.php' );
	}

	/**
	 * Entering dormant mode registers hooks (the updater's filters are anonymous
	 * closures that cannot be removed by reference). Clear them so tests that
	 * assert a clean precondition are not order-dependent.
	 */
	protected function tearDown(): void {
		remove_all_actions( 'admin_menu' );
		remove_all_filters( 'site_transient_update_plugins' );
		remove_all_filters( 'plugins_api' );
		parent::tearDown();
	}

	/**
	 * Below the minimum (and at common legacy versions) the site is treated as
	 * incompatible, so the plugin goes dormant.
	 */
	public function test_sub_minimum_versions_are_incompatible(): void {
		$this->assertFalse( meets_minimum_wp_version( '5.9', '6.9' ) );
		$this->assertFalse( meets_minimum_wp_version( '5.9.21', '6.9' ) );
		$this->assertFalse( meets_minimum_wp_version( '6.8', '6.9' ) );
		$this->assertFalse( meets_minimum_wp_version( '6.8.2', '6.9' ) );
		// A pre-release of a sub-minimum version is still incompatible.
		$this->assertFalse( meets_minimum_wp_version( '6.8-RC1', '6.9' ) );
	}

	/**
	 * At or above the minimum the full plugin is allowed to boot. The boundary
	 * (equal versions) must be compatible: a "<" instead of ">=" here would
	 * wrongly dormant a site running exactly the minimum.
	 */
	public function test_minimum_and_above_are_compatible(): void {
		$this->assertTrue( meets_minimum_wp_version( '6.9', '6.9' ) );
		$this->assertTrue( meets_minimum_wp_version( '6.9.1', '6.9' ) );
		$this->assertTrue( meets_minimum_wp_version( '7.0', '6.9' ) );
		$this->assertTrue( meets_minimum_wp_version( '7.1.5', '6.9' ) );
	}

	/**
	 * A pre-release build of the minimum version (e.g. 6.9-beta1, 6.9-RC1) must
	 * be treated as the minimum, matching WordPress core, so beta/RC testers of
	 * the minimum version are not wrongly sent to dormant mode.
	 */
	public function test_pre_release_of_minimum_is_compatible(): void {
		$this->assertTrue( meets_minimum_wp_version( '6.9-beta1', '6.9' ) );
		$this->assertTrue( meets_minimum_wp_version( '6.9-RC1', '6.9' ) );
		$this->assertTrue( meets_minimum_wp_version( '6.9-alpha', '6.9' ) );
	}

	/**
	 * Entering dormant mode registers the self-updater. The WPUnit harness
	 * activates no plugin, so nothing else registers this filter: its presence
	 * proves the updater was wired by the compatibility path.
	 */
	public function test_compat_mode_registers_self_updater(): void {
		$this->assertFalse(
			has_filter( 'site_transient_update_plugins' ),
			'Precondition: the updater filter should not be registered yet.'
		);

		load_wp_version_compat_mode();

		$this->assertNotFalse(
			has_filter( 'site_transient_update_plugins' ),
			'Dormant mode should register the plugin self-updater.'
		);
		$this->assertTrue(
			defined( 'BLUEHOST_PLUGIN_COMPAT_MODE' ) && BLUEHOST_PLUGIN_COMPAT_MODE,
			'Dormant mode should define BLUEHOST_PLUGIN_COMPAT_MODE for host/migration tooling.'
		);
	}

	/**
	 * Entering dormant mode registers the stub admin page (and only that page
	 * callback, which the full plugin never registers).
	 */
	public function test_compat_mode_registers_stub_admin_page(): void {
		$this->assertFalse(
			has_action( 'admin_menu', __NAMESPACE__ . '\\register_wp_version_compat_admin_page' ),
			'Precondition: the stub admin page should not be registered yet.'
		);

		load_wp_version_compat_mode();

		$this->assertNotFalse(
			has_action( 'admin_menu', __NAMESPACE__ . '\\register_wp_version_compat_admin_page' ),
			'Dormant mode should register the stub admin page.'
		);
	}

	/**
	 * Neither the dormant-mode file nor the shared updater may pull in
	 * bootstrap.php or the Composer autoloader (whose files-autoload boots the
	 * Newfold modules that cannot run on an older WordPress). Guard both sources
	 * so a future edit cannot quietly reintroduce either.
	 */
	public function test_dormant_path_does_not_load_full_plugin_or_autoloader(): void {
		foreach ( array( 'inc/wp-version-compat.php', 'inc/updater.php' ) as $relative ) {
			$source = file_get_contents( codecept_root_dir( $relative ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

			// Mentions in comments are fine; what must never appear is an actual
			// require/include of bootstrap.php or the Composer autoloader.
			$this->assertDoesNotMatchRegularExpression(
				'/(require|include)(_once)?\s*\(?[^;]*bootstrap\.php/',
				$source,
				$relative . ' must not load bootstrap.php.'
			);
			$this->assertDoesNotMatchRegularExpression(
				'/(require|include)(_once)?\s*\(?[^;]*vendor\/autoload\.php/',
				$source,
				$relative . ' must not load the Composer autoloader.'
			);
		}
	}

	/**
	 * The gate functions live in namespace Bluehost, and the main plugin file
	 * must call them fully qualified. An unqualified call would fall back to the
	 * global namespace if the definition were missing or loaded late, and
	 * WordPress core defines a global is_wp_version_compatible(), so a careless
	 * edit could silently bind to the wrong function. Guard the call sites.
	 */
	public function test_main_file_calls_gate_functions_fully_qualified(): void {
		$source = file_get_contents( codecept_root_dir( 'bluehost-wordpress-plugin.php' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertStringContainsString(
			'\\Bluehost\\meets_minimum_wp_version(',
			$source,
			'The version gate must call \\Bluehost\\meets_minimum_wp_version() fully qualified.'
		);
		$this->assertStringContainsString(
			'\\Bluehost\\load_wp_version_compat_mode(',
			$source,
			'The dormant-mode loader must be called \\Bluehost\\load_wp_version_compat_mode() fully qualified.'
		);
	}
}
