# Scanning for updates

What "please scan for updates" means: bring the site up to date with the Photos library
after new tags (yours, or faces Apple has matched to a named person since) and new
favorites. It covers the years already on the site; a new year is still done with
[doing_a_year.md](doing_a_year.md).

The short version:

1. **Scan.** Compare the Photos library with the site. Changes nothing.
2. **New people.** Anyone newly tagged with one of the five goes on a picker page; the user
   ticks who gets a page under "By person".
3. **Names.** Add today's Photos names to the photos already on the site.
4. **Fetch.** Download, build and upload the new photos, year by year.
5. **Import.** Favorites become candidates in the admin; the rest are only for people's pages.
6. **Add.** Put the picked photos on people's pages.
7. **Publish** and check.

**Everything only adds.** No step removes or replaces a selection, a photo or a name, and
nothing is auto-picked into a section. Curated sections stay exactly as the user left them.

All steps run from the project folder with `tools/scan_updates.sh <step>`. It works in
`export/_scan/` (git-ignored), never in `export/<year>/`, so a year's earlier exports are
not rebuilt or re-imported.

## The rules

**The five** are Jeannie, Brian, Lilly, Charlie and Eve (`FAMILY` in `tools/build_media.py`).
Everyone else Photos names is a "name" (`media_names`).

**By person** on /previous/ lists the five, then the people with a page: the ones with a
`name` section in the admin (`categories.type = 'name'`, one per person, no year). Those
sections don't appear anywhere in the admin; they exist only to hold photos for that person's page.

**A person's page** (/people/<name>/) shows every photo on the site Photos names
them in together with at least one of the five: photos live in any section, plus the ones
added to their own section. The order is videos first, then the best by Apple's score
(overall + ½ curation, as the admin ranks candidates). Years with fewer than 3 photos are put
together with the nearest year ("2024–2026"). Past the last photo the slideshow moves on to the
year to the right, instead of looping.

**Photos picked for a person, per year:**

- only photos with them and at least one of the five, stills only;
- up to 10 a year, counting the ones already live first. Some people get more: set it with
  `php cli/set_photos_per_year.php <number|all|default> "<name>" ...` on production ("all" = every
  distinct moment, usually at most about 30 a year). It also gives them a page if they have none;
- then the best by Apple's score, one per burst (picks at least 2 minutes apart);
- none that is a near-duplicate of one already on their page that year (image hash within 5);
- not past the site's newest year (a 2027 photo would start a 2027 year on the site). The same
  goes for favorites: ones in a newer year are only counted, for when that year is done.

**New favorites** (Photos favorites with one of the five, not on the site yet) come in as
candidates for their year, like in doing a year: they show up in the admin for the user to
select. Favorite **videos** are not brought in: they come through the named-video folder
(doing_a_year.md, step 3). The scan only counts them. A favorite already on the site only for
someone's page becomes a candidate too (`cli/make_candidates.php`).

**Who is offered on the picker:** anyone tagged with one of the five in at least 3 photos
who has no page yet. People the user left unticked are remembered (`declined_names`, with how
many photos they were in then) and offered again only once they are in at least twice as many
photos, and at least 10. Those numbers are at the top of `tools/scan_updates.py`.

## Before starting

- **The other agent:** another agent sometimes works on the same database. Pull first
  (`git pull --ff-only`), and check the production selection count before and after each step:
  it may only go up.
- **Disk:** `fetch` stops when less than 8 GB is free. Photos keeps every original it
  downloads from iCloud, so the library grows by roughly the size of what is fetched (about
  14 MB a photo). If space is short, ask the user to make room first.
- **Renames in Photos:** rename the name on production too, in one
  transaction: `media_names.name`, and the person's section (`categories.name`, `slug`
  `person-<name>`, `rule_json`). Their page moves to the new address at the next publish.

## 1. Scan

```
tools/scan_updates.sh scan
```

Reads the site's state from production (`cli/scan_state.php`), then the Photos library, and
prints a summary (also in `export/_scan/summary.txt`):

```
new favorites to bring in as candidates: 37  (2025: 12, 2026: 25)
new favorite videos (not brought in; see docs/doing_a_year.md): 4  (2026: 4)
favorites already on the site only for someone's page (become candidates): 2
favorite photos in years not on the site yet (see docs/doing_a_year.md): 6  (2027: 6)
photos for people's pages: 140, of them to bring in: 96
photos to bring in, all told: 133
site photos with names from Photos: 1,580
people to offer for By person: 12  (picker: export/_scan/people/index.html)
```

Tell the user what it found before going on: how many favorites for which years, how many
photos for people's pages, and how big the download is.

## 2. New people

If the scan offers anyone, serve the picker and send the user the link:

```
cd export/_scan/people && python3 -m http.server 8140 --bind 127.0.0.1
```

Each row shows the person, how many photos they are in with the five, with whom, the years,
and four of their best photos. **Save** downloads `people_chosen_<date>.json` to Downloads. Then:

```
tools/scan_updates.sh people ~/Downloads/people_chosen_<date>.json
tools/scan_updates.sh scan        # again, so the new people's photos are picked
```

The first gives each ticked person a page; everyone else on the page is remembered as declined.

- **Not the people the user dislikes or doesn't know:** leave them unticked. They are
  remembered as declined.
- **Adults and children together:** nothing records whose friend someone is, and nothing needs to.
- **Someone missing** from the picker is usually not tagged in Photos yet: ask the user to tag
  them, then scan again.

## 3. Names

```
tools/scan_updates.sh names
```

Adds the names Photos gives the site's photos now (`cli/add_other_names.php`). New tags and
Apple's new face matches show up on people's pages right away, without downloading anything.

## 4. Fetch

```
tools/scan_updates.sh fetch
```

For each year, newest first: download the photos one at a time through Photos
(`fetch_via_photos_app.sh`, once more for failures), build them (`build_media.py`), upload
them to R2 (`upload_media.py`, twice), then delete the local originals. A year marked
`export/_scan/<year>/uploaded` is skipped when the step is run again. Run it in the background;
it takes about 8 minutes per 50 photos. A photo Photos refuses twice is left out: report it.

## 5. Import

```
tools/scan_updates.sh import
```

Imports each year's manifest on production (`import_manifest.php`) and hashes the new photos
(`hash_images.php`). Photos only for someone's page are `tag_only`: no section lists them as
candidates. Favorites are not, so they appear as candidates in the admin. Then the favorites
that were already on the site only for someone's page become candidates.

## 6. Add

```
tools/scan_updates.sh add
```

Runs `cli/add_person_photos.php` twice, a dry run and then for real, and prints the selection
count before and after. It skips photos already live somewhere (their pages show them anyway),
photos that don't name the person, and near-duplicates. The count goes up by exactly the
number added.

## 7. Publish and check

```
tools/scan_updates.sh publish
```

Then check:

- `/previous/`: the new people are listed, each with their photo count.
- A new person's page and one that grew: the year bar, and the photos load.
- The admin: the new favorites are candidates in their years.

Tell the user:

- what was added: favorites per year, photos on people's pages, new people;
- what was left out and why: favorite videos, photos Photos refused, people not tagged yet;
- the selection count before and after.

## Clean up

`export/_scan/` keeps the web-sized copies and the manifests, about 1 GB per 1,000
photos. Once the site is checked, delete it (`rm -rf export/_scan`). The originals are in R2.
