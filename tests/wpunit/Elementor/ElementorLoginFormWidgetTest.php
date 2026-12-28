<?php
/**
 * The Login Form widget's link toggles map to the login form shortcode's options (#625).
 *
 * Elementor isn't installed in the test environment, so the widget's saved settings
 * come from a stand-in get_settings_for_display(), using each control's default.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class ElementorLoginFormWidgetTest extends WPUMTestCase {

	public function _setUp() {
		parent::_setUp();

		require_once __DIR__ . '/elementor-stubs.php';

		$dir = WPUM_PLUGIN_DIR . 'includes/integrations/elementor/widgets/';
		require_once $dir . 'class-wpum-elementor-widget.php';
		require_once $dir . 'class-wpum-loginform.php';

		wp_set_current_user( 0 );
	}

	/**
	 * Login Form widget with every control set to its default.
	 *
	 * @return WPUM_LoginForm
	 */
	protected function widget() {
		return new class() extends WPUM_LoginForm {
			public function get_settings_for_display() {
				$settings = array();
				foreach ( $this->widget_controls() as $control ) {
					$settings[ $control['id'] ] = $control['attributes']['default'];
				}

				return $settings;
			}
		};
	}

	/**
	 * Control IDs keyed by their label.
	 *
	 * @return array
	 */
	protected function controls_by_label() {
		$controls = array();
		foreach ( $this->widget()->widget_controls() as $control ) {
			$controls[ $control['attributes']['label'] ] = $control['id'];
		}

		return $controls;
	}

	public function test_password_recovery_toggle_sets_psw_link() {
		$this->assertSame( 'psw_link', $this->controls_by_label()['Show password recovery link'] );
	}

	public function test_registration_toggle_sets_register_link() {
		$this->assertSame( 'register_link', $this->controls_by_label()['Show registration link'] );
	}

	public function test_widget_shows_lost_password_link_not_sign_in_link() {
		$html = do_shortcode( $this->widget()->generate_shortcode_string() );

		$this->assertStringContainsString( 'Lost your password?', $html );
		$this->assertStringContainsString( 'Don\'t have an account?', $html );
		$this->assertStringNotContainsString( 'Already have an account?', $html );
	}
}
