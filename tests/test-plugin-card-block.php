<?php
/**
 * Class Test_Plugin_Card_Block
 *
 * @package gutenberg-blocks
 */

use ThemeIsle\GutenbergBlocks\Render\Plugin_Card_Block;

/**
 * Plugin Card block tests: the plugins_api transient cache.
 */
class Test_Plugin_Card_Block extends WP_UnitTestCase {

	/**
	 * Number of plugins_api calls observed.
	 *
	 * @var int
	 */
	private $api_calls = 0;

	/**
	 * Tear down test environment.
	 */
	public function tear_down() {
		delete_transient( 'otter_plugin_card_otter-blocks' );

		parent::tear_down();
	}

	/**
	 * Short-circuit plugins_api with a stub result and count the calls.
	 *
	 * @return object
	 */
	public function stub_plugins_api() {
		$this->api_calls++;

		return (object) array(
			'name' => 'Otter Blocks',
			'slug' => 'otter-blocks',
		);
	}

	/**
	 * Expose the protected search() method.
	 *
	 * @return Plugin_Card_Block
	 */
	private function get_block() {
		return new class() extends Plugin_Card_Block {
			public function search_public( $slug ) {
				return $this->search( $slug );
			}
		};
	}

	/**
	 * Ensure a second lookup for the same slug is served from the transient
	 * without a second plugins_api call.
	 */
	public function test_search_caches_plugins_api_result() {
		add_filter( 'plugins_api', array( $this, 'stub_plugins_api' ) );

		$block = $this->get_block();

		$first = $block->search_public( 'otter-blocks' );

		$this->assertSame( 1, $this->api_calls );
		$this->assertTrue( $first['success'] );
		$this->assertSame( 'Otter Blocks', $first['data']->name );
		$this->assertNotFalse( get_transient( 'otter_plugin_card_otter-blocks' ) );

		$second = $block->search_public( 'otter-blocks' );

		$this->assertSame( 1, $this->api_calls, 'The cached result must be used instead of a second plugins_api call.' );
		$this->assertSame( 'Otter Blocks', $second['data']->name );
	}

	/**
	 * Text a plugin author publishes on WordPress.org must not run as a shortcode.
	 */
	public function test_plugin_text_keeps_shortcodes_literal() {
		add_filter(
			'plugins_api',
			function () {
				return (object) array(
					'name'              => '[otter_probe]',
					'author'            => '[otter_probe]',
					'short_description' => '[otter_probe]',
					'slug'              => 'otter-blocks',
					'icons'             => array( 'default' => 'https://example.org/icon.png' ),
					'rating'            => 90,
					'active_installs'   => 10,
					'version'           => '1.0',
					'tested'            => '7.2',
					'download_link'     => 'https://example.org/plugin.zip',
				);
			}
		);
		add_shortcode( 'otter_probe', function () { return 'PROBE-RAN'; } );
		$result = apply_filters( 'the_content', '<!-- wp:themeisle-blocks/plugin-cards {"slug":"otter-blocks"} /-->' );
		remove_shortcode( 'otter_probe' );

		$this->assertStringNotContainsString( 'PROBE-RAN', $result );
		$this->assertSame( 5, substr_count( html_entity_decode( $result ), '[otter_probe]' ), $result );
	}

	/**
	 * A failed lookup must print no card and raise no PHP warning; a successful lookup still prints the card.
	 */
	public function test_failed_lookup_renders_no_card() {
		$fail = function () {
			return new WP_Error( 'plugins_api_failed', 'Plugin not found.' );
		};
		add_filter( 'plugins_api', $fail );

		$warnings = array();
		set_error_handler(
			function ( $errno, $errstr ) use ( &$warnings ) {
				$warnings[] = $errstr;
				return true;
			},
			E_WARNING | E_NOTICE
		);
		$failed = apply_filters( 'the_content', '<!-- wp:themeisle-blocks/plugin-cards {"slug":"otter-blocks"} /-->' );
		restore_error_handler();
		remove_filter( 'plugins_api', $fail );

		$this->assertSame( array(), $warnings );
		$this->assertSame( '', trim( $failed ) );

		add_filter(
			'plugins_api',
			function () {
				return (object) array(
					'name'              => 'Otter Blocks',
					'author'            => 'Themeisle',
					'short_description' => 'Blocks.',
					'slug'              => 'otter-blocks',
					'icons'             => array( 'default' => 'https://example.org/icon.png' ),
					'rating'            => 90,
					'active_installs'   => 10,
					'version'           => '1.0',
					'tested'            => '7.2',
					'download_link'     => 'https://example.org/plugin.zip',
				);
			}
		);
		$success = apply_filters( 'the_content', '<!-- wp:themeisle-blocks/plugin-cards {"slug":"otter-blocks"} /-->' );

		$this->assertStringContainsString( 'o-plugin-cards-wrapper', $success );
		$this->assertStringContainsString( '<h4>Otter Blocks</h4>', $success );
	}

	/**
	 * Ensure a failed lookup is not cached, so a later retry can succeed.
	 */
	public function test_search_does_not_cache_errors() {
		add_filter(
			'plugins_api',
			function () {
				$this->api_calls++;
				return new WP_Error( 'plugins_api_failed', 'down' );
			}
		);

		$block  = $this->get_block();
		$result = $block->search_public( 'otter-blocks' );

		$this->assertFalse( $result['success'] );
		$this->assertFalse( get_transient( 'otter_plugin_card_otter-blocks' ) );
	}
}
