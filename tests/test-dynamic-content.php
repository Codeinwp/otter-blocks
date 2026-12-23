<?php
/**
 * Class CSS
 *
 * @package gutenberg-blocks
 */

use ThemeIsle\GutenbergBlocks\Plugins\Dynamic_Content;
use Yoast\PHPUnitPolyfills\Polyfills\AssertEqualsCanonicalizing;
use Yoast\PHPUnitPolyfills\Polyfills\AssertNotEqualsCanonicalizing;

if ( ! function_exists( 'acf_get_field' ) ) {
	require_once __DIR__ . '/php/acf-parent-cycle.php';
}

/**
 * Dynamic Content Test Case.
 */
class TestDynamicContent extends WP_UnitTestCase
{

	/**
	 * The block conditions instance.
	 *
	 * @var Dynamic_Content
	 */
	protected $dynamic_content;

	/**
	 * The block conditions instance.
	 *
	 * @var \ThemeIsle\OtterPro\Plugins\Dynamic_Content()
	 */
	protected $dynamic_content_pro;

	/**
	 * The test user ID.
	 *
	 * @var int
	 */
	protected $user_id;

	/**
	 * The test post ID.
	 *
	 * @var int
	 */
	protected $post_id;

	/**
	 * Set up the test.
	 */
	public function set_up() {
		parent::set_up();
		$this->dynamic_content     = new Dynamic_Content();
		$this->dynamic_content_pro = new \ThemeIsle\OtterPro\Plugins\Dynamic_Content();
		$this->user_id             = wp_create_user( 'test_user_deletion', 'userlogin', 'test@userrecover.com' );


		/**
		 * Create a test post.
		 */
		$this->post_id       = $this->factory()->post->create();
		$this->category_slug = 'test-category';
		$this->category_id   = $this->factory()->category->create(
			array(
				'name' => 'Test Category',
				'slug' => $this->category_slug,
			)
		);

		wp_update_post(
			array(
				'ID'            => $this->post_id,
				'post_author'   => $this->user_id,
				'post_type'     => 'post',
				'post_category' => array( $this->category_id ),
				'post_title'    => 'Test',
				'post_content'  => 'Test',
				'post_status'   => 'publish',
				'post_excerpt'  => 'Test',
			)
		);

		// Add some meta values to the post.
		update_post_meta( $this->post_id, 'test_meta', 'test' );

		// Add some meta to the user.
		update_user_meta( $this->user_id, 'test_meta', 'test' );

		// Set the post as the current post.
		$this->go_to( get_permalink( $this->post_id ) );
	}

	/**
	 * Tear down the test.
	 */
	public function tear_down() {
		unset( $GLOBALS['otter_test_acf_fields'] );
		wp_delete_user( $this->user_id, true );
		wp_delete_post( $this->post_id, true );
		wp_delete_term( $this->category_id, 'category' );
		parent::tear_down();
	}

	public function test_block_type_render_preserves_two_argument_callback_inputs(): void {
		$attributes = array( 'label' => '{otterDynamic?type=siteTitle}' );
		$content    = '<p>Original content</p>';
		$received   = null;
		$type       = register_block_type(
			'otter-test/two-argument-render',
			array(
				'attributes'      => array( 'label' => array( 'type' => 'string' ) ),
				'render_callback' => static function () use ( &$received ) {
					$received = func_get_args();
					return 'Rendered';
				},
			)
		);
		$original = WP_Block_Supports::$block_to_render;
		try {
			$this->assertSame( 'Rendered', $type->render( $attributes, $content ) );
			$this->assertSame( array( $attributes, $content ), $received );
			$this->assertSame( $original, WP_Block_Supports::$block_to_render );
		} finally {
			unregister_block_type( $type->name );
		}
	}

	public function test_legacy_widget_block_type_render_completes(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'core/legacy-widget' );
		$output = $type->render( array( 'idBase' => 'search', 'instance' => array() ) );

		$this->assertStringContainsString( '<form', $output );
		$this->assertStringContainsString( 'name="s"', $output );
		$this->assertStringNotContainsString( 'otterauthored', $output );
	}

	/**
	 * Test the Post ID query.
	 */
	public function test_post_id() {

		$post_id_query = '<p><o-dynamic data-type="postID">Post ID</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $post_id_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'postID', $result['type'] );
	}

	/**
	 * Test the Post Type query.
	 */
	public function test_post_type() {
		$post_type_query = '<p><o-dynamic data-type="postType">Post Type</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $post_type_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'postType', $result['type'] );
	}

	/**
	 * Test the Post Title query.
	 */
	public function test_post_title() {
		$post_title_query = '<p><o-dynamic data-type="postTitle">Post Title</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $post_title_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'postTitle', $result['type'] );
	}

	/**
	 * Test the Post Status query.
	 */
	public function test_post_status() {
		$post_status_query = '<p><o-dynamic data-type="postStatus">Post Status</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $post_status_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'postStatus', $result['type'] );
	}

	/**
	 * Test the Post Content query.
	 */
	public function test_post_content() {
		$post_content_query = '<p><o-dynamic data-type="postContent">Post Content</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $post_content_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'postContent', $result['type'] );
	}

	/**
	 * Test the Post Excerpt query.
	 */
	public function test_post_excerpt() {
		$post_excerpt_query = '<p><o-dynamic data-type="postExcerpt" data-length="500" data-before="before" data-after="after">Advanced Custom Fields</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $post_excerpt_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'postExcerpt', $result['type'] );
		$this->assertEquals( '500', $result['length'] );
		$this->assertEquals( 'before', $result['before'] );
		$this->assertEquals( 'after', $result['after'] );
	}

	/**
	 * Test the Post Date query.
	 */
	public function test_post_date() {
		$post_date_query = '<p><o-dynamic data-type="postDate">Post Date</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $post_date_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'postDate', $result['type'] );
	}

	/**
	 * Test the Post Time query.
	 */
	public function test_post_time() {
		$post_time_query = '<p><o-dynamic data-type="postTime" data-time-type="modified" data-time-format="custom" data-time-custom="H:i">Post Time</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $post_time_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'postTime', $result['type'] );
		$this->assertEquals( 'modified', $result['timeType'] );
		$this->assertEquals( 'custom', $result['timeFormat'] );
		$this->assertEquals( 'H:i', $result['timeCustom'] );
	}

	/**
	 * Test the Post Terms query.
	 */
	public function test_post_terms() {
		$post_terms_query = '<p><o-dynamic data-type="postTerms" data-term-type="custom" data-taxonomy="categories" data-term-separator="-" data-before="before" data-after="after">Post Terms</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $post_terms_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'postTerms', $result['type'] );
		$this->assertEquals( 'custom', $result['termType'] );
		$this->assertEquals( 'categories', $result['taxonomy'] );
		$this->assertEquals( '-', $result['termSeparator'] );
		$this->assertEquals( 'before', $result['before'] );
		$this->assertEquals( 'after', $result['after'] );
	}

	/**
	 * Test the Post Meta query.
	 */
	public function test_post_meta() {
		$post_meta_query = '<p><o-dynamic data-type="postMeta" data-meta-key="test" data-before="before" data-after="after">Post Custom Field</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $post_meta_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'postMeta', $result['type'] );
		$this->assertEquals( 'test', $result['metaKey'] );
		$this->assertEquals( 'before', $result['before'] );
		$this->assertEquals( 'after', $result['after'] );
	}

	/**
	 * Test the Advanced Custom Fields query.
	 */
	public function test_acf() {
		$acf_query = '<p><o-dynamic data-type="acf" data-meta-key="field_646f643a407bf" data-before="before" data-after="after">Advanced Custom Fields</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $acf_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'acf', $result['type'] );
		$this->assertEquals( 'field_646f643a407bf', $result['metaKey'] );
		$this->assertEquals( 'before', $result['before'] );
		$this->assertEquals( 'after', $result['after'] );
	}

	/**
	 * Test the Site Title query.
	 */
	public function test_site_title() {
		$site_title_query = '<p><o-dynamic data-type="siteTitle">Site Title</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $site_title_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'siteTitle', $result['type'] );
	}

	/**
	 * Test the Site Tagline query.
	 */
	public function test_site_tagline() {
		$site_tagline_query = '<p><o-dynamic data-type="siteTagline">Site Tagline</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $site_tagline_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'siteTagline', $result['type'] );
	}

	/**
	 * Test the Author Name query.
	 */
	public function test_author_name() {
		$author_name_query = '<p><o-dynamic data-type="authorName">Author Name</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $author_name_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'authorName', $result['type'] );
	}

	/**
	 * Test the Author Description query.
	 */
	public function test_author_description() {
		$author_description_query = '<p><o-dynamic data-type="authorDescription">Author Description</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $author_description_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'authorDescription', $result['type'] );
	}

	/**
	 * Test the Author Meta query.
	 */
	public function test_author_meta() {
		$author_meta_query = '<p><o-dynamic data-type="authorMeta" data-meta-key="display_name">Author Meta</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $author_meta_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'authorMeta', $result['type'] );
		$this->assertEquals( 'display_name', $result['metaKey'] );
	}

	/**
	 * Test the Logged In User Name query.
	 */
	public function test_logged_in_user_name() {
		$logged_in_user_name_query = '<p><o-dynamic data-type="loggedInUserName">Logged In User Name</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $logged_in_user_name_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'loggedInUserName', $result['type'] );
	}

	/**
	 * Test the Logged In User Description query.
	 */
	public function test_logged_in_user_description() {
		$logged_in_user_description_query = '<p><o-dynamic data-type="loggedInUserDescription">Logged In User Description</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $logged_in_user_description_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'loggedInUserDescription', $result['type'] );
	}

	/**
	 * Test for the Logged In User Email query.
	 */
	public function test_logged_in_user_email() {
		$logged_in_user_email_query = '<p><o-dynamic data-type="loggedInUserEmail">Logged In User Email</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $logged_in_user_email_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'loggedInUserEmail', $result['type'] );
	}

	/**
	 * Test the Logged In User Meta query.
	 */
	public function test_logged_in_user_meta() {
		$logged_in_user_meta_query = '<p><o-dynamic data-type="loggedInUserMeta" data-meta-key="description">Logged In User Meta</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $logged_in_user_meta_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'loggedInUserMeta', $result['type'] );
		$this->assertEquals( 'description', $result['metaKey'] );
	}

	/**
	 * Test the Archive Title query.
	 */
	public function test_archive_title() {
		$archive_title_query = '<p><o-dynamic data-type="archiveTitle">Archive Title</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $archive_title_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'archiveTitle', $result['type'] );
	}

	/**
	 * Test the Archive Title query with the prefix removed.
	 */
	public function test_archive_title_hide_prefix() {
		$archive_title_query = '<p><o-dynamic data-type="archiveTitle" data-hide-prefix="1">Archive Title</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $archive_title_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'archiveTitle', $result['type'] );
		$this->assertEquals( '1', $result['hidePrefix'] );
	}

	/**
	 * Test the Archive Title evaluation on a category archive.
	 */
	public function test_archive_title_evaluation() {
		$this->go_to( get_term_link( $this->category_id, 'category' ) );

		// Default behaviour keeps the prefix.
		$with_prefix_query = '<p><o-dynamic data-type="archiveTitle">Archive Title</o-dynamic></p>';
		$with_prefix       = $this->dynamic_content->apply_dynamic_content( $with_prefix_query );
		$this->assertStringContainsString( 'Test Category', $with_prefix );
		$this->assertStringContainsString( 'Category:', $with_prefix );

		// Enabling the toggle strips the prefix and leaves only the term name.
		$no_prefix_query = '<p><o-dynamic data-type="archiveTitle" data-hide-prefix="1">Archive Title</o-dynamic></p>';
		$no_prefix       = $this->dynamic_content->apply_dynamic_content( $no_prefix_query );
		$this->assertEquals( '<p>Test Category</p>', $no_prefix );
		$this->assertStringNotContainsString( 'Category:', $no_prefix );
	}

	/**
	 * Test the Archive Description query.
	 */
	public function test_archive_description() {
		$archive_description_query = '<p><o-dynamic data-type="archiveDescription">Archive Description</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $archive_description_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'archiveDescription', $result['type'] );
	}

	/**
	 * Test the Date query.
	 */
	public function test_date() {
		$date_query = '<p><o-dynamic data-type="date" data-date-format="custom" data-date-custom="l, F j, Y">Date</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $date_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'date', $result['type'] );
		$this->assertEquals( 'custom', $result['dateFormat'] );
		$this->assertEquals( 'l, F j, Y', $result['dateCustom'] );
	}

	/**
	 * Test the Time query.
	 */
	public function test_time() {
		$time_query = '<p><o-dynamic data-type="time" data-time-format="custom" data-time-custom="H:i">Time</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $time_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'time', $result['type'] );
		$this->assertEquals( 'custom', $result['timeFormat'] );
		$this->assertEquals( 'H:i', $result['timeCustom'] );
	}

	/**
	 * Test the Query String query.
	 */
	public function test_query_string() {
		$query_string_query = '<p><o-dynamic data-type="queryString" data-format="capitalize" data-parameter="action">Query String</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $query_string_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'queryString', $result['type'] );
		$this->assertEquals( 'capitalize', $result['format'] );
		$this->assertEquals( 'action', $result['parameter'] );
	}

	/**
	 * Test the Country query.
	 */
	public function test_country() {
		$country_query = '<p><o-dynamic data-type="country">Country</o-dynamic></p>';

		$result = array();
		$num    = Dynamic_Content::parse_dynamic_content_query( $country_query, $result );
		$this->assertTrue( boolval( $num ) );
		$result = $result[0];

		$this->assertEquals( 'country', $result['type'] );
	}

	/**
	 * Test the Post Id evaluation.
	 */
	public function test_post_id_evaluation() {
		// Set the post as the current post.
		$this->go_to( get_permalink( $this->post_id ) );

		$post_id_query = '<p><o-dynamic data-type="postID">Post ID</o-dynamic></p>';
		$result        = $this->dynamic_content->apply_dynamic_content( $post_id_query );

		$this->assertEquals( '<p>' . $this->post_id . '</p>', $result );
	}

	/**
	 * Test the Post Type evaluation.
	 */
	public function test_post_type_evaluation() {
		// Set the post as the current post.
		$this->go_to( get_permalink( $this->post_id ) );

		$post_type_query = '<p><o-dynamic data-type="postType">Post Type</o-dynamic></p>';
		$result          = $this->dynamic_content->apply_dynamic_content( $post_type_query );

		$this->assertEquals( '<p>post</p>', $result );
	}

	/**
	 * Test the Post Title evaluation.
	 */
	public function test_post_title_evaluation() {
		// Set the post as the current post.
		$this->go_to( get_permalink( $this->post_id ) );

		$post_title_query = '<p><o-dynamic data-type="postTitle">Post Title</o-dynamic></p>';
		$result           = $this->dynamic_content->apply_dynamic_content( $post_title_query );

		$this->assertEquals( '<p>Test</p>', $result );
	}

	/**
	 * Test the Post Status evaluation.
	 */
	public function test_post_status_evaluation() {
		// Set the post as the current post.
		$this->go_to( get_permalink( $this->post_id ) );

		$post_status_query = '<p><o-dynamic data-type="postStatus">Post Status</o-dynamic></p>';
		$result            = $this->dynamic_content->apply_dynamic_content( $post_status_query );

		$this->assertEquals( '<p>publish</p>', $result );
	}

	/**
	 * Test the Post Content evaluation.
	 */
	public function test_post_content_evaluation() {
		// Set the post as the current post.
		$this->go_to( get_permalink( $this->post_id ) );

		$post_content_query = '<p><o-dynamic data-type="postContent">Post Content</o-dynamic></p>';
		$result             = $this->dynamic_content->apply_dynamic_content( $post_content_query );

		$this->assertStringContainsString( '<p>Test</p>', $result );
	}

	/**
	 * Test the Post Excerpt evaluation.
	 */
	public function test_post_excerpt_evaluation() {
		// Set the post as the current post.
		$this->go_to( get_permalink( $this->post_id ) );

		$post_excerpt_query = '<p><o-dynamic data-type="postExcerpt" data-length="500" data-before="before-" data-after="-after">Advanced Custom Fields</o-dynamic></p>';
		$result             = $this->dynamic_content->apply_dynamic_content( $post_excerpt_query );

		$this->assertEquals( '<p>before-Test…-after</p>', $result );
	}

	/**
	 * Test the Logger In User Name evaluation.
	 */
	public function test_logged_in_user_name_evaluation() {
		// Set the user as the current user.
		wp_set_current_user( $this->user_id );

		$logged_in_user_name_query = '<p><o-dynamic data-type="loggedInUserName">Logged In User Name</o-dynamic></p>';
		$result                    = $this->dynamic_content->apply_dynamic_content( $logged_in_user_name_query );

		$this->assertEquals( '<p>test_user_deletion</p>', $result );
	}

	/**
	 * Test the Logger In User Description evaluation.
	 */
	public function test_logged_in_user_description_evaluation() {
		// Set the user as the current user.
		wp_set_current_user( $this->user_id );

		$logged_in_user_description_query = '<p><o-dynamic data-type="loggedInUserDescription">Logged In User Description</o-dynamic></p>';
		$result                           = $this->dynamic_content->apply_dynamic_content( $logged_in_user_description_query );

		$this->assertEquals( '<p></p>', $result );
	}

	/**
	 * Test the Logger In User Email evaluation.
	 */
	public function test_logged_in_user_email_evaluation() {
		// Set the user as the current user.
		wp_set_current_user( $this->user_id );

		$logged_in_user_email_query = '<p><o-dynamic data-type="loggedInUserEmail">Logged In User Email</o-dynamic></p>';
		$result                     = $this->dynamic_content->apply_dynamic_content( $logged_in_user_email_query );

		$this->assertEquals( '<p>test@userrecover.com</p>', $result );
	}

	/**
	 * Test he Date evaluation.
	 */
	public function test_date_evaluation() {
		// Set the user as the current user.
		wp_set_current_user( $this->user_id );

		$date_query = '<p><o-dynamic data-type="date" data-date-format="custom" data-date-custom="l, F j, Y">Date</o-dynamic></p>';
		$result     = $this->dynamic_content->apply_dynamic_content( $date_query );

		$this->assertEquals( '<p>' . date( 'l, F j, Y' ) . '</p>', $result );
	}

	/**
	 * Test the Time evaluation.
	 */
	public function test_time_evaluation() {
		// Set the user as the current user.
		wp_set_current_user( $this->user_id );

		$time_query = '<p><o-dynamic data-type="time" data-time-format="custom" data-time-custom="H:i">Time</o-dynamic></p>';
		$result     = $this->dynamic_content->apply_dynamic_content( $time_query );

		$this->assertEquals( '<p>' . date( 'H:i' ) . '</p>', $result );
	}

	/**
	 * Test the Author Name evaluation.
	 */
	public function test_author_name_evaluation() {
		// Set the user as the current user.
		wp_set_current_user( $this->user_id );

		$author_name_query = '<p><o-dynamic data-type="authorName">Author Name</o-dynamic></p>';
		$result            = $this->dynamic_content->apply_dynamic_content( $author_name_query );

		$this->assertEquals( '<p>test_user_deletion</p>', $result );
	}

	/**
	 * Test the Author Description evaluation.
	 */
	public function test_author_description_evaluation() {
		// Set the user as the current user.
		wp_set_current_user( $this->user_id );

		$author_description_query = '<p><o-dynamic data-type="authorDescription">Author Description</o-dynamic></p>';
		$result                   = $this->dynamic_content->apply_dynamic_content( $author_description_query );

		$this->assertEquals( '<p></p>', $result );
	}
	
	/**
	 * Test multiple dynamic content queries.
	 */
	public function test_multiple_dynamic_content_queries() {
		// Set the post as the current post.
		$this->go_to( get_permalink( $this->post_id ) );

		$multiple_queries = '<p>This is <o-dynamic data-type="postID">Post ID</o-dynamic></p><p><o-dynamic data-type="postType">Post Type</o-dynamic></p>';
		$result           = $this->dynamic_content->apply_dynamic_content( $multiple_queries );

		$this->assertEquals( '<p>This is ' . $this->post_id . '</p><p>post</p>', $result );
	}

	/**
	 * Test multiple dynamic content queries on a very long content.
	 */
	public function test_multiple_dynamic_content_queries_on_long_content() {
		// Set the post as the current post.
		$this->go_to( get_permalink( $this->post_id ) );

		$padding          = str_repeat( ' ', 10000 );
		$multiple_queries = '<p>This is <o-dynamic data-type="postID">Post ID</o-dynamic>' . $padding . '</p><p><o-dynamic data-type="postType">Post Type</o-dynamic></p>';
		$long_content     = str_repeat( $multiple_queries, 100 );
		$result           = $this->dynamic_content->apply_dynamic_content( $long_content );

		$this->assertStringContainsString( '<p>This is ' . $this->post_id . $padding . '</p><p>post</p>', $result );
	}

	/**
	 * A fallback image path outside the uploads directory must be rejected
	 * (prevents reading arbitrary images elsewhere under wp-content).
	 */
	public function test_get_safe_fallback_path_rejects_outside_uploads() {
		$outside = trailingslashit( WP_CONTENT_DIR ) . 'otter-fallback-outside.png';
		copy( __DIR__ . '/assets/test-img.png', $outside );

		$result = \ThemeIsle\GutenbergBlocks\Server\Dynamic_Content_Server::get_safe_fallback_path( $outside );

		unlink( $outside );

		$this->assertEquals( '', $result );
	}

	/**
	 * A fallback image inside the uploads directory is still accepted (feature intact).
	 */
	public function test_get_safe_fallback_path_allows_inside_uploads() {
		$uploads = wp_get_upload_dir();
		$inside  = trailingslashit( $uploads['basedir'] ) . 'otter-fallback-inside.png';
		copy( __DIR__ . '/assets/test-img.png', $inside );

		$expected = realpath( $inside );
		$result   = \ThemeIsle\GutenbergBlocks\Server\Dynamic_Content_Server::get_safe_fallback_path( $inside );

		unlink( $inside );

		$this->assertEquals( $expected, $result );
	}

	/**
	 * A traversal path resolving outside wp-content is rejected.
	 */
	public function test_get_safe_fallback_path_rejects_traversal() {
		$result = \ThemeIsle\GutenbergBlocks\Server\Dynamic_Content_Server::get_safe_fallback_path( '/etc/passwd' );
		$this->assertEquals( '', $result );
	}

	/**
	 * A non-IP forwarded header must not be returned (it flows into an outbound URL).
	 */
	public function test_get_client_ip_rejects_non_ip_forwarded_header() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = 'evil.com/../../inject';
		$ip                              = \ThemeIsle\OtterPro\Plugins\Dynamic_Content::get_client_ip();
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );

		$this->assertEquals( '', $ip );
	}

	/**
	 * A forwarded list yields the first valid client IP.
	 */
	public function test_get_client_ip_extracts_first_valid_ip_from_list() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.7, 10.0.0.1';
		$ip                              = \ThemeIsle\OtterPro\Plugins\Dynamic_Content::get_client_ip();
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );

		$this->assertEquals( '203.0.113.7', $ip );
	}

	/**
	 * Author meta must never expose the author's password hash.
	 */
	public function test_author_meta_does_not_leak_password_hash() {
		$password = get_the_author_meta( 'user_pass', $this->user_id );
		$this->assertNotEmpty( $password );

		$result = $this->dynamic_content_pro->evaluate_content(
			'fallback',
			array(
				'type'    => 'authorMeta',
				'context' => $this->post_id,
				'metaKey' => 'user_pass',
				'default' => 'fallback',
			)
		);

		$this->assertStringNotContainsString( $password, $result );
	}

	/**
	 * Author meta still returns allowed public fields.
	 */
	public function test_author_meta_returns_allowed_field() {
		$result = $this->dynamic_content_pro->evaluate_content(
			'fallback',
			array(
				'type'    => 'authorMeta',
				'context' => $this->post_id,
				'metaKey' => 'display_name',
				'default' => 'fallback',
			)
		);

		$this->assertEquals( 'test_user_deletion', $result );
	}

	/**
	 * Post meta must not expose protected (underscore-prefixed) keys.
	 */
	public function test_post_meta_does_not_leak_protected_key() {
		update_post_meta( $this->post_id, '_secret_key', 'super-secret-value' );

		$result = $this->dynamic_content_pro->evaluate_content(
			'fallback',
			array(
				'type'    => 'postMeta',
				'context' => $this->post_id,
				'metaKey' => '_secret_key',
				'default' => 'fallback',
			)
		);

		$this->assertStringNotContainsString( 'super-secret-value', $result );
	}

	/**
	 * Post meta still returns allowed public custom fields.
	 */
	public function test_post_meta_returns_allowed_key() {
		$result = $this->dynamic_content_pro->evaluate_content(
			'fallback',
			array(
				'type'    => 'postMeta',
				'context' => $this->post_id,
				'metaKey' => 'test_meta',
				'default' => 'fallback',
			)
		);

		$this->assertEquals( 'test', $result );
	}

	/**
	 * Logged-in user meta must not expose protected user secrets.
	 */
	public function test_logged_in_user_meta_does_not_leak_session_tokens() {
		wp_set_current_user( $this->user_id );
		update_user_meta( $this->user_id, 'session_tokens', 'secret-token-data' );

		$result = $this->dynamic_content_pro->evaluate_content(
			'fallback',
			array(
				'type'    => 'loggedInUserMeta',
				'metaKey' => 'session_tokens',
				'default' => 'fallback',
			)
		);

		$this->assertStringNotContainsString( 'secret-token-data', $result );
	}

	/**
	 * Invoke a private method on the PRO Dynamic_Content instance.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	private function invoke_pro_private( $method, $args ) {
		$reflection = new ReflectionMethod( \ThemeIsle\OtterPro\Plugins\Dynamic_Content::class, $method );
		$reflection->setAccessible( true );
		return $reflection->invokeArgs( $this->dynamic_content_pro, $args );
	}

	/**
	 * Sub-field values are collected across nested rows for a multi-segment path.
	 */
	public function test_collect_acf_sub_field_values_multi_segment_path() {
		$rows = array(
			array(
				'inner' => array(
					array( 'leaf' => 'alpha' ),
					array( 'leaf' => 'beta' ),
				),
			),
			array(
				'inner' => array(
					array( 'leaf' => 'gamma' ),
				),
			),
		);

		$values = $this->invoke_pro_private( 'collect_acf_sub_field_values', array( $rows, array( 'inner', 'leaf' ) ) );

		$this->assertEquals( array( 'alpha', 'beta', 'gamma' ), $values );
	}

	/**
	 * Non-string leaf values (ints, arrays, empty strings) are skipped.
	 */
	public function test_collect_acf_sub_field_values_skips_non_string_leaves() {
		$rows = array(
			array( 'field' => 'kept' ),
			array( 'field' => 42 ),
			array( 'field' => array( 'nested' => 'ignored' ) ),
			array( 'field' => '' ),
			array( 'other' => 'no match' ),
		);

		$values = $this->invoke_pro_private( 'collect_acf_sub_field_values', array( $rows, array( 'field' ) ) );

		$this->assertEquals( array( 'kept' ), $values );
	}

	/**
	 * An empty path returns an empty array (guard clause).
	 */
	public function test_collect_acf_sub_field_values_empty_path() {
		$rows = array( array( 'field' => 'value' ) );

		$values = $this->invoke_pro_private( 'collect_acf_sub_field_values', array( $rows, array() ) );

		$this->assertEquals( array(), $values );
	}

	/**
	 * Nested repeater recursion merges leaf values from all nested rows in order.
	 */
	public function test_collect_acf_sub_field_values_merges_nested_rows() {
		$rows = array(
			array(
				'nested' => array(
					array( 'leaf' => 'one' ),
					array( 'leaf' => 'two' ),
				),
			),
			array(
				// Intermediate value that is not an array is skipped.
				'nested' => 'not-an-array',
			),
			array(
				'nested' => array(
					array( 'leaf' => 'three' ),
					array( 'other' => 'skipped' ),
				),
			),
		);

		$values = $this->invoke_pro_private( 'collect_acf_sub_field_values', array( $rows, array( 'nested', 'leaf' ) ) );

		$this->assertEquals( array( 'one', 'two', 'three' ), $values );
	}

	/**
	 * Image sub-field collection keeps any non-empty value (arrays, ints, strings).
	 */
	public function test_collect_acf_sub_field_images_collects_across_rows() {
		$image_array = array(
			'ID'  => 12,
			'url' => 'https://example.com/a.png',
		);

		$rows = array(
			array( 'image' => $image_array ),
			array( 'image' => 34 ),
			array( 'image' => 'https://example.com/b.png' ),
			array( 'image' => 0 ), // Empty value skipped.
			array( 'other' => 'no match' ),
		);

		$values = $this->invoke_pro_private( 'collect_acf_sub_field_images', array( $rows, array( 'image' ) ) );

		$this->assertEquals( array( $image_array, 34, 'https://example.com/b.png' ), $values );
	}

	/**
	 * Image collection recurses through nested repeater rows and guards the empty path.
	 */
	public function test_collect_acf_sub_field_images_nested_recursion() {
		$rows = array(
			array(
				'gallery' => array(
					array( 'img' => 11 ),
					array( 'img' => 22 ),
				),
			),
			array(
				'gallery' => array(
					array( 'img' => 33 ),
				),
			),
		);

		$values = $this->invoke_pro_private( 'collect_acf_sub_field_images', array( $rows, array( 'gallery', 'img' ) ) );
		$this->assertEquals( array( 11, 22, 33 ), $values );

		$empty = $this->invoke_pro_private( 'collect_acf_sub_field_images', array( $rows, array() ) );
		$this->assertEquals( array(), $empty );
	}

	/**
	 * ACF parent relationships can be filtered into a cycle; value lookup must stop.
	 */
	public function test_acf_repeater_value_lookup_stops_at_parent_cycle() {
		if ( ! defined( 'OTTER_TEST_ACF_GET_FIELD_STUB' ) ) {
			$this->markTestSkipped( 'The ACF field lookup is controlled by an installed plugin.' );
		}

		$GLOBALS['otter_test_acf_fields'] = $this->cyclic_acf_fields();

		$result = $this->invoke_pro_private( 'get_acf_repeater_sub_field', array( 10, $this->post_id ) );

		$this->assertNull( $result );
	}

	/**
	 * Image lookup uses the same parent traversal and must stop at a cycle too.
	 */
	public function test_acf_repeater_image_lookup_stops_at_parent_cycle() {
		if ( ! defined( 'OTTER_TEST_ACF_GET_FIELD_STUB' ) ) {
			$this->markTestSkipped( 'The ACF field lookup is controlled by an installed plugin.' );
		}

		$GLOBALS['otter_test_acf_fields'] = $this->cyclic_acf_fields();

		$result = $this->invoke_pro_private( 'get_acf_repeater_sub_field_image', array( 10, $this->post_id ) );

		$this->assertSame( array(), $result );
	}

	/**
	 * Build two ACF field definitions whose parent IDs point at each other.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function cyclic_acf_fields() {
		return array(
			10 => array(
				'key'    => 'field_10',
				'name'   => 'leaf',
				'parent' => 20,
				'type'   => 'text',
			),
			20 => array(
				'key'    => 'field_20',
				'name'   => 'rows',
				'parent' => 10,
				'type'   => 'repeater',
			),
		);
	}

	/**
	 * A javascript: URL inside an ACF image array is neutralized by esc_url.
	 */
	public function test_get_attachment_url_strips_javascript_scheme() {
		$result = $this->invoke_pro_private( 'get_attachment_url', array( array( 'url' => 'javascript:alert(1)' ) ) );

		$this->assertStringNotContainsString( 'javascript:', $result );
	}

	/**
	 * A plain string URL passes through escaped.
	 */
	public function test_get_attachment_url_passes_string_url() {
		$result = $this->invoke_pro_private( 'get_attachment_url', array( 'https://example.com/image.png' ) );

		$this->assertEquals( 'https://example.com/image.png', $result );
	}

	/**
	 * An integer attachment ID resolves to the attachment URL.
	 */
	public function test_get_attachment_url_resolves_attachment_id() {
		$attachment_id = $this->factory()->attachment->create_object(
			'test-image.png',
			$this->post_id,
			array(
				'post_mime_type' => 'image/png',
				'post_type'      => 'attachment',
			)
		);

		$result = $this->invoke_pro_private( 'get_attachment_url', array( $attachment_id ) );

		$this->assertNotEmpty( $result );
		$this->assertEquals( esc_url( wp_get_attachment_url( $attachment_id ) ), $result );

		wp_delete_attachment( $attachment_id, true );
	}

	/**
	 * HTTP_CLIENT_IP takes precedence over HTTP_X_FORWARDED_FOR and REMOTE_ADDR.
	 */
	public function test_get_client_ip_header_precedence() {
		$original_remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : null;

		$_SERVER['HTTP_CLIENT_IP']       = '198.51.100.1';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.2';
		$_SERVER['REMOTE_ADDR']          = '198.51.100.3';

		$this->assertEquals( '198.51.100.1', \ThemeIsle\OtterPro\Plugins\Dynamic_Content::get_client_ip() );

		unset( $_SERVER['HTTP_CLIENT_IP'] );
		$this->assertEquals( '198.51.100.2', \ThemeIsle\OtterPro\Plugins\Dynamic_Content::get_client_ip() );

		unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
		$this->assertEquals( '198.51.100.3', \ThemeIsle\OtterPro\Plugins\Dynamic_Content::get_client_ip() );

		if ( null === $original_remote_addr ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $original_remote_addr;
		}
	}

	/**
	 * A valid IPv6 address is accepted.
	 */
	public function test_get_client_ip_accepts_ipv6() {
		$_SERVER['HTTP_CLIENT_IP'] = '2001:db8::1';
		$ip                        = \ThemeIsle\OtterPro\Plugins\Dynamic_Content::get_client_ip();
		unset( $_SERVER['HTTP_CLIENT_IP'] );

		$this->assertEquals( '2001:db8::1', $ip );
	}

	/**
	 * Protected meta key edge cases: empty, sensitive user fields (case-insensitive), and public keys.
	 */
	public function test_is_protected_meta_key_edge_cases() {
		$this->assertTrue( \ThemeIsle\OtterPro\Plugins\Dynamic_Content::is_protected_meta_key( '' ) );
		$this->assertTrue( \ThemeIsle\OtterPro\Plugins\Dynamic_Content::is_protected_meta_key( 'user_activation_key' ) );
		$this->assertTrue( \ThemeIsle\OtterPro\Plugins\Dynamic_Content::is_protected_meta_key( 'USER_PASS' ) );
		$this->assertFalse( \ThemeIsle\OtterPro\Plugins\Dynamic_Content::is_protected_meta_key( 'test_meta' ) );
	}

	/**
	 * postContent must render the context post, not whatever post the loop
	 * globals happen to point at (issue #2929: the context ID was passed to
	 * get_the_content() as $more_link_text, so the post argument stayed null).
	 */
	public function test_post_content_uses_context_not_loop_globals() {
		$other_id = $this->factory()->post->create(
			array(
				'post_title'   => 'Other',
				'post_content' => 'Other post content',
				'post_status'  => 'publish',
			)
		);

		$this->go_to( get_permalink( $this->post_id ) );

		// A secondary loop (page builder, related-posts widget) that forgot wp_reset_postdata().
		$query = new WP_Query( array( 'p' => $other_id ) );
		while ( $query->have_posts() ) {
			$query->the_post();
		}

		$result = $this->dynamic_content->apply_dynamic_content( '<p><o-dynamic data-type="postContent">Post Content</o-dynamic></p>' );

		wp_reset_postdata();
		wp_delete_post( $other_id, true );

		$this->assertStringNotContainsString( 'Other post content', $result );
		$this->assertStringContainsString( 'Test', $result );
	}

	/**
	 * A clobbered $pages loop global (theme templates are included at global
	 * scope, so any template-level $pages variable overwrites it) must not
	 * surface "Undefined array key -1" from post-template.php nor swallow the
	 * content (issue #2929).
	 */
	public function test_post_content_survives_corrupted_pages_global() {
		$this->go_to( get_permalink( $this->post_id ) );

		// Fire the loop so did_action( 'the_post' ) is truthy, then corrupt the global.
		$query = new WP_Query( array( 'p' => $this->post_id ) );
		while ( $query->have_posts() ) {
			$query->the_post();
		}
		$GLOBALS['pages'] = array();

		$captured = array();
		set_error_handler(
			function ( $errno, $errstr ) use ( &$captured ) {
				$captured[] = $errstr;
				return true;
			}
		);

		$result = $this->dynamic_content->apply_dynamic_content( '<p><o-dynamic data-type="postContent">Post Content</o-dynamic></p>' );

		restore_error_handler();
		wp_reset_postdata();

		$page_warnings = array_filter(
			$captured,
			function ( $message ) {
				return false !== strpos( $message, 'Undefined' ) || false !== strpos( $message, 'preg_match' );
			}
		);

		$this->assertSame( array(), array_values( $page_warnings ) );
		$this->assertStringContainsString( 'Test', $result );
	}

	/**
	 * The infinite-loop guard in mark_exceptions() must inspect the context
	 * post. When the context post nests a postContent tag the guard has to fire
	 * even though the loop-global post is clean (issue #2929: the guard read the
	 * loop global, so the nested tag went undetected and recursed).
	 */
	public function test_post_content_guard_detects_nested_tag_in_context_post() {
		$nested_id = $this->factory()->post->create(
			array(
				'post_title'   => 'Nested',
				'post_content' => 'Before <o-dynamic data-type="postContent">Post Content</o-dynamic> after',
				'post_status'  => 'publish',
			)
		);

		$clean_id = $this->factory()->post->create(
			array(
				'post_title'   => 'Clean loop global',
				'post_content' => 'Clean loop global content',
				'post_status'  => 'publish',
			)
		);

		// Context = the nested post, loop global = the clean post.
		$this->go_to( get_permalink( $nested_id ) );

		$query = new WP_Query( array( 'p' => $clean_id ) );
		while ( $query->have_posts() ) {
			$query->the_post();
		}

		$data      = array(
			'type'    => 'postContent',
			'context' => $nested_id,
		);
		$marked    = $this->dynamic_content->mark_exceptions( $data );
		$guard_key = $this->dynamic_content->get_exception_key( $data, $nested_id );

		// Asserted before rendering on purpose: an unfired guard makes
		// apply_dynamic_content() recurse until the process dies, so this has to
		// fail fast rather than hang.
		$this->assertArrayHasKey( $guard_key, $marked );

		$result = $this->dynamic_content->apply_dynamic_content( '<p><o-dynamic data-type="postContent">Post Content</o-dynamic></p>' );

		wp_reset_postdata();
		wp_delete_post( $nested_id, true );
		wp_delete_post( $clean_id, true );

		// Guard fired: the tag resolves to an empty string instead of recursing.
		$this->assertSame( '<p></p>', $result );
		$this->assertStringNotContainsString( 'Clean loop global content', $result );
	}

	/**
	 * The mirror case: a nested postContent tag in the loop-global post must not
	 * blank out a clean context post (issue #2929).
	 */
	public function test_post_content_guard_ignores_nested_tag_in_loop_global() {
		$nested_id = $this->factory()->post->create(
			array(
				'post_title'   => 'Nested loop global',
				'post_content' => 'Before <o-dynamic data-type="postContent">Post Content</o-dynamic> after',
				'post_status'  => 'publish',
			)
		);

		// Context = the clean post from set_up(), loop global = the nested post.
		$this->go_to( get_permalink( $this->post_id ) );

		$query = new WP_Query( array( 'p' => $nested_id ) );
		while ( $query->have_posts() ) {
			$query->the_post();
		}

		$data      = array(
			'type'    => 'postContent',
			'context' => $this->post_id,
		);
		$marked    = $this->dynamic_content->mark_exceptions( $data );
		$guard_key = $this->dynamic_content->get_exception_key( $data, $this->post_id );

		$this->assertArrayNotHasKey( $guard_key, $marked );

		$result = $this->dynamic_content->apply_dynamic_content( '<p><o-dynamic data-type="postContent">Post Content</o-dynamic></p>' );

		wp_reset_postdata();
		wp_delete_post( $nested_id, true );

		// Guard did not fire: the context post's own content is still rendered.
		$this->assertStringContainsString( 'Test', $result );
	}


	/**
	 * A dynamic link token must not consume the quote closing its attribute, or a
	 * comment author name printed after it becomes markup.
	 */
	public function test_dynamic_link_button_keeps_attribute_boundary(): void {
		$double = '<a class="wp-block-latest-comments__comment-author" href="http://attacker.example/#otterDynamicLink">Eve" autofocus onfocus=alert(1) x</a>';
		$single = "<a href='http://attacker.example/#otterDynamicLink'>Eve' autofocus onfocus=alert(1) x</a>";

		$this->assertNoInjectedAttributes( $this->dynamic_content->apply_dynamic_link_button( $double ) );
		$this->assertNoInjectedAttributes( $this->dynamic_content->apply_dynamic_link_button( $single ) );

		$link = new WP_HTML_Tag_Processor( $this->dynamic_content->apply_dynamic_link_button( '<a href="#otterDynamicLink?type=siteURL&#038;context=query">Go</a>' ) );
		$link->next_tag();
		$this->assertSame( get_site_url(), $link->get_attribute( 'href' ) );
	}

	/**
	 * Resolved link values are URL-escaped, as the Pro post meta link returns raw meta.
	 */
	public function test_dynamic_link_button_escapes_resolved_url(): void {
		add_filter(
			'otter_blocks_evaluate_dynamic_content_link',
			function (): string {
				return 'javascript:alert(1)';
			}
		);

		$link = new WP_HTML_Tag_Processor( $this->dynamic_content->apply_dynamic_link_button( '<a href="#otterDynamicLink?type=postMetaURL&amp;metaKey=link">Go</a>' ) );
		$link->next_tag();

		$this->assertStringNotContainsString( 'javascript:', (string) $link->get_attribute( 'href' ) );
	}

	/**
	 * The dynamic image rewrite matches the REST URL itself, so a comment linking to
	 * it must not break out of its attribute either.
	 */
	public function test_dynamic_image_keeps_attribute_boundary(): void {
		$markup = '<a class="wp-block-latest-comments__comment-author" href="' . get_rest_url( null, 'otter/v1/dynamic' ) . '">Eve" autofocus onfocus=alert(1) x</a>';

		$this->assertNoInjectedAttributes( $this->dynamic_content->apply_dynamic_images( $markup ) );

		$this->set_permalink_structure( '/%postname%/' );
		try {
			$src   = get_rest_url( null, 'otter/v1' ) . '/dynamic/?type=author&amp;context=' . $this->post_id . '&amp;uid=abc';
			$image = new WP_HTML_Tag_Processor( $this->dynamic_content->apply_dynamic_images( '<img src="' . $src . '" alt="Hero">' ) );
		} finally {
			$this->set_permalink_structure( '' );
		}
		$image->next_tag();
		$this->assertSame( get_avatar_url( (int) get_post_field( 'post_author', $this->post_id ) ), $image->get_attribute( 'src' ) );
		$this->assertSame( 'Hero', $image->get_attribute( 'alt' ) );
	}

	/**
	 * A magic tag opened inside an attribute must not close on text after it.
	 */
	public function test_dynamic_magic_tag_keeps_attribute_boundary(): void {
		$markup = '<p title="x{otterDynamic">y=1}" autofocus onfocus=alert(1) x {otterDynamic?type=siteTitle}</p>';
		$result = $this->dynamic_content->apply_dynamic_magic_tags( $markup );

		$this->assertNoInjectedAttributes( $result );
		$this->assertStringContainsString( get_bloginfo( 'name' ), $result );
	}

	/**
	 * Link and image tokens keep meta keys with spaces, which the editor saves unencoded.
	 */
	public function test_dynamic_tokens_keep_spaced_meta_keys(): void {
		$keys    = array();
		$capture = function ( $value, array $data ) use ( &$keys ) {
			if ( isset( $data['metaKey'] ) ) {
				$keys[] = $data['metaKey'];
			}
			if ( isset( $data['meta'] ) ) {
				$keys[] = $data['meta'];
			}

			return $value;
		};
		add_filter( 'otter_blocks_evaluate_dynamic_content_link', $capture, 10, 2 );
		add_filter( 'otter_blocks_evaluate_dynamic_content_media_content', $capture, 10, 2 );

		$this->dynamic_content->apply_dynamic_link_button( '<a href="#otterDynamicLink?type=postMetaURL&amp;metaKey=my key">Go</a>' );

		$this->set_permalink_structure( '/%postname%/' );
		try {
			$this->dynamic_content->apply_dynamic_images( '<img src="' . get_rest_url( null, 'otter/v1' ) . '/dynamic/?type=postMeta&amp;meta=my key&amp;context=' . $this->post_id . '">' );
		} finally {
			$this->set_permalink_structure( '' );
		}

		$this->assertSame( array( 'my key', 'my key' ), $keys );
	}

	/**
	 * Values holding preg replacement backreference sequences.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function backreference_values(): array {
		$backslash = chr( 92 );

		return array(
			'dollar amount' => array( 'Headphones under $100' ),
			'whole match'   => array( '$0 off' ),
			'braced'        => array( '${1} deal' ),
			'backslash'     => array( $backslash . '1 deal' ),
		);
	}

	/**
	 * @dataProvider backreference_values
	 */
	public function test_linked_dynamic_value_keeps_backreference_sequences( string $value ): void {
		add_filter(
			'otter_blocks_evaluate_dynamic_content_text',
			function () use ( $value ): string {
				return $value;
			}
		);
		add_filter(
			'otter_blocks_evaluate_dynamic_content_link',
			function (): string {
				return 'https://one.example';
			}
		);

		$result = $this->dynamic_content->apply_dynamic_content( '<p><o-dynamic data-type="otterTestText"><o-dynamic-link data-type="otterTestLink">Go</o-dynamic-link></o-dynamic></p>' );

		$this->assertSame( 1, preg_match_all( '/<a\b[^>]*>(.*?)<\/a>/s', $result, $anchors ), $result );
		$this->assertSame( $value, html_entity_decode( $anchors[1][0], ENT_QUOTES ) );
	}

	/**
	 * @dataProvider backreference_values
	 */
	public function test_linked_dynamic_list_keeps_backreference_sequences( string $value ): void {
		add_filter(
			'otter_blocks_evaluate_dynamic_content_text',
			function () use ( $value ): array {
				return array( $value, 'Two' );
			}
		);
		add_filter(
			'otter_blocks_evaluate_dynamic_content_link',
			function (): array {
				return array( 'https://one.example', 'https://two.example' );
			}
		);

		$result = $this->dynamic_content->apply_dynamic_content( '<p><o-dynamic data-type="otterTestList"><o-dynamic-link data-type="otterTestLink">Go</o-dynamic-link></o-dynamic></p>' );

		$this->assertSame( 2, preg_match_all( '/<a\b[^>]*>(.*?)<\/a>/s', $result, $anchors ), $result );
		$this->assertSame( array( $value, 'Two' ), array_map( 'html_entity_decode', $anchors[1] ) );
	}

	/**
	 * Renderers that print a post's title, excerpt or featured image alt.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function post_value_renderers(): array {
		return array(
			'core post title'     => array( 'post-title' ),
			'core post excerpt'   => array( 'post-excerpt' ),
			'core featured image' => array( 'post-featured-image' ),
			'posts grid'          => array( 'posts-grid' ),
			'sharing icons'       => array( 'sharing-icons' ),
		);
	}

	/**
	 * @dataProvider post_value_renderers
	 */
	public function test_post_value_markers_stay_literal_when_rendered( string $renderer ): void {
		wp_set_current_user( self::factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$tag     = '{otterDynamic?type=loggedInUserEmail}';
		$link    = '#otterDynamicLink?type=siteURL';
		$value   = $tag . ' ' . $link;
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => $value,
				'post_excerpt' => $value,
			)
		);
		$thumb   = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $post_id );
		update_post_meta( $thumb, '_wp_attachment_image_alt', $value );
		set_post_thumbnail( $post_id, $thumb );

		global $post;
		$post = get_post( $post_id );
		setup_postdata( $post );

		if ( 'posts-grid' === $renderer ) {
			WP_Block_Supports::init();
			WP_Block_Supports::$block_to_render = array( 'blockName' => 'themeisle-blocks/posts-grid' );

			$html = ( new \ThemeIsle\GutenbergBlocks\Render\Posts_Grid_Block() )->render(
				array(
					'id'                   => 'wp-block-themeisle-blocks-posts-grid-marker',
					'className'            => '',
					'columns'              => 1,
					'style'                => 'grid',
					'postTypes'            => array( 'post' ),
					'template'             => array( 'title', 'description' ),
					'postsToShow'          => 5,
					'order'                => 'desc',
					'orderBy'              => 'date',
					'offset'               => 0,
					'displayReadMoreLink'  => false,
					'hasPagination'        => false,
					'imageSize'            => 'full',
					'displayFeaturedImage' => true,
					'displayTitle'         => true,
					'titleTag'             => 'h5',
					'displayDescription'   => true,
					'excerptLength'        => 100,
				)
			);
		} elseif ( 'sharing-icons' === $renderer ) {
			$attributes = array_fill_keys( array_keys( \ThemeIsle\GutenbergBlocks\Render\Sharing_Icons_Block::get_social_profiles( 'query' ) ), 1 );

			$html = ( new \ThemeIsle\GutenbergBlocks\Render\Sharing_Icons_Block() )->render( array( 'context' => 'query' ) + $attributes );
		} else {
			$block = parse_blocks( '<!-- wp:' . $renderer . ' /-->' )[0];
			$html  = ( new WP_Block(
				$block,
				array(
					'postId'   => $post_id,
					'postType' => 'post',
				)
			) )->render();
		}

		$group  = parse_blocks( '<!-- wp:group /-->' )[0];
		$output = apply_filters( 'render_block', '<div>' . $html . '</div>', $group, new WP_Block( $group ) );
		$text   = html_entity_decode( $output, ENT_QUOTES );

		$this->assertStringNotContainsString( 'viewer@example.org', $output );
		$this->assertStringContainsString( 'otterDynamicLink?type=siteURL', $text, $output );
		if ( 'sharing-icons' !== $renderer ) {
			$this->assertStringContainsString( $tag, $text, $output );
		}

		wp_reset_postdata();
	}

	public function test_archive_title_markers_stay_literal_in_sharing_icons(): void {
		wp_set_current_user( self::factory()->user->create( array( 'user_email' => 'viewer@example.org' ) ) );

		$tag_id = self::factory()->tag->create( array( 'name' => 'Deals #otterDynamicLink?type=siteURL' ) );
		self::factory()->post->create( array( 'tags_input' => array( $tag_id ) ) );
		$this->go_to( get_tag_link( $tag_id ) );

		$html   = ( new \ThemeIsle\GutenbergBlocks\Render\Sharing_Icons_Block() )->render( array_fill_keys( array_keys( \ThemeIsle\GutenbergBlocks\Render\Sharing_Icons_Block::get_social_profiles() ), 1 ) );
		$group  = parse_blocks( '<!-- wp:group /-->' )[0];
		$output = apply_filters( 'render_block', '<div>' . $html . '</div>', $group, new WP_Block( $group ) );

		$this->assertTrue( is_archive() );
		$this->assertStringContainsString( 'otterDynamicLink?type=siteURL', html_entity_decode( $output, ENT_QUOTES ), $output );
	}

	/**
	 * Repeater values clone the content and swap each link token in full, without leaving its attribute.
	 */
	public function test_dynamic_content_array_value_replaces_link_tokens(): void {
		add_filter(
			'otter_blocks_evaluate_dynamic_content_text',
			function (): array {
				return array( 'One', 'Two' );
			}
		);
		add_filter(
			'otter_blocks_evaluate_dynamic_content_link',
			function (): array {
				return array( 'https://one.example', 'https://two.example' );
			}
		);

		$result = $this->dynamic_content->apply_dynamic_content( "<a href='#otterDynamicLink?type=otterTestLink&amp;metaKey=my key'>Eve' autofocus onfocus=alert(1) x</a><o-dynamic data-type=\"otterTestList\">Value</o-dynamic>" );

		$processor = new WP_HTML_Tag_Processor( $result );
		foreach ( array( 'https://one.example', 'https://two.example' ) as $expected ) {
			$this->assertTrue( $processor->next_tag( 'a' ), $result );
			$this->assertSame( $expected, $processor->get_attribute( 'href' ) );
			$this->assertNull( $processor->get_attribute( 'onfocus' ), $result );
		}
		$this->assertStringContainsString( 'One', $result );
		$this->assertStringContainsString( 'Two', $result );
	}

	/**
	 * Every resolved repeater link is URL-escaped.
	 */
	public function test_dynamic_link_button_escapes_each_resolved_url(): void {
		add_filter(
			'otter_blocks_evaluate_dynamic_content_link',
			function (): array {
				return array( 'javascript:alert(1)', 'https://ok.example' );
			}
		);

		$this->assertSame(
			array( '', 'https://ok.example' ),
			$this->dynamic_content->apply_link_button( array( '#otterDynamicLink?type=otterTestLink' ) )
		);
	}

	/**
	 * A magic tag inside an attribute is attribute-escaped, as the values it resolves to are raw.
	 */
	public function test_dynamic_magic_tag_value_is_escaped_in_attribute(): void {
		$name      = 'Safe" autofocus onfocus=alert(1) x="';
		$author_id = self::factory()->user->create(
			array(
				'role'         => 'contributor',
				'display_name' => $name,
			)
		);
		$this->go_to( get_permalink( self::factory()->post->create( array( 'post_author' => $author_id ) ) ) );

		$result = $this->dynamic_content->apply_dynamic_magic_tags( "<p title=\"{otterDynamic?type=authorName}\" data-x='{otterDynamic?type=authorName}'>{otterDynamic?type=authorName}</p>" );

		$this->assertNoInjectedAttributes( $result );

		$processor = new WP_HTML_Tag_Processor( $result );
		$processor->next_tag();
		$this->assertSame( $name, $processor->get_attribute( 'title' ) );
		$this->assertSame( $name, $processor->get_attribute( 'data-x' ) );
		$this->assertStringContainsString( '>' . $name . '</p>', $result );
	}

	public function test_comment_magic_tag_does_not_create_script_link(): void {
		wp_set_current_user( 0 );
		update_option( 'comment_registration', 0 );
		update_option( 'require_name_email', 0 );
		wp_update_post( array( 'ID' => $this->post_id, 'comment_status' => 'open' ) );

		$comment = wp_handle_comment_submission(
			array(
				'comment_post_ID' => $this->post_id,
				'author'          => 'Visitor',
				'comment'         => '<a href="{otterDynamic?x=/?&default=javascript:alert(1)}">Comment link</a>',
			)
		);
		$this->assertInstanceOf( WP_Comment::class, $comment );
		$this->assertStringContainsString( '{otterDynamic?', $comment->comment_content );
		wp_set_comment_status( $comment->comment_ID, 'approve' );

		$block = new WP_Block(
			array( 'blockName' => 'core/comment-content', 'attrs' => array() ),
			array( 'commentId' => (int) $comment->comment_ID )
		);
		$result = do_blocks( '<!-- wp:group --><div class="wp-block-group">' . $block->render() . '</div><!-- /wp:group -->' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag( 'a' ), $result );
		$this->assertNotSame( 'javascript:alert(1)', $processor->get_attribute( 'href' ), $result );
	}

	public function test_contributor_magic_tag_does_not_create_script_link(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$post_id = self::factory()->post->create(
			array(
				'post_content' => '<!-- wp:paragraph --><p><a href="{otterDynamic?x=/?&default=javascript:alert(1)}">Post link</a></p><!-- /wp:paragraph -->',
			)
		);
		$content = get_post_field( 'post_content', $post_id );
		$this->assertStringContainsString( '{otterDynamic?', $content );
		$result = do_blocks( $content );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag( 'a' ), $result );
		$this->assertSame( '', (string) $processor->get_attribute( 'href' ), $result );
	}

	public function test_magic_tags_sanitize_every_uri_attribute(): void {
		add_filter( 'wp_kses_uri_attributes', function ( $attributes ) {
			$attributes[] = 'data-destination';
			return $attributes;
		} );

		foreach ( wp_kses_uri_attributes() as $attribute ) {
			foreach ( array( '"', "'", '' ) as $quote ) {
				$result = $this->dynamic_content->apply_dynamic_magic_tags( '<a ' . strtoupper( $attribute ) . '=' . $quote . 'java{otterDynamic?default=script}:alert(1)' . $quote . '>Link</a>' );
				$processor = new WP_HTML_Tag_Processor( $result );
				$this->assertTrue( $processor->next_tag(), $result );
				$this->assertSame( '', (string) $processor->get_attribute( $attribute ), $result );
			}
		}
	}

	public function test_magic_tags_sanitize_svg_link_attributes(): void {
		$values = array(
			'{otterDynamic?default=sprite.svg}'              => 'sprite.svg',
			'{otterDynamic?default=../icons/sprite.svg}'     => '../icons/sprite.svg',
			'java{otterDynamic?default=script}:alert(1)'     => 'alert(1)',
			'JaVa{otterDynamic?default=ScRiPt}:alert(1)'     => 'alert(1)',
			'{otterDynamic?default=data:text/html,svg}'      => 'text/html,svg',
			'{otterDynamic?default=https://example.org/svg}' => 'https://example.org/svg',
		);
		foreach ( $values as $value => $expected ) {
			$result = $this->dynamic_content->apply_dynamic_magic_tags( '<svg><a XLINK:HREF="' . $value . '"><text>Link</text></a></svg>' );
			$processor = new WP_HTML_Tag_Processor( $result );
			$this->assertTrue( $processor->next_tag( 'a' ), $result );
			$this->assertSame( $expected, (string) $processor->get_attribute( 'xlink:href' ), $result );
		}
	}

	public function test_magic_tags_preserve_safe_url_values(): void {
		add_filter( 'otter_blocks_evaluate_dynamic_content_text', function () { return 'https://example.org/path with spaces?a=1&b=2'; } );
		$result = $this->dynamic_content->apply_dynamic_magic_tags( '<a href="{otterDynamic?type=testURL}">Link</a>' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag(), $result );
		$this->assertSame( 'https://example.org/path%20with%20spaces?a=1&b=2', $processor->get_attribute( 'href' ), $result );
	}

	public function test_magic_tags_quote_unquoted_attributes_and_preserve_literals(): void {
		$value = 'Value with spaces & "quotes" {otterDynamic?default=second-pass}';
		add_filter( 'otter_blocks_evaluate_dynamic_content_text', function () use ( $value ) { return $value; } );
		$result = $this->dynamic_content->apply_dynamic_magic_tags( '<p title={otterDynamic?type=testValue} data-static="&amp;amp;">{otterDynamic?type=testValue}</p>' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag(), $result );
		$this->assertSame( $value, $processor->get_attribute( 'title' ), $result );
		$this->assertSame( '&amp;', $processor->get_attribute( 'data-static' ), $result );
		$this->assertSame( array( 'title', 'data-static' ), $processor->get_attribute_names_with_prefix( '' ) );
		$this->assertStringContainsString( '>' . $value . '</p>', html_entity_decode( $result ), $result );
	}

	public function test_magic_tags_sanitize_raw_text_element_attributes(): void {
		foreach ( array( 'iframe', 'script', 'style', 'textarea' ) as $tag ) {
			$result = $this->dynamic_content->apply_dynamic_magic_tags( '<' . $tag . ' src="{otterDynamic?default=javascript:alert(1)}" title="{otterDynamic?default=Title}">Unchanged</' . $tag . '>' );
			$processor = new WP_HTML_Tag_Processor( $result );
			$this->assertTrue( $processor->next_tag(), $result );
			$this->assertSame( '', (string) $processor->get_attribute( 'src' ), $result );
			$this->assertSame( 'Title', $processor->get_attribute( 'title' ), $result );
			$this->assertStringContainsString( '>Unchanged</' . $tag . '>', $result );
		}
	}

	public function test_magic_tags_sanitize_css_and_reject_executable_attributes(): void {
		$result = $this->dynamic_content->apply_dynamic_magic_tags( '<iframe style="color:{otterDynamic?default=red};background-image:url(java{otterDynamic?default=script}:alert(1))" onload="{otterDynamic?default=alert(1)}" srcdoc="{otterDynamic?default=content}"></iframe>' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag(), $result );
		$this->assertSame( 'color:red', $processor->get_attribute( 'style' ), $result );
		$this->assertNull( $processor->get_attribute( 'onload' ), $result );
		$this->assertNull( $processor->get_attribute( 'srcdoc' ), $result );
	}

	public function test_stored_comment_magic_tags_remain_literal_in_nested_blocks(): void {
		$token = '{otterDynamic?type=postTitle}';
		$comment_id = self::factory()->comment->create(
			array(
				'comment_post_ID'  => $this->post_id,
				'comment_content'  => '<a href="' . $token . '">' . $token . '</a>',
				'comment_author'   => $token,
				'comment_approved' => 1,
			)
		);
		foreach ( array( get_comment_text( $comment_id ), get_comment_excerpt( $comment_id ), get_comment_author( $comment_id ) ) as $content ) {
			$markup = '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>{otterDynamic?type=postTitle}</p><!-- /wp:paragraph -->' . $content . '</div><!-- /wp:group -->';
			$result = do_blocks( $markup );
			$this->assertStringContainsString( $token, html_entity_decode( $result ), $result );
			$this->assertStringContainsString( '>Test</p>', $result );
		}
	}

	public function test_encoded_comment_magic_tag_stays_literal_beside_dynamic_attribute(): void {
		$token = '{otterDynamic?type=postTitle}';
		$content = $this->dynamic_content->escape_comment_magic_tags( $token );
		$result = $this->dynamic_content->apply_dynamic_magic_tags( '<a href="' . $content . '" title="{otterDynamic?type=postTitle}">Link</a>' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag(), $result );
		$this->assertSame( $token, $processor->get_attribute( 'href' ), $result );
		$this->assertSame( 'Test', $processor->get_attribute( 'title' ), $result );
	}

	/**
	 * @dataProvider provide_visitor_dynamic_urls
	 */
	public function test_visitor_comment_dynamic_links_remain_literal_in_nested_blocks( string $token ): void {
		wp_update_post( array( 'ID' => $this->post_id, 'comment_status' => 'open' ) );
		update_option( 'comment_registration', 0 );
		wp_set_current_user( 0 );
		$comment = wp_handle_comment_submission( array(
			'comment_post_ID' => $this->post_id,
			'author' => 'Visitor',
			'email' => 'visitor@example.org',
			'comment' => '<a href="' . $token . '">Visitor link</a>',
		) );
		$this->assertInstanceOf( WP_Comment::class, $comment );
		$this->assertStringContainsString( $token, $comment->comment_content );
		$result = do_blocks( '<!-- wp:group --><div class="wp-block-group">' . get_comment_text( $comment ) . '<!-- wp:paragraph --><p><a href="#otterDynamicLink?type=siteURL">Authored link</a></p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag( 'a' ), $result );
		$this->assertSame( $token, $processor->get_attribute( 'href' ), $result );
		$this->assertTrue( $processor->next_tag( 'a' ), $result );
		$this->assertSame( site_url(), $processor->get_attribute( 'href' ), $result );
	}

	/**
	 * @dataProvider provide_visitor_dynamic_urls
	 */
	public function test_term_description_dynamic_links_remain_literal_in_nested_blocks( string $token ): void {
		$user = get_userdata( $this->user_id );
		$user->set_role( 'contributor' );
		wp_set_current_user( $this->user_id );
		$request = new WP_REST_Request( 'POST', '/wp/v2/tags' );
		$request->set_param( 'name', 'Literal description' );
		$request->set_param( 'description', '<a href="' . $token . '">Visitor link</a>' );
		$response = rest_do_request( $request );
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$term_id = $response->get_data()['id'];
		$this->assertStringContainsString( $token, html_entity_decode( get_term( $term_id, 'post_tag' )->description ) );
		wp_set_current_user( 0 );
		$this->go_to( get_term_link( $term_id, 'post_tag' ) );
		$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:term-description /--><!-- wp:paragraph --><p><a href="#otterDynamicLink?type=siteURL">Authored link</a></p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag( 'a' ), $result );
		$this->assertSame( $token, $processor->get_attribute( 'href' ), $result );
		$this->assertTrue( $processor->next_tag( 'a' ), $result );
		$this->assertSame( site_url(), $processor->get_attribute( 'href' ), $result );
	}

	/**
	 * @dataProvider provide_visitor_dynamic_urls
	 */
	public function test_encoded_dynamic_urls_stay_literal_beside_authored_attribute( string $token ): void {
		$content = $this->dynamic_content->escape_comment_magic_tags( $token );
		$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p><a href="' . $content . '" title="{otterDynamic?type=postTitle}">Link</a></p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag( 'a' ), $result );
		$this->assertSame( $token, $processor->get_attribute( 'href' ), $result );
		$this->assertSame( 'Test', $processor->get_attribute( 'title' ), $result );
	}

	/**
	 * @dataProvider provide_visitor_dynamic_urls
	 */
	public function test_authored_dynamic_link_resolves_beside_dynamic_attribute( string $token ): void {
		foreach ( array( '#otterDynamicLink?type=siteURL', '#otterDynamicLink?type=siteURL&context={otterDynamic?type=postID}' ) as $href ) {
			$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p><a href="' . $href . '" title="{otterDynamic?type=postTitle}">Link</a></p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
			$processor = new WP_HTML_Tag_Processor( $result );
			$this->assertTrue( $processor->next_tag( 'a' ), $result );
			$this->assertSame( site_url(), $processor->get_attribute( 'href' ), $result );
			$this->assertSame( 'Test', $processor->get_attribute( 'title' ), $result );
		}
		$content = $this->dynamic_content->escape_comment_magic_tags( $token );
		foreach ( array( $content, esc_url( $content ) ) as $literal ) {
			$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p><a href="' . $literal . '&amp;id={otterDynamic?type=postID}">Link</a></p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
			$processor = new WP_HTML_Tag_Processor( $result );
			$this->assertTrue( $processor->next_tag( 'a' ), $result );
			$this->assertSame( $token . '&id=' . $this->post_id, $processor->get_attribute( 'href' ), $result );
		}
	}

	public function test_authored_dynamic_image_resolves_beside_dynamic_attribute(): void {
		$attachment_id = self::factory()->attachment->create_object( 'authored-image.png', $this->post_id, array( 'post_mime_type' => 'image/png' ) );
		set_post_thumbnail( $this->post_id, $attachment_id );
		foreach ( array( $this->post_id, '{otterDynamic?type=postID}' ) as $context ) {
			$url = get_rest_url( null, 'otter/v1/dynamic/' );
			$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'type=featuredImage&context=' . $context;
			$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:image --><figure class="wp-block-image"><img src="' . $url . '" title="{otterDynamic?type=postTitle}"/></figure><!-- /wp:image --></div><!-- /wp:group -->' );
			$processor = new WP_HTML_Tag_Processor( $result );
			$this->assertTrue( $processor->next_tag( 'img' ), $result );
			$this->assertSame( get_the_post_thumbnail_url( $this->post_id ), $processor->get_attribute( 'src' ), $result );
			$this->assertSame( 'Test', $processor->get_attribute( 'title' ), $result );
		}
	}

	/**
	 * @dataProvider provide_visitor_dynamic_urls
	 */
	public function test_resolved_attribute_dynamic_urls_remain_literal_in_nested_blocks( string $token ): void {
		wp_update_post( array( 'ID' => $this->post_id, 'post_title' => $token ) );
		$this->go_to( get_permalink( $this->post_id ) );
		$queries = array(
			'type=postTitle' => $token,
			'default=otter/v1/dynamic' => 'otter/v1/dynamic',
		);
		foreach ( $queries as $query => $expected ) {
			$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p><a href="https://example.org/" title="{otterDynamic?' . $query . '}">Link</a></p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
			$processor = new WP_HTML_Tag_Processor( $result );
			$this->assertTrue( $processor->next_tag( 'a' ), $result );
			$this->assertSame( $expected, $processor->get_attribute( 'title' ), $result );
			$this->assertSame( 'https://example.org/', $processor->get_attribute( 'href' ), $result );
		}
	}

	public function provide_visitor_dynamic_urls(): array {
		return array(
			'dynamic link' => array( '#otterDynamicLink?type=siteURL' ),
			'dynamic image link' => array( get_rest_url( null, 'otter/v1/dynamic' ) ),
		);
	}

	/**
	 * @dataProvider provide_split_dynamic_markers
	 */
	public function test_dynamic_markers_assembled_from_resolved_fragments_remain_literal( string $prefix, string $fragment, string $expected ): void {
		$this->configure_pro_dynamic_content_license( true );
		update_post_meta( $this->post_id, 'marker_prefix', $prefix );
		wp_update_post( array( 'ID' => $this->post_id, 'post_title' => $fragment ) );
		$this->go_to( get_permalink( $this->post_id ) );
		foreach ( array( $prefix, '{otterDynamic?type=postMeta&metaKey=marker_prefix}' ) as $source ) {
			$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p><a href="' . $source . '{otterDynamic?type=postTitle}">Link</a></p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
			$processor = new WP_HTML_Tag_Processor( $result );
			$this->assertTrue( $processor->next_tag( 'a' ), $result );
			$this->assertSame( $expected, $processor->get_attribute( 'href' ), $result );
		}

		$texts = array(
			'{otterDynamic?type=postMeta&metaKey=marker_prefix}{otterDynamic?type=postTitle}',
			esc_html( $prefix ) . '{otterDynamic?type=postTitle}',
			'<o-dynamic data-type="postMeta" data-meta-key="marker_prefix">Prefix</o-dynamic><o-dynamic data-type="postTitle">Title</o-dynamic>',
			'<o-dynamic data-type="postTitle" data-before="' . esc_attr( $prefix ) . '">Title</o-dynamic>',
		);
		foreach ( $texts as $text ) {
			$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
			$this->assertSame( $expected, html_entity_decode( trim( wp_strip_all_tags( $result ) ) ), $result );
		}
	}

	public function provide_split_dynamic_markers(): array {
		return array(
			'dynamic link' => array( '#otterDynamic', 'Link?type=siteURL', '#otterDynamicLink?type=siteURL' ),
			'dynamic image' => array( get_rest_url( null, 'otter/v1/' ), 'dynamic', get_rest_url( null, 'otter/v1/dynamic' ) ),
		);
	}

	public function test_resolved_link_urls_keep_dynamic_markers_literal(): void {
		$attachment_id = self::factory()->attachment->create_object( 'website-image.png', $this->post_id, array( 'post_mime_type' => 'image/png' ) );
		set_post_thumbnail( $this->post_id, $attachment_id );
		$website  = get_rest_url( null, 'otter/v1/dynamic/' );
		$website .= ( false === strpos( $website, '?' ) ? '?' : '&' ) . 'type=featuredImage';
		wp_update_user( array( 'ID' => $this->user_id, 'user_url' => $website ) );
		$this->go_to( get_permalink( $this->post_id ) );
		foreach ( array( '<a href="#otterDynamicLink?type=authorWebsite">Website</a>', '<o-dynamic-link data-type="authorWebsite">Website</o-dynamic-link>' ) as $link ) {
			$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>' . $link . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
			$processor = new WP_HTML_Tag_Processor( $result );
			$this->assertTrue( $processor->next_tag( 'a' ), $result );
			$this->assertSame( $website, $processor->get_attribute( 'href' ), $result );
		}
	}

	public function test_resolved_link_lists_keep_dynamic_markers_literal(): void {
		$url  = get_rest_url( null, 'otter/v1/dynamic/' );
		$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'type=logo';
		$urls = array( $url, 'https://ok.example/' );
		add_filter(
			'otter_blocks_evaluate_dynamic_content_link',
			function () use ( $urls ): array {
				return $urls;
			}
		);

		$links = $this->dynamic_content->apply_link_button( array( '#otterDynamicLink?type=otterTestLink' ) );
		$this->assertStringNotContainsString( 'otter/v1/dynamic', $links[0] );
		$this->assertSame( $urls, array_map( 'html_entity_decode', $links ) );

		$result    = $this->dynamic_content->apply_dynamic_link( '<o-dynamic-link data-type="otterTestLink">Go</o-dynamic-link>' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertStringNotContainsString( 'otter/v1/dynamic', $result );
		foreach ( $urls as $url ) {
			$this->assertTrue( $processor->next_tag( 'a' ), $result );
			$this->assertSame( $url, $processor->get_attribute( 'href' ), $result );
		}
	}

	public function test_resolved_image_urls_keep_dynamic_markers_literal(): void {
		$image = 'https://example.org/image.png#otterDynamicLink?type=siteURL';
		add_filter(
			'otter_blocks_evaluate_dynamic_content_media_content',
			function () use ( $image ): string {
				return $image;
			}
		);
		$src  = get_rest_url( null, 'otter/v1/dynamic/' );
		$src .= ( false === strpos( $src, '?' ) ? '?' : '&' ) . 'type=logo';

		$result    = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:image --><figure class="wp-block-image"><img src="' . $src . '"/></figure><!-- /wp:image --></div><!-- /wp:group -->' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag( 'img' ), $result );
		$this->assertSame( $image, $processor->get_attribute( 'src' ), $result );
	}

	public function test_resolved_image_lists_keep_dynamic_markers_literal(): void {
		$images = array( 'https://example.org/one.png#otterDynamicLink?type=siteURL', 'https://example.org/two.png' );
		add_filter(
			'otter_blocks_evaluate_dynamic_content_media_content',
			function () use ( $images ): array {
				return $images;
			}
		);
		$src  = get_rest_url( null, 'otter/v1/dynamic/' );
		$src .= ( false === strpos( $src, '?' ) ? '?' : '&' ) . 'type=logo';

		$result    = $this->dynamic_content->apply_dynamic_images( '<img src="' . $src . '">' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertStringNotContainsString( 'otterDynamicLink', $result );
		foreach ( $images as $image ) {
			$this->assertTrue( $processor->next_tag( 'img' ), $result );
			$this->assertSame( $image, $processor->get_attribute( 'src' ), $result );
		}
	}

	public function test_dynamic_background_css_keeps_resolved_image_url(): void {
		$image = 'https://example.org/wp-content/uploads/otter/v1/dynamic/background.png';
		add_filter(
			'otter_blocks_evaluate_dynamic_content_media_content',
			function () use ( $image ): string {
				return $image;
			}
		);
		$src  = get_rest_url( null, 'otter/v1/dynamic/' );
		$src .= ( false === strpos( $src, '?' ) ? '?' : '&' ) . 'type=logo';

		$css = ( new \ThemeIsle\GutenbergBlocks\CSS\Blocks\Advanced_Column_CSS() )->render_css(
			array(
				'attrs' => array(
					'id'                 => 'wp-block-themeisle-blocks-advanced-column-background',
					'backgroundType'     => 'image',
					'backgroundImageURL' => $src,
				),
			)
		);

		$this->assertStringContainsString( 'url( ' . $image . ' )', $css );
	}

	/**
	 * @dataProvider provide_resolved_dynamic_elements
	 */
	public function test_resolved_dynamic_elements_remain_literal_in_nested_blocks( string $element ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_update_post( array( 'ID' => $this->post_id, 'post_title' => $element ) );
		$this->assertSame( $element, get_post_field( 'post_title', $this->post_id ) );
		$this->go_to( get_permalink( $this->post_id ) );

		foreach ( array( '{otterDynamic?type=postTitle}', '<o-dynamic data-type="postTitle">Title</o-dynamic>' ) as $source ) {
			$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p>' . $source . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
			$this->assertStringContainsString( $element, html_entity_decode( $result ), $result );
			$this->assertStringNotContainsString( '<a ', $result );
			$this->assertStringNotContainsString( get_bloginfo( 'name' ), $result );
		}

		$result    = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p title="{otterDynamic?type=postTitle}">Title</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag( 'p' ), $result );
		$this->assertSame( $element, $processor->get_attribute( 'title' ), $result );
	}

	public function provide_resolved_dynamic_elements(): array {
		return array(
			'dynamic link element' => array( '<o-dynamic-link data-type="siteURL">Site</o-dynamic-link>' ),
			'dynamic content element' => array( '<o-dynamic data-type="siteTitle">Site</o-dynamic>' ),
		);
	}

	public function test_literal_marker_collision_preserves_comment_and_existing_attribute(): void {
		$next_id = (int) wp_unique_id() + 1;
		$marker = 'otter-literal-magic-' . $next_id;
		$token = '{otterDynamic?type=postTitle}';
		$content = '&#123;otterDynamic?type=postTitle}';
		$result = $this->dynamic_content->apply_dynamic_magic_tags( '<a href="' . $content . '" data-marker="' . $marker . '" title="' . $token . '">Link</a>' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag(), $result );
		$this->assertSame( $token, $processor->get_attribute( 'href' ), $result );
		$this->assertSame( $marker, $processor->get_attribute( 'data-marker' ), $result );
		$this->assertSame( 'Test', $processor->get_attribute( 'title' ), $result );
	}

	public function test_resolved_marker_collision_preserves_other_attribute(): void {
		$this->configure_pro_dynamic_content_license( true );
		$token = '#otterDynamicLink?type=siteURL';
		wp_update_post( array( 'ID' => $this->post_id, 'post_title' => $token ) );
		$this->go_to( get_permalink( $this->post_id ) );
		$marker = 'otter-literal-magic-' . ( (int) wp_unique_id() + 1 );
		update_post_meta( $this->post_id, 'literal_marker', $marker );
		$result = $this->dynamic_content->apply_dynamic_magic_tags( '<p title="{otterDynamic?type=postTitle}" data-marker="{otterDynamic?type=postMeta&metaKey=literal_marker}">Value</p>' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag( 'p' ), $result );
		$this->assertSame( $token, $processor->get_attribute( 'title' ), $result );
		$this->assertSame( $marker, $processor->get_attribute( 'data-marker' ), $result );

		$marker = 'otter-literal-magic-' . ( (int) wp_unique_id() + 1 );
		update_post_meta( $this->post_id, 'literal_marker', $marker );
		$result = $this->dynamic_content->apply_dynamic_link_button(
			$this->dynamic_content->apply_dynamic_magic_tags( '<a data-marker="{otterDynamic?type=postMeta&metaKey=literal_marker}" href="#otterDynamicLink?type=siteURL&context={otterDynamic?type=postID}">Link</a>' )
		);
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag( 'a' ), $result );
		$this->assertSame( $marker, $processor->get_attribute( 'data-marker' ), $result );
		$this->assertSame( site_url(), $processor->get_attribute( 'href' ), $result );
	}

	public function test_comment_avatar_magic_tags_remain_literal_in_nested_blocks(): void {
		wp_set_current_user( 0 );
		update_option( 'comment_registration', 0 );
		update_option( 'require_name_email', 0 );
		update_option( 'show_avatars', 1 );
		wp_update_post( array( 'ID' => $this->post_id, 'comment_status' => 'open' ) );
		$token = '{otterDynamic?type=postTitle}';
		$comment = wp_handle_comment_submission(
			array(
				'comment_post_ID' => $this->post_id,
				'author' => $token,
				'url' => 'https://example.org/',
				'comment' => 'Visitor comment',
			)
		);
		$this->assertInstanceOf( WP_Comment::class, $comment );
		$this->assertSame( $token, $comment->comment_author );
		foreach ( array( false, true ) as $is_link ) {
			$block = new WP_Block(
				array( 'blockName' => 'core/avatar', 'attrs' => array( 'isLink' => $is_link, 'linkTarget' => '_blank', 'className' => 'visitor-' . $token ) ),
				array( 'commentId' => (int) $comment->comment_ID )
			);
			$avatar = $block->render();
			$processor = new WP_HTML_Tag_Processor( $avatar );
			$this->assertTrue( $processor->next_tag( 'div' ), $avatar );
			$this->assertStringContainsString( 'visitor-Test', $processor->get_attribute( 'class' ), $avatar );
			$result = do_blocks( '<!-- wp:group --><div class="wp-block-group">' . $avatar . '<!-- wp:paragraph --><p>' . $token . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
			$processor = new WP_HTML_Tag_Processor( $result );
			if ( $is_link ) {
				$this->assertTrue( $processor->next_tag( 'a' ), $result );
				$this->assertStringContainsString( $token, $processor->get_attribute( 'aria-label' ), $result );
			}
			$this->assertTrue( $processor->next_tag( 'img' ), $result );
			$this->assertStringContainsString( $token, $processor->get_attribute( 'alt' ), $result );
			$this->assertStringContainsString( '>Test</p>', $result );
		}
		update_option( 'show_avatars', 0 );
		$processor = new WP_HTML_Tag_Processor( $block->render() );
		$this->assertFalse( $processor->next_tag( 'img' ) );
	}

	public function test_author_archive_magic_tags_remain_literal_in_nested_blocks(): void {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$token = '{otterDynamic?type=siteTitle}';
		wp_set_current_user( $this->user_id );
		$this->assertTrue( current_user_can( 'edit_user', $this->user_id ) );
		$this->assertFalse( current_user_can( 'edit_users' ) );
		$previous_post = $_POST;
		try {
			$_POST = array( 'display_name' => $token, 'nickname' => 'Visitor', 'email' => 'test@userrecover.com' );
			$this->assertSame( $this->user_id, edit_user( $this->user_id ) );
		} finally {
			$_POST = $previous_post;
		}
		$this->assertSame( $token, get_userdata( $this->user_id )->display_name );
		wp_set_current_user( 0 );
		update_option( 'posts_per_page', 1 );
		self::factory()->post->create( array( 'post_author' => $this->user_id ) );
		$has_breadcrumbs = WP_Block_Type_Registry::get_instance()->is_registered( 'core/breadcrumbs' );
		add_filter( 'block_core_breadcrumbs_items', function ( $items ) use ( $token ) {
			$items['formatted'] = array( 'label' => '<em>' . $token . '</em>', 'url' => 'https://example.org/reference', 'allow_html' => true );
			return $items;
		}, 9 );
		$author_url = get_author_posts_url( $this->user_id );
		foreach ( array( $author_url, add_query_arg( 'paged', 2, $author_url ) ) as $url ) {
			$this->go_to( $url );
			$this->assertTrue( is_author() );
			$GLOBALS['wp_query']->the_post();
			$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:query-title {"type":"archive"} /--><!-- wp:breadcrumbs {"className":"trusted-' . $token . '"} /--><!-- wp:paragraph --><p>' . $token . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
			$this->assertSame( $has_breadcrumbs ? 3 : 1, substr_count( html_entity_decode( $result ), $token ), $result );
			$this->assertStringContainsString( 'Author:', $result );
			$this->assertStringContainsString( '>' . get_bloginfo( 'name' ) . '</p>', $result );
			if ( $has_breadcrumbs ) {
				$this->assertStringContainsString( '>' . $token . ( is_paged() ? '</a>' : '</span>' ), html_entity_decode( $result ), $result );
				$this->assertStringContainsString( 'trusted-' . get_bloginfo( 'name' ), $result );
				$this->assertStringContainsString( '<em>' . $token . '</em>', html_entity_decode( $result ), $result );
				$this->assertStringContainsString( 'href="https://example.org/reference"', $result );
			}
		}
	}

	public function test_profile_magic_tags_remain_literal_in_nested_blocks(): void {
		$token = '{otterDynamic?type=postTitle}';
		wp_update_user( array( 'ID' => $this->user_id, 'display_name' => $token, 'description' => $token ) );
		wp_set_current_user( $this->user_id );
		$markup = '<!-- wp:group --><div class="wp-block-group"><!-- wp:post-author {"showBio":true} /--><!-- wp:post-author-biography /--><!-- wp:paragraph --><p>' . $token . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->';
		$result = do_blocks( $markup );
		$this->assertStringContainsString( $token, html_entity_decode( $result ), $result );
		$this->assertStringContainsString( 'wp-block-post-author__name">' . $token, html_entity_decode( $result ), $result );
		$this->assertStringContainsString( 'wp-block-post-author__bio">' . $token, html_entity_decode( $result ), $result );
		$this->assertStringContainsString( 'wp-block-post-author-biography">' . $token, html_entity_decode( $result ), $result );
		$this->assertStringContainsString( '>Test</p>', $result );

		foreach ( array( 'authorName', 'authorDescription', 'loggedInUserName', 'loggedInUserDescription' ) as $type ) {
			$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p title="{otterDynamic?type=' . $type . '}">{otterDynamic?type=' . $type . '}</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
			$this->assertSame( 2, substr_count( html_entity_decode( $result ), $token ), $result );
			$this->assertStringNotContainsString( 'Test', $result );
		}
	}

	public function test_comment_form_identity_magic_tags_remain_literal_in_nested_blocks(): void {
		$token = '{otterDynamic?type=postTitle}';
		$email = $token . '@example.org';
		$this->assertSame( $email, sanitize_email( $email ) );
		wp_update_post( array( 'ID' => $this->post_id, 'comment_status' => 'open' ) );
		$_COOKIE[ 'comment_author_' . COOKIEHASH ] = $token;
		$_COOKIE[ 'comment_author_email_' . COOKIEHASH ] = $email;
		$_COOKIE[ 'comment_author_url_' . COOKIEHASH ] = 'https://example.org/' . $token;
		wp_update_user( array( 'ID' => $this->user_id, 'display_name' => $token ) );

		try {
			foreach ( array( 0, $this->user_id ) as $user_id ) {
				wp_set_current_user( $user_id );
				$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:post-comments-form /--><!-- wp:paragraph --><p>' . $token . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
				$this->assertStringContainsString( $token, html_entity_decode( $result ), $result );
				$this->assertStringContainsString( '>Test</p>', $result );
				$this->assertStringNotContainsString( 'value="Test"', $result );
				$this->assertStringNotContainsString( 'Logged in as Test', $result );
				if ( 0 === $user_id ) {
					$processor = new WP_HTML_Tag_Processor( $result );
					while ( $processor->next_tag( 'input' ) && 'email' !== $processor->get_attribute( 'name' ) ) {
					}
					$this->assertSame( $email, $processor->get_attribute( 'value' ), $result );
				}
			}
		} finally {
			unset( $_COOKIE[ 'comment_author_' . COOKIEHASH ], $_COOKIE[ 'comment_author_email_' . COOKIEHASH ], $_COOKIE[ 'comment_author_url_' . COOKIEHASH ] );
		}
	}

	/**
	 * @dataProvider provide_literal_search_queries
	 *
	 * @param string $query Visitor search text.
	 */
	public function test_search_magic_tags_remain_literal_in_nested_blocks( string $query ): void {
		$token = '{otterDynamic?type=siteTitle}';
		wp_set_current_user( 0 );
		$this->go_to( add_query_arg( 's', rawurlencode( $query ), home_url( '/' ) ) );
		$this->assertTrue( is_search() );
		$this->assertSame( $query, get_query_var( 's' ) );
		$has_breadcrumbs = WP_Block_Type_Registry::get_instance()->is_registered( 'core/breadcrumbs' );
		$search_attributes = wp_json_encode( array( 'placeholder' => $token, 'className' => 'trusted-' . $token, 'query' => array( 'visitor' => $token ) ) );
		$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:search ' . $search_attributes . ' /--><!-- wp:query-title {"type":"search","showSearchTerm":true} /--><!-- wp:breadcrumbs /--><!-- wp:paragraph --><p>' . $token . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag( 'input' ), $result );
		$this->assertSame( $query, $processor->get_attribute( 'value' ), $result );
		$this->assertSame( get_bloginfo( 'name' ), $processor->get_attribute( 'placeholder' ), $result );
		$this->assertTrue( $processor->next_tag( 'input' ), $result );
		$this->assertSame( 'visitor', $processor->get_attribute( 'name' ), $result );
		$this->assertSame( get_bloginfo( 'name' ), $processor->get_attribute( 'value' ), $result );
		$this->assertStringContainsString( 'trusted-' . get_bloginfo( 'name' ), $result );
		$this->assertSame( substr_count( $query, $token ) + ( $has_breadcrumbs ? 2 : 1 ) * substr_count( html_entity_decode( $query ), $token ), substr_count( html_entity_decode( $result ), $token ), $result );
		$this->assertStringContainsString( '>' . get_bloginfo( 'name' ) . '</p>', $result );
		$this->assertSame( $query, get_query_var( 's' ) );
	}

	/**
	 * @dataProvider provide_literal_search_queries
	 *
	 * @param string $query Visitor search text.
	 */
	public function test_legacy_search_widget_magic_tags_remain_literal_in_nested_blocks( string $query ): void {
		$token = '{otterDynamic?type=siteTitle}';
		wp_set_current_user( 0 );
		$this->go_to( add_query_arg( 's', rawurlencode( $query ), home_url( '/' ) ) );
		foreach ( array( 'html5', 'xhtml', 'single-quoted' ) as $format ) {
			$format_filter = function () use ( $format ) { return 'single-quoted' === $format ? 'html5' : $format; };
			$form_filter = function ( $form ) use ( $format ) {
				return 'single-quoted' === $format ? str_replace( '"', "'", $form ) : $form;
			};
			add_filter( 'search_form_format', $format_filter );
			add_filter( 'get_search_form', $form_filter, 9 );
			try {
				$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:legacy-widget {"idBase":"search"} /--><!-- wp:paragraph --><p>' . $token . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
			} finally {
				remove_filter( 'search_form_format', $format_filter );
				remove_filter( 'get_search_form', $form_filter, 9 );
			}
			$processor = new WP_HTML_Tag_Processor( $result );
			$this->assertTrue( $processor->next_tag( 'input' ), $result );
			$this->assertSame( 'xhtml' === $format ? 'text' : 'search', $processor->get_attribute( 'type' ), $result );
			$this->assertSame( html_entity_decode( $query ), $processor->get_attribute( 'value' ), $result );
			$this->assertStringContainsString( '>' . get_bloginfo( 'name' ) . '</p>', $result );
			$this->assertSame( $query, get_search_query( false ) );
		}
	}

	/**
	 * @dataProvider provide_literal_search_queries
	 *
	 * @param string $query Visitor search text.
	 */
	public function test_search_links_preserve_literal_queries( string $query ): void {
		wp_set_current_user( 0 );
		$previous_structure = get_option( 'permalink_structure' );
		try {
			foreach ( array( '', '/%postname%/' ) as $structure ) {
				$this->set_permalink_structure( $structure );
				$this->go_to( add_query_arg( 's', rawurlencode( $query ), home_url( '/' ) ) );
				$search_link = get_search_link();
				$feed_link = get_search_feed_link();
				$this->assertSame( get_search_link( $query ), $search_link );
				$this->assertSame( get_search_feed_link( $query ), $feed_link );
				$this->assertSame( $query, get_search_query( false ) );
				$this->go_to( $search_link );
				$this->assertSame( $query, get_query_var( 's' ) );
				$this->go_to( $feed_link );
				$this->assertTrue( is_feed() );
				$this->assertSame( $query, get_query_var( 's' ) );
			}
		} finally {
			$this->set_permalink_structure( $previous_structure );
		}
	}

	public function test_null_search_form_filter_preserves_fallback_and_literal_queries(): void {
		$query = '{otterDynamic?type=siteTitle}';
		wp_set_current_user( 0 );
		$this->go_to( add_query_arg( 's', rawurlencode( $query ), home_url( '/' ) ) );
		add_filter( 'get_search_form', '__return_null', 9 );
		ob_start();
		try {
			get_search_form();
		} finally {
			$form = ob_get_clean();
			remove_filter( 'get_search_form', '__return_null', 9 );
		}
		$processor = new WP_HTML_Tag_Processor( $form );
		$this->assertTrue( $processor->next_tag( 'input' ), $form );
		$this->assertSame( $query, $processor->get_attribute( 'value' ), $form );

		add_filter( 'get_search_form', '__return_null', 9 );
		try {
			$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:legacy-widget {"idBase":"search"} /--><!-- wp:paragraph --><p>' . $query . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
		} finally {
			remove_filter( 'get_search_form', '__return_null', 9 );
		}
		$processor = new WP_HTML_Tag_Processor( $result );
		$this->assertTrue( $processor->next_tag( 'input' ), $result );
		$this->assertSame( $query, $processor->get_attribute( 'value' ), $result );
		$this->assertStringContainsString( '>' . get_bloginfo( 'name' ) . '</p>', $result );
		$this->assertSame( $query, get_search_query( false ) );
	}

	public function test_false_search_form_filter_preserves_disabled_form(): void {
		add_filter( 'get_search_form', '__return_false', 9 );
		try {
			$this->assertFalse( get_search_form( array( 'echo' => false ) ) );
		} finally {
			remove_filter( 'get_search_form', '__return_false', 9 );
		}
	}

	/**
	 * @dataProvider provide_term_label_blocks
	 *
	 * @param string $name Block name.
	 * @param array $attributes Block attributes.
	 * @param bool $has_aria_label Whether the term link includes a label.
	 */
	public function test_term_names_remain_literal_in_nested_blocks( string $name, array $attributes, bool $has_aria_label ): void {
		$token = '{otterDynamic?type=siteTitle}';
		$user = get_userdata( $this->user_id );
		$user->set_role( 'contributor' );
		wp_set_current_user( $this->user_id );
		$request = new WP_REST_Request( 'POST', '/wp/v2/tags' );
		$request->set_param( 'name', $token );
		$request->set_param( 'slug', 'literal-magic-tag' );
		$request->set_param( 'description', '<a href="https://example.org/" title="' . $token . '">' . $token . '</a>' );
		$response = rest_do_request( $request );
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$term_id = $response->get_data()['id'];
		$this->assertNotWPError( wp_set_post_terms( $this->post_id, array( $term_id ), 'post_tag' ) );
		wp_set_current_user( 0 );
		$this->go_to( get_term_link( $term_id, 'post_tag' ) );
		$GLOBALS['wp_query']->the_post();
		if ( 'core/post-terms' === $name ) {
			$attributes['prefix'] = 'Prefix ' . $token;
			$attributes['suffix'] = 'Suffix ' . $token;
		}
		$block = get_comment_delimited_block_content( $name, $attributes, '' );
		$result = do_blocks( '<!-- wp:group --><div class="wp-block-group trusted-' . $token . '">' . $block . '<!-- wp:paragraph --><p>' . $token . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
		$this->assertSame( 1, substr_count( wp_strip_all_tags( html_entity_decode( $result ) ), $token ), $result );
		$this->assertStringContainsString( 'trusted-' . get_bloginfo( 'name' ), $result );
		$this->assertStringContainsString( '>' . get_bloginfo( 'name' ) . '</p>', $result );
		if ( 'core/post-terms' === $name ) {
			$this->assertStringContainsString( 'Prefix ' . get_bloginfo( 'name' ), $result );
			$this->assertStringContainsString( 'Suffix ' . get_bloginfo( 'name' ), $result );
		}
		if ( $has_aria_label ) {
			$processor = new WP_HTML_Tag_Processor( $result );
			$this->assertTrue( $processor->next_tag( 'a' ), $result );
			$this->assertStringContainsString( $token, $processor->get_attribute( 'aria-label' ), $result );
		}
		if ( 'core/term-description' === $name ) {
			$processor = new WP_HTML_Tag_Processor( $result );
			$this->assertTrue( $processor->next_tag( 'a' ), $result );
			$this->assertSame( $token, $processor->get_attribute( 'title' ), $result );
			$this->assertStringContainsString( $token, get_term( $term_id, 'post_tag' )->description );
		}
		$this->assertSame( $token, get_term( $term_id, 'post_tag' )->name );
		$this->assertSame( $token, get_the_terms( $this->post_id, 'post_tag' )[0]->name );
	}

	public function provide_term_label_blocks(): array {
		$cases = array(
			'term description' => array( 'core/term-description', array(), false ),
			'post terms' => array( 'core/post-terms', array( 'term' => 'post_tag' ), false ),
			'tag cloud' => array( 'core/tag-cloud', array( 'showTagCounts' => true ), true ),
			'legacy tag cloud' => array( 'core/legacy-widget', array( 'idBase' => 'tag_cloud' ), true ),
		);
		$registry = WP_Block_Type_Registry::get_instance();
		if ( $registry->is_registered( 'core/term-name' ) ) {
			$cases['term name'] = array( 'core/term-name', array(), false );
			$cases['linked term name'] = array( 'core/term-name', array( 'isLink' => true ), false );
		}
		$categories = $registry->get_registered( 'core/categories' );
		if ( isset( $categories->attributes['taxonomy'] ) ) {
			$cases['category list'] = array( 'core/categories', array( 'taxonomy' => 'post_tag' ), false );
			$cases['category dropdown'] = array( 'core/categories', array( 'taxonomy' => 'post_tag', 'displayAsDropdown' => true ), false );
		}
		return $cases;
	}

	public function test_posts_grid_category_names_remain_literal_in_nested_blocks(): void {
		$token = '{otterDynamic?type=siteTitle}';
		$this->assertNotWPError( wp_update_term( $this->category_id, 'category', array( 'name' => $token ) ) );
		foreach ( array( false, true ) as $display_meta_category ) {
			$attributes = array(
				'template' => array( 'category', 'meta' ),
				'displayCategory' => ! $display_meta_category,
				'displayPostCategory' => $display_meta_category,
				'displayDate' => false,
				'displayAuthor' => false,
				'displayComments' => false,
				'displayFeaturedImage' => false,
			);
			$block = get_comment_delimited_block_content( 'themeisle-blocks/posts-grid', $attributes, '' );
			$result = do_blocks( '<!-- wp:group --><div class="wp-block-group">' . $block . '<!-- wp:paragraph --><p>' . $token . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
			$this->assertStringContainsString( '>' . $token . '</a>', html_entity_decode( $result ), $result );
			$this->assertStringContainsString( '>' . get_bloginfo( 'name' ) . '</p>', $result );
			$this->assertSame( $token, get_term( $this->category_id, 'category' )->name );
		}
	}

	public function test_converted_taxonomy_menu_labels_remain_literal_in_nested_blocks(): void {
		$token = '{otterDynamic?type=siteTitle}';
		$term_id = self::factory()->term->create( array( 'taxonomy' => 'post_tag', 'name' => $token ) );
		foreach ( array( false, true ) as $has_children ) {
			foreach ( array( '', 'Authored ' . $token, '0' ) as $title ) {
				$menu_id = wp_create_nav_menu( 'Literal taxonomy menu' );
				$this->assertNotWPError( $menu_id );
				try {
					$item_id = wp_update_nav_menu_item( $menu_id, 0, array(
						'menu-item-type' => 'taxonomy',
						'menu-item-object' => 'post_tag',
						'menu-item-object-id' => $term_id,
						'menu-item-title' => $title,
						'menu-item-status' => 'publish',
					) );
					$this->assertNotWPError( $item_id );
					$this->assertSame( $title, get_post( $item_id )->post_title );
					if ( $has_children ) {
						$this->assertNotWPError( wp_update_nav_menu_item( $menu_id, 0, array(
							'menu-item-type' => 'custom',
							'menu-item-title' => 'Child',
							'menu-item-url' => home_url( '/' ),
							'menu-item-parent-id' => $item_id,
							'menu-item-status' => 'publish',
						) ) );
					}
					$items = wp_get_nav_menu_items( $menu_id );
					$this->assertSame( '' === $title ? str_replace( '{', '&#123;', $token ) : $title, $items[0]->title );
					$blocks = WP_Classic_To_Block_Menu_Converter::convert( wp_get_nav_menu_object( $menu_id ) );
					$this->assertNotWPError( $blocks );
					$this->assertSame( $has_children ? 'core/navigation-submenu' : 'core/navigation-link', parse_blocks( $blocks )[0]['blockName'] );
					$result = do_blocks( '<!-- wp:group --><div class="wp-block-group">' . $blocks . '<!-- wp:paragraph --><p>' . $token . '</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
					$expected = '' === $title ? $token : str_replace( $token, get_bloginfo( 'name' ), $title );
					if ( '0' !== $title ) {
						$this->assertStringContainsString( '>' . $expected . '</span>', html_entity_decode( $result ), $result );
					}
					$this->assertStringContainsString( '>' . get_bloginfo( 'name' ) . '</p>', $result );
					$this->assertSame( $token, get_term( $term_id, 'post_tag' )->name );
				} finally {
					wp_delete_nav_menu( $menu_id );
				}
			}
		}
	}

	public function provide_literal_search_queries(): array {
		return array(
			'literal token' => array( '{otterDynamic?type=siteTitle}' ),
			'encoded prefix' => array( '&#123;otterDynamic?type=siteTitle}' ),
			'mixed prefixes' => array( '{otterDynamic?type=siteTitle} &#123;otterDynamic?type=siteTitle}' ),
		);
	}

	public function test_query_string_magic_tags_remain_literal_in_nested_blocks(): void {
		$token = '{otterDynamic?type=postTitle}';
		$this->configure_pro_dynamic_content_license( false );
		$this->assertFalse( has_filter( 'otter_blocks_evaluate_dynamic_content_text', array( $this->dynamic_content_pro, 'evaluate_content' ) ) );
		$this->configure_pro_dynamic_content_license( true );
		$this->go_to( add_query_arg( 'visitor', $token, get_permalink( $this->post_id ) ) );
		foreach ( array( 'default', 'capitalize' ) as $format ) {
			$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p title="{otterDynamic?type=queryString&parameter=visitor&format=' . $format . '}">{otterDynamic?type=queryString&parameter=visitor&format=' . $format . '}</p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
			$this->assertSame( 2, substr_count( html_entity_decode( $result ), $token ), $result );
			$this->assertStringNotContainsString( 'Test', $result );
		}
	}

	/**
	 * Visitor text from the URL must not run as a shortcode after blocks render.
	 *
	 * @dataProvider provide_query_string_markup
	 *
	 * @param string $markup Markup holding the queryString value.
	 */
	public function test_query_string_shortcodes_stay_literal( string $markup ): void {
		$this->configure_pro_dynamic_content_license( true );
		$payload = '[otter_probe id=1]x[/otter_probe]';
		$this->go_to( add_query_arg( 'q', rawurlencode( $payload ), get_permalink( $this->post_id ) ) );

		$result = $this->render_with_probe_shortcode( $markup );

		$this->assertStringNotContainsString( 'PROBE-RAN', $result );
		$this->assertStringContainsString( $payload, html_entity_decode( $result ), $result );
	}

	/**
	 * Every way to print a queryString value.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function provide_query_string_markup(): array {
		$tag = '{otterDynamic?type=queryString&parameter=q}';

		return array(
			'dynamic element'     => array( '<p><o-dynamic data-type="queryString" data-parameter="q">x</o-dynamic></p>' ),
			'magic tag'           => array( '<p>' . $tag . '</p>' ),
			'magic tag attribute' => array( '<p title="' . $tag . '">Text</p>' ),
			'both in attribute'   => array( '<p title=\'<o-dynamic data-type="queryString" data-parameter="q">x</o-dynamic>{otterDynamic?type=siteTitle}\'>Text</p>' ),
		);
	}

	/**
	 * Text a user controls must not run as a shortcode, whichever value prints it.
	 *
	 * @dataProvider provide_user_controlled_types
	 *
	 * @param string $attributes Attributes of the dynamic element.
	 */
	public function test_user_controlled_values_keep_shortcodes_literal( string $attributes ): void {
		$this->configure_pro_dynamic_content_license( true );
		$payload = '[otter_probe]';
		wp_update_user(
			array(
				'ID'           => $this->user_id,
				'display_name' => $payload,
				'description'  => $payload,
			)
		);
		update_user_meta( $this->user_id, 'test_meta', $payload );
		update_post_meta( $this->post_id, 'test_meta', $payload );
		wp_update_post(
			array(
				'ID'           => $this->post_id,
				'post_title'   => $payload,
				'post_excerpt' => $payload,
			)
		);
		wp_set_current_user( $this->user_id );
		$archive_title = function () use ( $payload ) { return $payload; };
		add_filter( 'get_the_archive_title', $archive_title );

		$result = $this->render_with_probe_shortcode( '<p><o-dynamic ' . $attributes . '>x</o-dynamic></p>' );

		$this->assertStringNotContainsString( 'PROBE-RAN', $result );
		$this->assertStringContainsString( $payload, html_entity_decode( $result ), $result );
	}

	/**
	 * Values that print text a user can edit.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function provide_user_controlled_types(): array {
		$types = array( 'postTitle', 'postExcerpt', 'authorName', 'authorDescription', 'loggedInUserName', 'loggedInUserDescription', 'archiveTitle', 'postMeta', 'authorMeta', 'loggedInUserMeta' );

		return array_combine(
			$types,
			array_map(
				function ( $type ) {
					return array( 'data-type="' . $type . '" data-meta-key="test_meta"' );
				},
				$types
			)
		);
	}

	public function test_list_values_keep_shortcodes_literal(): void {
		add_filter( 'otter_blocks_evaluate_dynamic_content_text', function () { return array( '[otter_probe]', 'Other [otter_probe]' ); } );

		$result = $this->render_with_probe_shortcode( '<p><o-dynamic data-type="otterTestList">x</o-dynamic></p>' );

		$this->assertStringNotContainsString( 'PROBE-RAN', $result );
		$this->assertSame( 2, substr_count( html_entity_decode( $result ), '[otter_probe]' ), $result );
	}

	/**
	 * `esc_url()` keeps square brackets in the host, so a resolved URL can hold a whole shortcode.
	 *
	 * @dataProvider provide_url_markup
	 *
	 * @param string $markup Markup holding the resolved URL.
	 */
	public function test_resolved_urls_keep_shortcodes_literal( string $markup ): void {
		$url = function () { return 'http://[otter_probe]/'; };
		add_filter( 'otter_blocks_evaluate_dynamic_content_link', $url );
		add_filter( 'otter_blocks_evaluate_dynamic_content_media_content', $url );

		$result = $this->render_with_probe_shortcode( $markup );

		$this->assertStringNotContainsString( 'PROBE-RAN', $result );
		$this->assertStringContainsString( 'http://[otter_probe]/', html_entity_decode( $result ), $result );
	}

	/**
	 * Every way to print a resolved URL.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function provide_url_markup(): array {
		$src  = get_rest_url( null, 'otter/v1/dynamic/' );
		$src .= ( false === strpos( $src, '?' ) ? '?' : '&' ) . 'type=logo';

		return array(
			'link element' => array( '<p><o-dynamic-link data-type="otterTestLink">x</o-dynamic-link></p>' ),
			'link button'  => array( '<p><a href="#otterDynamicLink?type=otterTestLink">x</a></p>' ),
			'image'        => array( '<p><img src="' . $src . '" /></p>' ),
		);
	}

	public function test_query_string_shortcodes_stay_literal_through_nested_post_content(): void {
		$this->configure_pro_dynamic_content_license( true );
		$tag    = '{otterDynamic?type=queryString&parameter=q}';
		$source = self::factory()->post->create( array( 'post_content' => '<!-- wp:paragraph --><p title="' . $tag . '">[otter_probe]<o-dynamic data-type="queryString" data-parameter="q">x</o-dynamic></p><!-- /wp:paragraph -->' ) );
		$this->go_to( add_query_arg( 'q', rawurlencode( '[otter_probe id=1]' ), get_permalink( $source ) ) );

		$result = $this->render_with_probe_shortcode( '<div><o-dynamic data-type="postContent">x</o-dynamic></div>[otter_probe]' );

		$this->assertSame( 2, substr_count( $result, 'PROBE-RAN' ), $result );
		$this->assertSame( 2, substr_count( html_entity_decode( $result ), '[otter_probe id=1]' ), $result );
	}

	public function test_resolved_image_lists_keep_shortcodes_literal(): void {
		$urls = array( 'http://[otter_probe]/one.png', 'http://[otter_probe]/two.png' );
		add_filter( 'otter_blocks_evaluate_dynamic_content_media_content', function () use ( $urls ) { return $urls; } );

		$result = html_entity_decode( $this->render_with_probe_shortcode( $this->provide_url_markup()['image'][0] ) );

		$this->assertStringNotContainsString( 'PROBE-RAN', $result );
		foreach ( $urls as $url ) {
			$this->assertStringContainsString( 'src="' . $url . '"', $result );
		}
	}

	public function test_authored_encoded_brackets_stay_literal_beside_a_magic_tag(): void {
		$result = $this->render_with_probe_shortcode( '<p title="&#91;otter_probe&#93; {otterDynamic?type=siteTitle}">Text</p>' );

		$this->assertStringNotContainsString( 'PROBE-RAN', $result );
		$this->assertStringContainsString( 'title="[otter_probe] ' . get_bloginfo( 'name' ) . '"', html_entity_decode( $result ), $result );
	}

	/**
	 * A value must not complete a shortcode whose brackets the author typed around it.
	 *
	 * @dataProvider provide_authored_brackets
	 *
	 * @param string $markup   Markup with authored brackets around the value.
	 * @param string $expected Decoded output.
	 */
	public function test_value_does_not_complete_a_shortcode_in_authored_brackets( string $markup, string $expected ): void {
		$this->configure_pro_dynamic_content_license( true );
		$this->go_to( add_query_arg( array( 'q' => 'otter_probe', 'part' => 'probe' ), get_permalink( $this->post_id ) ) );

		$result = $this->render_with_probe_shortcode( $markup );

		$this->assertStringNotContainsString( 'PROBE-RAN', $result );
		$this->assertStringContainsString( $expected, html_entity_decode( $result ), $result );
	}

	/**
	 * Authored brackets around a queryString value.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function provide_authored_brackets(): array {
		$tag = '{otterDynamic?type=queryString&parameter=q}';

		return array(
			'dynamic element' => array( '<p>[<o-dynamic data-type="queryString" data-parameter="q">x</o-dynamic>]</p>', '[otter_probe]' ),
			'magic tag'       => array( '<p>[' . $tag . ']</p>', '[otter_probe]' ),
			'attribute'       => array( '<p title="[' . $tag . ']">Text</p>', 'title="[otter_probe]"' ),
			'script'          => array( '<script>var t = [' . $tag . '];</script>', 'var t = [otter_probe];' ),
			'before, after'   => array( '<p><o-dynamic data-type="queryString" data-parameter="q" data-before="Go [" data-after="]">x</o-dynamic></p>', 'Go [otter_probe]' ),
			'before, partial' => array( '<p><o-dynamic data-type="queryString" data-parameter="part" data-before="[otter_" data-after="]">x</o-dynamic></p>', '[otter_probe]' ),
			'tag before'      => array( '<p>{otterDynamic?type=queryString&parameter=q&before=[&after=]}</p>', '[otter_probe]' ),
			'attribute before' => array( '<p title="{otterDynamic?type=queryString&parameter=q&before=[&after=]}">Text</p>', 'title="[otter_probe]"' ),
			'script before'   => array( '<script>var t = {otterDynamic?type=queryString&parameter=q&before=[&after=]};</script>', 'var t = [otter_probe];' ),
		);
	}

	/**
	 * A value may only fill an attribute that the author named, and never leave it.
	 *
	 * @dataProvider provide_shortcode_slots
	 *
	 * @param string $markup   Markup with an authored shortcode around the `q` value.
	 * @param string $value    Visitor value.
	 * @param string $expected Output, with the attributes and content the shortcode received as JSON.
	 */
	public function test_value_stays_in_the_shortcode_attribute_the_author_named( string $markup, string $value, string $expected ): void {
		$this->configure_pro_dynamic_content_license( true );
		$this->go_to( add_query_arg( 'q', rawurlencode( $value ), get_permalink( $this->post_id ) ) );
		$GLOBALS['post'] = get_post( $this->post_id );
		add_shortcode( 'otter_probe', function ( $atts, $content ) { return 'RAN' . wp_json_encode( array( $atts, $content ) ); } );

		$result = apply_filters( 'the_content', '<!-- wp:paragraph -->' . $markup . '<!-- /wp:paragraph -->' );
		remove_shortcode( 'otter_probe' );

		$this->assertStringContainsString( $expected, html_entity_decode( $result, ENT_QUOTES | ENT_HTML5 ), $result );
	}

	/**
	 * Authored shortcodes, a value that tries to leave its place, and the output.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public function provide_shortcode_slots(): array {
		$tag     = '{otterDynamic?type=queryString&parameter=q}';
		$element = '<o-dynamic data-type="queryString" data-parameter="q">x</o-dynamic>';
		$around  = static function ( $before, $after = ']' ) {
			return '<p><o-dynamic data-type="queryString" data-parameter="q" data-before="' . $before . '" data-after="' . $after . '">x</o-dynamic></p>';
		};
		$five    = 'RAN[{"id":"5"},""]';

		return array(
			// The author names the attribute, so the shortcode runs.
			'before, plain'             => array( $around( '[otter_probe id=' ), '5', $five ),
			'before, space'             => array( $around( '[otter_probe id=' ), '5 evil=1', $five ),
			'before, encoded quotes'    => array( $around( '[otter_probe id=&quot;', '&quot;]' ), '5 evil=1', 'RAN[{"id":""5""},""]' ),
			'before, second attribute'  => array( $around( '[otter_probe a=1 id=' ), '5 evil=1', 'RAN[{"a":"1","id":"5"},""]' ),
			'before, slash'             => array( $around( '[otter_probe id=', ']IN[/otter_probe]' ), '5/', 'RAN[{"id":"5"},"IN"]' ),
			'tag, space'                => array( "<p>[otter_probe id=$tag]</p>", '5 evil=1', $five ),
			'tag, no-break space'       => array( "<p>[otter_probe id=$tag]</p>", "5\u{a0}evil=1", $five ),
			'tag, zero width space'     => array( "<p>[otter_probe id=$tag]</p>", "5\u{200b}evil=1", $five ),
			'tag, slash'                => array( "<p>[otter_probe id=$tag]IN[/otter_probe]</p>", '5/', 'RAN[{"id":"5"},"IN"]' ),
			'tag, quoted'               => array( "<p>[otter_probe id=\"$tag\"]</p>", '5 evil=1', 'RAN[{"id":"5 evil=1"},""]' ),
			'tag, quoted, backslash'    => array( "<p>[otter_probe id=\"$tag\"]</p>", '\x5botter_probe\x5d', 'RAN[{"id":"x5botter_probex5d"},""]' ),
			'tag, quote not closed'     => array( "<p>[otter_probe id=\"$tag]</p>", '5 evil=1', '5 evil=1]</p>' ),
			'two tags in one attribute' => array( "<p>[otter_probe id=$tag$tag]</p>", '5 evil=1', 'RAN[{"id":"55"},""]' ),
			'two attributes'            => array( "<p>[otter_probe id=$tag b=\"$tag\"]</p>", '5 evil=1', 'RAN[{"id":"5","b":"5 evil=1"},""]' ),
			'element, space'            => array( "<p>[otter_probe id=$element]</p>", '5 evil=1', $five ),
			'element, quoted'           => array( "<p>[otter_probe id=\"$element\"]</p>", '5 evil=1', 'RAN[{"id":"5 evil=1"},""]' ),
			'html attribute'            => array( "<p title='[otter_probe id=$tag b=$tag]'>T</p>", '5 evil=1', 'RAN[{"id":"5","b":"5"},""]' ),
			'html attribute, quoted'    => array( "<p title='[otter_probe id=\"$tag\"]'>T</p>", '5 evil=1', 'title="[otter_probe id="5 evil=1"]"' ),
			'html attribute, quoted element' => array( "<p title='[otter_probe id=\"$element\"]$tag'>T</p>", '5 evil=1', 'title="[otter_probe id="5 evil=1"]5 evil=1"' ),
			'html attribute, mixed'     => array( "<p title='[otter_probe id=$element b=$tag]'>T</p>", '5&#32;evil=1', 'RAN[{"id":"5","b":"5"},""]' ),
			'script'                    => array( "<script>[otter_probe id=$tag]</script>", '5]x', $five ),
			'content'                   => array( "<p>[otter_probe]{$tag}[/otter_probe]</p>", '5 evil=1', 'RAN[[],"5 evil=1"]' ),
			'script content'            => array( "<script>[otter_probe]{$tag}[/otter_probe]</script>", 'a[/otter_probe]b', 'RAN[[],"a[\/otter_probe]b"]' ),

			// The author names no attribute, so the text prints.
			'before, no attribute'      => array( $around( '[otter_probe ' ), 'Hello', '[otter_probe Hello]' ),
			'before, named by value'    => array( $around( '[otter_probe a=1 ' ), 'evil=1', '[otter_probe a=1 evil=1]' ),
			'tag, no attribute'         => array( "<p>[otter_probe $tag]</p>", 'evil=1', '[otter_probe evil=1]' ),
			'element, no attribute'     => array( "<p>[otter_probe $element]</p>", 'evil=1', '[otter_probe evil=1]' ),
			'html attribute, no attribute' => array( "<p title='[otter_probe $tag]'>T</p>", 'evil=1', 'title="[otter_probe evil=1]"' ),
			'html attribute, encoded'   => array( "<p title='$element$tag'>T</p>", '&#x5b;otter_probe&#x5D;', 'title="[otter_probe][otter_probe]"' ),

			'html attribute, encoded without semicolon' => array( "<p title='$element$tag'>T</p>", '&#91otter_probe&#93', 'otter_probe' ),
			'html attribute, tag with brackets' => array( "<p title='[otter_probe a={otterDynamic?type=postID&before=[&after=]} id=$element]'>T</p>", '5&#32;evil=1', ',"id":"5"},""]' ),
			'script, brackets in value' => array( "<script>[$tag]</script>", 'otter_probe[x]', '[otter_probe[x]]' ),

			// Brackets that are not a shortcode do not change the value.
			'not a shortcode'           => array( "<p>[Note from=$tag]</p>", 'A B "C"', '[Note from=A B "C"]' ),
			'array in script'           => array( "<script>var a = [b, c=\"$tag\"];</script>", 'A] B', 'var a = [b, c="A] B"];' ),
		);
	}

	public function test_unfinished_magic_tag_before_a_value_leaves_no_placeholder(): void {
		$result = do_blocks( '<!-- wp:paragraph --><p>{otterDynamic? "<o-dynamic data-type="postID">x</o-dynamic>"}</p><!-- /wp:paragraph -->' );

		$this->assertStringContainsString( '{otterDynamic? "' . $this->post_id . '"}', html_entity_decode( $result ), $result );
	}

	public function test_display_name_does_not_leave_a_quoted_shortcode_attribute(): void {
		wp_update_user( array( 'ID' => $this->user_id, 'display_name' => 'A" evil="1' ) );
		$GLOBALS['post'] = get_post( $this->post_id );
		add_shortcode( 'otter_probe', function ( $atts ) { return 'RAN' . wp_json_encode( $atts ); } );

		$result = apply_filters( 'the_content', '<!-- wp:paragraph --><p>[otter_probe id="{otterDynamic?type=authorName}"]</p><!-- /wp:paragraph -->' );
		remove_shortcode( 'otter_probe' );

		$this->assertStringContainsString( 'RAN{"id":"A"}', $result );
	}

	public function test_before_text_does_not_open_a_shortcode_for_list_values(): void {
		add_filter( 'otter_blocks_evaluate_dynamic_content_text', function () { return array( 'otter_probe', 'otter_probe' ); } );

		$result = $this->render_with_probe_shortcode( '<p><o-dynamic data-type="otterTestList" data-before="[" data-after="]">x</o-dynamic></p>' );

		$this->assertStringNotContainsString( 'PROBE-RAN', $result );
		$this->assertSame( 2, substr_count( html_entity_decode( $result ), '[otter_probe]' ), $result );
	}

	public function test_complete_shortcodes_in_before_and_after_still_run(): void {
		$result = $this->render_with_probe_shortcode( '<p><o-dynamic data-type="siteTitle" data-before="[otter_probe] " data-after=" [otter_probe]">x</o-dynamic></p>' );

		$this->assertStringContainsString( 'PROBE-RAN ' . get_bloginfo( 'name' ) . ' PROBE-RAN', $result );
	}

	/**
	 * Browsers do not decode entities in script and style bodies, so only a real shortcode is encoded there.
	 */
	public function test_brackets_keep_their_meaning_in_raw_text_elements(): void {
		$title = '[Draft] Post';
		wp_update_post( array( 'ID' => $this->post_id, 'post_title' => $title ) );
		$markup = '<script>var a = [1], t = "{otterDynamic?type=postTitle}", e = "&#91;";</script><style>{otterDynamic?type=postTitle}{color:red}</style>';

		$result = $this->render_with_probe_shortcode( $markup );
		$this->assertStringContainsString( '<script>var a = [1], t = "' . $title . '", e = "&#91;";</script><style>' . $title . '{color:red}</style>', $result );

		wp_update_post( array( 'ID' => $this->post_id, 'post_title' => $title . ' [otter_probe]' ) );
		$result = $this->render_with_probe_shortcode( $markup );
		$this->assertStringNotContainsString( 'PROBE-RAN', $result );
		$this->assertStringContainsString( 't = "' . $title . ' &#91;otter_probe]"', $result );

		// A tag inside a script is a string, not markup.
		$markup = '<script data-id="{otterDynamic?type=postID}">const a = [1], t = \'<p title="[{otterDynamic?type=postID}] {otterDynamic?type=postTitle}">\', b = [2];</script>';
		$result = $this->render_with_probe_shortcode( $markup );
		$this->assertStringContainsString( '<script data-id="' . $this->post_id . '">const a = [1], t = \'<p title="[' . $this->post_id . '] ' . $title . ' &#91;otter_probe]">\', b = [2];</script>', $result );
	}

	public function test_acf_wysiwyg_shortcodes_do_not_run(): void {
		if ( ! defined( 'OTTER_TEST_ACF_GET_FIELD_STUB' ) ) {
			$this->markTestSkipped( 'The ACF test double is not active.' );
		}
		$this->configure_pro_dynamic_content_license( true );
		$GLOBALS['otter_test_acf_fields'] = array( 'field_wysiwyg' => array( 'name' => 'wysiwyg', 'type' => 'wysiwyg', 'value' => 'Text [otter_probe]' ) );
		add_filter( 'acf_the_content', 'do_shortcode', 11 );

		$result = $this->render_with_probe_shortcode( '<p><o-dynamic data-type="acf" data-meta-key="field_wysiwyg">x</o-dynamic></p>' );
		add_shortcode( 'otter_probe', function () { return 'PROBE-RAN'; } );
		$result .= do_shortcode( ( new \ThemeIsle\OtterPro\Plugins\Posts_ACF_Integration() )->render_acf_fields( '', array( 'customMetas' => array( array( 'id' => 'custom_1', 'field' => 'field_wysiwyg' ) ) ), $this->post_id, 'custom_1' ) );
		remove_shortcode( 'otter_probe' );

		$this->assertStringNotContainsString( 'PROBE-RAN', $result );
		$this->assertSame( 2, substr_count( html_entity_decode( $result ), 'Text [otter_probe]' ), $result );
		$this->assertSame( 11, has_filter( 'acf_the_content', 'do_shortcode' ) );
	}

	/**
	 * ACF keeps one formatted value per request, so Otter and other readers must not share it.
	 */
	public function test_acf_reads_do_not_share_the_formatted_value_cache(): void {
		if ( ! defined( 'OTTER_TEST_ACF_GET_FIELD_STUB' ) ) {
			$this->markTestSkipped( 'The ACF test double is not active.' );
		}
		$this->configure_pro_dynamic_content_license( true );
		add_filter( 'acf_the_content', 'do_shortcode', 11 );
		add_shortcode( 'otter_probe', function () { return 'PROBE-RAN'; } );
		$GLOBALS['otter_test_acf_fields'] = array( 'field_wysiwyg' => array( 'name' => 'wysiwyg', 'type' => 'wysiwyg', 'value' => 'Text [otter_probe]' ) );
		$data                             = array( 'type' => 'acf', 'metaKey' => 'field_wysiwyg', 'context' => $this->post_id );

		foreach ( array( true, false ) as $otter_reads_first ) {
			$GLOBALS['otter_test_acf_cache'] = array();
			$otter                           = $otter_reads_first ? $this->dynamic_content_pro->get_acf( $data ) : null;
			$theme                           = get_field( 'field_wysiwyg', $this->post_id );
			$otter                           = $otter ?? $this->dynamic_content_pro->get_acf( $data );

			$this->assertSame( 'Text PROBE-RAN', $theme );
			$this->assertSame( 'Text [otter_probe]', $otter );
		}
		remove_shortcode( 'otter_probe' );
	}

	public function test_acf_links_and_images_do_not_run_shortcodes(): void {
		if ( ! defined( 'OTTER_TEST_ACF_GET_FIELD_STUB' ) ) {
			$this->markTestSkipped( 'The ACF test double is not active.' );
		}
		$GLOBALS['otter_test_acf_cache']  = array();
		$GLOBALS['otter_test_acf_fields'] = array( 'field_wysiwyg' => array( 'name' => 'wysiwyg', 'type' => 'wysiwyg', 'value' => 'https://example.org/[otter_probe].png' ) );
		add_filter( 'acf_the_content', 'do_shortcode', 11 );
		$runs = 0;
		add_shortcode( 'otter_probe', function () use ( &$runs ) { $runs++; return 'PROBE-RAN'; } );
		$request = new WP_REST_Request( 'GET', '/otter/v1/dynamic' );
		$request->set_query_params( array( 'type' => 'acf', 'meta' => 'field_wysiwyg', 'context' => $this->post_id ) );

		$this->dynamic_content_pro->evaluate_content_link( '', array( 'type' => 'acfURL', 'metaKey' => 'field_wysiwyg', 'context' => $this->post_id ) );
		$this->dynamic_content_pro->evaluate_content_media_content( '', array( 'type' => 'acf', 'meta' => 'field_wysiwyg', 'context' => $this->post_id ) );
		$this->dynamic_content_pro->evaluate_content_media_server( '', $request );
		remove_shortcode( 'otter_probe' );

		$this->assertSame( 0, $runs );
	}

	/**
	 * @testWith ["[", "otter_probe", "[otter_probe]"]
	 *           ["[otter_probe ", "evil=1", "[otter_probe evil=1]"]
	 *           ["[otter_probe id=", "5 evil=1", "RAN{\"id\":\"5\"}"]
	 *
	 * @param string $prepend  Text the field prints before the value.
	 * @param string $value    Field value.
	 * @param string $expected Decoded output.
	 */
	public function test_posts_grid_acf_prepend_does_not_open_a_shortcode( string $prepend, string $value, string $expected ): void {
		if ( ! defined( 'OTTER_TEST_ACF_GET_FIELD_STUB' ) ) {
			$this->markTestSkipped( 'The ACF test double is not active.' );
		}
		$GLOBALS['otter_test_acf_fields'] = array( 'field_text' => array( 'name' => 'text', 'type' => 'text', 'value' => $value, 'prepend' => $prepend, 'append' => ']' ) );
		add_shortcode( 'otter_probe', function ( $atts ) { return 'RAN' . wp_json_encode( $atts ); } );

		$result = do_shortcode( ( new \ThemeIsle\OtterPro\Plugins\Posts_ACF_Integration() )->render_acf_fields( '', array( 'customMetas' => array( array( 'id' => 'custom_1', 'field' => 'field_text' ) ) ), $this->post_id, 'custom_1' ) );
		remove_shortcode( 'otter_probe' );

		$this->assertStringContainsString( '>' . $expected . '<', html_entity_decode( $result ) );
	}

	public function test_posts_grid_acf_array_value_does_not_fail(): void {
		if ( ! defined( 'OTTER_TEST_ACF_GET_FIELD_STUB' ) ) {
			$this->markTestSkipped( 'The ACF test double is not active.' );
		}
		$GLOBALS['otter_test_acf_fields'] = array( 'field_list' => array( 'name' => 'list', 'type' => 'checkbox', 'value' => array( 'One', 'Two' ), 'append' => 'After' ) );

		// PHP warns about the array, as it did before the value was escaped.
		$result = @( new \ThemeIsle\OtterPro\Plugins\Posts_ACF_Integration() )->render_acf_fields( '', array( 'customMetas' => array( array( 'id' => 'custom_1', 'field' => 'field_list' ) ) ), $this->post_id, 'custom_1' );

		$this->assertStringContainsString( 'After</div>', $result );
	}

	public function test_about_author_and_posts_grid_keep_shortcodes_literal(): void {
		$payload = '[otter_probe]';
		wp_update_user( array( 'ID' => $this->user_id, 'display_name' => $payload, 'description' => $payload ) );
		wp_update_term( $this->category_id, 'category', array( 'name' => $payload ) );
		wp_update_post( array( 'ID' => $this->post_id, 'post_title' => $payload, 'post_excerpt' => $payload ) );
		$GLOBALS['post'] = get_post( $this->post_id );
		setup_postdata( $GLOBALS['post'] );
		$attributes = array(
			'template'            => array( 'category', 'title', 'meta', 'description' ),
			'displayPostCategory' => true,
			'displayFeaturedImage' => false,
		);

		add_shortcode( 'otter_probe', function () { return 'PROBE-RAN'; } );
		$author = apply_filters( 'the_content', '<!-- wp:themeisle-blocks/about-author /-->' );
		$grid   = apply_filters( 'the_content', get_comment_delimited_block_content( 'themeisle-blocks/posts-grid', $attributes, '' ) );
		remove_shortcode( 'otter_probe' );

		$this->assertStringNotContainsString( 'PROBE-RAN', $author . $grid );
		$this->assertSame( 3, substr_count( html_entity_decode( $author ), $payload ), $author );
		$this->assertSame( 5, substr_count( html_entity_decode( $grid ), $payload ), $grid );
	}

	/**
	 * Run markup through the whole `the_content` filter with a probe shortcode registered.
	 *
	 * @param string $markup Paragraph block markup.
	 * @return string
	 */
	private function render_with_probe_shortcode( string $markup ): string {
		add_shortcode( 'otter_probe', function () { return 'PROBE-RAN'; } );
		try {
			return apply_filters( 'the_content', '<!-- wp:paragraph -->' . $markup . '<!-- /wp:paragraph -->' );
		} finally {
			remove_shortcode( 'otter_probe' );
		}
	}

	public function test_resolved_list_magic_tags_remain_literal_in_nested_blocks(): void {
		$token = '{otterDynamic?type=postTitle}';
		add_filter( 'otter_blocks_evaluate_dynamic_content_text', function () use ( $token ) { return array( $token, 'Other ' . $token ); } );
		$result = do_blocks( '<!-- wp:group --><div class="wp-block-group"><!-- wp:paragraph --><p><o-dynamic data-type="otterTestList">Value</o-dynamic></p><!-- /wp:paragraph --></div><!-- /wp:group -->' );
		$this->assertSame( 2, substr_count( html_entity_decode( $result ), $token ), $result );
		$this->assertStringContainsString( 'Other ' . $token, html_entity_decode( $result ), $result );
		$this->assertStringNotContainsString( 'Test', $result );
	}

	/**
	 * @dataProvider provide_dynamic_image_post_contexts
	 *
	 * @param array{post_status: string, post_password?: string, post_type?: string} $post_args Context post.
	 */
	public function test_archive_comment_dynamic_images_enforce_post_permissions( array $post_args ): void {
		$this->configure_pro_dynamic_content_license( true );
		update_option( 'comment_registration', 0 );
		update_option( 'require_name_email', 0 );
		wp_update_post( array( 'ID' => $this->post_id, 'comment_status' => 'open' ) );
		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->set_permalink_structure( '/%postname%/' );

		try {
			$context_id = self::factory()->post->create( $post_args );
			$secret_url = 'https://example.org/confidential-' . $context_id . '.png';
			update_post_meta( $context_id, 'confidential_image', $secret_url );
			$url = get_rest_url( null, 'otter/v1/dynamic/' ) . '?type=postMeta&context=' . $context_id . '&meta=confidential_image&uid=1';
			wp_set_current_user( 0 );
			$comment = wp_handle_comment_submission(
				array(
					'comment_post_ID' => $this->post_id,
					'author' => 'Visitor ' . $context_id,
					'url' => $url,
					'comment' => 'Visitor comment ' . $context_id,
				)
			);
			$this->assertInstanceOf( WP_Comment::class, $comment );
			$this->assertSame( $url, html_entity_decode( $comment->comment_author_url ) );
			wp_set_comment_status( $comment->comment_ID, 'approve' );
			$this->go_to( get_category_link( $this->category_id ) );
			$this->assertTrue( is_archive() );
			$block = new WP_Block(
				array(
					'blockName' => 'core/latest-comments',
					'attrs' => array( 'commentsToShow' => 100, 'displayAvatar' => false, 'displayExcerpt' => false ),
				)
			);
			$image = '<!-- wp:image --><figure class="wp-block-image"><img src="' . $url . '"/></figure><!-- /wp:image -->';
			foreach ( array( 0, $subscriber_id, $editor_id ) as $user_id ) {
				wp_set_current_user( $user_id );
				$comment_markup = $block->render();
				$processor = new WP_HTML_Tag_Processor( $comment_markup );
				$this->assertTrue( $processor->next_tag( 'a' ), $comment_markup );
				$this->assertSame( $url, $processor->get_attribute( 'href' ), $comment_markup );
				$this->assertStringNotContainsString( $secret_url, $comment_markup );
				$result = do_blocks( '<!-- wp:group --><div class="wp-block-group">' . $comment_markup . $image . '</div><!-- /wp:group -->' );
				if ( $user_id === $editor_id ) {
					$this->assertStringContainsString( $secret_url, $result );
				} else {
					$this->assertStringNotContainsString( $secret_url, $result );
					$this->assertStringContainsString( 'assets/images/placeholder.jpg', $result );
				}
			}
			wp_update_post( array( 'ID' => $context_id, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'post' ) );
			wp_set_current_user( 0 );
			$this->assertStringContainsString( $secret_url, do_blocks( $image ) );
		} finally {
			$this->set_permalink_structure( '' );
		}
	}

	public function provide_dynamic_image_post_contexts(): array {
		return array(
			'private' => array( array( 'post_status' => 'private' ) ),
			'draft' => array( array( 'post_status' => 'draft' ) ),
			'password protected' => array( array( 'post_status' => 'publish', 'post_password' => 'secret' ) ),
			'non-viewable' => array( array( 'post_status' => 'publish', 'post_type' => 'wp_block' ) ),
		);
	}

	/**
	 * @dataProvider provide_dynamic_image_widget_contexts
	 *
	 * @param string $context_query Serialized widget context.
	 */
	public function test_dynamic_widget_images_use_global_post_permissions( string $context_query ): void {
		$attachment_id = self::factory()->attachment->create_object( 'widget-image.png', $this->post_id, array( 'post_mime_type' => 'image/png' ) );
		set_post_thumbnail( $this->post_id, $attachment_id );
		$image_url = get_the_post_thumbnail_url( $this->post_id );
		$this->assertNotEmpty( $image_url );
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		foreach ( array( get_category_link( $this->category_id ), home_url( '/' ), get_author_posts_url( $this->user_id ) ) as $url ) {
			wp_set_current_user( 0 );
			wp_update_post( array( 'ID' => $this->post_id, 'post_status' => 'publish' ) );
			$this->go_to( $url );
			$this->assertFalse( is_singular() );
			$this->assertSame( $this->post_id, get_the_ID() );
			foreach ( array( 'featuredImage' => $image_url, 'author' => get_avatar_url( $this->user_id ) ) as $type => $expected_url ) {
				$query = get_rest_url( null, 'otter/v1/dynamic/' );
				$query .= ( false === strpos( $query, '?' ) ? '?' : '&' ) . 'type=' . $type . $context_query . '&uid=1';
				$markup = '<!-- wp:group --><div class="wp-block-group"><!-- wp:image --><figure class="wp-block-image"><img src="' . $query . '"/></figure><!-- /wp:image --></div><!-- /wp:group -->';
				$result = do_blocks( $markup );
				$this->assertStringContainsString( $expected_url, html_entity_decode( $result ), $result );
				wp_update_post( array( 'ID' => $this->post_id, 'post_status' => 'private' ) );
				$result = do_blocks( $markup );
				$this->assertStringNotContainsString( $expected_url, html_entity_decode( $result ), $result );
				$this->assertStringContainsString( 'assets/images/placeholder.jpg', $result );
				wp_set_current_user( $editor_id );
				$result = do_blocks( $markup );
				$this->assertStringContainsString( $expected_url, html_entity_decode( $result ), $result );
				wp_set_current_user( 0 );
				wp_update_post( array( 'ID' => $this->post_id, 'post_status' => 'publish' ) );
			}
		}
		wp_update_post( array( 'ID' => $this->post_id, 'post_status' => 'draft' ) );
		$this->go_to( get_category_link( $this->category_id ) );
		$this->assertFalse( get_the_ID() );
		$this->assertStringContainsString( 'assets/images/placeholder.jpg', do_blocks( $markup ) );
	}

	public function provide_dynamic_image_widget_contexts(): array {
		return array(
			'zero' => array( '&context=0' ),
			'empty' => array( '&context=' ),
			'null' => array( '&context' ),
			'missing' => array( '' ),
			'query' => array( '&context=query' ),
		);
	}

	public function test_dynamic_product_images_require_access_to_product_and_context(): void {
		$this->configure_pro_dynamic_content_license( true );
		$attachment_id = self::factory()->attachment->create_object( 'product-image.png', $this->post_id, array( 'post_mime_type' => 'image/png' ) );
		$image_url = wp_get_attachment_image_url( $attachment_id, 'full' );
		$this->assertNotEmpty( $image_url );
		$product = new WC_Product_Simple();
		$product->set_status( 'private' );
		$product->set_image_id( $attachment_id );
		$product_id = $product->save();
		$this->go_to( get_category_link( $this->category_id ) );
		$query = get_rest_url( null, 'otter/v1/dynamic/' );
		$query .= ( false === strpos( $query, '?' ) ? '?' : '&' ) . 'type=product&context=' . $this->post_id . '&id=' . $product_id . '&uid=1';
		wp_set_current_user( 0 );
		$result = $this->dynamic_content->apply_dynamic_images( '<img src="' . $query . '">' );
		$this->assertStringNotContainsString( $image_url, $result );
		$this->assertStringContainsString( 'assets/images/placeholder.jpg', $result );
		$fallback_result = $this->dynamic_content->apply_dynamic_images( '<img src="' . $query . '&fallback=https://example.org/safe-fallback.png">' );
		$this->assertStringContainsString( 'https://example.org/safe-fallback.png', $fallback_result );
		$this->assertStringNotContainsString( $image_url, $fallback_result );

		$administrator = get_userdata( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( array( 'edit_products', 'edit_others_products', 'edit_private_products' ) as $capability ) {
			$administrator->add_cap( $capability );
		}
		wp_set_current_user( $administrator->ID );
		$this->assertTrue( current_user_can( 'edit_post', $product_id ) );
		$this->assertStringContainsString( $image_url, $this->dynamic_content->apply_dynamic_images( '<img src="' . $query . '">' ) );

		wp_update_post( array( 'ID' => $product_id, 'post_status' => 'publish' ) );
		wp_set_current_user( 0 );
		$this->assertSame( array( 'publish', true, false ), array( get_post_status( $product_id ), is_post_type_viewable( get_post_type( $product_id ) ), post_password_required( $product_id ) ) );
		$this->assertStringContainsString( $image_url, $this->dynamic_content->apply_dynamic_images( '<img src="' . $query . '">' ) );

		wp_update_post( array( 'ID' => $this->post_id, 'post_status' => 'private' ) );
		$this->assertStringNotContainsString( $image_url, $this->dynamic_content->apply_dynamic_images( '<img src="' . $query . '">' ) );
		wp_update_post( array( 'ID' => $this->post_id, 'post_status' => 'publish' ) );

		$attachment_id = self::factory()->attachment->create_object( 'site-logo.png', $this->post_id, array( 'post_mime_type' => 'image/png' ) );
		set_theme_mod( 'custom_logo', $attachment_id );
		$this->go_to( get_category_link( $this->category_id ) );
		wp_set_current_user( 0 );
		$this->assertSame( wp_get_attachment_image_url( $attachment_id, 'full' ), $this->dynamic_content->get_image( array( 'type' => 'logo', 'context' => '0' ) ) );
		set_theme_mod( 'custom_logo', 0 );
		$this->assertSame( OTTER_BLOCKS_URL . 'assets/images/placeholder.jpg', $this->dynamic_content->get_image( array( 'type' => 'logo', 'context' => '0' ) ) );
		wp_set_current_user( $this->user_id );
		$this->assertSame( get_avatar_url( $this->user_id ), $this->dynamic_content->get_image( array( 'type' => 'loggedInUser', 'context' => '0' ) ) );
		update_option( 'show_avatars', 0 );
		$this->assertSame( get_avatar_url( $this->user_id ), $this->dynamic_content->get_image( array( 'type' => 'loggedInUser', 'context' => '0' ) ) );

		$this->go_to( get_permalink( $this->post_id ) );
		$this->assertSame( get_avatar_url( $this->user_id ), $this->dynamic_content->get_image( array( 'type' => 'author', 'context' => '0' ) ) );
	}

	private function configure_pro_dynamic_content_license( bool $active ): void {
		if ( ! defined( 'OTTER_PRO_BASEFILE' ) ) {
			require_once dirname( __DIR__ ) . '/plugins/otter-pro/otter-pro.php';
		}
		$option_name = str_replace( '-', '_', strtolower( trim( basename( dirname( OTTER_PRO_BASEFILE ) ) ) ) ) . '_license_data';
		if ( $active ) {
			update_option( $option_name, (object) array( 'license' => 'valid' ) );
		} else {
			delete_option( $option_name );
		}
		$this->dynamic_content_pro->init();
	}

	/**
	 * Assert the first tag of the markup gained no attributes from the text after it.
	 *
	 * @param string $html Rewritten markup.
	 */
	private function assertNoInjectedAttributes( string $html ): void {
		$processor = new WP_HTML_Tag_Processor( $html );
		$processor->next_tag();

		$this->assertNull( $processor->get_attribute( 'onfocus' ), $html );
		$this->assertNull( $processor->get_attribute( 'autofocus' ), $html );
	}

	/**
	 * Nested postContent tags the parser accepts, beyond the double-quoted form.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function provide_parser_valid_nested_post_content_tags(): array {
		return array(
			'single quotes'            => array( "<o-dynamic data-type='postContent'>Post Content</o-dynamic>" ),
			'mixed quotes'             => array( "<o-dynamic data-type=\"postContent'>Post Content</o-dynamic>" ),
			'after another attribute'  => array( "<o-dynamic data-context=\"query\" data-type='postContent'>Post Content</o-dynamic>" ),
		);
	}

	/**
	 * Any parser-valid nested postContent tag must fire the recursion guard.
	 *
	 * @dataProvider provide_parser_valid_nested_post_content_tags
	 *
	 * @param string $nested_tag Nested tag stored in the context post.
	 */
	public function test_post_content_guard_detects_parser_valid_nested_tag( string $nested_tag ): void {
		global $wpdb;

		$nested_id = $this->factory()->post->create(
			array(
				'post_title'  => 'Nested',
				'post_status' => 'publish',
			)
		);

		// Written directly: kses on save rewrites quotes unless the author has unfiltered_html.
		$wpdb->update( $wpdb->posts, array( 'post_content' => '<!-- wp:html -->' . $nested_tag . '<!-- /wp:html -->' ), array( 'ID' => $nested_id ) );
		clean_post_cache( $nested_id );

		$this->go_to( get_permalink( $nested_id ) );

		$data      = array(
			'type'    => 'postContent',
			'context' => $nested_id,
		);
		$marked    = $this->dynamic_content->mark_exceptions( $data );
		$guard_key = $this->dynamic_content->get_exception_key( $data, $nested_id );

		// Asserted before rendering: an unfired guard recurses until the process dies.
		$this->assertArrayHasKey( $guard_key, $marked );

		$result = $this->dynamic_content->apply_dynamic_content( '<p><o-dynamic data-type="postContent">Post Content</o-dynamic></p>' );

		wp_delete_post( $nested_id, true );

		$this->assertSame( '<p></p>', $result );
	}

	/**
	 * A postContent tag that only appears in rendered block output must not
	 * render the post inside itself.
	 */
	public function test_post_content_tag_added_at_render_time_does_not_recurse(): void {
		$post_id = $this->factory()->post->create(
			array(
				'post_title'   => 'Rendered tag',
				'post_content' => '<!-- wp:paragraph --><p>Rendered tag body</p><!-- /wp:paragraph -->',
				'post_status'  => 'publish',
			)
		);

		$renders = 0;
		$inject  = function ( string $block_content, array $block ) use ( &$renders ): string {
			if ( 'core/paragraph' !== $block['blockName'] || false === strpos( $block_content, 'Rendered tag body' ) ) {
				return $block_content;
			}

			++$renders;

			// Stops the unguarded recursion so the test fails instead of exhausting memory.
			if ( $renders > 5 ) {
				return $block_content;
			}

			return $block_content . '<p><o-dynamic data-type="postContent">Post Content</o-dynamic></p>';
		};
		add_filter( 'render_block', $inject, 9, 2 );

		$this->go_to( get_permalink( $post_id ) );

		$result = $this->dynamic_content->apply_dynamic_content( '<div><o-dynamic data-type="postContent">Post Content</o-dynamic></div>' );

		remove_filter( 'render_block', $inject, 9 );
		wp_delete_post( $post_id, true );

		$this->assertSame( 1, $renders );
		$this->assertSame( 1, substr_count( $result, 'Rendered tag body' ) );
		$this->assertStringNotContainsString( '<o-dynamic', $result );
	}

	/**
	 * The recursion guard must be released after each render, so sibling
	 * postContent tags for the same post all render.
	 */
	public function test_sibling_post_content_tags_each_render(): void {
		$post_id = $this->factory()->post->create(
			array(
				'post_title'   => 'Sibling tags',
				'post_content' => '<!-- wp:paragraph --><p>Sibling body</p><!-- /wp:paragraph -->',
				'post_status'  => 'publish',
			)
		);

		$this->go_to( get_permalink( $post_id ) );

		$tag    = '<div><o-dynamic data-type="postContent">Post Content</o-dynamic></div>';
		$result = $this->dynamic_content->apply_dynamic_content( $tag . $tag );

		wp_delete_post( $post_id, true );

		$this->assertSame( 2, substr_count( $result, 'Sibling body' ) );
	}

	public function test_unnamed_blocks_pass_visitor_escaping_without_notices(): void {
		$freeform = parse_blocks( '<p>Example</p>' )[0];
		$this->assertNull( $freeform['blockName'] );

		$blocks = array(
			'freeform'    => $freeform,
			'missing key' => array( 'attrs' => array() ),
			'integer'     => array( 'blockName' => 5 ),
			'array'       => array( 'blockName' => array( 'core/search' ) ),
		);
		foreach ( $blocks as $label => $block ) {
			$captured = array();
			set_error_handler(
				function ( int $errno, string $errstr ) use ( &$captured ): bool {
					$captured[] = $errstr;
					return true;
				}
			);
			$result = $this->dynamic_content->escape_visitor_block_magic_tags( '<p>Example</p>', $block );
			restore_error_handler();

			$this->assertSame( array(), $captured, $label );
			$this->assertSame( '<p>Example</p>', $result, $label );
		}
	}

	/**
	 * The ACF dynamic tag does not read a protected meta key (otter-internals#320).
	 */
	public function test_get_acf_blocks_a_protected_meta_key() {
		$GLOBALS['otter_test_acf_fields'] = array( '_secret' => array( 'value' => 'ACF Secret' ) );

		$result = $this->dynamic_content_pro->get_acf( array(
			'metaKey' => '_secret',
			'context' => $this->post_id,
			'default' => 'KEPT',
		) );

		$this->assertSame( 'KEPT', $result );
		$this->assertStringNotContainsString( 'ACF Secret', $result );

		unset( $GLOBALS['otter_test_acf_fields'] );
	}

	/**
	 * An ACF field key that resolves to a protected name is blocked too.
	 */
	public function test_get_acf_blocks_an_acf_field_with_a_protected_name() {
		$GLOBALS['otter_test_acf_fields'] = array( 'field_x' => array( 'name' => '_secret', 'value' => 'ACF Secret' ) );

		$result = $this->dynamic_content_pro->get_acf( array(
			'metaKey' => 'field_x',
			'context' => $this->post_id,
			'default' => 'KEPT',
		) );

		$this->assertSame( 'KEPT', $result );
		$this->assertStringNotContainsString( 'ACF Secret', $result );

		unset( $GLOBALS['otter_test_acf_fields'] );
	}

	/**
	 * The dynamic image does not put a protected meta value into the src.
	 */
	public function test_media_content_blocks_protected_post_meta() {
		update_post_meta( $this->post_id, '_img', 'https://evil.example/x.png' );

		$result = $this->dynamic_content_pro->evaluate_content_media_content( 'ORIGINAL', array(
			'type'    => 'postMeta',
			'meta'    => '_img',
			'context' => $this->post_id,
		) );

		$this->assertSame( 'ORIGINAL', $result );
	}

	/**
	 * A sub-field under a protected ACF repeater is blocked through the parent chain.
	 */
	public function test_get_acf_blocks_a_sub_field_under_a_protected_repeater() {
		$GLOBALS['otter_test_acf_fields'] = array(
			'field_leaf'     => array( 'key' => 'field_leaf', 'name' => 'leaf', 'parent' => 'field_repeater', 'value' => 'ACF Secret' ),
			'field_repeater' => array( 'key' => 'field_repeater', 'name' => '_secret', 'parent' => 0 ),
		);

		$result = $this->dynamic_content_pro->get_acf( array(
			'metaKey' => 'field_leaf',
			'context' => $this->post_id,
			'default' => 'KEPT',
		) );

		$this->assertSame( 'KEPT', $result );
		$this->assertStringNotContainsString( 'ACF Secret', $result );

		unset( $GLOBALS['otter_test_acf_fields'] );
	}

	/**
	 * The Posts Grid ACF custom field does not print a protected field (otter-internals#320).
	 */
	public function test_posts_acf_integration_blocks_a_protected_field() {
		$GLOBALS['otter_test_acf_fields'] = array(
			'field_secret' => array( 'name' => '_secret', 'value' => 'ACF Secret Value' ),
		);

		$integration = new \ThemeIsle\OtterPro\Plugins\Posts_ACF_Integration();
		$attributes  = array(
			'customMetas' => array(
				array( 'id' => 'custom_1', 'field' => 'field_secret', 'display' => true ),
			),
		);

		$result = $integration->render_acf_fields( 'BASE', $attributes, $this->post_id, 'custom_1' );

		$this->assertSame( 'BASE', $result );
		$this->assertStringNotContainsString( 'ACF Secret Value', $result );

		unset( $GLOBALS['otter_test_acf_fields'] );
	}

	/**
	 * The dynamic image ACF branch does not surface a protected field value.
	 */
	public function test_media_content_blocks_protected_acf_field() {
		$GLOBALS['otter_test_acf_fields'] = array( 'field_secret' => array( 'name' => '_secret', 'value' => 'https://evil.example/x.png' ) );

		$result = $this->dynamic_content_pro->evaluate_content_media_content( 'ORIGINAL', array(
			'type'    => 'acf',
			'meta'    => 'field_secret',
			'context' => $this->post_id,
		) );

		$flat = is_array( $result ) ? implode( ' ', $result ) : (string) $result;
		$this->assertStringNotContainsString( 'evil.example', $flat );

		unset( $GLOBALS['otter_test_acf_fields'] );
	}

	/**
	 * is_protected_acf_field() terminates on a cyclic parent chain.
	 */
	public function test_is_protected_acf_field_handles_a_cyclic_parent_chain() {
		$GLOBALS['otter_test_acf_fields'] = $this->cyclic_acf_fields();

		$this->assertFalse( \ThemeIsle\OtterPro\Plugins\Dynamic_Content::is_protected_acf_field( 10 ) );

		unset( $GLOBALS['otter_test_acf_fields'] );
	}

	/**
	 * A key another plugin protects via the is_protected_meta filter (without a `_` prefix) is blocked too.
	 */
	public function test_blocks_a_filter_protected_meta_key() {
		update_post_meta( $this->post_id, 'snap_x', 'https://evil.example/x.png' );

		$filter = static function ( $protected, $meta_key ) {
			return 'snap_x' === $meta_key ? true : $protected;
		};
		add_filter( 'is_protected_meta', $filter, 10, 2 );

		$result = $this->dynamic_content_pro->evaluate_content_media_content( 'ORIGINAL', array(
			'type'    => 'postMeta',
			'meta'    => 'snap_x',
			'context' => $this->post_id,
		) );

		remove_filter( 'is_protected_meta', $filter, 10 );

		$this->assertSame( 'ORIGINAL', $result );
	}

	/**
	 * Author meta honors a filter that protects a key only for user meta.
	 */
	public function test_author_meta_blocks_a_user_only_filter_protected_key() {
		$author_id = self::factory()->user->create();
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );
		update_user_meta( $author_id, 'nick_x', 'secret-nick' );

		$filter = static function ( $protected, $meta_key, $meta_type ) {
			return ( 'nick_x' === $meta_key && 'user' === $meta_type ) ? true : $protected;
		};
		add_filter( 'is_protected_meta', $filter, 10, 3 );

		$result = $this->dynamic_content_pro->get_author_meta( array(
			'metaKey' => 'nick_x',
			'context' => $post_id,
			'default' => 'DEF',
		) );

		remove_filter( 'is_protected_meta', $filter, 10 );

		$this->assertSame( 'DEF', $result );
		$this->assertStringNotContainsString( 'secret-nick', $result );
	}

	/**
	 * Author meta blocks the core user-field aliases, so `pass` cannot return the password hash.
	 */
	public function test_author_meta_blocks_core_user_aliases() {
		global $wpdb;

		$author_id = self::factory()->user->create();
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );

		// Seed the reset key so the activation_key alias has a value to leak without the fix.
		$wpdb->update( $wpdb->users, array( 'user_activation_key' => 'secret-key' ), array( 'ID' => $author_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_user_cache( $author_id );

		foreach ( array( 'pass', 'activation_key' ) as $alias ) {
			$result = $this->dynamic_content_pro->get_author_meta( array(
				'metaKey' => $alias,
				'context' => $post_id,
				'default' => 'DEF',
			) );

			$this->assertSame( 'DEF', $result, "The '$alias' alias must be blocked." );
		}
	}

	/**
	 * Author meta blocks the legacy user_level key, so a visitor cannot read the author's capability level.
	 */
	public function test_author_meta_blocks_user_level() {
		$author_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );

		$result = $this->dynamic_content_pro->get_author_meta( array(
			'metaKey' => 'user_level',
			'context' => $post_id,
			'default' => 'DEF',
		) );

		$this->assertSame( 'DEF', $result );
	}

	/**
	 * A post field literally named user_level is not user meta, so it stays readable.
	 */
	public function test_post_meta_allows_a_field_named_user_level() {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, 'user_level', 'Beginner' );

		$result = $this->dynamic_content_pro->get_post_meta( array(
			'metaKey' => 'user_level',
			'context' => $post_id,
			'default' => 'DEF',
		) );

		$this->assertSame( 'Beginner', $result );
	}

	/**
	 * Logged-in user meta honors a filter that protects a key only for user meta.
	 */
	public function test_loggedin_meta_blocks_a_user_only_filter_protected_key() {
		$uid = self::factory()->user->create();
		wp_set_current_user( $uid );
		update_user_meta( $uid, 'nick_x', 'secret-nick' );

		$filter = static function ( $protected, $meta_key, $meta_type ) {
			return ( 'nick_x' === $meta_key && 'user' === $meta_type ) ? true : $protected;
		};
		add_filter( 'is_protected_meta', $filter, 10, 3 );

		$result = $this->dynamic_content_pro->get_loggedin_meta( array(
			'metaKey' => 'nick_x',
			'default' => 'DEF',
		) );

		remove_filter( 'is_protected_meta', $filter, 10 );

		$this->assertSame( 'DEF', $result );
	}

	/**
	 * Author meta resolves a back-compat field to its real meta key before the filter check.
	 */
	public function test_author_meta_blocks_a_filter_protected_back_compat_field() {
		$author_id = self::factory()->user->create();
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );
		update_user_meta( $author_id, 'first_name', 'secret-first' );

		$filter = static function ( $protected, $meta_key, $meta_type ) {
			return ( 'first_name' === $meta_key && 'user' === $meta_type ) ? true : $protected;
		};
		add_filter( 'is_protected_meta', $filter, 10, 3 );

		$result = $this->dynamic_content_pro->get_author_meta( array(
			'metaKey' => 'user_firstname',
			'context' => $post_id,
			'default' => 'DEF',
		) );

		remove_filter( 'is_protected_meta', $filter, 10 );

		$this->assertSame( 'DEF', $result );
		$this->assertStringNotContainsString( 'secret-first', $result );
	}

	/**
	 * A user meta key named like a core alias is still checked verbatim against the filter.
	 */
	public function test_loggedin_meta_checks_an_alias_named_key_verbatim() {
		$uid = self::factory()->user->create();
		wp_set_current_user( $uid );
		update_user_meta( $uid, 'email', 'secret-mail' );

		$filter = static function ( $protected, $meta_key, $meta_type ) {
			return ( 'email' === $meta_key && 'user' === $meta_type ) ? true : $protected;
		};
		add_filter( 'is_protected_meta', $filter, 10, 3 );

		$result = $this->dynamic_content_pro->get_loggedin_meta( array(
			'metaKey' => 'email',
			'default' => 'DEF',
		) );

		remove_filter( 'is_protected_meta', $filter, 10 );

		$this->assertSame( 'DEF', $result );
	}
}
