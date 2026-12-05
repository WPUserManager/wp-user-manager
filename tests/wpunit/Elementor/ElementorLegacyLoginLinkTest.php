<?php
/**
 * Login Link widgets saved under the widget's old name, "login".
 *
 * The widget was renamed wpum-login-link in 2.10.6 (#565). Pages saved before keep
 * the old name, which is also Elementor Pro's Login widget. Elementor isn't installed
 * in the test environment, so the widgets manager is a stand-in with the two methods
 * the loader uses.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class ElementorLegacyLoginLinkTest extends WPUMTestCase {

	public function _setUp() {
		parent::_setUp();

		require_once __DIR__ . '/elementor-stubs.php';

		$dir = WPUM_PLUGIN_DIR . 'includes/integrations/elementor/widgets/';
		require_once $dir . 'class-wpum-elementor-widget.php';
		require_once $dir . 'class-wpum-loginlink.php';
		require_once $dir . 'class-wpum-loginlink-legacy.php';

		wp_set_current_user( 0 );
	}

	/**
	 * Widgets manager with the given widgets already registered.
	 *
	 * @param array $registered Widgets keyed by name.
	 *
	 * @return object
	 */
	protected function widgets_manager( array $registered = array() ) {
		return new class( $registered ) {
			public $widgets;

			public function __construct( $widgets ) {
				$this->widgets = $widgets;
			}

			public function get_widget_types( $name = null ) {
				if ( null === $name ) {
					return $this->widgets;
				}

				return isset( $this->widgets[ $name ] ) ? $this->widgets[ $name ] : null;
			}

			public function register( $widget ) {
				$this->widgets[ $widget->get_name() ] = $widget;

				return true;
			}
		};
	}

	/**
	 * Legacy widget with the given saved settings, rendering a fixed login link shortcode.
	 *
	 * @param array $settings Saved widget settings.
	 *
	 * @return WPUM_LoginLink_Legacy
	 */
	protected function legacy_widget( array $settings ) {
		return new class( $settings ) extends WPUM_LoginLink_Legacy {
			private $saved_settings;

			public function __construct( $settings ) {
				$this->saved_settings = $settings;
			}

			public function get_data( $item = null ) {
				return 'settings' === $item ? $this->saved_settings : array( 'settings' => $this->saved_settings );
			}

			public function generate_shortcode_string() {
				return '[wpum_login label="Members sign in"]';
			}

			public function render_for_test() {
				ob_start();
				$this->render();

				return ob_get_clean();
			}
		};
	}

	public function test_legacy_widgets_are_registered_after_other_widgets() {
		$priority = has_action( 'elementor/widgets/register', array( WPUM_Elementor_Loader::get_instance(), 'register_legacy_widgets' ) );

		$this->assertIsInt( $priority );
		$this->assertGreaterThan( 10, $priority );
	}

	public function test_login_link_is_registered_under_its_old_name_without_elementor_pro() {
		$manager = $this->widgets_manager( array( 'wpum-login-link' => new WPUM_LoginLink() ) );

		WPUM_Elementor_Loader::get_instance()->register_legacy_widgets( $manager );

		$widget = $manager->get_widget_types( 'login' );

		$this->assertInstanceOf( 'WPUM_LoginLink_Legacy', $widget );
		$this->assertInstanceOf( 'WPUM_LoginLink', $widget );
		$this->assertSame( 'login', $widget->get_name() );
		$this->assertFalse( $widget->show_in_panel() );
		$this->assertSame( ( new WPUM_LoginLink() )->widget_controls(), $widget->widget_controls() );
		$this->assertInstanceOf( 'WPUM_LoginLink', $manager->get_widget_types( 'wpum-login-link' ) );
	}

	public function test_elementor_pro_login_widget_keeps_its_name() {
		$pro_login = new stdClass();
		$manager   = $this->widgets_manager( array( 'login' => $pro_login ) );

		WPUM_Elementor_Loader::get_instance()->register_legacy_widgets( $manager );

		$this->assertSame( $pro_login, $manager->get_widget_types( 'login' ) );
	}

	/**
	 * @return array
	 */
	public function login_link_settings() {
		return array(
			'defaults'          => array( array() ),
			'redirect'          => array( array( 'redirect' => 'https://example.org/welcome' ) ),
			'label'             => array( array( 'label' => 'Members sign in' ) ),
			'restriction'       => array( array( 'wpum_restrict_type' => 'wpum_restrict_type_state', 'wpum_restrict_state' => 'out' ) ),
			'advanced settings' => array( array( '_element_id' => 'signin', '_css_classes' => 'signin', '_margin' => array( 'top' => '10' ) ) ),
		);
	}

	/**
	 * @return array
	 */
	public function elementor_pro_login_settings() {
		return array(
			'button text'    => array( array( 'button_text' => 'Log In' ) ),
			'redirect url'   => array( array( 'redirect_after_login' => 'yes', 'redirect_url' => array( 'url' => '/' ) ) ),
			'remember me'    => array( array( 'show_remember_me' => '' ) ),
			'field style'    => array( array( 'field_text_color' => '#000' ) ),
			'responsive key' => array( array( 'align_mobile' => 'center' ) ),
		);
	}

	/**
	 * @dataProvider login_link_settings
	 *
	 * @param array $settings Saved settings.
	 */
	public function test_login_link_settings_are_rendered( $settings ) {
		$this->assertFalse( WPUM_LoginLink_Legacy::is_elementor_pro_login( $settings ) );

		$html = $this->legacy_widget( $settings )->render_for_test();

		$this->assertStringContainsString( 'class="wpum-login-link"', $html );
		$this->assertStringContainsString( 'Members sign in', $html );
	}

	/**
	 * A Login widget saved while Elementor Pro was active isn't shown as a login link.
	 *
	 * @dataProvider elementor_pro_login_settings
	 *
	 * @param array $settings Saved settings.
	 */
	public function test_elementor_pro_login_settings_are_not_rendered( $settings ) {
		$this->assertTrue( WPUM_LoginLink_Legacy::is_elementor_pro_login( $settings ) );
		$this->assertSame( '', $this->legacy_widget( $settings )->render_for_test() );
	}
}
