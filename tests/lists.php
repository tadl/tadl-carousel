<?php
/**
 * Exercise list aliases, both feed formats, and outage recovery using local WordPress.
 * Run: php tests/lists.php /path/to/wordpress/wp-load.php
 *
 * @package WP_Carousel
 */

namespace TADL\Carousel\Tests;

use WP_Carousel_Lists;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
if ( 2 !== $argc || ! is_file( $argv[1] ) ) {
	fwrite( STDERR, "Usage: php tests/lists.php /path/to/wordpress/wp-load.php\n" );
	exit( 1 );
}
require $argv[1];

if ( ! class_exists( WP_Carousel_Lists::class ) ) {
	require dirname( __DIR__ ) . '/includes/class-wp-carousel-lists.php';
}

function check( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new \RuntimeException( $message );
	}
}

$origin        = 'https://lists.tadl.org';
$fixture       = 'wp-carousel-test-' . wp_generate_uuid4();
$ordered       = $origin . '/show_list.json?code=' . $fixture;
$ordered_feed  = $ordered . '&shuffle=false';
$ordered_alias = $origin . '/lists/show_slider?shuffle=false&code=' . $fixture;
$shuffled      = $ordered . '&shuffle=true';
$modern        = $origin . '/' . $fixture . '/lists/999';
$modern_feed   = $modern . '/feed?per_page=100';

check( WP_Carousel_Lists::from_key( $fixture ) === $ordered, 'Legacy keys resolve to ordered sources by default.' );
check( WP_Carousel_Lists::normalize_url( $ordered_alias ) === $ordered, 'Slider and JSON URLs resolve to the same ordered source.' );
check( WP_Carousel_Lists::from_key( $fixture, true ) === $shuffled, 'The legacy carousel shortcode can keep its shuffle behavior.' );
check( WP_Carousel_Lists::normalize_url( $modern . '/feed.json?page=2' ) === $modern, 'Published list and JSON feed URLs resolve to the same source.' );
check( '' === WP_Carousel_Lists::normalize_url( 'https://example.org/show_list.json?code=example' ), 'Only Lists service URLs are accepted.' );

$grouped_id = '00000000-0000-4000-8000-000000000001-eng';
$aspen      = 'https://discover.sbbdl.org';
$evergreen  = 'https://catalog.kalkaskalibrary.org';
$responses  = array(
	$ordered_feed => array(
		'list_name'  => 'Synthetic ordered list',
		'search_url' => $aspen . '/Search/Results?lookfor=example',
		'items'      => array(
			array(
				'id'    => 1001,
				'key'   => $grouped_id,
				'title' => 'First example',
			),
			array(
				'id'    => 1002,
				'title' => 'Second example',
			),
		),
	),
	$shuffled     => array(
		'list_name'  => 'Synthetic shuffled list',
		'search_url' => $evergreen . '/main/search?query=example',
		'items'      => array(
			array(
				'id'    => 1002,
				'title' => 'Shuffled example',
			),
		),
	),
	$modern_feed  => array(
		'list'       => array(
			'title'       => 'Synthetic published list',
			'catalog_url' => $aspen . '/MyAccount/MyList/999',
			'titles'      => array(
				array(
					'title'    => 'Published example',
					'titleURL' => $aspen . '/GroupedWork/' . $grouped_id . '/Home',
				),
			),
		),
		'pagination' => array( 'total_results' => 1 ),
	),
);

$calls   = array();
$offline = false;
$mock    = static function ( $pre, $args, $url ) use ( &$responses, &$calls, &$offline, $ordered_feed ) {
	check( isset( $responses[ $url ] ), 'Every HTTP request must match a synthetic endpoint.' );
	check( $args['reject_unsafe_urls'] && 0 === $args['redirection'] && true === $args['sslverify'], 'Fetch through the safe WordPress HTTP client.' );
	$calls[] = $url;
	if ( 1 === count( $calls ) ) {
		check( 'error' === WP_Carousel_Lists::get( $url )['status'] && 1 === count( $calls ), 'Overlapping cold requests cannot duplicate a download.' );
	}
	if ( $offline && $ordered_feed === $url ) {
		return new \WP_Error( 'synthetic_offline' );
	}
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => wp_json_encode( $responses[ $url ] ),
	);
};
add_filter( 'pre_http_request', $mock, PHP_INT_MAX, 3 );

try {
	check( 'error' === WP_Carousel_Lists::cached( $ordered )['status'] && ! $calls, 'Reading an uncached list makes no HTTP request.' );
	$first = WP_Carousel_Lists::get( $ordered_alias );
	check( 'fresh' === $first['status'] && array( $ordered_feed ) === $calls, 'An ordered alias requests the deterministic feed.' );
	check( array( 'First example', 'Second example' ) === array_column( $first['items'], 'title' ), 'Keep source order.' );
	check( $aspen . '/GroupedWork/' . $grouped_id === $first['items'][0]['url'], 'Prefer an Aspen grouped-work key over a numeric item ID.' );
	check( WP_Carousel_Lists::get( $ordered ) === $first && 1 === count( $calls ), 'Equivalent aliases share the same cache.' );

	$randomized = WP_Carousel_Lists::get( $shuffled );
	check( array( $ordered_feed, $shuffled ) === $calls && 'Shuffled example' === $randomized['items'][0]['title'], 'Shuffle has its own request and cache.' );
	check( $evergreen . '/main/details?id=1002' === $randomized['items'][0]['url'], 'Numeric Evergreen entries use their own catalog.' );

	$offline = true;
	$stale   = WP_Carousel_Lists::get( $ordered, true );
	check( 'stale' === $stale['status'] && $first['items'] === $stale['items'] && $first['fetched_at'] === $stale['fetched_at'], 'A failed refresh preserves the last good response.' );
	check( WP_Carousel_Lists::cached( $ordered_alias ) === $stale && WP_Carousel_Lists::get( $ordered ) === $stale && 3 === count( $calls ), 'Show the stale state consistently and back off before retrying.' );
	check( WP_Carousel_Lists::get( $shuffled ) === $randomized && 3 === count( $calls ), 'An ordered feed failure leaves its shuffled cache fresh.' );

	$offline = false;
	$responses[ $ordered_feed ]['items'][0]['title'] = 'Refreshed example';

	$recovered = WP_Carousel_Lists::get( $ordered, true );
	check( 'fresh' === $recovered['status'] && 'Refreshed example' === $recovered['items'][0]['title'], 'Manual refresh can recover immediately during backoff.' );
	check( WP_Carousel_Lists::cached( $ordered ) === $recovered && 4 === count( $calls ), 'Successful recovery resets the visible cache status.' );

	$published = WP_Carousel_Lists::get( $modern );
	check( $modern_feed === $calls[4] && 'Published example' === $published['items'][0]['title'], 'Read modern published list titles from the JSON feed.' );
	check( $aspen . '/GroupedWork/' . $grouped_id . '/Home' === $published['items'][0]['url'], 'Keep valid catalog links supplied by the modern feed.' );
	check( $aspen . '/MyAccount/MyList/999' === $published['search'], 'Read the modern catalog URL for View all.' );

	$modern_key        = 'wp_carousel_list_' . hash( 'sha256', $modern );
	$aged              = get_transient( $modern_key );
	$aged['fetched_at'] = time() - 15 * MINUTE_IN_SECONDS;
	$responses[ $modern_feed ]['list']['titles'][0]['title'] = 'Updated example';
	set_transient( $modern_key, $aged, WEEK_IN_SECONDS );
	check( 'stale' === WP_Carousel_Lists::cached( $modern )['status'] && 5 === count( $calls ), 'Reading the cache at the 15-minute freshness boundary makes no HTTP request.' );
	$served = WP_Carousel_Lists::get( $modern );
	check( 'stale' === $served['status'] && $published['items'] === $served['items'] && 5 === count( $calls ), 'Serve the last successful list without blocking.' );
	check( (bool) wp_next_scheduled( WP_Carousel_Lists::REFRESH_EVENT, array( $modern ) ), 'Queue the refresh.' );
	wp_clear_scheduled_hook( WP_Carousel_Lists::REFRESH_EVENT, array( $modern ) );
	do_action( WP_Carousel_Lists::REFRESH_EVENT, $modern );
	do_action( WP_Carousel_Lists::REFRESH_EVENT, $modern );
	$updated = WP_Carousel_Lists::get( $modern );
	check( 6 === count( $calls ) && $modern_feed === $calls[5] && 'fresh' === $updated['status'] && 'Updated example' === $updated['items'][0]['title'], 'A scheduled refresh fetches the updated books once.' );
	check( WP_Carousel_Lists::cached( $modern ) === $updated, 'An automatic refresh stores the updated books and timestamp.' );
	$id = wp_insert_post( array( 'post_type' => \WP_Carousel::POST_TYPE, 'post_title' => 'Synthetic carousel', 'post_status' => 'publish' ) );
	check( $id > 0, 'Create a test carousel.' );
	$other = wp_insert_post( array( 'post_type' => \WP_Carousel::POST_TYPE, 'post_title' => 'Shared carousel', 'post_status' => 'publish' ) );
	check( $other > 0, 'Create a second carousel.' );
	update_post_meta( $other, \WP_Carousel::META_KEY, array( 'source' => $modern . '/feed.json' ) );
	update_post_meta( $id, \WP_Carousel::META_KEY, array( 'source' => $modern ) );
	set_transient( $modern_key, $aged, WEEK_IN_SECONDS );
	WP_Carousel_Lists::get( $modern );
	update_post_meta( $id, \WP_Carousel::META_KEY, array( 'source' => $ordered ) );
	check( get_transient( $modern_key ) === $aged && wp_next_scheduled( WP_Carousel_Lists::REFRESH_EVENT, array( $modern ) ), 'Changing one source preserves a shared list and its refresh.' );
	wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
	$legacy = do_shortcode( '[booklist list_key="' . $fixture . '"]' );
	check( false !== strpos( $legacy, 'Refreshed example' ) && 6 === count( $calls ), 'Legacy shortcodes retain the shared list after a carousel is unpublished.' );
	update_post_meta( $id, \WP_Carousel::META_KEY, array( 'source' => $modern ) );
	wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
	wp_update_post( array( 'ID' => $other, 'post_status' => 'draft' ) );
	check( get_transient( $modern_key ) === $aged && wp_next_scheduled( WP_Carousel_Lists::REFRESH_EVENT, array( $modern ) ), 'Unpublishing one carousel leaves the shared list intact.' );
	delete_post_meta( $other, \WP_Carousel::META_KEY );
	check( get_transient( $modern_key ) === $aged, 'Deleting settings leaves another carousel’s cache intact.' );
	update_post_meta( $id, \WP_Carousel::META_KEY, array( 'source' => $ordered ) );
	check( ! wp_next_scheduled( WP_Carousel_Lists::REFRESH_EVENT, array( $modern ) ), 'Cancel queued work when the source changes.' );
	do_action( WP_Carousel_Lists::REFRESH_EVENT, $modern );
	check( false === get_transient( $modern_key ) && 6 === count( $calls ), 'A removed source cannot be refreshed by a late job.' );
	$revoke = static function ( $result ) use ( $ordered ) {
		WP_Carousel_Lists::forget( $ordered );
		return $result;
	};
	add_filter( 'pre_http_request', $revoke, PHP_INT_MAX );
	WP_Carousel_Lists::get( $ordered, true );
	remove_filter( 'pre_http_request', $revoke, PHP_INT_MAX );
	check( 'error' === WP_Carousel_Lists::cached( $ordered )['status'], 'A pending response cannot restore removed source data.' );
} finally {
	if ( ! empty( $other ) ) {
		wp_delete_post( $other, true );
	}
	if ( ! empty( $id ) ) {
		wp_delete_post( $id, true );
	}
	remove_filter( 'pre_http_request', $mock, PHP_INT_MAX );
	foreach ( array( $ordered, $shuffled, $modern ) as $url ) {
		wp_clear_scheduled_hook( WP_Carousel_Lists::REFRESH_EVENT, array( $url ) );
		$key = 'wp_carousel_list_' . hash( 'sha256', $url );
		delete_transient( $key );
		delete_transient( $key . '_failure' );
	}
}

echo "List migration, source isolation, outage recovery, and published feed checks passed.\n";
