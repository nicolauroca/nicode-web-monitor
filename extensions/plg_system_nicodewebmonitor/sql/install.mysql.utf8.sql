CREATE TABLE IF NOT EXISTS `#__nwm_connector_limits` (
 `scope` varchar(16) NOT NULL,
 `slot` smallint unsigned NOT NULL,
 `window_start` bigint unsigned NOT NULL,
 `hits` smallint unsigned NOT NULL,
 PRIMARY KEY (`scope`,`slot`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
