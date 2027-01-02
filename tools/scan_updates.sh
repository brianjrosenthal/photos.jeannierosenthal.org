#!/bin/bash
# Scan for updates: new tags, new people, new favorites (docs/scan_for_updates.md).
# Usage: tools/scan_updates.sh <step>
#   scan       read the site's state from production, then the Photos library: writes export/_scan/
#              and prints what is new. Changes nothing.
#   people <people_chosen_YYYY-MM-DD.json>
#              give the ticked people a page under "By person", remember the rest as declined.
#              Run scan again afterwards so their photos are picked.
#   names      add the names Photos gives the site's photos now (only adds).
#   fetch      download, build and upload the new photos, year by year (stops if the disk gets full).
#   import     import them on production (favorites as candidates, the rest only for people's pages),
#              hash them, and make favorites that were only on people's pages candidates.
#   add        put the picked photos on people's pages (dry run first, then for real).
#   publish    rebuild the public site.
# Everything only adds: nothing on the site is removed or replaced.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SCAN="$ROOT/export/_scan"
PY="$ROOT/tools/.venv/bin/python"
SERVER=root@ssh.brianrosenthal.com
ADMIN=/home/brosenthal/admin.photos.jeannierosenthal.org
MIN_FREE_GB=8
export EXPORT_DIR="$SCAN"

free_gb() { df -g "$HOME" | awk 'NR==2{print $4}'; }
# Copy a file to the server and run an admin command on it: on_server <local file> <php command with FILE>
on_server() {
  local name; name="scan_$(basename "$1")"
  scp -q "$1" "$SERVER:/tmp/$name"
  ssh "$SERVER" "chmod 644 /tmp/$name; cd $ADMIN && sudo -u brosenthal ${2//FILE//tmp/$name}"
}
selections() { ssh "$SERVER" "mysql photosjeannie -N -e 'SELECT COUNT(*) FROM selections'"; }

case "${1:-}" in
  scan)
    mkdir -p "$SCAN"
    ssh "$SERVER" "cd $ADMIN && sudo -u brosenthal php cli/scan_state.php" > "$SCAN/state.json"
    "$PY" -u "$ROOT/tools/scan_updates.py" "$SCAN/state.json" 2>&1 | grep -v Warning
    ;;
  people)
    chosen="${2:?usage: scan_updates.sh people <people_chosen_YYYY-MM-DD.json>}"
    on_server "$SCAN/people/offered.json" "true"
    scp -q "$chosen" "$SERVER:/tmp/scan_chosen.json"
    ssh "$SERVER" "chmod 644 /tmp/scan_chosen.json; cd $ADMIN && sudo -u brosenthal php cli/choose_people.php /tmp/scan_offered.json /tmp/scan_chosen.json"
    ;;
  names)
    on_server "$SCAN/names.json" "php cli/add_other_names.php FILE"
    ;;
  fetch)
    for list in $(ls "$SCAN"/fetch_*.tsv 2>/dev/null | sort -r); do
      year="${list##*fetch_}"; year="${year%.tsv}"
      [ -f "$SCAN/$year/uploaded" ] && continue
      [ "$(free_gb)" -lt "$MIN_FREE_GB" ] && { echo "STOP: only $(free_gb) GB free before $year"; exit 1; }
      echo "== $year: $(wc -l < "$list" | tr -d ' ') photos, $(free_gb) GB free"
      "$ROOT/tools/fetch_via_photos_app.sh" "$year" "$list" | grep -E "FAILED|done:" || true
      "$ROOT/tools/fetch_via_photos_app.sh" "$year" "$list" | grep -E "FAILED|done:" || true   # retries the failures
      ls "$SCAN/$year/originals"/* >/dev/null 2>&1 || { echo "nothing fetched for $year"; continue; }
      "$PY" -u "$ROOT/tools/build_media.py" "$year" 2>&1 | grep -vE "Warning|^  [0-9]"
      "$PY" -u "$ROOT/tools/upload_media.py" "$year" | tail -1
      "$PY" -u "$ROOT/tools/upload_media.py" "$year" | tail -1
      rm -rf "$SCAN/$year/originals" "$SCAN/$year/incoming"   # uploaded: the originals are in R2
      touch "$SCAN/$year/uploaded"
    done
    echo "fetch done"
    ;;
  import)
    echo "selections before: $(selections)"
    for manifest in "$SCAN"/*/manifest.json; do
      [ -e "$manifest" ] || continue
      dir="$(dirname "$manifest")"; year="$(basename "$dir")"
      [ -f "$dir/uploaded" ] && [ ! -f "$dir/imported" ] || continue
      echo "== $year"
      on_server "$manifest" "php cli/import_manifest.php FILE"
      ssh "$SERVER" "cd $ADMIN && sudo -u brosenthal php cli/hash_images.php $year | tail -1"
      touch "$dir/imported"
    done
    on_server "$SCAN/promote.json" "php cli/make_candidates.php FILE"
    echo "selections after: $(selections)"
    ;;
  add)
    echo "selections before: $(selections)"
    on_server "$SCAN/picks.json" "php cli/add_person_photos.php FILE"
    on_server "$SCAN/picks.json" "php cli/add_person_photos.php FILE --apply"
    echo "selections after: $(selections)"
    ;;
  publish)
    ssh "$SERVER" "sudo -u brosenthal -i bash /home/brosenthal/deploy/photos.jeannierosenthal.org.sh" 2>&1 | tail -2
    ;;
  *)
    sed -n '2,20p' "$0"; exit 1 ;;
esac
