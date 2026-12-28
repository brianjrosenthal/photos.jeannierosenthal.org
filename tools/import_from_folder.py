#!/usr/bin/env python3
"""Fill in favorites that tools/export_favorites.sh could not get from iCloud.

Usage: tools/import_from_folder.py <year> <folder> [--dry-run]

<folder> holds files exported by hand from Photos (File > Export > Export
Unmodified Original). Each family favorite of the year that is not yet in
export/<year>/originals/ is copied there as <uuid>.<ext>, taken from:
  1. the Photos library itself, when the file is now stored on this Mac
     (the edited version when the photo has edits), otherwise
  2. the file in <folder> with the same original filename and the same size.
"""
import shutil
import sys
from pathlib import Path

import osxphotos

ROOT = Path(__file__).resolve().parent.parent
FAMILY = {"Brian Rosenthal", "Eugenie Lang Rosenthal", "Jeannie Rosenthal",
          "Lilly Rosenthal", "Charlie Rosenthal", "Eve Rosenthal"}


def main() -> int:
    arguments = [a for a in sys.argv[1:] if a != "--dry-run"]
    dry_run = "--dry-run" in sys.argv
    if len(arguments) != 2:
        print(__doc__)
        return 1
    year, folder = int(arguments[0]), Path(arguments[1]).expanduser()
    originals = ROOT / "export" / str(year) / "originals"
    have = {p.stem for p in originals.iterdir()}
    by_name = {}
    for path in folder.iterdir():
        if path.is_file() and not path.name.startswith("."):
            by_name.setdefault(path.name.lower(), []).append(path)

    photos = [p for p in osxphotos.PhotosDB().photos(images=True, movies=True)
              if p.favorite and p.date.year == year and FAMILY & set(p.persons) and p.uuid not in have]
    counts = {"library": 0, "folder": 0, "folder (edits not applied)": 0, "not found": 0}
    for photo in sorted(photos, key=lambda p: p.date):
        source, how = None, None
        edited = photo.path_edited if photo.hasadjustments else None
        if edited and Path(edited).exists():
            source, how = Path(edited), "library"
        elif not photo.hasadjustments and photo.path and Path(photo.path).exists():
            source, how = Path(photo.path), "library"
        else:
            same_size = [c for c in by_name.get(photo.original_filename.lower(), [])
                         if c.stat().st_size == photo.original_filesize]
            if same_size:
                source = same_size[0]
                how = "folder (edits not applied)" if photo.hasadjustments else "folder"
        if source is None:
            counts["not found"] += 1
            print(f"not found: {photo.original_filename}  {photo.date:%Y-%m-%d}  {'video' if photo.ismovie else 'photo'}")
            continue
        counts[how] += 1
        if not dry_run:
            shutil.copy2(source, originals / f"{photo.uuid}{source.suffix}")
    print(("would copy" if dry_run else "copied"), counts)
    return 0


if __name__ == "__main__":
    sys.exit(main())
