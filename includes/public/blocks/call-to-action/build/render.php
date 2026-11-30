<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
return ( function ( $attributes, $content, $block ) {

/**
 * Server-side render for the Call to Action block.
 *
 * A box with an optional picture or icon, a small label, a title, a short
 * text and up to two buttons. The background (colour, gradient, picture) is
 * a layer of its own under an overlay, so a hover zoom moves only the
 * picture. A link for the whole box is a separate, empty link stretched over
 * it: the buttons stay their own links above it, so no link is ever inside
 * another.
 */

$H = '\ShapeBlock\Frontend\Helper';

$unique_id = ! empty( $attributes['blockId'] ) ? sanitize_html_class( (string) $attributes['blockId'] ) : '';
if ( '' === $unique_id ) {
	$unique_id = 'shapeblock-cta-' . substr( md5( wp_json_encode( $attributes ) ), 0, 6 );
}

$str  = function ( $key, $fallback = '' ) use ( $attributes ) {
	return isset( $attributes[ $key ] ) && is_string( $attributes[ $key ] ) ? $attributes[ $key ] : $fallback;
};
$pick = function ( $key, $allowed, $fallback ) use ( $attributes ) {
	return isset( $attributes[ $key ] ) && in_array( $attributes[ $key ], $allowed, true ) ? $attributes[ $key ] : $fallback;
};
$on   = function ( $key, $fallback = false ) use ( $attributes ) {
	return isset( $attributes[ $key ] ) ? (bool) $attributes[ $key ] : $fallback;
};

$layout     = $pick( 'layout', array( 'stacked', 'inline', 'media-left', 'media-right', 'cover', 'card' ), 'stacked' );
$media_type = $pick( 'mediaType', array( 'none', 'image', 'icon' ), 'none' );
$stack_on   = $pick( 'stackOn', array( 'tablet', 'mobile', 'none' ), 'mobile' );
$hover      = $pick( 'hoverEffect', array( 'none', 'lift', 'zoom', 'grayscale' ), 'none' );
$title_tag  = $pick( 'titleTag', array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div' ), 'h2' );
$icon_view  = $pick( 'iconView', array( 'default', 'stacked', 'framed' ), 'default' );
$valign     = $pick( 'contentVAlign', array( 'top', 'center', 'bottom' ), 'center' );
$media_v    = $pick( 'mediaVAlign', array( 'top', 'center', 'bottom', 'stretch' ), 'center' );

$eyebrow = $str( 'eyebrow', __( 'Limited offer', 'shapeblock' ) );
$title   = $str( 'title', __( 'Ready to get started?', 'shapeblock' ) );
$desc    = $str( 'description', __( 'Tell people what they get and why now is the right time. Keep it to one or two short lines.', 'shapeblock' ) );
$icon    = trim( $str( 'icon', 'shapeblock-bi-send' ) );
$image   = isset( $attributes['image'] ) && is_array( $attributes['image'] ) ? $attributes['image'] : array();
$img_id  = isset( $image['id'] ) ? absint( $image['id'] ) : 0;
$img_url = isset( $image['url'] ) && is_string( $image['url'] ) ? $image['url'] : '';

if ( 'image' === $media_type && ! $img_id && '' === $img_url ) {
	$media_type = 'none';
}
if ( 'icon' === $media_type && ( '' === $icon || 'none' === $icon ) ) {
	$media_type = 'none';
}

// The two buttons: only those switched on and with something to show.
$buttons = array();
foreach ( array( 1, 2 ) as $n ) {
	$p    = 'btn' . $n;
	$text = $str( $p . 'Text', 1 === $n ? __( 'Get started', 'shapeblock' ) : __( 'Learn more', 'shapeblock' ) );
	$bico = trim( $str( $p . 'Icon' ) );
	if ( ! $on( $p . 'Show', 1 === $n ) || ( '' === trim( wp_strip_all_tags( $text ) ) && '' === $bico ) ) {
		continue;
	}
	$buttons[] = array(
		'n'        => $n,
		'text'     => $text,
		'url'      => $str( $p . 'Url' ),
		'new_tab'  => $on( $p . 'NewTab' ),
		'nofollow' => $on( $p . 'Nofollow' ),
		'icon'     => 'none' === $bico ? '' : $bico,
		'icon_pos' => $pick( $p . 'IconPos', array( 'before', 'after' ), 'after' ),
		'style'    => $pick( $p . 'Style', array( 'fill', 'outline', 'text' ), 1 === $n ? 'fill' : 'outline' ),
	);
}

$box_url = $str( 'boxUrl' );
$ribbon  = trim( wp_strip_all_tags( $str( 'ribbonText' ) ) );

// The background layer exists when there is something to paint on it.
$bg_image = ! empty( $attributes['backgroundImage']['url'] ) ? esc_url_raw( $attributes['backgroundImage']['url'] ) : '';
$has_bg   = '' !== $bg_image || '' !== $str( 'background' ) || '' !== $str( 'backgroundGradient' );
$has_ovl  = '' !== $str( 'overlayColor' ) || '' !== $str( 'overlayGradient' ) || ( 'cover' === $layout && '' !== $bg_image );

$wrap_classes = array(
	'shapeblock-block',
	'shapeblock-cta-block-wrap',
	$unique_id,
	'shapeblock-cta',
	'shapeblock-cta--' . $layout,
	'shapeblock-cta--v-' . $valign,
);
if ( in_array( $layout, array( 'inline', 'media-left', 'media-right' ), true ) ) {
	$wrap_classes[] = 'shapeblock-cta--stack-' . $stack_on;
}
if ( 'none' !== $media_type ) {
	$wrap_classes[] = 'shapeblock-cta--has-media';
	$wrap_classes[] = 'shapeblock-cta--media-' . $media_v;
}
if ( 'none' !== $hover ) {
	$wrap_classes[] = 'shapeblock-cta--hover-' . $hover;
}
if ( $has_bg ) {
	$wrap_classes[] = 'shapeblock-cta--has-bg';
}
if ( '' !== $box_url ) {
	$wrap_classes[] = 'shapeblock-cta--linked';
}
if ( '' !== $ribbon ) {
	$wrap_classes[] = 'shapeblock-cta--has-ribbon';
}
$wrap_attr = get_block_wrapper_attributes( array( 'class' => implode( ' ', $wrap_classes ) ) );

// ---------------------------------------------------------------------------
// Inline styles.
// ---------------------------------------------------------------------------
$selector     = '.shapeblock-cta-block-wrap.' . $unique_id;
$style_handle = 'shapeblock-call-to-action-style';

$typo  = function ( $obj ) use ( $H ) {
	$out = array();
	if ( empty( $obj ) || ! is_array( $obj ) ) {
		return $out;
	}
	$map = array( 'fontFamily' => 'font-family', 'fontWeight' => 'font-weight', 'fontStyle' => 'font-style', 'textTransform' => 'text-transform', 'lineHeight' => 'line-height', 'textDecoration' => 'text-decoration' );
	$keywords = array(
		'fontWeight'     => array( '100', '200', '300', '400', '500', '600', '700', '800', '900', 'normal', 'bold', 'lighter', 'bolder' ),
		'fontStyle'      => array( 'normal', 'italic', 'oblique' ),
		'textTransform'  => array( 'none', 'uppercase', 'lowercase', 'capitalize' ),
		'textDecoration' => array( 'none', 'underline', 'overline', 'line-through' ),
	);
	foreach ( $map as $key => $prop ) {
		if ( empty( $obj[ $key ] ) || ! is_scalar( $obj[ $key ] ) ) {
			continue;
		}
		$v = trim( (string) $obj[ $key ] );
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
$col   = function ( $key ) use ( $attributes, $H ) {
	return ! empty( $attributes[ $key ] ) && is_string( $attributes[ $key ] ) ? $H::sanitize_css_color( $attributes[ $key ], '' ) : '';
};
$paint = function ( $color_key, $gradient_key ) use ( $str, $col ) {
	return '' !== $str( $gradient_key ) ? $str( $gradient_key ) : $col( $color_key );
};
$len   = function ( $key ) use ( $attributes, $H ) {
	if ( ! isset( $attributes[ $key ] ) || '' === $attributes[ $key ] || null === $attributes[ $key ] ) {
		return '';
	}
	$value = $H::ensure_unit( $attributes[ $key ] );
	return '0px' === $value && ! is_numeric( $attributes[ $key ] ) && '0' !== (string) $attributes[ $key ] ? '' : $value;
};
// Left, centre or right: the text, the buttons and the box of content follow it.
$align = function ( $key ) use ( $attributes ) {
	$value = isset( $attributes[ $key ] ) ? $attributes[ $key ] : '';
	$map   = array(
		'left'   => array( 'left', 'flex-start', '0', 'auto' ),
		'center' => array( 'center', 'center', 'auto', 'auto' ),
		'right'  => array( 'right', 'flex-end', 'auto', '0' ),
	);
	if ( ! isset( $map[ $value ] ) ) {
		return array();
	}
	list( $text, $flex, $ml, $mr ) = $map[ $value ];
	return array( '--sb-cta-ta' => $text, '--sb-cta-jc' => $flex, '--sb-cta-ml' => $ml, '--sb-cta-mr' => $mr );
};
// Settings that change per device, as custom properties on the box.
$device_vars = function ( $suffix ) use ( $len, $align ) {
	$v = $align( 'align' . $suffix );
	foreach ( array(
		'contentWidth' => '--sb-cta-cw',
		'minHeight'    => '--sb-cta-mh',
		'gap'          => '--sb-cta-gap',
		'buttonsGap'   => '--sb-cta-bgap',
		'imageHeight'  => '--sb-cta-ih',
		'iconSize'     => '--sb-cta-is',
		'radius'       => '--sb-cta-r',
		'titleSpacing' => '--sb-cta-ts',
	) as $key => $var ) {
		if ( '' !== $len( $key . $suffix ) ) {
			$v[ $var ] = $len( $key . $suffix );
		}
	}
	$mw = $len( 'mediaWidth' . $suffix );
	if ( '' !== $mw ) {
		$v['--sb-cta-mw'] = is_numeric( $mw ) || preg_match( '/^\d+(\.\d+)?px$/', $mw ) ? min( 90, max( 10, (float) $mw ) ) . '%' : $mw;
	}
	return $v;
};

$css  = '';
$rule = function ( $sub, $decls ) use ( $selector, $H ) {
	$d = $H::get_inline_styles( $decls );
	return '' !== $d ? $selector . $sub . '{' . $d . '}' : '';
};

// Box.
$box = array_merge( $device_vars( '' ), $pad( $attributes['padding'] ?? array() ), $H::border_to_css_props( $attributes['border'] ?? array() ) );
if ( ! empty( $attributes['boxShadow'] ) && is_array( $attributes['boxShadow'] ) ) {
	$box['--sb-cta-shadow'] = $H::box_shadow_to_css( $attributes['boxShadow'] );
}
if ( ! empty( $attributes['boxShadowHover'] ) && is_array( $attributes['boxShadowHover'] ) ) {
	$box['--sb-cta-shadow-hover'] = $H::box_shadow_to_css( $attributes['boxShadowHover'] );
}
if ( '' !== $col( 'titleColor' ) ) {
	$box['--sb-cta-title'] = $col( 'titleColor' );
}
if ( '' !== $col( 'descColor' ) ) {
	$box['--sb-cta-text'] = $col( 'descColor' );
}
$css .= $rule( '', $box );

// Background layer and overlay.
if ( $has_bg ) {
	$bg = $H::background_to_css_props( $attributes );
	if ( ! empty( $bg['background-color'] ) ) {
		$bg['background-color'] = $H::sanitize_css_color( $bg['background-color'], '' );
	}
	$css .= $rule( ' .shapeblock-cta__bg', $bg );
}
if ( $has_ovl ) {
	$ovl = array();
	$paint_ovl = $paint( 'overlayColor', 'overlayGradient' );
	if ( '' !== $paint_ovl ) {
		$ovl['background'] = $paint_ovl;
	}
	if ( isset( $attributes['overlayOpacity'] ) && is_numeric( $attributes['overlayOpacity'] ) ) {
		$ovl['opacity'] = min( 100, max( 0, (float) $attributes['overlayOpacity'] ) ) / 100;
	}
	$css .= $rule( ' .shapeblock-cta__overlay', $ovl );
}

// Picture and icon.
if ( 'image' === $media_type ) {
	$img_css = array( 'object-fit' => $pick( 'imageFit', array( 'cover', 'contain' ), 'cover' ) );
	if ( '' !== $len( 'imageRadius' ) ) {
		$img_css['border-radius'] = $len( 'imageRadius' );
	}
	$css .= $rule( ' .shapeblock-cta__image', $img_css );
}
if ( 'icon' === $media_type ) {
	$icon_css = array();
	if ( '' !== $col( 'iconColor' ) ) {
		$icon_css['color'] = $col( 'iconColor' );
	}
	if ( 'default' !== $icon_view ) {
		if ( '' !== $paint( 'iconBg', 'iconBgGradient' ) && 'stacked' === $icon_view ) {
			$icon_css['background'] = $paint( 'iconBg', 'iconBgGradient' );
		}
		if ( '' !== $len( 'iconPadding' ) ) {
			$icon_css['padding'] = $len( 'iconPadding' );
		}
		if ( '' !== $len( 'iconRadius' ) ) {
			$icon_css['border-radius'] = $len( 'iconRadius' );
		}
	}
	$css .= $rule( ' .shapeblock-cta__icon', $icon_css );
}

// Text.
$eyebrow_css = $typo( $attributes['eyebrowTypography'] ?? array() );
if ( '' !== $col( 'eyebrowColor' ) ) {
	$eyebrow_css['color'] = $col( 'eyebrowColor' );
}
if ( '' !== $col( 'eyebrowBg' ) ) {
	$eyebrow_css['background'] = $col( 'eyebrowBg' );
	$eyebrow_css['padding']    = '.35em .8em';
	$eyebrow_css['border-radius'] = '999px';
}
$css .= $rule( ' .shapeblock-cta__eyebrow', $eyebrow_css );
$css .= $rule( ' .shapeblock-cta__title', $typo( $attributes['titleTypography'] ?? array() ) );
$css .= $rule( ' .shapeblock-cta__desc', $typo( $attributes['descTypography'] ?? array() ) );

// Buttons.
$btn_css = array_merge( $typo( $attributes['btnTypography'] ?? array() ), $pad( $attributes['btnPadding'] ?? array() ) );
if ( '' !== $len( 'btnRadius' ) ) {
	$btn_css['border-radius'] = $len( 'btnRadius' );
}
if ( '' !== $len( 'btnIconGap' ) ) {
	$btn_css['gap'] = $len( 'btnIconGap' );
}
$css .= $rule( ' .shapeblock-cta__btn', $btn_css );
foreach ( array( 1, 2 ) as $n ) {
	$p    = 'btn' . $n;
	$vars = array();
	foreach ( array( 'Color' => '--b-c', 'Border' => '--b-bd', 'HoverColor' => '--b-hc', 'HoverBorder' => '--b-hbd' ) as $key => $var ) {
		if ( '' !== $col( $p . $key ) ) {
			$vars[ $var ] = $col( $p . $key );
		}
	}
	if ( '' !== $paint( $p . 'Bg', $p . 'BgGradient' ) ) {
		$vars['--b-bg'] = $paint( $p . 'Bg', $p . 'BgGradient' );
	}
	if ( '' !== $paint( $p . 'HoverBg', $p . 'HoverBgGradient' ) ) {
		$vars['--b-hbg'] = $paint( $p . 'HoverBg', $p . 'HoverBgGradient' );
	}
	$css .= $rule( ' .shapeblock-cta__btn--' . $n, $vars );
}

// Ribbon.
$ribbon_css = array();
if ( '' !== $col( 'ribbonColor' ) ) {
	$ribbon_css['color'] = $col( 'ribbonColor' );
}
if ( '' !== $col( 'ribbonBg' ) ) {
	$ribbon_css['background'] = $col( 'ribbonBg' );
}
$css .= $rule( ' .shapeblock-cta__ribbon', $ribbon_css );

// Tablet and mobile, after the desktop rules so they win at their widths.
foreach ( array( 'Tablet' => '1024px', 'Mobile' => '767px' ) as $suffix => $width ) {
	$r  = $rule( '', array_merge( $device_vars( $suffix ), $pad( $attributes[ 'padding' . $suffix ] ?? array() ) ) );
	$r .= $rule( ' .shapeblock-cta__eyebrow', $typo( $attributes[ 'eyebrowTypography' . $suffix ] ?? array() ) );
	$r .= $rule( ' .shapeblock-cta__title', $typo( $attributes[ 'titleTypography' . $suffix ] ?? array() ) );
	$r .= $rule( ' .shapeblock-cta__desc', $typo( $attributes[ 'descTypography' . $suffix ] ?? array() ) );
	$r .= $rule( ' .shapeblock-cta__btn', array_merge( $typo( $attributes[ 'btnTypography' . $suffix ] ?? array() ), $pad( $attributes[ 'btnPadding' . $suffix ] ?? array() ) ) );
	if ( '' !== $r ) {
		$css .= '@media (max-width:' . $width . '){' . $r . '}';
	}
}

wp_enqueue_style( $style_handle );
$H::add_custom_style( $style_handle, $selector, $css, array() );

// ---------------------------------------------------------------------------
// Markup.
// ---------------------------------------------------------------------------
$allowed_inline = $H::inline_allowed_html();
$rel            = function ( $new_tab, $nofollow ) {
	$out = array();
	if ( $new_tab ) {
		$out[] = 'noopener';
	}
	if ( $nofollow ) {
		$out[] = 'nofollow';
	}
	return implode( ' ', $out );
};
$title_text = trim( wp_strip_all_tags( $title ) );
?>
<div <?php echo wp_kses_post( $wrap_attr ); ?>>
	<?php if ( $has_bg ) : ?><div class="shapeblock-cta__bg" aria-hidden="true"></div><?php endif; ?>
	<?php if ( $has_ovl ) : ?><div class="shapeblock-cta__overlay" aria-hidden="true"></div><?php endif; ?>
	<?php if ( '' !== $ribbon ) : ?>
		<span class="<?php echo esc_attr( 'shapeblock-cta__ribbon shapeblock-cta__ribbon--' . $pick( 'ribbonPos', array( 'left', 'right' ), 'right' ) ); ?>"><?php echo esc_html( $ribbon ); ?></span>
	<?php endif; ?>
	<?php if ( 'image' === $media_type ) : ?>
		<div class="shapeblock-cta__media">
			<?php
			if ( $img_id && wp_attachment_is_image( $img_id ) ) {
				echo wp_get_attachment_image(
					$img_id,
					'large',
					false,
					array(
						'class'   => 'shapeblock-cta__image',
						'alt'     => isset( $image['alt'] ) && is_string( $image['alt'] ) ? $image['alt'] : get_post_meta( $img_id, '_wp_attachment_image_alt', true ),
						'loading' => 'lazy',
					)
				);
			} else {
				printf( '<img class="shapeblock-cta__image" src="%1$s" alt="%2$s" loading="lazy" decoding="async">', esc_url( $img_url ), esc_attr( isset( $image['alt'] ) && is_string( $image['alt'] ) ? $image['alt'] : '' ) );
			}
			?>
		</div>
	<?php elseif ( 'icon' === $media_type ) : ?>
		<div class="shapeblock-cta__media">
			<span class="<?php echo esc_attr( 'shapeblock-cta__icon shapeblock-cta__icon--' . $icon_view ); ?>"><i class="<?php echo esc_attr( 'shapeblock-icon ' . $icon ); ?>" aria-hidden="true"></i></span>
		</div>
	<?php endif; ?>
	<div class="shapeblock-cta__body">
		<div class="shapeblock-cta__text">
			<?php if ( '' !== trim( $eyebrow ) ) : ?>
				<p class="shapeblock-cta__eyebrow"><?php echo wp_kses( $eyebrow, $allowed_inline ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== trim( $title ) ) : ?>
				<?php printf( '<%1$s class="shapeblock-cta__title">%2$s</%1$s>', tag_escape( $title_tag ), wp_kses( $title, $allowed_inline ) ); ?>
			<?php endif; ?>
			<?php if ( '' !== trim( $desc ) ) : ?>
				<p class="shapeblock-cta__desc"><?php echo wp_kses( nl2br( $desc, false ), $allowed_inline ); ?></p>
			<?php endif; ?>
		</div>
		<?php if ( $buttons ) : ?>
			<div class="shapeblock-cta__actions">
				<?php foreach ( $buttons as $btn ) : ?>
					<?php
					$classes   = 'shapeblock-cta__btn shapeblock-cta__btn--' . $btn['n'] . ' shapeblock-cta__btn--' . $btn['style'];
					$has_text  = '' !== trim( wp_strip_all_tags( $btn['text'] ) );
					$btn_label = $has_text ? '' : ( '' !== $title_text ? $title_text : __( 'Learn more', 'shapeblock' ) );
					$btn_rel   = $rel( $btn['new_tab'], $btn['nofollow'] );
					$btn_tag   = '' !== $btn['url'] ? 'a' : 'span';
					?>
					<<?php echo tag_escape( $btn_tag ); ?> class="<?php echo esc_attr( $classes ); ?>"
						<?php if ( 'a' === $btn_tag ) : ?>
							href="<?php echo esc_url( $btn['url'] ); ?>"
							<?php if ( $btn['new_tab'] ) : ?>target="_blank"<?php endif; ?>
							<?php if ( '' !== $btn_rel ) : ?>rel="<?php echo esc_attr( $btn_rel ); ?>"<?php endif; ?>
							<?php if ( '' !== $btn_label ) : ?>aria-label="<?php echo esc_attr( $btn_label ); ?>"<?php endif; ?>
						<?php endif; ?>
					>
						<?php if ( '' !== $btn['icon'] && 'before' === $btn['icon_pos'] ) : ?><i class="<?php echo esc_attr( 'shapeblock-icon ' . $btn['icon'] ); ?>" aria-hidden="true"></i><?php endif; ?>
						<?php if ( $has_text ) : ?><span class="shapeblock-cta__btn-text"><?php echo wp_kses( $btn['text'], $allowed_inline ); ?></span><?php endif; ?>
						<?php if ( '' !== $btn['icon'] && 'after' === $btn['icon_pos'] ) : ?><i class="<?php echo esc_attr( 'shapeblock-icon ' . $btn['icon'] ); ?>" aria-hidden="true"></i><?php endif; ?>
					</<?php echo tag_escape( $btn_tag ); ?>>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php if ( '' !== $box_url ) : ?>
		<a class="shapeblock-cta__link" href="<?php echo esc_url( $box_url ); ?>"<?php echo $on( 'boxNewTab' ) ? ' target="_blank"' : ''; ?><?php if ( '' !== $rel( $on( 'boxNewTab' ), $on( 'boxNofollow' ) ) ) : ?> rel="<?php echo esc_attr( $rel( $on( 'boxNewTab' ), $on( 'boxNofollow' ) ) ); ?>"<?php endif; ?>><span class="shapeblock-cta__sr"><?php echo esc_html( '' !== $title_text ? $title_text : __( 'Open link', 'shapeblock' ) ); ?></span></a>
	<?php endif; ?>
</div>
<?php } )( $attributes, $content, $block );
