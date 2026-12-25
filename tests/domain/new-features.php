<?php
/**
 * Domain tests for expanded features: FileName, Markdown and
 * SeoOverrides::valid_date(). Loaded by tests/domain.php.
 *
 * phpcs:disable
 */

use NowOpenSeo\Domain\Crawl\FileName;
use NowOpenSeo\Domain\Crawl\Markdown;
use NowOpenSeo\Domain\Meta\SeoOverrides;

/* FileName::clean() */
$same( 'cafe-茶-2026.jpg', FileName::clean( 'Café • 茶 2026?.JPG' ), 'FileName normalizes accents, bullets, spaces, preserves CJK and lowercases extension' );
$same( 'copy-uber-strasse.png', FileName::clean( '© Über Straße.PNG' ), 'FileName maps ©, Ü, ß' );
$same( 'file.jpg', FileName::clean( '???.jpg' ), 'FileName falls back when stem becomes empty' );
$same( 'สวัสดี-हिन्दी.jpg', FileName::clean( 'สวัสดี हिन्दी.jpg' ), 'FileName keeps Thai and Indic vowel marks' );

/* Markdown::from_html() */
$md = Markdown::from_html( '<h2>Hello</h2><p>Read <a href="https://example.com"><strong>docs</strong></a> or <a href="javascript:alert(1)">bad</a>.</p><script>evil()</script><ul><li>One</li><li>Two</li></ul>' );
$same( true, str_contains( $md, '## Hello' ) && str_contains( $md, '[**docs**](https://example.com)' ) && ! str_contains( $md, 'javascript:' ) && ! str_contains( $md, 'evil' ) && str_contains( $md, '- One' ), 'Markdown converts HTML safely' );

/* SeoOverrides::valid_date() */
$same( '2026-12-25', SeoOverrides::valid_date( '2026-12-25' ), 'valid_date accepts YYYY-MM-DD' );
$same( null, SeoOverrides::valid_date( '2026-02-30' ), 'valid_date rejects impossible date' );
$same( '2026-12-25T10:30:00+08:00', SeoOverrides::valid_date( '2026-12-25T10:30:00+08:00' ), 'valid_date accepts ISO datetime' );
