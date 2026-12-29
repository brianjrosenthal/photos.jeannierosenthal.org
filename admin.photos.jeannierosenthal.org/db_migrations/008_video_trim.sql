-- Videos can be trimmed in the admin: the site plays them from play_start to play_end (seconds).
ALTER TABLE media
  ADD COLUMN play_start DECIMAL(8,2) NULL AFTER site_title,
  ADD COLUMN play_end DECIMAL(8,2) NULL AFTER play_start;
