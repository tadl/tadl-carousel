# WP Carousel

Publish reusable book-cover carousels from [TADL Lists](https://lists.tadl.org/). Each carousel has one shortcode that works in WordPress pages, posts and builder text areas that process shortcodes.

- [User guide](https://github.com/tadl/wp-carousel/blob/main/USAGE.md)
- [Features and cache behavior](https://github.com/tadl/wp-carousel/blob/main/FEATURES.md)
- [SBBDL and KCL migration guide](https://github.com/tadl/wp-carousel/blob/main/MIGRATION.md)
- [Release downloads](https://wordpress.tools.tadl.org/plugins/wp-carousel)

## Development

Requires WordPress 6.4 and PHP 7.4 or newer. The catalog uses `tadl-wordpress.json` to build the ZIP. Install that ZIP into a local WordPress fixture for verification.

```sh
find . -name '*.php' -exec php -l {} +
node --check assets/carousel.js
php tests/lists.php /path/to/local-wordpress/wp-load.php
```

For a smoke test, publish a carousel with a public Lists URL. Use **Refresh list** and check its book count and timestamp. Embed it twice on one page and verify that the controls move each carousel independently, including at phone widths. With JavaScript disabled, verify that visitors can scroll across the covers and open the catalog links.

[GNU General Public License v2.0 or later](https://www.gnu.org/licenses/gpl-2.0.html)
