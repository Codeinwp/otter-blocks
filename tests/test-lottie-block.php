<?php
/**
 * Class Test_Lottie_Block
 *
 * @package gutenberg-blocks
 */

/**
 * Lottie block server render test case.
 */
class Test_Lottie_Block extends WP_UnitTestCase {

	/**
	 * Render a Lottie block from its attributes and optional saved markup.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $saved      Saved inner markup.
	 *
	 * @return string
	 */
	private function render_block( array $attributes, string $saved = '' ): string {
		$comment = '<!-- wp:themeisle-blocks/lottie ' . wp_json_encode( $attributes ) . ' ';

		if ( '' === $saved ) {
			return do_blocks( $comment . '/-->' );
		}

		return do_blocks( $comment . '-->' . $saved . '<!-- /wp:themeisle-blocks/lottie -->' );
	}

	/**
	 * A .json animation renders a lottie-player with the playback attributes.
	 */
	public function test_json_animation_renders_lottie_player(): void {
		$html = $this->render_block(
			array(
				'id'        => 'wp-block-themeisle-blocks-lottie-a1',
				'file'      => array( 'url' => 'https://example.org/anim.json' ),
				'trigger'   => 'hover',
				'loop'      => true,
				'count'     => 2,
				'speed'     => 1.5,
				'direction' => true,
				'width'     => 300,
				'align'     => 'center',
			)
		);

		$this->assertSame(
			'<lottie-player class="aligncenter wp-block-themeisle-blocks-lottie" trigger="hover" id="wp-block-themeisle-blocks-lottie-a1" src="https://example.org/anim.json" width="300" autoplay loop count="-2" speed="1.5" direction="-1" data-loop="true" mode="normal" hover="hover"></lottie-player>',
			$html
		);
	}

	/**
	 * A .lottie animation renders a light dotlottie-player with data-src.
	 */
	public function test_dotlottie_animation_renders_light_player(): void {
		$html = $this->render_block(
			array(
				'id'                 => 'wp-block-themeisle-blocks-lottie-a2',
				'file'               => array( 'url' => 'https://example.org/anim.lottie' ),
				'backgroundGradient' => 'linear-gradient(red,blue)',
			)
		);

		$this->assertSame(
			'<dotlottie-player class="wp-block-themeisle-blocks-lottie" trigger="none" background="linear-gradient(red,blue)" id="wp-block-themeisle-blocks-lottie-a2" data-src="https://example.org/anim.lottie" light autoplay loop count="0" speed="1" direction="1" data-loop="false" mode="normal"></dotlottie-player>',
			$html
		);
	}

	/**
	 * Scroll-triggered animations skip the autoplay attributes.
	 */
	public function test_scroll_trigger_skips_autoplay(): void {
		$html = $this->render_block(
			array(
				'file'    => array( 'url' => 'https://example.org/anim.json' ),
				'trigger' => 'scroll',
				'width'   => '50%',
			)
		);

		$this->assertSame(
			'<lottie-player class="wp-block-themeisle-blocks-lottie" trigger="scroll" src="https://example.org/anim.json" width="50%"></lottie-player>',
			$html
		);
	}

	/**
	 * Attribute values are escaped.
	 */
	public function test_attribute_values_are_escaped(): void {
		$html = $this->render_block(
			array(
				'file'            => array( 'url' => 'https://example.org/anim.json' ),
				'ariaLabel'       => '"><img src=x onerror=alert(1)>',
				'backgroundColor' => '"onload="alert(1)',
			)
		);

		$processor = new WP_HTML_Tag_Processor( $html );

		$this->assertTrue( $processor->next_tag() );
		$this->assertSame( 'LOTTIE-PLAYER', $processor->get_tag() );
		$this->assertSame( '"><img src=x onerror=alert(1)>', $processor->get_attribute( 'aria-label' ) );
		$this->assertSame( '"onload="alert(1)', $processor->get_attribute( 'background' ) );
		$this->assertNull( $processor->get_attribute( 'onload' ) );
		$this->assertFalse( $processor->next_tag() );
	}

	/**
	 * Only http(s) URLs render; saved markup is never echoed.
	 *
	 * @dataProvider data_non_http_sources
	 *
	 * @param string $url Animation source.
	 */
	public function test_non_http_source_renders_nothing( string $url ): void {
		$saved = '<lottie-player class="wp-block-themeisle-blocks-lottie" src="' . esc_attr( $url ) . '" autoplay></lottie-player>';

		$this->assertSame( '', $this->render_block( array( 'file' => array( 'url' => $url ) ), $saved ) );
	}

	/**
	 * Root- and protocol-relative URLs resolve against the site, as the browser resolved them.
	 */
	public function test_relative_source_resolves_against_site(): void {
		$scheme = wp_parse_url( home_url(), PHP_URL_SCHEME );

		$this->assertStringContainsString( 'src="' . home_url( '/wp-content/uploads/anim.json' ) . '"', $this->render_block( array( 'file' => array( 'url' => '/wp-content/uploads/anim.json' ) ) ) );
		$this->assertStringContainsString( 'src="' . $scheme . '://cdn.example.org/anim.json"', $this->render_block( array( 'file' => array( 'url' => '//cdn.example.org/anim.json' ) ) ) );
	}

	/**
	 * Sources that must not reach the players.
	 *
	 * @return array<string, array{string}>
	 */
	public function data_non_http_sources(): array {
		return array(
			'inline JSON'   => array( '{"v":"5.7.4","fr":30,"ip":0,"op":60,"w":10,"h":10,"layers":[]}' ),
			'JSON path key' => array( '{"/?":1,"layers":[]}' ),
			'javascript'    => array( 'javascript:alert(1)' ),
			'data URL'      => array( 'data:application/json,{"layers":[]}' ),
		);
	}
}
