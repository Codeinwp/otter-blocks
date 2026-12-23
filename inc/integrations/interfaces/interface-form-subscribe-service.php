<?php
/**
 * Interface for Form Subscribe service.
 *
 * @package ThemeIsle
 */

namespace ThemeIsle\GutenbergBlocks\Integration;

/**
 * An interface for defining Providers that can add the email address to a contact list.
 *
 * @phpstan-type HttpResponse array{headers: \WpOrg\Requests\Utility\CaseInsensitiveDictionary, body: string, response: array{code: int, message: string}, cookies: array<int, \WP_Http_Cookie>, filename: string|null, http_response: \WP_HTTP_Requests_Response}
 * @phpstan-type ApiKeyValidation array{valid: true, reason: '', code: ''}|array{valid: false, reason: string, code: Form_Data_Response::ERROR_*}
 * @phpstan-type ProviderLists array{success: false, error: mixed}|array{success: true, list_id: array<array{id: mixed, name: mixed}>}
 *
 * @since 2.0.3
 */
interface FormSubscribeServiceInterface {

	/**
	 * Add the email to a contact list.
	 *
	 * @param Form_Data_Request $form_data The email.
	 * @return Form_Data_Request
	 * @since 2.0.3
	 */
	public function subscribe( $form_data );

	/**
	 * Get information (contact list) from the provider.
	 *
	 * @param Form_Data_Request $request The request.
	 * @return array
	 * @phpstan-return ProviderLists
	 * @since 2.0.3
	 */
	public function get_information_from_provider( $request );

	/**
	 * Get the integration data of from the WordPress Options.
	 *
	 * @param Form_Settings_Data $wp_options_form The forms option.
	 * @return $this
	 * @since 2.0.3
	 */
	public function extract_data_from_integration( $wp_options_form );

	/**
	 * Validate the API Key through a minimal check on format.
	 *
	 * @param string|null $api_key The API Key.
	 * @return array{valid: bool, reason: string, code: string}
	 * @phpstan-return ApiKeyValidation
	 * @since 2.0.3
	 */
	public static function validate_api_key( $api_key );

	/**
	 * Make a request that add the email to the contact list.
	 *
	 * @param string $email The email address.
	 * @return array|\WP_Error The response from Mailchimp.
	 * @phpstan-return HttpResponse|\WP_Error
	 */
	public function make_subscribe_request( $email );
}
