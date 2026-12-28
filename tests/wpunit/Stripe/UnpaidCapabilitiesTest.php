<?php
/**
 * Users who still owe a payment keep only read access, on every part of the
 * site, not just the front-end pages covered by the Billing redirect.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class UnpaidCapabilitiesTest extends WPUMTestCase {

	/**
	 * @var \WPUserManager\Stripe\Account
	 */
	protected $account;

	public function _setUp() {
		parent::_setUp();

		if ( ! class_exists( 'WPUserManager\Stripe\Account' ) ) {
			$this->markTestSkipped( 'Stripe integration is not available.' );
		}

		$cache = new \ReflectionProperty( \WPUserManager\Stripe\Account::class, 'owes_payment' );
		$cache->setAccessible( true );
		$cache->setValue( null, array() );

		$ref           = new \ReflectionClass( \WPUserManager\Stripe\Account::class );
		$this->account = $ref->newInstanceWithoutConstructor();

		add_filter( 'user_has_cap', array( $this->account, 'restrict_unpaid_capabilities' ), 10, 4 );
		add_filter( 'wpum_user_access_roles', array( $this->account, 'withhold_unpaid_access_roles' ), 10, 2 );
		add_action( 'added_user_meta', array( $this->account, 'flush_payment_status' ), 10, 2 );
		add_action( 'updated_user_meta', array( $this->account, 'flush_payment_status' ), 10, 2 );
	}

	public function _tearDown() {
		remove_filter( 'user_has_cap', array( $this->account, 'restrict_unpaid_capabilities' ), 10 );
		remove_filter( 'wpum_user_access_roles', array( $this->account, 'withhold_unpaid_access_roles' ), 10 );
		remove_action( 'added_user_meta', array( $this->account, 'flush_payment_status' ), 10 );
		remove_action( 'updated_user_meta', array( $this->account, 'flush_payment_status' ), 10 );

		parent::_tearDown();
	}

	protected function user_with_plan( $role, $type, $paid ) {
		$user_id = $this->factory()->user->create( array( 'role' => $role ) );
		$product = new \WPUserManager\Stripe\Models\Product( 'price_test', array( 'name' => 'Plan' ), array( 'type' => $type, 'unit_amount' => 1000 ) );
		if ( $paid ) {
			$product->setPaid();
		}
		( new \WPUserManager\Stripe\Models\User( $user_id ) )->setPlanMeta( $product->to_array() );

		return $user_id;
	}

	public function test_unpaid_one_time_author_can_only_read() {
		$user_id = $this->user_with_plan( 'author', 'one_time', false );

		$this->assertTrue( user_can( $user_id, 'read' ) );
		$this->assertFalse( user_can( $user_id, 'edit_posts' ) );
		$this->assertFalse( user_can( $user_id, 'publish_posts' ) );
		$this->assertFalse( user_can( $user_id, 'upload_files' ) );
	}

	public function test_paid_one_time_author_keeps_role_capabilities() {
		$user_id = $this->user_with_plan( 'author', 'one_time', true );

		$this->assertTrue( user_can( $user_id, 'edit_posts' ) );
		$this->assertTrue( user_can( $user_id, 'publish_posts' ) );
	}

	public function test_recurring_author_without_active_subscription_can_only_read() {
		$user_id = $this->user_with_plan( 'author', 'recurring', false );

		$this->assertTrue( user_can( $user_id, 'read' ) );
		$this->assertFalse( user_can( $user_id, 'edit_posts' ) );
	}

	public function test_paid_form_without_recorded_plan_fails_closed() {
		$user_id = $this->factory()->user->create( array( 'role' => 'author' ) );
		update_user_meta( $user_id, 'wpum_stripe_payment_required', 1 );

		$this->assertFalse( user_can( $user_id, 'edit_posts' ) );
	}

	public function test_user_without_stripe_plan_is_unaffected() {
		$user_id = $this->factory()->user->create( array( 'role' => 'author' ) );

		$this->assertTrue( user_can( $user_id, 'edit_posts' ) );
		$this->assertTrue( user_can( $user_id, 'publish_posts' ) );
	}

	public function test_administrator_is_never_restricted() {
		$user_id = $this->user_with_plan( 'administrator', 'one_time', false );

		$this->assertTrue( user_can( $user_id, 'manage_options' ) );
		$this->assertTrue( user_can( $user_id, 'edit_posts' ) );
	}

	public function test_capabilities_return_once_the_plan_is_paid() {
		$user_id = $this->user_with_plan( 'author', 'one_time', false );
		$this->assertFalse( user_can( $user_id, 'edit_posts' ) );

		$product = new \WPUserManager\Stripe\Models\Product( 'price_test', array( 'name' => 'Plan' ), array( 'type' => 'one_time', 'unit_amount' => 1000 ) );
		$product->setPaid();
		( new \WPUserManager\Stripe\Models\User( $user_id ) )->setPlanMeta( $product->to_array() );

		$this->assertTrue( user_can( $user_id, 'edit_posts' ), 'Paying must restore the role without waiting for a new request' );
	}

	public function test_restriction_can_be_turned_off() {
		$user_id = $this->user_with_plan( 'author', 'one_time', false );
		add_filter( 'wpum_stripe_restrict_unpaid_capabilities', '__return_false' );

		$this->assertTrue( user_can( $user_id, 'edit_posts' ) );

		remove_filter( 'wpum_stripe_restrict_unpaid_capabilities', '__return_false' );
	}

	public function test_owes_payment_filter_exempts_a_user() {
		$user_id = $this->user_with_plan( 'author', 'one_time', false );
		$exempt  = function ( $owes, $user ) use ( $user_id ) {
			$this->assertInstanceOf( \WPUserManager\Stripe\Models\User::class, $user );

			return $user->ID === $user_id ? false : $owes;
		};
		add_filter( 'wpum_stripe_user_owes_payment', $exempt, 10, 2 );

		$this->assertFalse( $this->account->owes_payment( $user_id ) );
		$this->assertTrue( user_can( $user_id, 'edit_posts' ), 'An exempt user keeps their role capabilities' );

		wp_set_current_user( $user_id );
		$this->assertSame( array( 'author' ), wpum_get_user_access_roles(), 'An exempt user keeps their access roles' );

		remove_filter( 'wpum_stripe_user_owes_payment', $exempt, 10 );
	}

	public function test_owes_payment_filter_leaves_other_users_restricted() {
		$exempt_id = $this->user_with_plan( 'author', 'one_time', false );
		$other_id  = $this->user_with_plan( 'author', 'one_time', false );
		$exempt    = function ( $owes, $user ) use ( $exempt_id ) {
			return $user->ID === $exempt_id ? false : $owes;
		};
		add_filter( 'wpum_stripe_user_owes_payment', $exempt, 10, 2 );

		$this->assertTrue( $this->account->owes_payment( $other_id ) );
		$this->assertFalse( user_can( $other_id, 'edit_posts' ) );

		remove_filter( 'wpum_stripe_user_owes_payment', $exempt, 10 );
	}

	public function test_owes_payment_filter_can_check_capabilities_without_looping() {
		$user_id = $this->user_with_plan( 'author', 'one_time', false );
		$by_cap  = function ( $owes, $user ) {
			// Checking a capability inside the filter must see the real capabilities.
			return user_can( $user->ID, 'edit_posts' ) ? false : $owes;
		};
		add_filter( 'wpum_stripe_user_owes_payment', $by_cap, 10, 2 );

		$this->assertFalse( $this->account->owes_payment( $user_id ) );

		remove_filter( 'wpum_stripe_user_owes_payment', $by_cap, 10 );
	}

	public function test_owes_payment_filter_can_check_access_roles_without_looping() {
		$user_id  = $this->user_with_plan( 'author', 'one_time', false );
		$by_roles = function ( $owes, $user ) {
			// Asking for the user's access roles inside the filter must see their real roles.
			return in_array( 'author', wpum_get_user_access_roles( get_userdata( $user->ID ) ), true ) ? false : $owes;
		};
		add_filter( 'wpum_stripe_user_owes_payment', $by_roles, 10, 2 );

		try {
			$this->assertFalse( $this->account->owes_payment( $user_id ) );

			wp_set_current_user( $user_id );
			$this->assertSame( array( 'author' ), wpum_get_user_access_roles() );
		} finally {
			remove_filter( 'wpum_stripe_user_owes_payment', $by_roles, 10 );
		}
	}

	public function test_a_check_nested_in_the_filter_keeps_the_outer_check_guarded() {
		$user_id  = $this->user_with_plan( 'author', 'one_time', false );
		$other_id = $this->user_with_plan( 'author', 'one_time', false );
		$nested   = function ( $owes, $user ) use ( $user_id, $other_id ) {
			if ( $user->ID !== $user_id ) {
				return $owes;
			}

			// Checking someone else first must not drop the guard for this user's own check.
			$this->account->owes_payment( $other_id );

			return user_can( $user->ID, 'edit_posts' ) ? false : $owes;
		};
		add_filter( 'wpum_stripe_user_owes_payment', $nested, 10, 2 );

		try {
			$this->assertFalse( $this->account->owes_payment( $user_id ) );
			$this->assertTrue( $this->account->owes_payment( $other_id ) );
		} finally {
			remove_filter( 'wpum_stripe_user_owes_payment', $nested, 10 );
		}
	}

	public function test_a_filter_that_throws_does_not_leave_restrictions_off() {
		$user_id  = $this->user_with_plan( 'author', 'one_time', false );
		$other_id = $this->user_with_plan( 'author', 'one_time', false );
		$throws   = function () {
			throw new \RuntimeException( 'filter failed' );
		};
		add_filter( 'wpum_stripe_user_owes_payment', $throws );

		try {
			$this->account->owes_payment( $user_id );
			$this->fail( 'The filter should have thrown.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'filter failed', $e->getMessage() );
		} finally {
			remove_filter( 'wpum_stripe_user_owes_payment', $throws );
		}

		$this->assertFalse( user_can( $other_id, 'edit_posts' ), 'Another unpaid user is still restricted' );
	}

	public function test_unpaid_author_cannot_see_role_restricted_content() {
		wp_set_current_user( $this->user_with_plan( 'author', 'one_time', false ) );

		$output = do_shortcode( '[wpum_restrict_to_user_roles roles="author"]Members only[/wpum_restrict_to_user_roles]' );

		$this->assertStringNotContainsString( 'Members only', $output, 'Role-restricted content must not render while payment is outstanding, e.g. via the REST API' );
		$this->assertSame( array(), wpum_get_user_access_roles() );
	}

	public function test_paid_author_sees_role_restricted_content() {
		wp_set_current_user( $this->user_with_plan( 'author', 'one_time', true ) );

		$output = do_shortcode( '[wpum_restrict_to_user_roles roles="author"]Members only[/wpum_restrict_to_user_roles]' );

		$this->assertStringContainsString( 'Members only', $output );
		$this->assertSame( array( 'author' ), wpum_get_user_access_roles() );
	}

	public function test_unpaid_custom_role_with_manage_options_is_restricted() {
		add_role( 'wpum_test_manager', 'Manager', array( 'read' => true, 'manage_options' => true, 'edit_posts' => true, 'publish_posts' => true ) );
		$user_id = $this->user_with_plan( 'wpum_test_manager', 'one_time', false );

		$this->assertTrue( user_can( $user_id, 'read' ) );
		$this->assertFalse( user_can( $user_id, 'manage_options' ), 'A role sold at registration must not skip payment by carrying manage_options' );
		$this->assertFalse( user_can( $user_id, 'publish_posts' ) );

		wp_set_current_user( $user_id );
		$this->assertSame( array(), wpum_get_user_access_roles() );

		remove_role( 'wpum_test_manager' );
	}

	public function test_paid_custom_role_with_manage_options_keeps_capabilities() {
		add_role( 'wpum_test_manager', 'Manager', array( 'read' => true, 'manage_options' => true ) );
		$user_id = $this->user_with_plan( 'wpum_test_manager', 'one_time', true );

		$this->assertTrue( user_can( $user_id, 'manage_options' ) );

		remove_role( 'wpum_test_manager' );
	}

	public function test_unpaid_user_does_not_get_role_restricted_fields() {
		$field = new class() {
			public function get_meta( $key ) {
				return 'roles' === $key ? array( 'author' ) : null;
			}
		};

		wp_set_current_user( $this->user_with_plan( 'author', 'one_time', false ) );
		$this->assertFalse( wpum_maybe_display_field( true, $field ), 'Fields for a role must stay hidden while payment is outstanding' );

		wp_set_current_user( $this->user_with_plan( 'author', 'one_time', true ) );
		$this->assertTrue( wpum_maybe_display_field( true, $field ) );
	}

	protected function role_restricted_block( $role ) {
		return array(
			'blockName' => 'core/html',
			'attrs'     => array(
				'wpum_restrict_type'         => 'wpum_restrict_type_role',
				'wpum_restrict_roles'        => array( $role ),
				'wpum_restrict_show_message' => false,
			),
		);
	}

	public function test_unpaid_user_does_not_see_role_restricted_block() {
		$blocks = \WPUM\WPUM_Blocks::get_instance();
		$block  = $this->role_restricted_block( 'subscriber' );

		wp_set_current_user( $this->user_with_plan( 'subscriber', 'one_time', false ) );
		$this->assertSame( '', $blocks->maybe_restrict_content( 'Members only', $block ), 'Role-restricted blocks must stay hidden while payment is outstanding' );

		wp_set_current_user( $this->user_with_plan( 'subscriber', 'one_time', true ) );
		$this->assertSame( 'Members only', $blocks->maybe_restrict_content( 'Members only', $block ) );

		wp_set_current_user( $this->factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->assertSame( '', $blocks->maybe_restrict_content( 'Members only', $block ) );
	}

	public function test_unpaid_user_does_not_see_role_restricted_widget() {
		$blocks   = \WPUM\WPUM_Blocks::get_instance();
		$instance = $this->role_restricted_block( 'subscriber' )['attrs'];

		wp_set_current_user( $this->user_with_plan( 'subscriber', 'one_time', false ) );
		$this->assertFalse( $blocks->maybe_restrict_widget( $instance, null, array() ), 'Role-restricted widgets must stay hidden while payment is outstanding' );

		wp_set_current_user( $this->user_with_plan( 'subscriber', 'one_time', true ) );
		$this->assertSame( $instance, $blocks->maybe_restrict_widget( $instance, null, array() ) );
	}

	public function test_unpaid_user_does_not_see_role_restricted_menu_item() {
		$menus = new class() extends \WPUM_Menus {
			protected function get_item_settings( $item ) {
				return array(
					'convert_to_logout' => false,
					'link_visibility'   => 'in',
					'link_roles'        => array( 'subscriber' ),
				);
			}
		};
		$item  = (object) array( 'ID' => 1, 'url' => 'https://example.com/' );

		wp_set_current_user( $this->user_with_plan( 'subscriber', 'one_time', false ) );
		$this->assertCount( 0, $menus->exclude_menu_items( array( $item ), null, array() ), 'Role-restricted menu items must stay hidden while payment is outstanding' );

		wp_set_current_user( $this->user_with_plan( 'subscriber', 'one_time', true ) );
		$this->assertCount( 1, $menus->exclude_menu_items( array( $item ), null, array() ) );
	}
}
