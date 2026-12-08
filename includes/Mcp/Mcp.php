<?php
/**
 * Wires the ShapeBlock MCP server together.
 *
 * @package ShapeBlock
 */

namespace ShapeBlock\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the MCP classes once and registers their hooks.
 *
 * The abilities are registered whether or not the server is switched on: they
 * check permissions on every call, so registering them exposes nothing, and
 * other Abilities API clients (such as the MCP Adapter plugin) can use them too.
 */
final class Mcp {

	/**
	 * Creates the server's parts and registers their hooks. Runs once.
	 *
	 * @return void
	 */
	public static function boot() {
		static $booted = false;

		if ( $booted ) {
			return;
		}

		$booted = true;

		$store   = new McpStore();
		$tokens  = new McpTokens( $store );
		$oauth   = new McpOAuth( $store );
		$tools   = new McpToolRegistry();
		$limiter = new McpRateLimiter( $store );

		( new Abilities() )->register();
		( new McpModule( new McpServer( $tools, new McpAuthenticator( $tokens, $oauth, $limiter ) ), $tokens ) )->register();
		( new McpOAuthController( $oauth, $limiter, $tools ) )->register();

		// admin-post.php counts as admin too, so the screens' form handlers are registered there.
		if ( is_admin() ) {
			( new McpAdminPage( $tokens, $oauth, $tools, $store ) )->register();
		}
	}
}
