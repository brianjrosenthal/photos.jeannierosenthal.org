-- Migration 002: optional per-photo title, typed in the admin and shown on the public site.
ALTER TABLE media ADD COLUMN site_title VARCHAR(200) NOT NULL DEFAULT '' AFTER title;
