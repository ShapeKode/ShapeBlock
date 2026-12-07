<?php
/**
 * MCP tool catalog built from the Abilities API registry.
 *
 * @package ShapeBlock
 */

namespace ShapeBlock\Mcp;

use Throwable;
use WP_Ability;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Turns ShapeBlock abilities into MCP tools, and tool calls back into ability runs.
 *
 * There is no hand-written tool list. Every ability whose name starts with a
 * ShapeBlock namespace is one tool, so the MCP catalog and the abilities
 * other clients see can never drift apart. Business logic and permission checks
 * stay in the abilities: a call runs through `WP_Ability::execute()`, which
 * validates the input against the schema, asks the ability's permission
 * callback as the connected user and validates the output, exactly as it would
 * for a REST or editor client.
 *
 * MCP tool names may not contain a slash, so `shapeblock/list-blocks`
 * becomes `sb-list-blocks`. The prefix keeps the names unambiguous when an
 * agent has several MCP servers connected, each with its own `list-blocks`.
 *
 * An ability is a read when its `readonly` annotation is true. That annotation,
 * not the name, decides what a read-only credential may see and call, so a
 * write ability can never pass as a read through an unlucky name.
 */
final class McpToolRegistry {

	/**
	 * Default map of ability namespaces to tool name prefixes.
	 *
	 * @var array<string, string>
	 */
	const DEFAULT_NAMESPACES = array(
		'shapeblock/' => 'sb-',
	);

	/**
	 * Ability namespace prefixes exposed as tools, mapped to their tool prefix.
	 *
	 * @return array<string, string>
	 */
	public function namespaces() {
		/**
		 * Filters the ability namespaces the ShapeBlock MCP server exposes.
		 *
		 * Keys are ability name prefixes ending in a slash, values the tool name
		 * prefix that replaces them. Both must be unique.
		 *
		 * @param array<string, string> $namespaces Ability prefix => tool prefix.
		 */
		$filtered = apply_filters( 'shapeblock_mcp_ability_namespaces', self::DEFAULT_NAMESPACES );

		if ( ! is_array( $filtered ) ) {
			return self::DEFAULT_NAMESPACES;
		}

		$namespaces = array();

		foreach ( $filtered as $ability_prefix => $tool_prefix ) {
			if ( is_string( $ability_prefix ) && is_string( $tool_prefix ) && '/' === substr( $ability_prefix, -1 ) && 1 === preg_match( '/^[A-Za-z0-9_.-]+$/', $tool_prefix ) ) {
				$namespaces[ $ability_prefix ] = $tool_prefix;
			}
		}

		return empty( $namespaces ) ? self::DEFAULT_NAMESPACES : $namespaces;
	}

	/**
	 * The tools a credential may use, in MCP `tools/list` shape.
	 *
	 * A read-only credential is shown only read tools: listing a tool the call
	 * would then refuse makes an agent plan around an action it cannot take.
	 * The list is sorted by name so two answers differ only when the catalog does.
	 *
	 * @param bool $read_only Whether the credential may only read.
	 * @return array<int, array<string, mixed>>
	 */
	public function list_tools( $read_only ) {
		$tools = array();

		foreach ( $this->abilities() as $tool_name => $ability ) {
			if ( $read_only && ! $this->is_read_ability( $ability ) ) {
				continue;
			}

			$tools[] = $this->describe( $tool_name, $ability );
		}

		usort(
			$tools,
			static function ( $a, $b ) {
				return strcmp( $a['name'], $b['name'] );
			}
		);

		return $tools;
	}

	/**
	 * Runs one tool.
	 *
	 * Answers null when no tool has that name, which the server turns into a
	 * protocol error. Anything else is a tool result: either the ability's data,
	 * or a WP_Error the server reports as `isError`, so the model can read why the
	 * call failed and react to it.
	 *
	 * @param string               $tool_name Tool name.
	 * @param array<string, mixed> $arguments Decoded arguments.
	 * @param bool                 $read_only Whether the credential may only read.
	 * @return array{ability: WP_Ability, is_read: bool, result: mixed}|null
	 */
	public function call( $tool_name, array $arguments, $read_only ) {
		$abilities = $this->abilities();

		if ( ! isset( $abilities[ $tool_name ] ) ) {
			return null;
		}

		$ability = $abilities[ $tool_name ];
		$is_read = $this->is_read_ability( $ability );

		if ( $read_only && ! $is_read ) {
			return array(
				'ability' => $ability,
				'is_read' => false,
				'result'  => new WP_Error(
					'shapeblock_mcp_read_only',
					__( 'This connection is read-only, so it cannot run tools that change the site. Ask a site administrator for a connection with write access.', 'shapeblock' )
				),
			);
		}

		// An ability with no input schema rejects any input, an empty array included.
		$input = empty( $arguments ) && empty( $ability->get_input_schema() ) ? null : $arguments;

		try {
			$result = $ability->execute( $input );
		} catch ( Throwable $error ) {
			$result = new WP_Error(
				'shapeblock_mcp_tool_failed',
				__( 'The tool failed with an internal error. Details are in the site error log if debugging is on.', 'shapeblock' )
			);
		}

		return array(
			'ability' => $ability,
			'is_read' => $is_read,
			'result'  => $result,
		);
	}

	/**
	 * Whether any exposed tool changes the site.
	 *
	 * The consent screen offers write access only when there is something to write with.
	 *
	 * @return bool
	 */
	public function has_write_tools() {
		foreach ( $this->abilities() as $ability ) {
			if ( ! $this->is_read_ability( $ability ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Wraps a tool result for `structuredContent`.
	 *
	 * MCP wants structured content and the output schema to be objects. An ability
	 * that answers a list, such as list-blocks, is wrapped as `{ "result": [...] }`,
	 * and its schema is wrapped the same way in describe(), so the two always agree.
	 *
	 * @param WP_Ability $ability Ability that produced the result.
	 * @param mixed      $result  Ability result.
	 * @return mixed
	 */
	public function structured_result( WP_Ability $ability, $result ) {
		$schema   = $ability->get_output_schema();
		$declared = is_array( $schema ) && ! empty( $schema );

		// A declared non-object schema was wrapped in describe(); the data must follow.
		if ( $declared && ! $this->output_is_object( $ability ) ) {
			return array( 'result' => $result );
		}

		if ( is_array( $result ) && empty( $result ) && $declared ) {
			return (object) array();
		}

		if ( is_array( $result ) && ! empty( $result ) && ! wp_is_numeric_array( $result ) ) {
			return $result;
		}

		return array( 'result' => $result );
	}

	/**
	 * Every exposed ability, keyed by tool name.
	 *
	 * An ability that sets `meta.mcp.public` to false is kept out, which is how a
	 * site or an add-on hides one ability from agents without unregistering it.
	 *
	 * @return array<string, WP_Ability>
	 */
	private function abilities() {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			return array();
		}

		$namespaces = $this->namespaces();
		$abilities  = array();

		foreach ( wp_get_abilities() as $ability ) {
			if ( ! $ability instanceof WP_Ability ) {
				continue;
			}

			$tool_name = $this->tool_name( $ability->get_name(), $namespaces );
			$mcp_meta  = $ability->get_meta_item( 'mcp', array() );

			if ( '' === $tool_name || ( is_array( $mcp_meta ) && isset( $mcp_meta['public'] ) && false === $mcp_meta['public'] ) ) {
				continue;
			}

			$abilities[ $tool_name ] = $ability;
		}

		return $abilities;
	}

	/**
	 * The tool name for an ability, or '' when it is not one of ours.
	 *
	 * @param string                $ability_name Ability name.
	 * @param array<string, string> $namespaces   Ability prefix => tool prefix.
	 * @return string
	 */
	private function tool_name( $ability_name, array $namespaces ) {
		foreach ( $namespaces as $ability_prefix => $tool_prefix ) {
			if ( 0 === strpos( $ability_name, $ability_prefix ) ) {
				$name = $tool_prefix . substr( $ability_name, strlen( $ability_prefix ) );

				// MCP tool names are 1-128 characters from [A-Za-z0-9_.-].
				return 1 === preg_match( '/^[A-Za-z0-9_.-]{1,128}$/', $name ) ? $name : '';
			}
		}

		return '';
	}

	/**
	 * One tool definition.
	 *
	 * The Abilities API and MCP spell the same hints differently (`readonly`
	 * against `readOnlyHint`), so the ability keeps the API's spelling and the
	 * translation happens here.
	 *
	 * @param string     $tool_name Tool name.
	 * @param WP_Ability $ability   Ability.
	 * @return array<string, mixed>
	 */
	private function describe( $tool_name, WP_Ability $ability ) {
		$annotations = $ability->get_meta_item( 'annotations', array() );
		$annotations = is_array( $annotations ) ? $annotations : array();
		$tool        = array(
			'name'        => $tool_name,
			'title'       => $ability->get_label(),
			'description' => $ability->get_description(),
			'inputSchema' => $this->input_schema( $ability ),
			'annotations' => array(
				'title'           => $ability->get_label(),
				'readOnlyHint'    => ! empty( $annotations['readonly'] ),
				'destructiveHint' => ! empty( $annotations['destructive'] ),
				'idempotentHint'  => ! empty( $annotations['idempotent'] ),
				'openWorldHint'   => ! empty( $annotations['openWorldHint'] ),
			),
		);

		$output_schema = $ability->get_output_schema();

		if ( is_array( $output_schema ) && ! empty( $output_schema ) ) {
			$tool['outputSchema'] = $this->output_is_object( $ability )
				? $this->normalize_schema( $output_schema )
				: array(
					'type'       => 'object',
					'properties' => array( 'result' => $this->normalize_schema( $output_schema ) ),
					'required'   => array( 'result' ),
				);
		}

		return $tool;
	}

	/**
	 * Whether an ability is a read.
	 *
	 * @param WP_Ability $ability Ability.
	 * @return bool
	 */
	private function is_read_ability( WP_Ability $ability ) {
		$annotations = $ability->get_meta_item( 'annotations', array() );

		return is_array( $annotations ) && ! empty( $annotations['readonly'] );
	}

	/**
	 * Whether the ability declares an object output.
	 *
	 * @param WP_Ability $ability Ability.
	 * @return bool
	 */
	private function output_is_object( WP_Ability $ability ) {
		$schema = $ability->get_output_schema();

		return is_array( $schema ) && isset( $schema['type'] ) && 'object' === $schema['type'];
	}

	/**
	 * The ability's input schema in the form MCP clients validate.
	 *
	 * MCP needs an object schema even for a tool without parameters.
	 *
	 * @param WP_Ability $ability Ability.
	 * @return array<string, mixed>
	 */
	private function input_schema( WP_Ability $ability ) {
		$schema = $ability->get_input_schema();

		if ( ! is_array( $schema ) || empty( $schema ) ) {
			return array(
				'type'                 => 'object',
				'additionalProperties' => false,
			);
		}

		$schema = $this->normalize_schema( $schema );

		if ( ! isset( $schema['type'] ) ) {
			$schema['type'] = 'object';
		}

		return $schema;
	}

	/**
	 * Fixes the JSON encoding of empty objects in a schema.
	 *
	 * An empty PHP array encodes as `[]`, but `properties`, and the `default` of an
	 * object-typed node, must be `{}`. A client that applies defaults before it
	 * validates would otherwise reject the ability's own default. Array-typed
	 * defaults are left alone, since `[]` is right for them.
	 *
	 * @param array<string, mixed> $schema JSON Schema node.
	 * @return array<string, mixed>
	 */
	private function normalize_schema( array $schema ) {
		foreach ( $schema as $key => $value ) {
			if ( is_array( $value ) ) {
				$schema[ $key ] = $this->normalize_schema( $value );
			}
		}

		if ( isset( $schema['properties'] ) && array() === $schema['properties'] ) {
			$schema['properties'] = (object) array();
		}

		if ( isset( $schema['type'], $schema['default'] ) && 'object' === $schema['type'] && array() === $schema['default'] ) {
			$schema['default'] = (object) array();
		}

		return $schema;
	}
}
