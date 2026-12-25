<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Mcp\AbilitiesRegistrar;
use NowOpenSeo\Mcp\McpSettings;

defined( 'ABSPATH' ) || exit;

/**
 * Connection status and client instructions on the AI agents settings tab.
 */
final class McpPanel {

	public static function status(): void {
		$access = array(
			'off'   => __( 'Off', 'now-open-seo' ),
			'read'  => __( 'Read only', 'now-open-seo' ),
			'write' => __( 'Read and change', 'now-open-seo' ),
		)[ McpSettings::access() ] ?? '';

		self::row( __( 'Access', 'now-open-seo' ), esc_html( $access ) );
		self::row(
			'MCP Adapter',
			McpSettings::adapter_active()
				? esc_html( McpSettings::adapter_version() )
				/* translators: %s: link to the MCP Adapter plugin. */
				: sprintf( esc_html__( 'Not active. AI assistants can connect after you install the official plugin %s.', 'now-open-seo' ), '<a href="' . esc_url( admin_url( 'plugin-install.php?s=mcp-adapter&tab=search&type=term' ) ) . '">MCP Adapter</a>' )
		);
		self::row( __( 'Tools', 'now-open-seo' ), (string) count( AbilitiesRegistrar::names() ) );
		self::row( __( 'Server address', 'now-open-seo' ), '<code>' . esc_html( McpSettings::url() ) . '</code>' );
	}

	public static function clients(): void {
		/* translators: %s: link to the application password form. */
		Screen::help( sprintf( esc_html__( 'Every client signs in with your user name and an %s. Use one password per client, so you can revoke it on its own.', 'now-open-seo' ), '<a href="' . esc_url( McpSettings::application_passwords_url() ) . '">' . esc_html__( 'application password', 'now-open-seo' ) . '</a>' ) );
		foreach ( McpSettings::client_snippets() as $client ) {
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
	 * @param string $value Escaped HTML.
	 */
	private static function row( string $label, string $value ): void {
		echo '<div class="now-open-seo-field"><strong>' . esc_html( $label ) . '</strong><div>' . $value . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.
	}
}
