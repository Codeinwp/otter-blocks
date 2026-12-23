<?php
/**
 * Product_Short_Description_Block
 *
 * @package ThemeIsle\OtterPro\Render
 */

namespace ThemeIsle\OtterPro\Render\WooCommerce;

/**
 * Class Product_Short_Description_Block
 */
class Product_Short_Description_Block {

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

		ob_start();
		woocommerce_template_single_excerpt();
		$output = ob_get_clean();
		return $output;
	}
}
