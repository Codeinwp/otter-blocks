<?php
/**
 * Slider Block.
 *
 * @package ThemeIsle\GutenbergBlocks\Render\AMP
 */

namespace ThemeIsle\GutenbergBlocks\Render\AMP;

use DOMDocument;

/**
 * Class Slider_Block
 */
class Slider_Block {
	/**
	 * The main instance var.
	 *
	 * @var Slider_Block|null
	 */
	public static $instance = null;

	/**
	 * Initialize the class
	 *
	 * @return void
	 */
	public function init() {
		add_filter( 'render_block', array( $this, 'render_blocks' ), 10, 2 );
	}

	/**
	 * Block render function for server-side.
	 *
	 * @param string $block_content Blocks content; the render_block filter passes the rendered HTML string.
	 * @param array  $block Blocks data.
	 * @phpstan-param ParsedBlock $block
	 * @return string
	 */
	public function render_blocks( $block_content, $block ) {
		if ( 'themeisle-blocks/slider' === $block['blockName'] && did_action( 'parse_request' ) && function_exists( 'amp_is_request' ) && amp_is_request() ) {
			$use_errors = libxml_use_internal_errors( true );
			$dom        = new DOMDocument();
			$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $block['innerHTML'] );
			libxml_clear_errors();
			libxml_use_internal_errors( $use_errors );

			$images        = $dom->getElementsByTagName( 'figure' );
			$block_content = '<amp-carousel id="' . esc_attr( $block['attrs']['id'] ) . '" class="wp-block-themeisle-blocks-slider" width="400" height="300" layout="responsive" type="slides" autoplay delay="2000">';

			foreach ( $images as $image ) {
				$block_content .= $dom->saveHTML( $image );
			}

			$block_content .= '</amp-carousel>';

			return $block_content;
		}

		return $block_content;
	}

	/**
	 * The instance method for the static class.
	 * Defines and returns the instance of the static class.
	 *
	 * @static
	 * @since 1.7.1
	 * @access public
	 * @return Slider_Block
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
	 * @since 1.7.1
	 * @return void
	 */
	public function __clone() {
		// Cloning instances of the class is forbidden.
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Cheatin&#8217; huh?', 'otter-blocks' ), '1.0.0' );
	}

	/**
	 * Disable unserializing of the class
	 *
	 * @access public
	 * @since 1.7.1
	 * @return void
	 */
	public function __wakeup() {
		// Unserializing instances of the class is forbidden.
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Cheatin&#8217; huh?', 'otter-blocks' ), '1.0.0' );
	}
}
