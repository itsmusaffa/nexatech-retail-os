-- Apply once to an existing NexaTech Retail OS database before deploying the upgraded PHP files.
-- This preserves existing rows. Role and legacy-ledger normalization is handled idempotently by the application.
-- Compatible with MySQL 8+ / MariaDB 10.6+; no seed re-import is required.
ALTER TABLE admins MODIFY COLUMN role VARCHAR(20) NOT NULL DEFAULT 'admin';
ALTER TABLE admins ADD COLUMN branch_id BIGINT UNSIGNED NULL AFTER role;
ALTER TABLE purchases ADD COLUMN branch_id BIGINT UNSIGNED NULL AFTER supplier_id;
ALTER TABLE web_orders ADD COLUMN branch_id BIGINT UNSIGNED NULL AFTER customer_id;
ALTER TABLE sales ADD COLUMN branch_id BIGINT UNSIGNED NULL AFTER customer_id;
ALTER TABLE product_serials ADD COLUMN branch_id BIGINT UNSIGNED NULL AFTER product_id;
ALTER TABLE stock_movements ADD COLUMN branch_id BIGINT UNSIGNED NULL AFTER product_id;
ALTER TABLE expenses ADD COLUMN branch_id BIGINT UNSIGNED NULL AFTER id, ADD COLUMN cash_account_id BIGINT UNSIGNED NULL AFTER branch_id, ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'active' AFTER cash_account_id;
ALTER TABLE warranty_claims ADD COLUMN branch_id BIGINT UNSIGNED NULL AFTER customer_id;
ALTER TABLE cash_ledger ADD COLUMN branch_id BIGINT UNSIGNED NULL AFTER id, ADD COLUMN account_id BIGINT UNSIGNED NULL AFTER branch_id;
ALTER TABLE customer_due_ledger ADD COLUMN branch_id BIGINT UNSIGNED NULL AFTER customer_id;

ALTER TABLE products
  ADD COLUMN barcode VARCHAR(120) NULL AFTER sku,
  ADD UNIQUE KEY uq_products_barcode (barcode);

ALTER TABLE sales
  ADD COLUMN paid_amount DECIMAL(13,2) NOT NULL DEFAULT 0 AFTER total,
  ADD COLUMN due_amount DECIMAL(13,2) NOT NULL DEFAULT 0 AFTER paid_amount,
  ADD COLUMN trade_in_allowance DECIMAL(13,2) NOT NULL DEFAULT 0 AFTER due_amount;

-- Populate the newly-added payment summary fields from the authoritative receipt rows.
UPDATE sales s
LEFT JOIN (SELECT sale_id,SUM(amount) AS paid FROM sale_payments GROUP BY sale_id) p ON p.sale_id=s.id
SET s.paid_amount=COALESCE(p.paid,0),
    s.due_amount=GREATEST(0,s.total-COALESCE(p.paid,0)),
    s.payment_status=CASE
      WHEN GREATEST(0,s.total-COALESCE(p.paid,0))<=0.009 THEN 'paid'
      WHEN COALESCE(p.paid,0)>0 THEN 'partial'
      ELSE 'unpaid'
    END
WHERE s.status='completed';

ALTER TABLE sale_items ADD COLUMN warranty_months SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER cost_total;

ALTER TABLE site_sections MODIFY COLUMN metadata_json LONGTEXT NULL;
ALTER TABLE purchase_items MODIFY COLUMN serials_json LONGTEXT NULL;

-- Shared-host portability: application logic remains responsible for transactional integrity.
ALTER TABLE audit_logs DROP FOREIGN KEY fk_audit_admin;
ALTER TABLE products DROP FOREIGN KEY fk_products_category, DROP FOREIGN KEY fk_products_brand;
ALTER TABLE purchases DROP FOREIGN KEY fk_purchases_supplier, DROP FOREIGN KEY fk_purchases_admin;
ALTER TABLE purchase_items DROP FOREIGN KEY fk_purchase_items_purchase, DROP FOREIGN KEY fk_purchase_items_product;
ALTER TABLE web_orders DROP FOREIGN KEY fk_web_order_customer;
ALTER TABLE web_order_items DROP FOREIGN KEY fk_web_items_order, DROP FOREIGN KEY fk_web_items_product;
ALTER TABLE sales DROP FOREIGN KEY fk_sales_customer, DROP FOREIGN KEY fk_sales_order, DROP FOREIGN KEY fk_sales_admin;
ALTER TABLE sale_items DROP FOREIGN KEY fk_sale_items_sale, DROP FOREIGN KEY fk_sale_items_product;
ALTER TABLE sale_payments DROP FOREIGN KEY fk_sale_payments_sale;
ALTER TABLE product_serials DROP FOREIGN KEY fk_serial_product;
ALTER TABLE stock_movements DROP FOREIGN KEY fk_movements_product, DROP FOREIGN KEY fk_movements_serial, DROP FOREIGN KEY fk_movements_admin;
ALTER TABLE expenses DROP FOREIGN KEY fk_expenses_admin;
ALTER TABLE warranty_claims DROP FOREIGN KEY fk_warranty_customer, DROP FOREIGN KEY fk_warranty_sale, DROP FOREIGN KEY fk_warranty_sale_item, DROP FOREIGN KEY fk_warranty_product, DROP FOREIGN KEY fk_warranty_admin;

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
  KEY idx_due_sale (sale_id)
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

ALTER TABLE admins ADD KEY idx_admins_branch_role (branch_id, role, is_active);
ALTER TABLE purchases ADD KEY idx_purchases_branch_date (branch_id, purchased_at, status);
ALTER TABLE web_orders ADD KEY idx_web_orders_branch_status_date (branch_id, status, placed_at);
ALTER TABLE sales ADD KEY idx_sales_branch_date (branch_id, sold_at, status);
ALTER TABLE cash_ledger ADD KEY idx_cash_branch_date (branch_id, created_at), ADD KEY idx_cash_account_date (account_id, created_at);
ALTER TABLE customer_due_ledger ADD KEY idx_due_branch_date (branch_id, occurred_at);
ALTER TABLE product_serials ADD KEY idx_serial_branch_product_status (branch_id, product_id, status);
ALTER TABLE stock_movements ADD KEY idx_stock_branch_product_date (branch_id, product_id, created_at);

