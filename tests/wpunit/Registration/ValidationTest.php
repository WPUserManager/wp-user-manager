<?php
/**
 * Tests for registration form field validation.
 *
 * The default form uses email-based registration (no username field).
 */

require_once __DIR__ . '/RegistrationTestCase.php';

class ValidationTest extends RegistrationTestCase {

	public function test_duplicate_email_fails() {
		$email = 'dupe_' . wp_rand() . '@example.com';

		// Create first user.
		$this->factory()->user->create( array( 'user_email' => $email ) );

		$data    = $this->get_valid_registration_data( array(
			'register' => array( 'user_email' => $email ),
		) );
		$user_id = $this->submit_registration( $data );

		$this->assertFalse( $user_id, 'Registration with duplicate email should fail' );
	}

	public function test_invalid_email_fails() {
		$data    = $this->get_valid_registration_data( array(
			'register' => array( 'user_email' => 'not-an-email' ),
		) );
		$user_id = $this->submit_registration( $data );

		$this->assertFalse( $user_id, 'Registration with invalid email should fail' );
	}

	public function test_empty_honeypot_passes() {
		$data    = $this->get_valid_registration_data( array(
			'register' => array( 'robo' => '' ),
		) );
		$user_id = $this->submit_registration( $data );

		$this->assertIsInt( $user_id );
	}

	public function test_filled_honeypot_fails() {
		$data    = $this->get_valid_registration_data( array(
			'register' => array( 'robo' => 'bot-filled-this' ),
		) );
		$user_id = $this->submit_registration( $data );

		$this->assertFalse( $user_id, 'Registration with filled honeypot should fail' );
	}

	public function test_empty_email_fails() {
		$data    = $this->get_valid_registration_data( array(
			'register' => array( 'user_email' => '' ),
		) );
		$user_id = $this->submit_registration( $data );

		$this->assertFalse( $user_id, 'Registration with empty email should fail' );
	}

	public function test_empty_password_fails() {
		$data    = $this->get_valid_registration_data( array(
			'register' => array( 'user_password' => '' ),
		) );
		$user_id = $this->submit_registration( $data );

		$this->assertFalse( $user_id, 'Registration with empty password should fail' );
	}

	public function test_weak_password_rejected_when_strength_enforced() {
		// Enable strong password enforcement.
		wpum_update_option( 'disable_strong_passwords', false );

		$data    = $this->get_valid_registration_data( array(
			'register' => array( 'user_password' => '123' ),
		) );
		$user_id = $this->submit_registration( $data );

		$this->assertFalse( $user_id, 'Registration with weak password should fail when strength is enforced' );
	}

	public function test_privacy_not_accepted_fails() {
		$data = $this->get_valid_registration_data( array(
			'register' => array( 'privacy' => '' ),
		) );
		$user_id = $this->submit_registration( $data );

		$this->assertFalse( $user_id, 'Registration should fail when privacy checkbox is not accepted' );
	}

	/**
	 * The errors the last submitted registration form would show.
	 *
	 * @return array
	 */
	private function get_form_errors() {
		$errors = array();
		$filter = function ( $form_errors ) use ( &$errors ) {
			$errors = $form_errors;

			return array();
		};

		add_filter( 'wpum_form_errors', $filter );
		\WPUM_Form_Registration::instance()->show_errors();
		remove_filter( 'wpum_form_errors', $filter );

		return $errors;
	}

	public function test_issue_633_privacy_not_accepted_error_names_the_privacy_policy() {
		update_option( 'wp_page_for_privacy_policy', $this->factory()->post->create( array( 'post_type' => 'page' ) ) );

		$user_id = $this->submit_registration( $this->get_valid_registration_data( array(
			'register' => array( 'privacy' => '' ),
		) ) );

		$this->assertFalse( $user_id );
		$this->assertSame( array( 'Please accept the privacy policy to register.' ), $this->get_form_errors() );
	}

	public function test_issue_633_terms_not_accepted_error_names_the_terms() {
		$this->default_form->update_meta( 'enable_terms', true );
		$this->default_form->update_meta( 'terms_page', array( $this->factory()->post->create( array( 'post_type' => 'page' ) ) ) );

		$user_id = $this->submit_registration( $this->get_valid_registration_data() );

		$this->assertFalse( $user_id );
		$this->assertSame( array( 'Please accept the terms and conditions to register.' ), $this->get_form_errors() );
	}

	public function test_issue_633_labelled_required_field_keeps_its_message() {
		$user_id = $this->submit_registration( $this->get_valid_registration_data( array(
			'register' => array( 'user_email' => '' ),
		) ) );

		$this->assertFalse( $user_id );
		$this->assertSame( array( 'Email is a required field' ), $this->get_form_errors() );
	}

	public function test_issue_633_checkbox_given_a_label_keeps_the_label_in_its_message() {
		update_option( 'wp_page_for_privacy_policy', $this->factory()->post->create( array( 'post_type' => 'page' ) ) );
		$filter = function ( $fields ) {
			$fields['privacy']['label'] = 'Data consent';

			return $fields;
		};
		add_filter( 'wpum_get_registration_fields', $filter );

		$user_id = $this->submit_registration( $this->get_valid_registration_data( array(
			'register' => array( 'privacy' => '' ),
		) ) );
		remove_filter( 'wpum_get_registration_fields', $filter );

		$this->assertFalse( $user_id );
		$this->assertSame( array( 'Data consent is a required field' ), $this->get_form_errors() );
	}
}
