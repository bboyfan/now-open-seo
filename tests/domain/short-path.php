<?php
/**
 * Addresses without taxonomy bases, loaded by tests/domain.php.
 *
 * phpcs:disable
 */

use NowOpenSeo\Domain\Crawl\ShortPath;

$short_free = static fn( string $path, string $taxonomy = 'category', array $holders = array( 'category' ), bool $content = false ): bool => ShortPath::is_free(
	$path,
	array( 'category', 'shop', 'wp-json', 'blog/category' ),
	array( 'events' ),
	$content,
	$taxonomy,
	$holders
);

$same( true, $short_free( 'tea' ), 'an unused term path is free' );
$same( true, $short_free( 'tea/oolong' ), 'a nested term path is free' );
$same( false, $short_free( 'tea', 'category', array( 'category' ), true ), 'a page or post keeps its address' );
$same( false, $short_free( 'events' ), 'a post type archive keeps its address' );
$same( false, $short_free( 'shop' ), 'a reserved word is taken' );
$same( false, $short_free( 'wp-json/tea' ), 'everything below a reserved word is taken' );
$same( true, $short_free( 'shopping' ), 'a longer word is not reserved' );
$same( true, $short_free( 'tea/shop' ), 'a reserved word deeper in the path is free' );
$same( false, $short_free( 'blog/category/tea' ), 'a base of two segments is reserved' );
$same( true, $short_free( 'blog' ), 'the first segment of a longer base stays free' );
$same( array( false, false, false ), array( $short_free( '2026' ), $short_free( '2026/12' ), $short_free( '2026/12/25' ) ), 'date archives keep their addresses' );
$same( true, $short_free( '2026-sale' ), 'a slug that starts with a year is free' );
$same( true, $short_free( 'tea', 'category', array( 'category', 'product_cat' ) ), 'the strongest taxonomy wins' );
$same( false, $short_free( 'tea', 'product_cat', array( 'category', 'product_cat' ) ), 'a weaker taxonomy keeps its long address' );
$same( true, $short_free( 'tea', 'product_tag', array( 'product_tag' ) ), 'a weak taxonomy alone wins' );
