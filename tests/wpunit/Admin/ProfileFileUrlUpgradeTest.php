<?php
/**
 * The 2.10.14 upgrade removes stored cover and avatar values that add a `rest_route`
 * argument, and keeps real image URLs, query arguments and all.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class ProfileFileUrlUpgradeTest extends WPUMTestCase {

	private function run_upgrade() {
		$upgrade = new ReflectionMethod( 'WPUM_Plugin_Updates', 'upgrade_v2_10_14' );
		$upgrade->setAccessible( true );
		$upgrade->invoke( ( new ReflectionClass( 'WPUM_Plugin_Updates' ) )->newInstanceWithoutConstructor() );
	}

	public function test_removes_values_adding_a_rest_route() {
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'user_cover', 'x y&rest_route=/a' );
		update_user_meta( $user_id, 'current_user_avatar', 'http://x%20y&rest_route=/a' );
		update_user_meta( $user_id, '_user_cover_path', '/uploads/wp-user-manager-uploads/cover.jpg' );

		$this->run_upgrade();

		$this->assertSame( '', get_user_meta( $user_id, 'user_cover', true ) );
		$this->assertSame( '', get_user_meta( $user_id, 'current_user_avatar', true ) );
		$this->assertSame( '/uploads/wp-user-manager-uploads/cover.jpg', get_user_meta( $user_id, '_user_cover_path', true ) );
	}

	public function test_keeps_file_urls() {
		$user_id = self::factory()->user->create();
		$cover   = 'https://example.org/wp-content/uploads/wp-user-manager-uploads/cover.jpg';
		$avatar  = 'https://example.org/wp-content/uploads/wp-user-manager-uploads/avatar.jpg';
		update_user_meta( $user_id, 'user_cover', $cover );
		update_user_meta( $user_id, 'current_user_avatar', $avatar );

		$this->run_upgrade();

		$this->assertSame( $cover, get_user_meta( $user_id, 'user_cover', true ) );
		$this->assertSame( $avatar, get_user_meta( $user_id, 'current_user_avatar', true ) );
	}

	/**
	 * @dataProvider rest_route_spellings
	 */
	public function test_removes_every_spelling_php_reads_as_rest_route( $value ) {
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'user_cover', $value );

		$this->run_upgrade();

		$this->assertSame( '', get_user_meta( $user_id, 'user_cover', true ) );
	}

	public function rest_route_spellings() {
		return array(
			'encoded underscore' => array( 'x&rest%5Froute=/a' ),
			'dot'                => array( 'x&rest.route=/a' ),
			'plus'               => array( 'x&rest+route=/a' ),
			'bracket'            => array( 'x&rest[route=/a' ),
			'tab in the key'     => array( "x&rest_rou\tte=/a" ),
			'line break'         => array( "x&rest_\r\nroute=/a" ),
			'semicolon'          => array( 'x;rest_route=/a' ),
			'leading space'      => array( 'x&+rest_route=/a' ),
			'encoded ampersand'  => array( 'x&amp;rest_route=/a' ),
			'first argument'     => array( 'http://x/?rest_route=/a&b=c' ),
		);
	}

	public function test_keeps_image_urls_with_query_arguments() {
		$user_id = self::factory()->user->create();
		$cover   = 'https://bucket.s3.amazonaws.com/cover.jpg?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Signature=abc';
		$avatar  = 'https://cdn.example.org/avatar.jpg?w=96&h=96';
		update_user_meta( $user_id, 'user_cover', $cover );
		update_user_meta( $user_id, 'current_user_avatar', $avatar );

		$this->run_upgrade();

		$this->assertSame( $cover, get_user_meta( $user_id, 'user_cover', true ) );
		$this->assertSame( $avatar, get_user_meta( $user_id, 'current_user_avatar', true ) );
	}

	public function test_keeps_an_image_named_like_a_rest_route() {
		$user_id = self::factory()->user->create();
		$avatar  = 'https://cdn.example.org/forest_route.jpg?w=96&h=96&file=rest_route.jpg';
		update_user_meta( $user_id, 'current_user_avatar', $avatar );

		$this->run_upgrade();

		$this->assertSame( $avatar, get_user_meta( $user_id, 'current_user_avatar', true ) );
	}

	public function test_leaves_other_meta_alone() {
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'description', 'Tom & Jerry&rest_route=/a' );

		$this->run_upgrade();

		$this->assertSame( 'Tom & Jerry&rest_route=/a', get_user_meta( $user_id, 'description', true ) );
	}

	/**
	 * @dataProvider earlier_versions
	 */
	public function test_runs_when_upgrading_from_an_earlier_version( $version ) {
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'user_cover', 'x&rest_route=/a' );
		update_option( 'wpum_version', $version );

		// wp-browser's Ajax test case defines DOING_AJAX for the rest of the run.
		add_filter( 'wp_doing_ajax', '__return_false' );
		( new ReflectionClass( 'WPUM_Plugin_Updates' ) )->newInstanceWithoutConstructor()->maybe_perform_minor_upgrades();

		remove_filter( 'wp_doing_ajax', '__return_false' );

		$this->assertSame( '', get_user_meta( $user_id, 'user_cover', true ) );
	}

	public function earlier_versions() {
		return array(
			'before the upgrade came in'    => array( '2.10.12' ),
			'after it, when it was skipped' => array( '2.10.15' ),
		);
	}
}
