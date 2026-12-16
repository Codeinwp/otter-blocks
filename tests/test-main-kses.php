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

		$html = wp_unslash( apply_filters( 'content_save_pre', wp_slash( self::OTTER_MARKUP ) ) );

		$this->assertStringNotContainsString( '<lottie-player', $html );
		$this->assertStringNotContainsString( '<dotlottie-player', $html );
		$this->assertStringContainsString( '<input type="text" name="email" required>', $html );
		$this->assertStringContainsString( '<textarea name="message" rows="3">', $html );
		$this->assertStringContainsString( '<path d="M0 0"></path>', $html );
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

		$this->assertStringContainsString( '<lottie-player src="https://example.org/a.json" autoplay></lottie-player>', $html );
		$this->assertStringContainsString( '<dotlottie-player data-src="https://example.org/a.lottie"></dotlottie-player>', $html );
		$this->assertStringContainsString( '<input type="text" name="email" required>', $html );
		$this->assertStringContainsString( '<path d="M0 0"></path>', $html );
		$this->assertStringNotContainsString( 'alert(1)', $html );
		$this->assertSame( 1, substr_count( $html, 'src="https://example.org/a.json"' ) );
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

		$this->assertStringContainsString( 'src="https://example.org/a.json"', $html );
		$this->assertStringContainsString( '<lottie-player class="wp-block-themeisle-blocks-lottie"', $html );
		$this->assertStringContainsString( '<input type="text" name="email">', $html );
	}
}
