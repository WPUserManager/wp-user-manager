<?php
/**
 * Handles the WPUM account page.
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
 * WPUM_Form_Profile
 */
class WPUM_Form_Profile extends WPUM_Form {

	use WPUM_Form_Account;

	/**
	 * Form name.
	 *
	 * @var string
	 */
	public $form_name = 'profile';

	/**
	 * Determine if there's a referrer.
	 *
	 * @var mixed
	 */
	protected $referrer;

	/**
	 * Stores static instance of class.
	 *
	 * @access protected
	 * @var WPUM_Form_Login The single instance of the class
	 */
	protected static $instance = null;

	/**
	 * Holds the currently logged in user.
	 *
	 * @var integer
	 */
	protected $user = null;

	/**
	 * Returns static instance of class.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {

		if ( ! is_user_logged_in() ) {
			return;
		}

		$this->user = wp_get_current_user();

		add_filter( 'submit_wpum_form_validate_fields', array( $this, 'validate_nickname' ), 10, 4 );

		add_action( 'wp', array( $this, 'process' ) );

		$this->steps = (array) apply_filters(
			'wpum_account_tabs',
			array(
				'account' => array(
					'name'     => esc_html__( 'Profile settings', 'wp-user-manager' ),
					'view'     => array( $this, 'show_form' ),
					'handler'  => array( $this, 'account_handler' ),
					'priority' => 10,
				),
			)
		);

		$this->sort_set_steps();
	}

	/**
	 * Initializes the fields used in the form.
	 */
	public function init_fields() {
		if ( $this->fields ) {
			return;
		}

		$this->fields = apply_filters(
			'account_page_form_fields',
			array(
				'account' => $this->get_account_fields(),
			)
		);
	}

	/**
	 * Make sure the nickname and display name options are unique.
	 *
	 * @param boolean $pass
	 * @param array   $fields
	 * @param array   $values
	 * @param string  $form
	 * @return mixed
	 */
	public function validate_nickname( $pass, $fields, $values, $form ) {

		if ( $form === $this->form_name && isset( $values['account']['user_nickname'] ) ) {
			$valid = wpum_validate_profile_values( $this->user->ID, $values['account'] );

			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
		}

		return $pass;
	}

	/**
	 * Retrieve the list of fields for the account page.
	 *
	 * @return array
	 */
	private function get_account_fields() {

		$fields = array();

		$account_fields = WPUM()->fields->get_fields(
			array(
				'group_id' => 1,
				'orderby'  => 'field_order',
				'order'    => 'ASC',
			)
		);

		$priority = 0;

		foreach ( $account_fields as $field ) {

			++$priority;

			$field = new WPUM_Field( $field );

			if ( $field->exists() && 'user_password' !== $field->get_primary_id() ) {

				if ( ! apply_filters( 'wpum_account_display_field', $field->get_meta( 'editing' ) === 'public', $field ) ) {
					continue;
				}

				// Skip the avatar field if disabled.
				if ( 'user_avatar' === $field->get_primary_id() && ! wpum_get_option( 'custom_avatars' ) ) {
					continue;
				}

				$data = array(
					'id'            => $field->get_id(),
					'label'         => $field->get_name(),
					'type'          => $field->get_type(),
					'required'      => $field->get_meta( 'required' ),
					'placeholder'   => $field->get_meta( 'placeholder' ),
					'description'   => $field->get_description(),
					'read_only'     => $field->get_meta( 'read_only' ),
					'max_file_size' => $field->get_meta( 'max_file_size' ),
					'options'       => $this->get_field_dropdown_options( $field, $this->user ),
					'value'         => $this->get_user_field_value( $this->user, $field ),
					'priority'      => $priority,
					'template'      => $field->get_parent_type(),
					'roles'         => $field->get_meta( 'roles' ),
				);

				$data = array_merge( $data, $field->get_field_data() );

				$fields[ $this->get_parsed_id( $field->get_name(), $field->get_primary_id(), $field ) ] = $data;
			}
		}

		$fields = apply_filters( 'wpum_get_account_fields', $fields );

		if ( ! wpum_get_option( 'custom_avatars' ) && isset( $fields['user_avatar'] ) ) {
			unset( $fields['user_avatar'] );
		}

		if ( wpum_get_option( 'disable_profile_cover' ) && isset( $fields['user_cover'] ) ) {
			unset( $fields['user_cover'] );
		}

		return $fields;
	}

	/**
	 * Display the account form.
	 *
	 * @return void
	 */
	public function show_form() {

		$this->init_fields();

		$data = array(
			'form'      => $this->form_name,
			'action'    => $this->get_action(),
			'fields'    => $this->get_fields( 'account' ),
			'step'      => $this->get_step(),
			'step_name' => $this->steps[ $this->get_step_key( $this->get_step() ) ]['name'],
		);

		WPUM()->templates
			->set_template_data( $data )
			->get_template_part( 'forms/form', 'account' );
	}


	/**
	 * Validate the form fields.
	 *
	 * @param array $values
	 *
	 * @return bool|WP_Error
	 */
	protected function validate_fields( $values ) {
		if ( ( isset( $_POST['current_user_avatar'] ) && is_array( $_POST['current_user_avatar'] ) ) || ( isset( $_POST['current_user_cover'] ) && is_array( $_POST['current_user_cover'] ) ) ) { // phpcs:ignore
			return new WP_Error( 'validation-error', __( 'Invalid input: array values are not allowed for avatar or cover', 'wp-user-manager' ) );
		}

		return parent::validate_fields( $values );
	}

	/**
	 * Update the user profile.
	 *
	 * @return void
	 * @throws Exception
	 */
	public function account_handler() {

		try {

			$this->init_fields();

			// Check the nonce before reading any field: reading a file field uploads the file.
			$nonce = filter_input( INPUT_POST, 'account_update_nonce' );

			if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'verify_account_form' ) ) {
				return;
			}

			if ( empty( $_POST['submit_account'] ) ) {
				return;
			}

			$values = $this->get_posted_fields();

			$return = $this->validate_fields( $values );
			if ( is_wp_error( $return ) ) {
				throw new Exception( $return->get_error_message() );
			}

			do_action( 'wpum_before_user_update', $this, $values, $this->user->ID );

			$updated_user_id = $this->update_account_values( $this->user, $values );

			do_action( 'wpum_after_user_update', $this, $values, $updated_user_id );

			// Successful, the success message now.
			$redirect = get_permalink();
			$redirect = add_query_arg(
				array(
					'updated' => 'success',
				),
				$redirect
			);

			wp_safe_redirect( $redirect );
			exit;

		} catch ( Exception $e ) {
			$this->add_error( $e->getMessage(), 'account_handler' );
			return;
		}
	}

	/**
	 * Prepare the correct value for the display name option.
	 *
	 * @param array  $values
	 * @param string $value
	 * @return string
	 */
	private function parse_displayname( $values, $value ) {
		return wpum_get_display_name_from_choice( $this->user, $values, $value );
	}
}
