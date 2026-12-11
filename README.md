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

   On shared hosting, select the new database in phpMyAdmin and import `database.sql` once into that empty database. Do not import this demo seed over an existing store database.

2. Configure the connection using environment variables, or replace the development defaults in `config/db.php` with the database host, name, user, and password supplied by your host:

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

   **Local evaluation only:** `admin@nexatech.com` / `Admin@1234`. Enter these credentials manually; the sign-in page does not embed or autofill the password. Change the seeded password from **Settings & Content → Change sign-in password** while access is restricted, before exposing the application to a network.

## Visual preview

For a quick, read-only look at the storefront and sample admin dashboard, run `node preview/server.js` from the project root. The preview binds port 4173 and uses sample browser-side data; it is not the PHP/MySQL application and does not process orders or authenticate users. See `preview/README.md`.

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

- The earlier baseline passed PHP WebAssembly lint (PHP 8.5.13) and a PHP 8.0-compatible parser for all 32 PHP files. The current sandbox has no PHP CLI, so the latest PHP edits could not be linted here.
- All five application and preview JavaScript files passed `node --check` after the latest edits.
- The earlier SQL baseline parsed as 42 MySQL statements, and 31 seeded Unsplash image URLs returned HTTP 200 with `image/jpeg`. The current SQL was made importable into a host-selected database; source checks confirm it contains no executable `CREATE DATABASE` or `USE` statement and includes the contact-throttle index. A MySQL server and SQL parser were not available for re-import/re-parse in this sandbox.
- A MySQL server was not available, so `database.sql` was not imported and DB-backed browser workflows still need integration testing in the target environment.

For a production launch, use HTTPS, least-privilege database credentials, scheduled backups, monitored error logging, and a deployment-specific security review. Treat the seeded administrator credentials and demo customer/order/product data as public. Change or replace them while the site is access-restricted before public launch. The contact form includes a hidden honeypot and a limit of five accepted submissions per source IP in a 15-minute window; shared users behind the same public IP share that limit. This is lightweight spam friction, not a substitute for a dedicated abuse-control service.
