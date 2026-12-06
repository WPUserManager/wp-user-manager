<?php
/**
 * Restricted Elementor widgets: rendering, the plain text copy Elementor saves
 * to post_content, and the clean-up of copies saved before.
 *
 * Elementor isn't installed in the test environment, so widgets are stand-ins
 * with the one method the restriction filter uses.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class ElementorRestrictedWidgetTest extends WPUMTestCase {

	/**
	 * @var WPUM_Elementor_Loader
	 */
	protected $loader;

	public function _setUp() {
		parent::_setUp();

		$this->loader = WPUM_Elementor_Loader::get_instance();
		$this->loader->end_document_save();
		wp_set_current_user( 0 );
	}

	public function _tearDown() {
		$this->loader->end_document_save();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		unset( $GLOBALS['current_screen'] );
		$_GET = array();
		parent::_tearDown();
	}

	protected function widget( array $settings ) {
		return new class( $settings ) {
			private $settings;

			public function __construct( $settings ) {
				$this->settings = array_merge(
					array(
						'wpum_restrict_type'  => 'wpum_restrict_type_state',
						'wpum_restrict_state' => '',
					),
					$settings
				);
			}

			public function get_settings() {
				return $this->settings;
			}
		};
	}

	protected function render( array $settings ) {
		return $this->loader->wpum_restrict_widget_content( 'Widget content', $this->widget( $settings ) );
	}

	public function test_saved_plain_text_leaves_out_restricted_widgets() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'wp_doing_ajax', '__return_true' );
		set_current_screen( 'dashboard' );

		do_action( 'elementor/document/before_save', null, array() );

		$this->assertSame( '', $this->render( array( 'wpum_restrict_state' => 'in' ) ) );
		$this->assertSame( '', $this->render( array( 'wpum_restrict_type' => 'wpum_restrict_type_role', 'wpum_restrict_roles' => array( 'administrator' ) ) ) );
		$this->assertSame( 'Widget content', $this->render( array() ) );

		do_action( 'elementor/document/after_save', null, array() );

		$this->assertSame( 'Widget content', $this->render( array( 'wpum_restrict_state' => 'in' ) ) );
	}

	public function test_ajax_request_does_not_show_restricted_widgets_to_visitors() {
		add_filter( 'wp_doing_ajax', '__return_true' );
		set_current_screen( 'dashboard' );

		$this->assertSame( '', $this->render( array( 'wpum_restrict_state' => 'in' ) ) );
	}

	public function test_ajax_request_does_not_show_role_restricted_widgets_to_subscribers() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		add_filter( 'wp_doing_ajax', '__return_true' );
		set_current_screen( 'dashboard' );

		$this->assertSame( '', $this->render( array( 'wpum_restrict_type' => 'wpum_restrict_type_role', 'wpum_restrict_roles' => array( 'editor' ) ) ) );
	}

	public function test_editor_requests_show_restricted_widgets_to_users_who_can_edit() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		set_current_screen( 'post' );
		$_GET['action'] = 'elementor';

		$this->assertSame( 'Widget content', $this->render( array( 'wpum_restrict_type' => 'wpum_restrict_type_role', 'wpum_restrict_roles' => array( 'administrator' ) ) ) );
	}

	public function test_editor_requests_do_not_show_restricted_widgets_to_visitors() {
		set_current_screen( 'post' );
		$_GET['action'] = 'elementor';

		$this->assertSame( '', $this->render( array( 'wpum_restrict_state' => 'in' ) ) );
	}

	/**
	 * A loader whose plain text is rendered from one restricted and one open
	 * widget, through the real restriction filter.
	 */
	protected function cleanup_loader() {
		$test = $this;

		return new class( $test ) extends WPUM_Elementor_Loader {
			private $test;

			public function __construct( $test ) {
				$this->test = $test;
			}

			protected function get_plain_text( $post_id ) {
				$restricted = $this->test->make_widget( array( 'wpum_restrict_state' => 'in' ) );
				$open       = $this->test->make_widget( array() );

				return trim( $this->wpum_restrict_widget_content( 'Members text', $restricted ) . ' ' . $this->wpum_restrict_widget_content( 'Public text', $open ) );
			}
		};
	}

	public function make_widget( array $settings ) {
		return $this->widget( $settings );
	}

	protected function elementor_post( $content, $data, $mode = 'builder' ) {
		$post_id = self::factory()->post->create( array(
			'post_content'  => $content,
			'post_modified' => '2026-01-01 00:00:00',
		) );
		update_post_meta( $post_id, '_elementor_data', $data );
		update_post_meta( $post_id, '_elementor_edit_mode', $mode );

		return $post_id;
	}

	public function test_clean_up_rewrites_plain_text_of_posts_with_restricted_widgets() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$restricted = $this->elementor_post( 'Members text Public text', '[{"settings":{"wpum_restrict_state":"in"}}]' );
		$open       = $this->elementor_post( 'Unchanged', '[{"settings":{"title":"Hello"}}]' );
		$classic    = $this->elementor_post( 'Classic content', '[{"settings":{"wpum_restrict_state":"in"}}]', '' );
		$modified   = get_post_field( 'post_modified', $restricted );

		$this->assertTrue( $this->cleanup_loader()->clean_up_plain_text() );

		clean_post_cache( $restricted );
		$this->assertSame( 'Public text', get_post_field( 'post_content', $restricted ) );
		$this->assertSame( $modified, get_post_field( 'post_modified', $restricted ) );
		$this->assertSame( 'Unchanged', get_post_field( 'post_content', $open ) );
		$this->assertSame( 'Classic content', get_post_field( 'post_content', $classic ) );
	}

	public function test_clean_up_runs_in_batches() {
		$first  = $this->elementor_post( 'Members text Public text', '[{"settings":{"wpum_restrict_type":"wpum_restrict_type_role"}}]' );
		$second = $this->elementor_post( 'Members text Public text', '[{"settings":{"wpum_restrict_users":["1"]}}]' );
		$loader = $this->cleanup_loader();

		$this->assertSame( $first, $loader->clean_up_plain_text( $first - 1, 1 ) );
		$this->assertSame( $second, $loader->clean_up_plain_text( $first, 1 ) );
		$this->assertTrue( $loader->clean_up_plain_text( $second, 1 ) );

		clean_post_cache( $second );
		$this->assertSame( 'Public text', get_post_field( 'post_content', $second ) );
	}

	/**
	 * A clean-up loader whose plain text fails for one post, by throwing or by
	 * returning null, until fail_on is cleared.
	 *
	 * @param string $failure "throw" or "null".
	 */
	protected function failing_cleanup_loader( $failure ) {
		$test = $this;

		return new class( $test, $failure ) extends WPUM_Elementor_Loader {
			public $fail_on = 0;
			private $test;
			private $failure;

			public function __construct( $test, $failure ) {
				$this->test    = $test;
				$this->failure = $failure;
			}

			protected function get_plain_text( $post_id ) {
				if ( $post_id === $this->fail_on ) {
					if ( 'throw' === $this->failure ) {
						throw new RuntimeException( 'Render failed' );
					}

					return null;
				}

				return $this->wpum_restrict_widget_content( 'Members text', $this->test->make_widget( array( 'wpum_restrict_state' => 'in' ) ) ) . 'Public text';
			}
		};
	}

	public function failures() {
		return array(
			'throws'       => array( 'throw' ),
			'returns null' => array( 'null' ),
		);
	}

	/**
	 * @dataProvider failures
	 *
	 * @param string $failure How the plain text fails.
	 */
	public function test_clean_up_stops_before_a_post_that_fails_and_retries_it( $failure ) {
		$first  = $this->elementor_post( 'Members text Public text', '[{"settings":{"wpum_restrict_state":"in"}}]' );
		$failed = $this->elementor_post( 'Members text Public text', '[{"settings":{"wpum_restrict_state":"in"}}]' );
		$third  = $this->elementor_post( 'Members text Public text', '[{"settings":{"wpum_restrict_state":"in"}}]' );
		$loader = $this->failing_cleanup_loader( $failure );

		$loader->fail_on = $failed;

		$this->assertSame( $first, $loader->clean_up_plain_text( $first - 1 ) );

		clean_post_cache( $first );
		$this->assertSame( 'Public text', get_post_field( 'post_content', $first ) );
		$this->assertSame( 'Members text Public text', get_post_field( 'post_content', $failed ) );
		$this->assertSame( 'Members text Public text', get_post_field( 'post_content', $third ) );

		// A failure on the first post of a batch makes no progress.
		$this->assertSame( $first, $loader->clean_up_plain_text( $first ) );

		$loader->fail_on = 0;

		$this->assertTrue( $loader->clean_up_plain_text( $first ) );

		clean_post_cache( $failed );
		clean_post_cache( $third );
		$this->assertSame( 'Public text', get_post_field( 'post_content', $failed ) );
		$this->assertSame( 'Public text', get_post_field( 'post_content', $third ) );
	}

	public function test_clean_up_skips_a_post_that_keeps_failing_after_three_attempts() {
		$first  = $this->elementor_post( 'Members text Public text', '[{"settings":{"wpum_restrict_state":"in"}}]' );
		$failed = $this->elementor_post( 'Members text Public text', '[{"settings":{"wpum_restrict_state":"in"}}]' );
		$third  = $this->elementor_post( 'Members text Public text', '[{"settings":{"wpum_restrict_state":"in"}}]' );
		$loader = $this->failing_cleanup_loader( 'throw' );

		$loader->fail_on = $failed;

		// Two failed attempts: the clean-up stops before the failing post each time.
		$this->assertSame( $first, $loader->clean_up_plain_text( $first - 1 ) );
		$this->assertSame( $first, $loader->clean_up_plain_text( $first ) );

		// The third failure skips it, and the posts after it are done.
		$this->assertTrue( $loader->clean_up_plain_text( $first ) );

		clean_post_cache( $failed );
		clean_post_cache( $third );
		$this->assertSame( 'Members text Public text', get_post_field( 'post_content', $failed ) );
		$this->assertSame( 'Public text', get_post_field( 'post_content', $third ) );
		$this->assertFalse( get_option( WPUM_Elementor_Loader::CLEANUP_FAILURES_OPTION ) );
	}

	public function test_clean_up_stops_before_a_post_that_fails_to_save_and_retries_it() {
		global $wpdb;

		$first  = $this->elementor_post( 'Members text Public text', '[{"settings":{"wpum_restrict_state":"in"}}]' );
		$failed = $this->elementor_post( 'Members text Public text', '[{"settings":{"wpum_restrict_state":"in"}}]' );
		$loader = $this->failing_cleanup_loader( 'throw' );

		$break_update = function ( $query ) use ( $wpdb, $failed ) {
			if ( 0 === strpos( $query, "UPDATE `{$wpdb->posts}`" ) && false !== strpos( $query, "`ID` = {$failed}" ) ) {
				return "UPDATE `{$wpdb->posts}` SET `wpum_no_such_column` = 1 WHERE `ID` = {$failed}";
			}

			return $query;
		};

		add_filter( 'query', $break_update );
		$suppress = $wpdb->suppress_errors( true );

		$result = $loader->clean_up_plain_text( $first - 1 );

		$wpdb->suppress_errors( $suppress );
		remove_filter( 'query', $break_update );

		$this->assertSame( $first, $result );

		clean_post_cache( $failed );
		$this->assertSame( 'Members text Public text', get_post_field( 'post_content', $failed ) );

		$this->assertTrue( $loader->clean_up_plain_text( $first ) );

		clean_post_cache( $failed );
		$this->assertSame( 'Public text', get_post_field( 'post_content', $failed ) );
	}

	public function test_plain_text_puts_the_dynamic_tags_parsing_mode_back_when_rendering_throws() {
		$dynamic_tags = new class() {
			public $mode  = 'render';
			public $modes = array();

			public function get_parsing_mode() {
				return $this->mode;
			}

			public function set_parsing_mode( $mode ) {
				$this->mode    = $mode;
				$this->modes[] = $mode;
			}
		};

		$elementor = (object) array(
			'dynamic_tags' => $dynamic_tags,
			'db'           => new class() {
				public function get_plain_text( $post_id ) {
					throw new RuntimeException( 'Render failed for ' . $post_id );
				}
			},
		);

		$loader = new class() extends WPUM_Elementor_Loader {
			public function __construct() {
			}

			public function plain_text_for_test( $elementor, $post_id ) {
				return $this->build_plain_text( $elementor, $post_id );
			}
		};

		try {
			$loader->plain_text_for_test( $elementor, 7 );
			$this->fail( 'The render exception should reach the caller.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'Render failed for 7', $e->getMessage() );
		}

		$this->assertSame( 'render', $dynamic_tags->mode );
		$this->assertSame( array( 'remove', 'render' ), $dynamic_tags->modes );
	}
}
