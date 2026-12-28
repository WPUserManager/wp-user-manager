<?php
/**
 * Handles the Stripe billing account page
 *
 * @package     wp-user-manager
 * @copyright   Copyright (c) 2022, WP User Manager
 * @license     https://opensource.org/licenses/GPL-3.0 GNU Public License
 */

namespace WPUserManager\Stripe;

use WPUM\Stripe\Invoice as StripeInvoice;
use WPUM\Stripe\Stripe;
use WPUserManager\Stripe\Controllers\Invoices;
use WPUserManager\Stripe\Controllers\Products;
use WPUserManager\Stripe\Models\User;

/**
 * Account
 */
class Account {

	/**
	 * @var string
	 */
	protected $public_key;

	/**
	 * @var string
	 */
	protected $secret_key;

	/**
	 * @var string
	 */
	protected $gateway_mode;

	/**
	 * @var Billing|null
	 */
	protected $billing;

	/**
	 * @var Products|null
	 */
	protected $products;

	/**
	 * Whether each user still owes a payment, by user ID, for this request.
	 *
	 * @var array
	 */
	protected static $owes_payment = array();

	/**
	 * Set while checking payment status, since the check itself tests capabilities.
	 *
	 * @var bool
	 */
	protected static $checking_payment = false;

	/**
	 * Registration constructor.
	 *
	 * @param string        $public_key
	 * @param string        $secret_key
	 * @param string        $gateway_mode
	 * @param Billing|null  $billing
	 * @param Products|null $products
	 */
	public function __construct( $public_key, $secret_key, $gateway_mode, $billing, $products ) {
		$this->public_key   = $public_key;
		$this->secret_key   = $secret_key;
		$this->gateway_mode = $gateway_mode;
		$this->billing      = $billing;
		$this->products     = $products;
	}

	/**
	 * Init
	 */
	public function init() {
		add_filter( 'wpum_get_account_page_tabs', array( $this, 'register_account_tab' ) );
		add_action( 'wpum_account_page_content_billing', array( $this, 'account_tab_content' ) );

		$this->enforce_payment();

		add_action( 'wp_ajax_wpum_stripe_manage_billing', array( $this, 'handle_manage_billing' ) );
		add_action( 'wp_ajax_wpum_stripe_checkout', array( $this, 'handle_checkout' ) );

		add_action( 'template_redirect', array( $this, 'handle_download_invoice' ) );
		add_action( 'wpum_account_page_content', array( $this, 'render_payment_message' ), 9 );
	}

	/**
	 * Restrict users who still owe a payment. Runs whether or not Stripe has keys,
	 * so disconnecting Stripe or switching mode doesn't lift the restriction.
	 */
	public function enforce_payment() {
		add_action( 'template_redirect', array( $this, 'unsubscribed_redirect' ) );
		add_filter( 'rest_pre_dispatch', array( $this, 'refuse_unpaid_rest_requests' ), 10, 3 );
		add_filter( 'user_has_cap', array( $this, 'restrict_unpaid_capabilities' ), 10, 4 );
		add_filter( 'wpum_user_access_roles', array( $this, 'withhold_unpaid_access_roles' ), 10, 2 );
		add_action( 'added_user_meta', array( $this, 'flush_payment_status' ), 10, 2 );
		add_action( 'updated_user_meta', array( $this, 'flush_payment_status' ), 10, 2 );
		add_action( 'deleted_user_meta', array( $this, 'flush_payment_status' ), 10, 2 );
	}

	/**
	 * Redirect users who aren't subscribed or paid
	 */
	public function unsubscribed_redirect() {
		if ( ! is_user_logged_in() ) {
			return;
		}

		global $post;

		$account_id = wpum_get_core_page_id( 'account' );

		$allowed_pages = array();
		if ( $account_id ) {
			$allowed_pages[] = $account_id;
		}

		$allowed_pages = apply_filters( 'wpum_stripe_not_paid_allowed_pages', $allowed_pages );
		$allowed_pages = array_map( 'intval', $allowed_pages );

		if ( isset( $post ) && in_array( $post->ID, $allowed_pages, true ) ) {
			return;
		}

		if ( ! $this->owes_payment( get_current_user_id() ) ) {
			return;
		}

		// Without Stripe keys there's no Billing tab, so send them to the account page.
		if ( $this->billing ) {
			$redirect = $this->billing->getBillingURL();
		} else {
			$redirect = $account_id ? get_permalink( $account_id ) : '';
		}

		if ( ! $redirect ) {
			return;
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Refuse REST requests from users who still owe a payment. The front-end
	 * redirect runs on template_redirect, which REST requests never reach, so
	 * without this an unpaid account could read the site's content through
	 * /wp/v2/posts and /wp/v2/pages.
	 *
	 * @param mixed            $result  Response to replace the requested version with.
	 * @param \WP_REST_Server  $server  Server instance.
	 * @param \WP_REST_Request $request Request used to generate the response.
	 *
	 * @return mixed
	 */
	public function refuse_unpaid_rest_requests( $result, $server, $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInExtendedClassBeforeLastUsed -- Matches the rest_pre_dispatch filter signature.
		if ( null !== $result || ! is_user_logged_in() ) {
			return $result;
		}

		if ( ! $this->owes_payment( get_current_user_id() ) ) {
			return $result;
		}

		$allowed_routes = apply_filters( 'wpum_stripe_not_paid_allowed_rest_routes', array( '/wpum/v1/stripe' ) );
		if ( in_array( untrailingslashit( $request->get_route() ), $allowed_routes, true ) ) {
			return $result;
		}

		return new \WP_Error( 'wpum_payment_required', esc_html__( 'Please complete your payment to access this site.', 'wp-user-manager' ), array( 'status' => 403 ) );
	}

	/**
	 * Does the user still owe a payment: an inactive subscription, or an unpaid one-time plan?
	 *
	 * @param int $user_id
	 *
	 * @return bool
	 */
	public function owes_payment( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! $user_id ) {
			return false;
		}

		// Most users never registered on a paid form: skip loading their subscription.
		if ( ! get_user_meta( $user_id, 'wpum_stripe_plan_' . wpum_get_option( 'stripe_gateway_mode', 'test' ), true ) && ! get_user_meta( $user_id, 'wpum_stripe_payment_required', true ) ) {
			return false;
		}

		if ( ! isset( self::$owes_payment[ $user_id ] ) ) {
			// Restored afterwards, not cleared, so a check nested inside another keeps the outer one guarded.
			$was_checking           = self::$checking_payment;
			self::$checking_payment = true;

			try {
				$user = new User( $user_id );
				$owes = $user->shouldBeSubscribed() ? ! $user->isSubscribed() : ! $user->isPaid();

				/**
				 * Whether a user who registered on a paid form still owes a payment. A user who
				 * owes is redirected to Billing, kept to read-only capabilities, refused on REST
				 * and denied their WPUM access roles. Return false to exempt someone, for example
				 * a role that doesn't need to pay. Only runs for users with a plan or the
				 * payment-required marker; everyone else never owes.
				 *
				 * @param bool $owes Whether the user owes a payment.
				 * @param User $user The user.
				 */
				$owes = (bool) apply_filters( 'wpum_stripe_user_owes_payment', $owes, $user );
			} finally {
				self::$checking_payment = $was_checking;
			}

			self::$owes_payment[ $user_id ] = $owes;
		}

		return self::$owes_payment[ $user_id ];
	}

	/**
	 * Limit users who still owe a payment to reading, everywhere on the site.
	 * The front-end redirect only covers theme pages, not wp-admin, REST or AJAX.
	 *
	 * @param array    $allcaps
	 * @param array    $caps
	 * @param array    $args
	 * @param \WP_User $user
	 *
	 * @return array
	 */
	public function restrict_unpaid_capabilities( $allcaps, $caps, $args, $user ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInExtendedClassBeforeLastUsed -- Matches the user_has_cap filter signature.
		// Administrators count as paid in owes_payment(). Don't exempt by capability
		// here: a custom role sold at registration can carry manage_options.
		if ( self::$checking_payment || empty( $user->ID ) ) {
			return $allcaps;
		}

		if ( ! apply_filters( 'wpum_stripe_restrict_unpaid_capabilities', true, $user ) ) {
			return $allcaps;
		}

		if ( ! $this->owes_payment( $user->ID ) ) {
			return $allcaps;
		}

		return array_intersect_key( $allcaps, array_flip( array( 'exist', 'read' ) ) );
	}

	/**
	 * Role-restricted content checks role membership, not capabilities, so
	 * withhold the roles too while a payment is outstanding.
	 *
	 * @param array    $roles
	 * @param \WP_User $user
	 *
	 * @return array
	 */
	public function withhold_unpaid_access_roles( $roles, $user ) {
		// While owes_payment() runs its filter, a callback that asks for the user's roles gets
		// their real roles, as restrict_unpaid_capabilities() does for capabilities.
		if ( self::$checking_payment || empty( $user->ID ) ) {
			return $roles;
		}

		if ( ! apply_filters( 'wpum_stripe_restrict_unpaid_capabilities', true, $user ) ) {
			return $roles;
		}

		return $this->owes_payment( $user->ID ) ? array() : $roles;
	}

	/**
	 * Forget a user's cached payment status when their meta changes, e.g. a plan is paid.
	 *
	 * @param int|array $meta_id
	 * @param int       $user_id
	 */
	public function flush_payment_status( $meta_id, $user_id ) {
		unset( self::$owes_payment[ (int) $user_id ] );
	}

	/**
	 * @param array $tabs
	 *
	 * @return array
	 */
	public function register_account_tab( $tabs ) {
		$user = new User( get_current_user_id() );

		// Subscribers manage billing here, and unpaid one-time buyers pay here.
		if ( ! $user->shouldBeSubscribed() && $user->isPaid() ) {
			return $tabs;
		}

		$tabs['billing'] = array(
			'name'     => esc_html__( 'Billing', 'wp-user-manager' ),
			'priority' => - 1,
		);

		return $tabs;
	}

	/**
	 * Account content
	 *
	 * @throws \WPUM\Stripe\Exception\ApiErrorException
	 */
	public function account_tab_content() {
		ob_start();

		$header = __( 'Billing', 'wp-user-manager' );
		if ( 'test' === $this->gateway_mode ) {
			$header .= ' (Stripe is connected in Test Mode)';
		}

		WPUM()->templates
			->set_template_data( array( 'header' => apply_filters( 'wpum_stripe_account_billing_header', $header ) ) )
			->get_template_part( 'stripe/account/header' );

		$user = new User( get_current_user_id() );

		$shouldBeSubscribed = $user->shouldBeSubscribed();
		if ( $shouldBeSubscribed && $user->hasSubscriptionOnDisallowedPlan() ) {
			WPUM()->templates
				->set_template_data( array( 'message' => apply_filters( 'wpum_stripe_account_subscription_plan_not_allowed_message', __( 'Your subscription has been changed to a plan that isn\'t available for your account. Use Manage Billing to switch back to your plan.', 'wp-user-manager' ) ) ) )
				->get_template_part( 'messages/general', 'error' );
		} elseif ( $shouldBeSubscribed && ! $user->isSubscribed() ) {
			WPUM()->templates
				->set_template_data( array( 'message' => apply_filters( 'wpum_stripe_account_subscription_required_error_message', __( 'An active subscription is required.', 'wp-user-manager' ) ) ) )
				->get_template_part( 'messages/general', 'error' );
		}

		if ( ! $shouldBeSubscribed && ! $user->isPaid() ) {
			WPUM()->templates
				->set_template_data( array( 'message' => apply_filters( 'wpum_stripe_account_payment_required_error_message', __( 'Payment is required for access to the site.', 'wp-user-manager' ) ) ) )
				->get_template_part( 'messages/general', 'error' );
		}

		if ( $user->subscription && $user->subscription->onGracePeriod() ) {
			WPUM()->templates
				/* translators: %s the datetime the subscription will cancel. */
				->set_template_data( array( 'message' => apply_filters( 'wpum_stripe_account_subscription_cancelled_message', sprintf( __( 'Your plan will be canceled on <strong>%s</strong>.', 'wp-user-manager' ), mysql2date( 'F j, Y', $user->subscription->ends_at ) ), $user->subscription->ends_at ) ) )
				->get_template_part( 'messages/general', 'warning' );
		}

		do_action( 'wpum_stripe_account_after_notices', $user );

		if ( ( $shouldBeSubscribed && ( ! $user->subscription || ! $user->subscription->active() ) ) || ( ! $shouldBeSubscribed && ! $user->isPaid() ) ) {
			$allowed_prices = $user->getAllowedPlanIds();

			$plans_data = array(
				'products'       => $this->get_products_for_prices( $allowed_prices ),
				'allowed_prices' => $allowed_prices,
			);
			WPUM()->templates
				->set_template_data( $plans_data )
				->get_template_part( 'stripe/account/plans' );
		}

		if ( ! $shouldBeSubscribed ) {
			echo ob_get_clean(); // phpcs:ignore

			return;
		}

		if ( $user->subscription && $user->subscription->active() ) {
			// Manage billing
			$plan = $this->products->get_by_plan( $user->subscription->plan_id );

			WPUM()->templates
				->set_template_data( array( 'plan' => $plan ) )
				->get_template_part( 'stripe/account/manage-billing' );
		}

		$invoices = ( new Invoices( $this->gateway_mode ) )->where( 'user_id', $user->ID );

		WPUM()->templates
			->set_template_data( array( 'invoices' => $invoices ) )
			->get_template_part( 'stripe/account/invoices' );

		echo ob_get_clean(); // phpcs:ignore
	}

	/**
	 * The Stripe products, with only the given prices, and without products that have none of them.
	 * Filtered here rather than in the template, so overridden templates can't list other plans.
	 *
	 * @param array $price_ids
	 *
	 * @return array
	 * @throws \WPUM\Stripe\Exception\ApiErrorException
	 */
	public function get_products_for_prices( $price_ids ) {
		$products = array();
		if ( empty( $price_ids ) ) {
			return $products;
		}

		foreach ( (array) $this->products->all() as $key => $product ) {
			if ( empty( $product['prices'] ) ) {
				continue;
			}

			$product['prices'] = array_intersect_key( $product['prices'], array_flip( $price_ids ) );
			if ( empty( $product['prices'] ) ) {
				continue;
			}

			$products[ $key ] = $product;
		}

		return $products;
	}

	/**
	 * @return void
	 * @throws \WPUM\Stripe\Exception\ApiErrorException
	 */
	public function handle_download_invoice() {
		$id = filter_input( INPUT_GET, 'invoice_id', FILTER_VALIDATE_INT );
		if ( empty( $id ) ) {
			return;
		}

		if ( ! is_user_logged_in() ) {
			return;
		}

		global $post;
		if ( ! $post || (int) wpum_get_core_page_id( 'account' ) !== $post->ID ) {
			return;
		}

		$invoice = ( new Invoices( $this->gateway_mode ) )->find( $id );

		if ( get_current_user_id() !== (int) $invoice->user_id ) {
			return;
		}

		Stripe::setApiKey( $this->secret_key );

		try {
			$stripe_invoice = StripeInvoice::retrieve( $invoice->invoice_id );
		} catch ( \Exception $e ) {
			return;
		}

		( new Invoice(
			$stripe_invoice,
			$invoice
		) )->download();
	}

	/**
	 * @throws \WPUM\Stripe\Exception\ApiErrorException
	 */
	public function handle_manage_billing() {
		$nonce = filter_input( INPUT_POST, 'nonce', FILTER_UNSAFE_RAW );
		$nonce = sanitize_text_field( $nonce );

		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'wpum-stripe-manage-billing' ) ) {
			wp_send_json_error( __( 'Unknown Error', 'wp-user-manager' ) );
		}

		$user = new User( get_current_user_id() );

		if ( empty( $user->subscription ) ) {
			wp_send_json_error( __( 'No subscription', 'wp-user-manager' ) );
		}

		$checkout = $this->billing->createStripePortalSession( $this->secret_key, $user->subscription->customer_id );

		if ( ! $checkout ) {
			wp_send_json_error( __( 'Error creating Stripe session', 'wp-user-manager' ) );
		}

		wp_send_json_success( $checkout->toArray() );
	}

	/**
	 * Handle checkout
	 */
	public function handle_checkout() {
		$plan_id = filter_input( INPUT_POST, 'plan', FILTER_UNSAFE_RAW );
		$plan_id = sanitize_text_field( $plan_id );

		if ( empty( $plan_id ) ) {
			wp_send_json_error( __( 'Unknown plan', 'wp-user-manager' ) );
		}

		$nonce = filter_input( INPUT_POST, 'nonce', FILTER_UNSAFE_RAW );
		$nonce = sanitize_text_field( $nonce );

		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'wpum-stripe-plan-' . $plan_id ) ) {
			wp_send_json_error( __( 'Unknown Error', 'wp-user-manager' ) );
		}

		$user = new User( get_current_user_id() );

		// Only the plans this customer signed up for, not every plan on the site.
		if ( ! in_array( $plan_id, $user->getAllowedPlanIds(), true ) ) {
			wp_send_json_error( __( 'Unknown plan', 'wp-user-manager' ) );
		}

		if ( ! $this->products->get_by_plan( $plan_id ) ) {
			wp_send_json_error( '<div class="wpum-message error">' . esc_html__( 'This plan is no longer available. Please contact the site owner.', 'wp-user-manager' ) . '</div>' );
		}

		$form = $user->getFormRegisteredWith();

		$redirect = $this->get_redirect_after_account_payment( $plan_id, $form );

		$checkout_id = $this->billing->createStripeCheckoutSession( 'test' === $this->gateway_mode, $user, $plan_id, $redirect );

		if ( ! $checkout_id ) {
			$error = __( 'There has been an issue when registering, please contact the site owner', 'wp-user-manager' );
			wp_send_json_error( '<div class="wpum-message error">' . $error . '</div>' );
		}

		wp_send_json_success( array( 'id' => $checkout_id ) );
	}

	/**
	 * @param string $plan_id
	 * @param false  $form
	 *
	 * @return false|string
	 */
	public function get_redirect_after_account_payment( $plan_id, $form = false ) {
		$account_url = get_permalink( wpum_get_core_page_id( 'account' ) );
		$billing_url = $this->billing->getBillingURL();

		$return_url = $account_url;
		$product    = $this->products->get_by_plan( $plan_id );
		if ( $product && $product->is_recurring() ) {
			$return_url = $billing_url;
		}

		if ( ! $form ) {
			return add_query_arg( array( 'payment' => 'success' ), $return_url );
		}

		$redirect_page = $form->get_setting( 'registration_redirect' );
		if ( $redirect_page ) {
			$return_url = get_permalink( $redirect_page[0] );
		}

		return apply_filters( 'wpum_registration_form_redirect', $return_url, $form );
	}

	/**
	 * Render payment message
	 */
	public function render_payment_message() {
		$payment = filter_input( INPUT_GET, 'payment', FILTER_UNSAFE_RAW );
		$payment = sanitize_text_field( $payment );
		if ( 'success' !== $payment ) {
			return;
		}

		ob_start();

		WPUM()->templates
			->set_template_data( array( 'message' => apply_filters( 'wpum_account_payment_success_message', esc_html__( 'Payment successfully completed.', 'wp-user-manager' ) ) ) )
			->get_template_part( 'messages/general', 'success' );

		echo ob_get_clean(); // phpcs:ignore
	}
}
