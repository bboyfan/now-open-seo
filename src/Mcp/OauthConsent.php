<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Standalone OAuth 2.1 authorization and consent screen with clickjacking
 * protection, strict S256 PKCE validation, and explicit read vs full scope choice.
 */
final class OauthConsent {

	public static function handle(): void {
		if ( ! OauthServer::is_enabled() || ! OauthServer::transport_is_secure() ) {
			wp_die( esc_html__( 'OAuth is not available.', 'now-open-seo' ), '', array( 'response' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			$query = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_QUERY );
			wp_safe_redirect( wp_login_url( admin_url( 'admin-post.php?' . $query ) ) );
			exit;
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Your account cannot connect MCP clients.', 'now-open-seo' ), '', array( 'response' => 403 ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET carries OAuth authorization request; POST verifies nonce below.
		$is_post       = 'post' === sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
		$source        = $is_post ? $_POST : $_GET;
		$client_id     = sanitize_text_field( wp_unslash( (string) ( $source['client_id'] ?? '' ) ) );
		$redirect_uri  = (string) wp_unslash( $source['redirect_uri'] ?? '' );
		$response_type = (string) wp_unslash( $source['response_type'] ?? '' );
		$state         = (string) wp_unslash( $source['state'] ?? '' );
		$challenge     = (string) wp_unslash( $source['code_challenge'] ?? '' );
		$method        = (string) wp_unslash( $source['code_challenge_method'] ?? '' );
		$resource      = (string) wp_unslash( $source['resource'] ?? OauthServer::resource_url() );
		// phpcs:enable

		$client = OauthStore::get_client( $client_id );
		if ( null === $client ) {
			wp_die( esc_html__( 'Unknown OAuth client.', 'now-open-seo' ), '', array( 'response' => 400 ) );
		}
		$registered = (array) ( $client['redirect_uris'] ?? array() );
		if ( '' === $redirect_uri && 1 === count( $registered ) ) {
			$redirect_uri = (string) $registered[0];
		}
		if ( ! in_array( self::without_loopback_port( $redirect_uri ), array_map( self::without_loopback_port( ... ), $registered ), true ) ) {
			wp_die( esc_html__( 'The redirect URI does not match this client.', 'now-open-seo' ), '', array( 'response' => 400 ) );
		}
		// Anyone can register a redirect URI, so nothing is sent there before the user decides.
		if ( 'code' !== $response_type || 'S256' !== $method || 1 !== preg_match( '/^[A-Za-z0-9\-._~]{43,128}$/', $challenge )
			|| untrailingslashit( $resource ) !== untrailingslashit( OauthServer::resource_url() ) ) {
			wp_die( esc_html__( 'This connection request is not valid. Start the connection again from your AI app.', 'now-open-seo' ), '', array( 'response' => 400 ) );
		}

		if ( $is_post ) {
			check_admin_referer( 'now_open_seo_oauth_consent' );
			if ( isset( $_POST['deny'] ) ) {
				self::redirect( $redirect_uri, array( 'error' => 'access_denied', 'state' => $state ) );
			}
			$choice = sanitize_key( $_POST['access_scope'] ?? 'read' );
			$scope  = 'full' === $choice && 'write' === McpSettings::access() ? 'mcp' : 'mcp.read';
			$code   = bin2hex( random_bytes( 32 ) );
			try {
				OauthStore::save_code(
					$code,
					array(
						'client_id'      => $client_id,
						'user_id'        => get_current_user_id(),
						'redirect_uri'   => $redirect_uri,
						'code_challenge' => $challenge,
						'scope'          => $scope,
						'resource'       => OauthServer::resource_url(),
					)
				);
			} catch ( \RuntimeException ) {
				wp_die( esc_html__( 'The site is busy. Start the connection again from your AI app.', 'now-open-seo' ), '', array( 'response' => 503 ) );
			}
			self::redirect(
				$redirect_uri,
				array(
					'code'  => $code,
					'state' => $state,
					'iss'   => OauthServer::issuer(),
				)
			);
		}

		nocache_headers();
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'" );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=utf-8' );
		$user        = wp_get_current_user();
		$client_name = (string) ( $client['client_name'] ?? $client_id );
		$can_write   = 'write' === McpSettings::access();
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="utf-8" />
			<meta name="viewport" content="width=device-width, initial-scale=1" />
			<title><?php echo esc_html__( 'Authorize MCP Client', 'now-open-seo' ); ?></title>
			<style>
				body{font-family:system-ui,-apple-system,sans-serif;background:#f0f0f1;color:#1d2327;margin:0;padding:40px 16px}
				main{max-width:480px;margin:0 auto;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:24px}
				h1{font-size:20px;margin:0 0 12px}
				p{line-height:1.5;font-size:14px}
				.warn{background:#fcf9e8;border-left:4px solid #dba617;padding:10px 12px;margin:12px 0;font-size:13px}
				label{display:block;margin:8px 0;font-size:14px}
				.actions{display:flex;gap:8px;margin-top:20px}
				button{padding:8px 16px;border-radius:4px;border:1px solid #2271b1;cursor:pointer;font-size:14px}
				button.primary{background:#2271b1;color:#fff}
				button.secondary{background:#fff;color:#2271b1}
				code{background:#f0f0f1;padding:2px 4px;border-radius:3px;word-break:break-all}
			</style>
		</head>
		<body>
			<main>
				<h1><?php echo esc_html__( 'Connect AI assistant', 'now-open-seo' ); ?></h1>
				<p>
				<?php
				/* translators: 1: client name, 2: site name, 3: user name. */
				echo esc_html( sprintf( __( '%1$s wants to access NOW Open SEO on %2$s as %3$s.', 'now-open-seo' ), $client_name, get_bloginfo( 'name' ), $user->display_name ) );
				?>
				</p>
				<div class="warn"><?php echo esc_html__( 'Client names are self-reported and unverified. Only allow this if you initiated the connection.', 'now-open-seo' ); ?></div>
				<p><small><?php echo esc_html__( 'Redirect URI:', 'now-open-seo' ); ?> <code><?php echo esc_html( $redirect_uri ); ?></code></small></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=' . OauthServer::AUTH_ACTION ) ); ?>">
					<?php wp_nonce_field( 'now_open_seo_oauth_consent' ); ?>
					<input type="hidden" name="client_id" value="<?php echo esc_attr( $client_id ); ?>" />
					<input type="hidden" name="redirect_uri" value="<?php echo esc_attr( $redirect_uri ); ?>" />
					<input type="hidden" name="response_type" value="code" />
					<input type="hidden" name="state" value="<?php echo esc_attr( $state ); ?>" />
					<input type="hidden" name="code_challenge" value="<?php echo esc_attr( $challenge ); ?>" />
					<input type="hidden" name="code_challenge_method" value="S256" />
					<input type="hidden" name="resource" value="<?php echo esc_attr( $resource ); ?>" />
					<label><input type="radio" name="access_scope" value="read" checked /> <?php echo esc_html__( 'Read only (inspect SEO, content, redirects and Search Console)', 'now-open-seo' ); ?></label>
					<?php if ( $can_write ) : ?>
						<label><input type="radio" name="access_scope" value="full" /> <?php echo esc_html__( 'Read and change (allows editing SEO values, settings and redirects)', 'now-open-seo' ); ?></label>
					<?php endif; ?>
					<div class="actions">
						<button type="submit" name="allow" value="1" class="primary"><?php echo esc_html__( 'Allow', 'now-open-seo' ); ?></button>
						<button type="submit" name="deny" value="1" class="secondary"><?php echo esc_html__( 'Cancel', 'now-open-seo' ); ?></button>
					</div>
				</form>
			</main>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Native apps listen on a port chosen at run time (RFC 8252 §7.3).
	 */
	private static function without_loopback_port( string $uri ): string {
		return (string) preg_replace( '#^(http://(?:127\.0\.0\.1|\[::1\]|localhost)):\d+(?=[/?]|\z)#i', '$1', $uri );
	}

	/**
	 * @param array<string,string> $params
	 */
	private static function redirect( string $base, array $params ): never {
		$params = array_filter( $params, static fn( string $v ): bool => '' !== $v );
		$sep    = str_contains( $base, '?' ) ? '&' : '?';
		wp_redirect( $base . $sep . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- External registered OAuth redirect URI verified against client allowlist.
		exit;
	}
}
