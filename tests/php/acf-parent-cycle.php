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

/**
 * Format a value as ACF does: a WYSIWYG field runs through `acf_the_content`.
 *
 * @param array $field Field from the test-controlled ACF map.
 * @return array
 */
function otter_test_format_acf_field( $field ) {
	if ( isset( $field['type'], $field['value'] ) && 'wysiwyg' === $field['type'] ) {
		$field['value'] = apply_filters( 'acf_the_content', $field['value'] );
	}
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
		return $format ? otter_test_format_acf_field( $field ) : $field;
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
		return otter_test_format_acf_field( $GLOBALS['otter_test_acf_fields'][ $selector ] )['value'];
	}
}

// Minimal marker so `class_exists( 'ACF' )`-gated branches run under tests; no behavior of its own.
if ( ! class_exists( 'ACF' ) ) {
	class ACF {} // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
}

define( 'OTTER_TEST_ACF_GET_FIELD_STUB', true );
