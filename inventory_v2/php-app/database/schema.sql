-- Isolated Per-Owner Multi-Tenant POS Schema (Auto-Creates Database, Routing Index, and Dedicated Per-Shop Tables)
-- Note: On InfinityFree shared hosting, remove the CREATE DATABASE / USE lines if phpMyAdmin restricts database creation and select your assigned database first.

CREATE DATABASE IF NOT EXISTS `cloudspace_pos`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE `cloudspace_pos`;

-- 1. Central Routing Registry (Stores only shop metadata and invite codes)
CREATE TABLE IF NOT EXISTS `shops_registry` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(140) NOT NULL,
  `join_code` VARCHAR(24) NOT NULL,
  `theme` VARCHAR(24) NOT NULL DEFAULT 'sage',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_shops_registry_join_code` (`join_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Email-to-Shop Routing Index (Routes login credentials directly to the owner's isolated shop_<id>_* tables)
CREATE TABLE IF NOT EXISTS `auth_index` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `shop_id` INT UNSIGNED NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_auth_index_email` (`email`),
  KEY `idx_auth_index_shop` (`shop_id`),
  CONSTRAINT `fk_auth_index_shop` FOREIGN KEY (`shop_id`) REFERENCES `shops_registry` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Per-Owner Isolated Table Template (Auto-created at runtime as shop_<id>_users, shop_<id>_products, etc. for each registered shop)
-- Example shown below for shop #1 (shop_1_*):

CREATE TABLE IF NOT EXISTS `shop_1_users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('Admin', 'Employee') NOT NULL DEFAULT 'Employee',
  `status` ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_shop_1_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `shop_1_products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sku` VARCHAR(64) NOT NULL,
  `name` VARCHAR(160) NOT NULL,
  `category` VARCHAR(80) NOT NULL,
  `cost_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `selling_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `stock` INT NOT NULL DEFAULT 0,
  `low_stock_threshold` INT NOT NULL DEFAULT 10,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_shop_1_sku` (`sku`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `shop_1_transactions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `txn_code` VARCHAR(32) NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `item_summary` VARCHAR(255) NOT NULL,
  `qty` INT NOT NULL DEFAULT 1,
  `cost_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `selling_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `amount_paid` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at` DATE NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_shop_1_txn_code` (`txn_code`),
  KEY `idx_shop_1_txn_user` (`user_id`),
  CONSTRAINT `fk_shop_1_txn_user` FOREIGN KEY (`user_id`) REFERENCES `shop_1_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `shop_1_calendar_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_date` DATE NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_shop_1_calendar_date` (`event_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
