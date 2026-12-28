-- Where each person's face is in the photo, so the public site can center on it.
-- Filled by re-importing the manifest (cli/import_manifest.php).
ALTER TABLE media_people
  ADD COLUMN face_x DECIMAL(5,4) NULL AFTER person_id,
  ADD COLUMN face_y DECIMAL(5,4) NULL AFTER face_x;
