<?php
/**
 * Storage of the MCP server's credentials.
 *
 * @package ShapeBlock
 */

namespace ShapeBlock\Mcp;

defined( 'ABSPATH' ) || exit;

// The credentials live in the plugin's own table, which WordPress has no API
// for, so it is reached through $wpdb. Its rows are not kept in the object
// cache on purpose: a revoked or rotated token has to stop working at once,
// and a cached row could still let it in. Values go through prepare() or the
// insert(), update() and delete() helpers.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Keeps every MCP credential in its own row.
 *
 * Not in an option: an option is one array read and written whole, so two
 * requests at the same moment lose each other's changes. A request that read
 * the array before an administrator revoked a connection would write it back
 * afterwards and bring the connection back to life, and two clients
 * refreshing at once would drop one another's new tokens. One row per
 * credential, changed with a single UPDATE, removes that whole class of bug.
 *
 * Tool calls are not logged.
 *
 * `shapeblock_mcp_credentials` holds both kinds:
 *
 * - `token`: a pairing token an administrator created. `access_hash` is its
 *   sha256, `access_expires` its expiry (0 = never).
 * - `oauth`: a grant a user approved. It carries the current access and
 *   refresh token hashes, a second ("alt") pair issued when a client refreshed
 *   twice at once, and the refresh token it replaced last, kept for a short
 *   grace period so a duplicate refresh is not mistaken for a stolen token.
 *
 * Only hashes are stored. Times are unix timestamps.
 */
final class McpStore {

	/**
	 * Schema version.
	 *
	 * @var string
	 */
	const SCHEMA_VERSION = '1';

	/**
	 * Option holding the installed schema version.
	 *
	 * @var string
	 */
	const SCHEMA_OPTION = 'shapeblock_mcp_schema_version';

	/**
	 * Object cache group of the request counters.
	 *
	 * @var string
	 */
	const CACHE_GROUP = 'shapeblock_mcp';

	/**
	 * Seconds between two writes of `last_used` when the counter lives in the object cache.
	 *
	 * @var int
	 */
	const LAST_USED_THROTTLE = 60;

	/**
	 * Credentials table.
	 *
	 * @return string
	 */
	public static function credentials_table() {
		global $wpdb;

		return $wpdb->prefix . 'shapeblock_mcp_credentials';
	}

	/**
	 * Creates or upgrades the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$charset     = $wpdb->get_charset_collate();
		$credentials = esc_sql( self::credentials_table() );

		dbDelta(
			"CREATE TABLE {$credentials} (
			id varchar(32) NOT NULL,
			type varchar(10) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(191) NOT NULL DEFAULT '',
			client_id varchar(2048) NOT NULL DEFAULT '',
			scope varchar(40) NOT NULL DEFAULT 'read',
			resource varchar(2048) NOT NULL DEFAULT '',
			access_hash char(64) NOT NULL DEFAULT '',
			alt_access_hash char(64) NOT NULL DEFAULT '',
			access_expires bigint(20) unsigned NOT NULL DEFAULT 0,
			refresh_hash char(64) NOT NULL DEFAULT '',
			alt_refresh_hash char(64) NOT NULL DEFAULT '',
			prev_refresh_hash char(64) NOT NULL DEFAULT '',
			prev_refresh_until bigint(20) unsigned NOT NULL DEFAULT 0,
			refresh_expires bigint(20) unsigned NOT NULL DEFAULT 0,
			created bigint(20) unsigned NOT NULL DEFAULT 0,
			last_used bigint(20) unsigned NOT NULL DEFAULT 0,
			window_start bigint(20) unsigned NOT NULL DEFAULT 0,
			window_count int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY access_hash (access_hash),
			KEY alt_access_hash (alt_access_hash),
			KEY refresh_hash (refresh_hash),
			KEY alt_refresh_hash (alt_refresh_hash),
			KEY prev_refresh_hash (prev_refresh_hash),
			KEY type_user (type, user_id)
		) {$charset};"
		);

		update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION, true );
	}

	/**
	 * Installs the table when the stored schema is older than this code.
	 *
	 * Called before every MCP and OAuth request, so a site updated without an
	 * admin visit still has its table. The option is autoloaded: one lookup in memory.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( self::SCHEMA_VERSION !== get_option( self::SCHEMA_OPTION, '' ) ) {
			self::install();
		}
	}

	/**
	 * Adds a credential.
	 *
	 * @param array<string, mixed> $row Columns.
	 * @return bool
	 */
	public function insert( array $row ) {
		global $wpdb;

		return false !== $wpdb->insert( self::credentials_table(), $row );
	}

	/**
	 * One credential by id.
	 *
	 * @param string $id Credential id.
	 * @return array<string, mixed>|null
	 */
	public function find( $id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %s', self::credentials_table(), (string) $id ), ARRAY_A );

		return is_array( $row ) ? self::normalize( $row ) : null;
	}

	/**
	 * The credential whose current access token (or pairing token) has this hash.
	 *
	 * @param string $hash sha256 of the presented token.
	 * @param string $type `token` or `oauth`.
	 * @return array<string, mixed>|null
	 */
	public function find_by_access_hash( $hash, $type ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE type = %s AND ( access_hash = %s OR alt_access_hash = %s ) LIMIT 1',
				self::credentials_table(),
				(string) $type,
				(string) $hash,
				(string) $hash
			),
			ARRAY_A
		);

		return is_array( $row ) ? self::normalize( $row ) : null;
	}

	/**
	 * The grant a presented refresh token belongs to, and which slot it matched.
	 *
	 * @param string $hash sha256 of the presented refresh token.
	 * @return array<string, mixed>|null The row with `matched` set to
	 *                                   `refresh_hash`, `alt_refresh_hash` or `prev_refresh_hash`.
	 */
	public function find_by_refresh_hash( $hash ) {
		global $wpdb;

		$hash = (string) $hash;
		$row  = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE type = 'oauth' AND ( refresh_hash = %s OR alt_refresh_hash = %s OR prev_refresh_hash = %s ) LIMIT 1",
				self::credentials_table(),
				$hash,
				$hash,
				$hash
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		$row = self::normalize( $row );

		foreach ( array( 'refresh_hash', 'alt_refresh_hash', 'prev_refresh_hash' ) as $slot ) {
			if ( '' !== $row[ $slot ] && hash_equals( $row[ $slot ], $hash ) ) {
				$row['matched'] = $slot;

				return $row;
			}
		}

		return null;
	}

	/**
	 * Changes a credential, optionally only while extra columns still hold given values.
	 *
	 * The extra conditions make an update conditional on the state it was based
	 * on (compare and set): of two requests rotating the same refresh token, only
	 * one changes the row.
	 *
	 * @param string               $id     Credential id.
	 * @param array<string, mixed> $fields Columns to set.
	 * @param array<string, mixed> $where  Extra equality conditions.
	 * @return int Rows changed.
	 */
	public function update( $id, array $fields, array $where = array() ) {
		global $wpdb;

		$where['id'] = (string) $id;
		$changed     = $wpdb->update( self::credentials_table(), $fields, $where );

		return false === $changed ? 0 : (int) $changed;
	}

	/**
	 * Deletes one credential.
	 *
	 * @param string $id   Credential id.
	 * @param string $type Only when it is of this type; '' for any.
	 * @return bool Whether a row was deleted.
	 */
	public function delete( $id, $type = '' ) {
		global $wpdb;

		$where = array( 'id' => (string) $id );

		if ( '' !== $type ) {
			$where['type'] = (string) $type;
		}

		return 0 < (int) $wpdb->delete( self::credentials_table(), $where );
	}

	/**
	 * Deletes every credential of a user.
	 *
	 * @param int    $user_id User ID.
	 * @param string $type    Only this type; '' for both.
	 * @return int Rows deleted.
	 */
	public function delete_user( $user_id, $type = '' ) {
		global $wpdb;

		$where = array( 'user_id' => absint( $user_id ) );

		if ( '' !== $type ) {
			$where['type'] = (string) $type;
		}

		return (int) $wpdb->delete( self::credentials_table(), $where );
	}

	/**
	 * Deletes grants whose refresh token expired and tokens past their expiry.
	 *
	 * @return void
	 */
	public function delete_expired() {
		global $wpdb;

		$now = time();

		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE ( type = 'oauth' AND refresh_expires < %d ) OR ( type = 'token' AND access_expires > 0 AND access_expires < %d )", self::credentials_table(), $now, $now ) );
	}

	/**
	 * Credentials, newest first.
	 *
	 * @param string $type    `token`, `oauth` or '' for both.
	 * @param int    $user_id Only this user's; 0 for everyone's.
	 * @return array<int, array<string, mixed>>
	 */
	public function all( $type = '', $user_id = 0 ) {
		global $wpdb;

		$user_id = absint( $user_id );

		if ( '' !== $type && $user_id ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE type = %s AND user_id = %d ORDER BY created DESC', self::credentials_table(), (string) $type, $user_id ), ARRAY_A );
		} elseif ( '' !== $type ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE type = %s ORDER BY created DESC', self::credentials_table(), (string) $type ), ARRAY_A );
		} elseif ( $user_id ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY created DESC', self::credentials_table(), $user_id ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY created DESC', self::credentials_table() ), ARRAY_A );
		}

		return array_map( array( self::class, 'normalize' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Number of credentials of a type.
	 *
	 * @param string $type `token` or `oauth`.
	 * @return int
	 */
	public function count( $type ) {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE type = %s', self::credentials_table(), (string) $type ) );
	}

	/**
	 * Client IDs that have at least one grant.
	 *
	 * @return string[]
	 */
	public function client_ids_in_use() {
		global $wpdb;

		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT client_id FROM %i WHERE type = 'oauth'", self::credentials_table() ) );

		return array_map( 'strval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Counts one request of a credential in the current minute and records its use.
	 *
	 * Without a persistent object cache this is one atomic UPDATE on the
	 * credential's own row: the counter restarts when a new minute begins.
	 * MySQL applies the SET list from left to right, so `window_count` still
	 * sees the old `window_start`. With an object cache the counter lives there
	 * and the row is written at most once a minute.
	 *
	 * @param array<string, mixed> $credential Credential row.
	 * @return int Requests in the current minute, this one included.
	 */
	public function count_request( array $credential ) {
		global $wpdb;

		$now    = time();
		$window = (int) floor( $now / 60 ) * 60;
		$id     = (string) $credential['id'];

		if ( wp_using_ext_object_cache() ) {
			$key = 'req_' . md5( $id . '|' . $window );

			wp_cache_add( $key, 0, self::CACHE_GROUP, 120 );
			$count = wp_cache_incr( $key, 1, self::CACHE_GROUP );

			if ( $now - (int) $credential['last_used'] >= self::LAST_USED_THROTTLE ) {
				$this->update( $id, array( 'last_used' => $now ) );
			}

			return false === $count ? 1 : (int) $count;
		}

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET last_used = %d, window_count = IF( window_start = %d, window_count + 1, 1 ), window_start = %d WHERE id = %s',
				self::credentials_table(),
				$now,
				$window,
				$window,
				$id
			)
		);

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT window_count FROM %i WHERE id = %s', self::credentials_table(), $id ) );
	}

	/**
	 * Casts a row's numeric columns.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	private static function normalize( array $row ) {
		foreach ( array( 'user_id', 'access_expires', 'prev_refresh_until', 'refresh_expires', 'created', 'last_used', 'window_start', 'window_count' ) as $column ) {
			$row[ $column ] = isset( $row[ $column ] ) ? (int) $row[ $column ] : 0;
		}

		foreach ( array( 'id', 'type', 'name', 'client_id', 'scope', 'resource', 'access_hash', 'alt_access_hash', 'refresh_hash', 'alt_refresh_hash', 'prev_refresh_hash' ) as $column ) {
			$row[ $column ] = isset( $row[ $column ] ) ? (string) $row[ $column ] : '';
		}

		$row['read_only'] = ! in_array( 'write', explode( ' ', $row['scope'] ), true );

		return $row;
	}
}
