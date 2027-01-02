/**
 * Typed access to site-data.json, which is generated from the admin database
 * (never edit it by hand). Everything here tolerates missing years, missing
 * categories and empty arrays.
 */
import raw from './site-data.json';
import { siteConfig } from './siteConfig';

export type Fit = 'cover' | 'contain' | 'height' | 'width';

/** How a piece of media is fitted into the stage. See siteConfig.display. */
export interface FitRule {
  fit?: Fit;
  scale?: number;
  centerX?: number;
  centerY?: number;
  /**
   * With fit 'contain' and no `scale`: zoom in as far as this box of the image
   * ([left, top, right, bottom] in percent) still fits the screen, at most `maxScale`.
   */
  keep?: number[];
  maxScale?: number;
  /** With fit 'cover': crop at most this share (0..1) of the picture's height or width; past that, bars. */
  maxCrop?: number;
  alignX?: 'left' | 'center' | 'right';
  alignY?: 'top' | 'center' | 'bottom';
}

export interface Person {
  slug: string;
  name: string;
}

/** One entry of a category array in site-data.json. */
export interface MediaItem {
  uuid: string;
  kind: 'photo' | 'video';
  width: number;
  height: number;
  /** Path under the media base: the web JPEG, or the MP4 for videos. */
  src: string;
  thumb?: string;
  /** Videos only. */
  poster?: string;
  /** Local time without a zone, e.g. "2026-07-04T15:21:00". */
  takenAt?: string;
  /** Videos only, seconds. */
  duration?: number;
  /** Videos only: play from / stop at these seconds (trimmed in the admin). */
  start?: number;
  end?: number;
  people?: string[];
  /** On a person's page of someone besides the five: Apple's score (higher is better), for the order. */
  score?: number;
  /** Path of the full-resolution original (as it came out of Photos), for the Download link. */
  original?: string;
  /** Optional title typed in the admin. */
  title?: string;
  /**
   * The point to keep in view when the photo is cropped, in percent of the
   * image (x from the left, y from the top): the person's face in a person's
   * category, the middle of the family's faces in Family.
   */
  focus?: { x: number; y: number };
  /** The box around those faces, with a margin: [left, top, right, bottom] in percent. */
  keep?: number[];
  /** Positioning set by hand in the admin; wins over `focus` and the site defaults. */
  display?: { wide?: FitRule; narrow?: FitRule };
  /** Photos only: near-duplicate shots that were not selected, in the order they were taken. */
  similar?: MediaItem[];
}

/** One entry of a year's menu: Family, a person or a tag (India, Cruise, ...). */
export interface Section {
  slug: string;
  name: string;
  type?: 'family' | 'person' | 'tag';
}

interface YearData {
  year: number;
  /** The year's menu, in order; only sections with something in them. */
  sections?: Section[];
  categories?: Record<string, MediaItem[] | undefined>;
  /** Everyone else named in the year's photos (grandparents, friends, ...): name => their photos, in the order taken. */
  named?: Record<string, MediaItem[] | undefined>;
}

interface SiteData {
  generatedAt?: string;
  people?: Person[];
  years?: YearData[];
  /** The people besides the five listed under "By person" (chosen in the admin; their pages are not curated there). */
  byPerson?: string[];
}

/** A MediaItem resolved for the slideshow. */
export interface Slide {
  key: string;
  type: 'video' | 'image';
  src: string;
  poster?: string;
  width: number;
  height: number;
  /** Title and month, e.g. "Taj Mahal · July 2026" or just "July 2026"; empty when neither is known. */
  caption: string;
  /** URL of the full-resolution original; undefined when there is none. */
  download?: string;
  /** Videos only: the trimmed part to play, in seconds. */
  start?: number;
  end?: number;
  wide: FitRule;
  narrow: FitRule;
  /** Photos only: near-duplicate shots to look through from this slide. */
  similar: Slide[];
}

const data = raw as unknown as SiteData;

/** The category key of the all-family slideshow. */
export const FAMILY = 'family';

export const people: Person[] = (data.people ?? []).filter((p) => p?.slug && p.slug !== FAMILY);

const yearData: YearData[] = (data.years ?? [])
  .filter((y) => Number.isInteger(y?.year))
  .sort((a, b) => b.year - a.year);

/** Every year in the data, newest first. */
export const years: number[] = yearData.map((y) => y.year);

export const latestYear: number | undefined = years[0];

/** The years shown in the header menu. */
export const menuYears: number[] = years.slice(0, siteConfig.menuYears);

/** The older years, listed on /previous/. */
export const previousYears: number[] = years.slice(siteConfig.menuYears);

export const yearUrl = (year: number) => `/${year}/`;
/** How a year is shown: "2021", or a range such as "2005–2008" (siteConfig.yearLabels). */
export const yearLabel = (year: number) => siteConfig.yearLabels[year] ?? String(year);
export const categoryUrl = (year: number, category: string) =>
  category === FAMILY ? yearUrl(year) : `/${year}/${category}/`;

/** Filter entries when a year lists no sections of its own: Family first, then each person. */
export const categories: Section[] = [
  { slug: FAMILY, name: siteConfig.familyLabel },
  ...people,
];

/** A year's menu: Family, then the people and tags that have something in them that year. */
export function sectionsFor(year: number): Section[] {
  const listed = yearData.find((y) => y.year === year)?.sections?.filter((s) => s?.slug && s?.name);
  if (!listed?.length) return categories;
  return listed.map((s) => (s.slug === FAMILY ? { ...s, name: siteConfig.familyLabel } : s));
}

export const categoryName = (slug: string, year?: number) =>
  (year !== undefined ? sectionsFor(year) : categories).find((c) => c.slug === slug)?.name ?? slug;

const mediaUrl = (path?: string) => (path ? `${siteConfig.mediaBase}/${path.replace(/^\/+/, '')}` : undefined);

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

/** "2026-07-04T15:21:00" → "July 2026". Read from the string, so no time-zone shifts. */
export function monthYear(takenAt?: string): string {
  const m = /^(\d{4})-(\d{2})/.exec(takenAt ?? '');
  if (!m) return '';
  const month = MONTHS[Number(m[2]) - 1];
  return month ? `${month} ${m[1]}` : m[1];
}

/** The display rule, re-centered on the item's faces when their position is known. */
function centeredOn<T extends FitRule>(rule: T, focus?: { x: number; y: number }, keep?: number[]): T {
  if (!focus || !Number.isFinite(focus.x) || !Number.isFinite(focus.y)) return rule;
  const centered = { ...rule, centerX: focus.x, centerY: focus.y };
  // A picture shown whole is zoomed in a little, as far as the faces allow.
  if (rule.fit === 'contain' && keep?.length === 4) return { ...centered, keep, maxScale: siteConfig.autoZoomMax };
  return centered;
}

function toSlide(item: MediaItem): Slide | undefined {
  if (!item?.src) return undefined;
  const type = item.kind === 'video' ? 'video' : 'image';
  const width = Number(item.width) || 0;
  const height = Number(item.height) || 0;
  const orientation = height > width ? 'portrait' : 'landscape';
  return {
    key: item.uuid,
    type,
    src: mediaUrl(item.src)!,
    poster: type === 'video' ? mediaUrl(item.poster) : undefined,
    width,
    height,
    caption: [(item.title ?? '').trim(), monthYear(item.takenAt)].filter(Boolean).join(' · '),
    download: mediaUrl(item.original),
    start: type === 'video' && Number(item.start) > 0 ? Number(item.start) : undefined,
    end: type === 'video' && Number(item.end) > 0 ? Number(item.end) : undefined,
    wide: item.display?.wide ?? centeredOn(siteConfig.display.wide[orientation], item.focus, item.keep),
    narrow: item.display?.narrow ?? centeredOn(siteConfig.display.narrow[orientation], item.focus, item.keep),
    similar: type === 'image' ? toSlides(item.similar ?? []) : [],
  };
}

const toSlides = (items: MediaItem[]) => items.map(toSlide).filter((s): s is Slide => Boolean(s));

/** Slides of one category of one year, in display order. Empty when there are none. */
export function slidesFor(year: number | undefined, category: string = FAMILY): Slide[] {
  const items = yearData.find((y) => y.year === year)?.categories?.[category] ?? [];
  return toSlides(items);
}

/** /people/charlie/ (their newest year) or /people/charlie/2019/. */
export const personUrl = (slug: string, year?: number) => (year === undefined ? `/people/${slug}/` : `/people/${slug}/${year}/`);

/** "Lucy-Jane Saks" → "lucy-jane-saks". */
export const slugify = (name: string) =>
  name.normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

/**
 * Someone with a page under /people/: one of the five (their page shows their
 * section of each year) or anyone else named in the photos (every photo on the
 * site they are in, whatever the section).
 */
export interface PersonPage {
  slug: string;
  name: string;
  /** The Photos name, for the people who are not one of the five. */
  namedAs?: string;
}

const namedYears = (name: string) => yearData.filter((y) => (y.named?.[name]?.length ?? 0) > 0).map((y) => y.year);
const namedCount = (name: string) => yearData.reduce((sum, y) => sum + (y.named?.[name]?.length ?? 0), 0);
const surnameFirst = (name: string) => {
  const parts = name.trim().split(/\s+/);
  return `${parts[parts.length - 1]} ${parts.slice(0, -1).join(' ')}`.toLowerCase();
};

const sectionSlugs = new Set(people.map((p) => p.slug));

/** The years, newest first, in which this person's page has something to show. */
export function yearsFor(slug: string): number[] {
  const page = peoplePages.get(slug);
  if (page?.namedAs) return namedYears(page.namedAs);
  return years.filter((year) => sectionsFor(year).some((s) => s.slug === slug) && slidesFor(year, slug).length > 0);
}

// The people chosen in the admin; without that list, everyone named in enough of the photos.
const namedPeople: PersonPage[] = (data.byPerson
  ? data.byPerson.filter((name) => namedCount(name) > 0)
  : [...new Set(yearData.flatMap((y) => Object.keys(y.named ?? {})))].filter((name) => namedCount(name) >= siteConfig.byPersonMinimum))
  .map((name) => ({ slug: slugify(name), name, namedAs: name }))
  .filter((p) => p.slug && !sectionSlugs.has(p.slug))
  .sort((a, b) => surnameFirst(a.name).localeCompare(surnameFirst(b.name)));

const peoplePages = new Map<string, PersonPage>([
  ...people.map((p) => [p.slug, { slug: p.slug, name: p.name }] as [string, PersonPage]),
  ...namedPeople.map((p) => [p.slug, p] as [string, PersonPage]),
]);

/** The people listed under "By person": the five of us first, then everyone else, by surname. */
export const peopleWithPages: PersonPage[] = [...peoplePages.values()].filter((p) => yearsFor(p.slug).length > 0);

export const personName = (slug: string) => peoplePages.get(slug)?.name ?? slug;

/** One entry of a person's year bar: a year, or neighboring years put together ("2024–2026"). */
export interface YearGroup {
  /** In the URL: "2019" or "2024-2026". */
  key: string;
  label: string;
  /** Oldest first. */
  years: number[];
}

const firstYearOf = (year: number) => Number(/^\d{4}/.exec(yearLabel(year))?.[0] ?? year);

function toGroup(groupYears: number[]): YearGroup {
  const sorted = [...groupYears].sort((a, b) => a - b);
  const first = sorted[0];
  const last = sorted[sorted.length - 1];
  if (sorted.length === 1) return { key: String(first), label: yearLabel(first), years: sorted };
  return { key: `${firstYearOf(first)}-${last}`, label: `${firstYearOf(first)}–${last}`, years: sorted };
}

/**
 * A person's years, newest first, with thin years put together: while a group has
 * fewer than siteConfig.personYearMinimum photos, it joins the neighbor that is
 * closer in time (the smaller one when both are as close).
 */
export function yearGroupsFor(slug: string): YearGroup[] {
  const groups = yearsFor(slug)
    .sort((a, b) => a - b)
    .map((year) => ({ years: [year], count: personSlidesFor(slug, year).length }));
  while (groups.length > 1) {
    let i = -1;
    groups.forEach((g, j) => {
      if (g.count < siteConfig.personYearMinimum && (i < 0 || g.count < groups[i].count)) i = j;
    });
    if (i < 0) break;
    const gapBefore = i > 0 ? groups[i].years[0] - groups[i - 1].years[groups[i - 1].years.length - 1] : Infinity;
    const gapAfter = i < groups.length - 1 ? groups[i + 1].years[0] - groups[i].years[groups[i].years.length - 1] : Infinity;
    const j = gapBefore < gapAfter || (gapBefore === gapAfter && groups[i - 1].count <= groups[i + 1].count) ? i - 1 : i + 1;
    const [a, b] = j < i ? [j, i] : [i, j];
    groups.splice(a, 2, { years: [...groups[a].years, ...groups[b].years], count: groups[a].count + groups[b].count });
  }
  return groups.map((g) => toGroup(g.years)).reverse();
}

/** A person's slides for a group of years, oldest year first. */
export function personSlidesForGroup(slug: string, group: YearGroup): Slide[] {
  const page = peoplePages.get(slug);
  if (!page?.namedAs) return group.years.flatMap((year) => personSlidesFor(slug, year));
  // Someone else's page: videos first, then best first by Apple's scores, across the group's years.
  const items = group.years.flatMap((year) => yearData.find((y) => y.year === year)?.named?.[page.namedAs!] ?? []);
  items.sort((a, b) => Number(b.kind === 'video') - Number(a.kind === 'video') || (b.score ?? 0) - (a.score ?? 0));
  return toSlides(items);
}

/** How many photos (and videos) a person's page shows, over all their years. */
export const photoCountFor = (slug: string) => yearsFor(slug).reduce((sum, year) => sum + personSlidesFor(slug, year).length, 0);

/** A person's slides for one year: their section, or every photo they are named in. */
export function personSlidesFor(slug: string, year: number): Slide[] {
  const page = peoplePages.get(slug);
  if (page?.namedAs) return toSlides(yearData.find((y) => y.year === year)?.named?.[page.namedAs] ?? []);
  return slidesFor(year, slug);
}
