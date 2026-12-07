<?php
/**
 * Uninstall routine — runs once when the plugin is deleted from the Plugins screen.
 *
 * Removes every option and transient ShapeBlock creates:
 * - shapeblock_colors
 * - shapeblock_layout
 * - shapeblock_menu_last_items
 * - shapeblock_default_blocks
 * - every shapeblock_block_<id> option (one per block; deleted by pattern so
 *   future blocks are cleaned up too, not just the ones that exist today)
 * - the shapeblock_menu_google_fonts and shapeblock_activation_redirect transients
 * - the MCP server's options and its {prefix}shapeblock_mcp_credentials table
 *
 * Deliberately NOT removed: content in the `shapeblock-template` and
 * `shapeblock-builder` post types. Those are the site owner's authored work
 * (custom templates, Theme Builder headers/footers), not plugin
 * configuration, and deleting it silently on uninstall would destroy content
 * the owner may still want, e.g. to reuse after reinstalling. See readme.txt.
 *
 * @package ShapeBlock
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete every option/transient ShapeBlock created on a single site.
 */
function shapeblock_uninstall_cleanup_site() {
	delete_option( 'shapeblock_colors' );
	delete_option( 'shapeblock_layout' );
	delete_option( 'shapeblock_menu_last_items' );
	delete_option( 'shapeblock_default_blocks' );
	delete_transient( 'shapeblock_menu_google_fonts' );
	delete_transient( 'shapeblock_activation_redirect' );

	// MCP server: settings, registered AI clients and the connections table.
	// Codes, fetched client documents and rate-limit counters are transients
	// that expire on their own.
	delete_option( 'shapeblock_mcp_settings' );
	delete_option( 'shapeblock_mcp_oauth_clients' );
	delete_option( 'shapeblock_mcp_schema_version' );
	$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'DROP TABLE IF EXISTS %i', $GLOBALS['wpdb']->prefix . 'shapeblock_mcp_credentials' ) );

	// Category colours (Posts > Categories).
	delete_metadata( 'term', 0, 'shapeblock_color', '', true );

	// Appsero usage data: the choice in its notice and its weekly send.
	delete_option( 'shapeblock_allow_tracking' );
	delete_option( 'shapeblock_tracking_notice' );
	delete_option( 'shapeblock_tracking_last_send' );
	wp_clear_scheduled_hook( 'shapeblock_tracker_send_event' );

	/*
	 * One `shapeblock_block_<id>` option per block (~30 today). There is no
	 * options API call that deletes by pattern, but the names can be found
	 * without a query: wp_load_alloptions() reads the options cache WordPress
	 * has already populated, so no direct SQL is needed here.
	 */
	foreach ( array_keys( wp_load_alloptions() ) as $option_name ) {
		if ( 0 === strpos( $option_name, 'shapeblock_block_' ) ) {
			delete_option( $option_name );
		}
	}

	// An option kept out of autoload is not in that cache. Each block's option
	// is named after its folder, so those names are deleted as well.
	foreach ( (array) glob( __DIR__ . '/includes/public/blocks/*', GLOB_ONLYDIR ) as $block_dir ) {
		delete_option( 'shapeblock_block_' . basename( $block_dir ) );
	}
}

if ( is_multisite() ) {
	$shapeblock_site_ids = get_sites( array( 'fields' => 'ids' ) );
	foreach ( $shapeblock_site_ids as $shapeblock_site_id ) {
		switch_to_blog( $shapeblock_site_id );
		shapeblock_uninstall_cleanup_site();
		restore_current_blog();
	}
} else {
	shapeblock_uninstall_cleanup_site();
}
