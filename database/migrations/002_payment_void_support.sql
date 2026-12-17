-- =====================================================================
-- Migration 002: Support Void Pembayaran Konsinyasi Reseller
-- Menambahkan kolom status (ACTIVE/VOID) serta metadata audit void pada
-- tabel reseller_payments tanpa menghapus riwayat pembayaran lama.
-- Dampak terhadap data lama: seluruh baris pembayaran lama otomatis berstatus 'ACTIVE'.
-- =====================================================================

SET @has_status := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'reseller_payments'
      AND COLUMN_NAME = 'status'
);
SET @sql_status := IF(
    @has_status = 0,
    'ALTER TABLE `reseller_payments` ADD COLUMN `status` ENUM(''ACTIVE'',''VOID'') NOT NULL DEFAULT ''ACTIVE'' AFTER `payment_date`',
    'SELECT ''Column reseller_payments.status already exists'' AS info'
);
PREPARE stmt_status FROM @sql_status;
EXECUTE stmt_status;
DEALLOCATE PREPARE stmt_status;

SET @has_void_reason := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'reseller_payments'
      AND COLUMN_NAME = 'void_reason'
);
SET @sql_void_reason := IF(
    @has_void_reason = 0,
    'ALTER TABLE `reseller_payments` ADD COLUMN `void_reason` TEXT NULL AFTER `status`',
    'SELECT ''Column reseller_payments.void_reason already exists'' AS info'
);
PREPARE stmt_void_reason FROM @sql_void_reason;
EXECUTE stmt_void_reason;
DEALLOCATE PREPARE stmt_void_reason;

SET @has_voided_by := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'reseller_payments'
      AND COLUMN_NAME = 'voided_by'
);
SET @sql_voided_by := IF(
    @has_voided_by = 0,
    'ALTER TABLE `reseller_payments` ADD COLUMN `voided_by` INT NULL AFTER `void_reason`',
    'SELECT ''Column reseller_payments.voided_by already exists'' AS info'
);
PREPARE stmt_voided_by FROM @sql_voided_by;
EXECUTE stmt_voided_by;
DEALLOCATE PREPARE stmt_voided_by;

SET @has_voided_at := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'reseller_payments'
      AND COLUMN_NAME = 'voided_at'
);
SET @sql_voided_at := IF(
    @has_voided_at = 0,
    'ALTER TABLE `reseller_payments` ADD COLUMN `voided_at` DATETIME NULL AFTER `voided_by`',
    'SELECT ''Column reseller_payments.voided_at already exists'' AS info'
);
PREPARE stmt_voided_at FROM @sql_voided_at;
EXECUTE stmt_voided_at;
DEALLOCATE PREPARE stmt_voided_at;

SET @has_idx_status := (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'reseller_payments'
      AND INDEX_NAME = 'idx_rpay_status'
);
SET @sql_idx_status := IF(
    @has_idx_status = 0,
    'ALTER TABLE `reseller_payments` ADD INDEX `idx_rpay_status` (`status`)',
    'SELECT ''Index idx_rpay_status already exists'' AS info'
);
PREPARE stmt_idx_status FROM @sql_idx_status;
EXECUTE stmt_idx_status;
DEALLOCATE PREPARE stmt_idx_status;

SET @has_fk_voided := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
      AND TABLE_NAME = 'reseller_payments'
      AND CONSTRAINT_NAME = 'fk_rpay_voided_by'
);
SET @sql_fk_voided := IF(
    @has_fk_voided = 0,
    'ALTER TABLE `reseller_payments` ADD CONSTRAINT `fk_rpay_voided_by` FOREIGN KEY (`voided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL',
    'SELECT ''Constraint fk_rpay_voided_by already exists'' AS info'
);
PREPARE stmt_fk_voided FROM @sql_fk_voided;
EXECUTE stmt_fk_voided;
DEALLOCATE PREPARE stmt_fk_voided;
