# www: photos.jeannierosenthal.org

The public site: a full-bleed slideshow of the family's best photos and videos
of each year. Astro 6, fully static (`output: 'static'`), modeled on
lillyrosenthal.com / judyrosenthal.com.

## How data gets in

The site has no content of its own. Everything comes from one generated file:

- `src/data/site-data.json`: written by the export script from the admin
  database (the selection and order chosen in the admin site). Do not edit it
  by hand; regenerate it and rebuild. It lists the people, and per year the
  ordered media of each category (`family` plus one per person slug).
- Media files are not in this directory. Each item has paths such as
  `2026/web/<uuid>.jpg`, `2026/video/<uuid>.mp4`, `2026/poster/<uuid>.jpg`;
  the URL is `PUBLIC_MEDIA_BASE` + `/` + that path. `PUBLIC_MEDIA_BASE` is the
  public origin of the Cloudflare R2 bucket in production. When it is blank the
  site uses `/media`, which for local dev is the symlink
  `public/media -> ../../export` (git-ignored).

Missing or empty categories are fine: that page shows "No photos selected yet".

## Pages

- `/`: the newest year's Family slideshow
- `/2026/`: Family for that year; `/2026/lilly/`: one person (slugs from `people`)
- `/previous/`: years older than the three in the header menu

The header menu lists the three newest years, then "Previous" once a fourth
year exists. The Family / person filter under the title is plain links.

## Run

Node 22.12 or newer.

    npm install
    cp .env.example .env     # optional; blank PUBLIC_MEDIA_BASE = /media
    npm run dev              # http://localhost:4321
    npm run build            # static site in dist/
    npm run preview

`PUBLIC_MEDIA_BASE` is read at build time, so set it in the environment (or
`.env`) of whatever runs `npm run build`.

## Fit rules

Set in `src/data/siteConfig.ts` (`display`), applied by `layoutMedia()` in
`src/components/Slideshow.astro`. "Wide" means the viewport is at least as wide
as it is tall; "narrow" means taller than wide (a phone held upright).

| viewport | landscape media | portrait media |
| --- | --- | --- |
| wide | cover | contain (black bars) |
| narrow | contain (black bars) | cover |

Cover crops around the point `centerX: 50, centerY: 35` (a little above the
middle, where faces usually are), clamped so no gap shows. Square media counts
as landscape. There are no per-photo overrides.

Other settings in `siteConfig.ts`: site title, seconds per photo (6), crossfade
length, how many years the menu shows, `noIndex`.

## Slideshow behaviour

Photos stay 6 seconds; videos autoplay muted and advance when they end. Arrows,
keyboard left/right, swipe, space = pause/play a video, M = sound. Only the
current and the next slide load their media.

## Deploy webhook

`public/gitwebhook.php` verifies a GitHub push signature and runs
`~/deploy/photos.jeannierosenthal.org.sh`. It needs `config.local.php` beside
it in the web root (see `public/config.local.php.example`).
