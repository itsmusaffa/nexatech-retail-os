-- NexaTech Retail OS | MySQL 8+ / MariaDB 10.6+
-- Import this file into an already-created, empty database (select the database first).
-- This keeps the schema portable to shared hosts that do not grant CREATE DATABASE or USE privileges.
-- Every table explicitly uses utf8mb4 so the host database default cannot break Bengali text or currency symbols.
-- InnoDB transactions are retained; relationships are enforced by application logic for shared-host compatibility.
-- JSON-like payloads use LONGTEXT to work across MySQL/MariaDB shared-host configurations.
-- Change the demo administrator password before exposing the application publicly.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admins (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(160) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT 'admin',
  branch_id BIGINT UNSIGNED NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  last_login DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_admins_branch_role (branch_id, role, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email_hash CHAR(64) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_login_ip_time (ip_address, success, attempted_at),
  KEY idx_login_email_time (email_hash, success, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_id BIGINT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(80) NULL,
  entity_id BIGINT UNSIGNED NULL,
  description TEXT NULL,
  ip_address VARCHAR(45) NOT NULL,
  user_agent VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_created (created_at),
  KEY idx_audit_entity (entity_type, entity_id),
  KEY idx_audit_admin (admin_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_settings (
  setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
  setting_value LONGTEXT NULL,
  setting_group VARCHAR(60) NOT NULL DEFAULT 'general',
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_sections (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  section_key VARCHAR(80) NOT NULL,
  title VARCHAR(220) NOT NULL DEFAULT '',
  eyebrow VARCHAR(180) NULL,
  body TEXT NULL,
  image_url VARCHAR(500) NULL,
  cta_label VARCHAR(120) NULL,
  cta_url VARCHAR(500) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  metadata_json LONGTEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_sections_key_active (section_key, is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contact_messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(180) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(60) NULL,
  subject VARCHAR(220) NOT NULL,
  message TEXT NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'new',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_contact_created (created_at, status),
  KEY idx_contact_ip_time (ip_address, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(140) NOT NULL,
  slug VARCHAR(180) NOT NULL UNIQUE,
  description TEXT NULL,
  image_url VARCHAR(500) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS brands (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(140) NOT NULL,
  slug VARCHAR(180) NOT NULL UNIQUE,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS suppliers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(180) NOT NULL,
  contact_person VARCHAR(160) NULL,
  phone VARCHAR(60) NULL,
  email VARCHAR(190) NULL,
  address TEXT NULL,
  notes TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(180) NOT NULL,
  phone VARCHAR(60) NULL,
  email VARCHAR(190) NULL,
  address TEXT NULL,
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_customer_phone (phone),
  KEY idx_customer_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  category_id BIGINT UNSIGNED NULL,
  brand_id BIGINT UNSIGNED NULL,
  name VARCHAR(220) NOT NULL,
  slug VARCHAR(240) NOT NULL UNIQUE,
  sku VARCHAR(100) NOT NULL UNIQUE,
  barcode VARCHAR(120) NULL,
  short_description VARCHAR(300) NULL,
  description TEXT NULL,
  image_url VARCHAR(500) NULL,
  price DECIMAL(13,2) NOT NULL DEFAULT 0,
  sale_price DECIMAL(13,2) NULL,
  cost_price DECIMAL(13,2) NOT NULL DEFAULT 0,
  stock_qty INT NOT NULL DEFAULT 0,
  low_stock_limit INT NULL,
  track_serial TINYINT(1) NOT NULL DEFAULT 0,
  warranty_months SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_products_barcode (barcode),
  KEY idx_products_category (category_id),
  KEY idx_products_brand (brand_id),
  KEY idx_products_status_stock (status, stock_qty),
  FULLTEXT KEY ft_products_search (name, sku, short_description, description)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchases (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  purchase_number VARCHAR(50) NOT NULL UNIQUE,
  supplier_id BIGINT UNSIGNED NOT NULL,
  branch_id BIGINT UNSIGNED NULL,
  purchased_at DATETIME NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  subtotal DECIMAL(13,2) NOT NULL DEFAULT 0,
  discount_amount DECIMAL(13,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(13,2) NOT NULL DEFAULT 0,
  total DECIMAL(13,2) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_purchases_date (purchased_at),
  KEY idx_purchases_supplier (supplier_id),
  KEY idx_purchases_branch_date (branch_id, purchased_at, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS purchase_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  purchase_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  unit_cost DECIMAL(13,2) NOT NULL,
  line_total DECIMAL(13,2) NOT NULL,
  serials_json LONGTEXT NULL,
  KEY idx_purchase_items_purchase (purchase_id),
  KEY idx_purchase_items_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS web_orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_number VARCHAR(50) NOT NULL UNIQUE,
  customer_id BIGINT UNSIGNED NOT NULL,
  branch_id BIGINT UNSIGNED NULL,
  placed_at DATETIME NOT NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'pending',
  payment_method VARCHAR(60) NOT NULL DEFAULT 'Cash on Delivery',
  payment_status VARCHAR(20) NOT NULL DEFAULT 'unpaid',
  subtotal DECIMAL(13,2) NOT NULL DEFAULT 0,
  discount_amount DECIMAL(13,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(13,2) NOT NULL DEFAULT 0,
  total DECIMAL(13,2) NOT NULL DEFAULT 0,
  shipping_address TEXT NOT NULL,
  customer_note TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_web_orders_status_date (status, placed_at),
  KEY idx_web_orders_customer (customer_id),
  KEY idx_web_orders_branch_status_date (branch_id, status, placed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS web_order_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  web_order_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  unit_price DECIMAL(13,2) NOT NULL,
  unit_cost DECIMAL(13,2) NOT NULL,
  item_discount DECIMAL(13,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(13,2) NOT NULL,
  KEY idx_web_items_order (web_order_id),
  KEY idx_web_items_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sales (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  invoice_number VARCHAR(50) NOT NULL UNIQUE,
  customer_id BIGINT UNSIGNED NULL,
  branch_id BIGINT UNSIGNED NULL,
  web_order_id BIGINT UNSIGNED NULL UNIQUE,
  sold_at DATETIME NOT NULL,
  channel VARCHAR(20) NOT NULL DEFAULT 'pos',
  status VARCHAR(20) NOT NULL DEFAULT 'completed',
  payment_status VARCHAR(20) NOT NULL DEFAULT 'paid',
  subtotal DECIMAL(13,2) NOT NULL DEFAULT 0,
  discount_amount DECIMAL(13,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(13,2) NOT NULL DEFAULT 0,
  total DECIMAL(13,2) NOT NULL DEFAULT 0,
  paid_amount DECIMAL(13,2) NOT NULL DEFAULT 0,
  due_amount DECIMAL(13,2) NOT NULL DEFAULT 0,
  trade_in_allowance DECIMAL(13,2) NOT NULL DEFAULT 0,
  cost_total DECIMAL(13,2) NOT NULL DEFAULT 0,
  gross_profit DECIMAL(13,2) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sales_date_status (sold_at, status),
  KEY idx_sales_customer (customer_id),
  KEY idx_sales_branch_date (branch_id, sold_at, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sale_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sale_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  unit_price DECIMAL(13,2) NOT NULL,
  unit_cost DECIMAL(13,2) NOT NULL,
  item_discount DECIMAL(13,2) NOT NULL DEFAULT 0,
  total DECIMAL(13,2) NOT NULL,
  cost_total DECIMAL(13,2) NOT NULL,
  warranty_months SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  KEY idx_sale_items_sale (sale_id),
  KEY idx_sale_items_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sale_payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sale_id BIGINT UNSIGNED NOT NULL,
  method VARCHAR(60) NOT NULL,
  amount DECIMAL(13,2) NOT NULL,
  reference VARCHAR(120) NULL,
  paid_at DATETIME NOT NULL,
  KEY idx_sale_payments_sale (sale_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cash_ledger (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  branch_id BIGINT UNSIGNED NULL,
  account_id BIGINT UNSIGNED NULL,
  flow_type VARCHAR(16) NOT NULL DEFAULT 'inflow',
  source_type VARCHAR(32) NOT NULL,
  source_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(13,2) NOT NULL,
  method VARCHAR(60) NOT NULL,
  reference VARCHAR(120) NULL,
  note VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  KEY idx_cash_ledger_date (created_at),
  KEY idx_cash_branch_date (branch_id, created_at),
  KEY idx_cash_account_date (account_id, created_at),
  UNIQUE KEY uq_cash_ledger_source (source_type, source_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_due_ledger (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id BIGINT UNSIGNED NOT NULL,
  branch_id BIGINT UNSIGNED NULL,
  sale_id BIGINT UNSIGNED NOT NULL,
  entry_type VARCHAR(20) NOT NULL,
  debit DECIMAL(13,2) NOT NULL DEFAULT 0,
  credit DECIMAL(13,2) NOT NULL DEFAULT 0,
  method VARCHAR(60) NULL,
  reference VARCHAR(120) NULL,
  description VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NULL,
  occurred_at DATETIME NOT NULL,
  source_type VARCHAR(20) NOT NULL,
  source_id BIGINT UNSIGNED NOT NULL,
  UNIQUE KEY uq_due_ledger_source (source_type, source_id),
  KEY idx_due_customer_date (customer_id, occurred_at),
  KEY idx_due_sale (sale_id),
  KEY idx_due_branch_date (branch_id, occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS trade_in_devices (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sale_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NULL,
  device_name VARCHAR(180) NOT NULL,
  imei_or_serial VARCHAR(140) NULL,
  condition_grade VARCHAR(80) NOT NULL,
  allowance DECIMAL(13,2) NOT NULL DEFAULT 0,
  notes VARCHAR(500) NULL,
  received_by BIGINT UNSIGNED NULL,
  received_at DATETIME NOT NULL,
  KEY idx_trade_in_sale (sale_id),
  KEY idx_trade_in_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_serials (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL,
  branch_id BIGINT UNSIGNED NULL,
  serial_number VARCHAR(140) NOT NULL UNIQUE,
  status VARCHAR(20) NOT NULL DEFAULT 'available',
  sold_sale_item_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_serial_product_status (product_id, status),
  KEY idx_serial_branch_status (branch_id, status),
  KEY idx_serial_branch_product_status (branch_id, product_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_movements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  product_id BIGINT UNSIGNED NOT NULL,
  branch_id BIGINT UNSIGNED NULL,
  serial_id BIGINT UNSIGNED NULL,
  movement_type VARCHAR(30) NOT NULL,
  quantity DECIMAL(13,2) NOT NULL,
  unit_cost DECIMAL(13,2) NOT NULL DEFAULT 0,
  reference_type VARCHAR(40) NULL,
  reference_id BIGINT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_stock_product_date (product_id, created_at),
  KEY idx_stock_reference (reference_type, reference_id),
  KEY idx_stock_serial (serial_id),
  KEY idx_stock_branch_date (branch_id, created_at),
  KEY idx_stock_branch_product_date (branch_id, product_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS expenses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  branch_id BIGINT UNSIGNED NULL,
  cash_account_id BIGINT UNSIGNED NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  category VARCHAR(120) NOT NULL,
  title VARCHAR(220) NOT NULL,
  amount DECIMAL(13,2) NOT NULL,
  expense_date DATE NOT NULL,
  description TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_expenses_date (expense_date),
  KEY idx_expenses_creator (created_by),
  KEY idx_expenses_branch_date (branch_id, expense_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS warranty_claims (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  claim_number VARCHAR(50) NOT NULL UNIQUE,
  claim_type VARCHAR(24) NOT NULL DEFAULT 'warranty',
  unit_received TINYINT(1) NOT NULL DEFAULT 0,
  customer_id BIGINT UNSIGNED NULL,
  branch_id BIGINT UNSIGNED NULL,
  sale_id BIGINT UNSIGNED NULL,
  sale_item_id BIGINT UNSIGNED NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  serial_number VARCHAR(140) NULL,
  issue TEXT NOT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'received',
  received_at DATETIME NOT NULL,
  completed_at DATETIME NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_warranty_status_date (status, received_at),
  KEY idx_warranty_customer (customer_id),
  KEY idx_warranty_sale (sale_id),
  KEY idx_warranty_sale_item (sale_item_id),
  KEY idx_warranty_product (product_id),
  KEY idx_warranty_branch_date (branch_id, received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS branches (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  branch_code VARCHAR(24) NOT NULL UNIQUE,
  name VARCHAR(140) NOT NULL,
  phone VARCHAR(60) NULL,
  email VARCHAR(190) NULL,
  address TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_branches_active (is_active, is_default)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS branch_inventory (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  branch_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  stock_qty INT NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_branch_product (branch_id, product_id),
  KEY idx_branch_stock_product (product_id, branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cash_accounts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  branch_id BIGINT UNSIGNED NOT NULL,
  account_name VARCHAR(100) NOT NULL,
  account_type VARCHAR(24) NOT NULL DEFAULT 'cash',
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cash_account_branch_name (branch_id, account_name),
  KEY idx_cash_accounts_active (branch_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cashbook_entries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  branch_id BIGINT UNSIGNED NOT NULL,
  account_id BIGINT UNSIGNED NOT NULL,
  flow_type VARCHAR(16) NOT NULL,
  category VARCHAR(100) NOT NULL,
  title VARCHAR(220) NOT NULL,
  amount DECIMAL(13,2) NOT NULL,
  reference VARCHAR(120) NULL,
  notes TEXT NULL,
  entry_date DATETIME NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'posted',
  created_by BIGINT UNSIGNED NULL,
  reversed_by BIGINT UNSIGNED NULL,
  reversed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cashbook_branch_date (branch_id, entry_date),
  KEY idx_cashbook_account_date (account_id, entry_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cash_transfers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  branch_id BIGINT UNSIGNED NOT NULL,
  source_account_id BIGINT UNSIGNED NOT NULL,
  target_account_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(13,2) NOT NULL,
  reference VARCHAR(120) NULL,
  notes VARCHAR(255) NULL,
  transfer_date DATETIME NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'posted',
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cash_transfer_branch_date (branch_id, transfer_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cash_closings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  branch_id BIGINT UNSIGNED NOT NULL,
  account_id BIGINT UNSIGNED NOT NULL,
  closing_date DATE NOT NULL,
  expected_balance DECIMAL(13,2) NOT NULL,
  counted_balance DECIMAL(13,2) NOT NULL,
  variance DECIMAL(13,2) NOT NULL,
  note VARCHAR(255) NULL,
  closed_by BIGINT UNSIGNED NULL,
  closed_at DATETIME NOT NULL,
  UNIQUE KEY uq_cash_closing_account_day (account_id, closing_date),
  KEY idx_cash_closings_branch_day (branch_id, closing_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS employee_profiles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_id BIGINT UNSIGNED NOT NULL UNIQUE,
  branch_id BIGINT UNSIGNED NOT NULL,
  job_title VARCHAR(120) NOT NULL DEFAULT 'Staff',
  salary_basis VARCHAR(20) NOT NULL DEFAULT 'monthly',
  base_salary DECIMAL(13,2) NOT NULL DEFAULT 0,
  hire_date DATE NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_employee_branch_active (branch_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance_records (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id BIGINT UNSIGNED NOT NULL,
  branch_id BIGINT UNSIGNED NOT NULL,
  attendance_date DATE NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'present',
  check_in TIME NULL,
  check_out TIME NULL,
  note VARCHAR(500) NULL,
  recorded_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_attendance_employee_day (employee_id, attendance_date),
  KEY idx_attendance_branch_day (branch_id, attendance_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leave_records (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  employee_id BIGINT UNSIGNED NOT NULL,
  branch_id BIGINT UNSIGNED NOT NULL,
  leave_type VARCHAR(60) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  days DECIMAL(5,2) NOT NULL DEFAULT 1,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  note VARCHAR(1000) NULL,
  review_note VARCHAR(500) NULL,
  recorded_by BIGINT UNSIGNED NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_leave_employee_date (employee_id, start_date),
  KEY idx_leave_branch_status (branch_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payroll_runs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  branch_id BIGINT UNSIGNED NOT NULL,
  period_start DATE NOT NULL,
  period_end DATE NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'draft',
  gross_total DECIMAL(13,2) NOT NULL DEFAULT 0,
  deduction_total DECIMAL(13,2) NOT NULL DEFAULT 0,
  net_total DECIMAL(13,2) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  approved_by BIGINT UNSIGNED NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  review_note VARCHAR(500) NULL,
  paid_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  approved_at DATETIME NULL,
  reviewed_at DATETIME NULL,
  paid_at DATETIME NULL,
  UNIQUE KEY uq_payroll_branch_period (branch_id, period_start, period_end),
  KEY idx_payroll_branch_status (branch_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payroll_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  payroll_run_id BIGINT UNSIGNED NOT NULL,
  employee_id BIGINT UNSIGNED NOT NULL,
  base_pay DECIMAL(13,2) NOT NULL DEFAULT 0,
  overtime_pay DECIMAL(13,2) NOT NULL DEFAULT 0,
  bonus DECIMAL(13,2) NOT NULL DEFAULT 0,
  deductions DECIMAL(13,2) NOT NULL DEFAULT 0,
  net_pay DECIMAL(13,2) NOT NULL DEFAULT 0,
  note VARCHAR(500) NULL,
  UNIQUE KEY uq_payroll_item_employee (payroll_run_id, employee_id),
  KEY idx_payroll_items_employee (employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_count_submissions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  branch_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  system_qty INT NOT NULL,
  counted_qty INT NOT NULL,
  note VARCHAR(500) NULL,
  review_note VARCHAR(500) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  submitted_by BIGINT UNSIGNED NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_stock_count_branch_status (branch_id, status, created_at),
  KEY idx_stock_count_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_transfer_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  source_branch_id BIGINT UNSIGNED NOT NULL,
  target_branch_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  serial_numbers LONGTEXT NULL,
  note VARCHAR(500) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  requested_by BIGINT UNSIGNED NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  review_note VARCHAR(500) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_transfer_source_status (source_branch_id, status, created_at),
  KEY idx_transfer_target_status (target_branch_id, status, created_at),
  KEY idx_transfer_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Demo administrator: admin@nexatech.com / Admin@1234 (bcrypt; change this after first login).
INSERT INTO admins (id, full_name, email, password_hash, role, is_active)
VALUES (1, 'NexaTech Administrator', 'admin@nexatech.com', '$2y$12$abcdefghijklmnopqrstuu64liwz4/L.ShDLOOF4HJOQu4ZS.Rfnu', 'admin', 1)
ON DUPLICATE KEY UPDATE email=VALUES(email);

INSERT INTO branches (id,branch_code,name,address,is_active,is_default) VALUES (1,'MAIN','Main Branch','Dhanmondi, Dhaka',1,1) ON DUPLICATE KEY UPDATE name=VALUES(name),is_active=1,is_default=1;

INSERT INTO site_settings (setting_key, setting_value, setting_group) VALUES
('store_name','NexaTech','brand'),
('store_tagline','Technology, considered.','brand'),
('logo','assets/brand-mark.svg','brand'),
('favicon','assets/favicon.svg','brand'),
('accent_color','#B58A52','brand'),
('contact_phone','+880 1712-345678','contact'),
('contact_phone_secondary','+880 2-5504-2010','contact'),
('contact_email','hello@nexatech.com','contact'),
('address','House 18, Road 7, Dhanmondi, Dhaka 1205, Bangladesh','contact'),
('google_maps_embed','https://www.google.com/maps?q=Dhanmondi,Dhaka&output=embed','contact'),
('currency_symbol','৳','commerce'),
('vat_rate','5','commerce'),
('low_stock_limit','5','commerce'),
('copyright_text','© 2026 NexaTech Retail. Thoughtful technology, every day.','footer'),
('credits','Designed for the way you live with technology.','footer'),
('footer_note','Well chosen. Well supported.','footer'),
('city_label','Dhaka','contact'),
('country_label','Bangladesh','contact'),
('announcement_text','Complimentary delivery across Dhaka on orders over ৳10,000.','storefront'),
('timezone','Asia/Dhaka','general')
ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), setting_group=VALUES(setting_group);

INSERT INTO site_sections (id, section_key, title, eyebrow, body, image_url, cta_label, cta_url, sort_order, is_active) VALUES
(1,'navigation','Shop','',NULL,NULL,NULL,'/products.php',1,1),
(2,'navigation','Collections','',NULL,NULL,NULL,'/products.php',2,1),
(3,'navigation','Offers','',NULL,NULL,NULL,'/offers.php',3,1),
(4,'navigation','Our story','',NULL,NULL,NULL,'/about.php',4,1),
(5,'navigation','Visit us','',NULL,NULL,NULL,'/contact.php',5,1),
(10,'hero_slides','A quieter kind of power','New season · 01','Thoughtful design, brilliant performance. Discover the devices that make every day feel a little more considered.','https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?auto=format&fit=crop&w=1800&q=90','Explore the collection','/products.php?category=smartphones',1,1),
(11,'hero_slides','A better way to work','Work, in balance','Beautifully capable essentials for focus, flow, and everything in between.','https://images.unsplash.com/photo-1517336714731-489689fd1ca8?auto=format&fit=crop&w=1800&q=90','Find your next tool','/products.php?category=laptops',2,1),
(12,'hero_slides','Sound that stays with you','Listen closer','Exceptional sound, considered comfort, and details made to disappear.','https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=1800&q=90','Meet your sound','/products.php?category=audio',3,1),
(20,'promotions','A little more, every day','Storewide delivery','Complimentary delivery across Dhaka on select purchases. Your next essential is closer than you think.','https://images.unsplash.com/photo-1523275335684-37898b6baf30?auto=format&fit=crop&w=1200&q=85','See current offers','/offers.php',1,1),
(21,'promotions','The essentials edit','Curated for you','A considered collection of everyday tech, selected by the NexaTech team.','https://images.unsplash.com/photo-1583394838336-acd977736f90?auto=format&fit=crop&w=1200&q=85','Shop accessories','/products.php?category=accessories',2,1),
(30,'about','Better technology. Better chosen.','Our point of view','NexaTech brings together meaningful technology and thoughtful service. We believe the best device is the one that fits naturally into your life: well made, easy to live with, and supported by people who know it well.','https://images.unsplash.com/photo-1526170375885-4d8ecf77b99f?auto=format&fit=crop&w=1600&q=85','Explore our collection','/products.php',1,1),
(31,'contact','Here when you need us','Personal, helpful, local','Talk with a real product specialist, visit our Dhanmondi showroom, or send us a note. We are happy to help you choose, set up, or care for your technology.','https://images.unsplash.com/photo-1521737711867-e3b97375f902?auto=format&fit=crop&w=1200&q=85','Browse products','/products.php',1,1),
(40,'payment_methods','Cash','',NULL,NULL,NULL,NULL,1,1),
(41,'payment_methods','bKash','',NULL,NULL,NULL,NULL,2,1),
(42,'payment_methods','Nagad','',NULL,NULL,NULL,NULL,3,1),
(43,'payment_methods','Card','',NULL,NULL,NULL,NULL,4,1),
(44,'payment_methods','Bank','',NULL,NULL,NULL,NULL,5,1),
(45,'payment_methods','Cash on Delivery','',NULL,NULL,NULL,NULL,6,1),
(50,'expense_categories','Cleaning & Maintenance','',NULL,NULL,NULL,NULL,1,1),
(51,'expense_categories','Utility & Bills','',NULL,NULL,NULL,NULL,2,1),
(52,'expense_categories','Staff Tea & Snacks','',NULL,NULL,NULL,NULL,3,1),
(53,'expense_categories','Shop Rent','',NULL,NULL,NULL,NULL,4,1),
(54,'expense_categories','Transport','',NULL,NULL,NULL,NULL,5,1),
(55,'expense_categories','Staff & Operations','',NULL,NULL,NULL,NULL,6,1),
(60,'checkout_methods','Cash on Delivery','',NULL,NULL,NULL,NULL,1,1),
(70,'home_intro','Good technology doesn’t ask for attention.','', 'It gives it back.',NULL,'Our point of view','/about.php',1,1),
(71,'home_categories','Find your everyday.','Explore by intention','Choose a useful place to begin.','', 'View all collections','/products.php',1,1),
(72,'home_featured','Fewer things. Better things.','The considered edit','A small selection of thoughtful tools, chosen for the details you notice and the ones you don’t.',NULL,'Discover the full collection','/products.php',1,1),
(73,'store_promises','Chosen with care','01','Products selected for useful design and dependable quality.',NULL,NULL,NULL,1,1),
(74,'store_promises','People who know','02','Helpful, local guidance before and after you choose.',NULL,NULL,NULL,2,1),
(75,'store_promises','Support that stays','03','Warranty and service support from a team close at hand.',NULL,NULL,NULL,3,1),
(76,'collection_intro','Technology, well chosen.','NexaTech / Collection','Useful design. Thoughtful details. A collection made for the way you live and work.','https://images.unsplash.com/photo-1512499617640-c74ae3a79d37?auto=format&fit=crop&w=1200&q=85','Selected, not simply stocked.','/products.php',1,1),
(77,'about_note','An independent point of view','', 'We look for the useful detail, the thoughtful material, the kind of support that makes a purchase feel right long after the first day.',NULL,NULL,NULL,1,1),
(78,'offers_intro','Good things, good timing.','A little more, considered','Selected benefits and considered prices, shared when the moment is right.',NULL,NULL,NULL,1,1),
(79,'about_featured','Made for every day.','A few of our favorites',NULL,NULL,'Browse everything','/products.php',1,1),
(80,'product_promises','Warranty support','', 'months, supported locally.',NULL,NULL,NULL,1,1),
(81,'product_promises','Thoughtful delivery','', 'Delivery from our local showroom, with care taken at every step.',NULL,NULL,NULL,2,1)
ON DUPLICATE KEY UPDATE title=VALUES(title), eyebrow=VALUES(eyebrow), body=VALUES(body), image_url=VALUES(image_url), cta_label=VALUES(cta_label), cta_url=VALUES(cta_url), sort_order=VALUES(sort_order), is_active=VALUES(is_active);

INSERT INTO categories (id,name,slug,description,image_url,is_active) VALUES
(1,'Smartphones','smartphones','Thoughtful mobile technology for work, play, and everything between.','https://images.unsplash.com/photo-1598327105666-5b89351aff97?auto=format&fit=crop&w=900&q=85',1),
(2,'Laptops','laptops','Reliable creative and professional tools, chosen for the long run.','https://images.unsplash.com/photo-1517336714731-489689fd1ca8?auto=format&fit=crop&w=900&q=85',1),
(3,'Audio','audio','Rich, immersive sound in beautifully considered forms.','https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=900&q=85',1),
(4,'Wearables','wearables','Small, useful details that keep you moving and connected.','https://images.unsplash.com/photo-1523275335684-37898b6baf30?auto=format&fit=crop&w=900&q=85',1),
(5,'Accessories','accessories','The everyday essentials that make your setup feel complete.','https://images.unsplash.com/photo-1583863788434-e58a36330cf0?auto=format&fit=crop&w=900&q=85',1),
(6,'Peripherals','peripherals','Comfortable, precise tools for a more natural workflow.','https://images.unsplash.com/photo-1527814050087-3793815479db?auto=format&fit=crop&w=900&q=85',1),
(7,'Storage','storage','Fast, secure space for the things you value.','https://images.unsplash.com/photo-1591488320449-011701bb6704?auto=format&fit=crop&w=900&q=85',1),
(8,'Displays & Imaging','displays-imaging','Clear views and considered capture, from desk to daylight.','https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?auto=format&fit=crop&w=900&q=85',1)
ON DUPLICATE KEY UPDATE name=VALUES(name), description=VALUES(description), image_url=VALUES(image_url), is_active=VALUES(is_active);

INSERT INTO brands (id,name,slug,is_active) VALUES
(1,'Apple','apple',1),(2,'Samsung','samsung',1),(3,'Sony','sony',1),(4,'Anker','anker',1),(5,'Logitech','logitech',1),(6,'JBL','jbl',1),(7,'SanDisk','sandisk',1),(8,'Dell','dell',1)
ON DUPLICATE KEY UPDATE name=VALUES(name), is_active=VALUES(is_active);

INSERT INTO suppliers (id,name,contact_person,phone,email,address,notes,is_active) VALUES
(1,'Dhaka Digital Distribution','Mahmud Rahman','+880 1711-220044','sales@dhakadigital.example','Gulshan-1, Dhaka','Authorized consumer technology wholesaler.',1),
(2,'Smart Link Wholesale','Nusrat Jahan','+880 1819-558822','orders@smartlink.example','Motijheel, Dhaka','Mobile and accessories distribution.',1),
(3,'Audio House Bangladesh','Rafiq Hasan','+880 1912-334455','trade@audiohouse.example','Elephant Road, Dhaka','Audio and smart-home product supply.',1)
ON DUPLICATE KEY UPDATE name=VALUES(name), contact_person=VALUES(contact_person), phone=VALUES(phone), is_active=VALUES(is_active);

INSERT INTO customers (id,name,phone,email,address,notes) VALUES
(1,'Nadia Rahman','+8801712345678','nadia.rahman@example.com','Dhanmondi, Dhaka','Demo customer record.'),
(2,'Arif Chowdhury','+8801812345678','arif.chowdhury@example.com','Banani, Dhaka','Demo customer record.')
ON DUPLICATE KEY UPDATE name=VALUES(name), email=VALUES(email), address=VALUES(address);

INSERT INTO products (id,category_id,brand_id,name,slug,sku,short_description,description,image_url,price,sale_price,cost_price,stock_qty,low_stock_limit,track_serial,warranty_months,is_featured,status) VALUES
(1,1,1,'iPhone 15 Pro','iphone-15-pro','APL-IP15P-256','Titanium design. Pro camera system. All-day performance.','A refined titanium smartphone with an advanced camera system, bright display, and dependable all-day battery.','https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?auto=format&fit=crop&w=1200&q=90',139900,NULL,115000,5,3,1,12,1,'active'),
(2,1,2,'Galaxy S24 Ultra','galaxy-s24-ultra','SAM-S24U-256','A vivid canvas for work, ideas, and the moments between.','Flagship performance, a versatile camera system, and a vivid display designed for confident everyday use.','https://images.unsplash.com/photo-1598327105666-5b89351aff97?auto=format&fit=crop&w=1200&q=90',144900,139900,120000,4,2,1,12,1,'active'),
(3,2,1,'MacBook Air 13-inch M3','macbook-air-m3-13','APL-MBA-M3-13','Remarkably light. Ready for wherever the day leads.','A thin, light laptop with a fast Apple silicon chip, long battery life, and a bright 13-inch display.','https://images.unsplash.com/photo-1517336714731-489689fd1ca8?auto=format&fit=crop&w=1200&q=90',179900,NULL,148000,2,2,1,12,1,'active'),
(4,3,3,'WH-1000XM5 Wireless Headphones','sony-wh1000xm5','SNY-WH1000XM5','Quiet comfort and beautifully balanced sound.','Premium wireless headphones with immersive noise cancellation, clear calls, and a comfortable all-day fit.','https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=1200&q=90',34900,31900,27000,8,4,0,12,1,'active'),
(5,4,1,'Apple Watch Series 9','apple-watch-series-9','APL-AW9-45','A healthier, more connected day at a glance.','A responsive smartwatch with health insights, activity tracking, and a bright always-on display.','https://images.unsplash.com/photo-1523275335684-37898b6baf30?auto=format&fit=crop&w=1200&q=90',49900,NULL,40000,3,2,1,12,1,'active'),
(6,5,4,'Anker 65W USB-C GaN Charger','anker-65w-gan-charger','ANK-65W-GAN','One compact charger for your everyday devices.','A compact, travel-ready 65-watt USB-C charger built for phones, tablets, and many lightweight laptops.','https://images.unsplash.com/photo-1583863788434-e58a36330cf0?auto=format&fit=crop&w=1200&q=90',3900,NULL,2500,23,8,0,6,1,'active'),
(7,5,4,'Braided USB-C Cable, 2m','braided-usbc-cable-2m','ANK-CABLE-2M','A durable, everyday cable with a generous reach.','A sturdy two-metre USB-C cable with a braided exterior for charging and data transfer at home or on the move.','https://images.unsplash.com/photo-1558618666-fcd25c85cd64?auto=format&fit=crop&w=1200&q=90',1290,NULL,750,46,12,0,3,0,'active'),
(8,6,5,'MX Master 3S Wireless Mouse','logitech-mx-master-3s','LOG-MX3S','Comfortable precision for long, focused sessions.','An ergonomic wireless mouse with quiet clicks, a precise sensor, and a fast, tactile scroll wheel.','https://images.unsplash.com/photo-1527814050087-3793815479db?auto=format&fit=crop&w=1200&q=90',11900,NULL,8000,12,4,0,12,1,'active'),
(9,3,6,'JBL Flip 6 Portable Speaker','jbl-flip-6','JBL-FLIP6','Room-filling sound in a weather-ready portable form.','A powerful, compact Bluetooth speaker with clear sound, confident bass, and a splash-resistant build.','https://images.unsplash.com/photo-1608043152269-423dbba4e7e1?auto=format&fit=crop&w=1200&q=90',13900,NULL,10000,2,3,0,12,0,'active'),
(10,7,7,'SanDisk Extreme Portable SSD 1TB','sandisk-extreme-ssd-1tb','SDK-EXT-1TB','Fast, dependable storage that travels well.','A pocket-sized solid-state drive for backups and project files, with a rugged exterior for everyday carry.','https://images.unsplash.com/photo-1591488320449-011701bb6704?auto=format&fit=crop&w=1200&q=90',15900,NULL,11500,1,3,0,60,0,'active'),
(11,1,1,'iPad Air 11-inch','ipad-air-11','APL-IPADAIR-11','A bright, versatile canvas for work and downtime.','A slim tablet with a crisp 11-inch display, fast performance, and support for a range of creative workflows.','https://images.unsplash.com/photo-1544244015-0df4b3ffc6b0?auto=format&fit=crop&w=1200&q=90',89900,NULL,73000,4,2,1,12,1,'active'),
(12,8,8,'Dell UltraSharp 27-inch Monitor','dell-ultrasharp-27','DEL-U2723QE','A calm, detailed workspace with room to breathe.','A sharp 27-inch display with precise color, an adjustable stand, and connectivity for a clean desk setup.','https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?auto=format&fit=crop&w=1200&q=90',67900,NULL,52000,0,2,0,36,0,'active'),
(13,8,3,'Sony α7C II Mirrorless Camera Body','sony-a7c-ii','SNY-A7CII-BODY','Thoughtful controls for a more intentional frame.','A compact mirrorless camera body with a responsive viewfinder and flexible controls for everyday photography.','https://images.unsplash.com/photo-1516035069371-29a1b244cc32?auto=format&fit=crop&w=1200&q=90',82900,NULL,68000,2,2,1,12,0,'active'),
(14,3,3,'Sony WF-1000XM5 Earbuds','sony-wf1000xm5','SNY-WF1000XM5','Small, comfortable earbuds with considered noise control.','True wireless earbuds that combine detailed sound, adaptive noise cancellation, and a compact charging case.','https://images.unsplash.com/photo-1585386959984-a4155224a1ad?auto=format&fit=crop&w=1200&q=90',27900,NULL,22000,7,3,1,12,0,'active')
ON DUPLICATE KEY UPDATE name=VALUES(name), price=VALUES(price), sale_price=VALUES(sale_price), image_url=VALUES(image_url), status=VALUES(status);

INSERT INTO purchases (id,purchase_number,supplier_id,purchased_at,status,subtotal,discount_amount,tax_amount,total,notes,created_by) VALUES
(1,'PO-2026-0001',1,'2026-11-26 10:15:00','received',750000,0,0,750000,'Opening season stock: six iPhone 15 Pro units and twenty-four compact chargers.',1),
(2,'PO-2026-0002',2,'2026-12-08 14:30:00','pending',592000,0,0,592000,'Four MacBook Air units awaiting supplier delivery.',1)
ON DUPLICATE KEY UPDATE status=VALUES(status), total=VALUES(total), notes=VALUES(notes);

INSERT INTO purchase_items (id,purchase_id,product_id,quantity,unit_cost,line_total,serials_json) VALUES
(1,1,1,6,115000,690000,'["NT-I15P-0001","NT-I15P-0002","NT-I15P-0003","NT-I15P-0004","NT-I15P-0005","NT-I15P-0006"]'),
(2,1,6,24,2500,60000,'[]'),
(3,2,3,4,148000,592000,'[]')
ON DUPLICATE KEY UPDATE quantity=VALUES(quantity), unit_cost=VALUES(unit_cost), line_total=VALUES(line_total);

INSERT INTO sales (id,invoice_number,customer_id,web_order_id,sold_at,channel,status,payment_status,subtotal,discount_amount,tax_amount,total,paid_amount,due_amount,trade_in_allowance,cost_total,gross_profit,notes,created_by) VALUES
(1,'INV-2026-000001',1,NULL,'2026-12-10 11:42:00','pos','completed','paid',209700,3000,10335,217035,217035,0,0,169000,37700,'Demo sale with one serialized phone and two headphones.',1),
(2,'INV-2026-000002',2,NULL,'2026-12-11 09:18:00','pos','completed','paid',3900,0,195,4095,4095,0,0,2500,1400,'Demo counter sale.',1)
ON DUPLICATE KEY UPDATE total=VALUES(total), paid_amount=VALUES(paid_amount), due_amount=VALUES(due_amount), trade_in_allowance=VALUES(trade_in_allowance), gross_profit=VALUES(gross_profit);

INSERT INTO sale_items (id,sale_id,product_id,quantity,unit_price,unit_cost,item_discount,total,cost_total,warranty_months) VALUES
(1,1,1,1,139900,115000,0,139900,115000,12),
(2,1,4,2,34900,27000,3000,66800,54000,12),
(3,2,6,1,3900,2500,0,3900,2500,6)
ON DUPLICATE KEY UPDATE quantity=VALUES(quantity), total=VALUES(total);

INSERT INTO sale_payments (id,sale_id,method,amount,reference,paid_at) VALUES
(1,1,'Card',120000,'POS-2026-1210-01','2026-12-10 11:42:00'),
(2,1,'bKash',97035,'TXN-DEMO-80912','2026-12-10 11:42:00'),
(3,2,'Cash',4095,NULL,'2026-12-11 09:18:00')
ON DUPLICATE KEY UPDATE amount=VALUES(amount), method=VALUES(method);

INSERT INTO product_serials (id,product_id,serial_number,status,sold_sale_item_id) VALUES
(1,1,'NT-I15P-0001','sold',1),(2,1,'NT-I15P-0002','available',NULL),(3,1,'NT-I15P-0003','available',NULL),(4,1,'NT-I15P-0004','available',NULL),(5,1,'NT-I15P-0005','available',NULL),(6,1,'NT-I15P-0006','available',NULL),
(7,2,'NT-S24U-11001','available',NULL),(8,2,'NT-S24U-11002','available',NULL),(9,2,'NT-S24U-11003','available',NULL),(10,2,'NT-S24U-11004','available',NULL),
(11,3,'NT-MBA-M3-2301','available',NULL),(12,3,'NT-MBA-M3-2302','available',NULL),
(13,5,'NT-AW9-45001','available',NULL),(14,5,'NT-AW9-45002','available',NULL),(15,5,'NT-AW9-45003','available',NULL),
(16,11,'NT-IPADAIR-1101','available',NULL),(17,11,'NT-IPADAIR-1102','available',NULL),(18,11,'NT-IPADAIR-1103','available',NULL),(19,11,'NT-IPADAIR-1104','available',NULL),
(20,13,'NT-CAMERA-001','available',NULL),(21,13,'NT-CAMERA-002','available',NULL),(22,14,'NT-WF5-0001','available',NULL),(23,14,'NT-WF5-0002','available',NULL),(24,14,'NT-WF5-0003','available',NULL),(25,14,'NT-WF5-0004','available',NULL),(26,14,'NT-WF5-0005','available',NULL),(27,14,'NT-WF5-0006','available',NULL),(28,14,'NT-WF5-0007','available',NULL)
ON DUPLICATE KEY UPDATE status=VALUES(status), sold_sale_item_id=VALUES(sold_sale_item_id);

INSERT INTO stock_movements (id,product_id,serial_id,movement_type,quantity,unit_cost,reference_type,reference_id,note,created_by,created_at) VALUES
(1,1,NULL,'stock_in',6,115000,'purchase',1,'Received six serialized units from Dhaka Digital Distribution.',1,'2026-11-26 10:15:00'),
(2,1,1,'sale',-1,115000,'sale',1,'Sold on invoice INV-2026-000001.',1,'2026-12-10 11:42:00'),
(3,6,NULL,'stock_in',24,2500,'purchase',1,'Received compact USB-C chargers.',1,'2026-11-26 10:15:00'),
(4,6,NULL,'sale',-1,2500,'sale',2,'Sold on invoice INV-2026-000002.',1,'2026-12-11 09:18:00'),
(5,2,NULL,'opening',4,120000,'opening',NULL,'Opening serialized stock.',1,'2026-11-20 09:00:00'),
(6,3,NULL,'opening',2,148000,'opening',NULL,'Opening serialized stock.',1,'2026-11-20 09:00:00'),
(7,4,NULL,'opening',10,27000,'opening',NULL,'Opening headphone inventory.',1,'2026-11-20 09:00:00'),
(8,4,NULL,'sale',-2,27000,'sale',1,'Sold on invoice INV-2026-000001.',1,'2026-12-10 11:42:00'),
(9,5,NULL,'opening',3,40000,'opening',NULL,'Opening serialized stock.',1,'2026-11-20 09:00:00'),
(10,7,NULL,'opening',46,750,'opening',NULL,'Opening accessories stock.',1,'2026-11-20 09:00:00'),
(11,8,NULL,'opening',12,8000,'opening',NULL,'Opening peripherals stock.',1,'2026-11-20 09:00:00'),
(12,9,NULL,'opening',2,10000,'opening',NULL,'Opening audio stock.',1,'2026-11-20 09:00:00'),
(13,10,NULL,'opening',1,11500,'opening',NULL,'Opening storage stock.',1,'2026-11-20 09:00:00'),
(14,11,NULL,'opening',4,73000,'opening',NULL,'Opening serialized tablet stock.',1,'2026-11-20 09:00:00'),
(15,13,NULL,'opening',2,68000,'opening',NULL,'Opening serialized camera stock.',1,'2026-11-20 09:00:00'),
(16,14,NULL,'opening',7,22000,'opening',NULL,'Opening serialized earbud stock.',1,'2026-11-20 09:00:00')
ON DUPLICATE KEY UPDATE quantity=VALUES(quantity), note=VALUES(note);

INSERT INTO expenses (id,category,title,amount,expense_date,description,created_by) VALUES
(1,'Cleaning & Maintenance','Washroom & Floor Cleaning Supplies',1850,'2026-12-10','Monthly cleaning and hygiene supplies for the showroom.',1),
(2,'Utility & Bills','Showroom electricity bill',12400,'2026-12-05','Monthly electricity and common-area utility charge.',1),
(3,'Staff Tea & Snacks','Team tea and snacks',920,'2026-12-11','Daily team refreshments.',1),
(4,'Transport','Supplier delivery and local transport',1650,'2026-12-09','Collection and delivery expenses.',1),
(5,'Shop Rent','Dhanmondi showroom rent',85000,'2026-12-01','Monthly showroom rent.',1)
ON DUPLICATE KEY UPDATE amount=VALUES(amount), description=VALUES(description);

-- A few realistic audit events establish the security timeline without exposing credential material.
INSERT INTO audit_logs (admin_id,action,entity_type,entity_id,description,ip_address,user_agent,created_at) VALUES
(1,'seed','system',NULL,'Development seed data installed.','127.0.0.1','NexaTech Retail OS installer','2026-12-01 09:00:00');

INSERT INTO cash_accounts (branch_id,account_name,account_type,is_default,is_active) VALUES (1,'Cash','cash',1,1) ON DUPLICATE KEY UPDATE is_default=1,is_active=1;
INSERT INTO branch_inventory (branch_id,product_id,stock_qty) SELECT 1,id,stock_qty FROM products ON DUPLICATE KEY UPDATE stock_qty=VALUES(stock_qty);
UPDATE product_serials SET branch_id=1 WHERE branch_id IS NULL;
UPDATE purchases SET branch_id=1 WHERE branch_id IS NULL;
UPDATE web_orders SET branch_id=1 WHERE branch_id IS NULL;
UPDATE sales SET branch_id=1 WHERE branch_id IS NULL;
UPDATE stock_movements SET branch_id=1 WHERE branch_id IS NULL;
UPDATE warranty_claims SET branch_id=1 WHERE branch_id IS NULL;
