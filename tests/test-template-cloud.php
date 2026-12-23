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
