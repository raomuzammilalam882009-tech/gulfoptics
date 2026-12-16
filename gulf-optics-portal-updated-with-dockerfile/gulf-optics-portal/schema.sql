-- Gulf Optics — Order & Billing Portal
-- Import this file in phpMyAdmin (XAMPP) before using the app.
-- Safe to re-import on an existing install: every statement is guarded
-- with IF NOT EXISTS / conditional column adds, so no data is lost.

CREATE DATABASE IF NOT EXISTS gulf_optics CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gulf_optics;

-- ============================================================
-- Orders (core transaction table)
-- ============================================================
CREATE TABLE IF NOT EXISTS orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_number VARCHAR(50) NOT NULL UNIQUE,
  customer_name VARCHAR(150) NOT NULL,
  contact_number VARCHAR(30) NULL,
  email VARCHAR(150) NULL,
  order_date DATE NOT NULL,
  delivery_date DATE NOT NULL,
  brand VARCHAR(100) NULL,
  frame_type VARCHAR(50) NOT NULL,
  frame_model VARCHAR(100) NOT NULL,
  lens_type VARCHAR(50) NOT NULL,
  lens_colour VARCHAR(50) NOT NULL,
  size VARCHAR(50) NULL,
  material VARCHAR(50) NULL,
  product_quality VARCHAR(50) NULL,
  accessories VARCHAR(255) NULL,
  case_details VARCHAR(255) NULL,
  r_sph VARCHAR(10) NULL,
  r_cyl VARCHAR(10) NULL,
  r_axis VARCHAR(10) NULL,
  l_sph VARCHAR(10) NULL,
  l_cyl VARCHAR(10) NULL,
  l_axis VARCHAR(10) NULL,
  cost_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  selling_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  case_cost_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  case_selling_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  status ENUM('Pending','Delivered') NOT NULL DEFAULT 'Pending',
  is_returned TINYINT(1) NOT NULL DEFAULT 0,
  return_date DATE NULL,
  public_token VARCHAR(64) NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_status (status),
  INDEX idx_order_date (order_date),
  INDEX idx_returned (is_returned),
  INDEX idx_contact (contact_number),
  INDEX idx_customer (customer_name)
) ENGINE=InnoDB;

-- Adds the new columns above onto an existing orders table without
-- touching current rows (MySQL 8.0.29+ / MariaDB 10.5+ support IF NOT EXISTS here;
-- on older servers just skip any line that errors, it means the column already exists).
ALTER TABLE orders ADD COLUMN IF NOT EXISTS brand VARCHAR(100) NULL AFTER delivery_date;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS size VARCHAR(50) NULL AFTER lens_colour;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS material VARCHAR(50) NULL AFTER size;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS product_quality VARCHAR(50) NULL AFTER material;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS accessories VARCHAR(255) NULL AFTER product_quality;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS case_details VARCHAR(255) NULL AFTER accessories;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS case_cost_price DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER selling_price;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS case_selling_price DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER case_cost_price;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS public_token VARCHAR(64) NULL AFTER return_date;
ALTER TABLE orders ADD INDEX IF NOT EXISTS idx_contact (contact_number);
ALTER TABLE orders ADD INDEX IF NOT EXISTS idx_customer (customer_name);
ALTER TABLE orders ADD UNIQUE INDEX IF NOT EXISTS uniq_public_token (public_token);

-- ============================================================
-- List items — permanent, editable master data for every dropdown:
-- Brands, Lens Types, Frame Types, Colors, Sizes, Materials,
-- Accessories, Product Quality. One shared table, told apart by
-- `category`, so Settings can manage them all the same way.
-- ============================================================
CREATE TABLE IF NOT EXISTS list_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category ENUM('brand','frame_type','lens_type','color','size','material','accessory','quality') NOT NULL,
  name VARCHAR(100) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_cat_name (category, name),
  INDEX idx_category (category, is_active)
) ENGINE=InnoDB;

-- Starter values so dropdowns aren't empty on first run.
INSERT IGNORE INTO list_items (category, name, sort_order) VALUES
  ('frame_type','Full rim',1),('frame_type','Half rim',2),('frame_type','Rimless',3),
  ('frame_type','Sunglasses',4),('frame_type','Sports frame',5),('frame_type','Kids frame',6),
  ('lens_type','Single vision',1),('lens_type','Bifocal',2),('lens_type','Progressive',3),
  ('lens_type','Anti-glare',4),('lens_type','Blue-cut',5),('lens_type','Photochromic',6),
  ('color','Clear',1),('color','Grey',2),('color','Brown',3),('color','Black',4),('color','Blue',5),
  ('brand','Ray-Ban',1),('brand','Oakley',2),('brand','Gucci',3),('brand','Local',4),
  ('size','Small',1),('size','Medium',2),('size','Large',3),
  ('material','Metal',1),('material','Acetate',2),('material','TR90',3),('material','Titanium',4),
  ('accessory','Case',1),('accessory','Cleaning cloth',2),('accessory','Spray',3),('accessory','Screwdriver kit',4),
  ('quality','Premium',1),('quality','Standard',2),('quality','Economy',3);

-- ============================================================
-- Update — Precision Eye Test card fields, advance payments,
-- multi-frame orders, and app password stored in DB.
-- ============================================================
ALTER TABLE orders MODIFY COLUMN frame_model VARCHAR(100) NULL;
ALTER TABLE orders MODIFY COLUMN lens_colour VARCHAR(50) NULL;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS advance_amount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER selling_price;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS group_id VARCHAR(64) NULL AFTER order_number;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS group_count INT NOT NULL DEFAULT 1 AFTER group_id;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS r_dist_sph VARCHAR(10) NULL AFTER r_axis;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS r_dist_cyl VARCHAR(10) NULL AFTER r_dist_sph;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS r_dist_axis VARCHAR(10) NULL AFTER r_dist_cyl;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS r_near_sph VARCHAR(10) NULL AFTER r_dist_axis;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS r_near_cyl VARCHAR(10) NULL AFTER r_near_sph;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS r_near_axis VARCHAR(10) NULL AFTER r_near_cyl;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS l_dist_sph VARCHAR(10) NULL AFTER l_axis;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS l_dist_cyl VARCHAR(10) NULL AFTER l_dist_sph;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS l_dist_axis VARCHAR(10) NULL AFTER l_dist_cyl;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS l_near_sph VARCHAR(10) NULL AFTER l_dist_axis;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS l_near_cyl VARCHAR(10) NULL AFTER l_near_sph;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS l_near_axis VARCHAR(10) NULL AFTER l_near_cyl;

-- Key/value store for portal-wide settings (currently: staff password).
CREATE TABLE IF NOT EXISTS app_settings (
  setting_key VARCHAR(50) PRIMARY KEY,
  setting_value VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- Addition (ADD) power for progressive/bifocal near vision, one value per eye.
ALTER TABLE orders ADD COLUMN IF NOT EXISTS r_near_add VARCHAR(10) NULL AFTER r_near_axis;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS l_near_add VARCHAR(10) NULL AFTER l_near_axis;

-- Free-text remarks for special customer requirements, shown on receipt/invoice.
ALTER TABLE orders ADD COLUMN IF NOT EXISTS remarks TEXT NULL AFTER product_quality;

-- Atomic counter for auto order numbers: A0001..A9999, then B0001..B9999, etc.
-- Each INSERT (empty row) hands out a new unique sequence number safely,
-- even if multiple staff are saving orders at the same moment.
CREATE TABLE IF NOT EXISTS order_seq (
  id INT AUTO_INCREMENT PRIMARY KEY,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- Upgrade — optional frame photo per frame/order row.
-- Nullable: existing orders (and any order saved without a photo)
-- are completely unaffected.
-- ============================================================
ALTER TABLE orders ADD COLUMN IF NOT EXISTS frame_photo VARCHAR(255) NULL AFTER frame_model;

-- ============================================================
-- Upgrade — Karachi (Asia/Karachi, PKT, UTC+5) time stamps.
-- Every order now stores the exact time it was created, and every
-- return stores the time it was marked returned. Existing orders are
-- back-filled from their original created_at time.
-- ============================================================
ALTER TABLE orders ADD COLUMN IF NOT EXISTS order_time TIME NULL AFTER order_date;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS return_time TIME NULL AFTER return_date;
UPDATE orders SET order_time = TIME(created_at) WHERE order_time IS NULL;
