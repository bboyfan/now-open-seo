<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Mcp;

use NowOpenSeo\Data\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Access mode, adapter, address and what a client needs to connect.
 */
final class McpSettings {

	public const ROUTE_NAMESPACE = 'now-open-seo';
	public const ROUTE           = 'mcp';

	/**
	 * @return string off, read or write.
	 */
	public static function access(): string {
		return Settings::text( 'mcp_access' );
	}

	public static function adapter_active(): bool {
		// Not class_exists(): the class can still autoload shortly after the plugin was deactivated.
		return defined( 'WP_MCP_VERSION' );
	}

	public static function adapter_version(): string {
		return self::adapter_active() ? (string) WP_MCP_VERSION : '';
	}

	public static function url(): string {
		return rest_url( self::ROUTE_NAMESPACE . '/' . self::ROUTE );
	}

	public static function application_passwords_url(): string {
		return admin_url( 'profile.php#application-passwords-section' );
	}

	/**
	 * Credentials are placeholders: the plugin never sees an application password.
	 *
	 * @return array<string,array{label:string,snippet:string,instructions:string}> Keyed by client.
	 */
	public static function client_snippets(): array {
		$url    = self::url();
		$login  = wp_get_current_user()->user_login;
		// tr: some systems wrap long Base64 output.
		$encode = "printf '%s' '" . $login . ":<application-password>' | base64 | tr -d '\\n'";
		$basic  = '<result>';
		/* translators: %s: terminal command. */
		$hint   = sprintf( __( 'Replace <result> with what this command prints: %s', 'now-open-seo' ), $encode );
		$json   = static fn( array $server ): string => (string) wp_json_encode( array( 'mcpServers' => array( 'now-open-seo' => $server ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );

		return array(
			'claude-code'    => array(
				'label'        => 'Claude Code',
				'snippet'      => sprintf( "claude mcp add --transport http now-open-seo \"%s\" \\\n  --header \"Authorization: Basic $(%s)\"", $url, $encode ),
				'instructions' => __( 'Replace <application-password>, then run this in a terminal.', 'now-open-seo' ),
			),
			'claude-desktop' => array(
				'label'        => 'Claude Desktop',
				'snippet'      => $json(
					array(
						'command' => 'npx',
						'args'    => array( '-y', '@automattic/mcp-wordpress-remote@latest' ),
						'env'     => array(
							'WP_API_URL'      => $url,
							'WP_API_USERNAME' => $login,
							'WP_API_PASSWORD' => '<application-password>',
							'OAUTH_ENABLED'   => 'false',
						),
					)
				),
				'instructions' => __( 'Add this to claude_desktop_config.json, replace <application-password>, then quit and reopen Claude Desktop.', 'now-open-seo' ),
			),
			'cursor'         => array(
				'label'        => 'Cursor',
				'snippet'      => $json(
					array(
						'url'     => $url,
						'headers' => array( 'Authorization' => 'Basic ' . $basic ),
					)
				),
				'instructions' => __( 'Add a server under Tools & MCP and paste this.', 'now-open-seo' ) . ' ' . $hint,
			),
			'codex'          => array(
				'label'        => 'OpenAI Codex',
				'snippet'      => sprintf( "Name:      NOW Open SEO\nTransport: Streamable HTTP\nURL:       %s\nHeader:    Authorization: Basic %s", $url, $basic ),
				'instructions' => __( 'Under Settings, connect to a custom MCP with Streamable HTTP and enter the address and the Authorization header.', 'now-open-seo' ) . ' ' . $hint,
			),
			'http'           => array(
				'label'        => __( 'Any Streamable HTTP client', 'now-open-seo' ),
				'snippet'      => sprintf( "Endpoint:  %s\nTransport: Streamable HTTP\nHeader:    Authorization: Basic %s", $url, $basic ),
				'instructions' => __( 'The client must be able to send its own Authorization header.', 'now-open-seo' ) . ' ' . $hint,
			),
		);
	}
}
