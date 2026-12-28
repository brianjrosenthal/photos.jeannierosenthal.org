-- An item in the Family selection is no longer repeated in a person's category.
-- The code enforces this from now on; this removes the repeats that already exist.
DELETE s FROM selections s
JOIN categories c ON c.id = s.category_id
WHERE c.person_id IS NOT NULL
  AND EXISTS (
    SELECT 1 FROM (SELECT fs.media_id, fs.year FROM selections fs
                   JOIN categories fc ON fc.id = fs.category_id WHERE fc.person_id IS NULL) family
    WHERE family.media_id = s.media_id AND family.year = s.year
  );
