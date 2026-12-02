<?php
/**
 * Tests for wpum_field_conditional_logic_rules() input handling.
 *
 * @package wp-user-manager
 */

class ConditionalLogicRulesDataTest extends WPUMTestCase {

	/**
	 * Number of times the rules filter ran.
	 *
	 * @var int
	 */
	private $filter_calls = 0;

	public function _setUp() {
		parent::_setUp();
		$this->filter_calls = 0;
		add_filter( 'wpum_field_conditional_logic_rules', array( $this, 'count_filter_call' ), 10, 2 );
	}

	public function _tearDown() {
		remove_filter( 'wpum_field_conditional_logic_rules', array( $this, 'count_filter_call' ), 10 );
		parent::_tearDown();
	}

	/**
	 * Filter callback that counts calls and returns the rulesets unchanged.
	 *
	 * @param array  $rulesets Rulesets.
	 * @param object $data     Form data.
	 *
	 * @return array
	 */
	public function count_filter_call( $rulesets, $data ) {
		$this->filter_calls++;
		return $rulesets;
	}

	/**
	 * Outdated template overrides fire the hook with no arguments, which passes ''.
	 */
	public function test_skips_filter_when_hook_fired_without_data() {
		ob_start();
		do_action( 'wpum_after_account_form' );
		$output = ob_get_clean();

		$this->assertSame( 0, $this->filter_calls );
		$this->assertSame( '', $output );
	}

	/**
	 * A data object without an array of fields is skipped.
	 */
	public function test_skips_filter_when_fields_missing() {
		ob_start();
		wpum_field_conditional_logic_rules( (object) array( 'form' => 'profile' ) );
		wpum_field_conditional_logic_rules( (object) array( 'fields' => null ) );
		ob_end_clean();

		$this->assertSame( 0, $this->filter_calls );
	}

	/**
	 * Valid form data still reaches the filter.
	 */
	public function test_runs_filter_with_valid_data() {
		ob_start();
		wpum_field_conditional_logic_rules( (object) array( 'fields' => array() ) );
		ob_end_clean();

		$this->assertSame( 1, $this->filter_calls );
	}
}
