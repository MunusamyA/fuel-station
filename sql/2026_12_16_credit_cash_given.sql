-- Cash Given on credit slips: cash the bunk pays OUT to a credit customer.
-- It is not linked to fuel. It ADDS to the customer's dues and REDUCES the
-- cashier's expected cash for the duty. Import once in phpMyAdmin.
CREATE TABLE IF NOT EXISTS `credit_cash_given` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `branch_id` bigint(20) UNSIGNED NOT NULL,
  `operational_day_id` bigint(20) UNSIGNED NOT NULL,
  `indent_group_id` bigint(20) UNSIGNED NOT NULL COMMENT 'Credit customer account that owes the cash',
  `indent_customer_id` bigint(20) UNSIGNED NOT NULL COMMENT 'Beneficiary who took the cash',
  `indent_issue_id` bigint(20) UNSIGNED DEFAULT NULL COMMENT 'Credit slip entered on the same row, if any',
  `employee_shift_id` bigint(20) UNSIGNED DEFAULT NULL COMMENT 'Cashier duty that paid the cash out',
  `given_by` bigint(20) UNSIGNED NOT NULL COMMENT 'Employee ID of the cashier',
  `reference_no` varchar(50) NOT NULL,
  `amount` decimal(18,2) NOT NULL,
  `given_at` datetime NOT NULL,
  `status` tinyint(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT '1=Posted,2=Cancelled',
  `vehicle_no` varchar(30) DEFAULT NULL,
  `driver_name` varchar(150) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ccg_group` (`indent_group_id`,`branch_id`,`status`,`given_at`),
  KEY `idx_ccg_shift` (`employee_shift_id`,`status`),
  KEY `idx_ccg_issue` (`indent_issue_id`),
  KEY `idx_ccg_day` (`operational_day_id`,`reference_no`),
  CONSTRAINT `fk_ccg_branch` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`),
  CONSTRAINT `fk_ccg_day` FOREIGN KEY (`operational_day_id`) REFERENCES `operational_days` (`id`),
  CONSTRAINT `fk_ccg_group` FOREIGN KEY (`indent_group_id`) REFERENCES `indent_groups` (`id`),
  CONSTRAINT `fk_ccg_customer` FOREIGN KEY (`indent_customer_id`) REFERENCES `indent_customers` (`id`),
  CONSTRAINT `fk_ccg_issue` FOREIGN KEY (`indent_issue_id`) REFERENCES `indent_issues` (`id`),
  CONSTRAINT `fk_ccg_shift` FOREIGN KEY (`employee_shift_id`) REFERENCES `employee_shifts` (`id`),
  CONSTRAINT `fk_ccg_employee` FOREIGN KEY (`given_by`) REFERENCES `employees` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Cash paid out to credit customers; adds to dues, reduces cashier cash';
