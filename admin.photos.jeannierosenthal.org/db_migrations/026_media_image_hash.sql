-- A difference hash of each item's thumbnail (see lib/ImageHash.php), to spot the same photo twice.
ALTER TABLE media ADD COLUMN image_hash CHAR(16) NULL AFTER face_count;
