<?php
/**
 * Class CSS
 *
 * @package gutenberg-blocks
 */

use ThemeIsle\GutenbergBlocks\Registration;
use ThemeIsle\GutenbergBlocks\Plugins\Block_Conditions;
use Yoast\PHPUnitPolyfills\Polyfills\AssertEqualsCanonicalizing;
use Yoast\PHPUnitPolyfills\Polyfills\AssertNotEqualsCanonicalizing;

/**
 * Dynamic Content Test Case.
 */
class TestBlockConditions extends WP_UnitTestCase
{
	/**
	 * The block conditions instance.
	 *
	 * @var Block_Conditions
	 */
	protected $block_conditions;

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
		$this->block_conditions = new Block_Conditions();
		$this->pro_conditions   = new \ThemeIsle\OtterPro\Plugins\Block_Conditions();
		$this->user_id          = wp_create_user( 'test_user_deletion', 'userlogin', 'test@userrecover.com' );

		$this->block_conditions->init();

		add_filter( 'otter_blocks_evaluate_condition', array( $this->pro_conditions, 'evaluate_condition' ), 10, 3 );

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
			)
		);

		// Add some meta values to the post.
		update_post_meta( $this->post_id, 'test_meta', 'test' );

		// Add some meta to the user.
		update_user_meta( $this->user_id, 'test_meta', 'test' );

		// Set the post as the current post.
		$this->go_to( get_permalink( $this->post_id ) );
	}

	public function tear_down()
	{
		wp_delete_user( $this->user_id, true );
		wp_delete_post( $this->post_id, true );
		wp_delete_term( $this->category_id, 'category' );
		wp_dequeue_style( 'o-condition-hide' );
		wp_deregister_style( 'o-condition-hide' );
		Registration::$scripts_loaded['condition_hide_on'] = false;
		parent::tear_down();
	}

	/**
	 * Test logged-in user when user is logged in.
	 */
	public function test_logged_in_user_on_login() {
		wp_set_current_user( $this->user_id );

		$condition = array(
			'type' => 'loggedInUser',
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertTrue( $result );
	}

	/**
	 * Test logged-in user when user is not logged in.
	 */
	public function test_logged_in_user_on_logout() {

		$condition = array(
			'type' => 'loggedInUser',
		);

		wp_set_current_user( 0 );

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertFalse( $result );
	}

	/**
	 * Test logged-out user when user is logged in.
	 */
	public function test_logged_out_user_on_login() {
		wp_set_current_user( $this->user_id );

		$condition = array(
			'type' => 'loggedOutUser',
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertFalse( $result );
	}

	/**
	 * Test logged-out user when user is not logged in.
	 */
	public function test_logged_out_user_on_logout() {

		$condition = array(
			'type' => 'loggedOutUser',
		);

		wp_set_current_user( 0 );

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertTrue( $result );
	}

	/**
	 * Test user roles when user has the role.
	 */
	public function test_user_roles_has_role() {
		wp_set_current_user( $this->user_id );
		$user = wp_get_current_user();
		$user->set_role( 'administrator' );

		$condition = array(
			'type'  => 'userRoles',
			'roles' => array( 'administrator' ),
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertTrue( $result );
	}

	/**
	 * Test user roles when user does not have the role.
	 */
	public function test_user_roles_does_not_have_role() {
		wp_set_current_user( $this->user_id );
		$user = wp_get_current_user();
		$user->set_role( 'administrator' );

		$condition = array(
			'type'  => 'userRoles',
			'roles' => array( 'editor' ),
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertFalse( $result );
	}

	/**
	 * Test the post type condition.
	 */
	public function test_post_type() {

		$condition = array(
			'type'       => 'postType',
			'post_types' => array( 'post' ),
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertTrue( $result );
	}

	/**
	 * Test the post type condition on invalid post type.
	 */
	public function test_post_type_on_invalid() {

		$condition = array(
			'type'       => 'postType',
			'post_types' => array( 'test' ),
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertFalse( $result );
	}

	/**
	 * Test the post category condition.
	 */
	public function test_post_category() {

		$condition = array(
			'type'       => 'postCategory',
			'categories' => array( $this->category_slug ),
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertTrue( $result );
	}

	/**
	 * Test the post category condition on invalid category.
	 */
	public function test_post_category_on_invalid() {

		$condition = array(
			'type'       => 'postCategory',
			'categories' => array( 'invalid' ),
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertFalse( $result );
	}

	/**
	 * Test logged in user meta.
	 */
	public function test_logged_in_user_meta() {
		wp_set_current_user( $this->user_id );

		$condition = array(
			'type'         => 'loggedInUserMeta',
			'meta_key'     => 'test_meta',
			'meta_compare' => 'is_true',
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertTrue( $result );
	}

	/**
	 * Test logged in user meta.
	 */
	public function test_logged_in_user_meta_invalid() {
		wp_set_current_user( $this->user_id );

		$condition = array(
			'type'         => 'loggedInUserMeta',
			'meta_key'     => 'test_',
			'meta_compare' => 'is_true',
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertFalse( $result );
	}

	/**
	 * Test post meta.
	 */
	public function test_post_meta() {
		wp_set_current_user( $this->user_id );

		$condition = array(
			'type'         => 'postMeta',
			'meta_key'     => 'test_meta',
			'meta_compare' => 'is_true',
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertTrue( $result );
	}

	/**
	 * Test post meta.
	 */
	public function test_post_meta_invalid() {
		wp_set_current_user( $this->user_id );

		$condition = array(
			'type'         => 'postMeta',
			'meta_key'     => 'test_',
			'meta_compare' => 'is_true',
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertFalse( $result );
	}

	/**
	 * Test data range.
	 */
	public function test_date_range() {

		$condition = array(
			'type'       => 'dateRange',
			'start_date' => '2020-01-01',
			'end_date'   => '2030-12-31',
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertTrue( $result );
	}

	/**
	 * Test data range.
	 */
	public function test_date_range_invalid() {

		$condition = array(
			'type'       => 'dateRange',
			'start_date' => '2020-01-01',
			'end_date'   => '2020-12-31',
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertFalse( $result );
	}

	/**
	 * Test the date reccuring condition.
	 */
	public function test_date_recurring() {
		$condition = array(
			'type' => 'dateRecurring',
			'days' => array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ),
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertTrue( $result );
	}

	/**
	 * Test multiple conditions.
	 */
	public function test_multiple_conditions() {

		$this->go_to( get_permalink( $this->post_id ) );
		wp_set_current_user( $this->user_id );

		$collection = array(
			array(
				array(
					'type' => 'loggedInUser',
				),
				array(
					'type'       => 'postType',
					'post_types' => array( 'post' ),
				),
			)
		);

		$result = $this->block_conditions->evaluate_condition_collection( $collection );

		$this->assertTrue( $result );
	}


	/**
	 * Test multiple conditions.
	 */
	public function test_multiple_conditions__with_one_invalid() {
		$this->go_to( get_permalink( $this->post_id ) );
		wp_set_current_user( 0 );

		$collection = array(
			array(
				array(
					'type' => 'loggedInUser',
				),
				array(
					'type'       => 'postType',
					'post_types' => array( 'post' ),
				),
			),
		);

		$result = $this->block_conditions->evaluate_condition_collection( $collection );

		$this->assertFalse( $result );
	}

	/**
	 * Test multiple conditions.
	 */
	public function test_multiple_conditions_with_all_invalid() {
		$this->go_to( get_permalink( $this->post_id ) );
		wp_set_current_user( 0 );

		$collection = array(
			array(
				array(
					'type' => 'loggedInUser',
				),
				array(
					'type'       => 'postType',
					'post_types' => array( 'test_17' ),
				),
			),
		);

		$result = $this->block_conditions->evaluate_condition_collection( $collection );

		$this->assertFalse( $result );
	}

	/**
	 * Test OR collection.
	 */
	public function test_or_collection() {
		$this->go_to( get_permalink( $this->post_id ) );

		$collection = array(
			array(
				array(
					'type'       => 'postType',
					'post_types' => array( 'post' ),
				),
			),
			array(
				array(
					'type'       => 'postType',
					'post_types' => array( 'test_17' ),
				),
			),
		);

		$result = $this->block_conditions->evaluate_condition_collection( $collection );

		$this->assertTrue( $result );
	}

	/**
	 * Test OR collection. All invalid
	 */
	public function test_or_collection_invalid() {
		$this->go_to( get_permalink( $this->post_id ) );

		$collection = array(
			array(
				array(
					'type'       => 'postType',
					'post_types' => array( 'post_42' ),
				),
			),
			array(
				array(
					'type'       => 'postType',
					'post_types' => array( 'test_17' ),
				),
			),
		);

		$result = $this->block_conditions->evaluate_condition_collection( $collection );

		$this->assertFalse( $result );
	}

	public function test_hide_css_desktop_condition() {
		$condition = array(
			'type'         => 'test',
			'screen_sizes' => array(
				'desktop',
			),
		);

		$content = '<p class="test">Test</p>';

		$result = $this->block_conditions->should_add_hide_css_class( $condition, $content );
		
		$this->assertEquals( '<p class="o-hide-on-desktop test">Test</p>', $result );
	}

	public function test_hide_css_tablet_condition() {
		$condition = array(
			'type'         => 'test',
			'screen_sizes' => array(
				'tablet',
			),
		);

		$content = '<p class="test">Test</p>';

		$result = $this->block_conditions->should_add_hide_css_class( $condition, $content );
		
		$this->assertEquals( '<p class="o-hide-on-tablet test">Test</p>', $result );
	}

	public function test_hide_css_mobile_condition() {
		$condition = array(
			'type'         => 'test',
			'screen_sizes' => array(
				'mobile',
			),
		);

		$content = '<p class="test">Test</p>';

		$result = $this->block_conditions->should_add_hide_css_class( $condition, $content );
		
		$this->assertEquals( '<p class="o-hide-on-mobile test">Test</p>', $result );
	}

	public function test_hide_css_all_condition() {
		$condition = array(
			'type'         => 'test',
			'screen_sizes' => array(
				'desktop',
				'tablet',
				'mobile'
			),
		);

		$content = '<p class="test">Test</p>';

		$result = $this->block_conditions->should_add_hide_css_class( $condition, $content );
		
		$this->assertEquals( '<p class="o-hide-on-mobile o-hide-on-tablet o-hide-on-desktop test">Test</p>', $result );
	}

	public function test_get_css_hide_condition() {
		$collection = array(
			array(
				array(
					'type'       => 'postType',
					'post_types' => array( 'post_42' ),
				),
			),
			array(
				array(
					'type'       => 'test',
					'screen_sizes' => array(
						'desktop',
						'tablet',
						'mobile'
					),
				),
			),
		);

		$result = $this->block_conditions->get_hide_css_condition( $collection );
		
		// Check if screen_sizes exists.
		$this->assertArrayHasKey( 'screen_sizes', $result );

		// Check if screen_sizes is an array.
		$this->assertIsArray( $result['screen_sizes'] );

		// Check if screen_sizes has the correct values.
		$this->assertEqualsCanonicalizing( array( 'desktop', 'tablet', 'mobile' ), $result['screen_sizes'] );
	}

	public function test_get_css_hide_condition_no_hide() {
		$collection = array(
			array(
				array(
					'type'       => 'postType',
					'post_types' => array( 'post_42' ),
				),
			),
		);

		$result = $this->block_conditions->get_hide_css_condition( $collection );
		
		$this->assertFalse( $result );
	}

	public function test_load_condition_hide_on_styles() {
		$registration = new Registration();

		$block_content = '<p>Hello!</p>';

		$block = [
			"name" => "core/paragraph",
			"attrs" => [
				"otterConditions" => [[]]
			]
		];

		$result = $registration->load_condition_hide_on_styles( $block_content, $block );

		// Make sure styles are not loaded.
		$this->assertEquals( Registration::$scripts_loaded['condition_hide_on'], false );

		$block = [
			"name" => "core/paragraph",
			"attrs" => [
				"otterConditions" => [
					[
						[
							"type" => "screenSize",
							"screen_sizes" => ["mobile"]
						]
					]
				]
			]
		];

		$result = $registration->load_condition_hide_on_styles( $block_content, $block );

		// Make sure styles are loaded.
		$this->assertEquals( Registration::$scripts_loaded['condition_hide_on'], true );
	}

	public function test_screen_size_condition_enqueues_hide_styles_for_head(): void {
		$block = array(
			'blockName' => 'core/paragraph',
			'attrs'     => array(
				'otterConditions' => array(
					array(
						array(
							'type'         => 'screenSize',
							'screen_sizes' => array( 'mobile' ),
						),
					),
				),
			),
		);

		( new Registration() )->load_condition_hide_on_styles( '<p>Hello!</p>', $block );

		$this->assertTrue( wp_style_is( 'o-condition-hide' ) );

		$head_styles = get_echo( 'wp_print_styles', array( 'o-condition-hide' ) );

		$this->assertMatchesRegularExpression( '/id=["\']o-condition-hide-inline-css["\']/', $head_styles );
		$this->assertStringContainsString( '.o-hide-on-mobile:is(.o-hide-on-mobile,#_){display:none!important}', $head_styles );
	}

	/**
	 * A protected meta key cannot be used as a value oracle through a block condition (otter-internals#320).
	 */
	public function test_post_meta_condition_ignores_protected_key() {
		$post_id = $this->factory()->post->create();
		update_post_meta( $post_id, '_secret', 'leaked-value' );

		$this->go_to( get_permalink( $post_id ) );
		global $post;
		$post = get_post( $post_id );
		setup_postdata( $post );

		$condition = array(
			'type'         => 'postMeta',
			'meta_key'     => '_secret',
			'meta_compare' => 'if_contains',
			'meta_value'   => 'leaked',
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		$this->assertFalse( $result );

		wp_reset_postdata();
	}

	/**
	 * A logged-in-user-meta condition honors a filter that protects a key only for user meta (otter-internals#320).
	 */
	public function test_logged_in_user_meta_ignores_user_only_filter_protected_key() {
		wp_set_current_user( $this->user_id );
		update_user_meta( $this->user_id, 'nick_x', '1' );

		$filter = static function ( $protected, $meta_key, $meta_type ) {
			return ( 'nick_x' === $meta_key && 'user' === $meta_type ) ? true : $protected;
		};
		add_filter( 'is_protected_meta', $filter, 10, 3 );

		$condition = array(
			'type'         => 'loggedInUserMeta',
			'meta_key'     => 'nick_x',
			'meta_compare' => 'is_true',
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		remove_filter( 'is_protected_meta', $filter, 10 );

		$this->assertFalse( $result );
	}

	/**
	 * A user meta key named like a core alias is still checked verbatim against the filter.
	 */
	public function test_logged_in_user_meta_checks_an_alias_named_key_verbatim() {
		wp_set_current_user( $this->user_id );
		update_user_meta( $this->user_id, 'email', '1' );

		$filter = static function ( $protected, $meta_key, $meta_type ) {
			return ( 'email' === $meta_key && 'user' === $meta_type ) ? true : $protected;
		};
		add_filter( 'is_protected_meta', $filter, 10, 3 );

		$condition = array(
			'type'         => 'loggedInUserMeta',
			'meta_key'     => 'email',
			'meta_compare' => 'is_true',
		);

		$result = $this->block_conditions->evaluate_condition( $condition );

		remove_filter( 'is_protected_meta', $filter, 10 );

		$this->assertFalse( $result );
	}

	/**
	 * Purchase of the visitor, the "Visible" or "Hidden" choice, and whether the block shows without a Stripe key.
	 *
	 * @return array<string, array{0: string|null, 1: bool, 2: bool}>
	 */
	public function stripe_purchase_without_key_provider() {
		return array(
			'visible to buyers, no purchase'    => array( null, true, false ),
			'visible to buyers, other product'  => array( '[{"id":"1","mode":"payment","product_id":"prod_2"}]', true, false ),
			'visible to buyers, bought once'    => array( '[{"id":"1","mode":"payment","product_id":"prod_1"}]', true, true ),
			'visible to buyers, subscription'   => array( '[{"id":"1","mode":"subscription","subscription_id":"sub_1","product_id":"prod_1"}]', true, false ),
			'hidden from buyers, no purchase'   => array( null, false, true ),
			'hidden from buyers, bought once'   => array( '[{"id":"1","mode":"payment","product_id":"prod_1"}]', false, false ),
		);
	}

	/**
	 * A block with a Stripe purchase condition must not open to everyone when the Stripe key is removed.
	 *
	 * @dataProvider stripe_purchase_without_key_provider
	 *
	 * @param string|null $purchases The purchases saved for the visitor.
	 * @param bool        $visibility True to show the block to buyers, false to hide it from them.
	 * @param bool        $is_shown Whether the block must show.
	 */
	public function test_stripe_purchase_condition_without_key( $purchases, $visibility, $is_shown ) {
		delete_option( 'themeisle_stripe_api_key' );
		wp_set_current_user( $this->user_id );

		if ( null !== $purchases ) {
			update_user_meta( $this->user_id, 'o_stripe_data', $purchases );
		}

		$output = render_block(
			array(
				'blockName'    => 'core/paragraph',
				'attrs'        => array(
					'otterConditions' => array(
						array(
							array(
								'type'       => 'stripePurchaseHistory',
								'product'    => 'prod_1',
								'visibility' => $visibility,
							),
						),
					),
				),
				'innerBlocks'  => array(),
				'innerHTML'    => '<p>Download link</p>',
				'innerContent' => array( '<p>Download link</p>' ),
			)
		);

		$this->assertSame( $is_shown, false !== strpos( $output, 'Download link' ) );
	}
}
