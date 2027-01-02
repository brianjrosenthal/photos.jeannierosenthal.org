-- A section for someone who is not one of the five (a friend, a grandparent): the photos
-- picked for their page under "By person", chosen by rule_json {"name": "Ayla Montagud"} (media_names).
-- They are not in any year's menu; each year has its own selections (selections.year).
ALTER TABLE categories MODIFY type ENUM('family','person','tag','name') NOT NULL DEFAULT 'person';
