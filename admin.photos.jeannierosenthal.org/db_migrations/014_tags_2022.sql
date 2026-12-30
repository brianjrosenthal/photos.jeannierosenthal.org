-- 2022 tags (stills only). UK and Spain by place, plus dates for photos without a place;
-- Aug 5-6 (the flight to Spain) is decided by place.
INSERT INTO categories (slug, name, person_id, type, year, rule_json, sort_order) VALUES
  ('sanibel', 'Sanibel', NULL, 'tag', 2022, '{"dates": [["2022-02-20", "2022-02-23"]]}', 100),
  ('uk', 'UK', NULL, 'tag', 2022, '{"dates": [["2022-07-30", "2022-08-04"]], "places": ["United Kingdom"]}', 101),
  ('spain', 'Spain', NULL, 'tag', 2022, '{"dates": [["2022-08-07", "2022-08-22"]], "places": ["Spain"]}', 102),
  ('chicago', 'Chicago', NULL, 'tag', 2022, '{"dates": [["2022-09-02", "2022-09-04"]]}', 103);
