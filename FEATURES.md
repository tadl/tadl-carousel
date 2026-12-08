# TADL Carousel features

- **Reusable carousels.** Manage each carousel under **Carousels** and embed it on any number of pages with a shortcode such as `[wp_carousel id="123" title="New Books"]`.
- **Public TADL Lists sources.** Paste a list page, feed or slider URL. Cover links open the catalog record. **View all** opens the catalog list when available or the public TADL Lists page.
- **Appearance presets.** Choose Default, KCL or SBBDL for each carousel. The library presets reproduce the familiar headings, framed covers and centered Previous/Next buttons. Appearance and navigation are separate settings.
- **Swipe and responsive navigation.** Choose side arrows, Previous/Next below the covers, page dots, dots with Previous/Next, or scroll only. The number of visible covers adjusts to the available space. Swipe, trackpad scrolling and keyboard access work with every layout. The covers remain scrollable without JavaScript. Motion follows the visitor's browser preference.
- **Cached lists.** Carousels share each source's cache on the site. The plugin checks a source after 15 minutes and backs off for one minute after a failed request. It can use the last successful list for up to seven days. Up to 100 books are shown from each feed.
- **Cached covers.** WordPress runs background jobs to save eligible Lists JPEG and PNG covers under `uploads/wp-carousel-covers/`. The plugin uses the source image while the local copy is warming. It refreshes cached covers after 30 days as lists are used and removes expired cache files after 90 days.
- **Legacy shortcodes.** The SBBDL and KCL theme shortcodes can render through TADL Carousel while editors replace them with managed shortcodes. [Migration guide](https://github.com/tadl/tadl-carousel/blob/main/MIGRATION.md)
