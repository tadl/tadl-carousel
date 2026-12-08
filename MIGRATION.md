# Move SBBDL and KCL to TADL Carousel

Activate TADL Carousel and check the existing pages. It recognizes the SBBDL theme's `[booklist]`, `[kidslist]` and `[catlist]` callbacks and the KCL theme's `[carousel]` callback. These embeds use their matching appearance presets during the transition. Each one becomes editable in the **Carousels** dashboard once you create a record and replace its old shortcode with the new one.

Create the records on each site. Set **Appearance** to **KCL** or **SBBDL** to match the site, **Heading** to the text visitors should see, and **Covers per view** to the old `display_count`. For the familiar pager, choose **Previous/Next below covers** under **Navigation**. Copy the generated shortcode and replace the original in the page or builder element. Keep **View all** enabled to retain the catalog browse link.

| Site and placement | Lists URL | Covers per view |
| --- | --- | --- |
| [SBBDL homepage](https://www.sbbdl.org/), New Books | [a627](https://lists.tadl.org/lists/show_slider?code=a627&shuffle=false) | 6 |
| [SBBDL Kids & Teens](https://www.sbbdl.org/kids-teens/), New Books | [SBBDLNewJandYA](https://lists.tadl.org/lists/show_slider?code=SBBDLNewJandYA&shuffle=false) | 4 |
| KCL New Books | [KCLNewBooks](https://lists.tadl.org/lists/show_slider?code=KCLNewBooks&shuffle=true) | 5 |
| KCL New Picturebooks | [KCLNewJuvenilePicturebooks](https://lists.tadl.org/lists/show_slider?code=KCLNewJuvenilePicturebooks&shuffle=true) | 5 |

The other Lists feeds found on KCL's public book and DVD pages were [KCLNewJuvenileBooks](https://lists.tadl.org/lists/show_slider?code=KCLNewJuvenileBooks&shuffle=true), [KCLNewTeenBooks](https://lists.tadl.org/lists/show_slider?code=KCLNewTeenBooks&shuffle=true), [KCLNewAudiobooks](https://lists.tadl.org/lists/show_slider?code=KCLNewAudiobooks&shuffle=true) and [KCLNewDVDs](https://lists.tadl.org/lists/show_slider?code=KCLNewDVDs&shuffle=true). Reuse the same managed shortcode across pages when the feed, heading and layout match.

For other embeds, replace the code in `https://lists.tadl.org/show_list.json?code=LIST_CODE` with the old `list_key`. Add `&shuffle=true` to a legacy feed URL to keep the KCL behavior of shuffling each time WordPress refreshes the list. The URL without that option uses the source order.

When ready to deactivate Owl Carousel, check pages, widgets and builder templates for other Owl uses. If an SBBDL layout still uses `[eg_carousel]`, make a public TADL Lists source for that collection and replace that embed first. Then deactivate Owl Carousel and test the affected pages, including on a phone. If a page cache is active, clear the affected pages and revisit them while logged out.

The theme's old carousel callbacks, cover warming hook and carousel stylesheet can be removed once the placements are verified. The theme's hours and other unrelated features have their own callbacks. The plugin stores its covers in its own uploads subdirectory.
