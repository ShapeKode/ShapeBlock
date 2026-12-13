<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
return ( function ( $attributes ) {

/**
 * Server-side render for the Alert Box block: an icon, a title, a short text,
 * a button and a close button (view.js).
 */

$H = '\ShapeBlock\Frontend\Helper';

$unique_id = ! empty( $attributes['blockId'] ) ? sanitize_html_class( (string) $attributes['blockId'] ) : '';
if ( '' === $unique_id ) {
	$unique_id = 'shapeblock-alert-' . substr( md5( wp_json_encode( $attributes ) ), 0, 6 );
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

$type     = $pick( 'type', array( 'info', 'success', 'warning', 'error', 'neutral' ), 'info' );
$design   = $pick( 'design', array( 'soft', 'left', 'outline', 'top', 'solid' ), 'soft' );
$tag      = $pick( 'titleTag', array( 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div' ), 'h4' );
$remember = $pick( 'remember', array( 'none', 'session', 'days' ), 'none' );
$days     = min( 365, max( 1, absint( $attributes['rememberDays'] ?? 7 ) ) );

$title     = $str( 'title', __( 'Heads up!', 'shapeblock' ) );
$text      = $str( 'text', __( 'Write a short message here. Click any text on the preview to change it.', 'shapeblock' ) );
$btn_text  = $str( 'btnText' );
$show_icon = $on( 'showIcon', true );
$closable  = $on( 'dismissible', true );
$has_title = '' !== trim( wp_strip_all_tags( $title ) );
$has_text  = '' !== trim( wp_strip_all_tags( $text ) );
$has_btn   = '' !== trim( wp_strip_all_tags( $btn_text ) );

// The icon chosen, else the one of the alert's type.
$icons = array(
	'info'    => 'shapeblock-bi-info-circle-fill',
	'success' => 'shapeblock-bi-check-circle-fill',
	'warning' => 'shapeblock-bi-exclamation-triangle-fill',
	'error'   => 'shapeblock-bi-x-octagon-fill',
	'neutral' => 'shapeblock-bi-bell-fill',
);
$icon = trim( $str( 'icon' ) );
$icon = '' === $icon || 'none' === $icon ? $icons[ $type ] : $icon;

$classes = array( 'shapeblock-alert', 'shapeblock-alert--' . $type, 'shapeblock-alert--' . $design );
if ( $show_icon && 'top' === $str( 'iconPosition' ) ) {
	$classes[] = 'shapeblock-alert--icon-top';
}
if ( $has_btn && 'side' === $str( 'btnPosition' ) ) {
	$classes[] = 'shapeblock-alert--btn-side';
}
if ( ! $has_title ) {
	$classes[] = 'shapeblock-alert--no-title';
}
$wrap_attr = get_block_wrapper_attributes( array( 'class' => 'shapeblock-block shapeblock-alert-block-wrap ' . $unique_id ) );

// ---------------------------------------------------------------------------
// Inline styles.
// ---------------------------------------------------------------------------
$selector     = '.shapeblock-alert-block-wrap.' . $unique_id;
$style_handle = 'shapeblock-alert-box-style';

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
$len   = function ( $key ) use ( $attributes, $H ) {
	if ( ! isset( $attributes[ $key ] ) || '' === $attributes[ $key ] || null === $attributes[ $key ] ) {
		return '';
	}
	$value = $H::ensure_unit( $attributes[ $key ] );
	return '0px' === $value && ! is_numeric( $attributes[ $key ] ) && '0' !== (string) $attributes[ $key ] ? '' : $value;
};
// Left, centre or right: the text, the icon on top and the box itself follow it.
$device_vars = function ( $suffix ) use ( $len, $attributes ) {
	$v     = array();
	$map   = array(
		'left'   => array( 'left', '0', 'auto' ),
		'center' => array( 'center', 'auto', 'auto' ),
		'right'  => array( 'right', 'auto', '0' ),
	);
	$align = $attributes[ 'align' . $suffix ] ?? '';
	if ( is_string( $align ) && isset( $map[ $align ] ) ) {
		list( $ta, $ml, $mr ) = $map[ $align ];
		$v = array(
			'--sb-al-ta' => $ta,
			'--sb-al-ml' => $ml,
			'--sb-al-mr' => $mr,
		);
	}
	foreach ( array(
		'maxWidth'     => '--sb-al-mw',
		'gap'          => '--sb-al-gap',
		'iconSize'     => '--sb-al-is',
		'titleSpacing' => '--sb-al-ts',
		'radius'       => '--sb-al-r',
	) as $key => $var ) {
		if ( '' !== $len( $key . $suffix ) ) {
			$v[ $var ] = $len( $key . $suffix );
		}
	}
	return $v;
};

$css  = '';
$rule = function ( $sub, $decls ) use ( $selector, $H ) {
	$d = $H::get_inline_styles( $decls );
	return '' !== $d ? $selector . $sub . '{' . $d . '}' : '';
};

$box = array_merge( $device_vars( '' ), $pad( $attributes['padding'] ?? array() ), $H::border_to_css_props( $attributes['border'] ?? array() ) );
foreach ( array(
	'accentColor'   => '--sb-al-accent',
	'iconColor'     => '--sb-al-icon',
	'iconBg'        => '--sb-al-icon-bg',
	'titleColor'    => '--sb-al-title',
	'textColor'     => '--sb-al-text',
	'linkColor'     => '--sb-al-link',
	'closeColor'    => '--sb-al-close',
	'btnColor'      => '--sb-al-bc',
	'btnBg'         => '--sb-al-bb',
	'btnHoverColor' => '--sb-al-bhc',
	'btnHoverBg'    => '--sb-al-bhb',
) as $key => $var ) {
	if ( '' !== $col( $key ) ) {
		$box[ $var ] = $col( $key );
	}
}
if ( '' !== $len( 'btnRadius' ) ) {
	$box['--sb-al-br'] = $len( 'btnRadius' );
}
$bg = '' !== $str( 'backgroundGradient' ) ? $str( 'backgroundGradient' ) : $col( 'background' );
if ( '' !== $bg ) {
	$box['background'] = $bg;
}
if ( ! empty( $attributes['boxShadow'] ) && is_array( $attributes['boxShadow'] ) ) {
	$box['box-shadow'] = $H::box_shadow_to_css( $attributes['boxShadow'] );
}
$css .= $rule( ' .shapeblock-alert', $box );

// Desktop first; tablet and mobile after it so they win at their widths.
foreach ( array( '' => '', 'Tablet' => '1024px', 'Mobile' => '767px' ) as $suffix => $width ) {
	$r  = '' === $suffix ? '' : $rule( ' .shapeblock-alert', array_merge( $device_vars( $suffix ), $pad( $attributes[ 'padding' . $suffix ] ?? array() ) ) );
	$r .= $rule( ' .shapeblock-alert__title', $typo( $attributes[ 'titleTypography' . $suffix ] ?? array() ) );
	$r .= $rule( ' .shapeblock-alert__desc', $typo( $attributes[ 'textTypography' . $suffix ] ?? array() ) );
	$r .= $rule( ' .shapeblock-alert__btn', $typo( $attributes[ 'btnTypography' . $suffix ] ?? array() ) );
	if ( '' !== $r ) {
		$css .= '' === $width ? $r : '@media (max-width:' . $width . '){' . $r . '}';
	}
}

wp_enqueue_style( $style_handle );
$H::add_custom_style( $style_handle, $selector, $css, array() );

// ---------------------------------------------------------------------------
// Markup.
// ---------------------------------------------------------------------------
$inline  = $H::inline_allowed_html();
$btn_url = $str( 'btnUrl' );
$btn_tag = '' !== $btn_url ? 'a' : 'span';
$btn_rel = implode( ' ', array_filter( array( $on( 'btnNewTab' ) ? 'noopener' : '', $on( 'btnNofollow' ) ? 'nofollow' : '' ) ) );
?>
<div <?php echo wp_kses_post( $wrap_attr ); ?>>
<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" role="note"
	<?php if ( $closable && 'none' !== $remember ) : // A changed message gets a new key, so it shows again. ?>
		data-remember="<?php echo esc_attr( $remember ); ?>" data-days="<?php echo esc_attr( (string) $days ); ?>" data-key="<?php echo esc_attr( substr( md5( $unique_id . $title . $text . $btn_text ), 0, 12 ) ); ?>"
	<?php endif; ?>
>
	<?php if ( $show_icon ) : ?>
		<span class="<?php echo esc_attr( 'shapeblock-alert__icon shapeblock-alert__icon--' . $pick( 'iconView', array( 'plain', 'circle' ), 'plain' ) ); ?>"><i class="<?php echo esc_attr( 'shapeblock-icon ' . $icon ); ?>" aria-hidden="true"></i></span>
	<?php endif; ?>
	<div class="shapeblock-alert__body">
		<?php if ( $has_title || $has_text ) : ?>
			<div class="shapeblock-alert__text">
				<?php if ( $has_title ) : ?>
					<?php printf( '<%1$s class="shapeblock-alert__title">%2$s</%1$s>', tag_escape( $tag ), wp_kses( $title, $inline ) ); ?>
				<?php endif; ?>
				<?php if ( $has_text ) : ?>
					<p class="shapeblock-alert__desc"><?php echo wp_kses( nl2br( $text, false ), $inline ); ?></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( $has_btn ) : ?>
			<div class="shapeblock-alert__actions">
				<<?php echo tag_escape( $btn_tag ); ?> class="<?php echo esc_attr( 'shapeblock-alert__btn shapeblock-alert__btn--' . $pick( 'btnStyle', array( 'link', 'fill' ), 'link' ) ); ?>"
					<?php if ( 'a' === $btn_tag ) : ?>
						href="<?php echo esc_url( $btn_url ); ?>"
						<?php if ( $on( 'btnNewTab' ) ) : ?>target="_blank"<?php endif; ?>
						<?php if ( '' !== $btn_rel ) : ?>rel="<?php echo esc_attr( $btn_rel ); ?>"<?php endif; ?>
					<?php endif; ?>
				><?php echo wp_kses( $btn_text, $inline ); ?></<?php echo tag_escape( $btn_tag ); ?>>
			</div>
		<?php endif; ?>
	</div>
	<?php if ( $closable ) : ?>
		<button type="button" class="shapeblock-alert__close" aria-label="<?php esc_attr_e( 'Close', 'shapeblock' ); ?>"><svg viewBox="0 0 14 14" aria-hidden="true" focusable="false"><path d="M1 1l12 12M13 1L1 13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>
	<?php endif; ?>
</div>
</div>
<?php } )( $attributes );
