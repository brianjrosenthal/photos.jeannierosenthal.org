#!/usr/bin/env python3
"""Add videos (and photos) that are not in the Photos library (e.g. edited clips).

Usage: tools/add_videos.py <year> <folder> [--date YYYY-MM-DD] [--position N|date|end|none] [--also SLUG,...] [--people SLUG,...]
  --also      put every file in these sections too (e.g. a tag: --also cruise)
  --date      for files that carry no recording date
  --position  where in each person's section to put them: N (1 = first, the default),
              or "date" to slot them in by recording date after the section's first item,
              or "end", or "none" (only record and tag them: auto-pick places them later)
  --people    tag these people on every file whose name names nobody (e.g. camera files)
A name starting with "family_" goes into the Family section (all five tagged).
"evie" in a name means Eve.

Each item also gets Apple's quality scores from the Photos library item recorded
at the same moment (the clip it was exported from), when there is one, so
auto-pick can rank it against the rest.

Each file in <folder> must name family members, e.g. "lilly_with_dolphins.mp4"
or "brian_jeannie_dancing.mov": every family member named is tagged, and the
video goes into each of their sections (see --position). Other names in the
file name (friends) are ignored. For each file this
  - copies it to export/<year>/originals/<new uuid>.<ext>
  - builds the web video, poster and thumbnail (same as tools/build_media.py)
  - records it in export/<year>/added.json
A file already recorded there (same name and size) is skipped.

Afterwards: tools/upload_media.py <year>, then on the server
  php cli/add_uploaded_media.php added.json
"""
import json
import shutil
import subprocess
import sys
import uuid as uuidlib
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from build_media import ROOT, VIDEO_EXTENSIONS, build_photo, build_video  # noqa: E402
from PIL import Image  # noqa: E402

PHOTO_EXTENSIONS = {".jpg", ".jpeg", ".png", ".heic", ".webp"}

PEOPLE = ["brian", "jeannie", "lilly", "charlie", "eve"]
ALIASES = {"evie": "eve"}


def creation_time(path: Path) -> str | None:
    """The recording time stored in the file, "YYYY-MM-DDTHH:MM:SS", if any.

    Prefers the iPhone's own tag (local time where it was filmed, kept when a clip
    is trimmed or exported) over the file's creation_time (often the export time).
    """
    out = subprocess.run(["ffprobe", "-v", "error", "-show_entries",
                          "format_tags=com.apple.quicktime.creationdate,creation_time",
                          "-of", "json", str(path)], capture_output=True, text=True).stdout
    tags = json.loads(out or "{}").get("format", {}).get("tags", {})
    value = tags.get("com.apple.quicktime.creationdate") or tags.get("creation_time") or ""
    return value[:19] if len(value) >= 19 else None


def photo_time(path: Path) -> str | None:
    """The camera's DateTimeOriginal, "YYYY-MM-DDTHH:MM:SS", if any."""
    try:
        exif = Image.open(path).getexif()
        value = exif.get_ifd(0x8769).get(36867) or exif.get(306)
    except Exception:
        return None
    if not value or len(value) < 19:
        return None
    return value[:10].replace(":", "-") + "T" + value[11:19]


def sections_for(name: str) -> tuple[list[str], list[str]]:
    """(people tagged, sections to place in) for a file name."""
    if Path(name).stem.lower().startswith("family_"):
        return list(PEOPLE), ["family"]
    people = people_in(name)
    return people, people


def people_in(name: str) -> list[str]:
    """Family members named in a file name, in family order ("brian_jeannie_dancing" -> brian, jeannie)."""
    stem = Path(name).stem.lower().replace("-", "_").replace("charlie_brown", "charliebrown")  # Snoopy's Charlie Brown is not Charlie
    words = set(stem.split("_"))
    words |= {ALIASES[word] for word in words if word in ALIASES}
    return [slug for slug in PEOPLE if slug in words]


def library_scores(year: int) -> dict[str, tuple[float, float]]:
    """Photos library items of the year: "YYYY-MM-DDTHH:MM:SS" (local time) -> (aesthetic, curation)."""
    import osxphotos
    from datetime import datetime
    scores = {}
    for photo in osxphotos.PhotosDB().photos(from_date=datetime(year, 1, 1), to_date=datetime(year + 1, 1, 1)):
        score = photo.score
        if score and (score.overall or score.curation):
            scores[photo.date.strftime("%Y-%m-%dT%H:%M:%S")] = (round(score.overall or 0, 4), round(score.curation or 0, 4))
    return scores


def score_for(taken_at: str, scores: dict[str, tuple[float, float]]) -> tuple[float, float] | None:
    """The scores of the library item recorded within 2 seconds of taken_at, if any."""
    from datetime import datetime, timedelta
    moment = datetime.fromisoformat(taken_at)
    for offset in (0, -1, 1, -2, 2):
        found = scores.get((moment + timedelta(seconds=offset)).strftime("%Y-%m-%dT%H:%M:%S"))
        if found:
            return found
    return None


def main() -> int:
    arguments, options = [], {}
    argv = sys.argv[1:]
    while argv:
        word = argv.pop(0)
        if word in ("--date", "--position", "--also", "--people") and argv:
            options[word] = argv.pop(0)
        else:
            arguments.append(word)
    if len(arguments) != 2 or not arguments[0].isdigit():
        print(__doc__)
        return 1
    year, folder = int(arguments[0]), Path(arguments[1]).expanduser()
    position = options.get("--position", "1")
    position = position if position in ("date", "end", "none") else int(position)
    default_people = [slug.strip() for slug in options.get("--people", "").split(",") if slug.strip()]
    fallback_date = options.get("--date")
    also = [slug.strip() for slug in options.get("--also", "").split(",") if slug.strip()]
    year_dir = ROOT / "export" / str(year)
    added_path = year_dir / "added.json"
    added = json.loads(added_path.read_text())["items"] if added_path.exists() else []
    known = {(item["original_filename"], item["original_bytes"]) for item in added}

    sources = sorted(p for p in folder.iterdir()
                     if p.suffix.lower() in VIDEO_EXTENSIONS | PHOTO_EXTENSIONS and not p.name.startswith("."))
    scores = library_scores(year)
    times = {p: creation_time(p) if p.suffix.lower() in VIDEO_EXTENSIONS else photo_time(p) for p in sources}
    for source in sources:
        people, sections = sections_for(source.name)
        if not people and default_people:
            people, sections = list(default_people), list(default_people)
        sections = sections + [slug for slug in also if slug not in sections]
        if not people:
            print(f"skipped {source.name}: the name does not mention any of {', '.join(PEOPLE)}")
            continue
        if (source.name, source.stat().st_size) in known:
            print(f"already added: {source.name}")
            continue
        taken_at = times[source] if times[source] and times[source].startswith(str(year)) else None
        if taken_at is None and fallback_date:
            taken_at = f"{fallback_date}T12:00:00"
        if taken_at is None:
            print(f"skipped {source.name}: no recording date in {year}")
            continue
        uuid = str(uuidlib.uuid4()).upper()
        original = year_dir / "originals" / f"{uuid}{source.suffix.lower()}"
        shutil.copy2(source, original)
        is_video = source.suffix.lower() in VIDEO_EXTENSIONS
        built = build_video(year_dir, original, uuid) if is_video else build_photo(year_dir, original, uuid)
        found = score_for(taken_at, scores)
        place_in = {} if position == "none" else {slug: position for slug in sections}
        added.append({"uuid": uuid, "year": year, "original": f"{year}/originals/{original.name}",
                      "original_bytes": original.stat().st_size, "original_filename": source.name,
                      "taken_at": taken_at, "people": people, "place_in": place_in, "title": "",
                      **({"aesthetic_score": found[0], "curation_score": found[1]} if found else {}), **built})
        added_path.write_text(json.dumps({"year": year, "items": added}, indent=1))
        print(f"added {source.name} -> {uuid} ({', '.join(sections)}, {'score ' + str(found[0]) if found else 'no score'}, {str(built.get('duration', '')) + 's, ' if is_video else ''}taken {taken_at})")
    return 0


if __name__ == "__main__":
    sys.exit(main())
