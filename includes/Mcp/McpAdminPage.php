<?php
/**
 * ShapeBlock > MCP Server screen, and every user's own AI connections screen.
 *
 * @package ShapeBlock
 */

namespace ShapeBlock\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Lets an administrator switch the MCP server on, hand out its URL and manage connections.
 *
 * The main path needs no token: the person copies the server URL into their AI
 * application, logs in to the site when it asks and clicks Allow. Tokens for
 * clients without OAuth sit further down, under "Advanced".
 *
 * Anyone who may connect an application (editors and authors too, not only
 * administrators) gets Users > ShapeBlock AI connections (under Profile for
 * users without the Users menu), where they see and disconnect their own
 * connections. Tool calls are not logged, so no screen shows activity.
 *
 * Every action is a plain form posted to admin-post.php, so the screens work
 * without JavaScript; the script only adds copy buttons.
 */
final class McpAdminPage {

	/**
	 * Page slug of the administrator's screen.
	 *
	 * @var string
	 */
	const PAGE = 'shapeblock-mcp';

	/**
	 * Page slug of a user's own connections.
	 *
	 * @var string
	 */
	const USER_PAGE = 'shapeblock-mcp-connections';

	/**
	 * admin-post actions.
	 *
	 * @var string
	 */
	const TOGGLE_ACTION   = 'shapeblock_mcp_toggle';
	const TOKEN_ACTION    = 'shapeblock_mcp_create_token';
	const REVOKE_ACTION   = 'shapeblock_mcp_revoke';
	const ACCESS_ACTION   = 'shapeblock_mcp_access';
	const SETTINGS_ACTION = 'shapeblock_mcp_settings';

	/**
	 * Seconds a new token stays readable on the screen that created it.
	 *
	 * @var int
	 */
	const NEW_TOKEN_TTL = 300;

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
	 * Tool catalog.
	 *
	 * @var McpToolRegistry
	 */
	private $tools;

	/**
	 * Storage of the connections.
	 *
	 * @var McpStore
	 */
	private $store;

	/**
	 * Constructor.
	 *
	 * @param McpTokens       $tokens Pairing tokens.
	 * @param McpOAuth        $oauth  OAuth authorization server.
	 * @param McpToolRegistry $tools  Tool catalog.
	 * @param McpStore        $store  Storage.
	 */
	public function __construct( McpTokens $tokens, McpOAuth $oauth, McpToolRegistry $tools, McpStore $store ) {
		$this->tokens = $tokens;
		$this->oauth  = $oauth;
		$this->tools  = $tools;
		$this->store  = $store;
	}

	/**
	 * Registers the module's WordPress hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 30 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_' . self::TOGGLE_ACTION, array( $this, 'toggle' ) );
		add_action( 'wp_ajax_' . self::TOGGLE_ACTION, array( $this, 'ajax_toggle' ) );
		add_filter( 'removable_query_args', array( $this, 'removable_query_args' ) );
		add_action( 'admin_post_' . self::TOKEN_ACTION, array( $this, 'create_token' ) );
		add_action( 'admin_post_' . self::REVOKE_ACTION, array( $this, 'revoke' ) );
		add_action( 'admin_post_' . self::ACCESS_ACTION, array( $this, 'change_access' ) );
		add_action( 'admin_post_' . self::SETTINGS_ACTION, array( $this, 'save_settings' ) );
	}

	/**
	 * The capability of the administrator's screen: the one every ShapeBlock screen needs.
	 *
	 * @return string
	 */
	public static function capability() {
		return 'manage_options';
	}

	/**
	 * Adds ShapeBlock > MCP Server and Users > ShapeBlock AI connections.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			'shapeblock',
			esc_html__( 'ShapeBlock - MCP Server', 'shapeblock' ),
			esc_html__( 'MCP Server', 'shapeblock' ),
			self::capability(),
			self::PAGE,
			array( $this, 'render' ),
			$this->position_before_upgrade_link()
		);

		// Users > … for those with the Users menu, Profile > … for everyone else.
		// Named after the plugin: other plugins add their own "AI connections" screen.
		add_users_page(
			esc_html__( 'ShapeBlock AI connections', 'shapeblock' ),
			esc_html__( 'ShapeBlock AI connections', 'shapeblock' ),
			McpAuthenticator::capability(),
			self::USER_PAGE,
			array( $this, 'render_user_page' )
		);
	}

	/**
	 * Menu position that puts this page before "Pro Features" and "Upgrade to Pro".
	 *
	 * Main::add_menu() adds both after its own pages, before this page exists.
	 * They are about buying Pro and go away once it is active, so they stay last.
	 *
	 * @return int|null Position, or null to append (neither is there, e.g. with Pro).
	 */
	private function position_before_upgrade_link() {
		global $submenu;

		$upgrade_url = \ShapeBlock\Main::get_upgrade_url();

		if ( '' === $upgrade_url || empty( $submenu['shapeblock'] ) || ! is_array( $submenu['shapeblock'] ) ) {
			return null;
		}

		// WordPress stores the link's slug through plugin_basename(), which drops the trailing slash.
		$last     = array( 'shapeblock-pro-features', untrailingslashit( $upgrade_url ) );
		$position = 0;

		foreach ( $submenu['shapeblock'] as $item ) {
			if ( isset( $item[2] ) && in_array( untrailingslashit( (string) $item[2] ), $last, true ) ) {
				return $position;
			}

			++$position;
		}

		return null;
	}

	/**
	 * Loads the screens' style and copy-button script.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( false === strpos( (string) $hook_suffix, self::PAGE ) ) {
			return;
		}

		wp_enqueue_style( 'shapeblock-mcp-admin', SHAPEBLOCK_PL_URL . 'includes/admin/assets/mcp-admin.css', array(), \shapeblock_asset_version( SHAPEBLOCK_PL_PATH . 'includes/admin/assets/mcp-admin.css' ) );
		wp_enqueue_script( 'shapeblock-mcp-admin', SHAPEBLOCK_PL_URL . 'includes/admin/assets/mcp-admin.js', array(), \shapeblock_asset_version( SHAPEBLOCK_PL_PATH . 'includes/admin/assets/mcp-admin.js' ), true );
		wp_localize_script(
			'shapeblock-mcp-admin',
			'shapeblockMcp',
			array(
				'copy'    => __( 'Copy', 'shapeblock' ),
				'copied'  => __( 'Copied', 'shapeblock' ),
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'on'      => __( 'On', 'shapeblock' ),
				'off'     => __( 'Off', 'shapeblock' ),
				'onText'  => __( 'AI applications can connect to this site. Click the switch to turn it off.', 'shapeblock' ),
				'offText' => __( 'Nothing can connect. Click the switch to turn it on.', 'shapeblock' ),
				'failed'  => __( 'The setting could not be saved. Reload the page and try again.', 'shapeblock' ),
			)
		);
	}

	/**
	 * Switches the server on or off.
	 *
	 * @return void
	 */
	public function toggle() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), self::TOGGLE_ACTION ) || ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'shapeblock' ), 403 );
		}

		$enabled = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );

		McpModule::set_enabled( $enabled );

		$this->back( self::PAGE, $enabled ? 'enabled' : 'disabled' );
	}

	/**
	 * Lets WordPress drop the notice key from the address bar once the notice is shown.
	 *
	 * Without this, a reload or a bookmark shows the old notice again, even
	 * when it no longer holds (for example "on" after the switch turned it off).
	 *
	 * @param string[] $args Query arguments WordPress removes.
	 * @return string[]
	 */
	public function removable_query_args( $args ) {
		$args[] = 'sb_mcp_notice';

		return $args;
	}

	/**
	 * Switches the server on or off from the switch, without reloading the page.
	 *
	 * The same form posts here through admin-ajax.php when the script runs, and
	 * to toggle() when it does not; both check the same nonce and capability.
	 *
	 * @return void
	 */
	public function ajax_toggle() {
		if ( ! check_ajax_referer( self::TOGGLE_ACTION, '_wpnonce', false ) || ! current_user_can( self::capability() ) ) {
			wp_send_json_error( null, 403 );
		}

		$enabled = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );

		McpModule::set_enabled( $enabled );

		wp_send_json_success( array( 'enabled' => McpModule::is_enabled() ) );
	}

	/**
	 * Saves the network settings: where the client IP comes from.
	 *
	 * @return void
	 */
	public function save_settings() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), self::SETTINGS_ACTION ) || ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'shapeblock' ), 403 );
		}

		$header = isset( $_POST['ip_header'] ) ? sanitize_key( wp_unslash( $_POST['ip_header'] ) ) : '';

		McpModule::set_setting( 'ip_header', isset( McpRateLimiter::IP_HEADERS[ $header ] ) ? $header : '' );

		$this->back( self::PAGE, 'settings_saved' );
	}

	/**
	 * Creates a pairing token and keeps it for one viewing.
	 *
	 * The token goes into a short-lived transient for the creating user only,
	 * never into the redirect URL, where it would land in logs and history.
	 *
	 * @return void
	 */
	public function create_token() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), self::TOKEN_ACTION ) || ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'shapeblock' ), 403 );
		}

		$name      = isset( $_POST['token_name'] ) ? sanitize_text_field( wp_unslash( $_POST['token_name'] ) ) : '';
		$read_only = isset( $_POST['token_access'] ) && 'read' === sanitize_key( wp_unslash( $_POST['token_access'] ) );
		$days      = isset( $_POST['token_lifetime'] ) ? absint( wp_unslash( $_POST['token_lifetime'] ) ) : 90;
		$created   = $this->tokens->create( get_current_user_id(), $name, $read_only, $days );

		if ( is_wp_error( $created ) ) {
			$this->back( self::PAGE, 'token_limit' );
		}

		set_transient( 'shapeblock_mcp_new_token_' . get_current_user_id(), $created['token'], self::NEW_TOKEN_TTL );

		$this->back( self::PAGE, 'token_created' );
	}

	/**
	 * Revokes a connection: an OAuth grant or a pairing token.
	 *
	 * An administrator may revoke any connection; anyone else only their own.
	 *
	 * @return void
	 */
	public function revoke() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), self::REVOKE_ACTION ) || ! is_user_logged_in() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'shapeblock' ), 403 );
		}

		$type       = isset( $_POST['connection_type'] ) ? sanitize_key( wp_unslash( $_POST['connection_type'] ) ) : '';
		$id         = isset( $_POST['connection_id'] ) ? sanitize_key( wp_unslash( $_POST['connection_id'] ) ) : '';
		$return     = isset( $_POST['return_page'] ) && self::USER_PAGE === sanitize_key( wp_unslash( $_POST['return_page'] ) ) ? self::USER_PAGE : self::PAGE;
		$connection = $this->store->find( $id );
		$is_admin   = current_user_can( self::capability() );

		if ( null === $connection || $connection['type'] !== $type || ( ! $is_admin && get_current_user_id() !== $connection['user_id'] ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'shapeblock' ), 403 );
		}

		if ( 'oauth' === $type ) {
			$this->oauth->revoke_grant( $id );
		} elseif ( 'token' === $type ) {
			$this->tokens->revoke( $id );
		}

		$this->back( $is_admin ? $return : self::USER_PAGE, 'revoked' );
	}

	/**
	 * Lets a connection make changes, or takes that back.
	 *
	 * Allowing changes stands in for ticking the box on the approval screen, so
	 * only the person who connected the application may do it: an administrator
	 * must not hand write access to a connection that acts as somebody else.
	 * Taking it back is open to whoever may revoke the connection. The scope is
	 * read from the row on every request, so the change applies at once.
	 *
	 * @return void
	 */
	public function change_access() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), self::ACCESS_ACTION ) || ! is_user_logged_in() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'shapeblock' ), 403 );
		}

		$type       = isset( $_POST['connection_type'] ) ? sanitize_key( wp_unslash( $_POST['connection_type'] ) ) : '';
		$id         = isset( $_POST['connection_id'] ) ? sanitize_key( wp_unslash( $_POST['connection_id'] ) ) : '';
		$write      = isset( $_POST['access'] ) && 'write' === sanitize_key( wp_unslash( $_POST['access'] ) );
		$return     = isset( $_POST['return_page'] ) && self::USER_PAGE === sanitize_key( wp_unslash( $_POST['return_page'] ) ) ? self::USER_PAGE : self::PAGE;
		$connection = $this->store->find( $id );
		$is_admin   = current_user_can( self::capability() );
		$is_owner   = null !== $connection && get_current_user_id() === $connection['user_id'];

		if ( null === $connection || $connection['type'] !== $type || ! in_array( $type, array( 'oauth', 'token' ), true ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'shapeblock' ), 403 );
		}

		if ( $write ? ( ! $is_owner || ! $this->tools->has_write_tools() ) : ( ! $is_owner && ! $is_admin ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'shapeblock' ), 403 );
		}

		$this->store->update( $id, array( 'scope' => $write ? 'read write' : 'read' ), array( 'type' => $type ) );

		$this->back( $is_admin ? $return : self::USER_PAGE, $write ? 'access_write' : 'access_read' );
	}

	/**
	 * Renders the administrator's screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}

		McpStore::maybe_install();

		$enabled   = McpModule::is_enabled();
		$url       = McpModule::endpoint_url();
		$new_token = get_transient( 'shapeblock_mcp_new_token_' . get_current_user_id() );

		if ( false !== $new_token ) {
			delete_transient( 'shapeblock_mcp_new_token_' . get_current_user_id() );
		}
		?>
		<div class="wrap shapeblock-mcp">
			<h1><?php esc_html_e( 'MCP Server', 'shapeblock' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Connect AI assistants such as Claude, ChatGPT, Gemini or Cursor to this site. They can then read your ShapeBlock blocks, settings and templates, and with your permission build pages with ShapeBlock blocks, edit templates and change settings, acting as the user who connects them.', 'shapeblock' ); ?></p>

			<?php $this->output_notice(); ?>

			<div class="shapeblock-mcp-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="shapeblock-mcp-card-body shapeblock-mcp-status">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::TOGGLE_ACTION ); ?>">
					<input type="hidden" name="enabled" value="<?php echo esc_attr( $enabled ? '0' : '1' ); ?>">
					<?php wp_nonce_field( self::TOGGLE_ACTION ); ?>
					<button type="submit" class="shapeblock-mcp-switch" role="switch" aria-checked="<?php echo esc_attr( $enabled ? 'true' : 'false' ); ?>" aria-labelledby="shapeblock-mcp-switch-label">
						<span class="shapeblock-mcp-switch-thumb" aria-hidden="true"></span>
					</button>
					<div>
						<strong id="shapeblock-mcp-switch-label"><?php esc_html_e( 'MCP server', 'shapeblock' ); ?></strong>
						<span class="shapeblock-mcp-badge <?php echo esc_attr( $enabled ? 'is-on' : 'is-off' ); ?>">
							<?php echo esc_html( $enabled ? __( 'On', 'shapeblock' ) : __( 'Off', 'shapeblock' ) ); ?>
						</span>
						<p class="shapeblock-mcp-status-text" aria-live="polite"><?php echo esc_html( $enabled ? __( 'AI applications can connect to this site. Click the switch to turn it off.', 'shapeblock' ) : __( 'Nothing can connect. Click the switch to turn it on.', 'shapeblock' ) ); ?></p>
					</div>
				</form>
			</div>

			<div class="shapeblock-mcp-card">
				<div class="shapeblock-mcp-card-head">
					<div>
						<h2><?php esc_html_e( 'Add ShapeBlock to your AI application', 'shapeblock' ); ?></h2>
						<p><?php esc_html_e( 'Pick your application below. No key or token is needed: it asks you to log in to this site and approve the connection once.', 'shapeblock' ); ?></p>
					</div>
					<div class="shapeblock-mcp-segmented" role="tablist" aria-label="<?php esc_attr_e( 'Kind of application', 'shapeblock' ); ?>" data-sb-tabs="shapeblockMcpMode" hidden>
						<button type="button" role="tab" id="shapeblock-mcp-mode-web" aria-controls="shapeblock-mcp-view-web"><?php esc_html_e( 'Web apps', 'shapeblock' ); ?></button>
						<button type="button" role="tab" id="shapeblock-mcp-mode-cli" aria-controls="shapeblock-mcp-view-cli"><?php esc_html_e( 'Editors & CLI', 'shapeblock' ); ?></button>
					</div>
				</div>
				<div class="shapeblock-mcp-card-body">
					<?php $this->output_checks( $url ); ?>

					<section id="shapeblock-mcp-view-web" class="shapeblock-mcp-view">
						<h3 class="shapeblock-mcp-view-title"><?php esc_html_e( 'Web apps', 'shapeblock' ); ?></h3>
						<div class="shapeblock-mcp-app-grid">
							<?php
							foreach ( $this->web_apps() as $key => $app ) {
								$this->output_web_app( $key, $app, $url );
							}
							?>
						</div>
					</section>

					<section id="shapeblock-mcp-view-cli" class="shapeblock-mcp-view">
						<h3 class="shapeblock-mcp-view-title"><?php esc_html_e( 'Editors & CLI', 'shapeblock' ); ?></h3>
						<?php $this->output_cli_clients( $url ); ?>
					</section>
				</div>
			</div>

			<div class="shapeblock-mcp-card">
				<div class="shapeblock-mcp-card-head">
					<div>
						<h2><?php esc_html_e( 'Connected applications', 'shapeblock' ); ?></h2>
						<p><?php esc_html_e( 'Each one acts as the person who connected it. Revoke cuts it off at once.', 'shapeblock' ); ?></p>
					</div>
				</div>
				<div class="shapeblock-mcp-card-body">
					<?php $this->output_connections( 0, self::PAGE ); ?>
				</div>
			</div>

			<?php
			$notice        = (string) filter_input( INPUT_GET, 'sb_mcp_notice', FILTER_UNSAFE_RAW );
			$open_advanced = ( is_string( $new_token ) && '' !== $new_token ) || in_array( $notice, array( 'token_created', 'token_limit', 'settings_saved' ), true );
			?>
			<details class="shapeblock-mcp-card shapeblock-mcp-advanced"<?php if ( $open_advanced ) : ?> open<?php endif; ?>>
				<summary class="shapeblock-mcp-card-head">
					<div>
						<h2><?php esc_html_e( 'Advanced', 'shapeblock' ); ?></h2>
						<p><?php esc_html_e( 'Access tokens for clients without OAuth, and the proxy setting. Most sites need neither.', 'shapeblock' ); ?></p>
					</div>
				</summary>
				<div class="shapeblock-mcp-card-body">
					<h3><?php esc_html_e( 'Access tokens', 'shapeblock' ); ?></h3>
					<p><?php esc_html_e( 'For a client that cannot log in through OAuth, create a token and send it as the header "Authorization: Bearer <token>". A token acts as you, so keep it secret and revoke it when it is no longer needed.', 'shapeblock' ); ?></p>
					<?php if ( is_string( $new_token ) && '' !== $new_token ) : ?>
						<div class="notice notice-warning inline">
							<p><strong><?php esc_html_e( 'Copy the token now. It will not be shown again.', 'shapeblock' ); ?></strong></p>
							<?php $this->output_copy_field( $new_token, 'shapeblock-mcp-new-token' ); ?>
							<p><?php esc_html_e( 'Claude Code:', 'shapeblock' ); ?></p>
							<?php $this->output_copy_field( 'claude mcp add --transport http shapeblock ' . $url . ' --header "Authorization: Bearer ' . $new_token . '"', 'shapeblock-mcp-new-token-cc' ); ?>
							<p class="description"><?php esc_html_e( 'This command puts the token in your shell history. Clear that entry afterwards, or prefer OAuth (the command above without a token) where the client supports it.', 'shapeblock' ); ?></p>
						</div>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="shapeblock-mcp-token-form">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::TOKEN_ACTION ); ?>">
						<?php wp_nonce_field( self::TOKEN_ACTION ); ?>
						<label for="shapeblock-mcp-token-name"><?php esc_html_e( 'Application name', 'shapeblock' ); ?></label>
						<input type="text" id="shapeblock-mcp-token-name" name="token_name" class="regular-text" maxlength="80" placeholder="<?php esc_attr_e( 'For example: My laptop', 'shapeblock' ); ?>">
						<label for="shapeblock-mcp-token-access"><?php esc_html_e( 'Access', 'shapeblock' ); ?></label>
						<select id="shapeblock-mcp-token-access" name="token_access">
							<option value="read"><?php esc_html_e( 'Read only', 'shapeblock' ); ?></option>
							<option value="write"><?php esc_html_e( 'Read and change', 'shapeblock' ); ?></option>
						</select>
						<label for="shapeblock-mcp-token-lifetime"><?php esc_html_e( 'Expires', 'shapeblock' ); ?></label>
						<select id="shapeblock-mcp-token-lifetime" name="token_lifetime">
							<?php foreach ( McpTokens::LIFETIMES as $days ) : ?>
								<option value="<?php echo esc_attr( (string) $days ); ?>" <?php selected( 90, $days ); ?>>
									<?php
									echo esc_html(
										0 === $days
											? __( 'Never', 'shapeblock' )
											/* translators: %d: number of days. */
											: sprintf( _n( 'In %d day', 'In %d days', $days, 'shapeblock' ), $days )
									);
									?>
								</option>
							<?php endforeach; ?>
						</select>
						<button type="submit" class="button"><?php esc_html_e( 'Create token', 'shapeblock' ); ?></button>
					</form>
					<p class="description"><?php esc_html_e( 'Access applies only to the token created here. To change what an existing connection may do, use "Allow changes" or "Make read only" under Connected applications.', 'shapeblock' ); ?></p>

					<h3><?php esc_html_e( 'Proxy', 'shapeblock' ); ?></h3>
					<?php $this->output_proxy_setting(); ?>
				</div>
			</details>
		</div>
		<?php
	}

	/**
	 * The hosted applications that connect with the server URL alone.
	 *
	 * @return array<string, array{name: string, sub: string, steps: string[], link?: array{url: string, label: string}}>
	 */
	private function web_apps() {
		return array(
			'claude'  => array(
				'name'   => __( 'Claude', 'shapeblock' ),
				'sub'    => __( 'claude.ai, Claude Desktop and mobile', 'shapeblock' ),
				'steps'  => array(
					__( 'In Claude open Customize > Connectors, click "+" and choose "Add custom connector".', 'shapeblock' ),
					__( 'Name it ShapeBlock, paste the server URL above and click Add.', 'shapeblock' ),
					__( 'Click Connect, log in to this site and click Allow.', 'shapeblock' ),
				),
				'link'   => array(
					'url'   => 'https://claude.ai/customize/connectors',
					'label' => __( 'Open Claude connectors', 'shapeblock' ),
				),
			),
			'chatgpt' => array(
				'name'   => __( 'ChatGPT', 'shapeblock' ),
				'sub'    => __( 'chatgpt.com and the ChatGPT apps', 'shapeblock' ),
				'steps'  => array(
					__( 'Turn on developer mode under Settings > Apps & Connectors > Advanced settings.', 'shapeblock' ),
					__( 'Create a connector, paste the server URL above and choose OAuth as the authentication.', 'shapeblock' ),
					__( 'Log in to this site when asked and click Allow.', 'shapeblock' ),
				),
			),
			'gemini'  => array(
				'name'   => __( 'Gemini', 'shapeblock' ),
				'sub'    => __( 'gemini.google.com in a browser', 'shapeblock' ),
				'steps'  => array(
					__( 'Turn on developer mode under Settings > Gemini Apps Developer Mode.', 'shapeblock' ),
					__( 'In the "Choose an app" dialog click "+ Create new", paste the server URL above into "MCP Server URL" and click Next. Leave Client ID and Client secret empty.', 'shapeblock' ),
					__( 'Accept the security notice, click Connect, give the app a name and click Connect again.', 'shapeblock' ),
					__( 'Log in to this site when asked and click Allow.', 'shapeblock' ),
				),
			),
		);
	}

	/**
	 * Prints one hosted application's card: its server URL and steps.
	 *
	 * @param string $key Application key.
	 * @param array  $app Application, from web_apps().
	 * @param string $url Server URL.
	 * @return void
	 */
	private function output_web_app( $key, $app, $url ) {
		?>
		<div class="shapeblock-mcp-app">
			<div class="shapeblock-mcp-app-head">
				<?php $this->output_logo( $key ); ?>
				<div>
					<strong><?php echo esc_html( $app['name'] ); ?></strong>
					<span class="shapeblock-mcp-tag is-green"><?php esc_html_e( 'OAuth', 'shapeblock' ); ?></span>
					<p><?php echo esc_html( $app['sub'] ); ?></p>
				</div>
			</div>
			<p class="shapeblock-mcp-label"><?php esc_html_e( 'Server URL', 'shapeblock' ); ?></p>
			<?php $this->output_copy_field( $url, 'shapeblock-mcp-url-' . $key ); ?>
			<?php $this->output_steps( $app['steps'] ); ?>
			<?php if ( ! empty( $app['link'] ) ) : ?>
				<p class="shapeblock-mcp-app-link">
					<a class="button" href="<?php echo esc_url( $app['link']['url'] ); ?>" target="_blank" rel="noopener noreferrer">
						<?php echo esc_html( $app['link']['label'] ); ?>
						<span class="dashicons dashicons-external" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'shapeblock' ); ?></span>
					</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Prints the editors and command-line clients: a list on the left, the chosen one's setup on the right.
	 *
	 * @param string $url Server URL.
	 * @return void
	 */
	private function output_cli_clients( $url ) {
		$clients = array(
			'claude-code' => array(
				'name'   => __( 'Claude Code', 'shapeblock' ),
				'tag'    => __( 'CLI', 'shapeblock' ),
				'sub'    => __( 'Add the server from your terminal, then approve once in the browser.', 'shapeblock' ),
				'label'  => __( 'Command', 'shapeblock' ),
				'value'  => 'claude mcp add --transport http shapeblock ' . $url,
				'steps'  => array(
					__( 'Copy the command above and run it in a terminal.', 'shapeblock' ),
					__( 'Type /mcp in Claude Code, choose shapeblock and then Authenticate. Your browser opens this site: log in and click Allow.', 'shapeblock' ),
					__( 'Ask Claude to list the ShapeBlock blocks to check the connection.', 'shapeblock' ),
				),
			),
			'gemini-cli'  => array(
				'name'   => __( 'Gemini CLI', 'shapeblock' ),
				'tag'    => __( 'CLI', 'shapeblock' ),
				'sub'    => __( 'Add the server from your terminal, then approve once in the browser.', 'shapeblock' ),
				'label'  => __( 'Command', 'shapeblock' ),
				'value'  => 'gemini mcp add --transport http shapeblock ' . $url,
				'steps'  => array(
					__( 'Copy the command above and run it in a terminal.', 'shapeblock' ),
					__( 'Type /mcp auth shapeblock in Gemini CLI. Your browser opens this site: log in and click Allow.', 'shapeblock' ),
					__( 'Ask Gemini to list the ShapeBlock blocks to check the connection.', 'shapeblock' ),
				),
			),
			'cursor'      => array(
				'name'   => __( 'Cursor and other clients', 'shapeblock' ),
				'tag'    => __( 'JSON', 'shapeblock' ),
				'sub'    => __( 'Add the server to the client\'s MCP configuration file.', 'shapeblock' ),
				'label'  => __( 'Configuration', 'shapeblock' ),
				'value'  => (string) wp_json_encode( array( 'mcpServers' => array( 'shapeblock' => array( 'url' => $url ) ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
				'steps'  => array(
					__( 'For Cursor, add this to mcp.json: .cursor/mcp.json in your project, or ~/.cursor/mcp.json for every project. Other clients have a similar file or a field for the server URL.', 'shapeblock' ),
					__( 'When the client asks, log in to this site and click Allow.', 'shapeblock' ),
				),
			),
		);
		?>
		<div class="shapeblock-mcp-clients">
			<div class="shapeblock-mcp-client-nav" role="tablist" aria-orientation="vertical" aria-label="<?php esc_attr_e( 'Pick your tool', 'shapeblock' ); ?>" data-sb-tabs="shapeblockMcpClient" hidden>
				<p class="shapeblock-mcp-label"><?php esc_html_e( 'Pick your tool', 'shapeblock' ); ?></p>
				<?php foreach ( $clients as $key => $client ) : ?>
					<button type="button" role="tab" id="shapeblock-mcp-tab-<?php echo esc_attr( $key ); ?>" aria-controls="shapeblock-mcp-client-<?php echo esc_attr( $key ); ?>">
						<?php $this->output_logo( $key ); ?>
						<span class="shapeblock-mcp-tab-name"><?php echo esc_html( $client['name'] ); ?></span>
						<span class="shapeblock-mcp-tag"><?php echo esc_html( $client['tag'] ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>
			<div class="shapeblock-mcp-client-panels">
				<?php foreach ( $clients as $key => $client ) : ?>
					<section class="shapeblock-mcp-client-panel" id="shapeblock-mcp-client-<?php echo esc_attr( $key ); ?>">
						<div class="shapeblock-mcp-app-head">
							<?php $this->output_logo( $key ); ?>
							<div>
								<strong><?php echo esc_html( $client['name'] ); ?></strong>
								<span class="shapeblock-mcp-tag"><?php echo esc_html( $client['tag'] ); ?></span>
								<p><?php echo esc_html( $client['sub'] ); ?></p>
							</div>
						</div>
						<p class="shapeblock-mcp-label"><?php echo esc_html( $client['label'] ); ?></p>
						<?php
						if ( 'cursor' === $key ) {
							$this->output_copy_area( $client['value'], 'shapeblock-mcp-' . $key );
						} else {
							$this->output_copy_field( $client['value'], 'shapeblock-mcp-' . $key );
						}
						?>
						<p class="shapeblock-mcp-label"><?php esc_html_e( 'How to', 'shapeblock' ); ?></p>
						<?php $this->output_steps( $client['steps'] ); ?>
						<?php if ( 'cursor' === $key ) : ?>
							<p class="shapeblock-mcp-label"><?php esc_html_e( 'Server URL only', 'shapeblock' ); ?></p>
							<?php $this->output_copy_field( $url, 'shapeblock-mcp-url-other' ); ?>
						<?php endif; ?>
					</section>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Prints an application's logo.
	 *
	 * The marks come from Simple Icons (simpleicons.org, CC0); the trademarks
	 * belong to their owners and only say which application a guide is for.
	 *
	 * @param string $key Application key.
	 * @return void
	 */
	private function output_logo( $key ) {
		static $gradients = 0;

		$claude = 'm4.7144 15.9555 4.7174-2.6471.079-.2307-.079-.1275h-.2307l-.7893-.0486-2.6956-.0729-2.3375-.0971-2.2646-.1214-.5707-.1215-.5343-.7042.0546-.3522.4797-.3218.686.0608 1.5179.1032 2.2767.1578 1.6514.0972 2.4468.255h.3886l.0546-.1579-.1336-.0971-.1032-.0972L6.973 9.8356l-2.55-1.6879-1.3356-.9714-.7225-.4918-.3643-.4614-.1578-1.0078.6557-.7225.8803.0607.2246.0607.8925.686 1.9064 1.4754 2.4893 1.8336.3643.3035.1457-.1032.0182-.0728-.164-.2733-1.3539-2.4467-1.445-2.4893-.6435-1.032-.17-.6194c-.0607-.255-.1032-.4674-.1032-.7285L6.287.1335 6.6997 0l.9957.1336.419.3642.6192 1.4147 1.0018 2.2282 1.5543 3.0296.4553.8985.2429.8318.091.255h.1579v-.1457l.1275-1.706.2368-2.0947.2307-2.6957.0789-.7589.3764-.9107.7468-.4918.5828.2793.4797.686-.0668.4433-.2853 1.8517-.5586 2.9021-.3643 1.9429h.2125l.2429-.2429.9835-1.3053 1.6514-2.0643.7286-.8196.85-.9046.5464-.4311h1.0321l.759 1.1293-.34 1.1657-1.0625 1.3478-.8804 1.1414-1.2628 1.7-.7893 1.36.0729.1093.1882-.0183 2.8535-.607 1.5421-.2794 1.8396-.3157.8318.3886.091.3946-.3278.8075-1.967.4857-2.3072.4614-3.4364.8136-.0425.0304.0486.0607 1.5482.1457.6618.0364h1.621l3.0175.2247.7892.522.4736.6376-.079.4857-1.2142.6193-1.6393-.3886-3.825-.9107-1.3113-.3279h-.1822v.1093l1.0929 1.0686 2.0035 1.8092 2.5075 2.3314.1275.5768-.3218.4554-.34-.0486-2.2039-1.6575-.85-.7468-1.9246-1.621h-.1275v.17l.4432.6496 2.3436 3.5214.1214 1.0807-.17.3521-.6071.2125-.6679-.1214-1.3721-1.9246L14.38 17.959l-1.1414-1.9428-.1397.079-.674 7.2552-.3156.3703-.7286.2793-.6071-.4614-.3218-.7468.3218-1.4753.3886-1.9246.3157-1.53.2853-1.9004.17-.6314-.0121-.0425-.1397.0182-1.4328 1.9672-2.1796 2.9446-1.7243 1.8456-.4128.164-.7164-.3704.0667-.6618.4008-.5889 2.386-3.0357 1.4389-1.882.929-1.0868-.0062-.1579h-.0546l-6.3385 4.1164-1.1293.1457-.4857-.4554.0608-.7467.2307-.2429 1.9064-1.3114Z';
		$gemini = 'M11.04 19.32Q12 21.51 12 24q0-2.49.93-4.68.96-2.19 2.58-3.81t3.81-2.55Q21.51 12 24 12q-2.49 0-4.68-.93a12.3 12.3 0 0 1-3.81-2.58 12.3 12.3 0 0 1-2.58-3.81Q12 2.49 12 0q0 2.49-.96 4.68-.93 2.19-2.55 3.81a12.3 12.3 0 0 1-3.81 2.58Q2.49 12 0 12q2.49 0 4.68.96 2.19.93 3.81 2.55t2.55 3.81';
		$openai = 'M22.2819 9.8211a5.9847 5.9847 0 0 0-.5157-4.9108 6.0462 6.0462 0 0 0-6.5098-2.9A6.0651 6.0651 0 0 0 4.9807 4.1818a5.9847 5.9847 0 0 0-3.9977 2.9 6.0462 6.0462 0 0 0 .7427 7.0966 5.98 5.98 0 0 0 .511 4.9107 6.051 6.051 0 0 0 6.5146 2.9001A5.9847 5.9847 0 0 0 13.2599 24a6.0557 6.0557 0 0 0 5.7718-4.2058 5.9894 5.9894 0 0 0 3.9977-2.9001 6.0557 6.0557 0 0 0-.7475-7.0729zm-9.022 12.6081a4.4755 4.4755 0 0 1-2.8764-1.0408l.1419-.0804 4.7783-2.7582a.7948.7948 0 0 0 .3927-.6813v-6.7369l2.02 1.1686a.071.071 0 0 1 .038.052v5.5826a4.504 4.504 0 0 1-4.4945 4.4944zm-9.6607-4.1254a4.4708 4.4708 0 0 1-.5346-3.0137l.142.0852 4.783 2.7582a.7712.7712 0 0 0 .7806 0l5.8428-3.3685v2.3324a.0804.0804 0 0 1-.0332.0615L9.74 19.9502a4.4992 4.4992 0 0 1-6.1408-1.6464zM2.3408 7.8956a4.485 4.485 0 0 1 2.3655-1.9728V11.6a.7664.7664 0 0 0 .3879.6765l5.8144 3.3543-2.0201 1.1685a.0757.0757 0 0 1-.071 0l-4.8303-2.7865A4.504 4.504 0 0 1 2.3408 7.872zm16.5963 3.8558L13.1038 8.364 15.1192 7.2a.0757.0757 0 0 1 .071 0l4.8303 2.7913a4.4944 4.4944 0 0 1-.6765 8.1042v-5.6772a.79.79 0 0 0-.407-.667zm2.0107-3.0231l-.142-.0852-4.7735-2.7818a.7759.7759 0 0 0-.7854 0L9.409 9.2297V6.8974a.0662.0662 0 0 1 .0284-.0615l4.8303-2.7866a4.4992 4.4992 0 0 1 6.6802 4.66zM8.3065 12.863l-2.02-1.1638a.0804.0804 0 0 1-.038-.0567V6.0742a4.4992 4.4992 0 0 1 7.3757-3.4537l-.142.0805L8.704 5.459a.7948.7948 0 0 0-.3927.6813zm1.0976-2.3654l2.602-1.4998 2.6069 1.4998v2.9994l-2.5974 1.4997-2.6067-1.4997Z';
		$cursor = 'M11.503.131 1.891 5.678a.84.84 0 0 0-.42.726v11.188c0 .3.162.575.42.724l9.609 5.55a1 1 0 0 0 .998 0l9.61-5.55a.84.84 0 0 0 .42-.724V6.404a.84.84 0 0 0-.42-.726L12.497.131a1.01 1.01 0 0 0-.996 0M2.657 6.338h18.55c.263 0 .43.287.297.515L12.23 22.918c-.062.107-.229.064-.229-.06V12.335a.59.59 0 0 0-.295-.51l-9.11-5.257c-.109-.063-.064-.23.061-.23';

		$logos = array(
			'claude'      => array( $claude, '#d97757' ),
			'claude-code' => array( $claude, '#d97757' ),
			'chatgpt'     => array( $openai, '#000000' ),
			'gemini'      => array( $gemini, 'gradient' ),
			'gemini-cli'  => array( $gemini, 'gradient' ),
			'cursor'      => array( $cursor, '#000000' ),
		);

		if ( ! isset( $logos[ $key ] ) ) {
			return;
		}

		list( $path, $fill ) = $logos[ $key ];

		echo '<span class="shapeblock-mcp-app-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" focusable="false">';

		if ( 'gradient' === $fill ) {
			// Gemini's mark runs from blue to purple; each copy needs its own gradient ID.
			$id   = 'shapeblock-mcp-gemini-' . ( ++$gradients );
			$fill = 'url(#' . $id . ')';

			printf(
				'<defs><linearGradient id="%s" x1="0" y1="24" x2="24" y2="0" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#1c7dff"/><stop offset="0.55" stop-color="#6f7ef8"/><stop offset="1" stop-color="#b47ce8"/></linearGradient></defs>',
				esc_attr( $id )
			);
		}

		printf( '<path fill="%1$s" d="%2$s"/></svg></span>', esc_attr( $fill ), esc_attr( $path ) );
	}

	/**
	 * Prints numbered steps.
	 *
	 * @param string[] $steps Steps.
	 * @return void
	 */
	private function output_steps( $steps ) {
		echo '<ol class="shapeblock-mcp-steps">';

		foreach ( $steps as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}

		echo '</ol>';
	}

	/**
	 * Renders Users > ShapeBlock AI connections: the current user's own connections.
	 *
	 * @return void
	 */
	public function render_user_page() {
		if ( ! current_user_can( McpAuthenticator::capability() ) ) {
			return;
		}

		McpStore::maybe_install();
		?>
		<div class="wrap shapeblock-mcp">
			<h1><?php esc_html_e( 'ShapeBlock AI connections', 'shapeblock' ); ?></h1>
			<p class="description"><?php esc_html_e( 'AI applications you connected to this site. They act as you. Revoke one and it can no longer use the site.', 'shapeblock' ); ?></p>

			<?php $this->output_notice(); ?>

			<?php if ( ! McpModule::is_enabled() ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'The MCP server is switched off on this site, so none of these connections works right now.', 'shapeblock' ); ?></p></div>
			<?php endif; ?>

			<div class="shapeblock-mcp-card">
				<div class="shapeblock-mcp-card-head">
					<div>
						<h2><?php esc_html_e( 'Your connections', 'shapeblock' ); ?></h2>
					</div>
				</div>
				<div class="shapeblock-mcp-card-body">
					<?php $this->output_connections( get_current_user_id(), self::USER_PAGE ); ?>
				</div>
			</div>

		</div>
		<?php
	}

	/**
	 * Prints the notice of the last action.
	 *
	 * @return void
	 */
	private function output_notice() {
		$notice   = (string) filter_input( INPUT_GET, 'sb_mcp_notice', FILTER_UNSAFE_RAW );
		$messages = array(
			'enabled'        => __( 'The MCP server is on.', 'shapeblock' ),
			'disabled'       => __( 'The MCP server is off.', 'shapeblock' ),
			'token_created'  => __( 'Token created.', 'shapeblock' ),
			'token_limit'    => __( 'The site already has the most tokens it can keep. Revoke one first.', 'shapeblock' ),
			'revoked'        => __( 'The connection was revoked. The application can no longer use this site.', 'shapeblock' ),
			'access_write'   => __( 'The application may now make changes. Reconnect it or start a new chat so it sees the new tools.', 'shapeblock' ),
			'access_read'    => __( 'The application may now only read.', 'shapeblock' ),
			'settings_saved' => __( 'Settings saved.', 'shapeblock' ),
		);

		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}

		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
			// The switch removes an on / off notice once it changes the state the notice reports.
			esc_attr( ( 'token_limit' === $notice ? 'notice-error' : 'notice-success' ) . ( in_array( $notice, array( 'enabled', 'disabled' ), true ) ? ' shapeblock-mcp-state-notice' : '' ) ),
			esc_html( $messages[ $notice ] )
		);
	}

	/**
	 * Prints the checks that decide whether clients can reach the server.
	 *
	 * Hosted clients such as claude.ai, ChatGPT and Gemini connect from the internet, so
	 * they cannot reach a site on localhost, and they require https. Those are
	 * the two reasons a connection most often fails, so they are said up front.
	 *
	 * @param string $url Server URL.
	 * @return void
	 */
	private function output_checks( $url ) {
		$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$checks = array();

		if ( ! function_exists( 'wp_register_ability' ) ) {
			$checks[] = array( 'error', __( 'This site has no Abilities API, so the server has no tools. Update WordPress to 6.9 or later.', 'shapeblock' ) );
		}

		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			$checks[] = array( 'error', __( 'Plain permalinks are on. AI applications cannot log in through OAuth with them. Choose any other structure under Settings > Permalinks.', 'shapeblock' ) );
		}

		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) || 1 === preg_match( '/\.(local|test|localhost|invalid)$/', $host ) ) {
			$checks[] = array( 'warning', __( 'This site runs on a local address. claude.ai, ChatGPT and Gemini connect from the internet and cannot reach it; Claude Code, Claude Desktop, Gemini CLI and Cursor on this computer can.', 'shapeblock' ) );
		} elseif ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			$checks[] = array( 'warning', __( 'The site does not use https. Most AI applications refuse to connect to a server without it.', 'shapeblock' ) );
		}

		if ( empty( $checks ) ) {
			$checks[] = array( 'success', __( 'Ready: the URL can be used from any AI application.', 'shapeblock' ) );
		}

		echo '<ul class="shapeblock-mcp-checks">';

		foreach ( $checks as $check ) {
			printf( '<li class="is-%1$s">%2$s</li>', esc_attr( $check[0] ), esc_html( $check[1] ) );
		}

		echo '</ul>';
	}

	/**
	 * Prints the proxy setting, with the addresses this request arrived with.
	 *
	 * @return void
	 */
	private function output_proxy_setting() {
		$current  = McpModule::setting( 'ip_header' );
		$current  = is_string( $current ) && isset( McpRateLimiter::IP_HEADERS[ $current ] ) ? $current : '';
		$observed = McpRateLimiter::observed_ips();
		$labels   = array(
			''                 => __( 'No proxy: the connection address (REMOTE_ADDR)', 'shapeblock' ),
			'cf-connecting-ip' => __( 'Cloudflare: CF-Connecting-IP', 'shapeblock' ),
			'x-real-ip'        => __( 'Reverse proxy: X-Real-IP', 'shapeblock' ),
			'x-forwarded-for'  => __( 'Reverse proxy or load balancer: X-Forwarded-For (last entry)', 'shapeblock' ),
		);
		?>
		<p><?php esc_html_e( 'Failed logins are counted per visitor address. If the site sits behind Cloudflare, a load balancer or another proxy, every visitor seems to come from the proxy\'s address. Choose the header your proxy puts the visitor\'s real address in. Choose a header only if your proxy really sets it: otherwise visitors can fake it.', 'shapeblock' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::SETTINGS_ACTION ); ?>">
			<?php wp_nonce_field( self::SETTINGS_ACTION ); ?>
			<fieldset>
				<?php foreach ( $labels as $key => $label ) : ?>
					<label style="display:block;margin:4px 0">
						<input type="radio" name="ip_header" value="<?php echo esc_attr( $key ); ?>" <?php checked( $current, $key ); ?>>
						<?php echo esc_html( $label ); ?>
						<code><?php echo esc_html( '' === $observed[ $key ] ? __( 'not sent', 'shapeblock' ) : $observed[ $key ] ); ?></code>
					</label>
				<?php endforeach; ?>
			</fieldset>
			<p class="description"><?php esc_html_e( 'The address after each option is what this page view arrived with. The right option shows your own address.', 'shapeblock' ); ?></p>
			<?php submit_button( __( 'Save', 'shapeblock' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Prints connections: OAuth approvals and tokens.
	 *
	 * @param int    $user_id     Only this user's; 0 for everyone's.
	 * @param string $return_page Page the revoke form comes back to.
	 * @return void
	 */
	private function output_connections( $user_id, $return_page ) {
		$rows = array();

		foreach ( $this->oauth->grants( $user_id ) as $grant ) {
			$rows[] = array(
				'type'      => 'oauth',
				'id'        => $grant['id'],
				'name'      => $grant['name'],
				'how'       => __( 'Logged in (OAuth)', 'shapeblock' ),
				'user_id'   => $grant['user_id'],
				'read_only' => $grant['read_only'],
				'created'   => $grant['created'],
				'last_used' => $grant['last_used'],
				'expires'   => 0,
			);
		}

		foreach ( $this->store->all( 'token', $user_id ) as $token ) {
			$rows[] = array(
				'type'      => 'token',
				'id'        => $token['id'],
				'name'      => $token['name'],
				'how'       => __( 'Access token', 'shapeblock' ),
				'user_id'   => $token['user_id'],
				'read_only' => $token['read_only'],
				'created'   => $token['created'],
				'last_used' => $token['last_used'],
				'expires'   => $token['access_expires'],
			);
		}

		if ( empty( $rows ) ) {
			?>
			<div class="shapeblock-mcp-empty">
				<span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span>
				<strong><?php esc_html_e( 'No application is connected yet.', 'shapeblock' ); ?></strong>
				<p><?php esc_html_e( 'When someone connects an AI application and clicks Allow, it appears here.', 'shapeblock' ); ?></p>
			</div>
			<?php

			return;
		}
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Application', 'shapeblock' ); ?></th>
					<th><?php esc_html_e( 'Connected by', 'shapeblock' ); ?></th>
					<th><?php esc_html_e( 'Access', 'shapeblock' ); ?></th>
					<th><?php esc_html_e( 'Connected', 'shapeblock' ); ?></th>
					<th><?php esc_html_e( 'Last used', 'shapeblock' ); ?></th>
					<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'shapeblock' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$user    = get_user_by( 'id', $row['user_id'] );
					$details = $row['how'];

					if ( $row['expires'] ) {
						/* translators: 1: connection kind, 2: date. */
						$details = sprintf( __( '%1$s, expires %2$s', 'shapeblock' ), $row['how'], $this->format_time( $row['expires'] ) );
					} elseif ( 'token' === $row['type'] ) {
						/* translators: %s: connection kind. */
						$details = sprintf( __( '%s, never expires', 'shapeblock' ), $row['how'] );
					}
					?>
					<tr>
						<td><strong><?php echo esc_html( $row['name'] ); ?></strong><br><span class="description"><?php echo esc_html( $details ); ?></span></td>
						<td><?php echo esc_html( $user ? $user->display_name : __( 'Deleted user', 'shapeblock' ) ); ?></td>
						<td>
							<?php echo esc_html( $row['read_only'] ? __( 'Read only', 'shapeblock' ) : __( 'Read and change', 'shapeblock' ) ); ?>
							<?php
							$may_widen  = $row['read_only'] && get_current_user_id() === $row['user_id'] && $this->tools->has_write_tools();
							$may_narrow = ! $row['read_only'];
							?>
							<?php if ( $may_widen || $may_narrow ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="<?php echo esc_attr( self::ACCESS_ACTION ); ?>">
								<input type="hidden" name="connection_type" value="<?php echo esc_attr( $row['type'] ); ?>">
								<input type="hidden" name="connection_id" value="<?php echo esc_attr( $row['id'] ); ?>">
								<input type="hidden" name="access" value="<?php echo esc_attr( $may_widen ? 'write' : 'read' ); ?>">
								<input type="hidden" name="return_page" value="<?php echo esc_attr( $return_page ); ?>">
								<?php wp_nonce_field( self::ACCESS_ACTION ); ?>
								<button type="submit" class="button-link"><?php echo esc_html( $may_widen ? __( 'Allow changes', 'shapeblock' ) : __( 'Make read only', 'shapeblock' ) ); ?></button>
							</form>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $this->format_time( $row['created'] ) ); ?></td>
						<td><?php echo esc_html( $row['last_used'] ? $this->format_time( $row['last_used'] ) : __( 'Never', 'shapeblock' ) ); ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="<?php echo esc_attr( self::REVOKE_ACTION ); ?>">
								<input type="hidden" name="connection_type" value="<?php echo esc_attr( $row['type'] ); ?>">
								<input type="hidden" name="connection_id" value="<?php echo esc_attr( $row['id'] ); ?>">
								<input type="hidden" name="return_page" value="<?php echo esc_attr( $return_page ); ?>">
								<?php wp_nonce_field( self::REVOKE_ACTION ); ?>
								<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Revoke', 'shapeblock' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Prints a read-only field with a copy button.
	 *
	 * @param string $value Value.
	 * @param string $id    Field ID.
	 * @return void
	 */
	private function output_copy_field( $value, $id ) {
		?>
		<div class="shapeblock-mcp-copy">
			<input type="text" id="<?php echo esc_attr( $id ); ?>" class="large-text code" value="<?php echo esc_attr( $value ); ?>" readonly>
			<button type="button" class="button shapeblock-mcp-copy-button" data-copy-target="<?php echo esc_attr( $id ); ?>" hidden><span class="dashicons dashicons-admin-page" aria-hidden="true"></span><span class="shapeblock-mcp-copy-label"><?php esc_html_e( 'Copy', 'shapeblock' ); ?></span></button>
		</div>
		<?php
	}

	/**
	 * Prints a read-only multi-line value with a copy button.
	 *
	 * @param string $value Value.
	 * @param string $id    Field ID.
	 * @return void
	 */
	private function output_copy_area( $value, $id ) {
		?>
		<div class="shapeblock-mcp-copy">
			<textarea id="<?php echo esc_attr( $id ); ?>" class="large-text code" rows="7" readonly><?php echo esc_textarea( $value ); ?></textarea>
			<button type="button" class="button shapeblock-mcp-copy-button" data-copy-target="<?php echo esc_attr( $id ); ?>" hidden><span class="dashicons dashicons-admin-page" aria-hidden="true"></span><span class="shapeblock-mcp-copy-label"><?php esc_html_e( 'Copy', 'shapeblock' ); ?></span></button>
		</div>
		<?php
	}

	/**
	 * A timestamp in the site's date and time format.
	 *
	 * @param int $timestamp Unix time.
	 * @return string
	 */
	private function format_time( $timestamp ) {
		return $timestamp ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp ) : '';
	}

	/**
	 * Returns to a screen with a notice.
	 *
	 * @param string $page   Page slug.
	 * @param string $notice Notice key.
	 * @return void
	 */
	private function back( $page, $notice ) {
		$base = self::USER_PAGE === $page
			// add_users_page() files the page under Users for those who can edit users, else under Profile.
			? ( current_user_can( 'edit_users' ) ? admin_url( 'users.php' ) : admin_url( 'profile.php' ) )
			: admin_url( 'admin.php' );

		wp_safe_redirect( add_query_arg( array( 'page' => $page, 'sb_mcp_notice' => $notice ), $base ) );
		exit;
	}
}
