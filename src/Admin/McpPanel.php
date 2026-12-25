<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Mcp\AbilitiesRegistrar;
use NowOpenSeo\Mcp\BuiltinServer;
use NowOpenSeo\Mcp\McpSettings;
use NowOpenSeo\Mcp\OauthServer;
use NowOpenSeo\Mcp\OauthStore;

defined( 'ABSPATH' ) || exit;

/**
 * Connection status, connected apps and client instructions on the AI agents
 * settings tab.
 */
final class McpPanel {

	public static function status(): void {
		self::row( __( 'Access', 'now-open-seo' ), esc_html( self::access_labels()[ McpSettings::access() ] ?? '' ) );
		if ( ! McpSettings::abilities_available() ) {
			self::row( 'WordPress Abilities API', esc_html__( 'Not available. Requires WordPress 6.9 or newer.', 'now-open-seo' ) );
		}
		// The built-in server needs no adapter, so a missing one is not a problem to report.
		if ( McpSettings::adapter_active() || ! BuiltinServer::is_enabled() ) {
			self::row(
				'MCP Adapter',
				McpSettings::adapter_active()
					? esc_html( McpSettings::adapter_version() )
					/* translators: %s: link to the MCP Adapter plugin. */
					: sprintf( esc_html__( 'Not active. AI assistants can connect after you install the official plugin %s.', 'now-open-seo' ), self::adapter_link() )
			);
		}
		$tool_count = ( McpSettings::abilities_available() || BuiltinServer::is_enabled() ) ? count( AbilitiesRegistrar::names() ) : 0;
		self::row( __( 'Tools', 'now-open-seo' ), (string) $tool_count );
		$endpoint = McpSettings::endpoint();
		self::row( __( 'Server address', 'now-open-seo' ), null === $endpoint ? esc_html__( 'None yet', 'now-open-seo' ) : '<code>' . esc_html( $endpoint ) . '</code>' );
		if ( BuiltinServer::is_enabled() ) {
			self::row( __( 'OAuth 2.1', 'now-open-seo' ), OauthServer::is_enabled() ? esc_html__( 'Enabled', 'now-open-seo' ) : esc_html__( 'Off', 'now-open-seo' ) );
		}
		self::connections();
	}

	public static function clients(): void {
		$clients = McpSettings::client_snippets();
		if ( ! $clients ) {
			Screen::help(
				'off' === McpSettings::access()
					? esc_html__( 'AI access is off. Set Access to Read only or Read and change, then save, to get a server address.', 'now-open-seo' )
					/* translators: %s: link to the MCP Adapter plugin. */
					: sprintf( esc_html__( 'No server is running yet. Turn on Built-in MCP server above and save, or install and activate the %s plugin.', 'now-open-seo' ), self::adapter_link() )
			);
			return;
		}
		/* translators: %s: link to the application password form. */
		Screen::help( sprintf( esc_html__( 'Clients that ask for a password sign in with your user name and an %s. Use one password per client, so you can revoke it on its own.', 'now-open-seo' ), '<a href="' . esc_url( McpSettings::application_passwords_url() ) . '">' . esc_html__( 'application password', 'now-open-seo' ) . '</a>' ) );
		foreach ( $clients as $client ) {
			printf(
				'<details class="now-open-seo-client"><summary>%s</summary><p>%s</p><pre>%s</pre><button type="button" class="button" data-copy="%s">%s</button></details>',
				esc_html( $client['label'] ),
				esc_html( $client['instructions'] ),
				esc_html( $client['snippet'] ),
				esc_attr( $client['snippet'] ),
				esc_html__( 'Copy', 'now-open-seo' )
			);
		}
	}

	/**
	 * Apps connected with OAuth, for administrators to see and revoke.
	 */
	private static function connections(): void {
		$connections = current_user_can( 'manage_options' ) ? OauthStore::connections() : array();
		if ( ! $connections ) {
			return;
		}
		$access = self::access_labels();
		echo '<h3>' . esc_html__( 'Connected apps', 'now-open-seo' ) . '</h3><table class="widefat striped"><thead><tr><th>' . esc_html__( 'App', 'now-open-seo' ) . '</th><th>' . esc_html__( 'User', 'now-open-seo' ) . '</th><th>' . esc_html__( 'Access', 'now-open-seo' ) . '</th><th>' . esc_html__( 'Connected', 'now-open-seo' ) . '</th><td></td></tr></thead><tbody>';
		foreach ( $connections as $connection ) {
			$user = get_userdata( $connection['user_id'] );
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td><button type="submit" class="button" form="now-open-seo-revoke-%s">%s</button></td></tr>',
				esc_html( $connection['client_name'] ),
				esc_html( $user ? $user->display_name : '' ),
				esc_html( $access[ 'mcp' === $connection['scope'] ? 'write' : 'read' ] ),
				esc_html( wp_date( get_option( 'date_format' ), $connection['created_at'] ) ),
				esc_attr( $connection['conn_id'] ),
				esc_html__( 'Revoke', 'now-open-seo' )
			);
		}
		echo '</tbody></table>';
		// The panel sits inside the settings form and forms cannot nest, so the Revoke forms follow it.
		add_action(
			'admin_footer',
			static function () use ( $connections ): void {
				foreach ( $connections as $connection ) {
					Actions::open_form( 'oauth_revoke', 'id="now-open-seo-revoke-' . esc_attr( $connection['conn_id'] ) . '"' );
					printf( '<input type="hidden" name="user_id" value="%d" /><input type="hidden" name="conn_id" value="%s" /></form>', (int) $connection['user_id'], esc_attr( $connection['conn_id'] ) );
				}
			}
		);
	}

	/**
	 * @return array<string,string> Labels keyed by access mode.
	 */
	private static function access_labels(): array {
		return array(
			'off'   => __( 'Off', 'now-open-seo' ),
			'read'  => __( 'Read only', 'now-open-seo' ),
			'write' => __( 'Read and change', 'now-open-seo' ),
		);
	}

	private static function adapter_link(): string {
		return '<a href="' . esc_url( admin_url( 'plugin-install.php?s=mcp-adapter&tab=search&type=term' ) ) . '">MCP Adapter</a>';
	}

	/**
	 * @param string $value Escaped HTML.
	 */
	private static function row( string $label, string $value ): void {
		echo '<div class="now-open-seo-field"><strong>' . esc_html( $label ) . '</strong><div>' . $value . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.
	}
}
