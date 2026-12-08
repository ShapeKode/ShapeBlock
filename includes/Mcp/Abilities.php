<?php
/**
 * ShapeBlock abilities: what AI clients can do through the MCP server.
 *
 * @package ShapeBlock
 */

namespace ShapeBlock\Mcp;

use ShapeBlock\Admin\Api;
use ShapeBlock\Admin\Blocks;
use ShapeBlock\Extension\ThemeBuilder\Builder_Conditions;
use ShapeBlock\Extension\ThemeBuilder\Page_Template;
use ShapeBlock\Extension\ThemeBuilder\Theme_Builder;
use WP_Block_Type;
use WP_Block_Type_Registry;
use WP_Error;
use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Registers ShapeBlock's abilities with the WordPress Abilities API.
 *
 * Each ability becomes one MCP tool (`shapeblock/list-blocks` is `sb-list-blocks`).
 * The abilities hold the rules: an AI client acts as the WordPress user who
 * connected it, and every ability checks that user's capabilities exactly as
 * the matching ShapeBlock screen does. Block switches, settings and templates
 * belong to manage_options screens, so they need manage_options; building pages
 * and posts needs only the right to edit them.
 *
 * The `readonly` annotation decides what a read-only connection may use.
 */
final class Abilities {

	/**
	 * Ability category.
	 *
	 * @var string
	 */
	const CATEGORY = 'shapeblock';

	/**
	 * Post type of saved templates.
	 *
	 * @var string
	 */
	const SAVED_TEMPLATE_TYPE = 'shapeblock-template';

	/**
	 * Post types save-content may create and change.
	 *
	 * @var string[]
	 */
	const CONTENT_TYPES = array( 'page', 'post' );

	/**
	 * Statuses save-content may set.
	 *
	 * @var string[]
	 */
	const CONTENT_STATUSES = array( 'draft', 'pending', 'publish', 'private' );

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'wp_register_ability' ) || ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Registers the ability category.
	 *
	 * @return void
	 */
	public function register_category() {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Blocks and templates (ShapeBlock)', 'shapeblock' ),
				'description' => __( 'ShapeBlock blocks, settings, saved templates, Theme Builder templates, and pages built with them.', 'shapeblock' ),
			)
		);
	}

	/**
	 * Registers every ability.
	 *
	 * @return void
	 */
	public function register_abilities() {
		$abilities = array(
			'shapeblock/list-blocks'            => $this->list_blocks_args(),
			'shapeblock/get-block'              => $this->get_block_args(),
			'shapeblock/get-settings'           => $this->get_settings_args(),
			'shapeblock/list-content'           => $this->list_content_args(),
			'shapeblock/get-content'            => $this->get_content_args(),
			'shapeblock/list-templates'         => $this->list_templates_args(),
			'shapeblock/list-builder-templates' => $this->list_builder_templates_args(),
			'shapeblock/set-block-status'       => $this->set_block_status_args(),
			'shapeblock/update-settings'        => $this->update_settings_args(),
			'shapeblock/save-content'           => $this->save_content_args(),
			'shapeblock/save-template'          => $this->save_template_args(),
			'shapeblock/save-builder-template'  => $this->save_builder_template_args(),
			'shapeblock/trash-template'         => $this->trash_template_args(),
		);

		// ShapeBlock Pro's site-wide extensions (ShapeBlock > Extensions), while Pro is active.
		if ( $this->has_extensions() ) {
			$abilities['shapeblock/list-extensions']  = $this->list_extensions_args();
			$abilities['shapeblock/update-extension'] = $this->update_extension_args();
		}

		/**
		 * Filters the ShapeBlock abilities before they are registered.
		 *
		 * @param array<string, array<string, mixed>> $abilities Ability name => arguments.
		 */
		$filtered  = apply_filters( 'shapeblock_abilities', $abilities );
		$abilities = is_array( $filtered ) ? $filtered : $abilities;

		foreach ( $abilities as $name => $args ) {
			if ( is_string( $name ) && is_array( $args ) ) {
				wp_register_ability( $name, $args );
			}
		}
	}

	/*
	 * ------------------------------------------------------------------
	 * Ability definitions.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Arguments of list-blocks.
	 *
	 * @return array<string, mixed>
	 */
	private function list_blocks_args() {
		return array(
			'label'               => __( 'List ShapeBlock blocks', 'shapeblock' ),
			'description'         => sprintf(
				/* translators: %s: comma-separated category slugs. */
				__( 'Lists every ShapeBlock block, free and (with ShapeBlock Pro active) Pro: its block name (use it in block markup and with set-block-status), title, description, category, plan (free or pro), whether it is switched on, and the inner blocks it holds. A switched-off block does not show on the site. block_names, when given, are the blocks one switch covers (they are listed once it is on); unavailable says what a block still needs. Categories: %s.', 'shapeblock' ),
				implode( ', ', array_unique( array_merge( array_keys( Blocks::instance()->get_categories() ), array_filter( wp_list_pluck( $this->block_catalog(), 'category' ) ) ) ) )
			),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'category' => array(
						'type'        => 'string',
						'description' => __( 'Only blocks of this category.', 'shapeblock' ),
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'name'         => array( 'type' => 'string' ),
						'title'        => array( 'type' => 'string' ),
						'description'  => array( 'type' => 'string' ),
						'category'     => array( 'type' => 'string' ),
						'plan'         => array( 'type' => 'string' ),
						'enabled'      => array( 'type' => 'boolean' ),
						'inner_blocks' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
				),
			),
			'execute_callback'    => array( $this, 'list_blocks' ),
			'permission_callback' => array( $this, 'can_edit_posts' ),
			'meta'                => $this->read_meta(),
		);
	}

	/**
	 * Arguments of get-block.
	 *
	 * @return array<string, mixed>
	 */
	private function get_block_args() {
		return array(
			'label'               => __( 'Get a block', 'shapeblock' ),
			'description'         => __( 'Returns one ShapeBlock block\'s attributes (name, type and default of each), supports, parent and allowed inner blocks. Read it before writing the block\'s markup: an attribute left out takes its default, and an attribute the block does not have is ignored. Every ShapeBlock block is rendered on the server, so its markup is only the comment with JSON attributes, e.g. <!-- wp:shapeblock/button {"text":"Buy"} /-->.', 'shapeblock' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'name' => array(
						'type'        => 'string',
						'description' => __( 'Block name, such as shapeblock/heading, or just heading.', 'shapeblock' ),
					),
				),
				'required'             => array( 'name' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'name'       => array( 'type' => 'string' ),
					'title'      => array( 'type' => 'string' ),
					'enabled'    => array( 'type' => 'boolean' ),
					'attributes' => array( 'type' => 'object' ),
				),
			),
			'execute_callback'    => array( $this, 'get_block' ),
			'permission_callback' => array( $this, 'can_edit_posts' ),
			'meta'                => $this->read_meta(),
		);
	}

	/**
	 * Arguments of get-settings.
	 *
	 * @return array<string, mixed>
	 */
	private function get_settings_args() {
		return array(
			'label'               => __( 'Get ShapeBlock settings', 'shapeblock' ),
			'description'         => __( 'Returns the global ShapeBlock settings: the colour palette (primary, secondary, tertiary, white, contrast_1, contrast_2, border) and the layout (container_width, apply_to: row, wide or all, and google_fonts).', 'shapeblock' ),
			'category'            => self::CATEGORY,
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'colors' => array( 'type' => 'object' ),
					'layout' => array( 'type' => 'object' ),
				),
			),
			'execute_callback'    => array( $this, 'get_settings' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'meta'                => $this->read_meta(),
		);
	}

	/**
	 * Arguments of list-content.
	 *
	 * @return array<string, mixed>
	 */
	private function list_content_args() {
		return array(
			'label'               => __( 'List pages and posts', 'shapeblock' ),
			'description'         => __( 'Finds pages or posts the connected user may edit, newest change first, with their ID, title, status, link and whether they use ShapeBlock blocks. Use the ID with get-content and save-content. The answer also says what the home page is (front_page): shows "page" with its page_id, or "posts" when the home page lists the latest posts and has no page to edit. Pages carry is_front_page. theme_template, when set, is the theme\'s own front page template, which may show the page content or not: check the link after saving.', 'shapeblock' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_type' => array(
						'type'    => 'string',
						'enum'    => self::CONTENT_TYPES,
						'default' => 'page',
					),
					'search'    => array(
						'type'        => 'string',
						'description' => __( 'Words in the title or content.', 'shapeblock' ),
					),
					'per_page'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
						'default' => 20,
					),
					'page'      => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'items'      => array( 'type' => 'array' ),
					'total'      => array( 'type' => 'integer' ),
					'front_page' => array( 'type' => 'object' ),
				),
			),
			'execute_callback'    => array( $this, 'list_content' ),
			'permission_callback' => array( $this, 'can_edit_posts' ),
			'meta'                => $this->read_meta(),
		);
	}

	/**
	 * Arguments of get-content.
	 *
	 * @return array<string, mixed>
	 */
	private function get_content_args() {
		return array(
			'label'               => __( 'Get content', 'shapeblock' ),
			'description'         => __( 'Returns the title, status and raw block markup of a page, post, saved template or Theme Builder template, by ID. A Theme Builder template also returns its type and display conditions.', 'shapeblock' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'required'             => array( 'id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'id'      => array( 'type' => 'integer' ),
					'title'   => array( 'type' => 'string' ),
					'content' => array( 'type' => 'string' ),
				),
			),
			'execute_callback'    => array( $this, 'get_content' ),
			'permission_callback' => array( $this, 'can_edit_posts' ),
			'meta'                => $this->read_meta(),
		);
	}

	/**
	 * Arguments of list-templates.
	 *
	 * @return array<string, mixed>
	 */
	private function list_templates_args() {
		return array(
			'label'               => __( 'List saved templates', 'shapeblock' ),
			'description'         => __( 'Lists the saved templates: reusable block layouts people insert into pages from the editor. They are not shown on the site by themselves. Read one with get-content.', 'shapeblock' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'status'   => array(
						'type'    => 'string',
						'enum'    => array( 'publish', 'trash' ),
						'default' => 'publish',
					),
					'search'   => array( 'type' => 'string' ),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 50,
					),
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'items' => array( 'type' => 'array' ),
					'total' => array( 'type' => 'integer' ),
				),
			),
			'execute_callback'    => array( $this, 'list_templates' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'meta'                => $this->read_meta(),
		);
	}

	/**
	 * Arguments of list-builder-templates.
	 *
	 * @return array<string, mixed>
	 */
	private function list_builder_templates_args() {
		return array(
			'label'               => __( 'List Theme Builder templates', 'shapeblock' ),
			'description'         => __( 'Lists the Theme Builder templates (headers, footers and custom blocks) with their type and where they are shown. Also returns the template types and the display condition rules save-builder-template accepts. A custom block is shown only through its shortcode [shapeblock_builder id="ID"].', 'shapeblock' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'type'   => array(
						'type'        => 'string',
						'description' => __( 'Only templates of this type, such as header or footer.', 'shapeblock' ),
					),
					'status' => array(
						'type'    => 'string',
						'enum'    => array( 'publish', 'trash' ),
						'default' => 'publish',
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'items' => array( 'type' => 'array' ),
					'types' => array( 'type' => 'array' ),
					'rules' => array( 'type' => 'array' ),
				),
			),
			'execute_callback'    => array( $this, 'list_builder_templates' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'meta'                => $this->read_meta(),
		);
	}

	/**
	 * Arguments of set-block-status.
	 *
	 * @return array<string, mixed>
	 */
	private function set_block_status_args() {
		return array(
			'label'               => __( 'Switch blocks on or off', 'shapeblock' ),
			'description'         => __( 'Switches ShapeBlock blocks on or off for the whole site, as on ShapeBlock > Blocks. A switched-off block is hidden from the editor\'s inserter and is not shown on the site, even where a page already uses it. Switch a block on before using it in content: a switched-off block may not be loaded, and content that uses it is then refused.', 'shapeblock' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'blocks' => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'minItems'    => 1,
						'description' => __( 'Block names from list-blocks, such as shapeblock/slider or slider.', 'shapeblock' ),
					),
					'status' => array(
						'type' => 'string',
						'enum' => array( 'enable', 'disable' ),
					),
				),
				'required'             => array( 'blocks', 'status' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'changed' => array( 'type' => 'array' ),
					'unknown' => array( 'type' => 'array' ),
				),
			),
			'execute_callback'    => array( $this, 'set_block_status' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'meta'                => $this->write_meta( false ),
		);
	}

	/**
	 * Arguments of update-settings.
	 *
	 * @return array<string, mixed>
	 */
	private function update_settings_args() {
		$color_keys = array_keys( Api::get_color_defaults() );
		$colors     = array();

		foreach ( $color_keys as $key ) {
			$colors[ $key ] = array( 'type' => 'string' );
		}

		return array(
			'label'               => __( 'Update ShapeBlock settings', 'shapeblock' ),
			'description'         => __( 'Changes the global ShapeBlock settings. Only the values given change. Colours are #rgb, #rrggbb, #rrggbbaa, rgb() or rgba(). container_width is a CSS length (px, %, rem, em, vw, vh, ch; a bare number is px), or an empty string for the theme\'s width. apply_to says where it applies: row (only the ShapeBlock Row), wide (also the theme\'s wide width) or all (also its content width). google_fonts lets blocks load fonts from Google; ask the user before switching it on.', 'shapeblock' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'colors'          => array(
						'type'                 => 'object',
						'properties'           => $colors,
						'additionalProperties' => false,
					),
					'container_width' => array( 'type' => 'string' ),
					'apply_to'        => array(
						'type' => 'string',
						'enum' => array( 'row', 'wide', 'all' ),
					),
					'google_fonts'    => array( 'type' => 'boolean' ),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'colors' => array( 'type' => 'object' ),
					'layout' => array( 'type' => 'object' ),
				),
			),
			'execute_callback'    => array( $this, 'update_settings' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'meta'                => $this->write_meta( true ),
		);
	}

	/**
	 * Arguments of save-content.
	 *
	 * @return array<string, mixed>
	 */
	private function save_content_args() {
		return array(
			'label'               => __( 'Create or update a page or post', 'shapeblock' ),
			'description'         => __( 'Creates a page or post from block markup, or updates one when id is given (only the fields given change; WordPress keeps a revision). New content is a draft unless status says otherwise; publishing needs the user\'s permission to publish. ShapeBlock block names in the markup must exist (see list-blocks); the answer lists any used block that is switched off, which then does not show until set-block-status switches it on. To build the home page, find it with list-content (front_page); when the home page lists the latest posts, create a page and pass set_as_front_page. A page built from ShapeBlock Rows usually wants page_template full and hide_title.', 'shapeblock' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'id'                => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'ID of the page or post to update. Leave out to create one.', 'shapeblock' ),
					),
					'post_type'         => array(
						'type'        => 'string',
						'enum'        => self::CONTENT_TYPES,
						'default'     => 'page',
						'description' => __( 'Type of new content. Ignored on update.', 'shapeblock' ),
					),
					'title'             => array( 'type' => 'string' ),
					'content'           => array(
						'type'        => 'string',
						'description' => __( 'Block markup.', 'shapeblock' ),
					),
					'excerpt'           => array( 'type' => 'string' ),
					'status'            => array(
						'type' => 'string',
						'enum' => self::CONTENT_STATUSES,
					),
					'page_template'     => array(
						'type'        => 'string',
						'enum'        => array( 'default', 'full', 'canvas' ),
						'description' => __( 'Pages only. full: the site header and footer with the content at full width, best for a page built from ShapeBlock Rows such as a home page. canvas: the content alone, without the header and footer. default: the theme\'s own layout.', 'shapeblock' ),
					),
					'hide_title'        => array(
						'type'        => 'boolean',
						'description' => __( 'Pages only. Hides the page title on the site, as a designed home page usually wants.', 'shapeblock' ),
					),
					'set_as_front_page' => array(
						'type'        => 'boolean',
						'description' => __( 'Pages only: makes this page the site\'s home page (Settings > Reading). The page must be published. Ask the user first when the site already has a different home page.', 'shapeblock' ),
					),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => $this->saved_post_schema(),
			'execute_callback'    => array( $this, 'save_content' ),
			'permission_callback' => array( $this, 'can_edit_posts' ),
			'meta'                => $this->write_meta( true ),
		);
	}

	/**
	 * Arguments of save-template.
	 *
	 * @return array<string, mixed>
	 */
	private function save_template_args() {
		return array(
			'label'               => __( 'Create or update a saved template', 'shapeblock' ),
			'description'         => __( 'Creates a saved template (a reusable block layout people insert from the editor), or updates one when id is given. Only the fields given change.', 'shapeblock' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'id'      => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'title'   => array( 'type' => 'string' ),
					'content' => array(
						'type'        => 'string',
						'description' => __( 'Block markup.', 'shapeblock' ),
					),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => $this->saved_post_schema(),
			'execute_callback'    => array( $this, 'save_template' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'meta'                => $this->write_meta( true ),
		);
	}

	/**
	 * Arguments of save-builder-template.
	 *
	 * @return array<string, mixed>
	 */
	private function save_builder_template_args() {
		return array(
			'label'               => __( 'Create or update a Theme Builder template', 'shapeblock' ),
			'description'         => __( 'Creates a Theme Builder template (a header, footer or custom block) from block markup, or updates one when id is given; only the fields given change. conditions decide where it is shown and take effect at once on the live site: a list of {type: include or exclude, rule, ids}, with the rules from list-builder-templates (ids only for the specific page and post rules). A new template without conditions is shown nowhere, so it can be checked first. Ask the user before showing a header or footer on the live site.', 'shapeblock' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'id'         => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'title'      => array( 'type' => 'string' ),
					'type'       => array(
						'type'        => 'string',
						'description' => __( 'Template type for a new template, such as header, footer or custom_block. Ignored on update.', 'shapeblock' ),
					),
					'content'    => array(
						'type'        => 'string',
						'description' => __( 'Block markup.', 'shapeblock' ),
					),
					'conditions' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'type' => array(
									'type' => 'string',
									'enum' => array( 'include', 'exclude' ),
								),
								'rule' => array( 'type' => 'string' ),
								'ids'  => array(
									'type'  => 'array',
									'items' => array( 'type' => 'integer' ),
								),
							),
							'required'   => array( 'rule' ),
						),
					),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => $this->saved_post_schema(),
			'execute_callback'    => array( $this, 'save_builder_template' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'meta'                => $this->write_meta( true ),
		);
	}

	/**
	 * Arguments of trash-template.
	 *
	 * @return array<string, mixed>
	 */
	private function trash_template_args() {
		return array(
			'label'               => __( 'Move a template to the trash', 'shapeblock' ),
			'description'         => __( 'Moves a saved template or Theme Builder template to the trash. It can be restored from its ShapeBlock screen. A trashed header or footer stops showing at once. Ask the user first.', 'shapeblock' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'required'             => array( 'id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'id'     => array( 'type' => 'integer' ),
					'status' => array( 'type' => 'string' ),
				),
			),
			'execute_callback'    => array( $this, 'trash_template' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'meta'                => $this->write_meta( true ),
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Permission callbacks.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Whether the current user may edit content at all.
	 *
	 * @return bool
	 */
	public function can_edit_posts() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Whether the current user may use the ShapeBlock screens.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/*
	 * ------------------------------------------------------------------
	 * Execute callbacks.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Lists the blocks.
	 *
	 * @param array<string, mixed>|null $input Input.
	 * @return array<int, array<string, mixed>>
	 */
	public function list_blocks( $input = null ) {
		$input    = is_array( $input ) ? $input : array();
		$category = isset( $input['category'] ) ? sanitize_key( $input['category'] ) : '';
		$children = $this->child_blocks();
		$out      = array();

		foreach ( $this->block_catalog() as $id => $block ) {
			if ( '' !== $category && $category !== $block['category'] ) {
				continue;
			}

			$name  = 'shapeblock/' . $id;
			$entry = array(
				'name'         => $name,
				'title'        => $block['title'],
				'description'  => $block['description'],
				'category'     => $block['category'],
				'plan'         => $block['pro'] ? 'pro' : 'free',
				'enabled'      => 'disable' !== $block['status'],
				'inner_blocks' => isset( $children[ $name ] ) ? $children[ $name ] : array(),
			);

			// One switch for several blocks: these are the names to use in markup.
			if ( 'woo-builder' === $id ) {
				$entry['block_names'] = $this->switch_block_names( $id );
			}

			if ( $this->needs_missing( $block['needs'] ) ) {
				/* translators: %s: plugin name. */
				$entry['unavailable'] = sprintf( __( 'Needs %s, which is not active.', 'shapeblock' ), $block['needs'] );
			}

			$out[] = $entry;
		}

		return $out;
	}

	/**
	 * Describes one block.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_block( $input ) {
		$name = $this->block_name( isset( $input['name'] ) ? (string) $input['name'] : '' );
		$type = WP_Block_Type_Registry::get_instance()->get_registered( $name );

		$catalog = $this->block_catalog();
		$id      = 0 === strpos( $name, 'shapeblock/' ) ? $this->switch_id( $name ) : '';

		if ( ! $type instanceof WP_Block_Type || '' === $id ) {
			if ( isset( $catalog[ $id ] ) && $this->needs_missing( $catalog[ $id ]['needs'] ) ) {
				/* translators: %s: plugin name. */
				return new WP_Error( 'shapeblock_block_unavailable', sprintf( __( 'This block needs %s, which is not active on this site.', 'shapeblock' ), $catalog[ $id ]['needs'] ) );
			}

			if ( isset( $catalog[ $id ] ) && 'disable' === $catalog[ $id ]['status'] ) {
				return new WP_Error( 'shapeblock_block_off', __( 'This block is switched off. Switch it on with set-block-status, then read it again.', 'shapeblock' ) );
			}

			return new WP_Error( 'shapeblock_unknown_block', __( 'There is no ShapeBlock block with this name. list-blocks lists them.', 'shapeblock' ) );
		}

		$children = $this->child_blocks();

		return array(
			'name'           => $name,
			'title'          => (string) $type->title,
			'description'    => (string) $type->description,
			// Inner blocks have no switch (and no plan) of their own: their parent's applies.
			'plan'           => isset( $catalog[ $id ] ) ? ( $catalog[ $id ]['pro'] ? 'pro' : 'free' ) : '',
			'enabled'        => ! isset( $catalog[ $id ] ) || 'disable' !== $catalog[ $id ]['status'],
			'parent'         => is_array( $type->parent ) ? array_values( $type->parent ) : array(),
			'ancestor'       => is_array( $type->ancestor ) ? array_values( $type->ancestor ) : array(),
			'inner_blocks'   => isset( $children[ $name ] ) ? $children[ $name ] : array(),
			'allowed_blocks' => isset( $type->allowed_blocks ) && is_array( $type->allowed_blocks ) ? array_values( $type->allowed_blocks ) : array(),
			'supports'       => empty( $type->supports ) ? (object) array() : $type->supports,
			'attributes'     => empty( $type->attributes ) ? (object) array() : $type->attributes,
		);
	}

	/**
	 * Returns the settings.
	 *
	 * @return array<string, mixed>
	 */
	public function get_settings() {
		return array(
			'colors' => Api::get_saved_colors(),
			'layout' => $this->layout_for_output( Api::get_saved_layout() ),
		);
	}

	/**
	 * Lists pages or posts the user may edit.
	 *
	 * @param array<string, mixed>|null $input Input.
	 * @return array<string, mixed>
	 */
	public function list_content( $input = null ) {
		$input     = is_array( $input ) ? $input : array();
		$post_type = isset( $input['post_type'] ) && in_array( $input['post_type'], self::CONTENT_TYPES, true ) ? $input['post_type'] : 'page';
		$args      = array(
			'post_type'      => $post_type,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => isset( $input['per_page'] ) ? max( 1, min( 50, (int) $input['per_page'] ) ) : 20,
			'paged'          => isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);

		// Someone who may not edit others' content sees only their own.
		$type_object = get_post_type_object( $post_type );

		if ( $type_object && ! current_user_can( $type_object->cap->edit_others_posts ) ) {
			$args['author'] = get_current_user_id();
		}

		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( (string) $input['search'] );
		}

		$query = new WP_Query( $args );
		$items = array();
		$front = $this->front_page_info();

		foreach ( $query->posts as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}

			$item = array(
				'id'              => (int) $post->ID,
				'title'           => get_the_title( $post ),
				'status'          => $post->post_status,
				'modified'        => $post->post_modified,
				'link'            => (string) get_permalink( $post ),
				'uses_shapeblock' => false !== strpos( (string) $post->post_content, '<!-- wp:shapeblock/' ),
			);

			if ( 'page' === $post->post_type ) {
				$item['is_front_page'] = $front['page_id'] === (int) $post->ID;
				$item['is_posts_page'] = $front['posts_page_id'] === (int) $post->ID;
			}

			$items[] = $item;
		}

		return array(
			'items'      => $items,
			'total'      => (int) $query->found_posts,
			'front_page' => $front,
		);
	}

	/**
	 * Returns one post's content.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_content( $input ) {
		$post = get_post( isset( $input['id'] ) ? (int) $input['id'] : 0 );

		if ( ! $post instanceof WP_Post || ! $this->is_supported_type( $post->post_type ) ) {
			return new WP_Error( 'shapeblock_not_found', __( 'No page, post or ShapeBlock template has this ID.', 'shapeblock' ) );
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) || ( $this->is_template_type( $post->post_type ) && ! $this->can_manage() ) ) {
			return new WP_Error( 'shapeblock_forbidden', __( 'The connected user may not edit this content.', 'shapeblock' ) );
		}

		$out = $this->post_summary( $post );

		$out['content'] = (string) $post->post_content;
		$out['excerpt'] = (string) $post->post_excerpt;

		return $out;
	}

	/**
	 * Lists saved templates.
	 *
	 * @param array<string, mixed>|null $input Input.
	 * @return array<string, mixed>
	 */
	public function list_templates( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$args  = array(
			'post_type'      => self::SAVED_TEMPLATE_TYPE,
			'post_status'    => isset( $input['status'] ) && 'trash' === $input['status'] ? 'trash' : 'publish',
			'posts_per_page' => isset( $input['per_page'] ) ? max( 1, min( 100, (int) $input['per_page'] ) ) : 50,
			'paged'          => isset( $input['page'] ) ? max( 1, (int) $input['page'] ) : 1,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( (string) $input['search'] );
		}

		$query = new WP_Query( $args );

		return array(
			'items' => array_map( array( $this, 'post_summary' ), $query->posts ),
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * Lists Theme Builder templates, with the types and rules they may use.
	 *
	 * @param array<string, mixed>|null $input Input.
	 * @return array<string, mixed>
	 */
	public function list_builder_templates( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$type  = isset( $input['type'] ) ? sanitize_key( (string) $input['type'] ) : '';
		$posts = get_posts(
			array(
				'post_type'      => Theme_Builder::POST_TYPE,
				'post_status'    => isset( $input['status'] ) && 'trash' === $input['status'] ? 'trash' : 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		$items = array();

		if ( $posts ) {
			update_meta_cache( 'post', wp_list_pluck( $posts, 'ID' ) );
		}

		foreach ( $posts as $post ) {
			$summary = $this->post_summary( $post );

			if ( '' === $type || $type === $summary['template_type'] ) {
				$items[] = $summary;
			}
		}

		$types = array();

		foreach ( Theme_Builder::get_template_types() as $slug => $config ) {
			if ( ! empty( $config['enabled'] ) ) {
				$types[] = array(
					'type'      => (string) $slug,
					'label'     => wp_strip_all_tags( (string) $config['label'] ),
					'shortcode' => ! empty( $config['shortcode'] ),
				);
			}
		}

		$rules = array();

		foreach ( Builder_Conditions::get_rules_flat() as $slug => $rule ) {
			$rules[] = array(
				'rule'        => (string) $slug,
				'label'       => wp_strip_all_tags( (string) $rule['label'] ),
				'needs_ids'   => ! empty( $rule['needsObject'] ),
				'object_type' => isset( $rule['objectType'] ) ? (string) $rule['objectType'] : '',
			);
		}

		return array(
			'items' => $items,
			'types' => $types,
			'rules' => $rules,
		);
	}

	/**
	 * Switches blocks on or off.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function set_block_status( $input ) {
		$status   = isset( $input['status'] ) && 'disable' === $input['status'] ? 'disable' : 'enable';
		$known    = $this->block_catalog();
		$changed  = array();
		$unknown  = array();
		$notes    = array();
		$requests = isset( $input['blocks'] ) && is_array( $input['blocks'] ) ? $input['blocks'] : array();

		foreach ( $requests as $requested ) {
			$name = $this->block_name( (string) $requested );
			$id   = 0 === strpos( $name, 'shapeblock/' ) ? $this->switch_id( $name ) : '';

			if ( '' === $id || ! isset( $known[ $id ] ) ) {
				$unknown[] = (string) $requested;
				continue;
			}

			update_option( 'shapeblock_block_' . $id, $status, false );
			$changed[] = 'shapeblock/' . $id;

			if ( 'enable' === $status && $this->needs_missing( $known[ $id ]['needs'] ) ) {
				/* translators: 1: block name, 2: plugin name. */
				$notes[] = sprintf( __( '%1$s is on, but it shows nothing until %2$s is active.', 'shapeblock' ), 'shapeblock/' . $id, $known[ $id ]['needs'] );
			}
		}

		if ( empty( $changed ) ) {
			return new WP_Error( 'shapeblock_unknown_block', __( 'None of these is a ShapeBlock block that can be switched. list-blocks lists them.', 'shapeblock' ) );
		}

		$out = array(
			'status'  => $status,
			'changed' => array_values( array_unique( $changed ) ),
			'unknown' => $unknown,
		);

		if ( $notes ) {
			$out['notes'] = $notes;
		}

		return $out;
	}

	/**
	 * Changes settings.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		$api   = Api::instance();

		if ( isset( $input['colors'] ) && is_array( $input['colors'] ) ) {
			$colors  = Api::get_saved_colors();
			$invalid = array();

			foreach ( $input['colors'] as $key => $value ) {
				if ( ! array_key_exists( $key, Api::get_color_defaults() ) ) {
					continue;
				}

				$clean = $api->sanitize_color( $value );

				if ( '' === $clean ) {
					$invalid[] = (string) $key;
					continue;
				}

				$colors[ $key ] = $clean;
			}

			if ( ! empty( $invalid ) ) {
				/* translators: %s: comma-separated colour keys. */
				return new WP_Error( 'shapeblock_invalid_color', sprintf( __( 'Not a valid colour: %s. Nothing was saved.', 'shapeblock' ), implode( ', ', $invalid ) ) );
			}

			update_option( 'shapeblock_colors', $colors );
		}

		$layout_keys = array( 'container_width', 'apply_to', 'google_fonts' );

		if ( array_intersect( $layout_keys, array_keys( $input ) ) ) {
			$layout = Api::get_saved_layout();

			if ( array_key_exists( 'container_width', $input ) ) {
				$width = $api->sanitize_css_length( $input['container_width'] );

				if ( '' === $width && '' !== trim( (string) $input['container_width'] ) ) {
					return new WP_Error( 'shapeblock_invalid_width', __( 'container_width must be a positive CSS length such as 1200px or 90%, or an empty string. Nothing was saved.', 'shapeblock' ) );
				}

				$layout['container_width'] = $width;
			}

			if ( isset( $input['apply_to'] ) ) {
				$layout['apply_to'] = Api::sanitize_apply_to( $input['apply_to'] );
			}

			if ( isset( $input['google_fonts'] ) ) {
				$layout['google_fonts'] = $input['google_fonts'] ? 1 : 0;

				// Switching the connection off must also drop the cached catalogue, as the screen does.
				if ( ! $layout['google_fonts'] ) {
					delete_transient( 'shapeblock_menu_google_fonts' );
				}
			}

			update_option(
				'shapeblock_layout',
				array(
					'container_width' => (string) $layout['container_width'],
					'apply_to'        => Api::sanitize_apply_to( $layout['apply_to'] ),
					'google_fonts'    => empty( $layout['google_fonts'] ) ? 0 : 1,
				)
			);
		}

		return $this->get_settings();
	}

	/**
	 * Creates or updates a page or post.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function save_content( $input ) {
		$input = is_array( $input ) ? $input : array();
		$id    = isset( $input['id'] ) ? (int) $input['id'] : 0;

		if ( $id ) {
			$post = get_post( $id );

			if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, self::CONTENT_TYPES, true ) ) {
				return new WP_Error( 'shapeblock_not_found', __( 'No page or post has this ID. Templates are saved with save-template and save-builder-template.', 'shapeblock' ) );
			}

			if ( ! current_user_can( 'edit_post', $id ) ) {
				return new WP_Error( 'shapeblock_forbidden', __( 'The connected user may not edit this page or post.', 'shapeblock' ) );
			}

			$post_type = $post->post_type;
		} else {
			$post_type   = isset( $input['post_type'] ) && in_array( $input['post_type'], self::CONTENT_TYPES, true ) ? $input['post_type'] : 'page';
			$type_object = get_post_type_object( $post_type );

			if ( ! $type_object || ! current_user_can( $type_object->cap->create_posts ) ) {
				return new WP_Error( 'shapeblock_forbidden', __( 'The connected user may not create content of this type.', 'shapeblock' ) );
			}

			if ( ! isset( $input['title'] ) || '' === trim( (string) $input['title'] ) ) {
				return new WP_Error( 'shapeblock_missing_title', __( 'A new page or post needs a title.', 'shapeblock' ) );
			}
		}

		$status = isset( $input['status'] ) && in_array( $input['status'], self::CONTENT_STATUSES, true ) ? $input['status'] : ( $id ? '' : 'draft' );

		if ( in_array( $status, array( 'publish', 'private' ), true ) ) {
			$type_object = get_post_type_object( $post_type );

			if ( ! $type_object || ! current_user_can( $type_object->cap->publish_posts ) ) {
				return new WP_Error( 'shapeblock_forbidden', __( 'The connected user may not publish. Save it as a draft or pending review instead.', 'shapeblock' ) );
			}
		}

		$page_options = array_intersect( array( 'page_template', 'hide_title', 'set_as_front_page' ), array_keys( $input ) );

		if ( $page_options && 'page' !== $post_type ) {
			/* translators: %s: comma-separated field names. */
			return new WP_Error( 'shapeblock_page_only', sprintf( __( 'Only a page takes %s. Nothing was saved.', 'shapeblock' ), implode( ', ', $page_options ) ) );
		}

		$front = ! empty( $input['set_as_front_page'] );

		if ( $front ) {
			// The same right as Settings > Reading.
			if ( ! $this->can_manage() ) {
				return new WP_Error( 'shapeblock_forbidden', __( 'The connected user may not change the home page. Nothing was saved.', 'shapeblock' ) );
			}

			$final = '' !== $status ? $status : ( $id ? get_post_status( $id ) : 'draft' );

			if ( 'publish' !== $final ) {
				return new WP_Error( 'shapeblock_front_page_unpublished', __( 'Only a published page can be the home page: save it with status publish (ask the user first). Nothing was saved.', 'shapeblock' ) );
			}
		}

		$template = null;

		if ( isset( $input['page_template'] ) ) {
			$slugs    = Page_Template::slugs();
			$template = 'default' === $input['page_template'] ? '' : ( isset( $slugs[ $input['page_template'] ] ) ? $slugs[ $input['page_template'] ] : '' );

			if ( 'default' !== $input['page_template'] && '' === $template ) {
				return new WP_Error( 'shapeblock_template_unavailable', __( 'The active theme cannot use this ShapeBlock layout (a block theme needs WordPress 6.7 or newer). Nothing was saved.', 'shapeblock' ) );
			}
		}

		$check = $this->check_markup( $input );

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$data = array( 'post_type' => $post_type );

		if ( $id ) {
			$data['ID'] = $id;
		}

		if ( '' !== $status ) {
			$data['post_status'] = $status;
		}

		if ( null !== $template ) {
			$data['page_template'] = $template;
		}

		foreach ( array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
		) as $field => $column ) {
			if ( isset( $input[ $field ] ) ) {
				$data[ $column ] = 'title' === $field ? sanitize_text_field( (string) $input[ $field ] ) : (string) $input[ $field ];
			}
		}

		// wp_insert_post() runs the usual content filters, kses included for users without unfiltered_html.
		$saved = $id ? wp_update_post( wp_slash( $data ), true ) : wp_insert_post( wp_slash( $data ), true );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$saved = (int) $saved;

		if ( isset( $input['hide_title'] ) ) {
			if ( $input['hide_title'] ) {
				update_post_meta( $saved, Page_Template::title_meta(), 1 );
			} else {
				delete_post_meta( $saved, Page_Template::title_meta() );
			}
		}

		if ( $front ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $saved );

			// One page cannot be both the home page and the posts page.
			if ( (int) get_option( 'page_for_posts' ) === $saved ) {
				update_option( 'page_for_posts', 0 );
			}
		}

		return $this->saved_answer( $saved, $check );
	}

	/**
	 * Creates or updates a saved template.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function save_template( $input ) {
		$input = is_array( $input ) ? $input : array();
		$id    = isset( $input['id'] ) ? (int) $input['id'] : 0;
		$found = $this->template_for_save( $id, self::SAVED_TEMPLATE_TYPE, $input );

		if ( is_wp_error( $found ) ) {
			return $found;
		}

		$check = $this->check_markup( $input );

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$saved = $this->write_template( $id, self::SAVED_TEMPLATE_TYPE, $input );

		return is_wp_error( $saved ) ? $saved : $this->saved_answer( $saved, $check );
	}

	/**
	 * Creates or updates a Theme Builder template.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function save_builder_template( $input ) {
		$input = is_array( $input ) ? $input : array();
		$id    = isset( $input['id'] ) ? (int) $input['id'] : 0;
		$found = $this->template_for_save( $id, Theme_Builder::POST_TYPE, $input );

		if ( is_wp_error( $found ) ) {
			return $found;
		}

		$type = isset( $input['type'] ) ? sanitize_key( (string) $input['type'] ) : '';

		if ( ! $id && ! Theme_Builder::is_valid_type( $type ) ) {
			return new WP_Error( 'shapeblock_invalid_type', __( 'Give a valid template type. list-builder-templates lists them.', 'shapeblock' ) );
		}

		$conditions = null;

		if ( isset( $input['conditions'] ) ) {
			$conditions = Builder_Conditions::sanitize( $input['conditions'] );
			$rules      = Builder_Conditions::get_rules_flat();

			// sanitize() keeps a specific page or post rule that has no ids key at
			// all; such a rule matches nothing, so it is refused like an empty one.
			$without_ids = array_filter(
				$conditions,
				static function ( $row ) use ( $rules ) {
					return ! empty( $rules[ $row['rule'] ]['needsObject'] ) && empty( $row['ids'] );
				}
			);

			if ( ! empty( $without_ids ) || count( $conditions ) !== count( (array) $input['conditions'] ) ) {
				return new WP_Error( 'shapeblock_invalid_conditions', __( 'Some conditions are not valid: an unknown rule, or a specific page or post rule without ids. list-builder-templates lists the rules. Nothing was saved.', 'shapeblock' ) );
			}
		}

		$check = $this->check_markup( $input );

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$saved = $this->write_template( $id, Theme_Builder::POST_TYPE, $input );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		if ( ! $id ) {
			update_post_meta( $saved, Theme_Builder::META_TYPE, $type );
			// Shown nowhere until conditions say otherwise.
			update_post_meta( $saved, Theme_Builder::META_CONDITIONS, null === $conditions ? array() : $conditions );
		} elseif ( null !== $conditions ) {
			update_post_meta( $saved, Theme_Builder::META_CONDITIONS, $conditions );
		}

		return $this->saved_answer( $saved, $check );
	}

	/**
	 * Moves a template to the trash.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function trash_template( $input ) {
		$post = get_post( isset( $input['id'] ) ? (int) $input['id'] : 0 );

		if ( ! $post instanceof WP_Post || ! $this->is_template_type( $post->post_type ) ) {
			return new WP_Error( 'shapeblock_not_found', __( 'No ShapeBlock template has this ID.', 'shapeblock' ) );
		}

		if ( ! current_user_can( 'delete_post', $post->ID ) ) {
			return new WP_Error( 'shapeblock_forbidden', __( 'The connected user may not delete this template.', 'shapeblock' ) );
		}

		if ( 'trash' !== $post->post_status && ! wp_trash_post( $post->ID ) ) {
			return new WP_Error( 'shapeblock_not_trashed', __( 'The template could not be moved to the trash.', 'shapeblock' ) );
		}

		return array(
			'id'     => (int) $post->ID,
			'status' => 'trash',
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Checks a template exists and may be changed, or that a new one has a title.
	 *
	 * @param int                  $id        Template ID, or 0 for a new one.
	 * @param string               $post_type Its post type.
	 * @param array<string, mixed> $input     Input.
	 * @return true|WP_Error
	 */
	private function template_for_save( $id, $post_type, array $input ) {
		if ( $id ) {
			$post = get_post( $id );

			if ( ! $post instanceof WP_Post || $post_type !== $post->post_type ) {
				return new WP_Error( 'shapeblock_not_found', __( 'No template of this kind has this ID.', 'shapeblock' ) );
			}

			return current_user_can( 'edit_post', $id ) ? true : new WP_Error( 'shapeblock_forbidden', __( 'The connected user may not edit this template.', 'shapeblock' ) );
		}

		$type_object = get_post_type_object( $post_type );

		if ( ! $type_object || ! current_user_can( $type_object->cap->create_posts ) ) {
			return new WP_Error( 'shapeblock_forbidden', __( 'The connected user may not create templates.', 'shapeblock' ) );
		}

		if ( ! isset( $input['title'] ) || '' === trim( (string) $input['title'] ) ) {
			return new WP_Error( 'shapeblock_missing_title', __( 'A new template needs a title.', 'shapeblock' ) );
		}

		return true;
	}

	/**
	 * Writes a template's title and content.
	 *
	 * Templates are always published, as the ShapeBlock screens keep them:
	 * whether one shows on the site is up to its conditions, not its status.
	 *
	 * @param int                  $id        Template ID, or 0 for a new one.
	 * @param string               $post_type Its post type.
	 * @param array<string, mixed> $input     Input.
	 * @return int|WP_Error Template ID.
	 */
	private function write_template( $id, $post_type, array $input ) {
		$data = array(
			'post_type'   => $post_type,
			'post_status' => 'publish',
		);

		if ( $id ) {
			$data['ID'] = $id;
			unset( $data['post_status'] );
		} else {
			$data['post_content'] = '';
		}

		if ( isset( $input['title'] ) ) {
			$data['post_title'] = sanitize_text_field( (string) $input['title'] );
		}

		if ( isset( $input['content'] ) ) {
			$data['post_content'] = (string) $input['content'];
		}

		$saved = $id ? wp_update_post( wp_slash( $data ), true ) : wp_insert_post( wp_slash( $data ), true );

		return is_wp_error( $saved ) ? $saved : (int) $saved;
	}

	/**
	 * Checks the ShapeBlock block names in the given markup.
	 *
	 * An unknown name renders nothing, which is almost always a typo, so it is
	 * refused. A switched-off block is allowed but reported back.
	 *
	 * @param array<string, mixed> $input Input; only `content` is read.
	 * @return array{disabled_blocks: string[]}|WP_Error
	 */
	private function check_markup( array $input ) {
		$result = array( 'disabled_blocks' => array() );

		if ( ! isset( $input['content'] ) || '' === (string) $input['content'] ) {
			return $result;
		}

		$names    = $this->block_names_in( parse_blocks( (string) $input['content'] ) );
		$registry = WP_Block_Type_Registry::get_instance();
		$catalog  = $this->block_catalog();
		$unknown  = array();
		$off      = array();
		$missing  = array();

		foreach ( array_unique( $names ) as $name ) {
			if ( 0 !== strpos( $name, 'shapeblock/' ) ) {
				continue;
			}

			$id    = $this->switch_id( $name );
			$block = isset( $catalog[ $id ] ) ? $catalog[ $id ] : null;

			if ( $block && $this->needs_missing( $block['needs'] ) ) {
				$missing[] = $name;
				continue;
			}

			if ( ! $registry->is_registered( $name ) ) {
				// A block whose switch is off is not always loaded: say so rather than "does not exist".
				if ( $block && 'disable' === $block['status'] ) {
					$off[] = $name;
				} else {
					$unknown[] = $name;
				}
				continue;
			}

			if ( $block && 'disable' === $block['status'] ) {
				$result['disabled_blocks'][] = $name;
			}
		}

		if ( ! empty( $unknown ) ) {
			/* translators: %s: comma-separated block names. */
			return new WP_Error( 'shapeblock_unknown_block', sprintf( __( 'These blocks do not exist: %s. list-blocks lists the ShapeBlock blocks. Nothing was saved.', 'shapeblock' ), implode( ', ', $unknown ) ) );
		}

		if ( ! empty( $missing ) ) {
			/* translators: %s: comma-separated block names. */
			return new WP_Error( 'shapeblock_block_unavailable', sprintf( __( 'These blocks need WooCommerce, which is not active: %s. Nothing was saved.', 'shapeblock' ), implode( ', ', $missing ) ) );
		}

		if ( ! empty( $off ) ) {
			/* translators: %s: comma-separated block names. */
			return new WP_Error( 'shapeblock_block_off', sprintf( __( 'These blocks are switched off: %s. Switch them on with set-block-status, then save again. Nothing was saved.', 'shapeblock' ), implode( ', ', $off ) ) );
		}

		return $result;
	}

	/**
	 * Every block name in a parsed block tree.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return string[]
	 */
	private function block_names_in( array $blocks ) {
		$names = array();

		foreach ( $blocks as $block ) {
			if ( ! empty( $block['blockName'] ) ) {
				$names[] = (string) $block['blockName'];
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$names = array_merge( $names, $this->block_names_in( $block['innerBlocks'] ) );
			}
		}

		return $names;
	}

	/**
	 * The answer of a save.
	 *
	 * @param int                               $id    Saved post ID.
	 * @param array{disabled_blocks: string[]} $check Result of check_markup().
	 * @return array<string, mixed>
	 */
	private function saved_answer( $id, array $check ) {
		$out = $this->post_summary( get_post( $id ) );

		$out['disabled_blocks'] = $check['disabled_blocks'];

		return $out;
	}

	/**
	 * The fields every answer gives about a post.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private function post_summary( WP_Post $post ) {
		$out = array(
			'id'        => (int) $post->ID,
			'title'     => $post->post_title,
			'post_type' => $post->post_type,
			'status'    => $post->post_status,
			'modified'  => $post->post_modified,
			'edit_link' => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
		);

		if ( in_array( $post->post_type, self::CONTENT_TYPES, true ) ) {
			$out['link'] = (string) get_permalink( $post );
		}

		if ( 'page' === $post->post_type ) {
			$front                = $this->front_page_info();
			$out['is_front_page'] = $front['page_id'] === (int) $post->ID;
			$out['is_posts_page'] = $front['posts_page_id'] === (int) $post->ID;
			$out['page_template'] = $this->page_layout( $post->ID );
		}

		if ( Theme_Builder::POST_TYPE === $post->post_type ) {
			$conditions           = Theme_Builder::get_post_conditions( $post->ID );
			$out['template_type'] = Theme_Builder::get_post_type_slug( $post->ID );
			$out['conditions']    = $conditions;
			$out['shown']         = wp_strip_all_tags( (string) Builder_Conditions::summarize( $conditions ) );
		}

		return $out;
	}

	/*
	 * ------------------------------------------------------------------
	 * ShapeBlock Pro extensions.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Whether ShapeBlock Pro's extension settings are there to read and change.
	 *
	 * @return bool
	 */
	private function has_extensions() {
		return function_exists( 'shapeblock_pro_get_extensions' ) && function_exists( 'shapeblock_pro_sanitize_extensions' ) && function_exists( 'shapeblock_pro_extensions_defaults' );
	}

	/**
	 * The extensions the tools offer, with what each does. Custom Code is left
	 * out: it runs code on every page, which is the site owner's to write.
	 *
	 * @return array<string, array{title: string, description: string}>
	 */
	private function extension_labels() {
		return array(
			'display_conditions' => array(
				'title'       => __( 'Display Conditions', 'shapeblock' ),
				'description' => __( 'Show or hide any block by login, user role, date, time, page address or device.', 'shapeblock' ),
			),
			'motion_effects'     => array(
				'title'       => __( 'Motion Effects', 'shapeblock' ),
				'description' => __( 'Entrance animations, scrolling effects, mouse effects and sticky, for any block.', 'shapeblock' ),
			),
			'copy_style'         => array(
				'title'       => __( 'Copy Style', 'shapeblock' ),
				'description' => __( 'Copy the look of one block and paste it on others, in the editor.', 'shapeblock' ),
			),
			'parallax'           => array(
				'title'       => __( 'Parallax Background', 'shapeblock' ),
				'description' => __( 'An image behind a Row that moves slower than the page as it scrolls.', 'shapeblock' ),
			),
			'scroll_top'         => array(
				'title'       => __( 'Scroll to Top', 'shapeblock' ),
				'description' => __( 'A button that takes visitors back to the top.', 'shapeblock' ),
			),
			'preloader'          => array(
				'title'       => __( 'Preloader', 'shapeblock' ),
				'description' => __( 'A loading screen shown while a page loads.', 'shapeblock' ),
			),
			'smooth_scroll'      => array(
				'title'       => __( 'Smooth Scrolling', 'shapeblock' ),
				'description' => __( 'Mouse wheel scrolling that glides, and a styled scrollbar.', 'shapeblock' ),
			),
			'custom_cursor'      => array(
				'title'       => __( 'Custom Cursor', 'shapeblock' ),
				'description' => __( 'A dot and a ring that follow the mouse and grow over links and buttons.', 'shapeblock' ),
			),
		);
	}

	/**
	 * Arguments of list-extensions.
	 *
	 * @return array<string, mixed>
	 */
	private function list_extensions_args() {
		return array(
			'label'               => __( 'List ShapeBlock Pro extensions', 'shapeblock' ),
			'description'         => __( 'Lists the ShapeBlock Pro extensions (ShapeBlock > Extensions): what each does, whether it is on, and its settings with their current values. Change them with update-extension.', 'shapeblock' ),
			'category'            => self::CATEGORY,
			'output_schema'       => array(
				'type'  => 'array',
				'items' => array( 'type' => 'object' ),
			),
			'execute_callback'    => array( $this, 'list_extensions' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'meta'                => $this->read_meta(),
		);
	}

	/**
	 * Arguments of update-extension.
	 *
	 * @return array<string, mixed>
	 */
	private function update_extension_args() {
		return array(
			'label'               => __( 'Update a ShapeBlock Pro extension', 'shapeblock' ),
			'description'         => __( 'Switches one ShapeBlock Pro extension on or off for the whole site, and changes its settings. Only the values given change; the setting names are the ones list-extensions returns. pages limits scroll_top and preloader to those page IDs (empty means every page). Colours are #rrggbb or rgba(). A value outside what the extension accepts is not kept: the answer lists it under not_kept.', 'shapeblock' ),
			'category'            => self::CATEGORY,
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'extension' => array(
						'type' => 'string',
						'enum' => array_keys( $this->extension_labels() ),
					),
					'enabled'   => array( 'type' => 'boolean' ),
					'settings'  => array(
						'type'        => 'object',
						'description' => __( 'Setting name => value, from list-extensions.', 'shapeblock' ),
					),
				),
				'required'             => array( 'extension' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => array( $this, 'update_extension' ),
			'permission_callback' => array( $this, 'can_manage' ),
			'meta'                => $this->write_meta( false ),
		);
	}

	/**
	 * Lists the extensions.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function list_extensions() {
		$saved = shapeblock_pro_get_extensions();
		$out   = array();

		foreach ( array_keys( $this->extension_labels() ) as $group ) {
			$out[] = $this->extension_entry( $group, isset( $saved[ $group ] ) && is_array( $saved[ $group ] ) ? $saved[ $group ] : array() );
		}

		return $out;
	}

	/**
	 * Changes one extension.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_extension( $input ) {
		$input  = is_array( $input ) ? $input : array();
		$group  = isset( $input['extension'] ) ? sanitize_key( (string) $input['extension'] ) : '';
		$labels = $this->extension_labels();

		if ( ! isset( $labels[ $group ] ) ) {
			return new WP_Error( 'shapeblock_unknown_extension', __( 'There is no such extension. list-extensions lists them.', 'shapeblock' ) );
		}

		$all     = shapeblock_pro_get_extensions();
		$current = isset( $all[ $group ] ) && is_array( $all[ $group ] ) ? $all[ $group ] : array();
		$given   = isset( $input['settings'] ) && is_array( $input['settings'] ) ? $input['settings'] : array();
		$unknown = array();

		foreach ( $given as $key => $value ) {
			if ( 'enabled' === $key || ! array_key_exists( $key, $current ) ) {
				$unknown[] = (string) $key;
				continue;
			}

			$current[ $key ] = $value;
		}

		if ( $unknown ) {
			/* translators: 1: comma-separated setting names, 2: comma-separated allowed names. */
			return new WP_Error( 'shapeblock_unknown_setting', sprintf( __( 'Not a setting of this extension: %1$s. Its settings: %2$s. Use enabled, not a setting, to switch it. Nothing was saved.', 'shapeblock' ), implode( ', ', $unknown ), implode( ', ', array_diff( array_keys( $current ), array( 'enabled' ) ) ) ) );
		}

		if ( array_key_exists( 'enabled', $input ) ) {
			$current['enabled'] = $input['enabled'] ? 1 : 0;
		}

		$all[ $group ] = $current;
		$clean         = shapeblock_pro_sanitize_extensions( $all );

		update_option( 'shapeblock_pro_extensions', $clean );

		// The extension's own validation replaces a value it does not accept; report those.
		$kept     = isset( $clean[ $group ] ) && is_array( $clean[ $group ] ) ? $clean[ $group ] : array();
		$not_kept = array();

		foreach ( $given as $key => $value ) {
			if ( ! array_key_exists( $key, $kept ) || ! $this->same_value( $value, $kept[ $key ] ) ) {
				$not_kept[] = (string) $key;
			}
		}

		$out             = $this->extension_entry( $group, $kept );
		$out['not_kept'] = $not_kept;

		return $out;
	}

	/**
	 * One extension as the tools report it.
	 *
	 * @param string               $group  Extension key.
	 * @param array<string, mixed> $values Its saved values.
	 * @return array<string, mixed>
	 */
	private function extension_entry( $group, array $values ) {
		$labels   = $this->extension_labels();
		$settings = $values;

		unset( $settings['enabled'] );

		return array(
			'extension'   => $group,
			'title'       => $labels[ $group ]['title'],
			'description' => $labels[ $group ]['description'],
			'enabled'     => ! empty( $values['enabled'] ),
			'settings'    => empty( $settings ) ? (object) array() : $settings,
		);
	}

	/**
	 * Whether a value given to update-extension is the one that was saved.
	 *
	 * @param mixed $given Given value.
	 * @param mixed $saved Saved value.
	 * @return bool
	 */
	private function same_value( $given, $saved ) {
		if ( is_array( $given ) || is_array( $saved ) ) {
			return array_map( 'strval', (array) $given ) === array_map( 'strval', (array) $saved );
		}

		if ( is_bool( $given ) ) {
			$given = (int) $given;
		}

		return strtolower( trim( (string) $given ) ) === strtolower( trim( (string) $saved ) );
	}

	/**
	 * What the site shows as its home page (Settings > Reading).
	 *
	 * @return array{shows: string, page_id: int, posts_page_id: int, theme_template: string}
	 */
	private function front_page_info() {
		$page_id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;

		if ( $page_id && 'page' !== get_post_type( $page_id ) ) {
			$page_id = 0;
		}

		// A theme template for the front page decides on its own whether the page content shows.
		$template = '';

		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			if ( get_block_template( get_stylesheet() . '//front-page' ) ) {
				$template = 'front-page';
			} elseif ( ! $page_id && get_block_template( get_stylesheet() . '//home' ) ) {
				$template = 'home';
			}
		} elseif ( locate_template( 'front-page.php' ) ) {
			$template = 'front-page.php';
		}

		return array(
			'shows'          => $page_id ? 'page' : 'posts',
			'page_id'        => $page_id,
			'posts_page_id'  => $page_id ? (int) get_option( 'page_for_posts' ) : 0,
			'theme_template' => $template,
		);
	}

	/**
	 * A page's ShapeBlock layout: full (Full Width), canvas, or default (the theme's).
	 *
	 * @param int $post_id Page ID.
	 * @return string
	 */
	private function page_layout( $post_id ) {
		$template = (string) get_page_template_slug( $post_id );

		if ( in_array( $template, array( Page_Template::SLUG, Page_Template::BLOCK_FULL ), true ) ) {
			return 'full';
		}

		if ( in_array( $template, array( Page_Template::CANVAS, Page_Template::BLOCK_CANVAS ), true ) ) {
			return 'canvas';
		}

		return '' === $template ? 'default' : $template;
	}

	/**
	 * Output schema of the save abilities.
	 *
	 * @return array<string, mixed>
	 */
	private function saved_post_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'id'              => array( 'type' => 'integer' ),
				'title'           => array( 'type' => 'string' ),
				'status'          => array( 'type' => 'string' ),
				'edit_link'       => array( 'type' => 'string' ),
				'disabled_blocks' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
		);
	}

	/**
	 * Whether ShapeBlock's tools work on this post type.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	private function is_supported_type( $post_type ) {
		return in_array( $post_type, self::CONTENT_TYPES, true ) || $this->is_template_type( $post_type );
	}

	/**
	 * Whether a post type is one of ShapeBlock's template types.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	private function is_template_type( $post_type ) {
		return in_array( $post_type, array( self::SAVED_TEMPLATE_TYPE, Theme_Builder::POST_TYPE ), true );
	}

	/**
	 * A block name with its namespace, from a name or a bare block id.
	 *
	 * @param string $name Name such as shapeblock/heading, or heading.
	 * @return string
	 */
	private function block_name( $name ) {
		$name = strtolower( trim( $name ) );

		return false === strpos( $name, '/' ) ? 'shapeblock/' . sanitize_key( $name ) : $name;
	}

	/**
	 * On/off state of every block that can be switched, by block id.
	 *
	 * @return array<string, string>
	 */
	private function block_statuses() {
		return wp_list_pluck( $this->block_catalog(), 'status' );
	}

	/**
	 * Every block switch, free and Pro, by block id.
	 *
	 * ShapeBlock > Blocks lists the free blocks and, through the
	 * `shapeblock_blocks` filter, Pro's general blocks. Pro shows its
	 * WooCommerce and Animation blocks on pages of their own, so they are read
	 * from Pro here; they use the same `shapeblock_block_<id>` switch.
	 *
	 * @return array<string, array{id: string, title: string, description: string, category: string, status: string, pro: bool, needs: string}>
	 */
	private function block_catalog() {
		$catalog = array();

		foreach ( Blocks::instance()->get_blocks() as $block ) {
			if ( empty( $block['id'] ) ) {
				continue;
			}

			$id             = (string) $block['id'];
			$catalog[ $id ] = array(
				'id'          => $id,
				'title'       => wp_strip_all_tags( isset( $block['title'] ) ? (string) $block['title'] : $id ),
				'description' => wp_strip_all_tags( isset( $block['description'] ) ? (string) $block['description'] : '' ),
				'category'    => isset( $block['category'] ) ? (string) $block['category'] : '',
				'status'      => isset( $block['status'] ) && 'disable' === $block['status'] ? 'disable' : 'enable',
				'pro'         => isset( $block['badgeType'] ) && 'pro' === $block['badgeType'],
				'needs'       => '',
			);
		}

		if ( function_exists( 'shapeblock_pro_block_items' ) ) {
			foreach ( array(
				'woo'       => 'woocommerce',
				'animation' => 'animation',
			) as $group => $category ) {
				foreach ( (array) shapeblock_pro_block_items( $group ) as $item ) {
					if ( ! is_array( $item ) || empty( $item['id'] ) || isset( $catalog[ (string) $item['id'] ] ) ) {
						continue;
					}

					$id             = (string) $item['id'];
					$catalog[ $id ] = array(
						'id'          => $id,
						'title'       => wp_strip_all_tags( isset( $item['title'] ) ? (string) $item['title'] : $id ),
						'description' => wp_strip_all_tags( isset( $item['description'] ) ? (string) $item['description'] : '' ),
						'category'    => $category,
						'status'      => isset( $item['status'] ) && 'disable' === $item['status'] ? 'disable' : 'enable',
						'pro'         => true,
						'needs'       => 'woo' === $group ? 'WooCommerce' : '',
					);
				}
			}
		}

		return $catalog;
	}

	/**
	 * The switch a block name belongs to. Most blocks have their own; the
	 * WooCommerce Builder blocks (shapeblock/woo-*) share Pro's woo-builder one.
	 *
	 * @param string $name Block name with its namespace.
	 * @return string Block id of the switch.
	 */
	private function switch_id( $name ) {
		$id = substr( (string) $name, strlen( 'shapeblock/' ) );

		return 0 === strpos( $id, 'woo-' ) && 'woo-builder' !== $id ? 'woo-builder' : $id;
	}

	/**
	 * The registered block names one switch turns on or off.
	 *
	 * @param string $id Block id of the switch.
	 * @return string[]
	 */
	private function switch_block_names( $id ) {
		if ( 'woo-builder' !== $id ) {
			return array( 'shapeblock/' . $id );
		}

		$names = array();

		foreach ( array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) as $name ) {
			if ( 0 === strpos( (string) $name, 'shapeblock/woo-' ) ) {
				$names[] = (string) $name;
			}
		}

		return $names;
	}

	/**
	 * Whether a plugin a block needs is missing.
	 *
	 * @param string $needs Plugin name from block_catalog(), or ''.
	 * @return bool
	 */
	private function needs_missing( $needs ) {
		return 'WooCommerce' === $needs && ! class_exists( 'WooCommerce' );
	}

	/**
	 * Inner blocks of each ShapeBlock block, from the registered parent rules.
	 *
	 * @return array<string, string[]>
	 */
	private function child_blocks() {
		$children = array();

		foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type ) {
			if ( 0 !== strpos( (string) $name, 'shapeblock/' ) ) {
				continue;
			}

			$parents = array_merge( is_array( $type->parent ) ? $type->parent : array(), is_array( $type->ancestor ) ? $type->ancestor : array() );

			foreach ( array_unique( $parents ) as $parent ) {
				$children[ (string) $parent ][] = (string) $name;
			}
		}

		return $children;
	}

	/**
	 * The layout as the tools report it.
	 *
	 * @param array<string, mixed> $layout Stored layout.
	 * @return array<string, mixed>
	 */
	private function layout_for_output( array $layout ) {
		return array(
			'container_width' => isset( $layout['container_width'] ) ? (string) $layout['container_width'] : '',
			'apply_to'        => Api::sanitize_apply_to( isset( $layout['apply_to'] ) ? $layout['apply_to'] : '' ),
			'google_fonts'    => ! empty( $layout['google_fonts'] ),
		);
	}

	/**
	 * Metadata of the read abilities.
	 *
	 * @return array<string, mixed>
	 */
	private function read_meta() {
		return array(
			'annotations'  => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
			'show_in_rest' => true,
			'mcp'          => array(
				'public' => true,
				'type'   => 'tool',
			),
		);
	}

	/**
	 * Metadata of the abilities that change the site.
	 *
	 * @param bool $destructive Whether the change replaces or removes something.
	 * @return array<string, mixed>
	 */
	private function write_meta( $destructive ) {
		return array(
			'annotations'  => array(
				'readonly'    => false,
				'destructive' => (bool) $destructive,
				'idempotent'  => false,
			),
			'show_in_rest' => true,
			'mcp'          => array(
				'public' => true,
				'type'   => 'tool',
			),
		);
	}
}
