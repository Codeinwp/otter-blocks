<?php
/**
 * Class Test_CSS_Handler
 *
 * @package gutenberg-blocks
 */

use ThemeIsle\GutenbergBlocks\CSS\Block_Frontend;
use ThemeIsle\GutenbergBlocks\CSS\CSS_Handler;
use ThemeIsle\GutenbergBlocks\Registration;

/**
 * CSS_Handler filesystem and stored stylesheet tests.
 *
 * Filesystem coverage is for https://github.com/Codeinwp/otter-blocks/issues/2937 —
 * a frontend request fataled with "Call to undefined function WP_Filesystem()"
 * because is_writable() called WP_Filesystem() before checking it exists.
 */
class Test_CSS_Handler extends WP_UnitTestCase {


	/**
	 * Author-saved image query strings reach both inline and compiled CSS intact.
	 *
	 * @dataProvider image_attribute_paths
	 */
	public function test_author_image_urls_are_decoded( $name, $attribute, $type_attribute ) {
		$previous_user = get_current_user_id();
		$user_id       = self::factory()->user->create( array( 'role' => 'author' ) );
		$url           = 'https://cdn.example/a.jpg?w=1&filename=preview.jpg';
		wp_set_current_user( $user_id );
		kses_init();

		$attrs = array(
			'id'            => 'image-query',
			$attribute      => array( 'url' => $url ),
			$type_attribute => 'image',
		);
		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_content' => '<!-- wp:themeisle-blocks/' . $name . ' ' . wp_json_encode( $attrs ) . ' --><div></div><!-- /wp:themeisle-blocks/' . $name . ' -->',
					'post_status'  => 'publish',
					'post_author'  => $user_id,
				)
			)
		);
		try {
			$saved = parse_blocks( get_post_field( 'post_content', $post_id ) )[0];
			$this->assertSame( str_replace( '&', '&amp;', $url ), $saved['attrs'][ $attribute ]['url'] );
			$this->assertStringContainsString( $url, Block_Frontend::instance()->get_page_css_inline( $post_id ) );
			$this->assertStringContainsString( $url, Block_Frontend::instance()->get_page_css_meta( $post_id ) );
			CSS_Handler::generate_css_file( $post_id );
			$this->assertStringContainsString( $url, get_post_meta( $post_id, '_themeisle_gutenberg_block_styles', true ) );
		} finally {
			$this->delete_post_css_file( $post_id );
			wp_set_current_user( $previous_user );
			kses_init();
		}
	}

	public function image_attribute_paths() {
		return array(
			'section'        => array( 'advanced-columns', 'backgroundImage', 'backgroundType' ),
			'section layer'  => array( 'advanced-columns', 'backgroundOverlayImage', 'backgroundOverlayType' ),
			'column'         => array( 'advanced-column', 'backgroundImage', 'backgroundType' ),
			'column layer'   => array( 'advanced-column', 'backgroundOverlayImage', 'backgroundOverlayType' ),
			'flip front'     => array( 'flip', 'frontBackgroundImage', 'frontBackgroundType' ),
			'flip back'      => array( 'flip', 'backBackgroundImage', 'backBackgroundType' ),
		);
	}

	/**
	 * Generated icon escapes survive inline, post and widget stylesheet output.
	 */
	public function test_accordion_icons_keep_one_css_escape() {
		$widget_used = Registration::$widget_used;
		$attrs       = array(
			'id'                => 'icon-test',
			'icon'              => array( 'prefix' => 'fas', 'name' => 'check' ),
			'openItemIcon'      => array( 'prefix' => 'fas', 'name' => 'times' ),
			'hasCustomCSS'      => true,
			'customCSSEncoding' => 'uri',
			'customCSS'         => rawurlencode( '.icon-extra::before { content: "\3c &amp;"; }' ),
		);
		$content = '<!-- wp:themeisle-blocks/accordion ' . wp_json_encode( $attrs ) . ' --><div></div><!-- /wp:themeisle-blocks/accordion -->';
		$post_id     = self::factory()->post->create( array( 'post_content' => $content ) );
		try {
			$outputs = array( Block_Frontend::instance()->get_page_css_inline( $post_id ) );
			CSS_Handler::generate_css_file( $post_id );
			$outputs[] = get_post_meta( $post_id, '_themeisle_gutenberg_block_styles', true );
			$post_file = wp_upload_dir( null, false )['basedir'] . '/themeisle-gutenberg/' . get_post_meta( $post_id, '_themeisle_gutenberg_block_stylesheet', true ) . '.css';
			$outputs[] = file_get_contents( $post_file );

			update_option( 'widget_block', array( 7 => array( 'content' => $content ) ) );
			Registration::$widget_used = array( 'block-7' );
			CSS_Handler::save_widgets_styles();
			$outputs[]   = get_option( 'themeisle_blocks_widgets_css' );
			$widget_file = wp_upload_dir( null, false )['basedir'] . '/themeisle-gutenberg/' . get_option( 'themeisle_blocks_widgets_css_file' ) . '.css';
			$outputs[]   = file_get_contents( $widget_file );

			foreach ( $outputs as $css ) {
				$this->assertStringContainsString( '\\3c &amp;', $css );
				$this->assertStringNotContainsString( '\\\\3c', $css );
				$this->assertMatchesRegularExpression( '/content:\\s*"' . preg_quote( '\\f00c', '/' ) . '"/', $css );
				$this->assertMatchesRegularExpression( '/content:\\s*"' . preg_quote( '\\f00d', '/' ) . '"/', $css );
			}
		} finally {
			$this->delete_post_css_file( $post_id );
			Registration::$widget_used = $widget_used;
			if ( isset( $widget_file ) && is_file( $widget_file ) ) {
				unlink( $widget_file );
			}
		}
	}

	/**
	 * is_writable() must not fatal when WP_Filesystem() stays undefined after
	 * including wp-admin/includes/file.php; it must fall back to `false` so the
	 * frontend can use the inline CSS fallback.
	 *
	 * The scenario is impossible to create inside the loaded test environment
	 * (WP_Filesystem() already exists), so the class is exercised in a separate
	 * PHP process against a fake ABSPATH whose file.php defines nothing.
	 */
	public function test_is_writable_returns_false_when_wp_filesystem_is_unavailable() {
		$sandbox = __DIR__ . '/php/is-writable-sandbox.php';

		$command = escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 ' . escapeshellarg( $sandbox ) . ' 2>&1';

		exec( $command, $output, $exit_code ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec

		$output = implode( "\n", $output );

		$this->assertSame( 0, $exit_code, 'The sandbox request fataled instead of degrading gracefully: ' . $output );
		$this->assertStringContainsString( 'RESULT:false', $output, 'is_writable() should return false when WP_Filesystem() is unavailable: ' . $output );
		$this->assertStringContainsString( 'REQUEST COMPLETED WITHOUT FATAL', $output );
		$this->assertStringNotContainsString( 'Call to undefined function', $output );
	}

	/**
	 * Sanity check: in a normal environment with a direct filesystem,
	 * is_writable() still reports the upload dir as writable.
	 */
	public function test_is_writable_returns_true_in_normal_environment() {
		$this->assertTrue( CSS_Handler::is_writable() );
	}

	/**
	 * Entity-encoded tags in block style values must not become a closing style tag once
	 * the stored stylesheet is decoded.
	 */
	public function test_stored_block_css_cannot_close_style_element(): void {
		$payload = 'a&lt;/style&gt;&lt;script&gt;alert(/xss/)&lt;/script&gt;&lt;style&gt;b';
		$post_id = self::factory()->post->create(
			array(
				'post_content' => '<!-- wp:themeisle-blocks/advanced-heading {"id":"wp-block-themeisle-blocks-advanced-heading","fontFamily":"' . $payload . '","headingColor":"rgb(1,2,3)' . $payload . '"} --><h2 id="wp-block-themeisle-blocks-advanced-heading" class="wp-block-themeisle-blocks-advanced-heading">Hi</h2><!-- /wp:themeisle-blocks/advanced-heading -->',
			)
		);

		try {
			CSS_Handler::generate_css_file( $post_id );

			ob_start();
			Block_Frontend::instance()->get_post_css( $post_id );
			$output = (string) ob_get_clean();
		} finally {
			$this->delete_post_css_file( $post_id );
		}

		$this->assertStringContainsString( 'font-family', (string) get_post_meta( $post_id, '_themeisle_gutenberg_block_styles', true ) );
		$this->assertStringContainsString( 'font-family:a\\3c\\2fstyle>', $output );
		$this->assertSame( 1, preg_match_all( '~</style~i', $output ), $output );

		$processor = new WP_HTML_Tag_Processor( $output );
		$this->assertFalse( $processor->next_tag( 'script' ), $output );

		// Decoding must still restore the CSS characters kses encodes.
		$css = CSS_Handler::compress( wp_filter_nohtml_kses( '.a > .b{background:url(x.png?a=1&b=2)}@media (width < 600px){.c{color:red}}' ) );
		$this->assertStringContainsString( '.a>.b', $css );
		$this->assertStringContainsString( 'url(x.png?a=1&b=2)', $css );
		$this->assertStringContainsString( 'width < 600px', $css );
	}

	/**
	 * Compressing CSS that ends inside an open block finishes and closes that block.
	 *
	 * @dataProvider unclosed_css
	 *
	 * @param string $css      CSS with an unclosed block.
	 * @param string $expected Compressed CSS.
	 */
	public function test_compress_closes_unclosed_blocks( string $css, string $expected ): void {
		$this->assertSame( $expected, CSS_Handler::compress( $css ) );
	}

	/**
	 * CSS that ends inside an open block, with its compressed form.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function unclosed_css(): array {
		$data_uri = '.a{background:url("data:image/png;base64,' . str_repeat( 'A', 2000000 ) . '")}';

		return array(
			'empty rule'              => array( '.x{', '' ),
			'only rule'               => array( ".x {\n\tcolor: red;\n", '.x{color:red}' ),
			'last rule'               => array( '.a{color:red}.b{color:blue', '.a{color:red}.b{color:blue}' ),
			'nested rule'             => array( '@media print{.a{color:red', '@media print{.a{color:red}}' ),
			'after a stray brace'     => array( '.a{color:red}}.b{color:blue', '.a{color:red}}.b{color:blue}' ),
			'brace inside a string'   => array( '.a{content:"}"', '.a{content:"}"}' ),
			'brace inside a comment'  => array( '.a{color:red/* } */', '.a{color:red}' ),
			'brace inside an import'  => array( '.a{@import url(});', '.a{@import url(})}' ),
			'slashed string'          => array( wp_slash( '.a{content:"b"' ), wp_slash( '.a{content:"b"}' ) ),
			'unclosed outer block'    => array( '@media print{.a{color:red}', '@media print{.a{color:red}}' ),
			'escaped closing brace'   => array( wp_slash( '@media print{.a\}b{color:red}' ), wp_slash( '@media print{.a\}b{color:red}}' ) ),
			'after a large data URI'  => array( $data_uri . '@media print{.b{color:red', $data_uri . '@media print{.b{color:red}}' ),
		);
	}

	/**
	 * Compressing CSS whose blocks are all closed adds no closing brace.
	 *
	 * @dataProvider closed_css
	 *
	 * @param string $css      CSS without an unclosed block.
	 * @param string $expected Compressed CSS.
	 */
	public function test_compress_adds_no_brace_to_closed_css( string $css, string $expected ): void {
		$this->assertSame( $expected, CSS_Handler::compress( $css ) );
	}

	/**
	 * CSS without an unclosed block, with its compressed form.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function closed_css(): array {
		return array(
			'empty'                      => array( '', '' ),
			'trailing whitespace'        => array( ".a { color: red; }\n", '.a{color:red}' ),
			'trailing comment'           => array( '.a{color:red}/* note { */', '.a{color:red}' ),
			'trailing important comment' => array( '.a{color:red}/*! note */', ".a{color:red}\n/*! note */" ),
			'only a comment'             => array( '/* note */', '' ),
			'import'                     => array( '@import url(x.css);', '@import url(x.css);' ),
			'import ending in a newline' => array( "@import url(//x.test/css2?family=A:wght@400;700)\n", '@import url(//x.test/css2?family=A:wght@400;700)' ),
			'opening brace in a string'  => array( wp_slash( '.a{content:"{"}' ), wp_slash( '.a{content:"{"}' ) ),
			'opening brace in a URL'     => array( '.a{background:url(data:x,{)}', '.a{background:url(data:x,{)}' ),
			'opening brace in a comment' => array( '.a{color:red/* { */}', '.a{color:red}' ),
			'escaped opening brace'      => array( wp_slash( '.a\{b{color:red}' ), wp_slash( '.a\{b{color:red}' ) ),
			'stray closing brace'        => array( '.a{color:red}}', '.a{color:red}}' ),
		);
	}

	/**
	 * Low PCRE limits do not stop open blocks from being closed.
	 *
	 * @dataProvider css_for_low_pcre_limits
	 *
	 * @param string $css      CSS.
	 * @param string $expected Compressed CSS.
	 */
	public function test_compress_closes_blocks_under_low_pcre_limits( string $css, string $expected ): void {
		$command = escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 -d pcre.jit=0 -d pcre.backtrack_limit=1 ' . escapeshellarg( __DIR__ . '/php/compress-limits-sandbox.php' ) . ' ' . escapeshellarg( $css ) . ' 2>&1';

		exec( $command, $output, $exit_code );

		$this->assertSame( 0, $exit_code, implode( "\n", $output ) );
		$this->assertContains( 'RESULT:' . $expected, $output );
	}

	/**
	 * CSS compressed under low PCRE limits, with its compressed form.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function css_for_low_pcre_limits(): array {
		return array(
			'cut-off rule' => array( '.a{color:red}.b{color:blue', '.a{color:red}.b{color:blue}' ),
			'closed rule'  => array( '.a{color:red}', '.a{color:red}' ),
			'outer block'  => array( '@media x{.b{color:red}', '@media x{.b{color:red}}' ),
			'both blocks'  => array( '@media x{.b{color:red', '@media x{.b{color:red}}' ),
			'string brace' => array( '.a{content:"}"}@media x{.b{color:red', '.a{content:"}"}@media x{.b{color:red}}' ),
		);
	}

	/**
	 * A frontend request generates the stylesheet of a post whose custom CSS has an unclosed block.
	 */
	public function test_frontend_generates_stylesheet_for_unclosed_custom_css(): void {
		$attrs   = array(
			'hasCustomCSS'      => true,
			'customCSSEncoding' => 'uri',
			'customCSS'         => rawurlencode( '.ticss-open{color:red' ),
		);
		$post_id = self::factory()->post->create(
			array( 'post_content' => '<!-- wp:paragraph ' . wp_json_encode( $attrs ) . ' --><p>Hi</p><!-- /wp:paragraph -->' )
		);

		// Creating the post may already have generated the stylesheet.
		$this->delete_post_css_file( $post_id );
		delete_post_meta( $post_id, '_themeisle_gutenberg_block_stylesheet' );
		delete_post_meta( $post_id, '_themeisle_gutenberg_block_styles' );
		remove_all_actions( 'wp_footer' );

		try {
			Block_Frontend::instance()->enqueue_styles( $post_id );

			$this->assertTrue( CSS_Handler::has_css_file( $post_id ) );
			$this->assertSame( '.ticss-open{color:red}', get_post_meta( $post_id, '_themeisle_gutenberg_block_styles', true ) );

			ob_start();
			do_action( 'wp_footer' );
			$output = (string) ob_get_clean();
		} finally {
			$this->delete_post_css_file( $post_id );
		}

		$this->assertStringContainsString( '.ticss-open{color:red}', $output );
	}

	/**
	 * CSS stored before the fix is neutralized when printed.
	 */
	public function test_stored_poisoned_css_is_neutralized_on_output(): void {
		$post_id = self::factory()->post->create(
			array( 'post_content' => '<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->' )
		);
		update_post_meta( $post_id, '_themeisle_gutenberg_block_styles', '.a{color:red}</StYlE><script>alert(1)</script>' );

		ob_start();
		Block_Frontend::instance()->get_post_css( $post_id );
		$output = (string) ob_get_clean();

		$this->assertSame( 1, preg_match_all( '~</style~i', $output ), $output );
		$this->assertStringContainsString( '.a{color:red}', $output );
	}

	/**
	 * The widgets stylesheet, which core may inline in a style tag, keeps the exact CSS escape.
	 */
	public function test_widgets_css_file_keeps_style_escape(): void {
		$widget_used = Registration::$widget_used;
		$payload     = 'a&lt;/style&gt;&lt;script&gt;alert(/xss/)&lt;/script&gt;&lt;style&gt;b';

		update_option(
			'widget_block',
			array( 7 => array( 'content' => '<!-- wp:themeisle-blocks/advanced-heading {"id":"wp-block-themeisle-blocks-advanced-heading","fontFamily":"' . $payload . '"} --><h2 id="wp-block-themeisle-blocks-advanced-heading" class="wp-block-themeisle-blocks-advanced-heading">Hi</h2><!-- /wp:themeisle-blocks/advanced-heading -->' ) )
		);
		Registration::$widget_used = array( 'block-7' );

		try {
			CSS_Handler::save_widgets_styles();

			$file_path = wp_upload_dir( null, false )['basedir'] . '/themeisle-gutenberg/' . get_option( 'themeisle_blocks_widgets_css_file' ) . '.css';
			$css       = (string) file_get_contents( $file_path );
		} finally {
			Registration::$widget_used = $widget_used;

			if ( isset( $file_path ) && is_file( $file_path ) ) {
				unlink( $file_path );
			}
		}

		$this->assertStringContainsString( 'font-family:a\\3c\\2fstyle>', $css );
		$this->assertDoesNotMatchRegularExpression( '~</style~i', $css );
	}

	/**
	 * Without a widgets stylesheet file, stored widgets CSS is printed inline with closing style tags escaped.
	 */
	public function test_widgets_css_fallback_print_escapes_style_tag(): void {
		global $wp_registered_sidebars;

		$widget_used = Registration::$widget_used;
		$sidebars    = $wp_registered_sidebars;

		register_sidebar( array( 'id' => 'otter-test-sidebar' ) );
		update_option( 'sidebars_widgets', array( 'otter-test-sidebar' => array( 'block-7' ) ) );
		update_option( 'themeisle_blocks_widgets_css', '.a{}</style><script>x</script>' );
		delete_option( 'themeisle_blocks_widgets_css_file' );
		Registration::$widget_used = array();

		try {
			ob_start();
			Block_Frontend::instance()->enqueue_widgets_css();
			$output = (string) ob_get_clean();
		} finally {
			Registration::$widget_used = $widget_used;
			$wp_registered_sidebars    = $sidebars;
		}

		$this->assertSame( 1, preg_match_all( '~</style~i', $output ), $output );
		$this->assertStringContainsString( '\\3c\\2fstyle', $output );
	}

	/**
	 * Font loading stops at a nested reference back to an earlier pattern and goes on with later references.
	 */
	public function test_synced_pattern_cycle_fonts_stop_at_the_cycle(): void {
		list( $first_id, $second_id, $third_id ) = $this->create_pattern_cycle();
		foreach ( array( $first_id, $second_id, $third_id ) as $pattern_id ) {
			update_post_meta( $pattern_id, '_themeisle_gutenberg_block_fonts', array( array( 'fontfamily' => 'Roboto', 'fontvariant' => array( '400' ) ) ) );
		}

		Block_Frontend::instance()->enqueue_reusable_fonts( parse_blocks( '<!-- wp:block {"ref":' . $first_id . '} /-->' ) );

		$this->assertTrue( wp_style_is( 'otter-google-fonts-' . $first_id, 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'otter-google-fonts-' . $second_id, 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'otter-google-fonts-' . $third_id, 'enqueued' ) );
	}

	/**
	 * Style loading stops at a nested reference back to an earlier pattern and goes on with later references.
	 */
	public function test_synced_pattern_cycle_styles_stop_at_the_cycle(): void {
		list( $first_id, $second_id, $third_id ) = $this->create_pattern_cycle();
		$file_paths                              = array(
			$this->seed_post_stylesheet( $first_id, '.ticss-first{color:red}' ),
			$this->seed_post_stylesheet( $second_id, '.ticss-second{color:blue}' ),
			$this->seed_post_stylesheet( $third_id, '.ticss-third{color:green}' ),
		);

		remove_all_actions( 'wp_footer' );

		try {
			Block_Frontend::instance()->enqueue_reusable_styles( parse_blocks( '<!-- wp:block {"ref":' . $first_id . '} /-->' ) );

			ob_start();
			do_action( 'wp_footer' );
			$output = (string) ob_get_clean();
		} finally {
			array_map( 'unlink', $file_paths );
		}

		$this->assertStringContainsString( '.ticss-first{color:red}', $output );
		// Once from the third pattern's own loader, once from the second pattern's saved-CSS read, which does not expand references.
		$this->assertSame( 2, substr_count( $output, '.ticss-third{color:green}' ), $output );
	}

	/**
	 * A pattern whose fonts are loading can still have its styles loaded.
	 */
	public function test_style_loading_is_not_blocked_by_font_loading_of_the_same_pattern(): void {
		$pattern_id = $this->create_pattern( '<!-- wp:paragraph --><p>Pattern</p><!-- /wp:paragraph -->' );
		$reference  = parse_blocks( '<!-- wp:block {"ref":' . $pattern_id . '} /-->' );
		$file_path  = $this->seed_post_stylesheet( $pattern_id, '.ticss-nested{color:red}' );
		update_post_meta( $pattern_id, '_themeisle_gutenberg_block_fonts', array( array( 'fontfamily' => 'Roboto', 'fontvariant' => array( '400' ) ) ) );

		remove_all_actions( 'wp_footer' );
		add_filter(
			'otter_blocks_google_fonts_url',
			function ( $url ) use ( $reference ) {
				Block_Frontend::instance()->enqueue_reusable_styles( $reference );

				return $url;
			}
		);

		try {
			Block_Frontend::instance()->enqueue_reusable_fonts( $reference );

			ob_start();
			do_action( 'wp_footer' );
			$output = (string) ob_get_clean();
		} finally {
			unlink( $file_path );
		}

		$this->assertStringContainsString( '.ticss-nested{color:red}', $output );
	}

	/**
	 * A font load that throws does not leave the pattern marked as being expanded.
	 */
	public function test_failed_font_load_does_not_skip_the_pattern_later(): void {
		$pattern_id = $this->create_pattern( '<!-- wp:paragraph --><p>Pattern</p><!-- /wp:paragraph -->' );
		$reference  = parse_blocks( '<!-- wp:block {"ref":' . $pattern_id . '} /-->' );
		$throw      = true;
		update_post_meta( $pattern_id, '_themeisle_gutenberg_block_fonts', array( array( 'fontfamily' => 'Roboto', 'fontvariant' => array( '400' ) ) ) );

		add_filter(
			'otter_blocks_google_fonts_url',
			function ( $url ) use ( &$throw ) {
				if ( $throw ) {
					$throw = false;
					throw new RuntimeException( 'Font URL failed.' );
				}

				return $url;
			}
		);

		try {
			Block_Frontend::instance()->enqueue_reusable_fonts( $reference );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Font URL failed.', $exception->getMessage() );
		}

		$this->assertFalse( $throw, 'The first font load must reach the throwing filter.' );

		Block_Frontend::instance()->enqueue_reusable_fonts( $reference );

		$this->assertTrue( wp_style_is( 'otter-google-fonts-' . $pattern_id, 'enqueued' ) );
	}

	/**
	 * A negative reference does not load the fonts of the pattern with the matching positive ID.
	 */
	public function test_negative_synced_pattern_reference_loads_no_fonts(): void {
		$pattern_id = $this->create_pattern( '<!-- wp:paragraph --><p>Pattern</p><!-- /wp:paragraph -->' );
		update_post_meta( $pattern_id, '_themeisle_gutenberg_block_fonts', array( array( 'fontfamily' => 'Roboto', 'fontvariant' => array( '400' ) ) ) );

		Block_Frontend::instance()->enqueue_reusable_fonts( parse_blocks( '<!-- wp:block {"ref":-' . $pattern_id . '} /-->' ) );

		$this->assertFalse( wp_style_is( 'otter-google-fonts-' . $pattern_id, 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'otter-google-fonts--' . $pattern_id, 'enqueued' ) );
	}

	/**
	 * Separate references to one synced pattern each load its styles.
	 */
	public function test_repeated_synced_pattern_styles_are_loaded_per_reference(): void {
		$pattern_id = $this->create_pattern( '<!-- wp:paragraph --><p>Pattern</p><!-- /wp:paragraph -->' );
		$file_path  = $this->seed_post_stylesheet( $pattern_id, '.ticss-repeat{color:blue}' );
		$reference  = '<!-- wp:block {"ref":' . $pattern_id . '} /-->';

		remove_all_actions( 'wp_footer' );

		try {
			Block_Frontend::instance()->enqueue_reusable_styles( parse_blocks( $reference . $reference ) );

			ob_start();
			do_action( 'wp_footer' );
			$output = (string) ob_get_clean();
		} finally {
			unlink( $file_path );
		}

		$this->assertSame( 2, substr_count( $output, '.ticss-repeat{color:blue}' ), $output );
	}

	/**
	 * Create a published synced pattern.
	 *
	 * @param string $content Pattern content.
	 * @return int Pattern ID.
	 */
	private function create_pattern( string $content = '' ): int {
		return self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => $content,
			)
		);
	}

	/**
	 * Create patterns first -> second -> first, where the second also references a third pattern after the cycle.
	 * Both references of the second pattern sit inside one Group block, the reference back to the first one first.
	 *
	 * @return int[] First, second and third pattern IDs.
	 */
	private function create_pattern_cycle(): array {
		$paragraph = '<!-- wp:paragraph --><p>Pattern</p><!-- /wp:paragraph -->';
		$first_id  = $this->create_pattern();
		$third_id  = $this->create_pattern( $paragraph );
		$second_id = $this->create_pattern( '<!-- wp:group --><div class="wp-block-group"><!-- wp:block {"ref":' . $first_id . '} /--><!-- wp:block {"ref":' . $third_id . '} /--></div><!-- /wp:group -->' );

		wp_update_post(
			array(
				'ID'           => $first_id,
				'post_content' => $paragraph . '<!-- wp:block {"ref":' . $second_id . '} /-->',
			)
		);

		return array( $first_id, $second_id, $third_id );
	}

	/**
	 * Give a post the saved CSS and stylesheet file a previous save would have left.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $css     Saved CSS.
	 * @return string The stylesheet path.
	 */
	private function seed_post_stylesheet( int $post_id, string $css ): string {
		$file_name = 'post-v2-' . $post_id . '-test';
		$dir       = wp_upload_dir( null, false )['basedir'] . '/themeisle-gutenberg/';

		update_post_meta( $post_id, '_themeisle_gutenberg_block_styles', $css );
		update_post_meta( $post_id, '_themeisle_gutenberg_block_stylesheet', $file_name );
		wp_mkdir_p( $dir );
		file_put_contents( $dir . $file_name . '.css', $css );

		return $dir . $file_name . '.css';
	}

	/**
	 * Remove the stylesheet and meta generate_css_file() wrote for a post.
	 *
	 * @param int $post_id Post ID.
	 */
	private function delete_post_css_file( int $post_id ): void {
		$file_name = get_post_meta( $post_id, '_themeisle_gutenberg_block_stylesheet', true );

		if ( is_string( $file_name ) && '' !== $file_name ) {
			$file_path = wp_upload_dir( null, false )['basedir'] . '/themeisle-gutenberg/' . $file_name . '.css';

			if ( is_file( $file_path ) ) {
				unlink( $file_path );
			}
		}
	}
}
