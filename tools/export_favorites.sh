#!/bin/bash
# Export a year's family favorites from the Mac Photos library at full resolution.
# Usage: tools/export_favorites.sh 2026
# Output: export/<year>/originals/<photo-uuid>.<ext>  (edited version when one exists)
# Safe to re-run: --update only exports new or changed items.
#
# Originals that live only in iCloud ("Optimize Mac Storage") must be downloaded
# through Photos. Second argument picks how:
#   local       (default) copy only what is already on disk; needs Full Disk Access only
#   applescript download missing ones by scripting Photos.app (needs Automation permission)
#   photokit    download missing ones through PhotoKit (needs Photos permission)
set -euo pipefail
YEAR="${1:?usage: export_favorites.sh <year> [local|applescript|photokit]}"
MODE="${2:-local}"
case "$MODE" in
  local) DOWNLOAD=() ;;
  applescript) DOWNLOAD=(--download-missing) ;;
  photokit) DOWNLOAD=(--download-missing --use-photokit) ;;
  *) echo "unknown mode: $MODE"; exit 1 ;;
esac
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DEST="$ROOT/export/$YEAR/originals"
mkdir -p "$DEST"

"$ROOT/tools/.venv/bin/osxphotos" export "$DEST" \
  --favorite \
  --from-date "$YEAR-01-01" --to-date "$((YEAR + 1))-01-01" \
  --person "Brian Rosenthal" \
  --person "Eugenie Lang Rosenthal" \
  --person "Jeannie Rosenthal" \
  --person "Lilly Rosenthal" \
  --person "Charlie Rosenthal" \
  --person "Eve Rosenthal" \
  --filename "{uuid}" --edited-suffix "" \
  --skip-original-if-edited --skip-live --skip-raw --skip-bursts \
  ${DOWNLOAD[@]+"${DOWNLOAD[@]}"} \
  --update --retry 2 \
  --report "$ROOT/export/$YEAR/export_report.csv"
