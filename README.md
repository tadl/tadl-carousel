# TADL Carousel

Publish reusable book-cover carousels from [TADL Lists](https://lists.tadl.org/). Each carousel has one shortcode that works in WordPress pages, posts and builder text areas that process shortcodes.

- [User guide](https://github.com/tadl/tadl-carousel/blob/main/USAGE.md)
- [Features and cache behavior](https://github.com/tadl/tadl-carousel/blob/main/FEATURES.md)
- [SBBDL and KCL migration guide](https://github.com/tadl/tadl-carousel/blob/main/MIGRATION.md)
- [Release downloads](https://wordpress.tools.tadl.org/plugins/tadl-carousel)

## Style a library preset

In the site's custom CSS, scope overrides to the preset. For example, this changes the SBBDL banner and cover frame.

```css
.wp-carousel[data-appearance="sbbdl"] {
  --wp-carousel-header-background: #004b90;
  --wp-carousel-header-color: #fff;
  --wp-carousel-cover-frame: #f5f4f0;
}
```

The two library presets accept `--wp-carousel-header-background` and `--wp-carousel-header-color` for the heading row, `--wp-carousel-action-background` and `--wp-carousel-action-color` for the View All link, `--wp-carousel-cover-frame` for the cover surround, and `--wp-carousel-pager-background` and `--wp-carousel-pager-color` for the Previous/Next text buttons.

## Development

Requires WordPress 6.5 and PHP 7.4 or newer. Activate TADL Site Versions before testing TADL Carousel. The catalog uses `tadl-wordpress.json` to build the ZIP. Install that ZIP into a local WordPress fixture for verification.

The plugin ships a local SwiperJS bundle. To rebuild it with the pinned dependencies, run `npm ci --ignore-scripts` and `npm run build:swiper`. [SwiperJS documentation](https://swiperjs.com/swiper-api)

```sh
find . -name '*.php' -exec php -l {} +
node --check assets/carousel.js
php tests/lists.php /path/to/local-wordpress/wp-load.php
```

With `playwright-core` and its Chromium and WebKit browsers installed, run `node tests/swipe.cjs` to check full-page swipes, book links and the scrollbar fallback.

For a smoke test, publish a carousel with a public Lists URL. Use **Refresh list** and check its book count and timestamp. Embed it twice on one page and verify that the controls move each carousel independently, including at phone widths. With JavaScript disabled, verify that visitors can scroll across the covers and open the catalog links.

[GNU General Public License v2.0 or later](https://www.gnu.org/licenses/gpl-2.0.html)
