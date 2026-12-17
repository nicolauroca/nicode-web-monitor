CREATE TABLE IF NOT EXISTS `#__nwm_sites` (
 `id` int unsigned NOT NULL AUTO_INCREMENT,
 `site_id` char(36) NOT NULL,
 `label` varchar(120) NOT NULL,
 `base_url` varchar(2048) NOT NULL,
 `address` varchar(45) NOT NULL,
 `connection_type` varchar(8) NOT NULL DEFAULT 'https',
 `credential` text NOT NULL,
 PRIMARY KEY (`id`), UNIQUE KEY `site_identity` (`site_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_report_templates` (
 `id` int unsigned NOT NULL AUTO_INCREMENT, `actor` int unsigned NOT NULL,
 `label` varchar(120) NOT NULL, `definition` mediumtext NOT NULL,
 `revision` char(64) NOT NULL, `updated_at` bigint NOT NULL,
 PRIMARY KEY (`id`), KEY `actor` (`actor`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_page_checks` (
 `id` bigint unsigned NOT NULL AUTO_INCREMENT, `site` int unsigned NOT NULL, `actor` int unsigned NOT NULL,
 `label` varchar(120) NOT NULL, `path` varchar(1536) NOT NULL, `marker` varchar(240) NOT NULL,
 `maximum_ms` int NOT NULL, `interval_seconds` int NOT NULL, `enabled` tinyint NOT NULL DEFAULT 1,
 PRIMARY KEY (`id`), KEY `site` (`site`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_page_observations` (
 `id` bigint unsigned NOT NULL AUTO_INCREMENT, `site` int unsigned NOT NULL, `check_id` bigint unsigned NOT NULL,
 `config_hash` char(64) NOT NULL, `site_identity` char(36) NOT NULL, `observed_at` bigint NOT NULL,
 `state` varchar(24) NOT NULL, `detail` varchar(40) NOT NULL, `http_status` int NULL, `duration_ms` int NULL,
 PRIMARY KEY (`id`), KEY `check_time` (`check_id`,`id`), KEY `site` (`site`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_maintenance_policies` (
 `site` int unsigned NOT NULL, `policy` text NOT NULL, PRIMARY KEY (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_deployment_turns` (
 `deployment` char(32) NOT NULL, `last_run` bigint NOT NULL, PRIMARY KEY (`deployment`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_operation_protection` (
 `kind` varchar(12) NOT NULL, `operation` varchar(64) NOT NULL,
 `site` int unsigned NOT NULL, `site_identity` char(36) NOT NULL, `policy` text NOT NULL,
 `expires_at` bigint NOT NULL DEFAULT 0,
 `backup_operation` varchar(64) NOT NULL DEFAULT '', `backup_reserved_at` bigint NOT NULL DEFAULT 0, `verified_at` bigint NOT NULL DEFAULT 0,
 `verified_page_cursor` bigint unsigned NOT NULL DEFAULT 0,
 `state` varchar(32) NOT NULL DEFAULT 'pending', PRIMARY KEY (`kind`,`operation`), KEY `site` (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_inventory` (
 `site` int unsigned NOT NULL,
 `received_at` bigint NOT NULL,
 `summary` text NOT NULL,
 `inventory` mediumtext NOT NULL,
 PRIMARY KEY (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_checks` (
 `id` bigint unsigned NOT NULL AUTO_INCREMENT,
 `site` int unsigned NOT NULL,
 `checked_at` bigint NOT NULL,
 `collected_at` bigint NULL,
 `outcome` varchar(16) NOT NULL,
 `detail` varchar(40) NOT NULL,
 PRIMARY KEY (`id`), KEY `site_history` (`site`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_backup_credentials` (
 `site` int unsigned NOT NULL,
 `credential` text NOT NULL,
 PRIMARY KEY (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_backup_operations` (
 `operation` varchar(64) NOT NULL,
 `site` int unsigned NOT NULL,
 `site_id` char(36) NOT NULL,
 `status` varchar(16) NOT NULL,
 `next_sequence` int unsigned NOT NULL,
 `receipt` text NOT NULL,
 `updated_at` bigint NOT NULL,
 PRIMARY KEY (`operation`), KEY `site_history` (`site`, `updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_update_credentials` (
 `site` int unsigned NOT NULL, `credential` text NOT NULL, PRIMARY KEY (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_update_operations` (
 `operation` varchar(64) NOT NULL, `site` int unsigned NOT NULL, `site_id` char(36) NOT NULL,
 `status` varchar(16) NOT NULL, `receipt` text NOT NULL, `updated_at` bigint NOT NULL,
 PRIMARY KEY (`operation`), KEY `site_history` (`site`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_core_update_credentials` (
 `site` int unsigned NOT NULL, `credential` text NOT NULL, PRIMARY KEY (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_action_credentials` (
 `site` int unsigned NOT NULL, `credential` text NOT NULL, PRIMARY KEY (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_capability_grants` (
 `site` int unsigned NOT NULL, `capability` varchar(24) NOT NULL,
 `grant_id` char(64) NOT NULL, `credential` text NOT NULL,
 `created_at` bigint NOT NULL, `accepted_at` bigint NOT NULL DEFAULT 0,
 PRIMARY KEY (`site`,`capability`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_core_update_operations` (
 `operation` varchar(64) NOT NULL, `site` int unsigned NOT NULL, `site_id` char(36) NOT NULL,
 `status` varchar(16) NOT NULL, `receipt` text NOT NULL, `updated_at` bigint NOT NULL,
 PRIMARY KEY (`operation`), KEY `site_history` (`site`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_maintenance_events` (
 `id` bigint unsigned NOT NULL AUTO_INCREMENT,
 `kind` varchar(16) NOT NULL,
 `operation` varchar(64) NOT NULL,
 `site` int unsigned NOT NULL,
 `site_id` varchar(36) NOT NULL,
 `status` varchar(32) NOT NULL,
 `actor_id` int unsigned NOT NULL,
 `next_sequence` int unsigned DEFAULT NULL,
 `receipt_sha256` char(64) NOT NULL,
 `recorded_at` bigint NOT NULL,
 PRIMARY KEY (`id`), KEY `operation_history` (`kind`,`operation`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__nwm_notifications` (
 `site` int unsigned NOT NULL,
 `observed_state` varchar(32) NOT NULL,
 `recipient_hash` char(64) NOT NULL,
 `delivery` varchar(24) NOT NULL,
 `evaluated_at` bigint NOT NULL,
 `attempted_at` bigint NOT NULL DEFAULT 0,
 PRIMARY KEY (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__nwm_inventory_changes` (
 `id` bigint unsigned NOT NULL AUTO_INCREMENT, `site` int unsigned NOT NULL,
 `category` varchar(24) NOT NULL, `kind` varchar(12) NOT NULL,
 `subject` text NOT NULL, `field_name` varchar(40) NOT NULL,
 `before_value` text NOT NULL, `after_value` text NOT NULL,
 `observed_at` bigint NOT NULL, `previous_collected_at` char(20) NOT NULL,
 `collected_at` char(20) NOT NULL, `reviewed_at` bigint NOT NULL DEFAULT 0,
 `reviewed_by` int unsigned NOT NULL DEFAULT 0,
 PRIMARY KEY (`id`), KEY `site_review` (`site`,`reviewed_at`,`id`),
 KEY `site_time` (`site`,`observed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_pairing` (
 `code_hash` char(64) NOT NULL, `label` varchar(120) NOT NULL,
 `created_by` int unsigned NOT NULL, `expires_at` bigint NOT NULL,
 `request_hash` char(64) DEFAULT NULL, `site` int unsigned DEFAULT NULL,
 PRIMARY KEY (`code_hash`), KEY `expiration` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_central_limits` (
 `scope` varchar(16) NOT NULL,
 `slot` smallint unsigned NOT NULL,
 `window_start` bigint unsigned NOT NULL,
 `hits` smallint unsigned NOT NULL,
 PRIMARY KEY (`scope`,`slot`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_probe_settings` (
 `site` int unsigned NOT NULL, `enabled` tinyint NOT NULL DEFAULT 0,
 `interval_seconds` int NOT NULL DEFAULT 300, `timeout_ms` int NOT NULL DEFAULT 5000,
 `slow_ms` int NOT NULL DEFAULT 1500, `tls_days` int NOT NULL DEFAULT 30,
 `muted_until` bigint NOT NULL DEFAULT 0, PRIMARY KEY (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_site_metadata` (
 `site` int unsigned NOT NULL, `client` varchar(120) NOT NULL DEFAULT '',
 `tags` text NOT NULL, `server_group` varchar(120) NOT NULL DEFAULT '', PRIMARY KEY (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_report_plans` (
 `id` int unsigned NOT NULL AUTO_INCREMENT, `actor` int unsigned NOT NULL,
 `client` varchar(120) NOT NULL, `recipient` varchar(254) NOT NULL,
 `format` varchar(8) NOT NULL DEFAULT 'csv', `definition` mediumtext NULL,
 `days` int NOT NULL, `frequency` int NOT NULL, `next_run` bigint NOT NULL,
 `enabled` tinyint NOT NULL DEFAULT 1, `last_state` varchar(24) NOT NULL DEFAULT 'waiting',
 `last_run` bigint NOT NULL DEFAULT 0, PRIMARY KEY (`id`), KEY `pending` (`enabled`,`next_run`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_jobs` (
 `id` bigint unsigned NOT NULL AUTO_INCREMENT, `site` int unsigned NOT NULL,
 `actor` int unsigned NOT NULL, `kind` varchar(24) NOT NULL, `payload` text NOT NULL,
 `state` varchar(24) NOT NULL, `scheduled_at` bigint NOT NULL, `updated_at` bigint NOT NULL,
 PRIMARY KEY (`id`), KEY `pending` (`state`,`scheduled_at`), KEY `site_history` (`site`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_advisories` (
 `site` int unsigned NOT NULL, `checked_at` bigint NOT NULL, `version` varchar(32) NOT NULL,
 `findings` text NOT NULL, `status` varchar(24) NOT NULL, PRIMARY KEY (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_provider_backups` (
 `operation` varchar(64) NOT NULL, `site` int unsigned NOT NULL,
 `profile` int unsigned NOT NULL, `status` varchar(24) NOT NULL,
 `step` int NOT NULL DEFAULT -1, `progress` int NOT NULL DEFAULT 0,
 `record_id` int unsigned NOT NULL DEFAULT 0, `updated_at` bigint NOT NULL,
 PRIMARY KEY (`operation`), KEY `site_history` (`site`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_audit` (
 `id` bigint unsigned NOT NULL AUTO_INCREMENT, `site` int unsigned NOT NULL,
 `actor` int unsigned NOT NULL, `action` varchar(64) NOT NULL, `outcome` varchar(24) NOT NULL,
 `created_at` bigint NOT NULL, PRIMARY KEY (`id`), KEY `site_history` (`site`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_incidents` (
 `site` int unsigned NOT NULL, `code` varchar(32) NOT NULL, `state` varchar(16) NOT NULL,
 `severity` varchar(16) NOT NULL, `opened_at` bigint NOT NULL, `changed_at` bigint NOT NULL,
 PRIMARY KEY (`site`,`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_incident_events` (
 `id` bigint unsigned NOT NULL AUTO_INCREMENT, `site` int unsigned NOT NULL,
 `code` varchar(32) NOT NULL, `state` varchar(16) NOT NULL, `severity` varchar(16) NOT NULL,
 `created_at` bigint NOT NULL, PRIMARY KEY (`id`), KEY `site_history` (`site`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_event_delivery` (
 `event` bigint unsigned NOT NULL, `channel` varchar(16) NOT NULL,
 `destination_hash` char(64) NOT NULL, `state` varchar(24) NOT NULL,
 `attempted_at` bigint NOT NULL, PRIMARY KEY (`event`,`channel`,`destination_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_integrations` (
 `site` int unsigned NOT NULL, `enabled` tinyint NOT NULL DEFAULT 0,
 `recipient` varchar(254) NOT NULL DEFAULT '', `webhook` text NOT NULL,
 `secret` text NOT NULL, `since_event` bigint unsigned NOT NULL DEFAULT 0,
 PRIMARY KEY (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_probes` (
 `id` bigint unsigned NOT NULL AUTO_INCREMENT, `site` int unsigned NOT NULL,
 `observed_at` bigint NOT NULL, `state` varchar(24) NOT NULL, `detail` varchar(40) NOT NULL,
 `http_status` int NULL, `duration_ms` int NULL, `ttfb_ms` int NULL, `tls_expires_at` bigint NULL,
 PRIMARY KEY (`id`), KEY `site_history` (`site`,`id`), KEY `probe_time` (`observed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_deployment_credentials` (
 `site` int unsigned NOT NULL, `credential` text NOT NULL, PRIMARY KEY (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_backup_schedules` (
 `id` bigint unsigned NOT NULL AUTO_INCREMENT, `site` int unsigned NOT NULL,
 `actor` int unsigned NOT NULL, `profile` int unsigned NOT NULL, `frequency` int NOT NULL,
 `next_run` bigint NOT NULL, `enabled` tinyint NOT NULL DEFAULT 1,
 `last_job` bigint unsigned NOT NULL DEFAULT 0, `state` varchar(24) NOT NULL DEFAULT 'waiting',
 PRIMARY KEY (`id`), KEY `pending` (`enabled`,`next_run`), KEY `site` (`site`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_backup_completions` (
 `operation` varchar(64) NOT NULL, `site` int unsigned NOT NULL, `profile` int unsigned NOT NULL,
 `completed_at` bigint NOT NULL, PRIMARY KEY (`operation`), KEY `freshness` (`site`,`profile`,`completed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_artifacts` (
 `id` char(32) NOT NULL, `label` varchar(120) NOT NULL, `sha256` char(64) NOT NULL,
 `bytes` bigint NOT NULL, `report` mediumtext NOT NULL, `profile` text NOT NULL,
 `created_by` int unsigned NOT NULL, `created_at` bigint NOT NULL,
 `state` varchar(24) NOT NULL DEFAULT 'review', PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_deployments` (
 `id` char(32) NOT NULL, `artifact` char(32) NOT NULL, `actor` int unsigned NOT NULL, `central_url` varchar(2048) NOT NULL,
 `state` varchar(24) NOT NULL, `created_at` bigint NOT NULL, `pilot` int unsigned NOT NULL,
 PRIMARY KEY (`id`), KEY `pending` (`state`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_update_campaigns` (
 `id` char(32) NOT NULL, `actor` int unsigned NOT NULL, `state` varchar(24) NOT NULL,
 `epoch` int unsigned NOT NULL DEFAULT 0, `created_at` bigint NOT NULL, `updated_at` bigint NOT NULL,
 PRIMARY KEY (`id`), KEY `pending` (`state`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_update_targets` (
 `id` bigint unsigned NOT NULL AUTO_INCREMENT, `campaign` char(32) NOT NULL,
 `site` int unsigned NOT NULL, `site_identity` char(36) NOT NULL, `selection` text NOT NULL,
 `state` varchar(24) NOT NULL, `operation` varchar(64) NOT NULL DEFAULT '',
 `approval_hash` char(64) NOT NULL DEFAULT '', `job` bigint unsigned NOT NULL DEFAULT 0,
 `detail` varchar(64) NOT NULL DEFAULT '', PRIMARY KEY (`id`), KEY `campaign` (`campaign`,`id`), KEY `site` (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_deployment_targets` (
 `operation` varchar(64) NOT NULL, `deployment` char(32) NOT NULL,
 `site` int unsigned NOT NULL, `site_identity` char(36) NOT NULL,
 `state` varchar(24) NOT NULL, `receipt` mediumtext NOT NULL,
 `review_hash` char(64) NOT NULL DEFAULT '', `approved_hash` char(64) NOT NULL DEFAULT '',
 `lease` char(32) NOT NULL DEFAULT '', `lease_hash` char(64) NOT NULL DEFAULT '',
 `lease_until` bigint NOT NULL DEFAULT 0, `updated_at` bigint NOT NULL,
 PRIMARY KEY (`operation`), UNIQUE KEY `destination` (`deployment`,`site`),
 KEY `site_history` (`site`,`updated_at`), KEY `download_lease` (`lease`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_automatic_update_credentials` (`site` int unsigned NOT NULL, `credential` text NOT NULL, PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_automatic_policies` (
 `site` int unsigned NOT NULL, `site_identity` char(36) NOT NULL, `actor` int unsigned NOT NULL,
 `enabled` tinyint NOT NULL DEFAULT 0, `epoch` int unsigned NOT NULL DEFAULT 0,
 `consent` text NOT NULL, `selection` text NOT NULL, `protection_hash` char(64) NOT NULL DEFAULT '',
 `state` varchar(32) NOT NULL DEFAULT 'draft', `next_check` bigint NOT NULL DEFAULT 0, `updated_at` bigint NOT NULL,
 PRIMARY KEY (`site`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_automatic_runs` (
 `id` char(32) NOT NULL, `site` int unsigned NOT NULL, `period` char(64) NOT NULL,
 `consent_revision` char(32) NOT NULL, `job` bigint unsigned NOT NULL DEFAULT 0, `state` varchar(32) NOT NULL, `offer` text NOT NULL,
 `operation` varchar(64) NOT NULL DEFAULT '', `approval_hash` char(64) NOT NULL DEFAULT '',
 `detail` varchar(64) NOT NULL DEFAULT '', `created_at` bigint NOT NULL, `updated_at` bigint NOT NULL,
 PRIMARY KEY (`id`), UNIQUE KEY `period` (`site`,`period`), KEY `site` (`site`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_lifecycle_credentials` (`site` int unsigned NOT NULL, `credential` text NOT NULL, PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_lifecycle_catalog` (`site` int unsigned NOT NULL, `data` mediumtext NOT NULL, `updated_at` bigint NOT NULL, PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_lifecycle_operations` (`operation` char(42) NOT NULL, `batch` char(32) NOT NULL, `site` int unsigned NOT NULL, `site_identity` char(36) NOT NULL, `actor` int unsigned NOT NULL, `extension_id` int unsigned NOT NULL, `intent` varchar(16) NOT NULL, `status` varchar(64) NOT NULL, `receipt` text NOT NULL, `updated_at` bigint NOT NULL, PRIMARY KEY (`operation`), KEY `batch` (`batch`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_integrity_credentials` (`site` int unsigned NOT NULL, `credential` text NOT NULL, PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_integrity_reports` (`site` int unsigned NOT NULL, `site_identity` char(36) NOT NULL, `operation` char(42) NOT NULL, `actor` int unsigned NOT NULL, `status` varchar(24) NOT NULL, `result` mediumtext NOT NULL, `updated_at` bigint NOT NULL, PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_quality_providers` (`provider` varchar(24) NOT NULL,`enabled` tinyint NOT NULL DEFAULT 0,`credential` text NOT NULL,`options` text NOT NULL,`catalog` mediumtext NOT NULL,`revision` char(64) NOT NULL,`updated_at` bigint NOT NULL,PRIMARY KEY (`provider`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_quality_pages` (`id` int unsigned NOT NULL AUTO_INCREMENT,`site` int unsigned NOT NULL,`label` varchar(120) NOT NULL,`path` varchar(512) NOT NULL,`enabled` tinyint NOT NULL DEFAULT 1,PRIMARY KEY (`id`),KEY `site` (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_quality_jobs` (`id` char(32) NOT NULL,`batch` char(32) NOT NULL,`site` int unsigned NOT NULL,`site_identity` char(36) NOT NULL,`actor` int unsigned NOT NULL,`provider` varchar(24) NOT NULL,`device` varchar(8) NOT NULL,`state` varchar(24) NOT NULL,`resume_state` varchar(24) NOT NULL,`stop_requested` tinyint NOT NULL DEFAULT 0,`snapshot` mediumtext NOT NULL,`remote_id` varchar(120) NOT NULL,`remote_report` varchar(120) NOT NULL,`report_id` int unsigned NOT NULL DEFAULT 0,`reason` varchar(80) NOT NULL,`created_at` bigint NOT NULL,`updated_at` bigint NOT NULL,`next_poll` bigint NOT NULL,`attempts` int NOT NULL DEFAULT 0,`credits_used` decimal(12,4) DEFAULT NULL,PRIMARY KEY (`id`),KEY `pending` (`state`,`next_poll`,`updated_at`),KEY `site_batch` (`site`,`batch`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_quality_reports` (`id` int unsigned NOT NULL AUTO_INCREMENT,`job` char(32) NOT NULL,`site` int unsigned NOT NULL,`site_identity` char(36) NOT NULL,`provider` varchar(24) NOT NULL,`kind` varchar(16) NOT NULL,`device` varchar(8) NOT NULL,`page_label` varchar(120) NOT NULL,`observed_at` varchar(32) NOT NULL,`created_at` bigint NOT NULL,`status` varchar(24) NOT NULL,`profile_key` char(64) NOT NULL,`scores` text NOT NULL,`metrics` text NOT NULL,`data` mediumtext NOT NULL,PRIMARY KEY (`id`),UNIQUE KEY `job` (`job`),KEY `history` (`site`,`id`),KEY `profile` (`site`,`profile_key`,`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_quality_policies` (`site` int unsigned NOT NULL,`actor` int unsigned NOT NULL,`enabled` tinyint NOT NULL DEFAULT 0,`definition` mediumtext NOT NULL,`revision` char(64) NOT NULL,`state` varchar(24) NOT NULL,`reason` varchar(80) NOT NULL,`updated_at` bigint NOT NULL,PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_quality_occurrences` (`site` int unsigned NOT NULL,`period` varchar(16) NOT NULL,`revision` char(64) NOT NULL,`batch` char(32) NOT NULL,PRIMARY KEY (`site`,`period`,`revision`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_quality_budget` (`provider` varchar(24) NOT NULL,`day` char(10) NOT NULL,`started` int unsigned NOT NULL,PRIMARY KEY (`provider`,`day`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_quality_batches` (`id` char(32) NOT NULL,`actor` int unsigned NOT NULL,`plan_hash` char(64) NOT NULL,`created_at` bigint NOT NULL,PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_quality_runner` (`id` tinyint NOT NULL,`last_seen` bigint NOT NULL,`last_state` varchar(24) NOT NULL,PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_security_alert_scopes` (`site` int unsigned NOT NULL,`code` varchar(40) NOT NULL,`scopes` text NOT NULL,PRIMARY KEY (`site`,`code`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_access_credentials` (`site` int unsigned NOT NULL,`credential` text NOT NULL,PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_admin_activity_credentials` (`site` int unsigned NOT NULL,`credential` text NOT NULL,PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_access_requests` (`operation` varchar(48) NOT NULL,`site` int unsigned NOT NULL,`site_identity` char(36) NOT NULL,`actor` int unsigned NOT NULL,`issued_at` bigint NOT NULL,`state` varchar(24) NOT NULL,`options` text NOT NULL,`credential` text NOT NULL,`receipt` text NOT NULL,`reason` varchar(80) NOT NULL,`updated_at` bigint NOT NULL,PRIMARY KEY (`operation`),KEY `history` (`site`,`issued_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_admin_activity_settings` (`site` int unsigned NOT NULL,`actor` int unsigned NOT NULL,`enabled` tinyint NOT NULL,`alerts` text NOT NULL,`alerts_since` bigint NOT NULL,`epoch` varchar(32) NOT NULL,`cursor` bigint NOT NULL,`revision` varchar(64) NOT NULL,`last_at` bigint NOT NULL,`state` varchar(32) NOT NULL,`reason` varchar(80) NOT NULL,`gap` tinyint NOT NULL,`dropped` int unsigned NOT NULL,PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_admin_activity_events` (`id` bigint unsigned NOT NULL AUTO_INCREMENT,`site` int unsigned NOT NULL,`epoch` varchar(32) NOT NULL,`native_id` bigint NOT NULL,`created_at` bigint NOT NULL,`type` varchar(32) NOT NULL,`subject` varchar(160) NOT NULL,`actor` varchar(24) NOT NULL,`source` varchar(24) NOT NULL,`detail` varchar(160) NOT NULL,PRIMARY KEY (`id`),UNIQUE KEY `source_event` (`site`,`epoch`,`native_id`),KEY `history` (`site`,`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_security_credentials` (`site` int unsigned NOT NULL,`credential` text NOT NULL,PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_security_runs` (`operation` varchar(48) NOT NULL,`site` int unsigned NOT NULL,`site_identity` char(36) NOT NULL,`actor` int unsigned NOT NULL,`state` varchar(24) NOT NULL,`issued_at` bigint NOT NULL,`updated_at` bigint NOT NULL,`scope_revision` char(64) NOT NULL,`receipt` mediumtext NOT NULL,`reason` varchar(80) NOT NULL,`review_id` varchar(40) NOT NULL DEFAULT '',`review_request` mediumtext NOT NULL,PRIMARY KEY (`operation`),KEY `site_history` (`site`,`issued_at`),KEY `pending` (`state`,`updated_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_security_policies` (`site` int unsigned NOT NULL,`actor` int unsigned NOT NULL,`enabled` tinyint NOT NULL,`definition` text NOT NULL,`revision` char(64) NOT NULL,`state` varchar(24) NOT NULL,`reason` varchar(80) NOT NULL,`updated_at` bigint NOT NULL,PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_security_occurrences` (`site` int unsigned NOT NULL,`period` varchar(24) NOT NULL,`revision` char(64) NOT NULL,`operation` varchar(48) NOT NULL,PRIMARY KEY (`site`,`period`,`revision`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_security_feed` (`id` tinyint NOT NULL,`enabled` tinyint NOT NULL DEFAULT 0,`checked_at` bigint NOT NULL DEFAULT 0,`attempted_at` bigint NOT NULL DEFAULT 0,`published_at` bigint NOT NULL DEFAULT 0,`digest` char(64) NOT NULL DEFAULT '',`status` varchar(24) NOT NULL,`reason` varchar(80) NOT NULL,`data` mediumtext NOT NULL,PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_security_vulnerabilities` (`site` int unsigned NOT NULL,`site_identity` char(36) NOT NULL,`actor` int unsigned NOT NULL,`checked_at` bigint NOT NULL,`feed_digest` char(64) NOT NULL,`status` varchar(32) NOT NULL,`data` mediumtext NOT NULL,PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_security_vulnerability_reviews` (`site` int unsigned NOT NULL,`extension_key` char(64) NOT NULL,`advisory_id` varchar(32) NOT NULL,`item_digest` char(64) NOT NULL,`version` varchar(80) NOT NULL,`decision` varchar(16) NOT NULL,`reason` varchar(240) NOT NULL,`actor` int unsigned NOT NULL,`reviewed_at` bigint NOT NULL,`expires_at` bigint NOT NULL,PRIMARY KEY (`site`,`extension_key`,`advisory_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_api_keys` (`id` char(32) NOT NULL,`actor` int unsigned NOT NULL,`label` varchar(80) NOT NULL,`token_hash` char(64) NOT NULL,`sites` text NOT NULL,`scopes` text NOT NULL,`created_at` bigint NOT NULL,`expires_at` bigint NOT NULL,`revoked_at` bigint NOT NULL DEFAULT 0,`last_at` bigint NOT NULL DEFAULT 0,PRIMARY KEY (`id`),KEY `expiry` (`revoked_at`,`expires_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_api_commands` (`id` char(32) NOT NULL,`key_id` char(32) NOT NULL,`actor` int unsigned NOT NULL,`request_key` varchar(80) NOT NULL,`request_hash` char(64) NOT NULL,`plan` text NOT NULL,`review_hash` char(64) NOT NULL,`issued_at` bigint NOT NULL,`expires_at` bigint NOT NULL,`state` varchar(24) NOT NULL,`jobs` text NOT NULL,`updated_at` bigint NOT NULL,PRIMARY KEY (`id`),UNIQUE KEY `once_only` (`key_id`,`request_key`),KEY `quota` (`key_id`,`issued_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_api_jobs` (`job` int unsigned NOT NULL,`key_id` char(32) NOT NULL,`command_id` char(32) NOT NULL,`scope` varchar(40) NOT NULL,PRIMARY KEY (`job`),KEY `delegation` (`key_id`,`command_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_api_audit` (`id` bigint unsigned NOT NULL AUTO_INCREMENT,`key_id` char(32) NOT NULL,`action` varchar(40) NOT NULL,`status` int NOT NULL,`actor` int unsigned NOT NULL,`created_at` bigint NOT NULL,PRIMARY KEY (`id`),KEY `history` (`key_id`,`id`),KEY `retention` (`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `#__nwm_clone_source_credentials` (`site` int unsigned NOT NULL,`credential` text NOT NULL,PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_clone_target_credentials` (`site` int unsigned NOT NULL,`credential` text NOT NULL,PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_clone_operations` (
 `operation` char(38) NOT NULL, `source` int unsigned NOT NULL, `target` int unsigned NOT NULL,
 `source_identity` char(36) NOT NULL, `target_identity` char(36) NOT NULL, `actor` int unsigned NOT NULL,
 `slot` char(32) NOT NULL, `profile_label` varchar(120) NOT NULL, `request_hash` char(64) NOT NULL,
 `source_options` text NOT NULL, `binding_hash` char(64) NOT NULL DEFAULT '',
 `source_review_hash` char(64) NOT NULL DEFAULT '', `target_review_hash` char(64) NOT NULL DEFAULT '',
 `source_prepare_sent` tinyint NOT NULL DEFAULT 0, `capture_sent` tinyint NOT NULL DEFAULT 0,
 `receive_sent` tinyint NOT NULL DEFAULT 0, `import_sent` tinyint NOT NULL DEFAULT 0,
 `cancel_source_sent` tinyint NOT NULL DEFAULT 0, `cancel_target_sent` tinyint NOT NULL DEFAULT 0,
 `cancel_source_ack` tinyint NOT NULL DEFAULT 0, `cancel_target_ack` tinyint NOT NULL DEFAULT 0,
 `summary` text NOT NULL,
 `phase` varchar(32) NOT NULL, `source_state` varchar(24) NOT NULL DEFAULT 'unknown', `target_state` varchar(24) NOT NULL DEFAULT 'unknown',
 `reason` varchar(48) NOT NULL DEFAULT '', `expires_at` bigint NOT NULL DEFAULT 0,
 `created_at` bigint NOT NULL, `updated_at` bigint NOT NULL,
 PRIMARY KEY (`operation`), KEY `source_target` (`source`,`target`), KEY `pending` (`phase`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_file_read_credentials` (`site` int unsigned NOT NULL,`credential` text NOT NULL,PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_file_write_credentials` (`site` int unsigned NOT NULL,`credential` text NOT NULL,PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_file_operations` (
 `operation` varchar(48) NOT NULL, `site` int unsigned NOT NULL, `site_identity` char(36) NOT NULL,
 `actor` int unsigned NOT NULL, `intent` varchar(24) NOT NULL, `request_hash` char(64) NOT NULL,
 `state` varchar(24) NOT NULL, `reason` varchar(48) NOT NULL DEFAULT '', `review_hash` char(64) NOT NULL DEFAULT '', `expires_at` bigint NOT NULL DEFAULT 0,
 `created_at` bigint NOT NULL, `updated_at` bigint NOT NULL,
 PRIMARY KEY (`operation`), KEY `site_state` (`site`,`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_user_directory_credentials` (`site` int unsigned NOT NULL,`credential` text NOT NULL,PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_user_management_credentials` (`site` int unsigned NOT NULL,`credential` text NOT NULL,PRIMARY KEY (`site`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__nwm_user_operations` (
 `operation` varchar(48) NOT NULL, `site` int unsigned NOT NULL, `site_identity` char(36) NOT NULL,
 `actor` int unsigned NOT NULL, `intent` varchar(24) NOT NULL, `request_hash` char(64) NOT NULL,
 `state` varchar(24) NOT NULL, `review_hash` char(64) NOT NULL DEFAULT '', `expires_at` bigint NOT NULL DEFAULT 0,
 `result_id` int unsigned NOT NULL DEFAULT 0, `created_at` bigint NOT NULL, `updated_at` bigint NOT NULL,
 PRIMARY KEY (`operation`), KEY `site_state` (`site`,`state`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
