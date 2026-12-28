-- Per-photo positioning set by hand in the admin, separately for wide screens
-- (computers) and narrow screens (phones). NULL = automatic.
ALTER TABLE selections
  ADD COLUMN wide_fit ENUM('cover','contain') NULL AFTER position,
  ADD COLUMN wide_scale DECIMAL(4,2) NULL AFTER wide_fit,
  ADD COLUMN wide_center_x DECIMAL(5,2) NULL AFTER wide_scale,
  ADD COLUMN wide_center_y DECIMAL(5,2) NULL AFTER wide_center_x,
  ADD COLUMN narrow_fit ENUM('cover','contain') NULL AFTER wide_center_y,
  ADD COLUMN narrow_scale DECIMAL(4,2) NULL AFTER narrow_fit,
  ADD COLUMN narrow_center_x DECIMAL(5,2) NULL AFTER narrow_scale,
  ADD COLUMN narrow_center_y DECIMAL(5,2) NULL AFTER narrow_center_x;
