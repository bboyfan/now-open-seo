<?php
/**
 * Redirect rules and site addresses. Loaded by tests/domain.php.
 *
 * phpcs:disable
 */

use NowOpenSeo\Domain\Redirect\RedirectRule;
use NowOpenSeo\Domain\Url;

$optional = new RedirectRule( '^/shop(/sale)?/(\d+)(x)?$', '/p$1/$2/$3/$4', 301, 'regex' );
$same( '/p/5//$4', $optional->resolve( '/shop/5' ), 'unmatched groups are empty, unknown numbers stay literal' );
$same( '/p/sale/5/x/$4', $optional->resolve( '/shop/sale/5x' ), 'matched optional groups' );
$same(
	array( null, 'invalid', 'invalid' ),
	array(
		( new RedirectRule( '^/go(/.*)$', '$1', 301, 'regex' ) )->error(),
		( new RedirectRule( '/go', '$1' ) )->error(),
		( new RedirectRule( '^/go$', 'page', 301, 'regex' ) )->error(),
	),
	'only a regular expression may start its target with a group'
);

$same(
	array( 'http://intranet/a', 'http://wordpress' ),
	array( Url::http( 'http://intranet/a' ), Url::origin( 'http://wordpress:80/x' ) ),
	'intranet and container hosts are valid'
);
$same( '/tea?a=1', Url::relative( 'http://intranet/shop/tea?a=1', 'http://intranet/shop/' ), 'relative path on an intranet site' );
$same(
	array( null, null ),
	array( Url::public_image( '/x.jpg', 'http://intranet/' ), Url::public_image( 'http://wordpress/x.jpg', 'https://a.test/' ) ),
	'images need a public host'
);
