<?php
/**
 * Handles upgrade routines.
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
 * The class that handles the upgrade.
 */
class WPUM_Plugin_Updates {

	/**
	 * Hook into WP.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_init', array( $this, 'v2_upgrade_notice' ) );
		add_action( 'admin_init', array( $this, 'upgrade' ) );
		add_action( 'admin_init', array( $this, 'maybe_perform_minor_upgrades' ) );
		add_action( 'init', array( $this, 'maybe_upgrade_email_link_tags' ) );
	}

	/**
	 * Perform minor database upgrades without prompting the user.
	 */
	public function maybe_perform_minor_upgrades() {
		if ( wp_doing_ajax() ) {
			return;
		}

		$installed_version = get_option( 'wpum_version' );

		if ( false === $installed_version ) {
			// Fresh install
			return;
		}

		$latest_version = WPUM_VERSION;

		if ( 0 === version_compare( $installed_version, $latest_version ) ) {
			// Latest version already installed
			return;
		}

		if ( version_compare( $installed_version, '2.2', '<' ) ) {
			$this->upgrade_v2_2();
		}

		if ( version_compare( $installed_version, '2.4', '<' ) ) {
			$this->upgrade_v2_4();
		}

		if ( version_compare( $installed_version, '2.8', '<' ) ) {
			$this->upgrade_v2_8();
		}

		if ( version_compare( $installed_version, '2.9', '<' ) ) {
			$this->upgrade_v2_9();
		}

		if ( version_compare( $installed_version, '2.9.22', '<' ) ) {
			$this->upgrade_v2_9_22();
		}

		// Also re-runs for sites already past 2.9.20, which skipped keys EDD reports as `inactive`.
		if ( version_compare( $installed_version, '2.9.14', '>=' ) && version_compare( $installed_version, '2.9.26', '<' ) ) {
			$this->upgrade_v2_9_26();
		}

		// Also re-runs for sites already past 2.10.14, which skipped it if the plugin was updated while inactive.
		if ( version_compare( $installed_version, '2.10.17', '<' ) ) {
			$this->upgrade_v2_10_14();
		}

		update_option( 'wpum_version', $latest_version );
	}

	/**
	 * Turn on form styles for existing sites on a block theme, which leave
	 * form fields unstyled. Classic theme sites keep their current look.
	 */
	protected function upgrade_v2_9_22() {
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			wpum_update_option( 'form_styles', true );
		}
	}

	/**
	 * Update default registration meta
	 */
	protected function upgrade_v2_2() {
		// Get default registration form
		$registration_forms = WPUM()->registration_forms->get_forms( array( 'number' => -1 ) );
		$form               = false;
		foreach ( $registration_forms as $registration_form ) {
			if ( $registration_form->is_default() ) {
				$form = $registration_form;
				break;
			}
		}

		if ( ! $form ) {
			return;
		}

		// Get all registration form subsections
		$subsections = apply_filters( 'wpum_registered_settings_sections', array() );
		$subsections = isset( $subsections['registration'] ) ? $subsections['registration'] : array();
		$sections    = array_merge( array( 'registration' ), array_keys( $subsections ) );
		$settings    = apply_filters( 'wpum_registered_settings', array() );

		// Get all registration form options
		foreach ( $settings as $key => $options ) {
			if ( ! in_array( $key, $sections, true ) ) {
				continue;
			}

			foreach ( $options as $option ) {
				$value = wpum_get_option( $option['id'] );

				if ( false === $value ) {
					continue;
				}

				// Update form meta with option
				$form->update_meta( $option['id'], $value );
				// Remove option from general settings
				wpum_delete_option( $option['id'] );
			}
		}
	}

	/**
	 * Update default registration meta
	 */
	protected function upgrade_v2_4() {
		wpum_update_option( 'roles_editor', true );
	}

	/**
	 * Upgrade 2.8
	 */
	protected function upgrade_v2_8() {
		// Merges the stored emails over the defaults, which adds the admin
		// notification email and fills in any field a stored email is missing,
		// then saves the result.
		wpum_install_emails();
	}

	/**
	 * Upgrade 2.9
	 */
	protected function upgrade_v2_9() {
		$tables = array(
			'subscriptions' => new WPUM_DB_Table_Stripe_Subscriptions(),
			'invoice'       => new WPUM_DB_Table_Stripe_Invoices(),
		);

		foreach ( $tables as $key => $table ) {
			if ( ! $table->exists() ) {
				$table->create();
			}
		}

		$date_fields = WPUM()->fields->get_fields( array(
			'type' => 'datepicker',
		) );

		global $wpdb;

		foreach ( $date_fields as $date_field ) {
			$meta_key = $date_field->get_key();

			$results = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM $wpdb->usermeta WHERE `meta_key` = %s AND `meta_value` != ''", $meta_key ) ); // phpcs:ignore
			foreach ( $results as $result ) {
				if ( empty( $result->meta_value ) ) {
					continue;
				}
				$value = $this->convert_date( $result->meta_value );
				if ( $value ) {
					update_user_meta( $result->user_id, $meta_key, $value );
				}
			}
		}
	}

	/**
	 * Convert a date saved before 2.9, in the site's date format, to Y-m-d.
	 *
	 * On its own, strtotime() reads 03/04/1990 as 4 March, and can't read 31/12/1990.
	 *
	 * @param string $value
	 *
	 * @return string|false False when the value can't be read as a date.
	 */
	protected function convert_date( $value ) {
		// createFromFormat() throws an error on a null byte.
		if ( false !== strpos( $value, "\0" ) ) {
			return false;
		}

		foreach ( array( 'Y-m-d', get_option( 'date_format' ) ) as $format ) {
			$date = DateTime::createFromFormat( '!' . $format, $value );

			// An impossible date, such as 31/02, comes back as a different one.
			if ( $date && $date->format( $format ) === $value ) {
				return $date->format( 'Y-m-d' );
			}
		}

		$time = strtotime( $value );

		return false === $time ? false : gmdate( 'Y-m-d', $time );
	}

	/**
	 * Upgrade 2.9.26
	 *
	 * Addon licenses saved on 2.9.14 - 2.9.19 were never activated with EDD.
	 * Activate them in the background, so the remote calls don't block this admin request.
	 */
	protected function upgrade_v2_9_26() {
		if ( ! wp_next_scheduled( 'wpum_reactivate_inactive_licenses' ) ) {
			wp_schedule_single_event( time(), 'wpum_reactivate_inactive_licenses' );
		}
	}

	/**
	 * Upgrade 2.10.14
	 *
	 * Remove stored cover and avatar values that add a `rest_route` argument to a URL.
	 * Earlier versions could save posted text there; no image URL has one. Other URLs with
	 * query arguments, such as signed links from an offload plugin, are kept, and the
	 * files are left alone.
	 */
	protected function upgrade_v2_10_14() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off upgrade.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key IN ( 'user_cover', 'current_user_avatar' ) AND ( meta_value LIKE %s OR meta_value LIKE %s )",
				'%' . $wpdb->esc_like( '&' ) . '%',
				'%' . $wpdb->esc_like( ';' ) . '%'
			)
		);

		foreach ( $rows as $row ) {
			if ( $this->adds_rest_route( $row->meta_value ) ) {
				delete_user_meta( (int) $row->user_id, $row->meta_key );
			}
		}
	}

	/**
	 * Whether a value, added to a URL's query as it is, gives it a `rest_route` argument.
	 *
	 * Browsers drop tabs and line breaks from a URL before sending it. PHP decodes the
	 * query before reading it, and reads `rest.route`, `rest route` and `rest[route` as
	 * `rest_route` too.
	 *
	 * @param string $value
	 *
	 * @return bool
	 */
	protected function adds_rest_route( $value ) {
		$value = preg_replace( '/[\t\n\r]/', '', (string) $value );
		$value = preg_replace( '/[\t\n\r]/', '', urldecode( $value ) );

		// Only at the start of an argument, so an image called forest_route.jpg is kept.
		return (bool) preg_match( '/[?&;]\s*rest[\s._\[]route/i', $value );
	}

	/**
	 * Switch stored emails to the link tags, once.
	 *
	 * {recovery_url} and {login_page_url} used to output a link and now output
	 * the plain URL. Runs on init rather than with the version upgrades, so
	 * emails sent before anyone visits the admin keep their links, and a flag
	 * rather than a version number, so it doesn't depend on the release.
	 *
	 * @return void
	 */
	public function maybe_upgrade_email_link_tags() {
		if ( get_option( 'wpum_email_link_tags_upgraded' ) ) {
			return;
		}

		$this->upgrade_email_link_tags();

		update_option( 'wpum_email_link_tags_upgraded', true );
	}

	/**
	 * Switch {recovery_url} and {login_page_url} used as text in stored emails to
	 * {recovery_link} and {login_page_link}, so they keep sending a clickable link.
	 *
	 * @return void
	 */
	protected function upgrade_email_link_tags() {
		$emails = get_option( 'wpum_email' );

		if ( ! is_array( $emails ) ) {
			return;
		}

		$updated = false;

		foreach ( $emails as $email_id => $email ) {
			if ( ! is_array( $email ) ) {
				continue;
			}

			// The subject is plain text, where the URL is the right output.
			foreach ( array( 'content', 'footer', 'title' ) as $field ) {
				if ( ! isset( $email[ $field ] ) || ! is_string( $email[ $field ] ) ) {
					continue;
				}

				$converted = wpum_email_url_tags_to_link_tags( $email[ $field ] );

				if ( $converted !== $email[ $field ] ) {
					$emails[ $email_id ][ $field ] = $converted;
					$updated                       = true;
				}
			}
		}

		if ( $updated ) {
			update_option( 'wpum_email', $emails );
		}
	}

	/**
	 * Show an upgrade notice.
	 *
	 * @return void
	 */
	public function v2_upgrade_notice() {

		if ( get_option( 'v202_upgrade' ) ) {
			return;
		}

		$update_url = add_query_arg( array( 'wpum-plugin-updates' => 'v202' ), admin_url() );
		$message    = '<p><strong>WP User Manager</strong> needs to update your database to the latest version. The following process will make updates to your site\'s database. <strong><u>Please create a complete backup before proceeding.</u></strong></p>';

		$message .= '<p><a href="' . $update_url . '" class="button-primary">' . esc_html__( 'Upgrade database', 'wp-user-manager' ) . '</a></p>';
		WPUM()->notices->register_notice( 'wpumv2_upgrade_required_notice', 'warning', $message, array( 'dismissible' => false ) );
	}

	/**
	 * Upgrade page options from a previous version.
	 *
	 * @return void
	 */
	private function upgrade_page_options() {

		// Get existing page options.
		$login_page             = wpum_get_option( 'login_page' );
		$password_recovery_page = wpum_get_option( 'password_recovery_page' );
		$registration_page      = wpum_get_option( 'registration_page' );
		$account_page           = wpum_get_option( 'account_page' );
		$profile_page           = wpum_get_option( 'profile_page' );
		$terms_page             = wpum_get_option( 'terms_page' );

		// Create an array for each of the page options.
		if ( ! is_array( $login_page ) && ! is_array( $password_recovery_page ) && ! is_array( $registration_page ) && ! is_array( $account_page ) && ! is_array( $profile_page ) && ! is_array( $terms_page ) ) {

			$login_page             = array( $login_page );
			$password_recovery_page = array( $password_recovery_page );
			$registration_page      = array( $registration_page );
			$account_page           = array( $account_page );
			$profile_page           = array( $profile_page );
			$terms_page             = array( $terms_page );

			// Now update the page options into the db with the newly generated array.
			wpum_update_option( 'login_page', $login_page );
			wpum_update_option( 'password_recovery_page', $password_recovery_page );
			wpum_update_option( 'registration_page', $registration_page );
			wpum_update_option( 'account_page', $account_page );
			wpum_update_option( 'profile_page', $profile_page );
			wpum_update_option( 'terms_page', $terms_page );

		}

		// Migrate frontend redirects options.
		$after_login        = wpum_get_option( 'login_redirect' );
		$after_logout       = wpum_get_option( 'logout_redirect' );
		$after_registration = wpum_get_option( 'registration_redirect' );

		if ( ! is_array( $after_login ) && ! empty( $after_login ) ) {
			$after_login = array( $after_login );
			wpum_update_option( 'login_redirect', $after_login );
		}

		if ( ! is_array( $after_logout ) && ! empty( $after_logout ) ) {
			$after_logout = array( $after_logout );
			wpum_update_option( 'logout_redirect', $after_logout );
		}

		if ( ! is_array( $after_registration ) && ! empty( $after_registration ) ) {
			$after_registration = array( $after_registration );
			wpum_update_option( 'registration_redirect', $after_registration );
		}

		// Migrate backend redirects options.
		$wp_login_signup_redirect   = wpum_get_option( 'wp_login_signup_redirect' );
		$wp_login_password_redirect = wpum_get_option( 'wp_login_password_redirect' );
		$backend_profile_redirect   = wpum_get_option( 'backend_profile_redirect' );

		if ( ! is_array( $wp_login_signup_redirect ) && ! empty( $wp_login_signup_redirect ) ) {
			$wp_login_signup_redirect = array( $wp_login_signup_redirect );
			wpum_update_option( 'wp_login_signup_redirect', $wp_login_signup_redirect );
		}

		if ( ! is_array( $wp_login_password_redirect ) && ! empty( $wp_login_password_redirect ) ) {
			$wp_login_password_redirect = array( $wp_login_password_redirect );
			wpum_update_option( 'wp_login_password_redirect', $wp_login_password_redirect );
		}

		if ( ! is_array( $backend_profile_redirect ) && ! empty( $backend_profile_redirect ) ) {
			$backend_profile_redirect = array( $backend_profile_redirect );
			wpum_update_option( 'backend_profile_redirect', $backend_profile_redirect );
		}
	}

	/**
	 * Check if the primary fields group exists.
	 *
	 * @return void
	 */
	private function check_primary_group() {
		global $wpdb;

		$groups = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wpum_fieldsgroups" ); // phpcs:ignore

		if ( ! isset( $groups[0] ) ) {
			$default_group = new WPUM_Field_Group();
			$default_group->add(
				array(
					'id'         => 1,
					'name'       => esc_html__( 'Primary fields', 'wp-user-manager' ),
					'is_primary' => true,
				)
			);
		}

		$default_group = new WPUM_Field_Group( 1 );
		$default_group->update( array( 'is_primary' => true ) );
	}

	/**
	 * Migrate fields groups from the existing table.
	 *
	 * @return void
	 */
	private function migrate_fields_groups() {

		global $wpdb;

		$table  = 'wpum_field_groups';
		$exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE '%s'", $table ) ) === $table; // phpcs:ignore

		if ( $exists ) {
			$old_fields_groups = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wpum_field_groups" ); // phpcs:ignore
			if ( ! empty( $old_fields_groups ) && is_array( $old_fields_groups ) ) {
				foreach ( $old_fields_groups as $field_group ) {
					$new_group = new WPUM_Field_Group();
					$new_group->add(
						array(
							'id'          => $field_group->id,
							'name'        => esc_html( $field_group->name ),
							'description' => $field_group->description,
							'is_primary'  => $field_group->is_primary,
							'group_order' => $field_group->group_order,
						)
					);
				}
				$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wpum_field_groups" ); // phpcs:ignore
			}
		}
	}

	/**
	 * Migrate fields settings.
	 *
	 * @return void
	 */
	private function migrate_fields() {

		$fields = WPUM()->fields->get_fields();

		foreach ( $fields as $field ) {

			if ( 'user_cover' === $field->get_primary_id() ) {
				continue;
			}

			$field_id = $field->get_ID();

			// Update the assigned type of the field.
			// We need to check for the meta flag first.
			$existing_meta = WPUM()->fields->get_column( 'meta', $field_id );

			if ( $existing_meta ) {

				if ( 'user_email' === $existing_meta ) {
					$field->update( array( 'type' => 'user_email' ) );
				} elseif ( 'password' === $existing_meta ) {
					$field->update( array( 'type' => 'user_password' ) );
				} elseif ( 'first_name' === $existing_meta ) {
					$field->update( array( 'type' => 'user_firstname' ) );
				} elseif ( 'last_name' === $existing_meta ) {
					$field->update( array( 'type' => 'user_lastname' ) );
				} elseif ( 'nickname' === $existing_meta ) {
					$field->update( array( 'type' => 'user_nickname' ) );
				} elseif ( 'display_name' === $existing_meta ) {
					$field->update( array( 'type' => 'user_displayname' ) );
				} elseif ( 'user_url' === $existing_meta ) {
					$field->update( array( 'type' => 'user_website' ) );
				} elseif ( 'description' === $existing_meta ) {
					$field->update( array( 'type' => 'user_description' ) );
				} elseif ( 'user_avatar' === $existing_meta ) {
					$field->update( array( 'type' => 'user_avatar' ) );
				}
			}

			// Update the type of the field to match the new one.
			$existing_type = WPUM()->fields->get_column( 'type', $field_id );

			if ( 'select' === $existing_type ) {
				$field->update( array( 'type' => 'dropdown' ) );
			} elseif ( 'checkboxes' === $existing_type ) {
				$field->update( array( 'type' => 'multicheckbox' ) );
			}

			// Get previous required status and update the meta
			$is_required = WPUM()->fields->get_column( 'is_required', $field_id );
			if ( $is_required ) {
				$field->add_meta( 'required', true );
			}

			// Get the visibility setting.
			$default_visibility = WPUM()->fields->get_column( 'default_visibility', $field_id );
			$field->add_meta( 'visibility', $default_visibility );

			// Get the assigned user meta key.
			$meta = WPUM()->fields->get_column( 'meta', $field_id );
			if ( 'first_name' === $meta ) {
				$field->add_meta( 'user_meta_key', 'firstname' );
			} elseif ( 'last_name' === $meta ) {
				$field->add_meta( 'user_meta_key', 'lastname' );
			} elseif ( 'password' === $meta ) {
				$field->add_meta( 'user_meta_key', 'user_password' );
			} elseif ( 'user_avatar' === $meta ) {
				$field->add_meta( 'user_meta_key', 'current_user_avatar' );
			} else {
				$field->add_meta( 'user_meta_key', $meta );
			}

			// Grab all the options available.
			$options = WPUM()->fields->get_column( 'options', $field_id );

			if ( ! empty( $options ) ) {
				$options = maybe_unserialize( $options );
				if ( is_array( $options ) && ! empty( $options ) ) {
					if ( array_key_exists( 'can_edit', $options ) ) {
						unset( $options['can_edit'] );
					}
					foreach ( $options as $option_id => $option ) {
						if ( 'selectable' === $option_id ) {
							$dropdown_options = maybe_unserialize( $option );
							$new_opts         = array();
							if ( is_array( $dropdown_options ) && ! empty( $dropdown_options ) ) {
								foreach ( $dropdown_options as $dropdown_option ) {
									$new_opts[] = array(
										'value' => $dropdown_option['option-value'],
										'label' => $dropdown_option['option-title'],
									);
								}
							}
							$field->add_meta( 'dropdown_options', maybe_unserialize( $new_opts ) );
						} else {
							$field->add_meta( $option_id, $option );
						}
					}
				}
			}

			// Mark username field as non editable.
			if ( 'username' === $field->get_primary_id() ) {
				$field->update_meta( 'editing', 'hidden' );
			}

			// Mark other fields as editable if needed.
			if ( 'username' !== $field->get_primary_id() ) {

				$editing_option_exists = WPUM()->fields->get_column( 'options', $field_id );
				$editing_option_exists = is_array( $editing_option_exists ) && ! empty( $editing_option_exists ) && array_key_exists( 'can_edit', maybe_unserialize( $editing_option_exists ) ) ? $editing_option_exists['can_edit'] : false;

				if ( $editing_option_exists ) {
					$field->update_meta( 'editing', $editing_option_exists );
				} else {
					$field->update_meta( 'editing', 'public' );
				}
			}
		}
	}

	/**
	 * Install cover field if it doesn't exist.
	 *
	 * @return void
	 */
	private function install_cover_field() {

		$primary_group  = WPUM()->fields_groups->get_groups( array( 'primary' => true ) );
		$primary_group  = $primary_group[0];
		$account_fields = WPUM()->fields->get_fields(
			array(
				'group_id' => $primary_group->get_ID(),
				'orderby'  => 'field_order',
				'order'    => 'ASC',
			)
		);

		$cover_exists = false;

		foreach ( $account_fields as $field ) {
			if ( 'user_cover' === $field->get_primary_id() ) {
				$cover_exists = true;
			}
		}

		if ( ! $cover_exists ) {
			wpum_install_cover_image_field();
		}
	}

	/**
	 * Migrate emails.
	 *
	 * @return void
	 */
	private function migrate_emails() {

		$existing_emails = get_option( 'wpum_emails' );
		$new_emails      = array();

		if ( ! empty( $existing_emails ) && is_array( $existing_emails ) ) {

			// Grab the existing registration email and reformat it for the new emails.
			if ( array_key_exists( 'register', $existing_emails ) ) {

				$existing_registration_email = $existing_emails['register'];
				$existing_email_subject      = $existing_registration_email['subject'];
				$existing_email_message      = $existing_registration_email['message'];

				$new_emails['registration_confirmation'] = array(
					'title'   => $existing_email_subject,
					'subject' => $existing_email_subject,
					'content' => $existing_email_message,
				);

			}

			if ( array_key_exists( 'password', $existing_emails ) ) {

				$existing_password_recovery_email = $existing_emails['password'];
				$existing_email_subject           = $existing_password_recovery_email['subject'];
				$existing_email_message           = $existing_password_recovery_email['message'];

				$new_emails['password_recovery_request'] = array(
					'title'   => $existing_email_subject,
					'subject' => $existing_email_subject,
					'content' => $existing_email_message,
				);

			}
		}

		if ( ! empty( $new_emails ) ) {
			update_option( 'wpum_email', $new_emails );
		}
	}

	/**
	 * Install default search fields within the directory.
	 *
	 * @return void
	 */
	private function install_search_fields() {

		global $wpdb;

		$search_fields = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wpum_search_fields" ); // phpcs:ignore

		if ( is_array( $search_fields ) && empty( $search_fields ) ) {
			wpum_setup_default_custom_search_fields();
		}
	}

	/**
	 * Install the default registration form.
	 *
	 * @return void
	 */
	private function install_registration_form() {

		global $wpdb;

		$reg_forms = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}wpum_registration_forms" ); // phpcs:ignore

		if ( is_array( $reg_forms ) && empty( $reg_forms ) ) {

			$default_form_id = WPUM()->registration_forms->insert(
				array(
					'name' => esc_html__( 'Default registration form', 'wp-user-manager' ),
				)
			);

			$fields = WPUM()->fields->get_fields();
			usort( $fields, function ( $a, $b ) {
				return $a->field_order > $b->field_order;
			} );
			$registration_fields = array();
			foreach ( $fields as $field ) {
				if ( '1' === $field->show_on_registration ) {
					$registration_fields[] = $field->id;
				}
			}

			$default_form = new WPUM_Registration_Form( $default_form_id );
			$default_form->add_meta( 'default', true );
			$default_form->add_meta( 'role', get_option( 'default_role' ) );
			$default_form->add_meta( 'fields', $registration_fields );

		}
	}

	/**
	 * Migrate directories.
	 *
	 * @return void
	 */
	public function migrate_directories() {

		$directories = new WP_Query(
			array(
				'status'         => 'any',
				'order'          => 'ASC',
				'post_type'      => 'wpum_directory',
				'posts_per_page' => 20,
			)
		);

		if ( $directories->have_posts() ) {

			while ( $directories->have_posts() ) {

				$directories->the_post();

				$directory_id = get_the_ID();

				// Get all the existing custom fields.
				$directory_roles        = get_post_meta( $directory_id, 'directory_roles', true );
				$display_search_form    = get_post_meta( $directory_id, 'display_search_form', true );
				$excluded_ids           = get_post_meta( $directory_id, 'excluded_ids', true );
				$profiles_per_page      = get_post_meta( $directory_id, 'profiles_per_page', true );
				$directory_template     = get_post_meta( $directory_id, 'directory_template', true );
				$display_sorter         = get_post_meta( $directory_id, 'display_sorter', true );
				$display_amount         = get_post_meta( $directory_id, 'display_amount', true );
				$default_sorting_method = get_post_meta( $directory_id, 'default_sorting_method', true );

				carbon_set_post_meta( $directory_id, 'directory_assigned_roles', $directory_roles );

				if ( $display_search_form ) {
					carbon_set_post_meta( $directory_id, 'directory_search_form', 'yes' );
				}

				carbon_set_post_meta( $directory_id, 'directory_excluded_users', $excluded_ids );
				carbon_set_post_meta( $directory_id, 'directory_profiles_per_page', $profiles_per_page );

				if ( $display_sorter ) {
					carbon_set_post_meta( $directory_id, 'directory_display_sorter', 'yes' );
				}
				if ( $display_amount ) {
					carbon_set_post_meta( $directory_id, 'directory_display_amount_filter', 'yes' );
				}

				carbon_set_post_meta( $directory_id, 'directory_sorting_method', $default_sorting_method );

			}

			wp_reset_postdata();

		}
	}

	/**
	 * The actual function that runs the upgrade.
	 *
	 * @return void
	 */
	public function upgrade() {
		$update_version = filter_input( INPUT_GET, 'wpum-plugin-updates', FILTER_UNSAFE_RAW );
		$update_version = sanitize_text_field( $update_version );

		if ( 'v202' === $update_version && current_user_can( 'manage_options' ) && ! get_option( 'v202_upgrade' ) ) {

			delete_option( 'wpum_completed_upgrades' );
			delete_option( 'wpumv2_upgrade_completed' );

			// Check if all tables are there.
			$tables = array(
				'fields'                => new WPUM_DB_Table_Fields(),
				'fieldmeta'             => new WPUM_DB_Table_Field_Meta(),
				'fieldsgroups'          => new WPUM_DB_Table_Fields_Groups(),
				'registrationforms'     => new WPUM_DB_Table_Registration_Forms(),
				'registrationformsmeta' => new WPUM_DB_Table_Registration_Forms_Meta(),
				'searchfields'          => new WPUM_DB_Table_Search_Fields(),
			);

			foreach ( $tables as $key => $table ) {
				if ( ! $table->exists() ) {
					$table->create();
				}
			}

			update_option( 'wpum_version', WPUM_VERSION );

			$this->upgrade_page_options();
			$this->check_primary_group();
			$this->migrate_fields_groups();
			$this->migrate_fields();
			$this->install_cover_field();
			$this->install_search_fields();
			$this->install_registration_form();
			$this->migrate_emails();
			$this->migrate_directories();

			update_option( 'v202_upgrade', true );

			// translators: %s wp-admin URL
			$message = sprintf( __( 'Database upgrade completed. <a href="%s">Go back to your admin panel.</a>', 'wp-user-manager' ), admin_url() );

			wp_die( wp_kses_post( $message ), 'WPUM DB Update' );
		}
	}
}
