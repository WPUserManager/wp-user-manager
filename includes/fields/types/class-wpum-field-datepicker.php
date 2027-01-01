<?php
/**
 * Registers a datepicker field for the forms.
 *
 * @package     wp-user-manager
 * @copyright   Copyright (c) 2018, Alessandro Tesoro
 * @license     https://opensource.org/licenses/GPL-3.0 GNU Public License
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register a text field type.
 */
class WPUM_Field_Datepicker extends WPUM_Field_Type {

	/**
	 * Construct
	 */
	public function __construct() {
		$this->group = 'advanced';
		$this->type  = 'datepicker';
		$this->icon  = 'dashicons-calendar-alt';
		$this->order = 3;
	}

	/**
	 * Set the name of the field.
	 *
	 * @return void
	 */
	public function set_name() {
		$this->name = esc_html__( 'Datepicker', 'wp-user-manager' );
	}

	/**
	 * @param object $field
	 * @param mixed  $value
	 *
	 * @return string
	 */
	public function get_formatted_output( $field, $value ) {
		$time = strtotime( $value );

		// date_i18n() would show today's date.
		if ( false === $time ) {
			return esc_html( $value );
		}

		return date_i18n( apply_filters( 'wpum_field_datepicker_date_format', get_option( 'date_format' ) ), $time );
	}
}
