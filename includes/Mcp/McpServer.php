<?php
/**
 * ShapeBlock MCP server.
 *
 * @package ShapeBlock
 */

namespace ShapeBlock\Mcp;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Speaks the Model Context Protocol over Streamable HTTP at the site's own URL.
 *
 * The server offers tools only, answers every POST with one `application/json`
 * object and never opens an SSE stream. That is a complete Streamable HTTP
 * server: the transport lets a server answer in plain JSON, and a tools-only
 * server has nothing to push to the client.
 *
 * **Two protocol eras on one endpoint.** MCP 2026-07-28 made the protocol
 * stateless: there is no `initialize` handshake, and every request carries its
 * protocol version and client capabilities in `params._meta`, mirrored in the
 * `MCP-Protocol-Version`, `Mcp-Method` and `Mcp-Name` headers. Clients built on
 * 2025-03-26 to 2025-11-25 still open with `initialize`. The spec lets one
 * server serve both, choosing per request from how the client speaks:
 * a request with the modern `_meta` (or a modern version header) is served
 * statelessly, anything else with the older semantics. The server keeps no
 * session either way, so neither era needs state between requests.
 *
 * **Auth.** Every request needs a Bearer credential. The request then runs as
 * the WordPress user behind it, so each ability's own permission check applies
 * and a credential can never do more than the person who granted it. That user
 * must still be able to edit posts; a deleted or demoted user's credentials stop
 * working at once.
 *
 * **Errors.** A failed tool is a normal result with `isError: true`, so the model
 * reads why and can react. Protocol problems (bad JSON, wrong headers, unknown
 * method or tool) are JSON-RPC errors with the HTTP status the spec names.
 */
final class McpServer {

	/**
	 * Stateless protocol versions, newest first.
	 *
	 * @var string[]
	 */
	const MODERN_VERSIONS = array( '2026-07-28' );

	/**
	 * Handshake protocol versions, newest first.
	 *
	 * @var string[]
	 */
	const LEGACY_VERSIONS = array( '2025-11-25', '2025-06-18', '2025-03-26' );

	/**
	 * `_meta` keys of the stateless protocol.
	 *
	 * @var string
	 */
	const META_VERSION      = 'io.modelcontextprotocol/protocolVersion';
	const META_CAPABILITIES = 'io.modelcontextprotocol/clientCapabilities';
	const META_SERVER_INFO  = 'io.modelcontextprotocol/serverInfo';

	/**
	 * JSON-RPC error codes. The -32020 range is MCP's own; -32000 is the
	 * implementation-defined server error, used for states that are not protocol
	 * faults at all (disabled, locked out, unauthorized).
	 *
	 * @var int
	 */
	const PARSE_ERROR         = -32700;
	const INVALID_REQUEST     = -32600;
	const METHOD_NOT_FOUND    = -32601;
	const INVALID_PARAMS      = -32602;
	const SERVER_ERROR        = -32000;
	const HEADER_MISMATCH     = -32020;
	const UNSUPPORTED_VERSION = -32022;

	/**
	 * Milliseconds a client may cache tools/list and server/discover answers.
	 *
	 * @var int
	 */
	const CACHE_TTL_MS = 300000;

	/**
	 * Tool catalog.
	 *
	 * @var McpToolRegistry
	 */
	private $tools;

	/**
	 * Credential checker.
	 *
	 * @var McpAuthenticator
	 */
	private $auth;

	/**
	 * Constructor.
	 *
	 * @param McpToolRegistry  $tools Tool catalog.
	 * @param McpAuthenticator $auth  Credential checker.
	 */
	public function __construct( McpToolRegistry $tools, McpAuthenticator $auth ) {
		$this->tools = $tools;
		$this->auth  = $auth;
	}

	/**
	 * Every protocol version the server serves, newest first.
	 *
	 * @return string[]
	 */
	public static function supported_versions() {
		return array_merge( self::MODERN_VERSIONS, self::LEGACY_VERSIONS );
	}

	/**
	 * Handles one HTTP request to the endpoint.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle( WP_REST_Request $request ) {
		// There is no SSE stream to open and no session to end.
		if ( 'POST' !== $request->get_method() ) {
			$response = self::http_error( null, self::INVALID_REQUEST, __( 'The ShapeBlock MCP endpoint accepts POST only.', 'shapeblock' ), 405 );
			$response->header( 'Allow', 'POST' );

			return $response;
		}

		if ( ! McpModule::is_enabled() ) {
			return self::http_error( null, self::SERVER_ERROR, __( 'The MCP server is switched off on this site. An administrator can switch it on under ShapeBlock > MCP Server.', 'shapeblock' ), 403 );
		}

		// DNS rebinding: a web page must not reach the endpoint through a visitor's browser.
		if ( ! $this->origin_allowed( (string) $request->get_header( 'origin' ) ) ) {
			return self::http_error( null, self::SERVER_ERROR, __( 'Requests from this origin are not allowed.', 'shapeblock' ), 403 );
		}

		$credential = $this->auth->authenticate( $request );

		if ( $credential instanceof WP_REST_Response ) {
			return $credential;
		}

		$message = json_decode( (string) $request->get_body(), true );

		if ( null === $message && JSON_ERROR_NONE !== json_last_error() ) {
			return self::http_error( null, self::PARSE_ERROR, __( 'The request body is not valid JSON.', 'shapeblock' ), 400 );
		}

		// JSON-RPC batches were removed from MCP in 2025-06-18.
		if ( ! is_array( $message ) || wp_is_numeric_array( $message ) ) {
			return self::http_error( null, self::INVALID_REQUEST, __( 'The body must be one JSON-RPC message. Batches are not supported.', 'shapeblock' ), 400 );
		}

		$invalid = $this->validate_envelope( $message );

		if ( null !== $invalid ) {
			return $invalid;
		}

		// A message without an id is a notification: accepted, never answered.
		if ( ! array_key_exists( 'id', $message ) ) {
			return self::decorate( new WP_REST_Response( null, 202 ), '' );
		}

		$params = isset( $message['params'] ) ? $message['params'] : array();

		return $this->is_modern( $request, $params )
			? $this->handle_modern( $request, $message, $params, $credential )
			: $this->handle_legacy( $request, $message, $params, $credential );
	}

	/**
	 * Serves a stateless (2026-07-28) request.
	 *
	 * The headers duplicate parts of the body so gateways can route without
	 * parsing it. A server must reject a request where the two disagree, or else
	 * a gateway's policy could be checked against one tool while another runs.
	 *
	 * @param WP_REST_Request      $request    Request.
	 * @param array<string, mixed> $message    JSON-RPC message.
	 * @param array<string, mixed> $params     Its params.
	 * @param array<string, mixed> $credential Authenticated credential.
	 * @return WP_REST_Response
	 */
	private function handle_modern( WP_REST_Request $request, array $message, array $params, array $credential ) {
		$id      = $message['id'];
		$method  = $message['method'];
		$meta    = isset( $params['_meta'] ) && is_array( $params['_meta'] ) ? $params['_meta'] : array();
		$version = isset( $meta[ self::META_VERSION ] ) && is_string( $meta[ self::META_VERSION ] ) ? $meta[ self::META_VERSION ] : '';
		$header  = (string) $request->get_header( 'mcp-protocol-version' );

		if ( '' === $version ) {
			/* translators: %s: _meta key. */
			return self::http_error( $id, self::INVALID_PARAMS, sprintf( __( 'Missing required params._meta["%s"].', 'shapeblock' ), self::META_VERSION ), 400 );
		}

		if ( $header !== $version ) {
			return $this->header_mismatch( $id, 'MCP-Protocol-Version', $header, $version );
		}

		if ( ! in_array( $version, self::MODERN_VERSIONS, true ) ) {
			return self::http_error(
				$id,
				self::UNSUPPORTED_VERSION,
				__( 'Unsupported protocol version', 'shapeblock' ),
				400,
				array(
					'supported' => self::supported_versions(),
					'requested' => $version,
				)
			);
		}

		$method_header = $this->decode_header( (string) $request->get_header( 'mcp-method' ) );

		if ( $method_header !== $method ) {
			return $this->header_mismatch( $id, 'Mcp-Method', $method_header, $method );
		}

		if ( 'tools/call' === $method ) {
			$name        = isset( $params['name'] ) && is_string( $params['name'] ) ? $params['name'] : '';
			$name_header = $this->decode_header( (string) $request->get_header( 'mcp-name' ) );

			if ( $name_header !== $name ) {
				return $this->header_mismatch( $id, 'Mcp-Name', $name_header, $name );
			}
		}

		if ( ! isset( $meta[ self::META_CAPABILITIES ] ) || ! is_array( $meta[ self::META_CAPABILITIES ] ) ) {
			/* translators: %s: _meta key. */
			return self::http_error( $id, self::INVALID_PARAMS, sprintf( __( 'Missing required params._meta["%s"].', 'shapeblock' ), self::META_CAPABILITIES ), 400 );
		}

		switch ( $method ) {
			case 'server/discover':
				$result = array(
					'supportedVersions' => self::supported_versions(),
					'capabilities'      => $this->capabilities(),
					'instructions'      => $this->instructions(),
					'ttlMs'             => self::CACHE_TTL_MS,
					'cacheScope'        => 'public',
				);
				break;

			case 'tools/list':
				$result = array(
					'tools'      => $this->tools->list_tools( $credential['read_only'] ),
					'ttlMs'      => self::CACHE_TTL_MS,
					// The list depends on the credential, so a shared cache must not keep it.
					'cacheScope' => 'private',
				);
				break;

			case 'tools/call':
				$result = $this->call_tool( $id, $params, $credential );
				break;

			default:
				/* translators: %s: JSON-RPC method. */
				return self::http_error( $id, self::METHOD_NOT_FOUND, sprintf( __( 'Method not found: %s', 'shapeblock' ), $method ), 404 );
		}

		if ( $result instanceof WP_REST_Response ) {
			return $result;
		}

		$result['resultType'] = 'complete';
		$result['_meta']      = array( self::META_SERVER_INFO => $this->server_info() );

		return self::decorate( new WP_REST_Response( self::rpc_result( $id, $result ), 200 ), $version );
	}

	/**
	 * Serves a request from a client of the handshake era (2025-03-26 to 2025-11-25).
	 *
	 * `initialize` negotiates the version: the client's own when the server has
	 * it, otherwise the newest handshake version, which the client may then
	 * accept or disconnect over. Later requests carry the negotiated version in
	 * `MCP-Protocol-Version`; one the server never offered is refused, as the
	 * 2025-06-18 transport requires.
	 *
	 * @param WP_REST_Request      $request    Request.
	 * @param array<string, mixed> $message    JSON-RPC message.
	 * @param array<string, mixed> $params     Its params.
	 * @param array<string, mixed> $credential Authenticated credential.
	 * @return WP_REST_Response
	 */
	private function handle_legacy( WP_REST_Request $request, array $message, array $params, array $credential ) {
		$id     = $message['id'];
		$method = $message['method'];
		$header = (string) $request->get_header( 'mcp-protocol-version' );

		if ( 'initialize' === $method ) {
			$requested = isset( $params['protocolVersion'] ) && is_string( $params['protocolVersion'] ) ? $params['protocolVersion'] : '';
			$version   = in_array( $requested, self::LEGACY_VERSIONS, true ) ? $requested : self::LEGACY_VERSIONS[0];
			$result    = array(
				'protocolVersion' => $version,
				'capabilities'    => $this->capabilities(),
				'serverInfo'      => $this->server_info(),
				'instructions'    => $this->instructions(),
			);

			return self::decorate( new WP_REST_Response( self::rpc_result( $id, $result ), 200 ), $version );
		}

		if ( '' !== $header && ! in_array( $header, self::LEGACY_VERSIONS, true ) ) {
			return self::http_error(
				$id,
				self::INVALID_REQUEST,
				__( 'Unsupported protocol version', 'shapeblock' ),
				400,
				array(
					'supported' => self::supported_versions(),
					'requested' => $header,
				)
			);
		}

		// A missing header means 2025-03-26, which predates it.
		$version = '' === $header ? '2025-03-26' : $header;

		switch ( $method ) {
			case 'ping':
				$result = (object) array();
				break;

			case 'tools/list':
				$result = array( 'tools' => $this->tools->list_tools( $credential['read_only'] ) );
				break;

			case 'tools/call':
				$result = $this->call_tool( $id, $params, $credential );
				break;

			default:
				/* translators: %s: JSON-RPC method. */
				return self::decorate( new WP_REST_Response( self::rpc_error( $id, self::METHOD_NOT_FOUND, sprintf( __( 'Method not found: %s', 'shapeblock' ), $method ) ), 200 ), $version );
		}

		if ( $result instanceof WP_REST_Response ) {
			return $result;
		}

		return self::decorate( new WP_REST_Response( self::rpc_result( $id, $result ), 200 ), $version );
	}

	/**
	 * Runs `tools/call` and wraps the answer as MCP content.
	 *
	 * The same data goes out twice: as JSON text, which every client shows the
	 * model, and as `structuredContent`, which clients that know the output
	 * schema can use directly.
	 *
	 * @param mixed                $id         Request id.
	 * @param array<string, mixed> $params     Request params.
	 * @param array<string, mixed> $credential Authenticated credential.
	 * @return array<string, mixed>|WP_REST_Response Result, or an error response.
	 */
	private function call_tool( $id, array $params, array $credential ) {
		$name      = isset( $params['name'] ) && is_string( $params['name'] ) ? $params['name'] : '';
		$arguments = isset( $params['arguments'] ) ? $params['arguments'] : array();

		if ( '' === $name ) {
			return self::http_error( $id, self::INVALID_PARAMS, __( 'Missing tool name.', 'shapeblock' ), 400 );
		}

		if ( ! is_array( $arguments ) || ( ! empty( $arguments ) && wp_is_numeric_array( $arguments ) ) ) {
			return self::http_error( $id, self::INVALID_PARAMS, __( 'Tool arguments must be a JSON object.', 'shapeblock' ), 400 );
		}

		$call = $this->tools->call( $name, $arguments, $credential['read_only'] );

		if ( null === $call ) {
			/* translators: %s: tool name. */
			return self::http_error( $id, self::INVALID_PARAMS, sprintf( __( 'Unknown tool: %s', 'shapeblock' ), $name ), 200 );
		}

		if ( is_wp_error( $call['result'] ) ) {
			$payload = $this->error_payload( $call['result'] );

			return array(
				'content' => array(
					array(
						'type' => 'text',
						'text' => (string) wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
					),
				),
				'isError' => true,
			);
		}

		$structured = $this->tools->structured_result( $call['ability'], $call['result'] );

		return array(
			'content'           => array(
				array(
					'type' => 'text',
					'text' => (string) wp_json_encode( $call['result'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				),
			),
			'structuredContent' => $structured,
			'isError'           => false,
		);
	}

	/**
	 * The typed object an agent reads from a failed tool.
	 *
	 * Only the code and the message are sent. WP_Error data can carry internals,
	 * such as SQL or file paths, that an agent has no use for.
	 *
	 * @param WP_Error $error Error.
	 * @return array{error: string, message: string}
	 */
	private function error_payload( WP_Error $error ) {
		$code = (string) $error->get_error_code();

		// The Abilities API will not say which permission was missing; say what to do instead.
		if ( 'ability_invalid_permissions' === $code ) {
			return array(
				'error'   => 'permission_denied',
				'message' => __( 'The WordPress user behind this connection is not allowed to do this. Connect as a user with the needed role, or ask an administrator.', 'shapeblock' ),
			);
		}

		return array(
			'error'   => $code,
			'message' => wp_strip_all_tags( (string) $error->get_error_message() ),
		);
	}

	/**
	 * Checks the JSON-RPC envelope.
	 *
	 * @param array<string, mixed> $message Decoded message.
	 * @return WP_REST_Response|null Error response, or null when the envelope is valid.
	 */
	private function validate_envelope( array $message ) {
		$id = array_key_exists( 'id', $message ) && ( is_string( $message['id'] ) || is_int( $message['id'] ) ) ? $message['id'] : null;

		if ( ! isset( $message['jsonrpc'] ) || '2.0' !== $message['jsonrpc'] || ! isset( $message['method'] ) || ! is_string( $message['method'] ) || '' === $message['method'] ) {
			return self::http_error( $id, self::INVALID_REQUEST, __( 'Invalid JSON-RPC request.', 'shapeblock' ), 400 );
		}

		// MCP ids are strings or integers, never null.
		if ( array_key_exists( 'id', $message ) && null === $id ) {
			return self::http_error( null, self::INVALID_REQUEST, __( 'The request id must be a string or an integer.', 'shapeblock' ), 400 );
		}

		if ( isset( $message['params'] ) && ( ! is_array( $message['params'] ) || ( ! empty( $message['params'] ) && wp_is_numeric_array( $message['params'] ) ) ) ) {
			return self::http_error( $id, self::INVALID_REQUEST, __( 'Request params must be a JSON object.', 'shapeblock' ), 400 );
		}

		return null;
	}

	/**
	 * Whether a request speaks the stateless protocol.
	 *
	 * @param WP_REST_Request      $request Request.
	 * @param array<string, mixed> $params  Request params.
	 * @return bool
	 */
	private function is_modern( WP_REST_Request $request, array $params ) {
		if ( isset( $params['_meta'] ) && is_array( $params['_meta'] ) && isset( $params['_meta'][ self::META_VERSION ] ) ) {
			return true;
		}

		$header = (string) $request->get_header( 'mcp-protocol-version' );

		// A version newer than every handshake version is a stateless client, even with its _meta missing.
		return '' !== $header && ! in_array( $header, self::LEGACY_VERSIONS, true ) && strcmp( $header, self::LEGACY_VERSIONS[0] ) > 0;
	}

	/**
	 * Decodes the base64 sentinel form of an MCP header value.
	 *
	 * Values that are not plain ASCII travel as `=?base64?{value}?=`.
	 *
	 * @param string $value Header value.
	 * @return string
	 */
	private function decode_header( $value ) {
		if ( 1 === preg_match( '/^=\?base64\?([A-Za-z0-9+\/=]*)\?=$/', $value, $matches ) ) {
			$decoded = base64_decode( $matches[1], true );

			return false === $decoded ? '' : $decoded;
		}

		return $value;
	}

	/**
	 * Whether a request's Origin may reach the endpoint.
	 *
	 * AI clients do not send an Origin. A browser does, and only the site's own
	 * origin, or one an administrator allowed, may then pass.
	 *
	 * @param string $origin Origin header, or ''.
	 * @return bool
	 */
	private function origin_allowed( $origin ) {
		if ( '' === $origin ) {
			return true;
		}

		$allowed = array_unique(
			array_filter(
				array(
					$this->origin_of( home_url() ),
					$this->origin_of( site_url() ),
				)
			)
		);

		/**
		 * Filters the browser origins allowed to call the MCP endpoint.
		 *
		 * @param string[] $allowed Origins such as https://example.com.
		 */
		$filtered = apply_filters( 'shapeblock_mcp_allowed_origins', $allowed );
		$allowed  = is_array( $filtered ) ? $filtered : $allowed;

		return in_array( $this->origin_of( $origin ), array_map( array( $this, 'origin_of' ), $allowed ), true );
	}

	/**
	 * Scheme, host and port of a URL, lowercased.
	 *
	 * @param mixed $url URL.
	 * @return string
	 */
	private function origin_of( $url ) {
		$parts = is_string( $url ) ? wp_parse_url( $url ) : false;

		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$origin = strtolower( $parts['scheme'] . '://' . $parts['host'] );

		return isset( $parts['port'] ) ? $origin . ':' . (int) $parts['port'] : $origin;
	}

	/**
	 * Server capabilities. Tools only, and the list does not change during a request.
	 *
	 * @return array<string, mixed>
	 */
	private function capabilities() {
		return array(
			'tools' => array( 'listChanged' => false ),
		);
	}

	/**
	 * Identity of the server.
	 *
	 * @return array<string, string>
	 */
	private function server_info() {
		return array(
			'name'       => 'shapeblock',
			'title'      => 'ShapeBlock',
			'version'    => defined( 'SHAPEBLOCK_VERSION' ) ? SHAPEBLOCK_VERSION : '0.0.0',
			'websiteUrl' => 'https://shapekode.com/product/shapeblock/',
		);
	}

	/**
	 * Instructions clients put into the model's context. One short paragraph.
	 *
	 * @return string
	 */
	private function instructions() {
		$instructions = __( 'ShapeBlock adds Gutenberg blocks (shapeblock/*), a Theme Builder (headers, footers, custom blocks) and saved templates to this WordPress site. Start with sb-list-blocks, and read a block\'s attributes with sb-get-block before writing its markup. Content is block markup: each ShapeBlock block is a comment with JSON attributes, such as <!-- wp:shapeblock/heading {"title":"Hello"} /-->; Row, Column, Tab, Table and Pricing Table wrap their inner blocks between an opening and a closing comment, with no HTML of their own. With ShapeBlock Pro active, its blocks (plan pro) and extensions (sb-list-extensions, sb-update-extension) are here too. A switched-off block does not show on the site: switch the blocks a request needs on with sb-set-block-status before saving content that uses them. To change the home page, sb-list-content tells which page it is (front_page); edit that page with sb-get-content and sb-save-content, keeping the parts the user did not ask to change, or create a page and pass set_as_front_page. Tools act as the WordPress user who connected this client and can only do what that user may do; a refused call explains why in its error. Tools that change the site appear only when the user allowed changes. Save new pages as drafts unless the user asks to publish, and ask the user before moving anything to the trash.', 'shapeblock' );

		/**
		 * Filters the instructions the MCP server gives AI clients.
		 *
		 * @param string $instructions Instructions.
		 */
		$filtered = apply_filters( 'shapeblock_mcp_instructions', $instructions );

		return is_string( $filtered ) ? $filtered : $instructions;
	}

	/**
	 * A 400 for a header that does not match the body.
	 *
	 * @param mixed  $id       Request id.
	 * @param string $name     Header name.
	 * @param string $header   Header value.
	 * @param string $expected Body value.
	 * @return WP_REST_Response
	 */
	private function header_mismatch( $id, $name, $header, $expected ) {
		$message = '' === $header
			/* translators: %s: HTTP header name. */
			? sprintf( __( 'Header mismatch: required header %s is missing.', 'shapeblock' ), $name )
			/* translators: 1: HTTP header name, 2: header value, 3: value in the request body. */
			: sprintf( __( "Header mismatch: %1\$s header value '%2\$s' does not match body value '%3\$s'.", 'shapeblock' ), $name, $header, $expected );

		return self::http_error( $id, self::HEADER_MISMATCH, $message, 400 );
	}

	/**
	 * A JSON-RPC error with an HTTP status.
	 *
	 * @param mixed      $id      Request id, or null.
	 * @param int        $code    JSON-RPC error code.
	 * @param string     $message Message.
	 * @param int        $status  HTTP status.
	 * @param array|null $data    Error data.
	 * @return WP_REST_Response
	 */
	public static function http_error( $id, $code, $message, $status, $data = null ) {
		return self::decorate( new WP_REST_Response( self::rpc_error( $id, $code, $message, $data ), $status ), '' );
	}

	/**
	 * A JSON-RPC success envelope.
	 *
	 * @param mixed $id     Request id.
	 * @param mixed $result Result.
	 * @return array<string, mixed>
	 */
	private static function rpc_result( $id, $result ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	/**
	 * A JSON-RPC error envelope.
	 *
	 * @param mixed      $id      Request id, or null.
	 * @param int        $code    Error code.
	 * @param string     $message Message.
	 * @param array|null $data    Error data.
	 * @return array<string, mixed>
	 */
	private static function rpc_error( $id, $code, $message, $data = null ) {
		$error = array(
			'code'    => (int) $code,
			'message' => (string) $message,
		);

		if ( null !== $data ) {
			$error['data'] = $data;
		}

		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => $error,
		);
	}

	/**
	 * Headers every response carries.
	 *
	 * `no-store`, because answers hold site content and are tied to a credential.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param string           $version  Protocol version of the answer, or ''.
	 * @return WP_REST_Response
	 */
	public static function decorate( WP_REST_Response $response, $version ) {
		$response->header( 'Cache-Control', 'no-store, private' );
		$response->header( 'X-Robots-Tag', 'noindex' );

		if ( '' !== $version ) {
			$response->header( 'MCP-Protocol-Version', $version );
		}

		return $response;
	}
}
