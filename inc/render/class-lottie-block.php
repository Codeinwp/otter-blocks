<?php
/**
 * Lottie block.
 *
 * @package ThemeIsle\GutenbergBlocks\Render
 */

namespace ThemeIsle\GutenbergBlocks\Render;

/**
 * Class Lottie_Block
 */
class Lottie_Block {

	/**
	 * Block render function for server-side.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 *
	 * @return string
	 */
	public function render( $attributes ) {
		$url = self::get_animation_url( $attributes );

		if ( '' === $url ) {
			return '';
		}

		$is_dotlottie = '.lottie' === substr( $url, -7 );
		$trigger      = self::get_string( $attributes, 'trigger', 'none' );
		$background   = self::get_string( $attributes, 'backgroundColor', '' );

		if ( '' === $background ) {
			$background = self::get_string( $attributes, 'backgroundGradient', '' );
		}

		$html_attributes = array( 'trigger' => $trigger );

		if ( '' !== $background ) {
			$html_attributes['background'] = $background;
		}

		$aria_label = self::get_string( $attributes, 'ariaLabel', '' );

		if ( '' !== $aria_label ) {
			$html_attributes['aria-label'] = $aria_label;
		}

		$id = self::get_string( $attributes, 'id', '' );

		if ( '' !== $id ) {
			$html_attributes['id'] = $id;
		}

		if ( $is_dotlottie ) {
			$html_attributes['data-src'] = $url;
			// Light build: lottie-web without the expression engine.
			$html_attributes['light'] = true;
		} else {
			$html_attributes['src'] = $url;
		}

		if ( isset( $attributes['width'] ) && ( is_string( $attributes['width'] ) || is_int( $attributes['width'] ) || is_float( $attributes['width'] ) ) && '' !== $attributes['width'] ) {
			$html_attributes['width'] = $attributes['width'];
		}

		if ( 'scroll' !== $trigger ) {
			$direction = ! empty( $attributes['direction'] );
			$count     = self::get_number( $attributes, 'count', 0 );

			$html_attributes['autoplay']  = true;
			$html_attributes['loop']      = true;
			$html_attributes['count']     = $direction ? -$count : $count;
			$html_attributes['speed']     = self::get_number( $attributes, 'speed', 1 );
			$html_attributes['direction'] = $direction ? -1 : 1;
			$html_attributes['data-loop'] = empty( $attributes['loop'] ) ? 'false' : 'true';
			$html_attributes['mode']      = 'normal';

			if ( 'hover' === $trigger ) {
				$html_attributes['hover'] = 'hover';
			}
		}

		$tag = $is_dotlottie ? 'dotlottie-player' : 'lottie-player';

		return sprintf( '<%1$s %2$s></%1$s>', $tag, self::get_attributes_html( $html_attributes ) );
	}

	/**
	 * Return the block's animation URL, resolved by resolve_url().
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 *
	 * @return string
	 */
	public static function get_animation_url( $attributes ) {
		if ( ! isset( $attributes['file']['url'] ) || ! is_string( $attributes['file']['url'] ) ) {
			return '';
		}

		return self::resolve_url( $attributes['file']['url'] );
	}

	/**
	 * Return an animation source as an absolute http(s) URL, or an empty string.
	 *
	 * Root- and protocol-relative URLs (e.g. a protocol-relative upload_url_path) resolve against the site.
	 * Anything else without an http(s) scheme, inline JSON included, is rejected.
	 *
	 * @param string $url Animation source.
	 *
	 * @return string
	 */
	public static function resolve_url( $url ) {
		$url = trim( $url );

		if ( 0 === strpos( $url, '/' ) ) {
			$url = \WP_Http::make_absolute_url( $url, home_url( '/' ) );
		}

		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );

		if ( ! is_string( $scheme ) || ! in_array( strtolower( $scheme ), array( 'http', 'https' ), true ) ) {
			return '';
		}

		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * Read a string attribute.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $key Attribute name.
	 * @param string               $default_value Value when missing or not a string.
	 *
	 * @return string
	 */
	private static function get_string( $attributes, $key, $default_value ) {
		return isset( $attributes[ $key ] ) && is_string( $attributes[ $key ] ) ? $attributes[ $key ] : $default_value;
	}

	/**
	 * Read a numeric attribute.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $key Attribute name.
	 * @param int                  $default_value Value when missing or not numeric.
	 *
	 * @return int|float
	 */
	private static function get_number( $attributes, $key, $default_value ) {
		return isset( $attributes[ $key ] ) && is_numeric( $attributes[ $key ] ) ? 0 + $attributes[ $key ] : $default_value;
	}

	/**
	 * Build the element's attribute string after the block supports attributes.
	 *
	 * @param array<string, string|int|float|true> $html_attributes Attributes in output order; true renders a valueless attribute.
	 *
	 * @return string
	 */
	private static function get_attributes_html( $html_attributes ) {
		$html = array( get_block_wrapper_attributes() );

		foreach ( $html_attributes as $name => $value ) {
			if ( true === $value ) {
				$html[] = $name;
				continue;
			}

			$value  = in_array( $name, array( 'src', 'data-src' ), true ) ? esc_url( (string) $value, array( 'http', 'https' ) ) : esc_attr( (string) $value );
			$html[] = $name . '="' . $value . '"';
		}

		return trim( implode( ' ', $html ) );
	}
}
