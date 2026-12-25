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
	 * @param string      $posted_id Notice element ID as posted.
	 * @param string|null $nonce     Nonce to send, or null to send a valid one.
	 * @return string
	 */
	private function post_dismiss( $posted_id, $nonce = null ) {
		$_POST['id']       = $posted_id;
		$_POST['nonce']    = null === $nonce ? wp_create_nonce( WPUM()->notices->get_action() ) : $nonce;
		$_REQUEST['nonce'] = $_POST['nonce'];

		try {
			WPUM()->notices->dismiss_notice_ajax();
		} catch ( RuntimeException $e ) {
			return $e->getMessage();
		}

		$this->fail( 'The handler did not end the request.' );
	}

	/**
	 * Dismiss a notice by its ID.
	 *
	 * @param string      $id    Notice ID without the tdp- prefix.
	 * @param string|null $nonce Nonce to send, or null to send a valid one.
	 * @return string
	 */
	private function dismiss( $id, $nonce = null ) {
		return $this->post_dismiss( 'tdp-' . $id, $nonce );
	}

	/**
	 * Notice IDs dismissed for everyone.
	 *
	 * @return array
	 */
	private function dismissed_globally() {
		return (array) get_option( 'tdp_dismissed_notices', array() );
	}

	/**
	 * Notice IDs a user dismissed for themselves.
	 *
	 * @param int $user_id User ID.
	 * @return array
	 */
	private function dismissed_by( $user_id ) {
		return (array) get_user_meta( $user_id, 'tdp_dismissed_notices', true );
	}

	public function test_action_is_prefixed_for_this_copy() {
		$this->assertSame( 'wpum_tdp_dismiss_notice', WPUM()->notices->get_action() );
		$this->assertNotFalse( has_action( 'wp_ajax_wpum_tdp_dismiss_notice' ) );
	}

	public function test_admin_dismisses_a_notice_for_everyone() {
		$this->log_in_as( 'administrator' );
		WPUM()->notices->register_notice( self::NOTICE_ID, 'info', 'Test notice' );

		$this->assertSame( '1', $this->dismiss( self::NOTICE_ID ) );
		$this->assertContains( self::NOTICE_ID, $this->dismissed_globally() );
	}

	public function test_rejected_without_a_valid_nonce() {
		$this->log_in_as( 'administrator' );
		WPUM()->notices->register_notice( self::NOTICE_ID, 'info', 'Test notice' );

		$this->assertSame( '0', $this->dismiss( self::NOTICE_ID, '' ) );
		$this->assertSame( '0', $this->dismiss( self::NOTICE_ID, 'not-a-nonce' ) );
		$this->assertSame( '0', $this->dismiss( self::NOTICE_ID, wp_create_nonce( 'tdp_dismiss_notice' ) ) );
		$this->assertFalse( WPUM()->notices->is_dismissed( self::NOTICE_ID ) );
	}

	public function test_rejected_for_a_user_without_the_notice_capability() {
		$user_id = $this->log_in_as( 'subscriber' );
		WPUM()->notices->register_notice( self::NOTICE_ID, 'info', 'Test notice' );

		$this->assertSame( '0', $this->dismiss( self::NOTICE_ID ) );
		$this->assertNotContains( self::NOTICE_ID, $this->dismissed_globally() );
		$this->assertNotContains( self::NOTICE_ID, $this->dismissed_by( $user_id ) );
	}

	public function test_notice_without_a_cap_is_dismissed_only_for_a_non_admin() {
		$user_id = $this->log_in_as( 'subscriber' );
		WPUM()->notices->register_notice( self::NOTICE_ID, 'info', 'Test notice', array( 'cap' => '' ) );

		$this->assertSame( '1', $this->dismiss( self::NOTICE_ID ) );
		$this->assertContains( self::NOTICE_ID, $this->dismissed_by( $user_id ) );
		$this->assertNotContains( self::NOTICE_ID, $this->dismissed_globally() );
	}

	public function test_unregistered_notice_is_global_for_an_admin_and_personal_for_others() {
		$subscriber = $this->log_in_as( 'subscriber' );
		$this->assertSame( '1', $this->dismiss( self::NOTICE_ID ) );
		$this->assertContains( self::NOTICE_ID, $this->dismissed_by( $subscriber ) );
		$this->assertNotContains( self::NOTICE_ID, $this->dismissed_globally() );

		$this->log_in_as( 'administrator' );
		$this->assertSame( '1', $this->dismiss( self::NOTICE_ID ) );
		$this->assertContains( self::NOTICE_ID, $this->dismissed_globally() );
	}

	public function test_user_scoped_notice_is_dismissed_for_that_user_only() {
		$user_id = $this->log_in_as( 'administrator' );
		WPUM()->notices->register_notice( self::NOTICE_ID, 'info', 'Test notice', array( 'scope' => 'user' ) );

		$this->assertSame( '1', $this->dismiss( self::NOTICE_ID ) );
		$this->assertContains( self::NOTICE_ID, $this->dismissed_by( $user_id ) );
		$this->assertNotContains( self::NOTICE_ID, $this->dismissed_globally() );
	}

	public function test_restore_brings_back_a_notice_a_non_admin_dismissed() {
		$editor = $this->log_in_as( 'editor' );
		WPUM()->notices->register_notice( self::NOTICE_ID, 'info', 'Test notice', array( 'cap' => 'edit_posts' ) );

		$this->assertSame( '1', $this->dismiss( self::NOTICE_ID ) );
		$this->assertContains( self::NOTICE_ID, $this->dismissed_by( $editor ) );

		// Restored by someone else, as a plugin would.
		$this->log_in_as( 'administrator' );
		$this->assertTrue( WPUM()->notices->restore_notice( self::NOTICE_ID ) );

		wp_set_current_user( $editor );
		$this->assertNotContains( self::NOTICE_ID, $this->dismissed_by( $editor ) );
		$this->assertFalse( WPUM()->notices->is_dismissed( self::NOTICE_ID ) );
	}

	public function test_restore_works_with_no_user_logged_in() {
		$this->log_in_as( 'administrator' );
		WPUM()->notices->register_notice( self::NOTICE_ID, 'info', 'Test notice' );
		$this->assertSame( '1', $this->dismiss( self::NOTICE_ID ) );

		wp_set_current_user( 0 );
		$this->assertTrue( WPUM()->notices->restore_notice( self::NOTICE_ID ) );
		$this->assertFalse( WPUM()->notices->is_dismissed( self::NOTICE_ID ) );
	}

	public function test_non_dismissible_notice_is_not_dismissed() {
		$this->log_in_as( 'administrator' );
		WPUM()->notices->register_notice( self::NOTICE_ID, 'warning', 'Test notice', array( 'dismissible' => false ) );

		$this->assertSame( '0', $this->dismiss( self::NOTICE_ID ) );
		$this->assertFalse( WPUM()->notices->is_dismissed( self::NOTICE_ID ) );
	}

	public function test_rejects_an_id_without_the_prefix() {
		$this->log_in_as( 'administrator' );

		$this->assertSame( '0', $this->post_dismiss( self::NOTICE_ID ) );
		$this->assertFalse( WPUM()->notices->is_dismissed( self::NOTICE_ID ) );
	}

	public function test_notice_carries_its_action_and_nonce() {
		$this->log_in_as( 'administrator' );
		WPUM()->notices->register_notice( self::NOTICE_ID, 'info', 'Test notice' );

		ob_start();
		WPUM()->notices->display();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'data-tdp-action="wpum_tdp_dismiss_notice"', $html );
		$this->assertMatchesRegularExpression( '/data-tdp-nonce="[a-f0-9]+"/', $html );
	}
}
