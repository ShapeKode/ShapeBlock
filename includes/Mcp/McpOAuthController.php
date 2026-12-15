<?php
/**
 * URLs of the MCP OAuth authorization server.
 *
 * @package ShapeBlock
 */

namespace ShapeBlock\Mcp;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Puts the OAuth flow of McpOAuth on URLs.
 *
 * - Discovery documents, both under the REST API and at the root
 *   `/.well-known/` paths clients probe. The REST copies are what the 401
 *   challenge and the issuer point to, so discovery also works on sites in a
 *   subfolder or behind a web server that keeps `/.well-known/` to itself.
 * - Token, registration and revocation endpoints under the REST API.
 * - The approval screen on admin-post.php, where WordPress knows the logged-in
 *   user and sends everyone else to the login form first.
 *
 * Nothing answers while the MCP server is switched off.
 */
final class McpOAuthController {

	/**
	 * admin-post action of the approval screen.
	 *
	 * @var string
	 */
	const AUTHORIZE_ACTION = 'shapeblock_mcp_authorize';

	/**
	 * admin-post action the approval form submits to.
	 *
	 * @var string
	 */
	const DECIDE_ACTION = 'shapeblock_mcp_authorize_decide';

	/**
	 * Parameters of an authorization request.
	 *
	 * @var string[]
	 */
	const AUTHORIZE_PARAMS = array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource' );

	/**
	 * Authorization server.
	 *
	 * @var McpOAuth
	 */
	private $oauth;

	/**
	 * Rate limiter, shared with the MCP endpoint.
	 *
	 * @var McpRateLimiter
	 */
	private $limiter;

	/**
	 * Tool catalog, to know whether write access means anything yet.
	 *
	 * @var McpToolRegistry
	 */
	private $tools;

	/**
	 * Constructor.
	 *
	 * @param McpOAuth        $oauth   Authorization server.
	 * @param McpRateLimiter  $limiter Rate limiter.
	 * @param McpToolRegistry $tools   Tool catalog.
	 */
	public function __construct( McpOAuth $oauth, McpRateLimiter $limiter, McpToolRegistry $tools ) {
		$this->oauth   = $oauth;
		$this->limiter = $limiter;
		$this->tools   = $tools;
	}

	/**
	 * Registers the module's WordPress hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'do_parse_request', array( $this, 'serve_well_known' ), 0 );
		add_action( 'admin_post_' . self::AUTHORIZE_ACTION, array( $this, 'authorize' ) );
		add_action( 'admin_post_nopriv_' . self::AUTHORIZE_ACTION, array( $this, 'authorize_logged_out' ) );
		add_action( 'admin_post_' . self::DECIDE_ACTION, array( $this, 'decide' ) );
		add_action( 'deleted_user', array( $this->oauth, 'revoke_user' ) );
		add_action( 'remove_user_from_blog', array( $this->oauth, 'revoke_user' ) );
	}

	/**
	 * Registers the REST routes.
	 *
	 * All are public by nature: discovery must be readable before any login, and
	 * the token endpoint authenticates its own way, by code and PKCE verifier.
	 *
	 * @return void
	 */
	public function register_routes() {
		$routes = array(
			'/mcp/oauth-protected-resource'                 => array( 'GET', 'rest_protected_resource' ),
			'/oauth/.well-known/oauth-authorization-server' => array( 'GET', 'rest_authorization_server' ),
			'/oauth/.well-known/openid-configuration'       => array( 'GET', 'rest_authorization_server' ),
			'/oauth/register'                               => array( 'POST', 'rest_register' ),
			'/oauth/token'                                  => array( 'POST', 'rest_token' ),
			'/oauth/revoke'                                 => array( 'POST', 'rest_revoke' ),
		);

		foreach ( $routes as $route => $handler ) {
			register_rest_route(
				McpModule::REST_NAMESPACE,
				$route,
				array(
					'methods'             => $handler[0],
					'callback'            => array( $this, $handler[1] ),
					'permission_callback' => '__return_true',
				)
			);
		}
	}

	/**
	 * Protected resource metadata over REST.
	 *
	 * @return WP_REST_Response
	 */
	public function rest_protected_resource() {
		return $this->document( McpOAuth::protected_resource_metadata() );
	}

	/**
	 * Authorization server metadata over REST.
	 *
	 * @return WP_REST_Response
	 */
	public function rest_authorization_server() {
		return $this->document( McpOAuth::authorization_server_metadata() );
	}

	/**
	 * Dynamic client registration.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function rest_register( WP_REST_Request $request ) {
		if ( ! McpModule::is_enabled() ) {
			return $this->oauth_response( new WP_Error( 'access_denied', __( 'The MCP server is switched off on this site.', 'shapeblock' ) ), 403 );
		}

		McpStore::maybe_install();

		if ( ! $this->limiter->allow_registration() ) {
			$response = $this->oauth_response( new WP_Error( 'temporarily_unavailable', __( 'Too many registrations from this address. Try again later.', 'shapeblock' ) ), 429 );
			$response->header( 'Retry-After', (string) HOUR_IN_SECONDS );

			return $response;
		}

		$body   = $request->get_json_params();
		$result = $this->oauth->register_client( is_array( $body ) ? $body : array() );

		return is_wp_error( $result ) ? $this->oauth_response( $result, 400 ) : $this->oauth_response( $result, 201 );
	}

	/**
	 * Token endpoint.
	 *
	 * A wrong code, verifier or refresh token counts as a failed credential, so
	 * the same lockout that guards the MCP endpoint guards this one. As there,
	 * the lockout refuses only requests that fail: a good refresh token from a
	 * locked-out address (a shared proxy, say) still gets its tokens.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function rest_token( WP_REST_Request $request ) {
		if ( ! McpModule::is_enabled() ) {
			return $this->oauth_response( new WP_Error( 'access_denied', __( 'The MCP server is switched off on this site.', 'shapeblock' ) ), 403 );
		}

		McpStore::maybe_install();

		$result = $this->oauth->token( $this->form_params( $request ) );

		if ( is_wp_error( $result ) && $this->limiter->is_locked() ) {
			$response = $this->oauth_response( new WP_Error( 'temporarily_unavailable', __( 'Too many failed attempts. Try again later.', 'shapeblock' ) ), 429 );
			$response->header( 'Retry-After', (string) $this->limiter->retry_after() );

			return $response;
		}

		if ( is_wp_error( $result ) ) {
			if ( 'invalid_grant' === $result->get_error_code() ) {
				$this->limiter->record_failure();
			}

			return $this->oauth_response( $result, 'invalid_client' === $result->get_error_code() ? 401 : 400 );
		}

		$this->limiter->clear_failures();

		return $this->oauth_response( $result, 200 );
	}

	/**
	 * Token revocation (RFC 7009). Always 200, whether or not the token existed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function rest_revoke( WP_REST_Request $request ) {
		$params = $this->form_params( $request );

		if ( isset( $params['token'] ) && '' !== $params['token'] ) {
			$this->oauth->revoke_token( $params['token'] );
		}

		return $this->oauth_response( array(), 200 );
	}

	/**
	 * Serves discovery documents at the root `/.well-known/` paths.
	 *
	 * Clients derive these paths from the resource and issuer URLs, inserting
	 * `/.well-known/<name>` before the path, so they sit outside the REST API and
	 * are answered here, before WordPress parses the request as a page. Older
	 * clients that predate protected resource metadata look for the
	 * authorization server at the root of the MCP server's origin, so that path
	 * is answered too.
	 *
	 * @param bool $parse Whether WordPress should parse the request.
	 * @return bool
	 */
	public function serve_well_known( $parse ) {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );

		if ( false === strpos( $path, '/.well-known/' ) || ! McpModule::is_enabled() ) {
			return $parse;
		}

		$resource_path = (string) wp_parse_url( McpOAuth::resource(), PHP_URL_PATH );
		$issuer_path   = (string) wp_parse_url( McpOAuth::issuer(), PHP_URL_PATH );
		$documents     = array(
			'/.well-known/oauth-protected-resource' . $resource_path => 'resource',
			'/.well-known/oauth-protected-resource'                  => 'resource',
			'/.well-known/oauth-authorization-server' . $issuer_path => 'server',
			'/.well-known/openid-configuration' . $issuer_path       => 'server',
			'/.well-known/oauth-authorization-server'                => 'server',
		);
		$path          = untrailingslashit( $path );

		if ( ! isset( $documents[ $path ] ) ) {
			return $parse;
		}

		nocache_headers();
		header( 'Access-Control-Allow-Origin: *' );

		wp_send_json( 'resource' === $documents[ $path ] ? McpOAuth::protected_resource_metadata() : McpOAuth::authorization_server_metadata(), 200 );
	}

	/**
	 * Sends a person who is not logged in to the login form, and back here after.
	 *
	 * @return void
	 */
	public function authorize_logged_out() {
		$params = $this->authorize_params( INPUT_GET );

		wp_safe_redirect( wp_login_url( McpOAuth::authorize_url() . '&' . http_build_query( array_filter( $params, 'strlen' ), '', '&', PHP_QUERY_RFC3986 ) ) );
		exit;
	}

	/**
	 * Shows the approval screen.
	 *
	 * The user's capability is checked before the request is even looked at, so
	 * a user who may not connect applications cannot make the site fetch a
	 * client's metadata document from an URL of their choosing.
	 *
	 * Every faulty request is answered on the site, never by redirecting to the
	 * client. Anyone can register a client with any https redirect URI, so
	 * redirecting errors straight away would turn this site's URL into an open
	 * redirector: a link to it would bounce the visitor to the attacker's page
	 * without showing anything (RFC 9700, section 4.11.2). The browser only goes
	 * back to the client from decide(), after the person saw where it goes.
	 *
	 * @return void
	 */
	public function authorize() {
		$params = $this->authorize_params( INPUT_GET );

		if ( ! McpModule::is_enabled() ) {
			$this->error_page( __( 'The MCP server is switched off', 'shapeblock' ), __( 'An administrator can switch it on under ShapeBlock > MCP Server.', 'shapeblock' ) );
		}

		if ( ! current_user_can( McpAuthenticator::capability() ) ) {
			$this->error_page( __( 'Your account cannot connect AI applications', 'shapeblock' ), __( 'Only users who can edit content may connect an AI application to this site. Log in with another account or ask an administrator.', 'shapeblock' ) );
		}

		$request = $this->oauth->validate_authorize_request( $params );

		if ( isset( $request['error'] ) ) {
			$this->error_page( __( 'This connection request cannot be accepted', 'shapeblock' ), $request['description'] );
		}

		$this->consent_page( $request, $params );
	}

	/**
	 * Handles the person's answer on the approval screen.
	 *
	 * The nonce is bound to the client, the redirect URI and the PKCE challenge,
	 * so an approval cannot be replayed for another request. The request is
	 * checked again from scratch: nothing on the form is trusted.
	 *
	 * @return void
	 */
	public function decide() {
		$params   = $this->authorize_params( INPUT_POST );
		$decision = (string) filter_input( INPUT_POST, 'shapeblock_mcp_decision', FILTER_UNSAFE_RAW );
		$nonce    = (string) filter_input( INPUT_POST, '_wpnonce', FILTER_UNSAFE_RAW );

		if ( ! wp_verify_nonce( sanitize_text_field( $nonce ), self::nonce_action( $params ) ) ) {
			$this->error_page( __( 'This approval has expired', 'shapeblock' ), __( 'Start the connection again from your AI application.', 'shapeblock' ) );
		}

		if ( ! McpModule::is_enabled() || ! current_user_can( McpAuthenticator::capability() ) ) {
			$this->error_page( __( 'This connection request cannot be accepted', 'shapeblock' ), __( 'The MCP server is off, or your account may not connect AI applications.', 'shapeblock' ) );
		}

		$request = $this->oauth->validate_authorize_request( $params );

		if ( isset( $request['error'] ) && ! empty( $request['fatal'] ) ) {
			$this->error_page( __( 'This connection request cannot be accepted', 'shapeblock' ), $request['description'] );
		}

		if ( isset( $request['error'] ) ) {
			$this->redirect_to_client( $request['redirect_uri'], array( 'error' => $request['error'], 'error_description' => $request['description'], 'state' => $request['state'] ) );
		}

		if ( 'allow' !== $decision ) {
			$this->redirect_to_client( $request['redirect_uri'], array( 'error' => 'access_denied', 'error_description' => __( 'The site user declined the connection.', 'shapeblock' ), 'state' => $request['state'] ) );
		}

		// Write access is given only when the person ticked it, and only while there is a write tool to use it with.
		$allow_write = '1' === (string) filter_input( INPUT_POST, 'shapeblock_mcp_write', FILTER_UNSAFE_RAW );
		$scope       = $allow_write && false !== strpos( $request['scope'], 'write' ) && $this->tools->has_write_tools() ? 'read write' : 'read';
		$code        = $this->oauth->issue_code( $request, get_current_user_id(), $scope );

		$this->redirect_to_client( $request['redirect_uri'], array( 'code' => $code, 'state' => $request['state'] ) );
	}

	/**
	 * Nonce action of one authorization request.
	 *
	 * @param array<string, string> $params Request parameters.
	 * @return string
	 */
	private static function nonce_action( array $params ) {
		return self::AUTHORIZE_ACTION . '|' . md5( $params['client_id'] . '|' . $params['redirect_uri'] . '|' . $params['code_challenge'] );
	}

	/**
	 * Reads the authorization request parameters.
	 *
	 * Read raw: these are opaque values (state, PKCE challenge) and URLs that are
	 * compared exactly with registered ones, and sanitize_text_field() would strip
	 * percent-encoded octets and break that comparison. Instead, control
	 * characters are refused and the length is capped; every value is validated
	 * by McpOAuth and escaped wherever it is printed.
	 *
	 * @param int $source INPUT_GET or INPUT_POST.
	 * @return array<string, string>
	 */
	private function authorize_params( $source ) {
		$params = array();

		foreach ( self::AUTHORIZE_PARAMS as $name ) {
			$value           = filter_input( $source, $name, FILTER_UNSAFE_RAW );
			$value           = is_string( $value ) ? wp_check_invalid_utf8( $value ) : '';
			$params[ $name ] = 1 === preg_match( '/[\x00-\x1F\x7F]/', $value ) || strlen( $value ) > 2048 ? '' : $value;
		}

		return $params;
	}

	/**
	 * Sends the browser back to the client with the outcome.
	 *
	 * The redirect URI was matched exactly against the client's registered ones
	 * and validated when it was registered (https, loopback http or an app
	 * scheme, nothing a browser would run). wp_safe_redirect() cannot be used:
	 * the target is another site, or an app scheme such as `cursor://`, by design.
	 * `iss` lets the client check which authorization server answered (RFC 9207).
	 *
	 * @param string                $redirect_uri Registered redirect URI.
	 * @param array<string, string> $args         Query arguments.
	 * @return void
	 */
	private function redirect_to_client( $redirect_uri, array $args ) {
		$args['iss'] = McpOAuth::issuer();
		$args        = array_filter( $args, 'strlen' );
		$location    = $redirect_uri . ( false === strpos( $redirect_uri, '?' ) ? '?' : '&' ) . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );

		nocache_headers();
		header( 'Location: ' . $location, true, 302 );
		exit;
	}

	/**
	 * The approval screen.
	 *
	 * Shows what will be connected and, from a registration, where the approval
	 * goes: an application's name is whatever it says it is, but the redirect
	 * host cannot be faked. The page refuses to be framed, so it cannot be
	 * overlaid to trick a click.
	 *
	 * @param array<string, mixed>  $request Validated request.
	 * @param array<string, string> $params  Raw parameters, sent back on the form.
	 * @return void
	 */
	private function consent_page( array $request, array $params ) {
		$params['redirect_uri'] = $request['redirect_uri'];
		$user                   = wp_get_current_user();
		$wants_write            = false !== strpos( $request['scope'], 'write' ) && $this->tools->has_write_tools();
		$redirect_host          = (string) wp_parse_url( $request['redirect_uri'], PHP_URL_HOST );
		$redirect_target        = '' === $redirect_host ? (string) wp_parse_url( $request['redirect_uri'], PHP_URL_SCHEME ) . '://' : $redirect_host;
		$is_registered          = 'dcr' === $request['client']['type'];
		// A metadata document's client_id is an https URL the site fetched itself: its host is a verified identity.
		$verified_host = 'cimd' === $request['client']['type'] ? (string) wp_parse_url( $request['client']['client_id'], PHP_URL_HOST ) : '';

		$this->page_headers();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php esc_html_e( 'Connect an AI application', 'shapeblock' ); ?></title>
		<?php $this->page_styles(); ?>
</head>
<body>
<main class="sb-card">
	<p class="sb-site"><?php echo esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?> &middot; ShapeBlock</p>
	<h1>
		<?php
		/* translators: %s: application name. */
		echo esc_html( sprintf( __( '%s wants to connect to this site', 'shapeblock' ), $request['client']['client_name'] ) );
		?>
	</h1>
		<?php if ( '' !== $verified_host ) : ?>
	<p class="sb-target">
			<?php esc_html_e( 'Application verified by:', 'shapeblock' ); ?>
		<strong><?php echo esc_html( $verified_host ); ?></strong>
	</p>
		<?php endif; ?>
	<p class="sb-target">
		<?php esc_html_e( 'Approval is sent to:', 'shapeblock' ); ?>
		<strong><?php echo esc_html( $redirect_target ); ?></strong>
	</p>
		<?php if ( $is_registered ) : ?>
	<p class="sb-warn"><?php esc_html_e( 'The application chose this name itself. Continue only if you started this connection just now from an AI application you trust.', 'shapeblock' ); ?></p>
		<?php endif; ?>
	<p>
		<?php
		/* translators: %s: user display name. */
		echo esc_html( sprintf( __( 'It will act as you (%s) and can only do what your account may do.', 'shapeblock' ), $user->display_name ) );
		?>
	</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( self::DECIDE_ACTION ); ?>">
		<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::nonce_action( $params ) ) ); ?>">
		<?php foreach ( $params as $name => $value ) : ?>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
		<?php endforeach; ?>
		<ul class="sb-perms">
			<li><?php esc_html_e( 'Read the ShapeBlock blocks, settings and templates, and the content of posts and pages you may edit', 'shapeblock' ); ?></li>
		</ul>
		<?php if ( $wants_write ) : ?>
		<label class="sb-write">
			<input type="checkbox" name="shapeblock_mcp_write" value="1">
			<?php esc_html_e( 'Also allow changes: create and update pages, posts and templates, switch blocks and extensions on or off, change ShapeBlock settings, choose the home page, and move templates to the trash', 'shapeblock' ); ?>
		</label>
		<?php endif; ?>
		<div class="sb-actions">
			<button type="submit" name="shapeblock_mcp_decision" value="deny" class="sb-secondary"><?php esc_html_e( 'Cancel', 'shapeblock' ); ?></button>
			<button type="submit" name="shapeblock_mcp_decision" value="allow" class="sb-primary"><?php esc_html_e( 'Allow', 'shapeblock' ); ?></button>
		</div>
	</form>
	<p class="sb-note"><?php esc_html_e( 'You can disconnect it at any time under Users > ShapeBlock AI connections (Profile > ShapeBlock AI connections).', 'shapeblock' ); ?></p>
</main>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * A full-page error on the site, for requests that cannot go back to the client.
	 *
	 * @param string $title   Title.
	 * @param string $message Message.
	 * @return void
	 */
	private function error_page( $title, $message ) {
		status_header( 400 );
		$this->page_headers();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title ); ?></title>
		<?php $this->page_styles(); ?>
</head>
<body>
<main class="sb-card">
	<p class="sb-site"><?php echo esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?> &middot; ShapeBlock</p>
	<h1><?php echo esc_html( $title ); ?></h1>
	<p><?php echo esc_html( $message ); ?></p>
</main>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Headers of the approval and error pages.
	 *
	 * @return void
	 */
	private function page_headers() {
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'" );
		header( 'Referrer-Policy: no-referrer' );
	}

	/**
	 * Styles of the approval and error pages. Static, with no user data.
	 *
	 * @return void
	 */
	private function page_styles() {
		$css = 'body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f0f0f1;font:15px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#1d2327}'
			. '.sb-card{background:#fff;max-width:440px;width:calc(100% - 32px);padding:32px;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,.08)}'
			. 'h1{font-size:20px;line-height:1.3;margin:0 0 16px}'
			. '.sb-site{margin:0 0 8px;color:#646970;font-size:13px}'
			. '.sb-target strong{word-break:break-all}'
			. '.sb-warn{background:#fcf9e8;border-left:4px solid #dba617;padding:8px 12px}'
			. '.sb-perms{padding-left:20px}'
			. '.sb-write{display:block;margin:12px 0}'
			. '.sb-actions{display:flex;gap:8px;justify-content:flex-end;margin-top:24px}'
			. 'button{font:inherit;padding:8px 18px;border-radius:4px;cursor:pointer;border:1px solid #2271b1}'
			. '.sb-primary{background:#2271b1;color:#fff}'
			. '.sb-secondary{background:#fff;color:#2271b1}'
			. '.sb-note{color:#646970;font-size:13px;margin-top:24px}';

		// A handle with no file: WordPress prints the tag around the inline CSS.
		wp_register_style( 'shapeblock-mcp-oauth', false, array(), SHAPEBLOCK_VERSION );
		wp_add_inline_style( 'shapeblock-mcp-oauth', $css );
		wp_print_styles( 'shapeblock-mcp-oauth' );
	}

	/**
	 * Form parameters of a token or revocation request.
	 *
	 * OAuth sends these form-encoded; a JSON body is accepted too.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, string>
	 */
	private function form_params( WP_REST_Request $request ) {
		$params = $request->get_body_params();
		$params = empty( $params ) ? $request->get_json_params() : $params;
		$clean  = array();

		foreach ( is_array( $params ) ? $params : array() as $key => $value ) {
			if ( is_string( $key ) && is_scalar( $value ) ) {
				$clean[ $key ] = (string) $value;
			}
		}

		return $clean;
	}

	/**
	 * A discovery document. Readable from any origin, so browser-based clients work.
	 *
	 * @param array<string, mixed> $document Document.
	 * @return WP_REST_Response
	 */
	private function document( array $document ) {
		if ( ! McpModule::is_enabled() ) {
			return new WP_REST_Response( array( 'error' => 'not_found' ), 404 );
		}

		$response = new WP_REST_Response( $document, 200 );
		$response->header( 'Access-Control-Allow-Origin', '*' );
		$response->header( 'Cache-Control', 'public, max-age=300' );

		return $response;
	}

	/**
	 * An OAuth JSON response. Token responses must never be cached.
	 *
	 * @param array<string, mixed>|WP_Error $body   Body, or an error.
	 * @param int                           $status HTTP status.
	 * @return WP_REST_Response
	 */
	private function oauth_response( $body, $status ) {
		if ( is_wp_error( $body ) ) {
			$body = array(
				'error'             => $body->get_error_code(),
				'error_description' => $body->get_error_message(),
			);
		}

		$response = new WP_REST_Response( empty( $body ) ? (object) array() : $body, $status );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );

		return $response;
	}
}
