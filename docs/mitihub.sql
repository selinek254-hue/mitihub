-- MitiHub MySQL schema and optional seed
-- Compatible with MySQL 5.7+ / 8.0
-- This file creates the database, tables, foreign keys, and can optionally seed defaults.

-- 1) Create database (adjust name if needed)
CREATE DATABASE IF NOT EXISTS `mitihub` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `mitihub`;

-- 2) Tables

-- users table with roles
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `email` VARCHAR(191) NULL UNIQUE,
  `phone` VARCHAR(32) NULL,
  `password_hash` VARCHAR(255) NULL,
  `role` ENUM('admin','sponsor','school') NOT NULL,
  `name` VARCHAR(191) NOT NULL,
  `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `locale` VARCHAR(8) NOT NULL DEFAULT 'sw',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- OTPs for login/verification
CREATE TABLE IF NOT EXISTS `otps` (
  `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `channel` ENUM('sms','email') NOT NULL,
  `code` VARCHAR(10) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_otps_user_id` (`user_id`),
  CONSTRAINT `fk_otps_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- refresh tokens
CREATE TABLE IF NOT EXISTS `refresh_tokens` (
  `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `token` VARCHAR(255) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `revoked` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_refresh_user_id` (`user_id`),
  UNIQUE KEY `token_unique` (`token`),
  CONSTRAINT `fk_refresh_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- species catalog
CREATE TABLE IF NOT EXISTS `species` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `common_name` VARCHAR(191) NOT NULL,
  `scientific_name` VARCHAR(191) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- adoptions linking sponsor->school/species
CREATE TABLE IF NOT EXISTS `adoptions` (
  `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
  `sponsor_id` INT NOT NULL,
  `school_id` INT NULL,
  `species_id` INT NULL,
  `adopted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `trees_count` INT NOT NULL DEFAULT 1,
  CONSTRAINT `fk_adopt_sponsor` FOREIGN KEY (`sponsor_id`) REFERENCES `users`(`id`),
  CONSTRAINT `fk_adopt_school` FOREIGN KEY (`school_id`) REFERENCES `users`(`id`),
  CONSTRAINT `fk_adopt_species` FOREIGN KEY (`species_id`) REFERENCES `species`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- monitoring logs submitted by schools
CREATE TABLE IF NOT EXISTS `monitoring_logs` (
  `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
  `school_id` INT NOT NULL,
  `adoption_id` BIGINT NULL,
  `height_cm` DECIMAL(8,2) NULL,
  `health` VARCHAR(64) NULL,
  `notes` TEXT NULL,
  `logged_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `offline_guid` VARCHAR(64) NULL,
  CONSTRAINT `fk_log_school` FOREIGN KEY (`school_id`) REFERENCES `users`(`id`),
  CONSTRAINT `fk_log_adoption` FOREIGN KEY (`adoption_id`) REFERENCES `adoptions`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- announcements authored by users (typically admins)
CREATE TABLE IF NOT EXISTS `announcements` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(191) NOT NULL,
  `body` TEXT NOT NULL,
  `created_by` INT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_ann_user` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- badges catalog
CREATE TABLE IF NOT EXISTS `badges` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(64) NOT NULL UNIQUE,
  `name` VARCHAR(191) NOT NULL,
  `description` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- awarded badges (junction)
CREATE TABLE IF NOT EXISTS `user_badges` (
  `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `badge_id` INT NOT NULL,
  `awarded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `user_badge_unique` (`user_id`, `badge_id`),
  CONSTRAINT `fk_user_badge_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_user_badge_badge` FOREIGN KEY (`badge_id`) REFERENCES `badges`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3) Optional seed data (idempotent)

-- Seed default species if missing
INSERT INTO `species` (`common_name`, `scientific_name`)
SELECT 'Moringa', 'Moringa oleifera' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `species` WHERE `common_name` = 'Moringa');

INSERT INTO `species` (`common_name`, `scientific_name`)
SELECT 'Grevillea', 'Grevillea robusta' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `species` WHERE `common_name` = 'Grevillea');

INSERT INTO `species` (`common_name`, `scientific_name`)
SELECT 'Avocado', 'Persea americana' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `species` WHERE `common_name` = 'Avocado');

INSERT INTO `species` (`common_name`, `scientific_name`)
SELECT 'Mango', 'Mangifera indica' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `species` WHERE `common_name` = 'Mango');

-- OPTIONAL: Seed a default admin if none exists (password hash required)
-- To generate a bcrypt hash, run in PHP: password_hash('ChangeMe123!', PASSWORD_DEFAULT)
-- Then replace <BCRYPT_HASH> below and uncomment the statement.
-- INSERT INTO `users` (`email`, `phone`, `password_hash`, `role`, `name`, `status`, `locale`)
-- SELECT 'admin@mitihub.local', NULL, '<BCRYPT_HASH>', 'admin', 'Super Admin', 'approved', 'sw' FROM DUAL
-- WHERE NOT EXISTS (SELECT 1 FROM `users` WHERE `role` = 'admin');

-- End of schema
