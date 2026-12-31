<?php
/**
 * Output-escaping regression tests for block render callbacks.
 *
 * @package gutenberg-blocks
 */

use ThemeIsle\GutenbergBlocks\Plugins\Dynamic_Content;
use ThemeIsle\GutenbergBlocks\Render\Plugin_Card_Block;
use ThemeIsle\OtterPro\Render\Review_Comparison_Block;
use ThemeIsle\OtterPro\Render\Form_Stripe_Block;
use ThemeIsle\OtterPro\Render\Modal_Block;

/**
 * Render escaping test case.
 */
class Test_Render_Escaping extends WP_UnitTestCase {

	/**
	 * Provide a block-render context so get_block_wrapper_attributes() works when
	 * render callbacks are invoked directly.
	 */
	public function set_up() {
		parent::set_up();
		\WP_Block_Supports::$block_to_render = array(
			'blockName' => '',
			'attrs'     => array(),
		);
	}

	/**
	 * Tear down the test.
	 */
	public function tear_down() {
		\WP_Block_Supports::$block_to_render = null;
		parent::tear_down();
	}

	/**
	 * Review comparison must escape values pulled from the referenced review block.
	 */
	public function test_review_comparison_escapes_referenced_block_attributes() {
		$block_markup = '<!-- wp:themeisle-blocks/review {"id":"aaaaaaaabbbb1234","title":"<script>alert(1)</script>","price":"9.99","description":"<img src=x onerror=alert(2)>","features":[{"title":"<script>alert(3)</script>","rating":8}]} /-->';

		// Store the block markup raw (bypass save-time kses) so the test exercises the
		// render-layer escaping, not WordPress's save-time sanitization.
		kses_remove_filters();
		$post_id = $this->factory()->post->create(
			array(
				'post_content' => $block_markup,
				'post_status'  => 'publish',
			)
		);
		kses_init_filters();

		$html = ( new Review_Comparison_Block() )->render(
			array( 'reviews' => array( $post_id . '-bbbb1234' ) )
		);

		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
		$this->assertStringNotContainsString( '<script>alert(3)</script>', $html );
		$this->assertStringNotContainsString( 'onerror=', $html );
	}

	/**
	 * Referenced reviews retain authored markers before product data is merged.
	 */
	public function test_review_comparison_resolves_referenced_authored_markers(): void {
		update_option( 'blogname', 'Comparison site' );
		$tag        = '{otterDynamic?type=siteTitle}';
		$attributes = array(
			'id'          => 'aaaaaaaabbbb1234',
			'title'       => $tag,
			'description' => $tag,
			'features'    => array( array( 'title' => $tag, 'rating' => 8 ) ),
			'links'       => array( array( 'label' => $tag, 'href' => '#otterDynamicLink?type=siteURL' ) ),
		);
		$post_id = $this->factory()->post->create(
			array(
				'post_content' => '<!-- wp:themeisle-blocks/review ' . wp_json_encode( $attributes ) . ' /-->',
				'post_status'  => 'publish',
			)
		);
		$html   = ( new Review_Comparison_Block() )->render( array( 'reviews' => array( $post_id . '-bbbb1234' ) ) );
		$group  = parse_blocks( '<!-- wp:group /-->' )[0];
		$output = apply_filters( 'render_block', $html, $group, new WP_Block( $group ) );

		$this->assertSame( 4, substr_count( wp_strip_all_tags( $output ), 'Comparison site' ), $output );
		$this->assertStringContainsString( 'href="' . esc_url( home_url() ) . '"', $output );
		$this->assertStringNotContainsString( 'otterauthored', $output );
		$this->assertStringNotContainsString( 'otterDynamic', $output );
	}

	/**
	 * KSES must retain both authored Dynamic Value element types.
	 */
	public function test_review_comparison_preserves_dynamic_elements(): void {
		update_option( 'blogname', 'Rich comparison site' );
		$attributes = array(
			'id' => 'aaaaaaaabbbb1234',
			'title' => 'Review',
			'description' => '<o-dynamic data-type="siteTitle">Fallback</o-dynamic> <o-dynamic-link data-type="siteURL">Visit</o-dynamic-link>',
		);
		$post_id = $this->factory()->post->create( array( 'post_content' => wp_slash( '<!-- wp:themeisle-blocks/review ' . serialize_block_attributes( $attributes ) . ' /-->' ), 'post_status' => 'publish' ) );
		$html = ( new Review_Comparison_Block() )->render( array( 'reviews' => array( $post_id . '-bbbb1234' ) ) );
		$group = parse_blocks( '<!-- wp:group /-->' )[0];
		$output = apply_filters( 'render_block', $html, $group, new WP_Block( $group ) );

		$this->assertStringContainsString( 'Rich comparison site', $output );
		$this->assertStringNotContainsString( 'Fallback', $output );
		$this->assertStringNotContainsString( 'otterauthored', $output );
		$this->assertStringNotContainsString( 'o-dynamic', $output );
		$this->assertStringContainsString( 'href="' . esc_url( home_url() ) . '"', $output );
	}

	/**
	 * Marking must neither bypass KSES attribute checks nor grant tags to another context.
	 */
	public function test_marked_dynamic_elements_follow_kses_policy(): void {
		$dynamic = Dynamic_Content::instance();
		$block = $dynamic->register_authored_block(
			array( 'attrs' => array( 'description' => '<o-dynamic data-type="siteTitle" onclick="alert(1)">Value</o-dynamic><o-dynamic-link data-type="siteURL" href="javascript:alert(1)">Link</o-dynamic-link>' ) )
		);
		$marked = $block['attrs']['description'];
		$restored = $dynamic->restore_authored_markers( wp_kses_post( $marked ) );
		$this->assertStringContainsString( '<o-dynamic data-type="siteTitle">Value</o-dynamic>', $restored );
		$this->assertStringContainsString( '<o-dynamic-link data-type="siteURL">Link</o-dynamic-link>', $restored );
		$this->assertStringNotContainsString( 'onclick', $restored );
		$this->assertStringNotContainsString( 'javascript:', $restored );
		$this->assertSame( 'ValueLink', wp_kses( $marked, array() ) );
		$deny = static function ( $tags ) {
			unset( $tags['o-dynamic'], $tags['o-dynamic-link'] );
			return $tags;
		};
		add_filter( 'wp_kses_allowed_html', $deny, 100 );
		try {
			$this->assertSame( 'ValueLink', wp_kses_post( $marked ) );
		} finally {
			remove_filter( 'wp_kses_allowed_html', $deny, 100 );
		}
	}

	/**
	 * Playlist artwork and metadata leave the renderer through state rather than markup.
	 */
	public function test_playlist_state_restores_authored_attributes(): void {
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'core/playlist' ) ) {
			$this->markTestSkipped( 'The Playlist block requires WordPress 7.1.' );
		}
		$image = get_rest_url( null, 'otter/v1/dynamic/' );
		$image .= ( false === strpos( $image, '?' ) ? '?' : '&' ) . 'type=featuredImage';
		$track = array(
			'id' => 1,
			'title' => '{otterDynamic?type=siteTitle}',
			'artist' => 'Artist otterDynamicLink',
			'album' => 'Album',
			'image' => $image,
			'imageAlt' => '{otterDynamic?type=siteTitle}',
			'src' => 'https://example.org/track.mp3',
		);
		do_blocks( '<!-- wp:playlist --><figure class="wp-block-playlist">'
			. '<!-- wp:playlist-track ' . wp_json_encode( $track ) . ' --><div class="wp-block-playlist-track"></div><!-- /wp:playlist-track -->'
			. '</figure><!-- /wp:playlist -->' );
		$state = wp_interactivity_state( 'core/playlist' );
		$playlists = $state['playlists'];
		$playlist = end( $playlists );
		$saved = $playlist['tracks']['track-0'];

		$this->assertSame( esc_url( $image ), $saved['image'] );
		$this->assertSame( $track['title'], $saved['title'] );
		$this->assertSame( $track['artist'], $saved['artist'] );
		$this->assertSame( $track['imageAlt'], $saved['imageAlt'] );
		$data = apply_filters( 'script_module_data_@wordpress/interactivity', array() );
		$this->assertStringNotContainsString( 'otterauthored', wp_json_encode( $data ) );
	}

	/**
	 * Tabs must share identifiers across state, context and markup.
	 */
	public function test_tabs_state_restores_authored_keys_and_values(): void {
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'core/tabs' ) ) {
			$this->markTestSkipped( 'The Tabs block requires WordPress 7.1.' );
		}
		$id = 'tabs-otterDynamicLink';
		$panel = 'panel-otterDynamicLink';
		$output = do_blocks( '<!-- wp:tabs {"anchor":"' . $id . '"} --><div class="wp-block-tabs" id="' . $id . '">'
			. '<!-- wp:tab-panels --><div class="wp-block-tab-panels">'
			. '<!-- wp:tab-panel {"anchor":"' . $panel . '"} --><div class="wp-block-tab-panel" id="' . $panel . '">Panel</div><!-- /wp:tab-panel -->'
			. '</div><!-- /wp:tab-panels --></div><!-- /wp:tabs -->' );
		$state = wp_interactivity_state( 'core/tabs' );
		$this->assertArrayHasKey( $id, $state );
		$this->assertSame( array( $panel ), $state[ $id ] );
		$processor = new WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag( array( 'class_name' => 'wp-block-tabs' ) ) );
		$context = json_decode( $processor->get_attribute( 'data-wp-context' ), true );
		$this->assertSame( $id, $context['tabsId'] );
		$this->assertTrue( $processor->next_tag( array( 'class_name' => 'wp-block-tab-panel' ) ) );
		$this->assertSame( $state[ $id ][0], $processor->get_attribute( 'id' ) );
		$data = apply_filters( 'script_module_data_@wordpress/interactivity', array() );
		$this->assertSame( array( $panel ), $data['state']['core/tabs'][ $id ] );
		$this->assertStringNotContainsString( 'otterauthored', wp_json_encode( $data ) );
	}

	/**
	 * Product image alt text, set or empty so the comparison falls back to the product name.
	 *
	 * @return array<string, array{0: bool}>
	 */
	public function product_image_alts(): array {
		return array(
			'image alt'      => array( true ),
			'title fallback' => array( false ),
		);
	}

	/**
	 * @dataProvider product_image_alts
	 */
	public function test_review_comparison_keeps_product_markers_literal( bool $has_alt ): void {
		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$tag   = '{otterDynamic?type=loggedInUserEmail}';
		$link  = 'https://example.org/buy#otterDynamicLink?type=siteURL';
		$image = $this->factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		if ( $has_alt ) {
			update_post_meta( $image, '_wp_attachment_image_alt', $tag );
		}

		$product = new WC_Product_External();
		$product->set_name( $tag );
		$product->set_short_description( $tag );
		$product->set_regular_price( '10' );
		$product->set_product_url( $link );
		$product->set_image_id( $image );
		$product_id = $product->save();

		$post_id = $this->factory()->post->create(
			array(
				'post_content' => '<!-- wp:themeisle-blocks/review {"id":"aaaaaaaabbbb1234","product":' . $product_id . '} /-->',
				'post_status'  => 'publish',
			)
		);

		$html = ( new Review_Comparison_Block() )->render( array( 'reviews' => array( $post_id . '-bbbb1234' ) ) );

		$group  = parse_blocks( '<!-- wp:group /-->' )[0];
		$output = apply_filters( 'render_block', '<div>' . $html . '</div>', $group, new WP_Block( $group ) );

		$processor = new WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag( 'img' ), $output );
		$this->assertSame( $tag, $processor->get_attribute( 'alt' ) );
		$this->assertStringNotContainsString( 'viewer@example.org', $output );
		$this->assertSame( 2, substr_count( html_entity_decode( wp_strip_all_tags( $output ), ENT_QUOTES ), $tag ), $output );
		$this->assertStringContainsString( 'buy#otterDynamicLink?type=siteURL', html_entity_decode( $output, ENT_QUOTES ), $output );
	}

	/**
	 * Otter Pro renderers that print WooCommerce product fields.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function woo_product_renderers(): array {
		return array(
			'review'            => array( 'review' ),
			'short description' => array( 'short-description' ),
			'product meta'      => array( 'meta' ),
		);
	}

	/**
	 * @dataProvider woo_product_renderers
	 */
	public function test_woo_product_field_markers_stay_literal( string $renderer ): void {
		global $post, $product;

		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$tag  = '{otterDynamic?type=loggedInUserEmail}';
		$item = new WC_Product_Simple();
		$item->set_name( $tag );
		$item->set_short_description( $tag );
		$item->set_sku( $tag );
		$item->set_regular_price( '10' );
		$product_id = $item->save();

		$post    = get_post( $product_id );
		$product = wc_get_product( $product_id );
		setup_postdata( $post );

		if ( 'review' === $renderer ) {
			// The Review block applies this filter only when the Pro plugin constant is defined.
			$attributes = ( new \ThemeIsle\OtterPro\Plugins\Review_Woo_Integration() )->apply_woo_data(
				array(
					'id'       => 'wp-block-themeisle-blocks-review-marker',
					'product'  => $product_id,
					'features' => array(
						array(
							'title'  => 'Quality',
							'rating' => 8,
						),
					),
				)
			);

			$html     = ( new \ThemeIsle\GutenbergBlocks\Render\Review_Block() )->render( $attributes );
			$expected = 2;
		} elseif ( 'short-description' === $renderer ) {
			$html     = ( new \ThemeIsle\OtterPro\Render\WooCommerce\Product_Short_Description_Block() )->render( array() );
			$expected = 1;
		} else {
			$html     = ( new \ThemeIsle\OtterPro\Render\WooCommerce\Product_Meta_Block() )->render( array() );
			$expected = 1;
		}

		$group  = parse_blocks( '<!-- wp:group /-->' )[0];
		$output = apply_filters( 'render_block', '<div>' . $html . '</div>', $group, new WP_Block( $group ) );

		wp_reset_postdata();

		$this->assertStringNotContainsString( 'viewer@example.org', $output );
		$this->assertSame( $expected, substr_count( html_entity_decode( wp_strip_all_tags( $output ), ENT_QUOTES ), $tag ), $output );
	}

	/**
	 * Otter WooCommerce outputs that print product attributes, variation options or image data.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function woo_block_outputs(): array {
		return array(
			'product tabs attributes'     => array( 'product-tabs' ),
			'add to cart variation'       => array( 'product-add-to-cart' ),
			'product images caption, alt' => array( 'product-images' ),
			'review image alt'            => array( 'review' ),
		);
	}

	/**
	 * @dataProvider woo_block_outputs
	 */
	public function test_woo_block_output_markers_stay_literal( string $block_name ): void {
		global $post, $product;

		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$tag   = '{otterDynamic?type=loggedInUserEmail}';
		$image = $this->factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_post_meta( $image, '_wp_attachment_image_alt', $tag );
		wp_update_post(
			array(
				'ID'           => $image,
				'post_excerpt' => $tag,
			)
		);

		$attribute = new WC_Product_Attribute();
		$attribute->set_name( $tag );
		$attribute->set_options( array( $tag, 'Blue' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );

		$item = new WC_Product_Variable();
		$item->set_name( 'Shirt' );
		$item->set_image_id( $image );
		$item->set_attributes( array( $attribute ) );
		$product_id = $item->save();

		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $product_id );
		$variation->set_attributes( array( sanitize_title( $tag ) => 'Blue' ) );
		$variation->set_regular_price( '10' );
		$variation->save();
		WC_Product_Variable::sync( $product_id );

		$post    = get_post( $product_id );
		$product = wc_get_product( $product_id );
		setup_postdata( $post );

		$block = array(
			'blockName'    => 'themeisle-blocks/' . $block_name,
			'attrs'        => array(),
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);

		if ( 'review' === $block_name ) {
			$block['attrs'] = array(
				'id'       => 'wp-block-themeisle-blocks-review-marker',
				'product'  => $product_id,
				'features' => array(
					array(
						'title'  => 'Quality',
						'rating' => 8,
					),
				),
			);

			// The Review block applies this filter only when the Pro plugin constant is defined.
			$html = ( new \ThemeIsle\GutenbergBlocks\Render\Review_Block() )->render( ( new \ThemeIsle\OtterPro\Plugins\Review_Woo_Integration() )->apply_woo_data( $block['attrs'] ) );
		} else {
			$classes = array(
				'product-tabs'        => \ThemeIsle\OtterPro\Render\WooCommerce\Product_Tabs_Block::class,
				'product-add-to-cart' => \ThemeIsle\OtterPro\Render\WooCommerce\Product_Add_To_Cart_Block::class,
				'product-images'      => \ThemeIsle\OtterPro\Render\WooCommerce\Product_Images_Block::class,
			);
			$html    = ( new $classes[ $block_name ]() )->render( array() );
		}

		// The block's own render pass, then its parent's.
		$html   = apply_filters( 'render_block', $html, $block, new WP_Block( $block ) );
		$group  = parse_blocks( '<!-- wp:group /-->' )[0];
		$output = apply_filters( 'render_block', '<div>' . $html . '</div>', $group, new WP_Block( $group ) );

		wp_reset_postdata();

		$this->assertStringContainsString( $tag, html_entity_decode( $output, ENT_QUOTES ), $output );
		$this->assertStringNotContainsString( 'viewer@example.org', $output );
	}

	/**
	 * Review text and the commenter cookie come from visitors, so they must not run as shortcodes.
	 */
	public function test_product_tabs_keep_visitor_shortcodes_literal(): void {
		global $post, $product, $wp_query;

		$item = new WC_Product_Simple();
		$item->set_name( 'Shirt' );
		$item->set_reviews_allowed( true );
		$product_id = $item->save();
		self::factory()->comment->create(
			array(
				'comment_post_ID'  => $product_id,
				'comment_type'     => 'review',
				'comment_author'   => '[otter_probe id=author]',
				'comment_content'  => '[otter_probe id=text]',
				'comment_approved' => 1,
			)
		);
		update_option( 'woocommerce_enable_reviews', 'yes' );
		wp_set_current_user( 0 );
		add_filter(
			'wp_get_current_commenter',
			function () {
				return array(
					'comment_author'       => '[otter_probe id=cookie]',
					'comment_author_email' => '[otter_probe id=email]',
					'comment_author_url'   => '',
				);
			}
		);

		$this->go_to( get_permalink( $product_id ) );
		$post    = get_post( $product_id );
		$product = wc_get_product( $product_id );
		setup_postdata( $post );

		add_shortcode(
			'otter_probe',
			function () {
				return 'PROBE-RAN';
			}
		);
		$output = do_shortcode( ( new \ThemeIsle\OtterPro\Render\WooCommerce\Product_Tabs_Block() )->render( array() ) );
		remove_shortcode( 'otter_probe' );
		wp_reset_postdata();

		$this->assertStringNotContainsString( 'PROBE-RAN', $output );
		foreach ( array( 'author', 'text', 'cookie', 'email' ) as $source ) {
			$this->assertStringContainsString( '[otter_probe id=' . $source . ']', html_entity_decode( $output ), $output );
		}
		$this->assertStringContainsString( '[a]', apply_filters( 'get_comment_text', '[a]', null, array() ), 'Other comment output is unchanged.' );
	}

	/**
	 * Add to Cart Button labels: none, so the product text shows, or the author's own.
	 *
	 * @return array<string, array{0: array<string, string>}>
	 */
	public function add_to_cart_button_labels(): array {
		return array(
			'product text' => array( array() ),
			'block label'  => array( array( 'label' => 'Buy now' ) ),
		);
	}

	/**
	 * @dataProvider add_to_cart_button_labels
	 *
	 * @param array<string, string> $label Block label attribute.
	 */
	public function test_add_to_cart_button_product_markers_stay_literal( array $label ): void {
		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$tag  = '{otterDynamic?type=loggedInUserEmail}';
		$link = 'https://example.org/buy#otterDynamicLink?type=siteURL';
		$item = new WC_Product_External();
		$item->set_name( 'Lamp' );
		$item->set_button_text( $tag );
		$item->set_product_url( $link );
		$item->set_regular_price( '10' );
		$product_id = $item->save();

		$block = array(
			'blockName'    => 'themeisle-blocks/add-to-cart-button',
			'attrs'        => array( 'product' => $product_id ) + $label,
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);
		$html  = ( new \ThemeIsle\OtterPro\Render\Add_To_Cart_Button_Block() )->render( $block['attrs'] );

		// The block's own render pass, then its parent's.
		$html   = apply_filters( 'render_block', $html, $block, new WP_Block( $block ) );
		$group  = parse_blocks( '<!-- wp:group /-->' )[0];
		$output = apply_filters( 'render_block', '<div>' . $html . '</div>', $group, new WP_Block( $group ) );

		$processor = new WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag( 'a' ), $output );
		$this->assertSame( $tag, $processor->get_attribute( 'aria-label' ) );
		$this->assertSame( $link, $processor->get_attribute( 'href' ) );
		$this->assertStringNotContainsString( 'viewer@example.org', $output );
		$this->assertSame( isset( $label['label'] ) ? 'Buy now' : $tag, html_entity_decode( wp_strip_all_tags( $output ), ENT_QUOTES ) );
	}

	/**
	 * Blocks that print a Stripe product, with a marker or an empty description.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public function stripe_product_blocks(): array {
		return array(
			'stripe checkout'                    => array( 'stripe-checkout', true ),
			'stripe field'                       => array( 'form-stripe-field', true ),
			'stripe checkout, empty description' => array( 'stripe-checkout', false ),
			'stripe field, empty description'    => array( 'form-stripe-field', false ),
		);
	}

	/**
	 * @dataProvider stripe_product_blocks
	 */
	public function test_stripe_product_markers_stay_literal( string $block_name, bool $has_description ): void {
		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		if ( ! defined( 'OTTER_PRO_BASEFILE' ) ) {
			require_once dirname( __DIR__ ) . '/plugins/otter-pro/otter-pro.php';
		}

		$tag         = '{otterDynamic?type=loggedInUserEmail}';
		$description = $has_description ? $tag : '';
		$image       = get_rest_url( null, 'otter/v1' ) . '/dynamic/?type=loggedInUser';
		$license     = str_replace( '-', '_', strtolower( trim( basename( dirname( OTTER_PRO_BASEFILE ) ) ) ) ) . '_license_data';
		$api_key = get_option( 'themeisle_stripe_api_key' );
		update_option( 'themeisle_stripe_api_key', 'sk_test' );
		update_option( $license, (object) array( 'license' => 'valid' ) );
		\Stripe\ApiRequestor::setHttpClient(
			new class( $tag, $description, $image ) extends \ThemeIsle\GutenbergBlocks\Tests\StripeHttpClientMock {
				/**
				 * Product name, description and image URL.
				 *
				 * @var array{0: string, 1: string, 2: string}
				 */
				private $product;

				public function __construct( string $name, string $description, string $image ) {
					$this->product = array( $name, $description, $image );
				}

				public function request( $method, $absUrl, $headers, $params, $hasFile ) {
					if ( preg_match( '#^/v1/products/\w+$#', (string) wp_parse_url( $absUrl, PHP_URL_PATH ) ) ) {
						$product = array(
							'id'          => 'prod_1',
							'object'      => 'product',
							'name'        => $this->product[0],
							'description' => $this->product[1],
							'images'      => array( $this->product[2] ),
						);

						return array( wp_json_encode( $product ), 200, null );
					}

					return parent::request( $method, $absUrl, $headers, $params, $hasFile );
				}
			}
		);

		try {
			$block = array(
				'blockName'    => 'themeisle-blocks/' . $block_name,
				'attrs'        => array(
					'id'      => 'wp-block-themeisle-blocks-stripe-marker',
					'product' => 'prod_1',
					'price'   => 'price_1',
				),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			);
			$html  = 'stripe-checkout' === $block_name
				? ( new \ThemeIsle\GutenbergBlocks\Render\Stripe_Checkout_Block() )->render( $block['attrs'] )
				: ( new Form_Stripe_Block() )->render( $block['attrs'] );

			// The block's own render pass, then its parent's.
			$html   = apply_filters( 'render_block', $html, $block, new WP_Block( $block ) );
			$group  = parse_blocks( '<!-- wp:group /-->' )[0];
			$output = apply_filters( 'render_block', '<div>' . $html . '</div>', $group, new WP_Block( $group ) );
		} finally {
			\Stripe\ApiRequestor::setHttpClient( \Stripe\HttpClient\CurlClient::instance() );
			delete_option( $license );
			update_option( 'themeisle_stripe_api_key', $api_key );
		}

		$processor = new WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag( 'img' ), $output );
		$this->assertSame( $image, $processor->get_attribute( 'src' ) );
		$this->assertSame( 'stripe-checkout' === $block_name ? $tag : $description, $processor->get_attribute( 'alt' ) );
		$this->assertStringNotContainsString( 'viewer@example.org', $output );
		$this->assertStringContainsString( '<h3>' . esc_html( Dynamic_Content::instance()->escape_comment_magic_tags( $tag ) ) . '</h3>', $output );
	}

	/**
	 * The plugin card must escape the author field from the wordpress.org API.
	 */
	public function test_plugin_card_escapes_author() {
		$slug = 'otter-blocks';

		$results               = new stdClass();
		$results->name         = 'Otter';
		$results->author       = '<script>alert(1)</script>';
		$results->version      = '1.0';
		$results->rating       = 90;
		$results->num_ratings  = 10;
		$results->active_installs = 1000;
		$results->requires     = '6.0';
		$results->tested       = '6.4';
		$results->homepage     = 'https://example.com';
		$results->download_link = 'https://example.com/plugin.zip';
		$results->short_description = 'A plugin.';
		$results->icons        = array( 'default' => 'https://example.com/icon.png' );

		set_transient( 'otter_plugin_card_' . sanitize_key( $slug ), $results, HOUR_IN_SECONDS );

		$html = ( new Plugin_Card_Block() )->render( array( 'slug' => $slug ) );

		delete_transient( 'otter_plugin_card_' . sanitize_key( $slug ) );

		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
	}

	/**
	 * Plugin Card text written by the plugin's author keeps dynamic markers literal.
	 */
	public function test_plugin_card_keeps_api_markers_literal(): void {
		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$slug = 'otter-blocks';
		$tag  = '{otterDynamic?type=loggedInUserEmail}';

		$results                    = new stdClass();
		$results->name              = $tag;
		$results->author            = '<a href="https://profiles.wordpress.org/otter/">' . $tag . '</a>';
		$results->version           = '1.0';
		$results->rating            = 90;
		$results->num_ratings       = 10;
		$results->active_installs   = 1000;
		$results->requires          = '6.0';
		$results->tested            = '6.4';
		$results->homepage          = 'https://example.com';
		$results->download_link     = 'https://example.com/plugin.zip';
		$results->short_description = $tag;
		$results->icons             = array( 'default' => 'https://example.com/icon.png' );

		set_transient( 'otter_plugin_card_' . sanitize_key( $slug ), $results, HOUR_IN_SECONDS );

		$block = array(
			'blockName'    => 'themeisle-blocks/plugin-cards',
			'attrs'        => array( 'slug' => $slug ),
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);
		$html  = ( new Plugin_Card_Block() )->render( $block['attrs'] );

		delete_transient( 'otter_plugin_card_' . sanitize_key( $slug ) );

		// The block's own render pass, then its parent's.
		$html   = apply_filters( 'render_block', $html, $block, new WP_Block( $block ) );
		$group  = parse_blocks( '<!-- wp:group /-->' )[0];
		$output = apply_filters( 'render_block', '<div>' . $html . '</div>', $group, new WP_Block( $group ) );

		$processor = new WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag( 'img' ), $output );
		$this->assertSame( $tag, $processor->get_attribute( 'alt' ) );
		$this->assertStringNotContainsString( 'viewer@example.org', $output );
		$this->assertSame( 3, substr_count( html_entity_decode( wp_strip_all_tags( $output ), ENT_QUOTES ), $tag ), $output );
	}

	/**
	 * Feed renderers: the RSS block and an RSS widget in a Legacy Widget block, standalone or nested.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public function feed_renderers(): array {
		return array(
			'rss block'              => array( 'core/rss', false ),
			'rss block in group'     => array( 'core/rss', true ),
			'rss legacy widget'      => array( 'core/legacy-widget', false ),
			'rss widget in group'    => array( 'core/legacy-widget', true ),
		);
	}

	/**
	 * @dataProvider feed_renderers
	 */
	public function test_feed_text_markers_stay_literal( string $block_name, bool $nested ): void {
		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$tag  = '{otterDynamic?type=loggedInUserEmail}';
		$feed = 'https://feed.example/' . wp_generate_password( 8, false ) . '.xml';
		$xml  = '<?xml version="1.0"?><rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel><title>Feed</title><link>https://feed.example/</link><description>Feed</description>'
			. '<item><title>' . $tag . '</title><link>https://feed.example/1</link><description>' . $tag . '</description><dc:creator>' . $tag . '</dc:creator></item>'
			. '</channel></rss>';
		$stub = static function ( $response, array $args, string $url ) use ( $feed, $xml ) {
			if ( $url !== $feed ) {
				return $response;
			}

			return array(
				'headers'  => array( 'content-type' => 'application/rss+xml' ),
				'body'     => $xml,
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $stub, 10, 3 );

		$instance = serialize(
			array(
				'title'        => 'News',
				'url'          => $feed,
				'items'        => 5,
				'show_summary' => 1,
				'show_author'  => 1,
			)
		);
		$attrs    = 'core/rss' === $block_name
			? array(
				'feedURL'        => $feed,
				'displayExcerpt' => true,
				'displayAuthor'  => true,
			)
			: array(
				'idBase'   => 'rss',
				'instance' => array(
					'encoded' => base64_encode( $instance ),
					'hash'    => wp_hash( $instance ),
				),
			);
		$block = array(
			'blockName'    => $block_name,
			'attrs'        => $attrs,
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);
		if ( $nested ) {
			$block = array(
				'blockName'    => 'core/group',
				'attrs'        => array(),
				'innerBlocks'  => array( $block ),
				'innerHTML'    => '<div class="wp-block-group"></div>',
				'innerContent' => array( '<div class="wp-block-group">', null, '</div>' ),
			);
		}

		$output = render_block( $block );

		$this->assertStringContainsString( 'https://feed.example/1', $output );
		$this->assertStringNotContainsString( 'viewer@example.org', $output );
		$this->assertSame( 3, substr_count( html_entity_decode( wp_strip_all_tags( $output ), ENT_QUOTES ), $tag ), $output );
	}

	/**
	 * Page List renders: standalone, in Navigation inner blocks, and in a saved Navigation menu.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function page_list_renders(): array {
		return array(
			'standalone'      => array( 'standalone' ),
			'navigation'      => array( 'navigation' ),
			'navigation menu' => array( 'navigation menu' ),
		);
	}

	/**
	 * @dataProvider page_list_renders
	 */
	public function test_page_list_title_markers_stay_literal( string $render ): void {
		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$tag    = '{otterDynamic?type=loggedInUserEmail}';
		$parent = $this->factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => $tag,
			)
		);
		$this->factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Child',
				'post_parent' => $parent,
			)
		);

		$page_list = '<!-- wp:page-list /-->';
		if ( 'standalone' === $render ) {
			$markup = $page_list;
		} elseif ( 'navigation' === $render ) {
			$markup = '<!-- wp:navigation -->' . $page_list . '<!-- /wp:navigation -->';
		} else {
			$menu   = $this->factory()->post->create(
				array(
					'post_type'    => 'wp_navigation',
					'post_status'  => 'publish',
					'post_content' => $page_list,
				)
			);
			$markup = '<!-- wp:navigation {"ref":' . $menu . '} /-->';
		}

		$output = do_blocks( $markup );

		$this->assertStringContainsString( 'Child', $output );
		$this->assertStringNotContainsString( 'viewer@example.org', $output );
		$this->assertStringContainsString( $tag, html_entity_decode( wp_strip_all_tags( $output ), ENT_QUOTES ), $output );
	}

	/**
	 * A block printing data beside an authored marker, rendered from content or directly.
	 *
	 * @return array<string, array{0: bool, 1: string, 2: string}>
	 */
	public function authored_and_data_markers(): array {
		return array(
			'rendered from content'           => array( true, '{otterDynamic?type=siteTitle}', 'Test Blog' ),
			'rendered directly'               => array( false, '{otterDynamic?type=siteTitle}', 'Test Blog' ),
			'equal markers from content'      => array( true, '{otterDynamic?type=loggedInUserEmail}', 'viewer@example.org' ),
			'equal markers rendered directly' => array( false, '{otterDynamic?type=loggedInUserEmail}', 'viewer@example.org' ),
		);
	}

	/**
	 * @dataProvider authored_and_data_markers
	 */
	public function test_only_authored_markers_resolve_beside_printed_data( bool $from_content, string $authored, string $resolved ): void {
		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$data = '{otterDynamic?type=loggedInUserEmail}';
		register_block_type(
			'otter-test/marker-echo',
			array(
				'attributes'      => array( 'text' => array( 'type' => 'string' ), 'element' => array( 'type' => 'string' ) ),
				'render_callback' => static function ( array $attributes ) use ( $data ): string {
					return '<p data-authored="' . esc_attr( $attributes['text'] ) . '" data-element="' . esc_attr( $attributes['element'] ) . '">' . esc_html( $data ) . '</p>';
				},
			)
		);

		try {
			$markup = '<!-- wp:otter-test/marker-echo ' . wp_json_encode( array( 'text' => $authored, 'element' => '<o-dynamic data-type="siteTitle">Site</o-dynamic>' ) ) . ' /-->';
			$output = $from_content ? do_blocks( $markup ) : ( new WP_Block( parse_blocks( $markup )[0] ) )->render();
		} finally {
			unregister_block_type( 'otter-test/marker-echo' );
		}

		$processor = new WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag( 'p' ), $output );
		$this->assertSame( $resolved, $processor->get_attribute( 'data-authored' ) );
		$this->assertSame( '<o-dynamic data-type="siteTitle">Site</o-dynamic>', $processor->get_attribute( 'data-element' ) );
		$this->assertSame( $data, html_entity_decode( wp_strip_all_tags( $output ), ENT_QUOTES ) );
	}

	/**
	 * Markers in classic (freeform) content: a Magic Tag and a dynamic element.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function freeform_markers(): array {
		return array(
			'magic tag'       => array( '<p>{otterDynamic?type=siteTitle}</p>' ),
			'dynamic element' => array( '<p><o-dynamic data-type="siteTitle">Site</o-dynamic></p>' ),
		);
	}

	/**
	 * @dataProvider freeform_markers
	 */
	public function test_freeform_content_markers_still_resolve( string $content ): void {
		$output = do_blocks( $content );

		$this->assertSame( '<p>Test Blog</p>', $output );
	}

	public function test_dynamic_background_image_renders_as_without_the_gate(): void {
		$url    = get_rest_url( null, 'otter/v1' ) . '/dynamic/?type=featuredImage';
		$attrs  = array( 'style' => array( 'background' => array( 'backgroundImage' => array( 'url' => $url ) ) ) );
		$markup = '<!-- wp:group ' . wp_json_encode( $attrs ) . ' --><div class="wp-block-group"></div><!-- /wp:group -->';

		$dynamic_content = Dynamic_Content::instance();
		remove_filter( 'render_block', array( $dynamic_content, 'escape_visitor_block_magic_tags' ), 9 );
		$expected = do_blocks( $markup );
		add_filter( 'render_block', array( $dynamic_content, 'escape_visitor_block_magic_tags' ), 9, 3 );
		$output = do_blocks( $markup );

		$this->assertStringContainsString( 'background-image', $output );
		$this->assertStringNotContainsString( 'otterauthored', $output );
		$this->assertSame( $expected, $output );
	}

	/**
	 * Magic Tag openers written with character references, which attribute decoding turns into live ones.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function encoded_openers(): array {
		return array(
			'hex brace'          => array( '&#x7b;otterDynamic?' ),
			'upper hex brace'    => array( '&#X7B;otterDynamic?' ),
			'decimal brace'      => array( '&#123;otterDynamic?' ),
			'zero padded brace'  => array( '&#0123;otterDynamic?' ),
			'no semicolon brace' => array( '&#123otterDynamic?' ),
			'lbrace'             => array( '&lbrace;otterDynamic?' ),
			'lcub'               => array( '&lcub;otterDynamic?' ),
			'decimal question'   => array( '{otterDynamic&#63;' ),
			'hex question'       => array( '{otterDynamic&#x3f;' ),
			'named question'     => array( '{otterDynamic&quest;' ),
			'encoded letter'     => array( '{&#111;tterDynamic?' ),
			'mixed'              => array( '&#x7b;otter&#68;ynamic?' ),
		);
	}

	/**
	 * @dataProvider encoded_openers
	 */
	public function test_encoded_magic_tag_openers_stay_literal_beside_authored_attribute( string $opener ): void {
		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$output = do_blocks( '<!-- wp:html --><img src="https://example.org/a.jpg" title="{otterDynamic?type=siteTitle}" alt="' . $opener . 'type=loggedInUserEmail}" /><!-- /wp:html -->' );

		$processor = new WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag( 'img' ), $output );
		$this->assertSame( 'Test Blog', $processor->get_attribute( 'title' ) );
		$this->assertSame( '{otterDynamic?type=loggedInUserEmail}', $processor->get_attribute( 'alt' ) );
	}

	public function test_attached_media_gallery_caption_stays_literal(): void {
		global $post;

		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$tag     = '{otterDynamic?type=loggedInUserEmail}';
		$post_id = $this->factory()->post->create();
		$image   = $this->factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post_id );
		wp_update_post(
			array(
				'ID'           => $image,
				'post_excerpt' => $tag,
			)
		);

		$post = get_post( $post_id );
		setup_postdata( $post );
		$output = do_blocks( '<!-- wp:gallery {"dynamicContent":{"source":"core/attached-media"}} /-->' );
		wp_reset_postdata();

		$this->assertStringContainsString( 'wp-element-caption', $output );
		$this->assertStringNotContainsString( 'viewer@example.org', $output );
		$this->assertStringContainsString( $tag, html_entity_decode( wp_strip_all_tags( $output ), ENT_QUOTES ), $output );
	}

	public function test_saved_navigation_menu_label_markers_still_resolve(): void {
		$menu = $this->factory()->post->create(
			array(
				'post_type'    => 'wp_navigation',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:navigation-link {"label":"{otterDynamic?type=siteTitle}","url":"https://example.org/","kind":"custom"} /-->',
			)
		);

		$output = do_blocks( '<!-- wp:navigation {"ref":' . $menu . '} /-->' );

		$this->assertStringContainsString( '>Test Blog<', $output );
	}

	public function test_inner_block_data_marks_only_its_own_markup(): void {
		$inner = parse_blocks( '<!-- wp:paragraph --><p>{otterDynamic?type=siteTitle}</p><!-- /wp:paragraph -->' )[0];
		$block = parse_blocks( '<!-- wp:group --><div class="wp-block-group">{otterDynamic?type=siteTitle}<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph --></div><!-- /wp:group -->' )[0];

		$block['innerBlocks'] = array( $inner );
		$parent               = new WP_Block( parse_blocks( '<!-- wp:group /-->' )[0] );
		$marked               = Dynamic_Content::instance()->register_authored_block( $block, $block, $parent );

		$this->assertStringNotContainsString( '{otterDynamic?', $marked['innerHTML'] );
		$this->assertSame( array( $inner ), $marked['innerBlocks'] );
	}

	public function test_synced_pattern_inner_blocks_are_marked_once(): void {
		$markup = '<!-- wp:paragraph --><p>{otterDynamic?type=siteTitle}</p><!-- /wp:paragraph -->';
		for ( $depth = 0; $depth < 3; $depth++ ) {
			$markup = '<!-- wp:group --><div class="wp-block-group">' . $markup . '</div><!-- /wp:group -->';
		}
		$pattern  = $this->factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_status'  => 'publish',
				'post_content' => wp_slash( $markup ),
			)
		);
		$remarked = array();
		$observer = static function ( array $parsed_block, array $source_block, ?WP_Block $parent_block ) use ( &$remarked ): array {
			if ( null !== $parent_block && $parsed_block['innerBlocks'] !== $source_block['innerBlocks'] ) {
				$remarked[] = $parsed_block['blockName'];
			}
			return $parsed_block;
		};

		add_filter( 'render_block_data', $observer, PHP_INT_MAX, 3 );
		try {
			$output = do_blocks( '<!-- wp:block {"ref":' . $pattern . '} /-->' );
		} finally {
			remove_filter( 'render_block_data', $observer, PHP_INT_MAX );
		}

		$this->assertSame( array(), $remarked );
		$this->assertStringContainsString( '>Test Blog</p>', $output );
		$this->assertStringNotContainsString( 'otterauthored', $output );
	}

	public function test_nested_query_boxes_mark_each_tree_once(): void {
		$this->factory()->post->create_many( 2, array( 'post_status' => 'publish' ) );
		$this->factory()->post->create_many( 2, array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$paragraph = '<!-- wp:paragraph --><p>{otterDynamic?type=siteTitle}</p><!-- /wp:paragraph -->';
		$inner     = '<!-- wp:atomic-wind/box {"queryPostType":"page","queryCount":2} --><div class="wp-block-atomic-wind-box">' . $paragraph . '</div><!-- /wp:atomic-wind/box -->';
		$outer     = '<!-- wp:atomic-wind/box {"queryPostType":"post","queryCount":2} --><div class="wp-block-atomic-wind-box">' . $inner . '</div><!-- /wp:atomic-wind/box -->';
		$trees     = 0;
		$observer  = static function ( array $parsed_block, array $source_block, ?WP_Block $parent_block ) use ( &$trees ): array {
			if ( null === $parent_block ) {
				++$trees;
			}
			return $parsed_block;
		};

		add_filter( 'render_block_data', $observer, PHP_INT_MAX, 3 );
		try {
			$output = do_blocks( $outer );
		} finally {
			remove_filter( 'render_block_data', $observer, PHP_INT_MAX );
		}

		$this->assertSame( 1, $trees );
		$this->assertSame( 4, substr_count( $output, '>Test Blog</p>' ) );
	}

	public function test_nested_modals_render_inner_blocks_once(): void {
		if ( ! defined( 'OTTER_PRO_BASEFILE' ) ) {
			require_once dirname( __DIR__ ) . '/plugins/otter-pro/otter-pro.php';
		}
		$registry = WP_Block_Type_Registry::get_instance();
		$original = $registry->get_registered( 'themeisle-blocks/modal' );
		$license  = static function (): object {
			return (object) array( 'license' => 'valid' );
		};
		$renders  = 0;
		$counter  = static function ( string $content, array $block ) use ( &$renders ): string {
			if ( 'core/paragraph' === $block['blockName'] ) {
				++$renders;
			}
			return $content;
		};
		$modal    = static function ( string $id, string $inner ): string {
			return '<!-- wp:themeisle-blocks/modal {"id":"' . $id . '"} --><div id="' . $id . '" class="wp-block-themeisle-blocks-modal">' . $inner . '</div><!-- /wp:themeisle-blocks/modal -->';
		};
		$markup   = $modal( 'outer-modal', $modal( 'inner-modal', '<!-- wp:paragraph --><p>Modal text</p><!-- /wp:paragraph -->' ) );
		$option   = str_replace( '-', '_', strtolower( basename( dirname( OTTER_PRO_BASEFILE ) ) ) ) . '_license_data';

		if ( $original ) {
			$registry->unregister( 'themeisle-blocks/modal' );
		}
		register_block_type( 'themeisle-blocks/modal', array( 'render_callback' => array( new Modal_Block(), 'render' ) ) );
		add_filter( 'pre_option_' . $option, $license );
		add_filter( 'render_block', $counter, 10, 2 );
		try {
			$output = do_blocks( $markup );
		} finally {
			remove_filter( 'render_block', $counter, 10 );
			remove_filter( 'pre_option_' . $option, $license );
			$registry->unregister( 'themeisle-blocks/modal' );
			if ( $original ) {
				$registry->register( $original );
			}
		}

		$this->assertSame( 1, $renders );
		$this->assertSame( 1, substr_count( $output, '>Modal text</p>' ) );
		$this->assertSame( 2, substr_count( $output, 'otter-popup__modal_body' ) );
		$this->assertStringNotContainsString( 'class="wp-block-themeisle-blocks-modal"', $output );
	}

	/**
	 * Blocks bound to post meta, with or without the same marker written into the block, the binding value filter
	 * (missing before WordPress 6.7), or a carriage return the HTML API normalizes.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public function meta_bound_blocks(): array {
		$bindings  = static function ( string $attribute ): string {
			return wp_json_encode( array( 'metadata' => array( 'bindings' => array( $attribute => array( 'source' => 'core/post-meta', 'args' => array( 'key' => 'otter_test_bound' ) ) ) ) ) );
		};
		$tag       = '{otterDynamic?type=loggedInUserEmail}';
		$paragraph = '<!-- wp:paragraph ' . $bindings( 'content' ) . ' --><p>%s</p><!-- /wp:paragraph -->';
		$image     = '<!-- wp:image ' . $bindings( 'alt' ) . ' --><figure class="wp-block-image"><img src="https://example.org/a.jpg" alt="" title="%s"/></figure><!-- /wp:image -->';

		return array(
			'paragraph'                                 => array( sprintf( $paragraph, 'Fallback' ), $tag, false ),
			'paragraph with the authored tag'           => array( sprintf( $paragraph, $tag ), $tag, false ),
			'paragraph with the authored tag, no filter' => array( sprintf( $paragraph, $tag ), $tag, true ),
			'image alt'                                 => array( sprintf( $image, '{otterDynamic?type=siteTitle}' ), $tag, false ),
			'image alt with the authored tag'           => array( sprintf( $image, $tag ), $tag, false ),
			'image alt with the authored tag, no filter' => array( sprintf( $image, $tag ), $tag, true ),
			'image alt ending in a carriage return'     => array( sprintf( $image, $tag ), $tag . "\r", false ),
			'image alt ending in a CRLF'                => array( sprintf( $image, $tag ), $tag . "\r\n", false ),
		);
	}

	/**
	 * @dataProvider meta_bound_blocks
	 */
	public function test_meta_bound_markers_stay_literal( string $markup, string $meta, bool $without_filter ): void {
		global $post;

		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$tag = '{otterDynamic?type=loggedInUserEmail}';
		register_post_meta(
			'post',
			'otter_test_bound',
			array(
				'show_in_rest' => true,
				'single'       => true,
				'type'         => 'string',
			)
		);
		if ( $without_filter ) {
			remove_all_filters( 'block_bindings_source_value' );
		}

		try {
			$post_id = $this->factory()->post->create();
			update_post_meta( $post_id, 'otter_test_bound', $meta );
			$post = get_post( $post_id );
			setup_postdata( $post );
			$output = do_blocks( $markup );
			wp_reset_postdata();
		} finally {
			unregister_post_meta( 'post', 'otter_test_bound' );
		}

		$this->assertStringNotContainsString( 'viewer@example.org', str_replace( 'title="viewer@example.org"', '', $output ), $output );
		$processor = new WP_HTML_Tag_Processor( $output );
		if ( $processor->next_tag( 'img' ) ) {
			$this->assertSame( str_replace( array( "\r\n", "\r" ), "\n", $meta ), $processor->get_attribute( 'alt' ), $output );
			$this->assertNotSame( $tag, $processor->get_attribute( 'title' ), $output );
		} else {
			$this->assertSame( $meta, html_entity_decode( wp_strip_all_tags( $output ), ENT_QUOTES ), $output );
		}
	}

	/**
	 * RSS feed item titles keep data markers literal even when the block's attributes hold the same marker.
	 */
	public function test_rss_feed_markers_stay_literal_with_authored_attribute(): void {
		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$tag  = '{otterDynamic?type=loggedInUserEmail}';
		$feed = 'https://feed.example/' . wp_generate_password( 8, false ) . '.xml';
		$xml  = '<?xml version="1.0"?><rss version="2.0"><channel><title>Feed</title><link>https://feed.example/</link><description>Feed</description>'
			. '<item><title>' . $tag . '</title><link>https://feed.example/1</link></item>'
			. '</channel></rss>';
		$stub = static function ( $response, array $args, string $url ) use ( $feed, $xml ) {
			if ( $url !== $feed ) {
				return $response;
			}

			return array(
				'headers'  => array( 'content-type' => 'application/rss+xml' ),
				'body'     => $xml,
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		add_filter( 'pre_http_request', $stub, 10, 3 );

		try {
			$block = array(
				'blockName'    => 'core/rss',
				'attrs'        => array(
					'feedURL'   => $feed,
					'className' => 'marker-' . $tag,
					'metadata'  => array( 'name' => $tag ),
				),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			);
			$group = array(
				'blockName'    => 'core/group',
				'attrs'        => array(),
				'innerBlocks'  => array( $block ),
				'innerHTML'    => '<div class="wp-block-group"></div>',
				'innerContent' => array( '<div class="wp-block-group">', null, '</div>' ),
			);

			$output = render_block( $group );
		} finally {
			remove_filter( 'pre_http_request', $stub, 10 );
		}

		$this->assertStringContainsString( 'marker-viewer@example.org', $output, $output );
		$this->assertStringContainsString( '>' . $tag . '</a>', html_entity_decode( $output, ENT_QUOTES ), $output );
	}

	/**
	 * Product Meta tag names keep data markers literal even when the block's attributes hold the same marker.
	 */
	public function test_product_meta_tag_markers_stay_literal_with_authored_attribute(): void {
		global $post, $product;

		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$tag  = '{otterDynamic?type=loggedInUserEmail}';
		$term = wp_insert_term( $tag, 'product_tag' );
		$this->assertNotWPError( $term );

		$item = new WC_Product_Simple();
		$item->set_name( 'Widget' );
		$item->set_regular_price( '10' );
		$item->set_tag_ids( array( $term['term_id'] ) );
		$product_id = $item->save();

		$post    = get_post( $product_id );
		$product = wc_get_product( $product_id );
		setup_postdata( $post );

		$block = array(
			'blockName'    => 'themeisle-blocks/product-meta',
			'attrs'        => array(
				'className' => 'marker-' . $tag,
				'metadata'  => array( 'name' => $tag ),
			),
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);
		$html  = ( new \ThemeIsle\OtterPro\Render\WooCommerce\Product_Meta_Block() )->render( $block['attrs'] );

		$html   = apply_filters( 'render_block', $html, $block, new WP_Block( $block ) );
		$group  = parse_blocks( '<!-- wp:group /-->' )[0];
		$output = apply_filters( 'render_block', '<div>' . $html . '</div>', $group, new WP_Block( $group ) );

		wp_reset_postdata();

		$this->assertStringNotContainsString( 'viewer@example.org', $output, $output );
		$this->assertStringContainsString( $tag, html_entity_decode( wp_strip_all_tags( $output ), ENT_QUOTES ), $output );
	}

	/**
	 * Review external-product URLs keep data markers literal even when the block's attributes hold the same marker.
	 */
	public function test_review_external_product_url_stays_literal_with_authored_attribute(): void {
		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$link = 'https://example.org/buy#otterDynamicLink?type=siteURL';
		$item = new WC_Product_External();
		$item->set_name( 'External Widget' );
		$item->set_product_url( $link );
		$item->set_regular_price( '10' );
		$product_id = $item->save();

		$block = array(
			'blockName'    => 'themeisle-blocks/review',
			'attrs'        => array(
				'id'       => 'wp-block-themeisle-blocks-review-external-marker',
				'product'  => $product_id,
				'metadata' => array( 'name' => $link ),
				'pros'     => array( $link ),
				'features' => array(
					array(
						'title'  => 'Quality',
						'rating' => 8,
					),
				),
			),
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);
		$attrs = ( new \ThemeIsle\OtterPro\Plugins\Review_Woo_Integration() )->apply_woo_data( $block['attrs'] );
		$html  = ( new \ThemeIsle\GutenbergBlocks\Render\Review_Block() )->render( $attrs );

		$html   = apply_filters( 'render_block', $html, $block, new WP_Block( $block ) );
		$group  = parse_blocks( '<!-- wp:group /-->' )[0];
		$output = apply_filters( 'render_block', '<div>' . $html . '</div>', $group, new WP_Block( $group ) );

		$processor = new WP_HTML_Tag_Processor( $output );
		$this->assertTrue( $processor->next_tag( 'a' ), $output );
		$this->assertSame( $link, $processor->get_attribute( 'href' ), $output );
	}

	/**
	 * Stored site options are data even when a block attribute contains the same marker.
	 *
	 * @dataProvider site_option_blocks
	 */
	public function test_site_option_markers_stay_literal_with_authored_attribute( string $block, string $option ): void {
		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );
		$tag      = '{otterDynamic?type=loggedInUserEmail}';
		$previous = get_option( $option );
		update_option( $option, $tag );
		$output = do_blocks( '<!-- wp:' . $block . ' ' . wp_json_encode( array( 'className' => 'marker-' . $tag ) ) . ' /-->' );
		update_option( $option, $previous );
		$this->assertStringContainsString( 'marker-viewer@example.org', $output );
		$this->assertSame( $tag, html_entity_decode( wp_strip_all_tags( $output ), ENT_QUOTES ) );
	}

	public function site_option_blocks(): array {
		return array(
			'title'   => array( 'site-title', 'blogname' ),
			'tagline' => array( 'site-tagline', 'blogdescription' ),
		);
	}

	public function test_legacy_rss_feed_title_stays_literal_with_authored_attribute(): void {
		wp_set_current_user( $this->factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );
		$tag      = '{otterDynamic?type=loggedInUserEmail}';
		$feed     = 'https://feed.example/' . wp_generate_password( 8, false ) . '.xml';
		$xml      = '<?xml version="1.0"?><rss version="2.0"><channel><title>' . $tag . '</title><link>https://feed.example/</link><description>Feed</description><item><title>Item</title><link>https://feed.example/1</link></item></channel></rss>';
		$stub     = static function ( $response, array $args, string $url ) use ( $feed, $xml ) {
			return $url === $feed ? array(
				'headers'  => array( 'content-type' => 'application/rss+xml' ),
				'body'     => $xml,
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			) : $response;
		};
		$instance = serialize(
			array(
				'title' => '',
				'url'   => $feed,
				'items' => 1,
			)
		);
		$attrs    = array(
			'idBase'    => 'rss',
			'className' => 'marker-' . $tag,
			'instance'  => array(
				'encoded' => base64_encode( $instance ),
				'hash'    => wp_hash( $instance ),
			),
		);
		add_filter( 'pre_http_request', $stub, 10, 3 );
		try {
			$output = do_blocks( '<!-- wp:legacy-widget ' . wp_json_encode( $attrs ) . ' /-->' );
		} finally {
			remove_filter( 'pre_http_request', $stub, 10 );
		}
		$this->assertStringContainsString( 'Item', $output );
		$this->assertStringNotContainsString( '>viewer@example.org</a>', $output );
		$this->assertStringContainsString( '>' . $tag . '</a>', html_entity_decode( $output, ENT_QUOTES ) );
	}

	/**
	 * @dataProvider authored_review_media
	 */
	public function test_attribute_only_review_markers_resolve( string $state, bool $with_image ): void {
		if ( ! defined( 'OTTER_PRO_BASEFILE' ) ) {
			require_once dirname( __DIR__ ) . '/plugins/otter-pro/otter-pro.php';
		}
		$attrs = array(
			'id'       => 'wp-block-themeisle-blocks-review-authored',
			'title'    => 'Review',
			'features' => array(
				array(
					'title'  => 'Quality',
					'rating' => 8,
				),
			),
			'links'    => array(
				array(
					'label' => 'Visit',
					'href'  => '#otterDynamicLink?type=siteURL',
				),
			),
			'image'    => array(
				'url' => get_rest_url( null, 'otter/v1' ) . '/dynamic/?type=featuredImage',
				'alt' => 'Preview',
			),
		);
		if ( ! $with_image ) {
			unset( $attrs['image'] );
		}
		$integration = new \ThemeIsle\OtterPro\Plugins\Review_Woo_Integration();
		if ( 'deleted product' === $state ) {
			$attrs['product'] = $this->factory()->post->create( array( 'post_type' => 'product' ) );
			wp_delete_post( $attrs['product'], true );
			add_filter( 'otter_blocks_review_block_woocommerce', array( $integration, 'apply_woo_data' ), 1 );
		} elseif ( 'inactive license' === $state ) {
			$item = new WC_Product_Simple();
			$item->set_name( 'Product' );
			$attrs['product'] = $item->save();
			remove_all_filters( 'otter_blocks_review_block_woocommerce' );
			$option = str_replace( '-', '_', basename( dirname( OTTER_PRO_BASEFILE ) ) ) . '_license_data';
			update_option( $option, (object) array( 'license' => 'expired' ) );
			$integration->init();
			$this->assertFalse( has_filter( 'otter_blocks_review_block_woocommerce' ) );
		}
		try {
			$output = do_blocks( '<!-- wp:themeisle-blocks/review ' . wp_json_encode( $attrs ) . ' /-->' );
		} finally {
			remove_filter( 'otter_blocks_review_block_woocommerce', array( $integration, 'apply_woo_data' ), 1 );
		}
		$processor = new WP_HTML_Tag_Processor( $output );
		if ( $with_image ) {
			$this->assertTrue( $processor->next_tag( 'img' ), $output );
			$this->assertSame( OTTER_BLOCKS_URL . 'assets/images/placeholder.jpg', $processor->get_attribute( 'src' ), $output );
		}
		$this->assertTrue( $processor->next_tag( 'a' ), $output );
		$this->assertSame( get_site_url(), $processor->get_attribute( 'href' ), $output );
	}

	public function authored_review_media(): array {
		return array(
			'authored link'    => array( 'authored', false ),
			'authored image'   => array( 'authored', true ),
			'deleted product'  => array( 'deleted product', false ),
			'inactive license' => array( 'inactive license', false ),
		);
	}

	public function test_review_footer_schema_restores_authored_markers(): void {
		$post_id = $this->factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->go_to( get_permalink( $post_id ) );
		delete_option( 'themeisle_blocks_settings_disable_review_schema' );
		remove_all_actions( 'wp_footer' );

		$attributes = array(
			'title'       => '{otterDynamic?type=siteTitle}',
			'description' => '<o-dynamic data-type="siteTitle">Site</o-dynamic>',
			'image'       => array( 'url' => get_rest_url( null, 'otter/v1' ) . '/dynamic/?type=featuredImage' ),
			'features'    => array( array( 'title' => 'Quality', 'rating' => 8 ) ),
			'pros'        => array( '{otterDynamic?type=siteTitle}' ),
			'cons'        => array( '<o-dynamic-link data-type="siteURL">Site</o-dynamic-link>' ),
			'price'       => '15',
			'links'       => array( array( 'label' => 'Visit', 'href' => '#otterDynamicLink?type=siteURL' ) ),
		);
		$expected = wp_json_encode( ( new \ThemeIsle\GutenbergBlocks\Render\Review_Block() )->get_json_ld( $attributes, $post_id ) );
		$markup = '<!-- wp:themeisle-blocks/review ' . wp_json_encode( $attributes ) . ' /-->';
		do_blocks( $markup );
		ob_start();
		do_action( 'wp_footer' );
		$footer = ob_get_clean();

		$this->assertSame( 1, preg_match( '/<script type="application\/ld\+json">(.*?)<\/script>/s', $footer, $matches ), $footer );
		$this->assertSame( $expected, $matches[1] );
		$this->assertStringNotContainsString( 'otterauthored', $footer );

		remove_all_actions( 'wp_footer' );
		update_option( 'themeisle_blocks_settings_disable_review_schema', false );
		do_blocks( $markup );
		ob_start();
		do_action( 'wp_footer' );
		$this->assertStringNotContainsString( 'application/ld+json', ob_get_clean() );
	}

	/**
	 * The Stripe field block must escape id/name/option-name block attributes.
	 */
	public function test_form_stripe_field_attributes_are_escaped() {
		$out = ( new Form_Stripe_Block() )->get_field_attributes(
			array(
				'id'              => 'x"><script>alert(1)</script>',
				'mappedName'      => 'n"><script>alert(2)</script>',
				'fieldOptionName' => 'f"><script>alert(3)</script>',
			)
		);

		$this->assertStringNotContainsString( '<script>', $out );
	}
}
