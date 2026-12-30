#!/usr/bin/env python3
"""Rotate a published photo by 90 degrees: its web copy, thumbnail and original in R2.

Usage: tools/.venv/bin/python tools/rotate_photo.py <year> <photos uuid> [--ccw]
  (clockwise by default)

- Downloads web/<uuid>.jpg, thumb/<uuid>.jpg and the original from the bucket
  (local originals are usually deleted after a year is published), keeps the
  unrotated files in export/<year>/rotation_backup/, rotates, uploads them back
  under the same keys with the same headers, and updates the local copies.
- Updates export/<year>/manifest.json (width, height, face positions) so a later
  re-import does not undo the rotation.
- Prints the SQL for the production database (media size and face positions);
  run it on the server, then publish.

Browsers cache media for a year, so a hard refresh may be needed to see the change.
"""
import json
import shutil
import sys
from pathlib import Path

import boto3
from PIL import Image

sys.path.insert(0, str(Path(__file__).resolve().parent))
from upload_media import ROOT, Config, read_env  # noqa: E402


def rotate_file(source: Path, dest: Path, clockwise: bool, quality: int) -> tuple[int, int]:
    with Image.open(source) as image:
        exif = image.getexif()
        if 274 in exif:
            exif[274] = 1  # orientation: the pixels are now upright
        rotated = image.transpose(Image.Transpose.ROTATE_270 if clockwise else Image.Transpose.ROTATE_90)
        rotated.save(dest, "JPEG", quality=quality, exif=exif.tobytes(), optimize=True)
        return rotated.size


def rotate_face(x: float, y: float, clockwise: bool) -> list[float]:
    """Face position (0-1, y from the top) after the picture turns."""
    return [round(1 - y, 4), round(x, 4)] if clockwise else [round(y, 4), round(1 - x, 4)]


def main() -> int:
    args = [a for a in sys.argv[1:] if not a.startswith("--")]
    if len(args) != 2 or not args[0].isdigit():
        print(__doc__)
        return 1
    year, uuid = args
    clockwise = "--ccw" not in sys.argv
    year_dir = ROOT / "export" / year
    manifest_path = year_dir / "manifest.json"
    manifest = json.loads(manifest_path.read_text())
    item = next((i for i in manifest["items"] if i["uuid"] == uuid), None)
    if item is None or item.get("kind") != "photo":
        print(f"{uuid} is not a photo in {manifest_path}")
        return 1

    env = read_env(ROOT / ".env")
    bucket = env["R2_BUCKET"]
    s3 = boto3.client(
        "s3", endpoint_url=env["CLOUDFLARE_JURISDICTION_SPECIFIC_ENDPONT"].rstrip("/"),
        aws_access_key_id=env["CLOUDFLARE_S3_ACCESS_KEY"],
        aws_secret_access_key=env["CLOUDFLARE_S3_SECRET_ACCESS_KEY"], region_name="auto",
        config=Config(request_checksum_calculation="when_required", response_checksum_validation="when_required"))

    backup = year_dir / "rotation_backup"
    backup.mkdir(exist_ok=True)
    download_name = Path(item.get("original_filename") or uuid).stem + Path(item["original"]).suffix
    files = [  # (key, local copy to refresh, jpeg quality)
        (f"{year}/web/{uuid}.jpg", year_dir / "web" / f"{uuid}.jpg", 90),
        (f"{year}/thumb/{uuid}.jpg", year_dir / "thumb" / f"{uuid}.jpg", 80),
        (item["original"], None, 95),
    ]
    for key, local, quality in files:
        source = backup / key.replace("/", "_")
        if not source.exists():  # keep the first (unrotated) download if run twice
            s3.download_file(bucket, key, str(source))
        rotated = backup / ("rotated_" + source.name)
        size = rotate_file(source, rotated, clockwise, quality)
        extra = {"ContentType": "image/jpeg", "CacheControl": "public, max-age=31536000, immutable"}
        if "/originals/" in key:
            extra["ContentDisposition"] = f'attachment; filename="{download_name}"'
        s3.upload_file(str(rotated), bucket, key, ExtraArgs=extra)
        if local is not None:
            shutil.copy(rotated, local)
        print(f"rotated {key} -> {size[0]}x{size[1]}")

    item["width"], item["height"] = item["height"], item["width"]
    item["faces"] = {slug: rotate_face(x, y, clockwise) for slug, (x, y) in (item.get("faces") or {}).items()}
    manifest_path.write_text(json.dumps(manifest, indent=1))

    print("\n-- on the server: mysql photosjeannie -e \"...\"")
    print(f"UPDATE media SET width = {item['width']}, height = {item['height']} WHERE photos_uuid = '{uuid}';")
    for slug, (x, y) in item["faces"].items():
        print(f"UPDATE media_people mp JOIN media m ON m.id = mp.media_id JOIN people p ON p.id = mp.person_id "
              f"SET mp.face_x = {x}, mp.face_y = {y} WHERE m.photos_uuid = '{uuid}' AND p.slug = '{slug}';")
    return 0


if __name__ == "__main__":
    sys.exit(main())
