<?php
/**
 * The 2.10.14 upgrade removes stored cover and avatar URLs that hold `&`.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class ProfileFileUrlUpgradeTest extends WPUMTestCase {

	private function run_upgrade() {
		$upgrade = new ReflectionMethod( 'WPUM_Plugin_Updates', 'upgrade_v2_10_14' );
		$upgrade->setAccessible( true );
		$upgrade->invoke( ( new ReflectionClass( 'WPUM_Plugin_Updates' ) )->newInstanceWithoutConstructor() );
	}

	public function test_removes_urls_holding_an_ampersand() {
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'user_cover', 'x y&a=b' );
		update_user_meta( $user_id, 'current_user_avatar', 'http://x%20y&a=b' );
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

	public function test_leaves_other_meta_alone() {
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'description', 'Tom & Jerry' );

		$this->run_upgrade();

		$this->assertSame( 'Tom & Jerry', get_user_meta( $user_id, 'description', true ) );
	}

	public function test_runs_when_upgrading_from_an_earlier_version() {
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'user_cover', 'x&a=b' );
		update_option( 'wpum_version', '2.10.12' );

		// wp-browser's Ajax test case defines DOING_AJAX for the rest of the run.
		add_filter( 'wp_doing_ajax', '__return_false' );
		( new ReflectionClass( 'WPUM_Plugin_Updates' ) )->newInstanceWithoutConstructor()->maybe_perform_minor_upgrades();

		remove_filter( 'wp_doing_ajax', '__return_false' );

		$this->assertSame( '', get_user_meta( $user_id, 'user_cover', true ) );
	}
}
