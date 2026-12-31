<?php
/**
 * Class Test_Main_Kses
 *
 * @package gutenberg-blocks
 */

use ThemeIsle\GutenbergBlocks\Main;
use ThemeIsle\GutenbergBlocks\Plugins\Dynamic_Content;

/**
 * Scope of the HTML Otter allows through kses.
 */
class Test_Main_Kses extends WP_UnitTestCase {

	/**
	 * Markup with every tag Otter used to add to the global allowlist.
	 */
	const OTTER_MARKUP = '<lottie-player src="https://example.org/a.json" autoplay></lottie-player><dotlottie-player data-src="https://example.org/a.lottie"></dotlottie-player><form class="otter-form"><input type="text" name="email" required><textarea name="message" rows="3"></textarea></form><svg viewbox="0 0 1 1"><path d="M0 0"></path></svg>';

	/**
	 * Tear down: back to no user, which also resets the kses filters.
	 */
	public function tear_down() {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Attributes of the nth matching tag, in any order (WP 7.2's kses reorders them).
	 *
	 * @param string $html  Markup.
	 * @param string $tag   Tag name.
	 * @param int    $index Zero-based match index.
	 *
	 * @return array<string, string|true>|null Attribute map, or null when there is no such tag.
	 */
	private function get_tag_attributes( string $html, string $tag, int $index = 0 ): ?array {
		$processor = new WP_HTML_Tag_Processor( $html );

		for ( $i = 0; $i <= $index; $i++ ) {
			if ( ! $processor->next_tag( array( 'tag_name' => $tag ) ) ) {
				return null;
			}
		}

		$attributes = array();

		foreach ( $processor->get_attribute_names_with_prefix( '' ) ?? array() as $name ) {
			$attributes[ $name ] = $processor->get_attribute( $name );
		}

		ksort( $attributes );

		return $attributes;
	}

	/**
	 * Allow svg and path in the 'post' context the way a theme or another plugin does.
	 *
	 * @param array<string, true>|true $rule Rule for both tags.
	 */
	private function allow_icons_in_post_context( $rule ): void {
		add_filter(
			'wp_kses_allowed_html',
			static function ( array $tags, string $context ) use ( $rule ): array {
				return 'post' === $context ? array_merge( $tags, array( 'svg' => $rule, 'path' => $rule ) ) : $tags;
			},
			10,
			2
		);
	}

	/**
	 * Assert the Form and icon markup of OTTER_MARKUP survived and both Lottie players did not.
	 *
	 * @param string $html Filtered OTTER_MARKUP.
	 */
	private function assert_block_tags_without_players( string $html ): void {
		$this->assertStringNotContainsString( '<lottie-player', $html );
		$this->assertStringNotContainsString( '<dotlottie-player', $html );
		$this->assertSame( array( 'name' => 'email', 'required' => true, 'type' => 'text' ), $this->get_tag_attributes( $html, 'input' ) );
		$this->assertSame( array( 'name' => 'message', 'rows' => '3' ), $this->get_tag_attributes( $html, 'textarea' ) );
		$this->assertSame( array( 'd' => 'M0 0' ), $this->get_tag_attributes( $html, 'path' ) );
	}

	/**
	 * Render-time 'post' kses (captions, comments, third-party output) keeps core's list.
	 */
	public function test_render_time_post_kses_drops_otter_tags(): void {
		$html = wp_kses_post( self::OTTER_MARKUP );

		foreach ( array( '<lottie-player', '<dotlottie-player', '<input', '<svg', '<path' ) as $tag ) {
			$this->assertStringNotContainsString( $tag, $html );
		}
	}

	/**
	 * A contributor's saved post keeps Form and icon markup, but not the Lottie players.
	 */
	public function test_contributor_post_save_drops_lottie_players(): void {
		// Also hooks kses on content_save_pre, as the user lacks unfiltered_html.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );

		$this->assert_block_tags_without_players( wp_unslash( apply_filters( 'content_save_pre', wp_slash( self::OTTER_MARKUP ) ) ) );
	}

	/**
	 * A contributor's block widget keeps Form and icon markup, but not the Lottie players.
	 */
	public function test_block_widget_save_keeps_block_tags_without_players(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );

		$widget       = new WP_Widget_Block();
		$new_instance = array( 'content' => self::OTTER_MARKUP );
		$instance     = apply_filters( 'widget_update_callback', $widget->update( $new_instance, array() ), $new_instance, array(), $widget );

		$this->assert_block_tags_without_players( $instance['content'] );
	}

	/**
	 * A block widget saved through the Customizer without unfiltered_html keeps Form and icon markup, but not the Lottie players.
	 */
	public function test_customizer_block_widget_save_keeps_block_tags_without_players(): void {
		require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';

		add_filter( 'use_widgets_block_editor', '__return_true' );
		// Core skips the widgets component under block themes.
		add_filter(
			'customize_loaded_components',
			static function ( array $components ): array {
				return array_merge( $components, array( 'widgets' ) );
			}
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );

		$args     = ( new WP_Customize_Manager() )->widgets->get_setting_args( 'widget_block[2]' );
		$instance = call_user_func( $args['sanitize_callback'], array( 'raw_instance' => array( 'content' => self::OTTER_MARKUP ) ) );

		$this->assert_block_tags_without_players( $instance['content'] );
	}

	/**
	 * Rendered Otter markup keeps its tags and only http(s) Lottie sources.
	 */
	public function test_kses_blocks_keeps_block_tags_and_http_sources_only(): void {
		$json = '{"v":"5.7.4","layers":[{"ks":{"o":{"x":"alert(1)"}}}]}';
		$html = Main::kses_blocks(
			self::OTTER_MARKUP
			. '<lottie-player src="' . esc_attr( $json ) . '"></lottie-player>'
			. '<dotlottie-player data-src="' . esc_attr( $json ) . '" src="' . esc_attr( $json ) . '"></dotlottie-player>'
			. '<lottie-player src="javascript:alert(1)"></lottie-player>'
		);

		$this->assertSame( array( 'autoplay' => true, 'src' => 'https://example.org/a.json' ), $this->get_tag_attributes( $html, 'lottie-player' ) );
		$this->assertSame( array( 'data-src' => 'https://example.org/a.lottie' ), $this->get_tag_attributes( $html, 'dotlottie-player' ) );
		$this->assertSame( array( 'name' => 'email', 'required' => true, 'type' => 'text' ), $this->get_tag_attributes( $html, 'input' ) );
		$this->assertSame( array( 'd' => 'M0 0' ), $this->get_tag_attributes( $html, 'path' ) );

		// Inline JSON and javascript: sources are dropped.
		$this->assertSame( array(), $this->get_tag_attributes( $html, 'lottie-player', 1 ) );
		$this->assertSame( array(), $this->get_tag_attributes( $html, 'dotlottie-player', 1 ) );
		$this->assertSame( array(), $this->get_tag_attributes( $html, 'lottie-player', 2 ) );
		$this->assertStringNotContainsString( 'alert(1)', $html );
	}

	/**
	 * Icons keep Otter's attributes when a theme or plugin already allows the tag with a narrower list.
	 *
	 * @dataProvider provide_foreign_svg_rules
	 *
	 * @param array<string, true>|true $rule     The other filter's rule for svg and path.
	 * @param array<string, string>    $expected Attributes kept on the svg.
	 */
	public function test_kses_blocks_merges_with_tags_allowed_elsewhere( $rule, array $expected ): void {
		$this->allow_icons_in_post_context( $rule );

		$html = Main::kses_blocks( '<svg class="filled" stroke="red" viewbox="0 0 1 1"><path d="M0 0" fill="red"></path></svg>' );

		$this->assertSame( $expected, $this->get_tag_attributes( $html, 'svg' ) );
		$this->assertSame( array( 'd' => 'M0 0', 'fill' => 'red' ), $this->get_tag_attributes( $html, 'path' ) );
	}

	/**
	 * Rules another filter can set for a tag.
	 *
	 * @return array<string, array{array<string, true>|true, array<string, string>}>
	 */
	public function provide_foreign_svg_rules(): array {
		return array(
			'attribute list'     => array( array( 'stroke' => true ), array( 'class' => 'filled', 'stroke' => 'red', 'viewbox' => '0 0 1 1' ) ),
			'tag without a list' => array( true, array( 'class' => 'filled', 'viewbox' => '0 0 1 1' ) ),
		);
	}

	/**
	 * A contributor's saved post keeps Otter's attributes on tags a later filter redefines, but not tags it removes.
	 */
	public function test_contributor_post_save_keeps_attributes_with_tags_redefined_later(): void {
		add_filter(
			'wp_kses_allowed_html',
			static function ( array $tags ): array {
				$tags['svg']  = array( 'viewbox' => array() );
				$tags['form'] = true;
				$tags['div']  = true;
				unset( $tags['path'] );

				return $tags;
			}
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );

		$html = wp_unslash( apply_filters( 'content_save_pre', wp_slash( '<form class="otter-form"><div name="field"><svg class="icon"><path d="M0 0"></path></svg></div></form>' ) ) );

		$this->assertSame( array( 'class' => 'icon' ), $this->get_tag_attributes( $html, 'svg' ) );
		$this->assertSame( array( 'class' => 'otter-form' ), $this->get_tag_attributes( $html, 'form' ) );
		$this->assertSame( array( 'name' => 'field' ), $this->get_tag_attributes( $html, 'div' ) );
		$this->assertNull( $this->get_tag_attributes( $html, 'path' ) );
	}

	/**
	 * A contributor's block widget keeps icon classes when the svg tag is already allowed without them.
	 */
	public function test_block_widget_save_keeps_icon_class_with_svg_allowed_elsewhere(): void {
		$this->allow_icons_in_post_context( array( 'stroke' => true ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );

		$widget       = new WP_Widget_Block();
		$new_instance = array( 'content' => '<svg class="icon"></svg>' );
		$instance     = apply_filters( 'widget_update_callback', $widget->update( $new_instance, array() ), $new_instance, array(), $widget );

		$this->assertSame( array( 'class' => 'icon' ), $this->get_tag_attributes( $instance['content'], 'svg' ) );
	}

	/**
	 * Root- and protocol-relative Lottie sources resolve against the site; document-relative ones are dropped.
	 */
	public function test_kses_blocks_resolves_relative_sources(): void {
		$html = Main::kses_blocks(
			'<lottie-player src="/wp-content/uploads/a.json"></lottie-player>'
			. '<dotlottie-player data-src="//cdn.example.org/a.lottie"></dotlottie-player>'
			. '<lottie-player src="uploads/a.json"></lottie-player>'
		);

		$this->assertSame( array( 'src' => home_url( '/wp-content/uploads/a.json' ) ), $this->get_tag_attributes( $html, 'lottie-player' ) );
		$this->assertSame( array( 'data-src' => wp_parse_url( home_url(), PHP_URL_SCHEME ) . '://cdn.example.org/a.lottie' ), $this->get_tag_attributes( $html, 'dotlottie-player' ) );

		// Without a leading slash a source cannot be told apart from inline JSON.
		$this->assertSame( array(), $this->get_tag_attributes( $html, 'lottie-player', 1 ) );
	}

	/**
	 * The postContent dynamic tag keeps rendered Lottie and Form markup.
	 */
	public function test_post_content_tag_keeps_otter_markup(): void {
		$post_id = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:themeisle-blocks/lottie {"file":{"url":"https://example.org/a.json"}} /--><form class="otter-form"><input type="text" name="email"></form>',
			)
		);

		$this->go_to( get_permalink( $post_id ) );

		$html = ( new Dynamic_Content() )->apply_dynamic_content( '<div><o-dynamic data-type="postContent">Post Content</o-dynamic></div>' );

		$player = $this->get_tag_attributes( $html, 'lottie-player' );

		$this->assertIsArray( $player );
		$this->assertSame( 'wp-block-themeisle-blocks-lottie', $player['class'] );
		$this->assertSame( 'https://example.org/a.json', $player['src'] );
		$this->assertSame( array( 'name' => 'email', 'type' => 'text' ), $this->get_tag_attributes( $html, 'input' ) );
	}
}
