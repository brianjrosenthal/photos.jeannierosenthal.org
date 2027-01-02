#!/bin/bash
# Fetch favorites that are only in iCloud by asking the Photos app to export
# them one at a time (the edited/current version: JPEG for photos, MOV for videos).
# Slower than tools/export_favorites.sh, but it works when PhotoKit downloads fail.
#
# Usage: tools/fetch_via_photos_app.sh <year> <list.tsv>
#   list.tsv: one item per line, "<photos uuid> TAB <photo|video> TAB <filename>"
# Each file ends up as export/<year>/originals/<uuid>.<ext>.
set -u
YEAR="$1"; LIST="$2"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
# EXPORT_DIR=export/_scan puts the files somewhere else than export/ (see docs/scan_for_updates.md).
EXPORT="${EXPORT_DIR:-$ROOT/export}"
ORIGINALS="$EXPORT/$YEAR/originals"
# Photos can only export into a folder it may write to: not the system temp folders.
INCOMING="$EXPORT/$YEAR/incoming"
mkdir -p "$ORIGINALS"
ok=0; failed=0
while IFS=$'\t' read -r uuid kind name _; do
  [ -n "$uuid" ] || continue
  if ls "$ORIGINALS/$uuid".* >/dev/null 2>&1; then continue; fi
  dir="$INCOMING/$uuid"; rm -rf "$dir"; mkdir -p "$dir"
  limit=240; [ "$kind" = video ] && limit=900
  osascript -e "with timeout of $limit seconds
tell application \"Photos\" to export {media item id \"$uuid/L0/001\"} to (POSIX file \"$dir\" as alias) without using originals
end timeout" >/dev/null 2>"$dir.err"
  # The file can land after the command returns: wait until it exists and stops growing.
  waited=0; last=-1; file=""
  while [ $waited -lt $limit ]; do
    file="$(find "$dir" -type f ! -name '.*' | head -1)"
    if [ -n "$file" ]; then
      size=$(stat -f %z "$file")
      [ "$size" -gt 0 ] && [ "$size" = "$last" ] && break
      last=$size
    fi
    sleep 4; waited=$((waited + 4))
    [ -z "$file" ] && [ $waited -ge 240 ] && break   # older iCloud photos can take minutes to arrive
  done
  if [ -n "$file" ] && [ "${last:-0}" -gt 0 ]; then
    mv "$file" "$ORIGINALS/$uuid.${file##*.}"; rm -rf "$dir" "$dir.err"
    ok=$((ok + 1)); echo "ok      $kind  $name  $last bytes"
  else
    failed=$((failed + 1)); echo "FAILED  $kind  $name  $(head -c 200 "$dir.err" 2>/dev/null | tr '\n' ' ')"
  fi
done < "$LIST"
echo "done: $ok fetched, $failed failed"
