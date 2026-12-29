CREATE TABLE {prefix}rd_slot (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  mode ENUM('pickup','delivery') NOT NULL,
  starts_at DATETIME NOT NULL COMMENT 'UTC',
  capacity SMALLINT UNSIGNED NOT NULL,
  reserved SMALLINT NOT NULL DEFAULT 0,
  closed TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY mode_start (mode, starts_at),
  CONSTRAINT rd_slot_reserved CHECK (reserved >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {prefix}rd_slot_hold (
  order_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  slot_id BIGINT UNSIGNED NOT NULL,
  state ENUM('held','confirmed','released','needs_call') NOT NULL,
  visitor CHAR(64) NOT NULL DEFAULT '',
  expires_at DATETIME NOT NULL COMMENT 'UTC',
  updated_at DATETIME NOT NULL COMMENT 'UTC',
  KEY state_expiry (state, expires_at),
  KEY visitor_state (visitor, state),
  CONSTRAINT rd_hold_slot FOREIGN KEY (slot_id) REFERENCES {prefix}rd_slot (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {prefix}rd_kitchen (
  order_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  state ENUM('new','accepted','ready','completed','cancelled') NOT NULL,
  arrived_at DATETIME NOT NULL COMMENT 'UTC',
  updated_at DATETIME NOT NULL COMMENT 'UTC',
  billing_ref VARCHAR(64) NULL,
  billed_at DATETIME NULL COMMENT 'UTC',
  KEY state_arrived (state, arrived_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {prefix}rd_kitchen_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  from_state VARCHAR(16) NOT NULL,
  to_state VARCHAR(16) NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  at DATETIME NOT NULL COMMENT 'UTC',
  KEY order_at (order_id, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE {prefix}rd_email_job (
  order_id BIGINT UNSIGNED NOT NULL,
  type VARCHAR(24) NOT NULL,
  language CHAR(2) NOT NULL,
  state ENUM('waiting','sending','sent','failed') NOT NULL DEFAULT 'waiting',
  tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
  next_try_at DATETIME NOT NULL COMMENT 'UTC',
  created_at DATETIME NOT NULL COMMENT 'UTC',
  PRIMARY KEY (order_id, type),
  KEY state_next (state, next_try_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
