<?php


use ThemeIsle\GutenbergBlocks\Server\Template_Cloud_Server;
use ThemeIsle\GutenbergBlocks\Plugins\Template_Cloud;

class Test_Template_Cloud extends WP_UnitTestCase {
	private $template_cloud;
	private $server;

	public function set_up(): void {
		parent::set_up();
		require_once __DIR__ . '/fixtures/vip-http.php';
		$GLOBALS['otter_vip_stub_enabled'] = false;

		/** @var \WP_REST_Server $wp_rest_server */
		global $wp_rest_server;
		$wp_rest_server = new \Spy_REST_Server;

		$this->template_cloud = new Template_Cloud();
		$this->server         = new Template_Cloud_Server();
		$this->server->instance();

		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		$GLOBALS['otter_vip_stub_enabled'] = false;
		unset( $GLOBALS['otter_vip_requests'] );
		delete_option( Template_Cloud::SOURCES_SETTING_KEY );
		parent::tear_down();
	}

	public function test_save_and_get_pattern_sources() {
		$test_sources = [
			[
				'key'  => 'test-key-1',
				'url'  => 'https://example.com',
				'name' => 'Test Source 1'
			]
		];

		$result = Template_Cloud::save_pattern_sources( $test_sources );
		$this->assertTrue( $result );

		$saved_sources = Template_Cloud::get_pattern_sources();
		$this->assertEquals( $test_sources, $saved_sources );
	}

	public function test_delete_patterns_by_key() {
		$key      = 'test-key';
		$patterns = [ 'test-pattern' ];

		Template_Cloud::save_patterns_for_key( $key, $patterns );
		$result = Template_Cloud::delete_patterns_by_key( $key );

		$this->assertTrue( $result );
		$this->assertFalse( get_transient( Template_Cloud::get_cache_key( $key ) ) );
	}

	public function test_update_source_name() {
		$sources = [
			[
				'key'  => 'test-key',
				'url'  => 'https://example.com',
				'name' => 'Old Name'
			]
		];

		Template_Cloud::save_pattern_sources( $sources );
		Template_Cloud::update_source_name( 'test-key', 'New Name' );

		$updated_sources = Template_Cloud::get_pattern_sources();
		$this->assertEquals( 'New Name', $updated_sources[0]['name'] );
	}

	public function test_add_source_invalid_source() {
		$request = new WP_REST_Request( 'POST', '/otter/v1/template-cloud/add-source' );
		$request->set_param( 'key', 'test-key' );
		$request->set_param( 'url', 'https://invalid-url.com' );

		$response = $this->server->add_source( $request );

		$this->assertEquals( 400, $response->get_status() );
		$this->assertArrayHasKey( 'message', $response->get_data() );
	}

	public function test_add_valid_source() {
		// Mock the WP_REST_Request
		$request = new WP_REST_Request( 'POST', '/otter/v1/template-cloud/add-source' );
		$request->set_param( 'key', 'test-key' );
		$request->set_param( 'url', 'https://example.com' );

		// Use reflection to access private method
		$reflection = new ReflectionClass( $this->server );
		$method     = $reflection->getMethod( 'validate_source_and_get_name' );
		$method->setAccessible( true );

		// Mock wp_remote_get response
		add_filter( 'pre_http_request', function ( $preempt, $args, $url ) {
			return [
				'response' => [ 'code' => 200 ],
				'body'     => json_encode( [
					'success'  => true,
					'key_name' => 'Test Source Name'
				] )
			];
		}, 10, 3 );

		// Test the method
		$result = $method->invoke( $this->server, 'https://example.com', 'test-key' );
		$this->assertEquals( 'Test Source Name', $result );

		// Test invalid response
		add_filter( 'pre_http_request', function ( $preempt, $args, $url ) {
			return [
				'response' => [ 'code' => 400 ],
				'body'     => ''
			];
		}, 10, 3 );

		$result = $method->invoke( $this->server, 'https://example.com', 'test-key' );
		$this->assertFalse( $result );
	}

	/**
	 * The source-validation request must not disable TLS certificate verification.
	 */
	public function test_validate_source_does_not_disable_ssl_verification() {
		$reflection = new ReflectionClass( $this->server );
		$method     = $reflection->getMethod( 'validate_source_and_get_name' );
		$method->setAccessible( true );

		$captured = array();
		add_filter( 'pre_http_request', function ( $preempt, $args, $url ) use ( &$captured ) {
			$captured = $args;
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => json_encode( array( 'success' => true, 'key_name' => 'Name' ) ),
			);
		}, 10, 3 );

		$method->invoke( $this->server, 'https://example.com', 'test-key' );

		$this->assertNotFalse( $captured['sslverify'] );
		$this->assertTrue( $captured['reject_unsafe_urls'] );
	}

	public function test_sync_sources_uses_safe_http_defaults() {
		Template_Cloud::save_pattern_sources(
			[
				[
					'key'  => 'test-key',
					'url'  => 'https://example.com',
					'name' => 'Test Source',
				],
			]
		);

		$captured = array();
		$stub     = function ( $preempt, $args ) use ( &$captured ) {
			$captured = $args;

			return array(
				'response' => array( 'code' => 200 ),
				'body'     => wp_json_encode(
					array(
						'success'  => true,
						'data'     => array(),
						'key_name' => 'Test Source',
					)
				),
			);
		};

		add_filter( 'pre_http_request', $stub, 10, 2 );
		Template_Cloud::sync_sources();
		remove_filter( 'pre_http_request', $stub, 10 );

		$this->assertTrue( $captured['sslverify'] );
		$this->assertTrue( $captured['reject_unsafe_urls'] );
	}

	public function test_vip_requests_preserve_request_defaults() {
		$GLOBALS['otter_vip_stub_enabled'] = true;
		$GLOBALS['otter_vip_requests'] = array();

		$reflection = new ReflectionClass( $this->server );
		$method     = $reflection->getMethod( 'validate_source_and_get_name' );
		$method->setAccessible( true );
		$method->invoke( $this->server, 'https://example.com', 'test-key' );

		Template_Cloud::save_pattern_sources(
			array(
				array(
					'key'  => 'test-key',
					'url'  => 'https://example.com',
					'name' => 'Test Source',
				),
			)
		);
		Template_Cloud::sync_sources();

		$this->assertCount( 2, $GLOBALS['otter_vip_requests'] );

		foreach ( $GLOBALS['otter_vip_requests'] as $request ) {
			$this->assertTrue( $request['args']['reject_unsafe_urls'] );
			$this->assertSame( 1, $request['timeout'] );
		}
	}

	public function test_remove_source() {
		$sources = [
			[
				'key'  => 'test-key',
				'url'  => 'https://example.com',
				'name' => 'Test Source'
			]
		];
		Template_Cloud::save_pattern_sources( $sources );

		$request = new WP_REST_Request( 'DELETE', '/otter/v1/template-cloud/delete-source/test-key' );
		$request->set_param( 'key', 'test-key' );

		$response = $this->server->remove_source( $request );

		$this->assertEquals( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['success'] );
		$this->assertEmpty( $response->get_data()['sources'] );
	}

	/**
	 * Answer every source request with the given key name and count the option writes.
	 *
	 * @param mixed $key_name The key name sent by the remote site.
	 * @param int   $writes   Set to the number of times the sources option changed.
	 * @param array $patterns The patterns sent by the remote site.
	 */
	private function mock_remote_key_name( $key_name, &$writes = 0, $patterns = array() ) {
		$writes = 0;

		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			function () use ( $key_name, $patterns ) {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode(
						array(
							'success'  => true,
							'data'     => $patterns,
							'key_name' => $key_name,
						)
					),
				);
			}
		);
		add_action(
			'update_option_' . Template_Cloud::SOURCES_SETTING_KEY,
			function () use ( &$writes ) {
				$writes++;
			}
		);
	}

	/**
	 * Store sources as sent, like the versions that did not sanitize them.
	 *
	 * @param string[] $keys The source keys.
	 */
	private function store_legacy_sources( $keys ) {
		// The setting, and so its sanitizer, is registered after the first sync on `init`.
		remove_all_filters( 'sanitize_option_' . Template_Cloud::SOURCES_SETTING_KEY );

		update_option(
			Template_Cloud::SOURCES_SETTING_KEY,
			array_map(
				function ( $key ) {
					return array(
						'key'  => $key,
						'url'  => 'https://example.com',
						'name' => 'Test Source',
					);
				},
				$keys
			)
		);
	}

	/**
	 * Send a delete request with the key in the JSON body, as the dashboard does.
	 *
	 * @param mixed  $key  The source key.
	 * @param string $role The role of the current user.
	 *
	 * @return WP_REST_Response
	 */
	private function dispatch_delete_source( $key, $role = 'administrator' ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

		$request = new WP_REST_Request( 'DELETE', '/otter/v1/template-cloud/delete-source' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'key' => $key ) ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * A sync that runs before the setting is registered stores a clean name, and only once.
	 */
	public function test_sync_before_setting_registration_stores_clean_name() {
		$this->store_legacy_sources( array( 'test-key' ) );
		$this->mock_remote_key_name( '<b>Renamed</b> source', $writes );

		$this->template_cloud->register_cloud_resources();

		$this->assertSame( 'Renamed source', Template_Cloud::get_pattern_sources()[0]['name'] );
		$this->assertSame( 1, $writes );

		Template_Cloud::sync_sources();
		$this->assertSame( 1, $writes );
	}

	/**
	 * A remote key name without usable text does not replace the stored name.
	 *
	 * @dataProvider unusable_key_names
	 *
	 * @param mixed $key_name The key name sent by the remote site.
	 */
	public function test_sync_keeps_name_when_remote_name_is_unusable( $key_name ) {
		$this->store_legacy_sources( array( 'test-key' ) );
		$this->mock_remote_key_name( $key_name, $writes );

		$sync = Template_Cloud::sync_sources();

		$this->assertSame( array(), $sync['errors'] );
		$this->assertSame( 'Test Source', Template_Cloud::get_pattern_sources()[0]['name'] );
		$this->assertSame( 0, $writes );
	}

	public function unusable_key_names() {
		return array(
			'array'       => array( array( 'a' => array( 'b' ) ) ),
			'boolean'     => array( true ),
			'markup only' => array( '<script>alert(1)</script>' ),
		);
	}

	/**
	 * A source is not added when its remote name has no usable text.
	 *
	 * @dataProvider unusable_key_names
	 *
	 * @param mixed $key_name The key name sent by the remote site.
	 */
	public function test_add_source_rejects_unusable_remote_name( $key_name ) {
		$this->mock_remote_key_name( $key_name );

		$request = new WP_REST_Request( 'POST', '/otter/v1/template-cloud/add-source' );
		$request->set_param( 'key', 'test-key' );
		$request->set_param( 'url', 'https://example.com' );

		$this->assertSame( 400, $this->server->add_source( $request )->get_status() );
		$this->assertSame( array(), Template_Cloud::get_pattern_sources() );
	}

	/**
	 * A source is not added when its key has no usable text, also when saving cleans another source.
	 */
	public function test_add_source_rejects_unusable_key() {
		$this->store_legacy_sources( array( 'one<i>1</i>' ) );
		$this->mock_remote_key_name( 'New source' );

		$request = new WP_REST_Request( 'POST', '/otter/v1/template-cloud/add-source' );
		$request->set_param( 'key', '<b></b>' );
		$request->set_param( 'url', 'https://example.com' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertSame( 400, rest_get_server()->dispatch( $request )->get_status() );
	}

	/**
	 * The first editor load after an update shows the patterns of an old source, with a clean category name.
	 */
	public function test_first_load_registers_patterns_of_an_old_source() {
		$this->store_legacy_sources( array( 'old<i>1</i>' ) );
		$sources            = get_option( Template_Cloud::SOURCES_SETTING_KEY );
		$sources[0]['name'] = '<b>Old</b> library';
		update_option( Template_Cloud::SOURCES_SETTING_KEY, $sources );

		$writes = 0;
		$this->mock_remote_key_name(
			'Old library',
			$writes,
			array(
				array(
					'id'      => 1,
					'title'   => 'Old pattern',
					'slug'    => 'old-source-pattern',
					'content' => '<!-- wp:paragraph --><p>Test</p><!-- /wp:paragraph -->',
				),
			)
		);

		$this->template_cloud->register_cloud_resources();

		$category = \WP_Block_Pattern_Categories_Registry::get_instance()->get_registered( 'ti-tc-old-library' );
		$pattern  = \WP_Block_Patterns_Registry::get_instance()->get_registered( 'otter-blocks/old-source-pattern' );

		$this->assertIsArray( $pattern );
		$this->assertContains( 'ti-tc-old-library', $pattern['categories'] );
		$this->assertSame( 'Old library', $category['label'] );
	}

	/**
	 * A sync stores the name and the patterns of every old source under its clean key.
	 */
	public function test_sync_uses_the_clean_key_of_every_old_source() {
		$this->store_legacy_sources( array( 'one<i>1</i>', 'two<i>2</i>' ) );
		$this->mock_remote_key_name( 'Renamed' );

		Template_Cloud::sync_sources();

		$this->assertSame(
			array( 'one1' => 'Renamed', 'two2' => 'Renamed' ),
			wp_list_pluck( Template_Cloud::get_pattern_sources(), 'name', 'key' )
		);
		$this->assertSame( '[]', get_transient( Template_Cloud::get_cache_key( 'two2' ) ) );
	}

	/**
	 * A sync removes a stored source without a key, because it can not connect and the dashboard can not remove it.
	 */
	public function test_sync_removes_sources_without_a_key() {
		$this->store_legacy_sources( array( '', 'test-key' ) );
		$this->mock_remote_key_name( 'Test Source' );

		$sources   = Template_Cloud::get_pattern_sources();
		$sources[] = array( 'url' => 'https://example.com' );
		update_option( Template_Cloud::SOURCES_SETTING_KEY, $sources );

		Template_Cloud::sync_sources();

		$this->assertSame( array( 'test-key' ), wp_list_pluck( Template_Cloud::get_pattern_sources(), 'key' ) );
	}

	/**
	 * Every stored key can be removed, also one that the route path or the sanitizer would change.
	 *
	 * @dataProvider stored_keys
	 *
	 * @param string $key The stored key.
	 */
	public function test_delete_source_removes_any_stored_key( $key ) {
		$this->store_legacy_sources( array( 'other<i>2</i>', $key, 'abc-123_XYZ' ) );
		$this->mock_remote_key_name( 'Test Source' );

		$response = $this->dispatch_delete_source( $key );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'other2', 'abc-123_XYZ' ), wp_list_pluck( $response->get_data()['sources'], 'key' ) );
		$this->assertSame( array( 'other2', 'abc-123_XYZ' ), wp_list_pluck( Template_Cloud::get_pattern_sources(), 'key' ) );
	}

	public function stored_keys() {
		return array(
			'valid'           => array( 'test-key' ),
			'markup'          => array( 'k<b>1</b>' ),
			'encoded slash'   => array( 'a/b%2Fc?d&e' ),
			'outer space'     => array( ' key ' ),
			'quote and slash' => array( 'a\\b"c' ),
			'empty'           => array( '' ),
		);
	}

	/**
	 * A key that is not stored removes nothing, also when it looks like a stored key after cleaning.
	 */
	public function test_delete_source_with_unknown_key_fails_and_changes_nothing() {
		$this->store_legacy_sources( array( 'k<b>1</b>', 'abc-123_XYZ' ) );
		$this->mock_remote_key_name( 'Test Source', $writes );

		$this->assertSame( 500, $this->dispatch_delete_source( 'k1' )->get_status() );
		$this->assertSame( 400, $this->dispatch_delete_source( array( 'abc-123_XYZ' ) )->get_status() );
		$this->assertSame( 0, $writes );
		$this->assertSame( array( 'k<b>1</b>', 'abc-123_XYZ' ), wp_list_pluck( get_option( Template_Cloud::SOURCES_SETTING_KEY ), 'key' ) );
	}

	public function test_delete_source_requires_manage_options() {
		$this->store_legacy_sources( array( 'test-key' ) );

		$this->assertSame( 403, $this->dispatch_delete_source( 'test-key', 'editor' )->get_status() );
		$this->assertCount( 1, Template_Cloud::get_pattern_sources() );
	}

	/**
	 * The route with the key in the path still works.
	 */
	public function test_delete_source_with_key_in_path() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->store_legacy_sources( array( 'test-key', 'abc-123_XYZ' ) );
		$this->mock_remote_key_name( 'Test Source' );

		$response = rest_get_server()->dispatch( new WP_REST_Request( 'DELETE', '/otter/v1/template-cloud/delete-source/test-key' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'abc-123_XYZ' ), wp_list_pluck( Template_Cloud::get_pattern_sources(), 'key' ) );
	}

	public function test_sync_sources_empty() {
		$response = $this->server->sync_sources();

		$this->assertEquals( 400, $response->get_status() );
		$this->assertArrayHasKey( 'message', $response->get_data() );
	}

	public function test_sanitize_template_cloud_sources() {
		$input = [
			[
				'key'         => 'test-key',
				'url'         => 'https://example.com',
				'name'        => 'Test Source',
				'invalid_key' => 'should be removed'
			]
		];

		$sanitized = Template_Cloud_Server::sanitize_template_cloud_sources( $input );

		$this->assertArrayNotHasKey( 'invalid_key', $sanitized[0] );
		$this->assertCount( 3, array_keys( $sanitized[0] ) );
	}

	/**
	 * Sources saved through the settings endpoint are stored sanitized; a valid source stays unchanged.
	 */
	public function test_settings_endpoint_sanitizes_template_cloud_sources() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					Template_Cloud::SOURCES_SETTING_KEY => array(
						array(
							'key'  => 'k<b>1</b>',
							'url'  => 'javascript:alert(1)',
							'name' => '<script>alert(1)</script>My source',
						),
						array(
							'key'  => 'abc-123_XYZ',
							'url'  => 'https://example.com/cloud/',
							'name' => "Tom's Patterns & More",
						),
					),
				)
			)
		);

		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );

		$this->assertSame(
			array(
				array(
					'key'  => 'k1',
					'url'  => '',
					'name' => 'My source',
				),
				array(
					'key'  => 'abc-123_XYZ',
					'url'  => 'https://example.com/cloud/',
					'name' => "Tom's Patterns & More",
				),
			),
			get_option( Template_Cloud::SOURCES_SETTING_KEY )
		);

		// Saving the stored sources again (sync, add, remove) must not change them.
		$stored = get_option( Template_Cloud::SOURCES_SETTING_KEY );
		$this->assertSame( $stored, Template_Cloud_Server::sanitize_template_cloud_sources( $stored ) );
	}

	/**
	 * Every reader gets a clean name of an old source. The dashboard list also gets the stored key, which **Remove** needs.
	 */
	public function test_every_reader_gets_clean_old_sources() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->store_legacy_sources( array( 'old<i>1</i>', '', 'abc-123_XYZ' ) );
		$stored            = get_option( Template_Cloud::SOURCES_SETTING_KEY );
		$stored[0]['name'] = '<b>Old</b> library';
		$stored[0]['url']  = 'javascript:alert(1)';
		$stored[2]['name'] = "Tom's Patterns & More";
		update_option( Template_Cloud::SOURCES_SETTING_KEY, $stored );

		$settings = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/settings' ) )->get_data();

		$this->assertSame(
			array(
				array(
					'key'  => 'old<i>1</i>',
					'url'  => '',
					'name' => 'Old library',
				),
				$stored[2],
			),
			$settings[ Template_Cloud::SOURCES_SETTING_KEY ]
		);
		$this->assertSame( array( 'Old library', "Tom's Patterns & More" ), wp_list_pluck( Template_Cloud::get_pattern_sources(), 'name' ) );
		$this->assertSame( $stored, get_option( Template_Cloud::SOURCES_SETTING_KEY ), 'Reading does not change the stored sources.' );
	}

	public function test_register_cloud_resources() {
		$sources = [
			[
				'key'  => 'test-key',
				'url'  => 'https://example.com',
				'name' => 'Test Source'
			]
		];
		Template_Cloud::save_pattern_sources( $sources );

		$patterns = [
			[
				'id' => 1,
				'title'   => 'Test Pattern',
				'slug'	=> 'test-pattern',
				'content' => '<!-- wp:paragraph --><p>Test</p><!-- /wp:paragraph -->'
			],
			[
				'id' => 2,
				'title'   => 'Test Pattern 2',
				'slug'    => 'test-pattern-2',
				'content' => '<!-- wp:paragraph --><p>Test</p><!-- /wp:paragraph -->'
			],
		];

		Template_Cloud::save_patterns_for_key( 'test-key', $patterns );

		$this->template_cloud->register_cloud_resources();

		$this->assertTrue(
			\WP_Block_Patterns_Registry::get_instance()->is_registered( 'otter-blocks/test-pattern' )
		);


		$this->assertTrue(
			\WP_Block_Pattern_Categories_Registry::get_instance()->is_registered( 'ti-tc-test-source' )
		);
	}
}
