# TADL Carousel user guide

## Install

Install and activate TADL Site Versions before installing or updating TADL Carousel. [TADL Site Versions downloads](https://wordpress.tools.tadl.org/plugins/tadl-site-versions)

Download the ZIP and upload it under **Plugins → Add New Plugin → Upload Plugin**. Activate **TADL Carousel**. Use **Dashboard → Updates** to check for new releases. [TADL Carousel downloads](https://wordpress.tools.tadl.org/plugins/tadl-carousel)

## Create and embed a carousel

1. Open **Carousels → Add New Carousel**. Give it a name that staff can recognize. That name appears in the WordPress dashboard.
2. Paste the public **Lists URL**. You can copy the address of a public Lists page or use the JSON feed or slider link from Lists. [TADL Lists](https://lists.tadl.org/)
3. Enter a **Heading** to show above the covers. Set **Covers per view** to the maximum number of covers shown at once on a wide screen. Visitors can scroll through the rest of the list.
4. Choose **Appearance**. **Default** uses the active theme's typography and colors. One preset adds a gold **View All** button. The other puts the heading and **View All** in a blue banner. Both presets use framed covers and centered text buttons when Previous/Next is below the covers.
5. Choose **Navigation** controls. You can use Previous/Next below the covers, side arrows, page dots, dots with Previous/Next, or native scrolling. With page controls enabled, a touch swipe or mouse drag advances one view and the focused book track supports arrow keys, Home and End. Choose whether to show book titles and a **View all** link, then publish the carousel.
6. After the first successful save, WordPress returns you to **All Carousels**. Copy the shortcode from the list and paste it into a **Shortcode** block or a text area that runs shortcodes. A shortcode looks like `[wp_carousel id="123" title="New Books"]`. The optional `title` helps you identify the carousel in the editor. The ID selects the carousel, and the saved **Heading** controls what visitors see.

Edit a carousel from **Carousels → All Carousels**. Existing embeds keep working when you change its name, heading, source or layout. To take a carousel off the site, change its status to draft. To remove it from just one page, remove that page's shortcode.

The heading defaults to level 2. To embed a carousel inside a section with a level 2 heading, use `[wp_carousel id="123" heading_level="3"]` to fit the page outline.

## Refresh a list

List data is fresh for 15 minutes. After that, the next render schedules a background refresh and displays the previous list. Keep WordPress cron running for background refreshes. WordPress downloads the list during the request if it has no cached copy. A full-page cache can serve saved HTML without rendering the carousel again. If a refresh fails, WordPress can serve the last successful list for up to seven days from the last successful fetch.

The **List cache** section shows the book count and fetch time for the list WordPress currently has cached. The cache can be empty when a list expires or when the site's cache is cleared or replaced. To fetch the list immediately, save the URL and click **Refresh list**. If the website uses page caching, clear the affected page's cache when checking an immediate change.
