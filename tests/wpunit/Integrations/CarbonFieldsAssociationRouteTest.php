<?php
/**
 * Carbon Fields' association REST routes, which every plugin's copy of Carbon Fields registers.
 */

require_once dirname( __DIR__ ) . '/WPUMTestCase.php';

class CarbonFieldsAssociationRouteTest extends WPUMTestCase {

	public function tearDown(): void {
		$_GET = array();

		// Start the next test with a server that doesn't have the second plugin's routes.
		$GLOBALS['wp_rest_server'] = null;

		parent::tearDown();
	}

	/**
	 * @return array[]
	 */
	public function routes() {
		return array(
			'selected options' => array( '/carbon-fields/v1/association' ),
			'options list'     => array( '/carbon-fields/v1/association/options' ),
		);
	}

	/**
	 * @param string $route
	 * @param array  $params
	 *
	 * @return WP_REST_Response
	 */
	protected function get( $route, $params ) {
		// Carbon Fields' handlers read $_GET rather than the request.
		$_GET = $params;

		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * A field that belongs to another plugin.
	 *
	 * @return array
	 */
	protected function other_plugins_field() {
		return array(
			'container_id' => 'carbon_fields_container_other_plugin',
			'field_id'     => 'other_plugin_field',
			'options'      => 'post:post:1',
		);
	}

	/**
	 * Register the route again after WPUM, as a second copy of Carbon Fields does.
	 *
	 * @param string $route
	 */
	protected function register_second_copy( $route ) {
		rest_get_server();

		register_rest_route( 'carbon-fields/v1', substr( $route, strlen( '/carbon-fields/v1' ) ), array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'callback'            => function () {
				return array( 'answered_by' => 'other plugin' );
			},
		) );
	}

	public function test_wpum_registers_the_routes_the_filter_looks_for() {
		// Without the filter, so this fails if a Carbon Fields update renames the routes or its router.
		remove_filter( 'rest_endpoints', 'wpum_carbon_fields_association_endpoints' );
		$routes = rest_get_server()->get_routes();
		add_filter( 'rest_endpoints', 'wpum_carbon_fields_association_endpoints' );

		foreach ( $this->routes() as $route ) {
			$this->assertInstanceOf( \WPUM\Carbon_Fields\REST_API\Router::class, $routes[ $route[0] ][0]['callback'][0] );
		}
	}

	/**
	 * @dataProvider routes
	 */
	public function test_an_unknown_field_is_not_found( $route ) {
		$this->assertSame( 404, $this->get( $route, $this->other_plugins_field() )->get_status() );
	}

	/**
	 * @dataProvider routes
	 */
	public function test_a_request_without_a_field_is_not_found( $route ) {
		$this->assertSame( 404, $this->get( $route, array() )->get_status() );
	}

	/**
	 * @dataProvider routes
	 */
	public function test_another_plugins_field_is_answered_by_that_plugin( $route ) {
		$this->register_second_copy( $route );

		$response = $this->get( $route, $this->other_plugins_field() );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'answered_by' => 'other plugin' ), $response->get_data() );
	}

	/**
	 * @dataProvider routes
	 */
	public function test_malformed_field_names_are_not_found( $route ) {
		$params = array(
			'container_id' => array( 'a' ),
			'field_id'     => array( 'b' ),
		);

		$this->assertSame( 404, $this->get( $route, $params )->get_status() );
	}

	/**
	 * Fields made with the unscoped class names can end up in WPUM's copy, through ensure_addon_class_alias().
	 */
	public function test_a_field_in_wpums_copy_is_still_answered_by_wpum() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$post_id = self::factory()->post->create( array( 'post_title' => 'Association test post' ) );

		$field     = \WPUM\Carbon_Fields\Field::make( 'association', 'wpum_test_association' );
		$container = \WPUM\Carbon_Fields\Container::make( 'post_meta', 'wpum_test_association', 'WPUM association test' );
		$container->add_fields( array( $field ) );

		$this->register_second_copy( '/carbon-fields/v1/association' );

		$response = $this->get( '/carbon-fields/v1/association', array(
			'container_id' => $container->get_id(),
			'field_id'     => $field->get_base_name(),
			'options'      => $post_id . ':post:post',
		) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Association test post', $response->get_data()[0]['title'] );
	}
}
