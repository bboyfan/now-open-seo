<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Data\ContentTypes;
use NowOpenSeo\Data\SeoMetaStore;
use NowOpenSeo\Data\Settings;
use NowOpenSeo\Domain\Schema\Entities;
use NowOpenSeo\Domain\Schema\OpeningHours;
use NowOpenSeo\Feature\TemplatePreview;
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

		Screen::open( 'settings', __( 'Settings', 'now-open-seo' ) );
		echo '<div class="now-open-seo-settings"><nav aria-label="' . esc_attr__( 'Settings sections', 'now-open-seo' ) . '">';
		foreach ( $tabs as $id => $tab ) {
			printf( '<a href="%s"%s><span class="dashicons dashicons-%s" aria-hidden="true"></span>%s</a>', esc_url( Menu::url( 'settings', array( 'tab' => $id ) ) ), $id === $current ? ' aria-current="page"' : '', esc_attr( $tab['icon'] ), esc_html( $tab['title'] ) );
		}
		echo '</nav><form method="post" action="options.php" data-now-open-seo-settings>';
		settings_fields( 'now_open_seo' );
		if ( isset( $tabs[ $current ]['help'] ) ) {
			Screen::help( $tabs[ $current ]['help'] );
		}
		foreach ( $tabs[ $current ]['groups'] as $group ) {
			self::group( $group );
		}
		echo '<div class="now-open-seo-savebar"><span role="status" data-changed="' . esc_attr__( 'You have unsaved changes.', 'now-open-seo' ) . '"></span>';
		submit_button( '', 'primary', 'submit', false );
		echo '</div></form></div>';
		Screen::close();
	}

	/**
	 * @param array{title?:string,help?:string,when?:string,example?:string,index?:string,fields?:array<string,array<int|string,mixed>>,render?:callable} $group
	 *        A group with an example folds; its summary shows the example title and whether search engines list it.
	 *        `render` prints content of its own after the fields.
	 */
	private static function group( array $group ): void {
		$when = isset( $group['when'] ) ? 'data-when="' . esc_attr( $group['when'] ) . '"' : '';
		if ( isset( $group['example'] ) ) {
			$listed = Settings::enabled( $group['index'] );
			printf(
				'<details class="now-open-seo-box"><summary><strong>%s</strong><span class="now-open-seo-fold-example">%s</span><span class="now-open-seo-pill is-%s">%s</span></summary>',
				esc_html( $group['title'] ),
				esc_html( TemplatePreview::render( $group['example'], Settings::text( $group['example'] ) ) ?? __( 'No content yet', 'now-open-seo' ) ),
				$listed ? 'good' : 'off',
				$listed ? esc_html__( 'In search', 'now-open-seo' ) : esc_html__( 'Hidden from search', 'now-open-seo' )
			);
		} else {
			Screen::open_card( $group['title'] ?? '', $group['help'] ?? '', $when );
		}
		foreach ( $group['fields'] ?? array() as $id => $field ) {
			self::field( $id, $field );
		}
		if ( isset( $group['render'] ) ) {
			$group['render']();
		}
		echo isset( $group['example'] ) ? '</details>' : '</section>';
	}

	/**
	 * @param array{0:string,1?:string,2?:string,3?:array<string,string>,when?:string,short?:bool} $field Label, input type, help,
	 *        choices, the setting (or setting=values) that makes the field useful, and whether values are short.
	 */
	private static function field( string $id, array $field ): void {
		list( $label, $type, $help, $choices ) = $field + array( '', 'text', '', array() );
		$name  = Settings::OPTION . '[' . $id . ']';
		$value = Settings::text( $id );

		printf( '<div class="now-open-seo-field%s"%s>', isset( $field['short'] ) ? ' is-short' : '', isset( $field['when'] ) ? ' data-when="' . esc_attr( $field['when'] ) . '"' : '' );
		if ( 'checkbox' === $type ) {
			printf(
				'<input type="hidden" name="%1$s" value="0" /><label class="now-open-seo-switch"><input type="checkbox" role="switch" name="%1$s" value="1" %2$s /><span><strong>%3$s</strong><small>%4$s</small></span></label></div>',
				esc_attr( $name ),
				checked( Settings::enabled( $id ), true, false ),
				esc_html( $label ),
				esc_html( $help )
			);
			return;
		}

		echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><div>';
		switch ( $type ) {
			case 'template':
			case 'template_long':
				TemplateField::render( $id, $name, $value, 'template_long' === $type );
				break;
			case 'textarea':
				printf( '<textarea rows="4" id="%s" name="%s">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
				break;
			case 'select':
				printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( $choices as $choice => $text ) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( $choice ), selected( $value, (string) $choice, false ), esc_html( $text ) );
				}
				echo '</select>';
				break;
			case 'separator':
				printf( '<div class="now-open-seo-separator"><input type="text" id="%s" name="%s" value="%s" maxlength="5" />', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
				foreach ( array( '–', '|', '·', '•', '›', '-' ) as $sign ) {
					printf( '<button type="button" class="button" data-value="%1$s">%1$s</button>', esc_html( $sign ) );
				}
				echo '</div>';
				break;
			case 'image':
				printf(
					'<div class="now-open-seo-picker"><img %7$salt="" %4$s /><input type="url" id="%1$s" name="%2$s" value="%3$s" /><button type="button" class="button" data-now-open-seo-media="%1$s">%5$s</button> <button type="button" class="button-link button-link-delete" data-now-open-seo-remove="%1$s" %4$s>%6$s</button></div>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_url( $value ),
					'' === $value ? 'hidden' : '',
					esc_html__( 'Choose image', 'now-open-seo' ),
					esc_html__( 'Remove', 'now-open-seo' ),
					'' === $value ? '' : 'src="' . esc_url( $value ) . '" '
				);
				break;
			default:
				$bounds  = isset( $field['min'] ) ? ' min="' . esc_attr( (string) $field['min'] ) . '"' : '';
				$bounds .= isset( $field['max'] ) ? ' max="' . esc_attr( (string) $field['max'] ) . '"' : '';
				printf( '<input type="%s" id="%s" name="%s" value="%s"%s />', esc_attr( $type ), esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), $bounds ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		}
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * @return array<string,array{title:string,icon:string,help?:string,groups:array<int,array<string,mixed>>}>
	 */
	private static function tabs(): array {
		$tabs = array(
			'general'      => array(
				'title'  => __( 'General', 'now-open-seo' ),
				'icon'   => 'admin-home',
				'groups' => array(
					array(
						'title'  => __( 'Home page', 'now-open-seo' ),
						'fields' => array(
							'home_title'       => array( __( 'Title', 'now-open-seo' ), 'template' ),
							'home_description' => array( __( 'Description', 'now-open-seo' ), 'template_long' ),
						),
					),
					array(
						'title'  => __( 'All titles', 'now-open-seo' ),
						'fields' => array(
							'separator' => array( __( 'Separator', 'now-open-seo' ), 'separator', __( 'Stands between the page title and the site title.', 'now-open-seo' ) ),
						),
					),
				),
			),
			'content'      => array(
				'title'  => __( 'Content types', 'now-open-seo' ),
				'icon'   => 'admin-page',
				'help'   => esc_html__( 'How titles and descriptions are built when a page has none of its own. The examples use your newest content.', 'now-open-seo' )
					/* translators: 1 and 2: template variables. */
					. ' ' . sprintf( esc_html__( 'Custom fields and taxonomies work too: %1$s and %2$s.', 'now-open-seo' ), '<code>%%meta:field%%</code>', '<code>%%tax:taxonomy%%</code>' ),
				'groups' => self::content_groups(),
			),
			'social'       => array(
				'title'  => __( 'Social', 'now-open-seo' ),
				'icon'   => 'share',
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
								'when' => 'social_enabled',
							),
							'twitter_site'    => array( __( 'X account', 'now-open-seo' ), 'text', __( 'For example @example', 'now-open-seo' ), 'when' => 'social_enabled' ),
							'facebook_app_id' => array( __( 'Facebook app ID', 'now-open-seo' ), 'when' => 'social_enabled' ),
						),
					),
				),
			),
			'organization' => array(
				'title'  => __( 'Your business', 'now-open-seo' ),
				'icon'   => 'store',
				'groups' => self::organization_groups(),
			),
			'crawling'     => array(
				'title'  => __( 'Sitemaps and crawlers', 'now-open-seo' ),
				'icon'   => 'networking',
				'groups' => array(
					array(
						'title'  => __( 'Sitemaps', 'now-open-seo' ),
						'fields' => array(
							'sitemap_enabled' => array( __( 'XML sitemap', 'now-open-seo' ), 'checkbox', __( 'List indexable content in /wp-sitemap.xml', 'now-open-seo' ) ),
							'sitemap_authors' => array( __( 'Authors', 'now-open-seo' ), 'checkbox', __( 'Include author archives', 'now-open-seo' ), 'when' => 'sitemap_enabled' ),
							'sitemap_media'   => array( __( 'Images and videos', 'now-open-seo' ), 'checkbox', __( 'List the images and videos of each page. YouTube, Vimeo and uploaded videos are recognized.', 'now-open-seo' ), 'when' => 'sitemap_enabled' ),
							'news_enabled'    => array( __( 'News sitemap', 'now-open-seo' ), 'checkbox', __( 'Serve posts of the last two days at /news-sitemap.xml for Google News', 'now-open-seo' ) ),
							'news_name'       => array( __( 'Publication name', 'now-open-seo' ), 'text', __( 'Leave empty to use the site title.', 'now-open-seo' ), 'when' => 'news_enabled' ),
						),
					),
					array(
						'title'  => __( 'AI crawlers', 'now-open-seo' ),
						'fields' => array(
							'ai_search'           => array( __( 'AI search', 'now-open-seo' ), 'checkbox', __( 'Let AI assistants read and cite this site', 'now-open-seo' ) ),
							'ai_training'         => array( __( 'AI training', 'now-open-seo' ), 'checkbox', __( 'Let AI companies use this site to train models', 'now-open-seo' ) ),
							'llms_enabled'        => array( __( 'llms.txt', 'now-open-seo' ), 'checkbox', __( 'Serve a content index for AI assistants at /llms.txt. Google Search does not use this file.', 'now-open-seo' ) ),
							'llms_intro'          => array( __( 'llms.txt introduction', 'now-open-seo' ), 'textarea', 'when' => 'llms_enabled' ),
							'agent_ready_enabled' => array( __( 'Agent readiness', 'now-open-seo' ), 'checkbox', __( 'Send Link headers and /.well-known discovery files, and answer ?format=md or Accept: text/markdown with Markdown; password-protected, locked and noindex content is left out. robots.txt gets a Content-Signal line that always allows search and follows the AI search and AI training switches above.', 'now-open-seo' ) ),
						),
					),
					array(
						'title'  => __( 'Media and dates', 'now-open-seo' ),
						'fields' => array(
							'clean_filename'       => array( __( 'Clean uploaded filenames', 'now-open-seo' ), 'checkbox', __( 'Normalize accents, spaces and special symbols on new uploads while keeping CJK characters.', 'now-open-seo' ) ),
							'freeze_modified_date' => array( __( 'Freeze modified date globally', 'now-open-seo' ), 'checkbox', __( 'Keep post modified dates unchanged when saving unless a custom date is set.', 'now-open-seo' ) ),
						),
					),
					array(
						'title'  => __( 'SEO alerts', 'now-open-seo' ),
						'fields' => array(
							'seo_alerts_enabled'    => array( __( 'Daily health alerts', 'now-open-seo' ), 'checkbox', __( 'Check once a day that the home page, robots.txt and the XML sitemap can be crawled, and send an e-mail when something newly fails. A check that cannot be completed, for example after a timeout, sends nothing.', 'now-open-seo' ) ),
							'seo_alerts_recipients' => array( __( 'Recipients', 'now-open-seo' ), 'text', __( 'Comma-separated e-mail addresses. Leave empty for the site admin e-mail.', 'now-open-seo' ), 'when' => 'seo_alerts_enabled' ),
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
				'icon'   => 'randomize',
				'groups' => array(
					array(
						'title'  => __( 'Redirects', 'now-open-seo' ),
						'fields' => array(
							'redirect_on_move'        => array( __( 'Changed addresses', 'now-open-seo' ), 'checkbox', __( 'Create a redirect when the address of published content changes', 'now-open-seo' ) ),
							'redirect_ignored_params' => array( __( 'Ignored parameters', 'now-open-seo' ), 'textarea', __( 'Redirects match although an address carries these parameters. One name per line; * matches any ending.', 'now-open-seo' ) ),
						),
					),
					array(
						'title'  => __( 'URL cleanup', 'now-open-seo' ),
						'help'   => esc_html__( 'Old addresses redirect to the short ones. A page, post or product with the same address keeps it; the category or tag then keeps its long address.', 'now-open-seo' ),
						'fields' => array_merge(
							array(
								'strip_category_base' => array( __( 'Categories', 'now-open-seo' ), 'checkbox', __( 'Remove /category/ from category addresses', 'now-open-seo' ) ),
								'strip_tag_base'      => array( __( 'Tags', 'now-open-seo' ), 'checkbox', __( 'Remove /tag/ from tag addresses', 'now-open-seo' ) ),
							),
							class_exists( 'WooCommerce' ) ? array(
								'strip_product_cat_base' => array( __( 'Product categories', 'now-open-seo' ), 'checkbox', __( 'Remove /product-category/ from product category addresses', 'now-open-seo' ) ),
								'strip_product_tag_base' => array( __( 'Product tags', 'now-open-seo' ), 'checkbox', __( 'Remove /product-tag/ from product tag addresses', 'now-open-seo' ) ),
							) : array(),
							array(
								'attachment_redirect' => array( __( 'Attachment pages', 'now-open-seo' ), 'checkbox', __( 'Redirect pages that only show an uploaded file to the content that uses it, or to the file', 'now-open-seo' ) ),
								'strip_replytocom'    => array( __( 'Comment replies', 'now-open-seo' ), 'checkbox', __( 'Redirect ?replytocom= addresses to the page itself', 'now-open-seo' ) ),
							)
						),
					),
					array(
						'title'  => __( 'Missing pages (404)', 'now-open-seo' ),
						'fields' => array(
							'log_404'      => array( __( '404 log', 'now-open-seo' ), 'checkbox', __( 'Count requests for missing pages. No visitor data is stored.', 'now-open-seo' ) ),
							'log_404_days' => array( __( 'Keep log entries for (days)', 'now-open-seo' ), 'number', 'when' => 'log_404', 'min' => 1, 'max' => 365 ),
						),
					),
				),
			),
			'verification' => array(
				'title'  => __( 'Search engines', 'now-open-seo' ),
				'icon'   => 'yes-alt',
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
							'verify_facebook'  => array( 'Facebook' ),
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
				'icon'   => 'superhero',
				'groups' => array(
					array(
						'title'  => __( 'Connection status', 'now-open-seo' ),
						'render' => array( McpPanel::class, 'status' ),
					),
					array(
						'title'  => 'MCP',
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
							'mcp_builtin_enabled' => array( __( 'Built-in MCP server', 'now-open-seo' ), 'checkbox', __( 'Serve Streamable HTTP directly at /wp-json/now-open-seo-mcp/v1 without needing the MCP Adapter plugin.', 'now-open-seo' ) ),
							'mcp_oauth_enabled'   => array( __( 'OAuth 2.1 login', 'now-open-seo' ), 'checkbox', __( 'Allow remote AI clients (such as claude.ai) to connect with OAuth 2.1 + PKCE S256 over HTTPS.', 'now-open-seo' ), 'when' => 'mcp_builtin_enabled' ),
						),
					),
					array(
						'title'  => __( 'Connect a client', 'now-open-seo' ),
						'render' => array( McpPanel::class, 'clients' ),
					),
				),
			),
		);

		if ( class_exists( 'WooCommerce' ) ) {
			$tabs['shop'] = array(
				'title'  => __( 'Shop', 'now-open-seo' ),
				'icon'   => 'cart',
				'groups' => array(
					array(
						'title'  => __( 'Product feeds', 'now-open-seo' ),
						'help'   => esc_html__( 'Products without a price, image or brand are left out of the feeds. The overview shows why.', 'now-open-seo' ),
						'fields' => array(
							'feed_google'   => array( 'Google Merchant Center', 'checkbox', home_url( Feeds::GOOGLE_PATH ) ),
							'feed_meta'     => array( __( 'Meta catalog', 'now-open-seo' ), 'checkbox', home_url( Feeds::META_PATH ) ),
							'feed_reviews'  => array( __( 'Google product reviews', 'now-open-seo' ), 'checkbox', home_url( Feeds::REVIEWS_PATH ) ),
							'feed_condition'=> array(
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
						),
					),
					array(
						'title'  => __( 'Return policy', 'now-open-seo' ),
						'help'   => esc_html__( 'Shown to Google with your products.', 'now-open-seo' ),
						'fields' => array(
							'return_policy_url'      => array( __( 'Return policy page', 'now-open-seo' ), 'url' ),
							'return_policy_country'  => array( __( 'Return policy country', 'now-open-seo' ), 'text', __( 'Two letters, for example TW. Defaults to the business or shop country.', 'now-open-seo' ), 'short' => true ),
							'return_policy_category' => array(
								__( 'Return window', 'now-open-seo' ),
								'select',
								'',
								array(
									''              => __( 'Not set', 'now-open-seo' ),
									'finite'        => __( 'Fixed number of days', 'now-open-seo' ),
									'unlimited'     => __( 'Unlimited', 'now-open-seo' ),
									'not_permitted' => __( 'Returns not accepted', 'now-open-seo' ),
								),
							),
							'return_policy_days'     => array( __( 'Return days', 'now-open-seo' ), 'number', '', array(), 'when' => 'return_policy_category=finite', 'short' => true, 'min' => 1, 'max' => 365 ),
							'return_policy_method'   => array(
								__( 'Return method', 'now-open-seo' ),
								'select',
								'',
								array(
									''         => __( 'Not set', 'now-open-seo' ),
									'mail'     => __( 'By mail', 'now-open-seo' ),
									'in_store' => __( 'In store', 'now-open-seo' ),
									'kiosk'    => __( 'At a kiosk', 'now-open-seo' ),
								),
								'when' => 'return_policy_category=finite,unlimited',
							),
							'return_policy_fees'     => array(
								__( 'Return fees', 'now-open-seo' ),
								'select',
								'',
								array(
									''                  => __( 'Not set', 'now-open-seo' ),
									'free'              => __( 'Free return', 'now-open-seo' ),
									'customer_shipping' => __( 'Customer pays return shipping', 'now-open-seo' ),
								),
								'when' => 'return_policy_category=finite,unlimited',
							),
							'return_policy_refund'   => array(
								__( 'Refund type', 'now-open-seo' ),
								'select',
								'',
								array(
									''         => __( 'Not set', 'now-open-seo' ),
									'full'     => __( 'Full refund', 'now-open-seo' ),
									'credit'   => __( 'Store credit', 'now-open-seo' ),
									'exchange' => __( 'Exchange', 'now-open-seo' ),
								),
								'when' => 'return_policy_category=finite,unlimited',
							),
						),
					),
					array(
						'title'  => __( 'Delivery time', 'now-open-seo' ),
						'help'   => esc_html__( 'Shown to Google with your shipping costs. Leave empty when it varies.', 'now-open-seo' ),
						'fields' => array(
							'handling_days_min' => array( __( 'Preparation, at least (days)', 'now-open-seo' ), 'number', 'short' => true, 'min' => 0, 'max' => 365 ),
							'handling_days_max' => array( __( 'Preparation, at most (days)', 'now-open-seo' ), 'number', 'short' => true, 'min' => 0, 'max' => 365 ),
							'transit_days_min'  => array( __( 'Delivery, at least (days)', 'now-open-seo' ), 'number', 'short' => true, 'min' => 0, 'max' => 365 ),
							'transit_days_max'  => array( __( 'Delivery, at most (days)', 'now-open-seo' ), 'number', 'short' => true, 'min' => 0, 'max' => 365 ),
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

	/**
	 * @return array<int,array{title:string,fields:array<string,array<int,mixed>>}>
	 */
	private static function content_groups(): array {
		$index  = array( __( 'Search engines', 'now-open-seo' ), 'checkbox', __( 'Allow indexing and list in the sitemap', 'now-open-seo' ) );
		$title  = array( __( 'Title', 'now-open-seo' ), 'template' );
		$text   = array( __( 'Description', 'now-open-seo' ), 'template_long' );
		$image  = array( __( 'Default share image', 'now-open-seo' ), 'image', __( 'Used when an item has no image of its own. Leave empty for the default of the whole site.', 'now-open-seo' ) );
		$groups = array();
		foreach ( ContentTypes::post_types() as $name => $type ) {
			$groups[] = array(
				'title'   => $type->labels->name,
				'example' => "pt_{$name}_title",
				'index'   => "pt_{$name}_index",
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
					'title'   => sprintf( __( '%s archive', 'now-open-seo' ), $type->labels->name ),
					'example' => "archive_{$name}_title",
					'index'   => "archive_{$name}_index",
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
				'title'   => $taxonomy->labels->name,
				'example' => "tax_{$name}_title",
				'index'   => "tax_{$name}_index",
				'fields' => array(
					"tax_{$name}_title"       => $title,
					"tax_{$name}_description" => $text,
					"tax_{$name}_index"       => $index,
					"tax_{$name}_image"       => $image,
				),
			);
		}
		$groups[] = array(
			'title'   => __( 'Author archives', 'now-open-seo' ),
			'example' => 'author_title',
			'index'   => 'author_index',
			'fields' => array(
				'author_title'       => $title,
				'author_description' => $text,
				'author_index'       => array( $index[0], 'checkbox', __( 'Allow indexing', 'now-open-seo' ) ),
			),
		);
		$groups[] = array(
			'title'  => __( 'Date archives, pagination, search and 404', 'now-open-seo' ),
			'fields' => array(
				'date_title'     => array( __( 'Date archive title', 'now-open-seo' ), 'template' ),
				'date_index'     => array( __( 'Date archives', 'now-open-seo' ), 'checkbox', __( 'Allow indexing', 'now-open-seo' ) ),
				'paged_noindex'  => array( __( 'Paginated archives', 'now-open-seo' ), 'checkbox', __( 'Hide page 2 and beyond from search engines (noindex)', 'now-open-seo' ) ),
				'search_title'   => array( __( 'Search results title', 'now-open-seo' ), 'template' ),
				'notfound_title' => array( __( '404 title', 'now-open-seo' ), 'template' ),
			),
		);

		return $groups;
	}

	/**
	 * @return array<int,array{title?:string,fields:array<string,array<int,mixed>>}>
	 */
	private static function organization_groups(): array {
		$org_types   = implode( ',', array_diff( Settings::ORG_TYPES, array( 'Person' ) ) );
		$local_types = implode( ',', Entities::LOCAL_TYPES );

		return array(
			array(
				'fields' => array(
					'schema_enabled' => array( __( 'Structured data', 'now-open-seo' ), 'checkbox', __( 'Print a schema.org graph on every page', 'now-open-seo' ) ),
				),
			),
			array(
				'title'  => __( 'Who publishes this site', 'now-open-seo' ),
				'fields' => array(
					'org_type'           => array(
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
					'org_name'           => array( __( 'Name', 'now-open-seo' ), 'text', __( 'Leave empty to use the site title.', 'now-open-seo' ) ),
					'org_alternate_name' => array( __( 'Alternate name', 'now-open-seo' ), 'text', __( 'Brand short name or former name.', 'now-open-seo' ) ),
					'org_description'    => array( __( 'Description', 'now-open-seo' ), 'textarea' ),
					'org_legal_name'     => array( __( 'Legal name', 'now-open-seo' ), 'text', '', array(), 'when' => 'org_type=' . $org_types ),
					'org_logo'           => array( __( 'Logo', 'now-open-seo' ), 'image', __( 'Leave empty to use the site logo or icon.', 'now-open-seo' ) ),
					'org_email'          => array( __( 'E-mail', 'now-open-seo' ), 'email' ),
					'org_phone'          => array( __( 'Phone', 'now-open-seo' ), 'tel', 'short' => true ),
					'org_tax_id'         => array( __( 'Tax ID', 'now-open-seo' ), 'text', '', array(), 'short' => true, 'when' => 'org_type=' . $org_types ),
					'org_iso6523'        => array( __( 'ISO 6523 code', 'now-open-seo' ), 'text', __( 'Optional international organization identifier.', 'now-open-seo' ), array(), 'short' => true, 'when' => 'org_type=' . $org_types ),
					'org_same_as'        => array( __( 'Social profiles', 'now-open-seo' ), 'textarea', __( 'One full address per line.', 'now-open-seo' ) ),
				),
			),
			array(
				'title'  => __( 'Address', 'now-open-seo' ),
				'help'   => esc_html__( 'Local businesses, physical stores and restaurants need an address. Without one, the site is described as an organization.', 'now-open-seo' ),
				'fields' => array(
					'org_street'      => array( __( 'Street', 'now-open-seo' ) ),
					'org_locality'    => array( __( 'City', 'now-open-seo' ) ),
					'org_region'      => array( __( 'Region', 'now-open-seo' ) ),
					'org_postal_code' => array( __( 'Postal code', 'now-open-seo' ), 'short' => true ),
					'org_country'     => array( __( 'Country code', 'now-open-seo' ), 'text', __( 'Two letters, for example TW', 'now-open-seo' ), 'short' => true ),
				),
			),
			array(
				'title'  => __( 'Local business details', 'now-open-seo' ),
				'when'   => 'org_type=' . $local_types,
				'help'   => self::hours_help(),
				'fields' => array(
					'org_opening_hours' => array( __( 'Opening hours', 'now-open-seo' ), 'textarea', __( 'One line per rule, for example Mo-Fr 09:00-12:00, 13:00-18:00', 'now-open-seo' ) ),
					'org_price_range'          => array( __( 'Price range', 'now-open-seo' ), 'short' => true ),
					'org_latitude'             => array( __( 'Latitude', 'now-open-seo' ), 'short' => true ),
					'org_longitude'            => array( __( 'Longitude', 'now-open-seo' ), 'short' => true ),
					'org_cuisine'              => array( __( 'Cuisine', 'now-open-seo' ), 'text', '', array(), 'when' => 'org_type=Restaurant' ),
					'org_menu'                 => array( __( 'Menu URL', 'now-open-seo' ), 'url', '', array(), 'when' => 'org_type=Restaurant' ),
					'org_accepts_reservations' => array( __( 'Accepts reservations', 'now-open-seo' ), 'text', __( 'Yes, No or a reservation URL.', 'now-open-seo' ), array(), 'when' => 'org_type=Restaurant' ),
				),
			),
		);
	}
}
