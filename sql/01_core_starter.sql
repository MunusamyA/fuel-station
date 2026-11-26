-- AUTOMOBILE ERP — FRESH CORE STARTER SCHEMA (NO PURCHASE/SALES TABLES)
-- Import into a NEW, EMPTY MariaDB/MySQL database using phpMyAdmin.
-- No customer records, demo data, passwords or transaction tables are inserted.
-- The one-time Platform Owner registration seeds system roles, actions and menus.
-- IMPORTANT: Do not import this over your working Automobile ERP database.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- Core tables

CREATE TABLE `companies` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `company_name` varchar(150) NOT NULL,
  `company_code` varchar(50) NOT NULL,
  `email` varchar(190) DEFAULT NULL,
  `mobile` varchar(20) DEFAULT NULL,
  `status` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT '0=Inactive, 1=Active',
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `roles` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `company_id` bigint(20) UNSIGNED DEFAULT NULL,
  `role_name` varchar(100) NOT NULL,
  `role_type` tinyint(3) UNSIGNED NOT NULL COMMENT '1=Plan/Branch Admin, 2=Platform, 3=Tenant-created',
  `status` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT '0=Inactive, 1=Active',
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `branches` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `company_id` bigint(20) UNSIGNED NOT NULL,
  `branch_name` varchar(150) NOT NULL,
  `branch_code` varchar(50) NOT NULL,
  `state_code` varchar(2) DEFAULT NULL COMMENT 'GST state code used for branch tax calculation',
  `role_id` bigint(20) UNSIGNED NOT NULL COMMENT 'Current Basic/Medium/Premium plan role',
  `status` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT '0=Inactive, 1=Active',
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `company_id` bigint(20) UNSIGNED DEFAULT NULL,
  `branch_id` bigint(20) UNSIGNED DEFAULT NULL,
  `role_id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `username` varchar(100) NOT NULL,
  `email` varchar(190) DEFAULT NULL COMMENT 'Not unique',
  `mobile` varchar(20) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `status` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT '0=Inactive, 1=Active',
  `last_login_at` datetime DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `employees` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL COMMENT 'Login account linked to this employee',
  `branch_id` bigint(20) UNSIGNED NOT NULL,
  `employee_code` varchar(50) NOT NULL,
  `name` varchar(150) NOT NULL,
  `email` varchar(190) DEFAULT NULL,
  `mobile` varchar(20) DEFAULT NULL,
  `pan` varchar(10) DEFAULT NULL,
  `aadhaar` varchar(12) DEFAULT NULL,
  `media_files` longtext DEFAULT NULL COMMENT 'JSON array of uploaded image/video metadata',
  `status` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT '0=Inactive, 1=Active',
  `created_by` bigint(20) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `app_settings` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `branch_id` bigint(20) UNSIGNED DEFAULT NULL COMMENT 'NULL means Platform default',
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `updated_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `email_settings` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `branch_id` bigint(20) UNSIGNED DEFAULT NULL COMMENT 'NULL means platform/default SMTP settings',
  `smtp_host` varchar(190) NOT NULL,
  `smtp_port` int(10) UNSIGNED NOT NULL,
  `smtp_encryption` varchar(20) NOT NULL DEFAULT 'tls' COMMENT 'tls, ssl or none',
  `smtp_auth` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT '0=No SMTP auth, 1=Use username/password',
  `smtp_username` varchar(190) DEFAULT NULL,
  `smtp_password` text DEFAULT NULL COMMENT 'AES-256-GCM encrypted value; never returned by API',
  `from_email` varchar(190) NOT NULL,
  `from_name` varchar(150) NOT NULL,
  `reply_to_email` varchar(190) DEFAULT NULL,
  `reply_to_name` varchar(150) DEFAULT NULL,
  `timeout_seconds` smallint(5) UNSIGNED NOT NULL DEFAULT 20,
  `status` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT '0=Inactive, 1=Active',
  `created_by` bigint(20) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `company_id` bigint(20) UNSIGNED DEFAULT NULL,
  `branch_id` bigint(20) UNSIGNED DEFAULT NULL,
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `menu_id` bigint(20) UNSIGNED DEFAULT NULL,
  `action_id` smallint(5) UNSIGNED NOT NULL,
  `record_id` bigint(20) UNSIGNED DEFAULT NULL,
  `old_data` longtext DEFAULT NULL,
  `new_data` longtext DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `menus` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `parent_id` bigint(20) UNSIGNED DEFAULT NULL,
  `menu_name` varchar(120) NOT NULL,
  `menu_path` varchar(120) NOT NULL,
  `show_in_sidebar` tinyint(1) UNSIGNED NOT NULL DEFAULT 1,
  `active_menu_id` bigint(20) UNSIGNED DEFAULT NULL,
  `icon` varchar(100) DEFAULT NULL,
  `available_action_ids` varchar(1000) NOT NULL COMMENT 'Comma-separated numeric action IDs, e.g. 1,2,3,7,20',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT '0=Inactive, 1=Active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `permission_actions` (
  `id` smallint(5) UNSIGNED NOT NULL,
  `action_name` varchar(120) NOT NULL,
  `purpose` varchar(255) DEFAULT NULL,
  `group_id` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Numeric display group only; permission logic uses id',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT '0=Inactive, 1=Active',
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `updated_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `role_permissions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `role_id` bigint(20) UNSIGNED NOT NULL,
  `menu_id` bigint(20) UNSIGNED NOT NULL,
  `action_ids` varchar(1000) NOT NULL COMMENT 'Comma-separated numeric action IDs',
  `status` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT '0=Inactive, 1=Active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Indexes

ALTER TABLE `companies`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_companies_code` (`company_code`),
  ADD KEY `idx_companies_status` (`status`);

ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_roles_company` (`company_id`),
  ADD KEY `idx_roles_type_status` (`role_type`,`status`);

ALTER TABLE `branches`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_branch_company_code` (`company_id`,`branch_code`),
  ADD KEY `idx_branches_role` (`role_id`),
  ADD KEY `idx_branches_status` (`status`);

ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_username` (`username`),
  ADD KEY `idx_users_email` (`email`),
  ADD KEY `idx_users_company` (`company_id`),
  ADD KEY `idx_users_branch` (`branch_id`),
  ADD KEY `idx_users_role` (`role_id`),
  ADD KEY `idx_users_status` (`status`);

ALTER TABLE `employees`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_employees_user` (`user_id`),
  ADD UNIQUE KEY `uq_employee_branch_code` (`branch_id`,`employee_code`),
  ADD KEY `idx_employees_status` (`status`),
  ADD KEY `idx_employees_created_by` (`created_by`);

ALTER TABLE `app_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_app_settings_branch_key` (`branch_id`,`setting_key`),
  ADD KEY `idx_app_settings_updated_by` (`updated_by`);

ALTER TABLE `email_settings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_email_settings_branch_status` (`branch_id`,`status`),
  ADD KEY `fk_email_settings_creator` (`created_by`);

ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_audit_company` (`company_id`),
  ADD KEY `idx_audit_branch` (`branch_id`),
  ADD KEY `idx_audit_user` (`user_id`),
  ADD KEY `idx_audit_menu` (`menu_id`),
  ADD KEY `idx_audit_created` (`created_at`);

ALTER TABLE `menus`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_menus_path` (`menu_path`),
  ADD KEY `idx_menus_parent` (`parent_id`),
  ADD KEY `idx_menus_status_sort` (`status`,`sort_order`),
  ADD KEY `idx_menus_sidebar` (`show_in_sidebar`,`status`,`sort_order`),
  ADD KEY `idx_menus_active_menu` (`active_menu_id`);

ALTER TABLE `permission_actions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_permission_actions_name` (`action_name`),
  ADD KEY `idx_permission_actions_group_sort` (`group_id`,`sort_order`,`id`),
  ADD KEY `idx_permission_actions_status` (`status`),
  ADD KEY `idx_permission_actions_created_by` (`created_by`),
  ADD KEY `idx_permission_actions_updated_by` (`updated_by`);

ALTER TABLE `role_permissions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_role_menu` (`role_id`,`menu_id`),
  ADD KEY `idx_role_permissions_status` (`status`),
  ADD KEY `fk_role_permissions_menu` (`menu_id`);

-- Autoincrement definitions

ALTER TABLE `companies`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `roles`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `branches`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `users`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `employees`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `app_settings`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `email_settings`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `audit_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `menus`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `permission_actions`
  MODIFY `id` smallint(5) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `role_permissions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

-- Foreign keys

ALTER TABLE `roles`
  ADD CONSTRAINT `fk_roles_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`);

ALTER TABLE `branches`
  ADD CONSTRAINT `fk_branches_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `fk_branches_plan_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`);

ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `fk_users_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`),
  ADD CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`);

ALTER TABLE `employees`
  ADD CONSTRAINT `fk_employees_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `fk_employees_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_employees_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

ALTER TABLE `app_settings`
  ADD CONSTRAINT `fk_app_settings_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `fk_app_settings_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`);

ALTER TABLE `email_settings`
  ADD CONSTRAINT `fk_email_settings_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  ADD CONSTRAINT `fk_email_settings_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

ALTER TABLE `menus`
  ADD CONSTRAINT `fk_menus_active_menu` FOREIGN KEY (`active_menu_id`) REFERENCES `menus` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_menus_parent` FOREIGN KEY (`parent_id`) REFERENCES `menus` (`id`);

ALTER TABLE `permission_actions`
  ADD CONSTRAINT `fk_permission_actions_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_permission_actions_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`);

ALTER TABLE `role_permissions`
  ADD CONSTRAINT `fk_role_permissions_menu` FOREIGN KEY (`menu_id`) REFERENCES `menus` (`id`),
  ADD CONSTRAINT `fk_role_permissions_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`);
