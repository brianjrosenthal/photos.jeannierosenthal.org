-- Menu order: Jeannie, Brian, Lilly, Charlie, Eve.
UPDATE people SET sort_order = CASE slug WHEN 'jeannie' THEN 1 WHEN 'brian' THEN 2 WHEN 'lilly' THEN 3 WHEN 'charlie' THEN 4 WHEN 'eve' THEN 5 ELSE sort_order END;
UPDATE categories c JOIN people p ON p.id = c.person_id SET c.sort_order = p.sort_order WHERE c.type = 'person';
