<?php
/**
 * Plugin Name:       TADL Carousel
 * Description:       Display book covers from TADL Lists in responsive WordPress carousels.
 * Version:           0.3.11
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  tadl-site-versions
 * Author:            Traverse Area District Library
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-carousel
 * Update URI:        https://wordpress.tools.tadl.org/plugins/tadl-carousel
 */

defined( 'ABSPATH' ) || exit;

define( 'WP_CAROUSEL_VERSION', '0.3.11' );
define( 'WP_CAROUSEL_FILE', __FILE__ );

require __DIR__ . '/includes/class-wp-carousel-lists.php';
require __DIR__ . '/includes/class-wp-carousel-covers.php';
require __DIR__ . '/includes/class-wp-carousel.php';

WP_Carousel::register();
WP_Carousel_Covers::register();
register_deactivation_hook( __FILE__, static function (): void {
	wp_unschedule_hook( WP_Carousel_Lists::REFRESH_EVENT );
} );
register_deactivation_hook( __FILE__, array( WP_Carousel_Covers::class, 'deactivate' ) );

if ( is_admin() ) {
	require __DIR__ . '/includes/class-wp-carousel-admin.php';
	WP_Carousel_Admin::register();
}

( require __DIR__ . '/includes/tadl-plugin-updates.php' )( __FILE__ );
