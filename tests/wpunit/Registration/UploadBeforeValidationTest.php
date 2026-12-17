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
	 * Destination paths of files moved into the uploads folder during the test.
	 *
	 * @var array
	 */
	protected $moved = array();

	/**
	 * @var string
	 */
	protected $tmp_file;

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

		// PHP only moves files it received in a real upload: do a plain copy for the test, and record it.
		add_filter( 'pre_move_uploaded_file', array( $this, 'copy_instead_of_move' ), 10, 3 );
		add_filter( 'submit_wpum_wp_handle_upload_overrides', array( $this, 'skip_upload_test' ) );
	}

	public function _tearDown() {
		remove_filter( 'pre_move_uploaded_file', array( $this, 'copy_instead_of_move' ), 10 );
		remove_filter( 'submit_wpum_wp_handle_upload_overrides', array( $this, 'skip_upload_test' ) );

		foreach ( $this->moved as $path ) {
			if ( file_exists( $path ) ) {
				unlink( $path );
			}
		}
		if ( $this->tmp_file && file_exists( $this->tmp_file ) ) {
			unlink( $this->tmp_file );
		}

		$form = new WPUM_Registration_Form( $this->default_form_id );
		$form->update_meta( 'fields', $this->original_fields );
		WPUM()->fields->delete( $this->field_id );
		wp_cache_flush();

		$_FILES = array();

		parent::_tearDown();
	}

	public function copy_instead_of_move( $result, $file, $new_file ) {
		$this->moved[] = $new_file;

		return copy( $file['tmp_name'], $new_file );
	}

	public function skip_upload_test( $overrides ) {
		$overrides['test_upload'] = false;

		return $overrides;
	}

	/**
	 * Put a real 1x1 PNG in $_FILES under the test field.
	 */
	protected function attach_png() {
		$this->tmp_file = wp_tempnam( 'wpum-upload-test.png' );
		file_put_contents( $this->tmp_file, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC' ) );

		$_FILES = array(
			self::FIELD_KEY => array(
				'name'     => 'payload.png',
				'type'     => 'image/png',
				'tmp_name' => $this->tmp_file,
				'error'    => 0,
				'size'     => filesize( $this->tmp_file ),
			),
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
		$this->attach_png();
		$_POST = $this->registration_post();
		$_POST['registration_nonce'] = 'WRONGNONCE0000';

		$result = \WPUM_Form_Registration::instance()->submit_handler();

		$this->assertFalse( $result );
		$this->assertSame( array(), $this->moved, 'No file should reach the uploads folder without a valid nonce.' );
		$this->assertFalse( get_user_by( 'email', $_POST['user_email'] ) );
	}

	public function test_failed_validation_deletes_the_upload() {
		$this->attach_png();
		$_POST = $this->registration_post( array( 'user_email' => 'not-an-email' ) );

		$form   = \WPUM_Form_Registration::instance();
		$result = $form->submit_handler();

		$this->assertFalse( $result );
		$this->assertCount( 1, $this->moved, 'The file field should have uploaded the file before validation.' );
		$this->assertFileDoesNotExist( $this->moved[0], 'The upload should be deleted when registration fails.' );
		$this->assertEmpty( $this->redisplayed_value( $form ), 'The redisplayed form should not offer the deleted file.' );
	}

	public function test_successful_registration_keeps_the_upload() {
		$this->attach_png();
		$_POST = $this->registration_post();

		$user_id = \WPUM_Form_Registration::instance()->submit_handler();

		$this->assertIsInt( $user_id );
		$this->assertGreaterThan( 0, $user_id );
		$this->assertCount( 1, $this->moved );
		$this->assertFileExists( $this->moved[0], 'A successful registration keeps its upload.' );

		wp_delete_user( $user_id );
	}
}
