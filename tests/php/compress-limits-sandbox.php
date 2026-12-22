<?php
/**
 * Standalone sandbox for CSS_Handler::compress() when PCRE limits stop its open blocks from being counted.
 *
 * Needs its own process: PCRE keeps patterns compiled under the earlier limits for the whole request.
 *
 * Run without WordPress:
 *   php -d pcre.jit=0 -d pcre.backtrack_limit=1 compress-limits-sandbox.php <css>
 *
 * @package gutenberg-blocks
 */

$plugin_dir = dirname( dirname( __DIR__ ) );

/**
 * Minimal stub of the WordPress function.
 *
 * @param string $value Slashed value.
 * @return string
 */
function wp_unslash( $value ) {
	return stripslashes( $value );
}

foreach ( array( 'Colors', 'Utils', 'Minifier' ) as $class_name ) {
	require $plugin_dir . '/vendor/tubalmartin/cssmin/src/' . $class_name . '.php';
}

require $plugin_dir . '/inc/class-base-css.php';
require $plugin_dir . '/inc/css/class-css-handler.php';

echo 'RESULT:' . \ThemeIsle\GutenbergBlocks\CSS\CSS_Handler::compress( $argv[1] ) . "\n";
