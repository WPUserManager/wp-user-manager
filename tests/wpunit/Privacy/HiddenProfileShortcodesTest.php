<?php
/**
 * The profile card and recently registered shortcodes respect the
 * "Hide profile from guests" and "Hide profile from members" settings.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class HiddenProfileShortcodesTest extends WPUMTestCase {

	/**
	 * @var int
	 */
	protected $hidden_user_id;

	/**
	 * @var int
	 */
	protected $visible_user_id;

	public function _setUp() {
		parent::_setUp();

		$this->visible_user_id = self::factory()->user->create(
			array(
				'display_name'    => 'Visible Member',
				'user_registered' => '2026-01-01 00:00:00',
			)
		);
		$this->hidden_user_id  = self::factory()->user->create(
			array(
				'display_name'    => 'Hidden Member',
				'user_registered' => '2026-01-02 00:00:00',
			)
		);

		wp_set_current_user( 0 );
	}

	protected function hide_from( $setting ) {
		\WPUM\carbon_set_user_meta( $this->hidden_user_id, $setting, true );
	}

	public function test_profile_card_is_empty_for_a_profile_hidden_from_guests() {
		$this->hide_from( 'hide_profile_guests' );

		$this->assertSame( '', do_shortcode( '[wpum_profile_card user_id="' . $this->hidden_user_id . '"]' ) );
		$this->assertStringContainsString( 'Visible Member', do_shortcode( '[wpum_profile_card user_id="' . $this->visible_user_id . '"]' ) );
	}

	public function test_profile_card_is_empty_for_a_profile_hidden_from_members() {
		$this->hide_from( 'hide_profile_members' );
		wp_set_current_user( $this->visible_user_id );

		$this->assertSame( '', do_shortcode( '[wpum_profile_card user_id="' . $this->hidden_user_id . '"]' ) );
	}

	public function test_profile_card_shows_own_profile_and_to_administrators() {
		$this->hide_from( 'hide_profile_members' );

		wp_set_current_user( $this->hidden_user_id );
		$this->assertStringContainsString( 'Hidden Member', do_shortcode( '[wpum_profile_card user_id="' . $this->hidden_user_id . '"]' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringContainsString( 'Hidden Member', do_shortcode( '[wpum_profile_card user_id="' . $this->hidden_user_id . '"]' ) );
	}

	public function test_profile_card_is_empty_for_a_user_that_does_not_exist() {
		$this->assertSame( '', do_shortcode( '[wpum_profile_card user_id="999999"]' ) );
	}

	public function test_recently_registered_leaves_out_profiles_hidden_from_guests() {
		$this->hide_from( 'hide_profile_guests' );

		$html = do_shortcode( '[wpum_recently_registered amount="50"]' );

		$this->assertStringContainsString( 'Visible Member', $html );
		$this->assertStringNotContainsString( 'Hidden Member', $html );
	}

	public function test_recently_registered_leaves_out_profiles_hidden_from_members() {
		$this->hide_from( 'hide_profile_members' );
		wp_set_current_user( $this->visible_user_id );

		$html = do_shortcode( '[wpum_recently_registered amount="50"]' );

		$this->assertStringNotContainsString( 'Hidden Member', $html );
	}

	public function test_recently_registered_shows_hidden_profiles_to_administrators() {
		$this->hide_from( 'hide_profile_guests' );
		$this->hide_from( 'hide_profile_members' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertStringContainsString( 'Hidden Member', do_shortcode( '[wpum_recently_registered amount="50"]' ) );
	}

	public function test_profile_hidden_from_guests_only_still_shows_to_members() {
		$this->hide_from( 'hide_profile_guests' );
		wp_set_current_user( $this->visible_user_id );

		$this->assertStringContainsString( 'Hidden Member', do_shortcode( '[wpum_recently_registered amount="50"]' ) );
		$this->assertStringContainsString( 'Hidden Member', do_shortcode( '[wpum_profile_card user_id="' . $this->hidden_user_id . '"]' ) );
	}
}
