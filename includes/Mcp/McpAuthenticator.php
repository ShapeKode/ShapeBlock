<?php
/**
 * Credential checks of the MCP server.
 *
 * @package ShapeBlock
 */

namespace ShapeBlock\Mcp;

use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the Bearer credential of a request into the WordPress user it acts as.
 *
 * The order matters. A credential is looked up first, by its hash's index; a
 * locked-out IP only gets its bad credentials refused with 429, so a lockout
 * caused by someone else behind the same proxy never cuts off a working
 * connection. A request with no credential at all is refused
 * without counting as a failure: that is how a client discovers it must
 * authenticate. A credential that matches but whose user may no longer use the
 * connection is a dead grant, answered with 403 rather than 401, because a 401
 * tells an OAuth client to authenticate again and it would loop through the
 * whole flow only to land back here.
 *
 * Two kinds of credential are accepted: pairing tokens an administrator creates,
 * and OAuth access tokens an AI client got by having a user approve it. Each
 * carries its own read-only state.
 */
final class McpAuthenticator {

	/**
	 * Pairing tokens.
	 *
	 * @var McpTokens
	 */
	private $tokens;

	/**
	 * OAuth authorization server.
	 *
	 * @var McpOAuth
	 */
	private $oauth;

	/**
	 * Rate limiter.
	 *
	 * @var McpRateLimiter
	 */
	private $limiter;

	/**
	 * Constructor.
	 *
	 * @param McpTokens      $tokens  Pairing tokens.
	 * @param McpOAuth       $oauth   OAuth authorization server.
	 * @param McpRateLimiter $limiter Rate limiter.
	 */
	public function __construct( McpTokens $tokens, McpOAuth $oauth, McpRateLimiter $limiter ) {
		$this->tokens  = $tokens;
		$this->oauth   = $oauth;
		$this->limiter = $limiter;
	}

	/**
	 * The capability a credential's user must keep for the credential to work.
	 *
	 * Not `manage_options`: editors and authors build pages with these tools too.
	 * Each ability checks its own, finer capability on top of this floor.
	 *
	 * @return string
	 */
	public static function capability() {
		/**
		 * Filters the capability a user needs for their MCP connections to work.
		 *
		 * @param string $capability Capability.
		 */
		$capability = apply_filters( 'shapeblock_mcp_capability', 'edit_posts' );

		return is_string( $capability ) && '' !== $capability ? $capability : 'edit_posts';
	}

	/**
	 * Authenticates a request and switches to its user.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array{id: string, type: string, user_id: int, name: string, read_only: bool, last_used: int}|WP_REST_Response
	 *         The credential, or the response that refuses the request.
	 */
	public function authenticate( WP_REST_Request $request ) {
		McpStore::maybe_install();

		$presented  = $this->bearer_token( $request );
		$credential = '' === $presented ? null : $this->resolve( $presented );

		if ( null === $credential ) {
			// A locked-out IP is told so, but a good credential from it still works (see McpRateLimiter).
			if ( '' !== $presented && $this->limiter->is_locked() ) {
				$response = McpServer::http_error( null, McpServer::SERVER_ERROR, __( 'Too many failed attempts. Try again later.', 'shapeblock' ), 429 );
				$response->header( 'Retry-After', (string) $this->limiter->retry_after() );
				$response->header( 'WWW-Authenticate', $this->challenge() );

				return $response;
			}

			if ( '' !== $presented ) {
				$this->limiter->record_failure();
			}

			$response = McpServer::http_error( null, McpServer::SERVER_ERROR, __( 'Unauthorized: connect through OAuth, or send a ShapeBlock MCP token as "Authorization: Bearer <token>".', 'shapeblock' ), 401 );
			$response->header( 'WWW-Authenticate', $this->challenge() );

			return $response;
		}

		$this->limiter->clear_failures();

		$user = get_user_by( 'id', $credential['user_id'] );

		if ( ! $user || ! user_can( $user, self::capability() ) ) {
			return McpServer::http_error(
				null,
				McpServer::SERVER_ERROR,
				__( 'This connection was created by a user who no longer exists or may no longer edit content. Create a new connection.', 'shapeblock' ),
				403,
				array( 'error' => 'credential_user_not_allowed' )
			);
		}

		if ( ! $this->limiter->allow_request( $credential ) ) {
			$response = McpServer::http_error( null, McpServer::SERVER_ERROR, __( 'Too many requests from this connection. Slow down and try again in a minute.', 'shapeblock' ), 429 );
			$response->header( 'Retry-After', '60' );

			return $response;
		}

		wp_set_current_user( $user->ID );

		/**
		 * Fires when an MCP request has been authenticated, before it is handled.
		 *
		 * @param array{id: string, type: string, user_id: int, name: string, read_only: bool, last_used: int} $credential Credential.
		 */
		do_action( 'shapeblock_mcp_authenticated', $credential );

		return $credential;
	}

	/**
	 * Matches a presented credential.
	 *
	 * @param string $presented Credential.
	 * @return array<string, mixed>|null The credential row (McpStore), with `id`,
	 *                                   `type`, `user_id`, `name` and `read_only`.
	 */
	private function resolve( $presented ) {
		$row = $this->tokens->verify( $presented );

		if ( ! is_array( $row ) ) {
			$row = $this->oauth->validate_access_token( $presented );
		}

		if ( ! is_array( $row ) ) {
			return null;
		}

		// Hashes stay here: nothing downstream (hooks, the log) needs them.
		return array(
			'id'        => $row['id'],
			'type'      => $row['type'],
			'user_id'   => (int) $row['user_id'],
			'name'      => $row['name'],
			'read_only' => (bool) $row['read_only'],
			'last_used' => (int) $row['last_used'],
		);
	}

	/**
	 * The Bearer credential of a request.
	 *
	 * Tokens are only ever read from the Authorization header, never from the
	 * URL: URLs end up in access logs, proxies and browser history.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	private function bearer_token( WP_REST_Request $request ) {
		$header = (string) $request->get_header( 'authorization' );

		return 1 === preg_match( '/^\s*Bearer\s+(\S+)\s*$/i', $header, $matches ) ? $matches[1] : '';
	}

	/**
	 * The WWW-Authenticate challenge.
	 *
	 * `resource_metadata` (RFC 9728) is how an OAuth client finds the
	 * authorization server, so a client given only the URL can connect.
	 *
	 * @return string
	 */
	private function challenge() {
		$challenge = sprintf( 'Bearer realm="ShapeBlock MCP", resource_metadata="%s", scope="%s"', McpOAuth::resource_metadata_url(), implode( ' ', McpOAuth::SCOPES ) );

		/**
		 * Filters the WWW-Authenticate challenge of the MCP endpoint.
		 *
		 * @param string $challenge Header value.
		 */
		$filtered = apply_filters( 'shapeblock_mcp_auth_challenge', $challenge );

		return is_string( $filtered ) && '' !== $filtered ? $filtered : $challenge;
	}
}
