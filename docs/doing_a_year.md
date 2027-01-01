# Doing a year

How to add a new year (e.g. 2023) to photos.jeannierosenthal.org, from the Photos
library to a published, curated year, and how to clean up afterwards. Written
from doing 2026, 2025 and 2024.

The short version:

1. Gather the inputs: the named video folder, events to tag, other sources.
2. Download that year's favorite photos with one of us tagged, one at a time from iCloud.
3. Prepare the videos: join, fix rotation, name, then encode them.
4. Build and upload everything to Cloudflare R2.
5. Create the year's tags.
6. Import on production and auto-pick into the empty sections, Family first.
7. Check the result and publish.
8. Hand over for curation in the admin. From here on, never re-pick.
9. Clean up.

**2023 and earlier: stills first.** Do those years without videos, so the user doesn't
have to export, join and name clips first:

- **Skip step 3** (videos), the named-video folder, and video-based tag words.
- **Steps 2 and 4–9** stay the same. Base tag rules on dates and places only.
- **Videos later:** when the user has a named folder ready, run step 3 with
  `--position none`, upload, and run `add_uploaded_media.php`. The clips appear in the admin as
  candidates (the "videos" view lists them) without moving anything the user has arranged.

**Where home was, and who was born.** The picker's events depend on home: a day at home is
its own event, and days away make one trip.

- **Home:** Scarsdale and Manhattan from 2018. London (Greater London) from August 2014
  through 2017. The Bay Area (Mountain View, Palo Alto and around) until July 2014. These
  are `HOME_REGIONS` and `EARLIER_HOMES` in `lib/SelectionPicker.php`.
- **The rest of England or California counts as a trip,** even in the years we lived there.
- **Eve was born on Jul 21, 2017.** `people.first_year` (2017 for Eve) hides her section in
  earlier years. "Everyone" in a Family photo means the people born by then.
- **Non-favorites for a section** (Eve's first months): make a contact sheet from Photos'
  local previews, let the user tick the ones they want, and download only those. Import
  them without picking, so they appear as unselected candidates.
  Videos-first ordering then applies to whatever the user adds. Never re-pick a section to fit
  them in.

Paths below are relative to the project folder `~/vibe_coding/photos.jeannierosenthal.org`
unless they start with `~`. `<year>` is the year being done.

## What a year is made of

| Section | What goes in |
|---|---|
| Family | Items with two or more of us; items with all five come first |
| Jeannie, Brian, Lilly, Charlie, Eve | Items with that person, minus anything already in Family |
| Tags (per year, e.g. London, Performing) | Items matching the tag's dates, file names or places; may share items with Family and the people |

- **Order in every section:** videos first, then photos. Within each, the order is chosen for variety (see "Ordering" below).
- **Limit:** 100 items per section.
- **Menu:** shows only sections that have items, in this order: Family, Jeannie, Brian, Lilly, Charlie, Eve, then the tags.

## 0. Before starting

- **Disk:** a year needs roughly 20 GB under `export/<year>/` while it's being built: originals (about 12–15 GB), web copies, and encoded videos. Check with `df -h ~`.
- **Photos:** the Photos app must be open, and Terminal needs permission to control it.
- **The local site build copies `www/public/media`:** that's a link to the whole `export/` folder, so a plain `npm run build` in `www/` copies every original into `www/dist` and can fill the disk. To test-build locally, set the link aside first:

  ```
  cd www && mv public/media ../www_media_link_off && npm run build; mv ../www_media_link_off public/media
  ```

  The production build doesn't have this problem: it reads media from R2.

## 1. Gather the inputs

Ask for these up front:

- **The named video folder**, e.g. `~/Downloads/<year>_videos/`. These are hand-exported clips named after who is in them (see "Video naming").
- **Clips to join:** names with `join_with` (see step 3).
- **Events to tag** that year: trips, shows, scouts, a bar or bat mitzvah. Also look in the data for trips; see the survey in step 2.
- **Other sources:**
  - **Lilly's site:** her clips (e.g. Snoopy) are in its R2 bucket. The keys are in `~/vibe_coding/lillyrosenthal.com/.env`, and the titles and phone framing are in `src/data/<section>Slides.ts`.
  - **Dropbox folders:** e.g. professional event photos.
- **Who gets tagged** in unnamed files such as Dropbox camera files.

## 2. Photos: favorites with a family member

The candidates are favorites from that year in which at least one of the five is tagged:
Brian Rosenthal, Eugenie Lang Rosenthal / Jeannie Rosenthal, Lilly Rosenthal,
Charlie Rosenthal, Eve Rosenthal. Photos only; the videos come from the named folder.

- **Survey first** with osxphotos (`tools/.venv`). Look at:
  - counts per person, and how many have 2+ people or all five;
  - photos by month;
  - places away from home, grouped by day;
  - trips inside New York State. Ithaca, the Finger Lakes and Brant Lake hide among the home photos, so list them by city.
- **Copy the locally available photos** into `export/<year>/originals/<uuid>.<ext>`. Use the edited version if one exists.
- **Download the iCloud-only photos** with the Photos app, one at a time. This is the method that works; the bulk PhotoKit export stalls and fails.

  ```
  tools/fetch_via_photos_app.sh <year> needed_<year>.tsv     # lines: uuid TAB photo TAB filename
  ```

  It runs at about 12 seconds per photo, so 700 photos take about 2½ hours. Run it with `nohup` in the background.
- **Retry failures at the end** with a list of just the failed ones. Failures usually mean iCloud was slow, not that anything is broken.
- **Photos that aren't favorites:** fetch them only when a tag needs them (e.g. every photo from a trip). Put their uuids in `export/<year>/tag_only.json`; they're then imported as tag-only and never appear in Family or a person's section.
  - Non-favorites download much more slowly from iCloud, and many hit the script's 90-second wait. Give them more time, or skip them and add them later.

## 3. Videos

### Video naming

The file name decides who is tagged:

- **People:** every family name in it is tagged, e.g. `brian_jeannie_dancing.mov` → Brian and Jeannie.
- **"evie"** means Eve.
- **Friends' names** are ignored.
- **`family_...`** tags all five and goes to Family.
- **Topic words** in the name drive the tags and the variety grouping. Use clear ones (`snoopy`, `vahafta`, `bar_mitzvah`).
- **Substrings:** a tag matching `bar_mitzvah` also matches `charlie_daniel_bar_mitzvah` (a friend's). Use precise tag words such as `charlie_bar_mitzvah`.

### Joins and fixes, in `~/Downloads/<year>_videos/`

- **`join_with` files:** `x_1.mov` plus `x_join_with_1.mov`, `x_join_with_1b.mov`, and so on.
  - **Order:** check the recording times (`com.apple.quicktime.creationdate`). They have always matched the names, but where they disagree, go by the time.
  - **Same size, codec and frame rate:** join without re-encoding (lossless):

    ```
    ffmpeg -f concat -safe 0 -i list.txt -map 0:v:0 -map 0:a:0 -c copy -tag:v hvc1 \
      -movflags use_metadata_tags -metadata com.apple.quicktime.creationdate=<first clip's date> out.mov
    ```

  - **Different formats** (e.g. iPhone HDR plus an H.264 export): re-encode. Use `libx264 -crf 16`, and convert the HLG pieces to SDR with the same tone-mapping filter as `tools/build_media.py`, so the colors match the rest of the site.
  - **After joining:** move the pieces to `~/Downloads/<year>_videos/old/`. The import skips subfolders.
- **Missing seconds:** if clips cut from one long recording leave a gap, match their audio against the original to find exactly where each starts. Building from the original keeps the music continuous.
- **Phone turned mid-recording:** see `jeannie_brian_dancing_rotary_gala` (2024).
  - Make the output portrait if most of the clip is portrait.
  - Show the landscape part over a blurred, darkened copy of itself.
  - Through the turn, rotate the picture smoothly against the phone's own turn (ffmpeg `rotate` with a time expression).
- **Portrait clips going into a landscape video:**
  - Crop them to landscape with a crop that moves to follow the person (ffmpeg `crop` with a piecewise `y(t)`).
  - Make contact sheets with a grid to find the person at each moment.
  - Then check frames from the result. The first framing usually cuts off heads.
- **Lengths:** keep every video at full length. The user trims in the admin.
- **Cut and full versions:** if both exist (e.g. "Suppertime" and "Suppertime, Ending"), include both.

### Pre-check, then encode

- **Pre-check** that every file has a family name and a recording date in `<year>`. Two problems turned up before:
  - Exported `.mp4`s may have no recording date; give them one with `--date`.
  - A clip from Jan 1 of the next year belongs to that year, not this one.
- **Encode:**

  ```
  tools/.venv/bin/python -u tools/add_videos.py <year> ~/Downloads/<year>_videos --position none
  tools/.venv/bin/python -u tools/add_videos.py <year> <folder of undated files> --position none --date YYYY-MM-DD
  tools/.venv/bin/python -u tools/add_videos.py <year> ~/Dropbox/... --position none --people charlie
  ```

  - **`--position none`:** only records and tags the item; auto-pick places it later.
  - **Scores:** each clip borrows Apple's quality score from the Photos item recorded at the same second. Clips with no match rank at the median of their kind.
  - **Restarts:** re-running is safe. Files already added (same name and size) are skipped.
- **Clips from other sites:**
  - Stamp the recording date with `ffmpeg -c copy -metadata com.apple.quicktime.creationdate=... -movflags use_metadata_tags` before adding them.
  - Set their `title` in `export/<year>/added.json` before importing.
  - Afterwards, copy their phone framing (fit, zoom, center) from the source site with `DisplayRule::fromInput` / `setDisplayRules`.

## 4. Build and upload

```
tools/.venv/bin/python -u tools/build_media.py <year>      # web copies, thumbnails, posters, manifest.json (faces, scores, places)
tools/.venv/bin/python -u tools/upload_media.py <year>     # to R2; skips files already there at the same size
```

- **Order:** run `build_media` after the photos are downloaded and the videos added. It skips the uuids listed in `added.json`.
- **Uploads:** they are slow for the big originals and fast for everything else. Re-run until `--dry-run` says 0 files left to upload.
- **Names:** the manifest also carries `names`: everyone else Photos names in a photo (grandparents, friends). `import_manifest` adds them to `media_names` and never removes a name already there. They feed the person pages under "By person" on /previous/ (anyone in at least `byPersonMinimum` photos on the site, in `www/src/data/siteConfig.ts`). Photos spelled differently from the rest of the site are fixed in `NAME_ALIASES` in `build_media.py` (Lucy Saks → Lucy-Jane Saks).
- **Names for photos already on the site:** after tagging more people in Photos, write `{"<uuid>": ["Name", ...]}` for the site's photos and run `php cli/add_other_names.php <file>`. It only adds, so it is safe to run again.

## 5. Tags

Each year's tags are a migration in `admin.photos.jeannierosenthal.org/db_migrations/`
(see `011_tags_2025.sql`, `012_tag_only_media_and_tags_2024.sql`):

```sql
INSERT INTO categories (slug, name, person_id, type, year, rule_json, sort_order) VALUES
  ('london', 'London', NULL, 'tag', 2024, '{"dates": [["2024-06-23", "2024-06-30"]], "filenames": ["london"]}', 100), ...
```

- **What a rule matches:** an item matches if it fits any one of these:
  - `dates`: inclusive day ranges;
  - `filenames`: words in the original file name;
  - `places`: part of the Photos place name.
- **Place names:** write them as Photos does. Highland Park is "Highland Park, Chicagoland", not "…, Illinois". Look the names up before writing the rule.
- **Menu order:** `sort_order` from 100 up, in the order the user lists the tags.
- **Applying migrations:**
  - **Locally:** `mysql -uroot photos_jeannierosenthal_dev < file.sql`.
  - **On production:** from the deploy checkout, after pushing:

    ```
    ssh root@ssh.brianrosenthal.com "mysql photosjeannie < /home/brosenthal/deploy/photos.jeannierosenthal.org/admin.photos.jeannierosenthal.org/db_migrations/<file>.sql"
    ```

- **Adding tags later:** a tag can be added at any time without disturbing the other sections. Run `auto_pick.php <year> <slug>` for the new, empty tag only.

## 6. Import and pick on production

Commit and push first: the push deploys the admin and the public site. Then:

```
scp export/<year>/manifest.json root@ssh.brianrosenthal.com:/tmp/manifest_<year>.json
scp export/<year>/added.json    root@ssh.brianrosenthal.com:/tmp/added_<year>.json
ssh root@ssh.brianrosenthal.com
  chmod 644 /tmp/*_<year>.json
  mysql -N photosjeannie -e "SELECT COUNT(*) FROM selections WHERE year=<year>"   # must be 0
  cd /home/brosenthal/admin.photos.jeannierosenthal.org
  sudo -u brosenthal php cli/import_manifest.php /tmp/manifest_<year>.json
  sudo -u brosenthal php cli/add_uploaded_media.php /tmp/added_<year>.json
  sudo -u brosenthal php cli/auto_pick.php <year> family          # Family FIRST: people's sections skip Family items
  sudo -u brosenthal php cli/auto_pick.php <year>                 # the people and the tags
```

- **Rehearse first** on the local dev database (`photos_jeannierosenthal_dev`, admin at http://127.0.0.1:8087) and look at the openings before running on production.
- **Auto-pick only into empty sections.**
  - **Never use `--force`** or `--discard-hand-edits` on a section the user may have edited, without explicit approval for that section. Re-picking overwrote hand curation once, and the user's ordering was lost.
  - **The tool's own guard:** it skips sections that already have items, and with `--force` it still skips sections edited by hand.
- **`top_up_family.php <year> <n>`:** appends the best group photos to Family. It was used for 2025, before Family took every item with two or more of us; it's rarely needed now.

### Ordering: what auto-pick does

1. **Every video first, then the best photos** for the places left. Near-duplicate photos are skipped: at most one per 2 minutes.
2. **Family:** items with all five of us go first.
3. **Variety:** items are grouped into events, and each section opens with one item per event, best events first. The first 10 or so items never repeat an event. An event is:
   - a single day;
   - consecutive days in the same place away from home (one trip);
   - or named clips that share a topic word and were filmed within two weeks of each other (two nights of the same show).

## 7. Check and publish

- **Openings:** look at the first 10 items of every section. No event should repeat, and there should be no undated clips at the top.
- **Publish:** with the admin's Publish button, or on the server:

  ```
  ssh root@ssh.brianrosenthal.com "sudo -u brosenthal -i bash /home/brosenthal/deploy/photos.jeannierosenthal.org.sh"
  ```

- **Every page loads:** check `https://photos.jeannierosenthal.org/<year>/<section>/` for each section (with `-u rosenthal:10innes`), and spot-check a few media URLs on the R2 public URL.
- **Video playback in a browser test:** Playwright's own Chromium can't play H.264. Launch it with `channel: 'chrome'`.

## 8. Hand over for curation

From here the year is the user's: they arrange it in the admin
(https://admin.photos.jeannierosenthal.org). Don't re-pick it. Tools that help:

- **Candidate views:** "only favorites showing the section's people", "all favorites", and "only videos". The videos view is the way to add a video with only one of us to Family.
- **Moving and undoing:** drag to reorder, click a tile's number to send it to a position, and Ctrl-Z to undo a removal.
- **Position:** crop and center for computers and phones separately, plus zoom and "crop at most". Trim sets a video's start and end times.
- **Upload:** adds a photo that isn't in the library.

Later additions, such as photos that were slow to download, are just an import (`import_manifest.php` again). They show up as candidates without changing anything already arranged.

## 9. Clean up

Once the year is published and the uploads are complete:

- **Originals:** delete `export/<year>/originals/`; they're in R2 at full resolution. This is the bulk of the space, 12–20 GB a year.
  - **Keep:** `web/`, `thumb/`, `video/`, `poster/`, `manifest.json`, `added.json` and `tag_only.json`. They're small, and re-imports need them.
  - **For a year that's still in progress:** check each original against R2 (same key and size) before deleting it.
  - **For years the user calls done:** no need to check.
- **Download folders:** `export/<year>/incoming/` and empty `export/<year>_*` staging folders.
- **The user's source folders:** ask the user to delete `~/Downloads/<year>_videos` and its `old/`, `more_*` folders, Dropbox copies and so on, then empty the Trash.
- **Build output:** `www/dist/` if it was built locally.
- **Session scratch files:** fetch lists, logs, contact sheets, staged clips.
- **The Trash:** if anything was moved to the Trash along the way (e.g. 2026's join sources in `~/.Trash/more_videos_joined_sources`), it still takes up space until the Trash is emptied.
  - **Delete what we put there:** `rm -rf ~/.Trash/<item>`.
  - **Empty the whole Trash only with the user's OK:** it may hold other things.
- **Disk:** check with `df -h ~`. The space only comes back once the Trash is emptied.

## Lessons from the first three years

- **Exports:** download from iCloud one item at a time; the bulk exports fail.
- **Faces:** a person tagged by hand with no detected face has position (0,0). Skip those faces when centering.
- **Video size:** iPhone HDR video must be tone-mapped to SDR for browsers. Busy footage needs a bitrate cap (8 Mbit/s).
- **Duplicates:** a Photos video that duplicates a named clip (same time, same length) is hidden in favor of the named one.
- **Disk space:** the local site build copied 11 GB of media into `www/dist` and filled the disk (see step 0).
- **Asking:** confirm any event dates, names and tags with the user, and check unclear cases (files from other years, friends' events) instead of guessing.
