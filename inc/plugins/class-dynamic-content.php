<?php
/**
 * Dynamic Content.
 *
 * @package ThemeIsle\GutenbergBlocks\Plugins
 */

namespace ThemeIsle\GutenbergBlocks\Plugins;

/**
 * Class Dynamic_Content
 *
 * A dynamic request holds the settings of one Dynamic Value element, Magic Tag, dynamic link or dynamic image.
 * Query strings give a null value for a key without `=`. Regex matches also hold the numbered groups, and a
 * Magic Tag may hold any other key.
 *
 * @phpstan-type DynamicRequest<TContext, TExtra> array{
 *     type?: string|null,
 *     context?: TContext,
 *     default?: string|null,
 *     id?: string|null,
 *     before?: string|null,
 *     after?: string|null,
 *     length?: string|null,
 *     dateType?: string|null,
 *     dateFormat?: string|null,
 *     dateCustom?: string|null,
 *     timeType?: string|null,
 *     timeFormat?: string|null,
 *     timeCustom?: string|null,
 *     termType?: string|null,
 *     termSeparator?: string|null,
 *     taxonomy?: string|null,
 *     metaKey?: string|null,
 *     meta?: string|null,
 *     parameter?: string|null,
 *     format?: string|null,
 *     hidePrefix?: string|null,
 *     text?: string|null,
 *     target?: string|null,
 *     fallback?: string|null,
 *     ...<array-key, TExtra>
 * }
 *
 * Request as parsed from the markup: `context` is `query` or a post ID string.
 * @phpstan-type DynamicQuery DynamicRequest<string|null, string|null>
 *
 * Request after get_data(), get_link() or get_image() resolve `context` to a post ID (false outside the loop,
 * unchanged in a REST request). mark_exceptions() adds `exception_dynamic_content_*` => true flags, and the
 * `otter_blocks_dynamic_content_exception` filter may add any other key.
 * @phpstan-type DynamicData DynamicRequest<int|string|false|null, mixed>
 */
class Dynamic_Content {

	/**
	 * The main instance var.
	 *
	 * @var Dynamic_Content|null
	 */
	protected static $instance = null;

	/**
	 * Magic Tag pattern, without delimiters; its first group is the query.
	 */
	const MAGIC_TAG_REGEX = '{(otterDynamic\?[^"\'<>}]*)}';

	/**
	 * Any marker a resolver acts on, tokenized as the resolvers read it.
	 */
	const MARKER_TOKEN_REGEX = '/\{otterDynamic\?[^"\'<>}]*\}|otterDynamicLink[^"\'<>]*|otter\/v1\/dynamic[^"\'<>]*|<o-dynamic(?:-link)?\b[^>]*>/';

	/**
	 * Literal representations of dynamic marker prefixes.
	 *
	 * @var array<string, string>
	 */
	private static $literal_marker_escapes = array(
		'{otterDynamic?'   => '&#123;otterDynamic?',
		'otterDynamicLink' => 'otterDynamicLin&#107;',
		'otter/v1/dynamic' => 'otter/v1/dynami&#99;',
		'<o-dynamic'       => '&lt;o-dynamic',
	);

	/**
	 * Literal representations of shortcode delimiters, which core never turns back into a live shortcode.
	 *
	 * @var array<string, string>
	 */
	private static $literal_shortcode_escapes = array(
		'[' => '&#91;',
		']' => '&#93;',
	);

	/**
	 * Exception keys of the postContent tags currently being rendered.
	 *
	 * @var array<string, true>
	 */
	private static $rendering_content = array();

	/**
	 * Saved menu the Navigation block being rendered refers to, or 0.
	 *
	 * @var int
	 */
	private static $navigation_menu_ref = 0;

	/**
	 * Initialize the class
	 *
	 * @return void
	 */
	public function init() {
		add_filter( 'render_block_data', array( $this, 'register_authored_block' ), PHP_INT_MAX, 3 );
		add_filter( 'register_block_type_args', array( $this, 'protect_render_attributes' ) );
		add_filter( 'wp_kses_allowed_html', array( $this, 'allow_authored_elements' ), PHP_INT_MAX );
		add_filter( 'block_core_navigation_render_inner_blocks', array( $this, 'register_navigation_menu_blocks' ) );
		add_filter( 'block_bindings_source_value', array( $this, 'escape_bound_value_magic_tags' ), 10, 5 );
		add_filter( 'render_block', array( $this, 'escape_visitor_block_magic_tags' ), 9, 3 );
		add_filter( 'render_block', array( $this, 'apply_dynamic_content' ) );
		add_filter( 'render_block', array( $this, 'apply_dynamic_magic_tags' ) );
		add_filter( 'render_block', array( $this, 'apply_dynamic_link' ) );
		add_filter( 'render_block', array( $this, 'apply_dynamic_link_button' ) );
		add_filter( 'render_block', array( $this, 'apply_dynamic_images' ) );
		add_filter( 'otter_apply_dynamic_image', array( $this, 'apply_dynamic_css_images' ) );
		add_filter( 'get_comment_text', array( $this, 'escape_comment_magic_tags' ) );
		add_filter( 'get_comment_excerpt', array( $this, 'escape_comment_magic_tags' ) );
		add_filter( 'get_comment_author', array( $this, 'escape_comment_magic_tags' ) );
		add_filter( 'get_comment_author_url', array( $this, 'escape_comment_magic_tags' ) );
		add_filter( 'block_core_breadcrumbs_items', array( $this, 'escape_breadcrumb_magic_tags' ) );
		add_filter( 'get_search_form', array( $this, 'escape_search_form_magic_tags' ) );
		add_filter( 'wp_generate_tag_cloud_data', array( $this, 'escape_tag_cloud_magic_tags' ) );
		add_filter( 'wp_setup_nav_menu_item', array( $this, 'escape_taxonomy_menu_magic_tags' ) );
		add_filter( 'list_cats', array( $this, 'escape_comment_magic_tags' ) );
		// After core builds a missing excerpt from the content.
		add_filter( 'get_the_excerpt', array( $this, 'escape_comment_magic_tags' ), 20 );
		add_filter( 'wp_get_attachment_image_attributes', array( $this, 'escape_image_alt_magic_tags' ) );
		// Before WooCommerce renders blocks in the short description.
		add_filter( 'woocommerce_short_description', array( $this, 'escape_comment_magic_tags' ), 8 );
		foreach ( array( 'the_title', 'get_the_archive_title', 'woocommerce_product_get_name', 'woocommerce_product_variation_get_name', 'woocommerce_product_get_short_description', 'woocommerce_product_get_sku', 'woocommerce_product_variation_get_sku', 'get_avatar', 'the_author', 'get_the_author_display_name', 'get_the_author_description', 'get_the_author_user_description', 'comment_form_field_author', 'comment_form_field_email', 'comment_form_field_url', 'comment_form_logged_in' ) as $hook ) {
			add_filter( $hook, array( $this, 'escape_comment_magic_tags' ) );
		}
	}

	/**
	 * Mark saved inputs before renderers mix them with stored or remote data.
	 *
	 * @param array<string, mixed>      $parsed_block Parsed block.
	 * @param array<string, mixed>|null $source_block Parsed block before filters, or null for direct HTML rendering.
	 * @param \WP_Block|null            $parent_block Parent block.
	 * @return array<string, mixed>
	 */
	public function register_authored_block( $parsed_block, $source_block = null, $parent_block = null ) {
		if ( isset( $parsed_block['blockName'] ) && 'core/navigation' === $parsed_block['blockName'] ) {
			self::$navigation_menu_ref = isset( $parsed_block['attrs']['ref'] ) ? (int) $parsed_block['attrs']['ref'] : 0;
		}

		// Parsed attributes also feed context and parent renderers' state; mark them only for HTML callbacks.
		// Each inner block passes through here before it renders, so mark only its own fields.
		return $this->mark_authored_block( $parsed_block, null === $source_block, null === $parent_block );
	}

	/**
	 * Protect explicit attributes even when a dynamic block is rendered directly by WP_Block.
	 *
	 * @param array<string, mixed> $args Block registration arguments, as defined by WordPress.
	 * @return array<string, mixed>
	 */
	public function protect_render_attributes( $args ) {
		if ( ! isset( $args['render_callback'] ) || ! is_callable( $args['render_callback'] ) ) {
			return $args;
		}

		$render                  = $args['render_callback'];
		$args['render_callback'] = function ( $attributes, $content, $block = null ) use ( $render ) {
			// WP_Block_Type::render() supplies no block or subsequent render_block filter.
			if ( null === $block ) {
				return call_user_func( $render, $attributes, $content );
			}

			$original                            = $block->attributes;
			$wrapper_block                       = \WP_Block_Supports::$block_to_render;
			$marked                              = $this->mark_authored_block( array( 'attrs' => $attributes ) );
			$block->attributes                   = $marked['attrs'];
			\WP_Block_Supports::$block_to_render = array( 'attrs' => $marked['attrs'] ) + $block->parsed_block;
			try {
				return call_user_func( $render, $marked['attrs'], $content, $block );
			} finally {
				$block->attributes                   = $original;
				\WP_Block_Supports::$block_to_render = $wrapper_block;
			}
		};

		return $args;
	}

	/**
	 * Mark saved Navigation menu blocks; fallback items built from pages or classic menus remain data.
	 *
	 * @param \WP_Block_List $inner_blocks Blocks the Navigation block renders.
	 * @return \WP_Block_List
	 */
	public function register_navigation_menu_blocks( $inner_blocks ) {
		$menu                      = self::$navigation_menu_ref ? get_post( self::$navigation_menu_ref ) : null;
		self::$navigation_menu_ref = 0;
		if ( $menu instanceof \WP_Post && 'wp_navigation' === $menu->post_type ) {
			$this->mark_navigation_blocks( $inner_blocks );
		}

		return $inner_blocks;
	}

	/**
	 * Update existing Navigation instances without losing their inherited context.
	 *
	 * @param \WP_Block_List $blocks Saved menu blocks.
	 * @return void
	 */
	private function mark_navigation_blocks( $blocks ) {
		foreach ( $blocks as $block ) {
			$block->parsed_block  = $this->mark_authored_block( $block->parsed_block, false, false );
			$block->inner_html    = $block->parsed_block['innerHTML'];
			$block->inner_content = $block->parsed_block['innerContent'];
			$this->mark_navigation_blocks( $block->inner_blocks );
		}
	}

	/**
	 * Carry provenance through HTML/URL escaping without granting equal data markers permission to resolve.
	 *
	 * The image prefix remains recognizable to CSS image resolvers that run before render_block.
	 *
	 * @return array<string, string>
	 */
	private static function authored_prefixes() {
		static $prefixes = null;
		if ( null === $prefixes ) {
			$nonce    = strtolower( self::unguessable_placeholder( 'otterauthored' ) );
			$prefixes = array(
				'{otterDynamic?'   => '{' . $nonce . '?',
				'otterDynamicLink' => $nonce . 'link',
				'otter/v1/dynamic' => 'otter/v1/dynamic/' . $nonce,
				'<o-dynamic'       => '<' . $nonce . 'element',
			);
		}

		return $prefixes;
	}

	/**
	 * Mark a block's own fields, and its inner blocks when recursive, because older core versions construct children before filtering them.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @param bool                 $mark_attributes Whether attributes are being consumed by an HTML renderer.
	 * @param bool                 $recursive       Whether to mark the inner blocks too.
	 * @return array<string, mixed>
	 */
	private function mark_authored_block( $block, $mark_attributes = true, $recursive = true ) {
		$prefixes = self::authored_prefixes();
		// strtr uses the longest key, keeping already marked image URLs unchanged.
		$replacements = array_combine( array_values( $prefixes ), array_values( $prefixes ) ) + $prefixes;
		$replace      = static function ( &$value ) use ( $replacements ) {
			if ( is_string( $value ) ) {
				$value = strtr( $value, $replacements );
			}
		};
		if ( $mark_attributes && isset( $block['attrs'] ) ) {
			$attributes = array_diff_key( $block['attrs'], self::data_bound_attributes( $block ), array( 'metadata' => true ) );
			array_walk_recursive( $attributes, $replace );
			$block['attrs'] = array_replace( $block['attrs'], $attributes );
		}

		foreach ( array( 'innerContent', 'innerHTML' ) as $key ) {
			if ( isset( $block[ $key ] ) ) {
				if ( is_array( $block[ $key ] ) ) {
					array_walk_recursive( $block[ $key ], $replace );
				} else {
					$replace( $block[ $key ] );
				}
			}
		}
		if ( $recursive && isset( $block['innerBlocks'] ) ) {
			$block['innerBlocks'] = array_map(
				function ( $inner_block ) use ( $mark_attributes ) {
					return $this->mark_authored_block( $inner_block, $mark_attributes );
				},
				$block['innerBlocks']
			);
		}

		return $block;
	}

	/**
	 * Keep markers literal in rich text a block binding reads from post meta or another data source.
	 *
	 * Core inserts rich text as HTML, so the escaped prefix displays as written. An attribute value is escaped again
	 * when core sets it, so the render gate handles those instead. Pattern overrides
	 * are the post's own content, so their markers stay authored.
	 *
	 * @param mixed          $value          Bound value.
	 * @param string         $source_name    Binding source.
	 * @param array<mixed>   $source_args    Binding arguments.
	 * @param \WP_Block|null $block_instance Bound block.
	 * @param string         $attribute_name Bound attribute.
	 * @return mixed
	 */
	public function escape_bound_value_magic_tags( $value, $source_name, $source_args = array(), $block_instance = null, $attribute_name = '' ) {
		if ( ! is_string( $value ) || 'core/pattern-overrides' === $source_name || ! $block_instance instanceof \WP_Block || null === $block_instance->block_type ) {
			return $value;
		}

		$schema = isset( $block_instance->block_type->attributes[ $attribute_name ] ) ? $block_instance->block_type->attributes[ $attribute_name ] : array();

		return isset( $schema['source'] ) && in_array( $schema['source'], array( 'rich-text', 'html' ), true ) ? $this->escape_comment_magic_tags( $value ) : $value;
	}

	/**
	 * Keep markers literal in HTML attributes whose value a block binding read from a data source.
	 *
	 * Only the bound attribute is changed, so the same marker written into another attribute still resolves.
	 *
	 * @param string               $content  Rendered markup.
	 * @param array<string, mixed> $block Parsed block.
	 * @param \WP_Block|null       $instance Block instance.
	 * @return string
	 */
	private function escape_bound_attribute_markers( $content, $block, $instance ) {
		if ( ! $instance instanceof \WP_Block || null === $instance->block_type ) {
			return $content;
		}

		foreach ( array_keys( self::data_bound_attributes( $block ) ) as $name ) {
			$schema = isset( $instance->block_type->attributes[ $name ] ) ? $instance->block_type->attributes[ $name ] : array();
			$value  = isset( $instance->attributes[ $name ] ) ? $instance->attributes[ $name ] : null;
			if ( is_string( $value ) && isset( $schema['source'], $schema['attribute'] ) && 'attribute' === $schema['source'] && preg_match( self::MARKER_TOKEN_REGEX, $value ) ) {
				$content = $this->escape_markers_in_attribute( $content, $schema['attribute'], $value );
			}
		}

		return $content;
	}

	/**
	 * Escape the markers in every HTML attribute of the given name that holds the given value.
	 *
	 * The HTML API escapes what it sets, so the value goes in with placeholders that are swapped for the escapes after.
	 *
	 * @param string $content   Markup.
	 * @param string $attribute HTML attribute name.
	 * @param string $value     Decoded attribute value.
	 * @return string
	 */
	private function escape_markers_in_attribute( $content, $attribute, $value ) {
		$placeholders = array();
		$escapes      = array();
		foreach ( self::$literal_marker_escapes as $prefix => $escape ) {
			$placeholder             = self::unguessable_placeholder( 'otter-bound-' );
			$placeholders[ $prefix ] = $placeholder;
			$escapes[ $placeholder ] = $escape;
		}

		// WordPress 6.6 returns raw CR/CRLF from get_attribute(), while 6.7+ normalizes to LF.
		$normalized_value = str_replace( array( "\r\n", "\r" ), "\n", $value );
		$processor        = new \WP_HTML_Tag_Processor( $content );
		while ( $processor->next_tag() ) {
			$current = $processor->get_attribute( $attribute );
			if ( is_string( $current ) && str_replace( array( "\r\n", "\r" ), "\n", $current ) === $normalized_value ) {
				$processor->set_attribute( $attribute, strtr( $normalized_value, $placeholders ) );
			}
		}

		return strtr( $processor->get_updated_html(), $escapes );
	}

	/**
	 * Escape data markers before restoring only the prefixes marked on block inputs.
	 *
	 * @param string               $content  Rendered markup.
	 * @param array<string, mixed> $block    Parsed block.
	 * @param \WP_Block|null       $instance Block instance.
	 * @return string
	 */
	public function escape_visitor_block_magic_tags( $content, $block, $instance = null ) {
		$content  = $this->escape_bound_attribute_markers( $content, $block, $instance );
		$prefixes = self::authored_prefixes();
		$content  = (string) preg_replace_callback(
			self::MARKER_TOKEN_REGEX,
			function ( $matches ) use ( $prefixes ) {
				return 0 === strpos( $matches[0], $prefixes['otter/v1/dynamic'] ) ? $matches[0] : $this->escape_comment_magic_tags( $matches[0] );
			},
			$content
		);

		return $this->restore_authored_markers( $content );
	}

	/**
	 * Restore marked prefixes without resolving their dynamic values.
	 *
	 * @param string $content Marked text or markup.
	 * @return string
	 */
	public function restore_authored_markers( $content ) {
		$prefixes = self::authored_prefixes();
		$restored = array_flip( $prefixes );
		foreach ( $prefixes as $original => $marked ) {
			$restored[ esc_attr( $marked ) ] = esc_attr( $original );
		}

		return strtr( $content, $restored );
	}

	/**
	 * Restore saved attributes for consumers outside the HTML render pipeline.
	 *
	 * @param array<string, mixed> $attributes Marked block attributes.
	 * @return array<string, mixed>
	 */
	public function restore_authored_attributes( $attributes ) {
		return map_deep(
			$attributes,
			function ( $value ) {
				return is_string( $value ) ? $this->restore_authored_markers( $value ) : $value;
			}
		);
	}

	/**
	 * Give marked Dynamic Value elements the same KSES policy as their saved forms.
	 *
	 * @param array<string, array<string, mixed>> $tags Allowed elements and attributes.
	 * @return array<string, array<string, mixed>>
	 */
	public function allow_authored_elements( $tags ) {
		$prefixes = self::authored_prefixes();
		$marked   = substr( $prefixes['<o-dynamic'], 1 );
		foreach ( array(
			'o-dynamic'      => $marked,
			'o-dynamic-link' => $marked . '-link',
		) as $original => $element ) {
			if ( isset( $tags[ $original ] ) ) {
				$tags[ $element ] = $tags[ $original ];
			}
		}

		return $tags;
	}

	/**
	 * Attributes whose value a binding reads from a data source rather than the post's own pattern overrides.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @return array<string, true>
	 */
	private static function data_bound_attributes( $block ) {
		$bound = array();
		foreach ( isset( $block['attrs']['metadata']['bindings'] ) ? $block['attrs']['metadata']['bindings'] : array() as $attribute => $binding ) {
			if ( ! isset( $binding['source'] ) || 'core/pattern-overrides' !== $binding['source'] ) {
				$bound[ $attribute ] = true;
			}
		}

		return $bound;
	}

	/**
	 * Preserve native search-form sentinels while protecting rendered markup.
	 *
	 * @param string|false|null $form Rendered form or a filter sentinel.
	 * @return string|false|null
	 */
	public function escape_search_form_magic_tags( $form ) {
		return is_string( $form ) ? $this->escape_comment_magic_tags( $form ) : $form;
	}

	/**
	 * Protect tag-cloud text and accessibility labels without changing term data.
	 *
	 * @param array<array{name: string, aria_label: string}> $items Tag-cloud display data.
	 * @return array<array{name: string, aria_label: string}>
	 */
	public function escape_tag_cloud_magic_tags( $items ) {
		foreach ( $items as $index => $item ) {
			$items[ $index ]['name']       = $this->escape_comment_magic_tags( $item['name'] );
			$items[ $index ]['aria_label'] = $this->escape_comment_magic_tags( $item['aria_label'] );
		}

		return $items;
	}

	/**
	 * Keep inherited taxonomy menu labels literal while preserving authored labels.
	 *
	 * @param \WP_Post|\WP_Term|\stdClass $item Decorated menu item.
	 * @return \WP_Post|\WP_Term|\stdClass
	 */
	public function escape_taxonomy_menu_magic_tags( $item ) {
		if ( isset( $item->type, $item->title ) && 'taxonomy' === $item->type && ( ! isset( $item->post_title ) || '' === $item->post_title ) ) {
			$item->title = $this->escape_comment_magic_tags( $item->title );
		}

		return $item;
	}

	/**
	 * Keep an attachment image's alt text literal.
	 *
	 * @param array<string, string> $attr Image attributes.
	 * @return array<string, string>
	 */
	public function escape_image_alt_magic_tags( $attr ) {
		if ( isset( $attr['alt'] ) ) {
			$attr['alt'] = $this->escape_comment_magic_tags( $attr['alt'] );
		}

		return $attr;
	}

	/**
	 * Keep breadcrumb labels literal without changing their links or allowed markup.
	 *
	 * @param array<array{label: string, url?: string, allow_html?: bool}> $items Breadcrumb items.
	 * @return array<array{label: string, url?: string, allow_html?: bool}>
	 */
	public function escape_breadcrumb_magic_tags( $items ) {
		foreach ( $items as $index => $item ) {
			$items[ $index ]['label'] = $this->escape_comment_magic_tags( $item['label'] );
		}

		return $items;
	}

	/**
	 * Keep visitor and resolved dynamic markers literal across nested block renders.
	 *
	 * @param string $content Untrusted field or markup being displayed.
	 * @return string
	 */
	public function escape_comment_magic_tags( $content ) {
		return str_replace(
			array_keys( self::$literal_marker_escapes ),
			array_values( self::$literal_marker_escapes ),
			$content
		);
	}

	/**
	 * Keep dynamic markers and shortcodes literal in a resolved value.
	 *
	 * Values resolve while blocks render, and core runs `do_shortcode` on the result afterwards.
	 *
	 * @param string $value Resolved value, already escaped for HTML.
	 * @return string
	 */
	public function escape_resolved_value( $value ) {
		return strtr( $this->escape_comment_magic_tags( $value ), self::$literal_shortcode_escapes );
	}

	/**
	 * Join resolved values with the authored text around them, so that a value never writes shortcode syntax.
	 *
	 * Inside an authored shortcode, a value may only fill an attribute that the author named, as in `[product id=`.
	 * There it is cut where it would leave the attribute. In any other place of the shortcode tag, the bracket is
	 * escaped and the shortcode prints as text.
	 *
	 * @param string[] $segments Authored text at even indexes, resolved values with encoded brackets at odd indexes.
	 * @param string   $bracket  Text that replaces an escaped authored bracket.
	 * @return string
	 */
	public function join_resolved_values( $segments, $bracket = '&#91;' ) {
		$opener = '~\[(?=(' . self::shortcode_names() . ')(?![\w-]))~';
		// Everything after the shortcode name: complete attributes, then the open one with its quote, if any.
		$slot = '~^\s+(?:(?>(?:[\w-]+\s*=\s*)?(?:"[^"]*"|\'[^\']*\'|[^\s"\']+)\s+))*[\w-]+\s*=\s*(?:(["\'])(?:(?!\1).)*|[^\s"\']*)$~Ds';

		$total     = count( $segments );
		$joined    = '';
		$is_fitted = false;
		foreach ( $segments as $index => $segment ) {
			// A slash before the closing bracket would end the shortcode without its content.
			if ( $is_fitted && '' !== $segment && ']' === $segment[0] ) {
				$joined = rtrim( $joined, '/' );
			}

			$start = (int) strrpos( $joined, ']' );
			$open  = substr( $joined, $start );
			if ( 0 === $index % 2 || false === strpos( $open, '[' ) ) {
				$is_fitted = $is_fitted && '' === $segment;
				$joined   .= $segment;
				continue;
			}

			// A bracket whose shortcode name the value would complete.
			$open      = self::replace_brackets( '~\[(?=[^\s<>&/\[\]=]*$)~D', $bracket, $open );
			$count     = preg_match_all( $opener, $open, $names, PREG_OFFSET_CAPTURE );
			$is_fitted = false;
			if ( 1 === $count ) {
				// Core reads these two characters as spaces.
				$attributes = str_replace( array( "\xC2\xA0", "\xE2\x80\x8B" ), ' ', substr( $open, $names[1][0][1] + strlen( $names[1][0][0] ) ) );
				$is_fitted  = 1 === preg_match( $slot, $attributes, $quote );
				if ( $is_fitted && isset( $quote[1] ) ) {
					$rest = '';
					for ( $next = $index + 1; $next < $total; $next += 2 ) {
						$rest .= $segments[ $next ];
					}
					$is_fitted = 1 === preg_match( '~^[^\[\]' . $quote[1] . ']*' . $quote[1] . '[\s/\]]~', $rest );
				}
			}

			if ( $is_fitted ) {
				$end = isset( $quote[1] )
					? '~[\[\]' . $quote[1] . ']~'
					: '~[\s\[\]"\']|\x{a0}|\x{200b}|&(?:#0*(?:9|1[0-3]|32|160|8203)(?!\d)|#x0*(?:9|[a-d]|20|a0|200b)(?![\da-f])|nbsp|Tab;|NewLine;|ZeroWidthSpace;)~iu';
				$cut = preg_split( $end, $segment, 2 );
				// Core decodes backslash sequences, which can spell a bracket.
				$segment = is_array( $cut ) ? str_replace( '\\', '', $cut[0] ) : '';
			} elseif ( 0 !== $count ) {
				$open = self::replace_brackets( $opener, $bracket, $open );
			}

			$joined = substr( $joined, 0, $start ) . $open . $segment;
		}

		return $is_fitted ? rtrim( $joined, '/' ) : $joined;
	}

	/**
	 * Replace the brackets a pattern matches, or every bracket if a PCRE limit is hit.
	 *
	 * @param string $pattern Pattern that matches a bracket.
	 * @param string $bracket Replacement.
	 * @param string $text    Text to change.
	 * @return string
	 */
	private static function replace_brackets( $pattern, $bracket, $text ) {
		$replaced = preg_replace( $pattern, $bracket, $text );
		return is_string( $replaced ) ? $replaced : str_replace( '[', $bracket, $text );
	}

	/**
	 * Registered shortcode names, as a regex alternation that never matches when there are none.
	 *
	 * @return string
	 */
	private static function shortcode_names() {
		$names = array_map(
			static function ( $name ) {
				return preg_quote( (string) $name, '~' );
			},
			array_keys( $GLOBALS['shortcode_tags'] )
		);
		return empty( $names ) ? '(?!)' : implode( '|', $names );
	}

	/**
	 * Read an ACF value without running the shortcodes stored in it.
	 *
	 * ACF runs `do_shortcode` while it formats a WYSIWYG field, before the value can be escaped.
	 *
	 * @param callable(): mixed $read Reads the value.
	 * @return mixed
	 */
	public function without_acf_shortcodes( $read ) {
		// ACF caches formatted values for the whole request. Format here instead, so this read and other readers
		// never share a value.
		$format = static function ( $formatted, $value, $post_id, $field, $escape_html = false ) {
			return null === $formatted ? apply_filters( 'acf/format_value', $value, $post_id, $field, $escape_html ) : $formatted; // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
		};

		$priority = has_filter( 'acf_the_content', 'do_shortcode' );
		if ( false !== $priority ) {
			remove_filter( 'acf_the_content', 'do_shortcode', $priority );
		}
		add_filter( 'acf/pre_format_value', $format, PHP_INT_MAX, 5 );

		try {
			return $read();
		} finally {
			remove_filter( 'acf/pre_format_value', $format, PHP_INT_MAX );
			if ( false !== $priority ) {
				add_filter( 'acf_the_content', 'do_shortcode', $priority );
			}
		}
	}

	/**
	 * Generate a placeholder that neither authored nor resolved content can predict.
	 *
	 * @param string $prefix Placeholder prefix.
	 * @return string
	 */
	private static function unguessable_placeholder( $prefix ) {
		return $prefix . wp_generate_password( 32, false );
	}

	/**
	 * Replace literals with unguessable placeholders, recording the text each one restores.
	 *
	 * @param string                $value   Text to protect.
	 * @param array<string, string> $escapes Literal => text restored in its place.
	 * @param array<string, string> $markers Placeholder => restored text, extended in place.
	 * @return string
	 */
	private function protect_literals( $value, $escapes, &$markers ) {
		foreach ( $escapes as $literal => $restored ) {
			if ( false === strpos( $value, $literal ) ) {
				continue;
			}
			$marker             = self::unguessable_placeholder( '!otter-literal-' );
			$value              = str_replace( $literal, $marker, $value );
			$markers[ $marker ] = $restored;
		}
		return $value;
	}

	/**
	 * Hide the live dynamic markers in a value so a later escape keeps them.
	 *
	 * @param string                $value   Text to protect.
	 * @param array<string, string> $markers Placeholder => restored text, extended in place.
	 * @return string
	 */
	private function protect_markers( $value, &$markers ) {
		$prefixes = array_keys( self::$literal_marker_escapes );
		return $this->protect_literals( $value, array_combine( $prefixes, $prefixes ), $markers );
	}

	/**
	 * Escape shortcodes that only form once resolved values, delimited by $seam, join their neighbors.
	 *
	 * Browsers do not decode entities in script and style bodies, so there only a bracket that opens a registered
	 * shortcode stays encoded.
	 *
	 * @param string $content Markup whose resolved values have encoded brackets.
	 * @param string $seam    Delimiter placed around each resolved value.
	 * @return string
	 */
	private function escape_assembled_shortcodes( $content, $seam ) {
		$escaped = preg_replace_callback(
			'#(<(script|style)\b[^>]*>)(.*?)(?=</\2)#is',
			function ( $matches ) use ( $seam ) {
				if ( false === strpos( $matches[3], $seam ) ) {
					return $matches[0];
				}

				// Not a word character first, so it still ends a shortcode name before it.
				$bracket  = self::unguessable_placeholder( '!otter-bracket-' );
				$segments = explode( $seam, $matches[3] );
				foreach ( $segments as $index => $segment ) {
					// Seams come in pairs, so the odd segments are the resolved values.
					if ( $index % 2 ) {
						$segments[ $index ] = strtr(
							$segment,
							array(
								'&#91;' => $bracket,
								'&#93;' => ']',
							)
						);
					}
				}

				$body = $this->join_resolved_values( $segments, $bracket );
				$body = (string) preg_replace( '~' . $bracket . '(?=/?(?:' . self::shortcode_names() . ')(?![\w-]))~', '&#91;', $body );

				return $matches[1] . str_replace( $bracket, '[', $body );
			},
			$content
		);

		// Keep the encoded content if a PCRE limit is hit.
		return $this->join_resolved_values( explode( $seam, is_string( $escaped ) ? $escaped : $content ) );
	}

	/**
	 * Escape markers and shortcodes that only form once resolved values, delimited by $seam, join their neighbors.
	 *
	 * @param string $content Markup whose resolved values hold no live marker.
	 * @param string $seam    Delimiter placed around each resolved value.
	 * @return string
	 */
	private function escape_assembled_markers( $content, $seam ) {
		$markers = array();
		// A Magic Tag that is still to be resolved must not end or open a shortcode with its own settings.
		$content = (string) preg_replace_callback(
			'/{otterDynamic\?[^}]*}/',
			function ( $token ) use ( &$markers, $seam ) {
				if ( false !== strpos( $token[0], $seam ) ) {
					return $token[0];
				}
				// With a raw quote it resolves only in some places, so its brackets are always text.
				$restored = false === strpbrk( $token[0], '"\'' ) ? $token[0] : str_replace( '[', '&#91;', $token[0] );
				return $this->protect_literals( $token[0], array( $token[0] => $restored ), $markers );
			},
			$content
		);
		$content = $this->escape_assembled_shortcodes( $this->protect_markers( $content, $markers ), $seam );
		return strtr( $this->escape_comment_magic_tags( $content ), $markers );
	}

	/**
	 * Filter post content for dynamic content.
	 *
	 * @param string $content Post content.
	 *
	 * @return string
	 */
	public function apply_dynamic_content( $content ) {
		if ( false === strpos( $content, '<o-dynamic' ) ) {
			return $content;
		}

		$matches = array();
		$num     = self::parse_dynamic_content_query( $content, $matches );

		if ( isset( $num ) && 0 === $num ) {
			return $content;
		}

		$seam = self::unguessable_placeholder( 'otter-seam-' );
		foreach ( $matches as $match ) {
			$replacement       = $this->apply_data( $match );
			$string_to_replace = $match[0];
			$position          = strstr( $content, $string_to_replace, true );

			if ( false === $position ) {
				continue;
			}

			$position = strlen( $position );
			if ( is_array( $replacement ) ) {
				$re      = '/#otterDynamicLink[^"\'<>]*/';
				$matches = array();
				preg_match_all( $re, $content, $matches, PREG_SET_ORDER, 0 );

				if ( isset( $matches[0] ) ) {
					$link = $this->apply_link_button( $matches[0] );
				}
				$_content = array_fill( 0, count( $replacement ), $content );
				$content  = '';
				foreach ( $replacement as $key => $value ) {
					$updated_content = substr_replace( $_content[ $key ], $seam . $value . $seam, $position, strlen( $string_to_replace ) );
					if ( isset( $link ) && is_array( $link ) && isset( $link[ $key ] ) ) {
						$updated_content = str_replace( $matches[0], $seam . $link[ $key ] . $seam, $updated_content );
					}
					$content .= $updated_content;
				}
			} else {
				$content = substr_replace( $content, $seam . $replacement . $seam, $position, strlen( $string_to_replace ) );
			}
		}

		return $this->escape_assembled_markers( $content, $seam );
	}

	/**
	 * Get the Dynamic Content regex.
	 *
	 * @return string
	 */
	public static function dynamic_content_regex() {
		// Todo: Improve this Regex, it can't go on for like this. Soon it will be longer than the available space in the universe!!!
		return '/<o-dynamic(?:\s+(?:data-type=["\'](?P<type>[^"\'<>]+)["\']|data-id=["\'](?P<id>[^"\'<>]+)["\']|data-before=["\'](?P<before>[^"\'<>]+)["\']|data-after=["\'](?P<after>[^"\'<>]+)["\']|data-length=["\'](?P<length>[^"\'<>]+)["\']|data-date-type=["\'](?P<dateType>[^"\'<>]+)["\']|data-date-format=["\'](?P<dateFormat>[^"\'<>]+)["\']|data-date-custom=["\'](?P<dateCustom>[^"\'<>]+)["\']|data-time-type=["\'](?P<timeType>[^"\'<>]+)["\']|data-time-format=["\'](?P<timeFormat>[^"\'<>]+)["\']|data-time-custom=["\'](?P<timeCustom>[^"\'<>]+)["\']|data-term-type=["\'](?P<termType>[^"\'<>]+)["\']|data-term-separator=["\'](?P<termSeparator>[^"\'<>]+)["\']|data-meta-key=["\'](?P<metaKey>[^"\'<>]+)["\']|data-parameter=["\'](?P<parameter>[^"\'<>]+)["\']|data-format=["\'](?P<format>[^"\'<>]+)["\']|data-context=["\'](?P<context>[^"\'<>]+)["\']|data-taxonomy=["\'](?P<taxonomy>[^"\'<>]+)["\']|data-hide-prefix=["\'](?P<hidePrefix>[^"\'<>]+)["\']|[a-zA-Z-]+=["\'][^"\'<>]+["\']))*\s*>(?<default>[^ $].*?)<\s*\/\s*o-dynamic>/';
	}

	/**
	 * Parse dynamic content query.
	 *
	 * @param string       $content The content to parse.
	 * @param array<mixed> $matches The matches.
	 * @phpstan-param-out list<array<int|string, string>> $matches
	 * @return int|false
	 */
	public static function parse_dynamic_content_query( $content, &$matches ) {
		$re = self::dynamic_content_regex();
		return preg_match_all( $re, $content, $matches, PREG_SET_ORDER, 0 );
	}

	/**
	 * Filter post content for Magic Tags.
	 *
	 * @param string $content Post content.
	 *
	 * @return string
	 */
	public function apply_dynamic_magic_tags( $content ) {
		if ( false === strpos( $content, '{otterDynamic?' ) ) {
			return $content;
		}

		// A whole start tag (quoted values may hold ">") or a text Magic Tag, in one pass so resolved values are never re-scanned.
		$re   = '/(?P<tag><[a-zA-Z\/!][^>"\']*(?:(?:"[^"]*"|\'[^\']*\')[^>"\']*)*>)|' . self::MAGIC_TAG_REGEX . '/';
		$seam = self::unguessable_placeholder( 'otter-seam-' );

		$content = preg_replace_callback(
			$re,
			function ( $matches ) use ( $seam ) {
				$value = $this->apply_magic_tags_in_markup( $matches );
				// A resolved tag may be a string in a script body, where its brackets must become literal again.
				$has_value = isset( $matches[2] ) || ( $value !== $matches['tag'] && ! preg_match( '/^<(?:script|style)\b/i', $matches['tag'] ) );
				return $has_value ? $seam . $value . $seam : $value;
			},
			$content
		);

		return $this->escape_assembled_markers( $content, $seam );
	}

	/**
	 * Resolve a text Magic Tag, or resolve and sanitize complete attribute values.
	 *
	 * @param array<int|string, string> $matches Start tag in `tag`, or the text Magic Tag query in `2`.
	 *
	 * @return int|string|list<string>|false|void
	 */
	public function apply_magic_tags_in_markup( $matches ) {
		if ( isset( $matches[2] ) ) {
			return $this->apply_magic_tags( array( 1 => $matches[2] ) );
		}

		if ( false === strpos( $matches['tag'], '{otterDynamic?' ) || ! preg_match( '/^<([a-zA-Z][^\s\/>]*)/', $matches['tag'], $tag ) ) {
			return $matches['tag'];
		}

		$literal_markers  = array();
		$resolved_escapes = self::$literal_marker_escapes + self::$literal_shortcode_escapes;
		$escaped_prefixes = array_values( $resolved_escapes );
		$escaped_literals = array();
		foreach ( $escaped_prefixes as $prefix ) {
			$escaped_literals[ $prefix ]                               = $prefix;
			$escaped_literals[ wp_kses_normalize_entities( $prefix ) ] = $prefix;
		}
		// Another resolved value in this tag may spell its brackets in a different way.
		$markup = (string) preg_replace( array( '/&#(?:0*91(?!\d)|x0*5b(?![\da-f]));?|&(?:lsqb|lbrack);/i', '/&#(?:0*93(?!\d)|x0*5d(?![\da-f]));?|&(?:rsqb|rbrack);/i' ), array( '&#91;', '&#93;' ), $matches['tag'] );
		$markup = $this->protect_literals( $markup, $escaped_literals, $literal_markers );
		// Attribute values are decoded below, so only openers written literally may resolve.
		$opener = self::unguessable_placeholder( 'otter-opener-' );
		$markup = str_replace( '{otterDynamic?', $opener, $markup );

		$closing_tag = '</' . $tag[1] . '>';
		$processor   = new \WP_HTML_Tag_Processor( $markup . $closing_tag );
		if ( ! $processor->next_tag() ) {
			return $matches['tag'];
		}

		foreach ( (array) $processor->get_attribute_names_with_prefix( '' ) as $attribute ) {
			$value = $processor->get_attribute( $attribute );
			if ( ! is_string( $value ) || false === strpos( $value, $opener ) ) {
				continue;
			}
			$value = $this->protect_literals( $value, array( '{otterDynamic?' => self::$literal_marker_escapes['{otterDynamic?'] ), $literal_markers );
			$value = str_replace( $opener, '{otterDynamic?', $value );

			if ( 0 === strpos( $attribute, 'on' ) || 'srcdoc' === $attribute ) {
				$processor->remove_attribute( $attribute );
				continue;
			}

			$value = preg_replace_callback(
				'/({otterDynamic\?[^}]*})|otterDynamicLink|otter\/v1\/dynamic/',
				function ( $token ) use ( &$literal_markers ) {
					return isset( $token[1] ) ? $token[0] : $this->protect_markers( $token[0], $literal_markers );
				},
				$value
			);

			// The odd segments are the Magic Tag queries.
			$segments = (array) preg_split( '/{(otterDynamic\?[^}]*)}/', $value, -1, PREG_SPLIT_DELIM_CAPTURE );
			foreach ( $segments as $index => $segment ) {
				if ( $index % 2 ) {
					$resolved           = html_entity_decode( (string) $this->apply_magic_tags( array( 1 => $segment ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					$segments[ $index ] = $this->protect_literals( $resolved, $resolved_escapes, $literal_markers );
				}
			}
			$bracket = $this->protect_literals( '[', self::$literal_shortcode_escapes, $literal_markers );
			$value   = $this->join_resolved_values( $segments, $bracket );
			// The tag processor encodes quotes, so they no longer hold a value together inside a shortcode.
			$value = self::replace_brackets( '~\[(?=(?:' . self::shortcode_names() . ')(?![\w-])[^\]]*["\'])~', $bracket, $value );
			$value = $this->protect_literals( $value, self::$literal_marker_escapes, $literal_markers );

			// SVG links still follow xlink:href, which core's URI list omits; it may hold a bare relative reference.
			if ( 'xlink:href' === $attribute ) {
				$value = wp_kses_bad_protocol( $value, wp_allowed_protocols() );
			} elseif ( in_array( $attribute, wp_kses_uri_attributes(), true ) ) {
				$value = esc_url_raw( $value );
			} elseif ( 'style' === $attribute ) {
				$value = safecss_filter_attr( $value );
			}

			$processor->set_attribute( $attribute, $value );
		}

		$markup = substr( $processor->get_updated_html(), 0, -strlen( $closing_tag ) );
		$markup = str_replace( array( $opener, '{otterDynamic?' ), self::$literal_marker_escapes['{otterDynamic?'], $markup );
		return strtr( $markup, $literal_markers );
	}

	/**
	 * Apply dynamic data for Magic Tags.
	 *
	 * @param array<int|string, string> $data Regex match; `1` holds the Magic Tag query.
	 *
	 * @return int|string|list<string>|false|void
	 */
	public function apply_magic_tags( $data ) {
		if ( ! isset( $data[1] ) ) {
			return;
		}

		$data = explode( 'otterDynamic', $data[1] );
		$data = self::query_string_to_array( $data[1] );

		if ( ! isset( $data['default'] ) ) {
			$data['default'] = '';
		}

		$data = $this->apply_data( $data, true );

		return $data;
	}

	/**
	 * Filter post content for dynamic link.
	 *
	 * @param string   $content Post content.
	 * @param int|null $key Optional key for multiple dynamic links in the same content.
	 *
	 * @return string
	 */
	public function apply_dynamic_link( $content, $key = null ) {
		if ( false === strpos( $content, '<o-dynamic-link' ) ) {
			return $content;
		}

		$re = '/<o-dynamic-link(?:\s+(?:data-type=["\'](?P<type>[^"\'<>]+)["\']|data-target=["\'](?P<target>[^"\'<>]+)["\']|data-meta-key=["\'](?P<metaKey>[^"\'<>]+)["\']|data-context=["\'](?P<context>[^"\'<>]+)["\']|[a-zA-Z-]+=["\'][^"\'<>]+["\']))*\s*>(?<text>[^ $].*?)<\s*\/\s*o-dynamic-link>/';

		$matches = array();
		$num     = preg_match_all( $re, $content, $matches, PREG_SET_ORDER, 0 );
		if ( isset( $num ) && 0 === $num ) {
			return $content;
		}

		$resolved    = array();
		$clone_count = 1;
		foreach ( $matches as $match ) {
			$value      = $this->apply_link( $match, $key );
			$resolved[] = $value;
			if ( is_array( $value ) ) {
				$clone_count = max( $clone_count, count( $value ) );
			}
		}

		// Replace the content for multiple dynamic links in the same content.
		if ( $clone_count > 1 ) {
			$output = '';
			for ( $i = 0; $i < $clone_count; $i++ ) {
				$clone = $content;
				foreach ( $matches as $j => $match ) {
					$value       = $resolved[ $j ];
					$replacement = is_array( $value )
						? ( isset( $value[ $i ] ) ? $value[ $i ] : '' )
						: $value;
					$pos         = strpos( $clone, $match[0] );
					if ( false !== $pos ) {
						$clone = substr_replace( $clone, $replacement, $pos, strlen( $match[0] ) );
					}
				}
				$output .= $clone;
			}
			return $output;
		}

		// Replace the content for single dynamic link in the content.
		$index = 0;
		return preg_replace_callback(
			$re,
			function ( $data ) use ( &$resolved, &$index ) {
				$value = isset( $resolved[ $index ] ) ? $resolved[ $index ] : $data[0];
				$index++;
				return is_string( $value ) ? $value : $data[0];
			},
			$content
		);
	}

	/**
	 * Filter post content for dynamic link buttons.
	 *
	 * @param string $content Post content.
	 *
	 * @return string
	 */
	public function apply_dynamic_link_button( $content ) {
		if ( false === strpos( $content, '#otterDynamicLink' ) ) {
			return $content;
		}

		$re = '/#otterDynamicLink[^"\'<>]*/';

		return preg_replace_callback( $re, array( $this, 'apply_link_button' ), $content );
	}

	/**
	 * Resolve dynamic image URLs for CSS, which does not decode HTML entities.
	 *
	 * @param string $content CSS image URL.
	 *
	 * @return string
	 */
	public function apply_dynamic_css_images( $content ) {
		return $this->apply_dynamic_images( $content, false );
	}

	/**
	 * Filter post content for dynamic images.
	 *
	 * @param string $content        Post content.
	 * @param bool   $escape_markers Whether resolved URLs keep dynamic markers literal for later block renders.
	 *
	 * @return string
	 */
	public function apply_dynamic_images( $content, $escape_markers = true ) {
		if ( false === strpos( $content, 'otter/v1/dynamic' ) ) {
			return $content;
		}

		$rest_url = get_rest_url( null, 'otter/v1' );
		$rest_url = preg_replace( '/([^A-Za-z0-9\s_-])/', '\\\\$1', $rest_url );

		$re      = '/' . $rest_url . '\/dynamic[^"\'<>]*/';
		$matches = array();
		$num     = preg_match_all( $re, $content, $matches, PREG_SET_ORDER, 0 );
		if ( isset( $num ) && 0 === $num ) {
			return $content;
		}

		$resolved    = array();
		$clone_count = 1;
		foreach ( $matches as $match ) {
			$value = $this->apply_images( $match );
			if ( $escape_markers && is_array( $value ) ) {
				$value = array_map( array( $this, 'escape_resolved_value' ), $value );
			} elseif ( $escape_markers && is_string( $value ) ) {
				$value = $this->escape_resolved_value( $value );
			}
			$resolved[] = $value;
			if ( is_array( $value ) ) {
				$clone_count = max( $clone_count, count( $value ) );
			}
		}

		// Replace the content for multiple dynamic images in the same content.
		if ( $clone_count > 1 ) {
			$output = '';
			for ( $i = 0; $i < $clone_count; $i++ ) {
				$clone = $content;
				foreach ( $matches as $j => $match ) {
					$value       = $resolved[ $j ];
					$replacement = is_array( $value )
						? ( isset( $value[ $i ] ) ? $value[ $i ] : '' )
						: $value;
					$pos         = strpos( $clone, $match[0] );
					if ( false !== $pos ) {
						$clone = substr_replace( $clone, $replacement, $pos, strlen( $match[0] ) );
					}
				}
				$output .= $clone;
			}
			return $output;
		}

		// Replace the content for single dynamic image in the content.
		$index = 0;
		return preg_replace_callback(
			$re,
			function ( $data ) use ( &$resolved, &$index ) {
				$value = isset( $resolved[ $index ] ) ? $resolved[ $index ] : $data[0];
				$index++;
				return is_string( $value ) ? $value : $data[0];
			},
			$content
		);
	}

	/**
	 * Apply dynamic data.
	 *
	 * @param array<int|string, string> $data Regex match; `0` holds the dynamic image URL.
	 *
	 * @return string|list<string>|false|void
	 */
	public function apply_images( $data ) {
		if ( ! isset( $data[0] ) ) {
			return;
		}

		$data  = self::query_string_to_array( $data[0] );
		$value = $this->get_image( $data );

		return $value;
	}

	/**
	 * Apply dynamic image.
	 *
	 * @param array $data Query array.
	 * @phpstan-param DynamicQuery $data
	 *
	 * @return string|list<string>|false
	 */
	public function get_image( $data ) {
		$value = OTTER_BLOCKS_URL . 'assets/images/placeholder.jpg';

		$id = ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( isset( $data['context'] ) && 'query' === $data['context'] ) ) ? (int) get_the_ID() : get_queried_object_id();

		if ( isset( $data['context'] ) && ( 'query' === $data['context'] || ( is_singular() && $data['context'] !== $id ) ) ) {
			$data['context'] = $id;
		}

		if ( empty( $data['context'] ) ) {
			$data['context'] = (int) get_the_ID();
		}

		if ( isset( $data['fallback'] ) && ! empty( $data['fallback'] ) ) {
			$value = esc_url( $data['fallback'] );
		}

		if ( ! isset( $data['type'] ) && empty( $data['type'] ) ) {
			return $value;
		}

		$server = \ThemeIsle\GutenbergBlocks\Server\Dynamic_Content_Server::instance();
		if ( ! in_array( $data['type'], array( 'logo', 'loggedInUser' ), true ) && ! $server->check_permission( (int) $data['context'] ) ) {
			return $value;
		}

		if ( 'product' === $data['type'] && ! empty( $data['id'] ) && ! $server->check_permission( (int) $data['id'] ) ) {
			return $value;
		}

		if ( 'featuredImage' === $data['type'] ) {
			$image = get_the_post_thumbnail_url( $data['context'] );

			if ( $image ) {
				$value = $image;
			}
		}

		if ( 'author' === $data['type'] ) {
			$author = get_post_field( 'post_author', $data['context'] );
			$value  = get_avatar_url( $author );
		}

		if ( 'loggedInUser' === $data['type'] ) {
			$user = get_current_user_id();

			if ( true === boolval( $user ) ) {
				$value = get_avatar_url( $user );
			}
		}

		if ( 'logo' === $data['type'] ) {
			$custom_logo_id = get_theme_mod( 'custom_logo' );

			if ( $custom_logo_id ) {
				$value = wp_get_attachment_image_url( $custom_logo_id, 'full' );
			}
		}

		$value = apply_filters( 'otter_blocks_evaluate_dynamic_content_media_content', $value, $data );

		return $value;
	}

	/**
	 * Apply dynamic data.
	 *
	 * @param array $data Dynamic request.
	 * @param bool  $magic_tags Is a request for Magic Tags.
	 * @phpstan-param DynamicQuery $data
	 *
	 * @return int|string|list<string>|false
	 */
	public function apply_data( $data, $magic_tags = false ) {
		$value = $this->get_data( $data, $magic_tags );

		if ( is_string( $value ) ) {
			// Post content already ran its own shortcodes, and its brackets may be CSS, where an entity is not decoded.
			$is_content = isset( $data['type'] ) && 'postContent' === $data['type'];
			$value      = $is_content ? $this->escape_comment_magic_tags( $value ) : $this->escape_resolved_value( $value );
		}

		if ( is_array( $value ) ) {
			$updated_value = array();
			foreach ( $value as $key => $val ) {
				$_value = $this->apply_formatting( $this->escape_resolved_value( $val ), $data );
				
				if ( isset( $data['default'] ) && false !== strpos( $data['default'], '<o-dynamic-link' ) ) {
					$link = $this->apply_dynamic_link( $data['default'], $key );
					if ( ! empty( $link ) ) {
						$_value = $this->wrap_in_link( $link, $_value );
					}
				}

				$updated_value[] = $_value;
			}
			return $updated_value;
		}

		if ( isset( $data['before'] ) || isset( $data['after'] ) ) {
			$value = $this->apply_formatting( $value, $data );
		}

		if ( isset( $data['default'] ) && false !== strpos( $data['default'], '<o-dynamic-link' ) ) {
			$link = $this->apply_dynamic_link( $data['default'] );
			return $this->wrap_in_link( $link, $value );
		}

		return $value;
	}

	/**
	 * Replace the text of each link in the markup.
	 *
	 * @param string           $link  Link markup.
	 * @param int|string|false $value Link text.
	 *
	 * @return string
	 */
	private function wrap_in_link( $link, $value ) {
		// A callback, so `$0` or `\0` in the value is not read as a backreference.
		return (string) preg_replace_callback(
			'/(<a.*?>).*?(<\/a>)/',
			function ( $m ) use ( $value ) {
				return $m[1] . $value . $m[2];
			},
			$link
		);
	}

	/**
	 * Apply formatting.
	 *
	 * @param int|string|false $value Dynamic value.
	 * @param array            $data Dynamic request.
	 * @phpstan-param DynamicQuery $data
	 *
	 * @return string
	 */
	public function apply_formatting( $value, $data ) {
		$markers = array();
		$before  = isset( $data['before'] ) ? $this->protect_markers( esc_html( $data['before'] ), $markers ) : '';
		$after   = isset( $data['after'] ) ? $this->protect_markers( esc_html( $data['after'] ), $markers ) : '';
		$value   = $this->join_resolved_values( array( $before, (string) $value, $after ) );

		return strtr( $this->escape_comment_magic_tags( $value ), $markers );
	}

	/**
	 * Get dynamic data.
	 *
	 * @param array $data Dynamic request.
	 * @param bool  $magic_tags Is a request for Magic Tags.
	 * @phpstan-param DynamicQuery $data
	 *
	 * @return int|string|list<string>|false The value, or what the `otter_blocks_evaluate_dynamic_content_text` filter returns.
	 */
	public function get_data( $data, $magic_tags ) {
		if ( ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || true === $magic_tags ) {
			if ( isset( $data['context'] ) && 'query' === $data['context'] ) {
				$data['context'] = get_the_ID();
			} else {
				/*
				* We use the queried object ID to make sure when posts are displayed inside other posts
				* the displayed post is being used as a source for the dynamic tags. Eg. Custom Layouts inside Neve.
				*/
				$data['context'] = get_queried_object_id();
			}
		} else {
			$data['default'] = '';
		}

		if ( ! isset( $data['type'] ) && isset( $data['default'] ) ) {
			return esc_html( $data['default'] );
		}

		if ( 'postID' === $data['type'] ) {
			return $data['context'];
		}

		if ( 'postTitle' === $data['type'] ) {
			return get_the_title( $data['context'] );
		}

		if ( 'postContent' === $data['type'] ) {
			return $this->get_content( $data );
		}

		if ( 'postExcerpt' === $data['type'] ) {
			return $this->get_excerpt( $data );
		}

		if ( 'postType' === $data['type'] ) {
			return get_post_type( $data['context'] );
		}

		if ( 'postStatus' === $data['type'] ) {
			return get_post_status( $data['context'] );
		}

		if ( 'siteTitle' === $data['type'] ) {
			return get_bloginfo( 'name' );
		}

		if ( 'siteTagline' === $data['type'] ) {
			return get_bloginfo( 'description' );
		}

		if ( 'authorName' === $data['type'] ) {
			return get_the_author_meta( 'display_name', intval( get_post_field( 'post_author', $data['context'] ) ) );
		}

		if ( 'authorDescription' === $data['type'] ) {
			return get_the_author_meta( 'description', intval( get_post_field( 'post_author', $data['context'] ) ) );
		}

		if ( 'loggedInUserName' === $data['type'] ) {
			return $this->get_loggedin_name( $data );
		}

		if ( 'loggedInUserDescription' === $data['type'] ) {
			return $this->get_loggedin_description( $data );
		}

		if ( 'loggedInUserEmail' === $data['type'] ) {
			return $this->get_loggedin_email( $data );
		}

		if ( 'archiveTitle' === $data['type'] ) {
			return $this->get_archive_title( $data );
		}

		if ( 'archiveDescription' === $data['type'] ) {
			return $this->get_archive_description( $data );
		}

		if ( 'date' === $data['type'] ) {
			return $this->get_current_date( $data );
		}

		if ( 'time' === $data['type'] ) {
			return $this->get_current_time( $data );
		}

		return apply_filters( 'otter_blocks_evaluate_dynamic_content_text', $data['default'], $data );
	}

	/**
	 * Get Content.
	 *
	 * @param array $data Dynamic Data.
	 * @phpstan-param DynamicData $data
	 *
	 * @return string
	 */
	public function get_content( $data ) {
		$data = $this->mark_exceptions( $data );
		$key  = $this->get_exception_key( $data );

		if ( isset( $data[ $key ] ) || isset( self::$rendering_content[ $key ] ) ) {
			return '';
		}

		// Static: nested tags are resolved by the hooked instance, not necessarily this one.
		self::$rendering_content[ $key ] = true;

		try {
			$content = get_the_content( null, false, $data['context'] );
			$content = apply_filters( 'the_content', str_replace( ']]>', ']]&gt;', $content ) );
		} finally {
			unset( self::$rendering_content[ $key ] );
		}

		return \ThemeIsle\GutenbergBlocks\Main::kses_blocks( $content );
	}

	/**
	 * Get Excerpt.
	 *
	 * @param array $data Dynamic Data.
	 * @phpstan-param DynamicData $data
	 *
	 * @return string
	 */
	public function get_excerpt( $data ) {
		$post    = get_post( $data['context'] );
		$excerpt = $post->post_excerpt; // Here we don't use get_the_excerpt() function as it causes an infinite loop.

		if ( empty( $excerpt ) ) {
			$data = $this->mark_exceptions( $data );
			$key  = $this->get_exception_key( $data, $post->ID );

			if ( ! isset( $data[ $key ] ) ) {
				remove_filter( 'render_block', array( $this, 'apply_dynamic_content' ), 10 );
				$excerpt = wp_trim_excerpt( '', $post );
				add_filter( 'render_block', array( $this, 'apply_dynamic_content' ), 10 );
			}
		}

		if ( isset( $data['length'] ) && ! empty( $data['length'] ) ) {
			$excerpt = substr( $excerpt, 0, intval( $data['length'] ) ) . '…';
		}

		if ( empty( $excerpt ) ) {
			return $data['default'];
		}

		return sanitize_text_field( $excerpt );
	}

	/**
	 * Get Logged-in User Name.
	 *
	 * @param array $data Dynamic Data.
	 * @phpstan-param DynamicData $data
	 *
	 * @return string
	 */
	public function get_loggedin_name( $data ) {
		$user_id = get_current_user_id();
		$default = isset( $data['default'] ) ? esc_html( $data['default'] ) : '';
		$user    = get_userdata( $user_id );

		if ( false === $user ) {
			$display_name = $default;
		} else {
			$display_name = $user->display_name;
		}

		return esc_html( $display_name );
	}

	/**
	 * Get Logged-in User Description.
	 *
	 * @param array $data Dynamic Data.
	 * @phpstan-param DynamicData $data
	 *
	 * @return string
	 */
	public function get_loggedin_description( $data ) {
		$user_id = get_current_user_id();
		$default = isset( $data['default'] ) ? esc_html( $data['default'] ) : '';
		$user    = get_userdata( $user_id );

		if ( false === $user ) {
			$description = $default;
		} else {
			$description = $user->description;
		}

		return esc_html( $description );
	}

	/**
	 * Get Logged-in User Email.
	 *
	 * @param array $data Dynamic Data.
	 * @phpstan-param DynamicData $data
	 *
	 * @return string
	 */
	public function get_loggedin_email( $data ) {
		$user    = wp_get_current_user();
		$default = isset( $data['default'] ) ? esc_html( $data['default'] ) : '';
		$email   = $user->user_email;

		if ( empty( $email ) ) {
			$email = $default;
		}

		return esc_html( $email );
	}

	/**
	 * Get Archive Title.
	 *
	 * @param array $data Dynamic Data.
	 * @phpstan-param DynamicData $data
	 *
	 * @return string
	 */
	public function get_archive_title( $data ) {
		$hide_prefix = isset( $data['hidePrefix'] ) && in_array( $data['hidePrefix'], array( 'true', '1' ), true );

		if ( $hide_prefix ) {
			add_filter( 'get_the_archive_title_prefix', '__return_empty_string' );
		}

		$title = get_the_archive_title();

		if ( $hide_prefix ) {
			remove_filter( 'get_the_archive_title_prefix', '__return_empty_string' );
		}

		return $title;
	}

	/**
	 * Get Archive Description.
	 *
	 * @param array $data Dynamic Data.
	 * @phpstan-param DynamicData $data
	 *
	 * @return string
	 */
	public function get_archive_description( $data ) {
		$description = get_the_archive_description();

		if ( empty( $description ) ) {
			$description = isset( $data['default'] ) ? esc_html( $data['default'] ) : '';
		}

		return wp_strip_all_tags( $description );
	}

	/**
	 * Get Current Date.
	 *
	 * @param array $data Dynamic Data.
	 * @phpstan-param DynamicData $data
	 *
	 * @return string
	 */
	public function get_current_date( $data ) {
		$format = get_option( 'date_format' );

		if ( isset( $data['dateFormat'] ) && ! empty( $data['dateFormat'] ) && 'default' !== $data['dateFormat'] && 'custom' !== $data['dateFormat'] ) {
			$format = esc_html( $data['dateFormat'] );
		}

		if ( isset( $data['dateCustom'] ) && ! empty( $data['dateCustom'] ) && isset( $data['dateFormat'] ) && 'custom' === $data['dateFormat'] ) {
			$format = esc_html( $data['dateCustom'] );
		}

		$date = gmdate( $format );

		return $date;
	}

	/**
	 * Get Current Date.
	 *
	 * @param array $data Dynamic Data.
	 * @phpstan-param DynamicData $data
	 *
	 * @return string
	 */
	public function get_current_time( $data ) {
		$format = get_option( 'time_format' );

		if ( isset( $data['timeFormat'] ) && ! empty( $data['timeFormat'] ) && 'default' !== $data['timeFormat'] && 'custom' !== $data['timeFormat'] ) {
			$format = esc_html( $data['timeFormat'] );
		}

		if ( isset( $data['timeCustom'] ) && ! empty( $data['timeCustom'] ) && isset( $data['timeFormat'] ) && 'custom' === $data['timeFormat'] ) {
			$format = esc_html( $data['timeCustom'] );
		}

		$time = gmdate( $format );

		return $time;
	}

	/**
	 * Convert Query String to Array.
	 *
	 * @param string $qry URL.
	 *
	 * @return array<array-key, string|null>|false Raw values by key, null for a key without `=`; false if there is no `=`.
	 */
	public static function query_string_to_array( $qry ) {
		$result = array();

		if ( strpos( $qry, '=' ) ) {
			if ( strpos( $qry, '?' ) !== false ) {
				$qry = str_replace( array( '&#038;', '&amp;' ), '&', $qry );
				$q   = wp_parse_url( $qry );
				$qry = isset( $q['query'] ) ? $q['query'] : $q['fragment'];
			}
		} else {
			return false;
		}

		foreach ( explode( '&', $qry ) as $couple ) {
			list ( $key, $val ) = array_pad( explode( '=', $couple ), 2, null );
			$result[ $key ]     = $val;
		}

		return $result;
	}

	/**
	 * Apply dynamic data.
	 *
	 * @param array    $data Dynamic request.
	 * @param int|null $key Optional key for multiple dynamic links in the same content.
	 * @phpstan-param DynamicQuery $data
	 *
	 * @return string|list<string>
	 */
	public function apply_link( $data, $key = null ) {
		$link = $this->get_link( $data );

		if ( empty( $link ) ) {
			$link = get_site_url();
		}

		$attrs = '';

		if ( isset( $data['target'] ) && '_blank' === $data['target'] ) {
			$attrs = 'target="_blank"';
		}

		if ( is_array( $link ) ) {
			$value = array();
			foreach ( $link as $link_item ) {
				$value[] = sprintf(
					'<a href="%s" %s>%s</a>',
					$this->esc_resolved_url( $link_item ),
					$attrs,
					wp_kses_post( $data['text'] )
				);
			}

			if ( null !== $key ) {
				return isset( $value[ $key ] ) ? $value[ $key ] : '';
			}

			return $value;
		}
		$value = sprintf(
			'<a href="%s" %s>%s</a>',
			$this->esc_resolved_url( $link ),
			$attrs,
			wp_kses_post( $data['text'] )
		);

		return $value;
	}

	/**
	 * Apply dynamic data for Buttons.
	 *
	 * @param array<int|string, string> $data Regex match; `0` holds the dynamic link.
	 *
	 * @return string|string[]|void
	 */
	public function apply_link_button( $data ) {
		if ( ! isset( $data[0] ) ) {
			return;
		}

		$data = explode( '#otterDynamicLink', $data[0] );
		$data = self::query_string_to_array( $data[1] );

		$link = $this->get_link( $data );

		if ( empty( $link ) ) {
			$link = get_site_url();
		}

		if ( is_array( $link ) ) {
			return array_map( array( $this, 'esc_resolved_url' ), $link );
		}

		return $this->esc_resolved_url( $link );
	}

	/**
	 * Escape a resolved URL, keeping its dynamic markers and shortcodes literal while it still decodes to the same URL.
	 *
	 * @param string $url Resolved URL.
	 * @return string
	 */
	private function esc_resolved_url( $url ) {
		return $this->escape_resolved_value( esc_url( $url ) );
	}

	/**
	 * Apply dynamic data.
	 *
	 * @param array|false $data Dynamic request.
	 * @phpstan-param DynamicQuery|false $data
	 *
	 * @return string|string[]|false|void
	 */
	public function get_link( $data ) {
		if ( ! isset( $data['type'] ) ) {
			return;
		}

		if ( isset( $data['context'] ) && 'query' === $data['context'] ) {
			$data['context'] = get_the_ID();
		} else {
			$data['context'] = get_queried_object_id();
		}

		if ( 'postURL' === $data['type'] ) {
			return get_the_permalink( $data['context'] );
		}

		if ( 'siteURL' === $data['type'] ) {
			return get_site_url();
		}

		if ( 'featuredImageURL' === $data['type'] ) {
			return wp_get_attachment_url( get_post_thumbnail_id( $data['context'] ) );
		}

		if ( 'authorURL' === $data['type'] ) {
			return get_author_posts_url( intval( get_post_field( 'post_author', $data['context'] ) ) );
		}

		if ( 'authorWebsite' === $data['type'] ) {
			return get_the_author_meta( 'url', intval( get_post_field( 'post_author', $data['context'] ) ) );
		}

		return apply_filters( 'otter_blocks_evaluate_dynamic_content_link', '', $data );
	}

	/**
	 * Mark the exceptions for Dynamic request.
	 *
	 * Features that are using complex functions like `get_content` (directly or indirectly) might not behave correctly in every situation.
	 * Based on the context, we decide if it is safe to use those functions..
	 *
	 * @param array $data Dynamic request.
	 * @phpstan-param DynamicData $data
	 * @return array Dynamic request with marked exceptions.
	 * @phpstan-return DynamicData
	 */
	public function mark_exceptions( $data ) {
		if ( 'postExcerpt' === $data['type'] || 'postContent' === $data['type'] ) {
			if (
				'valid' === apply_filters( 'product_neve_license_status', false ) &&
				class_exists( '\Neve_Pro\Modules\Custom_Layouts\Module' )
			) {
				$post = get_post( $data['context'] );
				if ( isset( $post ) && 'neve_custom_layouts' === $post->post_type ) {
					$key = $this->get_exception_key( $data, $post->ID );
					if ( $key ) {
						$data[ $key ] = true;
					}
				}
			}

			if ( 'postContent' === $data['type'] ) {

				// To do not trigger postContent action if the given content contains the postContent dynamic tag, because it will cause an infinite loop.
				$post = get_post( $data['context'] );
				if ( ! $post instanceof \WP_Post ) {
					return $data;
				}
				$content = get_the_content( null, false, $data['context'] );
				$matches = array();
				self::parse_dynamic_content_query( $content, $matches );
				if ( in_array( 'postContent', array_column( $matches, 'type' ), true ) ) {
					$key = $this->get_exception_key( $data, $post->ID );
					if ( $key ) {
						$data[ $key ] = true;
					}
				}
			}
		}

		if ( has_filter( 'otter_blocks_dynamic_content_exception' ) ) {

			/**
			 * Gather exceptions for Dynamic request from other plugins via hooks. Before merging the changes, we make sure that critical data is present.
			 */
			$data_exceptions = apply_filters( 'otter_blocks_dynamic_content_exception', $data );
			if (
				isset( $data_exceptions ) &&
				is_array( $data_exceptions )
			) {
				$merged = array_merge( $data, $data_exceptions );

				if ( isset( $merged['type'] ) && isset( $merged['context'] ) ) {
					$data = $merged;
				}
			}
		}

		return $data;
	}

	/**
	 * Get the exception key for Dynamic request.
	 *
	 * @param array    $data Dynamic request.
	 * @param int|null $post_id Post ID.
	 * @phpstan-param DynamicData $data
	 * @return string
	 */
	public function get_exception_key( $data, $post_id = null ) {
		if ( null == $post_id ) {
			$post = get_post( $data['context'] );
			if ( isset( $post ) ) {
				$post_id = $post->ID;
			}
		}

		return 'exception_dynamic_content_' . $data['type'] . '_' . $post_id;
	}

	/**
	 * The instance method for the static class.
	 * Defines and returns the instance of the static class.
	 *
	 * @static
	 * @since 1.2.0
	 * @access public
	 * @return Dynamic_Content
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
	 * @access public
	 * @since 1.2.0
	 * @return void
	 */
	public function __clone() {
		// Cloning instances of the class is forbidden.
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Cheatin&#8217; huh?', 'otter-blocks' ), '1.0.0' );
	}

	/**
	 * Disable unserializing of the class
	 *
	 * @access public
	 * @since 1.2.0
	 * @return void
	 */
	public function __wakeup() {
		// Unserializing instances of the class is forbidden.
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Cheatin&#8217; huh?', 'otter-blocks' ), '1.0.0' );
	}
}
