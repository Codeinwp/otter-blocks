<?php
/**
 * Class for Form Settings.
 *
 * @package ThemeIsle
 */

namespace ThemeIsle\GutenbergBlocks\Integration;

use ThemeIsle\GutenbergBlocks\Pro;

/**
 * Form settings
 *
 * The shapes follow the REST schema of the `themeisle_blocks_form_emails` option
 * (see Options_Settings::register_settings()). Extra keys can occur.
 *
 * @phpstan-type IntegrationSettings array{provider?: string, apiKey?: string, listId?: string, action?: string, ...<string, mixed>}
 * @phpstan-type AutoresponderSettings array{subject?: string, body?: string, ...<string, mixed>}
 * @phpstan-type FormOptions array{
 *     form?: string,
 *     email?: string,
 *     hasCaptcha?: bool|int|float|string,
 *     captchaProvider?: string,
 *     fromName?: string,
 *     fromEmail?: string,
 *     redirectLink?: string,
 *     emailSubject?: string,
 *     submitMessage?: string,
 *     errorMessage?: string,
 *     cc?: string,
 *     bcc?: string,
 *     replyTo?: string,
 *     autoresponder?: AutoresponderSettings,
 *     aiAutoresponder?: array{enabled?: bool, prompt?: string, ...<string, mixed>},
 *     integration?: IntegrationSettings,
 *     submissionsSaveLocation?: string,
 *     emailNotification?: bool|int|float|string,
 *     webhookId?: string,
 *     requiredFields?: array<array-key, string>,
 *     ...<string, mixed>
 * }
 * @phpstan-type SubmitData array{redirectLink: string, submitMessage: string|null, displayError: string}
 *
 * @since 2.0.3
 */
class Form_Settings_Data {

	/**
	 * The name of the provider.
	 *
	 * @var string|null
	 */
	private $provider;

	/**
	 * The API Key.
	 *
	 * @var string|null
	 */
	private $api_key;

	/**
	 * The contact list ID.
	 *
	 * @var string|null
	 */
	private $list_id;

	/**
	 * The name of the action.
	 *
	 * @var string|null
	 */
	private $action;

	/**
	 * The form has reCaptcha.
	 *
	 * @var bool|int|float|string
	 */
	private $has_captcha = false;

	/**
	 * Captcha provider. Null until the form options are saved with one,
	 * so legacy forms can be told apart from forms saved as reCaptcha.
	 *
	 * @var string|null
	 */
	private $captcha_provider = null;

	/**
	 * The metadata.
	 *
	 * @var array
	 * @phpstan-var FormOptions
	 */
	private $meta = array();

	/**
	 * The redirect link.
	 *
	 * @var string
	 */
	private $redirect_link = '';

	/**
	 * The subject of the email.
	 *
	 * @var string|null
	 */
	private $email_subject;

	/**
	 * The message when submit is successful.
	 *
	 * @var string|null
	 */
	private $submit_message;

	/**
	 * The message when the email can not be send.
	 *
	 * @var string
	 */
	private $error_message = '';

	/**
	 * The name of the sender.
	 *
	 * @var string|null
	 */
	private $from_name;

	/**
	 * The email of the sender.
	 *
	 * @var string|null
	 */
	private $from_email;

	/**
	 * The CC recipients.
	 *
	 * @var string
	 */
	private $cc = '';

	/**
	 * The BCC recipients.
	 *
	 * @var string
	 */
	private $bcc = '';

	/**
	 * The Reply-To email address.
	 *
	 * @var string
	 */
	private $reply_to = '';

	/**
	 * The autoresponder data.
	 *
	 * @var array
	 * @phpstan-var AutoresponderSettings
	 */
	private $autoresponder = array();

	/**
	 * The AI autoresponder data.
	 *
	 * @var array{enabled?: bool, prompt?: string}
	 */
	private $ai_autoresponder = array();

	/**
	 * The location where the submissions are saved.
	 *
	 * Legacy setting: submissions are now always saved to the database. Kept populated for
	 * older Otter Pro builds that still read it; superseded by $email_notification.
	 *
	 * @var string
	 */
	private $submissions_save_location = '';

	/**
	 * Whether to send the owner an email notification for each submission.
	 *
	 * Replaces the save-location selector: database save is always on, only the email
	 * notification is configurable.
	 *
	 * @var bool
	 */
	private $email_notification = true;

	/**
	 * The webhook ID.
	 *
	 * @var string
	 */
	private $webhook_id = '';

	/**
	 * The required fields.
	 *
	 * @var array<array-key, string>
	 */
	private $required_fields = array();

	/**
	 * The default constructor.
	 *
	 * @param array<string, mixed> $integration_data The integration data.
	 */
	public function __construct( $integration_data ) {

		$this->extract_integration_data( $integration_data );
		if ( isset( $integration_data['hasCaptcha'] ) ) {
			$this->set_captcha( $integration_data['hasCaptcha'] );
		}

		if ( isset( $integration_data['captchaProvider'] ) ) {
			$this->set_captcha_provider( $integration_data['captchaProvider'] );
		}

		$this->set_meta( $integration_data );
	}

	/**
	 * Extract the settings from 3rd party integration.
	 *
	 * @param array $integration_data The integration data.
	 * @phpstan-param IntegrationSettings $integration_data
	 * @return void
	 * @since 2.0.3
	 */
	public function extract_integration_data( $integration_data ) {
		if ( isset( $integration_data['apiKey'] ) ) {
			$this->set_api_key( $integration_data['apiKey'] );
		}

		if ( isset( $integration_data['listId'] ) ) {
			$this->set_list_id( $integration_data['listId'] );
		}

		if ( isset( $integration_data['provider'] ) ) {
			$this->set_provider( $integration_data['provider'] );
		}

		if ( isset( $integration_data['action'] ) ) {
			$this->set_action( $integration_data['action'] );
		}

		if ( isset( $integration_data['listId'] ) ) {
			$this->set_list_id( $integration_data['listId'] );
		}
	}

	/**
	 * Check if it has the necessary data set.
	 *
	 * @return string The issues about the missing settings.
	 * @phpstan-return Form_Data_Response::ERROR_MISSING_PROVIDER|Form_Data_Response::ERROR_MISSING_API_KEY|Form_Data_Response::ERROR_MISSING_MAIL_LIST_ID|''
	 * @since 2.0.3
	 */
	public function check_data() {
		if ( ! $this->has_provider() ) {
			return Form_Data_Response::ERROR_MISSING_PROVIDER;
		}

		if ( ! $this->has_api_key() ) {
			return Form_Data_Response::ERROR_MISSING_API_KEY;
		}

		if ( ! $this->has_list_id() ) {
			return Form_Data_Response::ERROR_MISSING_MAIL_LIST_ID;
		}

		return '';
	}

	/**
	 * Resolve the settings key for a Form block, including forms not opened in the editor.
	 *
	 * @param array<string, mixed> $attributes Parsed block attributes.
	 * @phpstan-param array{optionName?: mixed, id?: mixed, ...} $attributes
	 * @return string
	 */
	public static function get_form_option_name( array $attributes ) {
		if ( isset( $attributes['optionName'] ) && is_string( $attributes['optionName'] ) && '' !== $attributes['optionName'] ) {
			return $attributes['optionName'];
		}

		return isset( $attributes['id'] ) && is_string( $attributes['id'] ) ? $attributes['id'] : '';
	}

	/**
	 * Get the 3rd party integration settings from WP options given the form option ID.
	 *
	 * @param string $form_option The ID of the form.
	 * @return Form_Settings_Data
	 * @since 2.0.3
	 */
	public static function get_form_setting_from_wordpress_options( $form_option ) {
		$option_name = sanitize_text_field( $form_option );
		$form_emails = get_option( 'themeisle_blocks_form_emails' );
		$integration = new Form_Settings_Data( array() );
		foreach ( $form_emails as $form ) {
			if ( isset( $form['form'] ) && $form['form'] === $option_name ) {

				if ( isset( $form['hasCaptcha'] ) ) {
					$integration->set_captcha( $form['hasCaptcha'] );
				}
				if ( isset( $form['captchaProvider'] ) ) {
					$integration->set_captcha_provider( $form['captchaProvider'] );
				}
				if ( isset( $form['redirectLink'] ) ) {
					$integration->set_redirect_link( $form['redirectLink'] );
				}
				if ( isset( $form['emailSubject'] ) ) {
					$integration->set_email_subject( $form['emailSubject'] );
				}
				if ( isset( $form['submitMessage'] ) ) {
					$integration->set_submit_message( $form['submitMessage'] );
				}
				if ( isset( $form['errorMessage'] ) ) {
					$integration->set_error_message( $form['errorMessage'] );
				}
				if ( isset( $form['fromName'] ) ) {
					$integration->set_from_name( $form['fromName'] );
				}
				if ( isset( $form['fromEmail'] ) ) {
					$integration->set_from_email( $form['fromEmail'] );
				}
				if ( isset( $form['cc'] ) ) {
					$integration->set_cc( $form['cc'] );
				}
				if ( isset( $form['bcc'] ) ) {
					$integration->set_bcc( $form['bcc'] );
				}
				if ( isset( $form['replyTo'] ) ) {
					$integration->set_reply_to( $form['replyTo'] );
				}
				if ( isset( $form['autoresponder'] ) && count( $form['autoresponder'] ) > 0 ) {
					$integration->set_autoresponder( $form['autoresponder'] );
				}
				if ( isset( $form['aiAutoresponder'] ) && is_array( $form['aiAutoresponder'] ) ) {
					$integration->set_ai_autoresponder( $form['aiAutoresponder'] );
				}
				if ( isset( $form['integration'] ) ) {
					$integration->extract_integration_data( $form['integration'] );
				}
				if ( isset( $form['submissionsSaveLocation'] ) ) {
					if ( '' === $form['submissionsSaveLocation'] && Pro::is_pro_active() ) {
						$integration->set_submissions_save_location( 'database-email' );
					} else {
						$integration->set_submissions_save_location( $form['submissionsSaveLocation'] );
					}
				} elseif ( Pro::is_pro_active() ) {
					$integration->set_submissions_save_location( 'database-email' );
				}

				/**
				 * Read-time migration of the legacy save-location setting: `email`,
				 * `database-email` and empty/missing (email was the de facto behavior) map to
				 * notification on, `database` maps to off. Legacy `database` only skipped the
				 * owner email when Pro was active (the old gate was
				 * `Pro::is_pro_active() && ! $can_send_email`), so without an active Pro
				 * license the email was always sent and we keep the notification on. The
				 * stored option is rewritten to the new `emailNotification` format when the
				 * form is next saved in the editor.
				 */
				if ( isset( $form['emailNotification'] ) ) {
					$integration->set_email_notification( filter_var( $form['emailNotification'], FILTER_VALIDATE_BOOLEAN ) );
				} elseif ( ! empty( $form['submissionsSaveLocation'] ) && Pro::is_pro_active() ) {
					$integration->set_email_notification( 'database' !== $form['submissionsSaveLocation'] );
				} else {
					$integration->set_email_notification( true );
				}
				$integration->set_meta( $form );
				if ( isset( $form['webhookId'] ) ) {
					$integration->set_webhook_id( $form['webhookId'] );
				}
				if ( isset( $form['requiredFields'] ) && is_array( $form['requiredFields'] ) ) {
					$integration->set_required_fields( $form['requiredFields'] );
				}
			}
		}
		return $integration;
	}

	/**
	 * Set the provider.
	 *
	 * @param string $provider The name of the provider.
	 * @return $this
	 * @since 2.0.3
	 */
	public function set_provider( $provider ) {
		$this->provider = $provider;
		return $this;
	}

	/**
	 * Set the API Key.
	 *
	 * @param string $api_key The API Key.
	 * @return $this
	 * @since 2.0.3
	 */
	public function set_api_key( $api_key ) {
		$this->api_key = $api_key;
		return $this;
	}

	/**
	 * Set the list id.
	 *
	 * @param string $list_id The contact list ID.
	 * @return $this
	 * @since 2.0.3
	 */
	public function set_list_id( $list_id ) {
		$this->list_id = $list_id;
		return $this;
	}

	/**
	 * Set the action.
	 *
	 * @param string $action The name of the action.
	 * @return $this
	 * @since 2.0.3
	 */
	public function set_action( $action ) {
		$this->action = $action;
		return $this;
	}

	/**
	 * Set the meta.
	 *
	 * @param array $meta The metadata.
	 * @phpstan-param FormOptions $meta
	 *
	 * @return $this
	 * @since 2.0.3
	 */
	public function set_meta( $meta ) {
		$this->meta = $meta;
		return $this;
	}

	/**
	 * Set if the form has captcha.
	 *
	 * @param bool|int|float|string $has_captcha The value of the flag.
	 * @return Form_Settings_Data
	 * @since 2.0.3
	 */
	public function set_captcha( $has_captcha ) {
		$this->has_captcha = $has_captcha;
		return $this;
	}

	/**
	 * Set captcha provider.
	 *
	 * @param mixed $provider Provider slug, as received from the form options payload.
	 * @return Form_Settings_Data
	 * @since 3.1.12
	 */
	public function set_captcha_provider( $provider ) {
		$provider = is_string( $provider ) ? sanitize_key( $provider ) : '';
		$allowed  = array( 'recaptcha', 'turnstile' );

		$this->captcha_provider = in_array( $provider, $allowed, true ) ? $provider : 'recaptcha';
		return $this;
	}

	/**
	 * Check if it has the API Key and the list id set.
	 *
	 * @return bool
	 * @since 2.0.3
	 */
	public function has_credentials() {
		return $this->has_api_key() && $this->has_list_id();
	}

	/**
	 * Check if it has the provider set.
	 *
	 * @return bool
	 * @phpstan-assert-if-true non-empty-string $this->get_provider()
	 * @since 2.0.3
	 */
	public function has_provider() {
		return isset( $this->provider ) && '' !== $this->provider;
	}

	/**
	 * Check if it has the API Key set.
	 *
	 * @return bool
	 * @phpstan-assert-if-true non-empty-string $this->get_api_key()
	 * @since 2.0.3
	 */
	public function has_api_key() {
		return isset( $this->api_key ) && '' !== $this->api_key;
	}

	/**
	 * Check if it has the list id set.
	 *
	 * @return bool
	 * @phpstan-assert-if-true non-empty-string $this->get_list_id()
	 * @since 2.0.3
	 */
	public function has_list_id() {
		return isset( $this->list_id ) && '' !== $this->list_id;
	}

	/**
	 * Check if it has the action set.
	 *
	 * @return bool
	 * @phpstan-assert-if-true non-empty-string $this->get_action()
	 * @since 2.0.3
	 */
	public function has_action() {
		return isset( $this->action ) && '' !== $this->action;
	}

	/**
	 * Check if it has the email_subject set.
	 *
	 * @return bool
	 * @phpstan-assert-if-true non-empty-string $this->get_email_subject()
	 * @since 2.0.3
	 */
	public function has_email_subject() {
		return isset( $this->email_subject ) && '' !== $this->email_subject;
	}

	/**
	 * Check if it has the submit_message set.
	 *
	 * @return bool
	 * @phpstan-assert-if-true non-empty-string $this->get_submit_message()
	 * @since 2.0.3
	 */
	public function has_submit_message() {
		return isset( $this->submit_message ) && '' !== $this->submit_message;
	}

	/**
	 * Check if it has the submit_message set.
	 *
	 * @return bool
	 * @phpstan-assert-if-true non-empty-string $this->get_from_name()
	 * @since 2.0.3
	 */
	public function has_from_name() {
		return isset( $this->from_name ) && '' !== $this->from_name;
	}

	/**
	 * Check if it has the from_email set.
	 *
	 * @return bool
	 * @phpstan-assert-if-true string $this->get_from_email()
	 * @since 2.0.3
	 */
	public function has_from_email() {
		return isset( $this->from_email ) && '' !== $this->from_email && filter_var( $this->from_email, FILTER_VALIDATE_EMAIL ) !== false;
	}

	/**
	 * Check if it has an autoresponder.
	 *
	 * @return bool
	 * @since 2.0.3
	 */
	public function has_autoresponder() {
		return count( $this->autoresponder ) > 0;
	}

	/**
	 * Set the redirect link.
	 *
	 * @param string $redirect_link The redirect link.
	 * @return Form_Settings_Data
	 * @since 2.0.3
	 */
	public function set_redirect_link( $redirect_link ) {
		$this->redirect_link = $redirect_link;
		return $this;
	}

	/**
	 * Set the email subject.
	 *
	 * @param string $email_subject The email subject.
	 * @return Form_Settings_Data
	 * @since 2.0.3
	 */
	public function set_email_subject( $email_subject ) {
		$this->email_subject = $email_subject;
		return $this;
	}

	/**
	 * Set the message on submit.
	 *
	 * @param string $submit_message The message.
	 * @return Form_Settings_Data
	 * @since 2.0.3
	 */
	public function set_submit_message( $submit_message ) {
		$this->submit_message = $submit_message;
		return $this;
	}

	/**
	 * Set the message when the email can not be send.
	 *
	 * @param string $error_message The message.
	 * @return Form_Settings_Data
	 * @since 2.1.7
	 */
	public function set_error_message( $error_message ) {
		$this->error_message = $error_message;
		return $this;
	}

	/**
	 * Get the provider.
	 *
	 * @return string|null
	 * @since 2.0.3
	 */
	public function get_provider() {
		return $this->provider;
	}

	/**
	 * Get the API Key.
	 *
	 * @return string|null
	 * @since 2.0.3
	 */
	public function get_api_key() {
		return $this->api_key;
	}

	/**
	 * Get the list ID.
	 *
	 * @return string|null
	 * @since 2.0.3
	 */
	public function get_list_id() {
		return $this->list_id;
	}

	/**
	 * Get the action.
	 *
	 * @return string|null
	 * @since 2.0.3
	 */
	public function get_action() {
		return $this->action;
	}

	/**
	 * Get the meta.
	 *
	 * @return array
	 * @phpstan-return FormOptions
	 * @since 2.0.3
	 */
	public function get_meta() {
		return $this->meta;
	}

	/**
	 * Get the captcha.
	 *
	 * @return bool|int|float|string
	 * @since 2.0.3
	 */
	public function form_has_captcha() {
		return $this->has_captcha;
	}

	/**
	 * Get captcha provider.
	 *
	 * @return string
	 * @since 3.1.12
	 */
	public function get_captcha_provider() {
		return null === $this->captcha_provider ? 'recaptcha' : $this->captcha_provider;
	}

	/**
	 * Check if a captcha provider was saved with the form options.
	 *
	 * @return bool
	 * @since 3.1.12
	 */
	public function has_captcha_provider() {
		return null !== $this->captcha_provider;
	}

	/**
	 * Get the redirect link.
	 *
	 * @return string
	 * @since 2.0.3
	 */
	public function get_redirect_link() {
		return $this->redirect_link;
	}

	/**
	 * Get the email subject.
	 *
	 * @return string|null
	 * @since 2.0.3
	 */
	public function get_email_subject() {
		return $this->email_subject;
	}

	/**
	 * Get the message for submit.
	 *
	 * @return string|null
	 * @since 2.0.3
	 */
	public function get_submit_message() {
		return $this->submit_message;
	}

	/**
	 * Get the message for submit.
	 *
	 * @return string
	 * @since 2.1.7
	 */
	public function get_error_message() {
		return $this->error_message;
	}

	/**
	 * Get the OnSuccess submit data: redirectLink, submitMessage.
	 *
	 * @return array
	 * @phpstan-return SubmitData
	 * @since 2.0.3
	 */
	public function get_submit_data() {
		return array(
			'redirectLink'  => $this->get_redirect_link(),
			'submitMessage' => $this->get_submit_message(),
			'displayError'  => $this->get_error_message(),
		);
	}

	/**
	 * Get the name of the sender.
	 *
	 * @return string|null
	 * @since 2.0.3
	 */
	public function get_from_name() {
		return $this->from_name;
	}

	/**
	 * Set the name of the sender.
	 *
	 * @param string $from_name The name of the sender.
	 *
	 * @return Form_Settings_Data
	 * @since 2.0.3
	 */
	public function set_from_name( $from_name ) {
		$this->from_name = $from_name;

		return $this;
	}

	/**
	 * Get the email of the sender.
	 *
	 * @return string|null
	 */
	public function get_from_email() {
		return $this->from_email;
	}

	/**
	 * Set the email of the sender.
	 *
	 * @param string $from_email The email of the sender.
	 * @return Form_Settings_Data
	 */
	public function set_from_email( $from_email ) {
		if ( filter_var( $from_email, FILTER_VALIDATE_EMAIL ) !== false ) {
			$this->from_email = $from_email;
		} else {
			$this->from_email = '';
		}
		return $this;
	}

	/**
	 * Get the email cc.
	 *
	 * @return string
	 */
	public function get_cc() {
		return $this->cc;
	}

	/**
	 * Set the email cc.
	 *
	 * @param string $cc The email cc.
	 * @return Form_Settings_Data
	 */
	public function set_cc( $cc ) {
		$this->cc = $cc;
		return $this;
	}

	/**
	 * Get the email bcc.
	 *
	 * @return string
	 */
	public function get_bcc() {
		return $this->bcc;
	}

	/**
	 * Set the email bcc.
	 *
	 * @param string $bcc The email bcc.
	 * @return Form_Settings_Data
	 */
	public function set_bcc( $bcc ) {
		$this->bcc = $bcc;
		return $this;
	}

	/**
	 * Get the Reply-To email address.
	 *
	 * @return string
	 */
	public function get_reply_to() {
		return $this->reply_to;
	}

	/**
	 * Check if it has a Reply-To email address.
	 *
	 * @return boolean
	 */
	public function has_reply_to() {
		return ! empty( $this->reply_to );
	}

	/**
	 * Set the Reply-To email address.
	 *
	 * @param string $reply_to The Reply-To email address.
	 * @return Form_Settings_Data
	 */
	public function set_reply_to( $reply_to ) {
		if ( filter_var( $reply_to, FILTER_VALIDATE_EMAIL ) !== false ) {
			$this->reply_to = $reply_to;
		} else {
			$this->reply_to = '';
		}
		return $this;
	}

	/**
	 * Get the autoresponder.
	 *
	 * @return array
	 * @phpstan-return AutoresponderSettings
	 */
	public function get_autoresponder() {
		return $this->autoresponder;
	}

	/**
	 * Get the webhook id.
	 *
	 * @return string
	 */
	public function get_webhook_id() {
		return $this->webhook_id;
	}

	/**
	 * Set the autoresponder.
	 *
	 * @param array $autoresponder The email bcc.
	 * @phpstan-param AutoresponderSettings $autoresponder
	 * @return Form_Settings_Data
	 */
	public function set_autoresponder( $autoresponder ) {
		$this->autoresponder = $autoresponder;
		return $this;
	}

	/**
	 * Check if the AI autoresponder is enabled and has a prompt.
	 *
	 * @return bool
	 */
	public function has_ai_autoresponder() {
		return ! empty( $this->ai_autoresponder['enabled'] ) && ! empty( $this->ai_autoresponder['prompt'] );
	}

	/**
	 * Get the AI autoresponder data.
	 *
	 * @return array{enabled: bool, prompt: string}
	 */
	public function get_ai_autoresponder() {
		return array(
			'enabled' => ! empty( $this->ai_autoresponder['enabled'] ),
			'prompt'  => isset( $this->ai_autoresponder['prompt'] ) ? (string) $this->ai_autoresponder['prompt'] : '',
		);
	}

	/**
	 * Set the AI autoresponder data.
	 *
	 * @param mixed $ai_autoresponder The AI autoresponder data (normalized to enabled/prompt).
	 * @return Form_Settings_Data
	 */
	public function set_ai_autoresponder( $ai_autoresponder ) {
		$ai_autoresponder = is_array( $ai_autoresponder ) ? $ai_autoresponder : array();

		$this->ai_autoresponder = array(
			'enabled' => ! empty( $ai_autoresponder['enabled'] ),
			'prompt'  => isset( $ai_autoresponder['prompt'] ) ? (string) $ai_autoresponder['prompt'] : '',
		);

		return $this;
	}

	/**
	 *
	 * Get the submissions save location.
	 *
	 * @return string
	 */
	public function get_submissions_save_location() {
		return $this->submissions_save_location;
	}

	/**
	 * Set the submissions save location.
	 *
	 * @param string $submissions_save_location The submissions save location.
	 * @return $this
	 */
	public function set_submissions_save_location( $submissions_save_location ) {
		$this->submissions_save_location = $submissions_save_location;
		return $this;
	}

	/**
	 * Check if the owner email notification is enabled.
	 *
	 * @return bool
	 */
	public function has_email_notification() {
		return $this->email_notification;
	}

	/**
	 * Set whether the owner email notification is enabled.
	 *
	 * @param bool $email_notification Whether the notification is enabled.
	 * @return $this
	 */
	public function set_email_notification( $email_notification ) {
		$this->email_notification = (bool) $email_notification;
		return $this;
	}

	/**
	 * Set the webhook ID.
	 *
	 * @param string $webhook_id The webhook ID.
	 * @return $this
	 */
	private function set_webhook_id( $webhook_id ) {
		if ( ! empty( $webhook_id ) ) {
			$this->webhook_id = $webhook_id;
		}
		return $this;
	}

	/**
	 * Set the required fields.
	 *
	 * @param array<array-key, string> $required_fields The required fields.
	 * @return $this
	 */
	public function set_required_fields( $required_fields ) {

		$this->required_fields = $required_fields;
		return $this;
	}

	/**
	 * Get the required fields.
	 *
	 * @return array<array-key, string>
	 */
	public function get_required_fields() {
		return $this->required_fields;
	}

	/**
	 * Check if the form has required fields.
	 *
	 * @return bool
	 */
	public function has_required_fields() {
		return ! empty( $this->required_fields );
	}
}
