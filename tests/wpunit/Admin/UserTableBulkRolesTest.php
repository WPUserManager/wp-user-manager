<?php
/**
 * The Add role and Remove role bulk actions on the Users screen: WPUM_User_Table.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class UserTableBulkRolesTest extends WPUMTestCase {

	/**
	 * @var WPUM_User_Table
	 */
	protected $table;

	protected $member;

	protected $promoter;

	protected $admin;

	public function _setUp() {
		parent::_setUp();

		// The roles code is only loaded in wp-admin.
		if ( ! function_exists( 'wpum_register_default_roles' ) ) {
			foreach ( array( 'class-wpum-role', 'class-wpum-capability', 'class-wpum-capability-group', 'class-wpum-collection', 'class-wpum-roles', 'functions' ) as $file ) {
				require_once WPUM_PLUGIN_DIR . 'includes/roles/' . $file . '.php';
			}
		}

		if ( ! class_exists( 'WPUM_User_Table' ) ) {
			require_once WPUM_PLUGIN_DIR . 'includes/admin/class-wpum-user-table.php';
		}
		$this->table = new WPUM_User_Table();

		// Below an administrator, but able to promote users.
		add_role( 'promoter', 'Promoter', array( 'read' => true, 'list_users' => true, 'promote_users' => true ) );
		add_role( 'reader', 'Reader', array( 'read' => true ) );
		add_role( 'gold', 'Gold Member', array( 'read' => true, 'access_gold' => true ) );
		wpum_register_default_roles( wp_roles() );
		delete_transient( 'wpum_get_roles' );
		delete_transient( 'wpum_get_roles_admin' );

		$this->member   = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->promoter = $this->factory()->user->create( array( 'role' => 'promoter' ) );
		$this->admin    = $this->factory()->user->create( array( 'role' => 'administrator' ) );

		add_filter( 'wp_redirect', array( $this, 'stop_redirect' ) );
		add_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
		add_filter( 'wp_die_ajax_handler', array( $this, 'die_handler' ) );

		// wp-browser's Ajax test case defines DOING_AJAX for the rest of the run.
		add_filter( 'wp_doing_ajax', '__return_false' );
	}

	public function _tearDown() {
		remove_filter( 'wp_redirect', array( $this, 'stop_redirect' ) );
		remove_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
		remove_filter( 'wp_die_ajax_handler', array( $this, 'die_handler' ) );
		remove_filter( 'wp_doing_ajax', '__return_false' );
		remove_all_filters( 'editable_roles' );
		remove_role( 'promoter' );
		remove_role( 'reader' );
		remove_role( 'gold' );
		wpum_register_default_roles( wp_roles() );
		$_REQUEST = array();
		$_GET     = array();

		parent::_tearDown();
	}

	public function stop_redirect( $location ) {
		throw new \RuntimeException( $location );
	}

	/**
	 * Make wp_die() throw, so a refused request ends the test instead of the run.
	 */
	public function die_handler() {
		return function ( $message ) {
			throw new \LogicException( is_string( $message ) ? $message : 'wp_die' );
		};
	}

	/**
	 * Let users below an administrator give only subscriber and contributor, as a role plugin would.
	 */
	protected function limit_editable_roles() {
		add_filter( 'editable_roles', function ( $roles ) {
			if ( current_user_can( 'manage_options' ) ) {
				return $roles;
			}

			return array_intersect_key( $roles, array_flip( array( 'subscriber', 'contributor' ) ) );
		} );
	}

	/**
	 * Submit the bulk form the way users.php does, and return where it redirects.
	 *
	 * @param string $action add or remove.
	 * @param string $role
	 * @param int[]  $users
	 *
	 * @return string
	 */
	protected function submit( $action, $role, $users ) {
		$request = array(
			'users'                          => array_map( 'strval', $users ),
			"wpum-{$action}-role-top"        => $role,
			"wpum-{$action}-role-submit-top" => ucfirst( $action ),
			'wpum-bulk-users-nonce'          => wp_create_nonce( 'wpum-bulk-users' ),
		);
		$_GET     = $request;
		$_REQUEST = $request;

		try {
			if ( 'add' === $action ) {
				$this->table->handle_users_role_bulk_add();
			} else {
				$this->table->handle_users_role_bulk_remove();
			}
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}

		$this->fail( 'The handler did not redirect.' );
	}

	protected function roles_of( $user_id ) {
		clean_user_cache( $user_id );

		return get_userdata( $user_id )->roles;
	}

	public function test_a_promoter_cannot_add_the_administrator_role_to_themselves() {
		wp_set_current_user( $this->promoter );

		$this->expectException( \LogicException::class );

		try {
			$this->submit( 'add', 'administrator', array( $this->promoter ) );
		} finally {
			$this->assertSame( array( 'promoter' ), array_values( $this->roles_of( $this->promoter ) ) );
			$this->assertFalse( user_can( $this->promoter, 'manage_options' ) );
		}
	}

	public function test_a_promoter_cannot_add_the_administrator_role_to_another_account() {
		wp_set_current_user( $this->promoter );

		$this->expectException( \LogicException::class );

		try {
			$this->submit( 'add', 'administrator', array( $this->member ) );
		} finally {
			$this->assertSame( array( 'subscriber' ), array_values( $this->roles_of( $this->member ) ) );
		}
	}

	public function test_without_a_role_plugin_a_promoter_cannot_give_a_role_with_capabilities_they_lack() {
		wp_set_current_user( $this->promoter );

		$this->expectException( \LogicException::class );

		try {
			$this->submit( 'add', 'gold', array( $this->member ) );
		} finally {
			$this->assertSame( array( 'subscriber' ), array_values( $this->roles_of( $this->member ) ) );
		}
	}

	public function test_a_promoter_can_add_a_role_to_themselves_that_gives_them_nothing_new() {
		wp_set_current_user( $this->promoter );

		$this->submit( 'add', 'reader', array( $this->promoter ) );

		$this->assertEqualsCanonicalizing( array( 'promoter', 'reader' ), $this->roles_of( $this->promoter ) );
	}

	/**
	 * The subscriber role has the legacy level_0 capability, which a custom role usually lacks.
	 */
	public function test_without_a_role_plugin_a_promoter_can_add_the_subscriber_role() {
		wp_set_current_user( $this->promoter );

		$this->submit( 'add', 'subscriber', array( $this->promoter ) );

		$this->assertEqualsCanonicalizing( array( 'promoter', 'subscriber' ), $this->roles_of( $this->promoter ) );
	}

	public function test_a_role_the_user_may_not_give_is_refused() {
		$this->limit_editable_roles();
		wp_set_current_user( $this->promoter );

		$this->expectException( \LogicException::class );

		try {
			$this->submit( 'add', 'administrator', array( $this->member ) );
		} finally {
			$this->assertSame( array( 'subscriber' ), array_values( $this->roles_of( $this->member ) ) );
		}
	}

	public function test_a_role_the_user_may_give_is_added() {
		$this->limit_editable_roles();
		wp_set_current_user( $this->promoter );

		$location = $this->submit( 'add', 'contributor', array( $this->member ) );

		$this->assertEqualsCanonicalizing( array( 'subscriber', 'contributor' ), $this->roles_of( $this->member ) );
		$this->assertStringContainsString( 'update=wpum-role-added', $location );
		$this->assertStringContainsString( 'count=1', $location );
	}

	public function test_an_administrator_can_add_the_administrator_role_to_another_user() {
		$this->limit_editable_roles();
		wp_set_current_user( $this->admin );

		$this->submit( 'add', 'administrator', array( $this->member ) );

		$this->assertEqualsCanonicalizing( array( 'subscriber', 'administrator' ), $this->roles_of( $this->member ) );
	}

	public function test_a_capability_a_filter_denies_counts_as_one_the_promoter_lacks() {
		get_userdata( $this->promoter )->add_cap( 'access_gold' );
		add_filter( 'user_has_cap', array( $this, 'deny_access_gold' ) );
		wp_set_current_user( $this->promoter );

		$this->expectException( \LogicException::class );

		try {
			$this->submit( 'add', 'gold', array( $this->member ) );
		} finally {
			remove_filter( 'user_has_cap', array( $this, 'deny_access_gold' ) );
			$this->assertSame( array( 'subscriber' ), array_values( $this->roles_of( $this->member ) ) );
		}
	}

	public function test_a_capability_a_filter_grants_counts_as_one_the_promoter_has() {
		add_filter( 'user_has_cap', array( $this, 'grant_access_gold' ) );
		wp_set_current_user( $this->promoter );

		try {
			$this->submit( 'add', 'gold', array( $this->member ) );
		} finally {
			remove_filter( 'user_has_cap', array( $this, 'grant_access_gold' ) );
		}

		$this->assertEqualsCanonicalizing( array( 'subscriber', 'gold' ), $this->roles_of( $this->member ) );
	}

	public function deny_access_gold( $allcaps ) {
		$allcaps['access_gold'] = false;

		return $allcaps;
	}

	public function grant_access_gold( $allcaps ) {
		$allcaps['access_gold'] = true;

		return $allcaps;
	}

	public function test_an_administrator_can_give_a_role_with_a_capability_administrators_lack() {
		wp_set_current_user( $this->admin );

		$this->submit( 'add', 'gold', array( $this->member, $this->admin ) );

		$this->assertEqualsCanonicalizing( array( 'subscriber', 'gold' ), $this->roles_of( $this->member ) );
		$this->assertEqualsCanonicalizing( array( 'administrator', 'gold' ), $this->roles_of( $this->admin ) );
	}

	public function test_an_administrator_can_add_a_lower_role_to_themselves() {
		wp_set_current_user( $this->admin );

		$this->submit( 'add', 'editor', array( $this->admin ) );

		$this->assertEqualsCanonicalizing( array( 'administrator', 'editor' ), $this->roles_of( $this->admin ) );
	}

	public function test_a_role_the_user_may_not_give_is_not_removed() {
		$this->limit_editable_roles();
		get_userdata( $this->member )->add_role( 'editor' );
		wp_set_current_user( $this->promoter );

		$this->expectException( \LogicException::class );

		try {
			$this->submit( 'remove', 'editor', array( $this->member ) );
		} finally {
			$this->assertEqualsCanonicalizing( array( 'subscriber', 'editor' ), $this->roles_of( $this->member ) );
		}
	}

	public function test_a_role_the_user_may_give_is_removed() {
		$this->limit_editable_roles();
		get_userdata( $this->member )->add_role( 'contributor' );
		wp_set_current_user( $this->promoter );

		$location = $this->submit( 'remove', 'contributor', array( $this->member ) );

		$this->assertSame( array( 'subscriber' ), array_values( $this->roles_of( $this->member ) ) );
		$this->assertStringContainsString( 'update=wpum-role-removed', $location );
	}

	public function test_a_user_without_promote_users_changes_nothing() {
		$editor = $this->factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );

		$_REQUEST = array(
			'users'                    => array( (string) $editor ),
			'wpum-add-role-top'        => 'administrator',
			'wpum-add-role-submit-top' => 'Add',
			'wpum-bulk-users-nonce'    => wp_create_nonce( 'wpum-bulk-users' ),
		);
		$_GET     = $_REQUEST;

		$this->table->handle_users_role_bulk_add();

		$this->assertSame( array( 'editor' ), array_values( $this->roles_of( $editor ) ) );
	}
}
