<?php
/**
 * Request Data Handling.
 *
 * @package ThemeIsle\GutenbergBlocks\Integration
 */

namespace ThemeIsle\GutenbergBlocks\Integration;

/**
 * Class Form_Data_Request
 *
 * The request data is untrusted JSON sent by src/blocks/frontend/form (or by the editor).
 * sanitize_request_data() turns every scalar into a string and keeps arrays, so any key can
 * hold a string or a nested array. The shapes below only name the known keys.
 *
 * @phpstan-type RequestValue string|array<array-key, RequestValue>
 * @phpstan-type FormInputMetadata array{
 *     version?: RequestValue,
 *     name?: RequestValue,
 *     size?: RequestValue,
 *     data?: RequestValue,
 *     fieldOptionName?: RequestValue,
 *     position?: RequestValue,
 *     mappedName?: RequestValue,
 *     ...<array-key, RequestValue>
 * }
 * @phpstan-type FormInput array{
 *     label?: RequestValue,
 *     value?: RequestValue,
 *     type?: RequestValue,
 *     id?: RequestValue,
 *     metadata?: FormInputMetadata|string,
 *     ...<array-key, RequestValue>
 * }
 * @phpstan-type RequestPayload array{
 *     formInputsData?: array<array-key, FormInput|string>|string,
 *     token?: RequestValue,
 *     captchaProvider?: RequestValue,
 *     emailSubject?: RequestValue,
 *     formOption?: RequestValue,
 *     formId?: RequestValue,
 *     nonceValue?: RequestValue,
 *     antiSpamTime?: RequestValue,
 *     antiSpamHoneyPot?: RequestValue,
 *     postUrl?: RequestValue,
 *     postId?: RequestValue,
 *     action?: RequestValue,
 *     consent?: RequestValue,
 *     provider?: RequestValue,
 *     apiKey?: RequestValue,
 *     to?: RequestValue,
 *     site?: RequestValue,
 *     ...<array-key, RequestValue>
 * }
 * @phpstan-type RequestData array{handler?: RequestValue, action?: RequestValue, payload?: RequestPayload|string, ...<array-key, RequestValue>}
 * @phpstan-type UploadedFile array{
 *     success: true,
 *     file_name: string,
 *     file_path: string,
 *     file_type: string,
 *     file_url: string,
 *     error: null,
 *     key: string,
 *     file_location_slug?: string
 * }
 * @phpstan-type MediaLibraryFile array{file_path: string, file_name: string, file_type: string, file_id: int}
 * @phpstan-type RequestMetadata array{
 *     otter_form_record_id?: int,
 *     otter_form_stripe_checkout_session_id?: string,
 *     otter_form_stripe_payment_intent_id?: string|\Stripe\PaymentIntent|null,
 *     otter_form_record_ai_autoresponder?: mixed,
 *     frontend_external_confirmation_url?: string|null,
 *     ...<string, mixed>
 * }
 * @phpstan-type RequestDump array{
 *     form_data: RequestData|string,
 *     uploaded_files_path: array<string, UploadedFile>,
 *     files_loaded_to_media_library: array<string, MediaLibraryFile>,
 *     keep_uploaded_files: bool,
 *     metadata: RequestMetadata
 * }
 * @phpstan-type FormWarning array{code: ErrorCode, details: string|null}
 * @phpstan-import-type ErrorCode from Form_Data_Response
 *
 * @since 2.0.0
 */
class Form_Data_Request {

	/**
	 * Request Data.
	 *
	 * @var array|string
	 * @phpstan-var RequestData|string
	 * @since 2.0.0
	 */
	protected $request_data = array();

	/**
	 * Integration Data.
	 *
	 * @var Form_Settings_Data|null
	 * @since 2.0.0
	 */
	protected $form_options = null;

	/**
	 * Request.
	 *
	 * @var \WP_REST_Request|null
	 * @phpstan-var \WP_REST_Request<array<string, mixed>>|null
	 * @since 2.3
	 */
	protected $request = null;

	/**
	 * Form fields options.
	 *
	 * @var array<Form_Field_WP_Option_Data>
	 * @since 2.2.3
	 */
	protected $form_fields_options = array();

	/**
	 * Var indicate the use of another provider.
	 *
	 * @var bool|string
	 * @since 2.0.3
	 */
	protected $changed_provider = false;

	/**
	 * Attachments from form, keyed by the file key of the request (`metadata.data`).
	 *
	 * @var array
	 * @phpstan-var array<string, UploadedFile>
	 * @since 2.2.3
	 */
	protected $uploaded_files_path = array();

	/**
	 * Keep uploaded files.
	 *
	 * @var bool
	 * @since 2.2.3
	 */
	protected $keep_uploaded_files = false;

	/**
	 * Files loaded to media library, keyed by the file key of the request (`metadata.data`).
	 *
	 * @var array
	 * @phpstan-var array<string, MediaLibraryFile>
	 * @since 2.2.3
	 */
	protected $files_loaded_to_media_library = array();

	/**
	 * Error code.
	 *
	 * @var string|null
	 * @phpstan-var ErrorCode|null
	 * @since 2.2.3
	 */
	protected $error_code = null;

	/**
	 * Error details.
	 *
	 * @var string|null
	 * @since 2.2.3
	 */
	protected $error_details = null;

	/**
	 * A list of warning codes.
	 * 
	 * Those are used to inform the admin about some issues that happened during the form submission.
	 *
	 * @var array $warning_codes Warning codes.
	 * @phpstan-var list<FormWarning>
	 * @since 2.2.5
	 */
	protected $warning_codes = array();

	/**
	 * Infrastructure failure code.
	 *
	 * A third pipeline outcome alongside success and rejection: the submission itself is valid,
	 * but a service it depends on is down (e.g. captcha provider unreachable). It is not an
	 * error at record-save time — the Submission Record is saved and marked failed — but it
	 * suppresses primary delivery and produces an error response for the visitor.
	 *
	 * @var string|null $infrastructure_failure_code Infrastructure failure code.
	 * @phpstan-var ErrorCode|null
	 * @since 3.1
	 */
	protected $infrastructure_failure_code = null;

	/**
	 * Saving mode of the form data.
	 *
	 * @var string $saving_mode Saving mode.
	 * @since 2.4
	 */
	protected $saving_mode = 'permanent';

	/**
	 * The form metadata generated through the request. Use prefix 'frontend_' to make the value visible in the frontend.
	 *
	 * @var array
	 * @phpstan-var RequestMetadata
	 * @since 2.4
	 */
	public $metadata = array();

	/**
	 * Constructor.
	 *
	 * @access  public
	 * @param \WP_REST_Request|null $request Request Data.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>>|null $request
	 * @since 2.0.3
	 */
	public function __construct( $request = null ) {

		if ( ! isset( $request ) || ! is_a( $request, 'WP_REST_Request' ) ) {
			return;
		}

		$this->request = $request;

		if ( ! empty( $request->get_param( 'form_data' ) ) ) {
			$form_data          = $request->get_param( 'form_data' );
			$form_data          = json_decode( $form_data, true );
			$this->request_data = $this->sanitize_request_data( $form_data );
		} else {
			$body = json_decode( $request->get_body(), true );
			if ( null !== $body ) {
				$this->request_data = $this->sanitize_request_data( $body );
			} else {
				$this->error_code = Form_Data_Response::ERROR_MALFORMED_REQUEST;
			}
		}

		$this->form_options = new Form_Settings_Data( array() );

		if ( ! empty( $request->get_header( 'O-Form-Save-Mode' ) ) ) {
			$this->set_saving_mode( $request->get_header( 'O-Form-Save-Mode' ) );
		}
	}

	/**
	 * Set the form data.
	 *
	 * @param array|string $form_request_data The form data.
	 * @phpstan-param RequestData|string $form_request_data
	 * @return void
	 */
	private function set_data_from_request( $form_request_data ) {
		$this->request_data = $form_request_data;
	}

	/**
	 * Set the form options.
	 *
	 * @param Form_Settings_Data $form_options The form option.
	 * @return void
	 * @since 2.0.3
	 */
	public function set_form_options( $form_options ) {
		$this->form_options = $form_options;
	}

	/**
	 * Get the value of the field from the request.
	 *
	 * @param string $key The name of the field.
	 * @return array|string|null
	 * @phpstan-return RequestValue|null
	 * @since 2.0.3
	 */
	public function get_root_data( $key ) {
		return $this->is_root_data_set( $key ) ? $this->request_data[ $key ] : null;
	}

	/**
	 * Get the item from the payload.
	 *
	 * @param string $key The name of the item.
	 * @return array|string|null
	 * @phpstan-return RequestValue|null
	 * @since 2.0.3
	 */
	public function get_data_from_payload( $key ) {
		return $this->payload_has( $key ) ? $this->request_data['payload'][ $key ] : null;
	}

	/**
	 * Check if the payload has the data item set.
	 *
	 * @param string $key The name of the item.
	 * @return bool
	 * @since 2.0.3
	 */
	public function payload_has( $key ) {
		return $this->has_payload() && isset( $this->request_data['payload'][ $key ] );
	}

	/**
	 * Check if the payload is set.
	 *
	 * @return bool
	 * @since 2.0.3
	 */
	public function has_payload() {
		return isset( $this->request_data['payload'] );
	}

	/**
	 * Change the provider.
	 *
	 * @param string $provider The new provider.
	 * @return void
	 * @since 2.0.3
	 */
	public function change_provider( $provider ) {
		$this->changed_provider = $provider;
	}

	/**
	 * Get the provider override.
	 *
	 * @return bool|string
	 * @since 3.1.10
	 */
	public function get_changed_provider() {
		return $this->changed_provider;
	}

	/**
	 * Check if the root data of the request is set.
	 * The root data is the top level structure of the request.
	 *
	 * @param string $key The name of the field.
	 * @return boolean
	 * @since 2.0.0
	 */
	public function is_root_data_set( $key ) {
		// TODO: we can do a more refined verification like checking for empty strings or arrays.
		return isset( $this->request_data[ $key ] );
	}

	/**
	 * Check if the root data of the request has the given fields.
	 * The root data is the top level structure of the request.
	 *
	 * @param string[] $keys The name of the fields.
	 * @return boolean
	 * @since 2.0.0
	 */
	public function are_root_data_set( $keys ) {
		foreach ( $keys as $key ) {
			if ( ! $this->is_root_data_set( $key ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check if the given data fields are set in the payload.
	 *
	 * @param string[] $keys The name of the fields.
	 * @return boolean
	 * @since 2.0.3
	 */
	public function are_payload_data_set( $keys ) {
		foreach ( $keys as $key ) {
			if ( ! isset( $this->request_data['payload'][ $key ] ) || '' === $this->request_data['payload'][ $key ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Sanitize the request data.
	 *
	 * @param mixed $data The data from the request.
	 * @return array|string Sanitized field data.
	 * @phpstan-return ($data is array ? array<array-key, RequestValue> : string)
	 * @since 2.0.0
	 */
	public static function sanitize_request_data( $data ) {
		return self::sanitize_array_map_deep( $data );
	}

	/**
	 * Sanitize the given array.
	 *
	 * @param mixed $value The array with the values.
	 * @return array|string
	 * @phpstan-return ($value is array ? array<array-key, RequestValue> : string)
	 * @since 2.0.3
	 */
	public static function sanitize_array_map_deep( $value ) {
		$new = array();
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $val ) {
				if ( is_array( $val ) ) {
					$new[ $key ] = self::sanitize_array_map_deep( $val );
				} else {
					$new[ $key ] = sanitize_text_field( $val );
				}
			}
		} else {
			$new = sanitize_text_field( $value );
		}
		return $new;
	}

	/**
	 * Get the form input data.
	 *
	 * @return array|string|null Form input data.
	 * @phpstan-return array<array-key, FormInput|string>|string|null
	 * @since 2.0.0
	 */
	public function get_fields() {
		return $this->get_data_from_payload( 'formInputsData' );
	}

	/**
	 * Get the form options.
	 *
	 * @return Form_Settings_Data|null
	 * @since 2.0.0
	 */
	public function get_wp_options() {
		return $this->form_options;
	}

	/**
	 * Check if we have loaded attachments.
	 *
	 * @return bool
	 */
	public function has_uploaded_files() {
		return count( $this->uploaded_files_path ) > 0;
	}

	/**
	 * Get the attachments.
	 *
	 * @return array
	 * @phpstan-return array<string, UploadedFile>
	 */
	public function get_uploaded_files_path() {
		return $this->uploaded_files_path;
	}

	/**
	 * Set the attachments.
	 *
	 * @param array $uploaded_files_path The attachments.
	 * @phpstan-param array<string, UploadedFile> $uploaded_files_path
	 * @return void
	 */
	public function set_uploaded_files_path( $uploaded_files_path ) {
		if ( is_array( $uploaded_files_path ) ) {
			$this->uploaded_files_path = $uploaded_files_path;
		}
	}

	/**
	 * Check if we should keep the uploaded files.
	 *
	 * @return bool
	 * @since 2.2.3
	 */
	public function can_keep_uploaded_files() {
		return $this->keep_uploaded_files;
	}

	/**
	 * Set if we should keep the uploaded files.
	 *
	 * @param bool|mixed $keep_uploaded_files True if we should keep the uploaded files.
	 * @return void
	 * @since 2.2.3
	 */
	public function set_keep_uploaded_files( $keep_uploaded_files ) {
		if ( is_bool( $keep_uploaded_files ) ) {
			$this->keep_uploaded_files = (bool) $keep_uploaded_files;
		}
	}

	/**
	 * Check if we have loaded files to media library.
	 *
	 * @return bool
	 * @since 2.2.3
	 */
	public function has_files_loaded_to_media_library() {
		return count( $this->files_loaded_to_media_library ) > 0;
	}

	/**
	 * Get the files loaded to media library.
	 *
	 * @return array
	 * @phpstan-return array<string, MediaLibraryFile>
	 * @since 2.2.3
	 */
	public function get_files_loaded_to_media_library() {
		return $this->files_loaded_to_media_library;
	}

	/**
	 * Set the files loaded to media library.
	 *
	 * @param array|mixed $files_loaded_to_media_library The files loaded to media library.
	 * @phpstan-param array<string, MediaLibraryFile>|mixed $files_loaded_to_media_library
	 * @return void
	 * @since 2.2.3
	 */
	public function set_files_loaded_to_media_library( $files_loaded_to_media_library ) {
		if ( is_array( $files_loaded_to_media_library ) ) {
			$this->files_loaded_to_media_library = $files_loaded_to_media_library;
		}
	}

	/**
	 * Check if we have an error.
	 *
	 * @return bool
	 * @phpstan-assert-if-true !null $this->get_error_code()
	 * @since 2.2.3
	 */
	public function has_error() {
		return ! empty( $this->error_code );
	}

	/**
	 * Get the error code.
	 *
	 * @return string|null
	 * @phpstan-return ErrorCode|null
	 * @since 2.2.3
	 */
	public function get_error_code() {
		return $this->error_code;
	}

	/**
	 * Set the error.
	 *
	 * @param string      $error_code The error code.
	 * @param string|null $error_details The error details.
	 * @phpstan-param ErrorCode $error_code
	 * @return void
	 * @since 2.2.3
	 */
	public function set_error( $error_code, $error_details = null ) {
		$this->error_code    = $error_code;
		$this->error_details = $error_details;
	}

	/**
	 * Check if an infrastructure failure occurred (e.g. captcha provider unreachable).
	 *
	 * @return bool
	 * @phpstan-assert-if-true !null $this->get_infrastructure_failure_code()
	 * @since 3.1
	 */
	public function has_infrastructure_failure() {
		return ! empty( $this->infrastructure_failure_code );
	}

	/**
	 * Get the infrastructure failure code.
	 *
	 * @return string|null
	 * @phpstan-return ErrorCode|null
	 * @since 3.1
	 */
	public function get_infrastructure_failure_code() {
		return $this->infrastructure_failure_code;
	}

	/**
	 * Mark the submission as hit by an infrastructure failure.
	 *
	 * Unlike set_error(), this does not short-circuit the pipeline before record save:
	 * the Submission Record is still saved (and marked failed), primary delivery is
	 * skipped and the visitor sees the configured error message.
	 *
	 * @param string      $code The failure code.
	 * @param string|null $details The failure details.
	 * @phpstan-param ErrorCode $code
	 * @return void
	 * @since 3.1
	 */
	public function mark_infrastructure_failure( $code, $details = null ) {
		$this->infrastructure_failure_code = $code;
		$this->add_warning( $code, $details );
	}

	/**
	 * Check if a Submission Record was saved for this request.
	 *
	 * @return bool
	 * @phpstan-assert-if-true int $this->get_record_id()
	 * @since 3.1
	 */
	public function has_record_id() {
		return ! empty( $this->metadata['otter_form_record_id'] );
	}

	/**
	 * Get the Submission Record post ID.
	 *
	 * @return int|null
	 * @since 3.1
	 */
	public function get_record_id() {
		return $this->has_record_id() ? (int) $this->metadata['otter_form_record_id'] : null;
	}

	/**
	 * Set the Submission Record post ID.
	 *
	 * @param int $record_id The record post ID.
	 * @return void
	 * @since 3.1
	 */
	public function set_record_id( $record_id ) {
		$this->metadata['otter_form_record_id'] = $record_id;
	}

	/**
	 * Get the first email from the input's form.
	 *
	 * @return array|string|null The value of the first email field, or an empty string.
	 * @phpstan-return RequestValue|null
	 * @since 2.2.3
	 */
	public function get_first_email_from_input_fields() {
		$inputs = $this->get_fields();
		if ( is_array( $inputs ) ) {
			foreach ( $inputs as $input_field ) {
				if ( ! empty( $input_field['type'] ) && 'email' == $input_field['type'] ) {
					return $input_field['value'];
				}
			}
		}
		return '';
	}

	/**
	 * Add a field option.
	 *
	 * @param Form_Field_WP_Option_Data $field_option The field option.
	 * @return void
	 */
	public function add_field_wp_option( $field_option ) {
		if ( $field_option instanceof Form_Field_WP_Option_Data ) {
			if ( empty( $this->form_fields_options ) ) {
				$this->form_fields_options = array();
			}

			$this->form_fields_options[ $field_option->get_name() ] = $field_option;
		}
	}

	/**
	 * Get the field options.
	 *
	 * @return array<Form_Field_WP_Option_Data>
	 */
	public function get_wp_fields_options() {
		return $this->form_fields_options;
	}

	/**
	 * Get the field option.
	 *
	 * @param string $field_option_name The field option name.
	 * @return Form_Field_WP_Option_Data|null
	 */
	public function get_field_option( $field_option_name ) {
		if ( isset( $this->form_fields_options[ $field_option_name ] ) ) {
			return $this->form_fields_options[ $field_option_name ];
		}
		return null;
	}

	/**
	 * Check if we have a field option.
	 *
	 * @param string $field_option_name The field option name.
	 * @return bool
	 */
	public function has_field_option( $field_option_name ) {
		return isset( $this->form_fields_options[ $field_option_name ] );
	}

	/**
	 * Add a warning code.
	 *
	 * @param string      $code The code.
	 * @param string|null $details The details.
	 * @phpstan-param ErrorCode $code
	 * @return void
	 */
	public function add_warning( $code, $details = null ) {
		$this->warning_codes[] = array(
			'code'    => $code,
			'details' => $details,
		);
	}

	/**
	 * Get the warning codes.
	 *
	 * @return array
	 * @phpstan-return list<FormWarning>
	 */
	public function get_warning_codes() {
		return $this->warning_codes;
	}

	/**
	 * Check if we have warning codes.
	 *
	 * @return bool
	 */
	public function has_warning() {
		return count( $this->warning_codes ) > 0;
	}

	/**
	 * Check if we have ONE of the given warning codes.
	 *
	 * @param array<int|string> $codes The codes.
	 * @return bool
	 */
	public function has_warning_codes( $codes ) {
		foreach ( $this->warning_codes as $warning_code ) {
			if ( in_array( $warning_code['code'], $codes ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Get the form option id.
	 *
	 * @return array|string|null
	 * @phpstan-return RequestValue|null
	 */
	public function get_form_option_id() {
		return $this->get_data_from_payload( 'formOption' );
	}

	/**
	 * The API Request.
	 *
	 * @return \WP_REST_Request|null
	 * @phpstan-return \WP_REST_Request<array<string, mixed>>|null
	 */
	public function get_request() {
		return $this->request;
	}

	/**
	 * Get the saving mode.
	 *
	 * @return string
	 */
	public function get_saving_mode() {
		return $this->saving_mode;
	}

	/**
	 * Check if we are saving temporary data.
	 *
	 * @return bool
	 */
	public function is_temporary() {
		return 'temporary' === $this->saving_mode;
	}

	/**
	 * Check if we are saving duplicate data.
	 *
	 * @return bool
	 */
	public function is_duplicate() {
		return 'duplicate' === $this->saving_mode;
	}

	/**
	 * Set the saving mode.
	 *
	 * @param string $saving_mode The saving mode.
	 * @return void
	 */
	public function set_saving_mode( $saving_mode ) {
		if ( empty( $saving_mode ) ) {
			return;
		}

		$this->saving_mode = $saving_mode;
	}

	/**
	 * Mark as duplicate.
	 *
	 * @return void
	 */
	public function mark_as_duplicate() {
		$this->set_saving_mode( 'duplicate' );
	}

	/**
	 * Mark as temporary data.
	 *
	 * @return void
	 */
	public function mark_as_temporary() {
		$this->set_saving_mode( 'temporary' );
	}

	/**
	 * Dump the data. Can be used to reconstruct the object.
	 *
	 * @return array The data to dump.
	 * @phpstan-return RequestDump
	 */
	public function dump_data() {
		return array(
			'form_data'                     => $this->request_data,
			'uploaded_files_path'           => $this->uploaded_files_path,
			'files_loaded_to_media_library' => $this->files_loaded_to_media_library,
			'keep_uploaded_files'           => $this->keep_uploaded_files,
			'metadata'                      => $this->metadata,
		);
	}

	/**
	 * Create a new instance from dumped data.
	 *
	 * @param array $dumped_data The dumped data.
	 * @phpstan-param RequestDump $dumped_data
	 * @return Form_Data_Request
	 */
	public static function create_from_dump( $dumped_data ) {

		$form = new self( null );

		if ( ! empty( $dumped_data['form_data'] ) ) {
			$form->set_data_from_request( $dumped_data['form_data'] );
		}

		if ( ! empty( $dumped_data['uploaded_files_path'] ) ) {
			$form->set_uploaded_files_path( $dumped_data['uploaded_files_path'] );
		}

		if ( ! empty( $dumped_data['files_loaded_to_media_library'] ) ) {
			$form->set_files_loaded_to_media_library( $dumped_data['files_loaded_to_media_library'] );
		}

		if ( ! empty( $dumped_data['keep_uploaded_files'] ) ) {
			$form->set_keep_uploaded_files( $dumped_data['keep_uploaded_files'] );
		}

		if ( ! empty( $dumped_data['metadata'] ) ) {
			$form->metadata = $dumped_data['metadata'];
		}

		return $form;
	}

	/**
	 * Append the frontend metadata to the response.
	 *
	 * @param Form_Data_Response $response The response.
	 * @return void
	 */
	public function append_metadata( $response ) {
		foreach ( $this->metadata as $key => $value ) {
			if ( 0 === strpos( $key, 'frontend_' ) ) {
				$response->add_response_field( $key, $value );
			}
		}
	}

	/**
	 * Check if field is present in the metadata.
	 *
	 * @param string $key The key.
	 * @return bool
	 */
	public function has_metadata( $key ) {
		return isset( $this->metadata[ $key ] );
	}
}
