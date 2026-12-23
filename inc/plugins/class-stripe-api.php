<?php
/**
 * Stripe API.
 *
 * @package ThemeIsle\GutenbergBlocks\Plugins
 */

namespace ThemeIsle\GutenbergBlocks\Plugins;

use Stripe\Collection;
use Stripe\StripeClient;

/**
 * Class Stripe_API
 */
class Stripe_API {

	/**
	 * The main instance var.
	 *
	 * @var Stripe_API|null
	 */
	public static $instance = null;

	/**
	 * Stripe Object.
	 *
	 * @var StripeClient
	 */
	public $stripe;

	/**
	 * Constructor
	 *
	 * @access public
	 */
	public function __construct() {
		if ( ! self::has_keys() ) {
			return;
		}

		\Stripe\Stripe::setAppInfo(
			'WordPress Otter Blocks',
			OTTER_BLOCKS_VERSION,
			'https://github.com/Codeinwp/otter-blocks/'
		);

		$api_key      = get_option( 'themeisle_stripe_api_key' );
		$this->stripe = new StripeClient(
			array(
				'api_key'        => $api_key,
				'stripe_version' => '2022-11-15',
			)
		);

		add_action( 'init', array( $this, 'init' ) );
	}

	/**
	 * Check if API keys are set
	 *
	 * @return bool
	 * @access public
	 */
	public static function has_keys() {
		$api_key = get_option( 'themeisle_stripe_api_key' );
		return empty( $api_key ) ? false : true;
	}

	/**
	 * Init
	 *
	 * @access public
	 */
	public function init() {
		if ( isset( $_GET['stripe_session_id'] ) ) {// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$session_id = esc_attr( $_GET['stripe_session_id'] );// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$session    = $this->create_request( 'get_session', $session_id );

			if ( ! is_wp_error( $session ) && isset( $session['status'] ) && 'complete' === $session['status'] ) {
				$this->save_customer_data( $session_id );
			}
		}
	}

	/**
	 * Build Error Message
	 *
	 * @param \Stripe\Exception\ExceptionInterface $error Error Object.
	 *
	 * @return \WP_Error
	 * @access  public
	 */
	public function build_error_response( $error ) {
		$details = $error instanceof \Stripe\Exception\ApiErrorException ? $error->getError() : null;

		// Stripe was not reached, or its reply was not a Stripe reply. The exception text can hold the raw reply, so do not show it.
		if ( null === $details ) {
			return new \WP_Error( 'otter_stripe_error', __( 'Could not get a valid response from Stripe. Please try again later.', 'otter-blocks' ) );
		}

		return new \WP_Error(
			'otter_stripe_error',
			$details->message,
			array(
				'status' => $error->getHttpStatus(),
				'code'   => $details->code,
				'type'   => $details->type,
			)
		);
	}

	/**
	 * Keep dynamic markers literal in the merchant-entered product fields that blocks print.
	 *
	 * @param \Stripe\Product $product Retrieved product.
	 * @return \Stripe\Product
	 */
	private function escape_product_markers( $product ) {
		$dynamic_content = Dynamic_Content::instance();
		$escaped         = array();

		foreach ( array( 'name', 'description' ) as $field ) {
			if ( is_string( $product[ $field ] ) ) {
				$escaped[ $field ] = $dynamic_content->escape_comment_magic_tags( $product[ $field ] );
			}
		}

		if ( is_array( $product['images'] ) ) {
			$escaped['images'] = array_map( array( $dynamic_content, 'escape_comment_magic_tags' ), $product['images'] );
		}

		// StripeObject rejects an empty string, so write back only the values the escape changed.
		foreach ( $escaped as $field => $value ) {
			if ( $value !== $product[ $field ] ) {
				$product[ $field ] = $value;
			}
		}

		return $product;
	}

	/**
	 * Make Stripe Request
	 *
	 * @param string       $path Request path.
	 * @param array|string $args Request arguments.
	 *
	 * @return mixed|\WP_Error|Collection
	 * @access public
	 */
	public function create_request( $path, $args = array() ) {
		$response = array();

		if ( ! self::has_keys() ) {
			return new \WP_Error( 'otter_stripe_missing_key', __( 'The Stripe API key is not set.', 'otter-blocks' ) );
		}

		try {
			switch ( $path ) {
				case 'products':
					$response = $this->stripe->products->all( $args );
					break;
				case 'product':
					$response = $this->escape_product_markers( $this->stripe->products->retrieve( $args ) );
					break;
				case 'prices':
					$response = $this->stripe->prices->all( $args );
					break;
				case 'price':
					$response = $this->stripe->prices->retrieve( $args );
					break;
				case 'create_session':
					$response = $this->stripe->checkout->sessions->create( $args );
					break;
				case 'get_session':
					$response = $this->stripe->checkout->sessions->retrieve( $args );
					break;
				case 'session_items':
					$response = $this->stripe->checkout->sessions->allLineItems( $args );
					break;
				case 'get_subscription':
					$response = $this->stripe->subscriptions->retrieve( $args );
					break;
				default:
					break;
			}
		} catch ( \Stripe\Exception\ExceptionInterface $e ) {
			$response = $this->build_error_response( $e );
		}

		return $response;
	}

	/**
	 * Get status for price id.
	 *
	 * @param string $session_id Stripe Session ID.
	 * @param string $price_id Price ID.
	 *
	 * @return false|string|\WP_Error False if the session is unknown or is for another price, an error if Stripe could not tell.
	 * @access  public
	 */
	public function get_status_for_price_id( $session_id, $price_id ) {
		$session = $this->create_request( 'get_session', $session_id );
		$items   = is_wp_error( $session ) ? $session : $this->create_request( 'session_items', $session_id );

		if ( is_wp_error( $items ) ) {
			$error = $items->get_error_data();

			// Stripe answered that there is no such session, for example for an old or mistyped link.
			return isset( $error['status'] ) && in_array( $error['status'], array( 400, 404 ), true ) ? false : $items;
		}

		$status    = 'complete' === $session['status'] ? 'success' : 'error';
		$price_ids = array();

		if ( 0 < count( $items['data'] ) ) {
			foreach ( $items['data'] as $item ) {
				$price_ids[] = $item['price']['id'];
			}
		}

		if ( ! in_array( $price_id, $price_ids ) ) {
			return false;
		}

		return $status;
	}

	/**
	 * Set Customer ID for curent user.
	 *
	 * @param string $session_id Stripe Session ID.
	 *
	 * @access  public
	 */
	public function save_customer_data( $session_id ) {
		$user_id = get_current_user_id();

		$session = $this->create_request( 'get_session', $session_id );

		if ( is_wp_error( $session ) || ! isset( $session['customer'] ) || empty( $session['customer'] ) ) {
			return;
		}

		$data = $this->get_customer_data();
		$id   = hash( 'md4', $session_id );
		$ids  = array_column( $data, 'id' );

		if ( in_array( $id, $ids ) ) {
			return;
		}

		$mode = $session['mode'];

		$object = array(
			'id'   => $id,
			'mode' => $mode,
		);

		if ( 'subscription' === $mode && isset( $session['subscription'] ) && ! empty( $session['subscription'] ) ) {
			$object['subscription_id'] = $session['subscription'];
		}

		$items            = $this->create_request( 'session_items', $session_id );
		$paid_product_ids = array();
		if ( is_wp_error( $items ) || empty( $items['data'] ) || ! is_array( $items['data'] ) ) {
			return;
		}
	
		foreach ( $items['data'] as $item ) {
			$product_id = null;

			if ( isset( $item['price']['product'] ) && ! empty( $item['price']['product'] ) ) {
				$product_id = $item['price']['product'];
			} elseif ( isset( $item['price']['id'] ) && ! empty( $item['price']['id'] ) ) {
				$price = $this->create_request( 'price', $item['price']['id'] );

				if ( is_wp_error( $price ) || ! isset( $price['product'] ) ) {
					continue;
				}

				if ( isset( $price['product'] ) ) {
					$product_id = $price['product'];
				}
			}

			if ( null !== $product_id ) {
				$paid_product_ids[] = $product_id;
			}
		}

		$queries      = [];
		$query_string = wp_parse_url( $session['success_url'], PHP_URL_QUERY );
		if ( ! empty( $query_string ) ) {
			parse_str( $query_string, $queries );
		}

		if ( isset( $queries['product_id'] ) && in_array( $queries['product_id'], $paid_product_ids, true ) ) {
			$object['product_id'] = $queries['product_id'];
		} else {
			return;
		}

		array_push( $data, $object );

		if ( defined( 'COOKIEPATH' ) && defined( 'COOKIE_DOMAIN' ) && ! headers_sent() && ! $user_id ) {
			$data      = wp_json_encode( $data );
			$hmac_data = hash_hmac( 'sha256', $data, wp_salt() );
			$secure    = function_exists( 'is_ssl' ) ? is_ssl() : ( ! empty( $_SERVER['HTTPS'] ) && strtolower( $_SERVER['HTTPS'] ) !== 'off' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			setcookie( 'o_stripe_data', $data, strtotime( '+1 week' ), COOKIEPATH, COOKIE_DOMAIN, $secure, true ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie
			setcookie( 'o_stripe_hmac_data', $hmac_data, strtotime( '+1 week' ), COOKIEPATH, COOKIE_DOMAIN, $secure, true ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie
			return;
		}

		update_user_meta( $user_id, 'o_stripe_data', wp_json_encode( $data ) );
	}

	/**
	 * Get Customer ID for curent user.
	 *
	 * @return  array
	 * @access  public
	 */
	public function get_customer_data() {
		$data = array();

		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			if ( isset( $_COOKIE['o_stripe_data'] ) && ! empty( $_COOKIE['o_stripe_data'] ) && isset( $_COOKIE['o_stripe_hmac_data'] ) && ! empty( $_COOKIE['o_stripe_hmac_data'] ) ) { // phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE
				$data_raw  = stripcslashes( $_COOKIE['o_stripe_data'] ); // phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$hmac_data = sanitize_text_field( $_COOKIE['o_stripe_hmac_data'] ); // phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE

				if ( hash_equals( hash_hmac( 'sha256', $data_raw, wp_salt() ), $hmac_data ) ) {
					$data = json_decode( $data_raw, true );
				}
			}

			return $data;
		}

		if ( empty( get_user_meta( $user_id, 'o_stripe_data', true ) ) ) {
			return $data;
		}

		$data = get_user_meta( $user_id, 'o_stripe_data', true );

		return json_decode( $data, true );
	}

	/**
	 * Check if user owns a product.
	 *
	 * @param string $product Product ID.
	 *
	 * @return  bool
	 * @access  public
	 */
	public function check_purchase( $product ) {
		$data = $this->get_customer_data();

		if ( 1 > count( $data ) ) {
			return false;
		}

		$possible_values = array_filter(
			$data,
			function ( $item ) use ( $product ) {
				return $product === $item['product_id'];
			}
		);

		if ( 1 > count( $possible_values ) ) {
			return false;
		}

		$bool = false;

		foreach ( $possible_values as $value ) {
			if ( 'subscription' === $value['mode'] ) {
				$subscription = $this->create_request( 'get_subscription', $value['subscription_id'] );

				if ( is_wp_error( $subscription ) || 'active' !== $subscription['status'] ) {
					continue;
				}

				$bool = true;
				break;
			}

			if ( 'payment' === $value['mode'] ) {
				$bool = true;
				break;
			}
		}

		return $bool;
	}

	/**
	 * Get session email.
	 *
	 * @param string $session_id Stripe Session ID.
	 *
	 * @return  bool|string
	 * @access  public
	 */
	public function get_session_email( $session_id ) {
		$session = $this->create_request( 'get_session', $session_id );

		if ( is_wp_error( $session ) || empty( $session['customer_details']['email'] ) ) {
			return false;
		}

		return $session['customer_details']['email'];
	}
}
