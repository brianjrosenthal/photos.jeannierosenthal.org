# Deployment

Two sites deploy from this one repository, with one script:

| Site | Source | Web root on the server |
|---|---|---|
| photos.jeannierosenthal.org (public, static Astro build) | `www/` | `~/photos.jeannierosenthal.org` |
| admin.photos.jeannierosenthal.org (PHP + MySQL) | `admin.photos.jeannierosenthal.org/` | `~/admin.photos.jeannierosenthal.org` |

Server: 45.56.104.146, site user `brosenthal`, MySQL on the same machine.
Media (originals and web-sized copies) is not in git or on the server; it lives in Cloudflare R2.

Apache serves both hosts (configs in `/etc/apache2/sites-available/`, PHP through the `brosenthal` FPM pool) with Let's Encrypt certificates renewed by the webroot method. The database is `photosjeannie`. The repository is cloned with a read-only deploy key (`Host github-photos` in `~/.ssh/config`).

## How the pieces fit

1. On the Mac: `tools/export_favorites.sh` copies the year's family favorites out of Photos, `tools/build_media.py` makes web-sized copies and `manifest.json`, `tools/upload_media.py` puts everything in R2.
2. The manifest is imported into the admin database (`cli/import_manifest.php`); `cli/auto_pick.php` makes the first selection.
3. In the admin you add, remove and reorder, then press **Publish to site**, which runs the deploy script.
4. The deploy script writes the selections to `www/src/data/site-data.json` and builds the static site.

## Layout on the server (`~` = /home/brosenthal)

- `~/deploy/photos.jeannierosenthal.org/` — git checkout
- `~/deploy/photos.jeannierosenthal.org.sh` — symlink to `deploy/deploy.sh` in the checkout
- `~/deploy/photos.jeannierosenthal.org.secrets/`
  - `admin.config.local.php` — from `admin.photos.jeannierosenthal.org/config.local.php.example` (database, `media_base_url`, `publish_command`)
  - `www.config.local.php` — from `www/public/config.local.php.example` (webhook secret)
  - `www.env` — `PUBLIC_MEDIA_BASE=https://<R2 public URL>`
- `~/deploy/deploy.logs/photos.jeannierosenthal.org.deploy.log` — output of every deploy (webhook and the admin's Publish button), as for the other sites on this server
- `~/old/photos.jeannierosenthal.org.old/` — previous public web root (one-step rollback)

## First-time setup

1. Create the database and user, then load the schema:
   `mysql photos_jeannierosenthal < admin.photos.jeannierosenthal.org/schema.sql`
2. Clone the repository to `~/deploy/photos.jeannierosenthal.org`, create the secrets and logs directories, and fill in the three secrets files.
3. `ln -s ~/deploy/photos.jeannierosenthal.org/deploy/deploy.sh ~/deploy/photos.jeannierosenthal.org.sh`
4. Point the two virtual hosts at the two web roots (HTTPS). The admin needs PHP 8.1+ with pdo_mysql. Its `.htaccess` hides `lib/` and `cli/` on Apache; add the same rules by hand on nginx.
5. Run `~/deploy/photos.jeannierosenthal.org.sh` once.
6. Create your login: `php ~/admin.photos.jeannierosenthal.org/cli/create_admin_user.php you@example.com "Your Name"`
7. Copy `export/<year>/manifest.json` from the Mac and run `php cli/import_manifest.php manifest.json`, then `php cli/auto_pick.php <year>`.
8. GitHub webhook: `https://photos.jeannierosenthal.org/gitwebhook.php`, content type JSON, the secret from `www.config.local.php`.

The deploy script needs `git`, `rsync`, `flock`, `php` and Node 22 or newer on the PATH (`/usr/bin/node` on this server).

## Adding or refreshing a year (on the Mac)

```
tools/export_favorites.sh 2026 photokit     # run from Terminal.app, see below
tools/.venv/bin/python tools/build_media.py 2026
tools/.venv/bin/python tools/upload_media.py 2026 --dry-run   # then without --dry-run
```

Then import the manifest on the server (step 7). Re-importing updates existing rows and keeps selections. `cli/auto_pick.php` skips categories that already have a selection unless `--force` is given.

`upload_media.py` needs `R2_BUCKET=<bucket name>` added to `.env`.

### Photos shared with photos.judyrosenthal.com

Many photos and videos come from Judy's site. Their files are not copied: `media.folder` ("judy/2010") says where
they are in the shared bucket. Never change or delete files under `judy/` from this project, and do not delete them
on Judy's side while they are shown here. They were added with `cli/add_shared_media.php`; the file it reads is made
by `tools/picker/export_family.py` in the photos.judyrosenthal.com project. Judy, Haskell, Lucy-Jane and Norton go
in the "Other Family" tag of each year. Everyone else who is named in Judy's Photos, or recognized by face, is in
`media_names` and shown under the photo in the admin. To find someone:
`select m.year, m.taken_at, m.photos_uuid from media m join media_names n on n.media_id=m.id where n.name like '%Stubblefield%'`

### Near-duplicate photos

After importing new media, run `tools/find_twins.py` (the commands are at the top of the file). It fills the
`media_twins` table, which the admin uses to label candidates ("Near-duplicate of #4") and the public site uses
for "3 similar photos" (`lib/SimilarPhotos.php`): shots of a selected photo that are not selected in that
section, at most 12. A photo that someone removed from a section in the admin is never shown as similar, so to
hide one: add it to a section, then remove it.

### Photos that are only in iCloud

Favorites whose originals are not on the Mac ("Optimize Mac Storage") have to be downloaded through Photos. Run the export **from Terminal.app** with the `photokit` mode and allow access to Photos when macOS asks; VS Code cannot be given that permission. The `applescript` mode is unreliable: it restarted Photos repeatedly and saved the movie half of Live Photos under the photo's name.

## Database changes

`schema.sql` is always the complete current schema. Every change also gets a numbered file in `db_migrations/`, which is run by hand on the server.

## Local development

```
cd admin.photos.jeannierosenthal.org && php -S 127.0.0.1:8087      # admin
cd www && npm run dev                                              # public site
php admin.photos.jeannierosenthal.org/unit-tests/run.php           # tests
```

Locally both sites read media from `export/` through the symlinks `www/public/media` and `admin.photos.jeannierosenthal.org/media`, and the admin's Publish button only rewrites `www/src/data/site-data.json`.

## Password on the public site

The public site is behind one shared username and password (HTTP Basic auth),
set in `www/public/.htaccess`. The password file is on the server only:

    htpasswd -B /etc/apache2/photos.jeannierosenthal.org.htpasswd rosenthal
    chown root:www-data /etc/apache2/photos.jeannierosenthal.org.htpasswd
    chmod 640 /etc/apache2/photos.jeannierosenthal.org.htpasswd

`gitwebhook.php` is exempt so GitHub can trigger deploys. The photo and video
files themselves are served from the R2 bucket and are not covered by this
password: anyone who has a file's exact address can open it.
