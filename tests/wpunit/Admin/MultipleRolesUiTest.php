<?php

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

/**
 * Test the multiple user roles UI on the admin user edit page.
 *
 * Carbon Fields 3.x renders fields via React. The UI function uses a
 * MutationObserver to relocate the entire CF container (preserving the
 * React root) next to the WP role dropdown, then hides the WP dropdown.
 *
 * @see https://github.com/WPUserManager/wp-user-manager/issues/431
 */
class MultipleRolesUiTest extends WPUMTestCase {

	public function _setUp() {
		parent::_setUp();
		wpum_update_option( 'allow_multiple_user_roles', true );
	}

	public function _tearDown() {
		wpum_update_option( 'allow_multiple_user_roles', false );
		parent::_tearDown();
	}

	/**
	 * The UI script should use a MutationObserver to wait for the CF React
	 * field (.wpum-multiple-user-roles) and then relocate the container.
	 */
	public function test_roles_ui_script_uses_mutation_observer() {
		$user = $this->factory()->user->create_and_get( array( 'role' => 'subscriber' ) );

		ob_start();
		wpum_modify_multiple_roles_ui( $user );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'MutationObserver', $output, 'Script should use MutationObserver to detect CF rendering.' );
		$this->assertStringContainsString( '.wpum-multiple-user-roles', $output, 'Script should target the .wpum-multiple-user-roles class.' );
	}

	/**
	 * The UI script should hide the default WordPress role dropdown.
	 */
	public function test_roles_ui_hides_wp_default_role_dropdown() {
		$user = $this->factory()->user->create_and_get( array( 'role' => 'subscriber' ) );

		ob_start();
		wpum_modify_multiple_roles_ui( $user );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'user-role-wrap', $output, 'Script should reference .user-role-wrap to hide the WP role dropdown.' );
		$this->assertStringContainsString( '.hide()', $output, 'Script should use jQuery .hide() to hide the WP role dropdown.' );
	}

	/**
	 * When multiple roles is disabled, the UI function should output nothing.
	 */
	public function test_roles_ui_outputs_nothing_when_disabled() {
		wpum_update_option( 'allow_multiple_user_roles', false );

		$user = $this->factory()->user->create_and_get( array( 'role' => 'subscriber' ) );

		ob_start();
		wpum_modify_multiple_roles_ui( $user );
		$output = ob_get_clean();

		$this->assertEmpty( trim( $output ), 'No output expected when multiple roles is disabled.' );
	}

	/**
	 * The roles field must not keep its own copy of the roles. A stored copy showed
	 * instead of the user's real roles, and saving the profile put it back.
	 */
	public function test_roles_field_stores_nothing_in_user_meta() {
		global $pagenow;
		$original_pagenow = $pagenow;
		$pagenow          = 'user-edit.php';

		wpum_register_multiple_roles_field();

		$pagenow = $original_pagenow;

		$field = null;
		$repository = \WPUM\Carbon_Fields\Carbon_Fields::resolve( 'container_repository' );
		foreach ( array_reverse( $repository->get_containers() ) as $container ) {
			foreach ( $container->get_fields() as $container_field ) {
				if ( 'wpum_user_roles' === $container_field->get_base_name() ) {
					$field = $container_field;
					break 2;
				}
			}
		}

		$this->assertNotNull( $field, 'The roles field should be registered on user-edit.php.' );
		$this->assertInstanceOf( \WPUM\Carbon_Fields\Datastore\Empty_Datastore::class, $field->get_datastore() );

		$user_id = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		$field->get_datastore()->set_object_id( $user_id );
		$field->set_value( array( 'editor' ) );
		$field->save();

		$stored = array_filter(
			array_keys( get_user_meta( $user_id ) ),
			function ( $key ) {
				return 0 === strpos( $key, '_wpum_user_roles' );
			}
		);
		$this->assertEmpty( $stored, 'Saving the roles field should not write user meta.' );
	}

	/**
	 * The multiple roles field registration function should exist.
	 */
	public function test_multiselect_field_registered_when_multiple_roles_enabled() {
		$this->assertTrue(
			function_exists( 'wpum_register_multiple_roles_field' ),
			'wpum_register_multiple_roles_field() should be defined.'
		);

		$this->assertTrue(
			(bool) wpum_get_option( 'allow_multiple_user_roles' ),
			'Multiple roles option should be enabled for this test.'
		);
	}
}
