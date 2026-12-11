<div align="center">

# NexaTech Retail OS
### Enterprise Retail Shop ERP & Dynamic E-Commerce Platform

![PHP](https://shields.io)
![MySQL](https://shields.io)
![Security](https://shields.io)
![Currency](https://shields.io)

*A complete, database-driven retail shop automation and editorial storefront engineered for technology and mobile retailers in Bangladesh.*

</div>

---

## Overview

**NexaTech Retail OS** unifies a modern, responsive customer storefront with a full-scale back-office **Retail ERP** inside a zero-dependency **PHP 8 + MySQL** stack. Every store identity element, slider, offer, stock status, and invoice template is dynamically controlled from the database with zero hardcoded content.

### Key Highlights
- **38 Normalized InnoDB Tables** (`utf8mb4_unicode_ci`) supporting multi-branch operations, serial/IMEI allocation, consolidated cashbooks, and automated profit accounting.
- **Role-Based Workspace (`admin` vs. `staff`):** Strict route and query-level isolation separating owner-only financial/HR controls from branch POS and fulfillment staff.
- **Zero-Config Path Detection:** Automatically infers `BASE_URL` for root domains, subfolders, or shared hosting environments (InfinityFree & cPanel).

---

## Core Modules & Workflows

| Module | Key Capabilities |
| :--- | :--- |
| **Editorial Storefront** | Database-driven hero carousel, category & product discovery, real-time Ajax search, offers, cart, guest checkout, and responsive Light/Dark theme. |
| **Smart POS & Invoicing** | Barcode/SKU/IMEI scan-to-add, split/partial payments, customer due ledger, device trade-in allowances, and printable **A4 & 80mm thermal invoices**. |
| **Multi-Branch Inventory** | Branch-scoped stock tracking, individual **IMEI/Serial tracking**, weighted buying-cost calculation on purchase receipt, stock transfers, and physical count audits. |
| **Financials & Cashbook** | Consolidated branch cashbook tracking sale receipts, micro-to-macro operating expenses, internal transfers, and **True Net Profit** (`Gross Profit - Expenses`). |
| **Warranty & Returns** | End-to-end claim lifecycle (`WR-0001`) linked to invoices and serial numbers for repairs, replacements, and service settlements. |
| **Owner-Managed HR & Payroll** | Staff profiles, attendance tracking, leave approvals, and payroll drafts with overtime, bonuses, deductions, and cashbook payout integration. |
| **100% Dynamic CMS** | Live customization of store name, logo, contact info, currency (`৳`), VAT %, low-stock thresholds, navigation, and hero banners via **Settings & Content**. |

---

## Security Architecture

- **SQL Injection Immunity:** 100% native PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES => false`.
- **CSRF & XSS Hardening:** Per-session cryptographically random CSRF tokens (`random_bytes(32)`) across all `POST` forms and strict `UTF-8` output escaping.
- **Authentication & Session Defense:** `PASSWORD_BCRYPT` hashing, `HttpOnly` + `SameSite=Strict` cookies, session ID rotation on sign-in, and **5-attempt / 15-minute brute-force rate limiting**.
- **Upload Sandboxing:** Strict MIME-type and extension verification (`fileinfo`) capped at 8 MB, randomized filenames, and PHP execution disabled inside `assets/uploads/`.
- **Audit Trail:** Comprehensive `audit_logs` recording IP addresses and timestamps for sign-ins, price edits, stock adjustments, sales, deletions, and configuration changes.

---

## Quick Installation

1. **Create Database:** Create an empty MySQL/MariaDB database (`utf8mb4_unicode_ci`) and import **`database.sql`** once via `phpMyAdmin` or CLI. *(For existing installations, run `migration.sql` instead.)*
2. **Configure Connection:** Update credentials in **`config/db.php`** (`$dbHost`, `$dbName`, `$dbUser`, `$dbPass`).
3. **Permissions & Launch:** Ensure `assets/uploads/` is writable (`0755`) and open `/auth/login.php`.

---

## Demo Credentials

> **Security Notice:** Change the default password immediately from **Settings & Content -> Change sign-in password** before deploying publicly.

| Role | Email | Password | Access Scope |
| :--- | :--- | :--- | :--- |
| **Owner (`admin`)** | `admin@nexatech.com` | `Admin@1234` | Full ERP, Financials, HR/Payroll, Settings, Security & Backups |

---

## Project Structure

```text
nexatech-retail-os/
├── admin/               # Owner & Staff ERP workspace (Dashboard, POS, Inventory, HR, Reports)
├── api/                 # Ajax search, cart, and POS endpoints
├── assets/              # Stylesheets, modular JS, and sandboxed uploads/ directory
├── auth/                # Rate-limited login, logout, and session guards
├── config/              # PDO database bootstrap, BASE_URL inference, and security helpers
├── includes/            # Shared UI components, header/footer layouts, and invoice templates
├── preview/             # Standalone Node.js read-only UI preview server (port 4173)
├── database.sql         # Complete 38-table schema + realistic Bangladesh retail demo seed
├── migration.sql        # Non-destructive upgrade script for existing deployments
└── index.php            # Dynamic customer storefront entry point
```

---

<div align="center">
  <sub>Built with PHP 8, MySQL, and Vanilla JS · Engineered by <a href="https://github.com">MUSAFFA24103069</a></sub>
</div>
