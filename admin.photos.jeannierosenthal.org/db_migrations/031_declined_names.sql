-- People you were offered for "By person" and left unticked (see docs/scan_for_updates.md).
-- A scan offers them again only once they are in many more photos than when they were declined.
CREATE TABLE IF NOT EXISTS declined_names (
  name VARCHAR(100) NOT NULL PRIMARY KEY,
  photo_count INT UNSIGNED NOT NULL DEFAULT 0,   -- photos with one of the five when declined
  declined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
