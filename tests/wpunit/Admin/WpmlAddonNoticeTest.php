<?php
/**
 * Tests for the notice pointing WPML sites to the WPML add-on.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class WpmlAddonNoticeTest extends WPUMTestCase {

	/**
	 * Whether the test double reports WPML as active.
	 *
	 * @var bool
	 */
	public $wpml_active = true;

	/**
	 * Whether the test double reports the add-on as active.
	 *
	 * @var bool
	 */
	public $addon_active = false;

	/**
	 * Whether the test double reports String Translation and Translation Management as active.
	 *
	 * @var bool
	 */
	public $requirements_met = true;

	public function _setUp() {
		parent::_setUp();

		require_once WPUM_PLUGIN_DIR . 'includes/admin/class-wpum-addon-wpml.php';

		$this->wpml_active      = true;
		$this->addon_active     = false;
		$this->requirements_met = true;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET['page'] = 'wpum-settings';

		$this->clear_registered_notices();
		delete_option( 'tdp_dismissed_notices' );
		wp_cache_delete( 'plugins', 'plugins' );
	}

	public function _tearDown() {
		unset( $_GET['page'] );
		remove_all_filters( 'wpum_show_wpml_addon_notice' );
		remove_all_filters( 'wp_doing_ajax' );
		$this->clear_registered_notices();
		delete_option( 'tdp_dismissed_notices' );
		wp_cache_delete( 'plugins', 'plugins' );

		parent::_tearDown();
	}

	/**
	 * The notice class with WPML and the add-on detection under the test's control.
	 *
	 * @return WPUM_Addon_WPML
	 */
	private function notice() {
		$test = $this;

		return new class( $test ) extends WPUM_Addon_WPML {
			private $test;

			public function __construct( $test ) {
				$this->test = $test;
			}

			public function is_wpml_active() {
				return $this->test->wpml_active;
			}

			public function is_addon_active() {
				return $this->test->addon_active;
			}

			public function has_wpml_requirements() {
				return $this->test->requirements_met;
			}
		};
	}

	/**
	 * The notices library is a singleton, so empty its list between tests.
	 */
	private function clear_registered_notices() {
		$property = new ReflectionProperty( get_class( WPUM()->notices ), 'notices' );
		$property->setAccessible( true );
		$property->setValue( WPUM()->notices, array() );
	}

	/**
	 * Pretend these plugins are installed, through the cache get_plugins() reads first.
	 *
	 * @param array $plugins Plugin basenames.
	 */
	private function set_installed_plugins( $plugins ) {
		$list = array();
		foreach ( $plugins as $plugin ) {
			$list[ $plugin ] = array( 'Name' => $plugin );
		}
		wp_cache_set( 'plugins', array( '' => $list ), 'plugins' );
	}

	public function test_shows_when_wpml_is_active_without_the_addon() {
		$this->assertTrue( $this->notice()->should_show() );
	}

	public function test_hidden_when_wpml_is_not_active() {
		$this->wpml_active = false;

		$this->assertFalse( $this->notice()->should_show() );
	}

	public function test_hidden_when_the_addon_is_active() {
		$this->addon_active = true;

		$this->assertFalse( $this->notice()->should_show() );
	}

	public function test_hidden_from_users_who_cannot_manage_options() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertFalse( $this->notice()->should_show() );
	}

	public function test_hidden_outside_wpum_screens() {
		$_GET['page'] = 'sitepress-multilingual-cms/menu/languages.php';
		$this->assertFalse( $this->notice()->should_show() );

		unset( $_GET['page'] );
		$this->assertFalse( $this->notice()->should_show() );
	}

	public function test_shows_on_other_wpum_screens() {
		$_GET['page'] = 'wpum-custom-fields';

		$this->assertTrue( $this->notice()->should_show() );
	}

	public function test_filter_can_turn_it_off() {
		add_filter( 'wpum_show_wpml_addon_notice', '__return_false' );

		$this->assertFalse( $this->notice()->should_show() );
	}

	public function test_links_to_the_addon_page_when_not_installed() {
		$this->set_installed_plugins( array( 'wp-user-manager/wp-user-manager.php' ) );

		$message = $this->notice()->get_message();

		$this->assertStringContainsString( 'WP User Manager WPML add-on', $message );
		$this->assertStringContainsString( 'https://wpusermanager.com/addons/wpml/', $message );
	}

	public function test_asks_to_activate_when_installed_but_inactive() {
		$this->set_installed_plugins( array( 'wp-user-manager/wp-user-manager.php', 'wpum-wpml/wpum-wpml.php' ) );

		$message = $this->notice()->get_message();

		$this->assertStringContainsString( 'activate the WP User Manager WPML add-on', $message );
		$this->assertStringContainsString( admin_url( 'plugins.php' ), $message );
		$this->assertStringNotContainsString( 'wpusermanager.com/addons/wpml', $message );
	}

	public function test_no_requirements_sentence_when_string_and_translation_management_are_active() {
		$this->set_installed_plugins( array( 'wp-user-manager/wp-user-manager.php' ) );

		$this->assertStringNotContainsString( 'String Translation', $this->notice()->get_message() );
	}

	public function test_names_missing_wpml_plugins_the_addon_needs() {
		$this->requirements_met = false;

		$this->set_installed_plugins( array( 'wp-user-manager/wp-user-manager.php' ) );
		$this->assertStringContainsString( 'WPML String Translation and WPML Translation Management', $this->notice()->get_message() );

		$this->set_installed_plugins( array( 'wp-user-manager/wp-user-manager.php', 'wpum-wpml/wpum-wpml.php' ) );
		$this->assertStringContainsString( 'WPML String Translation and WPML Translation Management', $this->notice()->get_message() );
	}

	public function test_registers_a_dismissible_notice() {
		$this->notice()->register_notice();

		$notice = WPUM()->notices->get_notice( WPUM_Addon_WPML::NOTICE_ID );

		$this->assertIsArray( $notice );
		$this->assertTrue( $notice['dismissible'] );
		$this->assertSame( 'manage_options', $notice['cap'] );
	}

	public function test_registers_nothing_when_the_addon_is_active() {
		$this->addon_active = true;

		$this->notice()->register_notice();

		$this->assertFalse( WPUM()->notices->get_notice( WPUM_Addon_WPML::NOTICE_ID ) );
	}

	public function test_registered_on_the_ajax_dismiss_request() {
		unset( $_GET['page'] );
		add_filter( 'wp_doing_ajax', '__return_true' );
		$_REQUEST['action'] = 'tdp_dismiss_notice';

		$this->notice()->register_notice();

		$this->assertIsArray( WPUM()->notices->get_notice( WPUM_Addon_WPML::NOTICE_ID ) );
	}

	public function test_not_registered_on_other_ajax_requests() {
		unset( $_GET['page'] );
		add_filter( 'wp_doing_ajax', '__return_true' );
		$_REQUEST['action'] = 'heartbeat';

		$this->notice()->register_notice();

		$this->assertFalse( WPUM()->notices->get_notice( WPUM_Addon_WPML::NOTICE_ID ) );
	}

	public function test_not_registered_once_dismissed() {
		$this->notice()->register_notice();
		WPUM()->notices->dismiss_notice( WPUM_Addon_WPML::NOTICE_ID );

		$this->assertFalse( $this->notice()->should_show() );
	}

	public function test_dismissed_notice_is_not_printed() {
		$this->notice()->register_notice();

		ob_start();
		WPUM()->notices->display();
		$before = ob_get_clean();

		WPUM()->notices->dismiss_notice( WPUM_Addon_WPML::NOTICE_ID );

		ob_start();
		WPUM()->notices->display();
		$after = ob_get_clean();

		$this->assertStringContainsString( 'WP User Manager WPML add-on', $before );
		$this->assertStringNotContainsString( 'WP User Manager WPML add-on', $after );
	}
}
