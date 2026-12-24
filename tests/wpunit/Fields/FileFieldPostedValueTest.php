<?php
/**
 * The posted value of a file field: a new upload, or the file the form showed.
 *
 * The account form posts the file it showed as `current_<key>`. When the member also
 * uploads a file, the upload is the value.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class FileFieldPostedValueTest extends WPUMTestCase {

	/**
	 * @var array
	 */
	private $upload = array(
		'url'  => 'https://example.org/wp-content/uploads/wp-user-manager-uploads/new-cover.jpg',
		'path' => '/var/www/html/wp-content/uploads/wp-user-manager-uploads/new-cover.jpg',
	);

	public function tearDown(): void {
		$_POST = array();
		parent::tearDown();
	}

	/**
	 * A file field whose upload returns the given value, as if a file had been sent.
	 *
	 * @param array|string $upload
	 *
	 * @return WPUM_Field_File
	 */
	private function field( $upload ) {
		return new class( $upload ) extends WPUM_Field_File {
			/**
			 * @var array|string
			 */
			private $upload;

			/**
			 * @param array|string $upload
			 */
			public function __construct( $upload ) {
				parent::__construct();
				$this->upload = $upload;
			}

			/**
			 * @param string $field_key
			 * @param array  $field
			 *
			 * @return array|string
			 */
			protected function upload_file( $field_key, $field ) {
				return $this->upload;
			}
		};
	}

	public function test_new_upload_replaces_the_file_the_form_showed() {
		$_POST['current_user_cover'] = 'https://example.org/wp-content/uploads/wp-user-manager-uploads/old-cover.jpg';

		$this->assertSame( $this->upload, $this->field( $this->upload )->get_posted_field( 'user_cover', array() ) );
	}

	public function test_new_upload_keeps_its_own_url_whatever_is_posted() {
		$_POST['current_user_cover'] = 'not a url&a=b';

		$value = $this->field( $this->upload )->get_posted_field( 'user_cover', array() );

		$this->assertSame( $this->upload['url'], $value['url'] );
	}

	public function test_without_upload_the_value_is_the_file_the_form_showed() {
		$_POST['current_user_cover'] = 'https://example.org/wp-content/uploads/wp-user-manager-uploads/old-cover.jpg';

		$this->assertSame( $_POST['current_user_cover'], $this->field( '' )->get_posted_field( 'user_cover', array() ) );
	}

	public function test_without_upload_an_array_is_refused() {
		$_POST['current_user_cover'] = array( 'url' => 'https://example.org/a.jpg' );

		$this->assertSame( '', $this->field( '' )->get_posted_field( 'user_cover', array() ) );
	}

	public function test_multiple_uploads_are_the_value() {
		$uploads                     = array( $this->upload, $this->upload );
		$_POST['current_user_cover'] = 'https://example.org/wp-content/uploads/wp-user-manager-uploads/old-cover.jpg';

		$this->assertSame( $uploads, $this->field( $uploads )->get_posted_field( 'user_cover', array( 'multiple' => true ) ) );
	}
}
