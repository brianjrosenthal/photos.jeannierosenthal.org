-- Photos uploaded in the admin (not from the Photos library) are marked as such.
ALTER TABLE media
  ADD COLUMN source ENUM('photos','upload') NOT NULL DEFAULT 'photos' AFTER kind,
  ADD COLUMN uploaded_by_user_id INT UNSIGNED NULL AFTER source;
