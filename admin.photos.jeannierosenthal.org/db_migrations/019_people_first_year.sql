-- A person's first year: their section appears from that year on, and "everyone" in a
-- photo means the people born by then. Eve was born in 2017.
ALTER TABLE people ADD COLUMN first_year SMALLINT NULL AFTER sort_order;
UPDATE people SET first_year = 2017 WHERE slug = 'eve';
