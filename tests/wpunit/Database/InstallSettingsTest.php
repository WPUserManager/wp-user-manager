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

	public function test_reactivating_keeps_the_settings() {
		update_option( 'wpum_version', '2.10.16' );

		wpum_run_install();

		$this->assertFalse( (bool) get_option( 'users_can_register' ) );
		$this->assertSame( 'user_id', get_option( 'wpum_permalink' ) );
		foreach ( $this->chosen as $option => $value ) {
			$this->assertEquals( $value, wpum_get_option( $option ), $option );
		}
	}

	public function test_reactivating_after_an_update_from_before_2_4_turns_on_the_roles_editor() {
		update_option( 'wpum_version', '2.3' );

		wpum_run_install();

		$this->assertTrue( (bool) wpum_get_option( 'roles_editor' ) );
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
	}
}
