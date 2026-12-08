<?php
/**
 * OAuth 2.1 authorization server of the MCP endpoint.
 *
 * @package ShapeBlock
 */

namespace ShapeBlock\Mcp;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Lets an AI client connect with nothing but the endpoint URL.
 *
 * Claude, ChatGPT, Gemini and other hosted MCP clients take a URL and then run OAuth:
 * the endpoint answers 401 with a pointer to its protected resource metadata
 * (RFC 9728), that names this authorization server, the client learns its
 * endpoints (RFC 8414), identifies itself, sends the person to the site to log
 * in and approve, and swaps the code it gets back for tokens. This class is the
 * storage and the rules; McpOAuthController puts them on URLs.
 *
 * The site is its own authorization server. Approving happens on the site, as a
 * logged-in WordPress user, and the tokens act as that user, so they can never
 * do more than the person who approved them.
 *
 * Rules that matter for security:
 * - Public clients only, with PKCE S256 always required. A client secret could
 *   not be kept secret in a desktop app or a CLI anyway.
 * - Clients identify themselves through a Client ID Metadata Document (the
 *   client_id is an https URL the server fetches) or, for older clients, through
 *   dynamic client registration (RFC 7591), which MCP 2026-07-28 deprecates.
 * - redirect_uri must match a registered one exactly.
 * - Codes live 60 seconds and work once. Access tokens live an hour. Refresh
 *   tokens live 30 days and are replaced on every use; a replaced one presented
 *   after a short grace period revokes the grant. The Gemini app is the one
 *   exception: it requires its refresh token to be kept and extended instead.
 * - Tokens are bound to this resource (RFC 8707) and stored only as SHA-256
 *   hashes, one McpStore row per grant.
 * - The authorization response carries `iss` (RFC 9207), so a client talking to
 *   several authorization servers cannot be tricked into mixing them up.
 */
final class McpOAuth {

	/**
	 * Option holding registered (DCR) clients.
	 *
	 * @var string
	 */
	const CLIENTS_OPTION = 'shapeblock_mcp_oauth_clients';

	/**
	 * Transient prefix of authorization codes and fetched client documents.
	 *
	 * @var string
	 */
	const TRANSIENT_PREFIX = 'shapeblock_mcp_oauth_';

	/**
	 * Token lifetimes, in seconds.
	 *
	 * @var int
	 */
	const CODE_TTL    = 60;
	const ACCESS_TTL  = 3600;
	const REFRESH_TTL = 2592000;

	/**
	 * Seconds a replaced refresh token still works.
	 *
	 * Clients sometimes refresh twice at the same moment, for example from two
	 * windows. Both use the same refresh token; the one that comes second must
	 * not be treated as a thief. Inside this window it gets its own token pair,
	 * kept next to the first. After it, the replaced token is proof of theft
	 * (OAuth 2.1, refresh token rotation) and the whole grant is revoked.
	 *
	 * @var int
	 */
	const REFRESH_GRACE = 30;

	/**
	 * Scopes. `read` runs read tools, `write` also the tools that change the site.
	 *
	 * @var string[]
	 */
	const SCOPES = array( 'read', 'write' );

	/**
	 * Token prefixes.
	 *
	 * @var string
	 */
	const ACCESS_PREFIX  = 'sbmcpat_';
	const REFRESH_PREFIX = 'sbmcprt_';

	/**
	 * Most registered clients and grants a site keeps.
	 *
	 * @var int
	 */
	const MAX_CLIENTS = 100;
	const MAX_GRANTS  = 200;

	/**
	 * Storage of grants.
	 *
	 * @var McpStore
	 */
	private $store;

	/**
	 * Constructor.
	 *
	 * @param McpStore $store Storage of grants.
	 */
	public function __construct( McpStore $store ) {
		$this->store = $store;
	}

	/**
	 * Issuer identifier: the authorization server's base URL.
	 *
	 * It sits under the REST API, so every discovery URL derived from it can be
	 * served on hosts where WordPress is in a subfolder or `/.well-known/` is
	 * taken by the web server.
	 *
	 * @return string
	 */
	public static function issuer() {
		return untrailingslashit( rest_url( McpModule::REST_NAMESPACE . '/oauth' ) );
	}

	/**
	 * The protected resource: the MCP endpoint, as clients name it.
	 *
	 * @return string
	 */
	public static function resource() {
		return untrailingslashit( McpModule::endpoint_url() );
	}

	/**
	 * URL of the protected resource metadata, given in the 401 challenge.
	 *
	 * @return string
	 */
	public static function resource_metadata_url() {
		return rest_url( McpModule::REST_NAMESPACE . '/mcp/oauth-protected-resource' );
	}

	/**
	 * URL people are sent to for approving a client.
	 *
	 * admin-post.php, because it is where WordPress already knows the logged-in
	 * user from the cookie and sends anyone else to the login screen.
	 *
	 * @return string
	 */
	public static function authorize_url() {
		return admin_url( 'admin-post.php?action=' . McpOAuthController::AUTHORIZE_ACTION );
	}

	/**
	 * Protected resource metadata (RFC 9728).
	 *
	 * @return array<string, mixed>
	 */
	public static function protected_resource_metadata() {
		return array(
			'resource'                 => self::resource(),
			'authorization_servers'    => array( self::issuer() ),
			'scopes_supported'         => self::SCOPES,
			'bearer_methods_supported' => array( 'header' ),
			'resource_name'            => sprintf(
				/* translators: %s: site name. */
				__( 'ShapeBlock on %s', 'shapeblock' ),
				wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
			),
		);
	}

	/**
	 * Authorization server metadata (RFC 8414).
	 *
	 * @return array<string, mixed>
	 */
	public static function authorization_server_metadata() {
		$base = McpModule::REST_NAMESPACE . '/oauth';

		return array(
			'issuer'                                => self::issuer(),
			'authorization_endpoint'                => self::authorize_url(),
			'token_endpoint'                        => rest_url( $base . '/token' ),
			'registration_endpoint'                 => rest_url( $base . '/register' ),
			'revocation_endpoint'                   => rest_url( $base . '/revoke' ),
			'response_types_supported'              => array( 'code' ),
			'response_modes_supported'              => array( 'query' ),
			'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'token_endpoint_auth_methods_supported' => array( 'none' ),
			'revocation_endpoint_auth_methods_supported' => array( 'none' ),
			'scopes_supported'                      => self::SCOPES,
			'client_id_metadata_document_supported' => true,
			'authorization_response_iss_parameter_supported' => true,
			'service_documentation'                 => 'https://shapekode.com/product/shapeblock/',
		);
	}

	/**
	 * Registers a client (RFC 7591).
	 *
	 * Kept for clients that predate Client ID Metadata Documents. Everything a
	 * registration says about the client is self-asserted, which is why the
	 * consent screen shows where the approval will be sent, not only the name.
	 *
	 * Anyone may register, so registrations must not be able to lock everyone
	 * else out: the controller limits them per IP, and when the list is full the
	 * oldest registration that never led to a grant makes room.
	 *
	 * @param array<string, mixed> $body Registration request.
	 * @return array<string, mixed>|WP_Error Client information response, or an OAuth error.
	 */
	public function register_client( array $body ) {
		$redirect_uris = isset( $body['redirect_uris'] ) && is_array( $body['redirect_uris'] ) ? array_values( $body['redirect_uris'] ) : array();

		if ( empty( $redirect_uris ) || count( $redirect_uris ) > 10 ) {
			return $this->oauth_error( 'invalid_redirect_uri', __( 'Give between one and ten redirect_uris.', 'shapeblock' ) );
		}

		foreach ( $redirect_uris as $uri ) {
			if ( ! is_string( $uri ) || ! self::is_valid_redirect_uri( $uri ) ) {
				return $this->oauth_error( 'invalid_redirect_uri', __( 'Each redirect URI must be https, a loopback http address, or an app scheme, without a fragment.', 'shapeblock' ) );
			}
		}

		$auth_method = isset( $body['token_endpoint_auth_method'] ) ? (string) $body['token_endpoint_auth_method'] : 'none';

		if ( 'none' !== $auth_method ) {
			return $this->oauth_error( 'invalid_client_metadata', __( 'Only public clients are supported: token_endpoint_auth_method must be "none".', 'shapeblock' ) );
		}

		$clients = $this->prune_clients( $this->clients() );

		// Full: make room by dropping the oldest registration that never led to a grant.
		if ( count( $clients ) >= self::MAX_CLIENTS ) {
			$clients = $this->evict_unused_client( $clients );
		}

		if ( count( $clients ) >= self::MAX_CLIENTS ) {
			return $this->oauth_error( 'invalid_client_metadata', __( 'Too many applications are connected to this site. An administrator must revoke some first.', 'shapeblock' ) );
		}

		$name      = isset( $body['client_name'] ) && is_string( $body['client_name'] ) ? sanitize_text_field( $body['client_name'] ) : '';
		$client_id = 'sbmcpc_' . bin2hex( random_bytes( 16 ) );
		$client    = array(
			'client_id'        => $client_id,
			'client_name'      => '' === $name ? __( 'Unnamed application', 'shapeblock' ) : mb_substr( $name, 0, 80 ),
			'redirect_uris'    => $redirect_uris,
			'application_type' => isset( $body['application_type'] ) && 'native' === $body['application_type'] ? 'native' : 'web',
			'created'          => time(),
			'type'             => 'dcr',
		);

		$clients[ $client_id ] = $client;
		update_option( self::CLIENTS_OPTION, $clients, false );

		return array(
			'client_id'                  => $client_id,
			'client_id_issued_at'        => $client['created'],
			'client_name'                => $client['client_name'],
			'redirect_uris'              => $redirect_uris,
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => 'none',
			'application_type'           => $client['application_type'],
		);
	}

	/**
	 * Finds a client by its client_id: a registered one, or a metadata document URL.
	 *
	 * @param string $client_id Client ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public function client( $client_id ) {
		$client_id = (string) $client_id;
		$clients   = $this->clients();

		if ( isset( $clients[ $client_id ] ) ) {
			return $clients[ $client_id ];
		}

		if ( 0 === strpos( $client_id, 'https://' ) ) {
			return $this->metadata_document_client( $client_id );
		}

		return $this->oauth_error( 'invalid_client', __( 'This application is not known to the site. Connect it again from the start.', 'shapeblock' ) );
	}

	/**
	 * Checks an authorization request.
	 *
	 * Two kinds of failure, kept apart on purpose. If the client or its redirect
	 * URI cannot be trusted, nothing may be sent to that URI, so the caller shows
	 * the error on the site (`fatal` is true). Any other problem is sent back to
	 * the client's verified redirect URI as an OAuth error.
	 *
	 * @param array<string, string> $params Request parameters.
	 * @return array<string, mixed> `error`, `description` and `fatal` on failure;
	 *                              the validated request otherwise.
	 */
	public function validate_authorize_request( array $params ) {
		$client_id = isset( $params['client_id'] ) ? $params['client_id'] : '';
		$client    = '' === $client_id ? $this->oauth_error( 'invalid_request', __( 'The request names no client_id.', 'shapeblock' ) ) : $this->client( $client_id );

		if ( is_wp_error( $client ) ) {
			return array(
				'error'       => $client->get_error_code(),
				'description' => $client->get_error_message(),
				'fatal'       => true,
			);
		}

		$redirect_uri = isset( $params['redirect_uri'] ) ? $params['redirect_uri'] : '';

		if ( '' === $redirect_uri && 1 === count( $client['redirect_uris'] ) ) {
			$redirect_uri = $client['redirect_uris'][0];
		}

		if ( ! in_array( $redirect_uri, $client['redirect_uris'], true ) ) {
			return array(
				'error'       => 'invalid_request',
				'description' => __( 'The redirect_uri does not match one the application registered.', 'shapeblock' ),
				'fatal'       => true,
			);
		}

		$state   = isset( $params['state'] ) ? $params['state'] : '';
		$request = array(
			'client'       => $client,
			'client_id'    => $client['client_id'],
			'redirect_uri' => $redirect_uri,
			'state'        => $state,
		);

		$fail = static function ( $error, $description ) use ( $request ) {
			return array_merge(
				$request,
				array(
					'error'       => $error,
					'description' => $description,
					'fatal'       => false,
				)
			);
		};

		if ( ! isset( $params['response_type'] ) || 'code' !== $params['response_type'] ) {
			return $fail( 'unsupported_response_type', __( 'Only response_type=code is supported.', 'shapeblock' ) );
		}

		$challenge = isset( $params['code_challenge'] ) ? $params['code_challenge'] : '';
		$method    = isset( $params['code_challenge_method'] ) ? $params['code_challenge_method'] : '';

		if ( 'S256' !== $method || 1 !== preg_match( '/^[A-Za-z0-9._~-]{43,128}$/', $challenge ) ) {
			return $fail( 'invalid_request', __( 'PKCE is required: send code_challenge with code_challenge_method=S256.', 'shapeblock' ) );
		}

		$resource = isset( $params['resource'] ) ? $params['resource'] : '';

		if ( '' !== $resource && ! self::is_this_resource( $resource ) ) {
			return $fail( 'invalid_target', __( 'The resource parameter does not name this MCP server.', 'shapeblock' ) );
		}

		$request['code_challenge'] = $challenge;
		$request['scope']          = self::normalize_scope( isset( $params['scope'] ) ? $params['scope'] : '' );

		return $request;
	}

	/**
	 * Issues an authorization code for an approved request.
	 *
	 * @param array<string, mixed> $request Validated request.
	 * @param int                  $user_id Approving user.
	 * @param string               $scope   Granted scope.
	 * @return string The code.
	 */
	public function issue_code( array $request, $user_id, $scope ) {
		$code = bin2hex( random_bytes( 32 ) );

		set_transient(
			self::TRANSIENT_PREFIX . 'code_' . hash( 'sha256', $code ),
			array(
				'client_id'      => $request['client_id'],
				'client_name'    => $request['client']['client_name'],
				'redirect_uri'   => $request['redirect_uri'],
				'code_challenge' => $request['code_challenge'],
				'scope'          => $scope,
				'user_id'        => absint( $user_id ),
			),
			self::CODE_TTL
		);

		return $code;
	}

	/**
	 * Answers a token request.
	 *
	 * @param array<string, string> $body Form parameters.
	 * @return array<string, mixed>|WP_Error Token response, or an OAuth error.
	 */
	public function token( array $body ) {
		$grant_type = isset( $body['grant_type'] ) ? $body['grant_type'] : '';

		if ( 'authorization_code' === $grant_type ) {
			return $this->exchange_code( $body );
		}

		if ( 'refresh_token' === $grant_type ) {
			return $this->refresh( $body );
		}

		return $this->oauth_error( 'unsupported_grant_type', __( 'Use grant_type authorization_code or refresh_token.', 'shapeblock' ) );
	}

	/**
	 * Revokes the grant behind an access or refresh token (RFC 7009).
	 *
	 * Answers nothing about whether the token existed, as the RFC asks.
	 *
	 * @param string $token Token.
	 * @return void
	 */
	public function revoke_token( $token ) {
		$hash  = hash( 'sha256', (string) $token );
		$grant = $this->store->find_by_access_hash( $hash, 'oauth' );

		if ( null === $grant ) {
			$grant = $this->store->find_by_refresh_hash( $hash );
		}

		if ( null !== $grant ) {
			$this->store->delete( $grant['id'], 'oauth' );
		}
	}

	/**
	 * Checks an access token presented to the MCP endpoint.
	 *
	 * @param string $token Presented token.
	 * @return array<string, mixed>|null The grant row, or null.
	 */
	public function validate_access_token( $token ) {
		$token = (string) $token;

		if ( 0 !== strpos( $token, self::ACCESS_PREFIX ) ) {
			return null;
		}

		$hash  = hash( 'sha256', $token );
		$grant = $this->store->find_by_access_hash( $hash, 'oauth' );

		if ( null === $grant ) {
			return null;
		}

		$matches = hash_equals( $grant['access_hash'], $hash ) || ( '' !== $grant['alt_access_hash'] && hash_equals( $grant['alt_access_hash'], $hash ) );

		// Expired, or issued for another resource (the site URL changed): not ours to honor.
		if ( ! $matches || $grant['access_expires'] < time() || ! self::is_this_resource( $grant['resource'] ) ) {
			return null;
		}

		return $grant;
	}

	/**
	 * Every live grant, for the connected applications list.
	 *
	 * @param int $user_id Only this user's; 0 for everyone's.
	 * @return array<int, array<string, mixed>>
	 */
	public function grants( $user_id = 0 ) {
		return array_values(
			array_filter(
				$this->store->all( 'oauth', $user_id ),
				static function ( array $grant ) {
					return $grant['refresh_expires'] >= time();
				}
			)
		);
	}

	/**
	 * Revokes one grant.
	 *
	 * @param string $id Grant id.
	 * @return bool
	 */
	public function revoke_grant( $id ) {
		return $this->store->delete( $id, 'oauth' );
	}

	/**
	 * Revokes every grant a user approved.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public function revoke_user( $user_id ) {
		$this->store->delete_user( $user_id, 'oauth' );
	}

	/**
	 * Scopes a request asks for, limited to the supported ones.
	 *
	 * A request naming none gets both. The consent screen still lets the person
	 * approve read access only.
	 *
	 * @param string $scope Requested scope string.
	 * @return string
	 */
	public static function normalize_scope( $scope ) {
		$asked = array_intersect( self::SCOPES, preg_split( '/\s+/', trim( (string) $scope ) ) );

		if ( empty( $asked ) ) {
			return implode( ' ', self::SCOPES );
		}

		// Write without read makes no sense for these tools.
		return in_array( 'write', $asked, true ) ? 'read write' : 'read';
	}

	/**
	 * Whether a redirect URI may be registered.
	 *
	 * https anywhere; http only to a loopback address, where desktop and CLI
	 * clients listen; or an app's own scheme such as `cursor://`. Schemes a
	 * browser would run or read locally are refused.
	 *
	 * @param string $uri Redirect URI.
	 * @return bool
	 */
	public static function is_valid_redirect_uri( $uri ) {
		$parts = wp_parse_url( $uri );

		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || isset( $parts['fragment'] ) || 1 === preg_match( '/[\s<>"]/', $uri ) || strlen( $uri ) > 2000 ) {
			return false;
		}

		$scheme = strtolower( $parts['scheme'] );

		if ( 'https' === $scheme ) {
			return ! empty( $parts['host'] );
		}

		if ( 'http' === $scheme ) {
			return isset( $parts['host'] ) && in_array( strtolower( trim( $parts['host'], '[]' ) ), array( 'localhost', '127.0.0.1', '::1' ), true );
		}

		return 1 === preg_match( '/^[a-z][a-z0-9+.-]*$/', $scheme ) && ! in_array( $scheme, array( 'javascript', 'data', 'file', 'vbscript', 'about', 'blob', 'ftp', 'ws', 'wss' ), true );
	}

	/**
	 * Whether a resource indicator names this MCP endpoint.
	 *
	 * Compared without a trailing slash and with a lowercased scheme and host,
	 * the parts of a URI that do not change its meaning.
	 *
	 * @param string $resource Resource URI.
	 * @return bool
	 */
	public static function is_this_resource( $resource ) {
		return self::canonical_uri( $resource ) === self::canonical_uri( self::resource() );
	}

	/**
	 * Exchanges an authorization code for tokens.
	 *
	 * The code is deleted before anything is issued, and only the request that
	 * actually deleted it goes on: a code replayed at the same moment gets nothing.
	 *
	 * @param array<string, string> $body Form parameters.
	 * @return array<string, mixed>|WP_Error
	 */
	private function exchange_code( array $body ) {
		$code     = isset( $body['code'] ) ? $body['code'] : '';
		$verifier = isset( $body['code_verifier'] ) ? $body['code_verifier'] : '';
		$key      = self::TRANSIENT_PREFIX . 'code_' . hash( 'sha256', $code );
		$record   = '' === $code ? false : get_transient( $key );

		if ( ! is_array( $record ) || ! delete_transient( $key ) ) {
			return $this->oauth_error( 'invalid_grant', __( 'The authorization code is invalid, expired or already used.', 'shapeblock' ) );
		}

		if ( ! isset( $body['client_id'] ) || ! hash_equals( $record['client_id'], (string) $body['client_id'] ) ) {
			return $this->oauth_error( 'invalid_grant', __( 'The code was issued to another client.', 'shapeblock' ) );
		}

		if ( isset( $body['redirect_uri'] ) && $body['redirect_uri'] !== $record['redirect_uri'] ) {
			return $this->oauth_error( 'invalid_grant', __( 'The redirect_uri does not match the authorization request.', 'shapeblock' ) );
		}

		if ( 1 !== preg_match( '/^[A-Za-z0-9._~-]{43,128}$/', $verifier ) || ! hash_equals( $record['code_challenge'], self::s256( $verifier ) ) ) {
			return $this->oauth_error( 'invalid_grant', __( 'The PKCE code_verifier does not match the code_challenge.', 'shapeblock' ) );
		}

		if ( isset( $body['resource'] ) && '' !== $body['resource'] && ! self::is_this_resource( $body['resource'] ) ) {
			return $this->oauth_error( 'invalid_target', __( 'The resource parameter does not name this MCP server.', 'shapeblock' ) );
		}

		if ( ! $this->user_allowed( $record['user_id'] ) ) {
			return $this->oauth_error( 'invalid_grant', __( 'The user who approved this connection may no longer use it.', 'shapeblock' ) );
		}

		$this->store->delete_expired();

		if ( $this->store->count( 'oauth' ) >= self::MAX_GRANTS ) {
			return $this->oauth_error( 'temporarily_unavailable', __( 'This site has too many connected applications. An administrator must revoke some first.', 'shapeblock' ) );
		}

		$tokens = $this->mint();
		$now    = time();
		$saved  = $this->store->insert(
			array(
				'id'              => bin2hex( random_bytes( 8 ) ),
				'type'            => 'oauth',
				'user_id'         => absint( $record['user_id'] ),
				'name'            => mb_substr( (string) $record['client_name'], 0, 191 ),
				'client_id'       => (string) $record['client_id'],
				'scope'           => (string) $record['scope'],
				'resource'        => self::resource(),
				'access_hash'     => hash( 'sha256', $tokens['access'] ),
				'access_expires'  => $now + self::ACCESS_TTL,
				'refresh_hash'    => hash( 'sha256', $tokens['refresh'] ),
				'refresh_expires' => $now + self::REFRESH_TTL,
				'created'         => $now,
			)
		);

		if ( ! $saved ) {
			return $this->oauth_error( 'server_error', __( 'The connection could not be saved. Try again.', 'shapeblock' ) );
		}

		return $this->token_response( $tokens, $record['scope'] );
	}

	/**
	 * Swaps a refresh token for new tokens.
	 *
	 * Three cases, by which slot of the grant the presented token matches:
	 *
	 * - The current (or alt) refresh token: normal rotation. The row changes only
	 *   while it still holds that token, so of two requests racing with it, one
	 *   rotates and the other falls through to the next case.
	 * - The token replaced last, within REFRESH_GRACE: a duplicate refresh. It
	 *   gets its own pair in the alt slots, and both pairs work until one of them
	 *   is used to refresh.
	 * - The token replaced last, after the grace period: someone kept a token
	 *   that should be dead. The grant is revoked, cutting off both parties.
	 *
	 * If the user who approved the grant has lost the needed capability since,
	 * the grant is removed.
	 *
	 * @param array<string, string> $body Form parameters.
	 * @return array<string, mixed>|WP_Error
	 */
	private function refresh( array $body ) {
		$presented = isset( $body['refresh_token'] ) ? $body['refresh_token'] : '';
		$client_id = isset( $body['client_id'] ) ? (string) $body['client_id'] : '';
		$invalid   = $this->oauth_error( 'invalid_grant', __( 'The refresh token is invalid or expired. Connect the application again.', 'shapeblock' ) );

		if ( 0 !== strpos( $presented, self::REFRESH_PREFIX ) ) {
			return $invalid;
		}

		$hash  = hash( 'sha256', $presented );
		$grant = $this->store->find_by_refresh_hash( $hash );

		if ( null === $grant || ! hash_equals( $grant['client_id'], $client_id ) ) {
			return $invalid;
		}

		if ( $grant['refresh_expires'] < time() ) {
			$this->store->delete( $grant['id'], 'oauth' );

			return $invalid;
		}

		if ( ! $this->user_allowed( $grant['user_id'] ) ) {
			$this->store->delete( $grant['id'], 'oauth' );

			return $this->oauth_error( 'invalid_grant', __( 'The user who approved this connection may no longer use it.', 'shapeblock' ) );
		}

		$scope = $grant['scope'];

		// A client may narrow the scope on refresh, never widen it.
		if ( isset( $body['scope'] ) && '' !== trim( $body['scope'] ) && 'read' === self::normalize_scope( $body['scope'] ) ) {
			$scope = 'read';
		}

		if ( 'refresh_hash' === $grant['matched'] && $this->keeps_refresh_token( $grant['client_id'] ) ) {
			return $this->refresh_in_place( $grant, $presented, $scope );
		}

		$tokens = $this->mint();
		$now    = time();

		if ( 'prev_refresh_hash' !== $grant['matched'] ) {
			$rotated = $this->store->update(
				$grant['id'],
				array(
					'scope'              => $scope,
					'access_hash'        => hash( 'sha256', $tokens['access'] ),
					'alt_access_hash'    => '',
					'access_expires'     => $now + self::ACCESS_TTL,
					'refresh_hash'       => hash( 'sha256', $tokens['refresh'] ),
					'alt_refresh_hash'   => '',
					'prev_refresh_hash'  => $hash,
					'prev_refresh_until' => $now + self::REFRESH_GRACE,
					'refresh_expires'    => $now + self::REFRESH_TTL,
				),
				array( $grant['matched'] => $hash )
			);

			if ( 1 === $rotated ) {
				return $this->token_response( $tokens, $scope );
			}

			// Another request rotated this token a moment ago: treat this one as its duplicate.
			$grant = $this->store->find_by_refresh_hash( $hash );

			if ( null === $grant || 'prev_refresh_hash' !== $grant['matched'] ) {
				return $invalid;
			}
		}

		if ( $grant['prev_refresh_until'] < $now ) {
			// A replaced refresh token came back after the grace period: it was copied.
			$this->store->delete( $grant['id'], 'oauth' );

			return $this->oauth_error( 'invalid_grant', __( 'This refresh token was already used. The connection was closed for safety; connect the application again.', 'shapeblock' ) );
		}

		$added = $this->store->update(
			$grant['id'],
			array(
				'alt_access_hash'  => hash( 'sha256', $tokens['access'] ),
				'access_expires'   => $now + self::ACCESS_TTL,
				'alt_refresh_hash' => hash( 'sha256', $tokens['refresh'] ),
			),
			array( 'prev_refresh_hash' => $hash )
		);

		return 1 === $added ? $this->token_response( $tokens, $grant['scope'] ) : $invalid;
	}

	/**
	 * Refreshes a grant without replacing its refresh token.
	 *
	 * For clients that keep using the refresh token they were first given (see
	 * keeps_refresh_token()). Only the access token is new; the refresh token
	 * is handed back unchanged and its lifetime starts again. The access token
	 * it replaces stays valid in the alt slot until it expires, so two refreshes
	 * racing each other both get a working access token.
	 *
	 * @param array<string, mixed> $grant     Grant row.
	 * @param string               $presented Presented refresh token.
	 * @param string               $scope     Granted scope.
	 * @return array<string, mixed>|WP_Error
	 */
	private function refresh_in_place( array $grant, $presented, $scope ) {
		$access = self::ACCESS_PREFIX . bin2hex( random_bytes( 32 ) );
		$now    = time();
		$saved  = $this->store->update(
			$grant['id'],
			array(
				'scope'           => $scope,
				'access_hash'     => hash( 'sha256', $access ),
				'alt_access_hash' => $grant['access_expires'] >= $now ? $grant['access_hash'] : '',
				'access_expires'  => $now + self::ACCESS_TTL,
				'refresh_expires' => $now + self::REFRESH_TTL,
			),
			array( 'refresh_hash' => $grant['refresh_hash'] )
		);

		if ( 1 !== $saved ) {
			return $this->oauth_error( 'invalid_grant', __( 'The refresh token is invalid or expired. Connect the application again.', 'shapeblock' ) );
		}

		return $this->token_response(
			array(
				'access'  => $access,
				'refresh' => $presented,
			),
			$scope
		);
	}

	/**
	 * Whether a client must get back the same refresh token on every refresh.
	 *
	 * The Gemini app requires this: it keeps the refresh token from the first
	 * exchange and expects the server to extend it, not to replace it. Rotating
	 * would make its next refresh look like a stolen token and close the grant.
	 *
	 * Gemini is recognised by its redirect URIs, which are all on Google's OAuth
	 * relay. That is safe to trust: redirect URIs match exactly, so codes for such
	 * a client only ever reach Google, and a registration copying them gains
	 * nothing. Only registered (DCR) clients are looked at, as the Gemini app
	 * requires dynamic registration.
	 *
	 * @param string $client_id Client ID.
	 * @return bool
	 */
	private function keeps_refresh_token( $client_id ) {
		$clients = $this->clients();
		$client  = isset( $clients[ $client_id ] ) ? $clients[ $client_id ] : null;
		$keeps   = null !== $client && self::is_google_relay_client( $client['redirect_uris'] );

		/**
		 * Filters whether a client keeps its refresh token on refresh.
		 *
		 * @param bool                      $keeps  Whether the refresh token is kept.
		 * @param array<string, mixed>|null $client Registered client, or null.
		 */
		return (bool) apply_filters( 'shapeblock_mcp_oauth_keep_refresh_token', $keeps, $client );
	}

	/**
	 * Whether every redirect URI is on Google's OAuth relay, as the Gemini app's are.
	 *
	 * @param string[] $redirect_uris Redirect URIs.
	 * @return bool
	 */
	private static function is_google_relay_client( array $redirect_uris ) {
		foreach ( $redirect_uris as $uri ) {
			$parts = wp_parse_url( (string) $uri );

			if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'], $parts['path'] ) || 'https' !== strtolower( $parts['scheme'] ) || isset( $parts['port'] ) ) {
				return false;
			}

			if ( 1 !== preg_match( '/^oauth-redirect(-sandbox|-test)?\.googleusercontent\.com$/', strtolower( $parts['host'] ) ) || 1 !== preg_match( '#^/[ra]/#', $parts['path'] ) ) {
				return false;
			}
		}

		return ! empty( $redirect_uris );
	}

	/**
	 * Mints a fresh access and refresh token pair.
	 *
	 * @return array{access: string, refresh: string}
	 */
	private function mint() {
		return array(
			'access'  => self::ACCESS_PREFIX . bin2hex( random_bytes( 32 ) ),
			'refresh' => self::REFRESH_PREFIX . bin2hex( random_bytes( 32 ) ),
		);
	}

	/**
	 * The token endpoint's success response.
	 *
	 * @param array{access: string, refresh: string} $tokens Tokens.
	 * @param string                                 $scope  Granted scope.
	 * @return array<string, mixed>
	 */
	private function token_response( array $tokens, $scope ) {
		return array(
			'access_token'  => $tokens['access'],
			'token_type'    => 'Bearer',
			'expires_in'    => self::ACCESS_TTL,
			'refresh_token' => $tokens['refresh'],
			'scope'         => $scope,
		);
	}

	/**
	 * Reads a client from its Client ID Metadata Document.
	 *
	 * The document is fetched through wp_safe_remote_get(), which refuses private
	 * and loopback addresses, so a client_id cannot make the site probe its own
	 * network. Redirects are not followed and the size is capped. A valid
	 * document is cached for an hour.
	 *
	 * @param string $url Client ID, an https URL.
	 * @return array<string, mixed>|WP_Error
	 */
	private function metadata_document_client( $url ) {
		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['path'] ) || '/' === $parts['path'] || isset( $parts['fragment'] ) ) {
			return $this->oauth_error( 'invalid_client', __( 'A URL client_id must be an https URL with a path.', 'shapeblock' ) );
		}

		$cache_key = self::TRANSIENT_PREFIX . 'cimd_' . md5( $url );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 65536,
				'headers'             => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return $this->oauth_error( 'invalid_client', __( 'The application\'s metadata document could not be fetched.', 'shapeblock' ) );
		}

		$document = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $document ) || ! isset( $document['client_id'] ) || $url !== $document['client_id'] ) {
			return $this->oauth_error( 'invalid_client', __( 'The application\'s metadata document does not name this client_id.', 'shapeblock' ) );
		}

		$redirect_uris = isset( $document['redirect_uris'] ) && is_array( $document['redirect_uris'] ) ? array_values( array_filter( $document['redirect_uris'], 'is_string' ) ) : array();

		if ( empty( $redirect_uris ) || count( $redirect_uris ) !== count( array_filter( $redirect_uris, array( self::class, 'is_valid_redirect_uri' ) ) ) ) {
			return $this->oauth_error( 'invalid_client', __( 'The application\'s metadata document has no valid redirect_uris.', 'shapeblock' ) );
		}

		if ( isset( $document['token_endpoint_auth_method'] ) && 'none' !== $document['token_endpoint_auth_method'] ) {
			return $this->oauth_error( 'invalid_client', __( 'Only public clients are supported.', 'shapeblock' ) );
		}

		$name   = isset( $document['client_name'] ) && is_string( $document['client_name'] ) ? sanitize_text_field( $document['client_name'] ) : '';
		$client = array(
			'client_id'        => $url,
			'client_name'      => '' === $name ? (string) $parts['host'] : mb_substr( $name, 0, 80 ),
			'redirect_uris'    => $redirect_uris,
			'application_type' => isset( $document['application_type'] ) && 'native' === $document['application_type'] ? 'native' : 'web',
			'created'          => time(),
			'type'             => 'cimd',
		);

		set_transient( $cache_key, $client, HOUR_IN_SECONDS );

		return $client;
	}

	/**
	 * Registered clients.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function clients() {
		$stored = get_option( self::CLIENTS_OPTION, array() );

		return is_array( $stored ) ? array_filter(
			$stored,
			static function ( $client ) {
				return is_array( $client ) && ! empty( $client['client_id'] ) && ! empty( $client['redirect_uris'] ) && is_array( $client['redirect_uris'] );
			}
		) : array();
	}

	/**
	 * Drops registrations that never led to a grant within a day.
	 *
	 * @param array<string, array<string, mixed>> $clients Clients.
	 * @return array<string, array<string, mixed>>
	 */
	private function prune_clients( array $clients ) {
		$in_use = $this->store->client_ids_in_use();

		return array_filter(
			$clients,
			static function ( array $client ) use ( $in_use ) {
				return in_array( $client['client_id'], $in_use, true ) || ( isset( $client['created'] ) && time() - (int) $client['created'] < DAY_IN_SECONDS );
			}
		);
	}

	/**
	 * Removes the oldest registration that has no grant.
	 *
	 * @param array<string, array<string, mixed>> $clients Clients.
	 * @return array<string, array<string, mixed>>
	 */
	private function evict_unused_client( array $clients ) {
		$in_use = $this->store->client_ids_in_use();
		$oldest = null;

		foreach ( $clients as $id => $client ) {
			if ( in_array( $client['client_id'], $in_use, true ) ) {
				continue;
			}

			if ( null === $oldest || (int) $client['created'] < (int) $clients[ $oldest ]['created'] ) {
				$oldest = $id;
			}
		}

		if ( null !== $oldest ) {
			unset( $clients[ $oldest ] );
		}

		return $clients;
	}

	/**
	 * Whether a user may still hold MCP grants.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private function user_allowed( $user_id ) {
		$user = get_user_by( 'id', absint( $user_id ) );

		return $user && user_can( $user, McpAuthenticator::capability() );
	}

	/**
	 * PKCE S256 transform: base64url( sha256( verifier ) ) without padding.
	 *
	 * @param string $verifier Code verifier.
	 * @return string
	 */
	private static function s256( $verifier ) {
		return rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
	}

	/**
	 * A URI reduced to the parts that change its meaning.
	 *
	 * @param string $uri URI.
	 * @return string
	 */
	private static function canonical_uri( $uri ) {
		$parts = wp_parse_url( (string) $uri );

		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$canonical = strtolower( $parts['scheme'] . '://' . $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
		$canonical .= isset( $parts['path'] ) ? untrailingslashit( $parts['path'] ) : '';

		return isset( $parts['query'] ) ? $canonical . '?' . $parts['query'] : $canonical;
	}

	/**
	 * An OAuth error.
	 *
	 * @param string $code        OAuth error code.
	 * @param string $description Human-readable description.
	 * @return WP_Error
	 */
	private function oauth_error( $code, $description ) {
		return new WP_Error( $code, $description );
	}
}
