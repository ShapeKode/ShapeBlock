<?php
/**
 * Rate limits of the MCP server.
 *
 * @package ShapeBlock
 */

namespace ShapeBlock\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Slows guessing down and caps how fast one connection may call.
 *
 * Three independent limits:
 *
 * - Failed credentials, per client IP, kept in a transient. After too many in
 *   a row the IP is locked out for a while. The lockout only ever refuses
 *   credentials that do not work: a valid one is let through even from a
 *   locked IP. Many sites see every visitor through one proxy address, and a
 *   lockout that refused everything would let anyone cut every connected
 *   application off with ten bad requests. A request that presents no
 *   credential at all never counts: that is how an OAuth client opens the flow.
 * - Requests, per credential, in a fixed one-minute window, counted on the
 *   credential's own row (McpStore::count_request). This stops an agent stuck
 *   in a loop from hammering the site; ordinary use never comes close.
 * - Client registrations, per client IP and hour, so nobody can fill the
 *   registration list.
 *
 * The client IP is REMOTE_ADDR unless an administrator says the site sits
 * behind a proxy and names the header that proxy sets. Forwarded-for headers
 * are otherwise set by the client and would let a guesser pick a fresh "IP"
 * for every attempt.
 */
final class McpRateLimiter {

	/**
	 * Transient prefix.
	 *
	 * @var string
	 */
	const PREFIX = 'shapeblock_mcp_rl_';

	/**
	 * Headers a site can choose as the source of the client IP, by setting key.
	 *
	 * @var array<string, string>
	 */
	const IP_HEADERS = array(
		''                 => 'REMOTE_ADDR',
		'cf-connecting-ip' => 'HTTP_CF_CONNECTING_IP',
		'x-real-ip'        => 'HTTP_X_REAL_IP',
		'x-forwarded-for'  => 'HTTP_X_FORWARDED_FOR',
	);

	/**
	 * Storage, which counts requests per credential.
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
	 * Whether the client IP is locked out.
	 *
	 * @return bool
	 */
	public function is_locked() {
		$state = get_transient( $this->failure_key() );

		return is_array( $state ) && ! empty( $state['until'] ) && time() < $state['until'];
	}

	/**
	 * Seconds until the lockout ends.
	 *
	 * @return int
	 */
	public function retry_after() {
		$state = get_transient( $this->failure_key() );

		return is_array( $state ) && ! empty( $state['until'] ) ? max( 1, (int) $state['until'] - time() ) : 0;
	}

	/**
	 * Counts one failed credential and locks the IP out once the limit is reached.
	 *
	 * A lockout already running is not extended, so a steady stream of bad
	 * requests cannot keep an IP locked forever.
	 *
	 * @return void
	 */
	public function record_failure() {
		if ( $this->is_locked() ) {
			return;
		}

		$limits = $this->limits();
		$state  = get_transient( $this->failure_key() );
		$count  = is_array( $state ) && isset( $state['count'] ) ? (int) $state['count'] + 1 : 1;
		$until  = $count >= $limits['max_failures'] ? time() + $limits['lockout'] : 0;

		set_transient(
			$this->failure_key(),
			array(
				'count' => $count,
				'until' => $until,
			),
			$limits['lockout']
		);
	}

	/**
	 * Forgets the failures of the client IP after a good credential.
	 *
	 * A running lockout stays: it belongs to whoever is guessing from the same
	 * address, and it no longer gets in the way of a good credential anyway.
	 *
	 * @return void
	 */
	public function clear_failures() {
		if ( ! $this->is_locked() && false !== get_transient( $this->failure_key() ) ) {
			delete_transient( $this->failure_key() );
		}
	}

	/**
	 * Counts one request of a credential and tells whether it is within the limit.
	 *
	 * @param array<string, mixed> $credential Credential row.
	 * @return bool
	 */
	public function allow_request( array $credential ) {
		$limits = $this->limits();

		return $this->store->count_request( $credential ) <= $limits['requests_per_minute'];
	}

	/**
	 * Counts one client registration of the client IP and tells whether it is within the limit.
	 *
	 * @return bool
	 */
	public function allow_registration() {
		$limits = $this->limits();
		$key    = self::PREFIX . 'reg_' . md5( $this->client_ip() . '|' . (int) floor( time() / HOUR_IN_SECONDS ) );
		$count  = (int) get_transient( $key ) + 1;

		set_transient( $key, $count, HOUR_IN_SECONDS );

		return $count <= $limits['registrations_per_hour'];
	}

	/**
	 * The client IP as the server sees it, from REMOTE_ADDR and from each proxy header.
	 *
	 * For the admin screen, so an administrator can tell which header carries
	 * the visitor's real address.
	 *
	 * @return array<string, string> Setting key => IP, or '' when the header is absent.
	 */
	public static function observed_ips() {
		$observed = array();

		foreach ( self::IP_HEADERS as $key => $server_key ) {
			$observed[ $key ] = self::read_ip( $server_key );
		}

		return $observed;
	}

	/**
	 * The limits, after the filter.
	 *
	 * @return array{max_failures: int, lockout: int, requests_per_minute: int, registrations_per_hour: int}
	 */
	private function limits() {
		$defaults = array(
			'max_failures'           => 10,
			'lockout'                => 15 * MINUTE_IN_SECONDS,
			'requests_per_minute'    => 240,
			'registrations_per_hour' => 10,
		);

		/**
		 * Filters the MCP server's rate limits.
		 *
		 * @param array{max_failures: int, lockout: int, requests_per_minute: int, registrations_per_hour: int} $defaults Limits.
		 */
		$filtered = apply_filters( 'shapeblock_mcp_rate_limits', $defaults );

		if ( ! is_array( $filtered ) ) {
			return $defaults;
		}

		foreach ( $defaults as $key => $value ) {
			$defaults[ $key ] = isset( $filtered[ $key ] ) && 0 < absint( $filtered[ $key ] ) ? absint( $filtered[ $key ] ) : $value;
		}

		return $defaults;
	}

	/**
	 * Transient key of the client IP's failures.
	 *
	 * @return string
	 */
	private function failure_key() {
		return self::PREFIX . 'fail_' . md5( $this->client_ip() );
	}

	/**
	 * The client IP.
	 *
	 * @return string
	 */
	private function client_ip() {
		$setting = McpModule::setting( 'ip_header' );
		$header  = is_string( $setting ) && isset( self::IP_HEADERS[ $setting ] ) ? self::IP_HEADERS[ $setting ] : 'REMOTE_ADDR';
		$ip      = self::read_ip( $header );

		// The chosen proxy header is missing on this request: fall back to the connection's address.
		if ( '' === $ip && 'REMOTE_ADDR' !== $header ) {
			$ip = self::read_ip( 'REMOTE_ADDR' );
		}

		/**
		 * Filters the client IP the MCP rate limiter counts against.
		 *
		 * @param string $ip The address from the configured source, or '' when it is missing or invalid.
		 */
		$filtered = apply_filters( 'shapeblock_mcp_client_ip', $ip );

		return is_string( $filtered ) && '' !== $filtered ? $filtered : ( '' === $ip ? 'unknown' : $ip );
	}

	/**
	 * A valid IP from one $_SERVER entry.
	 *
	 * X-Forwarded-For lists every hop; the last entry is the one the site's own
	 * proxy added, the only one a client cannot choose.
	 *
	 * @param string $server_key $_SERVER key.
	 * @return string
	 */
	private static function read_ip( $server_key ) {
		if ( ! isset( $_SERVER[ $server_key ] ) ) {
			return '';
		}

		$value = sanitize_text_field( wp_unslash( $_SERVER[ $server_key ] ) );

		if ( 'HTTP_X_FORWARDED_FOR' === $server_key ) {
			$hops  = array_map( 'trim', explode( ',', $value ) );
			$value = (string) end( $hops );
		}

		return false === filter_var( $value, FILTER_VALIDATE_IP ) ? '' : $value;
	}
}
