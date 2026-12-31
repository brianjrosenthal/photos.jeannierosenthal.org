-- "Stay logged in": one row per browser that chose to stay logged in. The cookie holds
-- selector:validator; only a hash of the validator is stored. Deleted on log out.
CREATE TABLE remembered_logins (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  selector CHAR(24) NOT NULL,
  validator_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at DATETIME NULL,
  UNIQUE KEY uq_remembered_logins_selector (selector),
  KEY idx_remembered_logins_user (user_id),
  CONSTRAINT fk_remembered_logins_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
