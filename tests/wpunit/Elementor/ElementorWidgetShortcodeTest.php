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

	/**
	 * Ways a member can write square brackets as character references in a profile field.
	 *
	 * @return array
	 */
	public function bracket_references() {
		return array(
			'decimal'            => array( '&#91;wpum_test_marker&#93;' ),
			'decimal, padded'    => array( '&#0091;wpum_test_marker&#00093;' ),
			'decimal, no semi'   => array( '&#91wpum_test_marker&#93 ' ),
			'hex'                => array( '&#x5b;wpum_test_marker&#x5d;' ),
			'hex, upper case'    => array( '&#X5B;wpum_test_marker&#X5D;' ),
			'hex, padded'        => array( '&#x005B;wpum_test_marker&#x05d;' ),
			'named'              => array( '&lsqb;wpum_test_marker&rsqb;' ),
			'named, alternative' => array( '&lbrack;wpum_test_marker&rbrack;' ),
			'mixed'              => array( '&#91;wpum_test_marker]' ),
		);
	}

	/**
	 * A profile field holding bracket references is escaped by esc_html(), which leaves
	 * existing references alone. Rendered inside Elementor's element cache shortcode,
	 * unescape_invalid_shortcodes() would turn &#91; and &#93; back into brackets for
	 * the_content's later pass to run, unless they're written zero-padded.
	 *
	 * @dataProvider bracket_references
	 *
	 * @param string $value Profile field value.
	 */
	public function test_bracket_references_in_a_profile_field_are_not_run_when_rendered_inside_a_shortcode( $value ) {
		$user_id = self::factory()->user->create();
		update_user_meta( $user_id, 'description', $value );

		$this->widget_output = '<div class="wpum-description"><p>' . esc_html( get_user_meta( $user_id, 'description', true ) ) . '</p></div>';

		$html = do_shortcode( do_shortcode( '<div class="elementor">[wpum_test_element_cache]</div>' ) );

		$this->assertFalse( $this->shortcode_ran );
		$this->assertStringNotContainsString( 'SHORTCODE-RAN', $html );
		$this->assertStringNotContainsString( '[', $html );
		// unescape_invalid_shortcodes() turns exactly &#91; and &#93; back into brackets. Some
		// forms reach the output zero-padded, others already neutralised by esc_html (&amp;#91).
		$this->assertStringNotContainsString( '&#91;', $html );
		$this->assertStringNotContainsString( '&#93;', $html );
	}

	/**
	 * @dataProvider bracket_references
	 *
	 * @param string $value HTML with bracket references.
	 */
	public function test_bracket_references_are_written_zero_padded( $value ) {
		$html = wpum_escape_shortcode_brackets( '<p title="' . $value . '">' . $value . '</p>' );

		$rest = str_replace( array( '&#091;', '&#093;' ), '', $html );

		$this->assertStringNotContainsString( '&#', $rest );
		$this->assertSame( 0, preg_match( '/&[lr](?:sqb|brack);/i', $rest ) );
		$this->assertSame( 2, substr_count( $html, '&#091;' ) );
		$this->assertSame( 2, substr_count( $html, '&#093;' ) );
	}

	public function test_other_character_references_are_unchanged() {
		$html = '<p>&amp;#91; &#910; &#x5bc; &#x5b0; &amp; &lt;b&gt;</p>';

		$this->assertSame( $html, wpum_escape_shortcode_brackets( $html ) );
	}

	public function test_bracket_references_in_script_contents_are_unchanged() {
		$html = '<script>var a = "&#91;";</script><p>&#91;</p>';

		$this->assertSame( '<script>var a = "&#91;";</script><p>&#091;</p>', wpum_escape_shortcode_brackets( $html ) );
	}
}
