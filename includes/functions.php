<?php
/**
 * Functions that can be used everywhere.
 *
 * @package     wp-user-manager
 * @copyright   Copyright (c) 2018, Alessandro Tesoro
 * @license     https://opensource.org/licenses/gpl-license GNU Public License
 * @since       1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Retrieve pages from the database and cache them as transient.
 *
 * @param bool $force
 *
 * @return array
 */
function wpum_get_pages( $force = false ) {
	$pages = array();

	$transient = get_transient( 'wpum_get_pages' );

	if ( $transient && ! $force ) {
		$pages = $transient;
	} else {
		$available_pages = get_pages(
			array(
				'post_status'          => 'publish,private',
				'wpum_restrict_bypass' => true,
			)
		);
		if ( ! empty( $available_pages ) ) {
			foreach ( $available_pages as $page ) {
				$pages[] = array(
					'value' => $page->ID,
					'label' => $page->post_title,
				);
			}
			set_transient( 'wpum_get_pages', $pages, DAY_IN_SECONDS );
		}
	}

	return $pages;
}

/**
 * Get page options for redirects
 *
 * @return array|array[]
 */
function wpum_get_redirect_pages() {
	$pages = wpum_get_pages();

	if ( 'posts' === get_option( 'show_on_front' ) ) {
		$homepage = array(
			array(
				'value' => 'hp',
				'label' => __( 'Homepage', 'wp-user-manager' ),
			),
		);

		$pages = array_merge( $homepage, $pages );
	}

	return $pages;
}

/**
 * Retrieve the options for the available login methods.
 *
 * @return array
 */
function wpum_get_login_methods() {
	return apply_filters(
		'wpum_get_login_methods',
		array(
			'username'       => __( 'Username only', 'wp-user-manager' ),
			'email'          => __( 'Email only', 'wp-user-manager' ),
			'username_email' => __( 'Username or Email Address', 'wp-user-manager' ),
		)
	);
}

/**
 * Retrieve a list of all user roles and cache them into a transient.
 *
 * @param boolean $force set to true to get the latest
 * @param boolean $admin set to true to load the admin role too
 *
 * @return array
 */
function wpum_get_roles( $force = false, $admin = false ) {
	$roles = array();

	// One cache per list, so a list with the admin role never answers a call without it.
	$transient_key = $admin ? 'wpum_get_roles_admin' : 'wpum_get_roles';
	$transient     = get_transient( $transient_key );

	if ( $transient && ! $force ) {
		$roles = $transient;

		if ( ! $admin ) {
			// Caches written before the split can still hold the admin role.
			$roles = array_values( wp_list_filter( $roles, array( 'value' => 'administrator' ), 'NOT' ) );
		}
	} else {

		global $wp_roles;
		if ( ! isset( $wp_roles ) ) {
			return $roles;
		}

		$available_roles = $wp_roles->get_names();
		foreach ( $available_roles as $role_id => $role ) {
			if ( 'administrator' === $role_id && ! $admin ) {
				continue;
			}
			$roles[] = array(
				'value' => esc_attr( $role_id ),
				'label' => esc_html( $role ),
			);
		}
		set_transient( $transient_key, $roles, DAY_IN_SECONDS );

	}

	return $roles;
}

/**
 * Retrieve the setting that stores each WPUM core page.
 *
 * @return array Page => setting key.
 */
function wpum_get_core_page_options() {
	return array(
		'login'                     => 'login_page',
		'register'                  => 'registration_page',
		'password'                  => 'password_recovery_page',
		'account'                   => 'account_page',
		'profile'                   => 'profile_page',
		'registration-confirmation' => 'registration_redirect',
		'login-redirect'            => 'login_redirect',
		'logout-redirect'           => 'logout_redirect',
	);
}

/**
 * Retrieve the ID of a WPUM core page.
 *
 * @param string $page Available core pages are login, register, password, account, profile.
 *
 * @return int $page_id the ID of the requested page.
 */
function wpum_get_core_page_id( $page = null ) {

	if ( ! $page ) {
		return;
	}

	$options = wpum_get_core_page_options();
	$id      = is_string( $page ) && isset( $options[ $page ] ) ? wpum_get_option( $options[ $page ] ) : null;

	$id = is_array( $id ) ? $id[0] : false;

	return $id;
}

/**
 * Assign a page to a WPUM core page, such as the login or account page.
 *
 * @param string $page    A key from wpum_get_core_page_options(): login, register, password,
 *                        account, profile, registration-confirmation, login-redirect or logout-redirect.
 * @param int    $page_id A published or private page. 0 to unassign it.
 *
 * @return true|WP_Error
 */
function wpum_assign_core_page( $page, $page_id ) {
	$options = wpum_get_core_page_options();

	if ( ! is_string( $page ) || ! isset( $options[ $page ] ) ) {
		// translators: %s list of core pages
		return new WP_Error( 'wpum_unknown_core_page', sprintf( esc_html__( 'Unknown page. Use one of: %s', 'wp-user-manager' ), esc_html( implode( ', ', array_keys( $options ) ) ) ), array( 'status' => 400 ) );
	}

	$page_id = absint( $page_id );

	if ( ! $page_id ) {
		wpum_update_option( $options[ $page ], false );

		return wpum_check_core_page_saved( $page, false );
	}

	$post = get_post( $page_id );

	if ( ! $post || 'page' !== $post->post_type || ! in_array( $post->post_status, array( 'publish', 'private' ), true ) ) {
		return new WP_Error( 'wpum_invalid_core_page', esc_html__( 'The page must be a published or private page.', 'wp-user-manager' ), array( 'status' => 400 ) );
	}

	// Page settings are stored as a list, as the settings panel saves them.
	wpum_update_option( $options[ $page ], array( $page_id ) );

	return wpum_check_core_page_saved( $page, $page_id );
}

/**
 * Check that a core page assignment was saved. Saving reports failure both when
 * it fails and when the value was already stored, so read the value back.
 *
 * @param string    $page
 * @param int|false $page_id The page that should be assigned, or false for none.
 *
 * @return true|WP_Error
 */
function wpum_check_core_page_saved( $page, $page_id ) {
	$saved = wpum_get_core_page_id( $page );
	$saved = $saved ? (int) $saved : false;

	if ( $saved !== $page_id ) {
		return new WP_Error( 'wpum_core_page_not_saved', esc_html__( 'The page could not be saved.', 'wp-user-manager' ), array( 'status' => 500 ) );
	}

	return true;
}

/**
 * Pluck a certain field out of each object in a list.
 *
 * This has the same functionality and prototype of
 * array_column() (PHP 5.5) but also supports objects.
 *
 * @param array      $list      List of objects or arrays
 * @param int|string $field     Field from the object to place instead of the entire object
 * @param int|string $index_key Optional. Field from the object to use as keys for the new array.
 *                              Default null.
 *
 * @return array Array of found values. If `$index_key` is set, an array of found values with keys
 *               corresponding to `$index_key`. If `$index_key` is null, array keys from the original
 *               `$list` will be preserved in the results.
 */
function wpum_list_pluck( $list, $field, $index_key = null ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.listFound -- Public API, cannot rename.
	if ( ! $index_key ) {
		/**
		 * This is simple. Could at some point wrap array_column()
		 * if we knew we had an array of arrays.
		 */
		foreach ( $list as $key => $value ) {
			if ( is_object( $value ) ) {
				if ( isset( $value->$field ) ) {
					$list[ $key ] = $value->$field;
				}
			} elseif ( isset( $value[ $field ] ) ) {
					$list[ $key ] = $value[ $field ];
			}
		}

		return $list;
	}

	/*
	 * When index_key is not set for a particular item, push the value
	 * to the end of the stack. This is how array_column() behaves.
	 */
	$newlist = array();
	foreach ( $list as $value ) {
		if ( is_object( $value ) ) {
			if ( isset( $value->$index_key ) ) {
				$newlist[ $value->$index_key ] = $value->$field;
			} else {
				$newlist[] = $value->$field;
			}
		} elseif ( isset( $value[ $index_key ] ) ) {
				$newlist[ $value[ $index_key ] ] = $value[ $field ];
		} else {
			$newlist[] = $value[ $field ];
		}
	}
	$list = $newlist;

	return $list;
}

/**
 * Retrieve the correct label for the login form.
 *
 * @return string
 */
function wpum_get_login_label() {

	$label        = esc_html__( 'Username', 'wp-user-manager' );
	$login_method = wpum_get_option( 'login_method' );

	if ( 'email' === $login_method ) {
		$label = esc_html__( 'Email', 'wp-user-manager' );
	} elseif ( 'username_email' === $login_method ) {
		$label = esc_html__( 'Username or Email Address', 'wp-user-manager' );
	}

	return $label;
}

/**
 * Get redirect URL by option name
 *
 * @param string $option
 *
 * @return string
 */
function wpum_get_redirect_option_url( $option ) {
	$redirect_to = wpum_get_option( $option );
	$url         = false;

	if ( ! empty( $redirect_to ) && is_array( $redirect_to ) ) {
		if ( 'hp' === $redirect_to[0] ) {
			$url = home_url();
		} else {
			$page_id = apply_filters( 'wpum_redirect_page_id', $redirect_to[0], $option );
			$url     = get_permalink( $page_id );
		}
	}

	return apply_filters( 'wpum_get_' . $option, esc_url( $url ) );
}

/**
 * Retrieve the url where to redirect the user after login.
 *
 * @return string
 */
function wpum_get_login_redirect() {
	return wpum_get_redirect_option_url( 'login_redirect' );
}

/**
 * Retrieve the url where to redirect the user after registration.
 *
 * @return string
 */
function wpum_get_registration_redirect() {
	return wpum_get_redirect_option_url( 'registration_redirect' );
}


/**
 * Retrieve the url where to send logged in users who visit the login or
 * registration page.
 *
 * @return string
 */
function wpum_get_logged_in_redirect() {
	return wpum_get_redirect_option_url( 'logged_in_redirect' );
}

/**
 * Retrieve the url where to redirect the user after logout.
 *
 * @return string
 */
function wpum_get_logout_redirect() {
	return wpum_get_redirect_option_url( 'logout_redirect' );
}

/**
 * Replace during email parsing characters.
 *
 * @param string $str
 *
 * @return false|string
 */
function wpum_starmid( $str ) {
	switch ( strlen( $str ) ) {
		case 0:
			return false;
		case 1:
			return $str;
		case 2:
			return $str[0] . '*';
		default:
			return $str[0] . str_repeat( '*', strlen( $str ) - 2 ) . substr( $str, - 1 );
	}
}

/**
 * Mask an email address.
 *
 * @param string $email_address
 *
 * @return false|string
 */
function wpum_mask_email_address( $email_address ) {

	if ( ! filter_var( $email_address, FILTER_VALIDATE_EMAIL ) ) {
		return false;
	}

	list( $u, $d ) = explode( '@', $email_address );

	$d   = explode( '.', $d );
	$tld = array_pop( $d );
	$d   = implode( '.', $d );

	return wpum_starmid( $u ) . '@' . wpum_starmid( $d ) . ".$tld";
}

/**
 * Mask a public name that's an email address, when the site masks them. The user
 * themselves and anyone who can list users still see it in full.
 *
 * @param string $name
 * @param int    $user_id The user the name belongs to.
 *
 * @return string
 */
function wpum_mask_public_email( $name, $user_id ) {
	if ( ! wpum_get_option( 'obfuscate_display_name_emails' ) ) {
		return $name;
	}

	// WordPress stores these names with special characters escaped.
	$email = wp_specialchars_decode( $name, ENT_QUOTES );

	if ( ! is_email( $email ) ) {
		return $name;
	}

	$current_user_id = get_current_user_id();

	if ( ( $current_user_id && $current_user_id === (int) $user_id ) || current_user_can( 'list_users' ) ) {
		return $name;
	}

	return wpum_mask_email_address( $email );
}

/**
 * Check if registrations are enabled on the site.
 *
 * @return boolean
 */
function wpum_is_registration_enabled() {
	$enabled = get_option( 'users_can_register' );

	return apply_filters( 'wpum_registration_enabled', $enabled );
}

/**
 * Retrieve an array of disabled usernames.
 *
 * @return array
 */
function wpum_get_disabled_usernames() {
	$usernames = array();
	if ( wpum_get_option( 'exclude_usernames' ) ) {
		$list = trim( wpum_get_option( 'exclude_usernames' ) );
		$list = explode( "\n", str_replace( "\r", '', $list ) );
		foreach ( $list as $username ) {
			$usernames[] = strtolower( $username );
		}
	}

	return array_flip( $usernames );
}

/**
 * Programmatically log a user in given an email address or user id.
 *
 * This function should usually be followed by a redirect.
 *
 * @param mixed $email_or_id
 *
 * @return void
 */
function wpum_log_user_in( $email_or_id ) {

	$get_by = 'id';

	if ( is_email( $email_or_id ) ) {
		$get_by = 'email';
	}

	$user     = get_user_by( $get_by, $email_or_id );
	$user_id  = $user->ID;
	$username = $user->user_login;

	wp_set_current_user( $user_id, $username );
	wp_set_auth_cookie( $user_id );
	do_action( 'wp_login', $username, $user );
}

/**
 * Send the registration confirmation email to a given user id.
 * Display the randomly generated password if any is given.
 *
 * @param int   $user_id
 * @param mixed $psw
 * @param bool  $password_reset_key
 *
 * @return void
 */
function wpum_send_registration_confirmation_email( $user_id, $psw = false, $password_reset_key = false ) {
	if ( ! $user_id ) {
		return;
	}

	$user = get_user_by( 'id', $user_id );

	if ( ! $user instanceof WP_User || empty( $user->data->user_email ) ) {
		return;
	}

	wpum_send_registration_admin_email( $user );

	$registration_confirmation_email = wpum_get_email( 'registration_confirmation', $user_id );

	if ( ! is_array( $registration_confirmation_email ) || empty( $registration_confirmation_email ) ) {
		return;
	}

	if ( ! apply_filters( 'wpum_send_registration_user_email', true ) ) {
		return;
	}

	$emails = new WPUM_Emails();
	$emails->__set( 'user_id', $user_id );
	$emails->__set( 'user_login', $user->user_login );
	$emails->__set( 'heading', $registration_confirmation_email['title'] );

	if ( ! empty( $psw ) ) {
		$emails->__set( 'plain_text_password', $psw );
	}

	if ( $password_reset_key ) {
		$emails->__set( 'password_reset_key', $password_reset_key );
	}

	$email   = $user->data->user_email;
	$subject = $registration_confirmation_email['subject'];
	$message = $registration_confirmation_email['content'];

	$attachments = apply_filters( 'wpum_user_registration_confirmation_email_attachments', array(), $user );

	$emails->send( $email, $subject, $message, $attachments );
	$emails->__set( 'plain_text_password', null );
}

/**
 * The roles to use when deciding what content a user can see. Integrations can
 * withhold roles, e.g. while a payment is outstanding.
 *
 * @param WP_User|null $user Defaults to the current user.
 *
 * @return array
 */
function wpum_get_user_access_roles( $user = null ) {
	$user  = $user ? $user : wp_get_current_user();
	$roles = ( $user && $user->exists() ) ? (array) $user->roles : array();

	return (array) apply_filters( 'wpum_user_access_roles', $roles, $user );
}

/**
 * Whether a role has a capability the current user doesn't have, when nothing else limits
 * which roles they may give.
 *
 * WordPress lists every role in get_editable_roles() unless a plugin filters it, so
 * without this a user who can promote users could give the administrator role to
 * themselves or to another account they control. When a plugin does limit the list,
 * its rules decide, as they do in WordPress, except for a role that can manage options:
 * the plugin may only be hiding an unrelated role. Users who can manage options can already
 * make every new user an administrator, and network user managers can on multisite,
 * so they're exempt.
 *
 * @param string $role
 *
 * @return bool
 */
function wpum_role_exceeds_current_user( $role ) {
	if ( current_user_can( 'manage_options' ) || ( is_multisite() && current_user_can( 'manage_network_users' ) ) ) {
		return false;
	}

	if ( ! function_exists( 'get_editable_roles' ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
	}

	$role_object = get_role( $role );
	if ( ! $role_object ) {
		return true;
	}

	$caps = array_filter( $role_object->capabilities );

	if ( ! empty( $caps['manage_options'] ) ) {
		return true;
	}

	if ( array_diff_key( wp_roles()->roles, get_editable_roles() ) ) {
		return false;
	}

	$user = wp_get_current_user();

	foreach ( array_keys( $caps ) as $cap ) {
		// The legacy user levels up to an editor's, which custom roles rarely have.
		if ( preg_match( '/^level_[0-7]$/', $cap ) ) {
			continue;
		}

		// What the user can do now, including what user_has_cap filters grant or deny.
		if ( current_user_can( $cap ) ) {
			continue;
		}

		// WordPress refuses these two whoever has them, unfiltered_html on multisite and manage_links
		// while the link manager is off, so it's enough that the user's own roles include them.
		if ( in_array( $cap, array( 'unfiltered_html', 'manage_links' ), true ) && ! empty( $user->allcaps[ $cap ] ) && in_array( 'do_not_allow', map_meta_cap( $cap, $user->ID ), true ) ) {
			continue;
		}

		return true;
	}

	return false;
}

/**
 * @param array   $roles
 * @param WP_User $user
 * @param array   $remove_whitelist
 */
function wpum_update_roles( $roles, $user, $remove_whitelist = array() ) {
	$current_roles = $user->roles;

	if ( empty( $roles ) || ! is_array( $roles ) ) {
		return;
	}

	// Remove unselected roles
	foreach ( $current_roles as $role ) {
		if ( ( empty( $remove_whitelist ) || in_array( $role, $remove_whitelist, true ) ) && ! in_array( $role, $roles, true ) ) {
			$user->remove_role( $role );
		}
	}

	// Add new roles
	foreach ( $roles as $role ) {
		if ( ! in_array( $role, $current_roles, true ) ) {
			$user->add_role( $role );
		}
	}
}

/**
 * @param \WP_User $user
 */
function wpum_send_registration_admin_email( $user ) {
	$registration_admin_email = wpum_get_email( 'registration_admin_notification', $user->ID );

	if ( ! is_array( $registration_admin_email ) || empty( $registration_admin_email ) ) {
		return;
	}

	// Send notification to admin if not disabled.
	$disable_admin_email = wpum_get_option( 'disable_admin_register_email' );
	if ( $disable_admin_email || ! apply_filters( 'wpum_send_registration_admin_email', true ) ) {
		return;
	}

	$emails = new WPUM_Emails();
	$emails->__set( 'user_id', $user->ID );
	$emails->__set( 'user_login', $user->user_login );
	$emails->__set( 'heading', apply_filters( 'wpum_admin_registration_confirmation_email_subject', $registration_admin_email['title'], $user ) );

	$email   = apply_filters( 'wpum_admin_registration_confirmation_email_recipient', get_option( 'admin_email' ) );
	$subject = apply_filters( 'wpum_admin_registration_confirmation_email_subject', $registration_admin_email['subject'], $user );
	$message = apply_filters( 'wpum_admin_registration_confirmation_email_message', $registration_admin_email['content'], $user );

	$attachments = apply_filters( 'wpum_admin_registration_confirmation_email_attachments', array(), $user );

	$emails->send( $email, $subject, $message, $attachments );
}

/**
 * Prepare file information for upload.
 *
 * @param array $file_data
 *
 * @return array
 */
function wpum_prepare_uploaded_files( $file_data ) {
	$files_to_upload = array();
	if ( is_array( $file_data['name'] ) ) {
		foreach ( $file_data['name'] as $file_data_key => $file_data_value ) {
			if ( $file_data['name'][ $file_data_key ] ) {
				$type              = wp_check_filetype( $file_data['name'][ $file_data_key ] ); // Map mime type to one WordPress recognises
				$files_to_upload[] = array(
					'name'     => $file_data['name'][ $file_data_key ],
					'type'     => $type['type'],
					'tmp_name' => $file_data['tmp_name'][ $file_data_key ],
					'error'    => $file_data['error'][ $file_data_key ],
					'size'     => $file_data['size'][ $file_data_key ],
				);
			}
		}
	} else {
		$type              = wp_check_filetype( $file_data['name'] ); // Map mime type to one WordPress recognises
		$file_data['type'] = $type['type'];
		$files_to_upload[] = $file_data;
	}

	return apply_filters( 'wpum_prepare_uploaded_files', $files_to_upload );
}

/**
 * Records a file uploaded by wpum_upload_file() during this request.
 *
 * Lets a form handler remove what its own submission uploaded when the
 * submission fails, see wpum_delete_request_uploads().
 *
 * @param string $path Absolute path of the uploaded file.
 * @param string $url  URL of the uploaded file.
 *
 * @return void
 */
function wpum_track_request_upload( $path, $url ) {
	global $wpum_request_uploads;

	if ( ! is_array( $wpum_request_uploads ) ) {
		$wpum_request_uploads = array();
	}

	$wpum_request_uploads[] = array(
		'path' => $path,
		'url'  => $url,
	);
}

/**
 * Number of files uploaded by wpum_upload_file() so far in this request.
 *
 * Take this before processing a form's fields, and pass it to
 * wpum_delete_request_uploads() to remove only that form's uploads.
 *
 * @return int
 */
function wpum_count_request_uploads() {
	global $wpum_request_uploads;

	return is_array( $wpum_request_uploads ) ? count( $wpum_request_uploads ) : 0;
}

/**
 * Deletes files uploaded by wpum_upload_file() during this request.
 *
 * @param int $offset Only delete uploads recorded after this many, from wpum_count_request_uploads().
 *
 * @return array The deleted uploads, each an array with 'path' and 'url'.
 */
function wpum_delete_request_uploads( $offset = 0 ) {
	global $wpum_request_uploads;

	if ( ! is_array( $wpum_request_uploads ) ) {
		return array();
	}

	$offset  = max( 0, (int) $offset );
	$deleted = array_slice( $wpum_request_uploads, $offset );

	$wpum_request_uploads = array_slice( $wpum_request_uploads, 0, $offset );

	foreach ( $deleted as $upload ) {
		if ( ! empty( $upload['path'] ) && file_exists( $upload['path'] ) ) {
			wp_delete_file( $upload['path'] );
		}
	}

	return $deleted;
}

/**
 * Uploads a file using WordPress file API.
 *
 * @param array|WP_Error      $file Array of $_FILE data to upload.
 * @param string|array|object $args Optional arguments
 *
 * @return stdClass|WP_Error Object containing file information, or error
 */
function wpum_upload_file( $file, $args = array() ) {
	global $wpum_upload, $wpum_uploading_file;
	include_once ABSPATH . 'wp-admin/includes/file.php';
	include_once ABSPATH . 'wp-admin/includes/media.php';
	$args                = wp_parse_args(
		$args,
		array(
			'file_key'           => '',
			'file_label'         => '',
			'allowed_mime_types' => '',
		)
	);
	$wpum_upload         = true;
	$wpum_uploading_file = $args['file_key'];
	$uploaded_file       = new stdClass();
	if ( '' === $args['allowed_mime_types'] ) {
		$allowed_mime_types = wpum_get_allowed_mime_types( $wpum_uploading_file );
	} else {
		$allowed_mime_types = $args['allowed_mime_types'];
	}

	$file = apply_filters( 'wpum_upload_file_pre_upload', $file, $args, $allowed_mime_types );

	if ( is_wp_error( $file ) ) {
		return $file;
	}

	$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
	if ( ! $check['ext'] || ! $check['type'] ) {
		return new WP_Error( 'upload', __( 'Sorry, you are not allowed to upload this file type.', 'wp-user-manager' ) );
	}

	if ( ! in_array( $file['type'], $allowed_mime_types, true ) ) {
		if ( $args['file_label'] ) {
			/* translators: %1$s: file label %2$s: file type  %3$s: allowed types */
			return new WP_Error( 'upload', sprintf( __( '"%1$s" (filetype %2$s) needs to be one of the following file types: %3$s', 'wp-user-manager' ), $args['file_label'], $file['type'], implode( ', ', array_keys( $allowed_mime_types ) ) ) );
		} else {
			/* translators: %s: allowed file types */
			return new WP_Error( 'upload', sprintf( __( 'Uploaded files need to be one of the following file types: %s', 'wp-user-manager' ), implode( ', ', array_keys( $allowed_mime_types ) ) ) );
		}
	} else {
		$upload = wp_handle_upload( $file, apply_filters( 'submit_wpum_wp_handle_upload_overrides', array( 'test_form' => false ) ) );
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'upload', $upload['error'] );
		} else {
			$uploaded_file->url       = $upload['url'];
			$uploaded_file->file      = $upload['file'];
			$uploaded_file->name      = basename( $upload['file'] );
			$uploaded_file->type      = $upload['type'];
			$uploaded_file->size      = $file['size'];
			$uploaded_file->extension = substr( strrchr( $uploaded_file->name, '.' ), 1 );

			wpum_track_request_upload( $uploaded_file->file, $uploaded_file->url );
		}
	}
	$wpum_upload         = false;
	$wpum_uploading_file = '';

	return $uploaded_file;
}

/**
 * Returns mime types specifically for WPUm.
 *
 * @param string $field
 *
 * @return array
 */
function wpum_get_allowed_mime_types( $field = '' ) {
	if ( 'current_user_avatar' === $field ) {
		$allowed_mime_types = array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'gif'          => 'image/gif',
			'png'          => 'image/png',
		);
	} else {
		$allowed_mime_types = array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'gif'          => 'image/gif',
			'png'          => 'image/png',
			'pdf'          => 'application/pdf',
			'doc'          => 'application/msword',
			'docx'         => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		);
	}

	return apply_filters( 'wpum_mime_types', $allowed_mime_types, $field );
}

/**
 * Sort an array by the priority key value.
 *
 * @param array $a
 * @param array $b
 *
 * @return int
 */
function wpum_sort_array_by_priority( $a, $b ) {
	if ( ! isset( $a['priority'] ) ) {
		return 1;
	}

	if ( ! isset( $b['priority'] ) ) {
		return - 1;
	}

	if ( $a['priority'] === $b['priority'] ) {
		return 0;
	}

	return ( $a['priority'] < $b['priority'] ) ? - 1 : 1;
}

/**
 * Retrieve the url of a given account tab.
 *
 * @param string $step_key
 *
 * @return string
 */
function wpum_get_account_tab_url( $step_key ) {

	$tab_url = trailingslashit( get_permalink() );

	if ( 'logout' === $step_key ) {
		$tab_url = wp_logout_url();
	} elseif ( 'view' === $step_key ) {
		$tab_url = get_permalink( wpum_get_core_page_id( 'profile' ) );
	} else {
		$tab_url = $tab_url . rawurlencode( $step_key );
	}

	return apply_filters( 'wpum_get_account_tab_url', $tab_url, $step_key );
}

/**
 * Verify if a given account tab is currently active.
 *
 * @param string $step_key
 * @param string $first_tab
 *
 * @return boolean
 */
function wpum_is_account_tab_active( $step_key, $first_tab ) {
	$active = ! empty( get_query_var( 'tab' ) ) && get_query_var( 'tab' ) === $step_key;

	if ( ! get_query_var( 'tab' ) && $step_key === $first_tab ) {
		$active = true;
	}

	return $active;
}

/**
 * Retrieve the list of tabs for the account page.
 *
 * @return array
 */
function wpum_get_account_page_tabs() {

	$tabs = array(
		'settings' => array(
			'name'     => esc_html__( 'Settings', 'wp-user-manager' ),
			'priority' => 0,
		),
		'password' => array(
			'name'     => esc_html__( 'Password', 'wp-user-manager' ),
			'priority' => 800,
		),
		'view'     => array(
			'name'     => esc_html__( 'View Profile', 'wp-user-manager' ),
			'priority' => 900,
		),
		'logout'   => array(
			'name'     => esc_html__( 'Logout', 'wp-user-manager' ),
			'priority' => 999,
		),
	);

	if ( ! wpum_get_core_page_id( 'profile' ) || boolval( wpum_get_option( 'disable_profiles' ) ) === true ) {
		unset( $tabs['view'] );
	}

	if ( wpum_get_option( 'members_can_set_privacy' ) ) {
		$tabs['privacy'] = array(
			'name'     => esc_html__( 'Profile Privacy', 'wp-user-manager' ),
			'priority' => 700,
		);
	}

	$tabs = apply_filters( 'wpum_get_account_page_tabs', $tabs );

	uasort( $tabs, 'wpum_sort_array_by_priority' );

	return $tabs;
}

/**
 * Retrieve the full hierarchy of a given page or post.
 *
 * @param int $page_id
 *
 * @return array
 */
function wpum_get_full_page_hierarchy( $page_id ) {

	$page = get_post( $page_id );

	if ( empty( $page ) ) {
		return array();
	}

	$return         = array();
	$page_obj       = array();
	$page_obj['id'] = $page_id;
	$return[]       = $page_obj;

	if ( $page->post_parent > 0 ) {
		$return = array_merge( $return, wpum_get_full_page_hierarchy( $page->post_parent ) );
	}

	return $return;
}

/**
 * Get a list of available permalink structures.
 *
 * @return array of all the structures.
 * @since 1.0.0
 */
function wpum_get_permalink_structures() {

	$structures = array(
		'user_id'  => array(
			'name'   => 'user_id',
			'label'  => _x( 'Display user ID', 'Permalink structure', 'wp-user-manager' ),
			'sample' => '123',
		),
		'username' => array(
			'name'   => 'username',
			'label'  => _x( 'Display username', 'Permalink structure', 'wp-user-manager' ),
			'sample' => _x( 'username', 'Example of permalink setting', 'wp-user-manager' ),
		),
		'nickname' => array(
			'name'   => 'nickname',
			'label'  => _x( 'Display nickname', 'Permalink structure', 'wp-user-manager' ),
			'sample' => _x( 'nickname', 'Example of permalink setting', 'wp-user-manager' ),
		),
	);

	return apply_filters( 'wpum_get_permalink_structures', $structures );
}

/**
 * Retrieve the currently queried profile.
 * If no profile is queried and the user is currently logged in,
 * retrieve the current user id.
 *
 * @return mixed
 */
function wpum_get_queried_user() {

	$queried_user = get_query_var( 'profile', false );

	return $queried_user;
}

/**
 * Always retrieve the id of a queried user.
 *
 * @return mixed
 */
function wpum_get_queried_user_id() {

	$queried_user = urldecode( wpum_get_queried_user() );

	$user_id                     = false;
	$profile_permalink_structure = get_option( 'wpum_permalink', 'user_id' );

	if ( ! $queried_user && is_user_logged_in() ) {
		return get_current_user_id();
	}

	// A user whose login or nickname is left out of their profile URL, by ID.
	$id_slug_user = wpum_parse_profile_id_slug( $queried_user );

	if ( null !== $id_slug_user && in_array( $profile_permalink_structure, array( 'username', 'nickname' ), true ) ) {
		return $id_slug_user ? wpum_get_user_id_from_profile_id_slug( $id_slug_user, $profile_permalink_structure ) : false;
	}

	switch ( $profile_permalink_structure ) {
		case 'user_id':
			$user    = get_user_by( 'id', $queried_user );
			$user_id = $user instanceof WP_User ? absint( $user->data->ID ) : false;
			break;
		case 'username':
			$user    = get_user_by( 'login', $queried_user );
			$user_id = $user instanceof WP_User ? absint( $user->data->ID ) : false;
			break;
		case 'nickname':
			$args       = array(
				'meta_key'   => 'nickname',
				'meta_value' => $queried_user,
			);
			$user_query = new WP_User_Query( $args );
			$user_query = $user_query->get_results();

			if ( is_array( $user_query ) && ! empty( $user_query ) ) {
				$user_id = absint( $user_query[0]->data->ID );
			}

			break;
	}

	// Profile URLs made before 2.10.10 had the bare ID, which a matching login or nickname comes before.
	if ( ! $user_id && ctype_digit( $queried_user ) ) {
		$user_id = wpum_get_user_id_from_profile_id_slug( $queried_user, $profile_permalink_structure );
	}

	return $user_id;
}

/**
 * The part of a profile URL that stands for a user whose login or nickname is left
 * out of it: a tilde and the user ID. A tilde can't be part of a login, and a nickname
 * of this form is left out too, so it can't be mistaken for another user's name.
 *
 * @see wpum_get_profile_url()
 *
 * @param int $user_id User ID.
 *
 * @return string
 */
function wpum_get_profile_id_slug( $user_id ) {
	return '~' . absint( $user_id );
}

/**
 * The user ID in a profile URL part made by wpum_get_profile_id_slug().
 *
 * @param string $slug Part of a profile URL.
 *
 * @return int|false|null The user ID, false for an ID of 0, or null when the slug isn't of that form.
 */
function wpum_parse_profile_id_slug( $slug ) {
	if ( ! is_string( $slug ) || ! preg_match( '/^~([0-9]+)$/D', $slug, $matches ) ) {
		return null;
	}

	$user_id = absint( $matches[1] );

	return $user_id ? $user_id : false;
}

/**
 * Whether a login or nickname is left out of profile URLs, and the user ID used instead.
 *
 * @param string $name Login, or nickname without HTML entities.
 *
 * @return bool
 */
function wpum_is_profile_name_replaced_by_id( $name ) {
	return is_email( $name ) || null !== wpum_parse_profile_id_slug( $name );
}

/**
 * Find the user for a profile URL that has their ID in place of their login or nickname.
 *
 * @see wpum_get_profile_url()
 *
 * @param int|string $slug                The user ID from the profile URL.
 * @param string     $permalink_structure The profile permalink structure.
 *
 * @return int|false
 */
function wpum_get_user_id_from_profile_id_slug( $slug, $permalink_structure ) {
	$user = get_user_by( 'id', $slug );

	if ( ! $user instanceof WP_User ) {
		return false;
	}

	if ( 'username' === $permalink_structure ) {
		$replaced = $user->user_login;
	} elseif ( 'nickname' === $permalink_structure ) {
		$replaced = wp_specialchars_decode( get_user_meta( $user->ID, 'nickname', true ), ENT_QUOTES );
	} else {
		return false;
	}

	return wpum_is_profile_name_replaced_by_id( $replaced ) ? absint( $user->ID ) : false;
}

/**
 * Check if the profile current user is visiting his own profile.
 *
 * @return boolean
 */
function wpum_is_own_profile() {
	return wpum_get_queried_user_id() === get_current_user_id();
}

/**
 * Retrieve the user url for a given user.
 *
 * A login or nickname that's an email address is replaced with the user's ID, so that
 * links to a profile don't publish the address. The ID has a tilde in front of it, so
 * it can't be mistaken for another user's login or nickname.
 *
 * @param object $user instance of WP_User ( $user->data )
 *
 * @return string
 */
function wpum_get_profile_url( $user ) {

	$page_url            = get_permalink( wpum_get_core_page_id( 'profile' ) );
	$permalink_structure = get_option( 'wpum_permalink', 'user_id' );
	$page_url            = rtrim( $page_url, '/' ) . '/';

	switch ( $permalink_structure ) {
		case 'user_id':
			$page_url .= rawurlencode( $user->ID );
			break;
		case 'username':
			$page_url .= rawurlencode( wpum_is_profile_name_replaced_by_id( $user->user_login ) ? wpum_get_profile_id_slug( $user->ID ) : $user->user_login );
			break;
		case 'nickname':
			$nickname  = get_user_meta( $user->ID, 'nickname', true );
			$page_url .= rawurlencode( wpum_is_profile_name_replaced_by_id( wp_specialchars_decode( $nickname, ENT_QUOTES ) ) ? wpum_get_profile_id_slug( $user->ID ) : $nickname );
			break;
	}

	return $page_url;
}

/**
 * Retrieve the tabs for the profile page.
 *
 * @return array
 */
function wpum_get_registered_profile_tabs() {

	$tabs = array(
		'about'    => array(
			'name'     => esc_html__( 'About', 'wp-user-manager' ),
			'priority' => 0,
		),
		'posts'    => array(
			'name'     => esc_html__( 'Posts', 'wp-user-manager' ),
			'priority' => 1,
		),
		'comments' => array(
			'name'     => esc_html__( 'Comments', 'wp-user-manager' ),
			'priority' => 2,
		),
	);

	if ( ! wpum_get_option( 'profile_posts' ) ) {
		unset( $tabs['posts'] );
	}
	if ( ! wpum_get_option( 'profile_comments' ) ) {
		unset( $tabs['comments'] );
	}

	$tabs = apply_filters( 'wpum_get_registered_profile_tabs', $tabs );

	uasort( $tabs, 'wpum_sort_array_by_priority' );

	return $tabs;
}

/**
 * Retrieve the url a profile tab for the given user.
 *
 * @param \WP_User $user
 * @param string   $tab
 *
 * @return string
 */
function wpum_get_profile_tab_url( $user, $tab ) {
	$url = wpum_get_profile_url( $user );

	$url .= '/' . $tab;

	return apply_filters( 'wpum_get_profile_tab_url', $url, $tab, $user );
}

/**
 * Retrieve the currently active profile tab.
 * If no profile tab is found active, automatically set the first found tab as active.
 *
 * @return string
 */
function wpum_get_active_profile_tab() {
	$registered  = wpum_get_registered_profile_tabs();
	$first_tab   = key( $registered );
	$profile_tab = get_query_var( 'tab', $first_tab );

	// Validate against registered tabs to prevent path traversal / LFI.
	if ( ! isset( $registered[ $profile_tab ] ) ) {
		$profile_tab = $first_tab;
	}

	return $profile_tab;
}

/**
 * Grab posts submitted by a user within a profile
 *
 * @param int    $user_id
 * @param string $post_type
 *
 * @return false|WP_Query
 */
function wpum_get_posts_for_profile( $user_id, $post_type = 'post' ) {
	if ( ! $user_id ) {
		return false;
	}

	$paged = ( get_query_var( 'paged' ) ) ? get_query_var( 'paged' ) : 1;

	$args = apply_filters(
		'wpum_get_posts_for_profile',
		array(
			'post_type'   => $post_type,
			'author'      => $user_id,
			'paged'       => $paged,
			'post_status' => 'publish',
		)
	);

	$query = new WP_Query( $args );

	return $query;
}

/**
 * Retrieve comments submitted by a given user.
 *
 * @param string $user_id
 *
 * @return false|int|int[]|WP_Comment[]
 */
function wpum_get_comments_for_profile( $user_id ) {

	if ( ! $user_id ) {
		return false;
	}

	$comments = array();
	$per_page = wpum_get_option( 'number_of_comments', 10 );
	$paged    = ( get_query_var( 'paged' ) ) ? get_query_var( 'paged' ) : 1;
	$offset   = ( ( $paged - 1 ) * $per_page );

	$args = apply_filters(
		'wpum_get_comments_for_profile',
		array(
			'user_id' => $user_id,
			'status'  => 'approve',
			'number'  => $per_page,
			'offset'  => $offset,
		)
	);

	$comment_count = get_comments(
		array(
			'user_id' => $args['user_id'],
			'status'  => $args['status'],
			'count'   => true,
		)
	);

	$num_pages = ceil( $comment_count / $per_page );

	$comments['current'] = $paged;
	$comments['total']   = $num_pages;
	$comments['items']   = get_comments( $args );

	return $comments;
}

/**
 * Checks if guests can view profiles.
 *
 * @param int $user_id
 *
 * @return bool
 */
function wpum_guests_can_view_profiles( $user_id ) {
	if ( \WPUM\carbon_get_user_meta( $user_id, 'hide_profile_guests' ) ) {
		return false;
	}

	return wpum_get_option( 'guests_can_view_profiles' );
}

/**
 * Checks if members can view profiles.
 *
 * @param int $user_id
 *
 * @return bool
 */
function wpum_members_can_view_profiles( $user_id ) {
	if ( \WPUM\carbon_get_user_meta( $user_id, 'hide_profile_members' ) ) {
		return false;
	}

	return wpum_get_option( 'members_can_view_profiles' );
}

/**
 * Whether a user has hidden their profile from the current visitor, with the
 * "Hide profile from guests" or "Hide profile from members" privacy setting.
 * Users always see their own profile, and so do administrators.
 *
 * @param int $user_id
 *
 * @return bool
 */
function wpum_is_profile_hidden_from_current_user( $user_id ) {
	$user_id = absint( $user_id );

	if ( ! $user_id || get_current_user_id() === $user_id || current_user_can( 'manage_options' ) ) {
		return false;
	}

	$setting = is_user_logged_in() ? 'hide_profile_members' : 'hide_profile_guests';

	return (bool) \WPUM\carbon_get_user_meta( $user_id, $setting );
}

/**
 * IDs of the users who have hidden their profile from the current visitor.
 *
 * @return int[]
 */
function wpum_get_users_hidden_from_current_user() {
	if ( current_user_can( 'manage_options' ) ) {
		return array();
	}

	// meta_key rather than meta_query: Carbon Fields rewrites meta_query keys on pre_get_users.
	$user_ids = get_users(
		array(
			'fields'       => 'ID',
			'meta_key'     => is_user_logged_in() ? '_hide_profile_members' : '_hide_profile_guests', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'   => '', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'meta_compare' => '!=',
			'exclude'      => array( get_current_user_id() ),
		)
	);

	return array_map( 'absint', $user_ids );
}

/**
 * Encodes square brackets in HTML so WordPress doesn't run them as shortcodes when
 * the HTML ends up in post content before do_shortcode runs on it, as Elementor
 * widget output does. The browser decodes the entities in text and attribute values.
 * Script and style contents are left as they are, because entities are not decoded there.
 *
 * The entities are zero-padded because the HTML can be rendered inside a do_shortcode()
 * pass, as Elementor's element cache does, and unescape_invalid_shortcodes() at the end
 * of that pass turns &#91; and &#93; back into brackets. It leaves &#091; and &#093; alone.
 * Brackets that are already entities, such as &#91; in a profile field that esc_html()
 * leaves as it is, are rewritten the same way.
 *
 * @param string $output HTML.
 *
 * @return string
 */
function wpum_escape_shortcode_brackets( $output ) {
	if ( ! is_string( $output ) || ( false === strpos( $output, '[' ) && false === strpos( $output, ']' ) && false === strpos( $output, '&' ) ) ) {
		return $output;
	}

	$parts = preg_split( '#(<script\b[^>]*>.*?</script>|<style\b[^>]*>.*?</style>)#is', $output, -1, PREG_SPLIT_DELIM_CAPTURE );

	if ( false === $parts ) {
		return wpum_encode_shortcode_brackets( $output );
	}

	foreach ( $parts as $i => $part ) {
		if ( 1 === $i % 2 ) {
			continue;
		}

		$parts[ $i ] = wpum_encode_shortcode_brackets( $part );
	}

	return implode( '', $parts );
}

/**
 * Writes square brackets, and the character references for them, as &#091; and &#093;.
 *
 * Covers decimal and hexadecimal references in any case, with any number of leading
 * zeros and with or without the closing semicolon, and the named references.
 *
 * @see wpum_escape_shortcode_brackets()
 *
 * @param string $html HTML without script or style elements.
 *
 * @return string
 */
function wpum_encode_shortcode_brackets( $html ) {
	if ( false !== strpos( $html, '&' ) ) {
		$encoded = preg_replace(
			array(
				'/&#(?:0*91(?![0-9])|[xX]0*5[bB](?![0-9a-fA-F]));?|&(?:lsqb|lbrack);/i',
				'/&#(?:0*93(?![0-9])|[xX]0*5[dD](?![0-9a-fA-F]));?|&(?:rsqb|rbrack);/i',
			),
			array( '&#091;', '&#093;' ),
			$html
		);

		// Should the pattern fail, stop any numeric reference from being decoded.
		$html = is_string( $encoded ) ? $encoded : str_replace( '&#', '&amp;#', $html );
	}

	return str_replace( array( '[', ']' ), array( '&#091;', '&#093;' ), $html );
}

/**
 * Gets a list of users orderded by most recent registration date, leaving out
 * users who have hidden their profile from the current visitor.
 *
 * @param int $amount amount of users to load.
 *
 * @return array
 */
function wpum_get_recent_users( $amount ) {

	$args = array(
		'number'  => $amount,
		'order'   => 'DESC',
		'orderby' => 'registered',
		'exclude' => wpum_get_users_hidden_from_current_user(),
	);

	// The Query
	$user_query = new WP_User_Query( apply_filters( 'wpum_get_recent_users', $args ) );

	// Get the results
	$users = $user_query->get_results();

	return $users;
}

/**
 * Inline css for the fancy WPUM admin notices.
 *
 * @return void
 */
function wpum_custom_admin_notice_inline_css() {

	?>
	<style>
		.notice.wpum-notice {
			border-left-color: var(--wp-admin-theme-color, #008ec2) !important;
			padding: 20px;
		}

		.rtl .notice.wpum-notice {
			border-right-color: var(--wp-admin-theme-color, #008ec2) !important;
		}

		.notice.notice.wpum-notice .wpum-notice-inner {
			display: table;
			width: 100%;
		}

		.notice.wpum-notice .wpum-notice-inner .wpum-notice-icon,
		.notice.wpum-notice .wpum-notice-inner .wpum-notice-content,
		.notice.wpum-notice .wpum-notice-inner .wpum-install-now {
			display: table-cell;
			vertical-align: middle;
		}

		.notice.wpum-notice .wpum-notice-icon {
			color: #509ed2;
			font-size: 50px;
			width: 32px;
		}

		.notice.wpum-notice .wpum-notice-icon img {
			width: 32px;
		}

		.notice.wpum-notice .wpum-notice-content {
			padding: 0 40px 0 20px;
		}

		.notice.wpum-notice p {
			padding: 0;
			margin: 0;
		}

		.notice.wpum-notice h3 {
			margin: 0 0 5px;
		}

		.notice.wpum-notice .wpum-install-now {
			text-align: center;
		}

		.notice.wpum-notice .wpum-install-now .wpum-install-button {
			padding: 6px 50px;
			height: auto;
			line-height: 20px;
		}

		.notice.wpum-notice a.no-thanks {
			display: block;
			margin-top: 10px;
			color: #72777c;
			text-decoration: none;
		}

		.notice.wpum-notice a.no-thanks:hover {
			color: #444;
		}

		@media (max-width: 767px) {

			.notice.notice.wpum-notice .wpum-notice-inner {
				display: block;
			}

			.notice.wpum-notice {
				padding: 20px !important;
			}

			.notice.wpum-noticee .wpum-notice-inner {
				display: block;
			}

			.notice.wpum-notice .wpum-notice-inner .wpum-notice-content {
				display: block;
				padding: 0;
			}

			.notice.wpum-notice .wpum-notice-inner .wpum-notice-icon {
				display: none;
			}

			.notice.wpum-notice .wpum-notice-inner .wpum-install-now {
				margin-top: 20px;
				display: block;
				text-align: left;
			}

			.notice.wpum-notice .wpum-notice-inner .no-thanks {
				display: inline-block;
				margin-left: 15px;
			}
		}
	</style>
	<?php
}

/**
 * Setup the default custom user meta field keys within the database
 * for the directories.
 *
 * @return void
 */
function wpum_setup_default_custom_search_fields() {

	WPUM()->search_meta->insert(
		array(
			'meta_key' => 'first_name',
		)
	);

	WPUM()->search_meta->insert(
		array(
			'meta_key' => 'last_name',
		)
	);
}

/**
 * Retrieve a list of allowed users role on the registration page
 *
 * @param array $selected_roles
 *
 * @return array $roles An array of the roles
 */
function wpum_get_allowed_user_roles( $selected_roles = array() ) {
	global $wp_roles;

	if ( ! isset( $wp_roles ) ) {
		$wp_roles = new WP_Roles(); // phpcs:ignore
	}

	$user_roles         = array();
	$allowed_user_roles = is_array( $selected_roles ) ? $selected_roles : array( $selected_roles );

	foreach ( $allowed_user_roles as $role ) {
		$user_roles[ $role ] = $wp_roles->roles[ $role ]['name'];
	}

	return $user_roles;
}

/**
 * Retrieve a list of mime types options for the file fields editor.
 *
 * @return array
 */
function wpum_get_mime_types_for_selection() {

	$types = array();

	$mimes = get_allowed_mime_types();

	foreach ( $mimes as $key => $type ) {
		$types[] = array(
			'value' => $type,
			'name'  => $key,
		);
	}

	return $types;
}

if ( ! function_exists( 'wp_new_user_notification' ) ) {
	/**
	 * Sends WPUM email notification by replacing the core emails.
	 *
	 * @param string $user_id        the user id.
	 * @param string $plaintext_pass password.
	 *
	 * @return void
	 */
	function wp_new_user_notification( $user_id, $plaintext_pass = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Matches WordPress core function signature.

		$password_set_by_admin = false;
		if ( isset( $_POST['pass1-text'] ) ) { // phpcs:ignore
			$password_set_by_admin = filter_input( INPUT_POST, 'pass1-text' );
		}
		if ( empty( $password_set_by_admin ) && isset( $_POST['pass1'] ) ) { // phpcs:ignore
			$password_set_by_admin = filter_input( INPUT_POST, 'pass1' );
		}

		$password = false;
		if ( is_admin() && current_user_can( 'create_users' ) && $password_set_by_admin ) {
			$password = sanitize_text_field( $password_set_by_admin );
		}

		if ( empty( $password ) && isset( $_POST['password'] ) ) { // phpcs:ignore
			$password = sanitize_text_field( filter_input( INPUT_POST, 'password' ) );
		}

		if ( empty( $password ) ) {
			$password = apply_filters( 'wpum_new_user_notification_password', $password, $user_id );
		}

		if ( empty( $password ) && apply_filters( 'wpum_new_user_notification_generate_password', true, $user_id ) ) {
			$password = wp_generate_password( 24, true, true );
			wp_set_password( $password, $user_id );
		}

		$user               = get_user_by( 'id', $user_id );
		$password_reset_key = get_password_reset_key( $user );

		wpum_send_registration_confirmation_email( $user_id, $password, $password_reset_key );
	}
}

/**
 * Get a specific registration form or the default
 *
 * @param null|int $form_id
 *
 * @return WPUM_Registration_Form
 */
function wpum_get_registration_form( $form_id = null ) {
	if ( empty( $form_id ) ) {
		$form = WPUM()->registration_forms->get_forms();

		return $form[0];
	}

	return new \WPUM_Registration_Form( $form_id );
}

/**
 * @return array
 */
function wpum_get_display_name_options() {
	return array(
		array(
			'value' => 'display_username',
			'label' => 'Username',
		),
		array(
			'value' => 'display_firstname',
			'label' => 'First name',
		),
		array(
			'value' => 'display_lastname',
			'label' => 'Last name',
		),
		array(
			'value' => 'display_firstlast',
			'label' => 'First and last name',
		),
		array(
			'value' => 'display_lastfirst',
			'label' => 'Last and first name',
		),
	);
}

/**
 * @param string $content
 *
 * @return string
 */
function wpum_strip_slashes( $content ) {
	$content = preg_replace( "/\\\+'/", "'", $content );
	$content = preg_replace( '/\\\+"/', '"', $content );
	$content = preg_replace( '/\\\+/', '\\', $content );

	return $content;
}

/**
 * Returns true if the request is a REST API request.
 *
 * @return bool
 */
function wpum_is_rest_api_request() {
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return true;
	}

	if ( ! empty( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return true;
	}

	if ( empty( $_SERVER['REQUEST_URI'] ) || ! get_option( 'permalink_structure' ) ) {
		return false;
	}

	// Only the path counts: the query string can contain anything.
	$request_path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$rest_path    = wp_parse_url( trailingslashit( get_rest_url() ), PHP_URL_PATH );

	if ( ! is_string( $request_path ) || ! is_string( $rest_path ) ) {
		return false;
	}

	return 0 === strpos( trailingslashit( $request_path ), $rest_path );
}

/**
 * Returns true if the request's path is the URL's path and the request has every
 * query argument the URL has (for plain permalinks). Extra query arguments are
 * allowed, so this can't say which post WordPress will serve: once the query has
 * run, check the queried object.
 *
 * @param string $url
 *
 * @return bool
 */
function wpum_is_request_for_url( $url ) {
	if ( empty( $_SERVER['REQUEST_URI'] ) || empty( $url ) ) {
		return false;
	}

	$request_path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$url_path     = wp_parse_url( $url, PHP_URL_PATH );

	if ( ! is_string( $request_path ) || untrailingslashit( rawurldecode( $request_path ) ) !== untrailingslashit( rawurldecode( (string) $url_path ) ) ) {
		return false;
	}

	wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $url_args );

	foreach ( $url_args as $key => $value ) {
		if ( ! isset( $_GET[ $key ] ) || ! is_string( $_GET[ $key ] ) || wp_unslash( $_GET[ $key ] ) !== (string) $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return false;
		}
	}

	return true;
}

/**
 * Retrieve the capability required to manage WP User Manager.
 *
 * Filter it with `wpum_admin_pages_capability` to let another role manage the
 * plugin's settings, forms, fields and directories.
 *
 * @return string
 */
function wpum_get_admin_capability() {
	return apply_filters( 'wpum_admin_pages_capability', 'manage_options' );
}

/**
 * Check whether the current user can manage WP User Manager.
 *
 * @return bool
 */
function wpum_current_user_can_manage() {
	return current_user_can( wpum_get_admin_capability() );
}
