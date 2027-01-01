-- Photos that belong to photos.judyrosenthal.com are shown here from her folder ("judy/2010") in the shared bucket.
ALTER TABLE media ADD COLUMN folder VARCHAR(50) NULL AFTER original_key;
