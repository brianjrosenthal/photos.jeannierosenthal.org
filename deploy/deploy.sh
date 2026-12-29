#!/bin/bash
# Deploys BOTH sites from the git checkout. Runs ON THE SERVER as the site user
# (brosenthal). Installed at ~/deploy/photos.jeannierosenthal.org.sh (a symlink to
# this file in the checkout). Started by:
#   - www/public/gitwebhook.php on a git push
#   - the admin's "Publish to site" button (selections changed, code did not)
#   - hand
# See docs/deployment.md.
set -euo pipefail

# PHP-FPM clears the environment, so HOME may be unset when a web request starts this.
HOME="${HOME:-$(getent passwd "$(id -un)" | cut -d: -f6)}"
export HOME
export PATH="/usr/local/bin:/usr/bin:/bin"
umask 022
SITE="photos.jeannierosenthal.org"
REPO="${REPO:-$HOME/deploy/$SITE}"
SECRETS="${SECRETS:-$HOME/deploy/$SITE.secrets}"
WWW_WEBROOT="${WWW_WEBROOT:-$HOME/$SITE}"
ADMIN_WEBROOT="${ADMIN_WEBROOT:-$HOME/admin.$SITE}"
BRANCH="${BRANCH:-main}"
export ASTRO_TELEMETRY_DISABLED=1

# One deploy at a time (a push and a Publish click can overlap).
mkdir -p "$HOME/deploy/locks" "$HOME/old"
exec 9>"$HOME/deploy/locks/$SITE.lock"
flock -w 600 9 || { echo "another deploy is still running"; exit 1; }

echo "=== deploy started $(date)"
for f in www.env www.config.local.php admin.config.local.php; do
  [ -r "$SECRETS/$f" ] || { echo "missing $SECRETS/$f (see docs/deployment.md)"; exit 1; }
done

cd "$REPO"
git fetch --prune
git reset --hard "origin/$BRANCH"

# ---- admin site (PHP): copy the app, then its config
mkdir -p "$ADMIN_WEBROOT"
rsync -a --delete \
  --exclude 'config.local.php' --exclude 'media' --exclude 'unit-tests/' \
  --exclude 'db_migrations/' --exclude 'schema.sql' --exclude 'config.local.php.example' \
  "$REPO/admin.$SITE/" "$ADMIN_WEBROOT/"
cp -p "$SECRETS/admin.config.local.php" "$ADMIN_WEBROOT/config.local.php"
chmod 600 "$ADMIN_WEBROOT/config.local.php"

# ---- public site (Astro): selections from the database -> JSON -> static build
php "$ADMIN_WEBROOT/cli/export_site_data.php" "$REPO/www/src/data/site-data.json"

echo "node: $(node -v)  npm: $(npm -v)"

cd "$REPO/www"
cp -f "$SECRETS/www.env" .env
chmod 600 .env
grep -Eq '^PUBLIC_MEDIA_BASE=https?://' .env || { echo "PUBLIC_MEDIA_BASE not set in $SECRETS/www.env"; exit 1; }
# Installing packages is most of a deploy's time, and they only change when
# package-lock.json does: reinstall only then.
LOCK_HASH="$(sha256sum package-lock.json | cut -d' ' -f1)"
if [ ! -d node_modules ] || [ "$(cat node_modules/.installed-lock-hash 2>/dev/null)" != "$LOCK_HASH" ]; then
  npm ci --no-audit --no-fund --silent
  echo "$LOCK_HASH" > node_modules/.installed-lock-hash
else
  echo "packages unchanged, skipping install"
fi
npm run build
[ -f dist/index.html ] || { echo "the build produced no dist/index.html"; exit 1; }

# Swap the whole web root for the fresh build; keep the previous one.
rm -rf "$HOME/old/$SITE.old"
if [ -d "$WWW_WEBROOT" ]; then
  mv "$WWW_WEBROOT" "$HOME/old/$SITE.old"
fi
mv "$REPO/www/dist" "$WWW_WEBROOT"
cp -p "$SECRETS/www.config.local.php" "$WWW_WEBROOT/config.local.php"
chmod 600 "$WWW_WEBROOT/config.local.php"

echo "=== deployed $(git -C "$REPO" rev-parse --short HEAD) $(date)"
