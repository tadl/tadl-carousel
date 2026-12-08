# Move legacy carousels to TADL Carousel

Activate TADL Carousel and check the pages with existing embeds. The plugin recognizes `[booklist]`, `[kidslist]`, `[catlist]` and `[carousel]` and applies their matching appearance presets during the transition. Create a saved carousel and replace the old shortcode to manage the display from **Carousels** in WordPress.

## Replace a legacy embed

1. Use the original public list URL. For an embed with a `list_key`, substitute that value for `LIST_CODE` in `https://lists.tadl.org/show_list.json?code=LIST_CODE`. Add `&shuffle=true` to keep a list that shuffled at each refresh. Omit it to use the source order.
2. Set **Heading** to the text visitors should see and **Covers per view** to the old `display_count`. If you want to keep the previous look, choose the gold-button or blue-banner appearance. Choose **Previous/Next below covers** for text navigation and keep **View all** enabled when the display already links to the full list.
3. Publish the carousel and replace the old shortcode in the page or builder element. Reuse the managed shortcode wherever the same source, heading, and layout are needed.

## Retire the old carousel

Before deactivating Owl Carousel, check pages, widgets and builder templates that may still use it. If a layout uses `[eg_carousel]`, create a public TADL Lists source for that collection and replace the embed first. After deactivating Owl Carousel, test the affected pages on a phone. If you use a page cache, clear those pages and revisit them while signed out.

Once you verify the affected pages, remove any theme code that was used only by the old carousel.
