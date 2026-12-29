<?php
/**
 * Class Test_Form_Pro_Delivery
 *
 * @package gutenberg-blocks
 */

use ThemeIsle\GutenbergBlocks\Integration\Form_Data_Response;
use ThemeIsle\GutenbergBlocks\Plugins\Form_Submissions;
use ThemeIsle\GutenbergBlocks\Server\Form_Server;
use ThemeIsle\OtterPro\Plugins\Form_Pro_Features;
use ThemeIsle\GutenbergBlocks\Tests\StripeHttpClientMock;

/**
 * Failure scenarios for the Pro delivery actions (webhook, autoresponder, Stripe) against
 * the save-before-deliver retention pipeline.
 *
 * The bundled Pro build is available through composer's autoload-dev classmap; its hooks
 * are license-gated at init, so each test wires the method under test explicitly.
 */
class Test_Form_Pro_Delivery extends WP_UnitTestCase {

	/**
	 * @var Form_Server
	 */
	private $form_server;

	/**
	 * @var Form_Pro_Features
	 */
	private $pro_features;

	/**
	 * @var array
	 */
	private $mail_requests = array();

	/**
	 * @var callable|null
	 */
	private $mail_filter = null;

	/**
	 * @var callable|null
	 */
	private $http_filter = null;

	/**
	 * @var array<int, array{0: string, 1: callable, 2: int}>
	 */
	private $added_hooks = array();

	/**
	 * Files written by a test, removed in tear down.
	 *
	 * @var string[]
	 */
	private $temp_files = array();

	/**
	 * Set up test environment.
	 */
	public function set_up() {
		parent::set_up();

		$this->form_server   = Form_Server::instance();
		$this->pro_features  = new Form_Pro_Features();
		$this->mail_requests = array();

		update_option( 'themeisle_blocks_form_fields_option', array() );
	}

	/**
	 * Tear down test environment.
	 */
	public function tear_down() {
		if ( null !== $this->mail_filter ) {
			remove_filter( 'pre_wp_mail', $this->mail_filter, 10 );
		}

		if ( null !== $this->http_filter ) {
			remove_filter( 'pre_http_request', $this->http_filter, 10 );
		}

		foreach ( $this->added_hooks as $hook ) {
			remove_filter( $hook[0], $hook[1], $hook[2] );
		}

		foreach ( $this->temp_files as $file ) {
			if ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}
		$this->temp_files = array();

		delete_option( 'themeisle_blocks_form_emails' );
		delete_option( 'themeisle_blocks_form_fields_option' );
		delete_option( 'themeisle_webhooks_options' );
		delete_option( 'themeisle_stripe_api_key' );

		delete_transient( 'pro_delivery_form_alert_delivery' );
		delete_transient( 'pro_delivery_form_autoresponder_error' );

		parent::tear_down();
	}

	/**
	 * Register a hook for the duration of the test.
	 *
	 * @param string   $hook The hook name.
	 * @param callable $callback The callback.
	 * @param int      $priority The priority.
	 */
	private function add_test_hook( $hook, $callback, $priority = 10 ) {
		add_filter( $hook, $callback, $priority );
		$this->added_hooks[] = array( $hook, $callback, $priority );
	}

	/**
	 * Capture wp_mail calls; $handler decides the send result per call.
	 *
	 * @param callable|bool $handler The result, or a callable receiving the mail atts.
	 */
	private function mock_mail( $handler = true ) {
		$this->mail_filter = function ( $preempt, $atts ) use ( $handler ) {
			$this->mail_requests[] = $atts;
			return is_callable( $handler ) ? $handler( $atts ) : $handler;
		};
		add_filter( 'pre_wp_mail', $this->mail_filter, 10, 2 );
	}

	/**
	 * Get all stored records.
	 *
	 * @return WP_Post[]
	 */
	private function get_form_records() {
		return get_posts(
			array(
				'post_type'   => Form_Submissions::FORM_RECORD_TYPE,
				'post_status' => array( 'draft', 'unread', 'read' ),
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
	}

	/**
	 * Build a frontend submission request.
	 *
	 * @return WP_REST_Request
	 */
	private function get_frontend_request() {
		$request = new WP_REST_Request( 'POST', '/otter/v1/form/frontend' );
		$request->set_body(
			wp_json_encode(
				array(
					'handler' => 'submit',
					'payload' => array(
						'nonceValue'       => wp_create_nonce( 'form-verification' ),
						'postUrl'          => 'https://example.com/pro-delivery',
						'formId'           => 'pro-delivery-form',
						'formOption'       => 'pro_delivery_form',
						'antiSpamTime'     => Form_Server::ANTI_SPAM_TIMEOUT,
						'antiSpamHoneyPot' => '',
						'formInputsData'   => array(
							array(
								'id'       => 'wp-block-themeisle-blocks-form-input-pro00001',
								'type'     => 'text',
								'label'    => 'Name',
								'value'    => 'Ada Lovelace',
								'metadata' => array( 'position' => 0 ),
							),
							array(
								'id'       => 'wp-block-themeisle-blocks-form-input-pro00002',
								'type'     => 'email',
								'label'    => 'Email',
								'value'    => 'ada@example.com',
								'metadata' => array( 'position' => 1 ),
							),
						),
					),
				)
			)
		);

		return $request;
	}

	/**
	 * Store the form option entry.
	 *
	 * @param array $overrides Entry overrides.
	 */
	private function set_form_option( $overrides = array() ) {
		update_option(
			'themeisle_blocks_form_emails',
			array(
				array_merge(
					array(
						'form'          => 'pro_delivery_form',
						'email'         => 'owner@example.com',
						'submitMessage' => 'Thanks.',
						'errorMessage'  => 'Could not submit.',
					),
					$overrides
				),
			)
		);
	}

	/**
	 * Ensure a webhook delivery failure is a warning, not an error: the visitor still sees
	 * success, while the Record is marked failed for the webhook action and the admin gets
	 * the throttled delivery alert.
	 */
	public function test_webhook_failure_marks_record_and_alerts_admin() {
		$this->mock_mail();
		$this->set_form_option( array( 'webhookId' => 'hook-1' ) );

		update_option(
			'themeisle_webhooks_options',
			array(
				array(
					'id'     => 'hook-1',
					'url'    => 'https://webhooks.example.com/endpoint',
					'method' => 'POST',
				),
			)
		);

		$this->http_filter = function ( $preempt, $args, $url ) {
			if ( false !== strpos( $url, 'webhooks.example.com' ) ) {
				return new WP_Error( 'http_request_failed', 'Webhook endpoint unreachable.' );
			}
			return $preempt;
		};
		add_filter( 'pre_http_request', $this->http_filter, 10, 3 );

		$this->add_test_hook( 'otter_form_after_submit', array( $this->pro_features, 'trigger_webhook' ) );

		$response = $this->form_server->frontend( $this->get_frontend_request() );
		$data     = $response->get_data();

		// The webhook failure does not break the visitor flow.
		$this->assertTrue( $data['success'] );

		// ...but the Record carries the failed webhook delivery.
		$records = $this->get_form_records();
		$this->assertCount( 1, $records );
		$this->assertSame( Form_Submissions::DELIVERY_STATUS_FAILED, get_post_meta( $records[0]->ID, Form_Submissions::DELIVERY_STATUS_META_KEY, true ) );

		$errors = get_post_meta( $records[0]->ID, Form_Submissions::DELIVERY_ERRORS_META_KEY, true );
		$this->assertSame( 'webhook', $errors[0]['action'] );
		$this->assertStringContainsString( 'unreachable', $errors[0]['message'] );

		// The owner email and the throttled delivery alert.
		$this->assertCount( 2, $this->mail_requests );
		$this->assertSame( get_option( 'admin_email' ), $this->mail_requests[1]['to'] );
	}

	/**
	 * Ensure a real autoresponder failure does not affect the Record's Delivery Status.
	 */
	public function test_autoresponder_failure_does_not_affect_delivery_status() {
		// The owner email succeeds; the autoresponder (sent to the submitter) fails.
		$this->mock_mail(
			function ( $atts ) {
				return 'ada@example.com' !== $atts['to'];
			}
		);

		$this->set_form_option(
			array(
				'autoresponder' => array(
					'subject' => 'Thanks for your message',
					'body'    => '<p>We will reply soon.</p>',
				),
			)
		);

		$this->add_test_hook( 'otter_form_after_submit', array( $this->pro_features, 'send_autoresponder' ), 99 );

		$response = $this->form_server->frontend( $this->get_frontend_request() );
		$data     = $response->get_data();

		$this->assertTrue( $data['success'] );

		// Owner email, autoresponder attempt, and the weekly autoresponder admin notice.
		$this->assertCount( 3, $this->mail_requests );
		$this->assertSame( 'owner@example.com', $this->mail_requests[0]['to'] );
		$this->assertSame( 'ada@example.com', $this->mail_requests[1]['to'] );

		// The autoresponder failure is excluded from the Delivery Status.
		$records = $this->get_form_records();
		$this->assertCount( 1, $records );
		$this->assertSame( Form_Submissions::DELIVERY_STATUS_COMPLETE, get_post_meta( $records[0]->ID, Form_Submissions::DELIVERY_STATUS_META_KEY, true ) );
		$this->assertEmpty( get_post_meta( $records[0]->ID, Form_Submissions::DELIVERY_ERRORS_META_KEY, true ) );
	}

	/**
	 * Without a From email, the autoresponder is sent from the current site's admin, not the network admin.
	 */
	public function test_autoresponder_from_uses_site_admin_email(): void {
		$this->mock_mail();
		$this->add_test_hook(
			'pre_option_admin_email',
			function (): string {
				return 'site-admin@example.org';
			}
		);
		$this->add_test_hook(
			'pre_site_option_admin_email',
			function (): string {
				return 'network-admin@example.org';
			}
		);

		$this->set_form_option(
			array(
				'autoresponder' => array(
					'subject' => 'Thanks for your message',
					'body'    => '<p>We will reply soon.</p>',
				),
			)
		);

		$this->add_test_hook( 'otter_form_after_submit', array( $this->pro_features, 'send_autoresponder' ), 99 );

		$this->form_server->frontend( $this->get_frontend_request() );

		$this->assertCount( 2, $this->mail_requests );
		$this->assertSame( 'ada@example.com', $this->mail_requests[1]['to'] );
		$this->assertStringContainsString( '<site-admin@example.org>', implode( "\n", $this->mail_requests[1]['headers'] ) );
	}

	/**
	 * File fields the form lists, the field the request names, the expected response code, and the form the request names.
	 *
	 * @return array<string, array{0: string[]|null, 1: string, 2: string, 3?: string}>
	 */
	public function form_file_fields_provider() {
		return array(
			'own field'                            => array( array( 'own-file' ), 'own-file', '0' ),
			'field of another form'                => array( array( 'own-file' ), 'other-file', '16' ),
			'form without File fields'             => array( array(), 'other-file', '16' ),
			'form not saved since the list exists' => array( null, 'own-file', '0' ),
			'form without a list, other form lists the field' => array( null, 'other-file', '16' ),
			'unknown form, other form lists the field' => array( array( 'own-file' ), 'other-file', '16', 'unknown_form' ),
			'field that both forms list' => array( array( 'shared-file' ), 'shared-file', '0' ),
			'field that no form lists' => array( array( 'own-file' ), 'unlisted-file', '0' ),
			'Stripe field, which has no limits'    => array( array( 'own-file' ), 'stripe-field', '16' ),
			'Stripe field, form without a list'    => array( null, 'stripe-field', '16' ),
		);
	}

	/**
	 * Ensure a form accepts files only for its own File fields, so the upload rules of another form cannot be used.
	 *
	 * @dataProvider form_file_fields_provider
	 *
	 * @param string[]|null $form_fields The File fields saved for the form, or null when the form has no list.
	 * @param string        $named_field The File field named by the request.
	 * @param string        $code The expected response code.
	 * @param string        $named_form The form named by the request.
	 */
	public function test_form_accepts_files_only_for_its_own_file_fields( $form_fields, $named_field, $code, $named_form = 'pro_delivery_form' ) {
		$this->mock_mail();
		$this->set_form_option( null === $form_fields ? array() : array( 'fileFields' => $form_fields ) );
		update_option(
			'themeisle_blocks_form_emails',
			array_merge(
				get_option( 'themeisle_blocks_form_emails' ),
				array(
					array(
						'form'       => 'other_form',
						'fileFields' => array( 'other-file', 'shared-file' ),
					),
				)
			)
		);
		update_option(
			'themeisle_blocks_form_fields_option',
			array(
				array(
					'fieldOptionName' => 'own-file',
					'fieldOptionType' => 'file',
					'options'         => array( 'allowedFileTypes' => array( '.txt' ) ),
				),
				array(
					'fieldOptionName' => 'other-file',
					'fieldOptionType' => 'file',
					'options'         => array( 'allowedFileTypes' => array( '.txt', '.csv' ) ),
				),
				array(
					'fieldOptionName' => 'shared-file',
					'fieldOptionType' => 'file',
				),
				array(
					'fieldOptionName' => 'unlisted-file',
					'fieldOptionType' => 'file',
				),
				array(
					'fieldOptionName' => 'stripe-field',
					'fieldOptionType' => 'stripe',
					'stripe'          => array(
						'product' => 'prod_1',
						'price'   => 'price_1',
					),
				),
			)
		);

		$saved = array();
		$this->add_test_hook(
			'wp_handle_upload',
			function ( $upload ) use ( &$saved ) {
				$saved[] = $upload['file'];
				return $upload;
			}
		);
		$this->add_test_hook( 'otter_form_data_preparation', array( $this->pro_features, 'save_files_to_uploads' ) );

		$path = wp_tempnam( 'form-file' );
		file_put_contents( $path, 'hello' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$request = $this->get_frontend_request();
		$body    = json_decode( $request->get_body(), true );

		$body['payload']['formOption']       = $named_form;
		$body['payload']['formInputsData'][] = array(
			'id'       => 'wp-block-themeisle-blocks-form-file-pro00003',
			'type'     => 'file',
			'label'    => 'File',
			'value'    => 'notes.txt',
			'metadata' => array(
				'fieldOptionName' => $named_field,
				'name'            => 'notes.txt',
				'size'            => 5,
				'data'            => 'file-0',
				'position'        => 2,
			),
		);

		$request->set_body( wp_json_encode( $body ) );
		$request->set_file_params(
			array(
				'file-0' => array(
					'name'     => 'notes.txt',
					'type'     => 'text/plain',
					'tmp_name' => $path,
					'error'    => 0,
					'size'     => 5,
				),
			)
		);

		$data = $this->form_server->frontend( $request )->get_data();

		array_map( 'wp_delete_file', array_merge( $saved, array( $path ) ) );

		$this->assertSame( $code, $data['code'] );
		$this->assertCount( '0' === $code ? 1 : 0, $saved );
	}

	/**
	 * Ensure the payment-gated pipeline works with the real Pro hooks: the submission is
	 * marked temporary, stored as a draft Record before any delivery, and the Stripe
	 * checkout session is created against it.
	 */
	public function test_stripe_payment_pipeline_creates_draft_with_checkout_session() {
		$this->mock_mail();

		update_option( 'themeisle_stripe_api_key', 'sk_test_e2e' );
		\Stripe\ApiRequestor::setHttpClient( new StripeHttpClientMock() );

		$this->set_form_option( array( 'requiredFields' => array( 'stripe-field-1' ) ) );

		update_option(
			'themeisle_blocks_form_fields_option',
			array(
				array(
					'fieldOptionName' => 'stripe-field-1',
					'fieldOptionType' => 'stripe',
					'stripe'          => array(
						'product' => 'prod_1',
						'price'   => 'price_1',
					),
				),
			)
		);

		$this->add_test_hook( 'otter_form_data_preparation', array( $this->pro_features, 'mark_request_with_stripe_as_temp' ), 0 );
		$this->add_test_hook( 'otter_form_after_submit', array( $this->pro_features, 'create_stripe_session' ), 50 );

		$response = $this->form_server->frontend( $this->get_frontend_request() );
		$data     = $response->get_data();

		$this->assertTrue( $data['success'] );

		// The visitor is sent to the Stripe checkout.
		$this->assertSame( 'https://checkout.stripe.com/c/pay/sess_create_1', $data['frontend_external_confirmation_url'] );

		// The submission is parked as a draft Record with the session in its dump, undelivered.
		$records = $this->get_form_records();
		$this->assertCount( 1, $records );
		$this->assertSame( 'draft', $records[0]->post_status );
		$this->assertCount( 0, $this->mail_requests );

		$meta = get_post_meta( $records[0]->ID, Form_Submissions::FORM_RECORD_META_KEY, true );
		$this->assertSame( 'sess_create_1', $meta['dump']['value']['metadata']['otter_form_stripe_checkout_session_id'] );

		// Payment confirmation flips the draft and delivers — still a single Record.
		wp_update_post(
			array(
				'ID'          => $records[0]->ID,
				'post_status' => 'unread',
			)
		);

		$records = $this->get_form_records();
		$this->assertCount( 1, $records );
		$this->assertSame( 'unread', $records[0]->post_status );
		$this->assertSame( Form_Submissions::DELIVERY_STATUS_COMPLETE, get_post_meta( $records[0]->ID, Form_Submissions::DELIVERY_STATUS_META_KEY, true ) );
		$this->assertCount( 1, $this->mail_requests );
		$this->assertSame( 'owner@example.com', $this->mail_requests[0]['to'] );
	}

	/**
	 * Cases for the File field "Maximum number of files" limit: files sent, limit, expected success, expected code.
	 *
	 * @return array<string, array{0: int, 1: int|null, 2: bool, 3: string}>
	 */
	public function max_files_number_provider() {
		return array(
			'10 files, limit 15 (control)' => array( 10, 15, true, '0' ),
			'11 files, limit 15'           => array( 11, 15, true, '0' ),
			'16 files, limit 15'           => array( 16, 15, false, '14' ),
			'11 files, no limit'           => array( 11, null, false, '14' ),
		);
	}

	/**
	 * Ensure the server applies the configured maximum number of files, and the default of 10 only without a limit.
	 *
	 * @dataProvider max_files_number_provider
	 *
	 * @param int      $count The number of files to send.
	 * @param int|null $limit The maxFilesNumber option, or null to not set it.
	 * @param bool     $success The expected success flag.
	 * @param string   $code The expected response code.
	 */
	public function test_file_field_max_files_number( $count, $limit, $success, $code ) {
		$this->mock_mail();
		$this->set_form_option();

		$field_options = null === $limit ? array() : array( 'maxFilesNumber' => $limit );
		update_option(
			'themeisle_blocks_form_fields_option',
			array(
				array(
					'fieldOptionName' => 'upload-field-1',
					'fieldOptionType' => 'file',
					'options'         => $field_options,
				),
			)
		);

		// Remember the saved files so tear down can remove them.
		$this->add_test_hook(
			'wp_handle_upload',
			function ( $upload ) {
				$this->temp_files[] = $upload['file'];
				return $upload;
			}
		);
		$this->add_test_hook( 'otter_form_data_preparation', array( $this->pro_features, 'save_files_to_uploads' ) );

		$request = $this->get_frontend_request();
		$body    = json_decode( $request->get_body(), true );
		$files   = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$path = wp_tempnam( "upload-$i" );
			file_put_contents( $path, 'hello' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$this->temp_files[] = $path;

			$files[ "file-$i" ] = array(
				'name'     => "file-$i.txt",
				'type'     => 'text/plain',
				'tmp_name' => $path,
				'error'    => 0,
				'size'     => 5,
			);

			$body['payload']['formInputsData'][] = array(
				'id'       => 'wp-block-themeisle-blocks-form-file-pro00003',
				'type'     => 'file',
				'label'    => 'File',
				'value'    => "file-$i.txt",
				'metadata' => array(
					'fieldOptionName' => 'upload-field-1',
					'name'            => "file-$i.txt",
					'size'            => 5,
					'data'            => "file-$i",
					'position'        => 2,
				),
			);
		}

		$request->set_body( wp_json_encode( $body ) );
		$request->set_file_params( $files );

		$data = $this->form_server->frontend( $request )->get_data();

		$this->assertSame( array( $success, $code ), array( $data['success'], $data['code'] ) );
	}

	/**
	 * Cases for the File field size limit: saved field options, file size in bytes, expected success, expected code.
	 *
	 * @return array<string, array{0: array<string, string>, 1: int, 2: bool, 3: string}>
	 */
	public function max_file_size_provider() {
		return array(
			'over the 1 MB limit'      => array( array( 'maxFileSize' => '1' ), 1048577, false, '15' ),
			'exactly the 1 MB limit'   => array( array( 'maxFileSize' => '1' ), 1048576, true, '0' ),
			'over 10 MB, no limit set' => array( array( 'saveFiles' => 'media-library' ), 10485761, true, '0' ),
		);
	}

	/**
	 * Ensure the server applies the size limit saved through the settings endpoint to the real file size, and no default without one.
	 *
	 * @dataProvider max_file_size_provider
	 *
	 * @param array<string, string> $options The field options sent by the editor.
	 * @param int                   $size The size of the uploaded file in bytes.
	 * @param bool                  $success The expected success flag.
	 * @param string                $code The expected response code.
	 */
	public function test_file_field_max_file_size( $options, $size, $success, $code ) {
		$this->mock_mail();
		$this->set_form_option();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$settings = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$settings->set_param(
			'themeisle_blocks_form_fields_option',
			array(
				array(
					'fieldOptionName' => 'single-file',
					'fieldOptionType' => 'file',
					'options'         => $options,
				),
			)
		);
		$this->assertSame( 200, rest_do_request( $settings )->get_status() );

		$this->add_test_hook(
			'wp_handle_upload',
			function ( $upload ) {
				$this->temp_files[] = $upload['file'];
				return $upload;
			}
		);
		$this->add_test_hook( 'otter_form_data_preparation', array( $this->pro_features, 'save_files_to_uploads' ) );

		$path = wp_tempnam( 'single-file' );
		file_put_contents( $path, str_pad( '', $size, "hello world\n" ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->temp_files[] = $path;

		$request = $this->get_frontend_request();
		$body    = json_decode( $request->get_body(), true );

		$body['payload']['formInputsData'][] = array(
			'id'       => 'wp-block-themeisle-blocks-form-file-pro00004',
			'type'     => 'file',
			'label'    => 'File',
			'value'    => 'cv.txt',
			'metadata' => array(
				'fieldOptionName' => 'single-file',
				'name'            => 'cv.txt',
				'size'            => 1, // Sent by the browser; the server must measure the file.
				'data'            => 'file-0',
				'position'        => 2,
			),
		);

		$request->set_body( wp_json_encode( $body ) );
		$request->set_file_params(
			array(
				'file-0' => array(
					'name'     => 'cv.txt',
					'type'     => 'text/plain',
					'tmp_name' => $path,
					'error'    => 0,
					'size'     => $size,
				),
			)
		);

		$data = $this->form_server->frontend( $request )->get_data();

		$this->assertSame( array( $success, $code ), array( $data['success'], $data['code'] ) );
	}

	/**
	 * Ensure the bundled Pro build is the thin extension and core storage is owned by lite.
	 */
	public function test_pro_build_defers_storage_to_lite() {
		$this->assertTrue( method_exists( '\ThemeIsle\OtterPro\Plugins\Form_Emails_Storing', 'is_thin_extension' ) );

		$lite = Form_Submissions::instance();

		$this->assertNotFalse( has_action( 'otter_form_record_save', array( $lite, 'store_form_record' ) ) );
		$this->assertNotFalse( has_action( 'otter_form_after_submit', array( $lite, 'record_delivery_status' ) ) );
		$this->assertNotFalse( has_action( 'otter_form_issues_handler', array( $lite, 'record_delivery_status' ) ) );
	}
}
