<?php
/**
 * Class TestStripeAPI
 *
 * @package Your_Plugin_Name
 */

use ThemeIsle\GutenbergBlocks\Plugins\Stripe_API;
use ThemeIsle\GutenbergBlocks\Tests\StripeHttpClientMock;

/**
 * Stripe API test case.
 */
class TestStripeAPI extends WP_UnitTestCase {

	/**
	 * The Stripe_API instance.
	 *
	 * @var Stripe_API
	 */
	private $stripe_api;

	/**
	 * Set up the test.
	 */
	public function set_up() {
		parent::set_up();

		update_option( 'themeisle_stripe_api_key', 'sk_test' );

		// Set the mock HTTP client for Stripe
		\Stripe\ApiRequestor::setHttpClient(new StripeHttpClientMock());

		$this->stripe_api = new Stripe_API();
	}


	/**
	 * Test Stripe products retrieval.
	 */
	public function test_retrieve_products() {
		$products = $this->stripe_api->create_request(
			'products',
			array(
				'active' => true,
				'limit'  => 50,
			)
		);

		$this->assertIsArray( $products->data );
	}

	/**
	 * Test Stripe prices retrieval.
	 */
	public function test_retrieve_prices() {
		$prices = $this->stripe_api->create_request(
			'prices',
			array(
				'active' => true,
				'limit'  => 50,
			)
		);

		$this->assertIsArray( $prices->data );
	}

	/**
	 * Test Stripe product retrieval.
	 */
	public function test_retrieve_product() {
		$product = $this->stripe_api->create_request('product', 'prod_1' );

		$this->assertTrue( 'prod_1' === $product['id'] );
	}

	/**
	 * Test Stripe price retrieval.
	 */
	public function test_retrieve_price() {
		$price = $this->stripe_api->create_request('price', 'price_1' );

		$this->assertTrue( 'price_1' === $price['id'] );
	}

	/**
	 * Test get customer email from session.
	 */
	public function test_retrieve_session_email() {
		$this->assertTrue( 'test@test.com' === $this->stripe_api->get_session_email( 'sess_1' ) );
	}

	/**
	 * Test user purchase.
	 */
	public function test_user_purchase() {
		wp_set_current_user( 1 );
		$this->stripe_api->save_customer_data( 'sess_1' );
		$data = $this->stripe_api->get_customer_data();

		$this->assertFalse( empty( $data[0]['id'] ) );
	}

	/**
	 * Test status for price id.
	 */
	public function test_status_for_price_id() {
		$status = $this->stripe_api->get_status_for_price_id( 'sess_1','price_1' );

		$this->assertTrue( 'success' === $status );
	}

	/**
	 * Test user purchase the product with correct price id.
	 */
	public function test_user_purchase_with_correct_price_id() {
		wp_set_current_user( 1 );

		$this->stripe_api->save_customer_data( 'sess_wrong_price_product' );
		$data = $this->stripe_api->get_customer_data();

		$this->assertEmpty( $data );
		$this->assertFalse( $this->stripe_api->check_purchase( 'prod_1' ) );
	}

	/**
	 * A request that Stripe rejects, or that has no key, must not end in a fatal error on the site.
	 *
	 * @dataProvider failed_requests
	 *
	 * @param bool     $has_key  Whether a Stripe key is saved.
	 * @param callable $call     The call to make.
	 * @param mixed    $expected The expected result.
	 */
	public function test_failed_request_is_handled( $has_key, $call, $expected ) {
		wp_set_current_user( self::factory()->user->create() );
		update_user_meta(
			get_current_user_id(),
			'o_stripe_data',
			'[{"id":"1","mode":"subscription","subscription_id":"sub_1","product_id":"prod_1"}]'
		);

		if ( ! $has_key ) {
			delete_option( 'themeisle_stripe_api_key' );
		}

		\Stripe\ApiRequestor::setHttpClient(
			new class() implements \Stripe\HttpClient\ClientInterface {
				/**
				 * Answer like Stripe does for an unknown ID, except for one session without line items.
				 */
				public function request( $method, $absUrl, $headers, $params, $hasFile ) {
					if ( '/v1/checkout/sessions/sess_no_items' === wp_parse_url( $absUrl, PHP_URL_PATH ) ) {
						return array( '{"id":"sess_no_items","object":"checkout.session","status":"complete"}', 200, array() );
					}

					return array( '{"error":{"message":"No such object","type":"invalid_request_error","code":"resource_missing"}}', 404, array() );
				}
			}
		);

		$_GET['stripe_session_id'] = 'sess_missing';

		try {
			$result = $call( new Stripe_API() );
		} finally {
			unset( $_GET['stripe_session_id'] );
			\Stripe\ApiRequestor::setHttpClient( new StripeHttpClientMock() );
		}

		$this->assertSame( $expected, is_wp_error( $result ) ? $result->get_error_code() : $result );
		$this->assertCount( 1, $this->stripe_api->get_customer_data() );
	}

	/**
	 * When Stripe can not be reached or its reply is not JSON, the request returns an error with a message.
	 *
	 * @dataProvider broken_replies
	 *
	 * @param callable $reply The reply of the HTTP client.
	 */
	public function test_broken_reply_returns_error_with_message( $reply ) {
		\Stripe\ApiRequestor::setHttpClient(
			new class( $reply ) implements \Stripe\HttpClient\ClientInterface {
				/**
				 * The reply.
				 *
				 * @var callable
				 */
				private $reply;

				/**
				 * Constructor.
				 *
				 * @param callable $reply The reply.
				 */
				public function __construct( $reply ) {
					$this->reply = $reply;
				}

				/**
				 * Answer every request with the reply.
				 */
				public function request( $method, $absUrl, $headers, $params, $hasFile ) {
					return ( $this->reply )();
				}
			}
		);

		try {
			$result = $this->stripe_api->create_request( 'get_session', 'sess_1' );
		} finally {
			\Stripe\ApiRequestor::setHttpClient( new StripeHttpClientMock() );
		}

		$this->assertWPError( $result );
		$this->assertNotEmpty( $result->get_error_message() );
		$this->assertStringNotContainsString( '<html>', $result->get_error_message() );
	}

	/**
	 * Replies that have no Stripe error object.
	 *
	 * @return array
	 */
	public function broken_replies() {
		return array(
			'no connection' => array(
				static function () {
					throw new \Stripe\Exception\ApiConnectionException( 'Could not connect to Stripe.' );
				},
			),
			'HTML page'     => array(
				static function () {
					return array( '<html>Bad gateway</html>', 502, array() );
				},
			),
		);
	}

	/**
	 * Calls that read a Stripe response, with their result when the request fails.
	 *
	 * @return array
	 */
	public function failed_requests() {
		$calls = array(
			'return from checkout'  => array(
				static function ( $api ) {
					return $api->init();
				},
				null,
			),
			'save customer data'    => array(
				static function ( $api ) {
					return $api->save_customer_data( 'sess_missing' );
				},
				null,
			),
			'status for price'      => array(
				static function ( $api ) {
					return $api->get_status_for_price_id( 'sess_missing', 'price_1' );
				},
				false,
				'otter_stripe_missing_key',
			),
			'subscription purchase' => array(
				static function ( $api ) {
					return $api->check_purchase( 'prod_1' );
				},
				false,
			),
			'session email'         => array(
				static function ( $api ) {
					return $api->get_session_email( 'sess_missing' );
				},
				false,
			),
		);

		$cases = array(
			'status for price, Stripe error on the line items' => array(
				true,
				static function ( $api ) {
					return $api->get_status_for_price_id( 'sess_no_items', 'price_1' );
				},
				false,
			),
		);
		foreach ( $calls as $name => $call ) {
			$cases[ $name . ', Stripe error' ] = array( true, $call[0], $call[1] );
			$cases[ $name . ', no key' ]       = array( false, $call[0], isset( $call[2] ) ? $call[2] : $call[1] );
		}

		return $cases;
	}
}
