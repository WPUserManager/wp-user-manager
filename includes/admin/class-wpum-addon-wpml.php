<?php
/**
 * Points WPML sites to the WPML add-on.
 *
 * @package     wp-user-manager
 * @copyright   Copyright (c) 2026, WP User Manager
 * @license     https://opensource.org/licenses/GPL-3.0 GNU Public License
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * When WPML is active but the WPML add-on isn't, shows a dismissible notice on
 * WP User Manager's admin screens that names the add-on and links to it.
 */
class WPUM_Addon_WPML {

	/**
	 * ID of the notice, also the key it is stored under once dismissed.
	 */
	const NOTICE_ID = 'wpum_wpml_addon';

	/**
	 * Folder of the add-on in wp-content/plugins.
	 */
	const ADDON_FOLDER = 'wpum-wpml';

	/**
	 * Add-on page on wpusermanager.com.
	 */
	const ADDON_URL = 'https://wpusermanager.com/addons/wpml/?utm_source=WP%20User%20Manager&utm_medium=insideplugin&utm_campaign=WP%20User%20Manager&utm_content=wpml-notice';

	/**
	 * Hook into WordPress
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_init', array( $this, 'register_notice' ) );
	}

	/**
	 * Is WPML active?
	 *
	 * @return bool
	 */
	public function is_wpml_active() {
		return defined( 'ICL_SITEPRESS_VERSION' );
	}

	/**
	 * Are the WPML plugins the add-on needs besides WPML itself active? Without
	 * String Translation and Translation Management, the add-on deactivates itself.
	 *
	 * @return bool
	 */
	public function has_wpml_requirements() {
		return defined( 'WPML_ST_VERSION' ) && defined( 'WPML_TM_VERSION' );
	}

	/**
	 * Is the WPML add-on active?
	 *
	 * @return bool
	 */
	public function is_addon_active() {
		return class_exists( 'WPUM_WPML' );
	}

	/**
	 * Is the WPML add-on installed, active or not?
	 *
	 * @return bool
	 */
	public function is_addon_installed() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		foreach ( array_keys( get_plugins() ) as $plugin ) {
			if ( 0 === strpos( $plugin, self::ADDON_FOLDER . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Is this one of WP User Manager's admin screens?
	 *
	 * The notice is registered on admin_init, before the current screen is set, so
	 * this goes by the page parameter, which all of them share.
	 *
	 * @return bool
	 */
	public function is_wpum_screen() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return 0 === strpos( $page, 'wpum-' );
	}

	/**
	 * Is this the notices library's AJAX request to dismiss a notice?
	 *
	 * @return bool
	 */
	public function is_dismiss_request() {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return wp_doing_ajax() && 'tdp_dismiss_notice' === $action;
	}

	/**
	 * Should the notice show on this request?
	 *
	 * @return bool
	 */
	public function should_show() {
		if ( ! current_user_can( 'manage_options' ) || ! $this->is_wpml_active() || $this->is_addon_active() ) {
			return false;
		}

		if ( WPUM()->notices->is_dismissed( self::NOTICE_ID ) ) {
			return false;
		}

		// The dismiss request goes to admin-ajax.php, which has no page parameter. The
		// notice must still be registered there, or the dismissal can't find it.
		if ( ! $this->is_dismiss_request() && ! $this->is_wpum_screen() ) {
			return false;
		}

		/**
		 * Filters whether WP User Manager points WPML sites to its WPML add-on.
		 *
		 * @param bool $show True to show the notice.
		 */
		return (bool) apply_filters( 'wpum_show_wpml_addon_notice', true );
	}

	/**
	 * The notice text. It asks to activate the add-on if it's installed, or links to it if not.
	 *
	 * @return string
	 */
	public function get_message() {
		if ( $this->is_addon_installed() ) {
			$message = sprintf(
				// translators: %s URL of the Plugins screen
				__( '<strong>WP User Manager:</strong> WPML is active. To translate custom fields, emails, and the account and profile pages, <a href="%s">activate the WP User Manager WPML add-on</a>.', 'wp-user-manager' ),
				esc_url( admin_url( 'plugins.php' ) )
			);
		} else {
			$message = sprintf(
				// translators: %s URL of the WPML add-on page
				__( '<strong>WP User Manager:</strong> WPML is active. To translate custom fields, emails, and the account and profile pages, you need the <a href="%s" target="_blank" rel="noopener noreferrer">WP User Manager WPML add-on</a>.', 'wp-user-manager' ),
				esc_url( self::ADDON_URL )
			);
		}

		if ( ! $this->has_wpml_requirements() ) {
			$message .= ' ' . __( 'The add-on also needs the WPML String Translation and WPML Translation Management plugins.', 'wp-user-manager' );
		}

		return $message;
	}

	/**
	 * Register the notice with the notices library, which shows it and remembers a dismissal.
	 *
	 * @return void
	 */
	public function register_notice() {
		if ( ! $this->should_show() ) {
			return;
		}

		WPUM()->notices->register_notice( self::NOTICE_ID, 'info', $this->get_message() );
	}
}

( new WPUM_Addon_WPML() )->init();
