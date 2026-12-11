<div align="center">

# NexaTech Retail OS
### Enterprise Retail Shop ERP & Dynamic E-Commerce Platform

[![PHP Version](https://img.shields.io/badge/PHP-8.0%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8.0%2B%20%7C%20MariaDB-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Security](https://img.shields.io/badge/Security-PDO%20%7C%20CSRF%20%7C%20XSS-2ea44f?style=for-the-badge)](https://owasp.org/)
[![License](https://img.shields.io/badge/License-MIT-b58a52?style=for-the-badge)](LICENSE)

**A unified, zero-dependency retail automation suite and editorial storefront engineered for technology and mobile retailers in Bangladesh (`৳ BDT`).**

[Features](#-core-modules--workflows) • [Architecture](#-system-architecture) • [Screenshots](#-interface-preview) • [Quick Start](#-quick-installation) • [Security](#-security-architecture)

</div>

---

## 📋 Overview

**NexaTech Retail OS** bridges the gap between customer-facing e-commerce and back-office retail operations inside a lightweight, high-performance **PHP 8 + MySQL** architecture. Every storefront banner, category, offer, stock badge, and printable invoice template is dynamically driven from a **38-table normalized database**—eliminating hardcoded content and third-party framework bloat.

### ✨ Key Architectural Highlights
* **38 Normalized InnoDB Tables (`utf8mb4_unicode_ci`):** Full support for multi-branch stock isolation, individual IMEI/serial allocation, consolidated branch cashbooks, and automated COGS/net profit accounting.
* **Strict Role-Based Access Control (`admin` vs. `staff`):** Route- and query-level isolation separating owner-only financials, payroll, and system backups from branch POS and order fulfillment.
* **Zero-Config Environment Detection:** Dynamically resolves `BASE_URL` across root domains, local subfolders (XAMPP/Laragon), and shared hosting environments (cPanel & InfinityFree).

---

## 🏗 System Architecture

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
