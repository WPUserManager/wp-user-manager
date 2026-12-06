<?php
/**
 * Renders Login Link widgets saved under the widget's old name.
 *
 * @package     wp-user-manager
 * @copyright   Copyright (c) 2026 WP User Manager
 * @license     https://opensource.org/licenses/GPL-3.0 GNU Public License
 */

/**
 * Login Link widget under the name "login" it had before 2.10.6.
 *
 * Pages saved before then still use that name, which is also the name of Elementor
 * Pro's Login widget. This widget is only registered when no other widget has the
 * name, so those pages keep their login links on sites without Elementor Pro. It's
 * hidden from the panel, so new Login Link widgets use the current name.
 */
class WPUM_LoginLink_Legacy extends WPUM_LoginLink {

	/**
	 * Settings of Elementor Pro's Login widget that the Login Link widget doesn't have.
	 *
	 * @var string[]
	 */
	protected static $elementor_pro_login_settings = array(
		'show_labels',
		'custom_labels',
		'input_size',
		'button_text',
		'button_size',
		'redirect_after_login',
		'redirect_url',
		'redirect_after_logout',
		'redirect_logout_url',
		'show_lost_password',
		'show_register',
		'show_remember_me',
		'show_logged_in_message',
		'user_label',
		'user_placeholder',
		'password_label',
		'password_placeholder',
	);

	/**
	 * @return string
	 */
	public function get_name() {
		return 'login';
	}

	/**
	 * @return bool
	 */
	public function show_in_panel() {
		return false;
	}

	/**
	 * Whether saved widget settings belong to Elementor Pro's Login widget, saved
	 * while Elementor Pro was active, rather than to a Login Link widget.
	 *
	 * @param mixed $settings Saved widget settings.
	 *
	 * @return bool
	 */
	public static function is_elementor_pro_login( $settings ) {
		if ( ! is_array( $settings ) ) {
			return false;
		}

		foreach ( array_keys( $settings ) as $key ) {
			if ( in_array( $key, self::$elementor_pro_login_settings, true ) || preg_match( '/^(?:align|row_gap|button_|field_|label_|links_|message_)/', (string) $key ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Render the login link, unless the widget is Elementor Pro's Login widget.
	 */
	protected function render() {
		if ( self::is_elementor_pro_login( $this->get_data( 'settings' ) ) ) {
			return;
		}

		parent::render();
	}

	/**
	 * Render the plain content, unless the widget is Elementor Pro's Login widget.
	 */
	public function render_plain_content() {
		if ( self::is_elementor_pro_login( $this->get_data( 'settings' ) ) ) {
			return;
		}

		parent::render_plain_content();
	}
}
