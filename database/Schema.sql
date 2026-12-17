-- =====================================================================
-- SCENTORY ESSENCE — ONE-PASTE DATABASE SETUP / UPGRADE
-- Exactly two login roles: admin (Admin/Owner) and reseller.
--
-- HOW TO USE:
-- 1. Open phpMyAdmin (server SQL tab or any database SQL tab).
-- 2. Paste this ENTIRE file, then click Go once. It creates/selects scentory_essence1.
-- 3. This script does not DROP tables or erase existing product/transaction data.
--    It creates any missing Scentory tables, adds reseller tables, archives and
--    removes legacy non-admin/non-reseller login accounts, and restricts role ENUM.
-- 4. It is designed for MySQL 8.0 / Laragon.
--
-- If a same-named table already exists with a different structure, CREATE TABLE
-- IF NOT EXISTS will preserve it. The script updates users.role and is_active,
-- but cannot safely guess every custom column change in a heavily modified DB.
-- Take a database backup before running on a database containing important data.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `scentory_essence1` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `scentory_essence1`;
SET NAMES utf8mb4;

-- Table: assets
CREATE TABLE IF NOT EXISTS `assets` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `qty` int NOT NULL DEFAULT '1',
  `location` varchar(100) DEFAULT 'Laboratorium',
  `condition_status` varchar(50) NOT NULL DEFAULT 'Baik',
  `notes` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: audit_logs
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `action` varchar(100) NOT NULL,
  `detail` text,
  `user_email` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=41 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: customer
CREATE TABLE IF NOT EXISTS `customer` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama_customer` varchar(200) COLLATE utf8mb4_general_ci NOT NULL,
  `alamat` text COLLATE utf8mb4_general_ci,
  `telepon` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Table: formulas
CREATE TABLE IF NOT EXISTS `formulas` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `notes` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: kategori_barang
CREATE TABLE IF NOT EXISTS `kategori_barang` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama_kategori` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `deskripsi` text COLLATE utf8mb4_general_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Table: materials
CREATE TABLE IF NOT EXISTS `materials` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `category` enum('Bibit','Solvent','Fixative','Botol','Label','Packaging') NOT NULL DEFAULT 'Bibit',
  `unit` enum('ml','gram','pcs') NOT NULL DEFAULT 'ml',
  `stock` decimal(12,2) NOT NULL DEFAULT '0.00',
  `min_stock` decimal(12,2) NOT NULL DEFAULT '0.00',
  `harga_beli` decimal(12,2) DEFAULT '0.00',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=27 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: pengaturan
CREATE TABLE IF NOT EXISTS `pengaturan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `kunci` varchar(100) NOT NULL,
  `nilai` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kunci` (`kunci`)
) ENGINE=InnoDB AUTO_INCREMENT=29 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: sales_orders
CREATE TABLE IF NOT EXISTS `sales_orders` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_no` varchar(50) NOT NULL,
  `channel` varchar(50) NOT NULL DEFAULT 'Offline Store',
  `status` enum('paid','pending','cancelled') NOT NULL DEFAULT 'paid',
  `customer` varchar(200) DEFAULT 'Pelanggan Umum',
  `total_harga` decimal(12,2) NOT NULL DEFAULT '0.00',
  `catatan` text,
  `user_id` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_no` (`order_no`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: users
CREATE TABLE IF NOT EXISTS `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `nama_lengkap` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `role` enum('admin','reseller') COLLATE utf8mb4_general_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Table: vendor
CREATE TABLE IF NOT EXISTS `vendor` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nama_vendor` varchar(200) COLLATE utf8mb4_general_ci NOT NULL,
  `alamat` text COLLATE utf8mb4_general_ci,
  `telepon` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Table: stock_movements
CREATE TABLE IF NOT EXISTS `stock_movements` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `entity_type` ENUM('material','bulk','product','reseller_consignment') NOT NULL,
  `entity_id` INT NOT NULL,
  `quantity_delta` DECIMAL(12,2) NOT NULL,
  `unit` VARCHAR(20) NOT NULL,
  `source_type` VARCHAR(50) NOT NULL,
  `source_id` BIGINT UNSIGNED NULL,
  `user_id` INT NULL,
  `note` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_stock_movements_entity` (`entity_type`, `entity_id`, `created_at`),
  KEY `idx_stock_movements_source` (`source_type`, `source_id`),
  KEY `idx_stock_movements_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: barang
CREATE TABLE IF NOT EXISTS `barang` (
  `id` int NOT NULL AUTO_INCREMENT,
  `kode_barang` varchar(20) COLLATE utf8mb4_general_ci NOT NULL,
  `nama_barang` varchar(200) COLLATE utf8mb4_general_ci NOT NULL,
  `kategori_id` int DEFAULT NULL,
  `satuan` varchar(20) COLLATE utf8mb4_general_ci NOT NULL,
  `harga_beli` decimal(10,2) NOT NULL,
  `harga_jual` decimal(10,2) NOT NULL,
  `diskon` decimal(10,2) DEFAULT '0.00',
  `stok` int DEFAULT '0',
  `stok_minimum` int DEFAULT '0',
  `tanggal_expired` date DEFAULT NULL,
  `deskripsi` text COLLATE utf8mb4_general_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `kode_barang` (`kode_barang`),
  KEY `kategori_id` (`kategori_id`),
  CONSTRAINT `barang_ibfk_1` FOREIGN KEY (`kategori_id`) REFERENCES `kategori_barang` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Table: bulk_liquids
CREATE TABLE IF NOT EXISTS `bulk_liquids` (
  `formula_id` int NOT NULL,
  `volume_ml` decimal(12,2) NOT NULL DEFAULT '0.00',
  `min_ml` decimal(12,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`formula_id`),
  CONSTRAINT `bulk_liquids_ibfk_1` FOREIGN KEY (`formula_id`) REFERENCES `formulas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: bulk_productions
CREATE TABLE IF NOT EXISTS `bulk_productions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `formula_id` int NOT NULL,
  `volume_ml` decimal(12,2) NOT NULL,
  `user_id` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `formula_id` (`formula_id`),
  CONSTRAINT `bulk_productions_ibfk_1` FOREIGN KEY (`formula_id`) REFERENCES `formulas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: formula_items
CREATE TABLE IF NOT EXISTS `formula_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `formula_id` int NOT NULL,
  `material_id` int NOT NULL,
  `qty_per_100ml` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `formula_id` (`formula_id`),
  KEY `material_id` (`material_id`),
  CONSTRAINT `formula_items_ibfk_1` FOREIGN KEY (`formula_id`) REFERENCES `formulas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `formula_items_ibfk_2` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: pembelian
CREATE TABLE IF NOT EXISTS `pembelian` (
  `id` int NOT NULL AUTO_INCREMENT,
  `no_faktur` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `vendor_id` int DEFAULT NULL,
  `user_id` int DEFAULT NULL,
  `total_harga` decimal(12,2) NOT NULL,
  `tanggal_pembelian` date NOT NULL,
  `status` enum('pending','completed') COLLATE utf8mb4_general_ci DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `no_faktur` (`no_faktur`),
  KEY `vendor_id` (`vendor_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `pembelian_ibfk_1` FOREIGN KEY (`vendor_id`) REFERENCES `vendor` (`id`) ON DELETE SET NULL,
  CONSTRAINT `pembelian_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Table: penjualan
CREATE TABLE IF NOT EXISTS `penjualan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `no_transaksi` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  `user_id` int DEFAULT NULL,
  `customer_id` int DEFAULT NULL,
  `diskon` decimal(12,2) NOT NULL,
  `ppn` decimal(12,2) NOT NULL,
  `total_harga` decimal(12,2) NOT NULL,
  `total_bayar` decimal(12,2) NOT NULL,
  `kembalian` decimal(12,2) NOT NULL,
  `note` text COLLATE utf8mb4_general_ci,
  `tanggal_penjualan` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `no_transaksi` (`no_transaksi`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `penjualan_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Table: products
CREATE TABLE IF NOT EXISTS `products` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `formula_id` int NOT NULL,
  `bottle_material_id` int DEFAULT NULL,
  `size_ml` decimal(10,2) NOT NULL DEFAULT '50.00',
  `stock` int NOT NULL DEFAULT '0',
  `min_stock` int NOT NULL DEFAULT '0',
  `harga_jual` decimal(12,2) NOT NULL DEFAULT '0.00',
  `deskripsi` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `formula_id` (`formula_id`),
  KEY `bottle_material_id` (`bottle_material_id`),
  CONSTRAINT `products_ibfk_1` FOREIGN KEY (`formula_id`) REFERENCES `formulas` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `products_ibfk_2` FOREIGN KEY (`bottle_material_id`) REFERENCES `materials` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: purchases
CREATE TABLE IF NOT EXISTS `purchases` (
  `id` int NOT NULL AUTO_INCREMENT,
  `material_id` int NOT NULL,
  `qty` decimal(12,2) NOT NULL,
  `harga_satuan` decimal(12,2) DEFAULT '0.00',
  `total_harga` decimal(12,2) DEFAULT '0.00',
  `supplier` varchar(200) DEFAULT NULL,
  `user_id` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `material_id` (`material_id`),
  CONSTRAINT `purchases_ibfk_1` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: resellers
CREATE TABLE IF NOT EXISTS `resellers` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NULL UNIQUE,
  `kode_reseller` VARCHAR(30) NOT NULL UNIQUE,
  `nama_reseller` VARCHAR(150) NOT NULL,
  `telepon` VARCHAR(30) NULL,
  `email` VARCHAR(100) NULL,
  `alamat` TEXT NULL,
  `wilayah` VARCHAR(100) NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `catatan` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_reseller_status` (`status`),
  CONSTRAINT `fk_resellers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: detail_pembelian
CREATE TABLE IF NOT EXISTS `detail_pembelian` (
  `id` int NOT NULL AUTO_INCREMENT,
  `pembelian_id` int DEFAULT NULL,
  `barang_id` int DEFAULT NULL,
  `jumlah` int NOT NULL,
  `harga_satuan` decimal(10,2) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `pembelian_id` (`pembelian_id`),
  KEY `barang_id` (`barang_id`),
  CONSTRAINT `detail_pembelian_ibfk_1` FOREIGN KEY (`pembelian_id`) REFERENCES `pembelian` (`id`) ON DELETE CASCADE,
  CONSTRAINT `detail_pembelian_ibfk_2` FOREIGN KEY (`barang_id`) REFERENCES `barang` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Table: detail_penjualan
CREATE TABLE IF NOT EXISTS `detail_penjualan` (
  `id` int NOT NULL AUTO_INCREMENT,
  `penjualan_id` int DEFAULT NULL,
  `barang_id` int DEFAULT NULL,
  `jumlah` int NOT NULL,
  `harga_satuan` decimal(10,2) NOT NULL,
  `diskon` decimal(10,2) DEFAULT '0.00',
  `subtotal` decimal(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `penjualan_id` (`penjualan_id`),
  KEY `barang_id` (`barang_id`),
  CONSTRAINT `detail_penjualan_ibfk_1` FOREIGN KEY (`penjualan_id`) REFERENCES `penjualan` (`id`) ON DELETE CASCADE,
  CONSTRAINT `detail_penjualan_ibfk_2` FOREIGN KEY (`barang_id`) REFERENCES `barang` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Table: repacks
CREATE TABLE IF NOT EXISTS `repacks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `product_id` int NOT NULL,
  `qty` int NOT NULL,
  `bulk_used_ml` decimal(12,2) NOT NULL,
  `user_id` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `repacks_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: sales_items
CREATE TABLE IF NOT EXISTS `sales_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_id` int NOT NULL,
  `product_id` int NOT NULL,
  `qty` int NOT NULL,
  `harga_satuan` decimal(12,2) NOT NULL DEFAULT '0.00',
  `subtotal` decimal(12,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `sales_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `sales_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sales_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: reseller_products
CREATE TABLE IF NOT EXISTS `reseller_products` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reseller_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `harga_dasar` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `harga_jual` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_reseller_product` (`reseller_id`, `product_id`),
  INDEX `idx_rp_reseller` (`reseller_id`),
  INDEX `idx_rp_product` (`product_id`),
  CONSTRAINT `fk_rp_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: reseller_stocks
CREATE TABLE IF NOT EXISTS `reseller_stocks` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reseller_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `stock_allocated` INT NOT NULL DEFAULT 0,
  `stock_consignment` INT NOT NULL DEFAULT 0,
  `stock_sold` INT NOT NULL DEFAULT 0,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_reseller_stock` (`reseller_id`, `product_id`),
  INDEX `idx_rs_reseller` (`reseller_id`),
  INDEX `idx_rs_product` (`product_id`),
  CONSTRAINT `fk_rs_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rs_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: reseller_price_proposals
CREATE TABLE IF NOT EXISTS `reseller_price_proposals` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `reseller_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `harga_lama` DECIMAL(12,2) NOT NULL,
  `harga_diajukan` DECIMAL(12,2) NOT NULL,
  `alasan` TEXT NULL,
  `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `owner_notes` TEXT NULL,
  `approved_by` INT NULL,
  `approved_at` DATETIME NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_rpp_reseller` (`reseller_id`),
  INDEX `idx_rpp_status` (`status`),
  CONSTRAINT `fk_rpp_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rpp_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rpp_user` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: reseller_purchase_orders
CREATE TABLE IF NOT EXISTS `reseller_purchase_orders` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `po_no` VARCHAR(50) NOT NULL UNIQUE,
  `reseller_id` INT NOT NULL,
  `status` ENUM('DRAFT','SUBMITTED','APPROVED','REJECTED','PREPARING','SHIPPED','RECEIVED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
  `total_items` INT NOT NULL DEFAULT 0,
  `total_estimated_value` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `catatan` TEXT NULL,
  `approved_by` INT NULL,
  `approved_at` DATETIME NULL,
  `shipped_at` DATETIME NULL,
  `received_at` DATETIME NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_rpo_reseller` (`reseller_id`),
  INDEX `idx_rpo_status` (`status`),
  CONSTRAINT `fk_rpo_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rpo_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: reseller_sales
CREATE TABLE IF NOT EXISTS `reseller_sales` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `sale_no` VARCHAR(50) NOT NULL UNIQUE,
  `reseller_id` INT NOT NULL,
  `customer_name` VARCHAR(150) NULL DEFAULT 'Pelanggan Reseller',
  `total_omset` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_owner_share` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_reseller_share` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('completed','cancelled','returned') NOT NULL DEFAULT 'completed',
  `catatan` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_rsale_reseller` (`reseller_id`),
  INDEX `idx_rsale_status` (`status`),
  CONSTRAINT `fk_rsale_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: reseller_payments
CREATE TABLE IF NOT EXISTS `reseller_payments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `payment_no` VARCHAR(50) NOT NULL UNIQUE,
  `reseller_id` INT NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` VARCHAR(50) NOT NULL DEFAULT 'Transfer Bank',
  `reference_no` VARCHAR(100) NULL,
  `catatan` TEXT NULL,
  `payment_date` DATE NOT NULL,
  `status` ENUM('ACTIVE','VOID') NOT NULL DEFAULT 'ACTIVE',
  `void_reason` TEXT NULL,
  `voided_by` INT NULL,
  `voided_at` DATETIME NULL,
  `created_by` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_rpay_reseller` (`reseller_id`),
  INDEX `idx_rpay_status` (`status`),
  CONSTRAINT `fk_rpay_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rpay_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rpay_voided_by` FOREIGN KEY (`voided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: reseller_po_items
CREATE TABLE IF NOT EXISTS `reseller_po_items` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `po_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `qty_requested` INT NOT NULL,
  `qty_approved` INT NOT NULL DEFAULT 0,
  `harga_dasar_snapshot` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  INDEX `idx_rpoi_po` (`po_id`),
  INDEX `idx_rpoi_product` (`product_id`),
  CONSTRAINT `fk_rpoi_po` FOREIGN KEY (`po_id`) REFERENCES `reseller_purchase_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rpoi_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: reseller_sale_items
CREATE TABLE IF NOT EXISTS `reseller_sale_items` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `sale_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `qty` INT NOT NULL,
  `harga_dasar_snapshot` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `harga_jual_snapshot` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `subtotal_omset` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `subtotal_owner_share` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `subtotal_reseller_share` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  INDEX `idx_rsi_sale` (`sale_id`),
  INDEX `idx_rsi_product` (`product_id`),
  CONSTRAINT `fk_rsi_sale` FOREIGN KEY (`sale_id`) REFERENCES `reseller_sales` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rsi_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: reseller_invoices
CREATE TABLE IF NOT EXISTS `reseller_invoices` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `invoice_no` VARCHAR(50) NOT NULL UNIQUE,
  `reseller_id` INT NOT NULL,
  `sale_id` INT NOT NULL UNIQUE,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('UNPAID','PARTIALLY_PAID','PAID','CANCELLED') NOT NULL DEFAULT 'UNPAID',
  `due_date` DATE NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_rinv_reseller` (`reseller_id`),
  INDEX `idx_rinv_status` (`status`),
  CONSTRAINT `fk_rinv_reseller` FOREIGN KEY (`reseller_id`) REFERENCES `resellers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rinv_sale` FOREIGN KEY (`sale_id`) REFERENCES `reseller_sales` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: reseller_payment_allocations
CREATE TABLE IF NOT EXISTS `reseller_payment_allocations` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `payment_id` INT NOT NULL,
  `invoice_id` INT NOT NULL,
  `allocated_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_rpa_payment` (`payment_id`),
  INDEX `idx_rpa_invoice` (`invoice_id`),
  CONSTRAINT `fk_rpa_payment` FOREIGN KEY (`payment_id`) REFERENCES `reseller_payments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rpa_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `reseller_invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Archive old account metadata (password hashes are deliberately not copied).
CREATE TABLE IF NOT EXISTS `legacy_user_role_archive` (
  `original_user_id` INT NOT NULL,
  `username` VARCHAR(50) NOT NULL,
  `nama_lengkap` VARCHAR(100) NOT NULL,
  `email` VARCHAR(100) NULL,
  `former_role` VARCHAR(30) NOT NULL,
  `archived_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`original_user_id`),
  KEY `idx_legacy_user_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ensure users.is_active exists on legacy installations.
SET @scentory_has_is_active := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'is_active'
);
SET @scentory_ddl := IF(
  @scentory_has_is_active = 0,
  'ALTER TABLE `users` ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `role`',
  'SELECT ''Kolom is_active sudah tersedia'' AS migration_info'
);
PREPARE scentory_stmt FROM @scentory_ddl;
EXECUTE scentory_stmt;
DEALLOCATE PREPARE scentory_stmt;

-- Ensure reseller_payments void columns exist on existing installations.
SET @scentory_has_rpay_status := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'reseller_payments'
    AND COLUMN_NAME = 'status'
);
SET @scentory_ddl_rpay := IF(
  @scentory_has_rpay_status = 0,
  'ALTER TABLE `reseller_payments` ADD COLUMN `status` ENUM(''ACTIVE'',''VOID'') NOT NULL DEFAULT ''ACTIVE'' AFTER `payment_date`, ADD COLUMN `void_reason` TEXT NULL AFTER `status`, ADD COLUMN `voided_by` INT NULL AFTER `void_reason`, ADD COLUMN `voided_at` DATETIME NULL AFTER `voided_by`, ADD INDEX `idx_rpay_status` (`status`), ADD CONSTRAINT `fk_rpay_voided_by` FOREIGN KEY (`voided_by`) REFERENCES `users` (`id`) ON DELETE SET NULL',
  'SELECT ''Kolom void reseller_payments sudah tersedia'' AS migration_info'
);
PREPARE scentory_stmt_rpay FROM @scentory_ddl_rpay;
EXECUTE scentory_stmt_rpay;
DEALLOCATE PREPARE scentory_stmt_rpay;

-- Record all legacy/unsupported roles for audit, then remove those login accounts.
INSERT IGNORE INTO `legacy_user_role_archive`
  (`original_user_id`, `username`, `nama_lengkap`, `email`, `former_role`)
SELECT `id`, `username`, `nama_lengkap`, `email`, `role`
FROM `users`
WHERE `role` NOT IN ('admin', 'reseller');

-- Preserve transaction history while removing references to deleted legacy accounts.
UPDATE `purchases` p
JOIN `users` u ON u.`id` = p.`user_id`
SET p.`user_id` = NULL
WHERE u.`role` NOT IN ('admin', 'reseller');

UPDATE `sales_orders` s
JOIN `users` u ON u.`id` = s.`user_id`
SET s.`user_id` = NULL
WHERE u.`role` NOT IN ('admin', 'reseller');

UPDATE `stock_movements` sm
JOIN `users` u ON u.`id` = sm.`user_id`
SET sm.`user_id` = NULL
WHERE u.`role` NOT IN ('admin', 'reseller');

-- Related tables with ON DELETE SET NULL handle their user links automatically.
DELETE FROM `users`
WHERE `role` NOT IN ('admin', 'reseller');

-- Database-level enforcement: only these two roles can exist.
ALTER TABLE `users`
  MODIFY COLUMN `role` ENUM('admin','reseller') NOT NULL;

-- Seed an initial Owner login only when no active Admin/Owner account exists.
-- Username: scentory_owner_init | Password: Owner@12345
-- Change this password immediately after the first successful login.
INSERT INTO `users`
  (`username`, `password`, `nama_lengkap`, `email`, `role`, `is_active`)
SELECT
  'scentory_owner_init',
  '$2y$12$IFa72kSQeVmMktK2PylinOwejaWqs8oHCmEj0ZWH1nRhNeb4ETH.6',
  'Admin / Owner',
  'owner@scentory.local',
  'admin',
  1
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM `users` WHERE `role` = 'admin' AND `is_active` = 1
)
AND NOT EXISTS (
  SELECT 1 FROM `users` WHERE `username` = 'scentory_owner_init'
);

-- Initialize opening balances once. Existing ledger entries are not duplicated.
INSERT INTO `stock_movements`
  (`entity_type`, `entity_id`, `quantity_delta`, `unit`, `source_type`, `source_id`, `note`)
SELECT 'material', m.`id`, m.`stock`, m.`unit`, 'migration_opening_balance', m.`id`, 'Saldo awal saat aktivasi ledger'
FROM `materials` m
WHERE m.`stock` <> 0
  AND NOT EXISTS (
    SELECT 1 FROM `stock_movements` sm
    WHERE sm.`entity_type` = 'material'
      AND sm.`entity_id` = m.`id`
      AND sm.`source_type` = 'migration_opening_balance'
      AND sm.`source_id` = m.`id`
  );

INSERT INTO `stock_movements`
  (`entity_type`, `entity_id`, `quantity_delta`, `unit`, `source_type`, `source_id`, `note`)
SELECT 'bulk', b.`formula_id`, b.`volume_ml`, 'ml', 'migration_opening_balance', b.`formula_id`, 'Saldo awal saat aktivasi ledger'
FROM `bulk_liquids` b
WHERE b.`volume_ml` <> 0
  AND NOT EXISTS (
    SELECT 1 FROM `stock_movements` sm
    WHERE sm.`entity_type` = 'bulk'
      AND sm.`entity_id` = b.`formula_id`
      AND sm.`source_type` = 'migration_opening_balance'
      AND sm.`source_id` = b.`formula_id`
  );

INSERT INTO `stock_movements`
  (`entity_type`, `entity_id`, `quantity_delta`, `unit`, `source_type`, `source_id`, `note`)
SELECT 'product', p.`id`, p.`stock`, 'pcs', 'migration_opening_balance', p.`id`, 'Saldo awal saat aktivasi ledger'
FROM `products` p
WHERE p.`stock` <> 0
  AND NOT EXISTS (
    SELECT 1 FROM `stock_movements` sm
    WHERE sm.`entity_type` = 'product'
      AND sm.`entity_id` = p.`id`
      AND sm.`source_type` = 'migration_opening_balance'
      AND sm.`source_id` = p.`id`
  );

-- Verification: role list must contain only admin and reseller.
SELECT DATABASE() AS database_target;
SELECT `role`, COUNT(*) AS jumlah_akun
FROM `users`
GROUP BY `role`
ORDER BY `role`;

SELECT `COLUMN_TYPE` AS role_definition
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'users'
  AND COLUMN_NAME = 'role';
