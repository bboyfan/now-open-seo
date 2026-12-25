<?php
/**
 * Domain tests. No WordPress and no dependencies: `php tests/domain.php`.
 * If a Domain class starts calling WordPress, this run fails.
 */

define( 'ABSPATH', __DIR__ );
spl_autoload_register( static fn( string $name ) => require dirname( __DIR__ ) . '/src/' . str_replace( '\\', '/', substr( $name, 11 ) ) . '.php' );
error_reporting( E_ALL );
set_error_handler( static fn( int $level, string $message, string $file, int $line ) => ( error_reporting() & $level ) ? throw new ErrorException( $message, 0, $level, $file, $line ) : true );

use NowOpenSeo\Domain\Analysis\ContentAnalyzer;
use NowOpenSeo\Domain\Commerce\GoogleMerchantFeed;
use NowOpenSeo\Domain\Commerce\Gtin;
use NowOpenSeo\Domain\Commerce\Product;
use NowOpenSeo\Domain\Commerce\ReviewsFeed;
use NowOpenSeo\Domain\Commerce\Variant;
use NowOpenSeo\Domain\Crawl\AiCrawlerPolicy;
use NowOpenSeo\Domain\Crawl\IndexNow;
use NowOpenSeo\Domain\Crawl\PageMedia;
use NowOpenSeo\Domain\Import\SettingsMap;
use NowOpenSeo\Domain\Meta\PageFacts;
use NowOpenSeo\Domain\Meta\SeoOverrides;
use NowOpenSeo\Domain\Meta\SeoResolver;
use NowOpenSeo\Domain\Meta\SiteDefaults;
use NowOpenSeo\Domain\Meta\TitleTemplate;
use NowOpenSeo\Domain\Redirect\RedirectRule;
use NowOpenSeo\Domain\Schema\Entities;
use NowOpenSeo\Domain\Schema\JsonLd;
use NowOpenSeo\Domain\Schema\OpeningHours;
use NowOpenSeo\Domain\Schema\ProductEntity;
use NowOpenSeo\Domain\Text;
use NowOpenSeo\Domain\Url;

$failures = 0;
$count    = 0;
$same     = static function ( mixed $expected, mixed $actual, string $label ) use ( &$failures, &$count ): void {
	++$count;
	if ( $expected !== $actual ) {
		++$failures;
		echo "FAIL {$label}\n  expected " . var_export( $expected, true ) . "\n  actual   " . var_export( $actual, true ) . "\n";
	}
};

// Text.
$same( 8, Text::width( '搜尋 SEO' ), 'CJK takes two columns' );
$same( 5, Text::word_count( '搜尋引擎 optimization' ), 'CJK characters count as words' );
$same( '你好…', Text::truncate( '你好世界', 6 ), 'truncate never splits a CJK character' );
$same( 'one two…', Text::truncate( 'one two three', 11 ), 'truncate keeps whole Latin words' );
$same( 'A & B', Text::plain( '<style>x{}</style><p>A &amp;  B</p><script>alert(1)</script>' ), 'plain drops code and markup' );

// Url.
$same( null, Url::http( 'javascript:alert(1)' ), 'reject script URLs' );
$same( null, Url::http( 'https://user:pw@example.com/' ), 'reject credentials' );
$same( 'https://a.test/x.jpg', Url::public_image( '/x.jpg', 'https://a.test/shop/' ), 'relative image uses the origin' );
$same( null, Url::public_image( 'http://a.test/x.jpg', 'https://a.test/' ), 'no HTTP image on an HTTPS site' );
$same( null, Url::public_image( 'https://s3.test/x.jpg?X-Amz-Signature=1', 'https://a.test/' ), 'no signed image' );
$same( null, Url::public_image( '//cdn.test/x.jpg', 'https://a.test/' ), 'no protocol-relative image' );

// Overrides.
$same( array( 'title' => '0', 'robots_index' => false ), SeoOverrides::from_array( array( 'title' => ' 0 ', 'og_title' => ' ', 'robots_index' => '0', 'robots_follow' => true, 'junk' => 1 ) )->to_array(), 'normalize overrides' );
$same( array( 'a', 'b', 'c' ), SeoOverrides::from_array( array( 'focus_keywords' => 'a, b，c、a' ) )->keywords(), 'split keywords' );

// Resolver.
$site = new SiteDefaults( 'Site', 'https://a.test/', 'Site text', 'https://a.test/site.jpg' );
$page = new PageFacts( 'Page', 'https://a.test/page/', 'Page text' );
$seo  = SeoResolver::resolve( $page, $site, SeoOverrides::from_array( array( 'title' => 'Manual', 'og_title' => 'Share', 'og_image' => 'https://a.test/x.jpg?token=1' ) ) );
$same( array( 'Manual', 'Share', 'Share' ), array( $seo->title, $seo->og['title'], $seo->twitter['title'] ), 'X falls back to the share title, then the title' );
$same( 'https://a.test/site.jpg', $seo->og['image'], 'unusable image falls through' );
$same( array( 'title' => 'override', 'description' => 'page', 'og_image' => 'site' ), array_intersect_key( $seo->sources, array( 'title' => 1, 'description' => 1, 'og_image' => 1 ) ), 'report the source' );
$seo = SeoResolver::resolve( $page, $site, SeoOverrides::from_array( array( 'canonical' => 'nonsense', 'robots_index' => true ) ) );
$same( array( 'https://a.test/page/', array( 'canonical_invalid' ) ), array( $seo->canonical, $seo->warnings ), 'invalid canonical falls back with a warning' );
$seo = SeoResolver::resolve( $page, new SiteDefaults( 'Site', 'https://a.test/', indexable: false ), SeoOverrides::from_array( array( 'robots_index' => true ) ) );
$same( false, $seo->robots['index'], 'a page cannot undo a site-wide noindex' );

// Templates.
$values = array( 'title' => 'T', 'sitename' => 'S', 'page' => '', 'meta:' => static fn( string $key ): string => 'Price_X' === $key ? '5' : '' );
$same( 'T – S', TitleTemplate::render( '%%title%% %%page%% %%sep%% %%sitename%%', $values, '–' ), 'empty variables leave no gap' );
$same( 'T', TitleTemplate::render( '%%sep%% %%title%% %%sep%% %%unknown%% %%sep%%', $values, '|' ), 'dangling separators disappear' );
$same( '5', TitleTemplate::render( '%%meta:Price_X%%', $values, '-' ), 'arguments keep their case' );
$same( '100% off', TitleTemplate::render( '100% off', $values, '-' ), 'plain percent signs stay' );

// JSON-LD.
$json = JsonLd::graph( array( array( '@type' => 'Thing', 'name' => '</script><b>&', 'empty' => '', 'list' => array( null, '' ), 'zero' => 0, 'no' => false ), null ) );
$same( false, str_contains( $json, '</script>' ), 'JSON-LD cannot close the script element' );
$same( array( '@type' => 'Thing', 'name' => '</script><b>&', 'zero' => 0, 'no' => false ), json_decode( $json, true )['@graph'][0], 'JSON-LD drops only empty values' );
$same( null, JsonLd::parse( '{"name":"no type"}' ), 'custom nodes need a type' );
$same( 'Event', JsonLd::parse( '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Event"}</script>' )[0]['@type'], 'accept pasted script' );

// Shipping.
$service    = array( 'id' => '1', 'name' => 'Post', 'pickup' => false, 'country' => 'TW', 'currency' => 'TWD', 'rate' => 60.0, 'free_from' => 1000.0, 'decimals' => 0 );
$conditions = Entities::shipping_service( 'https://a.test/', $service )['shippingConditions'];
$same( array( 999.0, 1000.0, 0.0 ), array( $conditions[0]['orderValue']['maxValue'], $conditions[1]['orderValue']['minValue'], $conditions[1]['shippingRate']['value'] ), 'free shipping threshold splits into two conditions' );
$same( 99.99, Entities::shipping_service( 'https://a.test/', array( 'free_from' => 100.0, 'decimals' => 2, 'currency' => 'USD' ) + $service )['shippingConditions'][0]['orderValue']['maxValue'], 'threshold follows currency decimals' );

// Products.
$variant = static fn( string $id, ?string $price = '10.50' ): Variant => new Variant( $id, 'Shirt ' . $id, 'https://a.test/shirt/?v=' . $id, $price, '12.00', 'in_stock', sku: 'S' . $id, attributes: array( 'color' => 'Red' ) );
$simple  = ProductEntity::build( new Product( '1', 'Shirt', 'https://a.test/shirt/', 'USD', array( $variant( '1' ) ) ) );
$same( array( 'Product', '10.50', false ), array( $simple['@type'], $simple['offers']['price'], isset( $simple['aggregateRating'] ) ), 'simple product' );
$group = ProductEntity::build( new Product( '1', 'Shirt', 'https://a.test/shirt/', 'USD', array( $variant( '2' ), $variant( '3', null ) ), true ) );
$same( array( 'ProductGroup', array( 'https://schema.org/color' ), 'Red', null ), array( $group['@type'], $group['variesBy'], $group['hasVariant'][0]['color'], $group['hasVariant'][1]['offers'] ), 'variant group' );
foreach ( array( '4006381333931' => true, '4006381333932' => false, '96385074' => true, '2012345678900' => false, '0000000000000' => false, 'abc' => false ) as $gtin => $valid ) {
	$same( $valid, Gtin::is_valid( (string) $gtin ), 'GTIN ' . $gtin );
}

// Crawlers and IndexNow.
$same( '', AiCrawlerPolicy::robots_rules( true, true ), 'no rules when everything is allowed' );
$rules = AiCrawlerPolicy::robots_rules( true, false );
$same( array( true, false ), array( str_contains( $rules, "User-agent: GPTBot\n" ), str_contains( $rules, 'OAI-SearchBot' ) ), 'block training only' );
$payloads = IndexNow::payloads( 'k', 'https://a.test/indexnow-key.txt', array( 'https://a.test/1', 'https://a.test/1', 'https://b.test/2' ) );
$same( array( array( 'host' => 'a.test', 'key' => 'k', 'keyLocation' => 'https://a.test/indexnow-key.txt', 'urlList' => array( 'https://a.test/1' ) ) ), $payloads, 'only own, unique URLs' );
$same( 2, count( IndexNow::payloads( 'k', 'https://a.test/k', array_map( static fn( int $i ): string => 'https://a.test/' . $i, range( 1, 1001 ) ) ) ), 'batches of 1000' );
$same( array(), IndexNow::changed_urls( null, null ), 'nothing public, nothing to submit' );
$same( true, IndexNow::key( 's', 'https://a.test/' ) !== IndexNow::key( 's', 'https://b.test/' ), 'key depends on the address' );

// Redirects.
$rule = static fn( string $source, string $target, string $match = 'exact', int $status = 301 ): RedirectRule => new RedirectRule( $source, $target, $status, $match );
$same( '/new', $rule( '/old/', '/new' )->resolve( '/OLD' ), 'case and trailing slash do not matter' );
$same( '/new?utm=1#x', $rule( '/old', '/new#x' )->resolve( '/old/', 'utm=1' ), 'keep campaign parameters before the fragment' );
$same( null, $rule( '/old', '/new' )->resolve( '/older' ), 'exact means exact' );
$same( '/new', $rule( '/?p=5', '/new' )->resolve( '/', 'p=5' ), 'match a query source' );
$same( null, $rule( '/?p=5', '/new' )->resolve( '/', 'p=6' ), 'other query does not match' );
$same( '/b/Child/', $rule( '/a', '/b/', 'prefix' )->resolve( '/a/Child/' ), 'prefix keeps the rest' );
$same( null, $rule( '/a', '/b', 'prefix' )->resolve( '/ab' ), 'prefix stops at a segment' );
$same( '/item/42', $rule( '^/product-(\d+)/?$', '/item/$1', 'regex' )->resolve( '/product-42/' ), 'regex groups' );
$same( '/new', $rule( '/舊頁面', '/new' )->resolve( '/%E8%88%8A%E9%A0%81%E9%9D%A2/' ), 'encoded and readable paths are the same' );
$same( array( 'loop', 'target_missing', 'source_invalid', 'regex_invalid', 'source_invalid', null ), array( $rule( '/a/', '/A' )->error(), $rule( '/a', '' )->error(), $rule( '.*', '/x', 'regex' )->error(), $rule( '(', '/x', 'regex' )->error(), $rule( '/', '/x', 'prefix' )->error(), $rule( '/a', '', 'exact', 410 )->error() ), 'reject unusable rules' );

// Analysis.
$seo    = SeoResolver::resolve( new PageFacts( '高山烏龍茶怎麼泡：水溫、時間與茶葉份量完整說明', 'https://a.test/oolong/' ), $site, SeoOverrides::from_array( array() ) );
$result = ContentAnalyzer::analyze( $seo, '<h2>高山烏龍茶</h2><h4>x</h4><p>高山烏龍茶' . str_repeat( '泡茶的方法', 80 ) . '</p><img src="a"><img src="b" alt=""><a href="/tea/">a</a><a href="https://b.test/">b</a>', array( '烏龍茶' ), 'https://a.test' );
$status = array_column( $result['checks'], 'status', 'id' );
$same( array( 'good', 'good', 'warn', 'bad', 'good', 'good' ), array( $status['title_length'], $status['content_length'], $status['heading_order'], $status['image_alt'], $status['keyword_title'], $status['internal_links'] ), 'analyze Chinese content' );
$latin = ContentAnalyzer::analyze( $seo, '<p>category</p>', array( 'cat' ), 'https://a.test' );
$same( 'bad', array_column( $latin['checks'], 'status', 'id' )['keyword_content'], 'Latin keywords match whole words' );

// Redirects: ignored parameters.
$ignored = array( 'utm_*', 'FBCLID' );
$same( array( 'p=5&q=%E8%8C%B6+a', 'UTM_Source=x%20y&fbclid=1&utm%5Fid' ), RedirectRule::split_query( 'p=5&UTM_Source=x%20y&q=%E8%8C%B6+a&fbclid=1&utm%5Fid', $ignored ), 'wildcard, case, encoded names, order and encoding kept' );
$same( array( 'fbclid2=1&autm_x=2', '' ), RedirectRule::split_query( 'fbclid2=1&autm_x=2', $ignored ), 'only the end of a pattern is open' );
$same( array( 'utm_source=x&b=2', '' ), RedirectRule::split_query( 'utm_source=x&b=2', array() ), 'nothing ignored' );
$same( '/new?utm_source=x', $rule( '/?p=5', '/new' )->resolve( '/', 'p=5', 'utm_source=x' ), 'query source passes on only the ignored part' );
$same( '/new?a=1&utm_source=x', $rule( '/old', '/new' )->resolve( '/old', 'a=1', 'utm_source=x' ), 'other sources pass on both parts' );
$same( '/new?to=1', $rule( '/old', '/new?to=1' )->resolve( '/old', 'a=1', 'utm_source=x' ), 'a target query wins' );
$same( '/new?utm_source=x', $rule( '^/old/?$', '/new', 'regex' )->resolve( '/old/', '', 'utm_source=x' ), 'a regex quantifier is not a query' );

// Google price, variant and feed rules.
$sale    = new Variant( '7', 'Cup', 'https://a.test/cup/', '80', '100', 'in_stock', sale_ends: '2026-12-31T23:59:59+08:00', sale_starts: '2026-12-01T00:00:00+08:00', options: array( 'Flavor' => 'Mint', 'Empty' => '' ) );
$full    = new Variant( '8', 'Cup', 'https://a.test/cup/', '100', '100', 'in_stock', sale_ends: '2026-12-31T23:59:59+08:00' );
$cup     = static fn( Variant ...$variants ): Product => new Product( '6', 'Cup', 'https://a.test/cup/', 'TWD', $variants, true, images: array( 'https://a.test/cup.jpg' ), brand: 'Acme', no_identifier: true );
$nodes   = JsonLd::compact( ProductEntity::build( $cup( $sale, $full, new Variant( '9', 'Cup', 'https://a.test/cup/', '0.00', '0.00', 'in_stock' ) ) ) );
$offers  = array_column( $nodes['hasVariant'], 'offers' );
$same( 2, count( $offers ), 'no offer for a zero price' );
$same( array( '@type' => 'UnitPriceSpecification', 'priceType' => 'https://schema.org/StrikethroughPrice', 'price' => '100', 'priceCurrency' => 'TWD' ), $offers[0]['priceSpecification'], 'sale shows the original price struck through' );
$same( array( '80', '2026-12-01T00:00:00+08:00', '2026-12-31T23:59:59+08:00' ), array( $offers[0]['price'], $offers[0]['validFrom'], $offers[0]['priceValidUntil'] ), 'sale price and period' );
$same( array(), array_intersect_key( $offers[1], array( 'priceSpecification' => 1, 'validFrom' => 1, 'priceValidUntil' => 1 ) ), 'no sale facts without a discount' );
$same( array( array( '@type' => 'PropertyValue', 'name' => 'Flavor', 'value' => 'Mint' ) ), $nodes['hasVariant'][0]['additionalProperty'], 'other options are additional properties' );
$same( array( false, false ), array( isset( $nodes['variesBy'] ), isset( $nodes['hasVariant'][1]['additionalProperty'] ) ), 'other options stay out of variesBy' );

$reviews = ReviewsFeed::render( 'Shop', array( array( 'id' => '1', 'author' => 'A', 'date' => '2026-12-01T00:00:00+08:00', 'content' => 'Good', 'rating' => 5, 'verified' => true, 'language' => 'en', 'product' => new Product( '6', 'Cup', 'https://a.test/cup/', 'TWD', array( $sale, $full ) ) ) ) );
$same( array( true, true ), array( str_contains( $reviews, '/product/2.5/product_reviews.xsd' ), str_contains( $reviews, '<version>2.5</version>' ) ), 'review feed schema 2.5' );
$same( true, str_contains( $reviews, "<product_ids>\n<offer_ids>\n<offer_id>7</offer_id>\n<offer_id>8</offer_id>\n</offer_ids>\n</product_ids>" ), 'reviews name the merchant feed item IDs' );

$rates = array( array( 'country' => 'TW', 'service' => 'Post', 'price' => '80', 'free_from' => 100.0 ), array( 'country' => 'JP', 'service' => 'Air', 'price' => '300', 'free_from' => null ) );
$items = explode( '</item>', GoogleMerchantFeed::items( $cup( $sale, $full, new Variant( '10', 'Cup', 'https://a.test/cup/', '100', '100', 'in_stock', ships: false ) ), $rates ) );
$group = static fn( string $country, string $service, string $price ): string => "<g:shipping>\n<g:country>{$country}</g:country>\n<g:service>{$service}</g:service>\n<g:price>{$price}</g:price>\n</g:shipping>\n";
$same( true, str_contains( $items[0], $group( 'TW', 'Post', '80 TWD' ) . $group( 'JP', 'Air', '300 TWD' ) ), 'one shipping group per rate' );
$same( true, str_contains( $items[1], $group( 'TW', 'Post', '0 TWD' ) . $group( 'JP', 'Air', '300 TWD' ) ), 'free only where the threshold is reached' );
$same( false, str_contains( $items[2], 'g:shipping' ), 'no shipping for what does not ship' );
$same( true, str_contains( $items[0], '<g:sale_price_effective_date>2026-12-01T00:00:00+08:00/2026-12-31T23:59:59+08:00</g:sale_price_effective_date>' ), 'sale period in the feed' );
$same( false, str_contains( $items[1], 'sale_price' ), 'no sale period without a discount' );

// Sitemap media.
$origin = 'https://a.test/';
$same( array( 'https://a.test/a.jpg?w=1&h=2', 'https://b.test/b.jpg' ), PageMedia::images( '<!-- <img src="/old.jpg"> --><a href="/x"><img alt="1 > 0 src=no.jpg" data-src="/lazy.jpg" src="/a.jpg?w=1&amp;h=2"></a><img src=\'https://b.test/b.jpg\'><img src="https://a.test/a.jpg?w=1&#038;h=2"><img src="data:image/gif;base64,x">', $origin ), 'images are absolute, unique and in order' );
$youtube = array( 'thumbnail' => 'https://i.ytimg.com/vi/dQw4w9WgXc_/hqdefault.jpg', 'content' => null, 'player' => 'https://www.youtube.com/embed/dQw4w9WgXc_' );
foreach ( array( 'https://www.youtube.com/watch?v=dQw4w9WgXc_', 'https://m.youtube.com/watch?t=1&amp;v=dQw4w9WgXc_', 'https://youtu.be/dQw4w9WgXc_?si=x', 'https://youtube.com/embed/dQw4w9WgXc_', 'https://www.youtube.com/shorts/dQw4w9WgXc_', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXc_' ) as $address ) {
	$same( array( $youtube ), PageMedia::videos( "<p>\n{$address}\n</p>", $origin ), 'YouTube address ' . $address );
}
$same( array( $youtube ), PageMedia::videos( '<iframe title="v" src="//www.youtube.com/embed/dQw4w9WgXc_?rel=0"></iframe>', $origin ), 'YouTube iframe' );
$same( array(), PageMedia::videos( '<p><a href="https://youtu.be/dQw4w9WgXc_">https://youtu.be/dQw4w9WgXc_</a></p><div data-url="https://youtu.be/dQw4w9WgXc_">https://www.youtube.com/embed/videoseries?list=x https://youtu.be/short</div>', $origin ), 'links, attributes and playlists are not videos' );
$same( array( $youtube ), PageMedia::videos( "<!-- wp:embed {\"url\":\"https://www.youtube.com/watch?v=dQw4w9WgXc_\"} --><figure class=\"wp-block-embed\"><div class=\"wp-block-embed__wrapper\">\nhttps://www.youtube.com/watch?v=dQw4w9WgXc_\n</div></figure><!-- /wp:embed -->", $origin ), 'a block embed counts once' );
$vimeo = array( 'thumbnail' => null, 'content' => null, 'player' => 'https://player.vimeo.com/video/76979871' );
$same( array( $vimeo ), PageMedia::videos( 'https://vimeo.com/76979871 <iframe src="https://player.vimeo.com/video/76979871?h=1"></iframe>', $origin ), 'Vimeo' );
$same(
	array( array( 'thumbnail' => 'https://a.test/p.jpg', 'content' => 'https://a.test/v.mp4', 'player' => null ), $vimeo ),
	PageMedia::videos( '<video controls poster="/p.jpg"><source src="/v.mp4" type="video/mp4"><source src="/v.webm"></video><p>https://vimeo.com/76979871</p>', $origin ),
	'self-hosted video uses its first source and poster'
);

// Robots limits.
$limits = SeoResolver::resolve( $page, $site, SeoOverrides::from_array( array( 'max_snippet' => '0', 'max_image_preview' => 'large', 'unavailable_after' => '2027-01-31', 'robots_imageindex' => false ) ) )->limits;
$same( array( 'max-snippet' => '0', 'unavailable_after' => '2027-01-31' ), $limits, 'limits that a restriction already covers are left out' );

// Local business.
$place   = array( 'type' => 'Store', 'name' => 'Shop', 'opening_hours' => array( 'Mo-Fr 09:00-12:00, 13:00-18:00', 'nonsense', '週六、日 10:00～24:00' ) );
$publish = Entities::publisher( 'https://a.test/', $place + array( 'address' => array( 'street' => 'Road 1' ) ) );
$hours   = $publish['openingHoursSpecification'];
$same( array( 'Store', 3, 'Friday', '13:00:00', array( 'Saturday', 'Sunday' ), '23:59:00' ), array( $publish['@type'], count( $hours ), $hours[0]['dayOfWeek'][4], $hours[1]['opens'], $hours[2]['dayOfWeek'], $hours[2]['closes'] ), 'opening hours in English and Chinese' );
$publish = Entities::publisher( 'https://a.test/', $place );
$same( array( 'Organization', false ), array( $publish['@type'], isset( $publish['openingHoursSpecification'] ) ), 'no local business without an address' );
$days = static fn( string $line ): ?array => OpeningHours::parse( $line )[0]['dayOfWeek'] ?? null;
$same( array( array( 'Monday', 'Saturday', 'Sunday' ), 7, 7, null, null, null ), array( $days( 'Sa-Mo 9:00-17:00' ), count( $days( '09:00-18:00' ) ), count( $days( '每天 09:00-18:00' ) ), $days( 'Mo-Xx 09:00-18:00' ), $days( 'Mo 25:00-26:00' ), $days( 'Mo-Fr' ) ), 'day ranges and unreadable lines' );

// Subheadings and image sizes.
$checks = static fn( string $html, array $sizes = array() ): array => array_column( ContentAnalyzer::analyze( $seo, $html, array( '烏龍茶' ), 'https://a.test', $sizes )['checks'], 'status', 'id' );
$same( array( 'good', 'warn', null ), array( $checks( '<h2>高山<b>烏龍茶</b></h2>' )['keyword_subheading'], $checks( '<h3>水溫</h3>' )['keyword_subheading'], $checks( '<p>x</p>' )['keyword_subheading'] ?? null ), 'keyword in a subheading' );
$same( array( 'warn', 'good', null ), array( $checks( '', array( 400000, 10 ) )['image_weight'], $checks( '', array( 10 ) )['image_weight'], $checks( '' )['image_weight'] ?? null ), 'heavy images' );

// Addresses that WordPress does not embed.
$videos = static fn( string $html ): int => count( PageMedia::videos( $html, 'https://a.test/' ) );
$url    = 'https://youtu.be/dQw4w9WgXcQ';
$same( array( 1, 1, 1, 0, 0, 0 ), array( $videos( "a\n{$url}\nb" ), $videos( "<p class=\"x\">{$url}</p>" ), $videos( "[embed]{$url}[/embed]" ), $videos( "<p>See {$url} now</p>" ), $videos( "<code>{$url}</code>" ), $videos( "<a href=\"{$url}\">{$url}</a>" ) ), 'only standalone addresses are videos' );

// Site-wide settings of other SEO plugins.
$ours     = array(
	'home_title'    => '%%sitename%% %%page%% %%sep%% %%tagline%%',
	'pt_post_title' => '%%title%% %%page%% %%sep%% %%sitename%%',
);
$settings = static function ( string $source, array $options ) use ( $ours ): array {
	$found = SettingsMap::convert( $source, $options, $ours );
	ksort( $found );
	return $found;
};
$sorted   = static function ( array $expected ): array {
	ksort( $expected );
	return $expected;
};

$same(
	$sorted(
		array(
			'separator'                => '|',
			'home_description'         => '%%tagline%% here',
			'pt_page_title'            => '%%title%% only',
			'pt_page_index'            => false,
			'tax_category_description' => '%%term_description%%',
			'archive_product_title'    => 'All %%title%%',
			'author_index'             => false,
			'search_title'             => '%%search%%',
			'org_type'                 => 'Store',
			'org_name'                 => 'Tea & Co',
			'org_same_as'              => "https://facebook.com/tea\nhttps://x.com/teaco\nhttps://a.test/one\nhttps://a.test/two",
			'twitter_site'             => '@teaco',
			'twitter_card'             => 'summary_large_image',
			'pt_post_image'            => 'https://a.test/post.jpg',
			'verify_google'            => '<meta name="google-site-verification" content="abcd1234" />',
			'strip_category_base'      => true,
		)
	),
	$settings(
		'seopress',
		array(
			'seopress_titles_option_name'   => array(
				'seopress_titles_sep'                     => '|',
				'seopress_titles_home_site_title'         => '%%sitetitle%% %%sep%% %%tagline%%',
				'seopress_titles_home_site_desc'          => '%%tagline%% here',
				'seopress_titles_single_titles'           => array(
					'post' => array( 'title' => '%%post_title%% %%sep%% %%sitetitle%%', 'description' => '' ),
					'page' => array( 'title' => '%%post_title%% only', 'noindex' => '1' ),
				),
				'seopress_titles_tax_titles'              => array( 'category' => array( 'description' => '%%_category_description%%' ) ),
				'seopress_titles_archive_titles'          => array( 'product' => array( 'title' => 'All %%archive_title%%' ) ),
				'seopress_titles_archives_author_noindex' => '1',
				'seopress_titles_archives_search_title'   => '%%search_keywords%%',
			),
			'seopress_social_option_name'   => array(
				'seopress_social_knowledge_type'        => 'ClothingStore',
				'seopress_social_knowledge_name'        => 'Tea &amp; Co',
				'seopress_social_accounts_facebook'     => 'https://facebook.com/tea',
				'seopress_social_accounts_twitter'      => 'teaco',
				'seopress_social_accounts_extra'        => "https://a.test/one\r\nhttps://a.test/two",
				'seopress_social_twitter_card_img_size' => 'large',
				'seopress_social_facebook_img_cpt'      => array( 'post' => array( 'url' => 'https://a.test/post.jpg' ) ),
			),
			'seopress_advanced_option_name' => array(
				'seopress_advanced_advanced_google'       => '<meta name="google-site-verification" content="abcd1234" />',
				'seopress_advanced_advanced_category_url' => '1',
			),
		)
	),
	'SEOPress settings'
);

$same(
	$sorted(
		array(
			'separator'             => '|',
			'pt_page_title'         => '%%title%% only',
			'pt_post_index'         => false,
			'archive_product_title' => '%%post_type_plural%% list',
			'tax_post_tag_index'    => false,
			'date_index'            => false,
			'org_type'              => 'Organization',
			'org_name'              => 'Tea',
			'org_logo'              => 'https://a.test/logo.png',
			'default_image'         => 'https://a.test/share.jpg',
			'twitter_site'          => '@teaco',
			'org_same_as'           => "https://facebook.com/tea\nhttps://a.test/other",
			'verify_bing'           => 'bing1234',
			'strip_category_base'   => true,
		)
	),
	$settings(
		'yoast',
		array(
			'wpseo_titles' => array(
				'separator'               => 'sc-pipe',
				'title-home-wpseo'        => '%%sitename%% %%sep%% %%sitedesc%%',
				'title-post'              => '%%title%% %%sep%% %%sitename%%',
				'title-page'              => '%%title%% only',
				'noindex-post'            => true,
				'noindex-page'            => false,
				'title-ptarchive-product' => '%%pt_plural%% list',
				'noindex-tax-post_tag'    => true,
				'noindex-archive-wpseo'   => true,
				'company_or_person'       => 'company',
				'company_name'            => 'Tea',
				'company_logo'            => 'https://a.test/logo.png',
				'stripcategorybase'       => true,
			),
			'wpseo_social' => array(
				'og_default_image'  => 'https://a.test/share.jpg',
				'twitter_site'      => 'teaco',
				'facebook_site'     => 'https://facebook.com/tea',
				'other_social_urls' => array( 'https://a.test/other' ),
			),
			'wpseo'        => array( 'msverify' => 'bing1234', 'googleverify' => '' ),
		)
	),
	'Yoast settings'
);

$same(
	$sorted(
		array(
			'separator'             => '»',
			'pt_page_title'         => '%%title%% only',
			'pt_post_index'         => false,
			'archive_product_title' => '%%title%% list',
			'author_index'          => false,
			'org_type'              => 'Restaurant',
			'org_street'            => 'Road 1',
			'org_country'           => 'TW',
			'org_phone'             => '+886 2 1234',
			'org_price_range'       => '$$',
			'org_legal_name'        => 'Tea Ltd',
			'twitter_card'          => 'summary',
			'verify_pinterest'      => 'pin12345',
			'strip_category_base'   => true,
		)
	),
	$settings(
		'rankmath',
		array(
			'rank-math-options-titles'  => array(
				'title_separator'          => '&raquo;',
				'pt_post_title'            => '%title% %sep% %sitename%',
				'pt_post_custom_robots'    => 'on',
				'pt_post_robots'           => array( 'noindex' ),
				'pt_page_title'            => '%title% only',
				'pt_page_custom_robots'    => 'off',
				'pt_page_robots'           => array( 'noindex' ),
				'pt_product_archive_title' => '%title% list',
				'author_custom_robots'     => 'on',
				'author_robots'            => array( 'noindex' ),
				'date_archive_robots'      => array( 'index' ),
				'knowledgegraph_type'      => 'company',
				'local_business_type'      => 'FastFoodRestaurant',
				'local_address'            => array( 'streetAddress' => 'Road 1', 'addressCountry' => 'TW' ),
				'phone_numbers'            => array( array( 'type' => 'sales', 'number' => '+886 2 1234' ) ),
				'price_range'              => '$$',
				'additional_info'          => array( array( 'type' => 'legalName', 'value' => 'Tea Ltd' ) ),
				'twitter_card_type'        => 'summary_card',
			),
			'rank-math-options-general' => array( 'pinterest_verify' => 'pin12345', 'strip_category_base' => 'on' ),
		)
	),
	'Rank Math settings'
);

// Phase 1-3 regression tests.
$same( 'one two…', Text::truncate( 'one two three', 8 ), 'truncate never exceeds limit on Latin word boundary' );
$same( 4, Text::width( 'ー＄' ), 'width counts katakana prolonged sound mark and fullwidth symbols as 2' );
$same( 1, preg_match( '//u', Text::utf8( "o\xFFk" ) ), 'utf8 scrubs invalid byte sequences into valid UTF-8' );
$same( 'http://nonsense', Url::http( 'http://nonsense' ), 'single-label hosts are valid site addresses' );
$same( 'http://localhost:8080/a', Url::http( 'http://localhost:8080/a' ), 'allow localhost with port' );
$same( 'https://a.test', Url::origin( 'https://a.test:443/shop/' ), 'origin strips default HTTPS port' );
$same( '/shop/tea?a=1', Url::relative( 'https://a.test/shop/tea?a=1', 'https://a.test/' ), 'relative extracts own path and query' );
$same( null, Url::relative( 'https://b.test/tea', 'https://a.test/' ), 'relative ignores foreign origin' );
$same( array( '-1', '0', null ), array( SeoOverrides::valid_limit( '-1' ), SeoOverrides::valid_limit( '0' ), SeoOverrides::valid_limit( '-2' ) ), 'valid_limit accepts -1 and non-negative integers' );
$same( array( '2027-01-31', '2027-01-31T23:59:59+08:00', null ), array( SeoOverrides::valid_unavailable_after( '2027-01-31' ), SeoOverrides::valid_unavailable_after( '2027-01-31T23:59:59+08:00' ), SeoOverrides::valid_unavailable_after( '2027-01-31T23:59:59' ) ), 'valid_unavailable_after accepts date and ISO 8601 with timezone' );
$same( array(), SeoResolver::resolve( $page, $site, SeoOverrides::from_array( array( 'robots_index' => false, 'max_snippet' => '50' ) ) )->limits, 'noindex clears snippet limits' );
$same( 'none', SeoResolver::resolve( new PageFacts( 'Missing', '', '' ), $site, SeoOverrides::from_array( array() ) )->sources['canonical'], 'empty canonical reports none' );
$same( 'T S', TitleTemplate::render( '%%title%% %%sep%% %%sitename%%', $values, '' ), 'empty separator leaves no broken spacing' );
$same( 'loop', $rule( '/a#sec', '/a' )->error(), 'fragment does not hide redirect loop' );
$same( 'source_invalid', $rule( '/a?x=1', '/b', 'prefix' )->error(), 'prefix source rejects query string' );
$same( 'invalid', $rule( '/a', '//evil.test/x' )->error(), 'redirect rejects protocol-relative target' );
$same( 'invalid', $rule( '/a', 'javascript:alert(1)' )->error(), 'redirect rejects javascript target' );
$same( '/item/10/$50', $rule( '^/p/(\d+)/(\d+)/(\d+)/(\d+)/(\d+)/(\d+)/(\d+)/(\d+)/(\d+)/(\d+)$', '/item/$10/$50', 'regex' )->resolve( '/p/1/2/3/4/5/6/7/8/9/10' ), 'regex $10 works without eating literal $50' );
$same( '/b/child?x=1#top', $rule( '/a', '/b?x=1#top', 'prefix' )->resolve( '/a/child' ), 'prefix inserts remainder before target query and fragment' );
$same( 'https://a.test/?p=123#webpage', Entities::id( 'https://a.test/?p=123', 'webpage' ), 'entity ID preserves query string' );
$policy = Entities::return_policy( 'https://a.test/', array( 'link' => 'https://a.test/returns/', 'country' => 'TW', 'category' => 'finite', 'days' => '7', 'method' => 'mail', 'fees' => 'free', 'refund' => 'full' ) );
$same( array( 'MerchantReturnPolicy', 'TW', 7, 'https://schema.org/FreeReturn' ), array( $policy['@type'], $policy['applicableCountry'], $policy['merchantReturnDays'], $policy['returnFees'] ), 'structured MerchantReturnPolicy' );
$same( 'Product', ProductEntity::build( new Product( '1', 'Empty', 'https://a.test/e/', 'TWD', array(), true ) )['@type'], '0-variant ProductGroup degrades to Product' );
$same( false, isset( ProductEntity::build( new Product( '1', 'Shirt', 'https://a.test/s/', 'TWD', array( $variant( '1' ) ), reviews: array( array( 'author' => '', 'rating' => 5, 'body' => 'Nice', 'date' => '2026-01-01' ) ) ) )['review'] ), 'skip reviews without author' );
$same( array( array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => array( 'Monday' ), 'opens' => '18:00:00', 'closes' => '03:00:00' ) ), OpeningHours::parse( 'Mo 18:00-03:00' ), 'hours past midnight stay on the day they start' );
$same( array( 1, '23:59:00' ), array( count( OpeningHours::parse( 'Mo-Fr 18:00-00:00' ) ), OpeningHours::parse( 'Mo-Fr 18:00-00:00' )[0]['closes'] ), '00:00 closing maps to 23:59:00 without next-day zero node' );
$same( array( null, null ), array( OpeningHours::parse( 'monkey 09:00-18:00' ), OpeningHours::parse( 'Mo 09:00-09:00' ) ), 'reject unknown day words and equal open/close times' );
$same( array( '00:00:00', '00:00:00' ), array( OpeningHours::parse( 'Su 00:00-00:00' )[0]['opens'], OpeningHours::parse( 'Su 00:00-00:00' )[0]['closes'] ), '00:00-00:00 is a closed day' );
$same( 'Thursday', OpeningHours::parse( "禮拜四\u{3000}10:00-18:00" )[0]['dayOfWeek'][0], 'parse 禮拜 and fullwidth space' );
$same( null, JsonLd::parse( '{"@graph":[]}' ), 'reject empty custom JSON-LD graph' );
$same( array( false, false ), array( Gtin::is_valid( '01234565' ), Gtin::is_valid( '20000004' ) ), 'reject GTIN-8 restricted prefixes' );
$same( true, str_contains( $reviews, '<collection_method>unsolicited</collection_method>' ), 'reviews feed defaults to unsolicited' );
$same( array( array( 'thumbnail' => 'https://a.test/p.jpg', 'content' => 'https://a.test/v.mp4', 'player' => null ) ), PageMedia::videos( '<video src="/v.mp4" poster="/p.jpg" />', $origin ), 'self-closing video tag extracted' );
$same( array( 'https://a.test/live.jpg' ), PageMedia::images( '<img data-x="1"src="/live.jpg">', $origin ), 'adjacent attributes without whitespace still match' );
$same( array( $youtube ), PageMedia::videos( "<p>\nhttps://www.youtube.com/live/dQw4w9WgXc_\n</p>", $origin ), 'YouTube live URL extracted' );
$same( array( 'archive_product_index' => false, 'date_title' => '%%title%% %%sep%% %%sitename%%' ), $settings( 'rankmath', array( 'rank-math-options-titles' => array( 'pt_product_archive_custom_robots' => 'on', 'pt_product_archive_robots' => array( 'noindex' ), 'date_archive_title' => '%date% %sep% %sitename%' ) ) ), 'Rank Math archive robots and date_title variable' );

// Each file adds the checks of one area and shares the helpers above.
foreach ( glob( __DIR__ . '/domain/*.php' ) as $part ) {
	require $part;
}

echo 0 === $failures ? "OK, {$count} checks\n" : "{$failures} of {$count} checks failed\n";
exit( 0 === $failures ? 0 : 1 );
