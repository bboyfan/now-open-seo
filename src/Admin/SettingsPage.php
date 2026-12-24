<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Data\TemplateVariables;
use NowOpenSeo\Domain\Schema\OpeningHours;
use NowOpenSeo\Integration\McpServer;
use NowOpenSeo\Integration\WooCommerce\Feeds;

defined( 'ABSPATH' ) || exit;

/**
 * Settings screen on top of the core Settings API. A tab submits only its own
 * fields; the sanitizer keeps everything else.
 */
final class SettingsPage {

	public static function render(): void {
		$tabs    = self::tabs();
		$current = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects a tab.
		$current = isset( $tabs[ $current ] ) ? $current : 'general';

		echo '<div class="wrap"><h1>' . esc_html__( 'SEO settings', 'now-open-seo' ) . '</h1>';
		// Core prints saved notices only on its own settings screens.
		settings_errors();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $id => $tab ) {
			printf( '<a class="nav-tab %s" href="%s"%s>%s</a>', $id === $current ? 'nav-tab-active' : '', esc_url( Menu::url( 'settings', array( 'tab' => $id ) ) ), $id === $current ? ' aria-current="page"' : '', esc_html( $tab['title'] ) );
		}
		echo '</nav><form method="post" action="options.php">';
		settings_fields( 'now_open_seo' );
		foreach ( $tabs[ $current ]['groups'] as $group ) {
			if ( isset( $group['title'] ) ) {
				echo '<h2>' . esc_html( $group['title'] ) . '</h2>';
			}
			if ( isset( $group['help'] ) ) {
				echo '<p class="now-open-seo-help">' . wp_kses( $group['help'], array( 'code' => array(), 'a' => array( 'href' => array() ) ) ) . '</p>';
			}
			echo '<table class="form-table" role="presentation">';
			foreach ( $group['fields'] as $id => $field ) {
				self::field( $id, $field );
			}
			echo '</table>';
		}
		submit_button();
		echo '</form></div>';
	}

	/**
	 * @param array{0:string,1?:string,2?:string,3?:array<string,string>} $field Label, input type, help and choices.
	 */
	private static function field( string $id, array $field ): void {
		list( $label, $type, $help, $choices ) = $field + array( '', 'text', '', array() );
		$name  = Settings::OPTION . '[' . $id . ']';
		$value = Settings::text( $id );

		echo '<tr><th scope="row">';
		echo 'checkbox' === $type ? esc_html( $label ) : '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '</th><td>';
		switch ( $type ) {
			case 'checkbox':
				printf( '<input type="hidden" name="%1$s" value="0" /><label><input type="checkbox" name="%1$s" value="1" %2$s /> %3$s</label>', esc_attr( $name ), checked( Settings::enabled( $id ), true, false ), esc_html( $help ) );
				$help = '';
				break;
			case 'textarea':
				printf( '<textarea class="large-text" rows="4" id="%s" name="%s">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
				break;
			case 'select':
				printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( $choices as $choice => $text ) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( $choice ), selected( $value, (string) $choice, false ), esc_html( $text ) );
				}
				echo '</select>';
				break;
			case 'image':
				printf( '<input class="regular-text" type="url" id="%1$s" name="%2$s" value="%3$s" /> <button type="button" class="button" data-now-open-seo-media="%1$s">%4$s</button>', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), esc_html__( 'Choose image', 'now-open-seo' ) );
				break;
			default:
				printf( '<input class="%s" type="%s" id="%s" name="%s" value="%s" />', 'number' === $type ? 'small-text' : 'large-text', esc_attr( $type ), esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
		}
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * @return array<string,array{title:string,groups:array<int,array{title?:string,help?:string,fields:array<string,array<int,mixed>>}>}>
	 */
	private static function tabs(): array {
		$variables = array_map( static fn( string $name ): string => '<code>%%' . $name . ( str_ends_with( $name, ':' ) ? 'name' : '' ) . '%%</code>', array_merge( array( 'sep' ), TemplateVariables::names() ) );

		$tabs = array(
			'general'      => array(
				'title'  => __( 'General', 'now-open-seo' ),
				'groups' => array(
					array(
						/* translators: %s: list of template variables. */
						'help'   => sprintf( __( 'Titles and descriptions can use: %s', 'now-open-seo' ), implode( ' ', $variables ) ),
						'fields' => array(
							'separator'        => array( __( 'Separator', 'now-open-seo' ) ),
							'home_title'       => array( __( 'Home page title', 'now-open-seo' ) ),
							'home_description' => array( __( 'Home page description', 'now-open-seo' ), 'textarea' ),
						),
					),
				),
			),
			'content'      => array(
				'title'  => __( 'Content types', 'now-open-seo' ),
				'groups' => self::content_groups(),
			),
			'social'       => array(
				'title'  => __( 'Social', 'now-open-seo' ),
				'groups' => array(
					array(
						'fields' => array(
							'social_enabled'  => array( __( 'Social cards', 'now-open-seo' ), 'checkbox', __( 'Print Open Graph and X card tags', 'now-open-seo' ) ),
							'default_image'   => array( __( 'Default share image', 'now-open-seo' ), 'image', __( 'Used when a page has no image of its own. 1200 × 630 pixels works everywhere.', 'now-open-seo' ) ),
							'twitter_card'    => array(
								__( 'X card', 'now-open-seo' ),
								'select',
								'',
								array(
									'summary_large_image' => __( 'Large image', 'now-open-seo' ),
									'summary'             => __( 'Small image', 'now-open-seo' ),
								),
							),
							'twitter_site'    => array( __( 'X account', 'now-open-seo' ), 'text', __( 'For example @example', 'now-open-seo' ) ),
							'facebook_app_id' => array( __( 'Facebook app ID', 'now-open-seo' ) ),
						),
					),
				),
			),
			'organization' => array(
				'title'  => __( 'Structured data', 'now-open-seo' ),
				'groups' => self::organization_groups(),
			),
			'crawling'     => array(
				'title'  => __( 'Sitemaps and crawlers', 'now-open-seo' ),
				'groups' => array(
					array(
						'title'  => __( 'Sitemaps', 'now-open-seo' ),
						'fields' => array(
							'sitemap_enabled' => array( __( 'XML sitemap', 'now-open-seo' ), 'checkbox', __( 'List indexable content in /wp-sitemap.xml', 'now-open-seo' ) ),
							'sitemap_authors' => array( __( 'Authors', 'now-open-seo' ), 'checkbox', __( 'Include author archives', 'now-open-seo' ) ),
							'sitemap_media'   => array( __( 'Images and videos', 'now-open-seo' ), 'checkbox', __( 'List the images and videos of each page. YouTube, Vimeo and uploaded videos are recognized.', 'now-open-seo' ) ),
							'news_enabled'    => array( __( 'News sitemap', 'now-open-seo' ), 'checkbox', __( 'Serve posts of the last two days at /news-sitemap.xml for Google News', 'now-open-seo' ) ),
							'news_name'       => array( __( 'Publication name', 'now-open-seo' ), 'text', __( 'Leave empty to use the site title.', 'now-open-seo' ) ),
						),
					),
					array(
						'title'  => __( 'AI crawlers', 'now-open-seo' ),
						'fields' => array(
							'ai_search'    => array( __( 'AI search', 'now-open-seo' ), 'checkbox', __( 'Let AI assistants read and cite this site', 'now-open-seo' ) ),
							'ai_training'  => array( __( 'AI training', 'now-open-seo' ), 'checkbox', __( 'Let AI companies use this site to train models', 'now-open-seo' ) ),
							'llms_enabled' => array( __( 'llms.txt', 'now-open-seo' ), 'checkbox', __( 'Serve a content index for AI assistants at /llms.txt. Google Search does not use this file.', 'now-open-seo' ) ),
							'llms_intro'   => array( __( 'llms.txt introduction', 'now-open-seo' ), 'textarea' ),
						),
					),
					array(
						'title'  => 'robots.txt',
						'fields' => array(
							'robots_extra' => array( __( 'Extra rules', 'now-open-seo' ), 'textarea', __( 'Added to the end of robots.txt.', 'now-open-seo' ) ),
						),
					),
					array(
						'title'  => 'IndexNow',
						'fields' => array(
							'indexnow_enabled' => array( 'IndexNow', 'checkbox', __( 'Send the address of changed pages to api.indexnow.org, which notifies Bing, Yandex, Naver and others', 'now-open-seo' ) ),
						),
					),
				),
			),
			'redirects'    => array(
				'title'  => __( 'Redirects', 'now-open-seo' ),
				'groups' => array(
					array(
						'title'  => __( 'Addresses', 'now-open-seo' ),
						'fields' => array(
							'redirect_on_move'        => array( __( 'Changed addresses', 'now-open-seo' ), 'checkbox', __( 'Create a redirect when the address of published content changes', 'now-open-seo' ) ),
							'attachment_redirect'     => array( __( 'Attachment pages', 'now-open-seo' ), 'checkbox', __( 'Redirect pages that only show an uploaded file to the content that uses it, or to the file', 'now-open-seo' ) ),
							'strip_category_base'     => array( __( 'Category addresses', 'now-open-seo' ), 'checkbox', __( 'Remove /category/ from category addresses. The old addresses redirect. A category with the same address as a page or post keeps /category/.', 'now-open-seo' ) ),
							'redirect_ignored_params' => array( __( 'Ignored parameters', 'now-open-seo' ), 'textarea', __( 'Redirects match although an address carries these parameters. One name per line; * matches any ending.', 'now-open-seo' ) ),
						),
					),
					array(
						'title'  => __( 'Missing pages (404)', 'now-open-seo' ),
						'fields' => array(
							'log_404'      => array( __( '404 log', 'now-open-seo' ), 'checkbox', __( 'Count requests for missing pages. No visitor data is stored.', 'now-open-seo' ) ),
							'log_404_days' => array( __( 'Keep log entries for (days)', 'now-open-seo' ), 'number' ),
						),
					),
				),
			),
			'verification' => array(
				'title'  => __( 'Search engines', 'now-open-seo' ),
				'groups' => array(
					array(
						'title'  => __( 'Site verification', 'now-open-seo' ),
						'help'   => esc_html__( 'Paste the code or the whole meta tag.', 'now-open-seo' ),
						'fields' => array(
							'verify_google'    => array( 'Google' ),
							'verify_bing'      => array( 'Bing' ),
							'verify_yandex'    => array( 'Yandex' ),
							'verify_baidu'     => array( 'Baidu' ),
							'verify_naver'     => array( 'Naver' ),
							'verify_pinterest' => array( 'Pinterest' ),
						),
					),
					array(
						'title'  => 'Google Search Console',
						'fields' => array(
							'gsc_property' => array( __( 'Property', 'now-open-seo' ), 'text', __( 'For example https://example.com/ or sc-domain:example.com. Connect the account under Tools.', 'now-open-seo' ) ),
						),
					),
				),
			),
			'agents'       => array(
				'title'  => __( 'AI agents', 'now-open-seo' ),
				'groups' => array(
					array(
						'title'  => 'MCP',
						'help'   => self::mcp_help(),
						'fields' => array(
							'mcp_access' => array(
								__( 'Access', 'now-open-seo' ),
								'select',
								__( 'Each call also needs the WordPress permissions of the connected user.', 'now-open-seo' ),
								array(
									'off'   => __( 'Off', 'now-open-seo' ),
									'read'  => __( 'Read only', 'now-open-seo' ),
									'write' => __( 'Read and change', 'now-open-seo' ),
								),
							),
						),
					),
				),
			),
		);

		if ( class_exists( 'WooCommerce' ) ) {
			$tabs['shop'] = array(
				'title'  => __( 'Shop', 'now-open-seo' ),
				'groups' => array(
					array(
						'help'   => esc_html__( 'Products without a price, image or brand are left out of the feeds. The overview shows why.', 'now-open-seo' ),
						'fields' => array(
							'feed_google'       => array( 'Google Merchant Center', 'checkbox', home_url( Feeds::GOOGLE_PATH ) ),
							'feed_meta'         => array( __( 'Meta catalog', 'now-open-seo' ), 'checkbox', home_url( Feeds::META_PATH ) ),
							'feed_reviews'      => array( __( 'Google product reviews', 'now-open-seo' ), 'checkbox', home_url( Feeds::REVIEWS_PATH ) ),
							'feed_condition'    => array(
								__( 'Default condition', 'now-open-seo' ),
								'select',
								'',
								array(
									''            => __( 'Not set', 'now-open-seo' ),
									'new'         => __( 'New', 'now-open-seo' ),
									'refurbished' => __( 'Refurbished', 'now-open-seo' ),
									'used'        => __( 'Used', 'now-open-seo' ),
								),
							),
							'return_policy_url' => array( __( 'Return policy page', 'now-open-seo' ), 'url' ),
						),
					),
				),
			);
		}

		return $tabs;
	}

	private static function hours_help(): ?string {
		$unread = array_filter( Settings::lines( 'org_opening_hours' ), static fn( string $line ): bool => null === OpeningHours::parse( $line ) );

		/* translators: %s: list of lines the merchant typed. */
		return $unread ? sprintf( esc_html__( 'These opening hours are not understood and are left out: %s', 'now-open-seo' ), '<code>' . implode( '</code> <code>', array_map( 'esc_html', $unread ) ) . '</code>' ) : null;
	}

	private static function mcp_help(): string {
		if ( ! McpServer::adapter_active() ) {
			/* translators: %s: link to the MCP Adapter plugin. */
			return sprintf( esc_html__( 'AI assistants such as Claude can work with your SEO data after you install the official plugin %s.', 'now-open-seo' ), '<a href="' . esc_url( admin_url( 'plugin-install.php?s=mcp-adapter&tab=search&type=term' ) ) . '">MCP Adapter</a>' );
		}

		/* translators: 1: server address, 2: link to the application password form. */
		return sprintf( esc_html__( 'Connect your AI assistant to %1$s and sign in with your user name and an %2$s.', 'now-open-seo' ), '<code>' . esc_html( McpServer::url() ) . '</code>', '<a href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '">' . esc_html__( 'application password', 'now-open-seo' ) . '</a>' );
	}

	/**
	 * @return array<int,array{title:string,fields:array<string,array<int,mixed>>}>
	 */
	private static function content_groups(): array {
		$index  = array( __( 'Search engines', 'now-open-seo' ), 'checkbox', __( 'Allow indexing and list in the sitemap', 'now-open-seo' ) );
		$title  = array( __( 'Title', 'now-open-seo' ) );
		$text   = array( __( 'Description', 'now-open-seo' ) );
		$image  = array( __( 'Default share image', 'now-open-seo' ), 'image', __( 'Used when an item has no image of its own. Leave empty for the default of the whole site.', 'now-open-seo' ) );
		$groups = array();
		foreach ( ContentTypes::post_types() as $name => $type ) {
			$groups[] = array(
				'title'  => $type->labels->name,
				'fields' => array(
					"pt_{$name}_title"       => $title,
					"pt_{$name}_description" => $text,
					"pt_{$name}_index"       => $index,
					"pt_{$name}_image"       => $image,
					"pt_{$name}_schema"      => array( __( 'Structured data type', 'now-open-seo' ), 'select', '', array_combine( SeoMetaStore::SCHEMA_TYPES, SeoMetaStore::SCHEMA_TYPES ) ),
				),
			);
			if ( $type->has_archive && 'product' !== $name ) {
				$groups[] = array(
					/* translators: %s: post type name. */
					'title'  => sprintf( __( '%s archive', 'now-open-seo' ), $type->labels->name ),
					'fields' => array(
						"archive_{$name}_title"       => $title,
						"archive_{$name}_description" => $text,
						"archive_{$name}_index"       => $index,
						"archive_{$name}_image"       => $image,
					),
				);
			}
		}
		foreach ( ContentTypes::taxonomies() as $name => $taxonomy ) {
			$groups[] = array(
				'title'  => $taxonomy->labels->name,
				'fields' => array(
					"tax_{$name}_title"       => $title,
					"tax_{$name}_description" => $text,
					"tax_{$name}_index"       => $index,
					"tax_{$name}_image"       => $image,
				),
			);
		}
		$groups[] = array(
			'title'  => __( 'Author archives', 'now-open-seo' ),
			'fields' => array(
				'author_title'       => $title,
				'author_description' => $text,
				'author_index'       => array( $index[0], 'checkbox', __( 'Allow indexing', 'now-open-seo' ) ),
			),
		);
		$groups[] = array(
			'title'  => __( 'Date archives, search and 404', 'now-open-seo' ),
			'fields' => array(
				'date_title'     => array( __( 'Date archive title', 'now-open-seo' ) ),
				'date_index'     => array( __( 'Date archives', 'now-open-seo' ), 'checkbox', __( 'Allow indexing', 'now-open-seo' ) ),
				'search_title'   => array( __( 'Search results title', 'now-open-seo' ) ),
				'notfound_title' => array( __( '404 title', 'now-open-seo' ) ),
			),
		);

		return $groups;
	}

	/**
	 * @return array<int,array{title?:string,fields:array<string,array<int,mixed>>}>
	 */
	private static function organization_groups(): array {
		return array(
			array(
				'fields' => array(
					'schema_enabled' => array( __( 'Structured data', 'now-open-seo' ), 'checkbox', __( 'Print a schema.org graph on every page', 'now-open-seo' ) ),
				),
			),
			array(
				'title'  => __( 'Who publishes this site', 'now-open-seo' ),
				'fields' => array(
					'org_type'       => array(
						__( 'Type', 'now-open-seo' ),
						'select',
						'',
						array(
							'Organization'  => __( 'Organization', 'now-open-seo' ),
							'OnlineStore'   => __( 'Online store', 'now-open-seo' ),
							'LocalBusiness' => __( 'Local business', 'now-open-seo' ),
							'Store'         => __( 'Physical store', 'now-open-seo' ),
							'Restaurant'    => __( 'Restaurant', 'now-open-seo' ),
							'Person'        => __( 'Person', 'now-open-seo' ),
						),
					),
					'org_name'       => array( __( 'Name', 'now-open-seo' ), 'text', __( 'Leave empty to use the site title.', 'now-open-seo' ) ),
					'org_legal_name' => array( __( 'Legal name', 'now-open-seo' ) ),
					'org_logo'       => array( __( 'Logo', 'now-open-seo' ), 'image', __( 'Leave empty to use the site logo or icon.', 'now-open-seo' ) ),
					'org_email'      => array( __( 'E-mail', 'now-open-seo' ), 'email' ),
					'org_phone'      => array( __( 'Phone', 'now-open-seo' ), 'tel' ),
					'org_tax_id'     => array( __( 'Tax ID', 'now-open-seo' ) ),
					'org_same_as'    => array( __( 'Social profiles', 'now-open-seo' ), 'textarea', __( 'One full address per line.', 'now-open-seo' ) ),
				),
			),
			array(
				'title'  => __( 'Address', 'now-open-seo' ),
				'help'   => esc_html__( 'Local businesses, physical stores and restaurants need an address. Without one, the site is described as an organization.', 'now-open-seo' ),
				'fields' => array(
					'org_street'      => array( __( 'Street', 'now-open-seo' ) ),
					'org_locality'    => array( __( 'City', 'now-open-seo' ) ),
					'org_region'      => array( __( 'Region', 'now-open-seo' ) ),
					'org_postal_code' => array( __( 'Postal code', 'now-open-seo' ) ),
					'org_country'     => array( __( 'Country code', 'now-open-seo' ), 'text', __( 'Two letters, for example TW', 'now-open-seo' ) ),
				),
			),
			array(
				'title'  => __( 'Local business details', 'now-open-seo' ),
				'help'   => self::hours_help(),
				'fields' => array(
					'org_opening_hours' => array( __( 'Opening hours', 'now-open-seo' ), 'textarea', __( 'One line per rule, for example Mo-Fr 09:00-12:00, 13:00-18:00', 'now-open-seo' ) ),
					'org_price_range'   => array( __( 'Price range', 'now-open-seo' ) ),
					'org_latitude'      => array( __( 'Latitude', 'now-open-seo' ) ),
					'org_longitude'     => array( __( 'Longitude', 'now-open-seo' ) ),
				),
			),
		);
	}
}
