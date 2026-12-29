-- 2025 tags: Disney (Florida, Jan 1-5), Bar Mitzvah (Charlie's, Dec 5-8), Performing, Nature.
-- "charlie_bar_mitzvah" rather than "bar_mitzvah": charlie_daniel_bar_mitzvah is a friend's.
INSERT INTO categories (slug, name, person_id, type, year, rule_json, sort_order) VALUES
  ('disney', 'Disney', NULL, 'tag', 2025,
   '{"dates": [["2025-01-01", "2025-01-05"]], "filenames": ["disney"]}', 100),
  ('bar-mitzvah', 'Bar Mitzvah', NULL, 'tag', 2025,
   '{"dates": [["2025-12-05", "2025-12-08"]], "filenames": ["charlie_bar_mitzvah", "barechu"]}', 101),
  ('performing', 'Performing', NULL, 'tag', 2025,
   '{"dates": [["2025-03-06", "2025-03-07"]], "filenames": ["annabeth", "charlie_piano", "bar_mitzvah_piano", "piano_duet", "eve_annie"]}', 102),
  ('nature', 'Nature', NULL, 'tag', 2025,
   '{"dates": [["2025-07-09", "2025-07-12"], ["2025-07-27", "2025-07-29"], ["2025-08-10", "2025-08-12"], ["2025-08-23", "2025-08-23"]], "filenames": ["waterfall"]}', 103);
