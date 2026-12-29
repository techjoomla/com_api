CREATE TABLE IF NOT EXISTS `#__api_failed_attempts` (
  `ip_address` varchar(45) NOT NULL,
  `attempts` int(10) unsigned NOT NULL DEFAULT 0,
  `started` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__api_used_tokens` (
  `jti` char(32) NOT NULL,
  `expires` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`jti`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
