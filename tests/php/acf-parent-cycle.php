<?php
/**
 * ACF function fixture for cyclic parent traversal tests.
 *
 * @package otter-blocks
 */

/**
 * Return a field from the test-controlled ACF map.
 *
 * @param int|string $selector Field selector.
 * @return array|false
 */
function acf_get_field( $selector ) {
	return isset( $GLOBALS['otter_test_acf_fields'][ $selector ] ) ? $GLOBALS['otter_test_acf_fields'][ $selector ] : false;
}

// A WYSIWYG field runs through `acf_the_content`, as in ACF.
add_filter(
	'acf/format_value',
	function ( $value, $post_id, $field ) {
		return isset( $field['type'] ) && 'wysiwyg' === $field['type'] ? apply_filters( 'acf_the_content', $value ) : $value;
	},
	10,
	3
);

/**
 * Format a value with the per-request cache and the short-circuit filter of `acf_format_value()`.
 *
 * @param array $field   Field from the test-controlled ACF map.
 * @param mixed $post_id Post ID.
 * @return array
 */
function otter_test_format_acf_field( $field, $post_id ) {
	if ( ! isset( $field['value'] ) ) {
		return $field;
	}

	$check = apply_filters( 'acf/pre_format_value', null, $field['value'], $post_id, $field, false );
	if ( null !== $check ) {
		$field['value'] = $check;
		return $field;
	}

	$key = $post_id . ':' . $field['name'] . ':' . md5( serialize( $field['value'] ) );
	if ( ! isset( $GLOBALS['otter_test_acf_cache'][ $key ] ) ) {
		$GLOBALS['otter_test_acf_cache'][ $key ] = apply_filters( 'acf/format_value', $field['value'], $post_id, $field, false );
	}
	$field['value'] = $GLOBALS['otter_test_acf_cache'][ $key ];
	return $field;
}

if ( ! function_exists( 'get_field_object' ) ) {
	/**
	 * Return a field object from the test-controlled ACF map.
	 *
	 * @param int|string $selector Field selector.
	 * @param mixed      $post_id  Unused.
	 * @param bool       $format   Unused.
	 * @return array|false
	 */
	function get_field_object( $selector, $post_id = false, $format = true ) {
		if ( ! isset( $GLOBALS['otter_test_acf_fields'][ $selector ] ) ) {
			return false;
		}
		$field = $GLOBALS['otter_test_acf_fields'][ $selector ];
		return $format ? otter_test_format_acf_field( $field, $post_id ) : $field;
	}
}

if ( ! function_exists( 'get_field' ) ) {
	/**
	 * Return a field value from the test-controlled ACF map.
	 *
	 * @param int|string $selector Field selector.
	 * @param mixed      $post_id  Unused.
	 * @param bool       $format   Unused.
	 * @return mixed
	 */
	function get_field( $selector, $post_id = false, $format = true ) {
		if ( ! isset( $GLOBALS['otter_test_acf_fields'][ $selector ]['value'] ) ) {
			return null;
		}
		return otter_test_format_acf_field( $GLOBALS['otter_test_acf_fields'][ $selector ], $post_id )['value'];
	}
}

// Minimal marker so `class_exists( 'ACF' )`-gated branches run under tests; no behavior of its own.
if ( ! class_exists( 'ACF' ) ) {
	class ACF {} // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
}

define( 'OTTER_TEST_ACF_GET_FIELD_STUB', true );
