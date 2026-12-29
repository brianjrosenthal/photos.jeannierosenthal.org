#!/usr/bin/env python3
"""Add videos that are not in the Photos library (e.g. edited clips).

Usage: tools/add_videos.py <year> <folder> [--date YYYY-MM-DD] [--position N]
  --date      for files that carry no recording date
  --position  where in the person's section to put them (default 1 = first)

Each file in <folder> must start with a family member's name, e.g.
"lilly_with_dolphins.mp4": that person is tagged, and the video is to be put
first in that person's section. For each file this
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
from build_media import ROOT, VIDEO_EXTENSIONS, build_video  # noqa: E402

PEOPLE = ["brian", "jeannie", "lilly", "charlie", "eve"]


def creation_time(path: Path) -> str | None:
    """The recording time stored in the file, "YYYY-MM-DDTHH:MM:SS", if any."""
    out = subprocess.run(["ffprobe", "-v", "error", "-show_entries", "format_tags=creation_time",
                          "-of", "default=nw=1:nk=1", str(path)], capture_output=True, text=True).stdout.strip()
    return out[:19] if len(out) >= 19 else None


def main() -> int:
    arguments, options = [], {}
    argv = sys.argv[1:]
    while argv:
        word = argv.pop(0)
        if word in ("--date", "--position") and argv:
            options[word] = argv.pop(0)
        else:
            arguments.append(word)
    if len(arguments) != 2 or not arguments[0].isdigit():
        print(__doc__)
        return 1
    year, folder = int(arguments[0]), Path(arguments[1]).expanduser()
    position = int(options.get("--position", 1))
    fallback_date = options.get("--date")
    year_dir = ROOT / "export" / str(year)
    added_path = year_dir / "added.json"
    added = json.loads(added_path.read_text())["items"] if added_path.exists() else []
    known = {(item["original_filename"], item["original_bytes"]) for item in added}

    sources = sorted(p for p in folder.iterdir() if p.suffix.lower() in VIDEO_EXTENSIONS and not p.name.startswith("."))
    times = {p: creation_time(p) for p in sources}
    for source in sources:
        person = next((slug for slug in PEOPLE if source.name.lower().startswith(slug)), None)
        if person is None:
            print(f"skipped {source.name}: the name does not start with one of {', '.join(PEOPLE)}")
            continue
        if (source.name, source.stat().st_size) in known:
            print(f"already added: {source.name}")
            continue
        # A clip trimmed later carries the day it was trimmed; use the earliest time in the folder for those.
        in_year = sorted(t for t in times.values() if t and t.startswith(str(year)))
        taken_at = times[source] if times[source] in in_year[:max(1, len(in_year) - 1)] or len(in_year) == 1 else (in_year[0] if in_year else None)
        if taken_at is None and fallback_date:
            taken_at = f"{fallback_date}T12:00:00"
        if taken_at is None:
            print(f"skipped {source.name}: no recording date in {year}")
            continue
        uuid = str(uuidlib.uuid4()).upper()
        original = year_dir / "originals" / f"{uuid}{source.suffix.lower()}"
        shutil.copy2(source, original)
        built = build_video(year_dir, original, uuid)
        added.append({"uuid": uuid, "year": year, "original": f"{year}/originals/{original.name}",
                      "original_bytes": original.stat().st_size, "original_filename": source.name,
                      "taken_at": taken_at, "people": [person], "place_in": {person: position}, "title": "", **built})
        added_path.write_text(json.dumps({"year": year, "items": added}, indent=1))
        print(f"added {source.name} -> {uuid} ({person}, {built['duration']}s, taken {taken_at})")
    return 0


if __name__ == "__main__":
    sys.exit(main())
