#!/usr/bin/env python3
"""Scan the Photos library for what the site does not have yet (docs/scan_for_updates.md).

Usage: tools/.venv/bin/python tools/scan_updates.py <state.json>
  state.json: from the admin's cli/scan_state.php on production (tools/scan_updates.sh state).

Writes export/_scan/ (git-ignored; EXPORT_DIR points the build tools there):
  names.json                 names Photos gives the site's photos now (for cli/add_other_names.php)
  people/index.html          picker: people not on "By person" yet, tagged with one of the five
  people/offered.json        who the picker offers, with their photo counts (cli/choose_people.php)
  picks.json                 photos for the people on "By person" (cli/add_person_photos.php)
  promote.json               photos on the site only for someone's page that are favorites now
  fetch_<year>.tsv           photos to bring in, per year (tools/fetch_via_photos_app.sh)
  <year>/tag_only.json       the ones of those that are only for someone's page, not favorites
  summary.txt                what the scan found
Reads Photos only; changes nothing on the site.
"""
import collections
import json
import shutil
import subprocess
import sys
from pathlib import Path

import osxphotos

sys.path.insert(0, str(Path(__file__).resolve().parent))
from build_media import FAMILY, NAME_ALIASES  # noqa: E402  (same names as the manifests)

ROOT = Path(__file__).resolve().parent.parent
SCAN = ROOT / "export" / "_scan"

PER_YEAR = 10              # photos per person per year on their page (per person: cli/set_photos_per_year.php)
BURST_SECONDS = 120        # one photo per burst: picks are at least this far apart
OFFER_MINIMUM = 3          # offered on the picker once in this many photos with one of the five
REOFFER_FACTOR = 2         # a declined person comes back once in this many times more photos...
REOFFER_MINIMUM = 10       # ...and at least this many
THUMBS_PER_PERSON = 4


def rank(photo) -> float:
    """Apple's score, as the admin ranks candidates (RANK_SCORE_SQL)."""
    return (photo.score.overall or 0) + 0.5 * (photo.score.curation or 0)


def other_names(photo) -> set:
    return {NAME_ALIASES.get(n, n) for n in photo.persons if n and n != "_UNKNOWN_" and n not in FAMILY}


def pick_for_year(rows: list, live: set, limit) -> list:
    """Up to limit photos (None: no limit): the ones already live first, then the best, one per burst."""
    cap = len(rows) if limit is None else limit
    picks = [r for r in rows if r[1] in live][:cap]
    chosen = {r[1] for r in picks}
    for r in sorted(rows, reverse=True):
        if len(picks) >= cap:
            break
        if r[1] in chosen or any(abs(r[2] - q[2]) < BURST_SECONDS for q in picks):
            continue
        picks.append(r)
    return picks


def write_picker(offered: list, db, out: Path) -> None:
    thumbs = out / "t"
    thumbs.mkdir(parents=True, exist_ok=True)
    rows = []
    for person in offered:
        images = []
        for uuid in person["thumbs"]:
            dest = thumbs / f"{uuid}.jpg"
            if not dest.exists():
                photo = db.get_photo(uuid)
                src = (photo.path_derivatives or [None])[0] or photo.path
                if src:
                    subprocess.run(["sips", "-Z", "300", "-s", "format", "jpeg", src, "--out", str(dest)], capture_output=True)
            if dest.exists():
                images.append(f'<img loading="lazy" src="t/{uuid}.jpg">')
        years = str(person["first"]) if person["first"] == person["last"] else f'{person["first"]}–{person["last"]}'
        again = f' · declined before at {person["declined"]}' if person["declined"] is not None else ""
        name = person["name"].replace("&", "&amp;").replace("<", "&lt;").replace('"', "&quot;")
        rows.append(f'<div class="row"><label><input type="checkbox" data-name="{name}"> <b>{name}</b></label>'
                    f'<div class="facts">{person["count"]} photos with {person["with"]} · {years}{again}</div>'
                    f'<div class="thumbs">{"".join(images)}</div></div>')
    stamp = subprocess.run(["date", "+%Y-%m-%d"], capture_output=True, text=True).stdout.strip()
    (out / "index.html").write_text(PICKER.replace("{rows}", "\n".join(rows)).replace("{file}", f"people_chosen_{stamp}.json")
                                    .replace("{count}", str(len(offered))))


PICKER = """<!DOCTYPE html><html><head><meta charset="utf-8"><title>New people for By person</title><style>
body{font:14px -apple-system,system-ui,sans-serif;margin:0;background:#f5f5f4;color:#222}
header{position:sticky;top:0;background:#fff;border-bottom:1px solid #ddd;padding:12px 20px;z-index:2}
h1{font-size:18px;margin:0 0 4px}
.row{background:#fff;margin:8px 20px;padding:10px 14px;border-radius:8px;border:1px solid #ddd;display:grid;grid-template-columns:280px 1fr;gap:4px 16px;align-items:center}
.row.off{opacity:.55} .facts{color:#555;font-size:13px} .thumbs{grid-column:1/3;display:flex;gap:6px} .thumbs img{height:110px;border-radius:4px}
label{font-size:15px;cursor:pointer} button{background:#2456c7;color:#fff;border:0;border-radius:6px;padding:8px 16px;font-size:14px;cursor:pointer}
</style></head><body>
<header><h1>{count} people tagged with one of the five who are not on “By person” yet</h1>
<span id="count"></span> · <button id="save">Save</button>
<span style="color:#666;font-size:13px"> Tick the ones who should get a page. Everyone left unticked is remembered as declined. Saves {file} to Downloads.</span></header>
<main>{rows}</main>
<script>
const boxes=[...document.querySelectorAll('input[data-name]')];
function upd(){boxes.forEach(b=>b.closest('.row').classList.toggle('off',!b.checked));document.getElementById('count').textContent=boxes.filter(b=>b.checked).length+' ticked';}
boxes.forEach(b=>b.addEventListener('change',upd));
document.getElementById('save').onclick=()=>{const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([JSON.stringify(boxes.filter(b=>b.checked).map(b=>b.dataset.name),null,1)],{type:'application/json'}));a.download='{file}';a.click();document.getElementById('save').textContent='Saved ✓';};
upd();
</script></body></html>
"""


def main() -> int:
    if len(sys.argv) != 2:
        print(__doc__)
        return 1
    state = json.loads(Path(sys.argv[1]).read_text())
    media = state["media"]                                   # uuid -> [year, live, tag_only]
    live = {u for u, (_, is_live, _) in media.items() if is_live}
    people = set(state["people"])
    declined = state.get("declined") or {}
    limits = {n: (None if v == "all" else int(v)) for n, v in (state.get("limits") or {}).items()}
    newest_year = max((y for y, is_live, _ in media.values() if is_live), default=0)

    if SCAN.exists():
        for old in SCAN.glob("fetch_*.tsv"):
            old.unlink()
    SCAN.mkdir(parents=True, exist_ok=True)

    print("reading Photos library ...", flush=True)
    db = osxphotos.PhotosDB()
    names = {}                                               # site photo -> names now
    with_five = collections.defaultdict(list)                # name -> [(rank, uuid, timestamp, year, who)]
    favorites, favorite_videos, promote = [], collections.Counter(), []
    newer_favorites = collections.Counter()                  # a year not on the site yet: doing_a_year.md
    for photo in db.photos():
        if not photo.date:
            continue
        others = other_names(photo)
        if photo.uuid in media and others:
            names[photo.uuid] = sorted(others)
        five = [FAMILY[n] for n in photo.persons if n in FAMILY]
        if not five:
            continue
        if photo.favorite:
            if photo.ismovie:
                if photo.uuid not in media:
                    favorite_videos[photo.date.year] += 1     # videos come in by hand (docs/doing_a_year.md)
            elif photo.uuid not in media:
                if photo.date.year > newest_year:
                    newer_favorites[photo.date.year] += 1
                else:
                    favorites.append(photo)
            elif media[photo.uuid][2]:
                promote.append(photo.uuid)
        if photo.ismovie:
            continue
        for name in others:
            with_five[name].append((rank(photo), photo.uuid, photo.date.timestamp(), photo.date.year, five))

    # People on "By person": up to PER_YEAR photos a year (not past the site's newest year).
    picks, fetch_for_people = [], {}
    for name in sorted(people):
        by_year = collections.defaultdict(list)
        for row in with_five.get(name, []):
            if row[3] <= newest_year:
                by_year[row[3]].append(row)
        for year, rows in by_year.items():
            for r in pick_for_year(rows, live, limits.get(name, PER_YEAR)):
                if r[1] in live:
                    continue                                 # on their page already
                picks.append({"name": name, "uuid": r[1]})
                if r[1] not in media:
                    fetch_for_people[r[1]] = year

    # People to offer: tagged with one of the five, not on "By person", not declined (unless many more photos).
    offered = []
    for name, rows in with_five.items():
        count = len(rows)
        if name in people or count < OFFER_MINIMUM:
            continue
        before = declined.get(name)
        if before is not None and count < max(REOFFER_MINIMUM, REOFFER_FACTOR * before):
            continue
        who = collections.Counter(slug for r in rows for slug in r[4])
        years = [r[3] for r in rows]
        offered.append({"name": name, "count": count, "first": min(years), "last": max(years),
                        "with": ", ".join(s.capitalize() for s, _ in who.most_common(2)), "declined": before,
                        "thumbs": [r[1] for r in sorted(rows, reverse=True)[:THUMBS_PER_PERSON]]})
    offered.sort(key=lambda p: -p["count"])

    # What to bring in, per year: new favorites (candidates) and photos only for someone's page (tag_only).
    fetch = collections.defaultdict(dict)
    favorite_uuids = set()
    for photo in favorites:
        fetch[photo.date.year][photo.uuid] = photo.original_filename
        favorite_uuids.add(photo.uuid)
    for uuid, year in fetch_for_people.items():
        fetch[year].setdefault(uuid, db.get_photo(uuid).original_filename)
    for year, items in fetch.items():
        (SCAN / f"fetch_{year}.tsv").write_text("".join(f"{u}\tphoto\t{n}\n" for u, n in items.items()))
        (SCAN / str(year)).mkdir(exist_ok=True)
        (SCAN / str(year) / "tag_only.json").write_text(json.dumps(sorted(set(items) - favorite_uuids)))

    (SCAN / "names.json").write_text(json.dumps(names))
    (SCAN / "picks.json").write_text(json.dumps(picks))
    (SCAN / "promote.json").write_text(json.dumps(promote))
    people_dir = SCAN / "people"
    if people_dir.exists():
        shutil.rmtree(people_dir)
    people_dir.mkdir()
    (people_dir / "offered.json").write_text(json.dumps({p["name"]: p["count"] for p in offered}))
    if offered:
        print("making the picker page ...", flush=True)
        write_picker(offered, db, people_dir)

    lines = [
        f"new favorites to bring in as candidates: {len(favorites)}"
        + (f"  ({', '.join(f'{y}: {n}' for y, n in sorted(collections.Counter(p.date.year for p in favorites).items()))})" if favorites else ""),
        f"new favorite videos (not brought in; see docs/doing_a_year.md): {sum(favorite_videos.values())}"
        + (f"  ({', '.join(f'{y}: {n}' for y, n in sorted(favorite_videos.items()))})" if favorite_videos else ""),
        f"favorites already on the site only for someone's page (become candidates): {len(promote)}",
        f"favorite photos in years not on the site yet (see docs/doing_a_year.md): {sum(newer_favorites.values())}"
        + (f"  ({', '.join(f'{y}: {n}' for y, n in sorted(newer_favorites.items()))})" if newer_favorites else ""),
        f"photos for people's pages: {len(picks)}, of them to bring in: {len(fetch_for_people)}",
        f"photos to bring in, all told: {sum(len(v) for v in fetch.values())}",
        f"site photos with names from Photos: {len(names)}",
        f"people to offer for By person: {len(offered)}" + (f"  (picker: {people_dir / 'index.html'})" if offered else ""),
    ]
    (SCAN / "summary.txt").write_text("\n".join(lines) + "\n")
    print("\n".join(lines))
    return 0


if __name__ == "__main__":
    sys.exit(main())
