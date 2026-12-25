<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Storage for OAuth 2.1 dynamic clients, short-lived authorization codes and
 * paired access/refresh tokens. Read-modify-write operations run under MySQL
 * GET_LOCK and throw \RuntimeException when it is busy. Secrets are stored as
 * HMAC-SHA256 keyed with the auth salt. Connections live in user_meta, so
 * deleting a user revokes them.
 */
final class OauthStore {

	private const CLIENTS_OPT     = 'now_open_seo_oauth_clients';
	private const CODES_OPT       = 'now_open_seo_oauth_codes';
	public const USER_TOKENS_META = '_now_open_seo_oauth_tokens';

	public const CODE_TTL            = 120;
	public const ACCESS_TTL          = 3600;
	public const REFRESH_TTL         = 2592000; // 30 days.
	private const UNUSED_CLIENT_TTL  = 86400; // 1 day.
	private const IDLE_CLIENT_TTL    = 7776000; // 90 days.
	private const MAX_CLIENTS        = 100;
	private const MAX_USER_TOKENS    = 20;
	private const TOKEN_INDEX_OPTION = 'now_open_seo_oauth_token_index';

	public static function hash( string $secret ): string {
		return function_exists( 'wp_fast_hash' ) ? wp_fast_hash( $secret ) : self::key( $secret );
	}

	public static function verify_hash( string $secret, string $hashed ): bool {
		if ( '' === $secret || '' === $hashed ) {
			return false;
		}
		if ( function_exists( 'wp_verify_fast_hash' ) && str_starts_with( $hashed, '$generic$' ) ) {
			return wp_verify_fast_hash( $secret, $hashed );
		}

		return hash_equals( $hashed, self::key( $secret ) );
	}

	public static function key( string $raw ): string {
		return hash_hmac( 'sha256', $raw, wp_salt( 'auth' ) );
	}

	/**
	 * Adds a newly registered client, which is never the one evicted to make room.
	 *
	 * @param array<string,mixed> $client
	 */
	public static function save_client( string $client_id, array $client ): void {
		self::with_lock(
			'clients',
			static function () use ( $client_id, $client ): void {
				$clients = self::prune_clients( self::read_option( self::CLIENTS_OPT ) );
				$excess  = count( $clients ) + 1 - self::MAX_CLIENTS;
				if ( $excess > 0 ) {
					// Never-used clients go first, oldest first; then the least recently used.
					uasort( $clients, static fn( array $a, array $b ): int => array( $a['last_used'] ?? 0, $a['created_at'] ?? 0 ) <=> array( $b['last_used'] ?? 0, $b['created_at'] ?? 0 ) );
					$clients = array_slice( $clients, $excess, null, true );
				}
				$clients[ $client_id ] = $client;
				update_option( self::CLIENTS_OPT, $clients, false );
			}
		);
	}

	public static function mark_client_used( string $client_id ): void {
		try {
			self::with_lock(
				'clients',
				static function () use ( $client_id ): void {
					$clients = self::read_option( self::CLIENTS_OPT );
					if ( isset( $clients[ $client_id ] ) && is_array( $clients[ $client_id ] ) ) {
						$clients[ $client_id ]['last_used'] = time();
						update_option( self::CLIENTS_OPT, $clients, false );
					}
				}
			);
		} catch ( \RuntimeException ) {
			// Only ages the client. The tokens are already issued and must reach it.
			return;
		}
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function get_client( string $client_id ): ?array {
		$clients = self::read_option( self::CLIENTS_OPT );

		return is_array( $clients[ $client_id ] ?? null ) ? $clients[ $client_id ] : null;
	}

	/**
	 * @param array<string,mixed> $payload
	 */
	public static function save_code( string $code, array $payload ): void {
		self::with_lock(
			'codes',
			static function () use ( $code, $payload ): void {
				$codes                       = self::prune( self::read_option( self::CODES_OPT ) );
				$codes[ self::key( $code ) ] = $payload + array( 'expires_at' => time() + self::CODE_TTL );
				update_option( self::CODES_OPT, $codes, false );
			}
		);
	}

	/**
	 * Atomically consumes an authorization code (strictly single-use).
	 *
	 * @return array<string,mixed>|null
	 */
	public static function consume_code( string $code ): ?array {
		return self::with_lock(
			'codes',
			static function () use ( $code ): ?array {
				$codes = self::prune( self::read_option( self::CODES_OPT ) );
				$key   = self::key( $code );
				$found = is_array( $codes[ $key ] ?? null ) ? $codes[ $key ] : null;
				if ( null !== $found ) {
					unset( $codes[ $key ] );
					update_option( self::CODES_OPT, $codes, false );
				}

				return $found;
			}
		);
	}

	/**
	 * Starts a connection: a paired access + refresh token under one id, so
	 * revoking either token kills both immediately.
	 *
	 * @return array{access_token:string,refresh_token:string,expires_in:int,scope:string}
	 */
	public static function issue_tokens( string $client_id, int $user_id, string $scope, string $resource ): array {
		$connection = array(
			'client_id'  => $client_id,
			'scope'      => 'mcp' === $scope ? 'mcp' : 'mcp.read',
			'resource'   => $resource,
			'created_at' => time(),
		);
		$issued     = self::with_lock(
			'tokens',
			static fn(): array => self::write_tokens( $user_id, bin2hex( random_bytes( 16 ) ), $connection )
		);
		self::mark_client_used( $client_id );

		return $issued;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function find_token( string $token, string $kind = 'access' ): ?array {
		$hash  = self::key( $token );
		$index = self::prune( self::read_option( self::TOKEN_INDEX_OPTION ) );
		$meta  = $index[ $hash ] ?? null;
		if ( ! is_array( $meta ) || ( $meta['kind'] ?? '' ) !== $kind ) {
			return null;
		}
		$user_id = (int) ( $meta['user_id'] ?? 0 );
		$conn_id = (string) ( $meta['conn_id'] ?? '' );
		$utoks   = self::read_user_tokens( $user_id );
		$conn    = $utoks[ $conn_id ] ?? null;
		if ( ! is_array( $conn ) ) {
			return null;
		}
		$expected = 'access' === $kind ? (string) ( $conn['access_hash'] ?? '' ) : (string) ( $conn['refresh_hash'] ?? '' );
		$expires  = 'access' === $kind ? (int) ( $conn['access_expires_at'] ?? 0 ) : (int) ( $conn['expires_at'] ?? 0 );
		if ( '' === $expected || ! hash_equals( $expected, $hash ) || $expires <= time() ) {
			return null;
		}

		return $conn + array( 'conn_id' => $conn_id );
	}

	/**
	 * Replaces both tokens of a connection. A spent refresh token revokes it.
	 *
	 * @return array{access_token:string,refresh_token:string,expires_in:int,scope:string}|null
	 */
	public static function rotate_refresh( string $refresh_token, string $client_id, string $resource ): ?array {
		$issued = self::with_lock(
			'tokens',
			static function () use ( $refresh_token, $client_id, $resource ): ?array {
				$found = self::find_token( $refresh_token, 'refresh' );
				if ( null === $found ) {
					self::revoke_spent( $refresh_token, $client_id );
					return null;
				}
				if ( ( $found['client_id'] ?? '' ) !== $client_id ) {
					return null;
				}
				$stored_res = untrailingslashit( (string) ( $found['resource'] ?? '' ) );
				if ( '' !== $resource && '' !== $stored_res && untrailingslashit( $resource ) !== $stored_res ) {
					return null;
				}

				return self::write_tokens( (int) $found['user_id'], (string) $found['conn_id'], $found );
			}
		);
		if ( null !== $issued ) {
			self::mark_client_used( $client_id );
		}

		return $issued;
	}

	/**
	 * Revokes both access and refresh tokens of a connection. If $client_id is
	 * provided, only revokes when owned by that client.
	 */
	public static function revoke( string $token, string $client_id = '' ): bool {
		return self::with_lock(
			'tokens',
			static function () use ( $token, $client_id ): bool {
				$hash  = self::key( $token );
				$index = self::read_option( self::TOKEN_INDEX_OPTION );
				$meta  = $index[ $hash ] ?? null;
				if ( ! is_array( $meta ) ) {
					return false;
				}
				$user_id = (int) ( $meta['user_id'] ?? 0 );
				$conn_id = (string) ( $meta['conn_id'] ?? '' );
				$utoks   = self::read_user_tokens( $user_id );
				$conn    = $utoks[ $conn_id ] ?? null;
				if ( ! is_array( $conn ) ) {
					unset( $index[ $hash ] );
					update_option( self::TOKEN_INDEX_OPTION, self::prune( $index ), false );
					return false;
				}
				if ( '' !== $client_id && ( $conn['client_id'] ?? '' ) !== $client_id ) {
					return false;
				}
				self::delete_connection( $user_id, $conn_id );

				return true;
			}
		);
	}

	/**
	 * @return array<int,array{user_id:int,conn_id:string,client_name:string,scope:string,created_at:int}> Connections to this site.
	 */
	public static function connections(): array {
		$clients = self::read_option( self::CLIENTS_OPT );

		return array_map(
			static fn( array $connection ): array => array(
				'user_id'     => (int) $connection['user_id'],
				'conn_id'     => (string) $connection['conn_id'],
				'client_name' => (string) ( $clients[ $connection['client_id'] ]['client_name'] ?? $connection['client_id'] ),
				'scope'       => (string) $connection['scope'],
				'created_at'  => (int) $connection['created_at'],
			),
			self::live_connections()
		);
	}

	/**
	 * @return bool False when there is no such connection or the storage is busy.
	 */
	public static function revoke_connection( int $user_id, string $conn_id ): bool {
		try {
			return self::with_lock(
				'tokens',
				static function () use ( $user_id, $conn_id ): bool {
					if ( ! isset( self::read_user_tokens( $user_id )[ $conn_id ] ) ) {
						return false;
					}
					self::delete_connection( $user_id, $conn_id );

					return true;
				}
			);
		} catch ( \RuntimeException ) {
			return false;
		}
	}

	public static function revoke_user( int $user_id ): void {
		$delete = static fn(): bool => delete_user_meta( $user_id, self::USER_TOKENS_META );
		try {
			self::with_lock( 'tokens', $delete );
		} catch ( \RuntimeException ) {
			// A busy lock must not leave access behind after a password change.
			$delete();
		}
	}

	public static function cleanup(): void {
		try {
			self::with_lock(
				'codes',
				static fn() => update_option( self::CODES_OPT, self::prune( self::read_option( self::CODES_OPT ) ), false )
			);
			self::with_lock(
				'tokens',
				static fn() => update_option( self::TOKEN_INDEX_OPTION, self::prune( self::read_option( self::TOKEN_INDEX_OPTION ) ), false )
			);
			self::with_lock(
				'clients',
				static fn() => update_option( self::CLIENTS_OPT, self::prune_clients( self::read_option( self::CLIENTS_OPT ) ), false )
			);
		} catch ( \RuntimeException ) {
			// The next daily run removes the same rows.
			return;
		}
	}

	/**
	 * Gives a connection a new token pair in place of the one it had. Call under
	 * the tokens lock.
	 *
	 * @param array<string,mixed> $connection client_id, scope, resource and created_at.
	 * @return array{access_token:string,refresh_token:string,expires_in:int,scope:string}
	 */
	private static function write_tokens( int $user_id, string $conn_id, array $connection ): array {
		$now    = time();
		$access = bin2hex( random_bytes( 32 ) );
		// Signed, so a spent refresh token is still recognized after its hash is gone.
		$body    = $user_id . '.' . $conn_id . '.' . bin2hex( random_bytes( 32 ) );
		$refresh = $body . '.' . self::key( $body );
		$ak      = self::key( $access );
		$rk      = self::key( $refresh );

		$utoks = self::prune( self::read_user_tokens( $user_id ) );
		$index = self::prune( self::read_option( self::TOKEN_INDEX_OPTION ) );
		$old   = $utoks[ $conn_id ] ?? null;
		// Re-added at the end, so the connection refreshed longest ago is dropped first.
		unset( $utoks[ $conn_id ], $index[ $old['access_hash'] ?? '' ], $index[ $old['refresh_hash'] ?? '' ] );
		$utoks[ $conn_id ] = array(
			'client_id'         => $connection['client_id'],
			'user_id'           => $user_id,
			'scope'             => $connection['scope'],
			'resource'          => $connection['resource'],
			'access_hash'       => $ak,
			'refresh_hash'      => $rk,
			'access_expires_at' => $now + self::ACCESS_TTL,
			'expires_at'        => $now + self::REFRESH_TTL,
			'created_at'        => $connection['created_at'],
		);
		while ( count( $utoks ) > self::MAX_USER_TOKENS ) {
			$oldest_id  = array_key_first( $utoks );
			$oldest_row = $utoks[ $oldest_id ];
			unset( $utoks[ $oldest_id ], $index[ $oldest_row['access_hash'] ?? '' ], $index[ $oldest_row['refresh_hash'] ?? '' ] );
		}
		update_user_meta( $user_id, self::USER_TOKENS_META, $utoks );

		$index[ $ak ] = array(
			'user_id'    => $user_id,
			'conn_id'    => $conn_id,
			'kind'       => 'access',
			'expires_at' => $now + self::ACCESS_TTL,
		);
		$index[ $rk ] = array(
			'user_id'    => $user_id,
			'conn_id'    => $conn_id,
			'kind'       => 'refresh',
			'expires_at' => $now + self::REFRESH_TTL,
		);
		update_option( self::TOKEN_INDEX_OPTION, $index, false );

		return array(
			'access_token'  => $access,
			'refresh_token' => $refresh,
			'expires_in'    => self::ACCESS_TTL,
			'scope'         => $connection['scope'],
		);
	}

	/**
	 * A replaced refresh token coming back means two parties hold the
	 * connection, so it ends. Call under the tokens lock.
	 */
	private static function revoke_spent( string $token, string $client_id ): void {
		$parts = explode( '.', $token );
		if ( 4 !== count( $parts ) ) {
			return;
		}
		list( $user_id, $conn_id, $secret, $signature ) = $parts;
		if ( ! hash_equals( self::key( "{$user_id}.{$conn_id}.{$secret}" ), $signature ) ) {
			return;
		}
		$conn = self::read_user_tokens( (int) $user_id )[ $conn_id ] ?? null;
		if ( is_array( $conn ) && ( $conn['client_id'] ?? '' ) === $client_id && ! hash_equals( (string) ( $conn['refresh_hash'] ?? '' ), self::key( $token ) ) ) {
			self::delete_connection( (int) $user_id, $conn_id );
		}
	}

	/**
	 * Connections of this site whose refresh token still works. The token index
	 * is per site, unlike user_meta.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function live_connections(): array {
		$users = array();
		$found = array();
		foreach ( self::prune( self::read_option( self::TOKEN_INDEX_OPTION ) ) as $meta ) {
			if ( 'refresh' !== ( $meta['kind'] ?? '' ) ) {
				continue;
			}
			$user_id             = (int) ( $meta['user_id'] ?? 0 );
			$conn_id             = (string) ( $meta['conn_id'] ?? '' );
			$users[ $user_id ] ??= self::read_user_tokens( $user_id );
			if ( isset( $users[ $user_id ][ $conn_id ] ) ) {
				$found[] = $users[ $user_id ][ $conn_id ] + array( 'conn_id' => $conn_id );
			}
		}

		return $found;
	}

	/**
	 * Drops clients that never signed in within a day, and clients without a
	 * connection that last signed in over 90 days ago.
	 *
	 * @param array<string,mixed> $clients
	 * @return array<string,mixed>
	 */
	private static function prune_clients( array $clients ): array {
		$live = array_column( self::live_connections(), 'client_id' );
		$now  = time();

		return array_filter(
			$clients,
			static function ( mixed $client, string $client_id ) use ( $live, $now ): bool {
				if ( ! is_array( $client ) ) {
					return false;
				}
				if ( in_array( $client_id, $live, true ) ) {
					return true;
				}
				$used = (int) ( $client['last_used'] ?? 0 );

				return $used > 0
					? $used > $now - self::IDLE_CLIENT_TTL
					: (int) ( $client['created_at'] ?? 0 ) > $now - self::UNUSED_CLIENT_TTL;
			},
			ARRAY_FILTER_USE_BOTH
		);
	}

	private static function delete_connection( int $user_id, string $conn_id ): void {
		$utoks = self::read_user_tokens( $user_id );
		$conn  = $utoks[ $conn_id ] ?? null;
		unset( $utoks[ $conn_id ] );
		update_user_meta( $user_id, self::USER_TOKENS_META, self::prune( $utoks ) );

		$index = self::read_option( self::TOKEN_INDEX_OPTION );
		if ( is_array( $conn ) ) {
			unset( $index[ $conn['access_hash'] ?? '' ], $index[ $conn['refresh_hash'] ?? '' ] );
		}
		update_option( self::TOKEN_INDEX_OPTION, self::prune( $index ), false );
	}

	/**
	 * @template T
	 * @param callable():T $callback
	 * @return T
	 * @throws \RuntimeException When the lock is busy, so nothing is written over another request.
	 */
	private static function with_lock( string $name, callable $callback ): mixed {
		global $wpdb;
		$lock = 'now_seo_oauth_' . $name . '_' . ( is_multisite() ? get_current_blog_id() : 0 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			throw new \RuntimeException( 'OAuth storage is busy.' );
		}
		try {
			return $callback();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function read_option( string $option ): array {
		wp_cache_delete( $option, 'options' );
		$value = get_option( $option, array() );

		return is_array( $value ) ? $value : array();
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function read_user_tokens( int $user_id ): array {
		wp_cache_delete( $user_id, 'user_meta' );
		$value = get_user_meta( $user_id, self::USER_TOKENS_META, true );

		return is_array( $value ) ? $value : array();
	}

	/**
	 * @param array<string,mixed> $items
	 * @return array<string,mixed>
	 */
	private static function prune( array $items ): array {
		$now = time();

		return array_filter(
			$items,
			static fn( mixed $row ): bool => is_array( $row ) && (int) ( $row['expires_at'] ?? 0 ) > $now
		);
	}
}
