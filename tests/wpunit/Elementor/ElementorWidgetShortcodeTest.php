<?php
/**
 * Elementor widget output is never run as shortcodes.
 *
 * Elementor puts widget output into the post content before WordPress runs
 * do_shortcode on it, so text from a user's profile shown by a widget must not
 * be parsed as a shortcode. Elementor isn't installed in the test environment,
 * so the widget is a stand-in that extends WPUM's widget base class.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class ElementorWidgetShortcodeTest extends WPUMTestCase {

	/**
	 * @var string Output the widget's shortcode returns in these tests.
	 */
	protected $widget_output = '';

	/**
	 * @var bool Whether the test shortcode ran.
	 */
	protected $shortcode_ran = false;

	public function _setUp() {
		parent::_setUp();

		require_once __DIR__ . '/elementor-stubs.php';
		require_once WPUM_PLUGIN_DIR . 'includes/integrations/elementor/widgets/class-wpum-elementor-widget.php';

		add_shortcode( 'wpum_test_widget', array( $this, 'widget_shortcode' ) );
		add_shortcode( 'wpum_test_marker', array( $this, 'marker_shortcode' ) );
		add_shortcode( 'wpum_test_element_cache', array( $this, 'widget_html' ) );

		$this->shortcode_ran = false;
	}

	public function _tearDown() {
		remove_shortcode( 'wpum_test_widget' );
		remove_shortcode( 'wpum_test_marker' );
		remove_shortcode( 'wpum_test_element_cache' );
		parent::_tearDown();
	}

	public function widget_shortcode() {
		return $this->widget_output;
	}

	public function marker_shortcode() {
		$this->shortcode_ran = true;

		return 'SHORTCODE-RAN';
	}

	/**
	 * Render a WPUM widget whose shortcode is the test widget shortcode.
	 *
	 * @return string
	 */
	public function widget_html() {
		$widget = new class() extends WPUM_Elementor_Widget {
			public function generate_shortcode_string() {
				return '[wpum_test_widget]';
			}

			public function render_for_test() {
				ob_start();
				$this->render();

				return ob_get_clean();
			}
		};

		return $widget->render_for_test();
	}

	/**
	 * Render the widget, then run shortcodes on the result as WordPress does on post content.
	 *
	 * @return string
	 */
	protected function render_widget() {
		return do_shortcode( $this->widget_html() );
	}

	public function test_shortcodes_in_widget_output_are_not_run() {
		$this->widget_output = '<div class="wpum-description"><p>[wpum_test_marker]</p></div>';

		$html = $this->render_widget();

		$this->assertFalse( $this->shortcode_ran );
		$this->assertStringNotContainsString( 'SHORTCODE-RAN', $html );
		$this->assertStringContainsString( '&#091;wpum_test_marker&#093;', $html );
	}

	public function test_brackets_in_attributes_are_encoded() {
		$this->widget_output = '<input type="text" name="field[]" value="[wpum_test_marker]">';

		$html = $this->render_widget();

		$this->assertFalse( $this->shortcode_ran );
		$this->assertStringContainsString( 'name="field&#091;&#093;"', $html );
	}

	public function test_script_and_style_contents_are_unchanged() {
		$this->widget_output = '<script>var list = [1, 2];</script><style>a[href] { color: red; }</style>';

		$html = $this->render_widget();

		$this->assertStringContainsString( 'var list = [1, 2];', $html );
		$this->assertStringContainsString( 'a[href] { color: red; }', $html );
	}

	/**
	 * Elementor's element cache stores an [elementor-element] shortcode in place of
	 * the widget and renders the widget from it inside a do_shortcode() pass. The
	 * post content then gets a second pass from the_content.
	 */
	public function test_shortcodes_in_widget_output_are_not_run_when_rendered_inside_a_shortcode() {
		$this->widget_output = '<div class="wpum-description"><p>[wpum_test_marker]</p></div>';

		$html = do_shortcode( do_shortcode( '<div class="elementor">[wpum_test_element_cache]</div>' ) );

		$this->assertFalse( $this->shortcode_ran );
		$this->assertStringNotContainsString( 'SHORTCODE-RAN', $html );
		$this->assertStringContainsString( '&#091;wpum_test_marker&#093;', $html );
	}
}
