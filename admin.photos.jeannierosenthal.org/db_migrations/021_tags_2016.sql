-- 2016 tags (stills only; we lived in London). Greece: Euboea and Santorini.
-- Other Travel: the year's other trips away from London (not day trips in England).
INSERT INTO categories (slug, name, person_id, type, year, rule_json, sort_order) VALUES
  ('greece', 'Greece', NULL, 'tag', 2016, '{"dates": [["2016-05-28", "2016-06-04"], ["2016-08-30", "2016-09-03"]], "places": ["Greece"]}', 100),
  ('amsterdam', 'Amsterdam', NULL, 'tag', 2016, '{"dates": [["2016-04-16", "2016-04-18"]], "places": ["Netherlands"]}', 101),
  ('other-travel', 'Other Travel', NULL, 'tag', 2016, '{"dates": [["2016-01-23", "2016-01-23"], ["2016-02-05", "2016-02-10"], ["2016-02-14", "2016-02-15"], ["2016-06-11", "2016-06-12"], ["2016-07-15", "2016-07-20"], ["2016-08-03", "2016-08-06"], ["2016-10-13", "2016-10-14"], ["2016-10-27", "2016-10-28"], ["2016-12-26", "2016-12-26"]]}', 102);
