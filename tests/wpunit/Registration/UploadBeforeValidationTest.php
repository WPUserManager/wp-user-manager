<?php
/**
 * Files posted to the registration form are only kept for a registration that succeeds.
 *
 * A file field uploads its file when the form reads its fields. The handler must check the
 * nonce before reading them, and delete what was uploaded when the registration then fails.
 */

require_once __DIR__ . '/RegistrationTestCase.php';

class UploadBeforeValidationTest extends RegistrationTestCase {

	const FIELD_KEY = 'wpum_test_upload';

	/**
	 * @var int
	 */
	protected $field_id;

	/**
	 * @var array
	 */
	protected $original_fields;

	/**
	 * Paths of the files the stand-in upload wrote during the test.
	 *
	 * @var array
	 */
	protected $moved = array();

	public function _setUp() {
		parent::_setUp();

		$this->field_id = WPUM()->fields->insert( array(
			'group_id'    => 1,
			'type'        => 'file',
			'name'        => 'Test Upload',
			'description' => '',
			'field_order' => 99,
		) );
		$field = new WPUM_Field( $this->field_id );
		$field->add_meta( 'user_meta_key', self::FIELD_KEY );

		$form                  = new WPUM_Registration_Form( $this->default_form_id );
		$this->original_fields = $form->get_fields();
		$form->update_meta( 'fields', array_merge( (array) $this->original_fields, array( $this->field_id ) ) );

		// get_forms() caches the forms list, with each form's fields.
		wp_cache_flush();

		// wp_handle_upload() only accepts files PHP received in a real upload, so the test stands
		// in for the file field's upload. Like wpum_upload_file(), it writes the file to the
		// uploads folder when the field is read, and records it for the request.
		add_filter( 'wpum_get_posted_file_field', array( $this, 'upload_handler' ) );
	}

	public function _tearDown() {
		remove_filter( 'wpum_get_posted_file_field', array( $this, 'upload_handler' ) );

		foreach ( $this->moved as $path ) {
			if ( file_exists( $path ) ) {
				unlink( $path );
			}
		}

		$form = new WPUM_Registration_Form( $this->default_form_id );
		$form->update_meta( 'fields', $this->original_fields );
		WPUM()->fields->delete( $this->field_id );
		wp_cache_flush();

		parent::_tearDown();
	}

	public function upload_handler() {
		return array( $this, 'upload_file' );
	}

	/**
	 * Write a file to the uploads folder, as reading a posted file field does.
	 *
	 * @return array
	 */
	public function upload_file() {
		$uploads = wp_upload_dir();
		wp_mkdir_p( $uploads['path'] );

		$name = wp_unique_filename( $uploads['path'], 'payload.png' );
		$path = $uploads['path'] . '/' . $name;
		$url  = $uploads['url'] . '/' . $name;
		file_put_contents( $path, 'not really a png' );

		$this->moved[] = $path;
		wpum_track_request_upload( $path, $url );

		return array(
			'url'  => $url,
			'path' => $path,
		);
	}

	/**
	 * @return array
	 */
	protected function registration_post( array $overrides = array() ) {
		$data = $this->get_valid_registration_data( array( 'register' => $overrides ) );

		return array_merge(
			array(
				'wpum_form'           => 'registration',
				'registration_nonce'  => wp_create_nonce( 'verify_registration_form' ),
				'submit_registration' => 'Register',
			),
			$data['register']
		);
	}

	/**
	 * The value the form will redisplay for the test field.
	 *
	 * @return mixed
	 */
	protected function redisplayed_value( \WPUM_Form_Registration $form ) {
		$ref = new \ReflectionProperty( $form, 'fields' );
		$ref->setAccessible( true );
		$fields = $ref->getValue( $form );

		return isset( $fields['register'][ self::FIELD_KEY ]['value'] ) ? $fields['register'][ self::FIELD_KEY ]['value'] : '';
	}

	public function test_invalid_nonce_uploads_nothing() {
		$_POST = $this->registration_post();
		$_POST['registration_nonce'] = 'WRONGNONCE0000';

		$result = \WPUM_Form_Registration::instance()->submit_handler();

		$this->assertFalse( $result );
		$this->assertSame( array(), $this->moved, 'No file should reach the uploads folder without a valid nonce.' );
		$this->assertFalse( get_user_by( 'email', $_POST['user_email'] ) );
	}

	public function test_failed_validation_deletes_the_upload() {
		$_POST = $this->registration_post( array( 'user_email' => 'not-an-email' ) );

		$form   = \WPUM_Form_Registration::instance();
		$result = $form->submit_handler();

		$this->assertFalse( $result );
		$this->assertCount( 1, $this->moved, 'The file field should have uploaded the file before validation.' );
		$this->assertFileDoesNotExist( $this->moved[0], 'The upload should be deleted when registration fails.' );
		$this->assertEmpty( $this->redisplayed_value( $form ), 'The redisplayed form should not offer the deleted file.' );
	}

	public function test_php_error_still_deletes_the_upload() {
		$_POST = $this->registration_post();

		$throw = function () {
			throw new \TypeError( 'Simulated PHP error' );
		};
		add_filter( 'submit_wpum_form_validate_fields', $throw, 1 );

		$thrown = false;
		try {
			\WPUM_Form_Registration::instance()->submit_handler();
		} catch ( \TypeError $e ) {
			$thrown = true;
		}
		remove_filter( 'submit_wpum_form_validate_fields', $throw, 1 );

		$this->assertTrue( $thrown, 'The PHP error should still surface.' );
		$this->assertCount( 1, $this->moved );
		$this->assertFileDoesNotExist( $this->moved[0], 'The upload should be deleted when a PHP error stops the registration.' );
	}

	public function test_discarding_uploads_keeps_the_rest_of_a_repeater() {
		$form = \WPUM_Form_Registration::instance();
		$form->init_fields();

		$offset = wpum_count_request_uploads();
		$single = $this->upload_file();
		$photo  = $this->upload_file();

		$ref    = new \ReflectionProperty( $form, 'fields' );
		$ref->setAccessible( true );
		$fields = $ref->getValue( $form );

		$fields['register'][ self::FIELD_KEY ]['value'] = $single;
		$fields['register']['test_repeater']            = array(
			'value' => array(
				array(
					'name'  => 'Ada',
					'photo' => $photo['url'],
				),
				array(
					'name'  => 'Grace',
					'photo' => '',
				),
			),
		);
		$fields['register']['test_text'] = array( 'value' => 'kept' );
		$ref->setValue( $form, $fields );

		$discard = new \ReflectionMethod( $form, 'discard_uploads' );
		$discard->setAccessible( true );
		$discard->invoke( $form, $offset );

		$fields = $ref->getValue( $form );

		$this->assertFileDoesNotExist( $single['path'] );
		$this->assertFileDoesNotExist( $photo['path'] );
		$this->assertSame( '', $fields['register'][ self::FIELD_KEY ]['value'], 'A file field with only a deleted upload shows no file.' );
		$this->assertSame(
			array(
				array(
					'name'  => 'Ada',
					'photo' => '',
				),
				array(
					'name'  => 'Grace',
					'photo' => '',
				),
			),
			$fields['register']['test_repeater']['value'],
			'A repeater keeps its rows and text, with only the deleted file blanked.'
		);
		$this->assertSame( 'kept', $fields['register']['test_text']['value'] );
	}

	public function test_successful_registration_keeps_the_upload() {
		$_POST = $this->registration_post();

		$user_id = \WPUM_Form_Registration::instance()->submit_handler();

		$this->assertIsInt( $user_id );
		$this->assertGreaterThan( 0, $user_id );
		$this->assertCount( 1, $this->moved );
		$this->assertFileExists( $this->moved[0], 'A successful registration keeps its upload.' );

		wp_delete_user( $user_id );
	}
}
