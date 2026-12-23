<?php
/**
 * Card server logic.
 *
 * @package ThemeIsle\GutenbergBlocks\Integration
 */

namespace ThemeIsle\GutenbergBlocks\Integration;

/**
 * Class Sendinblue_Integration
 *
 * @since 2.0.3
 *
 * @phpstan-import-type HttpResponse from FormSubscribeServiceInterface
 * @phpstan-import-type ApiKeyValidation from FormSubscribeServiceInterface
 * @phpstan-import-type ProviderLists from FormSubscribeServiceInterface
 */
class Sendinblue_Integration implements FormSubscribeServiceInterface {
	/**
	 * The API Key of the service.
	 *
	 * @var string
	 */
	protected $api_key = '';

	/**
	 * The list id.
	 *
	 * @var string
	 */
	protected $list_id = '';

	/**
	 * The default constructor.
	 */
	public function __construct() {}

	/**
	 * Extract the API Key and the contact list.
	 *
	 * @access  public
	 * @param Form_Settings_Data $wp_options_form The integration data.
	 * @return $this
	 */
	public function extract_data_from_integration( $wp_options_form ) {
		$this->set_api_key( $wp_options_form->get_api_key() );
		$this->set_list_id( $wp_options_form->get_list_id() );
		return $this;
	}

	/**
	 * Get information about contact lists from Sendinblue
	 *
	 * @return array
	 * @phpstan-return ProviderLists
	 *
	 * @see https://developers.sendinblue.com/reference/getlists-1
	 */
	public function get_lists() {
		$return = array(
			'success' => false,
		);

		$url  = 'https://api.sendinblue.com/v3/contacts/lists';
		$args = array(
			'method'  => 'GET',
			'headers' => array(
				'api-key' => $this->api_key,
			),
		);

		if ( function_exists( 'vip_safe_wp_remote_get' ) ) {
			$response = vip_safe_wp_remote_get( $url, '', 3, 1, 20, $args );
		} else {
			$response = wp_remote_get( $url, $args ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_get_wp_remote_get
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			$return['error'] = ! empty( $body['detail'] ) && 'null' !== $body['detail'] ? $body['detail'] : __( 'Provider settings are invalid! Please check your API Key and the contact list in the form.', 'otter-blocks' );
		} else {
			$return['success'] = true;
			$return['list_id'] = array_map(
				function ( $item ) {
					return array(
						'id'   => $item['id'],
						'name' => $item['name'],
					);
				},
				$body['lists']
			);
		}

		return $return;
	}

	/**
	 * Make a request that add the email to the contact list.
	 *
	 * @param string $email The client email.
	 * @return array|\WP_Error The response from the API.
	 * @phpstan-return HttpResponse|\WP_Error
	 */
	public function make_subscribe_request( $email ) {
		$url = 'https://api.sendinblue.com/v3/contacts';

		$payload = array(
			'email'            => $email,
			'listIds'          => array( (int) $this->list_id ),
			'emailBlacklisted' => false,
			'smsBlacklisted'   => false,
		);
		$args    = array(
			'method'  => 'POST',
			'headers' => array(
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
				'api-key'      => $this->api_key,
			),
			'body'    => wp_json_encode( $payload ),
		);

		return wp_remote_post( $url, $args );
	}

	/**
	 * Add a new subscriber to Mailchimp
	 *
	 * @param Form_Data_Request $form_data The client email.
	 *
	 * @return Form_Data_Request
	 */
	public function subscribe( $form_data ) {

		if ( $form_data->has_error() ) {
			return $form_data;
		}

		$email = $form_data->get_first_email_from_input_fields();

		$response = $this->make_subscribe_request( $email );
		$body     = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( is_wp_error( $response ) || 400 === wp_remote_retrieve_response_code( $response ) || ( ( isset( $body['code'] ) && 'unauthorized' === $body['code'] ) ) ) {

			if ( isset( $body['code'] ) && $this->is_credential_error( $body['code'] ) ) {
				$form_data->set_error( Form_Data_Response::ERROR_PROVIDER_CREDENTIAL_ERROR );
			}

			if ( ! empty( $body['message'] ) && strpos( $body['message'], 'already' ) !== false ) {
				$form_data->set_error( Form_Data_Response::ERROR_PROVIDER_CLIENT_ALREADY_REGISTERED );
			} else {
				$form_data->set_error( Form_Data_Response::ERROR_PROVIDER_SUBSCRIBE_ERROR );
			}
		}

		return $form_data;
	}

	/**
	 * Set the API Key
	 *
	 * @param string|null $api_key The API Key of the provider.
	 * @return $this
	 * @since 2.0.3
	 */
	public function set_api_key( $api_key ) {

		$valid_api_key = $this::validate_api_key( $api_key );

		if ( ! $valid_api_key['valid'] ) {
			return $this;
		}

		$this->api_key = $api_key;

		return $this;
	}

	/**
	 * Validate the given API Key
	 *
	 * @param string|null $api_key The API Key of the provider.
	 * @return array{valid: bool, reason: string, code: string}
	 * @phpstan-return ApiKeyValidation
	 * @since 2.0.3
	 */
	public static function validate_api_key( $api_key ) {
		if ( '' === $api_key ) {
			return array(
				'valid'  => false,
				'reason' => __( 'API Key is missing!', 'otter-blocks' ),
				'code'   => Form_Data_Response::ERROR_MISSING_API_KEY,
			);
		}

		return array(
			'valid'  => true,
			'reason' => '',
			'code'   => '',
		);
	}

	/**
	 * Set the list id.
	 *
	 * @param string $list_id The list id.
	 * @return $this
	 * @since 2.0.3
	 */
	public function set_list_id( $list_id ) {
		$this->list_id = $list_id;
		return $this;
	}

	/**
	 * Get the data from the provider.
	 *
	 * @param Form_Data_Request $request The request.
	 * @return array
	 * @phpstan-return ProviderLists
	 * @since 2.0.3
	 */
	public function get_information_from_provider( $request ) {
		if ( $request->is_root_data_set( 'action' ) ) {
			if ( $request->get_root_data( 'action' ) == 'listId' ) {
				return $this->get_lists();
			}
		}
		return $this->get_lists();
	}

	/**
	 * Check if the response is caused by invalid credential.
	 *
	 * @param mixed $response_code The response code (the `code` of the Brevo error body).
	 * @return bool
	 *
	 * @see https://developers.sendinblue.com/docs/how-it-works#error-codes
	 * @since 2.0.3
	 */
	private function is_credential_error( $response_code ) {
		return in_array( $response_code, array( 'unauthorized', 'reseller_permission_denied', 'not_enough_credits', 'account_under_validation', 'permission_denied' ) );
	}
}
