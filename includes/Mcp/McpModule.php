<?php
/**
 * ShapeBlock MCP server module.
 *
 * @package ShapeBlock
 */

namespace ShapeBlock\Mcp;

use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Serves ShapeBlock's own MCP endpoint, so AI clients connect without any other plugin.
 *
 * The endpoint is `/wp-json/shapeblock/v1/mcp`. It lives in the REST API
 * because that is the one URL space every WordPress host already routes, caches
 * correctly and keeps out of page caches. It does not depend on, or clash with,
 * the MCP Adapter plugin: the adapter serves its own routes under `mcp/`, and
 * the abilities stay registered for it and for any other Abilities client.
 *
 * The server is off until an administrator switches it on. Abilities stay
 * registered either way: they check permissions on every call, so registering
 * them exposes nothing.
 */
final class McpModule {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'shapeblock/v1';

	/**
	 * REST route of the endpoint.
	 *
	 * @var string
	 */
	const ROUTE = '/mcp';

	/**
	 * Option holding the server settings.
	 *
	 * @var string
	 */
	const OPTION = 'shapeblock_mcp_settings';

	/**
	 * Server.
	 *
	 * @var McpServer
	 */
	private $server;

	/**
	 * Pairing tokens.
	 *
	 * @var McpTokens
	 */
	private $tokens;

	/**
	 * Constructor.
	 *
	 * @param McpServer $server Server.
	 * @param McpTokens $tokens Pairing tokens.
	 */
	public function __construct( McpServer $server, McpTokens $tokens ) {
		$this->server = $server;
		$this->tokens = $tokens;
	}

	/**
	 * Registers the module's WordPress hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_init', array( McpStore::class, 'maybe_install' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'keep_json_errors_in_protocol' ), 10, 3 );
		add_filter( 'rest_post_dispatch', array( $this, 'allow_post_only' ), 11, 3 );
		add_action( 'deleted_user', array( $this, 'revoke_user_tokens' ) );
		add_action( 'remove_user_from_blog', array( $this, 'revoke_user_tokens' ) );
	}

	/**
	 * Whether the MCP server is switched on.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = get_option( self::OPTION, array() );
		$enabled  = is_array( $settings ) && ! empty( $settings['enabled'] );

		/**
		 * Filters whether the ShapeBlock MCP server answers requests.
		 *
		 * @param bool $enabled Whether the server is on.
		 */
		return (bool) apply_filters( 'shapeblock_mcp_enabled', $enabled );
	}

	/**
	 * Switches the server on or off.
	 *
	 * @param bool $enabled Whether the server should answer.
	 * @return void
	 */
	public static function set_enabled( $enabled ) {
		self::set_setting( 'enabled', (bool) $enabled );
	}

	/**
	 * One stored setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed The value, or null when unset.
	 */
	public static function setting( $key ) {
		$settings = get_option( self::OPTION, array() );

		return is_array( $settings ) && isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * Stores one setting.
	 *
	 * The option is autoloaded: the rate limiter reads it on every request.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Value.
	 * @return void
	 */
	public static function set_setting( $key, $value ) {
		$settings = get_option( self::OPTION, array() );
		$settings = is_array( $settings ) ? $settings : array();

		$settings[ $key ] = $value;

		update_option( self::OPTION, $settings, true );
	}

	/**
	 * URL AI clients connect to.
	 *
	 * @return string
	 */
	public static function endpoint_url() {
		return rest_url( self::REST_NAMESPACE . self::ROUTE );
	}

	/**
	 * Registers the endpoint.
	 *
	 * The REST permission callback lets every request through on purpose: the
	 * server authenticates the Bearer credential itself, because it must answer
	 * an unauthenticated request with an MCP-shaped 401 and challenge, not with
	 * WordPress' generic REST error.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => array( 'POST', 'GET', 'DELETE' ),
				'callback'            => array( $this->server, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Lets the server answer a malformed JSON body itself.
	 *
	 * WordPress refuses a request with an unparsable JSON body before the route
	 * callback runs, with a REST error a JSON-RPC client cannot read. For this
	 * route only, that one error is dropped so the server can answer with the
	 * JSON-RPC parse error the protocol asks for. Every other error, and every
	 * other route, is left alone.
	 *
	 * @param mixed           $response Response so far, or a WP_Error.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function keep_json_errors_in_protocol( $response, $handler, $request ) {
		if ( ! $response instanceof WP_Error || 'rest_invalid_json' !== $response->get_error_code() || ! $request instanceof WP_REST_Request ) {
			return $response;
		}

		return '/' . self::REST_NAMESPACE . self::ROUTE === $request->get_route() ? null : $response;
	}

	/**
	 * Advertises POST as the only method of the endpoint.
	 *
	 * The route also takes GET and DELETE, only so the server can refuse them
	 * with an MCP-shaped 405. WordPress' own `Allow` header (priority 10) lists
	 * every registered method, which would tell a client GET works.
	 *
	 * @param mixed           $response Response.
	 * @param mixed           $server   REST server.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function allow_post_only( $response, $server, $request ) {
		if ( $response instanceof \WP_REST_Response && $request instanceof WP_REST_Request && '/' . self::REST_NAMESPACE . self::ROUTE === $request->get_route() ) {
			$response->header( 'Allow', 'POST' );
		}

		return $response;
	}

	/**
	 * Revokes the tokens of a user who was deleted or removed from the site.
	 *
	 * The server already refuses them, since the user fails the capability check;
	 * removing them keeps the list of connections honest.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public function revoke_user_tokens( $user_id ) {
		$this->tokens->revoke_user( (int) $user_id );
	}
}
