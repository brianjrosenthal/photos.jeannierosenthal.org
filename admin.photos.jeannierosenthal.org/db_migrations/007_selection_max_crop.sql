-- "Fill the screen" may be limited to cropping at most this share of the picture
-- (0..1, e.g. 0.15); beyond that the rest of the screen shows bars. NULL = no limit.
ALTER TABLE selections
  ADD COLUMN wide_max_crop DECIMAL(4,3) NULL AFTER wide_center_y,
  ADD COLUMN narrow_max_crop DECIMAL(4,3) NULL AFTER narrow_center_y;
