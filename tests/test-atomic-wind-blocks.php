<?php
/**
 * Tests for Atomic_Wind_Blocks module.
 *
 * @package gutenberg-blocks
 */

use ThemeIsle\GutenbergBlocks\Plugins\Atomic_Wind_Blocks;

require_once dirname( __FILE__ ) . '/php/migration-test-helper.php';

if ( ! function_exists( 'get_field' ) ) {
	require_once __DIR__ . '/php/acf-parent-cycle.php';
}

/**
 * Atomic Wind Blocks test case.
 */
class TestAtomicWindBlocks extends WP_UnitTestCase {

	/**
	 * Instance under test.
	 *
	 * @var Atomic_Wind_Blocks
	 */
	protected $instance;

	/**
	 * Test post ID.
	 *
	 * @var int
	 */
	protected $post_id;

	/**
	 * Set up each test.
	 */
	public function set_up() {
		parent::set_up();

		$this->unregister_atomic_wind_blocks();
		$this->instance = new Atomic_Wind_Blocks();
		$this->post_id  = $this->factory()->post->create(
			array(
				'post_title'   => 'Test Post Title',
				'post_content' => str_repeat( 'word ', 400 ),
				'post_excerpt' => 'This is the <strong>test</strong> excerpt with some words for trimming purposes here.',
			)
		);

		wp_set_current_user(
			$this->factory()->user->create( array( 'role' => 'administrator' ) )
		);
	}

	/**
	 * Tear down each test.
	 */
	public function tear_down() {
		$this->reset_in_query( false );
		$this->unregister_atomic_wind_blocks();
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * Helper: remove Atomic Wind blocks from the global registry.
	 */
	private function unregister_atomic_wind_blocks() {
		foreach ( array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) as $name ) {
			if ( 0 === strpos( $name, 'atomic-wind/' ) ) {
				unregister_block_type( $name );
			}
		}
	}

	/**
	 * Helper: set the private static $in_query property via reflection.
	 *
	 * @param bool $value Value to set.
	 */
	private function reset_in_query( $value ) {
		$ref = new ReflectionProperty( Atomic_Wind_Blocks::class, 'in_query' );
		$ref->setAccessible( true );
		$ref->setValue( null, $value );
	}

	/**
	 * Helper: build a minimal block array.
	 *
	 * @param string $name  Block name.
	 * @param array  $attrs Block attributes.
	 * @return array
	 */
	private function make_block( $name, $attrs = array() ) {
		return array(
			'blockName'   => $name,
			'attrs'       => $attrs,
			'innerBlocks' => array(),
		);
	}

	/**
	 * Helper: render the Atomic Wind icon block file with attributes.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	private function render_icon_block( $attributes ) {
		if ( WP_Block_Type_Registry::get_instance()->is_registered( 'atomic-wind/icon' ) ) {
			unregister_block_type( 'atomic-wind/icon' );
		}

		register_block_type(
			'atomic-wind/icon',
			array(
				'attributes'      => array(
					'icon'             => array(
						'type'    => 'string',
						'default' => '',
					),
					'customSvgEnabled' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'customSvg'        => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => function ( $attributes ) {
					ob_start();
					include OTTER_BLOCKS_PATH . '/src/atomic-wind/blocks/icon/render.php';
					return ob_get_clean();
				},
			)
		);

		return render_block( $this->make_block( 'atomic-wind/icon', $attributes ) );
	}

	// -------------------------------------------------------
	// Module activation
	// -------------------------------------------------------

	public function test_run_bails_when_option_disabled() {
		delete_option( 'themeisle_blocks_settings_atomic_wind_blocks' );

		$this->instance->run();

		$this->assertFalse(
			has_filter( 'render_block', array( $this->instance, 'render_animation_attrs' ) )
		);
	}

	public function test_run_registers_hooks_when_option_enabled() {
		update_option( 'themeisle_blocks_settings_atomic_wind_blocks', true );

		$this->instance->run();

		$this->assertNotFalse(
			has_filter( 'render_block', array( $this->instance, 'render_animation_attrs' ) )
		);
		$this->assertNotFalse(
			has_filter( 'render_block', array( $this->instance, 'render_state_attrs' ) )
		);
		$this->assertNotFalse(
			has_filter( 'render_block', array( $this->instance, 'render_post_fields' ) )
		);
		$this->assertNotFalse(
			has_filter( 'block_categories_all', array( $this->instance, 'register_category' ) )
		);
	}

	public function test_run_registers_hooks_after_default_for_fresh_install() {
		delete_option( 'themeisle_blocks_settings_atomic_wind_blocks' );
		delete_option( 'themeisle_blocks_settings_atomic_wind_defaulted' );
		update_option( 'otter_blocks_install', time() - HOUR_IN_SECONDS );

		otter_test_maybe_default_atomic_wind_blocks();

		$this->assertTrue( get_option( 'themeisle_blocks_settings_atomic_wind_blocks', false ) );
	}

	public function test_run_bails_for_old_install_without_saved_option_after_default() {
		delete_option( 'themeisle_blocks_settings_atomic_wind_blocks' );
		delete_option( 'themeisle_blocks_settings_atomic_wind_defaulted' );
		update_option( 'otter_blocks_install', time() - ( 2 * DAY_IN_SECONDS ) );

		otter_test_maybe_default_atomic_wind_blocks();

		$this->instance->run();

		$this->assertFalse(
			has_filter( 'render_block', array( $this->instance, 'render_animation_attrs' ) )
		);
	}

	/**
	 * Block titles and descriptions resolve through the otter-blocks catalog.
	 */
	public function test_block_metadata_translates_with_otter_text_domain(): void {
		$translate = static function ( string $translation, string $text, string $context ): string {
			return in_array( $context, array( 'block title', 'block description' ), true ) ? 'otter: ' . $text : $translation;
		};
		add_filter( 'gettext_with_context_otter-blocks', $translate, 10, 3 );
		update_option( 'themeisle_blocks_settings_atomic_wind_blocks', true );

		$this->instance->run();

		remove_filter( 'gettext_with_context_otter-blocks', $translate, 10 );

		$registry = WP_Block_Type_Registry::get_instance();
		$expected = array(
			'box'   => 'Box',
			'text'  => 'Text',
			'image' => 'Image',
			'link'  => 'Link',
			'icon'  => 'Icon',
		);

		foreach ( $expected as $block => $title ) {
			$block_type = $registry->get_registered( 'atomic-wind/' . $block );

			$this->assertInstanceOf( WP_Block_Type::class, $block_type, $block );
			$this->assertSame( 'otter: ' . $title, $block_type->title, $block );
			$this->assertStringStartsWith( 'otter: ', $block_type->description, $block );
		}
	}

	// -------------------------------------------------------
	// register_category
	// -------------------------------------------------------

	public function test_register_category_prepends() {
		$existing   = array( array( 'slug' => 'text', 'title' => 'Text' ) );
		$result     = $this->instance->register_category( $existing );

		$this->assertSame( 'atomic-wind', $result[0]['slug'] );
		$this->assertCount( 2, $result );
	}

	// -------------------------------------------------------
	// icon render
	// -------------------------------------------------------

	public function test_icon_block_renders_legacy_lucide_icon() {
		$result = $this->render_icon_block(
			array(
				'icon' => 'zap',
			)
		);

		$this->assertStringContainsString( '<svg ', $result );
		$this->assertStringContainsString( '<path ', $result );
	}

	public function test_icon_block_renders_default_lucide_icon_when_empty() {
		$result = $this->render_icon_block(
			array(
				'icon' => '',
			)
		);

		$this->assertStringContainsString( '<svg ', $result );
		$this->assertStringContainsString( '<circle ', $result );
	}

	public function test_icon_block_renders_custom_svg_when_enabled() {
		$result = $this->render_icon_block(
			array(
				'customSvgEnabled' => true,
				'customSvg'        => '<svg viewBox="0 0 10 10" fill="none"><path d="M1 1h8v8H1z" stroke="currentColor"/></svg>',
				'icon'             => 'zap',
			)
		);

		$this->assertStringContainsString( '<svg ', $result );
		$this->assertStringContainsString( 'viewBox="0 0 10 10"', $result );
		$this->assertStringContainsString( 'd="M1 1h8v8H1z"', $result );
	}

	public function test_icon_block_sanitizes_custom_svg() {
		$result = $this->render_icon_block(
			array(
				'customSvgEnabled' => true,
				'customSvg'        => '<svg viewBox="0 0 10 10" onload="alert(1)"><script>alert(1)</script><image href="https://example.com/x.png"/><path d="M0 0h10" onclick="alert(2)"/></svg>',
			)
		);

		$this->assertStringContainsString( '<svg ', $result );
		$this->assertStringContainsString( '<path ', $result );
		$this->assertStringNotContainsString( '<script', $result );
		$this->assertStringNotContainsString( '<image', $result );
		$this->assertStringNotContainsString( 'onload', $result );
		$this->assertStringNotContainsString( 'onclick', $result );
		$this->assertStringNotContainsString( 'example.com', $result );
	}

	public function test_icon_block_ignores_custom_svg_when_toggle_is_off() {
		$result = $this->render_icon_block(
			array(
				'customSvgEnabled' => false,
				'customSvg'        => '<svg viewBox="0 0 10 10"><script>alert(1)</script></svg>',
				'icon'             => 'zap',
			)
		);

		$this->assertStringContainsString( '<svg ', $result );
		$this->assertStringContainsString( '<path ', $result );
		$this->assertStringNotContainsString( '<script', $result );
	}

	public function test_icon_block_returns_empty_for_invalid_custom_svg() {
		$result = $this->render_icon_block(
			array(
				'customSvgEnabled' => true,
				'customSvg'        => '<div><script>alert(1)</script></div>',
				'icon'             => 'zap',
			)
		);

		$this->assertSame( '', $result );
	}

	public function test_icon_block_strips_dangerous_attribute_values_but_keeps_elements() {
		$result = $this->render_icon_block(
			array(
				'customSvgEnabled' => true,
				'customSvg'        => '<svg viewBox="0 0 10 10">'
					. '<rect x="1" y="1" width="4" height="4" fill="javascript:alert(1)"/>'
					. '<path d="M0 0h10" fill="url(http://evil.com)"/>'
					. '<circle cx="5" cy="5" r="2" fill="data:image/png;base64,AAAA"/>'
					. '<ellipse cx="3" cy="3" rx="1" ry="1" fill="expression(alert(2))"/>'
					. '</svg>',
			)
		);

		$this->assertStringContainsString( '<rect', $result );
		$this->assertStringContainsString( '<path', $result );
		$this->assertStringContainsString( '<circle', $result );
		$this->assertStringContainsString( '<ellipse', $result );
		$this->assertStringNotContainsString( 'javascript', $result );
		$this->assertStringNotContainsString( 'evil.com', $result );
		$this->assertStringNotContainsString( 'data:', $result );
		$this->assertStringNotContainsString( 'expression(', $result );
	}

	public function test_icon_block_keeps_fragment_url_but_drops_remote_url() {
		$result = $this->render_icon_block(
			array(
				'customSvgEnabled' => true,
				'customSvg'        => '<svg viewBox="0 0 10 10">'
					. '<defs><linearGradient id="grad"><stop offset="0" stop-color="red"/></linearGradient></defs>'
					. '<rect width="10" height="10" fill="url(#grad)"/>'
					. '<path d="M0 0h10" stroke="url(http://evil.com/p)"/>'
					. '</svg>',
			)
		);

		$this->assertStringContainsString( 'url(#grad)', $result );
		$this->assertStringContainsString( '<path', $result );
		$this->assertStringNotContainsString( 'evil.com', $result );
	}

	public function test_icon_block_strips_entity_encoded_javascript_scheme() {
		$result = $this->render_icon_block(
			array(
				'customSvgEnabled' => true,
				'customSvg'        => '<svg viewBox="0 0 10 10"><rect width="10" height="10" fill="java&#115;cript:alert(1)"/></svg>',
			)
		);

		$this->assertStringContainsString( '<rect', $result );
		$this->assertStringNotContainsString( 'javascript', $result );
		$this->assertStringNotContainsString( 'alert', $result );
	}

	public function test_icon_block_returns_empty_for_oversized_custom_svg() {
		$result = $this->render_icon_block(
			array(
				'customSvgEnabled' => true,
				'customSvg'        => '<svg viewBox="0 0 10 10">' . str_repeat( '<path d="M0 0h10"/>', 3000 ) . '</svg>',
			)
		);

		$this->assertSame( '', $result );
	}

	public function test_icon_block_removes_non_allowlisted_tags() {
		$result = $this->render_icon_block(
			array(
				'customSvgEnabled' => true,
				'customSvg'        => '<svg viewBox="0 0 10 10">'
					. '<style>.a{fill:red}</style>'
					. '<use href="#x"/>'
					. '<foreignObject><div>hi</div></foreignObject>'
					. '<path d="M0 0h10"/>'
					. '</svg>',
			)
		);

		$this->assertStringContainsString( '<path', $result );
		$this->assertStringNotContainsStringIgnoringCase( '<style', $result );
		$this->assertStringNotContainsStringIgnoringCase( '<use', $result );
		$this->assertStringNotContainsStringIgnoringCase( '<foreignobject', $result );
		$this->assertStringNotContainsString( 'fill:red', $result );
	}

	public function test_icon_block_keeps_aria_label_attribute() {
		$result = $this->render_icon_block(
			array(
				'customSvgEnabled' => true,
				'customSvg'        => '<svg viewBox="0 0 10 10"><path d="M0 0h10" aria-label="decorative line"/></svg>',
			)
		);

		$this->assertStringContainsString( 'aria-label="decorative line"', $result );
	}

	public function test_icon_block_falls_back_to_circle_for_unknown_icon() {
		$result = $this->render_icon_block(
			array(
				'icon' => 'not-a-real-icon',
			)
		);

		$this->assertStringContainsString( '<svg ', $result );
		$this->assertStringContainsString( '<circle ', $result );
	}

	// -------------------------------------------------------
	// render_animation_attrs
	// -------------------------------------------------------

	public function test_animation_skips_non_atomic_blocks() {
		$block   = $this->make_block( 'core/paragraph', array( 'animation' => 'fade-in' ) );
		$content = '<p class="wp-block">Hello</p>';

		$result = $this->instance->render_animation_attrs( $content, $block );

		$this->assertSame( $content, $result );
	}

	public function test_animation_skips_when_no_animation_attr() {
		$block   = $this->make_block( 'atomic-wind/text' );
		$content = '<p class="wp-block">Hello</p>';

		$result = $this->instance->render_animation_attrs( $content, $block );

		$this->assertSame( $content, $result );
	}

	public function test_animation_injects_data_attribute() {
		$block   = $this->make_block( 'atomic-wind/text', array( 'animation' => 'fade-in' ) );
		$content = '<p class="wp-block">Hello</p>';

		$result = $this->instance->render_animation_attrs( $content, $block );

		$this->assertStringContainsString( 'data-animation="fade-in"', $result );
	}

	public function test_animation_injects_delay() {
		$block   = $this->make_block( 'atomic-wind/box', array(
			'animation'      => 'slide-up',
			'animationDelay' => '300',
		) );
		$content = '<div class="wp-block">Content</div>';

		$result = $this->instance->render_animation_attrs( $content, $block );

		$this->assertStringContainsString( 'data-animation="slide-up"', $result );
		$this->assertStringContainsString( 'data-animation-delay="300"', $result );
	}

	public function test_animation_skips_zero_delay() {
		$block   = $this->make_block( 'atomic-wind/text', array(
			'animation'      => 'fade-in',
			'animationDelay' => '0',
		) );
		$content = '<p class="wp-block">Hello</p>';

		$result = $this->instance->render_animation_attrs( $content, $block );

		$this->assertStringNotContainsString( 'data-animation-delay', $result );
	}

	public function test_animation_skips_when_already_present() {
		$block   = $this->make_block( 'atomic-wind/text', array( 'animation' => 'fade-in' ) );
		$content = '<p data-animation="zoom-in" class="wp-block">Hello</p>';

		$result = $this->instance->render_animation_attrs( $content, $block );

		$this->assertSame( $content, $result );
	}

	// -------------------------------------------------------
	// render_state_attrs
	// -------------------------------------------------------

	public function test_state_skips_non_atomic_blocks() {
		$block   = $this->make_block( 'core/paragraph', array( 'showIf' => 'tab1' ) );
		$content = '<p>Hello</p>';

		$result = $this->instance->render_state_attrs( $content, $block );

		$this->assertSame( $content, $result );
	}

	public function test_state_skips_when_no_state_attrs() {
		$block   = $this->make_block( 'atomic-wind/text' );
		$content = '<p>Hello</p>';

		$result = $this->instance->render_state_attrs( $content, $block );

		$this->assertSame( $content, $result );
	}

	public function test_state_injects_show_if() {
		$block   = $this->make_block( 'atomic-wind/box', array( 'showIf' => 'tab1' ) );
		$content = '<div class="wp-block">Content</div>';

		$result = $this->instance->render_state_attrs( $content, $block );

		$this->assertStringContainsString( 'data-show-if="tab1"', $result );
	}

	public function test_state_injects_hide_if() {
		$block   = $this->make_block( 'atomic-wind/text', array( 'hideIf' => 'panel:closed' ) );
		$content = '<p class="wp-block">Text</p>';

		$result = $this->instance->render_state_attrs( $content, $block );

		$this->assertStringContainsString( 'data-hide-if="panel:closed"', $result );
	}

	public function test_state_injects_both_show_and_hide() {
		$block   = $this->make_block( 'atomic-wind/box', array(
			'showIf' => 'active',
			'hideIf' => 'disabled',
		) );
		$content = '<div>Content</div>';

		$result = $this->instance->render_state_attrs( $content, $block );

		$this->assertStringContainsString( 'data-show-if="active"', $result );
		$this->assertStringContainsString( 'data-hide-if="disabled"', $result );
	}

	public function test_state_trigger_injects_trigger_attrs_not_visibility() {
		$block   = $this->make_block( 'atomic-wind/text', array( 'stateTrigger' => 'tabs' ) );
		$content = '<p class="wp-block">Trigger</p>';

		$result = $this->instance->render_state_attrs( $content, $block );

		$this->assertStringContainsString( 'data-state-trigger="tabs"', $result );
		$this->assertStringContainsString( 'data-state-action="toggle"', $result );
		$this->assertStringNotContainsString( 'data-show-if', $result );
		$this->assertStringNotContainsString( 'data-hide-if', $result );
	}

	public function test_state_trigger_set_action_injects_value() {
		$block   = $this->make_block( 'atomic-wind/link', array(
			'stateTrigger' => 'season',
			'stateAction'  => 'set',
			'stateValue'   => 'spring',
		) );
		$content = '<a class="wp-block">Spring</a>';

		$result = $this->instance->render_state_attrs( $content, $block );

		$this->assertStringContainsString( 'data-state-trigger="season"', $result );
		$this->assertStringContainsString( 'data-state-action="set"', $result );
		$this->assertStringContainsString( 'data-state-value="spring"', $result );
	}

	public function test_state_trigger_toggle_omits_value() {
		$block   = $this->make_block( 'atomic-wind/text', array(
			'stateTrigger' => 'panel',
			'stateAction'  => 'toggle',
		) );
		$content = '<p class="wp-block">Toggle</p>';

		$result = $this->instance->render_state_attrs( $content, $block );

		$this->assertStringContainsString( 'data-state-action="toggle"', $result );
		$this->assertStringNotContainsString( 'data-state-value', $result );
	}

	public function test_state_trigger_default_attr() {
		$block   = $this->make_block( 'atomic-wind/link', array(
			'stateTrigger' => 'season',
			'stateAction'  => 'set',
			'stateValue'   => 'all',
			'stateDefault' => true,
		) );
		$content = '<a class="wp-block">All</a>';

		$result = $this->instance->render_state_attrs( $content, $block );

		$this->assertStringContainsString( 'data-state-default', $result );
	}

	public function test_state_handles_leading_whitespace() {
		$block   = $this->make_block( 'atomic-wind/box', array( 'showIf' => 'active' ) );
		$content = "\n<div class=\"wp-block\">Content</div>";

		$result = $this->instance->render_state_attrs( $content, $block );

		$this->assertStringContainsString( 'data-show-if="active"', $result );
	}

	public function test_state_trigger_value_escapes_xss() {
		$block   = $this->make_block( 'atomic-wind/link', array(
			'stateTrigger' => 'x',
			'stateAction'  => 'set',
			'stateValue'   => '"><script>alert(1)</script>',
		) );
		$content = '<a class="wp-block">Link</a>';

		$result = $this->instance->render_state_attrs( $content, $block );

		$this->assertStringNotContainsString( '<script>', $result );
	}

	public function test_state_skips_trigger_when_already_present() {
		$block   = $this->make_block( 'atomic-wind/link', array(
			'stateTrigger' => 'tabs',
			'stateAction'  => 'set',
			'stateValue'   => 'one',
		) );
		$content = '<a data-state-trigger="tabs" data-state-action="set" data-state-value="one" class="wp-block">Tab</a>';

		$result = $this->instance->render_state_attrs( $content, $block );

		$this->assertSame( $content, $result );
	}

	public function test_state_skips_when_already_present() {
		$block   = $this->make_block( 'atomic-wind/box', array( 'showIf' => 'tab1' ) );
		$content = '<div data-show-if="tab2">Content</div>';

		$result = $this->instance->render_state_attrs( $content, $block );

		$this->assertSame( $content, $result );
	}

	/**
	 * State and animation names holding preg replacement backreference sequences.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function backreference_state_names(): array {
		return array(
			'numbered' => array( 'price$1' ),
			'braced'   => array( 'price${0}' ),
			'slashed'  => array( 'price' . chr( 92 ) . '1' ),
		);
	}

	/**
	 * @dataProvider backreference_state_names
	 */
	public function test_state_attributes_keep_backreference_sequences( string $name ): void {
		$block  = $this->make_block(
			'atomic-wind/link',
			array(
				'showIf'       => $name,
				'hideIf'       => $name,
				'stateTrigger' => $name,
				'stateAction'  => 'set',
				'stateValue'   => $name,
			)
		);
		$result = $this->instance->render_state_attrs( '<button class="wp-block">Go</button>', $block );

		$this->assert_tag_attributes(
			$result,
			'button',
			array(
				'class'              => 'wp-block',
				'data-show-if'       => $name,
				'data-hide-if'       => $name,
				'data-state-trigger' => $name,
				'data-state-action'  => 'set',
				'data-state-value'   => $name,
			)
		);
	}

	/**
	 * @dataProvider backreference_state_names
	 */
	public function test_animation_attributes_keep_backreference_sequences( string $name ): void {
		$block  = $this->make_block(
			'atomic-wind/box',
			array(
				'animation'      => $name,
				'animationDelay' => $name,
			)
		);
		$result = $this->instance->render_animation_attrs( '<div class="wp-block">Content</div>', $block );

		$this->assert_tag_attributes(
			$result,
			'div',
			array(
				'class'                => 'wp-block',
				'data-animation'       => $name,
				'data-animation-delay' => $name,
			)
		);
	}

	// -------------------------------------------------------
	// render_post_fields — skipping
	// -------------------------------------------------------

	public function test_post_fields_skips_non_atomic_blocks() {
		$this->reset_in_query( true );
		$block   = $this->make_block( 'core/paragraph', array( 'postField' => 'title' ) );
		$content = '<p>Original</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertSame( $content, $result );
	}

	public function test_post_fields_skips_outside_query() {
		$this->reset_in_query( false );
		$block   = $this->make_block( 'atomic-wind/text', array( 'postField' => 'title' ) );
		$content = '<p>Original</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertSame( $content, $result );
	}

	public function test_post_fields_skips_empty_post_field() {
		$this->reset_in_query( true );
		$block   = $this->make_block( 'atomic-wind/text', array( 'postField' => '' ) );
		$content = '<p>Original</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertSame( $content, $result );
	}

	// -------------------------------------------------------
	// render_post_fields — text block
	// -------------------------------------------------------

	public function test_post_field_title() {
		$this->reset_in_query( true );

		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/text', array( 'postField' => 'title' ) );
		$content = '<p class="wp-block">Placeholder</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringContainsString( 'Test Post Title', $result );
		$this->assertStringNotContainsString( 'Placeholder', $result );

		wp_reset_postdata();
	}

	public function test_post_field_excerpt_strips_tags_and_trims() {
		$this->reset_in_query( true );

		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/text', array(
			'postField'     => 'excerpt',
			'excerptLength' => 5,
		) );
		$content = '<p class="wp-block">Placeholder</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringNotContainsString( '<strong>', $result );
		$this->assertStringNotContainsString( 'Placeholder', $result );

		wp_reset_postdata();
	}

	public function test_post_field_excerpt_default_length() {
		$this->reset_in_query( true );

		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/text', array( 'postField' => 'excerpt' ) );
		$content = '<p class="wp-block">Placeholder</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringNotContainsString( 'Placeholder', $result );

		wp_reset_postdata();
	}

	public function test_post_field_date() {
		$this->reset_in_query( true );

		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/text', array( 'postField' => 'date' ) );
		$content = '<p class="wp-block">Placeholder</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringNotContainsString( 'Placeholder', $result );

		wp_reset_postdata();
	}

	public function test_post_field_author() {
		$this->reset_in_query( true );

		$author_id = $this->factory()->user->create( array(
			'display_name' => 'Jane Doe',
			'role'         => 'author',
		) );
		$author_post = $this->factory()->post->create( array(
			'post_author' => $author_id,
			'post_title'  => 'Author Test',
		) );

		global $post;
		$post = get_post( $author_post );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/text', array( 'postField' => 'author' ) );
		$content = '<p class="wp-block">Placeholder</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringContainsString( 'Jane Doe', $result );

		wp_reset_postdata();
	}

	public function test_post_fields_keep_shortcodes_literal(): void {
		$this->reset_in_query( true );
		$author_id = $this->factory()->user->create( array( 'display_name' => '[otter_probe]' ) );

		global $post;
		$post = get_post( $this->factory()->post->create( array( 'post_author' => $author_id ) ) );
		setup_postdata( $post );

		$text  = $this->instance->render_post_fields( '<p>Placeholder</p>', $this->make_block( 'atomic-wind/text', array( 'postField' => 'author' ) ) );
		$image = $this->instance->render_post_fields( '<img src="placeholder.jpg" alt="" />', $this->make_block( 'atomic-wind/image', array( 'postField' => 'author_avatar' ) ) );

		add_filter( 'post_link', function () { return 'http://[otter_probe]/'; } );
		$link = $this->instance->render_post_fields( '<a class="wp-block">Link</a>', $this->make_block( 'atomic-wind/link', array( 'postField' => 'permalink' ) ) );

		add_shortcode( 'otter_probe', function () { return 'PROBE-RAN'; } );
		$result = do_shortcode( $text . $image . $link );
		remove_shortcode( 'otter_probe' );
		wp_reset_postdata();

		$this->assertStringNotContainsString( 'PROBE-RAN', $result );
		$this->assertSame( 3, substr_count( html_entity_decode( $result ), '[otter_probe]' ), $result );
		$this->assertStringContainsString( 'href="http://[otter_probe]/"', html_entity_decode( $result ), $result );
	}

	public function test_post_field_reading_time() {
		$this->reset_in_query( true );

		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/text', array( 'postField' => 'reading_time' ) );
		$content = '<p class="wp-block">Placeholder</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringContainsString( 'min read', $result );

		wp_reset_postdata();
	}

	public function test_post_field_custom_field() {
		$this->reset_in_query( true );

		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );
		update_post_meta( $this->post_id, 'test_meta_key', 'Custom Value' );

		$block   = $this->make_block( 'atomic-wind/text', array(
			'postField'      => 'custom_field',
			'customFieldKey' => 'test_meta_key',
		) );
		$content = '<p class="wp-block">Placeholder</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringContainsString( 'Custom Value', $result );

		wp_reset_postdata();
	}

	public function test_post_field_comment_count() {
		$this->reset_in_query( true );

		$comment_post = $this->factory()->post->create();
		$this->factory()->comment->create( array( 'comment_post_ID' => $comment_post ) );

		global $post;
		$post = get_post( $comment_post );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/text', array( 'postField' => 'comment_count' ) );
		$content = '<p class="wp-block">Placeholder</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringContainsString( '1', $result );
		$this->assertStringNotContainsString( 'Placeholder', $result );

		wp_reset_postdata();
	}

	// -------------------------------------------------------
	// render_post_fields — link block
	// -------------------------------------------------------

	public function test_post_field_permalink_replaces_href() {
		$this->reset_in_query( true );

		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/link', array( 'postField' => 'permalink' ) );
		$content = '<a href="#" class="wp-block">Link</a>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringNotContainsString( 'href="#"', $result );
		$this->assertStringContainsString( 'href="', $result );

		wp_reset_postdata();
	}

	public function test_post_field_permalink_adds_href_when_missing() {
		$this->reset_in_query( true );

		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/link', array( 'postField' => 'permalink' ) );
		$content = '<a class="wp-block">Link</a>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringContainsString( 'href="', $result );

		wp_reset_postdata();
	}

	// -------------------------------------------------------
	// render_post_fields — image block
	// -------------------------------------------------------

	public function test_post_field_featured_image_returns_empty_when_no_thumbnail() {
		$this->reset_in_query( true );

		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/image', array( 'postField' => 'featured_image' ) );
		$content = '<img src="placeholder.jpg" alt="" />';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertEmpty( $result );

		wp_reset_postdata();
	}

	public function test_post_field_author_avatar() {
		$this->reset_in_query( true );

		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/image', array( 'postField' => 'author_avatar' ) );
		$content = '<img src="placeholder.jpg" alt="" />';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringNotContainsString( 'placeholder.jpg', $result );
		$this->assertStringContainsString( 'src="', $result );

		wp_reset_postdata();
	}

	/**
	 * Values holding preg replacement backreference sequences, plus a plain one.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function backreference_values(): array {
		$backslash = chr( 92 );

		return array(
			'dollar'        => array( '$0 onload=alert(1) z=' ),
			'braced dollar' => array( '${0} onload=alert(1) z=' ),
			'backslash'     => array( $backslash . '0 onload=alert(1) z=' ),
			'plain'         => array( 'Jane Doe' ),
		);
	}

	/**
	 * Helper: assert the first tag carries exactly the given attributes.
	 *
	 * @param string                $html     Rendered markup.
	 * @param string                $tag      Tag name.
	 * @param array<string, string> $expected Attribute name => decoded value.
	 */
	private function assert_tag_attributes( string $html, string $tag, array $expected ): void {
		$processor = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $processor->next_tag( $tag ) );

		$names = $processor->get_attribute_names_with_prefix( '' );
		sort( $names );
		$expected_names = array_keys( $expected );
		sort( $expected_names );
		$this->assertSame( $expected_names, $names );

		foreach ( $expected as $name => $value ) {
			$this->assertSame( $value, $processor->get_attribute( $name ) );
		}
	}

	/**
	 * @dataProvider backreference_values
	 */
	public function test_post_field_author_avatar_keeps_display_name_inside_alt( string $display_name ): void {
		$this->reset_in_query( true );

		$author_id = $this->factory()->user->create(
			array(
				'display_name' => wp_slash( $display_name ),
				'role'         => 'subscriber',
			)
		);

		global $post;
		$post = get_post( $this->factory()->post->create( array( 'post_author' => $author_id ) ) );
		setup_postdata( $post );

		$this->assertSame( $display_name, get_the_author() );

		$block  = $this->make_block( 'atomic-wind/image', array( 'postField' => 'author_avatar' ) );
		$result = $this->instance->render_post_fields( '<img src="placeholder.jpg" alt="" />', $block );

		$this->assert_tag_attributes(
			$result,
			'img',
			array(
				'src' => get_avatar_url( $author_id, array( 'size' => 256 ) ),
				'alt' => $display_name,
			)
		);

		wp_reset_postdata();
	}

	/**
	 * @dataProvider backreference_values
	 */
	public function test_post_field_featured_image_keeps_title_inside_alt( string $title ): void {
		$this->reset_in_query( true );

		$post_id  = $this->factory()->post->create( array( 'post_title' => wp_slash( $title ) ) );
		$thumb_id = $this->factory()->attachment->create_object(
			array(
				'file'           => 'image.jpg',
				'post_parent'    => $post_id,
				'post_mime_type' => 'image/jpeg',
			)
		);
		update_post_meta( $post_id, '_thumbnail_id', $thumb_id );

		global $post;
		$post = get_post( $post_id );
		setup_postdata( $post );

		$this->assertSame( $title, get_the_title() );

		$block  = $this->make_block( 'atomic-wind/image', array( 'postField' => 'featured_image' ) );
		$result = $this->instance->render_post_fields( '<img src="placeholder.jpg" alt="" />', $block );

		$this->assert_tag_attributes(
			$result,
			'img',
			array(
				'src' => wp_get_attachment_image_url( $thumb_id, 'large' ),
				'alt' => $title,
			)
		);

		wp_reset_postdata();
	}

	/**
	 * Link markup with and without a saved href.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function link_markup(): array {
		return array(
			'replaces href' => array( '<a href="#" class="wp-block">Link</a>' ),
			'adds href'     => array( '<a class="wp-block">Link</a>' ),
		);
	}

	/**
	 * @dataProvider link_markup
	 */
	public function test_post_field_permalink_keeps_url_inside_href( string $markup ): void {
		$this->reset_in_query( true );

		$url = 'https://example.org/$0onmouseover=alert(1)/';
		add_filter(
			'post_link',
			static function () use ( $url ): string {
				return $url;
			}
		);

		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );

		$block  = $this->make_block( 'atomic-wind/link', array( 'postField' => 'permalink' ) );
		$result = $this->instance->render_post_fields( $markup, $block );

		$this->assert_tag_attributes(
			$result,
			'a',
			array(
				'href'  => $url,
				'class' => 'wp-block',
			)
		);

		wp_reset_postdata();
	}

	/**
	 * Post fields whose rendered value comes from a Contributor-editable title or URL.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public function magic_tag_fields(): array {
		return array(
			'featured image alt' => array( 'atomic-wind/image', 'featured_image', '<img src="placeholder.jpg" alt="" />', 'img' ),
			'text title'         => array( 'atomic-wind/text', 'title', '<p class="wp-block">Placeholder</p>', 'p' ),
			'permalink href'     => array( 'atomic-wind/link', 'permalink', '<a href="#" class="wp-block">Link</a>', 'a' ),
			'added href'         => array( 'atomic-wind/link', 'permalink', '<a class="wp-block">Link</a>', 'a' ),
		);
	}

	/**
	 * @dataProvider magic_tag_fields
	 */
	public function test_post_fields_keep_magic_tags_literal_in_parent_render( string $block_name, string $post_field, string $markup, string $tag ): void {
		$this->reset_in_query( true );
		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$title   = '{otterDynamic?type=loggedInUserEmail}';
		$url     = 'https://example.org/#otterDynamicLink?type=loggedInUserEmail';
		$post_id = $this->factory()->post->create( array( 'post_title' => $title ) );
		$thumb   = $this->factory()->attachment->create_object(
			array(
				'file'           => 'image.jpg',
				'post_parent'    => $post_id,
				'post_mime_type' => 'image/jpeg',
			)
		);
		update_post_meta( $post_id, '_thumbnail_id', $thumb );
		add_filter(
			'post_link',
			static function () use ( $url ): string {
				return $url;
			}
		);

		global $post;
		$post = get_post( $post_id );
		setup_postdata( $post );

		$html = $this->instance->render_post_fields( $markup, $this->make_block( $block_name, array( 'postField' => $post_field ) ) );

		\ThemeIsle\GutenbergBlocks\Plugins\Dynamic_Content::instance();
		$group  = $this->make_block( 'core/group' );
		$parent = apply_filters( 'render_block', '<div class="box">' . $html . '</div>', $group, new WP_Block( $group ) );

		$processor = new WP_HTML_Tag_Processor( $parent );
		$this->assertTrue( $processor->next_tag( $tag ) );
		$this->assertStringNotContainsString( 'viewer@example.org', $parent );

		if ( 'img' === $tag ) {
			$this->assertSame( $title, $processor->get_attribute( 'alt' ) );
		} elseif ( 'a' === $tag ) {
			$this->assertSame( $url, $processor->get_attribute( 'href' ) );
		} else {
			$this->assertSame( $title, html_entity_decode( wp_strip_all_tags( $parent ), ENT_QUOTES ) );
		}

		wp_reset_postdata();
	}

	// -------------------------------------------------------
	// render_query_loop
	// -------------------------------------------------------

	public function test_query_loop_skips_non_box_blocks() {
		$block   = $this->make_block( 'atomic-wind/text', array( 'queryPostType' => 'post' ) );
		$content = '<p>Hello</p>';

		$result = $this->instance->render_query_loop( $content, $block );

		$this->assertSame( $content, $result );
	}

	public function test_query_loop_skips_without_post_type() {
		$block   = $this->make_block( 'atomic-wind/box' );
		$content = '<div>Content</div>';

		$result = $this->instance->render_query_loop( $content, $block );

		$this->assertSame( $content, $result );
	}

	public function test_query_loop_returns_empty_for_no_results() {
		$block = $this->make_block( 'atomic-wind/box', array(
			'queryPostType' => 'nonexistent_type',
		) );
		$content = '<div class="wrapper">Inner</div>';

		$result = $this->instance->render_query_loop( $content, $block );

		$this->assertEmpty( $result );
	}

	public function test_query_loop_caps_posts_per_page_at_100() {
		$block = $this->make_block( 'atomic-wind/box', array(
			'queryPostType' => 'post',
			'queryCount'    => 999999,
		) );
		$content = '<div class="wrapper">Inner</div>';

		$ref = new ReflectionMethod( Atomic_Wind_Blocks::class, 'render_query_loop' );

		$this->assertNotFalse(
			preg_match( '/min\s*\(\s*absint\s*\(/', file_get_contents(
				( new ReflectionClass( Atomic_Wind_Blocks::class ) )->getFileName()
			) ),
			'posts_per_page should be capped with min()'
		);
	}

	// -------------------------------------------------------
	// REST permissions
	// -------------------------------------------------------

	public function test_rest_permissions_allow_editor() {
		$request = new WP_REST_Request( 'POST', '/otter/v1/atomic-wind/style' );
		$request->set_param( 'postId', $this->post_id );

		$this->assertTrue( $this->instance->rest_save_style_permissions( $request ) );
	}

	public function test_rest_permissions_deny_subscriber() {
		$subscriber = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );

		$request = new WP_REST_Request( 'POST', '/otter/v1/atomic-wind/style' );
		$request->set_param( 'postId', $this->post_id );

		$this->assertFalse( $this->instance->rest_save_style_permissions( $request ) );
	}

	public function test_rest_permissions_deny_logged_out() {
		wp_set_current_user( 0 );

		$request = new WP_REST_Request( 'POST', '/otter/v1/atomic-wind/style' );
		$request->set_param( 'postId', $this->post_id );

		$this->assertFalse( $this->instance->rest_save_style_permissions( $request ) );
	}

	// -------------------------------------------------------
	// REST save style
	// -------------------------------------------------------

	public function test_rest_save_style_stores_css() {
		$request = new WP_REST_Request( 'POST', '/otter/v1/atomic-wind/style' );
		$request->set_param( 'postId', $this->post_id );
		$request->set_param( 'css', '.bg-red-500{background:red}' );

		$response = $this->instance->rest_save_style( $request );

		$this->assertSame( 200, $response->get_status() );

		$stored = get_post_meta( $this->post_id, '_atomic_wind_css', true );
		$this->assertSame( '.bg-red-500{background:red}', $stored );
	}

	public function test_rest_save_style_preserves_backslash_selectors() {
		$css     = '.bg-\[\#C65D07\]{background:#C65D07}';
		$request = new WP_REST_Request( 'POST', '/otter/v1/atomic-wind/style' );
		$request->set_param( 'postId', $this->post_id );
		$request->set_param( 'css', $css );

		$this->instance->rest_save_style( $request );

		$stored = get_post_meta( $this->post_id, '_atomic_wind_css', true );
		$this->assertSame( $css, $stored );
	}

	/**
	 * Nested tags must not reassemble into a closing style tag, which WordPress
	 * 6.9 and older print raw in inline styles.
	 */
	public function test_sanitize_css_cannot_close_style_element(): void {
		$css = $this->instance->sanitize_css( '.a{color:red}</sty</style>le><scr<script>ipt>alert(1)</scr</script>ipt>' );

		$this->assertDoesNotMatchRegularExpression( '~</style~i', $css );
		$this->assertSame( '@property --c{syntax:"<color>"}', $this->instance->sanitize_css( '@property --c{syntax:"<color>"}' ) );
	}

	/**
	 * CSS saved before the fix is neutralized when inlined.
	 */
	public function test_cached_css_with_closing_style_tag_is_neutralized(): void {
		$this->reset_style_globals();

		$singular = $this->make_atomic_wind_post( 'flex' );
		$this->set_cached_css( $singular, '.flex{display:flex}</STYLE><script>alert(1)</script>' );

		$this->go_to( get_permalink( $singular ) );
		$this->instance->output_singular_css();

		$inline = $this->inline_style_for( 'atomic-wind-tailwind' );
		$this->assertStringContainsString( '.flex{display:flex}', $inline );
		$this->assertDoesNotMatchRegularExpression( '~</style~i', $inline );
	}

	// -------------------------------------------------------
	// Security: cached CSS uses wp_add_inline_style.
	// -------------------------------------------------------

	public function test_cached_css_uses_inline_style_api() {
		$ref = new ReflectionClass( Atomic_Wind_Blocks::class );
		$source = file_get_contents( $ref->getFileName() );

		$this->assertNotFalse(
			strpos( $source, 'wp_add_inline_style' ),
			'Cached CSS should use wp_add_inline_style instead of raw echo'
		);

		$this->assertFalse(
			(bool) preg_match( '/echo.*\$cached_css/', $source ),
			'Cached CSS should not be echoed directly'
		);
	}

	// -------------------------------------------------------
	// Security: XSS in animation/state attributes
	// -------------------------------------------------------

	public function test_animation_attr_escapes_value() {
		$block   = $this->make_block( 'atomic-wind/text', array(
			'animation' => '"><script>alert(1)</script>',
		) );
		$content = '<p class="wp-block">Hello</p>';

		$result = $this->instance->render_animation_attrs( $content, $block );

		$this->assertStringNotContainsString( '<script>', $result );
		$this->assertStringContainsString( 'data-animation="', $result );
	}

	public function test_state_attr_escapes_value() {
		$block   = $this->make_block( 'atomic-wind/box', array(
			'showIf' => '"><script>alert(1)</script>',
		) );
		$content = '<div>Content</div>';

		$result = $this->instance->render_state_attrs( $content, $block );

		$this->assertStringNotContainsString( '<script>', $result );
	}

	// -------------------------------------------------------
	// enqueue_icons_data
	// -------------------------------------------------------

	public function test_enqueue_icons_data_injects_icons_map() {
		if ( ! wp_script_is( 'wp-blocks', 'registered' ) ) {
			wp_register_script( 'wp-blocks', '', array(), false, true );
		}
		$this->instance->enqueue_icons_data();
		$data   = wp_scripts()->get_data( 'wp-blocks', 'before' );
		$inline = is_array( $data ) ? implode( '', $data ) : (string) $data;
		$this->assertStringContainsString( 'iconsMap', $inline );
		$this->assertStringContainsString( '"search"', $inline );
	}

	public function test_enqueue_icons_data_no_assets_url() {
		if ( ! wp_script_is( 'wp-blocks', 'registered' ) ) {
			wp_register_script( 'wp-blocks', '', array(), false, true );
		}
		$this->instance->enqueue_icons_data();
		$data   = wp_scripts()->get_data( 'wp-blocks', 'before' );
		$inline = is_array( $data ) ? implode( '', $data ) : (string) $data;
		$this->assertStringNotContainsString( '"assetsUrl"', $inline );
		$this->assertStringNotContainsString( 'iconsJsonUrl', $inline );
	}

	public function test_enqueue_icons_data_graceful_fallback() {
		if ( ! wp_script_is( 'wp-blocks', 'registered' ) ) {
			wp_register_script( 'wp-blocks', '', array(), false, true );
		}
		$json_path = OTTER_BLOCKS_PATH . '/assets/atomic-wind/icons.json';
		$backup    = $json_path . '.bak';
		$had_file  = is_file( $json_path );
		if ( $had_file ) {
			rename( $json_path, $backup );
		}
		try {
			$this->instance->enqueue_icons_data();
			$data   = wp_scripts()->get_data( 'wp-blocks', 'before' );
			$inline = is_array( $data ) ? implode( '', $data ) : (string) $data;
			$this->assertStringContainsString( 'atomicWindIcons', $inline );
		} finally {
			if ( $had_file ) {
				rename( $backup, $json_path );
			}
		}
	}

	// -------------------------------------------------------
	// Text output is escaped
	// -------------------------------------------------------

	public function test_post_field_title_escapes_html() {
		$this->reset_in_query( true );

		$xss_post = $this->factory()->post->create(
			array( 'post_title' => '<script>alert("xss")</script>' )
		);

		global $post;
		$post = get_post( $xss_post );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/text', array( 'postField' => 'title' ) );
		$content = '<p class="wp-block">Placeholder</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringNotContainsString( '<script>', $result );

		wp_reset_postdata();
	}

	// -------------------------------------------------------
	// Save-time CSS warm helpers
	// -------------------------------------------------------

	/**
	 * Helper: invoke a private method on the instance.
	 */
	private function call_private( $name, ...$args ) {
		$ref = new ReflectionMethod( Atomic_Wind_Blocks::class, $name );
		$ref->setAccessible( true );
		return $ref->invoke( $this->instance, ...$args );
	}

	/**
	 * Helper: build a post whose atomic-wind block carries the given classes.
	 *
	 * @param string $classes Space-separated Tailwind classes (in the className attr).
	 * @return int
	 */
	private function make_atomic_wind_post( $classes ) {
		return $this->factory()->post->create( array( 'post_content' => $this->box_markup( $classes ) ) );
	}

	/**
	 * Helper: set cached CSS for a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $css CSS string.
	 */
	private function set_cached_css( $post_id, $css ) {
		update_post_meta( $post_id, '_atomic_wind_css', $css );
		update_post_meta( $post_id, '_atomic_wind_css_version', Atomic_Wind_Blocks::ATOMIC_WIND_CSS_VERSION );
	}

	// -------------------------------------------------------
	// Save-time CSS warm (hidden-iframe render)
	// -------------------------------------------------------

	public function test_run_registers_warm_template_redirect() {
		update_option( 'themeisle_blocks_settings_atomic_wind_blocks', true );

		$this->instance->run();

		$this->assertNotFalse(
			has_action( 'template_redirect', array( $this->instance, 'maybe_render_css_warm_page' ) )
		);
	}

	public function test_warm_gate_allows_editor_with_valid_nonce() {
		// Current user is an administrator (set in set_up()).
		$nonce = wp_create_nonce( 'atomic_wind_css_warm' );

		$this->assertTrue( $this->call_private( 'can_render_css_warm', $this->post_id, $nonce ) );
	}

	public function test_warm_gate_rejects_invalid_nonce() {
		$this->assertFalse( $this->call_private( 'can_render_css_warm', $this->post_id, 'bogus-nonce' ) );
	}

	public function test_warm_gate_rejects_user_without_edit_cap() {
		$subscriber = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );

		// A subscriber can mint a valid nonce, but lacks edit_post on the target.
		$nonce = wp_create_nonce( 'atomic_wind_css_warm' );

		$this->assertFalse( $this->call_private( 'can_render_css_warm', $this->post_id, $nonce ) );
	}

	public function test_warm_gate_rejects_missing_post_id() {
		$nonce = wp_create_nonce( 'atomic_wind_css_warm' );

		$this->assertFalse( $this->call_private( 'can_render_css_warm', 0, $nonce ) );
	}

	public function test_warm_html_includes_content_scripts_and_config() {
		$post_id = $this->make_atomic_wind_post( 'bg-orange-500 md:py-36' );
		$post    = get_post( $post_id );

		$html = $this->call_private( 'render_css_warm_page_html', $post );

		// The rendered block classes must be in the DOM for the generator to compile them.
		$this->assertStringContainsString( 'bg-orange-500', $html );
		$this->assertStringContainsString( 'md:py-36', $html );

		// The two scripts that compile + persist the CSS.
		$this->assertStringContainsString( 'tailwind-generator-frontend.js', $html );
		$this->assertStringContainsString( 'style-builder.js', $html );

		// Style-builder config targets the warmed post.
		$this->assertStringContainsString( 'atomicWindStyleBuilder', $html );
		$this->assertStringContainsString( '"postId":' . $post_id, $html );

		// Stripped page must not be indexed, and must ping the opener when done.
		$this->assertStringContainsString( 'noindex', $html );
		$this->assertStringContainsString( 'atomic-wind:css-warmed', $html );
	}

	public function test_warm_html_does_not_leak_globals() {
		global $post;

		$sentinel = get_post( $this->post_id );
		$post     = $sentinel;

		$target = get_post( $this->make_atomic_wind_post( 'flex' ) );
		$this->call_private( 'render_css_warm_page_html', $target );

		$this->assertSame( $sentinel, $post, 'The global $post must be restored after rendering the warm page.' );
	}

	// -------------------------------------------------------
	// Frontend CSS loading.
	// -------------------------------------------------------

	/**
	 * Read a private property.
	 *
	 * @param string $name Property name.
	 * @return mixed
	 */
	private function get_private_prop( $name ) {
		$ref = new ReflectionProperty( Atomic_Wind_Blocks::class, $name );
		$ref->setAccessible( true );
		return $ref->getValue( $this->instance );
	}

	/**
	 * Reset style and script queues.
	 */
	private function reset_style_globals() {
		$GLOBALS['wp_styles']  = new WP_Styles();
		$GLOBALS['wp_scripts'] = new WP_Scripts();
	}

	/**
	 * Get inline CSS for a style.
	 *
	 * @param string $handle Style handle.
	 * @return string
	 */
	private function inline_style_for( $handle ) {
		$data = wp_styles()->get_data( $handle, 'after' );
		return is_array( $data ) ? implode( '', $data ) : (string) $data;
	}

	public function test_track_rendered_blocks_increments_per_current_post() {
		$this->reset_in_query( false );

		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );

		$block = $this->make_block( 'atomic-wind/box' );
		$this->instance->track_rendered_blocks( '<div></div>', $block );
		$this->instance->track_rendered_blocks( '<div></div>', $block );

		$rendered = $this->get_private_prop( 'rendered' );

		wp_reset_postdata();

		$this->assertSame( 2, $rendered[ $this->post_id ] );
	}

	public function test_track_rendered_blocks_skips_non_atomic() {
		$this->reset_in_query( false );

		$this->instance->track_rendered_blocks( '<p></p>', $this->make_block( 'core/paragraph' ) );

		$this->assertSame( array(), $this->get_private_prop( 'rendered' ) );
	}

	public function test_track_rendered_blocks_skips_inside_query_loop() {
		$this->reset_in_query( true );

		$this->instance->track_rendered_blocks( '<div></div>', $this->make_block( 'atomic-wind/box' ) );

		$this->assertSame( array(), $this->get_private_prop( 'rendered' ) );
	}

	public function test_output_late_css_inlines_multiple_rendered_posts() {
		$this->reset_style_globals();
		$this->reset_in_query( false );

		$a = $this->make_atomic_wind_post( 'flex' );
		$b = $this->make_atomic_wind_post( 'grid' );
		$this->set_cached_css( $a, '.flex{display:flex}' );
		$this->set_cached_css( $b, '.grid{display:grid}' );

		global $post;
		$post = get_post( $a );
		setup_postdata( $post );
		$this->instance->track_rendered_blocks( '<div></div>', $this->make_block( 'atomic-wind/box' ) );

		$post = get_post( $b );
		setup_postdata( $post );
		$this->instance->track_rendered_blocks( '<div></div>', $this->make_block( 'atomic-wind/box' ) );

		$this->instance->output_late_css();

		$inline = $this->inline_style_for( 'atomic-wind-tailwind-late' );

		wp_reset_postdata();

		$this->assertStringContainsString( '.flex{display:flex}', $inline );
		$this->assertStringContainsString( '.grid{display:grid}', $inline );
	}

	public function test_output_late_css_dedupes_identical_blobs() {
		$this->reset_style_globals();
		$this->reset_in_query( false );

		$a = $this->make_atomic_wind_post( 'flex' );
		$b = $this->make_atomic_wind_post( 'flex' );
		$this->set_cached_css( $a, '.flex{display:flex}' );
		$this->set_cached_css( $b, '.flex{display:flex}' );

		global $post;
		$post = get_post( $a );
		setup_postdata( $post );
		$this->instance->track_rendered_blocks( '<div></div>', $this->make_block( 'atomic-wind/box' ) );

		$post = get_post( $b );
		setup_postdata( $post );
		$this->instance->track_rendered_blocks( '<div></div>', $this->make_block( 'atomic-wind/box' ) );

		$this->instance->output_late_css();

		$inline = $this->inline_style_for( 'atomic-wind-tailwind-late' );

		wp_reset_postdata();

		$this->assertSame( 1, substr_count( $inline, '.flex{display:flex}' ) );
	}

	public function test_frontend_css_is_not_enqueued_until_a_block_renders() {
		$this->reset_style_globals();

		$post_id = $this->make_atomic_wind_post( 'flex' );
		$this->set_cached_css( $post_id, '.flex{display:flex}' );

		$GLOBALS['wp_query']->posts = array( get_post( $post_id ) );

		$this->instance->enqueue_base_css();
		$this->instance->maybe_enqueue_style_builder();

		$this->assertFalse( wp_style_is( 'atomic-wind-base', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'atomic-wind-tailwind', 'enqueued' ) );
	}

	public function test_output_late_css_inlines_tracked_post_and_skips_generator() {
		$this->reset_style_globals();
		$this->reset_in_query( false );
		$this->instance->enqueue_base_css();

		$late = $this->make_atomic_wind_post( 'flex' );
		$this->set_cached_css( $late, '.late{color:blue}' );

		global $post;
		$post = get_post( $late );
		setup_postdata( $post );

		// Render the post's single Atomic Wind block.
		$this->instance->track_rendered_blocks( '<div></div>', $this->make_block( 'atomic-wind/box' ) );

		$this->instance->output_late_css();

		$inline = $this->inline_style_for( 'atomic-wind-tailwind-late' );

		wp_reset_postdata();

		$this->assertTrue( wp_style_is( 'atomic-wind-base', 'enqueued' ) );
		$this->assertStringContainsString( '.late{color:blue}', $inline );
		$this->assertFalse( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	public function test_output_late_css_collects_blocks_rendered_by_normal_footer_callbacks() {
		$this->reset_style_globals();
		$this->reset_in_query( false );
		update_option( 'themeisle_blocks_settings_atomic_wind_blocks', true );

		$late = $this->make_atomic_wind_post( 'flex' );
		$this->set_cached_css( $late, '.footer-callback{color:purple}' );

		global $post;
		$post = get_post( $late );
		setup_postdata( $post );

		$render_footer_block = function () {
			$this->instance->track_rendered_blocks( '<div></div>', $this->make_block( 'atomic-wind/box' ) );
		};

		// Avoid unrelated core footer output.
		remove_all_actions( 'wp_footer' );
		add_action( 'wp_footer', $render_footer_block, 10 );
		$this->instance->run();
		do_action( 'wp_footer' );
		remove_action( 'wp_footer', $render_footer_block, 10 );
		remove_action( 'wp_footer', array( $this->instance, 'output_late_css' ), 19 );

		$inline = $this->inline_style_for( 'atomic-wind-tailwind-late' );

		wp_reset_postdata();

		$this->assertStringContainsString( '.footer-callback{color:purple}', $inline );
	}

	public function test_output_late_css_falls_back_to_generator_when_counts_exceed() {
		$this->reset_style_globals();
		$this->reset_in_query( false );

		$late = $this->make_atomic_wind_post( 'flex' );
		$this->set_cached_css( $late, '.late{color:blue}' );

		global $post;
		$post = get_post( $late );
		setup_postdata( $post );

		// Render one block more than the post declares.
		$this->instance->track_rendered_blocks( '<div></div>', $this->make_block( 'atomic-wind/box' ) );
		$this->instance->track_rendered_blocks( '<div></div>', $this->make_block( 'atomic-wind/box' ) );

		$this->instance->output_late_css();

		wp_reset_postdata();

		$this->assertTrue( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	public function test_output_singular_css_inlines_queried_post_in_head() {
		$this->reset_style_globals();

		$singular = $this->make_atomic_wind_post( 'flex' );
		$this->set_cached_css( $singular, '.flex{display:flex}' );

		$this->go_to( get_permalink( $singular ) );
		$this->instance->enqueue_base_css();
		$this->instance->output_singular_css();

		$this->assertStringContainsString( '.flex{display:flex}', $this->inline_style_for( 'atomic-wind-tailwind' ) );
		$this->assertTrue( wp_style_is( 'atomic-wind-base', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	public function test_output_singular_css_enqueues_generator_without_cache() {
		$this->reset_style_globals();

		$singular = $this->make_atomic_wind_post( 'flex' );

		$this->go_to( get_permalink( $singular ) );
		$this->instance->output_singular_css();

		$this->assertSame( '', $this->inline_style_for( 'atomic-wind-tailwind' ) );
		$this->assertTrue( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	public function test_output_singular_css_regenerates_css_from_an_older_generator() {
		$this->reset_style_globals();

		$singular = $this->make_atomic_wind_post( 'flex' );
		// Stylesheet cached before the resets were scoped to Atomic Wind blocks.
		update_post_meta( $singular, '_atomic_wind_css', 'h1{font-size:inherit}' );

		$this->go_to( get_permalink( $singular ) );
		$this->instance->output_singular_css();

		$this->assertSame( '', $this->inline_style_for( 'atomic-wind-tailwind' ) );
		$this->assertTrue( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	private const WRAPPER_SELECTOR = ':where([class*="wp-block-atomic-wind-"])';

	private const TYPOGRAPHY_DECLARATIONS = array(
		'line-height:1.5',
		'font-family:var(--default-font-family,ui-sans-serif,system-ui,sans-serif,"Apple Color Emoji","Segoe UI Emoji","Segoe UI Symbol","Noto Color Emoji")',
		'font-feature-settings:var(--default-font-feature-settings,normal)',
		'font-variation-settings:var(--default-font-variation-settings,normal)',
	);

	private const VARIABLES_RULE = ':where([class*="wp-block-atomic-wind-"]){--font-sans:ui-sans-serif,system-ui;--spacing:.25rem}';

	private const UTILITY_RULE = '.font-serif:where([class*="wp-block-atomic-wind-"], [class*="wp-block-atomic-wind-"] *){font-family:var(--font-serif)}';

	private const ELEMENT_RULE = 'h1:where([class*="wp-block-atomic-wind-"], [class*="wp-block-atomic-wind-"] *){font-size:inherit;line-height:inherit}';

	/**
	 * Helper: stamp a post's cached stylesheet and render its head output.
	 *
	 * @param string $css     Stylesheet to cache.
	 * @param string $version Version stamp.
	 * @return int Post ID.
	 */
	private function render_post_cached_as( $css, $version ) {
		$this->reset_style_globals();

		$singular = $this->make_atomic_wind_post( 'flex' );
		update_post_meta( $singular, '_atomic_wind_css', wp_slash( $css ) );
		update_post_meta( $singular, '_atomic_wind_css_version', $version );

		$this->go_to( get_permalink( $singular ) );
		$this->instance->output_singular_css();

		return $singular;
	}

	/**
	 * Helper: a minified 1.0.1 sheet, with the wrapper rule holding the given declarations.
	 *
	 * @param array $declarations Wrapper rule declarations.
	 * @return string
	 */
	private function sheet_with_wrapper( array $declarations ) {
		return self::VARIABLES_RULE . self::WRAPPER_SELECTOR . '{' . implode( ';', $declarations ) . '}' . self::UTILITY_RULE . self::ELEMENT_RULE;
	}

	private function legacy_wrapper_declarations() {
		return array_merge(
			array( self::TYPOGRAPHY_DECLARATIONS[0], '-webkit-text-size-adjust:100%', 'tab-size:4' ),
			array_slice( self::TYPOGRAPHY_DECLARATIONS, 1 ),
			array( '-webkit-tap-highlight-color:transparent' )
		);
	}

	private function assert_migrated_sheet_is_served( $expected ) {
		$this->assertSame( $expected, $this->inline_style_for( 'atomic-wind-tailwind' ) );
		$this->assertFalse( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	public function test_output_singular_css_migrates_css_stamped_by_the_previous_generator() {
		$this->render_post_cached_as( $this->sheet_with_wrapper( $this->legacy_wrapper_declarations() ), '1.0.1' );

		$expected = self::VARIABLES_RULE
			. self::WRAPPER_SELECTOR . '{-webkit-text-size-adjust:100%;tab-size:4;-webkit-tap-highlight-color:transparent}'
			. self::UTILITY_RULE
			. self::ELEMENT_RULE;

		$this->assert_migrated_sheet_is_served( $expected );
	}

	public function test_output_singular_css_migrates_a_pretty_printed_sheet() {
		$css = self::WRAPPER_SELECTOR . " {\n\t--spacing: .25rem;\n}\n\n"
			. self::WRAPPER_SELECTOR . " {\n\tline-height: 1.5;\n\t-webkit-text-size-adjust: 100%;\n\ttab-size: 4;\n"
			. "\tfont-family: var(--default-font-family, ui-sans-serif, \"Apple Color Emoji\");\n"
			. "\tfont-feature-settings: var(--default-font-feature-settings, normal);\n"
			. "\tFont-Variation-Settings: var(--default-font-variation-settings, normal);\n"
			. "\t-webkit-tap-highlight-color: transparent;\n}\n\n" . self::ELEMENT_RULE;

		$this->render_post_cached_as( $css, '1.0.1' );

		$expected = self::WRAPPER_SELECTOR . " {\n\t--spacing: .25rem;\n}\n\n"
			. self::WRAPPER_SELECTOR . " {\n\t-webkit-text-size-adjust: 100%;\n\ttab-size: 4;\n"
			. "\t-webkit-tap-highlight-color: transparent;\n}\n\n" . self::ELEMENT_RULE;

		$this->assert_migrated_sheet_is_served( $expected );
	}

	public function test_output_singular_css_migrates_a_wrapper_rule_inside_a_layer() {
		$css      = '@layer base{' . $this->sheet_with_wrapper( $this->legacy_wrapper_declarations() ) . '}';
		$expected = '@layer base{' . self::VARIABLES_RULE
			. self::WRAPPER_SELECTOR . '{-webkit-text-size-adjust:100%;tab-size:4;-webkit-tap-highlight-color:transparent}'
			. self::UTILITY_RULE . self::ELEMENT_RULE . '}';

		$this->render_post_cached_as( $css, '1.0.1' );

		$this->assert_migrated_sheet_is_served( $expected );
	}

	public function test_output_singular_css_drops_a_wrapper_rule_left_empty_by_the_migration() {
		$css      = '@layer base{' . $this->sheet_with_wrapper( self::TYPOGRAPHY_DECLARATIONS ) . '}';
		$expected = '@layer base{' . self::VARIABLES_RULE . self::UTILITY_RULE . self::ELEMENT_RULE . '}';

		$this->render_post_cached_as( $css, '1.0.1' );

		$this->assert_migrated_sheet_is_served( $expected );
	}

	public function test_output_singular_css_keeps_a_current_sheet_untouched() {
		$css     = $this->sheet_with_wrapper( $this->legacy_wrapper_declarations() );
		$this->render_post_cached_as( $css, '1.0.2' );

		$this->assert_migrated_sheet_is_served( $css );
	}

	/**
	 * @dataProvider data_unmigratable_versions
	 */
	public function test_output_singular_css_ignores_a_sheet_without_a_migration_path( $version ) {
		$css     = $this->sheet_with_wrapper( $this->legacy_wrapper_declarations() );
		$post_id = $this->render_post_cached_as( $css, $version );

		$this->assertSame( '', $this->inline_style_for( 'atomic-wind-tailwind' ) );
		$this->assertTrue( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
		$this->assertSame( $version, get_post_meta( $post_id, '_atomic_wind_css_version', true ) );
		$this->assertSame( $css, get_post_meta( $post_id, '_atomic_wind_css', true ) );
	}

	public function data_unmigratable_versions(): array {
		return array(
			'before the first stamp' => array( '1.0.0' ),
			'unknown future stamp'   => array( '9.9.9' ),
		);
	}

	public function test_output_singular_css_migration_keeps_backslashes_in_the_served_sheet() {
		$css      = '.w-1\/2:where([class*="wp-block-atomic-wind-"], [class*="wp-block-atomic-wind-"] *){width:50%}' . $this->sheet_with_wrapper( $this->legacy_wrapper_declarations() );
		$expected = '.w-1\/2:where([class*="wp-block-atomic-wind-"], [class*="wp-block-atomic-wind-"] *){width:50%}' . self::VARIABLES_RULE
			. self::WRAPPER_SELECTOR . '{-webkit-text-size-adjust:100%;tab-size:4;-webkit-tap-highlight-color:transparent}'
			. self::UTILITY_RULE . self::ELEMENT_RULE;

		$this->render_post_cached_as( $css, '1.0.1' );

		$this->assert_migrated_sheet_is_served( $expected );
	}

	public function test_rest_save_style_migration_keeps_backslashes_in_the_stored_sheet() {
		$css     = '.w-1\/2{width:50%}' . $this->sheet_with_wrapper( $this->legacy_wrapper_declarations() );
		$post_id = $this->save_style_then_render( $css, null );

		$stored = $this->stored_pair( $post_id );

		$this->assertStringStartsWith( '.w-1\/2{width:50%}', $stored[0] );
		$this->assertStringNotContainsString( 'line-height:1.5', $stored[0] );
	}

	public function test_output_singular_css_leaves_a_wrapper_rule_without_typography_byte_identical() {
		$variables = self::WRAPPER_SELECTOR . '{--a:1;--b:2;}';
		$css       = $variables . self::WRAPPER_SELECTOR . '{' . implode( ';', $this->legacy_wrapper_declarations() ) . '}';
		$expected  = $variables . self::WRAPPER_SELECTOR . '{-webkit-text-size-adjust:100%;tab-size:4;-webkit-tap-highlight-color:transparent}';

		$this->render_post_cached_as( $css, '1.0.1' );

		$this->assert_migrated_sheet_is_served( $expected );
	}

	public function test_output_singular_css_migrates_a_wrapper_rule_with_deeply_nested_functions() {
		$css      = self::WRAPPER_SELECTOR . '{line-height:1.5;width:calc(1px + min(2px, max(3px, 4px)));tab-size:4}';
		$expected = self::WRAPPER_SELECTOR . '{width:calc(1px + min(2px, max(3px, 4px)));tab-size:4}';

		$this->render_post_cached_as( $css, '1.0.1' );

		$this->assert_migrated_sheet_is_served( $expected );
	}

	public function test_output_singular_css_migrates_a_wrapper_rule_with_an_escaped_quote_in_a_string() {
		$css      = self::WRAPPER_SELECTOR . '{line-height:1.5;--a:"x\";y";tab-size:4}';
		$expected = self::WRAPPER_SELECTOR . '{--a:"x\";y";tab-size:4}';

		$this->render_post_cached_as( $css, '1.0.1' );

		$this->assert_migrated_sheet_is_served( $expected );
	}

	/**
	 * @dataProvider data_unverifiable_wrapper_bodies
	 */
	public function test_output_singular_css_does_not_migrate_a_wrapper_rule_it_cannot_parse( $body ) {
		$css     = self::WRAPPER_SELECTOR . '{' . $body . '}';
		$post_id = $this->render_post_cached_as( $css, '1.0.1' );

		$this->assert_sheet_not_migrated( $post_id, $css, '1.0.1' );
	}

	public function data_unverifiable_wrapper_bodies(): array {
		return array(
			'comment'         => array( "/* it's */line-height:1.5;tab-size:4" ),
			'unbalanced quote' => array( "line-height:1.5;--a:it's;tab-size:4" ),
			'unbalanced paren' => array( 'line-height:1.5;--a:foo(bar;tab-size:4' ),
		);
	}

	public function test_output_singular_css_migrates_real_generator_output() {
		$dir = __DIR__ . '/fixtures/atomic-wind/';

		$this->render_post_cached_as( file_get_contents( $dir . 'sheet-1.0.1.css' ), '1.0.1' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assert_migrated_sheet_is_served( file_get_contents( $dir . 'sheet-1.0.2.css' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	public function test_output_singular_css_ignores_a_sheet_without_a_stamp() {
		$css     = $this->sheet_with_wrapper( $this->legacy_wrapper_declarations() );
		$post_id = $this->render_post_cached_as( $css, '' );

		$this->assert_sheet_not_migrated( $post_id, $css, '' );
	}

	public function test_output_singular_css_ignores_a_stamped_sheet_with_empty_css() {
		$post_id = $this->render_post_cached_as( '', '1.0.1' );

		$this->assert_sheet_not_migrated( $post_id, '', '1.0.1' );
	}

	public function test_output_singular_css_ignores_a_sheet_the_migration_empties() {
		$css     = self::WRAPPER_SELECTOR . '{' . implode( ';', self::TYPOGRAPHY_DECLARATIONS ) . '}';
		$post_id = $this->render_post_cached_as( $css, '1.0.1' );

		$this->assert_sheet_not_migrated( $post_id, $css, '1.0.1' );
	}

	private function assert_sheet_not_migrated( $post_id, $css, $version ) {
		$this->assertSame( '', $this->inline_style_for( 'atomic-wind-tailwind' ) );
		$this->assertTrue( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
		$this->assertSame( $version, get_post_meta( $post_id, '_atomic_wind_css_version', true ) );
		$this->assertSame( $css, get_post_meta( $post_id, '_atomic_wind_css', true ) );
	}

	public function test_rest_save_style_stamps_the_generator_version() {
		$request = new WP_REST_Request( 'POST', '/otter/v1/atomic-wind/style' );
		$request->set_param( 'postId', $this->post_id );
		$request->set_param( 'css', '.flex{display:flex}' );
		$request->set_param( 'version', Atomic_Wind_Blocks::ATOMIC_WIND_CSS_VERSION );

		$this->instance->rest_save_style( $request );

		$this->assertSame(
			Atomic_Wind_Blocks::ATOMIC_WIND_CSS_VERSION,
			get_post_meta( $this->post_id, '_atomic_wind_css_version', true )
		);
	}

	/**
	 * Helper: save a sheet through the route, then render the post's head output.
	 *
	 * @param string      $css     Sheet to post.
	 * @param string|null $version Generator version to post, null to omit it.
	 * @return int Post ID.
	 */
	private function save_style_then_render( $css, $version ) {
		$this->reset_style_globals();

		$singular = $this->make_atomic_wind_post( 'flex' );
		$params   = array(
			'postId' => $singular,
			'css'    => $css,
		);

		if ( null !== $version ) {
			$params['version'] = $version;
		}

		$this->assertSame( 200, $this->post_atomic_wind_route( 'style', $params )->get_status() );

		$this->go_to( get_permalink( $singular ) );
		$this->instance->output_singular_css();

		return $singular;
	}

	private function fixture_sheet( $version ) {
		return file_get_contents( __DIR__ . '/fixtures/atomic-wind/sheet-' . $version . '.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * Helper: the stored sheet and stamp of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{string, string}
	 */
	private function stored_pair( $post_id ) {
		wp_cache_delete( $post_id, 'post_meta' );

		return array(
			(string) get_post_meta( $post_id, '_atomic_wind_css', true ),
			(string) get_post_meta( $post_id, '_atomic_wind_css_version', true ),
		);
	}

	public function test_rest_save_style_without_a_version_stores_the_migrated_sheet_stamped_current() {
		$post_id = $this->save_style_then_render( $this->fixture_sheet( '1.0.1' ), null );

		$this->assertSame( array( $this->fixture_sheet( '1.0.2' ), '1.0.2' ), $this->stored_pair( $post_id ) );
		$this->assert_migrated_sheet_is_served( $this->fixture_sheet( '1.0.2' ) );
	}

	public function test_rest_save_style_with_the_previous_version_stores_the_migrated_sheet_stamped_current() {
		$post_id = $this->save_style_then_render( $this->fixture_sheet( '1.0.1' ), '1.0.1' );

		$this->assertSame( array( $this->fixture_sheet( '1.0.2' ), '1.0.2' ), $this->stored_pair( $post_id ) );
	}

	public function test_rest_save_style_with_the_current_version_stores_the_sheet_byte_exact() {
		$css     = $this->fixture_sheet( '1.0.2' );
		$post_id = $this->save_style_then_render( $css, Atomic_Wind_Blocks::ATOMIC_WIND_CSS_VERSION );

		$this->assertSame( array( $css, '1.0.2' ), $this->stored_pair( $post_id ) );
		$this->assert_migrated_sheet_is_served( $css );
	}

	public function test_rest_save_style_without_a_version_keeps_a_current_format_sheet() {
		$css     = $this->fixture_sheet( '1.0.2' );
		$post_id = $this->save_style_then_render( $css, null );

		$this->assertSame( array( $css, '1.0.2' ), $this->stored_pair( $post_id ) );
	}

	/**
	 * @dataProvider data_invalid_versions
	 */
	public function test_rest_save_style_treats_an_invalid_version_as_legacy( $version ) {
		$post_id = $this->save_style_then_render( $this->fixture_sheet( '1.0.1' ), $version );

		$this->assertSame( array( $this->fixture_sheet( '1.0.2' ), '1.0.2' ), $this->stored_pair( $post_id ) );
	}

	public function data_invalid_versions(): array {
		return array(
			'word'                => array( 'abc' ),
			'two parts'           => array( '1.0' ),
			'empty'               => array( '' ),
			'suffix'              => array( "1.0.2\n" ),
			'prerelease'          => array( '1.0.2-beta' ),
			'five digits'         => array( '1.0.10000' ),
			'thousands of digits' => array( '1.' . str_repeat( '0', 5000 ) . '.2' ),
		);
	}

	public function test_rest_save_style_rejects_a_version_that_is_not_text() {
		$post_id  = $this->make_atomic_wind_post( 'flex' );
		$response = $this->post_atomic_wind_route(
			'style',
			array(
				'postId'  => $post_id,
				'css'     => $this->fixture_sheet( '1.0.1' ),
				'version' => array( '1.0.1' ),
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_atomic_wind_css' ) );
	}

	/**
	 * @dataProvider data_unsaveable_sheets
	 */
	public function test_rest_save_style_stores_nothing_for_a_sheet_it_cannot_bring_to_the_current_version( $css, $version ) {
		$post_id = $this->make_atomic_wind_post( 'flex' );
		$this->set_cached_css( $post_id, '.cached{color:red}' );

		$params = array(
			'postId' => $post_id,
			'css'    => $css,
		);

		if ( null !== $version ) {
			$params['version'] = $version;
		}

		$response = $this->post_atomic_wind_route( 'style', $params );

		$this->assertSame( 400, $response->get_status() );
		$this->assertFalse( $response->get_data()['success'] );
		$this->assertSame( array( '.cached{color:red}', '1.0.2' ), $this->stored_pair( $post_id ) );
	}

	public function data_unsaveable_sheets(): array {
		$unbalanced = ':where([class*="wp-block-atomic-wind-"]){line-height:1.5;--a:it\'s;tab-size:4}';

		return array(
			'unparsable legacy wrapper rule' => array( $unbalanced, null ),
			'unparsable, stated legacy'      => array( $unbalanced, '1.0.1' ),
			'older unknown version'          => array( '.flex{display:flex}', '0.9.0' ),
			'future version'                 => array( '.flex{display:flex}', '9.9.9' ),
		);
	}

	public function test_reading_a_legacy_pair_serves_it_migrated_every_time_and_never_writes() {
		$this->reset_style_globals();

		$css     = $this->fixture_sheet( '1.0.1' );
		$post_id = $this->make_atomic_wind_post( 'flex' );
		update_post_meta( $post_id, '_atomic_wind_css', wp_slash( $css ) );
		update_post_meta( $post_id, '_atomic_wind_css_version', '1.0.1' );

		$writes = array();
		$spy    = static function ( $query ) use ( &$writes ) {
			if ( preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $query ) && false !== stripos( $query, 'postmeta' ) ) {
				$writes[] = $query;
			}

			return $query;
		};

		add_filter( 'query', $spy );

		for ( $i = 0; $i < 2; $i++ ) {
			$this->reset_style_globals();
			$this->go_to( get_permalink( $post_id ) );
			$this->instance->output_singular_css();

			$this->assert_migrated_sheet_is_served( $this->fixture_sheet( '1.0.2' ) );
		}

		remove_filter( 'query', $spy );

		$this->assertSame( array(), $writes );
		$this->assertSame( array( $css, '1.0.1' ), $this->stored_pair( $post_id ) );
	}

	public function test_a_current_format_sheet_beside_the_previous_stamp_is_served_unchanged() {
		$css     = $this->fixture_sheet( '1.0.2' );
		$post_id = $this->render_post_cached_as( $css, '1.0.1' );

		$this->assert_migrated_sheet_is_served( $css );
		$this->assertSame( array( $css, '1.0.1' ), $this->stored_pair( $post_id ) );
	}

	public function test_a_versionless_save_landing_between_the_writes_of_a_versioned_save_cannot_mislabel_its_sheet() {
		$this->reset_style_globals();

		$legacy  = $this->fixture_sheet( '1.0.1' ) . '.late{color:red}';
		$post_id = $this->make_atomic_wind_post( 'flex' );
		update_post_meta( $post_id, '_atomic_wind_css', wp_slash( $this->sheet_with_wrapper( $this->legacy_wrapper_declarations() ) ) );
		update_post_meta( $post_id, '_atomic_wind_css_version', '1.0.1' );

		$injected  = false;
		$interject = function ( $meta_id, $object_id, $meta_key ) use ( &$injected, $post_id, $legacy ) {
			if ( $injected || $object_id !== $post_id || '_atomic_wind_css' !== $meta_key ) {
				return;
			}

			$injected = true;
			$this->post_atomic_wind_route(
				'style',
				array(
					'postId' => $post_id,
					'css'    => $legacy,
				)
			);
		};

		add_action( 'updated_post_meta', $interject, 10, 3 );
		$this->post_atomic_wind_route(
			'style',
			array(
				'postId'  => $post_id,
				'css'     => $this->fixture_sheet( '1.0.2' ),
				'version' => '1.0.2',
			)
		);
		remove_action( 'updated_post_meta', $interject, 10 );

		$this->assertTrue( $injected );

		list( $stored, $stamp ) = $this->stored_pair( $post_id );

		$this->assertFalse( '1.0.2' === $stamp && $legacy === $stored, 'A legacy sheet must not be stamped with the current version.' );

		$this->go_to( get_permalink( $post_id ) );
		$this->instance->output_singular_css();

		$this->assert_migrated_sheet_is_served( $this->fixture_sheet( '1.0.2' ) . '.late{color:red}' );
	}

	public function test_css_version_matches_the_generator_constant() {
		$file = dirname( __DIR__ ) . '/src/atomic-wind/tailwind/scope-css.js';

		if ( ! file_exists( $file ) ) {
			$this->markTestSkipped( 'Generator sources are not available.' );
		}

		$this->assertStringContainsString(
			"export const CSS_VERSION = '" . Atomic_Wind_Blocks::ATOMIC_WIND_CSS_VERSION . "';",
			file_get_contents( $file ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		);
	}

	public function test_warm_page_loads_the_frontend_generator_that_stamps_the_css_version() {
		$post_id = $this->make_atomic_wind_post( 'flex' );

		$html = $this->call_private( 'render_css_warm_page_html', get_post( $post_id ) );

		$this->assertMatchesRegularExpression( '#<script src="[^"]*build/atomic-wind/tailwind-generator-frontend\.js[^"]*"></script>#', $html );
	}

	public function test_clear_cached_css_drops_the_version_stamp() {
		$post_id = $this->make_atomic_wind_post( 'flex' );
		$this->set_cached_css( $post_id, '.flex{display:flex}' );

		$this->instance->clear_cached_css( $post_id );

		$this->assertSame( '', get_post_meta( $post_id, '_atomic_wind_css_version', true ) );
	}

	public function test_output_singular_css_noop_on_non_singular_views() {
		$this->reset_style_globals();

		$listed = $this->make_atomic_wind_post( 'flex' );
		$this->set_cached_css( $listed, '.flex{display:flex}' );

		$this->go_to( home_url( '/' ) );
		$this->instance->output_singular_css();

		$this->assertSame( '', $this->inline_style_for( 'atomic-wind-tailwind' ) );
		$this->assertFalse( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	public function test_output_late_css_skips_post_already_inlined_at_head() {
		$this->reset_style_globals();
		$this->reset_in_query( false );

		$singular = $this->make_atomic_wind_post( 'flex' );
		$this->set_cached_css( $singular, '.flex{display:flex}' );

		$this->go_to( get_permalink( $singular ) );
		$this->instance->output_singular_css();

		// The post's single block renders and is tracked, as during a real request.
		global $post;
		$post = get_post( $singular );
		setup_postdata( $post );
		$this->instance->track_rendered_blocks( '<div></div>', $this->make_block( 'atomic-wind/box' ) );
		wp_reset_postdata();

		$this->instance->output_late_css();

		$this->assertSame( '', $this->inline_style_for( 'atomic-wind-tailwind-late' ) );
		$this->assertFalse( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	/**
	 * Helper: track one Atomic Wind block rendered for a post.
	 *
	 * @param int $post_id Post ID.
	 */
	private function render_tracked_block( int $post_id ): void {
		global $post;
		$post = get_post( $post_id );
		setup_postdata( $post );
		$this->instance->track_rendered_blocks( '<div></div>', $this->make_block( 'atomic-wind/box' ) );
		wp_reset_postdata();
	}

	public function test_output_late_css_compiles_head_and_late_blobs_together(): void {
		$posts = $this->make_combined_page_posts();
		$this->render_combined_page( $posts );

		$this->assertStringContainsString( '.grid-cols-1{', $this->inline_style_for( 'atomic-wind-tailwind-late' ) );
		$this->assertTrue( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	public function test_output_late_css_compiles_multiple_late_blobs_together(): void {
		$this->reset_style_globals();
		$this->reset_in_query( false );

		$header = $this->make_atomic_wind_post( 'grid md:grid-cols-3' );
		$footer = $this->make_atomic_wind_post( 'grid grid-cols-1' );
		$this->set_cached_css( $header, '.md\:grid-cols-3{grid-template-columns:repeat(3,minmax(0,1fr))}' );
		$this->set_cached_css( $footer, '.grid-cols-1{grid-template-columns:repeat(1,minmax(0,1fr))}' );

		$this->render_tracked_block( $header );
		$this->render_tracked_block( $footer );

		$this->instance->output_late_css();

		$this->assertTrue( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	public function test_output_late_css_skips_generator_for_a_blob_identical_to_the_head(): void {
		$this->reset_style_globals();
		$this->reset_in_query( false );

		$singular = $this->make_atomic_wind_post( 'flex' );
		$layout   = $this->make_atomic_wind_post( 'flex' );
		$this->set_cached_css( $singular, '.flex{display:flex}' );
		$this->set_cached_css( $layout, '.flex{display:flex}' );

		$this->go_to( get_permalink( $singular ) );
		$this->instance->output_singular_css();
		$this->render_tracked_block( $singular );
		$this->render_tracked_block( $layout );

		$this->instance->output_late_css();

		$this->assertSame( '', $this->inline_style_for( 'atomic-wind-tailwind-late' ) );
		$this->assertFalse( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	/**
	 * Helper: Atomic Wind box markup.
	 *
	 * @param string $classes Space-separated classes of the box.
	 * @param string $inner   Inner markup.
	 */
	private function box_markup( string $classes, string $inner = '' ): string {
		return '<!-- wp:atomic-wind/box {"className":"' . $classes . '"} --><div class="wp-block-atomic-wind-box ' . $classes . '">' . $inner . '</div><!-- /wp:atomic-wind/box -->';
	}

	/**
	 * Helper: two posts with different cached CSS, the second rendered like a hooked layout.
	 *
	 * @param array<string, string> $singular_args Overrides for the singular post.
	 * @param string                $layout_inner  Markup inside the layout's box.
	 * @return array{singular: int, layout: int}
	 */
	private function make_combined_page_posts( array $singular_args = array(), string $layout_inner = '' ): array {
		$singular = $this->factory()->post->create( array_merge( array( 'post_content' => $this->box_markup( 'grid grid-cols-1 lg:grid-cols-4' ) ), $singular_args ) );
		$layout   = $this->factory()->post->create( array( 'post_content' => $this->box_markup( 'grid grid-cols-1', $layout_inner ) ) );
		$this->set_cached_css( $singular, '.lg\:grid-cols-4{grid-template-columns:repeat(4,minmax(0,1fr))}' );
		$this->set_cached_css( $layout, '.grid-cols-1{grid-template-columns:repeat(1,minmax(0,1fr))}' );

		return array(
			'singular' => $singular,
			'layout'   => $layout,
		);
	}

	/**
	 * Helper: render the singular post, then the layout post, up to the footer CSS.
	 *
	 * Both render through `the_content` with the module's render filters, as on the frontend.
	 *
	 * @param array{singular: int, layout: int} $posts Posts from make_combined_page_posts().
	 * @param int                               $page  Page of the singular post.
	 */
	private function render_combined_page( array $posts, int $page = 1 ): void {
		global $post;

		$this->reset_style_globals();
		$this->reset_in_query( false );
		$this->instance = new Atomic_Wind_Blocks();

		$filters = array(
			array( 'render_block', 'render_query_loop', 5, 2 ),
			array( 'render_block', 'track_rendered_blocks', 10, 2 ),
			array( 'render_block', 'collect_block_tokens', PHP_INT_MAX, 2 ),
			array( 'the_content', 'collect_content_tokens', PHP_INT_MAX, 1 ),
		);
		foreach ( $filters as list( $hook, $method, $priority, $accepted_args ) ) {
			add_filter( $hook, array( $this->instance, $method ), $priority, $accepted_args );
		}

		// Core 404s a `page` query var on content without page breaks.
		$url = get_permalink( $posts['singular'] );
		$this->go_to( $page > 1 ? add_query_arg( 'page', $page, $url ) : $url );
		$this->instance->output_singular_css();

		foreach ( array( $posts['singular'], $posts['layout'] ) as $post_id ) {
			$post = get_post( $post_id );
			setup_postdata( $post );
			apply_filters( 'the_content', get_the_content() );
		}
		wp_reset_postdata();

		$this->instance->output_late_css();

		foreach ( $filters as list( $hook, $method, $priority ) ) {
			remove_filter( $hook, array( $this->instance, $method ), $priority );
		}
	}

	/**
	 * Helper: the signed payload an editor's rendered page hands its style builder.
	 *
	 * @param array{singular: int, layout: int} $posts Posts from make_combined_page_posts().
	 * @return array{tokensHash: string, signature: string}
	 */
	private function combined_style_payload( array $posts ): array {
		$this->render_combined_page( $posts );
		$data = (string) wp_scripts()->get_data( 'atomic-wind-style-builder', 'data' );

		preg_match( '/"tokensHash":"(\w*)"/', $data, $tokens_hash );
		preg_match( '/"signature":"(\w*)"/', $data, $signature );

		return array(
			'tokensHash' => $tokens_hash[1] ?? '',
			'signature'  => $signature[1] ?? '',
		);
	}

	/**
	 * Helper: POST to an Atomic Wind REST route on a fresh REST server.
	 *
	 * @param string               $route  Route under `/otter/v1/atomic-wind/`.
	 * @param array<string, mixed> $params Request parameters.
	 */
	private function post_atomic_wind_route( string $route, array $params ): WP_REST_Response {
		global $wp_rest_server;

		$wp_rest_server = new Spy_REST_Server();
		add_action( 'rest_api_init', array( $this->instance, 'register_rest_routes' ) );
		do_action( 'rest_api_init', $wp_rest_server );

		$request = new WP_REST_Request( 'POST', '/otter/v1/atomic-wind/' . $route );
		foreach ( $params as $name => $value ) {
			$request->set_param( $name, $value );
		}

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Helper: POST a combined stylesheet.
	 *
	 * @param list<int>                                    $post_ids Contributing posts.
	 * @param string|array<string>|true|int               $css      Compiled CSS, or a malformed value.
	 * @param array{tokensHash: string, signature: string} $payload  Signed payload of the rendered page.
	 */
	private function save_combined_style( array $post_ids, $css, array $payload ): WP_REST_Response {
		return $this->post_atomic_wind_route(
			'combined-style',
			array(
				'postIds'    => $post_ids,
				'css'        => $css,
				'tokensHash' => $payload['tokensHash'],
				'signature'  => $payload['signature'],
			)
		);
	}

	/**
	 * Helper: cache a combined stylesheet for the current render, then assert that a
	 * render of other markup is not served it.
	 *
	 * @param array{singular: int, layout: int} $posts        Posts rendered together.
	 * @param callable(): void                  $render_other Renders the page with other markup.
	 */
	private function assert_combined_style_stays_with_its_markup( array $posts, callable $render_other ): void {
		$this->save_combined_style( array( $posts['singular'], $posts['layout'] ), '.cached{color:red}', $this->combined_style_payload( $posts ) );

		$this->render_combined_page( $posts );
		$this->assertSame( '.cached{color:red}', $this->inline_style_for( 'atomic-wind-tailwind-late' ) );

		$render_other();

		$this->assertStringNotContainsString( '.cached{color:red}', $this->inline_style_for( 'atomic-wind-tailwind-late' ) );
		$this->assertTrue( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	/**
	 * @return array<string, array{0: array<string>|true|int}>
	 */
	public function data_css_that_is_not_text(): array {
		return array(
			'list'    => array( array( '.x{color:red}' ) ),
			'object'  => array( array( 'rule' => '.x{color:red}' ) ),
			'boolean' => array( true ),
			'number'  => array( 42 ),
		);
	}

	/**
	 * @dataProvider data_css_that_is_not_text
	 *
	 * @param array<string>|true|int $css Malformed CSS value.
	 */
	public function test_combined_style_save_rejects_css_that_is_not_text( $css ): void {
		$posts = $this->make_combined_page_posts();

		$response = $this->save_combined_style( array( $posts['singular'], $posts['layout'] ), $css, $this->combined_style_payload( $posts ) );
		$this->render_combined_page( $posts );

		$this->assertSame( 400, $response->get_status() );
		$this->assertStringNotContainsString( 'Array', $this->inline_style_for( 'atomic-wind-tailwind-late' ) );
		$this->assertTrue( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	/**
	 * @dataProvider data_css_that_is_not_text
	 *
	 * @param array<string>|true|int $css Malformed CSS value.
	 */
	public function test_style_save_rejects_css_that_is_not_text( $css ): void {
		$post_id = $this->make_atomic_wind_post( 'flex' );
		$this->set_cached_css( $post_id, '.flex{display:flex}' );

		$response = $this->post_atomic_wind_route(
			'style',
			array(
				'postId' => $post_id,
				'css'    => $css,
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( '.flex{display:flex}', get_post_meta( $post_id, '_atomic_wind_css', true ) );
	}

	public function test_combined_style_saved_by_an_editor_replaces_the_generator(): void {
		$posts    = $this->make_combined_page_posts();
		$combined = '.grid-cols-1{grid-template-columns:repeat(1,minmax(0,1fr))}.lg\:grid-cols-4{grid-template-columns:repeat(4,minmax(0,1fr))}';

		$response = $this->save_combined_style( array( $posts['singular'], $posts['layout'] ), $combined, $this->combined_style_payload( $posts ) );
		wp_set_current_user( 0 );
		$this->render_combined_page( $posts );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $combined, $this->inline_style_for( 'atomic-wind-tailwind-late' ) );
		$this->assertFalse( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	public function test_output_late_css_has_an_editor_cache_the_combined_style(): void {
		$posts = $this->make_combined_page_posts();

		$this->render_combined_page( $posts );

		$data       = (string) wp_scripts()->get_data( 'atomic-wind-style-builder', 'data' );
		$candidates = (string) wp_scripts()->get_data( 'atomic-wind-tailwind-generator', 'data' );

		$this->assertTrue( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'atomic-wind-style-builder', 'enqueued' ) );
		$this->assertStringContainsString( '"postIds":[' . $posts['singular'] . ',' . $posts['layout'] . ']', $data );
		$this->assertMatchesRegularExpression( '/"tokensHash":"[0-9a-f]{32}"/', $data );
		$this->assertMatchesRegularExpression( '/"signature":"[0-9a-f]{32}"/', $data );
		$this->assertStringContainsString( '"lg:grid-cols-4"', $candidates );
		$this->assertStringContainsString( '"grid-cols-1"', $candidates );
	}

	public function test_output_late_css_skips_the_combined_cache_for_users_who_cannot_edit_every_post(): void {
		$posts = $this->make_combined_page_posts();

		$this->render_combined_page( $posts );
		$this->assertTrue( wp_script_is( 'atomic-wind-style-builder', 'enqueued' ) );

		wp_set_current_user( $this->factory()->user->create( array( 'role' => 'author' ) ) );
		$this->render_combined_page( $posts );

		$this->assertTrue( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'atomic-wind-style-builder', 'enqueued' ) );
	}

	public function test_rendered_tokens_include_shortcode_output_and_skip_markup_conditions_remove(): void {
		add_shortcode(
			'otter_aw_token',
			static function (): string {
				return '<span class="shortcode-token"></span>';
			}
		);
		$posts = $this->make_combined_page_posts(
			array(),
			'[otter_aw_token]<!-- wp:group {"className":"hidden-token","otterConditions":[[{"type":"loggedOutUser"}]]} --><div class="wp-block-group hidden-token"></div><!-- /wp:group -->'
		);

		try {
			$this->render_combined_page( $posts );
		} finally {
			remove_shortcode( 'otter_aw_token' );
		}

		$candidates = (string) wp_scripts()->get_data( 'atomic-wind-tailwind-generator', 'data' );

		$this->assertStringContainsString( '"shortcode-token"', $candidates );
		$this->assertStringNotContainsString( '"hidden-token"', $candidates );
	}

	public function test_combined_style_is_not_served_once_block_conditions_change_the_markup(): void {
		$posts = $this->make_combined_page_posts(
			array(),
			'<!-- wp:group {"className":"md:grid-cols-2","otterConditions":[[{"type":"loggedInUser"}]]} --><div class="wp-block-group md:grid-cols-2"></div><!-- /wp:group -->'
		);

		$this->assert_combined_style_stays_with_its_markup(
			$posts,
			function () use ( $posts ): void {
				wp_set_current_user( 0 );
				$this->render_combined_page( $posts );
			}
		);
	}

	public function test_combined_style_compile_covers_query_items_before_any_result(): void {
		$posts = $this->make_combined_page_posts(
			array(),
			'<!-- wp:atomic-wind/box {"className":"grid","queryPostType":"page"} --><div class="wp-block-atomic-wind-box grid">' . $this->box_markup( 'md:grid-cols-2' ) . '</div><!-- /wp:atomic-wind/box -->'
		);

		$this->render_combined_page( $posts );

		// The item template renders before the empty query drops it, so a compile
		// cached now still styles the items once results appear.
		$this->assertStringContainsString( '"md:grid-cols-2"', (string) wp_scripts()->get_data( 'atomic-wind-tailwind-generator', 'data' ) );
	}

	public function test_combined_style_is_not_served_on_another_page_of_the_post(): void {
		$posts = $this->make_combined_page_posts(
			array( 'post_content' => $this->box_markup( 'grid grid-cols-1' ) . '<!-- wp:nextpage --><!--nextpage--><!-- /wp:nextpage -->' . $this->box_markup( 'grid lg:grid-cols-4' ) )
		);

		$this->assert_combined_style_stays_with_its_markup(
			$posts,
			function () use ( $posts ): void {
				$this->render_combined_page( $posts, 2 );
			}
		);
	}

	public function test_combined_style_is_not_served_once_the_post_password_is_entered(): void {
		$posts  = $this->make_combined_page_posts( array( 'post_password' => 'secret' ) );
		$cookie = 'wp-postpass_' . COOKIEHASH;

		try {
			$this->assert_combined_style_stays_with_its_markup(
				$posts,
				function () use ( $posts, $cookie ): void {
					require_once ABSPATH . WPINC . '/class-phpass.php';
					$_COOKIE[ $cookie ] = ( new PasswordHash( 8, true ) )->HashPassword( 'secret' );
					$this->assertFalse( post_password_required( $posts['singular'] ) );
					$this->render_combined_page( $posts );
				}
			);
		} finally {
			unset( $_COOKIE[ $cookie ] );
		}
	}

	public function test_combined_style_is_not_served_once_conditions_inside_a_synced_pattern_change_the_markup(): void {
		$pattern = $this->factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:group {"className":"md:grid-cols-2","otterConditions":[[{"type":"loggedInUser"}]]} --><div class="wp-block-group md:grid-cols-2"></div><!-- /wp:group -->',
			)
		);
		$posts   = $this->make_combined_page_posts( array(), '<!-- wp:block {"ref":' . $pattern . '} /-->' );

		$this->assert_combined_style_stays_with_its_markup(
			$posts,
			function () use ( $posts ): void {
				wp_set_current_user( 0 );
				$this->render_combined_page( $posts );
			}
		);
	}

	public function test_combined_style_save_requires_edit_rights_on_every_post(): void {
		$posts  = $this->make_combined_page_posts();
		$author = $this->factory()->user->create( array( 'role' => 'author' ) );
		wp_update_post(
			array(
				'ID'          => $posts['singular'],
				'post_author' => $author,
			)
		);
		$this->set_cached_css( $posts['singular'], '.lg\:grid-cols-4{grid-template-columns:repeat(4,minmax(0,1fr))}' );
		$payload = $this->combined_style_payload( $posts );
		wp_set_current_user( $author );

		$response = $this->save_combined_style( array( $posts['singular'], $posts['layout'] ), '.x{color:red}', $payload );
		$this->render_combined_page( $posts );

		$this->assertSame( 403, $response->get_status() );
		$this->assertStringNotContainsString( '.x{color:red}', $this->inline_style_for( 'atomic-wind-tailwind-late' ) );
	}

	public function test_combined_style_save_rejects_a_tokens_hash_the_page_did_not_sign(): void {
		$posts   = $this->make_combined_page_posts();
		$payload = array_merge( $this->combined_style_payload( $posts ), array( 'tokensHash' => md5( 'forged' ) ) );

		$response = $this->save_combined_style( array( $posts['singular'], $posts['layout'] ), '.forged{color:red}', $payload );
		$this->render_combined_page( $posts );

		$this->assertSame( 409, $response->get_status() );
		$this->assertStringNotContainsString( '.forged{color:red}', $this->inline_style_for( 'atomic-wind-tailwind-late' ) );
	}

	public function test_combined_style_save_is_rejected_once_a_contributing_stylesheet_changes(): void {
		$posts   = $this->make_combined_page_posts();
		$payload = $this->combined_style_payload( $posts );
		$this->set_cached_css( $posts['layout'], '.grid-cols-2{grid-template-columns:repeat(2,minmax(0,1fr))}' );

		$response = $this->save_combined_style( array( $posts['singular'], $posts['layout'] ), '.stale{color:red}', $payload );
		$this->render_combined_page( $posts );

		$this->assertSame( 409, $response->get_status() );
		$this->assertStringNotContainsString( '.stale{color:red}', $this->inline_style_for( 'atomic-wind-tailwind-late' ) );
		$this->assertTrue( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	public function test_combined_style_saved_for_copied_stylesheets_is_not_served_on_the_originals(): void {
		$posts  = $this->make_combined_page_posts();
		$copies = $this->make_combined_page_posts();
		$this->save_combined_style( array( $copies['singular'], $copies['layout'] ), '.copy{color:red}', $this->combined_style_payload( $copies ) );

		$this->render_combined_page( $copies );
		$this->assertSame( '.copy{color:red}', $this->inline_style_for( 'atomic-wind-tailwind-late' ) );

		$this->render_combined_page( $posts );

		$this->assertStringNotContainsString( '.copy{color:red}', $this->inline_style_for( 'atomic-wind-tailwind-late' ) );
		$this->assertTrue( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	public function test_combined_style_save_rejects_posts_sharing_one_stylesheet(): void {
		$first  = $this->make_atomic_wind_post( 'flex' );
		$second = $this->make_atomic_wind_post( 'flex' );
		$this->set_cached_css( $first, '.flex{display:flex}' );
		$this->set_cached_css( $second, '.flex{display:flex}' );

		$response = $this->save_combined_style(
			array( $first, $second ),
			'.flex{display:flex}',
			array(
				'tokensHash' => md5( 'flex' ),
				'signature'  => md5( 'unsigned' ),
			)
		);

		$this->assertSame( 400, $response->get_status() );
	}

	public function test_combined_style_is_dropped_once_a_contributing_stylesheet_changes(): void {
		$posts = $this->make_combined_page_posts();
		$this->save_combined_style( array( $posts['singular'], $posts['layout'] ), '.stale{color:red}', $this->combined_style_payload( $posts ) );

		$this->render_combined_page( $posts );
		$this->assertSame( '.stale{color:red}', $this->inline_style_for( 'atomic-wind-tailwind-late' ) );

		$this->set_cached_css( $posts['layout'], '.grid-cols-2{grid-template-columns:repeat(2,minmax(0,1fr))}' );
		$this->render_combined_page( $posts );

		$this->assertStringNotContainsString( '.stale{color:red}', $this->inline_style_for( 'atomic-wind-tailwind-late' ) );
		$this->assertTrue( wp_script_is( 'atomic-wind-tailwind-generator', 'enqueued' ) );
	}

	public function test_enqueue_base_css_requires_an_atomic_wind_post_in_admin() {
		$original_post    = $GLOBALS['post'] ?? null;
		$original_screen  = get_current_screen();
		$original_styles  = $GLOBALS['wp_styles'];
		$original_scripts = $GLOBALS['wp_scripts'];
		$atomic_post      = get_post( $this->make_atomic_wind_post( 'flex' ) );
		$contexts         = array(
			'no post'            => array( null, false ),
			'non-post object'    => array( new stdClass(), false ),
			'post-shaped object' => array( (object) $atomic_post->to_array(), false ),
			'ordinary post'      => array( get_post( $this->post_id ), false ),
			'Atomic Wind post'   => array( $atomic_post, true ),
		);

		try {
			set_current_screen( 'customize' );

			foreach ( $contexts as $label => list( $context, $expected ) ) {
				$this->reset_style_globals();
				$GLOBALS['post'] = $context;

				$this->instance->enqueue_base_css();

				$this->assertSame( $expected, wp_style_is( 'atomic-wind-base', 'registered' ), $label );
				$this->assertSame( $expected, wp_style_is( 'atomic-wind-base', 'enqueued' ), $label );
				$this->assertSame(
					$expected,
					false !== strpos( $this->inline_style_for( 'atomic-wind-base' ), '.editor-styles-wrapper' ),
					$label
				);
			}
		} finally {
			$GLOBALS['post']           = $original_post;
			$GLOBALS['current_screen'] = $original_screen;
			$GLOBALS['wp_styles']      = $original_styles;
			$GLOBALS['wp_scripts']     = $original_scripts;
		}
	}

	public function test_enqueue_base_css_registers_frontend_style_without_enqueuing_it() {
		$this->reset_style_globals();

		global $post;
		$post = null;

		$this->instance->enqueue_base_css();

		$this->assertTrue( wp_style_is( 'atomic-wind-base', 'registered' ) );
		$this->assertFalse( wp_style_is( 'atomic-wind-base', 'enqueued' ) );
		$this->assertStringContainsString(
			'wp-block-atomic-wind-',
			$this->inline_style_for( 'atomic-wind-base' )
		);
	}

	// -------------------------------------------------------
	// render_post_fields — protected custom field (otter-internals#320)
	// -------------------------------------------------------

	public function test_custom_field_skips_protected_meta() {
		update_post_meta( $this->post_id, '_protected', 'Protected Meta Value' );

		$this->reset_in_query( true );
		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/text', array( 'postField' => 'custom_field', 'customFieldKey' => '_protected' ) );
		$content = '<p class="wp-block">Placeholder</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringNotContainsString( 'Protected Meta Value', $result );
		$this->assertStringContainsString( 'Placeholder', $result );

		wp_reset_postdata();
	}

	public function test_custom_field_skips_acf_field_with_protected_name() {
		$GLOBALS['otter_test_acf_fields'] = array(
			'field_secret' => array( 'name' => '_acf_protected', 'value' => 'ACF Secret Value' ),
		);

		$this->reset_in_query( true );
		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/text', array( 'postField' => 'custom_field', 'customFieldKey' => 'field_secret' ) );
		$content = '<p class="wp-block">Placeholder</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringNotContainsString( 'ACF Secret Value', $result );
		$this->assertStringContainsString( 'Placeholder', $result );

		wp_reset_postdata();
		unset( $GLOBALS['otter_test_acf_fields'] );
	}

	public function test_custom_field_renders_a_public_meta_key() {
		update_post_meta( $this->post_id, 'otter_public_field', 'Public Meta Value' );

		$this->reset_in_query( true );
		global $post;
		$post = get_post( $this->post_id );
		setup_postdata( $post );

		$block   = $this->make_block( 'atomic-wind/text', array( 'postField' => 'custom_field', 'customFieldKey' => 'otter_public_field' ) );
		$content = '<p class="wp-block">Placeholder</p>';

		$result = $this->instance->render_post_fields( $content, $block );

		$this->assertStringContainsString( 'Public Meta Value', $result );

		wp_reset_postdata();
	}

	// -------------------------------------------------------
	// render_query_loop — post type visibility (otter-internals#319)
	// -------------------------------------------------------

	public function test_query_loop_skips_non_viewable_post_type() {
		register_post_type(
			'otter_secret',
			array(
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
			)
		);
		$this->factory()->post->create(
			array(
				'post_type'   => 'otter_secret',
				'post_status' => 'publish',
				'post_title'  => 'Secret Record Title',
			)
		);

		$block   = $this->make_block( 'atomic-wind/box', array( 'queryPostType' => 'otter_secret' ) );
		$content = '<div class="wp-block-atomic-wind-box">INNER</div>';

		$result = $this->instance->render_query_loop( $content, $block );

		$this->assertSame( '', $result );
		$this->assertStringNotContainsString( 'Secret Record Title', $result );

		unregister_post_type( 'otter_secret' );
	}

	public function test_query_loop_renders_a_viewable_post_type() {
		$block   = $this->make_block( 'atomic-wind/box', array( 'queryPostType' => 'post' ) );
		$content = '<div class="wp-block-atomic-wind-box">INNER</div>';

		$result = $this->instance->render_query_loop( $content, $block );

		// The post created in set_up() is a viewable match, so the wrapper is emitted.
		$this->assertNotSame( '', $result );
		$this->assertStringContainsString( 'wp-block-atomic-wind-box', $result );
	}
}
