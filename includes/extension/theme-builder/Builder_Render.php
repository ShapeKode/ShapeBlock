<?php
namespace ShapeBlock\Extension\ThemeBuilder;

/**
 * Theme Builder — frontend rendering.
 *
 * Replaces the active (classic) theme's header and footer with the matching
 * builder template. The replacement leans on a WordPress core detail: both
 * get_header() and get_footer() fire their action and then call
 * locate_template( [...], true, $load_once = true ) — i.e. require_once. So if
 * we render our own markup inside the hook and then pre-require the theme's
 * own header.php / footer.php into a discarded buffer, core's subsequent
 * require_once becomes a no-op and the theme part never visibly renders.
 *
 * Resolution is location-agnostic and reads from the template-type registry,
 * so wiring a future type into get_header-like output is a small addition.
 *
 * @package ShapeBlock
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Builder_Render {

	/**
	 * Resolved post id per location for the current request. null = not resolved
	 * yet, false = resolved to "nothing matches".
	 *
	 * @var array<string,int|false|null>
	 */
	private $resolved = array();

	/**
	 * Pre-rendered HTML per location. We render in the get_header/get_footer hook
	 * (before wp_head() runs) so block styles enqueue in time for the document
	 * <head>, then the template wrapper just echoes the cached markup.
	 *
	 * @var array<string,string>
	 */
	private $output = array();

	public static function instance() {
		static $instance = null;
		if ( null === $instance ) {
			$instance = new self();
		}
		return $instance;
	}

	public function __construct() {
		// Classic themes: take over get_header() / get_footer().
		add_action( 'get_header', array( $this, 'maybe_override_header' ) );
		add_action( 'get_footer', array( $this, 'maybe_override_footer' ) );

		// Block (FSE) themes: replace the header/footer template-part blocks.
		add_filter( 'pre_render_block', array( $this, 'maybe_replace_template_part' ), 10, 2 );

		add_shortcode( 'shapeblock_builder', array( $this, 'shortcode' ) );

		// Front-end admin bar: edit links for the templates this page shows.
		add_action( 'admin_bar_menu', array( $this, 'admin_bar_templates' ), 81 );

		// Block editor: the CSS the site applies to this content, so it looks the same while edited.
		add_action( 'enqueue_block_assets', array( $this, 'editor_css' ) );
	}

	/**
	 * In the block editor, apply the CSS that the site applies to the content
	 * being edited: style elements written into the content itself (a Custom
	 * HTML block) and into the header and footer templates shown around it.
	 * On the site those load with the page; the editor would otherwise leave
	 * them out, so the content looked different while it was edited. Only what
	 * is inside style elements is used; nothing else from the markup runs.
	 *
	 * @return void
	 */
	public function editor_css() {
		if ( ! is_admin() || ! function_exists( 'shapeblock_is_block_editor_screen' ) || ! shapeblock_is_block_editor_screen() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which post the editor shows, read only.
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$css = array();
		if ( \ShapeBlock\Extension\ThemeBuilder\Theme_Builder::POST_TYPE !== get_post_type( $post_id ) ) {
			foreach ( array( 'header', 'footer' ) as $type ) {
				$template = $this->editor_location_post( $type, $post_id );
				if ( $template ) {
					$css[] = self::style_text( get_post_field( 'post_content', $template ) );
				}
			}
		}
		$css[] = self::style_text( get_post_field( 'post_content', $post_id ) );
		$css   = trim( implode( "\n", array_filter( $css ) ) );
		if ( '' === $css ) {
			return;
		}
		// Rules written for the site wrapper also reach the editor canvas.
		$css = preg_replace( '/\.wp-site-blocks(?![\w-])/', ':is(.wp-site-blocks, .editor-styles-wrapper)', $css );
		$css = wp_strip_all_tags( $css );

		wp_register_style( 'shapeblock-editor-content-css', false, array(), SHAPEBLOCK_VERSION );
		wp_enqueue_style( 'shapeblock-editor-content-css' );
		wp_add_inline_style( 'shapeblock-editor-content-css', $css );
	}

	/**
	 * The CSS inside the style elements of some markup.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	private static function style_text( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return '';
		}
		$css       = array();
		$processor = new \WP_HTML_Tag_Processor( $content );
		while ( $processor->next_tag( array( 'tag_name' => 'STYLE' ) ) ) {
			$css[] = $processor->get_modifiable_text();
		}
		return implode( "\n", $css );
	}

	/**
	 * The header or footer template the site shows around a post (the same
	 * choice the front end makes, judged for that post).
	 *
	 * @param string $type    header or footer.
	 * @param int    $post_id Post being edited.
	 * @return int|false
	 */
	private function editor_location_post( $type, $post_id ) {
		$query = new \WP_Query(
			array(
				'post_type'      => \ShapeBlock\Extension\ThemeBuilder\Theme_Builder::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
				'fields'         => 'ids',
			)
		);
		if ( empty( $query->posts ) ) {
			return false;
		}
		update_meta_cache( 'post', $query->posts );
		$best      = false;
		$best_rank = 0;
		foreach ( $query->posts as $id ) {
			if ( $type !== get_post_meta( $id, \ShapeBlock\Extension\ThemeBuilder\Theme_Builder::META_TYPE, true ) ) {
				continue;
			}
			$rank = \ShapeBlock\Extension\ThemeBuilder\Builder_Conditions::match_rank_for_post( \ShapeBlock\Extension\ThemeBuilder\Theme_Builder::get_post_conditions( $id ), $post_id );
			if ( $rank > $best_rank ) {
				$best      = (int) $id;
				$best_rank = $rank;
			}
		}
		return $best;
	}

	/**
	 * Add an "Edit Template" menu to the front-end admin bar, listing the
	 * templates the current page shows, each linking to its editor.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar.
	 * @return void
	 */
	public function admin_bar_templates( $wp_admin_bar ) {
		if ( is_admin() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$templates = array();
		foreach ( array( 'header', 'footer' ) as $type ) {
			$post_id = $this->get_location_post( $type );
			if ( $post_id ) {
				$templates[ (int) $post_id ] = $type;
			}
		}

		/**
		 * Filter the templates the current page shows, for the admin bar.
		 *
		 * @param array<int,string> $templates Template post id => template type slug.
		 */
		$templates = (array) apply_filters( 'shapeblock_builder_page_templates', $templates );

		$items = array();
		foreach ( $templates as $post_id => $type ) {
			$post_id = (int) $post_id;
			if ( $post_id && current_user_can( 'edit_post', $post_id ) ) {
				$items[ $post_id ] = (string) $type;
			}
		}
		if ( ! $items ) {
			return;
		}

		$wp_admin_bar->add_node(
			array(
				'id'    => 'shapeblock-templates',
				'title' => esc_html__( 'Edit Template', 'shapeblock' ),
				'href'  => get_edit_post_link( (int) array_key_first( $items ), 'raw' ),
			)
		);
		foreach ( $items as $post_id => $type ) {
			$title = get_the_title( $post_id );
			$wp_admin_bar->add_node(
				array(
					'parent' => 'shapeblock-templates',
					'id'     => 'shapeblock-template-' . $post_id,
					'title'  => esc_html(
						sprintf(
							/* translators: 1: template type, e.g. Header. 2: template title. */
							__( '%1$s: %2$s', 'shapeblock' ),
							\ShapeBlock\Extension\ThemeBuilder\Theme_Builder::get_type_label( $type ),
							'' !== $title ? $title : __( '(no title)', 'shapeblock' )
						)
					),
					'href'   => get_edit_post_link( $post_id, 'raw' ),
				)
			);
		}
	}

	/**
	 * Block-theme replacement: swap the matching builder template in for the
	 * theme's `core/template-part` header/footer.
	 *
	 * Block themes render header/footer as template parts (area/slug =
	 * header|footer) rather than calling get_header()/get_footer(). Returning a
	 * non-null value from pre_render_block short-circuits the part's render.
	 *
	 * @param string|null $pre   Pre-rendered content, or null to render normally.
	 * @param array       $block Parsed block.
	 * @return string|null
	 */
	public function maybe_replace_template_part( $pre, $block ) {
		// Leave the editor / REST previews showing the real theme parts.
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $pre;
		}

		if ( empty( $block['blockName'] ) || 'core/template-part' !== $block['blockName'] ) {
			return $pre;
		}

		$attrs = isset( $block['attrs'] ) ? $block['attrs'] : array();
		$area  = isset( $attrs['area'] ) ? $attrs['area'] : '';
		$slug  = isset( $attrs['slug'] ) ? $attrs['slug'] : '';

		$type = '';
		if ( 'header' === $area || 'header' === $slug ) {
			$type = 'header';
		} elseif ( 'footer' === $area || 'footer' === $slug ) {
			$type = 'footer';
		}

		if ( ! $type || ! \ShapeBlock\Extension\ThemeBuilder\Theme_Builder::is_valid_type( $type ) ) {
			return $pre;
		}

		$post_id = $this->get_location_post( $type );
		if ( ! $post_id ) {
			return $pre;
		}

		// Escaped like every other consumer of a rendered template.
		return wp_kses( $this->render_post( $post_id, $type ), \ShapeBlock\Frontend\Helper::template_allowed_html() );
	}

	/**
	 * Resolve the best-matching builder post id for a location, cached per request.
	 *
	 * @param string $type Template type slug (e.g. header, footer).
	 * @return int|false
	 */
	public function get_location_post( $type ) {
		if ( array_key_exists( $type, $this->resolved ) && null !== $this->resolved[ $type ] ) {
			return $this->resolved[ $type ];
		}

		$this->resolved[ $type ] = $this->find_matching_post( $type );
		return $this->resolved[ $type ];
	}

	/**
	 * Find the published builder post of $type whose display conditions fit the
	 * current request most closely (most recently modified among equals).
	 *
	 * @return int|false
	 */
	private function find_matching_post( $type ) {
		if ( ! \ShapeBlock\Extension\ThemeBuilder\Theme_Builder::is_valid_type( $type ) ) {
			return false;
		}

		/*
		 * The ids come back without any meta condition on the query, and the type
		 * is matched in PHP afterwards. A meta_query would make the database JOIN
		 * and filter on an unindexed meta value; here update_meta_cache() fetches
		 * the meta for the whole (small, capped) set in one go and the comparison
		 * costs nothing. It also keeps the query plain enough to stay fast on a
		 * site with a lot of postmeta.
		 */
		$query = new \WP_Query(
			array(
				'post_type'      => \ShapeBlock\Extension\ThemeBuilder\Theme_Builder::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
				'fields'         => 'ids',
			)
		);

		if ( empty( $query->posts ) ) {
			return false;
		}

		update_meta_cache( 'post', $query->posts );

		// The most specific match wins (a Front Page header over an Entire Site
		// one); among equally specific ones, the most recently modified, as the
		// list is ordered.
		$best      = false;
		$best_rank = 0;
		foreach ( $query->posts as $post_id ) {
			if ( $type !== get_post_meta( $post_id, \ShapeBlock\Extension\ThemeBuilder\Theme_Builder::META_TYPE, true ) ) {
				continue;
			}

			$conditions = \ShapeBlock\Extension\ThemeBuilder\Theme_Builder::get_post_conditions( $post_id );
			$rank       = \ShapeBlock\Extension\ThemeBuilder\Builder_Conditions::match_rank( $conditions );
			if ( $rank > $best_rank ) {
				$best      = (int) $post_id;
				$best_rank = $rank;
			}
		}

		return $best;
	}

	public function maybe_override_header() {
		if ( is_admin() || ! $this->get_location_post( 'header' ) ) {
			return;
		}

		// Render now (before wp_head) so block styles enqueue for the <head>.
		// Escaped here, once, against the same allowlist the Templates shortcode
		// uses, so every consumer of $this->output gets escaped markup.
		$builder_header = wp_kses( $this->render_location( 'header' ), \ShapeBlock\Frontend\Helper::template_allowed_html() );
		$this->output['header'] = $builder_header;

		// Theme has no header.php (unusual for a classic theme) — fall back to
		// our own complete document opening.
		if ( '' === locate_template( array( 'header.php' ), false ) ) {
			require SHAPEBLOCK_PL_PATH . 'includes/extension/theme-builder/templates/header.php';
			return;
		}

		/*
		 * Run the theme's own header.php and swap only its <header> region for the
		 * builder header. Keeping the rest of header.php preserves the theme's
		 * document opening AND its content wrapper divs (e.g. #page/.main-contain/
		 * .container/#content), which only close back in footer.php — discarding
		 * the whole file would leave the page body without its layout wrapper.
		 *
		 * The swap happens in the output buffer's own callback, so the theme's
		 * markup is transformed on its way out instead of being read into a
		 * variable and echoed. That matters: a theme's header.php emits the
		 * doctype, the document head and its enqueued assets, and there is no
		 * escaping function that can be applied to a document opening without
		 * destroying it. This way nothing here echoes an unescaped string — the
		 * theme prints its own template exactly as get_header() would, and the
		 * only content this plugin contributes is $builder_header, escaped above.
		 */
		$builder = $builder_header;
		ob_start(
			function ( $theme_header ) use ( $builder ) {
				return $this->replace_region( $theme_header, $builder, 'header' );
			}
		);
		locate_template( array( 'header.php' ), true, true );
		ob_end_flush();
	}

	public function maybe_override_footer() {
		if ( is_admin() || ! $this->get_location_post( 'footer' ) ) {
			return;
		}

		// Escaped once, as the header is above.
		$builder_footer = wp_kses( $this->render_location( 'footer' ), \ShapeBlock\Frontend\Helper::template_allowed_html() );
		$this->output['footer'] = $builder_footer;

		if ( '' === locate_template( array( 'footer.php' ), false ) ) {
			require SHAPEBLOCK_PL_PATH . 'includes/extension/theme-builder/templates/footer.php';
			return;
		}

		/*
		 * Mirror of the header: keep the theme's footer.php (its structural wrapper
		 * closes, the single wp_footer() and the closing body/html tags) and swap
		 * only its <footer> region, in the buffer callback for the same reason.
		 */
		$builder = $builder_footer;
		ob_start(
			function ( $theme_footer ) use ( $builder ) {
				return $this->replace_region( $theme_footer, $builder, 'footer' );
			}
		);
		locate_template( array( 'footer.php' ), true, true );
		ob_end_flush();
	}

	/**
	 * Swap the theme template's <header>/<footer> element for the builder markup
	 * while preserving everything else it emitted (document opening, content
	 * wrapper divs, the single wp_head()/wp_footer() output and closing tags).
	 *
	 * substr splicing (not preg_replace replacement) is used so `$`/`\` byte
	 * sequences in the builder markup are inserted verbatim.
	 *
	 * @param string $theme_html Captured output of the theme's header.php/footer.php.
	 * @param string $builder    Rendered builder location HTML.
	 * @param string $tag        Region element to replace: 'header' or 'footer'.
	 * @return string
	 */
	private function replace_region( $theme_html, $builder, $tag ) {
		$quoted = preg_quote( $tag, '#' );
		if ( preg_match( '#<' . $quoted . '\b[^>]*>.*?</' . $quoted . '>#is', $theme_html, $m, PREG_OFFSET_CAPTURE ) ) {
			$start = $m[0][1];
			$len   = strlen( $m[0][0] );
			return substr( $theme_html, 0, $start ) . $builder . substr( $theme_html, $start + $len );
		}

		// No <header>/<footer> element found — inject at a safe balanced point so
		// the theme structure is preserved.
		if ( 'footer' === $tag ) {
			$pos = stripos( $theme_html, '</body>' );
			if ( false !== $pos ) {
				return substr( $theme_html, 0, $pos ) . $builder . substr( $theme_html, $pos );
			}
		} elseif ( preg_match( '#<body\b[^>]*>#i', $theme_html, $bm, PREG_OFFSET_CAPTURE ) ) {
			$at = $bm[0][1] + strlen( $bm[0][0] );
			return substr( $theme_html, 0, $at ) . $builder . substr( $theme_html, $at );
		}

		return $theme_html . $builder;
	}

	/**
	 * Return the pre-rendered HTML for a location (used by the template wrappers).
	 */
	public function get_output( $type ) {
		return isset( $this->output[ $type ] ) ? $this->output[ $type ] : '';
	}

	/**
	 * Render the matching builder template for a location, wrapped for styling.
	 *
	 * @param string $type Template type slug.
	 */
	public function render_location( $type ) {
		$post_id = $this->get_location_post( $type );
		if ( ! $post_id ) {
			return '';
		}

		return $this->render_post( $post_id, $type );
	}

	/**
	 * Render a builder post's stored block content for the frontend.
	 *
	 * @param int    $post_id Builder post id.
	 * @param string $type    Location type, used for the wrapper class.
	 */
	public function render_post( $post_id, $type = '' ) {
		$post = get_post( $post_id );
		if ( ! $post || \ShapeBlock\Extension\ThemeBuilder\Theme_Builder::POST_TYPE !== $post->post_type ) {
			return '';
		}

		$content = $post->post_content;
		$content = do_blocks( $content );
		// Core's Shortcode block runs its content through wpautop(), which leaves a
		// shortcode wrapped in <p>. On the_content, shortcode_unautop() strips that
		// wrapper before do_shortcode() runs; mirror that order here, otherwise a
		// shortcode returning a block-level element produces <p><div>…</div></p>
		// and the browser repairs it into stray empty paragraphs.
		$content = shortcode_unautop( $content );
		$content = do_shortcode( $content );

		// Blocks and shortcodes (a form plugin, for one) may print their CSS as a
		// style element in the markup. Every consumer escapes this output against
		// the template allowlist, which drops that element but keeps its text, so
		// the CSS would show on the page as code. It is taken out here and loaded
		// as a stylesheet instead.
		wp_register_style( 'shapeblock-builder-inline', false, array(), SHAPEBLOCK_VERSION );
		wp_enqueue_style( 'shapeblock-builder-inline' );
		$content = \ShapeBlock\Frontend\Helper::move_block_css( $content, 'shapeblock-builder-inline' );

		$type = $type ? $type : \ShapeBlock\Extension\ThemeBuilder\Theme_Builder::get_post_type_slug( $post_id );

		return sprintf(
			'<div class="%1$s">%2$s</div>',
			esc_attr( 'shapeblock-builder-' . sanitize_html_class( $type ) ),
			$content
		);
	}

	/**
	 * [shapeblock_builder id="123"] — render a builder template anywhere.
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'shapeblock_builder' );
		$id   = absint( $atts['id'] );
		if ( ! $id ) {
			return '';
		}

		// A template that is still a draft, private or trashed must not reach
		// a visitor just because someone knows its id.
		if ( 'publish' !== get_post_status( $id ) ) {
			return '';
		}

		// A template that contains its own shortcode would recurse until PHP stops it.
		if ( isset( self::$rendering[ $id ] ) ) {
			return '';
		}
		self::$rendering[ $id ] = true;
		$html                   = $this->render_post( $id );
		unset( self::$rendering[ $id ] );

		return wp_kses( $html, \ShapeBlock\Frontend\Helper::template_allowed_html() );
	}

	/**
	 * Builder templates currently being rendered by the shortcode, keyed by id.
	 *
	 * @var array<int,bool>
	 */
	private static $rendering = array();
}
