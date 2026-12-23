<?php
/**
 * Class Test_Global_Defaults_CSS
 *
 * @package gutenberg-blocks
 */

use ThemeIsle\GutenbergBlocks\CSS\Blocks\Advanced_Column_CSS;
use ThemeIsle\GutenbergBlocks\CSS\Blocks\Advanced_Columns_CSS;
use ThemeIsle\GutenbergBlocks\CSS\Blocks\Form_CSS;

/**
 * Global Defaults CSS for Section and Section Column.
 */
class Test_Global_Defaults_CSS extends WP_UnitTestCase {

	/**
	 * Remove the saved defaults.
	 */
	public function tear_down(): void {
		delete_option( 'themeisle_blocks_settings_global_defaults' );

		parent::tear_down();
	}

	/**
	 * Section and Section Column renderers with their variable prefix.
	 *
	 * @return array{'section column': array{0: class-string<Advanced_Column_CSS>, 1: 'themeisle-blocks/advanced-column', 2: 'column'}, section: array{0: class-string<Advanced_Columns_CSS>, 1: 'themeisle-blocks/advanced-columns', 2: 'section'}}
	 */
	public function blocks_provider(): array {
		return array(
			'section column' => array( Advanced_Column_CSS::class, 'themeisle-blocks/advanced-column', 'column' ),
			'section'        => array( Advanced_Columns_CSS::class, 'themeisle-blocks/advanced-columns', 'section' ),
		);
	}

	/**
	 * Render a block's Global Defaults CSS from the given defaults.
	 *
	 * @param class-string<Advanced_Column_CSS|Advanced_Columns_CSS|Form_CSS> $renderer Renderer class.
	 * @param string                                                          $block    Block name.
	 * @param array<string, mixed>                                            $attrs    Default attributes.
	 * @return string
	 */
	private function render_global_css( string $renderer, string $block, array $attrs ): string {
		update_option( 'themeisle_blocks_settings_global_defaults', wp_json_encode( array( $block => $attrs ) ) );

		return (string) ( new $renderer() )->render_global_css();
	}

	/**
	 * The mobile top margin is emitted alongside the other mobile sides.
	 *
	 * @dataProvider blocks_provider
	 *
	 * @param class-string<Advanced_Column_CSS|Advanced_Columns_CSS> $renderer Renderer class.
	 * @param string                                                 $block    Block name.
	 * @param string                                                 $prefix   CSS variable prefix.
	 */
	public function test_mobile_top_margin_is_emitted( string $renderer, string $block, string $prefix ): void {
		$css = $this->render_global_css(
			$renderer,
			$block,
			array(
				'marginMobile' => array(
					'top'    => '40px',
					'bottom' => '20px',
				),
			)
		);

		$this->assertStringContainsString( '--' . $prefix . '-margin-top-mobile: 40px', $css );
		$this->assertStringContainsString( '--' . $prefix . '-margin-bottom-mobile: 20px', $css );
	}

	/**
	 * No mobile top margin variable without a mobile top value.
	 *
	 * @dataProvider blocks_provider
	 *
	 * @param class-string<Advanced_Column_CSS|Advanced_Columns_CSS> $renderer Renderer class.
	 * @param string                                                 $block    Block name.
	 * @param string                                                 $prefix   CSS variable prefix.
	 */
	public function test_mobile_top_margin_is_skipped_without_value( string $renderer, string $block, string $prefix ): void {
		$css = $this->render_global_css(
			$renderer,
			$block,
			array(
				'margin'       => array( 'top' => '10px' ),
				'marginMobile' => array( 'bottom' => '20px' ),
			)
		);

		$this->assertStringNotContainsString( '--' . $prefix . '-margin-top-mobile', $css );
		$this->assertStringContainsString( '--' . $prefix . '-margin-bottom-mobile: 20px', $css );
	}

	/**
	 * Synced Form button padding reads the variables the Global Defaults define, on every screen size.
	 */
	public function test_form_synced_button_padding_uses_global_variables(): void {
		$global_css = $this->render_global_css(
			Form_CSS::class,
			'themeisle-blocks/form',
			array(
				'buttonPadding'       => array( 'top' => '30px', 'right' => '30px', 'bottom' => '30px', 'left' => '30px' ),
				'buttonPaddingTablet' => array( 'top' => '25px', 'right' => '25px', 'bottom' => '25px', 'left' => '25px' ),
				'buttonPaddingMobile' => array( 'top' => '15px', 'right' => '15px', 'bottom' => '15px', 'left' => '15px' ),
			)
		);

		$this->assertStringContainsString( '--form-btn-pad: 30px 30px 30px 30px', $global_css );
		$this->assertStringContainsString( '--form-btn-pad-tablet: 25px 25px 25px 25px', $global_css );
		$this->assertStringContainsString( '--form-btn-pad-mobile: 15px 15px 15px 15px', $global_css );

		$synced = array( 'buttonPadding', 'buttonPaddingTablet', 'buttonPaddingMobile' );
		$blocks = array(
			'no own value'   => array(
				'id'       => 'wp-block-themeisle-blocks-form-pad',
				'isSynced' => $synced,
			),
			'old own mobile' => array(
				'id'                  => 'wp-block-themeisle-blocks-form-old',
				'isSynced'            => $synced,
				'buttonPaddingMobile' => array( 'top' => '3px', 'right' => '3px', 'bottom' => '3px', 'left' => '3px' ),
			),
		);

		foreach ( $blocks as $label => $attrs ) {
			$css = ( new Form_CSS() )->render_css( array( 'attrs' => $attrs ) );

			$this->assertStringContainsString( '--btn-pad: var( --form-btn-pad );', $css, $label );
			$this->assertStringContainsString( '--btn-pad-tablet: var( --form-btn-pad-tablet );', $css, $label );
			$this->assertStringContainsString( '--btn-pad-mobile: var( --form-btn-pad-mobile );', $css, $label );
			$this->assertStringNotContainsString( '3px', $css, $label );
		}
	}

	/**
	 * An unsynced Form keeps its own button padding.
	 */
	public function test_form_unsynced_button_padding_keeps_own_values(): void {
		$css = ( new Form_CSS() )->render_css(
			array(
				'attrs' => array(
					'id'                  => 'wp-block-themeisle-blocks-form-own',
					'buttonPadding'       => array( 'top' => '7px', 'right' => '7px', 'bottom' => '7px', 'left' => '7px' ),
					'buttonPaddingTablet' => array( 'top' => '5px', 'right' => '5px', 'bottom' => '5px', 'left' => '5px' ),
					'buttonPaddingMobile' => array( 'top' => '3px', 'right' => '3px', 'bottom' => '3px', 'left' => '3px' ),
				),
			)
		);

		$this->assertStringContainsString( '--btn-pad: 7px 7px 7px 7px;', $css );
		$this->assertStringContainsString( '--btn-pad-tablet: 5px 5px 5px 5px;', $css );
		$this->assertStringContainsString( '--btn-pad-mobile: 3px 3px 3px 3px;', $css );
		$this->assertStringNotContainsString( 'var( --form-btn', $css );
	}
}
