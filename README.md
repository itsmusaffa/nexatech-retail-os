# NexaTech Retail OS

A cohesive PHP 8 + MySQL retail ERP and storefront build for a Bangladesh technology retailer. The storefront, product catalog, invoices, and store identity are database-driven; `database.sql` contains the schema and a relational demo seed with 14 products, eight categories, suppliers, purchases, sales, stock movements, serials, expenses, hero slides, offers, and site content.

## Requirements

- PHP 8.0+ with `pdo_mysql`, `fileinfo`, and a web server configured to execute PHP.
- MySQL 8+ or MariaDB 10.6+.
- HTTPS in production. The application marks session cookies `Secure` when HTTPS is active.
- Writable `assets/uploads/` for authenticated image uploads.

## Install

1. Create an empty database using your hosting panel or a privileged MySQL account. The schema file does not run `CREATE DATABASE` or `USE`, so it also works with shared-hosting database users that are restricted to one pre-created database. Every table explicitly uses `utf8mb4` to preserve Bengali text and currency symbols. For a local MySQL server:

   ```sh
   mysql -u root -p -e "CREATE DATABASE nexatech_retail_os CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -u root -p nexatech_retail_os < database.sql
   ```

   On shared hosting, select the new database in phpMyAdmin and import `database.sql` once into that empty database. Do not import this demo seed over an existing store database. For an existing NexaTech store, take a backup first, deploy the updated files, then run `migration.sql` once against the already-selected database. The migration adds the new columns and ledgers, removes strict foreign-key dependencies, converts JSON columns to `LONGTEXT`, and preserves existing rows; do not re-import the seed database. Legacy `owner` accounts are normalized to `admin` on their next authenticated request.

2. Configure the connection using environment variables, or replace the development defaults in `config/db.php` with the database host, name, user, and password supplied by your host:

   ```text
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=nexatech_retail_os
   DB_USERNAME=your_database_user
   DB_PASSWORD=your_database_password
   APP_TIMEZONE=Asia/Dhaka
   ```

3. Point the web server document root at this project directory. `BASE_URL` is inferred from the requested script for root and subfolder deployments. Apache installations use the included `.htaccess`; for Nginx, independently deny direct access to `config/`, `includes/`, `database.sql`, `migration.sql`, and dotfiles.

4. Grant the web-server user write access to `assets/uploads/` (for example, `0750`, with the correct owner). Uploaded images are restricted to matching JPG/JPEG, PNG, or WebP extension and MIME pairs, capped at 8 MB, and stored under random filenames. The upload directory denies PHP-like file execution.

5. Browse to `/auth/login.php`.

   **Local evaluation only:** `admin@nexatech.com` / `Admin@1234`. Enter these credentials manually; the sign-in page does not embed or autofill the password. The application does not force first-login rotation, so change the seeded password from **Settings & Content → Change sign-in password** while access is restricted, before exposing the application to a network.

## Visual preview

For a quick, read-only look at the storefront and sample admin ERP dashboard (branches, cashbook, attendance, payroll, approvals, and reports), run `node preview/server.js` from the project root. The preview binds port 4173 and uses sample browser-side data; it is not the PHP/MySQL application and does not process orders, generate real exports, or authenticate users. See `preview/README.md`.

## Included workflows

- Editorial storefront with database-driven hero carousel, category and product discovery, Ajax search, offers, cart, guest checkout, contact submissions, stock states, and responsive light/dark theme.
- Two exact workspace roles: `admin` (owner/full access) and `staff`. Staff routes are limited to branch POS, sales, orders, warranty, invoices, and branch stock/count/transfer requests. Purchase cost, profit reports, expenses, cashbook controls, HR/payroll, approvals, settings, security, staff management, and backups remain owner-only.
- Multi-branch inventory is kept branch-scoped with a shared catalog, serial allocation, stock movements, staff assignments, and owner-reviewed physical counts and transfers. On purchase receipt, invoice discounts are allocated across lines for weighted buying-cost updates; purchase tax/VAT remains recorded separately on the header. Consolidated management reports can be filtered by branch and date, including inactive branches for historical sales and expense reporting, with CSV exports for sales, expenses, current stock, and branch summaries.
- POS supports split or partial payments, customer-required outstanding balances, due collection, a customer due ledger, scan-to-add barcode/SKU/IMEI matching with visual and audible feedback, and trade-in device capture with an allowance deducted before payment. Stock, serials, payment rows, cash-flow entries, due-ledger entries, and trade-ins commit in one transaction.
- The branch cashbook consolidates sale receipts, operating expenses, manual cash movements, internal account transfers, and physical cash counts. It is an operational cashbook and management-reporting layer, not a double-entry accounting system.
- Owner-managed HR includes employee profiles and salary basis, attendance entry, leave records with owner approval, and payroll drafts with overtime, bonuses, deductions, owner approval, and paid-out cashbook entries. Staff do not have HR or payroll self-service.
- A4 and 80 mm thermal invoices include IMEI / serial, product warranty terms, paid-to-date and outstanding amounts, and trade-in details. Admins can manage staff and download a pure-PHP SQL backup of base tables and rows; a prominent low-stock alert is shown in the workspace. Test a restore before relying on it, and check for externally added views, triggers, routines, or events, which this export does not include.
- The storefront checkout creates a pending order using the database-configured checkout method. An administrator or assigned-branch staff member confirms it, allocating inventory and creating an invoice. External payment-gateway processing and automated cash refunds are not configured; refund requests are tracked as service claims for staff settlement.

## Security controls in the build

- PDO native prepared statements with emulated prepares disabled, strict output escaping, per-session cryptographically random CSRF tokens on POST forms, strict image upload checks, and role checks refreshed from MySQL on every authenticated request.
- Hardened session cookies (`HttpOnly`, `SameSite=Strict`, conditional `Secure`), strict session mode, ID rotation on sign-in, bcrypt password verification and password-change hashing, and five-failure / 15-minute IP and account throttling.
- Audit events include IP address and timestamp for administrator sign-in/out, price changes, stock adjustments, purchases, sales, deletions, and settings/content changes.

## Database-driven content

Core store identity, contact/location, accent, currency, VAT, low-stock threshold, announcement, footer details, navigation, hero slides, offers, and editorial copy are in `site_settings` and `site_sections`. Edit them in **Settings & Content**. The seeded product imagery uses verified Unsplash image URLs; replace any image through the catalog or customizer upload field.

## Validation notes

- `node --check` passed for all five JavaScript files. A JavaScript PHP parser successfully parsed all 40 PHP files; a PHP CLI is unavailable here, so `php -l` and PHP runtime execution were not performed.
- A MySQL-dialect parser parsed all 54 migration statements and 64 fresh-schema statements after omitting the valid `SET NAMES` line unsupported by that parser. A source SQL scan parsed 312 of 351 database-call sites; 38 contain dynamic SQL fragments and one metadata query is unsupported by the parser. No missing columns were reported in the parsed statements; dynamic `IN` lists, branch filters, ordering, and table names were manually reviewed as allowlisted or placeholder-generated. This is static syntax validation only; no MySQL/MariaDB server was available, so neither schema file was imported or executed.
- The fresh schema has 38 InnoDB tables, no native JSON columns or foreign-key declarations, and LONGTEXT payload fields. The 16 tables created by the migration have matching column names to the fresh schema. Migration statements and the payment-summary backfill were parser-checked, but compatibility with a live legacy database remains unverified.
- A corrected include scan found all 95 literal `__DIR__` include targets; a form scan found 60 POST forms and no likely CSRF-field omissions. The audit also rechecked subfolder-aware `BASE_URL` construction, UTF-8/Taka handling, role guards, and output escaping at source level.
- The branch, cashbook, HR/payroll, approvals, reports/exports, dashboard, POS, checkout, backup generation/restoration, and invoice print workflows have not had database-backed runtime or integration tests. Validate the migration on a backup/clone and exercise role access, branch scoping, cash balances, approval flows, payroll payouts, backup restore, and A4/thermal printing before production use.

For a production launch, use HTTPS, least-privilege database credentials, scheduled backups, monitored error logging, and a deployment-specific security review. Treat the seeded administrator credentials and demo customer/order/product data as public. Change or replace them while the site is access-restricted before public launch. The contact form includes a hidden honeypot and a limit of five accepted submissions per source IP in a 15-minute window; shared users behind the same public IP share that limit. This is lightweight spam friction, not a substitute for a dedicated abuse-control service.
