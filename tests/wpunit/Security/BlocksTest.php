<?php
/**
 * Block output and block restrictions from the wpum-blocks package.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class BlocksTest extends WPUMTestCase {

	/**
	 * @var string Output the block callback returns in these tests.
	 */
	protected $block_output = '';

	/**
	 * @var bool Whether the test shortcode ran.
	 */
	protected $shortcode_ran = false;

	public function setUp(): void {
		parent::setUp();

		add_shortcode( 'wpum_test_marker', array( $this, 'test_shortcode' ) );
		add_filter( 'wpum_blocks_block_callback', array( $this, 'block_callback' ) );

		$this->shortcode_ran = false;
		wp_set_current_user( 0 );
	}

	public function tearDown(): void {
		remove_shortcode( 'wpum_test_marker' );
		remove_filter( 'wpum_blocks_block_callback', array( $this, 'block_callback' ) );
		$_GET = array();
		unset( $GLOBALS['current_screen'], $GLOBALS['post'] );
		parent::tearDown();
	}

	public function test_shortcode() {
		$this->shortcode_ran = true;

		return 'SHORTCODE-RAN';
	}

	public function block_callback() {
		return function () {
			return $this->block_output;
		};
	}

	protected function render_login_block() {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'wpum/login-form' ) );

		return apply_filters( 'the_content', '<!-- wp:wpum/login-form /-->' );
	}

	public function test_shortcodes_in_block_output_are_not_run() {
		$this->block_output = '<p>[wpum_test_marker]</p>';

		$html = $this->render_login_block();

		$this->assertFalse( $this->shortcode_ran );
		$this->assertStringNotContainsString( 'SHORTCODE-RAN', $html );
		$this->assertStringContainsString( '&#091;wpum_test_marker&#093;', $html );
	}

	public function test_shortcodes_in_block_output_are_not_run_when_rendered_inside_a_shortcode() {
		$this->block_output = '<p>[wpum_test_marker]</p>';

		add_shortcode(
			'wpum_test_block_shortcode',
			function () {
				return do_blocks( '<!-- wp:wpum/login-form /-->' );
			}
		);

		$html = do_shortcode( do_shortcode( '[wpum_test_block_shortcode]' ) );

		remove_shortcode( 'wpum_test_block_shortcode' );

		$this->assertFalse( $this->shortcode_ran );
		$this->assertStringNotContainsString( 'SHORTCODE-RAN', $html );
		$this->assertStringContainsString( '&#091;wpum_test_marker&#093;', $html );
	}

	/**
	 * Bracket references from a profile field survive esc_html(), and the end of a
	 * do_shortcode() pass turns &#91; and &#93; back into brackets.
	 *
	 * @dataProvider bracket_references
	 *
	 * @param string $value Profile field value.
	 */
	public function test_bracket_references_in_block_output_are_not_run_when_rendered_inside_a_shortcode( $value ) {
		$this->block_output = '<p>' . esc_html( $value ) . '</p>';

		add_shortcode(
			'wpum_test_block_shortcode',
			function () {
				return do_blocks( '<!-- wp:wpum/login-form /-->' );
			}
		);

		$html = do_shortcode( do_shortcode( '[wpum_test_block_shortcode]' ) );

		remove_shortcode( 'wpum_test_block_shortcode' );

		$this->assertFalse( $this->shortcode_ran );
		$this->assertStringNotContainsString( 'SHORTCODE-RAN', $html );
		// unescape_invalid_shortcodes() turns exactly &#91; and &#93; back into brackets. Some
		// forms reach the output zero-padded, others already neutralised (&amp;lsqb;).
		$this->assertStringNotContainsString( '[', $html );
		$this->assertStringNotContainsString( '&#91;', $html );
		$this->assertStringNotContainsString( '&#93;', $html );
	}

	/**
	 * @return array
	 */
	public function bracket_references() {
		return array(
			'decimal'         => array( '&#91;wpum_test_marker&#93;' ),
			'decimal, padded' => array( '&#0091;wpum_test_marker&#00093;' ),
			'hex'             => array( '&#x5B;wpum_test_marker&#x5d;' ),
			'named'           => array( '&lsqb;wpum_test_marker&rbrack;' ),
		);
	}

	public function test_brackets_in_attributes_are_encoded() {
		$this->block_output = '<input type="text" name="field[]" value="[wpum_test_marker]">';

		$html = $this->render_login_block();

		$this->assertFalse( $this->shortcode_ran );
		$this->assertStringContainsString( 'name="field&#091;&#093;"', $html );
	}

	public function test_script_and_style_contents_are_unchanged() {
		$this->block_output = '<script>var list = [1, 2];</script><style>a[href] { color: red; }</style>';

		$html = $this->render_login_block();

		$this->assertStringContainsString( 'var list = [1, 2];', $html );
		$this->assertStringContainsString( 'a[href] { color: red; }', $html );
	}

	protected function logged_in_block() {
		return array(
			'blockName' => 'core/paragraph',
			'attrs'     => array(
				'wpum_restrict_type'         => 'wpum_restrict_type_state',
				'wpum_restrict_state'        => 'in',
				'wpum_restrict_show_message' => false,
			),
		);
	}

	public function test_editor_request_does_not_show_restricted_block_to_visitors() {
		$GLOBALS['post'] = get_post( self::factory()->post->create() );
		set_current_screen( 'post' );
		$_GET['action'] = 'edit';

		$blocks = \WPUM\WPUM_Blocks::get_instance();

		$this->assertSame( '', $blocks->maybe_restrict_content( 'Members only', $this->logged_in_block() ) );
	}

	public function test_editor_request_shows_restricted_block_to_users_who_can_edit() {
		$GLOBALS['post'] = get_post( self::factory()->post->create() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		set_current_screen( 'post' );
		$_GET['action'] = 'edit';

		$blocks = \WPUM\WPUM_Blocks::get_instance();

		$this->assertSame( 'Members only', $blocks->maybe_restrict_content( 'Members only', $this->logged_in_block() ) );
	}

	public function test_editor_request_does_not_show_role_restricted_block_to_subscribers() {
		$GLOBALS['post'] = get_post( self::factory()->post->create() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		set_current_screen( 'post' );
		$_GET['action'] = 'edit';

		$block = array(
			'blockName' => 'core/paragraph',
			'attrs'     => array(
				'wpum_restrict_type'         => 'wpum_restrict_type_role',
				'wpum_restrict_roles'        => array( 'editor' ),
				'wpum_restrict_show_message' => false,
			),
		);

		$blocks = \WPUM\WPUM_Blocks::get_instance();

		$this->assertSame( '', $blocks->maybe_restrict_content( 'Editors only', $block ) );
	}

	/**
	 * A post whose automatic excerpt would include restricted Group and Columns content.
	 *
	 * @param string $excerpt Hand-written excerpt.
	 *
	 * @return WP_Post
	 */
	protected function create_restricted_post( $excerpt = '' ) {
		$content = '<!-- wp:paragraph --><p>PUBLIC-TOP</p><!-- /wp:paragraph -->'
			. '<!-- wp:group {"wpum_restrict_state":"in","wpum_restrict_show_message":false} --><div class="wp-block-group"><!-- wp:paragraph --><p>SECRET-LOGGEDIN</p><!-- /wp:paragraph --></div><!-- /wp:group -->'
			. '<!-- wp:group {"wpum_restrict_type":"wpum_restrict_type_role","wpum_restrict_roles":["administrator"]} --><div class="wp-block-group"><!-- wp:paragraph --><p>SECRET-ADMIN</p><!-- /wp:paragraph --></div><!-- /wp:group -->'
			. '<!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>PUBLIC-COLUMN</p><!-- /wp:paragraph --></div><!-- /wp:column -->'
			. '<!-- wp:column {"wpum_restrict_state":"in"} --><div class="wp-block-column"><!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>SECRET-COLUMN</p><!-- /wp:paragraph --></div><!-- /wp:group --></div><!-- /wp:column --></div><!-- /wp:columns -->';

		return get_post(
			self::factory()->post->create(
				array(
					'post_content' => $content,
					'post_excerpt' => $excerpt,
					'post_status'  => 'publish',
				)
			)
		);
	}

	protected function assert_no_secrets( $text ) {
		$this->assertStringNotContainsString( 'SECRET-LOGGEDIN', $text );
		$this->assertStringNotContainsString( 'SECRET-ADMIN', $text );
		$this->assertStringNotContainsString( 'SECRET-COLUMN', $text );
	}

	public function test_automatic_excerpt_leaves_out_restricted_blocks_for_visitors() {
		$post = $this->create_restricted_post();

		$excerpt = get_the_excerpt( $post );

		$this->assert_no_secrets( $excerpt );
		$this->assertStringContainsString( 'PUBLIC-TOP', $excerpt );
		$this->assertStringContainsString( 'PUBLIC-COLUMN', $excerpt );
	}

	public function test_automatic_excerpt_leaves_out_role_restricted_blocks_for_subscribers() {
		$post = $this->create_restricted_post();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$excerpt = get_the_excerpt( $post );

		$this->assertStringContainsString( 'SECRET-LOGGEDIN', $excerpt );
		$this->assertStringContainsString( 'SECRET-COLUMN', $excerpt );
		$this->assertStringNotContainsString( 'SECRET-ADMIN', $excerpt );
	}

	public function test_automatic_excerpt_includes_blocks_the_user_can_see() {
		$post = $this->create_restricted_post();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$excerpt = get_the_excerpt( $post );

		$this->assertStringContainsString( 'SECRET-LOGGEDIN', $excerpt );
		$this->assertStringContainsString( 'SECRET-ADMIN', $excerpt );
		$this->assertStringContainsString( 'SECRET-COLUMN', $excerpt );
	}

	public function test_hand_written_excerpt_is_unchanged() {
		$post = $this->create_restricted_post( 'Written by the author' );

		$this->assertSame( 'Written by the author', get_the_excerpt( $post ) );
	}

	public function test_post_without_restrictions_keeps_core_excerpt() {
		$post = get_post(
			self::factory()->post->create(
				array(
					'post_content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>PLAIN-GROUP</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
					'post_excerpt' => '',
					'post_status'  => 'publish',
				)
			)
		);

		$this->assertStringContainsString( 'PLAIN-GROUP', get_the_excerpt( $post ) );
	}

	public function test_rest_api_excerpt_leaves_out_restricted_blocks_for_visitors() {
		$post = $this->create_restricted_post();

		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $post->ID ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assert_no_secrets( $data['excerpt']['rendered'] );
		$this->assert_no_secrets( $data['content']['rendered'] );
		$this->assertStringContainsString( 'PUBLIC-TOP', $data['excerpt']['rendered'] );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts' ) );
		foreach ( $response->get_data() as $item ) {
			$this->assert_no_secrets( $item['excerpt']['rendered'] );
		}
	}

	public function test_feed_excerpt_leaves_out_restricted_blocks_for_visitors() {
		$GLOBALS['post'] = $this->create_restricted_post();
		setup_postdata( $GLOBALS['post'] );

		ob_start();
		the_excerpt_rss();
		$feed = ob_get_clean();

		$this->assert_no_secrets( $feed );
		$this->assertStringContainsString( 'PUBLIC-TOP', $feed );
	}

	/**
	 * Groups whose restriction type is saved as the user state type, as the editor
	 * does once the type has been changed and changed back.
	 *
	 * @return WP_Post
	 */
	protected function create_state_type_post() {
		$content = '<!-- wp:paragraph --><p>PUBLIC-TOP</p><!-- /wp:paragraph -->'
			. '<!-- wp:group {"wpum_restrict_type":"wpum_restrict_type_state","wpum_restrict_state":"in","wpum_restrict_show_message":false} --><div class="wp-block-group"><!-- wp:paragraph --><p>STATE-LOGGEDIN</p><!-- /wp:paragraph --></div><!-- /wp:group -->'
			. '<!-- wp:group {"wpum_restrict_type":"wpum_restrict_type_state","wpum_restrict_state":"out","wpum_restrict_show_message":false} --><div class="wp-block-group"><!-- wp:paragraph --><p>STATE-LOGGEDOUT</p><!-- /wp:paragraph --></div><!-- /wp:group -->'
			. '<!-- wp:group {"wpum_restrict_type":"wpum_restrict_type_state"} --><div class="wp-block-group"><!-- wp:paragraph --><p>STATE-NONE</p><!-- /wp:paragraph --></div><!-- /wp:group -->'
			. '<!-- wp:group {"wpum_restrict_type":"wpum_restrict_type_state","wpum_restrict_state":""} --><div class="wp-block-group"><!-- wp:paragraph --><p>STATE-ALL</p><!-- /wp:paragraph --></div><!-- /wp:group -->';

		return get_post(
			self::factory()->post->create(
				array(
					'post_content' => $content,
					'post_excerpt' => '',
					'post_status'  => 'publish',
				)
			)
		);
	}

	public function test_saved_state_type_shows_members_only_group_to_members() {
		$post = $this->create_state_type_post();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$excerpt = get_the_excerpt( $post );
		$content = apply_filters( 'the_content', $post->post_content );

		$this->assertStringContainsString( 'STATE-LOGGEDIN', $excerpt );
		$this->assertStringContainsString( 'STATE-LOGGEDIN', $content );
		$this->assertStringNotContainsString( 'STATE-LOGGEDOUT', $excerpt );
		$this->assertStringNotContainsString( 'STATE-LOGGEDOUT', $content );
	}

	public function test_saved_state_type_shows_logged_out_group_to_visitors() {
		$post = $this->create_state_type_post();

		$excerpt = get_the_excerpt( $post );
		$content = apply_filters( 'the_content', $post->post_content );

		$this->assertStringContainsString( 'STATE-LOGGEDOUT', $excerpt );
		$this->assertStringContainsString( 'STATE-LOGGEDOUT', $content );
		$this->assertStringNotContainsString( 'STATE-LOGGEDIN', $excerpt );
		$this->assertStringNotContainsString( 'STATE-LOGGEDIN', $content );
	}

	public function test_saved_state_type_without_a_state_shows_group_to_everyone() {
		$post = $this->create_state_type_post();

		foreach ( array( 0, self::factory()->user->create( array( 'role' => 'subscriber' ) ) ) as $user_id ) {
			wp_set_current_user( $user_id );

			$excerpt = get_the_excerpt( $post );
			$content = apply_filters( 'the_content', $post->post_content );

			$this->assertStringContainsString( 'STATE-NONE', $excerpt );
			$this->assertStringContainsString( 'STATE-ALL', $excerpt );
			$this->assertStringContainsString( 'STATE-NONE', $content );
			$this->assertStringContainsString( 'STATE-ALL', $content );
		}
	}

	public function test_saved_state_type_without_a_state_stays_in_rest_api_excerpt() {
		$post = $this->create_state_type_post();

		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $post->ID ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( 'STATE-NONE', $data['content']['rendered'] );
		$this->assertStringContainsString( 'PUBLIC-TOP', $data['excerpt']['rendered'] );
		$this->assertStringContainsString( 'STATE-NONE', $data['excerpt']['rendered'] );
		$this->assertStringNotContainsString( 'STATE-LOGGEDIN', $data['excerpt']['rendered'] );
	}
}
