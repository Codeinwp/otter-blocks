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
	 * Synced settings. Each row has the renderer, the block name, the keys that the sync option stores in `isSynced`,
	 * the block's own values, the Global Defaults, and the CSS for: the global value, the synced block, the own value.
	 *
	 * @return array<string, array{0: class-string<\ThemeIsle\GutenbergBlocks\Base_CSS>, 1: string, 2: string[], 3: array<string, mixed>, 4: array<string, mixed>, 5: string, 6: string, 7: string}>
	 */
	public function synced_settings_provider(): array {
		$form   = \ThemeIsle\GutenbergBlocks\CSS\Blocks\Form_CSS::class;
		$button = \ThemeIsle\GutenbergBlocks\CSS\Blocks\Button_CSS::class;
		$group  = \ThemeIsle\GutenbergBlocks\CSS\Blocks\Button_Group_CSS::class;
		$tabs   = \ThemeIsle\GutenbergBlocks\CSS\Blocks\Tabs_CSS::class;
		$icon   = \ThemeIsle\GutenbergBlocks\CSS\Blocks\Font_Awesome_Icons_CSS::class;
		$own    = array( 'top' => '9px', 'right' => '9px', 'bottom' => '9px', 'left' => '9px' );
		$global = array( 'top' => '1px', 'right' => '2px', 'bottom' => '3px', 'left' => '4px' );

		$shadow_keys       = array( 'boxShadow', 'boxShadowColor', 'boxShadowColorOpacity', 'boxShadowBlur', 'boxShadowSpread', 'boxShadowHorizontal', 'boxShadowVertical' );
		$hover_shadow_keys = array( 'hoverBoxShadowColor', 'hoverBoxShadowColorOpacity', 'hoverBoxShadowBlur', 'hoverBoxShadowSpread', 'hoverBoxShadowHorizontal', 'hoverBoxShadowVertical' );

		return array(
			// Form.
			'form helper label color'    => array( $form, 'form', array( 'helpLabelColor' ), array( 'helpLabelColor' => '#111111' ), array( 'labelColor' => '#333333', 'helpLabelColor' => '#222222' ), '--form-help-label-color: #222222;', '--help-label-color: var( --form-help-label-color );', '#111111' ),
			'form button font size'      => array( $form, 'form', array( 'submitFontSize' ), array( 'submitFontSize' => '11px' ), array( 'submitFontSize' => '22px' ), '--form-submit-font-size: 22px;', '--submit-font-size: var( --form-submit-font-size );', '11px' ),
			'form message font size'     => array( $form, 'form', array( 'messageFontSize' ), array( 'messageFontSize' => '11px' ), array( 'messageFontSize' => '22px' ), '--form-message-font-size: 22px;', '--message-font-size: var( --form-message-font-size );', '11px' ),
			'form input padding tablet'  => array( $form, 'form', array( 'inputPaddingTablet' ), array( 'inputPaddingTablet' => $own ), array( 'inputPaddingTablet' => $global ), '--form-padding-tablet: 1px 2px 3px 4px;', '--padding-tablet: var( --form-padding-tablet, var( --padding ) );', '9px' ),
			'form input padding mobile'  => array( $form, 'form', array( 'inputPaddingMobile' ), array( 'inputPaddingMobile' => $own ), array( 'inputPaddingMobile' => $global ), '--form-padding-mobile: 1px 2px 3px 4px;', '--padding-mobile: var( --form-padding-mobile, var( --padding-tablet ) );', '9px' ),
			// Button.
			'button gradient'            => array( $button, 'button', array( 'background' ), array( 'backgroundGradient' => 'linear-gradient(red,blue)' ), array( 'background' => '#222222' ), '--gr-btn-background: #222222;', 'background: var( --gr-btn-background, linear-gradient(red,blue) );', 'background: linear-gradient(red,blue);' ),
			'button hover gradient'      => array( $button, 'button', array( 'hoverBackground' ), array( 'hoverBackgroundGradient' => 'linear-gradient(red,blue)' ), array( 'hoverBackground' => '#222222' ), '--gr-btn-background-hover: #222222;', 'background: var( --gr-btn-background-hover, linear-gradient(red,blue) );', 'background: linear-gradient(red,blue);' ),
			'button shadow'              => array( $button, 'button', $shadow_keys, array( 'boxShadow' => true, 'boxShadowHorizontal' => 9 ), array( 'boxShadow' => true, 'boxShadowHorizontal' => 7 ), '--gr-btn-shadow: 7px 0px 5px 1px', 'box-shadow: var( --gr-btn-shadow, 9px 0px 5px 1px rgba( 0,0,0,0.5 ) );', 'box-shadow: 9px 0px 5px 1px' ),
			'button hover shadow'        => array( $button, 'button', $hover_shadow_keys, array( 'boxShadow' => true, 'hoverBoxShadowHorizontal' => 9 ), array( 'boxShadow' => true, 'hoverBoxShadowHorizontal' => 7 ), '--gr-btn-shadow-hover: 7px 0px 5px 1px', 'box-shadow: var( --gr-btn-shadow-hover, 9px 0px 5px 1px rgba( 0,0,0,0.5 ) );', 'box-shadow: 9px 0px 5px 1px' ),
			// Button Group. A string line height has no unit, a number is in pixels.
			'group line height'          => array( $group, 'button-group', array( 'lineHeight' ), array( 'lineHeight' => '1.2' ), array( 'lineHeight' => '1.5' ), '--gr-btn-font-height: 1.5;', 'line-height: var( --gr-btn-font-height );', 'line-height: 1.2;' ),
			'group line height number'   => array( $group, 'button-group', array( 'lineHeight' ), array( 'lineHeight' => 12 ), array( 'lineHeight' => 15 ), '--gr-btn-font-height: 15px;', 'line-height: var( --gr-btn-font-height );', 'line-height: 12px;' ),
			// Tabs.
			'tabs title font size'       => array( $tabs, 'tabs', array( 'titleFontSize' ), array( 'titleFontSize' => '11px' ), array( 'titleFontSize' => '22px' ), '--tabs-title-font-size: 22px;', '--font-size: var( --tabs-title-font-size, 11px );', '--font-size: 11px;' ),
			// Icon.
			'icon margin'                => array( $icon, 'font-awesome-icons', array( 'margin' ), array( 'margin' => $own ), array( 'margin' => $global ), '--icon-margin: 1px 2px 3px 4px;', '--margin: var( --icon-margin );', '9px' ),
			'icon padding'               => array( $icon, 'font-awesome-icons', array( 'padding' ), array( 'padding' => $own ), array( 'padding' => $global ), '--icon-padding: 1px 2px 3px 4px;', '--padding: var( --icon-padding );', '9px' ),
		);
	}

	/**
	 * A synced setting reads the variable that the Global Defaults define and drops the own value of the block.
	 * The same block without the sync keeps its own value.
	 *
	 * @dataProvider synced_settings_provider
	 *
	 * @param class-string<\ThemeIsle\GutenbergBlocks\Base_CSS> $renderer   Renderer class.
	 * @param string                                            $block      Block name without the namespace.
	 * @param string[]                                          $synced     Keys stored in `isSynced`.
	 * @param array<string, mixed>                              $own        Own values of the block.
	 * @param array<string, mixed>                              $defaults   Global Defaults of the block.
	 * @param string                                            $global_css CSS that defines the global value.
	 * @param string                                            $synced_css CSS of the synced block.
	 * @param string                                            $own_css    CSS of the own value.
	 */
	public function test_synced_setting_uses_the_global_value( string $renderer, string $block, array $synced, array $own, array $defaults, string $global_css, string $synced_css, string $own_css ): void {
		$own['id'] = 'wp-block-themeisle-blocks-' . $block . '-1';
		$css       = ( new $renderer() )->render_css( array( 'attrs' => array_merge( $own, array( 'isSynced' => $synced ) ) ) );

		$this->assertStringContainsString( $synced_css, $css );
		$this->assertStringNotContainsString( $own_css, $css );

		update_option( 'themeisle_blocks_settings_global_defaults', wp_json_encode( array( 'themeisle-blocks/' . $block => $defaults ) ) );
		$this->assertStringContainsString( $global_css, (string) ( new $renderer() )->render_global_css() );

		$not_synced = ( new $renderer() )->render_css( array( 'attrs' => $own ) );

		$this->assertStringContainsString( $own_css, $not_synced );
		$this->assertStringNotContainsString( $synced_css, $not_synced );
	}

	/**
	 * Form button colors with their CSS property, state selector and global variable.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public function form_button_colors_provider(): array {
		return array(
			'text'             => array( 'submitColor', 'color', ':not(:hover)', '--form-submit-color' ),
			'background'       => array( 'submitBackgroundColor', 'background-color', ':not(:hover)', '--form-submit-bg-color' ),
			'hover text'       => array( 'submitColorHover', 'color', ':hover', '--form-submit-color-hover' ),
			'hover background' => array( 'submitBackgroundColorHover', 'background-color', ':hover', '--form-submit-bg-color-hover' ),
		);
	}

	/**
	 * A synced Form button color shows the global value, or the own value when there is no global value.
	 * Without an own value it prints nothing, so the rule of the Global Defaults or the theme applies.
	 *
	 * @dataProvider form_button_colors_provider
	 *
	 * @param string $key      Attribute name.
	 * @param string $property CSS property.
	 * @param string $state    CSS state selector.
	 * @param string $variable CSS variable of the global value.
	 */
	public function test_form_synced_button_color_falls_back_to_the_own_value( string $key, string $property, string $state, string $variable ): void {
		$form = new \ThemeIsle\GutenbergBlocks\CSS\Blocks\Form_CSS();
		$own  = array(
			'id'                         => 'wp-block-themeisle-blocks-form-1',
			'submitColor'                => '#111111',
			'submitBackgroundColor'      => '#111112',
			'submitColorHover'           => '#111113',
			'submitBackgroundColorHover' => '#111114',
		);

		$css = $form->render_css( array( 'attrs' => array_merge( $own, array( 'isSynced' => array( $key ) ) ) ) );

		$this->assertStringContainsString( $property . ': var( ' . $variable . ', ' . $own[ $key ] . ' );', $css );
		$this->assertSame( 3, substr_count( $css, ': #11111' ), 'The colors that are not synced keep their own value.' );
		$this->assertSame( '', $form->render_css( array( 'attrs' => array( 'id' => 'form', 'isSynced' => array( $key ) ) ) ) );
		$this->assertStringContainsString( $property . ': ' . $own[ $key ] . ';', $form->render_css( array( 'attrs' => $own ) ) );

		update_option( 'themeisle_blocks_settings_global_defaults', wp_json_encode( array( 'themeisle-blocks/form' => array( $key => '#222222' ) ) ) );
		$this->assertSame(
			'.wp-block-themeisle-blocks-form {' . $variable . ': #222222;}.wp-block-themeisle-blocks-form .wp-block-button__link' . $state . ' {' . $property . ': #222222;}',
			$form->render_global_css()
		);
	}

	/**
	 * A synced Form message color shows the global value, then the own value, then the color of the stylesheet.
	 */
	public function test_form_synced_message_color_falls_back_like_the_editor(): void {
		$form   = new \ThemeIsle\GutenbergBlocks\CSS\Blocks\Form_CSS();
		$synced = array( 'submitMessageColor', 'submitMessageErrorColor' );
		$own    = array( 'submitMessageColor' => '#111111', 'submitMessageErrorColor' => '#222222' );

		$this->assertSame(
			'#form {--submit-msg-color: var( --form-submit-msg-color, #111111 );--submit-error-color: var( --form-submit-error-color, #222222 );}',
			$form->render_css( array( 'attrs' => array_merge( $own, array( 'id' => 'form', 'isSynced' => $synced ) ) ) )
		);
		$this->assertSame(
			'#form {--submit-msg-color: var( --form-submit-msg-color, green );--submit-error-color: var( --form-submit-error-color, red );}',
			$form->render_css( array( 'attrs' => array( 'id' => 'form', 'isSynced' => $synced ) ) )
		);
		$this->assertSame(
			'#form {--submit-msg-color: #111111;--submit-error-color: #222222;}',
			$form->render_css( array( 'attrs' => array_merge( $own, array( 'id' => 'form' ) ) ) )
		);
		$this->assertSame( '', $form->render_css( array( 'attrs' => array( 'id' => 'form' ) ) ) );

		update_option( 'themeisle_blocks_settings_global_defaults', wp_json_encode( array( 'themeisle-blocks/form' => $own ) ) );
		$this->assertStringContainsString( '--form-submit-msg-color: #111111;--form-submit-error-color: #222222;', (string) $form->render_global_css() );
	}

	/**
	 * Each screen size of the Form input padding syncs on its own.
	 */
	public function test_form_input_padding_syncs_each_screen_size_separately(): void {
		$css = ( new \ThemeIsle\GutenbergBlocks\CSS\Blocks\Form_CSS() )->render_css(
			array(
				'attrs' => array(
					'id'                 => 'wp-block-themeisle-blocks-form-1',
					'isSynced'           => array( 'inputPadding' ),
					'inputPaddingMobile' => array( 'top' => '9px', 'right' => '9px', 'bottom' => '9px', 'left' => '9px' ),
				),
			)
		);

		$this->assertStringContainsString( '--padding: var( --form-padding );', $css );
		$this->assertStringNotContainsString( '--padding-tablet:', $css );
		$this->assertStringContainsString( '--padding-mobile: 9px 9px 9px 9px;', $css );
	}

	/**
	 * The last background and shadow of a synced Button decide its look: the global value, or the own value as the fallback.
	 * A Button without an own shadow still reads the global shadow.
	 */
	public function test_button_synced_fallback_is_the_last_declaration(): void {
		$button = new \ThemeIsle\GutenbergBlocks\CSS\Blocks\Button_CSS();
		$attrs  = array(
			'id'                 => 'btn',
			'isSynced'           => array( 'background', 'boxShadow', 'hoverBoxShadowColor' ),
			'background'         => '#111111',
			'backgroundGradient' => 'linear-gradient(red,blue)',
		);

		$this->assertSame(
			'#btn .wp-block-button__link:not(:hover) {background: var( --gr-btn-background );background: var( --gr-btn-background, linear-gradient(red,blue) );box-shadow: var( --gr-btn-shadow );}'
			. '#btn .wp-block-button__link:hover {box-shadow: var( --gr-btn-shadow-hover );}',
			$button->render_css( array( 'attrs' => $attrs ) )
		);

		$attrs['boxShadow'] = true;

		$this->assertStringEndsWith(
			'box-shadow: var( --gr-btn-shadow-hover );box-shadow: var( --gr-btn-shadow-hover, 0px 0px 5px 1px rgba( 0,0,0,0.5 ) );}',
			$button->render_css( array( 'attrs' => $attrs ) )
		);
	}

	/**
	 * Tabs without a font size keep the default of the stylesheet, also when synced without a global value.
	 */
	public function test_tabs_without_title_font_size_keep_the_stylesheet_default(): void {
		$tabs = new \ThemeIsle\GutenbergBlocks\CSS\Blocks\Tabs_CSS();

		$this->assertSame(
			'#tabs {--font-size: var( --tabs-title-font-size, 18px );}',
			$tabs->render_css( array( 'attrs' => array( 'id' => 'tabs', 'isSynced' => array( 'titleFontSize' ) ) ) )
		);

		$css = $tabs->render_css(
			array(
				'attrs' => array(
					'id'         => 'wp-block-themeisle-blocks-tabs-1',
					'titleColor' => '#111111',
				),
			)
		);

		$this->assertStringContainsString( '--title-color: #111111;', $css );
		$this->assertStringNotContainsString( '--font-size', $css );
	}

	/**
	 * Icon Global Defaults saved as a number still print pixels.
	 */
	public function test_icon_global_spacing_supports_numbers(): void {
		update_option( 'themeisle_blocks_settings_global_defaults', wp_json_encode( array( 'themeisle-blocks/font-awesome-icons' => array( 'margin' => 7, 'padding' => 6 ) ) ) );

		$this->assertSame(
			'.wp-block-themeisle-blocks-font-awesome-icons {--icon-margin: 7px;--icon-padding: 6px;}',
			( new \ThemeIsle\GutenbergBlocks\CSS\Blocks\Font_Awesome_Icons_CSS() )->render_global_css()
		);
	}

	/**
	 * The global tablet and mobile widths of the Section apply in the media queries that the block uses.
	 */
	public function test_section_global_width_uses_media_queries(): void {
		$css = $this->render_global_css(
			Advanced_Columns_CSS::class,
			'themeisle-blocks/advanced-columns',
			array(
				'columnsWidth'       => '1200px',
				'columnsWidthTablet' => '700px',
				'columnsWidthMobile' => '300px',
			)
		);

		$this->assertSame(
			'.wp-block-themeisle-blocks-advanced-columns {--section-columns-width: 1200px;}'
			. '@media ( max-width: 960px ){.wp-block-themeisle-blocks-advanced-columns {--section-columns-width: 700px;}}'
			. '@media ( max-width: 600px ){.wp-block-themeisle-blocks-advanced-columns {--section-columns-width: 300px;}}',
			$css
		);

		// A block that syncs only the tablet width keeps its own mobile width.
		$block_css = ( new Advanced_Columns_CSS() )->render_css(
			array(
				'attrs' => array(
					'id'                 => 'wp-block-themeisle-blocks-advanced-columns-1',
					'isSynced'           => array( 'columnsWidthTablet' ),
					'columnsWidthTablet' => '900px',
					'columnsWidthMobile' => '350px',
				),
			)
		);

		$this->assertStringContainsString( '--columns-width: var( --section-columns-width );', $block_css );
		$this->assertStringNotContainsString( '900px', $block_css );
		$this->assertStringContainsString( '--columns-width: 350px;', $block_css );
	}

	/**
	 * Global spacing saved by Otter 1.7.5 is a number. The option has only the values that differ from the 1.7.5 defaults.
	 *
	 * @dataProvider blocks_provider
	 *
	 * @param class-string<Advanced_Column_CSS|Advanced_Columns_CSS> $renderer Renderer class.
	 * @param string                                                 $block    Block name.
	 * @param string                                                 $prefix   CSS variable prefix.
	 */
	public function test_global_spacing_from_old_versions_is_converted( string $renderer, string $block, string $prefix ): void {
		$linked = $this->render_global_css( $renderer, $block, array( 'padding' => 31, 'marginTop' => 41, 'paddingTablet' => 11 ) );

		$this->assertStringContainsString( "--$prefix-padding-top: 31px;--$prefix-padding-bottom: 31px;--$prefix-padding-left: 31px;--$prefix-padding-right: 31px;", $linked );
		$this->assertStringContainsString( "--$prefix-margin-top: 41px;--$prefix-margin-bottom: 20px;", $linked );
		$this->assertStringContainsString( "--$prefix-padding-top-tablet: 11px;", $linked );

		$unlinked = $this->render_global_css( $renderer, $block, array( 'paddingType' => 'unlinked', 'paddingTop' => 5, 'marginType' => 'linked', 'margin' => 42 ) );

		$this->assertStringContainsString( "--$prefix-padding-top: 5px;--$prefix-padding-bottom: 20px;", $unlinked );
		$this->assertStringContainsString( "--$prefix-margin-top: 42px;--$prefix-margin-bottom: 42px;", $unlinked );

		// A box saved later wins over the old numbers that are still in the option.
		$box   = array( 'top' => '1px', 'right' => '2px', 'bottom' => '3px', 'left' => '4px' );
		$mixed = $this->render_global_css( $renderer, $block, array( 'padding' => $box, 'paddingTop' => 5, 'marginTop' => 41 ) );

		$this->assertStringContainsString( "--$prefix-padding-top: 1px;--$prefix-padding-bottom: 3px;--$prefix-padding-left: 4px;--$prefix-padding-right: 2px;", $mixed );
		$this->assertStringContainsString( "--$prefix-margin-top: 41px;", $mixed );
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
			$this->assertStringContainsString( '--btn-pad-tablet: var( --form-btn-pad-tablet, var( --btn-pad ) );', $css, $label );
			$this->assertStringContainsString( '--btn-pad-mobile: var( --form-btn-pad-mobile, var( --btn-pad-tablet ) );', $css, $label );
			$this->assertStringNotContainsString( '3px', $css, $label );
		}
	}

	/**
	 * Each screen size syncs on its own: a synced size without a global value falls back to the larger size,
	 * and an unsynced size keeps its own value or prints nothing.
	 */
	public function test_form_button_padding_syncs_each_screen_size_separately(): void {
		$own = array( 'top' => '3px', 'right' => '3px', 'bottom' => '3px', 'left' => '3px' );

		$own_mobile = ( new Form_CSS() )->render_css(
			array(
				'attrs' => array(
					'id'                  => 'wp-block-themeisle-blocks-form-own',
					'isSynced'            => array( 'buttonPadding', 'buttonPaddingTablet' ),
					'buttonPaddingMobile' => $own,
				),
			)
		);

		$this->assertStringContainsString( '--btn-pad-tablet: var( --form-btn-pad-tablet, var( --btn-pad ) );', $own_mobile );
		$this->assertStringContainsString( '--btn-pad-mobile: 3px 3px 3px 3px;', $own_mobile );

		$synced_mobile = ( new Form_CSS() )->render_css(
			array(
				'attrs' => array(
					'id'            => 'wp-block-themeisle-blocks-form-mob',
					'isSynced'      => array( 'buttonPaddingMobile' ),
					'buttonPadding' => $own,
				),
			)
		);

		$this->assertStringContainsString( '--btn-pad: 3px 3px 3px 3px;', $synced_mobile );
		$this->assertStringNotContainsString( '--btn-pad-tablet:', $synced_mobile );
		$this->assertStringContainsString( '--btn-pad-mobile: var( --form-btn-pad-mobile, var( --btn-pad-tablet ) );', $synced_mobile );

		$own_tablet = ( new Form_CSS() )->render_css(
			array(
				'attrs' => array(
					'id'                  => 'wp-block-themeisle-blocks-form-tab',
					'isSynced'            => array( 'buttonPadding' ),
					'buttonPaddingTablet' => $own,
				),
			)
		);

		$this->assertStringContainsString( '--btn-pad-tablet: 3px 3px 3px 3px;', $own_tablet );
	}
}
