#!/usr/bin/env python3
"""Upload one year's media from export/<year>/ to the Cloudflare R2 bucket.

Usage: tools/.venv/bin/python tools/upload_media.py 2026 [--dry-run]

Uploads originals/ (full resolution), web/, thumb/, video/ and poster/ under
the key prefix "<year>/", the same layout as on disk. Skips objects that are
already in the bucket with the same size, so it is safe to re-run.

Credentials come from .env in the project root:
  CLOUDFLARE_S3_ACCESS_KEY, CLOUDFLARE_S3_SECRET_ACCESS_KEY,
  CLOUDFLARE_JURISDICTION_SPECIFIC_ENDPONT (the https://<account>.r2.cloudflarestorage.com URL),
  R2_BUCKET (bucket name)
"""
import json
import os
import mimetypes
import sys
from pathlib import Path

import boto3
from botocore.config import Config

ROOT = Path(__file__).resolve().parent.parent
# EXPORT_DIR=export/_scan uploads from somewhere else than export/ (same keys: "<year>/...").
EXPORT = Path(os.environ.get("EXPORT_DIR") or ROOT / "export").resolve()
FOLDERS = ["originals", "web", "thumb", "video", "poster"]
EXTRA_TYPES = {".heic": "image/heic", ".mov": "video/quicktime", ".mp4": "video/mp4", ".jpg": "image/jpeg", ".jpeg": "image/jpeg"}


def read_env(path: Path) -> dict:
    values = {}
    for line in path.read_text().splitlines():
        line = line.strip()
        if line and not line.startswith("#") and "=" in line:
            key, value = line.split("=", 1)
            values[key.strip()] = value.strip().strip('"').strip("'")
    return values


def main() -> int:
    args = [a for a in sys.argv[1:] if a != "--dry-run"]
    dry_run = "--dry-run" in sys.argv
    if len(args) != 1 or not args[0].isdigit():
        print(__doc__)
        return 1
    year = args[0]
    env = read_env(ROOT / ".env")
    missing = [k for k in ("CLOUDFLARE_S3_ACCESS_KEY", "CLOUDFLARE_S3_SECRET_ACCESS_KEY",
                           "CLOUDFLARE_JURISDICTION_SPECIFIC_ENDPONT", "R2_BUCKET") if not env.get(k)]
    if missing:
        print("missing in .env: " + ", ".join(missing))
        return 1
    bucket = env["R2_BUCKET"]
    s3 = boto3.client(
        "s3", endpoint_url=env["CLOUDFLARE_JURISDICTION_SPECIFIC_ENDPONT"].rstrip("/"),
        aws_access_key_id=env["CLOUDFLARE_S3_ACCESS_KEY"],
        aws_secret_access_key=env["CLOUDFLARE_S3_SECRET_ACCESS_KEY"], region_name="auto",
        # R2 drops the connection on boto3's default streaming checksums for file uploads.
        config=Config(request_checksum_calculation="when_required",
                      response_checksum_validation="when_required",
                      retries={"max_attempts": 5, "mode": "standard"}))

    existing = {}
    for page in s3.get_paginator("list_objects_v2").paginate(Bucket=bucket, Prefix=f"{year}/"):
        for obj in page.get("Contents", []):
            existing[obj["Key"]] = obj["Size"]

    # Originals download under the name they had in Photos (IMG_1234.HEIC), not the UUID.
    manifest_path = EXPORT / year / "manifest.json"
    download_names = {}
    if manifest_path.exists():
        for item in json.loads(manifest_path.read_text())["items"]:
            name = "".join(c for c in (item.get("original_filename") or "") if c.isascii() and c not in '"\\\r\n')
            if name:
                download_names[Path(item["original"]).name] = Path(name).stem + Path(item["original"]).suffix

    added_path = EXPORT / year / "added.json"
    if added_path.exists():  # files added by hand keep the name they came with
        for item in json.loads(added_path.read_text())["items"]:
            name = "".join(c for c in item.get("original_filename", "") if c.isascii() and c not in '"\\\r\n')
            if name:
                download_names[Path(item["original"]).name] = name

    uploaded = skipped = 0
    total_bytes = 0
    for folder in FOLDERS:
        directory = EXPORT / year / folder
        if not directory.is_dir():
            continue
        for path in sorted(p for p in directory.iterdir() if p.is_file() and not p.name.startswith(".")):
            key = f"{year}/{folder}/{path.name}"
            size = path.stat().st_size
            if existing.get(key) == size:
                skipped += 1
                continue
            content_type = EXTRA_TYPES.get(path.suffix.lower()) or mimetypes.guess_type(path.name)[0] or "application/octet-stream"
            extra = {"ContentType": content_type, "CacheControl": "public, max-age=31536000, immutable"}
            if folder == "originals":  # the Download link: save the file instead of opening it
                extra["ContentDisposition"] = f'attachment; filename="{download_names.get(path.name, path.name)}"'
            if not dry_run:
                s3.upload_file(str(path), bucket, key, ExtraArgs=extra)
            uploaded += 1
            total_bytes += size
            if uploaded % 50 == 0:
                print(f"  {uploaded} uploaded ...")
    verb = "would upload" if dry_run else "uploaded"
    print(f"{verb} {uploaded} files ({total_bytes / 1e6:.0f} MB), {skipped} already in the bucket")
    return 0


if __name__ == "__main__":
    sys.exit(main())
