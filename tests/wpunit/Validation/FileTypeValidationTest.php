<?php
/**
 * Tests for the allowed file types check in WPUM_Form::validate_fields().
 *
 * A single-file field holds one url and path array. A multiple-file field holds a list of
 * them, one per upload, and may have the current file's url added under a 'url' key.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class FileTypeValidationTest extends WPUMTestCase {

	/**
	 * Run validate_fields() for one file field.
	 *
	 * @param array $field Field settings to merge over the defaults.
	 * @param mixed $value The field's posted value.
	 *
	 * @return bool|WP_Error
	 */
	private function validate_file_field( $field, $value ) {
		$form = new class() extends WPUM_Form {
			/**
			 * @param array $fields
			 * @param array $values
			 *
			 * @return bool|WP_Error
			 */
			public function check( $fields, $values ) {
				$this->fields = $fields;

				return $this->validate_fields( $values );
			}
		};

		$field = array_merge(
			array(
				'label'              => 'Photos',
				'type'               => 'file',
				'required'           => false,
				'allowed_mime_types' => 'jpg, png',
			),
			$field
		);

		return $form->check(
			array( 'register' => array( 'photos' => $field ) ),
			array( 'register' => array( 'photos' => $value ) )
		);
	}

	/**
	 * @param string $name
	 *
	 * @return array
	 */
	private function upload( $name ) {
		return array(
			'url'  => 'https://example.org/wp-content/uploads/wp-user-manager-uploads/' . $name,
			'path' => '/var/www/html/wp-content/uploads/wp-user-manager-uploads/' . $name,
		);
	}

	public function test_issue_621_multiple_files_of_allowed_types_pass() {
		$result = $this->validate_file_field(
			array( 'multiple' => true ),
			array( $this->upload( 'one.jpg' ), $this->upload( 'two.png' ) )
		);

		$this->assertTrue( $result );
	}

	public function test_issue_621_multiple_files_with_a_refused_type_return_an_error() {
		$result = $this->validate_file_field(
			array( 'multiple' => true ),
			array( $this->upload( 'one.jpg' ), $this->upload( 'notes.pdf' ) )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'validation-error', $result->get_error_code() );
		$this->assertStringContainsString( '(filetype pdf)', $result->get_error_message() );
		$this->assertStringContainsString( 'jpg, png', $result->get_error_message() );
		$this->assertStringNotContainsString( 'Array', $result->get_error_message() );
	}

	public function test_issue_621_multiple_files_with_the_current_file_added_are_checked() {
		$value        = array( $this->upload( 'one.jpg' ) );
		$value['url'] = 'https://example.org/wp-content/uploads/wp-user-manager-uploads/old.gif';

		$result = $this->validate_file_field( array( 'multiple' => true ), $value );

		$this->assertWPError( $result );
		$this->assertStringContainsString( '(filetype gif)', $result->get_error_message() );
	}

	public function test_single_file_of_an_allowed_type_passes() {
		$this->assertTrue( $this->validate_file_field( array(), $this->upload( 'photo.png?ver=2' ) ) );
	}

	public function test_single_file_of_a_refused_type_returns_an_error_listing_the_allowed_types() {
		$result = $this->validate_file_field( array(), $this->upload( 'notes.pdf' ) );

		$this->assertWPError( $result );
		$this->assertStringContainsString( 'jpg, png', $result->get_error_message() );
	}

	public function test_current_file_url_is_checked() {
		$this->assertTrue( $this->validate_file_field( array(), 'https://example.org/wp-content/uploads/photo.jpg' ) );

		$this->assertWPError( $this->validate_file_field( array(), 'https://example.org/wp-content/uploads/script.svg' ) );
	}
}
