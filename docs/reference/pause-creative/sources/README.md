# Standard and control pause Creative sources

Editable sources for `ulta-standard`, `loreal-standard` and `littlecaesars-control`.
Each artwork is one 921×768 artboard in [art.html](./art.html), composed for the frame in
[decision 0010](../../../decisions/0010-composed-pause-creative-and-vite-images.md).
[render.cjs](./render.cjs) writes them to `resources/images/pause-creatives/`; its header lists the command.
Fonts load from Google Fonts at render time. The design rules and the open choices are in
[DEC-20261118T193700Z-pine-doorway](../../../decisions/DEC-20261118T193700Z-pine-doorway.md).

## Ulta and L’Oréal review options

[render-review.cjs](./render-review.cjs) uses the same packshots and render fonts to produce
40 numbered 921×768 alternatives (U01–U20, L01–L20) as JPEGs in
[resources/images/pause-creative-options](../../../../resources/images/pause-creative-options/), with an
`options.csv` manifest naming each option's pause Creative and recommended fill colour. U00 and L00 are the
current standard designs, so they can be restored. The `/dev` page "Standard Pause Creatives for Approval"
reads that manifest; making an option live saves its image and fill colour through the Pause Creatives save.
With the same Edge and `playwright-core` setup as `render.cjs`, run
`NODE_PATH=/path/to/node_modules node render-review.cjs [/path/to/gallery-output]`; the optional directory
also receives a standalone review gallery. The script renders U00 from `art.html`, so after re-rendering, copy
`resources/images/pause-creatives/ulta-standard.png` over `U00.png` if the font rendering differs.
L09–L16 and the lighter Ulta washes intentionally explore light gradients and are not for deployment under
the current Netflix spec. Ulta orange is anchored to `#F26B1C` from the supplied orange logo SVG; pomegranate
and lipstick are exploratory shades, not verified brand swatch values.

Both dev review pages show an original sample illustration in the playback frame's Content
thumbnail position. It is not part of the creative artwork; playback still uses the selected
Content thumbnail.

## Asset provenance

All sources are in the project's OneDrive Advertisers folder. These are extracted stand-ins until client packshots
arrive; swap the file in `assets/` and re-render.

| Asset | Source file | Extraction |
| --- | --- | --- |
| `ulta-bag.png` | `Axciom-Ulta x I will find you.png` (5184×4320) | Crop 2350×2200 at 1800,1250; Vision foreground mask; trimmed above the floor reflection; scaled to 1000 px wide |
| `ulta-logo.png` | `Ulta Orange Logo.png` | Unchanged; whitened in CSS |
| `loreal-jar.png` | L'Oréal × Love Is Blind composite (5184×4320) | Crop 2400×1800 at 1750,1300; Vision foreground mask; scaled to 1000 px wide |
| `loreal-wordmark.png` | L'Oréal × His & Hers composite | Crop 1500×520 at 3100,3500, then 1000×250 at 300,70; luminance keyed |
| `loreal-plate.png` | L'Oréal × His & Hers composite | Same first crop, then 1353×162 at 130,337 |
| `lc-pizza-frame.png` | `Little_Caesars_15.mp4` | Frame 17 after 7.0 s (about 7.57 s), the only whole-pizza frame without the price or legal overlay; `eq=contrast=1.14:brightness=-0.015:saturation=1.06` |
| `lc-offer.png` | `Little_Caesars_15.mp4` at 13.625 s | Crop 1440×264 at 388,722; `colorkey=0xCB3906:0.22:0.12`; use one settled frame to preserve the original spacing and the burst marks around “ONLINE ONLY” |
| `lc-logo.png` | `Little_Caesars_15.mp4` at 14.5 s | Crop 640×490 at 640,270; `colorkey=0xF15B20:0.22:0.12` |
