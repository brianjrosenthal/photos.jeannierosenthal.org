-- Media that only tags may use (photos taken for a tag that are not family favorites,
-- e.g. every photo from a trip): never candidates for Family or a person's section.
ALTER TABLE media ADD COLUMN tag_only TINYINT(1) NOT NULL DEFAULT 0 AFTER source;

-- 2024 tags. Rules may name places (part of the place name) as well as dates and file names.
INSERT INTO categories (slug, name, person_id, type, year, rule_json, sort_order) VALUES
  ('london', 'London', NULL, 'tag', 2024, '{"dates": [["2024-06-23", "2024-06-30"]], "filenames": ["london"]}', 100),
  ('performing', 'Performing', NULL, 'tag', 2024,
   '{"dates": [["2024-03-07", "2024-03-08"]], "filenames": ["snoopy", "suppertime", "wonka", "golden_ticket", "pure_imagination", "magic_flute", "piano", "solfegietto", "recital", "choir", "million_dreams", "school_play", "band", "sax", "singing", "hamilton", "performing", "magic_show", "magician", "let_it_go", "animaniacs", "billy_joel", "karaoke"]}', 101),
  ('scouts', 'Scouts', NULL, 'tag', 2024, '{"places": ["Brant Lake", "Weinberg Nature Center", "Alpine, New Jersey"]}', 102),
  ('chicago', 'Chicago', NULL, 'tag', 2024, '{"places": ["Highland Park, Chicagoland"], "filenames": ["chicago"]}', 103),
  ('ithaca', 'Ithaca', NULL, 'tag', 2024, '{"dates": [["2024-07-27", "2024-07-29"]]}', 104);
