-- 2022: the Sanibel tag is called Captiva (same photos, same rule).
UPDATE categories SET slug = 'captiva', name = 'Captiva' WHERE slug = 'sanibel' AND year = 2022;
