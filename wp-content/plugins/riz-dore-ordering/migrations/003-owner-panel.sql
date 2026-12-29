ALTER TABLE {prefix}rd_kitchen
  MODIFY state ENUM('new','accepted','ready','completed','cancelled','on_way') NOT NULL,
  ADD COLUMN IF NOT EXISTS delay_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS {prefix}rd_activity (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  who VARCHAR(100) NOT NULL,
  action VARCHAR(40) NOT NULL,
  detail VARCHAR(191) NOT NULL DEFAULT '',
  at DATETIME NOT NULL COMMENT 'UTC',
  KEY at_id (at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS {prefix}rd_sales (
  day DATE NOT NULL COMMENT 'Local day of the restaurant',
  kind ENUM('total','mode','payment','dish','tax') NOT NULL,
  name VARCHAR(64) NOT NULL,
  label VARCHAR(400) NOT NULL DEFAULT '',
  quantity INT NOT NULL DEFAULT 0,
  cents BIGINT NOT NULL DEFAULT 0,
  erased TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '1: sums of orders that were deleted at the wish of a person',
  PRIMARY KEY (day, kind, name, erased)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Sums only, no personal data';
