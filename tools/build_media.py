#!/usr/bin/env python3
"""Build web-sized media and the manifest for one year's exported favorites.

Usage: tools/.venv/bin/python tools/build_media.py 2026

Reads   export/<year>/originals/<uuid>.<ext>   (written by export_favorites.sh)
Writes  export/<year>/web/<uuid>.jpg      photo, long edge <= 2560
        export/<year>/thumb/<uuid>.jpg    photo or video thumbnail, long edge <= 600
        export/<year>/video/<uuid>.mp4    H.264/AAC, <= 1080p, SDR, faststart
        export/<year>/poster/<uuid>.jpg   video poster frame
        export/<year>/manifest.json       metadata from Photos for every item

Incremental: existing derivative files are kept. The folder layout under
export/ is the same as the object keys in the R2 bucket.
"""
import json
import os
import subprocess
import sys
from pathlib import Path

import osxphotos
from PIL import Image, ImageOps
from pillow_heif import register_heif_opener

register_heif_opener()

ROOT = Path(__file__).resolve().parent.parent
# EXPORT_DIR=export/_scan builds somewhere else than export/ (see docs/scan_for_updates.md).
EXPORT = Path(os.environ.get("EXPORT_DIR") or ROOT / "export").resolve()
WEB_LONG_EDGE = 2560
THUMB_LONG_EDGE = 600
VIDEO_MAX_HEIGHT = 1080
VIDEO_MAX_BITRATE = "8M"
VIDEO_EXTENSIONS = {".mov", ".mp4", ".m4v"}

# Photos person name -> site slug. Jeannie appears under two names in the library.
# Everyone else Photos names is kept as a name (media_names). Spell a few the way the rest of the site does.
NAME_ALIASES = {
    "Lucy Saks": "Lucy-Jane Saks",
}

FAMILY = {
    "Brian Rosenthal": "brian",
    "Eugenie Lang Rosenthal": "jeannie",
    "Jeannie Rosenthal": "jeannie",
    "Lilly Rosenthal": "lilly",
    "Charlie Rosenthal": "charlie",
    "Eve Rosenthal": "eve",
}


def save_resized_jpeg(image: Image.Image, dest: Path, long_edge: int, quality: int) -> tuple[int, int]:
    copy = image.copy()
    copy.thumbnail((long_edge, long_edge), Image.LANCZOS)
    dest.parent.mkdir(parents=True, exist_ok=True)
    copy.save(dest, "JPEG", quality=quality, optimize=True, progressive=True)
    return copy.size


def open_upright_rgb(path: Path) -> Image.Image:
    image = Image.open(path)
    image = ImageOps.exif_transpose(image)
    return image.convert("RGB")


def image_size(path: Path) -> tuple[int, int]:
    with Image.open(path) as image:
        return image.size


def probe_video(path: Path) -> dict:
    out = subprocess.run(
        ["ffprobe", "-v", "error", "-select_streams", "v:0", "-show_entries",
         "stream=color_transfer:format=duration", "-of", "json", str(path)],
        capture_output=True, text=True, check=True).stdout
    data = json.loads(out)
    stream = (data.get("streams") or [{}])[0]
    return {
        "duration": float(data.get("format", {}).get("duration") or 0),
        "is_hdr": stream.get("color_transfer") in ("arib-std-b67", "smpte2084"),
    }


def transcode_video(src: Path, dest: Path, is_hdr: bool) -> None:
    scale = f"scale=-2:'min({VIDEO_MAX_HEIGHT},ih)'"
    if is_hdr:  # iPhone HLG/Dolby Vision -> SDR, otherwise colors look washed out in browsers
        filters = ("zscale=t=linear:npl=100,format=gbrpf32le,zscale=p=bt709,"
                   "tonemap=tonemap=hable:desat=0,zscale=t=bt709:m=bt709:r=tv,format=yuv420p," + scale)
    else:
        filters = scale + ",format=yuv420p"
    dest.parent.mkdir(parents=True, exist_ok=True)
    tmp = dest.with_suffix(".part.mp4")
    subprocess.run(
        ["ffmpeg", "-v", "error", "-y", "-i", str(src), "-vf", filters,
         "-c:v", "libx264", "-preset", "medium", "-crf", "22", "-fpsmax", "60",
         # Busy footage (water, crowds) would otherwise come out at 25 Mbit/s: too heavy to stream.
         "-maxrate", VIDEO_MAX_BITRATE, "-bufsize", "16M",
         "-c:a", "aac", "-b:a", "128k", "-movflags", "+faststart",
         "-map_metadata", "-1", str(tmp)],
        check=True)
    tmp.rename(dest)


def extract_poster(video: Path, dest: Path, duration: float) -> None:
    dest.parent.mkdir(parents=True, exist_ok=True)
    at = min(1.0, duration / 2)
    subprocess.run(
        ["ffmpeg", "-v", "error", "-y", "-ss", f"{at:.2f}", "-i", str(video),
         "-frames:v", "1", "-q:v", "3", str(dest)],
        check=True)


def build_photo(year_dir: Path, original: Path, uuid: str) -> dict:
    web = year_dir / "web" / f"{uuid}.jpg"
    thumb = year_dir / "thumb" / f"{uuid}.jpg"
    if not (web.exists() and thumb.exists()):
        image = open_upright_rgb(original)
        save_resized_jpeg(image, web, WEB_LONG_EDGE, 86)
        save_resized_jpeg(image, thumb, THUMB_LONG_EDGE, 80)
    width, height = image_size(web)
    return {"kind": "photo", "width": width, "height": height}


def build_video(year_dir: Path, original: Path, uuid: str) -> dict:
    video = year_dir / "video" / f"{uuid}.mp4"
    poster = year_dir / "poster" / f"{uuid}.jpg"
    thumb = year_dir / "thumb" / f"{uuid}.jpg"
    if not video.exists():
        transcode_video(original, video, probe_video(original)["is_hdr"])
    duration = probe_video(video)["duration"]
    if not poster.exists():
        extract_poster(video, poster, duration)
    if not thumb.exists():
        save_resized_jpeg(open_upright_rgb(poster), thumb, THUMB_LONG_EDGE, 80)
    width, height = image_size(poster)
    return {"kind": "video", "width": width, "height": height, "duration": round(duration, 2)}


def photos_metadata(photo) -> dict:
    people = sorted({FAMILY[name] for name in photo.persons if name in FAMILY})
    # Where each family member's face is, as fractions of the upright image
    # (x from the left, y from the top). Photos stores y from the bottom.
    # When a person is detected twice, the larger face wins.
    faces, face_sizes = {}, {}
    for face in photo.face_info or []:
        slug = FAMILY.get(face.name)
        if slug is None or face.center_x is None or face.center_y is None:
            continue
        # A person tagged by hand, with no detected face, is stored at (0, 0) with size 0.
        if not face.size or (face.center_x == 0 and face.center_y == 0):
            continue
        if face.size <= face_sizes.get(slug, -1):
            continue
        face_sizes[slug] = face.size
        faces[slug] = [round(min(max(face.center_x, 0), 1), 4), round(min(max(1 - face.center_y, 0), 1), 4)]
    score = photo.score
    return {
        "original_filename": photo.original_filename,
        "taken_at": photo.date.strftime("%Y-%m-%dT%H:%M:%S"),  # local time where taken
        "people": people,
        # Everyone else Photos names in it (grandparents, friends, ...), for the site's person pages.
        "names": sorted({NAME_ALIASES.get(name, name) for name in photo.persons if name and name != "_UNKNOWN_" and name not in FAMILY}),
        "faces": faces,
        "face_count": len(photo.persons),
        "title": photo.title or "",
        "description": photo.description or "",
        "place": (photo.place.name if photo.place else "") or "",
        "aesthetic_score": round(score.overall or 0, 4),
        "curation_score": round(score.curation or 0, 4),
        "has_edits": bool(photo.hasadjustments),
    }


def main() -> int:
    if len(sys.argv) != 2 or not sys.argv[1].isdigit():
        print(__doc__)
        return 1
    year = int(sys.argv[1])
    year_dir = EXPORT / str(year)
    # Files added by hand (tools/add_videos.py) are not in the Photos library; they have their own list.
    added_path = year_dir / "added.json"
    added = {item["uuid"] for item in json.loads(added_path.read_text())["items"]} if added_path.exists() else set()
    # Photos fetched only for a tag (e.g. every photo of a trip, not just favorites): export/<year>/tag_only.json
    tag_only_path = year_dir / "tag_only.json"
    tag_only = set(json.loads(tag_only_path.read_text())) if tag_only_path.exists() else set()
    originals = sorted(p for p in (year_dir / "originals").iterdir() if not p.name.startswith(".") and p.stem not in added)
    if not originals:
        print(f"no originals in {year_dir / 'originals'}")
        return 1

    print("reading Photos library ...")
    photosdb = osxphotos.PhotosDB()
    by_uuid = {p.uuid: p for p in photosdb.photos(uuid=[o.stem for o in originals])}

    items, failures = [], []
    for index, original in enumerate(originals, 1):
        uuid = original.stem
        photo = by_uuid.get(uuid)
        if photo is None:
            failures.append(f"{original.name}: not found in Photos library")
            continue
        try:
            is_video = original.suffix.lower() in VIDEO_EXTENSIONS
            built = build_video(year_dir, original, uuid) if is_video else build_photo(year_dir, original, uuid)
        except Exception as error:  # keep going, report at the end
            failures.append(f"{original.name}: {error}")
            continue
        item = {"uuid": uuid, "year": year, "original": f"{year}/originals/{original.name}",
                "original_bytes": original.stat().st_size, **built, **photos_metadata(photo)}
        if uuid in tag_only:
            item["tag_only"] = True
        items.append(item)
        if index % 25 == 0:
            print(f"  {index} / {len(originals)}")

    manifest = year_dir / "manifest.json"
    manifest.write_text(json.dumps({"year": year, "items": items}, indent=1))
    print(f"wrote {manifest} with {len(items)} items")
    if failures:
        print(f"{len(failures)} FAILED:")
        for failure in failures:
            print("  " + failure)
        return 2
    return 0


if __name__ == "__main__":
    sys.exit(main())
