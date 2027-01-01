<?php
/**
 * What activating the plugin does to a site's settings.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class InstallSettingsTest extends WPUMTestCase {

	/**
	 * WPUM settings the installer gives a default, with a value a site owner might choose instead.
	 *
	 * @var array
	 */
	protected $chosen = array(
		'login_method'              => 'email',
		'email_template'            => 'none',
		'from_email'                => 'team@example.com',
		'from_name'                 => 'The Team',
		'guests_can_view_profiles'  => false,
		'members_can_view_profiles' => false,
		'roles_editor'              => false,
	);

	/**
	 * @var array WPUM's settings in memory, which the database rollback doesn't restore.
	 */
	protected $original_options;

	public function setUp(): void {
		parent::setUp();

		$this->original_options = $GLOBALS['wpum_options'];

		foreach ( $this->chosen as $option => $value ) {
			wpum_update_option( $option, $value );
		}
		update_option( 'users_can_register', 0 );
		update_option( 'wpum_permalink', 'user_id' );
	}

	public function tearDown(): void {
		$GLOBALS['wpum_options'] = $this->original_options; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		parent::tearDown();
	}

	/**
	 * Run the upgrades an admin page runs.
	 */
	protected function run_upgrades() {
		// wp-browser's Ajax test case defines DOING_AJAX for the rest of the run.
		add_filter( 'wp_doing_ajax', '__return_false' );
		( new ReflectionClass( 'WPUM_Plugin_Updates' ) )->newInstanceWithoutConstructor()->maybe_perform_minor_upgrades();
		remove_filter( 'wp_doing_ajax', '__return_false' );
	}

	public function test_reactivating_keeps_the_settings() {
		update_option( 'wpum_version', '2.10.16' );

		wpum_run_install();

		$this->assertFalse( (bool) get_option( 'users_can_register' ) );
		$this->assertSame( 'user_id', get_option( 'wpum_permalink' ) );
		foreach ( $this->chosen as $option => $value ) {
			$this->assertEquals( $value, wpum_get_option( $option ), $option );
		}
	}

	public function test_upgrades_run_after_reactivating_with_newer_files() {
		update_option( 'wpum_version', '2.3' );

		wpum_run_install();
		$this->assertSame( '2.3', get_option( 'wpum_version' ) );

		$this->run_upgrades();

		// The 2.4 upgrade turns on the roles editor.
		$this->assertTrue( (bool) wpum_get_option( 'roles_editor' ) );
		$this->assertSame( WPUM_VERSION, get_option( 'wpum_version' ) );
		$this->assertFalse( (bool) get_option( 'users_can_register' ) );
	}

	public function test_a_new_install_gets_the_defaults() {
		delete_option( 'wpum_version' );

		wpum_run_install();

		$this->assertTrue( (bool) get_option( 'users_can_register' ) );
		$this->assertSame( 'username', get_option( 'wpum_permalink' ) );
		$this->assertSame( 'username_email', wpum_get_option( 'login_method' ) );
		$this->assertTrue( (bool) wpum_get_option( 'guests_can_view_profiles' ) );
		$this->assertTrue( (bool) wpum_get_option( 'roles_editor' ) );
		$this->assertSame( WPUM_VERSION, get_option( 'wpum_version' ) );
	}
}
