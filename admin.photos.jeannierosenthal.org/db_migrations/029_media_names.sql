-- Everyone in a photo besides the five in `people` (Judy, Haskell, Lucy-Jane, the Stubblefields, ...).
-- For information: shown in the admin; does not decide which section a photo belongs to.
CREATE TABLE media_names (
  media_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  is_guess TINYINT(1) NOT NULL DEFAULT 0,   -- 1 = recognized from the face, 0 = tagged in Photos
  PRIMARY KEY (media_id, name),
  KEY ix_media_names_name (name),
  CONSTRAINT fk_media_names_media FOREIGN KEY (media_id) REFERENCES media (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Until now the recognized relatives of the shared photos were kept in the description.
UPDATE media SET description = '' WHERE folder IS NOT NULL
  AND description REGEXP '^(Judy|Haskell|Norton|Lucy-Jane)(, (Judy|Haskell|Norton|Lucy-Jane))*$';
