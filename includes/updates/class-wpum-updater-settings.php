<?php
/**
 * Handles the license activation settings for each addon.
 *
 * @package     wp-user-manager
 * @copyright   Copyright (c) 2018, Alessandro Tesoro
 * @license     https://opensource.org/licenses/gpl-license GNU Public License
 * @since       1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WPUM\Carbon_Fields\Container;
use WPUM\Carbon_Fields\Field;

/**
 * The class that handles registration of the license activation settings.
 */
class WPUM_Updater_Settings {

	/**
	 * Get things started.
	 */
	public function __construct() {
		$this->hooks();
	}

	/**
	 * Hook into WP.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_enqueue_scripts', array( $this, 'license_scripts' ) );
		add_action( 'carbon_fields_register_fields', array( $this, 'license_settings_panel' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_action( 'admin_init', array( $this, 'handle_recheck' ) );
		add_action( 'admin_footer', array( $this, 'remove_query_args' ) );
	}

	/**
	 * Register the action panel.
	 *
	 * @return void
	 */
	public function license_settings_panel() {

		$settings = $this->get_registered_fields();

		if ( ! empty( $settings ) ) {
			Container::make( 'theme_options', esc_html__( 'WP User Manager addon licenses', 'wp-user-manager' ) )
			->set_page_parent( 'options-general.php' )
			->set_page_menu_title( esc_html__( 'WPUM Licenses', 'wp-user-manager' ) )
			->set_page_file( 'wpum-licenses' )
			->add_fields( $settings );
		}
	}

	/**
	 * Retrieve a list of settings for the licenses.
	 *
	 * @return array
	 */
	private function get_registered_fields() {

		if ( class_exists( 'WPUM_License' ) ) {
			WPUM_License::maybe_move_shared_key();
		}

		$settings = apply_filters( 'wpum_licenses_register_addon_settings', array() );

		if ( empty( $settings ) ) {
			return $settings;
		}

		$shared = Field::make( 'text', 'wpum_license_key', esc_html__( 'License key', 'wp-user-manager' ) )
			->set_help_text( $this->get_shared_key_help() );

		$addons_intro = Field::make( 'html', 'wpum_addon_license_keys_intro', '' )
			->set_html( '<h3>' . esc_html__( 'Addon license keys', 'wp-user-manager' ) . '</h3><p>' . esc_html__( 'Only needed for an addon with its own key, such as an addon bought on its own. Leave a box empty to use the license key above.', 'wp-user-manager' ) . '</p>' );

		$submission = Field::make( 'hidden', 'wpum_license_submission', '' )->set_classes( 'wpum-license-hidden' );

		return array_merge( array( $shared, $addons_intro ), $settings, array( $submission ) );
	}

	/**
	 * Help text under the shared license key: what it does, how many addons it activates, and a link to check again.
	 *
	 * @return string
	 */
	private function get_shared_key_help() {
		$help = esc_html__( 'A bundle license key (Pro, Plus or Agency) works for every addon. Enter it once here.', 'wp-user-manager' );

		$using = array();
		if ( class_exists( 'WPUM_License' ) && '' !== trim( (string) get_option( WPUM_License::SHARED_KEY_OPTION, '' ) ) ) {
			foreach ( WPUM_License::get_instances() as $license ) {
				if ( ! $license->has_own_license_key() ) {
					$using[] = $license;
				}
			}
		}

		if ( $using ) {
			$active = 0;
			foreach ( $using as $license ) {
				if ( 'valid' === $license->get_status() ) {
					++$active;
				}
			}

			$class = count( $using ) === $active ? 'notice-success' : 'notice-warning';
			// translators: %1$d number of addons active, %2$d number of addons using the shared key
			$summary = sprintf( _n( 'Active for %1$d of %2$d addon.', 'Active for %1$d of %2$d addons.', count( $using ), 'wp-user-manager' ), $active, count( $using ) );
			$help   .= '<div class="wpum-license-message is-alt ' . $class . '"><p>' . esc_html( $summary ) . '</p></div>';
		}

		$recheck_url = wp_nonce_url( admin_url( 'options-general.php?page=wpum-licenses' ), 'wpum_license_recheck', 'wpum_license_recheck' );
		$help       .= '<p><a href="' . esc_url( $recheck_url ) . '">' . esc_html__( 'Check licenses and updates again', 'wp-user-manager' ) . '</a></p>';

		return $help;
	}

	/**
	 * Check every license and update again when the "Check again" link is followed.
	 *
	 * @return void
	 */
	public function handle_recheck() {
		$nonce = filter_input( INPUT_GET, 'wpum_license_recheck', FILTER_UNSAFE_RAW );

		if ( empty( $nonce ) || ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_text_field( $nonce ), 'wpum_license_recheck' ) ) {
			return;
		}

		$this->recheck_licenses();

		wp_safe_redirect( add_query_arg( array( 'license' => 'rechecked' ), admin_url( 'options-general.php?page=wpum-licenses' ) ) );
		exit;
	}

	/**
	 * Forget every cached license status and update check.
	 *
	 * @return void
	 */
	public function recheck_licenses() {
		if ( class_exists( 'WPUM_License' ) ) {
			foreach ( WPUM_License::get_instances() as $license ) {
				$license->clear_cached_status();
			}
		}

		delete_site_transient( 'update_plugins' );
	}

	/**
	 * Load custom styling on the licensing settings page.
	 *
	 * @return void
	 */
	public function license_scripts() {
		$screen = get_current_screen();
		if ( 'settings_page_wpum-licenses' === $screen->base ) {
			wp_enqueue_style( 'wpum-license-styles', WPUM_PLUGIN_URL . 'assets/css/admin/licensing.css', false, WPUM_VERSION );
		}
	}

	/**
	 * Display a notice about the status of licenses.
	 *
	 * @return void
	 */
	public function notices() {
		$license = filter_input( INPUT_GET, 'license', FILTER_UNSAFE_RAW );
		$license = sanitize_text_field( $license );
		if ( is_admin() && current_user_can( 'manage_options' ) && 'deactivated' === $license ) {

			?>
			<div class="notice notice-success is-dismissible">
				<p><strong><?php esc_html_e( 'License successfully deactivated.', 'wp-user-manager' ); ?></strong></p>
			</div>
			<?php

		}

		if ( is_admin() && current_user_can( 'manage_options' ) && 'rechecked' === $license ) {
			?>
			<div class="notice notice-success is-dismissible">
				<p><strong><?php esc_html_e( 'Licenses and updates checked again.', 'wp-user-manager' ); ?></strong></p>
			</div>
			<?php
		}
	}

	/**
	 * Remove url query arguments when on the license page.
	 * Right now only removes the "license" argument.
	 *
	 * @return void
	 */
	public function remove_query_args() {

		$screen = get_current_screen();
		if ( 'settings_page_wpum-licenses' !== $screen->base ) {
			return;
		}

		?>
		<script>
			var wpum_location = jQuery( location );

			window.wpum_removeArguments = function() {
				function removeParam(key, sourceURL) {
					var rtn = sourceURL.split("?")[0],
						param, params_arr = [],
						queryString = (sourceURL.indexOf("?") !== -1) ? sourceURL.split("?")[1] : "";
					if (queryString !== "") {
						params_arr = queryString.split("&");
						for (var i = params_arr.length - 1; i >= 0; i -= 1) {
								param = params_arr[i].split("=")[0];
								if (jQuery.inArray(param, key) > -1) {
										params_arr.splice(i, 1);
								}
						}
						rtn = rtn + "?" + params_arr.join("&");
					}
					return rtn;
				}

				var remove_query_args = ['license'];

				url = wpum_location.attr('href');
				url = removeParam(remove_query_args, url);

				if (typeof history.replaceState === 'function') {
					history.replaceState({}, '', url);
				}
			};

			window.wpum_removeArguments();
		</script>
		<?php
	}
}

new WPUM_Updater_Settings();
