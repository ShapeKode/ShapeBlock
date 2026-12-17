<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
return ( function ( $attributes, $content, $block ) {

/**
 * Server-side render for the Pricing Table block.
 *
 * Element classes use this plugin's "shapeblock-" prefix.
 *
 * $attributes, $content and $block are provided by register_block_type().
 */

$H = '\ShapeBlock\Frontend\Helper';

// Alignments left unset follow the block style: Centered and Dark centre the
// card, Classic (and a block saved before there were styles) keeps it left.
$block_style = preg_match( '/(?:^|\s)is-style-([a-z0-9-]+)/', isset( $attributes['className'] ) ? (string) $attributes['className'] : '', $style_match ) ? $style_match[1] : 'default';
if ( ! in_array( $block_style, array( 'centered', 'dark' ), true ) ) {
	foreach ( array( 'headerAlignment', 'featureTextAlignment', 'btnAlignment' ) as $align_key ) {
		if ( empty( $attributes[ $align_key ] ) ) {
			$attributes[ $align_key ] = 'left';
		}
	}
}

$unique_id = ! empty( $attributes['blockId'] ) ? sanitize_html_class( (string) $attributes['blockId'] ) : 'shapeblock-pricing-' . substr( md5( wp_json_encode( $attributes ) ), 0, 6 );

$title        = isset( $attributes['title'] ) ? $attributes['title'] : '';
$description  = isset( $attributes['description'] ) ? $attributes['description'] : '';
$on_sale      = ! empty( $attributes['onSale'] );
$currency     = isset( $attributes['currency'] ) ? $attributes['currency'] : '';
$currency_pos = isset( $attributes['currencyPlacement'] ) ? $attributes['currencyPlacement'] : 'left';
$period       = isset( $attributes['period'] ) ? $attributes['period'] : '';
$separator    = isset( $attributes['separator'] ) ? $attributes['separator'] : '';
$features     = isset( $attributes['features'] ) && is_array( $attributes['features'] ) ? $attributes['features'] : [];
$features_des = isset( $attributes['featuresDescription'] ) ? $attributes['featuresDescription'] : '';
$icon_style   = isset( $attributes['featureIconStyle'] ) ? sanitize_html_class( (string) $attributes['featureIconStyle'], 'icon-only' ) : 'icon-only';
$is_featured  = ! empty( $attributes['isFeatured'] );
$ribbon_style = isset( $attributes['ribbonStyle'] ) ? sanitize_html_class( (string) $attributes['ribbonStyle'], 'style1' ) : 'style1';
$featured_txt = isset( $attributes['featuredText'] ) ? $attributes['featuredText'] : '';
$ribbon_align = isset( $attributes['ribbonAlignment'] ) ? sanitize_html_class( (string) $attributes['ribbonAlignment'], 'right' ) : 'right';
$button_pos   = isset( $attributes['buttonPosition'] ) ? $attributes['buttonPosition'] : 'after_features';

$block_wrap_attr = get_block_wrapper_attributes( array(
	'class' => 'shapeblock-block shapeblock-pricing-table-block-wrap ' . $unique_id,
) );

if ( empty( $block_wrap_attr ) ) {
	$block_wrap_attr = 'class="shapeblock-block shapeblock-pricing-table-block-wrap ' . esc_attr( $unique_id ) . '"';
}

// ---------------------------------------------------------------------------
// Inline styles (scoped to this block instance via $unique_id).
// ---------------------------------------------------------------------------
$selector     = '.shapeblock-pricing-table-block-wrap.' . $unique_id;
$style_handle = 'shapeblock-pricing-table-style';

/** Local helper: typography object -> CSS map. */
$typo = function ( $obj ) use ( $H ) {
	$out = [];
	if ( empty( $obj ) || ! is_array( $obj ) ) {
		return $out;
	}
	if ( ! empty( $obj['fontFamily'] ) ) $out['font-family'] = $obj['fontFamily'];
	if ( ! empty( $obj['fontSize'] ) ) $out['font-size'] = $H::ensure_unit( $obj['fontSize'] );
	if ( ! empty( $obj['fontWeight'] ) ) $out['font-weight'] = $obj['fontWeight'];
	if ( ! empty( $obj['fontStyle'] ) ) $out['font-style'] = $obj['fontStyle'];
	if ( ! empty( $obj['textTransform'] ) ) $out['text-transform'] = $obj['textTransform'];
	if ( ! empty( $obj['lineHeight'] ) ) $out['line-height'] = $obj['lineHeight'];
	if ( ! empty( $obj['letterSpacing'] ) ) $out['letter-spacing'] = $H::ensure_unit( $obj['letterSpacing'] );
	if ( ! empty( $obj['textDecoration'] ) ) $out['text-decoration'] = $obj['textDecoration'];
	return $out;
};

/** Local helper: dimensions object -> padding / margin / radius CSS map. */
$dims = function ( $obj, $type ) use ( $H ) {
	$out = [];
	if ( empty( $obj ) || ! is_array( $obj ) ) {
		return $out;
	}
	if ( 'padding' === $type ) {
		$map = [ 'top' => 'padding-top', 'right' => 'padding-right', 'bottom' => 'padding-bottom', 'left' => 'padding-left' ];
	} elseif ( 'margin' === $type ) {
		$map = [ 'top' => 'margin-top', 'right' => 'margin-right', 'bottom' => 'margin-bottom', 'left' => 'margin-left' ];
	} else {
		$map = [ 'top' => 'border-top-left-radius', 'right' => 'border-top-right-radius', 'bottom' => 'border-bottom-right-radius', 'left' => 'border-bottom-left-radius' ];
	}
	foreach ( $map as $side => $css_prop ) {
		if ( isset( $obj[ $side ] ) && '' !== $obj[ $side ] ) {
			$out[ $css_prop ] = $H::ensure_unit( $obj[ $side ] );
		}
	}
	return $out;
};

/** Local helper: box-shadow object -> CSS map (skips empty/transparent shadows). */
$shadow = function ( $obj ) use ( $H ) {
	if ( empty( $obj ) || ! is_array( $obj ) ) {
		return [];
	}
	$x = (int) ( $obj['x'] ?? 0 );
	$y = (int) ( $obj['y'] ?? 0 );
	$b = (int) ( $obj['b'] ?? 0 );
	$s = (int) ( $obj['s'] ?? 0 );
	$c = $obj['c'] ?? '';
	$transparent = in_array( str_replace( ' ', '', (string) $c ), [ '', 'rgba(0,0,0,0)' ], true );
	if ( 0 === $x && 0 === $y && 0 === $b && 0 === $s && $transparent ) {
		return [];
	}
	return [ 'box-shadow' => $H::box_shadow_to_css( $obj ) ];
};

$header_align = ! empty( $attributes['headerAlignment'] ) ? [ 'text-align' => $attributes['headerAlignment'] ] : [];

// ---- Title ----
$title_styles = $typo( $attributes['titleTypography'] ?? [] );
if ( ! empty( $attributes['titleColor'] ) ) $title_styles['color'] = $attributes['titleColor'];
if ( ! empty( $attributes['titleBgGradient'] ) ) {
	$title_styles['background'] = $attributes['titleBgGradient'];
} elseif ( ! empty( $attributes['titleBgColor'] ) ) {
	$title_styles['background-color'] = $attributes['titleBgColor'];
}
$title_styles = array_merge( $title_styles, $header_align, $dims( $attributes['titleBorderRadius'] ?? [], 'radius' ), $dims( $attributes['titlePadding'] ?? [], 'padding' ), $dims( $attributes['titleMargin'] ?? [], 'margin' ) );
if ( ! empty( $attributes['titleBorder'] ) ) $title_styles = array_merge( $title_styles, $H::border_to_css_props( $attributes['titleBorder'] ) );

// ---- Description ----
$desc_styles = $typo( $attributes['descriptionTypography'] ?? [] );
if ( ! empty( $attributes['descriptionColor'] ) ) $desc_styles['color'] = $attributes['descriptionColor'];
$desc_styles = array_merge( $desc_styles, $header_align, $dims( $attributes['descriptionPadding'] ?? [], 'padding' ), $dims( $attributes['descriptionMargin'] ?? [], 'margin' ) );
if ( ! empty( $attributes['descriptionBorder'] ) ) $desc_styles = array_merge( $desc_styles, $H::border_to_css_props( $attributes['descriptionBorder'] ) );

// ---- Price ----
$price_wrap_styles = array_merge( $header_align, $dims( $attributes['priceMargin'] ?? [], 'margin' ) );

$amount_styles = $typo( $attributes['priceTypography'] ?? [] );
if ( ! empty( $attributes['priceColor'] ) ) $amount_styles['color'] = $attributes['priceColor'];

$sale_styles = $typo( $attributes['salePriceTypography'] ?? [] );
if ( ! empty( $attributes['salePriceColor'] ) ) $sale_styles['color'] = $attributes['salePriceColor'];

// ---- Period ----
$period_styles = $typo( $attributes['periodTypography'] ?? [] );
if ( ! empty( $attributes['periodColor'] ) ) $period_styles['color'] = $attributes['periodColor'];
$period_styles = array_merge( $period_styles, $dims( $attributes['periodMargin'] ?? [], 'margin' ) );

// ---- Currency ----
$currency_styles = $typo( $attributes['currencyTypography'] ?? [] );
if ( ! empty( $attributes['currencyColor'] ) ) $currency_styles['color'] = $attributes['currencyColor'];
$currency_styles = array_merge( $currency_styles, $dims( $attributes['currencyMargin'] ?? [], 'margin' ) );
if ( isset( $attributes['currencyVerticalPosition'] ) && '' !== $attributes['currencyVerticalPosition'] ) {
	$currency_styles['display']   = 'inline-block';
	$currency_styles['transform'] = 'translateY(' . $H::ensure_unit( $attributes['currencyVerticalPosition'] ) . ')';
}

// ---- Features description ----
$fdesc_styles = $typo( $attributes['featuresDescriptionTypography'] ?? [] );
if ( ! empty( $attributes['featuresDescriptionColor'] ) ) $fdesc_styles['color'] = $attributes['featuresDescriptionColor'];
$fdesc_styles = array_merge( $fdesc_styles, $dims( $attributes['featuresDescriptionPadding'] ?? [], 'padding' ), $dims( $attributes['featuresDescriptionMargin'] ?? [], 'margin' ) );
if ( ! empty( $attributes['featuresDescriptionBorder'] ) ) $fdesc_styles = array_merge( $fdesc_styles, $H::border_to_css_props( $attributes['featuresDescriptionBorder'] ) );

// ---- Features list ----
$features_text_styles = $typo( $attributes['featuresTextTypography'] ?? [] );
if ( ! empty( $attributes['featuresTextColor'] ) ) $features_text_styles['color'] = $attributes['featuresTextColor'];
$features_text_styles = array_merge( $features_text_styles, $dims( $attributes['featuresPadding'] ?? [], 'padding' ), $dims( $attributes['featuresMargin'] ?? [], 'margin' ) );
if ( ! empty( $attributes['featuresBorder'] ) ) $features_text_styles = array_merge( $features_text_styles, $H::border_to_css_props( $attributes['featuresBorder'] ) );
$features_justify_map = [ 'left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end' ];
if ( ! empty( $attributes['featureTextAlignment'] ) && isset( $features_justify_map[ $attributes['featureTextAlignment'] ] ) ) {
	$features_text_styles['justify-content'] = $features_justify_map[ $attributes['featureTextAlignment'] ];
}
if ( isset( $attributes['featuresIconGap'] ) && '' !== $attributes['featuresIconGap'] ) {
	$features_text_styles['display']     = 'flex';
	$features_text_styles['align-items'] = 'center';
	$features_text_styles['gap']         = $H::ensure_unit( $attributes['featuresIconGap'] );
	$features_text_styles['--sb-pt-gap'] = $features_text_styles['gap'];
}

$features_icon_styles = [];
if ( ! empty( $attributes['featuresIconColor'] ) ) $features_icon_styles['color'] = $attributes['featuresIconColor'];
$features_icon_fill = [];
if ( ! empty( $attributes['featuresIconColor'] ) ) $features_icon_fill['fill'] = $attributes['featuresIconColor'];

// ---- Feature icon (box variants) ----
$feat_icon_size_svg = [];
$feat_icon_size_i   = [];
if ( ! empty( $attributes['featureIconSize'] ) ) {
	$fis = $H::ensure_unit( $attributes['featureIconSize'] );
	$feat_icon_size_svg = [ 'width' => $fis, 'height' => $fis ];
	$feat_icon_size_i   = [ 'font-size' => $fis ];
}
$feat_icon_box_styles = array_merge( $dims( $attributes['featureIconPadding'] ?? [], 'padding' ), $dims( $attributes['featureIconBorderRadius'] ?? [], 'radius' ) );
$feat_icon_bg_styles  = $feat_icon_box_styles;
if ( ! empty( $attributes['featureIconBgGradient'] ) ) {
	$feat_icon_bg_styles['background'] = $attributes['featureIconBgGradient'];
} elseif ( ! empty( $attributes['featureIconBgColor'] ) ) {
	$feat_icon_bg_styles['background'] = $attributes['featureIconBgColor'];
}
$feat_icon_border_styles = $feat_icon_box_styles;
if ( ! empty( $attributes['featureIconBorder'] ) ) $feat_icon_border_styles = array_merge( $feat_icon_border_styles, $H::border_to_css_props( $attributes['featureIconBorder'] ) );

// Features made of a List block draw their icon with CSS: its colour, size,
// box background and padding as custom properties, its box border and corners
// on the box itself.
$feat_icon_vars = [];
if ( ! empty( $attributes['featuresIconColor'] ) ) $feat_icon_vars['--sb-pt-icon-color'] = $attributes['featuresIconColor'];
if ( ! empty( $attributes['featureIconSize'] ) ) $feat_icon_vars['--sb-pt-icon-size'] = $H::ensure_unit( $attributes['featureIconSize'] );
if ( ! empty( $attributes['featureIconBgGradient'] ) ) {
	$feat_icon_vars['--sb-pt-icon-bg'] = $attributes['featureIconBgGradient'];
} elseif ( ! empty( $attributes['featureIconBgColor'] ) ) {
	$feat_icon_vars['--sb-pt-icon-bg'] = 'linear-gradient(' . $attributes['featureIconBgColor'] . ',' . $attributes['featureIconBgColor'] . ')';
}
$feat_icon_pad = $attributes['featureIconPadding'] ?? [];
if ( is_array( $feat_icon_pad ) && isset( $feat_icon_pad['top'] ) && '' !== $feat_icon_pad['top'] ) {
	$feat_icon_vars['--sb-pt-icon-pad'] = $H::ensure_unit( $feat_icon_pad['top'] );
}
$feat_icon_frame = $dims( $attributes['featureIconBorderRadius'] ?? [], 'radius' );
if ( ! empty( $attributes['featureIconBorder'] ) ) $feat_icon_frame = array_merge( $feat_icon_frame, $H::border_to_css_props( $attributes['featureIconBorder'] ) );

// ---- Ribbon ----
$ribbon_styles = $typo( $attributes['ribbonTypography'] ?? [] );
if ( ! empty( $attributes['ribbonColor'] ) ) $ribbon_styles['color'] = $attributes['ribbonColor'];
if ( ! empty( $attributes['ribbonBgGradient'] ) ) {
	$ribbon_styles['background'] = $attributes['ribbonBgGradient'];
} elseif ( ! empty( $attributes['ribbonBgColor'] ) ) {
	$ribbon_styles['background'] = $attributes['ribbonBgColor'];
}
if ( 'style1' === $ribbon_style ) {
	$ribbon_styles = array_merge( $ribbon_styles, $dims( $attributes['ribbonPadding'] ?? [], 'padding' ), $dims( $attributes['ribbonBorderRadius'] ?? [], 'radius' ) );
}

// ---- Button ----
$button_styles = $typo( $attributes['buttonTypography'] ?? [] );
if ( ! empty( $attributes['buttonTextColor'] ) ) $button_styles['color'] = $attributes['buttonTextColor'];
if ( ! empty( $attributes['buttonBgGradient'] ) ) {
	$button_styles['background'] = $attributes['buttonBgGradient'];
} elseif ( ! empty( $attributes['buttonBgColor'] ) ) {
	$button_styles['background-color'] = $attributes['buttonBgColor'];
}
$button_styles = array_merge( $button_styles, $dims( $attributes['buttonBorderRadius'] ?? [], 'radius' ), $dims( $attributes['buttonPadding'] ?? [], 'padding' ), $dims( $attributes['buttonMargin'] ?? [], 'margin' ), $shadow( $attributes['buttonBoxShadow'] ?? [] ) );
if ( ! empty( $attributes['buttonBorder'] ) ) $button_styles = array_merge( $button_styles, $H::border_to_css_props( $attributes['buttonBorder'] ) );

$button_hover_styles = [];
if ( ! empty( $attributes['buttonTextColorHover'] ) ) $button_hover_styles['color'] = $attributes['buttonTextColorHover'];
// A hover colour over a normal-state gradient must use the shorthand, or the gradient image stays on top.
if ( ! empty( $attributes['buttonBgGradientHover'] ) ) {
	$button_hover_styles['background'] = $attributes['buttonBgGradientHover'];
} elseif ( ! empty( $attributes['buttonBgColorHover'] ) ) {
	$button_hover_styles[ ! empty( $attributes['buttonBgGradient'] ) ? 'background' : 'background-color' ] = $attributes['buttonBgColorHover'];
}
$button_hover_styles = array_merge( $button_hover_styles, $shadow( $attributes['buttonBoxShadowHover'] ?? [] ) );
if ( ! empty( $attributes['buttonBorderHover'] ) ) $button_hover_styles = array_merge( $button_hover_styles, $H::border_to_css_props( $attributes['buttonBorderHover'] ) );

$button_icon_styles = [];
if ( ! empty( $attributes['buttonIconColor'] ) ) $button_icon_styles['color'] = $attributes['buttonIconColor'];

$btn_icon_before = [];
$btn_icon_after  = [];
if ( isset( $attributes['buttonIconSpacing'] ) && '' !== $attributes['buttonIconSpacing'] ) {
	$bis = $H::ensure_unit( $attributes['buttonIconSpacing'] );
	$btn_icon_before = [ 'margin-inline-end' => $bis ];
	$btn_icon_after  = [ 'margin-inline-start' => $bis ];
}

// ---- Button subtext ----
$subtext_styles = $typo( $attributes['buttonSubtextTypography'] ?? [] );
if ( ! empty( $attributes['buttonSubtextColor'] ) ) $subtext_styles['color'] = $attributes['buttonSubtextColor'];
$subtext_styles = array_merge( $subtext_styles, $dims( $attributes['buttonSubtextMargin'] ?? [], 'margin' ) );

// ---------------------------------------------------------------------------
// Responsive (Tablet / Mobile) overrides. The desktop CSS above is unchanged;
// these rules are emitted only when the matching per-device attribute is set,
// so existing content renders identically.
// ---------------------------------------------------------------------------
$build_dev = function ( $suffix ) use ( $attributes, $typo, $dims, $H, $ribbon_style ) {
	$dev_header_align = ( ! empty( $attributes[ 'headerAlignment' . $suffix ] ) ) ? [ 'text-align' => $attributes[ 'headerAlignment' . $suffix ] ] : [];

	// Title.
	$title = array_merge( $typo( $attributes[ 'titleTypography' . $suffix ] ?? [] ), $dev_header_align, $dims( $attributes[ 'titlePadding' . $suffix ] ?? [], 'padding' ), $dims( $attributes[ 'titleMargin' . $suffix ] ?? [], 'margin' ) );

	// Description.
	$desc = array_merge( $typo( $attributes[ 'descriptionTypography' . $suffix ] ?? [] ), $dev_header_align, $dims( $attributes[ 'descriptionPadding' . $suffix ] ?? [], 'padding' ), $dims( $attributes[ 'descriptionMargin' . $suffix ] ?? [], 'margin' ) );

	// Price wrap.
	$price_wrap = array_merge( $dev_header_align, $dims( $attributes[ 'priceMargin' . $suffix ] ?? [], 'margin' ) );

	// Amount / sale price / period.
	$amount = $typo( $attributes[ 'priceTypography' . $suffix ] ?? [] );
	$sale   = $typo( $attributes[ 'salePriceTypography' . $suffix ] ?? [] );
	$period = array_merge( $typo( $attributes[ 'periodTypography' . $suffix ] ?? [] ), $dims( $attributes[ 'periodMargin' . $suffix ] ?? [], 'margin' ) );

	// Currency.
	$currency = array_merge( $typo( $attributes[ 'currencyTypography' . $suffix ] ?? [] ), $dims( $attributes[ 'currencyMargin' . $suffix ] ?? [], 'margin' ) );

	// Features description.
	$fdesc = array_merge( $typo( $attributes[ 'featuresDescriptionTypography' . $suffix ] ?? [] ), $dims( $attributes[ 'featuresDescriptionPadding' . $suffix ] ?? [], 'padding' ), $dims( $attributes[ 'featuresDescriptionMargin' . $suffix ] ?? [], 'margin' ) );

	// Features list alignment + item.
	$features_align = ( ! empty( $attributes[ 'featureTextAlignment' . $suffix ] ) ) ? [ 'text-align' => $attributes[ 'featureTextAlignment' . $suffix ] ] : [];
	$features_li    = array_merge( $typo( $attributes[ 'featuresTextTypography' . $suffix ] ?? [] ), $dims( $attributes[ 'featuresPadding' . $suffix ] ?? [], 'padding' ), $dims( $attributes[ 'featuresMargin' . $suffix ] ?? [], 'margin' ) );
	if ( isset( $attributes[ 'featuresIconGap' . $suffix ] ) && '' !== $attributes[ 'featuresIconGap' . $suffix ] ) {
		$features_li['display']     = 'flex';
		$features_li['align-items'] = 'center';
		$features_li['gap']         = $H::ensure_unit( $attributes[ 'featuresIconGap' . $suffix ] );
		$features_li['--sb-pt-gap'] = $features_li['gap'];
	}

	// Feature icon padding (box variants).
	$feat_icon_box = $dims( $attributes[ 'featureIconPadding' . $suffix ] ?? [], 'padding' );

	// Ribbon typography + padding (style1) / alignment position swap (style2).
	$ribbon = $typo( $attributes[ 'ribbonTypography' . $suffix ] ?? [] );
	if ( 'style1' === $ribbon_style ) {
		$ribbon = array_merge( $ribbon, $dims( $attributes[ 'ribbonPadding' . $suffix ] ?? [], 'padding' ) );
	}

	// Button alignment + button.
	$btn_align = ( ! empty( $attributes[ 'btnAlignment' . $suffix ] ) ) ? [ 'text-align' => $attributes[ 'btnAlignment' . $suffix ] ] : [];
	// A Buttons block lines its buttons up with flex.
	$btn_justify_map = [ 'left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end' ];
	if ( $btn_align && isset( $btn_justify_map[ $btn_align['text-align'] ] ) ) {
		$btn_align['justify-content'] = $btn_justify_map[ $btn_align['text-align'] ];
	}

	// Feature icon box padding, for features made of a List block.
	$feat_icon_vars = [];
	$dev_pad        = $attributes[ 'featureIconPadding' . $suffix ] ?? [];
	if ( is_array( $dev_pad ) && isset( $dev_pad['top'] ) && '' !== $dev_pad['top'] ) {
		$feat_icon_vars['--sb-pt-icon-pad'] = $H::ensure_unit( $dev_pad['top'] );
	}
	$button    = array_merge( $typo( $attributes[ 'buttonTypography' . $suffix ] ?? [] ), $dims( $attributes[ 'buttonPadding' . $suffix ] ?? [], 'padding' ), $dims( $attributes[ 'buttonMargin' . $suffix ] ?? [], 'margin' ) );

	$btn_icon_before = [];
	$btn_icon_after  = [];
	if ( isset( $attributes[ 'buttonIconSpacing' . $suffix ] ) && '' !== $attributes[ 'buttonIconSpacing' . $suffix ] ) {
		$bis             = $H::ensure_unit( $attributes[ 'buttonIconSpacing' . $suffix ] );
		$btn_icon_before = [ 'margin-inline-end' => $bis ];
		$btn_icon_after  = [ 'margin-inline-start' => $bis ];
	}

	// Button subtext.
	$subtext = array_merge( $typo( $attributes[ 'buttonSubtextTypography' . $suffix ] ?? [] ), $dims( $attributes[ 'buttonSubtextMargin' . $suffix ] ?? [], 'margin' ) );

	// Features: the items are flex rows, so text-align alone cannot move them.
	$features_justify = [];
	if ( ! empty( $attributes[ 'featureTextAlignment' . $suffix ] ) ) {
		$map = [ 'left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end' ];
		if ( isset( $map[ $attributes[ 'featureTextAlignment' . $suffix ] ] ) ) {
			$features_justify = [ 'justify-content' => $map[ $attributes[ 'featureTextAlignment' . $suffix ] ] ];
		}
	}
	$features_li = array_merge( $features_li, $features_justify );

	// Style 2 ribbon side per device. The selector has to outrank the stylesheet's
	// .featured.style2 .shapeblock-ribbon.shapeblock-left/-right defaults.
	$ribbon_side = [];
	if ( 'style2' === $ribbon_style && ! empty( $attributes[ 'ribbonAlignment' . $suffix ] ) ) {
		$off = ( 'Mobile' === $suffix ) ? '-48px' : '-60px';
		if ( 'left' === $attributes[ 'ribbonAlignment' . $suffix ] ) {
			$ribbon_side = [ 'left' => $off, 'right' => 'auto', 'transform' => 'rotate(-45deg)' ];
		} else {
			$ribbon_side = [ 'right' => $off, 'left' => 'auto', 'transform' => 'rotate(45deg)' ];
		}
	}

	return [
		'.shapeblock-price-title-wrap'                   => $dev_header_align,
		'.shapeblock-price-title'                        => $title,
		'.shapeblock-subtitle-price'                     => $desc,
		'.shapeblock-price'                              => $price_wrap,
		'.shapeblock-price .shapeblock-amount'                => $amount,
		'.shapeblock-price .shapeblock-sale-price'            => $sale,
		'.shapeblock-price .shapeblock-period'                => $period,
		'.shapeblock-currency'                           => $currency,
		'.shapeblock-features-description'               => $fdesc,
		'ul.shapeblock-features'                         => $features_align,
		'.shapeblock-features li'                        => $features_li,
		'.shapeblock-features .feature-icon.icon-bg'     => $feat_icon_box,
		'.shapeblock-features .feature-icon.icon-border' => $feat_icon_box,
		'.shapeblock-ribbon'                             => $ribbon,
		'.featured.style2 .shapeblock-ribbon.shapeblock-ribbon' => $ribbon_side,
		'.shapeblock-btn-part'                           => $btn_align,
		'.shapeblock-button'                             => $button,
		'.shapeblock-btn-part .wp-block-button__link'    => $button,
		'.shapeblock-pricing-table.has-blocks'           => $feat_icon_vars,
		'.shapeblock-button .shapeblock-icon-before'          => $btn_icon_before,
		'.shapeblock-button .shapeblock-icon-after'           => $btn_icon_after,
		'.shapeblock-button-subtext'                     => $subtext,
	];
};

$dev_data = [ 'Tablet' => $build_dev( 'Tablet' ), 'Mobile' => $build_dev( 'Mobile' ) ];
$resp_css = '';
$resp_sub_selectors = [
	'.shapeblock-price-title-wrap',
	'.shapeblock-price-title',
	'.shapeblock-subtitle-price',
	'.shapeblock-price',
	'.shapeblock-price .shapeblock-amount',
	'.shapeblock-price .shapeblock-sale-price',
	'.shapeblock-price .shapeblock-period',
	'.shapeblock-currency',
	'.shapeblock-features-description',
	'ul.shapeblock-features',
	'.shapeblock-features li',
	'.shapeblock-features .feature-icon.icon-bg',
	'.shapeblock-features .feature-icon.icon-border',
	'.shapeblock-ribbon',
	'.featured.style2 .shapeblock-ribbon.shapeblock-ribbon',
	'.shapeblock-btn-part',
	'.shapeblock-button',
	'.shapeblock-btn-part .wp-block-button__link',
	'.shapeblock-pricing-table.has-blocks',
	'.shapeblock-button .shapeblock-icon-before',
	'.shapeblock-button .shapeblock-icon-after',
	'.shapeblock-button-subtext',
];
foreach ( $resp_sub_selectors as $sub_sel ) {
	$rdata = [];
	foreach ( [ 'Tablet' => 'tablet', 'Mobile' => 'mobile' ] as $suffix => $device_key ) {
		if ( ! empty( $dev_data[ $suffix ][ $sub_sel ] ) ) {
			$rdata[ $device_key ] = $dev_data[ $suffix ][ $sub_sel ];
		}
	}
	if ( ! empty( $rdata ) ) {
		$resp_css .= $H::generate_responsive_css( $selector . ' ' . $sub_sel, $rdata );
	}
}

// A Buttons block lines its buttons up with flex.
$btn_justify = [ 'left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end' ];
// Colours checked; alignments only from their own list.
$old_price_color = ! empty( $attributes['oldPriceColor'] ) ? $H::sanitize_css_color( (string) $attributes['oldPriceColor'], '' ) : '';
$feature_align   = isset( $attributes['featureTextAlignment'] ) && in_array( $attributes['featureTextAlignment'], [ 'left', 'center', 'right' ], true ) ? $attributes['featureTextAlignment'] : '';
$btn_align       = isset( $attributes['btnAlignment'] ) && isset( $btn_justify[ $attributes['btnAlignment'] ] ) ? $attributes['btnAlignment'] : '';

wp_enqueue_style( $style_handle );
$H::add_custom_style( $style_handle, $selector, $resp_css, [
	'.shapeblock-price-title-wrap'                         => $H::get_inline_styles( $header_align ),
	'.shapeblock-price-title'                              => $H::get_inline_styles( $title_styles ),
	'.shapeblock-price-title span'                         => ! empty( $attributes['titleHighlightColor'] ) ? 'color:' . $attributes['titleHighlightColor'] : '',
	'.shapeblock-subtitle-price'                           => $H::get_inline_styles( $desc_styles ),
	'.shapeblock-price'                                    => $H::get_inline_styles( $price_wrap_styles ),
	'.shapeblock-price .shapeblock-amount'                      => $H::get_inline_styles( $amount_styles ),
	'.shapeblock-price .shapeblock-sale-price'                  => $H::get_inline_styles( $sale_styles ),
	'.shapeblock-old-price'                                => '' !== $old_price_color ? 'color:' . $old_price_color : '',
	'.shapeblock-price .shapeblock-period'                      => $H::get_inline_styles( $period_styles ),
	'.shapeblock-currency'                                 => $H::get_inline_styles( $currency_styles ),
	'.shapeblock-features-description'                     => $H::get_inline_styles( $fdesc_styles ),
	'ul.shapeblock-features'                               => '' !== $feature_align ? 'text-align:' . $feature_align : '',
	'.shapeblock-features li'                              => $H::get_inline_styles( $features_text_styles ),
	'.shapeblock-features li .feature-icon'                => $H::get_inline_styles( $features_icon_styles ),
	'.shapeblock-features li svg path'                     => $H::get_inline_styles( $features_icon_fill ),
	'.shapeblock-features svg.feature-icon'                => $H::get_inline_styles( $feat_icon_size_svg ),
	'.shapeblock-features i.feature-icon'                  => $H::get_inline_styles( $feat_icon_size_i ),
	'.shapeblock-features .feature-icon.icon-bg'           => $H::get_inline_styles( $feat_icon_bg_styles ),
	'.shapeblock-features .feature-icon.icon-border'       => $H::get_inline_styles( $feat_icon_border_styles ),
	'.shapeblock-ribbon'                                   => $H::get_inline_styles( $ribbon_styles ),
	'.shapeblock-btn-part'                                 => '' !== $btn_align ? 'text-align:' . $btn_align . ';justify-content:' . $btn_justify[ $btn_align ] : '',
	'.shapeblock-button'                                   => $H::get_inline_styles( $button_styles ),
	'.shapeblock-button:hover'                             => $H::get_inline_styles( $button_hover_styles ),
	'.shapeblock-btn-part .wp-block-button__link'         => $H::get_inline_styles( $button_styles ),
	'.shapeblock-btn-part .wp-block-button__link:hover'   => $H::get_inline_styles( $button_hover_styles ),
	'.shapeblock-pricing-table.has-blocks'                 => $H::get_inline_styles( $feat_icon_vars ),
	'.has-blocks.has-feature-icon-box .shapeblock-features li::before' => $H::get_inline_styles( $feat_icon_frame ),
	'.shapeblock-button .shapeblock-icon-before, .shapeblock-button .shapeblock-icon-after' => $H::get_inline_styles( $button_icon_styles ),
	'.shapeblock-button .shapeblock-icon-before'                => $H::get_inline_styles( $btn_icon_before ),
	'.shapeblock-button .shapeblock-icon-after'                 => $H::get_inline_styles( $btn_icon_after ),
	'.shapeblock-button-subtext'                           => $H::get_inline_styles( $subtext_styles ),
] );

// The default feature icon (checkmark) below is a hard-coded SVG constant with no
// user input (only its class attribute is dynamic, and that is esc_attr()'d inline
// where it is echoed). wp_kses() lowercases every attribute name, which turns the
// case-sensitive viewBox into viewbox -- the browser then ignores it and the icon
// loses its intrinsic size. It is written as literal markup at its output point
// instead of being passed through wp_kses().
// Icon markup used elsewhere in this template: icon-font <i>, or a plain <span>.
$icon_allowed_html = array(
	'i'    => array(
		'class'       => true,
		'aria-hidden' => true,
	),
	'span' => array( 'class' => true ),
);

/** Renders the price markup honouring currency placement. */
$render_price_value = function ( $value ) use ( $currency, $currency_pos ) {
	$currency_html = '<span class="shapeblock-currency">' . esc_html( $currency ) . '</span>';
	if ( 'left' === $currency_pos ) {
		return $currency_html . esc_html( $value );
	}
	return esc_html( $value ) . $currency_html;
};

/** Renders the CTA button. */
$render_button = function () use ( $attributes, $H, $icon_allowed_html ) {
	if ( empty( $attributes['showButton'] ) ) {
		return;
	}
	$full_width = ! empty( $attributes['buttonFullWidth'] ) ? 'shapeblock--full-btn' : '';
	$url        = ! empty( $attributes['buttonUrl'] ) ? $attributes['buttonUrl'] : '#';
	$new_tab    = ! empty( $attributes['buttonTarget'] );
	$nofollow   = ! empty( $attributes['buttonNofollow'] );
	$icon       = isset( $attributes['buttonIcon'] ) ? $attributes['buttonIcon'] : '';
	$icon_pos   = isset( $attributes['buttonIconPosition'] ) ? sanitize_html_class( (string) $attributes['buttonIconPosition'], 'after' ) : 'after';
	$text       = isset( $attributes['buttonText'] ) ? $attributes['buttonText'] : '';
	$subtext    = isset( $attributes['buttonSubtext'] ) ? $attributes['buttonSubtext'] : '';
	$icon_html  = ( ! empty( $icon ) && 'none' !== $icon ) ? '<i class="shapeblock-icon ' . esc_attr( $icon ) . '" aria-hidden="true"></i>' : '';
	?>
	<div class="shapeblock-btn-part">
		<a href="<?php echo esc_url( $url ); ?>"<?php echo $new_tab ? ' target="_blank"' : ''; ?><?php echo ( $new_tab || $nofollow ) ? ' rel="' . esc_attr( trim( ( $new_tab ? 'noopener noreferrer ' : '' ) . ( $nofollow ? 'nofollow' : '' ) ) ) . '"' : ''; ?> class="shapeblock-button <?php echo esc_attr( $full_width ); ?>">
			<?php if ( 'before' === $icon_pos && $icon_html ) : ?>
				<span class="shapeblock-icon shapeblock-icon-before"><?php echo wp_kses( $icon_html, $icon_allowed_html ); ?></span>
			<?php endif; ?>
			<?php echo esc_html( $text ); ?>
			<?php if ( 'after' === $icon_pos && $icon_html ) : ?>
				<span class="shapeblock-icon shapeblock-icon-after"><?php echo wp_kses( $icon_html, $icon_allowed_html ); ?></span>
			<?php endif; ?>
		</a>
		<?php if ( ! empty( $subtext ) ) : ?>
			<p class="shapeblock-button-subtext"><?php echo esc_html( $subtext ); ?></p>
		<?php endif; ?>
	</div>
	<?php
};

$wrap_classes = 'shapeblock-pricing-table';
if ( $is_featured ) {
	$wrap_classes .= ' featured ' . $ribbon_style;
}

// The card made of blocks (heading, price, list, buttons ...): the card and
// its ribbon around them, the features' icon drawn by CSS.
if ( $block instanceof WP_Block && count( $block->inner_blocks ) ) {
	$feature_icon = isset( $attributes['featureIcon'] ) && in_array( $attributes['featureIcon'], array( 'check', 'check-circle', 'star', 'arrow', 'dot', 'none' ), true ) ? $attributes['featureIcon'] : 'check';
	$card_classes = $wrap_classes . ' has-blocks has-feature-icon-' . $feature_icon;
	if ( in_array( $icon_style, array( 'icon-bg', 'icon-border' ), true ) ) {
		$card_classes .= ' has-feature-icon-box has-feature-' . $icon_style;
	}
	if ( ! empty( $attributes['buttonFullWidth'] ) ) {
		$card_classes .= ' has-full-button';
	}
	?>
	<div <?php echo wp_kses_post( $block_wrap_attr ); ?>>
		<div class="<?php echo esc_attr( $card_classes ); ?>">
			<?php if ( $is_featured ) : ?>
				<p class="shapeblock-ribbon shapeblock-<?php echo esc_attr( $ribbon_align ); ?>"><?php echo esc_html( $featured_txt ); ?></p>
			<?php endif; ?>
			<?php echo wp_kses( $content, $H::template_allowed_html() ); ?>
		</div>
	</div>
	<?php
	return;
}
?>
<div <?php echo wp_kses_post( $block_wrap_attr ); ?>>
	<div class="<?php echo esc_attr( $wrap_classes ); ?>">
		<?php if ( $is_featured ) : ?>
			<p class="shapeblock-ribbon shapeblock-<?php echo esc_attr( $ribbon_align ); ?>"><?php echo esc_html( $featured_txt ); ?></p>
		<?php endif; ?>

		<div class="shapeblock-price-title-wrap"><h3 class="shapeblock-price-title"><?php echo wp_kses_post( $title ); ?></h3></div>
		<?php $description_tag = $H::text_tag( $description ); ?>
		<<?php echo esc_attr( $description_tag ); ?> class="shapeblock-subtitle-price"><?php echo wp_kses_post( $description ); ?></<?php echo esc_attr( $description_tag ); ?>>

		<div class="shapeblock-price">
			<?php if ( $on_sale ) : ?>
				<span class="shapeblock-old-price"><?php echo wp_kses( $render_price_value( $attributes['regularPrice'] ?? '' ), $icon_allowed_html ); ?></span>
				<span class="shapeblock-sale-price"><?php echo wp_kses( $render_price_value( $attributes['salePrice'] ?? '' ), $icon_allowed_html ); ?></span>
			<?php else : ?>
				<span class="shapeblock-amount"><?php echo wp_kses( $render_price_value( $attributes['price'] ?? '' ), $icon_allowed_html ); ?></span>
			<?php endif; ?>
			<span class="shapeblock-period"><?php echo esc_html( $separator . $period ); ?></span>
		</div>

		<?php if ( 'in_features' === $button_pos ) { $render_button(); } ?>

		<?php if ( ! empty( $features_des ) ) : ?>
			<?php $features_des_tag = $H::text_tag( $features_des ); ?>
			<<?php echo esc_attr( $features_des_tag ); ?> class="shapeblock-features-description"><?php echo wp_kses_post( $features_des ); ?></<?php echo esc_attr( $features_des_tag ); ?>>
		<?php endif; ?>

		<ul class="shapeblock-features">
			<?php foreach ( $features as $feature ) : ?>
				<li class="<?php echo esc_attr( $icon_style ); ?>">
					<?php
					$f_icon = isset( $feature['icon'] ) ? $feature['icon'] : '';
					if ( ! empty( $f_icon ) && 'none' !== $f_icon ) {
						echo '<i class="shapeblock-icon ' . esc_attr( $f_icon ) . ' feature-icon ' . esc_attr( $icon_style ) . '" aria-hidden="true"></i>';
					} else {
						?><svg class="feature-icon <?php echo esc_attr( $icon_style ); ?>" viewBox="0 0 24 24" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><path d="M9 16.2l-3.5-3.5L4 14.2l5 5 11-11-1.5-1.5z"/></svg><?php
					}
					?>
					<span class="shapeblock-feature-text"><?php echo esc_html( isset( $feature['text'] ) ? $feature['text'] : '' ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>

		<?php if ( 'after_features' === $button_pos ) { $render_button(); } ?>
	</div>
</div>
<?php } )( $attributes, $content, $block );
