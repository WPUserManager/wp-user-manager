<?php
/**
 * One license key for every addon, and a message for every license status.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class LicenseSharedKeyTest extends WPUMTestCase {

	/**
	 * Requests sent to the store: edd_action and license.
	 *
	 * @var array[]
	 */
	protected $requests = array();

	/**
	 * Response for check_license, or null to fail the request.
	 *
	 * @var string|null
	 */
	protected $check_status = 'valid';

	/**
	 * Addon options touched by these tests.
	 *
	 * @var string[]
	 */
	protected $options = array(
		'_wpum_license_key',
		'_wpum_addon_one_license_key',
		'_wpum_addon_two_license_key',
		'wpum_license_key_moved',
	);

	public function setUp(): void {
		parent::setUp();
		$this->requests     = array();
		$this->check_status = 'valid';
		$this->reset_instances();
		$this->clean();
		add_filter( 'pre_http_request', array( $this, 'fake_edd' ), 10, 3 );
	}

	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake_edd' ), 10 );
		$this->clean();
		$this->reset_instances();
		parent::tearDown();
	}

	protected function clean() {
		foreach ( $this->options as $option ) {
			delete_option( $option );
		}
		delete_site_transient( 'wpum_addon_one_license_data' );
		delete_site_transient( 'wpum_addon_two_license_data' );
	}

	protected function reset_instances() {
		$instances = new ReflectionProperty( 'WPUM_License', 'instances' );
		$instances->setAccessible( true );
		$instances->setValue( null, array() );
	}

	public function fake_edd( $preempt, $args, $url ) {
		if ( 'https://wpusermanager.com' !== $url ) {
			return $preempt;
		}

		$action           = $args['body']['edd_action'];
		$this->requests[] = array( $action, $args['body']['license'] );

		if ( 'check_license' === $action && null === $this->check_status ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		}

		$status = 'activate_license' === $action ? 'valid' : $this->check_status;

		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( array(
				'success' => true,
				'license' => $status,
				'expires' => '2027-03-01 23:59:59',
			) ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	protected function addon( $name = 'Addon One', $id = '123' ) {
		return new WPUM_License( WPUM_PLUGIN_FILE, $name, $id, '1.0.0', 'WP User Manager' );
	}

	protected function key_of( WPUM_License $license ) {
		$property = new ReflectionProperty( 'WPUM_License', 'license' );
		$property->setAccessible( true );

		return $property->getValue( $license );
	}

	protected function licenses_page() {
		return new class() {
			public function get_page_file() {
				return 'wpum-licenses';
			}
		};
	}

	public function test_addon_without_its_own_key_uses_the_shared_key() {
		update_option( '_wpum_license_key', 'shared-key' );

		$this->assertSame( 'shared-key', $this->key_of( $this->addon() ) );
	}

	public function test_addon_with_its_own_key_keeps_it() {
		update_option( '_wpum_license_key', 'shared-key' );
		update_option( '_wpum_addon_one_license_key', 'own-key' );

		$license = $this->addon();

		$this->assertSame( 'own-key', $this->key_of( $license ) );
		$this->assertTrue( $license->has_own_license_key() );
	}

	public function test_saving_the_shared_key_activates_each_addon_with_it() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->addon( 'Addon One', '123' );
		$this->addon( 'Addon Two', '456' );

		// Carbon Fields has saved the field by the time container_saved fires.
		update_option( '_wpum_license_key', 'shared-key' );
		$this->check_status = 'site_inactive';

		foreach ( WPUM_License::get_instances() as $license ) {
			$license->handle_activate_license( null, $this->licenses_page() );
		}

		$activations = array_values( array_filter( $this->requests, function ( $request ) {
			return 'activate_license' === $request[0];
		} ) );

		$this->assertSame( array( array( 'activate_license', 'shared-key' ), array( 'activate_license', 'shared-key' ) ), $activations );
		$this->assertSame( 'valid', get_site_transient( 'wpum_addon_one_license_data' )['status'] );
		$this->assertSame( 'valid', get_site_transient( 'wpum_addon_two_license_data' )['status'] );
	}

	public function test_same_key_in_every_addon_moves_to_the_shared_field() {
		update_option( '_wpum_addon_one_license_key', 'bundle-key' );
		update_option( '_wpum_addon_two_license_key', 'bundle-key' );
		$one = $this->addon( 'Addon One', '123' );
		$this->addon( 'Addon Two', '456' );

		WPUM_License::maybe_move_shared_key();

		$this->assertSame( 'bundle-key', get_option( '_wpum_license_key' ) );
		$this->assertSame( '', get_option( '_wpum_addon_one_license_key' ) );
		$this->assertSame( '', get_option( '_wpum_addon_two_license_key' ) );
		$this->assertFalse( $one->has_own_license_key() );
	}

	public function test_different_addon_keys_stay_where_they_are() {
		update_option( '_wpum_addon_one_license_key', 'key-one' );
		update_option( '_wpum_addon_two_license_key', 'key-two' );
		$this->addon( 'Addon One', '123' );
		$this->addon( 'Addon Two', '456' );

		WPUM_License::maybe_move_shared_key();

		$this->assertSame( '', (string) get_option( '_wpum_license_key', '' ) );
		$this->assertSame( 'key-one', get_option( '_wpum_addon_one_license_key' ) );
		$this->assertSame( 'key-two', get_option( '_wpum_addon_two_license_key' ) );
	}

	public function test_single_addon_key_stays_in_its_own_box() {
		update_option( '_wpum_addon_one_license_key', 'own-key' );
		$this->addon( 'Addon One', '123' );
		$this->addon( 'Addon Two', '456' );

		WPUM_License::maybe_move_shared_key();

		$this->assertSame( '', (string) get_option( '_wpum_license_key', '' ) );
		$this->assertSame( 'own-key', get_option( '_wpum_addon_one_license_key' ) );
	}

	public function test_existing_shared_key_is_not_replaced() {
		update_option( '_wpum_license_key', 'shared-key' );
		update_option( '_wpum_addon_one_license_key', 'own-key' );
		$this->addon();

		WPUM_License::maybe_move_shared_key();

		$this->assertSame( 'shared-key', get_option( '_wpum_license_key' ) );
		$this->assertSame( 'own-key', get_option( '_wpum_addon_one_license_key' ) );
	}

	public function test_key_moves_only_once() {
		$this->addon( 'Addon One', '123' );
		$this->addon( 'Addon Two', '456' );
		WPUM_License::maybe_move_shared_key();

		// Entered later, after the one-time move has run.
		update_option( '_wpum_addon_one_license_key', 'bundle-key' );
		update_option( '_wpum_addon_two_license_key', 'bundle-key' );
		WPUM_License::maybe_move_shared_key();

		$this->assertSame( 'bundle-key', get_option( '_wpum_addon_one_license_key' ) );
		$this->assertSame( 'bundle-key', get_option( '_wpum_addon_two_license_key' ) );
		$this->assertSame( '', (string) get_option( '_wpum_license_key', '' ) );
	}

	public function test_unreachable_store_is_reported_as_error() {
		update_option( '_wpum_license_key', 'shared-key' );
		$this->check_status = null;

		$license = $this->addon();

		$this->assertSame( 'error', $license->get_status() );
		$this->assertStringContainsString( 'reach', $license->get_status_message( 'error' ) );
	}

	/**
	 * @dataProvider statuses_needing_a_message
	 */
	public function test_every_failing_status_has_a_message( $status ) {
		update_option( '_wpum_license_key', 'shared-key' );
		$license = $this->addon();

		$this->assertNotSame( '', $license->get_status_message( $status ), 'Licenses page' );
		$this->assertNotSame( '', $license->license_state_message( $status ), 'Plugins screen' );
	}

	public function statuses_needing_a_message() {
		return array(
			'key for another addon'   => array( 'invalid_item_id' ),
			'bundle key not accepted' => array( 'license_not_activable' ),
			'key mismatch'            => array( 'key_mismatch' ),
			'item name mismatch'      => array( 'item_name_mismatch' ),
			'never activated'         => array( 'inactive' ),
			'active elsewhere'        => array( 'site_inactive' ),
			'unknown key'             => array( 'invalid' ),
			'store unreachable'       => array( 'error' ),
			'expired'                 => array( 'expired' ),
			'something new'           => array( 'some_new_status' ),
		);
	}

	public function test_wrong_key_message_names_the_addon() {
		update_option( '_wpum_license_key', 'shared-key' );

		$this->assertStringContainsString( 'This key is not for Addon One', $this->addon()->get_status_message( 'invalid_item_id' ) );
	}

	public function test_status_notice_does_not_use_wordpress_notice_classes() {
		update_option( '_wpum_license_key', 'shared-key' );

		$notice = $this->addon()->get_status_notice( 'error' );

		$this->assertStringContainsString( 'wpum-license-status-error', $notice );
		$this->assertDoesNotMatchRegularExpression( '/class="[^"]*(?<![\w-])error(?![\w-])/', $notice );
	}

	public function test_valid_status_has_no_warning() {
		update_option( '_wpum_license_key', 'shared-key' );

		$this->assertSame( '', $this->addon()->license_state_message( 'valid' ) );
	}

	public function test_recheck_clears_cached_status_and_update_check() {
		update_option( '_wpum_license_key', 'shared-key' );
		$this->addon();
		set_site_transient( 'wpum_addon_one_license_data', array( 'status' => 'invalid_item_id' ), HOUR_IN_SECONDS );
		set_site_transient( 'update_plugins', (object) array( 'response' => array() ) );

		require_once WPUM_PLUGIN_DIR . 'includes/updates/class-wpum-updater-settings.php';
		( new WPUM_Updater_Settings() )->recheck_licenses();

		$this->assertFalse( get_site_transient( 'wpum_addon_one_license_data' ) );
		$this->assertFalse( get_site_transient( 'update_plugins' ) );
	}

	public function test_licenses_page_puts_the_shared_key_first() {
		update_option( '_wpum_license_key', 'shared-key' );
		$this->addon();

		require_once WPUM_PLUGIN_DIR . 'includes/updates/class-wpum-updater-settings.php';
		$fields = new ReflectionMethod( 'WPUM_Updater_Settings', 'get_registered_fields' );
		$fields->setAccessible( true );
		$fields = $fields->invoke( new WPUM_Updater_Settings() );

		$names = array_map( function ( $field ) {
			return $field->get_base_name();
		}, $fields );

		$this->assertSame( 'wpum_license_key', $names[0] );
		$this->assertContains( 'wpum_addon_one_license_key', $names );
		$this->assertSame( 'wpum_license_submission', end( $names ) );
		$this->assertSame( '', end( $fields )->get_label() );
	}
}
