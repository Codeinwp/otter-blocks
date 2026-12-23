<?php
/**
 * Request Data Handling.
 *
 * @package ThemeIsle\GutenbergBlocks\Integration
 */

namespace ThemeIsle\GutenbergBlocks\Integration;

/**
 * Class Form_Field_Option_Data
 *
 * The shapes follow the REST schema of the `themeisle_blocks_form_fields_option` option
 * (see Options_Settings::register_settings()). Extra keys can occur.
 *
 * @phpstan-type FieldOptionName 'maxFileSize'|'allowedFileTypes'|'saveFiles'|'maxFilesNumber'
 * @phpstan-type FieldOptions array{
 *     maxFileSize?: string|int|float,
 *     allowedFileTypes?: array<array-key, string>,
 *     saveFiles?: string,
 *     maxFilesNumber?: string|int|float,
 *     ...<string, mixed>
 * }
 * @phpstan-type StripeProductInfo array{product: string, price: string, quantity?: int|float|string, ...<string, mixed>}
 *
 * @package ThemeIsle\GutenbergBlocks\Integration
 * @since 2.2.3
 */
class Form_Field_WP_Option_Data {

	/**
	 * The name of the field option.
	 *
	 * @var string
	 */
	protected $field_option_name = '';

	/**
	 * The type of the field option.
	 *
	 * @var string
	 */
	protected $field_option_type = '';

	/**
	 * The options of the field option.
	 *
	 * @var array
	 * @phpstan-var FieldOptions
	 */
	protected $options = array();

	/**
	 * The stripe data of the field option.
	 *
	 * @var array
	 * @phpstan-var StripeProductInfo|array{}
	 */
	protected $stripe_product_info = array();

	/**
	 * Form_Field_Option_Data constructor.
	 *
	 * @param string $field_option_name The name of the field option.
	 * @param string $field_option_type The type of the field option.
	 */
	public function __construct( $field_option_name = '', $field_option_type = '' ) {
		$this->field_option_name = $field_option_name;
		$this->field_option_type = $field_option_type;
	}

	/**
	 * Get the name of the field option.
	 *
	 * @return string
	 */
	public function get_name() {
		return $this->field_option_name;
	}

	/**
	 * Get the type of the field option.
	 *
	 * @return string
	 */
	public function get_type() {
		return $this->field_option_type;
	}

	/**
	 * Get the options of the field option.
	 *
	 * @return array
	 * @phpstan-return FieldOptions
	 */
	public function get_options() {
		return $this->options;
	}

	/**
	 * Get the option of the field option.
	 *
	 * @template TOption of FieldOptionName
	 * @param string $option_name The name of the option.
	 * @phpstan-param TOption $option_name
	 * @return mixed|null
	 * @phpstan-return FieldOptions[TOption]|null
	 */
	public function get_option( $option_name ) {

		if ( ! $this->has_option( $option_name ) ) {
			return null;
		}

		return $this->options[ $option_name ];
	}

	/**
	 * Get the stripe data of the field option.
	 *
	 * @return array The stripe data of the field option:
	 *      [
	 *          'product' => (string) The ID of the product,
	 *          'price' => (string) The price ID of the product,
	 *          'quantity' => (int) The quantity of the product to order
	 *      ]
	 * @phpstan-return StripeProductInfo|array{}
	 */
	public function get_stripe_product_info() {
		return $this->stripe_product_info;
	}

	/**
	 * Set the options of the field option.
	 *
	 * @param array $options The options of the field option.
	 * @phpstan-param FieldOptions $options
	 * @return void
	 */
	public function set_options( $options ) {
		$this->options = $options;
	}

	/**
	 * Set the type of the field option.
	 *
	 * @param string $field_option_type The type of the field option.
	 * @return void
	 */
	public function set_type( $field_option_type ) {
		$this->field_option_type = $field_option_type;
	}

	/**
	 * Set the name of the field option.
	 *
	 * @param string $field_option_name The name of the field option.
	 * @return void
	 */
	public function set_name( $field_option_name ) {
		$this->field_option_name = $field_option_name;
	}

	/**
	 * Set the stripe product data of the field option.
	 *
	 * @param array|mixed $stripe_product_info The stripe product data of the field option.
	 * @phpstan-param StripeProductInfo|mixed $stripe_product_info
	 * @return void
	 */
	public function set_stripe_product_info( $stripe_product_info ) {
		if ( ! is_array( $stripe_product_info ) ) {
			return;
		}

		if ( ! isset( $stripe_product_info['product'] ) || ! isset( $stripe_product_info['price'] ) ) {
			return;
		}

		$this->stripe_product_info = $stripe_product_info;
	}

	/**
	 * Check if the field option has the option.
	 *
	 * @param string $option_name The name of the option.
	 * @phpstan-param FieldOptionName $option_name
	 * @return bool
	 */
	public function has_option( $option_name ) {
		return isset( $this->options[ $option_name ] );
	}

	/**
	 * Check if the field option has options.
	 *
	 * @return bool
	 */
	public function has_options() {
		return ! empty( $this->options );
	}



	/**
	 * Check if the field option has type.
	 *
	 * @return bool
	 */
	public function has_type() {
		return ! empty( $this->field_option_type );
	}

	/**
	 * Check if the field option has name.
	 *
	 * @return bool
	 */
	public function has_name() {
		return ! empty( $this->field_option_name );
	}

	/**
	 * Check if the field option has stripe product data.
	 *
	 * @return bool
	 * @phpstan-assert-if-true StripeProductInfo $this->get_stripe_product_info()
	 */
	public function has_stripe_product_info() {
		return ! empty( $this->stripe_product_info );
	}
}
