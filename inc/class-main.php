<?php
/**
 * Loader.
 *
 * @package ThemeIsle
 */

namespace ThemeIsle\GutenbergBlocks;

use enshrined\svgSanitize\Sanitizer;
use ThemeIsle\GutenbergBlocks\Plugins\LimitedOffers;
use ThemeIsle\GutenbergBlocks\Server\Dashboard_Server;

/**
 * Class Main
 */
class Main {
	/**
	 * Kses context for Otter block markup.
	 *
	 * @var string
	 */
	const KSES_CONTEXT = 'otter-blocks';

	/**
	 * Singleton.
	 *
	 * @var Main|null Class object.
	 */
	protected static $instance = null;

	/**
	 * Method to define hooks needed.
	 *
	 * @since   1.0.0
	 * @access  public
	 * @return  void
	 */
	public function init() {
		if ( ! defined( 'THEMEISLE_BLOCKS_VERSION' ) ) {
			define( 'THEMEISLE_BLOCKS_VERSION', '1.7.0' );
		}

		add_action( 'init', array( $this, 'autoload_classes' ), 9 );
		add_filter( 'script_loader_tag', array( $this, 'filter_script_loader_tag' ), 10, 2 );
		add_filter( 'safe_style_css', array( $this, 'used_css_properties' ), 99 );
		add_filter( 'wp_kses_allowed_html', array( $this, 'used_html_properties' ), 10, 2 );
		add_filter( 'widget_update_callback', array( $this, 'filter_block_widget_content' ), 10, 4 );
		add_filter( 'widget_customizer_setting_args', array( $this, 'filter_block_widget_customizer_args' ), 10, 2 );
		add_action( 'init', array( $this, 'after_update_migration' ) );

		if ( ! function_exists( 'is_wpcom_vip' ) ) {
			add_filter( 'upload_mimes', array( $this, 'allow_meme_types' ), PHP_INT_MAX ); // phpcs:ignore WordPressVIPMinimum.Hooks.RestrictedHooks.upload_mimes
			add_filter( 'wp_handle_upload_prefilter', array( $this, 'check_svg_and_sanitize' ) );
			add_filter( 'wp_handle_sideload_prefilter', array( $this, 'check_svg_and_sanitize' ) );
			add_filter( 'wp_check_filetype_and_ext', array( $this, 'fix_mime_type_json_svg' ), 75, 3 );
			add_filter( 'wp_generate_attachment_metadata', array( $this, 'generate_svg_attachment_metadata' ), PHP_INT_MAX, 2 );
		}

		add_filter( 'otter_blocks_about_us_metadata', array( $this, 'about_page' ) );
		add_filter( 'otter_blocks_ai_connect_metadata', array( $this, 'ai_connect_metadata' ) );
		add_filter( 'themeisle_sdk_blackfriday_data', array( $this, 'add_black_friday_data' ) );

		add_action( 'parse_query', array( $this, 'pagination_support' ) );
		add_filter( 'rest_post_collection_params', array( $this, 'add_random_orderby_param' ) );
	}

	/**
	 * Autoload classes for each block.
	 *
	 * @since   1.0.0
	 * @access  public
	 * @return  void
	 */
	public function autoload_classes() {
		load_plugin_textdomain( 'otter-blocks', false, basename( OTTER_BLOCKS_PATH ) . '/languages' );

		$classnames = array(
			'\ThemeIsle\GutenbergBlocks\Registration',
			'\ThemeIsle\GutenbergBlocks\Patterns',
			'\ThemeIsle\GutenbergBlocks\Pro',
			'\ThemeIsle\GutenbergBlocks\Blocks_Export_Import',
			'\ThemeIsle\GutenbergBlocks\CSS\Block_Frontend',
			'\ThemeIsle\GutenbergBlocks\CSS\CSS_Handler',
			'\ThemeIsle\GutenbergBlocks\Plugins\Block_Conditions',
			'\ThemeIsle\GutenbergBlocks\Plugins\Dashboard',
			'\ThemeIsle\GutenbergBlocks\Plugins\Dynamic_Content',
			'\ThemeIsle\GutenbergBlocks\Plugins\FSE_Onboarding',
			'\ThemeIsle\GutenbergBlocks\Plugins\Form_Submissions',
			'\ThemeIsle\GutenbergBlocks\Plugins\Options_Settings',
			'\ThemeIsle\GutenbergBlocks\Plugins\Stripe_API',
			'\ThemeIsle\GutenbergBlocks\Render\Masonry_Variant',
			'\ThemeIsle\GutenbergBlocks\Server\Dashboard_Server',
			'\ThemeIsle\GutenbergBlocks\Server\Dynamic_Content_Server',
			'\ThemeIsle\GutenbergBlocks\Server\Stripe_Server',
			'\ThemeIsle\GutenbergBlocks\Server\FSE_Onboarding_Server',
			'\ThemeIsle\GutenbergBlocks\Integration\Form_Providers',
			'\ThemeIsle\GutenbergBlocks\Integration\Form_Email',
			'\ThemeIsle\GutenbergBlocks\Server\Form_Server',
			'\ThemeIsle\GutenbergBlocks\Server\Prompt_Server',
			'\ThemeIsle\GutenbergBlocks\Plugins\Template_Cloud',
			'\ThemeIsle\GutenbergBlocks\Server\Template_Cloud_Server',
			'\ThemeIsle\GutenbergBlocks\Plugins\Atomic_Wind_Blocks',
			'\ThemeIsle\GutenbergBlocks\Plugins\Abilities',
		);

		$classnames = apply_filters( 'otter_blocks_autoloader', $classnames );

		foreach ( $classnames as $classname ) {
			Loader::boot( $classname );
		}

		if ( get_option( 'themeisle_blocks_settings_css_module', true ) ) {
			Loader::boot_singleton( '\ThemeIsle\GutenbergBlocks\Blocks_CSS' );
		}

		if ( get_option( 'themeisle_blocks_settings_blocks_animation', true ) ) {
			Loader::boot_singleton( '\ThemeIsle\GutenbergBlocks\Blocks_Animation' );
		}
	}

	/**
	 * Get global defaults.
	 *
	 * The defaults are the value the theme gave to add_theme_support( 'otter_global_defaults' ):
	 * default block attributes keyed by block name.
	 *
	 * @since   1.4.0
	 * @access  public
	 * @return  array<string, BlockAttributes>|false
	 */
	public static function get_global_defaults() {
		$defaults = get_theme_support( 'otter_global_defaults' );
		if ( ! is_array( $defaults ) ) {
			return false;
		}

		return current( $defaults );
	}

	/**
	 * Adds async/defer attributes to enqueued / registered scripts.
	 *
	 * If #12009 lands in WordPress, this function can no-op since it would be handled in core.
	 *
	 * @link https://core.trac.wordpress.org/ticket/12009
	 *
	 * @param string $tag The script tag.
	 * @param string $handle The script handle.
	 *
	 * @return string Script HTML string.
	 */
	public function filter_script_loader_tag( $tag, $handle ) {
		foreach ( array( 'async', 'defer' ) as $attr ) {
			if ( ! wp_scripts()->get_data( $handle, $attr ) ) {
				continue;
			}
			// Prevent adding attribute when already added in #12009.
			if ( ! preg_match( ":\s$attr(=|>|\s):", $tag ) ) {
				$tag = preg_replace( ':(?=></script>):', " $attr", $tag, 1 );
			}
			// Only allow async or defer, not both.
			break;
		}

		return $tag;
	}

	/**
	 * Used CSS properties
	 *
	 * @param string[] $attr Array to check.
	 *
	 * @return string[]
	 * @since   2.0.0
	 * @access  public
	 */
	public function used_css_properties( $attr ) {
		$props = array(
			'background-attachment',
			'background-position',
			'background-repeat',
			'background-size',
			'border-radius',
			'border-top-left-radius',
			'border-top-right-radius',
			'border-bottom-right-radius',
			'border-bottom-left-radius',
			'box-shadow',
			'display',
			'justify-content',
			'mix-blend-mode',
			'opacity',
			'text-shadow',
			'text-transform',
			'transform',
		);
		// Return $props if $attr is not an array, addressing a specific edge case.
		if ( ! is_array( $attr ) ) {
			return $props;
		}

		$list = array_merge( $props, $attr );

		return $list;
	}

	/**
	 * Used HTML properties
	 *
	 * Otter's block tags are added to the 'post' context only while post content is saved,
	 * so render-time 'post' calls (captions, comments, third-party output) keep core's list.
	 *
	 * @param array<string, array<string, mixed>> $tags Allowed HTML tags.
	 * @param string                              $context Context.
	 *
	 * @return array<string, array<string, mixed>>
	 * @since   2.0.11
	 * @access  public
	 */
	public function used_html_properties( $tags, $context ) {
		if ( self::KSES_CONTEXT === $context ) {
			return self::add_block_tags( wp_kses_allowed_html( 'post' ) );
		}

		if ( 'post' !== $context ) {
			return $tags;
		}

		$global_attributes = self::get_global_attributes();

		if ( ! isset( $tags['o-dynamic'] ) ) {
			$tags['o-dynamic'] = $global_attributes;
		}

		if ( ! isset( $tags['o-dynamic-link'] ) ) {
			$tags['o-dynamic-link'] = $global_attributes;
		}

		if ( doing_filter( 'content_save_pre' ) || doing_filter( 'content_filtered_save_pre' ) ) {
			$tags = self::add_block_tags( $tags );
		}

		return $tags;
	}

	/**
	 * Filter rendered Otter block markup.
	 *
	 * Allows Otter's block tags and the Lottie players, whose sources become absolute http(s) URLs or are removed.
	 *
	 * @param string $content Rendered markup.
	 *
	 * @return string
	 */
	public static function kses_blocks( $content ) {
		$player = array_merge(
			array(
				'autoplay'   => true,
				'hover'      => true,
				'loop'       => true,
				'count'      => true,
				'speed'      => true,
				'direction'  => true,
				'trigger'    => true,
				'mode'       => true,
				'background' => true,
				'src'        => true,
				'width'      => true,
				'light'      => true,
			),
			self::get_global_attributes()
		);

		$allowed_html = wp_kses_allowed_html( self::KSES_CONTEXT );

		$allowed_html['lottie-player']    = $player;
		$allowed_html['dotlottie-player'] = $player;

		$processor = new \WP_HTML_Tag_Processor( wp_kses( $content, $allowed_html ) );

		while ( $processor->next_tag() ) {
			if ( ! in_array( $processor->get_tag(), array( 'LOTTIE-PLAYER', 'DOTLOTTIE-PLAYER' ), true ) ) {
				continue;
			}

			foreach ( array( 'src', 'data-src' ) as $name ) {
				$value = $processor->get_attribute( $name );

				if ( null === $value ) {
					continue;
				}

				$url = is_string( $value ) ? Render\Lottie_Block::resolve_url( $value ) : '';

				if ( '' === $url ) {
					$processor->remove_attribute( $name );
				} else {
					$processor->set_attribute( $name, $url );
				}
			}
		}

		return $processor->get_updated_html();
	}

	/**
	 * Keep Otter's block tags in block widgets saved by users without unfiltered_html.
	 *
	 * Core runs wp_kses_post() on that content, outside the post save path.
	 *
	 * @param array<string, mixed>|false $instance     Widget settings after update().
	 * @param array<string, mixed>       $new_instance Submitted settings.
	 * @param array<string, mixed>       $old_instance Previous settings.
	 * @param \WP_Widget                 $widget       Widget being saved.
	 *
	 * @return array<string, mixed>|false
	 */
	public function filter_block_widget_content( $instance, $new_instance, $old_instance, $widget ) {
		if ( ! is_array( $instance ) || ! $widget instanceof \WP_Widget_Block || current_user_can( 'unfiltered_html' ) || ! isset( $new_instance['content'] ) || ! is_string( $new_instance['content'] ) ) {
			return $instance;
		}

		$instance['content'] = wp_kses( $new_instance['content'], self::KSES_CONTEXT );

		return $instance;
	}

	/**
	 * Keep Otter's block tags in block widgets saved through the Customizer by users without unfiltered_html.
	 *
	 * The Customizer runs wp_kses_post() on that content without calling the widget's update().
	 *
	 * @param array<string, mixed> $args Customizer setting arguments.
	 * @param string               $id   Widget setting ID.
	 *
	 * @return array<string, mixed>
	 */
	public function filter_block_widget_customizer_args( $args, $id ) {
		if ( 0 !== strpos( $id, 'widget_block[' ) || ! isset( $args['sanitize_callback'] ) || ! is_callable( $args['sanitize_callback'] ) ) {
			return $args;
		}

		$sanitize = $args['sanitize_callback'];

		$args['sanitize_callback'] = function ( $value ) use ( $sanitize ) {
			$instance = call_user_func( $sanitize, $value );

			if ( ! is_array( $instance ) || current_user_can( 'unfiltered_html' ) || ! wp_use_widgets_block_editor() || ! isset( $value['raw_instance']['content'] ) || ! is_string( $value['raw_instance']['content'] ) ) {
				return $instance;
			}

			$instance['content'] = wp_kses( $value['raw_instance']['content'], self::KSES_CONTEXT );

			return $instance;
		};

		return $args;
	}

	/**
	 * Attributes allowed on every tag Otter adds.
	 *
	 * @return array<string, true>
	 */
	private static function get_global_attributes() {
		return array(
			'aria-describedby' => true,
			'aria-details'     => true,
			'aria-label'       => true,
			'aria-labelledby'  => true,
			'aria-hidden'      => true,
			'class'            => true,
			'data-*'           => true,
			'dir'              => true,
			'id'               => true,
			'lang'             => true,
			'style'            => true,
			'title'            => true,
			'role'             => true,
			'xml:lang'         => true,
		);
	}

	/**
	 * Add the tags Otter's saved block markup uses (Form fields and SVG icons).
	 *
	 * @param array<string, array<string, mixed>> $tags Allowed HTML tags.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function add_block_tags( $tags ) {
		$global_attributes = self::get_global_attributes();

		if ( isset( $tags['div'] ) ) {
			$tags['div']['name'] = true;
		}

		if ( isset( $tags['form'] ) ) {
			$tags['form']['class'] = true;
		} else {
			$tags['form'] = array(
				'class' => true,
			);
		}

		if ( ! isset( $tags['svg'] ) ) {
			$tags['svg'] = array_merge(
				array(
					'xmlns'   => true,
					'width'   => true,
					'height'  => true,
					'viewbox' => true,
				),
				$global_attributes
			);
		}

		if ( ! isset( $tags['g'] ) ) {
			$tags['g'] = array( 'fill' => true );
		}

		if ( ! isset( $tags['title'] ) ) {
			$tags['title'] = array( 'title' => true );
		}

		if ( ! isset( $tags['path'] ) ) {
			$tags['path'] = array(
				'd'    => true,
				'fill' => true,
			);
		}

		if ( ! isset( $tags['input'] ) ) {
			$tags['input'] = array();
		}

		$tags['input'] = array_merge(
			$tags['input'],
			array(
				'type'        => true,
				'name'        => true,
				'required'    => true,
				'placeholder' => true,
			),
			$global_attributes
		);

		if ( ! isset( $tags['textarea'] ) ) {
			$tags['textarea'] = array();
		}

		$tags['textarea'] = array_merge(
			$tags['textarea'],
			array(
				'name'        => true,
				'required'    => true,
				'placeholder' => true,
				'rows'        => true,
			),
			$global_attributes
		);

		return $tags;
	}

	/**
	 * Allow JSON uploads
	 *
	 * @param array<string, string> $mimes Supported mimes.
	 *
	 * @return array<string, string>
	 * @since  1.5.7
	 * @access public
	 */
	public function allow_meme_types( $mimes ) {
		if ( ! isset( $mimes['json'] ) ) {
			$mimes['json'] = 'application/json';
		}

		if ( ! isset( $mimes['lottie'] ) ) {
			$mimes['lottie'] = 'application/zip';
		}

		if ( ! isset( $mimes['svg'] ) ) {
			$mimes['svg'] = 'image/svg+xml';
		}

		if ( ! isset( $mimes['svgz'] ) ) {
			$mimes['svgz'] = 'image/svg+xml';
		}

		return $mimes;
	}

	/**
	 * Check if the file is an SVG, if so handle appropriately
	 *
	 * Used for `wp_handle_upload_prefilter` and `wp_handle_sideload_prefilter`. A sideloaded file can
	 * miss keys, and a prefilter can set `error` to a message.
	 *
	 * @param array $file An array of data for a single file.
	 *
	 * @return array
	 *
	 * @phpstan-param array{name?: string, type?: string, tmp_name?: string, size?: int, error?: int|string, ...<string, mixed>} $file
	 * @phpstan-return array{name?: string, type?: string, tmp_name?: string, size?: int, error?: int|string, ...<string, mixed>}
	 */
	public function check_svg_and_sanitize( $file ) {
		// Ensure we have a proper file path before processing.
		if ( ! isset( $file['tmp_name'] ) ) {
			return $file;
		}

		$file_name   = isset( $file['name'] ) ? $file['name'] : '';
		$wp_filetype = wp_check_filetype_and_ext( $file['tmp_name'], $file_name );
		$type        = ! empty( $wp_filetype['type'] ) ? $wp_filetype['type'] : '';

		if ( 'image/svg+xml' === $type ) {
			if ( ! current_user_can( 'upload_files' ) ) {
				$file['error'] = __(
					'Sorry, you are not allowed to upload files.',
					'otter-blocks'
				);

				return $file;
			}

			if ( ! $this->sanitize_svg( $file['tmp_name'] ) ) {
				$file['error'] = __(
					"Sorry, this file couldn't be sanitized so for security reasons wasn't uploaded",
					'otter-blocks'
				);
			}

			$path_info     = pathinfo( $file['name'] );
			$unique_suffix = '-' . substr( md5( uniqid() ), 0, 6 );
			$file['name']  = $path_info['filename'] . $unique_suffix . '.' . $path_info['extension'];
		}

		return $file;
	}

	/**
	 * Sanitize the SVG
	 *
	 * @param string $file Temp file path.
	 *
	 * @return bool|int
	 */
	protected function sanitize_svg( $file ) {
		// We can ignore the phpcs warning here as we're reading and writing to the Temp file.
		$dirty = file_get_contents( $file ); // phpcs:ignore

		// Is the SVG gzipped? If so we try and decode the string.
		$is_zipped = $this->is_gzipped( $dirty );
		if ( $is_zipped && ( ! function_exists( 'gzdecode' ) || ! function_exists( 'gzencode' ) ) ) {
			return false;
		}

		if ( $is_zipped ) {
			$dirty = gzdecode( $dirty );

			// If decoding fails, bail as we're not secure.
			if ( false === $dirty ) {
				return false;
			}
		}

		$sanitizer = new Sanitizer();
		$clean     = $sanitizer->sanitize( $dirty );

		if ( false === $clean ) {
			return false;
		}

		// If we were gzipped, we need to re-zip.
		if ( $is_zipped ) {
			$clean = gzencode( $clean );
		}

		// We can ignore the phpcs warning here as we're reading and writing to the Temp file.
		file_put_contents( $file, $clean ); // phpcs:ignore

		return true;
	}

	/**
	 * Check if the contents are gzipped
	 *
	 * @see http://www.gzip.org/zlib/rfc-gzip.html#member-format
	 *
	 * @param string $contents Content to check.
	 *
	 * @return bool
	 */
	protected function is_gzipped( $contents ) {
		// phpcs:disable Generic.Strings.UnnecessaryStringConcat.Found
		if ( function_exists( 'mb_strpos' ) ) {
			return 0 === mb_strpos( $contents, "\x1f" . "\x8b" . "\x08" );
		} else {
			return 0 === strpos( $contents, "\x1f" . "\x8b" . "\x08" );
		}
		// phpcs:enable
	}

	/**
	 * Allow JSON uploads
	 *
	 * @param array  $data File data.
	 * @param string $file File object.
	 * @param string $filename File name.
	 *
	 * @return array
	 * @since  1.5.7
	 * @access public
	 *
	 * @phpstan-param array{ext: string|false, type: string|false, proper_filename: string|false} $data
	 * @phpstan-return array{ext: string|false, type: string|false, proper_filename: string|false}
	 */
	public function fix_mime_type_json_svg( $data, $file, $filename ) {
		$ext = isset( $data['ext'] ) ? $data['ext'] : '';
		if ( 1 > strlen( $ext ) ) {
			$exploded = explode( '.', $filename );
			$ext      = strtolower( end( $exploded ) );
		}
		if ( 'json' === $ext ) {
			$data['type'] = 'application/json';
			$data['ext']  = 'json';
		}
		if ( 'svg' === $ext ) {
			$data['type'] = 'image/svg+xml';
			$data['ext']  = 'svg';
		}
		return $data;
	}

	/**
	 * Generate SVG attachment metadata if no other plugins does it.
	 *
	 * @param array   $metadata The metadata for and attachment.
	 * @param numeric $attachment_id The attachment ID.
	 * @return array
	 *
	 * @phpstan-param array{width?: int, height?: int, file?: string, ...<string, mixed>} $metadata
	 * @phpstan-return array{width?: int, height?: int, file?: string, ...<string, mixed>}
	 */
	public function generate_svg_attachment_metadata( $metadata, $attachment_id ) {

		if ( 'image/svg+xml' !== get_post_mime_type( $attachment_id ) ) {
			return $metadata;
		}

		if ( isset( $metadata['width'], $metadata['height'] ) ) {
			return $metadata;
		}

		$svg_path = get_attached_file( $attachment_id );

		if ( empty( $svg_path ) || ! file_exists( $svg_path ) || ! is_readable( $svg_path ) ) {
			return $metadata;
		}

		$filename = basename( $svg_path );

		// Keep malformed SVG errors internal instead of emitting PHP warnings.
		$previous_state = libxml_use_internal_errors( true );
		$svg            = simplexml_load_file( $svg_path );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous_state );

		if ( false === $svg ) {
			return $metadata;
		}

		$attributes = $svg->attributes();

		if ( ! isset( $attributes->width, $attributes->height ) ) {
			return $metadata;
		}

		// Update metadata with SVG dimensions.
		$metadata['width']  = intval( (string) $attributes->width );
		$metadata['height'] = intval( (string) $attributes->height );
		$metadata['file']   = $filename;

		return $metadata;
	}

	/**
	 * Disable canonical redirect to make Posts pagination feature work.
	 *
	 * @param \WP_Query $request The query object.
	 * @return void
	 */
	public function pagination_support( $request ) {
		if (
			true === $request->is_singular &&
			-1 === $request->current_post &&
			true === $request->is_paged &&
			(
				! empty( $request->query_vars['page'] ) ||
				! empty( $request->query_vars['paged'] )
			)
		) {
			add_filter( 'redirect_canonical', '__return_false' );
		}
	}


	/**
	 * After Update Migration
	 *
	 * @since  2.0.9
	 * @access public
	 * @return bool
	 */
	public function after_update_migration() {
		$db_version = get_option( 'themeisle_blocks_db_version', 0 );

		if ( version_compare( $db_version, OTTER_BLOCKS_VERSION, '<' ) ) {
			Dashboard_Server::regenerate_styles();
			do_action( 'otter_blocks_plugin_update' );
		}

		return update_option( 'themeisle_blocks_db_version', OTTER_BLOCKS_VERSION );
	}

	/**
	 * About page SDK
	 *
	 * @return array{location: string, logo: string, has_upgrade_menu: bool, upgrade_link: string, upgrade_text: string}
	 * @since  2.3.1
	 * @access public
	 */
	public function about_page() {
		return array(
			'location'         => 'otter',
			'logo'             => esc_url_raw( OTTER_BLOCKS_URL . 'assets/images/logo-alt.png' ),
			'has_upgrade_menu' => ! DEFINED( 'OTTER_PRO_VERSION' ),
			'upgrade_link'     => tsdk_translate_link( tsdk_utmify( Pro::get_url(), 'editor', Pro::get_reference() ) ),
			'upgrade_text'     => __( 'Get Otter Pro', 'otter-blocks' ),
		);
	}

	/**
	 * Opt in to the SDK AI Connect module.
	 *
	 * @return array<string, mixed>
	 */
	public function ai_connect_metadata() {
		return array(
			'name'           => 'Otter Blocks',
			'notice_cases'   => array(
				__( 'review your form submissions', 'otter-blocks' ),
				__( 'change where a form sends its emails', 'otter-blocks' ),
				__( 'find every form on your site', 'otter-blocks' ),
			),
			'prompts'        => array(
				__( 'Summarize this week\'s Otter Blocks form submissions and list the ones that need a reply.', 'otter-blocks' ),
				__( 'Send the submissions of my Contact form to sales@example.com with the subject "New website enquiry".', 'otter-blocks' ),
				__( 'Which of my forms have no recipient email? Point them all to hello@example.com.', 'otter-blocks' ),
			),
			'ability_prefix' => 'otter',
		);
	}

	/**
	 * Set Black Friday data.
	 *
	 * @param array<string, array<string, mixed>> $configs The configuration array for the loaded products.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function add_black_friday_data( $configs ) {
		// An earlier filter may drop the default entry, or empty the list to opt out of the sale.
		if ( empty( $configs['default'] ) ) {
			return $configs;
		}

		$config = $configs['default'];

		$message   = __( 'Advanced blocks, custom CSS, WooCommerce integration. Everything you need to build better pages, without code. Exclusively for existing Otter users.', 'otter-blocks' );
		$cta_label = __( 'Get Otter Pro', 'otter-blocks' );

		$plan    = apply_filters( 'product_otter_license_plan', 0 );
		$license = apply_filters( 'product_otter_license_key', false );
		$status  = apply_filters( 'product_otter_license_status', false );

		$is_pro           = 'valid' === $status;
		$is_expired       = in_array( $status, array( 'expired', 'active_expired', 'active-expired' ), true );
		$pro_product_slug = defined( 'OTTER_PRO_BASEFILE' ) ? basename( dirname( OTTER_PRO_BASEFILE ) ) : '';

		if ( $is_pro ) {
			// translators: %s is the discount percentage.
			$config['plugin_meta_message'] = sprintf( __( 'Black Friday Sale - up to %s off', 'otter-blocks' ), '30%' );
			// translators: %1$s - discount, %2$s - discount.
			$message   = sprintf( __( 'Upgrade your Otter Pro plan: %1$s off this week. Already on the plan you need? Renew early and save up to %2$s.', 'otter-blocks' ), '30%', '20%' );
			$cta_label = __( 'See your options', 'otter-blocks' );
		} elseif ( $is_expired ) {
			// translators: %s is the discount percentage.
			$config['plugin_meta_message'] = sprintf( __( 'Black Friday Sale - %s off', 'otter-blocks' ), '50%' );
			// translators: %s is the discount percentage.
			$config['upgrade_menu_text'] = sprintf( __( 'BF Sale - %s off', 'otter-blocks' ), '50%' );
			$message                     = __( 'Your Otter Pro features are still here, just locked. Renew at a reduced rate this week.', 'otter-blocks' );
			$cta_label                   = __( 'Reactivate now', 'otter-blocks' );
		} else {
			// translators: %s is the discount percentage.
			$config['plugin_meta_message'] = sprintf( __( 'Black Friday Sale - %s off', 'otter-blocks' ), '60%' );
			// translators: %s is the discount percentage.
			$config['upgrade_menu_text'] = sprintf( __( 'BF Sale - %s off', 'otter-blocks' ), '60%' );
			// translators: %s - discount.
			$config['title'] = sprintf( __( 'Otter Pro: %s off this week', 'otter-blocks' ), '60%' );
		}

		$url_params = array(
			'utm_term' => $is_pro ? 'plan-' . $plan : 'free',
			'lkey'     => ! empty( $license ) ? $license : false,
			'expired'  => $is_expired ? '1' : false,
		);

		if ( ( $is_pro || $is_expired ) && ! empty( $pro_product_slug ) ) {
			$config['plugin_meta_targets'] = array( $pro_product_slug );
		}

		$config['cta_label'] = $cta_label;
		$config['message']   = $message;
		$config['sale_url']  = add_query_arg(
			$url_params,
			tsdk_translate_link( tsdk_utmify( 'https://themeisle.link/otter-bf', 'bfcm', 'otter' ) )
		);

		$configs[ OTTER_PRODUCT_SLUG ] = $config;

		return $configs;
	}

	/**
	 * Add random orderby parameter to REST API.
	 *
	 * @param array<string, array<string, mixed>> $params REST API parameters.
	 *
	 * @return array<string, array<string, mixed>> Modified parameters.
	 */
	public function add_random_orderby_param( $params ) {
		if ( isset( $params['orderby'] ) ) {
			$params['orderby']['enum'][] = 'rand';
		}

		return $params;
	}

	/**
	 * Singleton method.
	 *
	 * @static
	 *
	 * @return  Main
	 * @since   1.0.0
	 * @access  public
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
			self::$instance->init();
		}

		return self::$instance;
	}

	/**
	 * Throw error on object clone
	 *
	 * The whole idea of the singleton design pattern is that there is a single
	 * object therefore, we don't want the object to be cloned.
	 *
	 * @access  public
	 * @return  void
	 * @since   1.0.0
	 */
	public function __clone() {
		// Cloning instances of the class is forbidden.
		_doing_it_wrong( __FUNCTION__, 'Cheatin&#8217; huh?', '1.0.0' );
	}

	/**
	 * Disable unserializing of the class
	 *
	 * @access  public
	 * @return  void
	 * @since   1.0.0
	 */
	public function __wakeup() {
		// Unserializing instances of the class is forbidden.
		_doing_it_wrong( __FUNCTION__, 'Cheatin&#8217; huh?', '1.0.0' );
	}
}
