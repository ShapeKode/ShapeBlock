<?php
/**
 * Pairing tokens of the MCP server.
 *
 * @package ShapeBlock
 */

namespace ShapeBlock\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Mints, checks and revokes the static tokens that connect an AI client.
 *
 * A pairing token is the "paste one string" path, for clients that do not speak
 * OAuth or for a quick start. An administrator creates one per application. It
 * acts as the user who created it, so every ability still checks that user's
 * capabilities and a token can never do more than its creator could.
 *
 * Only a SHA-256 hash of each token is stored, as a `token` row of McpStore.
 * The token itself is shown once, when it is created, and cannot be read back:
 * a leaked database row cannot be replayed as a credential, and nothing needs
 * the auth salts, so rotating them does not cut off connected clients. 32
 * random bytes are far beyond guessing, so a plain hash is enough; a slow
 * password hash would only slow every call.
 *
 * A token expires after the number of days chosen when it was made, or never.
 */
final class McpTokens {

	/**
	 * Prefix of every token, so secret scanners and people can recognize one.
	 *
	 * @var string
	 */
	const PREFIX = 'sbmcp_';

	/**
	 * Most tokens a site keeps at once.
	 *
	 * @var int
	 */
	const MAX_TOKENS = 25;

	/**
	 * Lifetimes an administrator can choose, in days. 0 is "never expires".
	 *
	 * @var int[]
	 */
	const LIFETIMES = array( 30, 90, 365, 0 );

	/**
	 * Storage.
	 *
	 * @var McpStore
	 */
	private $store;

	/**
	 * Constructor.
	 *
	 * @param McpStore $store Storage.
	 */
	public function __construct( McpStore $store ) {
		$this->store = $store;
	}

	/**
	 * Creates a token.
	 *
	 * @param int    $user_id   User the token acts as.
	 * @param string $name      Application label.
	 * @param bool   $read_only Whether only read tools are allowed.
	 * @param int    $days      Days until it expires; 0 for never.
	 * @return array{id: string, token: string}|\WP_Error The plain token, shown once.
	 */
	public function create( $user_id, $name, $read_only, $days = 90 ) {
		McpStore::maybe_install();
		$this->store->delete_expired();

		if ( $this->store->count( 'token' ) >= self::MAX_TOKENS ) {
			return new \WP_Error(
				'shapeblock_mcp_too_many_tokens',
				__( 'This site already has the most connections it can keep. Revoke one you no longer use first.', 'shapeblock' )
			);
		}

		$days  = in_array( (int) $days, self::LIFETIMES, true ) ? (int) $days : 90;
		$id    = bin2hex( random_bytes( 6 ) );
		$token = self::PREFIX . bin2hex( random_bytes( 32 ) );
		$name  = trim( sanitize_text_field( $name ) );

		$inserted = $this->store->insert(
			array(
				'id'             => $id,
				'type'           => 'token',
				'user_id'        => absint( $user_id ),
				'name'           => '' === $name ? __( 'AI application', 'shapeblock' ) : mb_substr( $name, 0, 80 ),
				'scope'          => $read_only ? 'read' : 'read write',
				'access_hash'    => hash( 'sha256', $token ),
				'access_expires' => 0 === $days ? 0 : time() + $days * DAY_IN_SECONDS,
				'created'        => time(),
			)
		);

		if ( ! $inserted ) {
			return new \WP_Error( 'shapeblock_mcp_token_not_saved', __( 'The token could not be saved. Try again.', 'shapeblock' ) );
		}

		return array(
			'id'    => $id,
			'token' => $token,
		);
	}

	/**
	 * Revokes one token.
	 *
	 * @param string $id Token id.
	 * @return bool Whether a token was removed.
	 */
	public function revoke( $id ) {
		return $this->store->delete( $id, 'token' );
	}

	/**
	 * Revokes every token a user created, for example when the user is deleted.
	 *
	 * @param int $user_id User ID.
	 * @return int Number of tokens removed.
	 */
	public function revoke_user( $user_id ) {
		return $this->store->delete_user( $user_id, 'token' );
	}

	/**
	 * Finds the live token matching a presented credential.
	 *
	 * The lookup goes by the hash's index; an expired token answers null.
	 *
	 * @param string $presented Credential from the request.
	 * @return array<string, mixed>|null The credential row, or null.
	 */
	public function verify( $presented ) {
		$presented = (string) $presented;

		if ( 0 !== strpos( $presented, self::PREFIX ) || strlen( $presented ) !== strlen( self::PREFIX ) + 64 ) {
			return null;
		}

		$hash = hash( 'sha256', $presented );
		$row  = $this->store->find_by_access_hash( $hash, 'token' );

		if ( null === $row || ! hash_equals( $row['access_hash'], $hash ) ) {
			return null;
		}

		return 0 === $row['access_expires'] || $row['access_expires'] >= time() ? $row : null;
	}
}
