/**
 * Site-wide settings. Everything the slideshow needs to size and time media
 * lives here. The slides themselves come from site-data.json (see siteData.ts).
 */
import type { Fit, FitRule } from './siteData';

export const siteConfig = {
  siteName: 'Rosenthal Family Photos',
  description: 'The best Rosenthal family photos and videos of each year.',

  /** Ask search engines not to index the site (family photos). */
  noIndex: true,

  /**
   * Prefix for every media URL. Comes from PUBLIC_MEDIA_BASE in `.env`
   * (see .env.example): blank = '/media' on the same origin (public/media, a
   * symlink to ../export for local dev); in production the public origin of
   * the Cloudflare R2 bucket. Paths are identical in both places.
   */
  mediaBase: (import.meta.env.PUBLIC_MEDIA_BASE || '').trim().replace(/\/+$/, '') || '/media',

  /**
   * A year that stands for a range of small years: its photos are stored under the last
   * year of the range, and it is shown with this label.
   */
  yearLabels: { 2008: '2003–2008' } as Record<number, string>,

  /**
   * "By person" on /previous/ lists the five of us, then the people chosen in the
   * admin (their own sections). Only when the site data has no such list: everyone
   * else named in at least this many of the photos on the site.
   */
  byPersonMinimum: 5,

  /**
   * On a person's page, a year with fewer photos than this is put together with
   * the nearest year (or years) until the group has at least this many: "2024–2026".
   */
  personYearMinimum: 3,

  /** How many years the header menu shows before "Previous". */
  menuYears: 3,

  /** Label of the all-family category in the filter. */
  familyLabel: 'Family',

  /** Shown when a category has no items. */
  emptyText: 'No photos selected yet',

  /**
   * Which fit rules apply. 'wide' = the viewport is at least as wide as it is
   * tall (desktops, laptops, a phone held sideways); 'narrow' = taller than
   * wide (a phone or tablet held upright).
   */
  wideQuery: '(min-aspect-ratio: 1/1)',

  /** Height of the slideshow stage per viewport class. Any CSS length. */
  stage: {
    wide: { height: '100vh' },
    narrow: { height: '100svh' },
  },

  /** Seconds a PHOTO stays before advancing (videos advance when they end). */
  imageDuration: 6,

  /** Crossfade between slides, in seconds (0 = hard cut). */
  transitionDuration: 0.8,

  /**
   * Fit rules by viewport class × media orientation.
   *
   *   fit: 'cover'   fill the stage, crop whatever overflows
   *        'contain' show the whole frame, bars on two sides (backgroundColor)
   *        'height'  fit the stage height; crop or pillarbox the width
   *        'width'   fit the stage width; crop or letterbox the height
   *   scale: zoom after fitting (1 = none, 1.2 = 20% closer)
   *   centerX / centerY: 0–100, the point of the MEDIA that should sit at the
   *        center of the stage when the media overflows on that axis. It is
   *        clamped so an edge never shows a gap. 50/50 = centered. Faces tend
   *        to sit above the middle of a frame, so cover uses centerY 35.
   *   alignX / alignY: where the media sits when it is SMALLER than the stage
   *        on that axis (i.e. where the bars go). Default center.
   *
   * Square media counts as landscape.
   */
  display: {
    wide: {
      // Fill the screen, but on a very wide window crop at most 15% of the picture's
      // height; past that, bars at the sides. Keep in step with DEFAULTS in the admin's lib/DisplayRule.php.
      landscape: { fit: 'cover', centerX: 50, centerY: 35, maxCrop: 0.15 },
      portrait: { fit: 'contain', centerX: 50, centerY: 50 },
    },
    narrow: {
      landscape: { fit: 'contain', centerX: 50, centerY: 50 },
      portrait: { fit: 'cover', centerX: 50, centerY: 35 },
    },
  } satisfies Record<'wide' | 'narrow', Record<'landscape' | 'portrait', FitRule & { fit: Fit }>>,

  /**
   * A picture shown whole ('contain') whose faces are known is zoomed in
   * automatically: as far as the faces (plus a margin) still fit the screen,
   * but at most this much. 1 turns it off. Keep in step with
   * AUTOMATIC_MAXIMUM_ZOOM in the admin's lib/DisplayRule.php.
   */
  autoZoomMax: 1.5,

  /** Color behind letterboxed / pillarboxed media and between slides. */
  backgroundColor: '#000',

  /** Header / filter / caption text color over the slideshow. */
  menuColor: 'white' as 'white' | 'black',

  /** Glow behind that text so it stays readable over any photo. */
  shadowColor: 'rgba(0, 0, 0, 0.75)',

  /** localStorage key for the persisted sound on/off choice. */
  soundStorageKey: 'rfp-sound',
};
