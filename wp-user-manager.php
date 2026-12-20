<?php
/**
 * Plugin Name: WP User Manager - Registration Form, Login Form, User Profile Builder & Member Directory
 * Plugin URI:  https://wpusermanager.com
 * Description: Beautifully simple user profile directories with frontend login, registration and account customization. WP User Manager is the best solution to manage your community and your users for WordPress.
 * Version:     2.10.13
 * Requires PHP: 7.4
 * Author:      WP User Manager
 * Author URI:  https://wpusermanager.com
 * License:     GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: wp-user-manager
 * Domain Path: /languages
 **/

/**
 * Start WP User Manager.
 * The main function responsible for returning the one true WP User Manager instance to functions everywhere.
 *
 * @return WP_User_Manager
 */
function WPUM() {
	require_once __DIR__ . '/includes/class-wp-user-manager.php';

	return WP_User_Manager::instance( __FILE__, '2.10.13' );
}

WPUM();
