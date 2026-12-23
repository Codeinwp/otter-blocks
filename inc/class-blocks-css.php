<?php
/**
 * Class for CSS logic.
 *
 * @package ThemeIsle
 */

namespace ThemeIsle\GutenbergBlocks;

/**
 * Class Blocks_CSS.
 */
class Blocks_CSS {

	/**
	 * The main instance var.
	 *
	 * @var Blocks_CSS|null
	 */
	public static $instance = null;

	/**
	 * Initialize the class
	 *
	 * @return void
	 */
	public function init() {
		if ( ! defined( 'BLOCKS_CSS_URL' ) ) {
			define( 'BLOCKS_CSS_URL', OTTER_BLOCKS_URL );
			define( 'BLOCKS_CSS_PATH', OTTER_BLOCKS_PATH );
			define( 'BLOCKS_CSS_OTTER', true );
		}

		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ), 1 );
		add_action( 'wp_head', array( $this, 'render_server_side_css' ) );
		add_action( 'wp_loaded', array( $this, 'add_attributes_to_blocks' ) );
		add_filter( 'otter_blocks_css', array( $this, 'add_css_to_otter' ), 10, 2 );
	}

	/**
	 * Load Gutenberg assets.
	 *
	 * @return void
	 * @since   1.0.0
	 * @access  public
	 */
	public function enqueue_editor_assets() {
		$current_screen = get_current_screen();

		if ( 'widgets' === $current_screen->base || 'customize' === $current_screen->base ) {
			return;
		}

		wp_enqueue_code_editor( array( 'type' => 'text/css' ) );

		wp_add_inline_script(
			'wp-codemirror',
			'window.CodeMirror = wp.CodeMirror;'
		);

		$asset_file = include BLOCKS_CSS_PATH . '/build/css/index.asset.php';

		if ( defined( 'OTTER_BLOCKS_VERSION' ) ) {
			array_push( $asset_file['dependencies'], 'otter-blocks' );
		}

		wp_enqueue_script(
			'otter-css',
			BLOCKS_CSS_URL . 'build/css/index.js',
			array_merge( $asset_file['dependencies'], array( 'code-editor', 'csslint' ) ),
			$asset_file['version'],
			true
		);

		wp_localize_script(
			'otter-css',
			'blocksCSS',
			array(
				'hasOtter'     => defined( 'OTTER_BLOCKS_VERSION' ),
				'installOtter' => wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'install-plugin',
							'plugin' => 'otter-blocks',
						),
						admin_url( 'update.php' )
					),
					'install-plugin_otter-blocks'
				),
			)
		);

		wp_set_script_translations( 'otter-css', defined( 'BLOCKS_CSS_OTTER' ) ? 'otter-blocks' : 'blocks-css' );

		wp_enqueue_style(
			'otter-css',
			BLOCKS_CSS_URL . 'build/css/index.css',
			array( 'code-editor' ),
			$asset_file['version']
		);
	}

	/**
	 * Render server-side CSS
	 *
	 * @return void
	 * @since   1.0.0
	 * @access  public
	 */
	public function render_server_side_css() {
		if ( ! function_exists( 'has_blocks' ) ) {
			return;
		}

		global $post;

		$css         = '';
		$rendered_id = 0;

		if ( has_blocks( get_the_ID() ) && is_object( $post ) ) {
			$content = '';

			if (
				! defined( 'OTTER_BLOCKS_VERSION' ) &&
				get_queried_object() === null &&
				function_exists( 'wp_is_block_theme' ) &&
				wp_is_block_theme() &&
				current_theme_supports( 'block-templates' )
			) {
				global $_wp_current_template_content;

				$slugs           = array();
				$template_blocks = parse_blocks( $_wp_current_template_content );

				foreach ( $template_blocks as $template_block ) {
					if ( 'core/template-part' === $template_block['blockName'] ) {
						$slugs[] = $template_block['attrs']['slug'];
					}
				}

				$templates_parts = get_block_templates( array( 'slug__in' => $slugs ), 'wp_template_part' );

				foreach ( $templates_parts as $templates_part ) {
					if ( ! empty( $templates_part->content ) && ! empty( $templates_part->slug ) && in_array( $templates_part->slug, $slugs ) ) {
						$content .= $templates_part->content;
					}
				}

				$content .= $_wp_current_template_content;
			} elseif ( is_singular() || ! post_password_required( $post ) ) {
				$content     = $post->post_content;
				$rendered_id = $post->ID;
			}

			$blocks = parse_blocks( $content );

			if ( is_array( $blocks ) && ! empty( $blocks ) ) {
				$css = $this->cycle_through_blocks( $blocks, $post->ID );
			}
		}

		if ( ! is_singular() && $this->is_standalone() ) {
			$css .= $this->get_archive_posts_css( $rendered_id );
		}

		if ( empty( $css ) ) {
			return;
		}

		$style  = "\n" . '<style type="text/css" media="all">' . "\n";
		$style .= $css;
		$style .= "\n" . '</style>' . "\n";

		echo $style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Collect the custom CSS of the posts listed by the main query.
	 *
	 * @param int $skip_id Post already rendered from the global post.
	 *
	 * @return string
	 */
	protected function get_archive_posts_css( $skip_id = 0 ) {
		global $wp_query;

		if ( ! $wp_query instanceof \WP_Query || empty( $wp_query->posts ) ) {
			return '';
		}

		$css = '';

		foreach ( $wp_query->posts as $archive_post ) {
			$archive_post = get_post( $archive_post );

			if ( ! $archive_post || $archive_post->ID === $skip_id || post_password_required( $archive_post ) || ! has_blocks( $archive_post ) ) {
				continue;
			}

			// Per post, so one post's reusable block cannot wipe the rest.
			$css .= $this->cycle_through_blocks( parse_blocks( $archive_post->post_content ), $archive_post->ID );
		}

		return $css;
	}

	/**
	 * Whether Blocks CSS runs without Otter, which renders archive CSS itself.
	 *
	 * @return bool
	 */
	protected function is_standalone() {
		return ! defined( 'OTTER_BLOCKS_VERSION' );
	}

	/**
	 * Cycle through Blocks
	 *
	 * @param list<ParsedBlock> $inner_blocks Array of blocks.
	 * @param int               $id Post ID.
	 *
	 * @return string
	 * @since   1.0.0
	 * @access  public
	 */
	public function cycle_through_blocks( $inner_blocks, $id ) {
		return $this->collect_css_from_blocks( $inner_blocks, $id, array() );
	}

	/**
	 * Collect custom CSS while tracking the current synced-pattern chain.
	 *
	 * @param list<ParsedBlock> $inner_blocks Blocks to inspect.
	 * @param int               $id Post ID.
	 * @param array<int, bool>  $seen_refs Synced-pattern IDs in the current chain.
	 *
	 * @return string
	 */
	private function collect_css_from_blocks( $inner_blocks, $id, $seen_refs ) {
		$style = '';

		foreach ( $inner_blocks as $block ) {
			$file_name  = get_post_meta( $id, '_themeisle_gutenberg_block_stylesheet', true );
			$render_css = empty( $file_name ) || strpos( $file_name, 'post-v2' ) === false;

			if ( $render_css ) {
				$style .= $this->add_css_to_otter( $block );
			}

			if ( 'core/block' === $block['blockName'] && ! empty( $block['attrs']['ref'] ) ) {
				$reference_id = (int) $block['attrs']['ref'];

				if ( $reference_id <= 0 || isset( $seen_refs[ $reference_id ] ) ) {
					continue;
				}

				$reusable_block = get_post( $reference_id );

				if ( ! $reusable_block || 'wp_block' !== $reusable_block->post_type ) {
					continue;
				}

				if ( 'publish' !== $reusable_block->post_status || ! empty( $reusable_block->post_password ) ) {
					continue;
				}

				$blocks                          = parse_blocks( $reusable_block->post_content );
				$next_seen_refs                  = $seen_refs;
				$next_seen_refs[ $reference_id ] = true;

				$style .= $this->collect_css_from_blocks( $blocks, $reusable_block->ID, $next_seen_refs );
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$style .= $this->collect_css_from_blocks( $block['innerBlocks'], $id, $seen_refs );
			}
		}

		return $style;
	}

	/**
	 * Register custom CSS storage attributes for block validation.
	 *
	 * @return void
	 * @since   1.0.3
	 * @access  public
	 */
	public function add_attributes_to_blocks() {
		$registered_blocks = \WP_Block_Type_Registry::get_instance()->get_all_registered();

		foreach ( $registered_blocks as $block ) {
			$block->attributes['hasCustomCSS'] = array(
				'type'    => 'boolean',
				'default' => false,
			);

			$block->attributes['customCSS']         = array(
				'type'    => 'string',
				'default' => '',
			);
			$block->attributes['customCSSEncoding'] = array(
				'type' => 'string',
				'enum' => array( 'uri' ),
			);
		}
	}

	/**
	 * Append Block CSS to Otter's CSS file.
	 *
	 * @param array<string, mixed> $block Parsed block with unvalidated attributes.
	 * @param bool                 $for_stylesheet Whether CSS will pass through Otter's stylesheet compressor.
	 *
	 * @return string
	 *
	 * @since   1.1.4
	 * @access  public
	 */
	public function add_css_to_otter( $block, $for_stylesheet = false ) {
		$style = '';
		if ( isset( $block['attrs'] ) ) {
			if ( isset( $block['attrs']['hasCustomCSS'] ) && isset( $block['attrs']['customCSS'] ) ) {
				$style .= $block['attrs']['customCSS'];
			}
		}

		$encoding = isset( $block['attrs']['customCSSEncoding'] ) ? $block['attrs']['customCSSEncoding'] : '';
		$style    = 'uri' === $encoding ? rawurldecode( $style ) : html_entity_decode( $style, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$style    = str_replace( '<', '\\3c ', $style );

		if ( $for_stylesheet ) {
			// The compressor decodes HTML once more after sanitization.
			$style = str_replace( '&', '&amp;', $style );
		}

		return $style;
	}

	/**
	 * The instance method for the static class.
	 * Defines and returns the instance of the static class.
	 *
	 * @static
	 * @since 1.0.0
	 * @access public
	 * @return Blocks_CSS
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
			self::$instance->init();
		}

		return self::$instance;
	}

	/**
	 * Throw error on object clone
	 *
	 * The whole idea of the singleton design pattern is that there is a single
	 * object therefore, we don't want the object to be cloned.
	 *
	 * @access public
	 * @since 1.0.0
	 * @return void
	 */
	public function __clone() {
		// Cloning instances of the class is forbidden.
		_doing_it_wrong( __FUNCTION__, 'Cheatin&#8217; huh?', '1.0.0' );
	}

	/**
	 * Disable unserializing of the class
	 *
	 * @access public
	 * @since 1.0.0
	 * @return void
	 */
	public function __wakeup() {
		// Unserializing instances of the class is forbidden.
		_doing_it_wrong( __FUNCTION__, 'Cheatin&#8217; huh?', '1.0.0' );
	}
}
