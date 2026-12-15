<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

function shapeblock_create_block_menu_block_init() {
	// Shared style handle (front-end + editor) so render.php styling stays consistent.
	// Version follows the CSS file's modified time so style updates always bust the browser cache.
	$style_file = __DIR__ . '/build/style-index.css';
	$style_ver  = file_exists( $style_file ) ? filemtime( $style_file ) : SHAPEBLOCK_VERSION;
	wp_register_style(
		'shapeblock-menu-style',
		plugins_url( 'build/style-index.css', __FILE__ ),
		array( 'shapeblock-public-style' ),
		$style_ver
	);

	register_block_type(
		__DIR__ . '/build',
		array(
			'style'        => 'shapeblock-menu-style',
			'editor_style' => 'shapeblock-menu-style',
		)
	);
}
add_action( 'init', 'shapeblock_create_block_menu_block_init' );

/**
 * Fetch the full Google Fonts family list from the Google Fonts API.
 *
 * Only ever called when the site owner has opted in ( see
 * shapeblock_google_fonts_enabled() ); returns an empty array otherwise.
 *
 * The result is cached for a week to avoid a remote request on every editor load.
 * Returns an empty array on failure; the editor then falls back to a bundled list.
 *
 * @return array List of Google font family names.
 */
function shapeblock_menu_get_google_fonts() {
	// The catalogue is only fetched once the site owner has switched the
	// Google Fonts connection on in ShapeBlock > General ( off by default ).
	if ( ! shapeblock_google_fonts_enabled() ) {
		return array();
	}

	// An empty array is a cached failure: try Google again only after it expires.
	$cached = get_transient( 'shapeblock_menu_google_fonts' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$fonts    = array();
	$response = wp_remote_get(
		'https://fonts.google.com/metadata/fonts',
		array( 'timeout' => 10 )
	);

	if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
		$body = wp_remote_retrieve_body( $response );
		// The endpoint prefixes its JSON with an anti-hijacking token; strip it before decoding.
		$body = preg_replace( '/^\)\]\}\'?/', '', ltrim( (string) $body ) );
		$data = json_decode( $body, true );
		if ( isset( $data['familyMetadataList'] ) && is_array( $data['familyMetadataList'] ) ) {
			foreach ( $data['familyMetadataList'] as $item ) {
				if ( ! empty( $item['family'] ) ) {
					$fonts[] = sanitize_text_field( $item['family'] );
				}
			}
		}
	}

	set_transient( 'shapeblock_menu_google_fonts', $fonts, empty( $fonts ) ? 10 * MINUTE_IN_SECONDS : WEEK_IN_SECONDS );

	return $fonts;
}

/**
 * Expose the fetched Google Fonts list to the Menu block editor script.
 */
function shapeblock_menu_enqueue_google_fonts_list() {
	$fonts  = shapeblock_menu_get_google_fonts();
	$handle = 'shapeblock-menu-editor-script';
	if ( ! empty( $fonts ) && wp_script_is( $handle, 'registered' ) ) {
		wp_add_inline_script(
			$handle,
			'window.shapeblockMenuFonts = ' . wp_json_encode( array_values( $fonts ) ) . ';',
			'before'
		);
	}
}
add_action( 'enqueue_block_editor_assets', 'shapeblock_menu_enqueue_google_fonts_list' );

/**
 * Recursively sanitize a saved menu tree ( bounded depth / count ) before it is stored.
 *
 * @param mixed $items Raw items array.
 * @param int   $depth Current recursion depth.
 * @return array Clean items.
 */
function shapeblock_menu_sanitize_items( $items, $depth = 0 ) {
	$out = array();
	if ( ! is_array( $items ) || $depth > 10 ) {
		return $out;
	}
	$count = 0;
	foreach ( $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		if ( ++$count > 200 ) {
			break;
		}
		$node = array();
		if ( isset( $item['label'] ) ) {
			$node['label'] = wp_kses( (string) $item['label'], array( 'strong' => array(), 'b' => array(), 'em' => array(), 'i' => array() ) );
		}
		if ( isset( $item['url'] ) ) {
			$node['url'] = esc_url_raw( (string) $item['url'] );
		}
		if ( isset( $item['description'] ) ) {
			$node['description'] = sanitize_text_field( (string) $item['description'] );
		}
		if ( isset( $item['newTab'] ) ) {
			$node['newTab'] = (bool) $item['newTab'];
		}
		if ( isset( $item['objectId'] ) ) {
			$node['objectId'] = absint( $item['objectId'] );
		}
		if ( isset( $item['objectType'] ) ) {
			$node['objectType'] = sanitize_key( $item['objectType'] );
		}
		if ( isset( $item['iconType'] ) ) {
			$node['iconType'] = sanitize_key( $item['iconType'] );
		}
		if ( isset( $item['iconName'] ) ) {
			$node['iconName'] = sanitize_key( $item['iconName'] );
		}
		if ( isset( $item['iconUrl'] ) ) {
			$node['iconUrl'] = esc_url_raw( (string) $item['iconUrl'] );
		}
		if ( isset( $item['iconId'] ) ) {
			$node['iconId'] = absint( $item['iconId'] );
		}
		if ( isset( $item['iconSide'] ) ) {
			$node['iconSide'] = sanitize_key( $item['iconSide'] );
		}
		$node['children'] = ( isset( $item['children'] ) && is_array( $item['children'] ) ) ? shapeblock_menu_sanitize_items( $item['children'], $depth + 1 ) : array();
		$out[] = $node;
	}
	return $out;
}

/**
 * Who may read or write the "last used menu" convenience value.
 *
 * This is not site configuration: it only mirrors menu items the same user can
 * already create and see by placing the Menu block, and every item is run
 * through shapeblock_menu_sanitize_items() before it is stored. The capability
 * therefore matches the one the block editor itself requires.
 *
 * @return bool
 */
function shapeblock_menu_last_permission() {
	return current_user_can( 'edit_posts' );
}

/**
 * Who may overwrite the "last used menu" value.
 *
 * It is one site-wide option, so replacing it needs the same capability as
 * editing a navigation menu, not just the right to write a post.
 *
 * @return bool
 */
function shapeblock_menu_last_write_permission() {
	return current_user_can( 'edit_theme_options' );
}

/**
 * REST: remember the most recently edited menu, and hand it back so a freshly inserted
 * block can auto-restore it ( the way a brand-new menu comes pre-filled by default ).
 */
function shapeblock_menu_register_last_route() {
	register_rest_route(
		'shapeblock/v1',
		'/menu-last',
		array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => 'shapeblock_menu_get_last',
				'permission_callback' => 'shapeblock_menu_last_permission',
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => 'shapeblock_menu_save_last',
				'permission_callback' => 'shapeblock_menu_last_write_permission',
				'args'                => array(
					'items' => array(
						'type'     => 'array',
						'required' => true,
					),
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'shapeblock_menu_register_last_route' );

/**
 * REST GET: return the last saved menu items.
 *
 * @return WP_REST_Response
 */
function shapeblock_menu_get_last() {
	$items = get_option( 'shapeblock_menu_last_items', array() );
	if ( ! is_array( $items ) ) {
		$items = array();
	}
	return rest_ensure_response( array( 'items' => $items ) );
}

/**
 * REST POST: store the current menu items as the last used menu.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function shapeblock_menu_save_last( WP_REST_Request $request ) {
	$items = shapeblock_menu_sanitize_items( $request->get_param( 'items' ) );
	update_option( 'shapeblock_menu_last_items', $items, false );
	return rest_ensure_response( array( 'saved' => true ) );
}

/**
 * Is a menu item's link the page being viewed?
 *
 * Compares scheme-less host + path, ignoring a trailing slash, the query string
 * and the fragment. Used to mark the current item so the Active colour options
 * apply to it.
 *
 * @param string $url Item link.
 * @return bool
 */
/**
 * Whether one of these sub-menu items ( at any depth ) is the page being viewed,
 * so its parent can show the active colour too.
 *
 * @param array $children Sub-menu items.
 * @return bool
 */
function shapeblock_menu_has_current_child( $children ) {
	foreach ( (array) $children as $child ) {
		if ( ! is_array( $child ) ) {
			continue;
		}
		if ( isset( $child['url'] ) && shapeblock_menu_is_current_url( (string) $child['url'] ) ) {
			return true;
		}
		if ( ! empty( $child['children'] ) && shapeblock_menu_has_current_child( $child['children'] ) ) {
			return true;
		}
	}
	return false;
}

function shapeblock_menu_is_current_url( $url ) {
	if ( ! is_string( $url ) || '' === $url || '#' === $url[0] || is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return false;
	}
	// With plain permalinks (?cat=3, ?page_id=7) the query string is the address, so it is compared too.
	static $plain = null;
	static $current = null;
	if ( null === $current ) {
		global $wp;
		$plain   = '' === (string) get_option( 'permalink_structure' );
		$request = ( $wp instanceof WP ) ? $wp->request : '';
		$current = home_url( '/' . ltrim( (string) $request, '/' ) );
		if ( $plain && isset( $_SERVER['QUERY_STRING'] ) ) {
			$current .= '?' . sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) );
		}
	}
	$normalize = function ( $u ) use ( $plain ) {
		$parts = wp_parse_url( $u );
		if ( empty( $parts['host'] ) ) {
			$parts = wp_parse_url( home_url( '/' . ltrim( $u, '/' ) ) );
		}
		$host  = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
		$port  = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		$path  = isset( $parts['path'] ) ? untrailingslashit( $parts['path'] ) : '';
		$query = array();
		if ( $plain && ! empty( $parts['query'] ) ) {
			wp_parse_str( $parts['query'], $query );
			ksort( $query );
		}
		return $host . $port . $path . ( $query ? '?' . http_build_query( $query ) : '' );
	};
	return $normalize( $url ) === $normalize( $current );
}
