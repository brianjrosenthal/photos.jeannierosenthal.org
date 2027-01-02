-- Complete schema for admin.photos.jeannierosenthal.org.
-- This file always stands alone: a fresh install needs only this file.
-- Every change here also gets a file in db_migrations/ for existing installs.

CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(255) NOT NULL,
  name VARCHAR(255) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  is_admin TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at DATETIME NULL,
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Family members who can be filtered on.
CREATE TABLE people (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(50) NOT NULL,
  name VARCHAR(100) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_people_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A category is what the site's filter shows: "family" (person_id NULL = everyone
-- in the photo) or one person.
CREATE TABLE categories (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(50) NOT NULL,
  name VARCHAR(100) NOT NULL,
  person_id INT UNSIGNED NULL,
  -- 'family': everyone; 'person': one person (person_id); 'tag': a theme for one year
  -- (India, Cruise, ...), whose candidates are chosen by rule_json (see lib/TagRule.php).
  type ENUM('family','person','tag','name') NOT NULL DEFAULT 'person',   -- 'name': someone else's page (see 030)
  year SMALLINT UNSIGNED NULL,          -- tags: the year they belong to; NULL = every year
  rule_json TEXT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_categories_slug_year (slug, year),
  CONSTRAINT fk_categories_person FOREIGN KEY (person_id) REFERENCES people (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per favorite exported from Photos. The files live in R2; their keys
-- are derived from year + photos_uuid + kind (see lib/MediaPaths.php).
CREATE TABLE media (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  photos_uuid VARCHAR(64) NOT NULL,
  year SMALLINT UNSIGNED NOT NULL,
  kind ENUM('photo','video') NOT NULL,
  source ENUM('photos','upload') NOT NULL DEFAULT 'photos',  -- 'upload': added by hand in the admin
  uploaded_by_user_id INT UNSIGNED NULL,
  taken_at DATETIME NOT NULL,
  width INT UNSIGNED NOT NULL,
  height INT UNSIGNED NOT NULL,
  duration_seconds DECIMAL(8,2) NULL,
  original_key VARCHAR(255) NOT NULL,
  folder VARCHAR(50) NULL,              -- where the files are, when not in "<year>/": "judy/2010" = shared with photos.judyrosenthal.com
  original_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
  original_filename VARCHAR(255) NOT NULL DEFAULT '',
  title VARCHAR(500) NOT NULL DEFAULT '',            -- title from Photos (overwritten on re-import)
  site_title VARCHAR(200) NOT NULL DEFAULT '',       -- optional title typed in the admin, shown on the site
  play_start DECIMAL(8,2) NULL,                      -- videos: play from here (seconds); NULL = the beginning
  play_end DECIMAL(8,2) NULL,                        -- videos: stop here (seconds); NULL = the end
  description TEXT NULL,
  place VARCHAR(500) NOT NULL DEFAULT '',
  aesthetic_score DECIMAL(6,4) NOT NULL DEFAULT 0,
  curation_score DECIMAL(6,4) NOT NULL DEFAULT 0,
  face_count INT UNSIGNED NOT NULL DEFAULT 0,
  image_hash CHAR(16) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_media_photos_uuid (photos_uuid),
  KEY idx_media_year (year, taken_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE media_people (
  media_id INT UNSIGNED NOT NULL,
  person_id INT UNSIGNED NOT NULL,
  -- Center of the person's face, as fractions of the upright image
  -- (x from the left, y from the top). NULL when Photos gave no position.
  face_x DECIMAL(5,4) NULL,
  face_y DECIMAL(5,4) NULL,
  PRIMARY KEY (media_id, person_id),
  KEY idx_media_people_person (person_id),
  CONSTRAINT fk_media_people_media FOREIGN KEY (media_id) REFERENCES media (id) ON DELETE CASCADE,
  CONSTRAINT fk_media_people_person FOREIGN KEY (person_id) REFERENCES people (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Near-duplicate shots, found by tools/find_twins.py (each pair is stored both ways).
CREATE TABLE media_twins (
  media_id INT UNSIGNED NOT NULL,
  twin_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (media_id, twin_id),
  CONSTRAINT fk_media_twins_media FOREIGN KEY (media_id) REFERENCES media (id) ON DELETE CASCADE,
  CONSTRAINT fk_media_twins_twin FOREIGN KEY (twin_id) REFERENCES media (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The ordered "best of" list for a year + category.
CREATE TABLE selections (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  year SMALLINT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  media_id INT UNSIGNED NOT NULL,
  position INT NOT NULL,
  -- How this photo is positioned on the site in this category. NULL = automatic
  -- (centered on the faces, default fit). "wide" is computer screens, "narrow" is phones.
  wide_fit ENUM('cover','contain') NULL,
  wide_scale DECIMAL(4,2) NULL,
  wide_center_x DECIMAL(5,2) NULL,
  wide_center_y DECIMAL(5,2) NULL,
  wide_max_crop DECIMAL(4,3) NULL,   -- "fill the screen" crops at most this share (0..1); NULL = no limit
  narrow_fit ENUM('cover','contain') NULL,
  narrow_scale DECIMAL(4,2) NULL,
  narrow_center_x DECIMAL(5,2) NULL,
  narrow_center_y DECIMAL(5,2) NULL,
  narrow_max_crop DECIMAL(4,3) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_selections_item (year, category_id, media_id),
  KEY idx_selections_order (year, category_id, position),
  CONSTRAINT fk_selections_category FOREIGN KEY (category_id) REFERENCES categories (id),
  CONSTRAINT fk_selections_media FOREIGN KEY (media_id) REFERENCES media (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Every write action and every login.
CREATE TABLE activity_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  is_super_login TINYINT(1) NOT NULL DEFAULT 0,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(50) NULL,
  entity_id INT UNSIGNED NULL,
  details TEXT NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_activity_log_created (created_at),
  KEY idx_activity_log_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Every email the application sends (none yet; here so the first one is logged).
CREATE TABLE email_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  to_email VARCHAR(255) NOT NULL,
  subject VARCHAR(500) NOT NULL,
  body MEDIUMTEXT NULL,
  status ENUM('sent','failed') NOT NULL,
  error TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_email_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO people (slug, name, sort_order) VALUES
  ('jeannie', 'Jeannie', 1), ('brian', 'Brian', 2), ('lilly', 'Lilly', 3),
  ('charlie', 'Charlie', 4), ('eve', 'Eve', 5);

INSERT INTO categories (slug, name, person_id, type, sort_order)
  SELECT 'family', 'Family', NULL, 'family', 0
  UNION ALL SELECT slug, name, id, 'person', sort_order FROM people ORDER BY 5;

-- Everyone in a photo besides the five in `people`. For information only: shown in the admin,
-- does not decide which section a photo belongs to.
CREATE TABLE media_names (
  media_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  is_guess TINYINT(1) NOT NULL DEFAULT 0,   -- 1 = recognized from the face, 0 = tagged in Photos
  PRIMARY KEY (media_id, name),
  KEY ix_media_names_name (name),
  CONSTRAINT fk_media_names_media FOREIGN KEY (media_id) REFERENCES media (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- People offered for "By person" and left unticked (docs/scan_for_updates.md).
CREATE TABLE declined_names (
  name VARCHAR(100) NOT NULL PRIMARY KEY,
  photo_count INT UNSIGNED NOT NULL DEFAULT 0,   -- photos with one of the five when declined
  declined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- "Stay logged in": one row per browser that chose to stay logged in. The cookie holds
-- selector:validator; only a hash of the validator is stored. Deleted on log out.
CREATE TABLE remembered_logins (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  selector CHAR(24) NOT NULL,
  validator_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at DATETIME NULL,
  UNIQUE KEY uq_remembered_logins_selector (selector),
  KEY idx_remembered_logins_user (user_id),
  CONSTRAINT fk_remembered_logins_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
