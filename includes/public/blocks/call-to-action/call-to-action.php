<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

function shapeblock_create_block_call_to_action_block_init() {
	wp_register_style(
		'shapeblock-call-to-action-style',
		plugins_url( 'build/style-index.css', __FILE__ ),
		array( 'shapeblock-public-style' ),
		shapeblock_asset_version( __DIR__ . '/build/style-index.css' )
	);

	wp_register_style(
		'shapeblock-call-to-action-editor-style',
		plugins_url( 'build/index.css', __FILE__ ),
		array( 'shapeblock-call-to-action-style' ),
		shapeblock_asset_version( __DIR__ . '/build/index.css' )
	);

	register_block_type( __DIR__ . '/build', array(
		'style'        => 'shapeblock-call-to-action-style',
		'editor_style' => 'shapeblock-call-to-action-editor-style',
	) );
}
add_action( 'init', 'shapeblock_create_block_call_to_action_block_init' );
