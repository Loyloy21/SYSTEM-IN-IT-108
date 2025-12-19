-- AgriTrack Smart Farm Record and Productivity Management System
-- Database Schema
-- Import this file to phpMyAdmin or run via MySQL command line

CREATE DATABASE IF NOT EXISTS `agritrack_10kdata` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `agritrack_10kdata`;

-- Users table
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin','user') NOT NULL DEFAULT 'user',
  `created_at` DATETIME NOT NULL,
  INDEX `idx_email` (`email`),
  INDEX `idx_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Farm Records (legacy table)
CREATE TABLE IF NOT EXISTS `farm_records` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `record_type` ENUM('crop','livestock') NOT NULL DEFAULT 'crop',
  `item_name` VARCHAR(150) NOT NULL,
  `planting_date` DATE NULL,
  `livestock_type` VARCHAR(120) NULL,
  `age` INT NULL,
  `condition_note` VARCHAR(255) NULL,
  `harvest_date` DATE NULL,
  `yield_kg` DECIMAL(12,2) NULL,
  `survival_rate` DECIMAL(5,2) NULL,
  `created_by` INT NOT NULL,
  `created_at` DATETIME NOT NULL,
  INDEX `idx_created_by` (`created_by`),
  CONSTRAINT `fk_fr_user` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Crops table
CREATE TABLE IF NOT EXISTS `crops` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `crop_name` VARCHAR(150) NOT NULL,
  `variety` VARCHAR(100) NULL,
  `planting_date` DATE NOT NULL,
  `harvest_date` DATE NULL,
  `area_hectares` DECIMAL(8,2) NULL,
  `yield_kg` DECIMAL(12,2) NULL,
  `fertilizer_used` VARCHAR(255) NULL,
  `pesticide_used` VARCHAR(255) NULL,
  `status` ENUM('planted','growing','harvested','failed') DEFAULT 'planted',
  `notes` TEXT NULL,
  `created_by` INT NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NULL,
  INDEX `idx_created_by` (`created_by`),
  INDEX `idx_status` (`status`),
  INDEX `idx_planting_date` (`planting_date`),
  CONSTRAINT `fk_crop_user` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Livestock table
CREATE TABLE IF NOT EXISTS `livestock` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `livestock_type` VARCHAR(100) NOT NULL,
  `breed` VARCHAR(100) NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `birth_date` DATE NULL,
  `age_days` INT NULL,
  `weight_kg` DECIMAL(8,2) NULL,
  `health_status` ENUM('healthy','sick','recovered','deceased') DEFAULT 'healthy',
  `feed_type` VARCHAR(150) NULL,
  `vaccination_date` DATE NULL,
  `notes` TEXT NULL,
  `created_by` INT NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NULL,
  INDEX `idx_created_by` (`created_by`),
  INDEX `idx_health_status` (`health_status`),
  CONSTRAINT `fk_livestock_user` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Farm Inputs table
CREATE TABLE IF NOT EXISTS `farm_inputs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `input_name` VARCHAR(150) NOT NULL,
  `category` ENUM('fertilizer','feed','seed','pesticide','tool','other') NOT NULL,
  `quantity` DECIMAL(10,2) NOT NULL,
  `unit` VARCHAR(30) NOT NULL DEFAULT 'kg',
  `cost_per_unit` DECIMAL(10,2) NULL,
  `supplier` VARCHAR(150) NULL,
  `date_purchased` DATE NULL,
  `date_used` DATE NULL,
  `usage_notes` TEXT NULL,
  `created_by` INT NOT NULL,
  `created_at` DATETIME NOT NULL,
  INDEX `idx_created_by` (`created_by`),
  INDEX `idx_category` (`category`),
  CONSTRAINT `fk_input_user` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Inventory table
CREATE TABLE IF NOT EXISTS `inventory` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `item_name` VARCHAR(150) NOT NULL,
  `category` VARCHAR(100) NOT NULL,
  `quantity` INT NOT NULL DEFAULT 0,
  `reorder_level` INT NOT NULL DEFAULT 10,
  `unit` VARCHAR(30) NOT NULL DEFAULT 'pcs',
  `updated_at` DATETIME NOT NULL,
  INDEX `idx_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Sales table
CREATE TABLE IF NOT EXISTS `sales` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `product_name` VARCHAR(150) NOT NULL,
  `date_sold` DATE NOT NULL,
  `quantity` INT NOT NULL,
  `price_per_unit` DECIMAL(12,2) NOT NULL,
  `buyer` VARCHAR(150) NULL,
  `notes` VARCHAR(255) NULL,
  `created_by` INT NULL,
  `created_at` DATETIME NOT NULL,
  INDEX `idx_created_by` (`created_by`),
  INDEX `idx_date_sold` (`date_sold`),
  CONSTRAINT `fk_sales_user` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Notifications table
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `message` VARCHAR(255) NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  INDEX `idx_user_id` (`user_id`),
  INDEX `idx_is_read` (`is_read`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Audit Trail table
CREATE TABLE IF NOT EXISTS `audit_trail` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `action` VARCHAR(100) NOT NULL,
  `table_name` VARCHAR(50) NULL,
  `record_id` INT NULL,
  `details` TEXT NULL,
  `ip_address` VARCHAR(45) NULL,
  `created_at` DATETIME NOT NULL,
  INDEX `idx_user_id` (`user_id`),
  INDEX `idx_created_at` (`created_at`),
  INDEX `idx_action` (`action`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Cloud Sync Log table
CREATE TABLE IF NOT EXISTS `cloud_sync_log` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `sync_type` VARCHAR(50) NOT NULL,
  `table_name` VARCHAR(50) NULL,
  `record_id` INT NULL,
  `status` ENUM('pending','synced','failed') DEFAULT 'pending',
  `synced_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  INDEX `idx_status` (`status`),
  INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Insert default admin user
-- Password: admin123
INSERT INTO `users` (`name`, `email`, `password_hash`, `role`, `created_at`) 
VALUES ('Administrator', 'admin@agritrack.local', '$2y$10$FPi0yaUBrqX7icpM8SJGcOMubIVFq6Kw758QRUBx4GHyyyjdmJijC', 'admin', NOW())
ON DUPLICATE KEY UPDATE `name`=`name`;

-- Insert sample farmer user
-- Password: farmer123
INSERT INTO `users` (`name`, `email`, `password_hash`, `role`, `created_at`) 
VALUES ('Sample Farmer', 'farmer@agritrack.local', '$2y$10$Oug32OT8Ey.XvXHl8Rm7tOrbAq6Y7ujEz5mVILfaUAROiQ.ImHX0a', 'user', NOW())
ON DUPLICATE KEY UPDATE `name`=`name`;

-- Expenses table for financial management
CREATE TABLE IF NOT EXISTS `expenses` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `expense_name` VARCHAR(150) NOT NULL,
  `category` ENUM('labor','utilities','equipment','transport','maintenance','other') NOT NULL DEFAULT 'other',
  `amount` DECIMAL(12,2) NOT NULL,
  `expense_date` DATE NOT NULL,
  `description` TEXT NULL,
  `created_by` INT NOT NULL,
  `created_at` DATETIME NOT NULL,
  INDEX `idx_created_by` (`created_by`),
  INDEX `idx_expense_date` (`expense_date`),
  INDEX `idx_category` (`category`),
  CONSTRAINT `fk_expense_user` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Calendar/Reminders table
CREATE TABLE IF NOT EXISTS `calendar_events` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(150) NOT NULL,
  `description` TEXT NULL,
  `event_date` DATE NOT NULL,
  `event_time` TIME NULL,
  `event_type` ENUM('planting','harvest','vaccination','feeding','maintenance','other') DEFAULT 'other',
  `related_crop_id` INT NULL,
  `related_livestock_id` INT NULL,
  `reminder_days` INT DEFAULT 0,
  `is_completed` TINYINT(1) DEFAULT 0,
  `created_by` INT NOT NULL,
  `created_at` DATETIME NOT NULL,
  INDEX `idx_created_by` (`created_by`),
  INDEX `idx_event_date` (`event_date`),
  INDEX `idx_event_type` (`event_type`),
  CONSTRAINT `fk_calendar_user` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_calendar_crop` FOREIGN KEY (`related_crop_id`) REFERENCES `crops`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_calendar_livestock` FOREIGN KEY (`related_livestock_id`) REFERENCES `livestock`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Add new columns to sales table
ALTER TABLE `sales` 
  ADD COLUMN IF NOT EXISTS `crop_id` INT NULL,
  ADD COLUMN IF NOT EXISTS `livestock_id` INT NULL,
  ADD COLUMN IF NOT EXISTS `payment_status` ENUM('paid','pending','partial') DEFAULT 'paid',
  ADD COLUMN IF NOT EXISTS `total_cost` DECIMAL(12,2) DEFAULT 0,
  ADD INDEX IF NOT EXISTS `idx_crop_id` (`crop_id`),
  ADD INDEX IF NOT EXISTS `idx_livestock_id` (`livestock_id`),
  ADD INDEX IF NOT EXISTS `idx_payment_status` (`payment_status`),
  ADD CONSTRAINT IF NOT EXISTS `fk_sales_crop` FOREIGN KEY (`crop_id`) REFERENCES `crops`(`id`) ON DELETE SET NULL,
  ADD CONSTRAINT IF NOT EXISTS `fk_sales_livestock` FOREIGN KEY (`livestock_id`) REFERENCES `livestock`(`id`) ON DELETE SET NULL;

-- Add new columns to crops table
ALTER TABLE `crops` 
  ADD COLUMN IF NOT EXISTS `image_path` VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS `total_cost` DECIMAL(12,2) DEFAULT 0;

-- Add new columns to livestock table
ALTER TABLE `livestock` 
  ADD COLUMN IF NOT EXISTS `image_path` VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS `total_cost` DECIMAL(12,2) DEFAULT 0;

-- Default Login Credentials:
-- Admin: admin@agritrack.local / admin123
-- Farmer: farmer@agritrack.local / farmer123

