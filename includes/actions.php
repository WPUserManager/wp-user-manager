<?php
/**
 * Actions meant to be triggered everywhere.
 *
 * @package     wp-user-manager
 * @copyright   Copyright (c) 2018, Alessandro Tesoro
 * @license     https://opensource.org/licenses/gpl-license GNU Public License
 * @since       1.0.0
 */

use WPUM\Carbon_Fields\Container;
use WPUM\Carbon_Fields\Datastore\Empty_Datastore;
use WPUM\Carbon_Fields\Field;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Delete cached list of pages when a page is updated or created.
 * This is needed to refresh the list of available pages for the options panel.
 *
 * @param string $post_id
 * @return void
 */
function wpum_delete_pages_transient( $post_id ) {

	if ( wp_is_post_revision( $post_id ) ) {
		return;
	}

	delete_transient( 'wpum_get_pages' );
}
add_action( 'save_post_page', 'wpum_delete_pages_transient' );

/**
 * Delete cached list of pages when a page is deleted.
 *
 * @param int     $post_id
 * @param WP_Post $post
 *
 * @return void
 */
function wpum_delete_pages_transient_on_delete( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || 'page' !== $post->post_type ) {
		return;
	}

	delete_transient( 'wpum_get_pages' );
}

add_action( 'delete_post', 'wpum_delete_pages_transient_on_delete', 99, 2 );

/**
 * Add WPUM specific admin bar links.
 *
 * @param object $wp_admin_bar
 * @return void
 */
function wpum_admin_bar_menu( $wp_admin_bar ) {

	if ( ! wpum_current_user_can_manage() ) {
		return;
	}

	$args = array(
		'id'    => 'wpum_node',
		'href'  => admin_url( 'users.php' ),
		'title' => '<span class="ab-icon dashicons dashicons-admin-users" style="margin-top:2px"></span>' . esc_html__( ' Users', 'wp-user-manager' ),
	);
	$wp_admin_bar->add_node( $args );

	$args = array(
		'id'     => 'wpum_emails',
		'href'   => admin_url( 'users.php?page=wpum-emails' ),
		'title'  => esc_html__( 'Emails', 'wp-user-manager' ),
		'parent' => 'wpum_node',
	);
	$wp_admin_bar->add_node( $args );

	$args = array(
		'id'     => 'wpum_custom_fields',
		'href'   => admin_url( 'users.php?page=wpum-custom-fields' ),
		'title'  => esc_html__( 'Custom fields', 'wp-user-manager' ),
		'parent' => 'wpum_node',
	);
	$wp_admin_bar->add_node( $args );

	$args = array(
		'id'     => 'wpum_registration_forms',
		'href'   => admin_url( 'users.php?page=wpum-registration-forms' ),
		'title'  => esc_html__( 'Registration Forms', 'wp-user-manager' ),
		'parent' => 'wpum_node',
	);
	$wp_admin_bar->add_node( $args );

	$args = array(
		'id'     => 'wpum_settings',
		'href'   => admin_url( 'users.php?page=wpum-settings' ),
		'title'  => esc_html__( 'Settings', 'wp-user-manager' ),
		'parent' => 'wpum_node',
	);
	$wp_admin_bar->add_node( $args );
}
add_action( 'admin_bar_menu', 'wpum_admin_bar_menu', 100 );

/**
 * Hide admin bar from the frontend based on the selected roles.
 *
 * @return void
 */
function wpum_remove_admin_bar() {
	$excluded_roles = wpum_get_option( 'adminbar_roles' );

	if ( empty( $excluded_roles ) ) {
		return;
	}

	if ( ! is_user_logged_in() ) {
		return;
	}

	if ( is_admin() ) {
		return;
	}

	$user = wp_get_current_user();

	if ( empty( $user->roles ) || ! is_array( $user->roles ) ) {
		return;
	}

	foreach ( $user->roles as $user_role ) {
		if ( in_array( $user_role, $excluded_roles, true ) ) {
			show_admin_bar( false );

			return;
		}
	}
}
add_action( 'after_setup_theme', 'wpum_remove_admin_bar' );

/**
 * Handle redirecting users away from the wp-admin unless in allowed role.
 */
function wpum_restrict_wp_admin_dashboard_access() {
	if ( ! is_admin() ) {
		return;
	}

	if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
		return;
	}

	if ( ! is_user_logged_in() ) {
		return;
	}

	if ( current_user_can( 'manage_options' ) ) {
		return;
	}

	$excluded_roles = wpum_get_option( 'wp_admin_roles' );
	if ( empty( $excluded_roles ) ) {
		return;
	}

	$user = wp_get_current_user();
	if ( ! in_array( $user->roles[0], $excluded_roles, true ) ) {
		return;
	}

	$redirect = apply_filters( 'wpum_restrict_wp_admin_dashboard_access_redirect', home_url() );

	nocache_headers();
	wp_safe_redirect( $redirect );
	exit;
}

add_action( 'init', 'wpum_restrict_wp_admin_dashboard_access' );

/**
 * Restrict access to the wp-login.php registration page
 * and redirect to the WPUM registration page.
 *
 * @return void
 */
function wpum_restrict_wp_registration() {

	$registration_redirect = wpum_get_option( 'wp_login_signup_redirect' );

	if ( $registration_redirect ) {
		wp_safe_redirect( esc_url( get_permalink( $registration_redirect[0] ) ) );
		exit;
	}
}
add_action( 'login_form_register', 'wpum_restrict_wp_registration' );

/**
 * Restrict access to wp-login.php?action=lostpassword
 *
 * @return void
 */
function wpum_restrict_wp_lostpassword() {

	$password_redirect = wpum_get_option( 'wp_login_password_redirect' );

	if ( $password_redirect ) {
		wp_safe_redirect( esc_url( get_permalink( $password_redirect[0] ) ) );
		exit;
	}
}
add_action( 'login_form_lostpassword', 'wpum_restrict_wp_lostpassword' );

/**
 * Restrict access to WordPress admin profile.
 *
 * @return void
 */
function wpum_restrict_wp_profile() {

	$profile_redirect = wpum_get_option( 'backend_profile_redirect' );

	if ( ! current_user_can( 'manage_options' ) && IS_PROFILE_PAGE && $profile_redirect ) {
		wp_safe_redirect( esc_url( get_permalink( $profile_redirect[0] ) ) );
		exit;
	}
}
add_action( 'load-profile.php', 'wpum_restrict_wp_profile' );

/**
 * Restrict access to the account page only to logged in users.
 * After login, redirect visitors back to the account page.
 *
 * @return void
 */
function wpum_restrict_account_page() {

	$account_page = wpum_get_core_page_id( 'account' );
	$login_page   = wpum_get_core_page_id( 'login' );

	if ( $account_page && is_page( $account_page ) && ! is_user_logged_in() && $login_page ) {

		$redirect = get_permalink( $login_page );
		$redirect = add_query_arg(
			array(
				'redirect_to' => apply_filters( 'wpum_login_redirect_to_url', get_permalink() ),
			),
			$redirect
		);

		wp_safe_redirect( $redirect );
		exit;

	}
}
add_action( 'template_redirect', 'wpum_restrict_account_page' );

/**
 * Send logged in visitors on the login page to its redirect_to destination.
 *
 * Only local or allowed hosts are followed. Without a valid redirect_to, or
 * when WordPress asks for reauthentication, the login page is shown as usual.
 *
 * @return void
 */
function wpum_redirect_logged_in_from_login_page() {
	if ( ! is_user_logged_in() ) {
		return;
	}

	$login_page = wpum_get_core_page_id( 'login' );

	if ( ! $login_page || ! is_page( $login_page ) ) {
		return;
	}

	// Set when the admin auth cookie is rejected while the visitor is still logged in (see wpum_login_url()); redirecting back would loop.
	if ( ! empty( $_GET['reauth'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}

	if ( apply_filters( 'wpum_shortcode_logged_in_override', false, 'wpum_login_form' ) ) {
		return;
	}

	$redirect_to = isset( $_GET['redirect_to'] ) ? wp_unslash( $_GET['redirect_to'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$redirect_to = is_string( $redirect_to ) ? wp_validate_redirect( $redirect_to, '' ) : '';

	if ( empty( $redirect_to ) ) {
		return;
	}

	wp_safe_redirect( $redirect_to );
	exit;
}
add_action( 'template_redirect', 'wpum_redirect_logged_in_from_login_page' );

/**
 * Display the appropriate content for the account page given the currently active tab.
 *
 * @return void
 */
function wpum_display_account_page_content() {

	$tabs       = wpum_get_account_page_tabs();
	$active_tab = get_query_var( 'tab' );

	// Validate against registered tabs to prevent path traversal / LFI.
	if ( empty( $active_tab ) || ! isset( $tabs[ $active_tab ] ) ) {
		$active_tab = key( $tabs );
	}

	if ( in_array( $active_tab, array( 'settings', 'password', 'privacy' ), true ) ) {
		if ( 'settings' === $active_tab ) {
			$active_tab = 'profile';
		}
		echo WPUM()->forms->get_form( $active_tab ); // phpcs:ignore
	} else {
		do_action( 'wpum_account_page_content_' . $active_tab );
	}
}
add_action( 'wpum_account_page_content', 'wpum_display_account_page_content' );

/**
 * Make nickname unique.
 *
 * @param int $user_id
 * @return void
 */
function wpum_check_display_name( $user_id ) {

	global $wpdb;

	$display_name = filter_input( INPUT_POST, 'display_name' );
	$nickname     = filter_input( INPUT_POST, 'nickname' );

	// Getting user data and user meta data.
	$err['display'] = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(ID) FROM $wpdb->users WHERE display_name = %s AND ID <> %d", $display_name, $user_id ) ); // phpcs:ignore
	$err['nick']    = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(ID) FROM $wpdb->users as users, $wpdb->usermeta as meta WHERE users.ID = meta.user_id AND meta.meta_key = 'nickname' AND meta.meta_value = %s AND users.ID <> %d", $nickname, $user_id ) );  // phpcs:ignore

	foreach ( $err as $key => $e ) {
		if ( $e >= 1 ) {
			add_action( 'user_profile_update_errors', "wpum_check_{$key}_field", 10, 3 );
		}
	}
}
add_action( 'personal_options_update', 'wpum_check_display_name' );
add_action( 'edit_user_profile_update', 'wpum_check_display_name' );

/**
 * Trigger the unique error for the display field.
 *
 * @param WP_Error $errors
 * @param bool     $update
 * @param stdClass $user
 *
 * @return void
 */
function wpum_check_display_field( $errors, $update, $user ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by WordPress user_profile_update_errors hook.
	$errors->add( 'display_name_error', esc_html__( 'This display name is already in use by someone else. Display names must be unique.', 'wp-user-manager' ) );
}

/**
 * Trigger the unique error for the nickname field.
 *
 * @param WP_Error $errors
 * @param bool     $update
 * @param stdClass $user
 *
 * @return void
 */
function wpum_check_nick_field( $errors, $update, $user ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by WordPress user_profile_update_errors hook.
	$errors->add( 'display_nick_error', esc_html__( 'This nickname is already in use by someone else. Nicknames must be unique.', 'wp-user-manager' ) );
}

/**
 * Send logged in users away from the login and registration pages, when a
 * page is set in Redirects > Logged In Users (#50).
 *
 * @return void
 */
function wpum_redirect_logged_in_users() {
	if ( ! is_user_logged_in() || is_customize_preview() ) {
		return;
	}

	$on_form_page = false;
	foreach ( array( 'login', 'register' ) as $core_page ) {
		$page_id = wpum_get_core_page_id( $core_page );

		if ( $page_id && is_page( $page_id ) ) {
			$on_form_page = true;
			break;
		}
	}

	if ( ! $on_form_page ) {
		return;
	}

	$redirect = html_entity_decode( wpum_get_logged_in_redirect() );

	// Never redirect a page to itself.
	if ( ! $redirect || untrailingslashit( strtok( $redirect, '?' ) ) === untrailingslashit( get_permalink() ) ) {
		return;
	}

	wp_safe_redirect( $redirect );
	exit;
}
add_action( 'template_redirect', 'wpum_redirect_logged_in_users' );

/**
 * Add a "view profile" link to the admin user table.
 *
 * @param  array  $actions     list of actions
 * @param  object $user_object user details
 * @return array              list of actions
 */
function wpum_admin_user_action_link( $actions, $user_object ) {
	if ( wpum_get_core_page_id( 'profile' ) ) {
		$actions['view_profile'] = '<a href="' . esc_url( wpum_get_profile_url( $user_object ) ) . '" target="_blank">' . esc_html__( 'View Profile', 'wp-user-manager' ) . '</a>';
	}
	return $actions;
}
add_filter( 'user_row_actions', 'wpum_admin_user_action_link', 10, 2 );

/**
 * Add a "Send password reset (WPUM)" link to the admin users list, which sends
 * WPUM's own password recovery email rather than the WordPress one (#370).
 *
 * @param array   $actions     List of actions.
 * @param WP_User $user_object User in this row.
 *
 * @return array
 */
function wpum_admin_user_password_reset_link( $actions, $user_object ) {
	if ( ! wpum_get_core_page_id( 'password' ) || get_current_user_id() === $user_object->ID || ! current_user_can( 'edit_user', $user_object->ID ) ) {
		return $actions;
	}

	$url = wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'wpum_send_password_reset',
				'user'   => $user_object->ID,
			),
			admin_url( 'admin-post.php' )
		),
		'wpum_send_password_reset_' . $user_object->ID
	);

	$actions['wpum_password_reset'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Send password reset (WPUM)', 'wp-user-manager' ) . '</a>';

	return $actions;
}
add_filter( 'user_row_actions', 'wpum_admin_user_password_reset_link', 10, 2 );

/**
 * Handle the "Send password reset (WPUM)" link.
 *
 * @return void
 */
function wpum_admin_send_password_reset() {
	$user_id = absint( filter_input( INPUT_GET, 'user', FILTER_SANITIZE_NUMBER_INT ) );

	check_admin_referer( 'wpum_send_password_reset_' . $user_id );

	if ( ! $user_id || ! current_user_can( 'edit_user', $user_id ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to send a password reset to this user.', 'wp-user-manager' ), 403 );
	}

	$result = wpum_send_password_recovery_email( get_userdata( $user_id ) );

	wp_safe_redirect( add_query_arg( 'wpum_password_reset', is_wp_error( $result ) ? 'failed' : 'sent', admin_url( 'users.php' ) ) );
	exit;
}
add_action( 'admin_post_wpum_send_password_reset', 'wpum_admin_send_password_reset' );

/**
 * Confirm on the users list whether the password reset email was sent.
 *
 * @return void
 */
function wpum_admin_password_reset_notice() {
	$status = filter_input( INPUT_GET, 'wpum_password_reset' );
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $status || ! $screen || 'users' !== $screen->id ) {
		return;
	}

	if ( 'sent' === $status ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Password reset email sent.', 'wp-user-manager' ) . '</p></div>';
	} elseif ( 'failed' === $status ) {
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'The password reset email could not be sent.', 'wp-user-manager' ) . '</p></div>';
	}
}
add_action( 'admin_notices', 'wpum_admin_password_reset_notice' );

/**
 * Complete setup of the plugin once first loaded.
 *
 * @return void
 */
function wpum_complete_setup() {
	if ( ! get_option( 'wpum_setup_is_complete' ) && ! get_option( 'wpum_version_upgraded_from' ) ) {

		// Overlapping requests right after activation can all get here, so only one
		// may run the setup. Otherwise the default data is installed twice (#136).
		if ( ! wpum_create_setup_lock() ) {
			return;
		}

		// Another request may have finished the setup after this one loaded its options.
		if ( wpum_setup_is_complete_in_db() ) {
			wpum_release_setup_lock();

			return;
		}

		wpum_install_default_field_group();

		$fields = wpum_install_fields();

		wpum_install_cover_image_field();

		wpum_setup_default_custom_search_fields();

		wpum_install_registration_form( $fields );

		update_option( 'wpum_setup_is_complete', true );

		wpum_release_setup_lock();
	}
}

/**
 * Take the lock for the first-run setup. Uses INSERT IGNORE so only one request
 * can win, the same approach as WP_Upgrader::create_lock(). A lock older than
 * the timeout is treated as left behind by a failed request and replaced.
 *
 * @param int $timeout Seconds before an existing lock is considered stale.
 *
 * @return bool True if this request holds the lock.
 */
function wpum_create_setup_lock( $timeout = 300 ) {
	global $wpdb;

	$lock_option = 'wpum_setup_lock';

	$created = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `$wpdb->options` ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, 'no' )", $lock_option, time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	if ( $created ) {
		return true;
	}

	$locked_at = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `$wpdb->options` WHERE option_name = %s", $lock_option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	if ( $locked_at > time() - $timeout ) {
		return false;
	}

	// Stale lock: take it over only if no other request did so first.
	$updated = $wpdb->query( $wpdb->prepare( "UPDATE `$wpdb->options` SET option_value = %s WHERE option_name = %s AND option_value = %s", time(), $lock_option, $locked_at ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	return (bool) $updated;
}

/**
 * Release the first-run setup lock.
 *
 * @return void
 */
function wpum_release_setup_lock() {
	global $wpdb;

	$wpdb->delete( $wpdb->options, array( 'option_name' => 'wpum_setup_lock' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Check the setup flag in the database, bypassing the options cache, which can
 * be stale when another request finished the setup during this one.
 *
 * @return bool
 */
function wpum_setup_is_complete_in_db() {
	global $wpdb;

	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `$wpdb->options` WHERE option_name = %s", 'wpum_setup_is_complete' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Prevent access to wp-login.php
 *
 * @return void
 */
function wpum_prevent_wp_login() {
	global $pagenow;

	$action = filter_input( INPUT_GET, 'action', FILTER_UNSAFE_RAW );
	$action = sanitize_text_field( $action );

	$wpum_override = filter_input( INPUT_GET, 'wpum_override', FILTER_UNSAFE_RAW );
	$wpum_override = sanitize_text_field( $wpum_override );

	if ( $pagenow && 'wp-login.php' === $pagenow && ! $wpum_override && ( ! $action || ( ! in_array( $action, array( 'logout', 'lostpassword', 'rp', 'resetpass', 'postpass' ), true ) ) ) ) {
		$page = wp_login_url();
		wp_safe_redirect( $page );
		exit();
	}
}

if ( wpum_get_option( 'lock_wplogin' ) ) {
	add_action( 'init', 'wpum_prevent_wp_login' );
}

/**
 * Prevent access to site unless logged in
 *
 * @return void
 */
function wpum_prevent_entire_site() {
	if ( wp_doing_cron() || wp_doing_ajax() ) {
		return;
	}

	// A real REST request is served on parse_request (priority 10) and checked by
	// wpum_prevent_entire_site_rest(). Check anything that only looks like one again
	// straight after, so text in the URL can't skip the lock.
	if ( ! doing_action( 'parse_request' ) && wpum_is_rest_api_request() ) {
		add_action( 'parse_request', 'wpum_prevent_entire_site', 11 );
		return;
	}

	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return;
	}

	if ( is_user_logged_in() ) {
		return;
	}

	global $pagenow;

	$login_page      = wp_login_url();
	$wp_login_locked = wpum_get_option( 'lock_wplogin' );
	$is_wp_login     = $pagenow && 'wp-login.php' === $pagenow;

	$requested_url = ( is_ssl() ? 'https://' : 'http://' ) . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']; // phpcs:ignore

	// wp-login.php never runs the main query, so its URL can be trusted here.
	if ( $is_wp_login && ( $requested_url === $login_page || ! empty( $_GET['wpum_override'] ) || ! $wp_login_locked ) ) { // phpcs:ignore
		return;
	}

	// WordPress's own login form posts to wp-login.php. Only let it through there, or
	// any page could be read by posting the login field names to it.
	if ( $is_wp_login && isset( $_POST['wp-submit'] ) && isset( $_POST['log'] ) ) { // phpcs:ignore
		return;
	}

	$password_reset_page_id = wpum_get_core_page_id( 'password' );
	if ( ! empty( $password_reset_page_id ) ) {
		if ( doing_action( 'wp' ) ) {
			// is_page() reads only the queried object, which can stay the reset page while
			// the request body picks the posts served, so check those too.
			if ( is_page( $password_reset_page_id ) && wpum_site_lock_query_is_for_url( get_permalink( $password_reset_page_id ) ) ) {
				return;
			}
		} elseif ( wpum_is_request_for_url( get_permalink( $password_reset_page_id ) ) ) {
			// Query arguments can change which page is served, so check once the query has run.
			add_action( 'wp', 'wpum_prevent_entire_site', 0 );
			return;
		}
	}

	$open_urls = array( $login_page );

	if ( wpum_get_option( 'lock_complete_site_allow_register' ) ) {
		$registration_pages   = array();
		$registration_pages[] = get_permalink( wpum_get_core_page_id( 'register' ) );

		$open_urls = array_merge( $open_urls, (array) apply_filters( 'wpum_registration_pages', $registration_pages ) );
	}

	$open_urls = array_merge( $open_urls, (array) apply_filters( 'wpum_prevent_entire_site_access_allowed_urls', array() ) );

	foreach ( $open_urls as $open_url ) {
		if ( $requested_url !== $open_url ) {
			continue;
		}

		// WordPress also reads query variables from the request body, so a request for an
		// open URL can be served other content. Check once the query has run.
		if ( ! doing_action( 'wp' ) ) {
			add_action( 'wp', 'wpum_prevent_entire_site', 0 );
			return;
		}

		if ( wpum_site_lock_query_is_for_url( $open_url ) ) {
			return;
		}
	}

	if ( ! apply_filters( 'wpum_prevent_entire_site_access', true ) ) {
		return;
	}

	wp_safe_redirect( $login_page );
	exit();
}

if ( wpum_get_option( 'lock_complete_site' ) ) {
	add_action( 'init', 'wpum_prevent_entire_site', 9 );
}

/**
 * Refuse WordPress's own registration form while the site is locked to visitors.
 *
 * Runs on the action wp-login.php has settled on, so neither wpum_override nor an
 * action sent in the request body gets around it.
 *
 * Leaves out the wpum_prevent_entire_site_access filter on purpose: it opens URLs
 * to visitors, and only "Allow site registration" may open registration. Logged in
 * members are refused too, as WordPress would let them register other people.
 *
 * Runs after wpum_restrict_wp_registration(), so a Backend Register page still wins.
 *
 * @return void
 */
function wpum_prevent_wp_registration_on_locked_site() {
	if ( ! wpum_get_option( 'lock_complete_site' ) || wpum_get_option( 'lock_complete_site_allow_register' ) ) {
		return;
	}

	wp_safe_redirect( wp_login_url() );
	exit();
}
add_action( 'login_form_register', 'wpum_prevent_wp_registration_on_locked_site', 11 );

/**
 * Whether the main query is serving the content at a URL the site lock leaves open,
 * rather than content picked by query variables in the request body.
 *
 * @param string $url An open URL that the request URL matches.
 *
 * @return bool
 */
function wpum_site_lock_query_is_for_url( $url ) {
	global $wp;

	if ( is_feed() ) {
		return false;
	}

	// The URL alone must decide what is served, so the body may not set a query
	// variable WordPress reads. This applies to the URL's own page too: WordPress can
	// keep that page as the queried object while serving the posts the body picked.
	$public_query_vars = isset( $wp->public_query_vars ) ? (array) $wp->public_query_vars : array();
	foreach ( array_keys( $_POST ) as $key ) { // phpcs:ignore
		if ( in_array( $key, $public_query_vars, true ) ) {
			return false;
		}
	}

	// The URL's own page or post, and nothing else, is what the main query serves.
	$post_id = url_to_postid( $url );
	if ( $post_id && is_singular() && get_queried_object_id() === $post_id ) {
		global $wp_query;

		$posts = isset( $wp_query->posts ) ? (array) $wp_query->posts : array();
		foreach ( $posts as $post ) {
			if ( (int) ( is_object( $post ) ? $post->ID : $post ) !== $post_id ) {
				return false;
			}
		}
	}

	return true;
}

/**
 * Require login for REST API requests when site access is prevented.
 *
 * The init redirect in wpum_prevent_entire_site() skips REST requests, which
 * are authenticated later. This runs at dispatch, once the current user is known.
 *
 * @param mixed            $result  Response to replace the requested version with.
 * @param \WP_REST_Server  $server  Server instance.
 * @param \WP_REST_Request $request Request used to generate the response.
 *
 * @return mixed
 */
function wpum_prevent_entire_site_rest( $result, $server, $request ) {
	if ( null !== $result || ! wpum_get_option( 'lock_complete_site' ) || is_user_logged_in() ) {
		return $result;
	}

	$allowed_routes = apply_filters( 'wpum_prevent_entire_site_rest_allowed_routes', array( '/wpum/v1/stripe' ) );
	if ( in_array( untrailingslashit( $request->get_route() ), $allowed_routes, true ) ) {
		return $result;
	}

	return new WP_Error( 'rest_not_logged_in', esc_html__( 'You must be logged in to access this site.', 'wp-user-manager' ), array( 'status' => rest_authorization_required_code() ) );
}
add_filter( 'rest_pre_dispatch', 'wpum_prevent_entire_site_rest', 10, 3 );

/**
 * Check access on Carbon Fields' attachment route, which Carbon Fields leaves open to anyone.
 *
 * The image and file fields use it to preview the chosen file.
 *
 * @param array $endpoints REST routes and their handlers.
 *
 * @return array
 */
function wpum_carbon_fields_rest_endpoints( $endpoints ) {
	$route = '/carbon-fields/v1/attachment';

	if ( empty( $endpoints[ $route ] ) || ! is_array( $endpoints[ $route ] ) ) {
		return $endpoints;
	}

	foreach ( $endpoints[ $route ] as $key => $handler ) {
		// Handlers have numeric keys; the others are route options.
		if ( is_numeric( $key ) && is_array( $handler ) ) {
			$endpoints[ $route ][ $key ]['permission_callback'] = 'wpum_carbon_fields_attachment_permission';
		}
	}

	return $endpoints;
}
add_filter( 'rest_endpoints', 'wpum_carbon_fields_rest_endpoints' );

/**
 * Leave Carbon Fields' association routes to other plugins and themes.
 *
 * Every copy of Carbon Fields registers the same REST routes, and WPUM's usually comes first,
 * so it answered requests for fields in another plugin's or theme's copy, couldn't find the
 * field and stopped with a fatal error. Without WPUM's handler the request goes to the next
 * copy, or gets a 404 when there isn't one.
 *
 * WPUM has no association fields, and its scoped copy can't show them: listing the options
 * needs WordPress's query classes, which the scoper prefixes.
 *
 * @param array $endpoints REST routes and their handlers.
 *
 * @return array
 */
function wpum_carbon_fields_association_endpoints( $endpoints ) {
	foreach ( array( '/carbon-fields/v1/association', '/carbon-fields/v1/association/options' ) as $route ) {
		if ( empty( $endpoints[ $route ] ) || ! is_array( $endpoints[ $route ] ) ) {
			continue;
		}

		foreach ( $endpoints[ $route ] as $key => $handler ) {
			// Handlers have numeric keys; the others are route options.
			$callback = is_numeric( $key ) && isset( $handler['callback'] ) ? $handler['callback'] : null;

			if ( is_array( $callback ) && $callback[0] instanceof \WPUM\Carbon_Fields\REST_API\Router ) {
				unset( $endpoints[ $route ][ $key ] );
			}
		}
	}

	return $endpoints;
}
add_filter( 'rest_endpoints', 'wpum_carbon_fields_association_endpoints' );

/**
 * Whether the current user may read an attachment's details through Carbon Fields.
 *
 * Reads the same input, in the same way, as the route's handler
 * (Carbon Fields' Router::get_attachment_data()): $_GET, not the request's parameters,
 * which a JSON body can override.
 *
 * @return bool
 */
function wpum_carbon_fields_attachment_permission() {
	if ( current_user_can( 'upload_files' ) ) {
		return true;
	}

	if ( ! is_user_logged_in() || ! isset( $_GET['type'], $_GET['value'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return false;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Must match the handler exactly.
	$type  = sanitize_text_field( $_GET['type'] );
	$value = sanitize_text_field( $_GET['value'] );
	// phpcs:enable

	$is_url = 'url' === $type;

	if ( $is_url ) {
		if ( ! class_exists( '\WPUM\Carbon_Fields\Helper\Helper' ) ) {
			return false;
		}
		$attachment = get_post( \WPUM\Carbon_Fields\Helper\Helper::get_attachment_id( $value ) );
	} else {
		$attachment = get_post( $value );
	}

	// A URL that isn't an attachment comes back as it was sent, so it reveals nothing.
	if ( ! $attachment ) {
		return $is_url;
	}

	return 'attachment' === $attachment->post_type && current_user_can( 'read_post', $attachment->ID );
}

/**
 * Send the REST nonce with Carbon Fields' requests to its own routes in wp-admin.
 *
 * Carbon Fields calls its routes with jQuery.ajax and no nonce, so WordPress treats the
 * request as logged out and wpum_carbon_fields_attachment_permission() refuses it. The
 * image and file fields then show no preview, even to an administrator.
 *
 * The nonce goes only on the requests Carbon Fields makes: the attachment preview with
 * just its type and value, and the association field's routes.
 *
 * @return void
 */
function wpum_carbon_fields_rest_nonce() {
	$script = "jQuery.ajaxPrefilter( function( options, originalOptions, jqXHR ) {
		var settings = window.wpApiSettings;
		if ( ! settings || ! settings.root || ! settings.nonce || 'string' !== typeof options.url ) {
			return;
		}
		if ( 0 !== options.url.indexOf( settings.root + 'carbon-fields/v1/' ) ) {
			return;
		}
		var rest = options.url.slice( settings.root.length );
		if ( -1 !== rest.indexOf( '#' ) ) {
			return;
		}
		var cut   = rest.search( /[?&]/ );
		var route = -1 === cut ? rest : rest.slice( 0, cut );
		var query = -1 === cut ? '' : rest.slice( cut + 1 );
		if ( 'carbon-fields/v1/attachment' === route ) {
			if ( options.data ) {
				return;
			}
			var keys = query.split( '&' ).map( function( pair ) {
				return pair.split( '=' )[0];
			} ).sort().join( '&' );
			if ( 'type&value' !== keys ) {
				return;
			}
		} else if ( '' !== query || -1 === [ 'carbon-fields/v1/association', 'carbon-fields/v1/association/', 'carbon-fields/v1/association/options' ].indexOf( route ) ) {
			// The association field passes its arguments as data, which jQuery adds to the URL after this.
			return;
		}
		jqXHR.setRequestHeader( 'X-WP-Nonce', settings.nonce );
	} );";

	// wp-api-request defines wpApiSettings, which Carbon Fields also reads its REST root from.
	wp_register_script( 'wpum-carbon-fields-rest-nonce', false, array( 'jquery', 'wp-api-request' ), WPUM_VERSION, false );
	wp_enqueue_script( 'wpum-carbon-fields-rest-nonce' );
	wp_add_inline_script( 'wpum-carbon-fields-rest-nonce', $script );
}
add_action( 'admin_enqueue_scripts', 'wpum_carbon_fields_rest_nonce' );

/**
 * Finish data installation after the whole plugin has booted.
 *
 * @return void
 */
function wpum_finish_db_setup_after_plugin_init() {

	$upgrade = get_option( 'wpum_version_upgraded_from' );
	if ( ! $upgrade ) {
		wpum_complete_setup();
	}
}
add_action( 'after_wpum_init', 'wpum_finish_db_setup_after_plugin_init' );

/**
 * Register user profile privacy fields
 */
function wpum_register_profile_privacy_fields() {
	Container::make( 'user_meta', esc_html__( 'Profile Privacy', 'wp-user-manager' ) )
		->add_fields( array(
			Field::make( 'checkbox', 'hide_profile_guests', esc_html__( 'Hide profile from guests', 'wp-user-manager' ) )
				->set_help_text( esc_html__( 'Hide this profile from guests. Overrides the global profile options.', 'wp-user-manager' ) ),
			Field::make( 'checkbox', 'hide_profile_members', esc_html__( 'Hide profile from members', 'wp-user-manager' ) )
				->set_help_text( esc_html__( 'Hide this profile from members. Overrides the global profile options.', 'wp-user-manager' ) ),
		) );
}

add_action( 'carbon_fields_register_fields', 'wpum_register_profile_privacy_fields' );

/**
 * Register the multiple user roles field in its own CF container.
 *
 * A dedicated container is required so that the entire React root can be
 * relocated next to the WP role dropdown without breaking the component tree.
 */
function wpum_register_multiple_roles_field() {
	global $pagenow;

	$allow_multiple_roles = wpum_get_option( 'allow_multiple_user_roles' );
	if ( ! $allow_multiple_roles || is_network_admin() ) {
		return;
	}

	$user_id     = filter_input( INPUT_GET, 'user_id', FILTER_VALIDATE_INT );
	$profileuser = isset( $user_id ) ? get_user_by( 'id', $user_id ) : false;

	if ( ! $profileuser && ! in_array( $pagenow, array( 'user-new.php', 'user-edit.php' ), true ) ) {
		return;
	}

	$existing_roles = $profileuser ? array_values( $profileuser->roles ) : array();

	$roles = array();
	foreach ( wpum_get_roles( true, true ) as $role ) {
		$roles[ $role['value'] ] = $role['label'];
	}

	// The field shows the user's current roles and stores nothing of its own:
	// wpum_action_profile_update() applies the submitted roles. A stored copy would
	// go stale whenever roles change elsewhere, and saving the profile would bring
	// the old roles back.
	Container::make( 'user_meta', esc_html__( 'User Roles', 'wp-user-manager' ) )
		->add_fields( array(
			Field::make( 'multiselect', 'wpum_user_roles', '' )
				->set_datastore( new Empty_Datastore() )
				->add_options( $roles )
				->set_default_value( $existing_roles )
				->set_classes( 'wpum-multiple-user-roles' )
				->set_help_text( esc_html__( 'Select one or more roles for this user.', 'wp-user-manager' ) ),
		) );
}
add_action( 'carbon_fields_register_fields', 'wpum_register_multiple_roles_field' );

add_action( 'template_redirect', 'wpum_reset_password_redirect' );

/**
 * Handle redirecting after user clicks on password reset email link
 */
function wpum_reset_password_redirect() {
	$action = filter_input( INPUT_GET, 'action' );

	if ( ! $action || 'wpum-reset' !== $action ) {
		return;
	}

	if ( is_user_logged_in() ) {
		return;
	}

	if ( ! isset( $_GET['login'] ) || ! isset( $_GET['key'] ) ) { // phpcs:ignore
		return;
	}

	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}

	list( $rp_path ) = explode( '?', wp_unslash( filter_input( INPUT_SERVER, 'REQUEST_URI' ) ) );

	$login = wp_unslash( filter_input( INPUT_GET, 'login' ) );
	$key   = wp_unslash( filter_input( INPUT_GET, 'key' ) );

	$value = sprintf( '%s:%s', $login, $key );
	setcookie( 'wpum-resetpass-' . COOKIEHASH, $value, 0, $rp_path, COOKIE_DOMAIN, is_ssl(), true );

	$url = remove_query_arg( array( 'key', 'login', 'action' ) );
	$url = add_query_arg( 'step', 'reset', $url );

	nocache_headers();
	wp_safe_redirect( $url );
	exit;
}

/**
 * Should the current request be kept out of page and browser caches?
 *
 * True for the login, registration, password recovery and account pages, and
 * for any page that holds one of their shortcodes. Their output depends on
 * nonces, cookies or the visitor, so a cached copy breaks the forms, e.g. a
 * stale password reset error until the page is refreshed (#304).
 *
 * @return bool
 */
function wpum_is_uncacheable_request() {
	$uncacheable = false;

	foreach ( array( 'login', 'register', 'password', 'account' ) as $core_page ) {
		$page_id = wpum_get_core_page_id( $core_page );

		if ( $page_id && is_page( $page_id ) ) {
			$uncacheable = true;
			break;
		}
	}

	if ( ! $uncacheable && is_singular() ) {
		$post = get_post();

		if ( $post ) {
			foreach ( array( 'wpum_login_form', 'wpum_register', 'wpum_password_recovery', 'wpum_account' ) as $shortcode ) {
				if ( has_shortcode( $post->post_content, $shortcode ) ) {
					$uncacheable = true;
					break;
				}
			}
		}
	}

	/**
	 * Filter whether the current request is kept out of page and browser caches.
	 *
	 * @param bool $uncacheable
	 */
	return (bool) apply_filters( 'wpum_is_uncacheable_request', $uncacheable );
}

/**
 * Keep WPUM form pages out of page caches and browser caches (#117).
 *
 * DONOTCACHEPAGE is honoured by the common page cache plugins.
 *
 * @return void
 */
function wpum_prevent_caching_form_pages() {
	if ( ! wpum_is_uncacheable_request() ) {
		return;
	}

	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}

	if ( ! headers_sent() ) {
		nocache_headers();
	}
}
add_action( 'template_redirect', 'wpum_prevent_caching_form_pages', 0 );

/**
 * Check that the current request was sent from the WordPress user screens.
 *
 * WordPress also fires profile_update and user_register for requests that have no nonce, such as
 * registration and lost password on wp-login.php, so a submitted field can only be trusted with the
 * nonce of the screen that shows it.
 *
 * @param int $user_id The user being saved.
 *
 * @return bool
 */
function wpum_is_user_screen_save( $user_id ) {
	$nonces = array( '_wpnonce' => 'update-user_' . $user_id ); // Edit User.

	// These two don't name a user, so they don't cover another user updated in the same request.
	if ( 'profile_update' !== current_filter() ) {
		$nonces['_wpnonce_create-user'] = 'create-user'; // Add New User.
		$nonces['_wpnonce_add-user']    = 'add-user'; // Add Existing User, on multisite.
	}

	foreach ( $nonces as $field => $action ) {
		if ( isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) && wp_verify_nonce( sanitize_key( $_POST[ $field ] ), $action ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Get the roles submitted from the multiple user roles field.
 *
 * Only reads them from a save on the WordPress user screens: see wpum_is_user_screen_save().
 *
 * Carbon Fields compacts its fields into one array input by default, so the browser posts the
 * field as carbon_fields_compact_input[_wpum_user_roles]. A plain _wpum_user_roles is still read
 * when there is no compacted value.
 *
 * @param int $user_id The user being saved.
 *
 * @return string|null Roles separated by "|", or null when the field wasn't submitted from a user screen.
 */
function wpum_get_posted_user_roles( $user_id ) {
	if ( ! wpum_is_user_screen_save( $user_id ) ) {
		return null;
	}

	$compact_key = defined( 'WPUM\Carbon_Fields\COMPACT_INPUT_KEY' ) ? constant( 'WPUM\Carbon_Fields\COMPACT_INPUT_KEY' ) : 'carbon_fields_compact_input';

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- wpum_is_user_screen_save() checks the user screen's nonce above.
	if ( isset( $_POST[ $compact_key ]['_wpum_user_roles'] ) ) {
		$roles = wp_unslash( $_POST[ $compact_key ]['_wpum_user_roles'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
	} elseif ( isset( $_POST['_wpum_user_roles'] ) ) {
		$roles = wp_unslash( $_POST['_wpum_user_roles'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
	} else {
		return null;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	if ( ! is_string( $roles ) ) {
		return null;
	}

	return sanitize_text_field( $roles );
}

/**
 * @param int          $user_id
 * @param WP_User|null $old_user_data The user before the save, on profile_update. WordPress may
 *                                    already have replaced the roles by then.
 */
function wpum_action_profile_update( $user_id, $old_user_data = null ) {
	$allow_multiple_roles = wpum_get_option( 'allow_multiple_user_roles' );
	if ( ! $allow_multiple_roles ) {
		return;
	}

	$roles = wpum_get_posted_user_roles( $user_id );

	if ( null !== $roles && current_user_can( 'promote_user', $user_id ) ) {

		$user = get_user_by( 'ID', $user_id );

		if ( '' === $roles ) {
			return;
		}

		if ( ! function_exists( 'get_editable_roles' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		// Only roles this user may assign are added or removed, so a role above theirs stays as it is.
		$editable_roles = array_keys( get_editable_roles() );
		$old_roles      = $old_user_data instanceof WP_User ? $old_user_data->roles : $user->roles;
		$kept_roles     = array_diff( $old_roles, $editable_roles );
		$posted_roles   = array_intersect( explode( '|', $roles ), $editable_roles );

		// A role the user already has can stay, but one above the current user can't be added.
		foreach ( $posted_roles as $key => $role ) {
			if ( ! in_array( $role, $old_roles, true ) && wpum_role_exceeds_current_user( $role ) ) {
				unset( $posted_roles[ $key ] );
			}
		}

		$wpum_roles = array_values( array_unique( array_merge( $kept_roles, $posted_roles ) ) );

		wpum_update_roles( $wpum_roles, $user, $editable_roles );
	}
}

add_action( 'profile_update', 'wpum_action_profile_update', 99, 2 );
if ( is_multisite() ) {
	add_action( 'add_user_to_blog', 'wpum_action_profile_update', 99 );
} else {
	add_action( 'user_register', 'wpum_action_profile_update', 99 );
}

/**
 * Relocate the CF "User Roles" multiselect row after the username field and
 * hide the default WP role dropdown. Moving the <tr> (which wraps the React
 * root <fieldset>) preserves the CF 3.x component tree.
 *
 * @param \WP_User $user
 */
function wpum_modify_multiple_roles_ui( $user ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by WordPress hook signature.
	$allow_multiple_roles = wpum_get_option( 'allow_multiple_user_roles' );
	if ( ! $allow_multiple_roles ) {
		return;
	}
	?>
	<script>
	jQuery( function( $ ) {
		function relocateRolesField() {
			var $field = $( '.wpum-multiple-user-roles' );
			if ( ! $field.length ) return false;

			var $row = $field.closest( 'tr' );
			if ( ! $row.length ) return false;

			// CF user_meta template leaves the <th> empty — add the Role label.
			var $th = $row.find( 'th' );
			if ( $th.length && ! $th.text().trim() ) {
				$th.html( '<label for="role">Role</label>' );
			}

			// Hide the now-empty CF container heading and table.
			var $table = $field.closest( 'table.form-table' );
			if ( $table.length ) {
				$table.prev( 'h2' ).hide();
				$table.hide();
			}

			// user-edit.php: insert after the username row.
			var $userLogin = $( '.user-user-login-wrap' );
			if ( $userLogin.length ) {
				$row.insertAfter( $userLogin );
				$( '.user-role-wrap' ).hide();
				return true;
			}

			// user-new.php: replace the role select row.
			var $newUserRole = $( '#createuser select#role' );
			if ( $newUserRole.length ) {
				var $formField = $newUserRole.closest( '.form-field, tr' ).first();
				$row.insertAfter( $formField );
				$formField.hide();
				return true;
			}

			return false;
		}

		// Try immediately.
		if ( relocateRolesField() ) return;

		// Observe for CF React rendering.
		var observer = new MutationObserver( function() {
			if ( relocateRolesField() ) {
				observer.disconnect();
			}
		} );
		observer.observe( document.body, { childList: true, subtree: true } );

		// Safety timeout.
		setTimeout( function() { observer.disconnect(); }, 10000 );
	} );
	</script>
	<?php
}

add_action( 'user_new_form', 'wpum_modify_multiple_roles_ui', 0 );
add_action( 'show_user_profile', 'wpum_modify_multiple_roles_ui', 0 );
add_action( 'edit_user_profile', 'wpum_modify_multiple_roles_ui', 0 );

/**
 * Restrict profile page when disabled.
 *
 * @return void
 */
function wpum_restrict_profile_page() {
	$profile_page = wpum_get_core_page_id( 'profile' );

	if ( $profile_page && is_page( $profile_page ) && true === boolval( wpum_get_option( 'disable_profiles' ) ) ) {
		wp_safe_redirect( home_url() );
		die();
	}
}

add_action( 'template_redirect', 'wpum_restrict_profile_page' );

/**
 * @param WPUM_Form $form
 * @param array     $values
 * @param int       $updated_user_id
 */
function wpum_flush_user_object_cache( $form, $values, $updated_user_id ) {
	wp_cache_delete( $updated_user_id, 'user_meta' );
}
add_action( 'wpum_after_custom_user_update', 'wpum_flush_user_object_cache', 100, 3 );
add_action( 'wpum_after_user_update', 'wpum_flush_user_object_cache', 100, 3 );

/**
 * @param object $data
 */
function wpum_field_conditional_logic_rules( $data ) {
	// Theme overrides of templates from before 2.6 fire the form hooks without $data.
	if ( ! is_object( $data ) || ! isset( $data->fields ) || ! is_array( $data->fields ) ) {
		return;
	}

	$rulesets = apply_filters( 'wpum_field_conditional_logic_rules', array(), $data );

	if ( empty( $rulesets ) ) {
		return;
	}
	?>
	<script type="text/javascript">
		(function() {
			var ruleset = <?php echo wp_json_encode( $rulesets ); ?>;
			Object.keys( ruleset ).forEach( function( fieldName ) {
				var fields = document.querySelectorAll( '.fieldset-' + fieldName );
				if ( fields.length > 0 ) {
					fields.forEach(function(field){
						field.style.display = 'none';
						field.dataset.condition = JSON.stringify( ruleset[ fieldName ] );
					});
				}
			} );
		})();
	</script>
	<?php
}

add_action( 'wpum_after_registration_form', 'wpum_field_conditional_logic_rules', 1 );
add_action( 'wpum_after_account_form', 'wpum_field_conditional_logic_rules', 1 );
add_action( 'wpum_after_custom_account_form', 'wpum_field_conditional_logic_rules', 1 );

/**
 * @param bool   $skip
 * @param string $field_key
 * @param array  $values
 * @param array  $fields
 *
 * @return bool
 */
function wpum_conditional_fields_maybe_skip_validation( $skip, $field_key, $values, $fields ) {
	$form_data         = (object) array();
	$form_data->fields = $fields;

	$rulesets = apply_filters( 'wpum_field_conditional_logic_rules', array(), $form_data );

	if ( empty( $rulesets ) || ! isset( $rulesets[ $field_key ] ) ) {
		return false;
	}

	$field_rules = $rulesets[ $field_key ];

	if ( ! $field_rules ) {
		return false;
	}

	foreach ( $field_rules as $rules ) {
		foreach ( $rules as $rule ) {
			$valid_rule = apply_filters( "wpum_conditional_field_validate_rule_{$rule['condition']}", true, $rule, $values );
			if ( ! $valid_rule ) {
				return true;
			}
		}
	}

	return false;
}

add_filter( 'wpum_form_skip_field_validation', 'wpum_conditional_fields_maybe_skip_validation', 10, 4 );

/**
 * @param bool  $valid
 * @param array $rule
 * @param array $values
 *
 * @return bool
 */
function wpum_validate_rule_value_not_equals( $valid, $rule, $values ) {
	if ( isset( $rule['parent'] ) && isset( $values[ $rule['parent'] ] ) && is_array( $values[ $rule['parent'] ] ) ) {
		foreach ( $values[ $rule['parent'] ] as $child ) {
			if ( isset( $child[ $rule['field'] ] ) ) {
				if ( $child[ $rule['field'] ] !== $rule['value'] ) {
					return true;
				}
			}
		}

		return false;
	}

	return $values[ $rule['field'] ] !== $rule['value'];
}

add_filter( 'wpum_conditional_field_validate_rule_value_not_equals', 'wpum_validate_rule_value_not_equals', 10, 3 );

/**
 * @param bool  $valid
 * @param array $rule
 * @param array $values
 *
 * @return bool
 */
function wpum_validate_rule_value_equals( $valid, $rule, $values ) {
	if ( isset( $rule['parent'] ) && isset( $values[ $rule['parent'] ] ) && is_array( $values[ $rule['parent'] ] ) ) {
		foreach ( $values[ $rule['parent'] ] as $child ) {
			if ( isset( $child[ $rule['field'] ] ) ) {
				if ( $child[ $rule['field'] ] === $rule['value'] ) {
					return true;
				}
			}
		}

		return false;
	}

	return $values[ $rule['field'] ] === $rule['value'];
}

add_filter( 'wpum_conditional_field_validate_rule_value_equals', 'wpum_validate_rule_value_equals', 10, 3 );

/**
 * @param bool  $valid
 * @param array $rule
 * @param array $values
 *
 * @return bool
 */
function wpum_validate_rule_value_contains( $valid, $rule, $values ) {
	if ( isset( $values[ $rule['field'] ] ) && is_array( $values[ $rule['field'] ] ) ) {
		return in_array( $rule['value'], $values[ $rule['field'] ], true );
	}

	if ( isset( $rule['parent'] ) && isset( $values[ $rule['parent'] ] ) && is_array( $values[ $rule['parent'] ] ) ) {
		foreach ( $values[ $rule['parent'] ] as $child ) {
			if ( isset( $child[ $rule['field'] ] ) ) {
				if ( strpos( $child[ $rule['field'] ], $rule['value'] ) ) {
					return true;
				}
			}
		}

		return false;
	}

	return strpos( $values[ $rule['field'] ], $rule['value'] );
}

add_filter( 'wpum_conditional_field_validate_rule_value_contains', 'wpum_validate_rule_value_contains', 10, 3 );

/**
 * @param bool  $valid
 * @param array $rule
 * @param array $values
 *
 * @return bool
 */
function wpum_validate_rule_has_value( $valid, $rule, $values ) {
	if ( isset( $values[ $rule['field'] ] ) && is_array( $values[ $rule['field'] ] ) ) {
		return ! empty( $values[ $rule['field'] ] );
	}

	if ( isset( $rule['parent'] ) && isset( $values[ $rule['parent'] ] ) && is_array( $values[ $rule['parent'] ] ) ) {
		foreach ( $values[ $rule['parent'] ] as $child ) {
			if ( isset( $child[ $rule['field'] ] ) ) {
				if ( '' !== $child[ $rule['field'] ] ) {
					return true;
				}
			}
		}

		return false;
	}

	return '' !== $values[ $rule['field'] ];
}

add_filter( 'wpum_conditional_field_validate_rule_has_value', 'wpum_validate_rule_has_value', 10, 3 );

/**
 * @param bool  $valid
 * @param array $rule
 * @param array $values
 *
 * @return bool
 */
function wpum_validate_rule_has_no_value( $valid, $rule, $values ) {
	if ( isset( $values[ $rule['field'] ] ) && is_array( $values[ $rule['field'] ] ) ) {
		return empty( $values[ $rule['field'] ] );
	}

	if ( isset( $rule['parent'] ) && isset( $values[ $rule['parent'] ] ) && is_array( $values[ $rule['parent'] ] ) ) {
		foreach ( $values[ $rule['parent'] ] as $child ) {
			if ( isset( $child[ $rule['field'] ] ) ) {
				if ( '' === $child[ $rule['field'] ] ) {
					return true;
				}
			}
		}

		return false;
	}

	return '' === $values[ $rule['field'] ];
}

add_filter( 'wpum_conditional_field_validate_rule_has_no_value', 'wpum_validate_rule_has_no_value', 10, 3 );

/**
 * @param bool  $valid
 * @param array $rule
 * @param array $values
 *
 * @return bool
 */
function wpum_validate_rule_value_greater( $valid, $rule, $values ) {
	if ( isset( $rule['parent'] ) && isset( $values[ $rule['parent'] ] ) && is_array( $values[ $rule['parent'] ] ) ) {
		foreach ( $values[ $rule['parent'] ] as $child ) {
			if ( isset( $child[ $rule['field'] ] ) ) {
				if ( $child[ $rule['field'] ] > $rule['value'] ) {
					return true;
				}
			}
		}

		return false;
	}

	return $values[ $rule['field'] ] > $rule['value'];
}

add_filter( 'wpum_conditional_field_validate_rule_value_greater', 'wpum_validate_rule_value_greater', 10, 3 );

/**
 * @param bool  $valid
 * @param array $rule
 * @param array $values
 *
 * @return bool
 */
function wpum_validate_rule_value_less( $valid, $rule, $values ) {
	if ( isset( $rule['parent'] ) && isset( $values[ $rule['parent'] ] ) && is_array( $values[ $rule['parent'] ] ) ) {
		foreach ( $values[ $rule['parent'] ] as $child ) {
			if ( isset( $child[ $rule['field'] ] ) ) {
				if ( $child[ $rule['field'] ] < $rule['value'] ) {
					return true;
				}
			}
		}

		return false;
	}

	return $values[ $rule['field'] ] < $rule['value'];
}

add_filter( 'wpum_conditional_field_validate_rule_value_less', 'wpum_validate_rule_value_less', 10, 3 );

// Ensure the global post is set for account/profile subpage§
add_action( 'wp', function () {
	global $post;

	if ( ! empty( $post ) ) {
		return;
	}

	global $wp;

	if ( ! isset( $wp->query_vars['page_id'] ) ) {
		return;
	}

	$account_id = wpum_get_core_page_id( 'account' );
	$profile_id = wpum_get_core_page_id( 'profile' );

	if ( $wp->query_vars['page_id'] === $account_id ) {
		$post = get_post( $account_id ); // phpcs:ignore

		return;
	}

	if ( $wp->query_vars['page_id'] === $profile_id ) {
		$post = get_post( $profile_id ); // phpcs:ignore
	}
}, 9 );

/**
 * AJAX handler to validate meta key for fields are unique
 */
function wpum_validate_user_meta_key() {
	$field_id = filter_input( INPUT_POST, 'field_id', FILTER_VALIDATE_INT );

	if ( empty( $field_id ) ) {
		return;
	}

	if ( ! check_ajax_referer( 'wpum_check_field', 'nonce' ) ) {
		return;
	}

	if ( ! wpum_current_user_can_manage() ) {
		return;
	}

	$user_meta_key = sanitize_text_field( filter_input( INPUT_POST, 'user_meta_key' ) );
	$user_meta_key = 'wpum_' . $user_meta_key;

	$response['error'] = array();
	if ( wpum_field_user_meta_key_exists( $user_meta_key, $field_id ) ) {
		$response['error'][] = 'The user meta key must be unique for each field';
	}

	wp_send_json_success( $response );
}
add_action( 'wp_ajax_validate_user_meta_key', 'wpum_validate_user_meta_key' );


add_action( 'the_content', function ( $content ) {
	$registration = filter_input( INPUT_GET, 'registration', FILTER_UNSAFE_RAW );
	$registration = sanitize_text_field( $registration );
	if ( empty( $registration ) || 'success' !== $registration ) {
		return $content;
	}

	if ( is_page( wpum_get_core_page_id( 'register' ) ) ) {
		return $content;
	}

	global $post;

	if ( isset( $post ) && ( has_shortcode( $post->post_content, 'wpum_register' ) || has_block( 'wpum/registration-form', $post ) ) ) {
		return $content;
	}

	$success_message = apply_filters( 'wpum_registration_success_message', esc_html__( 'Registration complete. We have sent you a confirmation email with your details.', 'wp-user-manager' ) );

	ob_start();
	WPUM()->templates
		->set_template_data(
			array(
				'message' => $success_message,
			)
		)
		->get_template_part( 'messages/general', 'success' );

	return ob_get_clean() . $content;
} );
