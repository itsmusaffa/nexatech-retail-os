# NexaTech Retail OS

A cohesive PHP 8 + MySQL retail ERP and storefront build for a Bangladesh technology retailer. The storefront, product catalog, invoices, and store identity are database-driven; `database.sql` contains the schema and a relational demo seed with 14 products, eight categories, suppliers, purchases, sales, stock movements, serials, expenses, hero slides, offers, and site content.

## Requirements

- PHP 8.0+ with `pdo_mysql`, `fileinfo`, and a web server configured to execute PHP.
- MySQL 8+ or MariaDB 10.6+.
- HTTPS in production. The application marks session cookies `Secure` when HTTPS is active.
- Writable `assets/uploads/` for authenticated image uploads.

## Install

1. Create/import the database with a MySQL account that has database creation privileges:

   ```sh
   mysql -u root -p < database.sql
   ```

2. Configure the connection using environment variables, or adjust the development defaults in `config/db.php`:

   ```text
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=nexatech_retail_os
   DB_USERNAME=your_database_user
   DB_PASSWORD=your_database_password
   APP_TIMEZONE=Asia/Dhaka
   ```

3. Point the web server document root at this project directory. `BASE_URL` is inferred from the requested script for root and subfolder deployments. Apache installations use the included `.htaccess`; for Nginx, independently deny direct access to `config/`, `includes/`, `database.sql`, and dotfiles.

4. Grant the web-server user write access to `assets/uploads/` (for example, `0750`, with the correct owner). Uploaded images are restricted to matching JPG/JPEG, PNG, or WebP extension and MIME pairs, capped at 8 MB, and stored under random filenames. The upload directory denies PHP-like file execution.

5. Browse to `/auth/login.php`.

   **Demo administrator:** `admin@nexatech.com` / `Admin@1234`

   Use **One-Click Fill Admin Demo** on the sign-in page to populate the fields. Change the demo password immediately from **Settings & Content → Change sign-in password** before exposing the application to a network.

## Included workflows

- Editorial storefront with database-driven hero carousel, category and product discovery, Ajax search, offers, cart, guest checkout, contact submissions, stock states, and responsive light/dark theme.
- Authenticated administration with date-filtered executive KPIs and charts, product and taxonomy CRUD, bulk/IMEI stock control, a stock-movement ledger, weighted-average purchase receiving, supplier directory, POS with line/cart discounts and split payments, invoices, web-order confirmation/fulfillment, warranty/repair/return/replacement claim intake and status workflow, expenses, theme/content customizer, and audit/security activity.
- The storefront checkout creates a pending order using the database-configured checkout method. An administrator confirms it, allocating inventory and creating an invoice. External payment-gateway processing and automated cash refunds are not configured; POS payment methods are recorded in the sale ledger, and refund requests are tracked as service claims for staff settlement.

## Security controls in the build

- PDO native prepared statements with emulated prepares disabled, strict output escaping, per-session cryptographically random CSRF tokens on POST forms, and strict image upload checks.
- Hardened session cookies (`HttpOnly`, `SameSite=Strict`, conditional `Secure`), strict session mode, ID rotation on sign-in, bcrypt password verification and password-change hashing, and five-failure / 15-minute IP and account throttling.
- Audit events include IP address and timestamp for administrator sign-in/out, price changes, stock adjustments, purchases, sales, deletions, and settings/content changes.

## Database-driven content

Core store identity, contact/location, accent, currency, VAT, low-stock threshold, announcement, footer details, navigation, hero slides, offers, and editorial copy are in `site_settings` and `site_sections`. Edit them in **Settings & Content**. The seeded product imagery uses verified Unsplash image URLs; replace any image through the catalog or customizer upload field.

## Validation notes

- All 32 PHP files passed `-l` using the PHP WebAssembly CLI (PHP 8.5.13); the source also parsed with a PHP 8.0-compatible parser.
- All three JavaScript files passed `node --check`.
- The SQL file parsed as 42 MySQL statements, and the 31 seeded Unsplash image URLs returned HTTP 200 with `image/jpeg` during HEAD checks.
- A MySQL server was not available in the build sandbox, so `database.sql` was not imported and DB-backed browser workflows still need integration testing in the target environment.

For a production launch, use HTTPS, least-privilege database credentials, scheduled backups, monitored error logging, and a deployment-specific security review. The demo account and demo products are intentionally included for local evaluation and should be changed or removed for live operations.
