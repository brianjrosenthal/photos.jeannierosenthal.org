-- 2015 tags (London years): Iceland, Rome, South of France, and the other trips abroad.
-- 2018: the UK & Scotland trip and Toronto.
INSERT INTO categories (slug, name, person_id, type, year, rule_json, sort_order) VALUES
  ('iceland', 'Iceland', NULL, 'tag', 2015, '{"dates": [["2015-08-15", "2015-08-21"]], "places": ["Iceland"]}', 100),
  ('rome', 'Rome', NULL, 'tag', 2015, '{"dates": [["2015-10-26", "2015-10-30"]]}', 101),
  ('south-of-france', 'South of France', NULL, 'tag', 2015, '{"dates": [["2015-07-20", "2015-07-25"]]}', 102),
  ('other-travel', 'Other Travel', NULL, 'tag', 2015, '{"dates": [["2015-03-28", "2015-03-30"], ["2015-10-18", "2015-10-18"], ["2015-12-22", "2015-12-26"]]}', 103),
  ('uk-scotland', 'UK & Scotland', NULL, 'tag', 2018, '{"dates": [["2018-07-06", "2018-07-22"]], "places": ["United Kingdom"]}', 100),
  ('toronto', 'Toronto', NULL, 'tag', 2018, '{"dates": [["2018-08-25", "2018-08-26"]]}', 101);
