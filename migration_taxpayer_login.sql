-- Run this ONCE in phpMyAdmin's SQL tab on the tax_management_system database.
-- Adds password-based login support to the existing `taxpayers` table.

ALTER TABLE taxpayers ADD COLUMN password_hash VARCHAR(255) DEFAULT NULL AFTER email;
ALTER TABLE taxpayers ADD COLUMN last_login_at TIMESTAMP NULL AFTER verified_at;
ALTER TABLE taxpayers ADD COLUMN last_login_ip VARCHAR(45) DEFAULT NULL AFTER last_login_at;

-- If you get "Duplicate column name" errors, that part already ran — ignore and continue.
