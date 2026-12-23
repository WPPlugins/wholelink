<?php
/**
 * Front-end output of linked blocks.
 *
 * @package Wholelink
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds an overlay link to the supported blocks that carry the wholelink attribute.
 */
class Wholelink_Renderer {

	const BLOCKS = array( 'core/group', 'core/column', 'core/cover', 'core/media-text' );

	// The heading underline is the default and is stored as no value.
	const HOVER_EFFECTS = array( 'lift', 'none' );

	const STYLE_HANDLE = 'wholelink';

	const NAME_WORDS = 12;

	// The Tag Processor consumes the closing tag of these together with their content.
	const ATOMIC_TAGS = array( 'IFRAME', 'NOEMBED', 'NOFRAMES', 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'XMP' );

	const POSITION_MARKER = 'data-wholelink-position';

	/**
	 * How many Query Loop post templates are being rendered around the current block.
	 *
	 * @var int
	 */
	private static $post_template_depth = 0;

	/**
	 * Blocks that get the link, as filtered on init.
	 *
	 * @var string[]
	 */
	private static $blocks = self::BLOCKS;

	/**
	 * Final output of the linked blocks rendered so far.
	 *
	 * @var string[]
	 */
	private static $linked_output = array();

	/**
	 * Hooks block registration, rendering and the stylesheet.
	 *
	 * @return void
	 */
	public static function init() {
		// Priority 1 runs after the theme's functions.php and before core registers its blocks.
		add_action( 'init', array( __CLASS__, 'load_supported_blocks' ), 1 );
		add_filter( 'register_block_type_args', array( __CLASS__, 'add_post_context' ), 10, 2 );
		// Core puts the page's own post into the context of top-level blocks, so "this post" also needs a post template around it.
		add_filter( 'render_block_data', array( __CLASS__, 'enter_post_template' ) );
		add_filter( 'render_block_core/post-template', array( __CLASS__, 'leave_post_template' ) );
		add_action( 'init', array( __CLASS__, 'register_style' ) );
	}

	/**
	 * Reads the supported blocks and hooks their render filters.
	 *
	 * @return void
	 */
	public static function load_supported_blocks() {
		/**
		 * Filters the blocks that can be made one link; blocks other than the defaults are untested.
		 *
		 * @param string[] $blocks Block names, by default core/group, core/column, core/cover and core/media-text.
		 */
		$blocks       = apply_filters( 'wholelink_supported_blocks', self::BLOCKS );
		self::$blocks = array_values( array_unique( array_filter( (array) $blocks, 'is_string' ) ) );

		// Per-block filters run after render_block's layout classes and after classic themes' Group inner container.
		foreach ( self::$blocks as $block_name ) {
			add_filter( 'render_block_' . $block_name, array( __CLASS__, 'render' ), 20, 3 );
		}
	}

	/**
	 * Lists the blocks that get the link.
	 *
	 * @return string[]
	 */
	public static function get_supported_blocks() {
		return self::$blocks;
	}

	/**
	 * Notes that a Query Loop post template starts rendering.
	 *
	 * @param array $parsed_block Parsed block.
	 * @return array
	 */
	public static function enter_post_template( $parsed_block ) {
		if ( isset( $parsed_block['blockName'] ) && 'core/post-template' === $parsed_block['blockName'] ) {
			++self::$post_template_depth;
		}
		return $parsed_block;
	}

	/**
	 * Notes that a Query Loop post template has finished rendering.
	 *
	 * @param string $block_content Rendered post template.
	 * @return string
	 */
	public static function leave_post_template( $block_content ) {
		self::$post_template_depth = max( 0, self::$post_template_depth - 1 );
		return $block_content;
	}

	/**
	 * Lets the supported blocks receive the post of a Query Loop iteration.
	 *
	 * @param array  $args       Block type arguments.
	 * @param string $block_name Block type name.
	 * @return array
	 */
	public static function add_post_context( $args, $block_name ) {
		if ( ! in_array( $block_name, self::$blocks, true ) ) {
			return $args;
		}

		$uses_context         = isset( $args['uses_context'] ) ? (array) $args['uses_context'] : array();
		$args['uses_context'] = array_values( array_unique( array_merge( $uses_context, array( 'postId', 'postType' ) ) ) );
		return $args;
	}

	/**
	 * Registers the front-end stylesheet.
	 *
	 * @return void
	 */
	public static function register_style() {
		wp_register_style( self::STYLE_HANDLE, WHOLELINK_PLUGIN_URL . 'assets/css/wholelink.css', array(), WHOLELINK_VERSION );
	}

	/**
	 * Adds the overlay link to a supported block that has a destination.
	 *
	 * @param string        $block_content Rendered block.
	 * @param array         $block         Parsed block.
	 * @param WP_Block|null $instance      Block instance.
	 * @return string
	 */
	public static function render( $block_content, $block, $instance = null ) {
		if ( ! in_array( $block['blockName'], self::$blocks, true ) || empty( $block['attrs']['wholelink'] ) || ! is_array( $block['attrs']['wholelink'] ) ) {
			return $block_content;
		}

		$settings = $block['attrs']['wholelink'];
		$post_id  = 0;
		if ( ! empty( $settings['post'] ) ) {
			$in_template = self::$post_template_depth > 0 && $instance instanceof WP_Block && isset( $instance->context['postId'] );
			$post_id     = $in_template ? (int) $instance->context['postId'] : 0;
			$url         = $post_id ? get_permalink( $post_id ) : '';
		} else {
			$url = isset( $settings['url'] ) && is_string( $settings['url'] ) ? $settings['url'] : '';
		}

		$url = esc_url( (string) $url );
		if ( '' === $url ) {
			return $block_content;
		}

		$tag = self::find_single_root( $block_content );
		if ( '' === $tag ) {
			return $block_content;
		}

		$processor = new WP_HTML_Tag_Processor( $block_content );
		$processor->next_tag();
		$processor->add_class( 'wholelink-is-linked' );
		if ( isset( $settings['hover'] ) && in_array( $settings['hover'], self::HOVER_EFFECTS, true ) ) {
			$processor->add_class( 'wholelink-hover-' . $settings['hover'] );
		}
		$html = $processor->get_updated_html();

		if ( ! preg_match( '#</' . preg_quote( $tag, '#' ) . '\s*>(?:\s|<!--.*?-->)*$#is', $html, $closer, PREG_OFFSET_CAPTURE ) ) {
			return $block_content;
		}

		wp_enqueue_style( self::STYLE_HANDLE );

		$anchor = self::build_anchor( $url, self::find_name( $settings, $post_id, $block_content, $url ), $settings );
		$offset = self::find_last_child_offset( $html );
		$output = substr_replace( $html, $anchor, -1 === $offset ? $closer[0][1] : $offset, 0 );

		self::$linked_output[] = $output;
		return $output;
	}

	/**
	 * Finds where the root's last child element starts, or returns -1 when there is none or the markup is unbalanced.
	 *
	 * @param string $html Rendered block with a single root.
	 * @return int
	 */
	private static function find_last_child_offset( $html ) {
		// Content holding the marker's text would be mistaken for the marker below.
		if ( false !== stripos( $html, self::POSITION_MARKER ) ) {
			return -1;
		}

		$processor = new WP_HTML_Tag_Processor( $html );
		$processor->next_tag();

		$depth     = 1;
		$has_child = false;
		while ( $depth > 0 && $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			if ( $processor->is_tag_closer() ) {
				--$depth;
				continue;
			}
			if ( 1 === $depth ) {
				$has_child = $processor->set_bookmark( 'last_child' );
			}
			$tag = $processor->get_tag();
			if ( ! WP_HTML_Processor::is_void( $tag ) && ! $processor->has_self_closing_flag() && ! in_array( $tag, self::ATOMIC_TAGS, true ) ) {
				++$depth;
			}
		}

		if ( 0 !== $depth || ! $has_child || ! $processor->seek( 'last_child' ) ) {
			return -1;
		}

		// The HTML API has no offsets, but a new attribute lands right after the tag name.
		$tag = $processor->get_tag();
		$processor->set_attribute( self::POSITION_MARKER, true );
		return strpos( $processor->get_updated_html(), ' ' . self::POSITION_MARKER ) - strlen( $tag ) - 1;
	}

	/**
	 * Names the tag of the one element that wraps the whole output, or returns an empty string.
	 *
	 * @param string $html Rendered block.
	 * @return string
	 */
	private static function find_single_root( $html ) {
		$processor = new WP_HTML_Tag_Processor( $html );
		if ( 0 !== strpos( ltrim( $html ), '<' ) || ! $processor->next_tag() ) {
			return '';
		}

		$tag   = $processor->get_tag();
		$depth = 1;
		while ( $depth > 0 && $processor->next_tag(
			array(
				'tag_name'    => $tag,
				'tag_closers' => 'visit',
			)
		) ) {
			$depth += $processor->is_tag_closer() ? -1 : 1;
		}

		// Any tag after the root closes means a second root element.
		if ( 0 !== $depth || $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			return '';
		}
		return $tag;
	}

	/**
	 * Builds the empty anchor that CSS stretches over the block.
	 *
	 * @param string $url      Escaped destination.
	 * @param string $name     Accessible name.
	 * @param array  $settings Block link settings.
	 * @return string
	 */
	private static function build_anchor( $url, $name, $settings ) {
		$attributes = ' aria-label="' . esc_attr( $name ) . '"';

		$rel = array();
		if ( ! empty( $settings['newTab'] ) ) {
			$attributes .= ' target="_blank"';
			$rel[]       = 'noopener';
		}
		if ( ! empty( $settings['nofollow'] ) ) {
			$rel[] = 'nofollow';
		}
		if ( ! empty( $settings['sponsored'] ) ) {
			$rel[] = 'sponsored';
		}
		if ( $rel ) {
			$attributes .= ' rel="' . esc_attr( implode( ' ', $rel ) ) . '"';
		}

		// Shortcodes run after blocks in the_content, also inside attributes, so an encoded bracket keeps them out.
		return str_replace( '[', '&#91;', '<a class="wholelink-link" href="' . $url . '"' . $attributes . '></a>' );
	}

	/**
	 * Picks the accessible name: label, post title, first heading, text, image alt text, then the address.
	 *
	 * @param array  $settings      Block link settings.
	 * @param int    $post_id       Linked post, or 0 for a URL link.
	 * @param string $block_content Rendered block.
	 * @param string $url           Escaped destination.
	 * @return string
	 */
	private static function find_name( $settings, $post_id, $block_content, $url ) {
		$block_content = self::prepare_text( self::remove_linked_blocks( $block_content ) );

		$candidates = array();
		if ( isset( $settings['label'] ) && is_string( $settings['label'] ) ) {
			$candidates[] = $settings['label'];
		}
		if ( $post_id ) {
			$candidates[] = get_the_title( $post_id );
		}
		// The HTML API in WordPress 6.5 cannot read text, so the heading is found with a pattern.
		if ( preg_match( '#<h([1-6])\b[^>]*>(.*?)</h\1\s*>#is', $block_content, $heading ) ) {
			$candidates[] = $heading[2];
		}
		$candidates[] = wp_trim_words( $block_content, self::NAME_WORDS, '' );

		$images = new WP_HTML_Tag_Processor( $block_content );
		while ( $images->next_tag( 'img' ) ) {
			$candidates[] = (string) $images->get_attribute( 'alt' );
		}

		foreach ( $candidates as $candidate ) {
			$name = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( self::prepare_text( $candidate ) ) ) );
			if ( '' !== $name ) {
				return $name;
			}
		}
		return preg_replace( '#^[a-z][a-z0-9+.-]*://#i', '', $url );
	}

	/**
	 * Drops the nested linked blocks, whose text names their own links.
	 *
	 * @param string $block_content Rendered block.
	 * @return string
	 */
	private static function remove_linked_blocks( $block_content ) {
		if ( false === strpos( $block_content, 'wholelink-is-linked' ) ) {
			return $block_content;
		}
		return str_replace( self::$linked_output, '', $block_content );
	}

	/**
	 * Removes shortcodes and keeps words apart where removing tags would join them.
	 *
	 * @param string $text Text or HTML.
	 * @return string
	 */
	private static function prepare_text( $text ) {
		return strip_shortcodes( preg_replace( '#<br\b|</(?:p|div|li|td|th|h[1-6]|figcaption)\b#i', ' $0', $text ) );
	}
}
