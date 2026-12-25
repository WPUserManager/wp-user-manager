<?php
/**
 * Tests for dismissing admin notices through the notices library's AJAX handler.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class NoticeDismissTest extends WPUMTestCase {

	const NOTICE_ID = 'wpum_test_notice';

	public function _setUp() {
		parent::_setUp();

		$this->clear_registered_notices();
		delete_option( 'tdp_dismissed_notices' );

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'die_handler' ) );
	}

	public function _tearDown() {
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', array( $this, 'die_handler' ) );
		$this->clear_registered_notices();
		delete_option( 'tdp_dismissed_notices' );

		parent::_tearDown();
	}

	/**
	 * Make wp_die() throw the response, so the handler can run in a test.
	 *
	 * @return callable
	 */
	public function die_handler() {
		return function ( $message ) {
			throw new RuntimeException( (string) $message );
		};
	}

	/**
	 * The notices library is a singleton, so empty its list between tests.
	 */
	private function clear_registered_notices() {
		$property = new ReflectionProperty( get_class( WPUM()->notices ), 'notices' );
		$property->setAccessible( true );
		$property->setValue( WPUM()->notices, array() );
	}

	/**
	 * Log in as a new user with this role.
	 *
	 * @param string $role Role name.
	 * @return int User ID.
	 */
	private function log_in_as( $role ) {
		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Run the dismiss handler and return its response.
	 *
	 * @param string      $id    Notice ID without the tdp- prefix.
	 * @param string|null $nonce Nonce to send, or null to send a valid one.
	 * @return string
	 */
	private function dismiss( $id, $nonce = null ) {
		$_POST['id']       = 'tdp-' . $id;
		$_POST['nonce']    = null === $nonce ? wp_create_nonce( 'tdp_dismiss_notice' ) : $nonce;
		$_REQUEST['nonce'] = $_POST['nonce'];

		try {
			WPUM()->notices->dismiss_notice_ajax();
		} catch ( RuntimeException $e ) {
			return $e->getMessage();
		}

		$this->fail( 'The handler did not end the request.' );
	}

	public function test_admin_dismisses_a_notice() {
		$this->log_in_as( 'administrator' );
		WPUM()->notices->register_notice( self::NOTICE_ID, 'info', 'Test notice' );

		$this->assertSame( '1', $this->dismiss( self::NOTICE_ID ) );
		$this->assertTrue( WPUM()->notices->is_dismissed( self::NOTICE_ID ) );
	}

	public function test_rejected_without_a_valid_nonce() {
		$this->log_in_as( 'administrator' );
		WPUM()->notices->register_notice( self::NOTICE_ID, 'info', 'Test notice' );

		$this->assertSame( '0', $this->dismiss( self::NOTICE_ID, '' ) );
		$this->assertSame( '0', $this->dismiss( self::NOTICE_ID, 'not-a-nonce' ) );
		$this->assertFalse( WPUM()->notices->is_dismissed( self::NOTICE_ID ) );
	}

	public function test_rejected_for_a_user_without_the_notice_capability() {
		$this->log_in_as( 'subscriber' );
		WPUM()->notices->register_notice( self::NOTICE_ID, 'info', 'Test notice' );

		$this->assertSame( '0', $this->dismiss( self::NOTICE_ID ) );
		$this->assertFalse( WPUM()->notices->is_dismissed( self::NOTICE_ID ) );
	}

	public function test_unregistered_notice_needs_manage_options() {
		$this->log_in_as( 'subscriber' );
		$this->assertSame( '0', $this->dismiss( self::NOTICE_ID ) );
		$this->assertNotContains( self::NOTICE_ID, get_option( 'tdp_dismissed_notices', array() ) );

		$this->log_in_as( 'administrator' );
		$this->assertSame( '1', $this->dismiss( self::NOTICE_ID ) );
		$this->assertContains( self::NOTICE_ID, get_option( 'tdp_dismissed_notices', array() ) );
	}

	public function test_user_scoped_notice_is_dismissed_for_that_user_only() {
		$user_id = $this->log_in_as( 'subscriber' );
		WPUM()->notices->register_notice(
			self::NOTICE_ID,
			'info',
			'Test notice',
			array(
				'scope' => 'user',
				'cap'   => 'read',
			)
		);

		$this->assertSame( '1', $this->dismiss( self::NOTICE_ID ) );
		$this->assertContains( self::NOTICE_ID, (array) get_user_meta( $user_id, 'tdp_dismissed_notices', true ) );
		$this->assertNotContains( self::NOTICE_ID, get_option( 'tdp_dismissed_notices', array() ) );
	}

	public function test_notice_without_a_cap_can_be_dismissed_by_any_user() {
		$this->log_in_as( 'subscriber' );
		WPUM()->notices->register_notice( self::NOTICE_ID, 'info', 'Test notice', array( 'cap' => '' ) );

		$this->assertSame( '1', $this->dismiss( self::NOTICE_ID ) );
		$this->assertTrue( WPUM()->notices->is_dismissed( self::NOTICE_ID ) );
	}

	public function test_non_dismissible_notice_is_not_dismissed() {
		$this->log_in_as( 'administrator' );
		WPUM()->notices->register_notice( self::NOTICE_ID, 'warning', 'Test notice', array( 'dismissible' => false ) );

		$this->assertSame( '0', $this->dismiss( self::NOTICE_ID ) );
		$this->assertFalse( WPUM()->notices->is_dismissed( self::NOTICE_ID ) );
	}

	public function test_rejects_an_id_without_the_prefix() {
		$this->log_in_as( 'administrator' );

		$_POST['id']       = self::NOTICE_ID;
		$_POST['nonce']    = wp_create_nonce( 'tdp_dismiss_notice' );
		$_REQUEST['nonce'] = $_POST['nonce'];

		try {
			WPUM()->notices->dismiss_notice_ajax();
			$this->fail( 'The handler did not end the request.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( '0', $e->getMessage() );
		}
	}

	public function test_dismiss_script_gets_a_nonce() {
		$this->log_in_as( 'administrator' );

		WPUM()->notices->load_script();

		$data = wp_scripts()->get_data( 'tdp', 'data' );
		$this->assertStringContainsString( 'tdpNotices', $data );
		$this->assertStringContainsString( 'nonce', $data );
	}
}
