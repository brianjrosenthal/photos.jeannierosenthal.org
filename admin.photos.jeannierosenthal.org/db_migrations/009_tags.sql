-- Tags: per-year themes shown after the people in the menu (India, Cruise, Performing in 2026).
ALTER TABLE categories
  ADD COLUMN type ENUM('family','person','tag') NOT NULL DEFAULT 'person' AFTER person_id,
  ADD COLUMN year SMALLINT UNSIGNED NULL AFTER type,
  ADD COLUMN rule_json TEXT NULL AFTER year,
  DROP INDEX uq_categories_slug,
  ADD UNIQUE KEY uq_categories_slug_year (slug, year);
UPDATE categories SET type = 'family' WHERE person_id IS NULL;

INSERT INTO categories (slug, name, person_id, type, year, rule_json, sort_order) VALUES
  ('india', 'India', NULL, 'tag', 2026, '{"dates": [["2026-03-20", "2026-04-03"]]}', 100),
  ('cruise', 'Cruise', NULL, 'tag', 2026, '{"dates": [["2026-12-22", "2026-12-27"]]}', 101),
  ('performing', 'Performing', NULL, 'tag', 2026,
   '{"dates": [["2026-03-12", "2026-03-14"], ["2026-07-17", "2026-07-19"]], "filenames": ["cello", "frozen", "gomez", "no_end_to_love"]}', 102);
