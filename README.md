<div align="center">

# NexaTech Retail OS
### Enterprise Retail Shop ERP & Dynamic E-Commerce Platform

[![PHP Version](https://img.shields.io/badge/PHP-8.0%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8.0%2B%20%7C%20MariaDB-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Security](https://img.shields.io/badge/Security-PDO%20%7C%20CSRF%20%7C%20XSS-2ea44f?style=for-the-badge)](https://owasp.org/)
[![License](https://img.shields.io/badge/License-MIT-b58a52?style=for-the-badge)](LICENSE)

**A unified, zero-dependency retail automation suite and editorial storefront engineered for technology and mobile retailers in Bangladesh (BDT).**

[Features](#-core-modules--workflows) • [Architecture](#-system-architecture) • [Screenshots](#-interface-preview) • [Quick Start](#-quick-installation) • [Security](#-security-architecture)

</div>

---

## Overview

**NexaTech Retail OS** bridges the gap between customer-facing e-commerce and back-office retail operations inside a lightweight, high-performance **PHP 8 + MySQL** architecture. Every storefront banner, category, offer, stock badge, and printable invoice template is dynamically driven from a **38-table normalized database**—eliminating hardcoded content and third-party framework bloat.

### Key Architectural Highlights
* **38 Normalized InnoDB Tables (utf8mb4_unicode_ci):** Full support for multi-branch stock isolation, individual IMEI/serial allocation, consolidated branch cashbooks, and automated COGS/net profit accounting.
* **Strict Role-Based Access Control (admin vs. staff):** Route- and query-level isolation separating owner-only financials, payroll, and system backups from branch POS and order fulfillment.
* **Zero-Config Environment Detection:** Dynamically resolves BASE_URL across root domains, local subfolders (XAMPP/Laragon), and shared hosting environments (cPanel & InfinityFree).

---

## System Architecture

```mermaid
graph TD
    subgraph Client Layer
        A[Editorial Storefront] -->|Ajax / Cart / Checkout| C[API & Controller Layer]
        B[Branch POS & Admin ERP] -->|Barcode / IMEI / Ledger| C
    end

    subgraph Security & Middleware
        C --> D{Auth & RBAC Guard}
        D -->|CSRF + Rate Limiter| E[PDO Prepared Statements]
    end

    subgraph Data Layer
        E --> F[(MySQL 8.0 - 38 InnoDB Tables)]
        E --> G[Sandboxed Uploads & Audit Logs]
    end
```

---

## Interface Preview

| Editorial Storefront (Light/Dark) | Smart Branch POS Terminal |
| :---: | :---: |
| ![Storefront Preview](assets/screenshots/storefront.png) | ![POS Terminal](assets/screenshots/pos.png) |
| **Owner Financial & Net Profit Dashboard** | **A4 & 80mm Thermal Invoice Engine** |
| ![Admin Dashboard](assets/screenshots/dashboard.png) | ![Invoice Preview](assets/screenshots/invoice.png) |

---

## Core Modules & Workflows

| Module | Key Capabilities |
| :--- | :--- |
| **Editorial Storefront** | Database-driven hero carousel, category & product discovery, real-time Ajax search, flash offers, persistent cart, guest checkout, and smooth Light/Dark theme switching. |
| **Smart POS & Invoicing** | Barcode/SKU/IMEI scan-to-add, split/partial payments, customer due ledger, device trade-in allowances, and dual-mode printable **A4 & 80mm thermal** invoices. |
| **Multi-Branch Inventory** | Branch-scoped stock tracking, individual IMEI/Serial lifecycle, weighted average buying-cost calculation on purchase receipt, inter-branch transfers, and physical count audits. |
| **Financials & Cashbook** | Consolidated branch cashbook tracking sale receipts, micro-to-macro operating expenses, internal fund transfers, and **True Net Profit** (Gross Profit - Operating Expenses). |
| **Warranty & Returns** | End-to-end claim lifecycle (WR-0001) linked directly to original invoices and serial numbers for repairs, replacements, and service settlements. |
| **Owner-Managed HR & Payroll** | Staff profiles, daily attendance logs, leave approvals, and monthly payroll drafts with overtime, bonuses, deductions, and direct cashbook payout integration. |
| **100% Dynamic CMS** | Live customization of store identity, logo, contact details, currency (BDT), VAT %, low-stock thresholds, navigation menus, and hero sliders via Settings & Content. |

---

## Security Architecture

* **SQL Injection Immunity:** 100% native PDO prepared statements with PDO::ATTR_EMULATE_PREPARES => false.
* **CSRF & XSS Hardening:** Per-session cryptographically random CSRF tokens (random_bytes(32)) enforced across all state-changing POST requests alongside strict UTF-8 context-aware output escaping.
* **Authentication & Session Defense:** PASSWORD_BCRYPT hashing, HttpOnly + SameSite=Strict session cookies, session ID rotation on login, and a 5-attempt / 15-minute brute-force lockout mechanism.
* **Upload Sandboxing:** Strict MIME-type and extension inspection (fileinfo) capped at 8 MB, randomized filenames, and PHP script execution blocked via .htaccess inside assets/uploads/.
* **Immutable Audit Trail:** Detailed audit_logs capturing IP addresses, user agents, and timestamps for sign-ins, price modifications, stock adjustments, sales, deletions, and configuration updates.

---

## Quick Installation

### Prerequisites
* PHP 8.0 or higher (with pdo_mysql, fileinfo, mbstring, and gd extensions enabled)
* MySQL 8.0+ or MariaDB 10.4+
* Apache (with mod_rewrite enabled) or Nginx

### Setup Steps
1. **Clone the Repository**
```bash
git clone [https://github.com/MUSAFFA24103069/nexatech-retail-os.git](https://github.com/MUSAFFA24103069/nexatech-retail-os.git)
cd nexatech-retail-os
```
2. **Initialize the Database**
   * Create an empty database using utf8mb4_unicode_ci collation.
   * Import database.sql via phpMyAdmin or CLI. (For upgrading existing installations, run migration.sql instead.)
3. **Configure Database Credentials**
   * Open config/db.php and update database host, name, user, and password.
4. **Set Directory Permissions & Launch**
   * Ensure assets/uploads/ is writable (chmod 0755 assets/uploads/).
   * Navigate to /auth/login.php in your browser.

---

## Demo Credentials

> **Security Warning:** Immediately update the default administrator credentials via **Settings & Content -> Change Sign-In Password** before deploying to a live server.

| Role | Email | Password | Access Scope |
| :--- | :--- | :--- | :--- |
| **Owner (admin)** | admin@nexatech.com | Admin@1234 | Full ERP, Financials, HR/Payroll, CMS Settings, Security & Backups |

---

## Project Structure

```text
nexatech-retail-os/
├── admin/               # Owner & Staff ERP workspace (Dashboard, POS, Inventory, HR, Reports)
├── api/                 # JSON endpoints for Ajax search, cart mutations, and POS lookup
├── assets/              # Modular CSS, Vanilla JS, screenshots/, and sandboxed uploads/
├── auth/                # Rate-limited authentication, logout, and RBAC session guards
├── config/              # PDO database bootstrap, BASE_URL auto-detection, and security helpers
├── docs/                # Security audit notes and technical documentation
├── includes/            # Reusable UI components, header/footer layouts, and invoice templates
├── preview/             # Standalone Node.js read-only UI preview server & static showcases
├── database.sql         # Complete 38-table schema + realistic Bangladesh retail seed data
├── migration.sql        # Non-destructive schema upgrade script for existing deployments
└── index.php            # Dynamic customer storefront entry point
```

---

<div align="center">
  <sub>Built with PHP 8, MySQL, and Vanilla JS · Engineered by <a href="[https://github.com/MUSAFFA24103069](https://github.com/MUSAFFA24103069)">MUSAFFA24103069</a></sub>
</div>