<?php
/**
 * Class TestStripeCheckoutBlock
 *
 * @package otter-blocks
 */

use ThemeIsle\GutenbergBlocks\Render\Stripe_Checkout_Block;
use ThemeIsle\GutenbergBlocks\Tests\StripeHttpClientMock;

/**
 * Stripe Checkout block test case.
 */
class TestStripeCheckoutBlock extends WP_UnitTestCase {

	/**
	 * The block instance.
	 *
	 * @var Stripe_Checkout_Block
	 */
	private $block;

	/**
	 * ID of the post holding the checkout block.
	 *
	 * @var int
	 */
	private $post_id;

	/**
	 * Value of the Stripe API key option before the test.
	 *
	 * @var mixed
	 */
	private $previous_api_key;

	/**
	 * Set up the test.
	 */
	public function set_up() {
		parent::set_up();

		$this->previous_api_key = get_option( 'themeisle_stripe_api_key' );

		update_option( 'themeisle_stripe_api_key', 'sk_test' );
		\Stripe\ApiRequestor::setHttpClient( new StripeHttpClientMock() );

		$this->block = new Stripe_Checkout_Block();

		$this->post_id = $this->factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:themeisle-blocks/stripe-checkout {"product":"prod_1","price":"price_1"} /-->',
			)
		);

		// wp_safe_redirect() would end the request, so turn the redirect into an exception.
		add_filter( 'wp_redirect', array( $this, 'throw_on_redirect' ) );
	}

	/**
	 * Tear down the test.
	 */
	public function tear_down() {
		remove_filter( 'wp_redirect', array( $this, 'throw_on_redirect' ) );
		unset( $_GET['action'], $_GET['product_id'], $_GET['price_id'], $_GET['url'], $_GET['token'] );

		delete_transient( Stripe_Checkout_Block::PRICE_MODE_CACHE_PREFIX . md5( 'price_1' ) );

		if ( false === $this->previous_api_key ) {
			delete_option( 'themeisle_stripe_api_key' );
		} else {
			update_option( 'themeisle_stripe_api_key', $this->previous_api_key );
		}

		// The library falls back to this client when none is set, so it is the default to restore.
		\Stripe\ApiRequestor::setHttpClient( \Stripe\HttpClient\CurlClient::instance() );

		parent::tear_down();
	}

	/**
	 * Turn a redirect into an exception carrying the location.
	 *
	 * @param string $location Redirect location.
	 * @throws Exception Always.
	 */
	public function throw_on_redirect( $location ) {
		throw new Exception( $location );
	}

	/**
	 * Build the request parameters a rendered block would produce, with overrides applied.
	 *
	 * @param array $overrides Parameters to override.
	 * @return array
	 */
	private function checkout_params( $overrides = array() ) {
		return array_merge(
			array(
				'product_id' => 'prod_1',
				'price_id'   => 'price_1',
				'url'        => get_permalink( $this->post_id ),
				'token'      => Stripe_Checkout_Block::get_checkout_token( 'prod_1', 'price_1' ),
			),
			$overrides
		);
	}

	/**
	 * Run the checkout watcher with the given request parameters.
	 *
	 * @param array $params Request parameters.
	 * @return string Redirect location, or '' when no session was created.
	 */
	private function run_checkout( $params ) {
		$_GET = array_merge( array( 'action' => 'buy_stripe' ), $params );

		try {
			$this->block->watch_checkout();
		} catch ( Exception $e ) {
			return $e->getMessage();
		}

		return '';
	}

	/**
	 * Checkout actions and outgoing mail receive saved attributes without render placeholders.
	 */
	public function test_success_email_keeps_saved_marker_text(): void {
		$text       = '{otterDynamic?type=siteTitle} otterDynamicLink?type=siteURL otter/v1/dynamic <o-dynamic>saved</o-dynamic>';
		$attributes = array(
			'product'        => 'prod_1',
			'price'          => 'price_1',
			'autoresponder'  => array( 'subject' => $text, 'body' => '<p>' . $text . '</p>' ),
			'successMessage' => '{otterDynamic?type=siteTitle}',
		);
		$sent     = null;
		$received = null;
		$capture  = static function ( $pre, $mail ) use ( &$sent ) {
			$sent = $mail;
			return true;
		};
		$inspect = static function ( $attrs ) use ( &$received ) {
			$received = $attrs;
		};
		$autoresponder = new \ThemeIsle\OtterPro\Plugins\Stripe_Pro_Features();
		add_action( 'otter_blocks_stripe_checkout_success', array( $autoresponder, 'autoresponder' ), 10, 3 );
		add_action( 'otter_blocks_stripe_checkout_success', $inspect );
		add_filter( 'pre_wp_mail', $capture, 10, 2 );
		$_GET['stripe_session_id'] = 'sess_1';
		delete_transient( 'otter_stripe_checkout_sess_1' );
		$type            = WP_Block_Type_Registry::get_instance()->get_registered( 'themeisle-blocks/stripe-checkout' );
		$original_render = $type->render_callback;
		// The API key is installed after init, so use the renderer constructed in set_up().
		$protected = \ThemeIsle\GutenbergBlocks\Plugins\Dynamic_Content::instance()->protect_render_attributes( array( 'render_callback' => array( $this->block, 'render' ) ) );
		$type->render_callback = $protected['render_callback'];
		try {
			$output = do_blocks( '<!-- wp:themeisle-blocks/stripe-checkout ' . wp_json_encode( $attributes ) . ' /-->' );
		} finally {
			$type->render_callback = $original_render;
			unset( $_GET['stripe_session_id'] );
			remove_action( 'otter_blocks_stripe_checkout_success', array( $autoresponder, 'autoresponder' ) );
			remove_action( 'otter_blocks_stripe_checkout_success', $inspect );
			remove_filter( 'pre_wp_mail', $capture );
			delete_transient( 'otter_stripe_checkout_sess_1' );
		}

		$this->assertIsArray( $sent );
		$this->assertSame( $text, $sent['subject'] );
		$this->assertSame( $attributes['autoresponder']['body'], $sent['message'] );
		$this->assertSame( 'test@test.com', $sent['to'] );
		$this->assertSame( $attributes['autoresponder'], $received['autoresponder'] );
		$this->assertSame( $attributes['successMessage'], $received['successMessage'] );
		$this->assertStringContainsString( get_bloginfo( 'name' ), $output );
		$this->assertStringNotContainsString( 'otterauthored', $output );
	}

	/**
	 * A pair signed by a rendered block creates a session.
	 */
	public function test_signed_pair_creates_session() {
		$location = $this->run_checkout( $this->checkout_params() );

		$this->assertStringContainsString( 'checkout.stripe.com', $location );
	}

	/**
	 * The token emitted by the rendered block is accepted as-is.
	 */
	public function test_token_from_rendered_block_is_accepted() {
		$markup = $this->block->render(
			array(
				'product' => 'prod_1',
				'price'   => 'price_1',
			)
		);

		preg_match( '/token=([a-f0-9]+)/', html_entity_decode( $markup ), $matches );

		$this->assertNotEmpty( $matches, 'The buy link should carry a token.' );

		$location = $this->run_checkout( $this->checkout_params( array( 'token' => $matches[1] ) ) );

		$this->assertStringContainsString( 'checkout.stripe.com', $location );
	}

	/**
	 * A block outside post content still works, because the token does not depend on placement.
	 */
	public function test_widget_placement_is_accepted() {
		$widget_only_id = $this->factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => 'The checkout block lives in a widget area, not here.',
			)
		);

		$location = $this->run_checkout( $this->checkout_params( array( 'url' => get_permalink( $widget_only_id ) ) ) );

		$this->assertStringContainsString( 'checkout.stripe.com', $location );
	}

	/**
	 * A non-singular URL that resolves to no post is still a valid return URL.
	 */
	public function test_archive_url_is_accepted() {
		$location = $this->run_checkout( $this->checkout_params( array( 'url' => home_url( '/2026/08/' ) ) ) );

		$this->assertStringContainsString( 'checkout.stripe.com', $location );
	}

	/**
	 * A request without a token is rejected.
	 */
	public function test_missing_token_is_rejected() {
		$location = $this->run_checkout( $this->checkout_params( array( 'token' => '' ) ) );

		$this->assertSame( '', $location );
	}

	/**
	 * A price swapped in while keeping the token of another pair is rejected.
	 */
	public function test_substituted_price_is_rejected() {
		$location = $this->run_checkout( $this->checkout_params( array( 'price_id' => 'price_cheap' ) ) );

		$this->assertSame( '', $location );
	}

	/**
	 * A product swapped in while keeping the token of another pair is rejected.
	 */
	public function test_substituted_product_is_rejected() {
		$location = $this->run_checkout( $this->checkout_params( array( 'product_id' => 'prod_2' ) ) );

		$this->assertSame( '', $location );
	}

	/**
	 * A token that was not derived from the site salt is rejected.
	 */
	public function test_forged_token_is_rejected() {
		$forged = hash_hmac( 'sha256', 'prod_1|price_cheap', 'guessed-salt' );

		$location = $this->run_checkout(
			$this->checkout_params(
				array(
					'price_id' => 'price_cheap',
					'token'    => $forged,
				)
			)
		);

		$this->assertSame( '', $location );
	}

	/**
	 * An off-site return URL is replaced with this site's home URL.
	 */
	public function test_offsite_return_url_is_replaced() {
		StripeHttpClientMock::reset_request_params();

		$this->run_checkout( $this->checkout_params( array( 'url' => 'https://evil.example.net/collect' ) ) );

		$params = StripeHttpClientMock::get_params_for( '/v1/checkout/sessions' );

		$this->assertNotEmpty( $params );
		$this->assertStringStartsWith( home_url(), $params['success_url'] );
		$this->assertStringStartsWith( home_url(), $params['cancel_url'] );
	}

	/**
	 * The checkout mode is derived from the price and then served from cache.
	 */
	public function test_price_mode_is_cached() {
		$params = $this->checkout_params();

		StripeHttpClientMock::reset_request_paths();
		$this->run_checkout( $params );

		$this->assertContains( '/v1/prices/price_1', StripeHttpClientMock::$request_paths );
		$this->assertSame( 'payment', get_transient( Stripe_Checkout_Block::PRICE_MODE_CACHE_PREFIX . md5( 'price_1' ) ) );

		StripeHttpClientMock::reset_request_paths();
		$location = $this->run_checkout( $params );

		$this->assertNotContains( '/v1/prices/price_1', StripeHttpClientMock::$request_paths );
		$this->assertStringContainsString( 'checkout.stripe.com', $location );
	}

	/**
	 * A checkout link opened after the Stripe key was removed lets the page load: no redirect, no PHP warnings.
	 */
	public function test_checkout_link_without_key_does_not_redirect() {
		$params = $this->checkout_params();

		delete_option( 'themeisle_stripe_api_key' );
		$this->block = new Stripe_Checkout_Block();
		StripeHttpClientMock::reset_request_paths();

		$redirects = array();
		$warnings  = array();
		$record    = static function ( $location ) use ( &$redirects ) {
			$redirects[] = $location;
			return $location;
		};

		add_filter( 'wp_redirect', $record, 1 );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
		set_error_handler(
			static function ( $severity, $message ) use ( &$warnings ) {
				$warnings[] = $message;
				return true;
			}
		);

		try {
			$this->run_checkout( $params );
		} finally {
			restore_error_handler();
			remove_filter( 'wp_redirect', $record, 1 );
		}

		$this->assertSame(
			array(
				'warnings'        => array(),
				'redirects'       => array(),
				'stripe_requests' => array(),
			),
			array(
				'warnings'        => $warnings,
				'redirects'       => $redirects,
				'stripe_requests' => StripeHttpClientMock::$request_paths,
			)
		);
	}

	/**
	 * Returns from Stripe where a lookup fails: the failing path, the HTTP status (0 for no connection), the product in the URL, and if the block asks to wait.
	 *
	 * @return array<string, array{0: string, 1: int, 2: string|null, 3: bool}>
	 */
	public function failed_lookups() {
		return array(
			'session, Stripe error'           => array( '/v1/checkout/sessions/sess_1', 500, 'prod_1', true ),
			'line items, Stripe error'        => array( '/v1/checkout/sessions/sess_1/line_items', 500, 'prod_1', true ),
			'session, too many requests'      => array( '/v1/checkout/sessions/sess_1', 429, 'prod_1', true ),
			'session, refused key'            => array( '/v1/checkout/sessions/sess_1', 401, 'prod_1', true ),
			'session, no connection'          => array( '/v1/checkout/sessions/sess_1', 0, 'prod_1', true ),
			'no product in the URL'           => array( '/v1/checkout/sessions/sess_1', 500, null, true ),
			'checkout was for another block'  => array( '/v1/checkout/sessions/sess_1', 500, 'prod_2', false ),
			'Stripe does not know the session' => array( '/v1/checkout/sessions/sess_1', 404, 'prod_1', false ),
		);
	}

	/**
	 * A buyer whose payment can not be checked sees a message and no checkout link, and the site owner gets a log entry.
	 *
	 * @dataProvider failed_lookups
	 *
	 * @param string      $path       The path that fails.
	 * @param int         $status     The HTTP status, or 0 for no connection.
	 * @param string|null $product_id The product in the return URL.
	 * @param bool        $unverified If the block must show the message.
	 */
	public function test_failed_lookup_does_not_offer_checkout_again( $path, $status, $product_id, $unverified ) {
		\Stripe\ApiRequestor::setHttpClient(
			new class( $path, $status ) extends StripeHttpClientMock {
				/**
				 * The path that fails.
				 *
				 * @var string
				 */
				private $path;

				/**
				 * The HTTP status.
				 *
				 * @var int
				 */
				private $status;

				/**
				 * Constructor.
				 *
				 * @param string $path   The path that fails.
				 * @param int    $status The HTTP status.
				 */
				public function __construct( $path, $status ) {
					$this->path   = $path;
					$this->status = $status;
				}

				/**
				 * Fail one path and answer the others.
				 */
				public function request( $method, $absUrl, $headers, $params, $hasFile ) {
					if ( wp_parse_url( $absUrl, PHP_URL_PATH ) !== $this->path ) {
						return parent::request( $method, $absUrl, $headers, $params, $hasFile );
					}

					if ( 0 === $this->status ) {
						throw new \Stripe\Exception\ApiConnectionException( 'Could not connect to Stripe.' );
					}

					return array( '{"error":{"message":"Simulated failure","type":"api_error","code":"test"}}', $this->status, array() );
				}
			}
		);

		$successes = did_action( 'otter_blocks_stripe_checkout_success' );
		$log       = wp_tempnam( 'stripe-log' );
		// phpcs:ignore WordPress.PHP.IniSet.Risky
		$previous_log = ini_set( 'error_log', $log );

		$_GET['stripe_session_id'] = 'sess_1';
		if ( null !== $product_id ) {
			$_GET['product_id'] = $product_id;
		}

		try {
			$output = $this->block->render(
				array(
					'product' => 'prod_1',
					'price'   => 'price_1',
				)
			);
		} finally {
			// phpcs:ignore WordPress.PHP.IniSet.Risky
			ini_set( 'error_log', $previous_log );
			unset( $_GET['stripe_session_id'] );
			$logged = file_get_contents( $log );
			wp_delete_file( $log );
		}

		$this->assertSame( $unverified, false !== strpos( $output, 'could not verify your payment' ) );
		$this->assertSame( ! $unverified, false !== strpos( $output, 'action=buy_stripe' ) );
		$this->assertSame( $unverified, false !== strpos( $logged, 'Could not verify a payment' ) );
		$this->assertSame( $successes, did_action( 'otter_blocks_stripe_checkout_success' ) );
	}
}
