<?php
namespace ShapeBlock;

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

class Main {
    public static function instance() {
        static $instance = null;
        if ( null === $instance ) {
            $instance = new self();
        }
        return $instance;
    }

    public function __construct() {
        add_action( 'plugins_loaded', array( $this, 'init' ) );
    }

    public function init() {
        // Initialize the plugin
        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        add_action( 'admin_init', array( $this, 'activation_redirect' ) );
        add_filter( 'plugin_action_links_' . SHAPEBLOCK_PLUGIN_BASE, array( $this, 'plugin_action_links' ) );

        $this->includes();
    }

    /**
     * Transient set on activation: the next admin page opens the Blocks page.
     */
    const REDIRECT_FLAG = 'shapeblock_activation_redirect';

    /**
     * On activation from the Plugins screen, note that the Blocks page should
     * open next. Not from WP-CLI, and not network-wide.
     *
     * @param bool $network_wide Activated for the whole network.
     * @return void
     */
    public static function on_activate( $network_wide = false ) {
        if ( $network_wide || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            return;
        }
        set_transient( self::REDIRECT_FLAG, get_current_user_id(), 60 );
    }

    /**
     * Once, right after activation, take the person who activated ShapeBlock to
     * its Blocks page. Several plugins activated together stay on the Plugins
     * screen, as do AJAX requests and the network admin.
     *
     * @return void
     */
    public function activation_redirect() {
        $user = get_transient( self::REDIRECT_FLAG );
        if ( false === $user ) {
            return;
        }
        if ( wp_doing_ajax() || is_network_admin() || (int) $user !== get_current_user_id() ) {
            return;
        }
        delete_transient( self::REDIRECT_FLAG );

        // A display flag WordPress adds after a bulk activation; nothing is
        // changed by it, so there is no form to verify.
        if ( null !== filter_input( INPUT_GET, 'activate-multi', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        wp_safe_redirect( admin_url( 'admin.php?page=shapeblock-blocks' ) );
        exit;
    }

    public function includes() {
        // Entry-point classes are PSR-4 autoloaded on reference; instantiating
        // each one registers its WordPress hooks.
        Admin\Admin::instance();
        Admin\Api::instance();
        Editor\Block_Editor::instance();
        Editor\Template_Library::instance();
        Extension\ThemeBuilder\Theme_Builder::instance();
        Extension\ThemeBuilder\Page_Template::instance();
        Frontend\Meta_Description::instance();

        // MCP server (ShapeBlock > MCP Server): lets AI clients such as Claude
        // connect with the site URL alone. Off until an administrator turns it on.
        Mcp\Mcp::boot();

        // Procedural files (define functions / run bootstrap code — not autoloadable).
        require_once SHAPEBLOCK_PL_PATH . 'includes/admin/post-types.php';
        require_once SHAPEBLOCK_PL_PATH . 'includes/public/scripts.php';
        require_once SHAPEBLOCK_PL_PATH . 'includes/public/responsive-visibility.php';
        require_once SHAPEBLOCK_PL_PATH . 'includes/public/responsive-spacing.php';
        require_once SHAPEBLOCK_PL_PATH . 'includes/public/term-color.php';
        require_once SHAPEBLOCK_PL_PATH . 'includes/public/blocks/blocks.php';

        // Only with a page cache plugin active: empty its cache when a Theme
        // Builder template changes.
        if ( function_exists( 'wp_cache_clear_cache' ) || function_exists( 'w3tc_flush_all' ) || defined( 'LSCWP_V' ) || function_exists( 'wpfc_clear_all_cache' ) || function_exists( 'WP_Optimize' ) ) {
            require_once SHAPEBLOCK_PL_PATH . 'includes/extension/theme-builder/cache-purge.php';
        }
    }

    /**
     * Page slug => dashboard tab. The parent menu slug doubles as the first
     * submenu (Blocks). Add a row here and a matching React tab to grow the menu.
     * Labels are plain text; they are escaped where they are printed.
     */
    public static function get_admin_pages() {
        $pages = array(
            // The first page shares the menu's own slug: it is the one the ShapeBlock menu item opens.
            'shapeblock'                        => array( 'tab' => 'settings',      'label' => __( 'General', 'shapeblock' ) ),
            'shapeblock-blocks'                 => array( 'tab' => 'blocks',        'label' => __( 'Blocks', 'shapeblock' ) ),
            'shapeblock-theme-builder'          => array( 'tab' => 'theme-builder', 'label' => __( 'Theme Builder', 'shapeblock' ) ),
            'shapeblock-templates'              => array( 'tab' => 'templates',     'label' => __( 'Custom Templates', 'shapeblock' ) ),
        );

        // Add-ons can add their own pages to the dashboard. Each one becomes a
        // submenu item and a tab in the app; the add-on draws the tab's content
        // when the app fires the `shapeblock.admin.tabMounted` JS action.
        // The built-in pages cannot be replaced.
        $reserved = array( 'shapeblock-export-import' );
        foreach ( (array) apply_filters( 'shapeblock_admin_pages', array() ) as $slug => $page ) {
            $slug = sanitize_key( $slug );
            if ( '' === $slug || isset( $pages[ $slug ] ) || in_array( $slug, $reserved, true ) || ! is_array( $page ) || empty( $page['tab'] ) || empty( $page['label'] ) ) {
                continue;
            }
            $pages[ $slug ] = array(
                'tab'          => sanitize_key( $page['tab'] ),
                'label'        => wp_strip_all_tags( (string) $page['label'] ),
                'addon'        => true,
                // A page that lists one group of Theme Builder template types
                // (see Theme_Builder::get_type_group()); the app draws it itself.
                'builderGroup' => isset( $page['builderGroup'] ) ? sanitize_key( (string) $page['builderGroup'] ) : '',
            );
        }

        // Export & Import always comes last, after any add-on pages.
        $pages['shapeblock-export-import'] = array( 'tab' => 'export-import', 'label' => __( 'Export & Import', 'shapeblock' ) );

        // A plain list of what Pro adds; gone once Pro is active.
        if ( '' !== self::get_upgrade_url() ) {
            $pages['shapeblock-pro-features'] = array( 'tab' => 'pro-features', 'label' => __( 'Pro Features', 'shapeblock' ) );
        }

        return $pages;
    }

    /**
     * Pages added by add-ons through the `shapeblock_admin_pages` filter, for
     * the dashboard app: tab key, label and page slug.
     *
     * @return array
     */
    public static function get_addon_pages() {
        $out = array();
        foreach ( self::get_admin_pages() as $slug => $page ) {
            if ( ! empty( $page['addon'] ) ) {
                $out[] = array(
                    'tab'          => $page['tab'],
                    'label'        => $page['label'],
                    'page'         => $slug,
                    'builderGroup' => $page['builderGroup'],
                );
            }
        }
        return $out;
    }

    /**
     * Which ShapeBlock admin page (if any) is currently being viewed.
     *
     * Reads the resolved admin screen instead of $_GET['page'] so page
     * detection needs no nonce: get_current_screen() reflects WordPress's own
     * routing of the request, not an unverified query argument.
     *
     * @return string Page slug, or '' if the current screen is not one of ours.
     */
    public static function get_current_page_slug() {
        if ( ! function_exists( 'get_current_screen' ) ) {
            return '';
        }
        $screen = get_current_screen();
        if ( ! $screen ) {
            return '';
        }
        return isset( self::$page_hooks[ $screen->id ] ) ? self::$page_hooks[ $screen->id ] : '';
    }

    /**
     * Hook suffix => page slug, recorded in add_menu() from the values
     * add_menu_page()/add_submenu_page() actually return.
     *
     * A submenu's suffix is built from the parent's sanitized menu TITLE
     * ("ShapeBlock" => "shapeblock_page_…"), not the parent slug, so it
     * must be recorded rather than rebuilt by hand.
     *
     * @var array<string,string>
     */
    private static $page_hooks = array();

    /**
     * The admin menu icon, carried in the page rather than fetched.
     *
     * As a file URL the icon is downloaded once and then kept by the browser
     * for a week, so a redrawn icon shipped with a plugin update stays unseen
     * until that runs out -- and looks, from the outside, like the new file
     * never arrived. WordPress accepts a data URI here, which travels with the
     * admin page itself: replacing the plugin replaces the icon, with nothing
     * to clear and no second request to make.
     *
     * @return string A data URI, or a Dashicon name if the file cannot be read.
     */
    private static function menu_icon() {
        $file = SHAPEBLOCK_PL_PATH . 'assets/images/icons/plugin-icon-18_18.svg';

        if ( ! is_readable( $file ) ) {
            return 'dashicons-screenoptions';
        }

        // WP_Filesystem rather than file_get_contents(): the same read, through
        // the API WordPress expects a plugin to use for local files.
        global $wp_filesystem;

        if ( ! $wp_filesystem ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        $svg = $wp_filesystem ? $wp_filesystem->get_contents( $file ) : '';

        if ( ! $svg ) {
            return 'dashicons-screenoptions';
        }

        return 'data:image/svg+xml;base64,' . base64_encode( $svg );
    }

    public function add_menu() {
        $hook = add_menu_page(
            'ShapeBlock',
            'ShapeBlock',
            'manage_options',
            'shapeblock',
            array( $this, 'render_menu_page' ),
            self::menu_icon(),
            26
        );
        if ( $hook ) {
            self::$page_hooks[ $hook ] = 'shapeblock';
        }

        foreach ( self::get_admin_pages() as $slug => $page ) {
            $hook = add_submenu_page(
                'shapeblock',
                esc_html(
                    sprintf(
                        /* translators: %s: name of the ShapeBlock admin page. */
                        __( 'ShapeBlock - %s', 'shapeblock' ),
                        $page['label']
                    )
                ),
                esc_html( $page['label'] ),
                'manage_options',
                $slug,
                array( $this, 'render_menu_page' )
            );
            if ( $hook ) {
                self::$page_hooks[ $hook ] = $slug;
            }
        }

        // A plain link after the pages, no page of its own.
        $upgrade_url = self::get_upgrade_url();
        if ( '' !== $upgrade_url ) {
            add_submenu_page(
                'shapeblock',
                esc_html__( 'Upgrade to Pro', 'shapeblock' ),
                esc_html__( 'Upgrade to Pro', 'shapeblock' ),
                'manage_options',
                $upgrade_url
            );
        }
    }

    public function render_menu_page() {
        $pages = self::get_admin_pages();
        $page  = self::get_current_page_slug();
        $tab   = isset( $pages[ $page ] ) ? $pages[ $page ]['tab'] : 'settings';

        echo '<div id="shapeblock-dashboard" data-initial-tab="' . esc_attr( $tab ) . '"></div>';
    }

    /**
     * Where the plain "Upgrade to Pro" links go; empty when Pro is active, so they all disappear.
     *
     * @return string
     */
    public static function get_upgrade_url() {
        return defined( 'SHAPEBLOCK_PRO_VERSION' ) ? '' : 'https://shapekode.com/product/shapeblock/pricing/';
    }

    public function plugin_action_links( $plugin_actions ) {

		$new_actions = array();
		$new_actions['shapeblock_plugin_actions_setting'] = '<a href="' . esc_url( admin_url( 'admin.php?page=shapeblock' ) ) . '">' . esc_html__( 'Settings', 'shapeblock' ) . '</a>';

		$upgrade_url = self::get_upgrade_url();
		if ( '' !== $upgrade_url ) {
			$new_actions['shapeblock_plugin_actions_upgrade'] = '<a href="' . esc_url( $upgrade_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Upgrade to Pro', 'shapeblock' ) . '</a>';
		}

		return array_merge( $new_actions, $plugin_actions );

	}
}

