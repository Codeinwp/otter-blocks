<?php
/**
 * Test Blocks CSS frontend rendering.
 *
 * @package otter-blocks
 */

use ThemeIsle\GutenbergBlocks\Blocks_CSS;
use ThemeIsle\GutenbergBlocks\CSS\Block_Frontend;
use ThemeIsle\GutenbergBlocks\CSS\CSS_Handler;
use ThemeIsle\GutenbergBlocks\Registration;

/**
 * Blocks CSS running as the standalone plugin (without Otter).
 */
class Blocks_CSS_Standalone_Stub extends Blocks_CSS {

	/**
	 * Force the standalone path, since the test bootstrap loads Otter.
	 *
	 * @return bool
	 */
	protected function is_standalone() {
		return true;
	}
}

/**
 * Class Test_Blocks_CSS.
 */
class Test_Blocks_CSS extends WP_UnitTestCase {

	/**
	 * Category holding the archive posts.
	 *
	 * @var int
	 */
	private $category_id;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();

		// Otter's pipeline would generate stylesheets on visit.
		remove_action( 'wp', array( Block_Frontend::instance(), 'render_post_css' ), 10 );

		$this->category_id = self::factory()->category->create( array( 'name' => 'Blocks CSS Archive' ) );
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		wp_delete_term( $this->category_id, 'category' );

		add_action( 'wp', array( Block_Frontend::instance(), 'render_post_css' ), 10 );

		parent::tear_down();
	}

	/**
	 * Build a paragraph block carrying custom CSS.
	 *
	 * @param string $css Custom CSS.
	 *
	 * @return string
	 */
	private function block_with_css( $css ) {
		return '<!-- wp:paragraph ' . wp_json_encode(
			array(
				'hasCustomCSS' => true,
				'customCSS'    => $css,
			)
		) . ' --><p>Text</p><!-- /wp:paragraph -->';
	}

	/**
	 * Create a post in the archive category.
	 *
	 * @param string $content Post content.
	 * @param int    $age     Days in the past, to control archive order.
	 * @param array  $args    Extra post args.
	 *
	 * @return int
	 */
	private function create_archive_post( $content, $age, $args = array() ) {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_content'  => $content,
					'post_category' => array( $this->category_id ),
					'post_date'     => gmdate( 'Y-m-d H:i:s', time() - $age * DAY_IN_SECONDS ),
				),
				$args
			)
		);
	}

	/**
	 * Capture the CSS printed in wp_head.
	 *
	 * @param Blocks_CSS $blocks_css Instance to render with.
	 *
	 * @return string
	 */
	private function render( $blocks_css ) {
		ob_start();
		$blocks_css->render_server_side_css();
		return ob_get_clean();
	}

	/**
	 * Saved child combinators work in both frontend CSS pipelines.
	 *
	 * @dataProvider css_output_paths
	 * @param string $path CSS output path.
	 * @param bool   $encoded Whether the editor encoded the CSS.
	 */
	public function test_saved_child_combinators_are_restored( $path, $encoded ) {
		$previous_user = get_current_user_id();
		$css           = '.ticss-saved > p { color: red; } .ticss-saved a[href*="?a=1&b=2"] { color: blue; } .ticss-saved::before { content: "Tom & Jerry"; }';

		try {
			foreach ( array( 'author', 'administrator' ) as $role ) {
				$user_id = self::factory()->user->create( array( 'role' => $role ) );
				wp_set_current_user( $user_id );
				kses_init();

				$attrs = array(
					'hasCustomCSS' => true,
					'customCSS'    => $encoded ? rawurlencode( $css ) : $css,
					'className'    => 'ticss-saved',
				);
				if ( $encoded ) {
					$attrs['customCSSEncoding'] = 'uri';
				}
				$content = '<!-- wp:group ' . wp_json_encode( $attrs ) . ' --><div class="wp-block-group ticss-saved"><!-- wp:paragraph --><p>Text</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
				$post_id = wp_insert_post(
					wp_slash(
						array(
							'post_content' => $content,
							'post_status'  => 'publish',
							'post_author'  => $user_id,
						)
					)
				);
				$blocks = parse_blocks( get_post_field( 'post_content', $post_id ) );

				if ( 'standalone' === $path ) {
					$this->go_to( get_permalink( $post_id ) );
					$output = $this->render( new Blocks_CSS_Standalone_Stub() );
				} else {
					$output = apply_filters( 'otter_blocks_css', $blocks[0] );
				}

				$this->assertStringContainsString( $css, $output, $role . ': ' . $path );
			}
		} finally {
			wp_set_current_user( $previous_user );
			kses_init();
		}
	}

	/**
	 * CSS output paths.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public function css_output_paths() {
		return array(
			'standalone'        => array( 'standalone', true ),
			'otter'             => array( 'otter', true ),
			'legacy standalone' => array( 'standalone', false ),
			'legacy otter'      => array( 'otter', false ),
		);
	}

	/**
	 * Explicitly encoded CSS preserves literal entities even after compression.
	 */
	public function test_unfiltered_css_preserves_literal_entities() {
		global $wp_filesystem;

		$widget_path   = null;
		$widget_used   = Registration::$widget_used;
		$previous_user = get_current_user_id();
		$user_id       = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		kses_init();

		$css   = '.ticss-literal::after { content: "&gt; &lt; &amp; &#60; <"; }';
		$attrs = array(
			'hasCustomCSS'      => true,
			'customCSS'         => rawurlencode( $css ),
			'customCSSEncoding' => 'uri',
			'className'        => 'ticss-literal',
		);
		$post_id = self::factory()->post->create(
			array(
				'post_content' => '<!-- wp:paragraph ' . wp_json_encode( $attrs ) . ' --><p class="ticss-literal">Text</p><!-- /wp:paragraph -->',
				'post_author'  => $user_id,
				'post_status'  => 'publish',
			)
		);
		try {
			$block = parse_blocks( get_post_field( 'post_content', $post_id ) )[0];
			$this->assertSame( str_replace( '<', '\\3c ', $css ), apply_filters( 'otter_blocks_css', $block ) );
			$this->assertStringContainsString( str_replace( '<', '\\3c ', $css ), Block_Frontend::instance()->get_page_css_meta( $post_id ) );
			CSS_Handler::save_css_file( $post_id, apply_filters( 'otter_blocks_css', $block, true ) );
			$output = get_post_meta( $post_id, '_themeisle_gutenberg_block_styles', true );
			$this->assertStringContainsString( '&gt; &lt; &amp; &#60;', $output );
			$this->assertStringNotContainsString( '<', $output );
			$this->assertStringContainsString( '\\3c ', $output );

			update_option( 'widget_block', array( 7 => array( 'content' => get_post_field( 'post_content', $post_id ) ) ) );
			Registration::$widget_used = array( 'block-7' );
			CSS_Handler::save_widgets_styles();
			$widget_file = get_option( 'themeisle_blocks_widgets_css_file' );
			if ( $widget_file ) {
				$widget_path = wp_upload_dir( null, false )['basedir'] . '/themeisle-gutenberg/' . $widget_file . '.css';
			}
			$widget_css = get_option( 'themeisle_blocks_widgets_css' );
			$this->assertStringContainsString( '&gt; &lt; &amp; &#60;', $widget_css );
			$this->assertStringContainsString( '\\3c ', $widget_css );
			$this->assertStringNotContainsString( '\\\\3c ', $widget_css );
			$this->assertStringNotContainsString( '<', $widget_css );
		} finally {
			CSS_Handler::delete_css_file( $post_id );
			if ( $widget_path ) {
				$wp_filesystem->delete( $widget_path );
			}
			Registration::$widget_used = $widget_used;
			wp_set_current_user( $previous_user );
			kses_init();
		}
	}

	/**
	 * Every post in an archive contributes its custom CSS.
	 */
	public function test_archive_renders_css_of_all_posts() {
		$this->create_archive_post( $this->block_with_css( '.ticss-first{color:red}' ), 1 );
		$this->create_archive_post( $this->block_with_css( '.ticss-second{color:blue}' ), 2 );
		$this->create_archive_post( $this->block_with_css( '.ticss-third{color:green}' ), 3 );

		$this->go_to( get_category_link( $this->category_id ) );

		$output = $this->render( new Blocks_CSS_Standalone_Stub() );

		$this->assertStringContainsString( '.ticss-first{color:red}', $output );
		$this->assertStringContainsString( '.ticss-second{color:blue}', $output );
		$this->assertStringContainsString( '.ticss-third{color:green}', $output );
		$this->assertSame( 1, substr_count( $output, '.ticss-first{color:red}' ) );
		$this->assertSame( 1, substr_count( $output, '<style' ) );
	}

	/**
	 * A first archive post without blocks does not hide the others' CSS.
	 */
	public function test_archive_first_post_without_blocks() {
		$this->create_archive_post( '<p>Classic content</p>', 1 );
		$this->create_archive_post( $this->block_with_css( '.ticss-second{color:blue}' ), 2 );

		$this->go_to( get_category_link( $this->category_id ) );

		$this->assertStringContainsString( '.ticss-second{color:blue}', $this->render( new Blocks_CSS_Standalone_Stub() ) );
	}

	/**
	 * Password protected archive posts are skipped.
	 */
	public function test_archive_skips_password_protected_posts() {
		$this->create_archive_post( $this->block_with_css( '.ticss-public{color:red}' ), 1 );
		$this->create_archive_post( $this->block_with_css( '.ticss-locked{color:blue}' ), 2, array( 'post_password' => 'secret' ) );

		$this->go_to( get_category_link( $this->category_id ) );

		$output = $this->render( new Blocks_CSS_Standalone_Stub() );

		$this->assertStringContainsString( '.ticss-public{color:red}', $output );
		$this->assertStringNotContainsString( '.ticss-locked{color:blue}', $output );
	}

	/**
	 * A password protected first archive post is skipped too.
	 */
	public function test_archive_skips_password_protected_first_post() {
		$this->create_archive_post( $this->block_with_css( '.ticss-locked{color:red}' ), 1, array( 'post_password' => 'secret' ) );
		$this->create_archive_post( $this->block_with_css( '.ticss-public{color:blue}' ), 2 );

		$this->go_to( get_category_link( $this->category_id ) );

		$output = $this->render( new Blocks_CSS_Standalone_Stub() );

		$this->assertStringNotContainsString( '.ticss-locked{color:red}', $output );
		$this->assertStringContainsString( '.ticss-public{color:blue}', $output );
	}

	/**
	 * Unlocked password protected archive posts keep their CSS.
	 */
	public function test_archive_renders_unlocked_password_protected_posts() {
		$this->create_archive_post( $this->block_with_css( '.ticss-first{color:red}' ), 1, array( 'post_password' => 'secret' ) );
		$this->create_archive_post( $this->block_with_css( '.ticss-second{color:blue}' ), 2, array( 'post_password' => 'secret' ) );

		$this->go_to( get_category_link( $this->category_id ) );

		add_filter( 'post_password_required', '__return_false' );
		$output = $this->render( new Blocks_CSS_Standalone_Stub() );
		remove_filter( 'post_password_required', '__return_false' );

		$this->assertStringContainsString( '.ticss-first{color:red}', $output );
		$this->assertStringContainsString( '.ticss-second{color:blue}', $output );
	}

	/**
	 * A password protected single post keeps its CSS, as before.
	 */
	public function test_singular_password_protected_keeps_css() {
		$post_id = $this->create_archive_post( $this->block_with_css( '.ticss-own{color:red}' ), 1, array( 'post_password' => 'secret' ) );

		$this->go_to( get_permalink( $post_id ) );

		$this->assertStringContainsString( '.ticss-own{color:red}', $this->render( new Blocks_CSS_Standalone_Stub() ) );
	}

	/**
	 * Posts covered by Otter's stylesheet do not get inline CSS.
	 */
	public function test_archive_skips_posts_with_otter_stylesheet() {
		$this->create_archive_post( $this->block_with_css( '.ticss-inline{color:red}' ), 1 );
		$covered = $this->create_archive_post( $this->block_with_css( '.ticss-covered{color:blue}' ), 2 );
		update_post_meta( $covered, '_themeisle_gutenberg_block_stylesheet', 'post-v2-' . $covered );

		$this->go_to( get_category_link( $this->category_id ) );

		$output = $this->render( new Blocks_CSS_Standalone_Stub() );

		$this->assertStringContainsString( '.ticss-inline{color:red}', $output );
		$this->assertStringNotContainsString( '.ticss-covered{color:blue}', $output );
	}

	/**
	 * A single post still renders only its own CSS.
	 */
	public function test_singular_renders_only_own_css() {
		$post_id = $this->create_archive_post( $this->block_with_css( '.ticss-own{color:red}' ), 1 );
		$this->create_archive_post( $this->block_with_css( '.ticss-other{color:blue}' ), 2 );

		$this->go_to( get_permalink( $post_id ) );

		$output = $this->render( new Blocks_CSS_Standalone_Stub() );

		$this->assertStringContainsString( '.ticss-own{color:red}', $output );
		$this->assertStringNotContainsString( '.ticss-other{color:blue}', $output );
	}

	/**
	 * With Otter active, archives are left to Otter's own pipeline.
	 */
	public function test_archive_left_to_otter_when_active() {
		$this->create_archive_post( $this->block_with_css( '.ticss-first{color:red}' ), 1 );
		$this->create_archive_post( $this->block_with_css( '.ticss-second{color:blue}' ), 2 );

		$this->go_to( get_category_link( $this->category_id ) );

		$this->assertStringNotContainsString( '.ticss-second{color:blue}', $this->render( new Blocks_CSS() ) );
	}

	/**
	 * Synced patterns stop expanding when they reference themselves.
	 */
	public function test_synced_pattern_cycle_is_ignored() {
		$pattern_id = self::factory()->post->create(
			array(
				'post_type'   => 'wp_block',
				'post_status' => 'publish',
			)
		);

		wp_update_post(
			array(
				'ID'           => $pattern_id,
				'post_content' => $this->block_with_css( '.ticss-pattern{color:red}' ) . '<!-- wp:block {"ref":' . $pattern_id . '} /-->' . $this->block_with_css( '.ticss-after{color:green}' ),
			)
		);

		$blocks = parse_blocks( '<!-- wp:block {"ref":' . $pattern_id . '} /-->' );
		$css    = ( new Blocks_CSS() )->cycle_through_blocks( $blocks, $pattern_id );

		$this->assertSame( '.ticss-pattern{color:red}.ticss-after{color:green}', $css );
	}

	/**
	 * Synced patterns stop expanding when a nested block references a pattern earlier in the chain.
	 */
	public function test_indirect_synced_pattern_cycle_is_ignored() {
		$first_id  = self::factory()->post->create(
			array(
				'post_type'   => 'wp_block',
				'post_status' => 'publish',
			)
		);
		$second_id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => $this->block_with_css( '.ticss-second{color:blue}' ) . '<!-- wp:group --><div class="wp-block-group"><!-- wp:block {"ref":' . $first_id . '} /-->' . $this->block_with_css( '.ticss-nested{color:green}' ) . '</div><!-- /wp:group -->',
			)
		);

		wp_update_post(
			array(
				'ID'           => $first_id,
				'post_content' => $this->block_with_css( '.ticss-first{color:red}' ) . '<!-- wp:block {"ref":' . $second_id . '} /-->',
			)
		);

		$blocks = parse_blocks( '<!-- wp:block {"ref":' . $first_id . '} /-->' );
		$css    = ( new Blocks_CSS() )->cycle_through_blocks( $blocks, $first_id );

		$this->assertSame( '.ticss-first{color:red}.ticss-second{color:blue}.ticss-nested{color:green}', $css );
	}

	/**
	 * A negative reference is skipped: it loads neither the pattern with the matching positive ID nor drops its siblings.
	 */
	public function test_negative_synced_pattern_reference_is_not_resolved() {
		$pattern_id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => $this->block_with_css( '.ticss-pattern{color:red}' ),
			)
		);

		$blocks = parse_blocks( $this->block_with_css( '.ticss-before{color:blue}' ) . '<!-- wp:block {"ref":-' . $pattern_id . '} /-->' . $this->block_with_css( '.ticss-after{color:green}' ) );
		$css    = ( new Blocks_CSS() )->cycle_through_blocks( $blocks, $pattern_id );

		$this->assertSame( '.ticss-before{color:blue}.ticss-after{color:green}', $css );
	}

	/**
	 * Separate references to one synced pattern each contribute their CSS.
	 */
	public function test_repeated_synced_pattern_references_are_preserved() {
		$pattern_id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => $this->block_with_css( '.ticss-pattern{color:red}' ),
			)
		);

		$reference = '<!-- wp:block {"ref":' . $pattern_id . '} /-->';
		$blocks    = parse_blocks( $reference . $reference );
		$css       = ( new Blocks_CSS() )->cycle_through_blocks( $blocks, $pattern_id );

		$this->assertSame( '.ticss-pattern{color:red}.ticss-pattern{color:red}', $css );
	}

	/**
	 * A synced pattern that cannot be shown is skipped without dropping the CSS around it.
	 *
	 * @dataProvider unavailable_synced_patterns
	 * @param array{post_type: string, post_status: string, post_password?: string} $pattern_args Pattern post args.
	 * @param bool                                                                    $delete       Whether the pattern is deleted.
	 */
	public function test_unavailable_synced_pattern_keeps_sibling_css( array $pattern_args, bool $delete ): void {
		$pattern_id = $this->create_pattern( $pattern_args, $delete );

		$blocks = parse_blocks( $this->block_with_css( '.ticss-before{color:blue}' ) . '<!-- wp:block {"ref":' . $pattern_id . '} /-->' . $this->block_with_css( '.ticss-after{color:green}' ) );
		$css    = ( new Blocks_CSS() )->cycle_through_blocks( $blocks, $pattern_id );

		$this->assertSame( '.ticss-before{color:blue}.ticss-after{color:green}', $css );
	}

	/**
	 * Synced patterns that cannot be shown.
	 *
	 * @return array<string, array{0: array{post_type: string, post_status: string, post_password?: string}, 1: bool}>
	 */
	public function unavailable_synced_patterns(): array {
		return array(
			'draft'              => array(
				array(
					'post_type'   => 'wp_block',
					'post_status' => 'draft',
				),
				false,
			),
			'pending'            => array(
				array(
					'post_type'   => 'wp_block',
					'post_status' => 'pending',
				),
				false,
			),
			'private'            => array(
				array(
					'post_type'   => 'wp_block',
					'post_status' => 'private',
				),
				false,
			),
			'trash'              => array(
				array(
					'post_type'   => 'wp_block',
					'post_status' => 'trash',
				),
				false,
			),
			'password protected' => array(
				array(
					'post_type'     => 'wp_block',
					'post_status'   => 'publish',
					'post_password' => 'secret',
				),
				false,
			),
			'deleted'            => array(
				array(
					'post_type'   => 'wp_block',
					'post_status' => 'publish',
				),
				true,
			),
			'not a pattern'      => array(
				array(
					'post_type'   => 'post',
					'post_status' => 'publish',
				),
				false,
			),
		);
	}

	/**
	 * A draft synced pattern inside a Group keeps the CSS of the Group's other blocks.
	 */
	public function test_unavailable_synced_pattern_in_group_keeps_css(): void {
		$pattern_id = $this->create_pattern(
			array(
				'post_type'   => 'wp_block',
				'post_status' => 'draft',
			),
			false
		);

		$blocks = parse_blocks( $this->block_with_css( '.ticss-before{color:blue}' ) . '<!-- wp:group --><div class="wp-block-group">' . $this->block_with_css( '.ticss-inner{color:red}' ) . '<!-- wp:block {"ref":' . $pattern_id . '} /-->' . $this->block_with_css( '.ticss-nested{color:green}' ) . '</div><!-- /wp:group -->' . $this->block_with_css( '.ticss-after{color:green}' ) );
		$css    = ( new Blocks_CSS() )->cycle_through_blocks( $blocks, $pattern_id );

		$this->assertSame( '.ticss-before{color:blue}.ticss-inner{color:red}.ticss-nested{color:green}.ticss-after{color:green}', $css );
	}

	/**
	 * Create a synced pattern carrying custom CSS.
	 *
	 * @param array{post_type: string, post_status: string, post_password?: string} $args   Post args.
	 * @param bool                                                                    $delete Whether to delete it afterwards.
	 *
	 * @return int
	 */
	private function create_pattern( array $args, bool $delete ): int {
		$pattern_id = self::factory()->post->create( array_merge( $args, array( 'post_content' => $this->block_with_css( '.ticss-pattern{color:red}' ) ) ) );

		if ( $delete ) {
			wp_delete_post( $pattern_id, true );
		}

		return $pattern_id;
	}
}
