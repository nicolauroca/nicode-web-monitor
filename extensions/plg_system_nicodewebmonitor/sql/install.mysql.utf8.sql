CREATE TABLE IF NOT EXISTS `#__nwm_connector_limits` (
 `scope` varchar(16) NOT NULL,
 `slot` smallint unsigned NOT NULL,
 `window_start` bigint unsigned NOT NULL,
 `hits` smallint unsigned NOT NULL,
 PRIMARY KEY (`scope`,`slot`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_connector_access` (`operation` varchar(48) NOT NULL,`request_hash` varchar(64) NOT NULL,`challenge` varchar(64) NOT NULL,`actor` varchar(64) NOT NULL,`revision` varchar(64) NOT NULL,`fingerprint` varchar(64) NOT NULL,`credential_hash` varchar(64) NOT NULL,`target` int unsigned NOT NULL,`account` varchar(160) NOT NULL,`issued_at` bigint NOT NULL,`expires_at` bigint NOT NULL,`session_expires_at` bigint NOT NULL,`state` varchar(24) NOT NULL,`reason` varchar(80) NOT NULL,`session_hash` varchar(64) NOT NULL,`session_credential` text NOT NULL,`updated_at` bigint NOT NULL,PRIMARY KEY (`operation`),KEY `sessions` (`state`,`session_expires_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_connector_activity` (`id` bigint unsigned NOT NULL AUTO_INCREMENT,`created_at` bigint NOT NULL,`type` varchar(32) NOT NULL,`subject` varchar(160) NOT NULL,`actor` varchar(24) NOT NULL,`source` varchar(24) NOT NULL,`detail` varchar(160) NOT NULL,PRIMARY KEY (`id`),KEY `retention` (`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_connector_activity_limits` (`bucket` bigint NOT NULL,`dropped` int unsigned NOT NULL,PRIMARY KEY (`bucket`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_connector_user_operations` (
 `operation` varchar(48) NOT NULL, `target` int unsigned NOT NULL DEFAULT 0, `state` varchar(24) NOT NULL,
 `request_hash` char(64) NOT NULL DEFAULT '', `review_hash` char(64) NOT NULL DEFAULT '',
 `sealed_plan` mediumtext NOT NULL, `expires_at` bigint NOT NULL DEFAULT 0,
 `result_id` int unsigned NOT NULL DEFAULT 0, `created_at` bigint NOT NULL, `updated_at` bigint NOT NULL,
 PRIMARY KEY (`operation`), KEY `state_time` (`state`,`updated_at`), KEY `target_state` (`target`,`state`), KEY `result_state` (`result_id`,`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_connector_file_operations` (
  `operation` varchar(48) NOT NULL,
  `file_key` char(64) NOT NULL DEFAULT '',
  `state` varchar(24) NOT NULL,
  `request_hash` char(64) NOT NULL DEFAULT '',
  `review_hash` char(64) NOT NULL DEFAULT '',
  `sealed_plan` mediumtext NOT NULL,
  `expires_at` bigint NOT NULL DEFAULT 0,
  `created_at` bigint NOT NULL,
  `updated_at` bigint NOT NULL,
  PRIMARY KEY (`operation`),
  KEY `file_state` (`file_key`,`state`),
  KEY `state_time` (`state`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__nwm_connector_user_guards` (
 `user_id` int unsigned NOT NULL, `updated_at` bigint NOT NULL, PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
