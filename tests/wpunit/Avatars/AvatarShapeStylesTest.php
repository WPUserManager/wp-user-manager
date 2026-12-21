<?php
/**
 * Custom avatars are cropped to a square in wp-admin and the admin bar (#627).
 *
 * A custom avatar is the uploaded image as-is, which can be any shape. WordPress
 * assumes avatars are square, so without these styles the admin bar shows a
 * landscape avatar as a flattened oval and Users > Profile squashes it.
 *
 * @see https://github.com/WPUserManager/wp-user-manager/issues/627
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class AvatarShapeStylesTest extends WPUMTestCase {

	/**
	 * @var WPUM_Avatars
	 */
	protected $avatars;

	public function _setUp() {
		parent::_setUp();

		global $wpum_options;
		if ( ! is_array( $wpum_options ) ) {
			$wpum_options = array();
		}
		$wpum_options['custom_avatars'] = true;

		$this->avatars = new WPUM_Avatars();

		wp_deregister_style( 'wpum-avatars' );
	}

	public function _tearDown() {
		remove_all_filters( 'get_avatar_url' );
		remove_action( 'admin_enqueue_scripts', array( $this->avatars, 'enqueue_avatar_styles' ) );
		remove_action( 'wp_enqueue_scripts', array( $this->avatars, 'enqueue_avatar_styles' ) );
		remove_all_filters( 'show_admin_bar' );
		wp_deregister_style( 'wpum-avatars' );
		set_current_screen( 'front' );

		global $wpum_options;
		if ( is_array( $wpum_options ) ) {
			unset( $wpum_options['custom_avatars'] );
		}

		parent::_tearDown();
	}

	/**
	 * The inline CSS attached to the wpum-avatars handle.
	 *
	 * @return string
	 */
	protected function inline_css() {
		return implode( ' ', (array) wp_styles()->get_data( 'wpum-avatars', 'after' ) );
	}

	public function test_styles_hooked_in_admin_and_front_end() {
		$this->assertSame( 10, has_action( 'admin_enqueue_scripts', array( $this->avatars, 'enqueue_avatar_styles' ) ) );
		$this->assertSame( 10, has_action( 'wp_enqueue_scripts', array( $this->avatars, 'enqueue_avatar_styles' ) ) );
	}

	public function test_admin_crops_every_avatar_and_squares_the_admin_bar_avatar() {
		set_current_screen( 'profile' );

		$this->avatars->enqueue_avatar_styles();

		$this->assertTrue( wp_style_is( 'wpum-avatars', 'enqueued' ) );
		$css = $this->inline_css();
		$this->assertStringContainsString( 'img.avatar { object-fit: cover; }', $css );
		$this->assertStringContainsString( '#wp-admin-bar-my-account.with-avatar > a img', $css );
		$this->assertStringContainsString( 'aspect-ratio: 1 / 1', $css );
	}

	public function test_front_end_only_touches_the_admin_bar() {
		add_filter( 'show_admin_bar', '__return_true' );

		$this->avatars->enqueue_avatar_styles();

		$this->assertTrue( wp_style_is( 'wpum-avatars', 'enqueued' ) );
		$css = $this->inline_css();
		$this->assertStringContainsString( '#wpadminbar img.avatar { object-fit: cover; }', $css );
		$this->assertStringContainsString( 'aspect-ratio: 1 / 1', $css );

		// No unscoped rule that could change avatars in the theme.
		$this->assertDoesNotMatchRegularExpression( '/(^|[},]\s*)img\.avatar/', $css );
	}

	public function test_front_end_without_admin_bar_loads_nothing() {
		add_filter( 'show_admin_bar', '__return_false' );

		$this->avatars->enqueue_avatar_styles();

		$this->assertFalse( wp_style_is( 'wpum-avatars', 'enqueued' ) );
	}

	public function test_not_hooked_when_custom_avatars_disabled() {
		global $wpum_options;
		$wpum_options['custom_avatars'] = false;

		$avatars = new WPUM_Avatars();

		$this->assertFalse( has_action( 'admin_enqueue_scripts', array( $avatars, 'enqueue_avatar_styles' ) ) );
		$this->assertFalse( has_action( 'wp_enqueue_scripts', array( $avatars, 'enqueue_avatar_styles' ) ) );
	}
}
