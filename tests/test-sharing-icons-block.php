<?php
/**
 * Class Test_Sharing_Icons_Block
 *
 * @package gutenberg-blocks
 */

/**
 * Sharing Icons block tests: which icons the block renders.
 */
class Test_Sharing_Icons_Block extends WP_UnitTestCase {

	/**
	 * Values of the facebook attribute and whether the icon must show.
	 *
	 * @return array
	 */
	public function facebook_values() {
		return array(
			'true shows'                => array( 'true', true ),
			'false hides'               => array( 'false', false ),
			'active true object shows'  => array( '{"active":true}', true ),
			'active false object hides' => array( '{"active":false}', false ),
		);
	}

	/**
	 * Ensure an icon saved as a boolean or as an object follows its value (issue #3282).
	 *
	 * @dataProvider facebook_values
	 *
	 * @param string $facebook   JSON value of the facebook attribute.
	 * @param bool   $is_visible Whether the Facebook icon must show.
	 */
	public function test_icon_visibility_follows_saved_value( $facebook, $is_visible ) {
		$output = do_blocks( '<!-- wp:themeisle-blocks/sharing-icons {"id":"s1","facebook":' . $facebook . ',"twitter":{"active":false},"linkedin":{"active":false},"pinterest":{"active":false},"tumblr":{"active":false},"reddit":{"active":false}} /-->' );

		$this->assertStringContainsString( 'social-icons-wrap', $output );
		$this->assertSame( $is_visible, false !== strpos( $output, 'is-facebook' ) );
	}
}
