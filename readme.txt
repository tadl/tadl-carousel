=== TADL Carousel ===
Requires at least: 6.5
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 0.3.12
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Display book covers from TADL Lists in responsive WordPress carousels.

== Description ==

For setup and instructions, visit https://wordpress.tools.tadl.org/plugins/tadl-carousel/usage.

== Changelog ==

= 0.3.12 =
* Keep cached books and scheduled refreshes for other carousels and legacy shortcodes when a carousel changes lists or leaves the site.

= 0.3.11 =
* Refresh saved lists in the background while visitors browse the previous results.
* Prevent simultaneous downloads and cancel pending refreshes when a carousel changes source.
* Share catalog update checks and verify downloaded ZIPs against the published SHA-256 checksum.

= 0.3.10 =
* Clarify when list data is missing from the current cache and when WordPress fetches it again.

= 0.3.9 =
* Rename the plugin to TADL Carousel and adopt the `tadl-carousel` package slug.

= 0.3.8 =
* Verify compatibility with WordPress 7.2.

= 0.3.7 =
* Require WP Site Versions and WordPress 6.5 or later.

= 0.3.6 =
* Shorten the preset carousel controls to < Prev and Next > while naming them for assistive technology.

= 0.3.5 =
* Announce page changes, preserve visible keyboard focus, label list links, and support heading levels and native scroll-only navigation.

= 0.3.4 =
* Record the bundled Swiper version in the script for dependency monitoring.

= 0.3.3 =
* Include the carousel name as an optional title in copied shortcodes to help identify embeds in the editor.

= 0.3.2 =
* Return to All Carousels after the first successful save so the shortcode is ready to copy.

= 0.3.1 =
* Hide the temporary carousel scrollbar while Swiper loads and retain the scrollbar when JavaScript is disabled.

= 0.3.0 =
* Use bundled SwiperJS for mouse, touch, and trackpad gestures. Each accepted swipe moves one full page of covers.

= 0.2.3 =
* Smooth the end of a swipe, carry quick flicks into the page turn, and make successive swipes more reliable while a page is moving.

= 0.2.2 =
* Make touch swipes and mouse drags advance one full view, following the same pages as Previous and Next.

= 0.2.1 =
* Hide the enhanced carousel's scrollbar and let visitors drag covers with a mouse to swipe through books.

= 0.2.0 =
* Add gold-button and blue-banner appearance presets and apply matching styles to legacy shortcodes.

= 0.1.0 =
* Add managed TADL Lists carousels, responsive controls, list and cover caching, and compatibility with legacy theme shortcodes.
