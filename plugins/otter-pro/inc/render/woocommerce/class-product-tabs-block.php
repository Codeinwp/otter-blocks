<?php
/**
 * Product_Tabs_Block
 *
 * @package ThemeIsle\OtterPro\Render
 */

namespace ThemeIsle\OtterPro\Render\WooCommerce;

use ThemeIsle\GutenbergBlocks\Plugins\Dynamic_Content;

/**
 * Class Product_Tabs_Block
 */
class Product_Tabs_Block {

	/**
	 * Block render function for server-side.
	 *
	 * This method will pe passed to the render_callback parameter and it will output
	 * the server side output of the block.
	 *
	 * @param BlockAttributes $attributes Block attrs.
	 * @return string|false|void Nothing when WooCommerce or the global product is missing.
	 */
	public function render( $attributes ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		global $product;

		if ( ! $product ) {
			return;
		}

		add_filter(
			'woocommerce_product_tabs',
			function ( $tabs ) {
				unset( $tabs['description'] );
				return $tabs;
			} 
		);

		// Reviews, and the review form filled from the commenter cookie, print visitor text.
		$visitor_text = array( 'get_comment_text', 'get_comment_author', 'comment_form_field_author', 'comment_form_field_email', 'comment_form_logged_in' );
		$escape       = array( Dynamic_Content::instance(), 'escape_resolved_value' );
		foreach ( $visitor_text as $hook ) {
			add_filter( $hook, $escape );
		}

		ob_start();
		woocommerce_output_product_data_tabs();
		$output = ob_get_clean();

		foreach ( $visitor_text as $hook ) {
			remove_filter( $hook, $escape );
		}

		return $output;
	}
}
