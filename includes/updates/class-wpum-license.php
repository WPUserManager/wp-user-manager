<?php
/**
 * Handles the license management for each addon.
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
 * License
 */
class WPUM_License {

	/**
	 * Holds the addon file.
	 *
	 * @var string
	 */
	private $file;

	/**
	 * Store the addon license key.
	 *
	 * @var string
	 */
	private $license;

	/**
	 * Item name from the site.
	 *
	 * @var string
	 */
	private $item_name;

	/**
	 * Item id from the site.
	 *
	 * @var string
	 */
	private $item_id;

	/**
	 * Item shortname.
	 *
	 * @var string
	 */
	private $item_shortname;

	/**
	 * Item version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * The author of the plugin.
	 *
	 * @var string
	 */
	private $author;

	/**
	 * Api url.
	 *
	 * @var string
	 */
	private $api_url;

	/**
	 * Option holding the license key that every addon uses unless it has its own key.
	 */
	const SHARED_KEY_OPTION = '_wpum_license_key';

	/**
	 * Every addon license on this site, by shortname.
	 *
	 * @var WPUM_License[]
	 */
	protected static $instances = array();

	/**
	 * Construction function.
	 *
	 * @param string      $file      file path.
	 * @param string      $item_name item name.
	 * @param string      $item_id
	 * @param string      $version   version of the addon.
	 * @param string      $author    author of the addon.
	 * @param string|null $_api_url
	 */
	public function __construct( $file, $item_name, $item_id, $version, $author, $_api_url = null ) {

		$this->file      = $file;
		$this->item_name = $item_name;
		$this->item_id   = $item_id;
		$this->version   = $version;
		$this->author    = $author;

		if ( false !== strpos( $item_id, '.' ) ) {
			// Fix older versions of addons that had these arguments reversed
			$this->item_id = $version;
			$this->version = $item_id;
		}

		$this->api_url = apply_filters( 'wpum_api_url', 'https://wpusermanager.com' );

		if ( ! empty( $_api_url ) ) {
			$this->api_url = $_api_url;
		}

		$this->item_shortname = 'wpum_' . preg_replace( '/[^a-zA-Z0-9_\s]/', '', str_replace( ' ', '_', strtolower( $this->item_name ) ) );
		$this->license        = $this->get_saved_license_key();

		self::$instances[ $this->item_shortname ] = $this;

		$this->includes();
		$this->hooks();
	}

	/**
	 * Every addon license on this site, by shortname.
	 *
	 * @return WPUM_License[]
	 */
	public static function get_instances() {
		return self::$instances;
	}

	/**
	 * The addon's name.
	 *
	 * @return string
	 */
	public function get_item_name() {
		return $this->item_name;
	}

	/**
	 * Option holding this addon's own license key.
	 *
	 * @return string
	 */
	public function get_key_option_name() {
		return '_' . $this->item_shortname . '_license_key';
	}

	/**
	 * Whether this addon has its own key, rather than using the shared license key.
	 *
	 * @return bool
	 */
	public function has_own_license_key() {
		return '' !== trim( (string) get_option( $this->get_key_option_name(), '' ) );
	}

	/**
	 * The key this addon uses: its own key if it has one, otherwise the shared license key.
	 *
	 * @return string
	 */
	protected function get_saved_license_key() {
		$own = trim( (string) get_option( $this->get_key_option_name(), '' ) );

		if ( '' !== $own ) {
			return $own;
		}

		return trim( (string) get_option( self::SHARED_KEY_OPTION, '' ) );
	}

	/**
	 * Move a key that every addon shares into the shared license key field, once.
	 *
	 * Before the shared field, a site with a bundle had the same key in every addon's box.
	 * When two or more addons have keys, all the same, and the shared field is empty, the key moves to
	 * the shared field and the addon boxes are emptied, so each addon keeps using that key.
	 * Different keys are left where they are.
	 *
	 * @return void
	 */
	public static function maybe_move_shared_key() {
		if ( empty( self::$instances ) || get_option( 'wpum_license_key_moved' ) ) {
			return;
		}

		update_option( 'wpum_license_key_moved', 1, false );

		if ( '' !== trim( (string) get_option( self::SHARED_KEY_OPTION, '' ) ) ) {
			return;
		}

		$keys = array();
		foreach ( self::$instances as $instance ) {
			$key = trim( (string) get_option( $instance->get_key_option_name(), '' ) );
			if ( '' !== $key ) {
				$keys[ $instance->get_key_option_name() ] = $key;
			}
		}

		// Two or more addons with the same key. A single addon's key stays in its own box.
		if ( count( $keys ) < 2 || 1 !== count( array_unique( $keys ) ) ) {
			return;
		}

		update_option( self::SHARED_KEY_OPTION, reset( $keys ) );

		foreach ( array_keys( $keys ) as $option ) {
			update_option( $option, '' );
		}
	}

	/**
	 * Forget the cached license status and update details, so the next request asks the store again.
	 *
	 * @return void
	 */
	public function clear_cached_status() {
		delete_site_transient( $this->item_shortname . '_license_data' );

		// The updater's cache key, see WPUM_EDD_SL_Plugin_Updater::__construct().
		delete_option( 'edd_sl_' . md5( serialize( basename( $this->file, '.php' ) . $this->license . false ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
	}

	/**
	 * This addon's license status, as the store last reported it.
	 *
	 * @return string A store status such as `valid` or `expired`, `error` if the store couldn't be reached, or `empty` with no key.
	 */
	public function get_status() {
		return $this->get_status_from_data( $this->get_license_data() );
	}

	/**
	 * @param array $license_data
	 *
	 * @return string
	 */
	protected function get_status_from_data( $license_data ) {
		if ( isset( $license_data['status'] ) ) {
			return $license_data['status'];
		}

		if ( isset( $license_data['error'] ) ) {
			return 'error';
		}

		return 'empty';
	}

	/**
	 * Include the updater library.
	 */
	private function includes() {

		if ( ! class_exists( 'WPUM_EDD_SL_Plugin_Updater' ) ) {
			require_once WPUM_PLUGIN_DIR . 'includes/updates/WPUM_EDD_SL_Plugin_Updater.php';
		}
	}

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	private function hooks() {

		// Register settings.
		add_filter( 'wpum_licenses_register_addon_settings', array( $this, 'settings' ), 1 );

		// Activate license.
		add_action( 'carbon_fields_theme_options_container_saved', array( $this, 'handle_activate_license' ), 10, 2 );

		// Activate licenses that were saved but never activated (2.9.14 - 2.9.19).
		add_action( 'wpum_reactivate_inactive_licenses', array( $this, 'maybe_activate_site_inactive_license' ) );

		// Deactivate license key.
		add_action( 'admin_init', array( $this, 'handle_deactivate_license' ) );

		// Updater.
		add_action( 'init', array( $this, 'auto_updater' ), 0 );

		$plugin_name = plugin_basename( $this->file );
		add_action( "after_plugin_row_{$plugin_name}", array( $this, 'plugin_page_notices' ), 10, 3 );
		add_action( "in_plugin_update_message-{$plugin_name}", array( $this, 'in_plugin_update_message' ), 10, 2 );
	}

	/**
	 * Register settings for the new addon.
	 *
	 * @param array $settings
	 *
	 * @return array
	 */
	public function settings( $settings ) {
		$license_data = $this->get_license_data();
		$status       = $this->get_status_from_data( $license_data );
		$expires      = isset( $license_data['expires'] ) ? $license_data['expires'] : '';

		// translators: %1$s wpum addon name
		$field = Field::make( 'text', $this->item_shortname . '_license_key', sprintf( __( '%1$s License Key', 'wp-user-manager' ), $this->item_name ) )
						->set_help_text( $this->get_status_notice( $status, $expires ) );

		if ( ! $this->has_own_license_key() ) {
			$field->set_attribute( 'placeholder', __( 'Uses the license key above', 'wp-user-manager' ) );
		}

		$new_settings[] = $field;

		return array_merge( $settings, $new_settings );
	}

	/**
	 * Activate a license.
	 *
	 * @param mixed                                   $user_data Unused.
	 * @param \WPUM\Carbon_Fields\Container\Container $container The container that was saved.
	 *
	 * @return void
	 */
	public function handle_activate_license( $user_data = null, $container = null ) {

		// This hook fires for every Carbon Fields options page, only act on the licenses page.
		if ( ! $container || ! method_exists( $container, 'get_page_file' ) || 'wpum-licenses' !== $container->get_page_file() ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Carbon Fields 3 posts compacted input, so the key is no longer at $_POST['_{shortname}_license_key'].
		// The fields have already been saved by the time this runs, so read the key back from the DB:
		// the addon's own key, or the shared license key when it has none.
		$license = sanitize_text_field( $this->get_saved_license_key() );

		if ( empty( $license ) ) {
			return;
		}

		// $this->license was loaded before the save. If the key was replaced, drop the old key's cached
		// status so is_valid() checks the new key rather than returning early on the old one.
		if ( $license !== $this->license ) {
			$this->license = $license;
			delete_site_transient( $this->item_shortname . '_license_data' );
		}

		if ( $this->is_valid() ) {
			return;
		}

		$response = $this->activate_license( $license, $this->get_license_site_url() );

		if ( ! is_wp_error( $response ) ) {
			// Tell WordPress to look for updates.
			set_site_transient( 'update_plugins', null );

			$data = $this->prepare_license_data( $response );

			if ( isset( $data['error'] ) ) {
				return;
			}

			$this->set_license_data( $data );
		}
	}

	/**
	 * Activate the stored license if EDD reports it as not active for this site.
	 *
	 * Licenses saved on 2.9.14 - 2.9.19 were stored but never activated, because
	 * handle_activate_license() couldn't see the Carbon Fields 3 compacted input.
	 * EDD reports such a key as `inactive` if it has never been activated anywhere, or
	 * `site_inactive` if it is active on another site. Only those two are touched, so
	 * expired, disabled or invalid licenses are left alone.
	 *
	 * @return void
	 */
	public function maybe_activate_site_inactive_license() {
		// Uses the cached status when there is one, otherwise checks with EDD.
		$data = $this->get_license_data();

		if ( ! isset( $data['status'] ) || ! in_array( $data['status'], array( 'inactive', 'site_inactive' ), true ) ) {
			return;
		}

		$response = $this->activate_license( $this->license, $this->get_license_site_url() );

		if ( is_wp_error( $response ) ) {
			return;
		}

		$data = $this->prepare_license_data( $response );

		if ( isset( $data['error'] ) ) {
			return;
		}

		$this->set_license_data( $data );

		// Tell WordPress to look for updates.
		set_site_transient( 'update_plugins', null );
	}

	/**
	 * Deactivate a license
	 */
	public function handle_deactivate_license() {
		$license = filter_input( INPUT_GET, $this->item_shortname . '_deactivation' );

		if ( empty( $license ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! wp_verify_nonce( $license, $this->item_shortname ) ) {
			return;
		}

		$response = $this->deactivate_license( $this->get_license_site_url() );

		// make sure the response came back okay
		if ( is_wp_error( $response ) ) {
			wp_die( wp_kses_post( $response->get_error_message() ) );
		}

		if ( 'deactivated' === $response->license ) {
			delete_site_transient( $this->item_shortname . '_license_data' );
			wp_safe_redirect( add_query_arg( array( 'license' => 'deactivated' ), admin_url( 'options-general.php?page=wpum-licenses' ) ) );
		}
	}

	/**
	 * @param string $endpoint
	 * @param string $license
	 * @param string $site_url
	 *
	 * @return mixed|WP_Error|null
	 */
	protected function api_request( $endpoint, $license, $site_url ) {
		$api_params = array(
			'edd_action' => $endpoint,
			'license'    => $license,
			'item_id'    => $this->item_id,
			'url'        => $site_url,
		);

		$response = wp_remote_post( $this->api_url, array(
			'timeout' => 15,
			'body'    => $api_params,
		) );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			if ( is_wp_error( $response ) ) {
				$message = $response->get_error_message();
			} else {
				$message = __( 'An error occurred, please try again.', 'wp-user-manager' );
			}

			return new WP_Error( 'wpum-api', $message );
		}

		return json_decode( wp_remote_retrieve_body( $response ) );
	}

	/**
	 * @param string $license
	 * @param string $site_url
	 *
	 * @return mixed|WP_Error|null
	 */
	protected function activate_license( $license, $site_url ) {
		return $this->api_request( 'activate_license', $license, $site_url );
	}

	/**
	 * @param string $site_url
	 *
	 * @return mixed|WP_Error|null
	 */
	protected function deactivate_license( $site_url ) {
		return $this->api_request( 'deactivate_license', $this->license, $site_url );
	}

	/**
	 * Trigger updates for the plugin.
	 *
	 * @return void
	 */
	public function auto_updater() {
		// To support auto-updates, this needs to run during the wp_version_check cron job for privileged users.
		$doing_cron = defined( 'DOING_CRON' ) && DOING_CRON;
		if ( ! current_user_can( 'manage_options' ) && ! $doing_cron ) {
			return;
		}

		$data = array(
			'version'   => $this->version,
			'license'   => $this->license,
			'item_id'   => $this->item_id,
			'item_name' => $this->item_name,
			'author'    => $this->author,
			'url'       => $this->get_license_site_url(),
		);

		new WPUM_EDD_SL_Plugin_Updater( $this->api_url, $this->file, $data );
	}

	/**
	 * Retrieve a deactivation url for a given plugin license.
	 *
	 * @return string
	 */
	private function get_license_deactivation_url() {
		return wp_nonce_url( admin_url( 'options-general.php?page=wpum-licenses' ), $this->item_shortname, $this->item_shortname . '_deactivation' );
	}

	/**
	 * @param array $license_data
	 *
	 * @return array
	 */
	protected function prepare_license_data( $license_data ) {
		if ( isset( $license_data->success ) && ! (bool) $license_data->success && isset( $license_data->error ) ) {
			return array(
				'url'    => $this->get_license_site_url(),
				'status' => $license_data->error,
			);
		}

		if ( ! isset( $license_data->license ) ) {
			return array( 'error' => 'error' );
		}

		$data = array(
			'url'    => $this->get_license_site_url(),
			'status' => $license_data->license,
		);

		if ( isset( $license_data->success ) && $license_data->success ) {
			$data['expires'] = $license_data->expires;
		}

		return $data;
	}

	/**
	 * @param array $data
	 */
	protected function set_license_data( $data = array() ) {
		$expires = HOUR_IN_SECONDS * 12;
		if ( isset( $data['error'] ) ) {
			$expires = 60;
		}

		set_site_transient( $this->item_shortname . '_license_data', $data, $expires );
	}

	/**
	 * @return array
	 */
	protected function get_license_data() {
		if ( empty( $this->license ) ) {
			return array();
		}

		$data = get_site_transient( $this->item_shortname . '_license_data' );

		if ( ! $data ) {
			return $this->check_license();
		}

		if ( isset( $data['url'] ) && ! $this->is_same_site( $data['url'], $this->get_license_site_url() ) ) {
			$data = $this->move_license( $data );
		}

		return $data;
	}

	/**
	 * Move the license to this site's URL after the site has moved, such as staging to live.
	 *
	 * Runs at most once a day per addon. Before 2.10.2 it ran on every admin and AJAX request
	 * whenever the URL differed, so sites whose URL changes from one request to the next
	 * deactivated and re-activated their licenses all day.
	 *
	 * @param array $data The cached license data, licensed to another URL.
	 *
	 * @return array
	 */
	protected function move_license( $data ) {
		$lock = $this->item_shortname . '_license_moved';

		if ( get_site_transient( $lock ) ) {
			return $data;
		}

		// Set before the API calls, so a failed or slow move isn't retried on the next request.
		set_site_transient( $lock, 1, DAY_IN_SECONDS );

		$this->deactivate_license( $data['url'] );

		$response = $this->activate_license( $this->license, $this->get_license_site_url() );
		if ( ! is_wp_error( $response ) ) {
			$data = $this->prepare_license_data( $response );
			$this->set_license_data( $data );
		}

		return $data;
	}

	/**
	 * The URL this site's licenses are activated for.
	 *
	 * Uses the home option rather than home_url(), which multilingual plugins filter per
	 * language and which follows the request's scheme. A multisite network is one site.
	 *
	 * @return string
	 */
	protected function get_license_site_url() {
		if ( is_multisite() ) {
			return untrailingslashit( set_url_scheme( 'http://' . get_network()->domain . get_network()->path ) );
		}

		return untrailingslashit( get_option( 'home' ) );
	}

	/**
	 * Whether two URLs are the same site, ignoring the scheme, www and a trailing slash, as EDD does.
	 *
	 * @param string $url_a
	 * @param string $url_b
	 *
	 * @return bool
	 */
	protected function is_same_site( $url_a, $url_b ) {
		$normalise = function ( $url ) {
			$url = strtolower( untrailingslashit( trim( $url ) ) );

			return preg_replace( '#^(https?://)?(www\.)?#', '', $url );
		};

		return $normalise( $url_a ) === $normalise( $url_b );
	}

	/**
	 * @return bool
	 */
	protected function is_valid() {
		$license_data = $this->get_license_data();
		if ( empty( $license_data ) || isset( $license_data['error'] ) ) {
			return false;
		}

		if ( ! isset( $license_data['status'] ) || 'valid' !== $license_data['status'] ) {
			return false;
		}

		return true;
	}

	/**
	 * @return array
	 */
	protected function check_license() {
		$response = $this->api_request( 'check_license', $this->license, $this->get_license_site_url() );

		$data = $this->prepare_license_data( $response );

		$this->set_license_data( $data );

		return $data;
	}

	/**
	 * Add a notice when the license has not been activated yet.
	 *
	 * @param string $plugin_file
	 * @param array  $plugin_data
	 * @param string $status
	 */
	public function plugin_page_notices( $plugin_file, $plugin_data, $status ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by after_plugin_row hook.
		$has_update = isset( $plugin_data['new_version'] ) && version_compare( $plugin_data['Version'], $plugin_data['new_version'] ) === -1;

		$license_data   = $this->get_license_data();
		$licence_status = $this->get_status_from_data( $license_data );
		$expires        = isset( $license_data['expires'] ) ? $license_data['expires'] : '';

		if ( 'active' === $licence_status ) {
			return;
		}

		$colspan = wp_is_auto_update_enabled_for_type( 'plugin' ) ? 4 : 3;

		$message      = false;
		$notice_class = 'notice-error';

		$status_message = $this->license_state_message( $licence_status, $expires, $has_update );
		if ( ! empty( $status_message ) ) {
			$message = $status_message;
		}

		if ( $has_update && 'valid' !== $licence_status ) {
			$plugin_name = $plugin_data['Name'];
			$details_url = self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . $plugin_data['slug'] . '&section=changelog&TB_iframe=true&width=600&height=800' );

			// translators: %1$s wpum addon name %2$s plugin details url %3$s thickbox HTML class names
			$notice_message = sprintf( __( 'There is a new version of %1$s available. <a href="%2$s" %3$s>View version %4$s details</a>.', 'wp-user-manager' ), $plugin_name, esc_url( $details_url ), sprintf( 'class="thickbox open-plugin-details-modal" aria-label="%s"', esc_attr( sprintf( __( 'View %1$s version %2$s details', 'wp-user-manager' ), $plugin_name, $plugin_data['new_version'] ) ) ), esc_attr( $plugin_data['new_version'] ) );
			$message        = $notice_message . ' ' . $message;
			$notice_class   = 'notice-warning';
		}

		$slug               = isset( $plugin_data['slug'] ) ? $plugin_data['slug'] : strtolower( str_replace( ' ', '-', $plugin_data['Name'] ) );
		$update_notice_wrap = '<tr id="wpum-addon-notice-' . $slug . '" class="plugin-update-tr wpum-addon-notice-tr active"><td colspan="' . $colspan . '" class="colspanchange plugin-update"><div class="notice inline update-message ' . $notice_class . ' notice-alt wpum-invalid-license"><p>%s</p></div></td></tr>';

		if ( ( empty( $this->license ) || $has_update ) && $message ) {
			echo wp_kses_post( sprintf( $update_notice_wrap, $message ) );
			?>
			<script type="application/javascript">
				(function ($) {
					$( document ).ready( function() {
						$( 'tr[data-plugin="<?php echo esc_html( $plugin_file ); ?>"]' ).addClass( 'update' );

						if ( $( '#<?php echo esc_attr( $slug ); ?>-update' ).length ) {
							<?php if ( ! $has_update ) : ?>
							$( '#wpum-addon-notice-<?php echo esc_attr( $slug ); ?>' ).remove();
							$( '#<?php echo esc_attr( $slug ); ?>-update em' ).remove();
							<?php else : ?>
							$( '#<?php echo esc_attr( $slug ); ?>-update' ).remove();
							<?php endif; ?>
						}

					} );
				})( jQuery );
			</script>
			<?php
		}
	}

	/**
	 * @return string
	 */
	protected function get_renew_url() {
		$url = sprintf( "https://wpusermanager.com/checkout/?edd_license_key={$this->license}&download_id={$this->item_id}" );

		$url .= '&utm_source=WP%20User%20Manager&utm_medium=insideplugin&utm_campaign=WP%20User%20Manager&utm_content=plugins';

		return $url;
	}

	/**
	 * Display a license reminder on the plugin list screen
	 *
	 * @param array $plugin_data
	 * @param array $response
	 */
	public function in_plugin_update_message( $plugin_data, $response ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by in_plugin_update_message hook.
		$message = '';
		if ( empty( $this->license ) ) {
			// translators: %1$s licenses page URL
			echo wp_kses_post( sprintf( __( '<a href="%1$s">Activate your license</a> to update.', 'wp-user-manager' ), esc_url( admin_url( 'options-general.php?page=wpum-licenses' ) ) ) );

			return;
		}

		$license_data = $this->get_license_data();
		$status       = $this->get_status_from_data( $license_data );

		if ( 'expired' === $status ) {
			// translators: %1$s renewal URL
			$message = sprintf( __( '<a href="%1$s" target="_blank">Renew your license</a> to update.', 'wp-user-manager' ), $this->get_renew_url() );
		}

		if ( $message ) {
			echo '' . wp_kses_post( $message );
		}
	}

	/**
	 * Get message related to license state.
	 *
	 * @param string $status
	 * @param string $expires
	 * @param bool   $has_update
	 *
	 * @return string
	 */
	public function license_state_message( $status, $expires = '', $has_update = false ) {
		$message = '';
		if ( empty( $this->license ) && ! $has_update ) {
			// translators: %1$s activation URL %2$s wpum addon name
			return sprintf( __( 'Please <a href="%1$s">activate your license</a> to receive updates and support for the %2$s addon.', 'wp-user-manager' ), esc_url( admin_url( 'options-general.php?page=wpum-licenses' ) ), '<strong>' . $this->item_name . '</strong>' );
		}

		if ( empty( $this->license ) && $has_update ) {
			// translators: %1$s activation URL
			return sprintf( __( 'Please <a href="%1$s">activate your license</a> to update.', 'wp-user-manager' ), esc_url( admin_url( 'options-general.php?page=wpum-licenses' ) ) );
		}

		switch ( $status ) {
			case 'expired':
				// translators: %s expiry date
				$message = sprintf( __( 'Your license key expired on %s.', 'wp-user-manager' ), date_i18n( get_option( 'date_format' ), strtotime( $expires, time() ) ) ) . ' ' . sprintf( __( '<a href="%1$s" target="_blank">Renew your license</a> to get access to updates and support.', 'wp-user-manager' ), $this->get_renew_url() );
				break;
			case 'disabled':
			case 'revoked':
				// translators: %s wpum contact URL
				$message = sprintf( __( 'Your license key has been disabled. <a href="%s" target="_blank">Please contact support</a>.', 'wp-user-manager' ), 'https://wpusermanager.com/contact/' );
				break;
			case 'missing':
			case 'invalid':
				$message = __( 'Invalid license. Please double-check the license and try again.', 'wp-user-manager' );
				break;
			case 'inactive':
			case 'site_inactive':
				$message = __( 'Your license is not active for this site.', 'wp-user-manager' );
				break;
			case 'item_name_mismatch':
			case 'invalid_item_id':
			case 'key_mismatch':
			case 'license_not_activable':
				$message = $this->wrong_key_message();
				break;
			case 'no_activations_left':
				$message = __( 'Your license key has reached its activation limit.', 'wp-user-manager' );
				break;
			case 'error':
				$message = $this->store_unreachable_message();
				break;
			case 'valid':
			case 'empty':
				break;
			default:
				$message = $this->unknown_status_message( $status );
		}

		return $message;
	}

	/**
	 * @param string $status
	 * @param string $expires
	 *
	 * @return string
	 */
	public function get_status_notice( $status, $expires = '' ) {
		$message      = $this->get_status_message( $status, $expires );
		$status_class = 'notice-error';

		if ( 'valid' === $status ) {
			$status_class = 'notice-success';
		}

		if ( ! empty( $message ) ) {
			// Prefixed: a bare status such as `error` or `updated` is a class that WordPress moves to the top of the page.
			$message = '<div class="wpum-license-message is-alt ' . $status_class . ' wpum-license-status-' . sanitize_html_class( $status ) . '"><p>' . $message . '</p></div>';
		}

		if ( 'valid' === $status ) {
			$inline   = __( 'License successfully activated.', 'wp-user-manager' );
			$message  = '<div class="wpum-license-message is-alt notice-success"><p>' . $inline . '</p></div>';
			$message .= '<br/><a href="' . $this->get_license_deactivation_url() . '" class="button">' . esc_html__( 'Deactivate license', 'wp-user-manager' ) . '</a>';
		}

		return $message;
	}

	/**
	 * Display a message related to the license.
	 *
	 * @param string $status
	 * @param string $expires
	 *
	 * @return string
	 */
	public function get_status_message( $status, $expires = '' ) {
		if ( empty( $this->license ) ) {
			return '';
		}

		$message = '';

		switch ( $status ) {
			case 'expired':
				// translators: %s expired license date
				$message = sprintf( __( 'Your license key expired on %s.', 'wp-user-manager' ), date_i18n( get_option( 'date_format' ), strtotime( $expires, time() ) ) ) . ' ' . sprintf( __( '<a href="%1$s" target="_blank">Renew your license</a> to get access to updates and support.', 'wp-user-manager' ), $this->get_renew_url() );
				break;
			case 'disabled':
			case 'revoked':
				// translators: %s wpum contact url
				$message = sprintf( __( 'Your license key has been disabled. <a href="%s">Please contact support</a>.', 'wp-user-manager' ), 'https://wpusermanager.com/contact/' );
				break;
			case 'missing':
			case 'invalid':
				$message = __( 'Invalid license. Please double-check the license and try again.', 'wp-user-manager' );
				break;
			case 'inactive':
			case 'site_inactive':
				$message = __( 'Your license is not active for this site. Please click \'Save Changes\' to activate. ', 'wp-user-manager' );
				break;
			case 'item_name_mismatch':
			case 'invalid_item_id':
			case 'key_mismatch':
			case 'license_not_activable':
				$message = $this->wrong_key_message();
				break;
			case 'error':
				$message = $this->store_unreachable_message();
				break;
			case 'no_activations_left':
				// translators: %1$s wpum subscription url %2$s wpum purchase history url
				$message = sprintf( __( 'Your license key has reached its activation limit. <a target="_blank" href="%1$s">Upgrade</a> the license or <a target="_blank" href="%2$s">deactivate</a> existing sites.', 'wp-user-manager' ), 'https://wpusermanager.com/checkout/subscriptions/', 'https://wpusermanager.com/checkout/purchase-history/' );
				break;
		}

		if ( empty( $message ) && ! in_array( $status, array( 'valid', 'empty' ), true ) ) {
			$message = $this->unknown_status_message( $status );
		}

		return $message;
	}

	/**
	 * Message for a key that belongs to another product.
	 *
	 * @return string
	 */
	protected function wrong_key_message() {
		// translators: %1$s wpum addon name, %2$s URL of the customer's licenses
		return sprintf( __( 'This key is not for %1$s. Enter your bundle license key, or the %1$s key from <a href="%2$s" target="_blank">your account</a>.', 'wp-user-manager' ), $this->item_name, 'https://wpusermanager.com/checkout/purchase-history/' );
	}

	/**
	 * Message for when the license store couldn't be reached.
	 *
	 * @return string
	 */
	protected function store_unreachable_message() {
		return __( 'We couldn\'t reach wpusermanager.com to check this license. Please try again in a few minutes.', 'wp-user-manager' );
	}

	/**
	 * Message for a status this class doesn't know, so it never shows as blank.
	 *
	 * @param string $status
	 *
	 * @return string
	 */
	protected function unknown_status_message( $status ) {
		// translators: %s license status from the store
		return sprintf( __( 'This license could not be activated (%s).', 'wp-user-manager' ), esc_html( $status ) );
	}
}
