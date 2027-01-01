<?php
/**
 * The 2.9 upgrade converts dates saved in the site's date format to Y-m-d.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class DateFieldUpgradeTest extends WPUMTestCase {

	const FIELD_KEY = 'wpum_test_birthday';

	protected $field_id;

	public function setUp(): void {
		parent::setUp();

		$this->field_id = WPUM()->fields->insert( array(
			'group_id'    => 1,
			'type'        => 'datepicker',
			'name'        => 'Test Birthday',
			'description' => '',
			'field_order' => 99,
		) );
		( new WPUM_Field( $this->field_id ) )->add_meta( 'user_meta_key', self::FIELD_KEY );
	}

	public function tearDown(): void {
		WPUM()->fields->delete( $this->field_id );
		parent::tearDown();
	}

	/**
	 * @dataProvider dates
	 */
	public function test_converts_dates( $format, $saved, $expected ) {
		$user_id = self::factory()->user->create();
		update_option( 'date_format', $format );
		update_user_meta( $user_id, self::FIELD_KEY, $saved );

		$upgrade = new ReflectionMethod( 'WPUM_Plugin_Updates', 'upgrade_v2_9' );
		$upgrade->setAccessible( true );
		$upgrade->invoke( ( new ReflectionClass( 'WPUM_Plugin_Updates' ) )->newInstanceWithoutConstructor() );

		$this->assertSame( $expected, get_user_meta( $user_id, self::FIELD_KEY, true ) );
	}

	public function dates() {
		return array(
			'day first'         => array( 'd/m/Y', '31/12/1990', '1990-12-31' ),
			'ambiguous'         => array( 'd/m/Y', '03/04/1990', '1990-04-03' ),
			'month first'       => array( 'm/d/Y', '03/04/1990', '1990-03-04' ),
			'month name'        => array( 'F j, Y', 'March 4, 1990', '1990-03-04' ),
			'already converted' => array( 'd/m/Y', '1990-04-03', '1990-04-03' ),
			'not a date'        => array( 'd/m/Y', 'soon', 'soon' ),
			'null byte'         => array( 'd/m/Y', "31/12/1990\0x", "31/12/1990\0x" ),
		);
	}

	public function test_shows_a_date_it_cannot_read_as_saved() {
		$type = new WPUM_Field_Datepicker();

		$this->assertSame( '31/12/1990', $type->get_formatted_output( null, '31/12/1990' ) );
	}

	public function test_shows_a_date_in_the_sites_format() {
		update_option( 'date_format', 'd/m/Y' );
		$type = new WPUM_Field_Datepicker();

		$this->assertSame( '31/12/1990', $type->get_formatted_output( null, '1990-12-31' ) );
	}
}
