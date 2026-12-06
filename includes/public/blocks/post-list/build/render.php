<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
return ( function ( $attributes, $content, $block ) {

/**
 * Server-side render for the Post List block.
 *
 * The latest posts as a simple list: a thumbnail on the left or right (or none,
 * or a number), the categories and the date above the title, and an optional
 * excerpt. Settings that change per device are custom properties on the list,
 * so the stylesheet does the layout.
 */

$H = '\ShapeBlock\Frontend\Helper';

$unique_id = ! empty( $attributes['blockId'] ) ? sanitize_html_class( (string) $attributes['blockId'] ) : '';
if ( '' === $unique_id ) {
	$unique_id = 'shapeblock-post-list-' . substr( md5( wp_json_encode( $attributes ) ), 0, 6 );
}

$pick = function ( $key, $allowed, $fallback ) use ( $attributes ) {
	return isset( $attributes[ $key ] ) && in_array( $attributes[ $key ], $allowed, true ) ? $attributes[ $key ] : $fallback;
};
$on   = function ( $key, $fallback ) use ( $attributes ) {
	return isset( $attributes[ $key ] ) ? (bool) $attributes[ $key ] : $fallback;
};
$int  = function ( $key, $fallback, $min, $max ) use ( $attributes ) {
	$v = isset( $attributes[ $key ] ) && is_numeric( $attributes[ $key ] ) ? (int) $attributes[ $key ] : $fallback;
	return max( $min, min( $max, $v ) );
};

$layout     = $pick( 'layout', array( 'image-left', 'image-right', 'text', 'numbered' ), 'image-left' );
$title_tag  = $pick( 'titleTag', array( 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div' ), 'h3' );
$order_by   = $pick( 'orderBy', array( 'date', 'modified', 'title', 'comment_count', 'rand' ), 'date' );
$order      = $pick( 'order', array( 'desc', 'asc' ), 'desc' );
$image_size = $pick( 'imageSize', array_merge( array( 'full' ), get_intermediate_image_sizes() ), 'medium' );
$per_page   = $int( 'perPage', 5, 1, 50 );
$offset     = $int( 'offset', 0, 0, 100 );
$lines      = $int( 'titleLines', 2, 0, 4 );
$words      = $int( 'excerptLength', 14, 1, 80 );
$has_image  = in_array( $layout, array( 'image-left', 'image-right' ), true );

// The query: published posts, optionally from some categories, never the post being read.
$args = array(
	'post_type'           => 'post',
	'post_status'         => 'publish',
	'posts_per_page'      => $per_page,
	'offset'              => $offset,
	'orderby'             => $order_by,
	'order'               => strtoupper( $order ),
	'ignore_sticky_posts' => true,
	'no_found_rows'       => true,
);
$cat_ids = array();
foreach ( isset( $attributes['categories'] ) && is_array( $attributes['categories'] ) ? $attributes['categories'] : array() as $cat ) {
	if ( is_numeric( $cat ) && (int) $cat > 0 ) {
		$cat_ids[] = (int) $cat;
	}
}
if ( $cat_ids ) {
	$args['category__in'] = $cat_ids;
}
// The post being read is left out by asking for one post more and skipping it
// in the loop, rather than with an exclusion in the query (which makes the
// database read rows only to throw them away).
$skip_id = ( $on( 'excludeCurrent', true ) && is_singular( 'post' ) ) ? (int) get_queried_object_id() : 0;
if ( $skip_id ) {
	$args['posts_per_page'] = $per_page + 1;
}
$query = new \WP_Query( $args );
if ( $skip_id ) {
	$query->posts = array_slice(
		array_values(
			array_filter(
				$query->posts,
				function ( $post ) use ( $skip_id ) {
					return (int) $post->ID !== $skip_id;
				}
			)
		),
		0,
		$per_page
	);
	$query->post_count = count( $query->posts );
}

$is_editor = defined( 'REST_REQUEST' ) && REST_REQUEST;
if ( ! $query->have_posts() ) {
	if ( $is_editor ) {
		echo '<p class="shapeblock-post-list__empty">' . esc_html__( 'No posts found. Publish a post or choose other categories.', 'shapeblock' ) . '</p>';
	}
	return;
}

// ---------------------------------------------------------------------------
// Inline styles.
// ---------------------------------------------------------------------------
$selector     = '.shapeblock-post-list-wrap.' . $unique_id;
$style_handle = 'shapeblock-post-list-style';

$len   = function ( $key ) use ( $attributes, $H ) {
	if ( ! isset( $attributes[ $key ] ) || '' === $attributes[ $key ] || null === $attributes[ $key ] ) {
		return '';
	}
	return $H::ensure_unit( $attributes[ $key ] );
};
$col   = function ( $key ) use ( $attributes, $H ) {
	return ! empty( $attributes[ $key ] ) && is_string( $attributes[ $key ] ) ? $H::sanitize_css_color( $attributes[ $key ], '' ) : '';
};
$typo  = function ( $obj ) use ( $H ) {
	$out = array();
	if ( empty( $obj ) || ! is_array( $obj ) ) {
		return $out;
	}
	$keywords = array(
		'fontWeight'    => array( '100', '200', '300', '400', '500', '600', '700', '800', '900', 'normal', 'bold' ),
		'fontStyle'     => array( 'normal', 'italic' ),
		'textTransform' => array( 'none', 'uppercase', 'lowercase', 'capitalize' ),
	);
	$props    = array( 'fontFamily' => 'font-family', 'fontWeight' => 'font-weight', 'fontStyle' => 'font-style', 'textTransform' => 'text-transform', 'lineHeight' => 'line-height' );
	foreach ( $props as $key => $prop ) {
		if ( ! isset( $obj[ $key ] ) || '' === $obj[ $key ] ) {
			continue;
		}
		$v = (string) $obj[ $key ];
		if ( isset( $keywords[ $key ] ) ) {
			if ( in_array( $v, $keywords[ $key ], true ) ) {
				$out[ $prop ] = $v;
			}
		} elseif ( 'lineHeight' === $key ) {
			if ( preg_match( '/^[0-9]*[.]?[0-9]+(px|em|rem|%)?$/', $v ) ) {
				$out[ $prop ] = $v;
			}
		} else {
			$family = preg_replace( "/[^A-Za-z0-9 ,'\"_-]/", '', $v );
			if ( '' !== $family ) {
				$out[ $prop ] = $family;
			}
		}
	}
	foreach ( array( 'fontSize' => 'font-size', 'letterSpacing' => 'letter-spacing' ) as $key => $prop ) {
		if ( isset( $obj[ $key ] ) && '' !== $obj[ $key ] ) {
			$out[ $prop ] = $H::ensure_unit( $obj[ $key ] );
		}
	}
	return $out;
};
$pad   = function ( $obj ) use ( $H ) {
	$out = array();
	if ( empty( $obj ) || ! is_array( $obj ) ) {
		return $out;
	}
	foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
		if ( isset( $obj[ $side ] ) && '' !== $obj[ $side ] ) {
			$out[ 'padding-' . $side ] = $H::ensure_unit( $obj[ $side ] );
		}
	}
	return $out;
};
$rule  = function ( $sub, $decls ) use ( $selector, $H ) {
	$d = $H::get_inline_styles( $decls );
	return '' !== $d ? $selector . $sub . '{' . $d . '}' : '';
};
// Settings that change per device, as custom properties on the list.
$device_vars = function ( $suffix ) use ( $attributes, $len ) {
	$v = array();
	foreach ( array( 'itemGap' => '--sbpl-gap', 'imageWidth' => '--sbpl-img-w', 'imageGap' => '--sbpl-img-gap' ) as $key => $var ) {
		if ( '' !== $len( $key . $suffix ) ) {
			$v[ $var ] = $len( $key . $suffix );
		}
	}
	$cols = isset( $attributes[ 'columns' . $suffix ] ) ? absint( $attributes[ 'columns' . $suffix ] ) : 0;
	if ( $cols > 0 ) {
		$v['--sbpl-cols'] = (string) min( 4, $cols );
	}
	return $v;
};

$css  = '';
$list = $device_vars( '' );
if ( in_array( $pick( 'imageRatio', array( '', '1/1', '4/3', '3/2', '16/9', '3/4' ), '1/1' ), array( '1/1', '4/3', '3/2', '16/9', '3/4' ), true ) ) {
	$list['--sbpl-ratio'] = $attributes['imageRatio'];
}
foreach ( array( 'imageRadius' => '--sbpl-img-r', 'itemRadius' => '--sbpl-item-r' ) as $key => $var ) {
	if ( '' !== $len( $key ) ) {
		$list[ $var ] = $len( $key );
	}
}
foreach ( array( 'dividerColor' => '--sbpl-divider', 'itemBg' => '--sbpl-item-bg', 'titleColor' => '--sbpl-title', 'titleHoverColor' => '--sbpl-title-hover', 'metaColor' => '--sbpl-meta', 'categoryColor' => '--sbpl-cat', 'excerptColor' => '--sbpl-excerpt', 'numberColor' => '--sbpl-num' ) as $key => $var ) {
	if ( '' !== $col( $key ) ) {
		$list[ $var ] = $col( $key );
	}
}
if ( '' !== $len( 'numberSize' ) ) {
	$list['--sbpl-num-size'] = $len( 'numberSize' );
}
if ( $lines > 0 ) {
	$list['--sbpl-lines'] = (string) $lines;
}
$css .= $rule( '', $list );
$css .= $rule( ' .shapeblock-post-list__item', $pad( $attributes['itemPadding'] ?? array() ) );
$css .= $rule( ' .shapeblock-post-list__title', $typo( $attributes['titleTypography'] ?? array() ) );
$css .= $rule( ' .shapeblock-post-list__meta', $typo( $attributes['metaTypography'] ?? array() ) );
$css .= $rule( ' .shapeblock-post-list__excerpt', $typo( $attributes['excerptTypography'] ?? array() ) );

// Tablet and mobile, after the desktop rules so they win at their widths.
foreach ( array( 'Tablet' => '1024px', 'Mobile' => '767px' ) as $suffix => $width ) {
	$r  = $rule( '', $device_vars( $suffix ) );
	$r .= $rule( ' .shapeblock-post-list__item', $pad( $attributes[ 'itemPadding' . $suffix ] ?? array() ) );
	$r .= $rule( ' .shapeblock-post-list__title', $typo( $attributes[ 'titleTypography' . $suffix ] ?? array() ) );
	$r .= $rule( ' .shapeblock-post-list__meta', $typo( $attributes[ 'metaTypography' . $suffix ] ?? array() ) );
	$r .= $rule( ' .shapeblock-post-list__excerpt', $typo( $attributes[ 'excerptTypography' . $suffix ] ?? array() ) );
	if ( '' !== $r ) {
		$css .= '@media (max-width:' . $width . '){' . $r . '}';
	}
}

wp_enqueue_style( $style_handle );
$H::add_custom_style( $style_handle, $selector, $css, array() );

// ---------------------------------------------------------------------------
// Markup.
// ---------------------------------------------------------------------------
$classes = array(
	'shapeblock-block',
	'shapeblock-post-list-wrap',
	$unique_id,
	'shapeblock-post-list',
	'shapeblock-post-list--' . $layout,
);
if ( $on( 'showDivider', true ) ) {
	$classes[] = 'has-divider';
	// Columns per device, so the last row of each layout drops its line.
	$cols_d    = max( 1, min( 4, absint( $attributes['columns'] ?? 1 ) ) );
	$cols_t    = ! empty( $attributes['columnsTablet'] ) ? max( 1, min( 4, absint( $attributes['columnsTablet'] ) ) ) : $cols_d;
	$cols_m    = ! empty( $attributes['columnsMobile'] ) ? max( 1, min( 4, absint( $attributes['columnsMobile'] ) ) ) : $cols_t;
	$classes[] = 'sbpl-c-' . $cols_d;
	$classes[] = 'sbpl-ct-' . $cols_t;
	$classes[] = 'sbpl-cm-' . $cols_m;
}
if ( $on( 'imageZoom', true ) ) {
	$classes[] = 'has-zoom';
}
if ( '' !== $col( 'itemBg' ) ) {
	$classes[] = 'has-item-bg';
}
if ( '' !== $col( 'titleColor' ) ) {
	$classes[] = 'has-title-color';
}
$wrap_attr = get_block_wrapper_attributes( array( 'class' => implode( ' ', $classes ) ) );

?>
<div <?php echo wp_kses_post( $wrap_attr ); ?>>
	<ul class="shapeblock-post-list__items" role="list">
		<?php
		$number = $offset;
		while ( $query->have_posts() ) :
			$query->the_post();
			++$number;
			$post_id   = get_the_ID();
			$permalink = get_permalink();
			$title     = get_the_title();
			$thumb     = $has_image && has_post_thumbnail() ? get_the_post_thumbnail( $post_id, $image_size, array( 'class' => 'shapeblock-post-list__img', 'loading' => $is_editor ? 'eager' : 'lazy', 'alt' => the_title_attribute( array( 'echo' => false ) ) ) ) : '';
			?>
			<li class="<?php echo esc_attr( 'shapeblock-post-list__item' . ( '' !== $thumb ? ' has-thumb' : '' ) ); ?>">
				<?php if ( 'numbered' === $layout ) : ?>
					<span class="shapeblock-post-list__num" aria-hidden="true"><?php echo esc_html( str_pad( (string) $number, 2, '0', STR_PAD_LEFT ) ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $thumb ) : ?>
					<a class="shapeblock-post-list__thumb" href="<?php echo esc_url( $permalink ); ?>" tabindex="-1" aria-hidden="true"><?php echo wp_kses_post( $thumb ); ?></a>
				<?php endif; ?>
				<div class="shapeblock-post-list__body">
					<?php
					$meta = array();
					if ( $on( 'showCategory', true ) ) {
						$cats = get_the_category( $post_id );
						if ( $cats ) {
							$cat   = $cats[0];
							$color = function_exists( 'shapeblock_term_color' ) ? shapeblock_term_color( $cat->term_id ) : '';
							$meta[] = '<a class="shapeblock-post-list__cat" href="' . esc_url( get_category_link( $cat->term_id ) ) . '"' . ( '' !== $color ? ' style="' . esc_attr( '--sb-term-color:' . $color ) . '"' : '' ) . '>' . esc_html( $cat->name ) . '</a>';
						}
					}
					if ( $on( 'showDate', true ) ) {
						$meta[] = '<time class="shapeblock-post-list__date" datetime="' . esc_attr( get_the_date( 'c' ) ) . '">' . esc_html( get_the_date() ) . '</time>';
					}
					if ( $on( 'showAuthor', false ) ) {
						$meta[] = '<span class="shapeblock-post-list__author">' . esc_html( get_the_author() ) . '</span>';
					}
					if ( $meta ) :
						?>
						<div class="shapeblock-post-list__meta"><?php echo wp_kses_post( implode( '<span class="shapeblock-post-list__sep" aria-hidden="true"></span>', $meta ) ); ?></div>
					<?php endif; ?>
					<<?php echo esc_html( $title_tag ); ?> class="shapeblock-post-list__title"><a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( $title ); ?></a></<?php echo esc_html( $title_tag ); ?>>
					<?php
					if ( $on( 'showExcerpt', false ) ) :
						$full    = wp_strip_all_tags( get_the_excerpt() );
						$excerpt = wp_trim_words( $full, $words, '' );
						// A cut excerpt ends in one ellipsis, never after a full stop or comma.
						if ( count( preg_split( '/\s+/', trim( $full ) ) ) > $words ) {
							$excerpt = rtrim( rtrim( $excerpt ), '.,;:!?-' ) . '&hellip;';
						}
						?>
						<p class="shapeblock-post-list__excerpt"><?php echo esc_html( $excerpt ); ?></p>
					<?php endif; ?>
				</div>
			</li>
		<?php endwhile; ?>
	</ul>
</div>
<?php
wp_reset_postdata();
} )( $attributes, $content, $block );
