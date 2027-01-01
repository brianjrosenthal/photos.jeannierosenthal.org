-- Near-duplicate shots, found by tools/find_twins.py (each pair is stored both ways).
CREATE TABLE media_twins (
  media_id INT UNSIGNED NOT NULL,
  twin_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (media_id, twin_id),
  CONSTRAINT fk_media_twins_media FOREIGN KEY (media_id) REFERENCES media (id) ON DELETE CASCADE,
  CONSTRAINT fk_media_twins_twin FOREIGN KEY (twin_id) REFERENCES media (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
