<?php
/**
 * Domain tests for the typed structured data of ExpandedEntities: each type is
 * built only with every property Google requires. Loaded by tests/domain.php.
 *
 * phpcs:disable
 */

use NowOpenSeo\Domain\Schema\ExpandedEntities;

$sd_ctx = array(
	'home'           => 'https://example.com/',
	'url'            => 'https://example.com/item/',
	'title'          => 'Sample',
	'description'    => 'Sample desc',
	'image'          => 'https://example.com/pic.jpg',
	'published'      => '2026-01-01T00:00:00+00:00',
	'site_name'      => 'Example',
	'publisher_name' => 'Example Ltd',
	'publisher_type' => 'Organization',
	'timezone'       => 'Asia/Taipei',
	'now'            => strtotime( '2026-06-01T00:00:00+00:00' ),
	'content'        => '<!-- wp:paragraph --><p class="lead">Brew tea.</p><!-- /wp:paragraph --><script>x()</script>',
	'videos'         => array(),
);

/*
 * Per type: data that completes it, then every change (null removes a key) or
 * missing page value that must keep it off the page, with the field named.
 */
$sd_cases = array(
	'LocalBusiness'       => array(
		array( 'street' => '1 Main St' ),
		array( array( 'street' => null ), 'street' ),
		array( array(), 'name', array( 'title' => '' ) ),
	),
	'Event'               => array(
		array( 'start_date' => '2026-12-31T19:00', 'location_name' => 'Hall', 'location_address' => '1 Main St' ),
		array( array( 'start_date' => null ), 'start_date' ),
		array( array( 'start_date' => 'next week' ), 'start_date' ),
		array( array( 'location_name' => null ), 'location_name' ),
		array( array( 'location_address' => null ), 'location_address' ),
	),
	'Recipe'              => array(
		array(),
		array( array(), 'image', array( 'image' => null ) ),
	),
	'Course'              => array(
		array(),
		array( array(), 'description', array( 'description' => '' ) ),
	),
	'JobPosting'          => array(
		array( 'country' => 'TW', 'locality' => 'Taipei' ),
		array( array( 'country' => null ), 'country' ),
		array( array( 'locality' => null ), 'locality' ),
		array( array(), 'description', array( 'content' => '<!-- wp:image --><figure><img src="a.jpg"></figure>' ) ),
		array( array( 'valid_through' => '2026-05-31' ), 'valid_through' ),
	),
	'SoftwareApplication' => array(
		array( 'price' => '0', 'rating' => '4.5', 'author' => 'Fan' ),
		array( array( 'price' => null ), 'price' ),
		array( array( 'rating' => null ), 'rating' ),
		array( array( 'rating' => '6' ), 'rating' ),
		array( array( 'author' => null ), 'author' ),
	),
	'Service'             => array(
		array(),
		array( array(), 'name', array( 'title' => '' ) ),
	),
	'Review'              => array(
		array( 'item_name' => 'Kettle', 'item_type' => 'Product', 'rating' => '4', 'author' => 'Fan' ),
		array( array( 'item_type' => null ), 'item_type' ),
		array( array( 'item_type' => 'Thing' ), 'item_type' ),
		array( array( 'item_type' => 'LocalBusiness', 'item_name' => 'example ltd' ), 'item_type' ),
		array( array( 'rating' => null ), 'rating' ),
		array( array( 'author' => null ), 'author' ),
	),
	'VideoObject'         => array(
		array( 'url' => 'https://example.com/v.mp4' ),
		array( array( 'url' => null ), 'url' ),
		array( array( 'url' => 'not an address' ), 'url' ),
		array( array(), 'thumbnail', array( 'image' => null ) ),
		array( array(), 'upload_date', array( 'published' => null ) ),
	),
);
$same( array_keys( ExpandedEntities::FIELDS ), array_keys( $sd_cases ), 'every structured data type has completeness cases' );
foreach ( $sd_cases as $sd_type => $sd_case ) {
	$sd_data = array_shift( $sd_case );
	$sd_node = ExpandedEntities::build( $sd_type, $sd_data, $sd_ctx );
	$same( array( true, array() ), array( isset( $sd_node['@type'] ), ExpandedEntities::missing( $sd_type, $sd_data, $sd_ctx ) ), "{$sd_type} with complete data gives a node" );
	foreach ( $sd_case as $sd_index => $sd_break ) {
		$sd_broken  = array_filter( array_merge( $sd_data, $sd_break[0] ), static fn( mixed $value ): bool => null !== $value );
		$sd_context = array_merge( $sd_ctx, $sd_break[2] ?? array() );
		$same(
			array( null, array( $sd_break[1] ) ),
			array( ExpandedEntities::build( $sd_type, $sd_broken, $sd_context ), ExpandedEntities::missing( $sd_type, $sd_broken, $sd_context ) ),
			"{$sd_type} without {$sd_break[1]} gives no node (case {$sd_index})"
		);
	}
}

$sd_event = ExpandedEntities::build( 'Event', $sd_cases['Event'][0] + array( 'start_date' => '2026-12-31T19:00', 'location_name' => 'Hall', 'location_address' => '1 Main St', 'attendance_mode' => 'MixedEventAttendanceMode', 'location_url' => 'https://example.com/%E8%8F%9C', 'price' => '100', 'currency' => 'twd' ), $sd_ctx );
$same(
	array( '2026-12-31T19:00+08:00', 'PostalAddress', 'https://example.com/%E8%8F%9C', 'TWD' ),
	array( $sd_event['startDate'] ?? '', $sd_event['location'][0]['address']['@type'] ?? '', $sd_event['location'][1]['url'] ?? '', $sd_event['offers']['priceCurrency'] ?? '' ),
	'Event gets the site time zone, a postal address, the online link and an offer'
);

$sd_online = array( 'start_date' => '2026-12-31', 'attendance_mode' => 'OnlineEventAttendanceMode', 'location_url' => 'https://example.com/live' );
$same( null, ExpandedEntities::build( 'Event', $sd_online, $sd_ctx ), 'an online-only Event is not published' );

$sd_job = ExpandedEntities::build( 'JobPosting', array( 'country' => 'TW', 'remote' => true, 'salary' => '50000', 'currency' => 'TWD', 'direct_apply' => true, 'valid_through' => '2026-06-01' ), $sd_ctx );
$same(
	array( '<p>Brew tea.</p>', 'TELECOMMUTE', 'TW', null, true ),
	array( $sd_job['description'] ?? '', $sd_job['jobLocationType'] ?? '', $sd_job['applicantLocationRequirements']['name'] ?? '', $sd_job['jobLocation'] ?? null, $sd_job['directApply'] ?? false ),
	'a remote job uses the page content, needs no city and is open on its last day'
);
$sd_job = ExpandedEntities::build( 'JobPosting', array( 'country' => 'TW', 'locality' => 'Taipei', 'description' => "Tea & cups\nPack orders" ), $sd_ctx );
$same( '<p>Tea &amp; cups</p><p>Pack orders</p>', $sd_job['description'] ?? '', 'a typed job description becomes paragraphs' );

$sd_recipe = ExpandedEntities::build( 'Recipe', array( 'prep_minutes' => '15', 'cook_minutes' => '30', 'ingredients' => "Flour\nWater", 'calories' => '200 calories' ), $sd_ctx );
$same( array( 'PT15M', 'PT45M', 2, null ), array( $sd_recipe['prepTime'] ?? '', $sd_recipe['totalTime'] ?? '', count( $sd_recipe['recipeIngredient'] ?? array() ), $sd_recipe['nutrition'] ?? null ), 'Recipe sums the times and leaves out calories without servings' );

$sd_course = ExpandedEntities::build( 'Course', array( 'course_mode' => 'online', 'duration_hours' => '12' ), $sd_ctx );
$same( 'PT12H', $sd_course['hasCourseInstance']['courseWorkload'] ?? '', 'Course builds CourseInstance workload' );

$sd_review = ExpandedEntities::build( 'Review', array( 'item_type' => 'Product', 'rating' => '4.5', 'author' => 'Fan', 'positive_notes' => "Fast\nQuiet", 'negative_notes' => 'Heavy' ), $sd_ctx );
$same( array( 'Sample', 2, 1 ), array( $sd_review['itemReviewed']['name'] ?? '', count( $sd_review['positiveNotes']['itemListElement'] ?? array() ), count( $sd_review['negativeNotes']['itemListElement'] ?? array() ) ), 'Review falls back to the page title and lists pros and cons' );

$sd_embed = array( 'videos' => array( array( 'thumbnail' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', 'content' => null, 'player' => 'https://www.youtube.com/embed/dQw4w9WgXcQ' ) ) );
foreach ( array( 'the embedded video' => array(), 'its watch address' => array( 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' ) ) as $sd_label => $sd_data ) {
	$sd_video = ExpandedEntities::build( 'VideoObject', $sd_data, $sd_embed + $sd_ctx );
	$same(
		array( null, 'https://www.youtube.com/embed/dQw4w9WgXcQ', 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg' ),
		array( $sd_video['contentUrl'] ?? null, $sd_video['embedUrl'] ?? '', $sd_video['thumbnailUrl'] ?? '' ),
		"VideoObject describes {$sd_label} by its player"
	);
}
$sd_video = ExpandedEntities::build( 'VideoObject', array( 'url' => 'https://example.com/v.mp4', 'duration' => '01:02:03' ), $sd_ctx );
$same( array( 'https://example.com/v.mp4', null, 'PT62M3S' ), array( $sd_video['contentUrl'] ?? '', $sd_video['embedUrl'] ?? null, $sd_video['duration'] ?? '' ), 'a video file is content, not a player' );
$same( null, ExpandedEntities::iso_duration( 'bad:xx:10' ), 'iso_duration rejects non-numeric input' );
$same( null, ExpandedEntities::iso_duration( 'PT5M;evil' ), 'iso_duration rejects trailing garbage' );
$same( array( true, false, 'https://example.com/book' ), array( ExpandedEntities::reservations( 'Yes' ), ExpandedEntities::reservations( 'no' ), ExpandedEntities::reservations( 'https://example.com/book' ) ), 'reservations converts yes/no to bool and keeps URLs' );

$sd_shop = ExpandedEntities::build( 'LocalBusiness', array( 'subtype' => 'Store', 'street' => '1 Main St', 'cuisine' => 'Tea' ), $sd_ctx );
$sd_food = ExpandedEntities::build( 'LocalBusiness', array( 'subtype' => 'Restaurant', 'street' => '1 Main St', 'cuisine' => 'Tea' ), array( 'publisher_type' => 'Person' ) + $sd_ctx );
$same(
	array( false, 'Tea', 'https://example.com/#organization', false ),
	array( array_key_exists( 'servesCuisine', $sd_shop ?? array() ), $sd_food['servesCuisine'] ?? '', $sd_shop['parentOrganization']['@id'] ?? '', isset( $sd_food['parentOrganization'] ) ),
	'LocalBusiness keeps food properties on food types and names an organization publisher as parent'
);
