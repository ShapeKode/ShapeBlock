<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

function shapeblock_create_block_post_list_block_init() {
	wp_register_style(
		'shapeblock-post-list-style',
		plugins_url( 'build/style-index.css', __FILE__ ),
		array( 'shapeblock-public-style' ),
		shapeblock_asset_version( __DIR__ . '/build/style-index.css' )
	);

	// The settings controls' own styles (spacing boxes), for the editor only.
	wp_register_style(
		'shapeblock-post-list-editor-style',
		plugins_url( 'build/index.css', __FILE__ ),
		array( 'shapeblock-post-list-style' ),
		shapeblock_asset_version( __DIR__ . '/build/index.css' )
	);

	register_block_type( __DIR__ . '/build', array(
		'style'        => 'shapeblock-post-list-style',
		'editor_style' => 'shapeblock-post-list-editor-style',
	) );
}
add_action( 'init', 'shapeblock_create_block_post_list_block_init' );
