# Database Schema & Entity-Relationship Architecture

**NexaTech Retail OS** runs on **38 normalized InnoDB tables** (utf8mb4_unicode_ci) designed to maintain strict financial integrity, branch-level stock isolation, and serial/IMEI traceability.

## Core Entity Relationship Flow

```mermaid
erDiagram
    BRANCHES ||--o{ USERS : assigns
    BRANCHES ||--o{ BRANCH_STOCK : holds
    BRANCHES ||--o{ SALES : processes
    BRANCHES ||--o{ CASHBOOK_ENTRIES : records

    CATEGORIES ||--o{ PRODUCTS : classifies
    PRODUCTS ||--o{ BRANCH_STOCK : stocked_in
    PRODUCTS ||--o{ PRODUCT_SERIALS : tracks_imei
    PRODUCTS ||--o{ SALE_ITEMS : sold_as

    CUSTOMERS ||--o{ SALES : places
    SALES ||--o{ SALE_ITEMS : contains
    SALES ||--o{ SALE_PAYMENTS : settled_by
    SALE_ITEMS ||--o{ WARRANTY_CLAIMS : covered_under

    SUPPLIERS ||--o{ PURCHASES : supplies
    PURCHASES ||--o{ PURCHASE_ITEMS : details

    USERS ||--o{ ATTENDANCE_LOGS : logs
    USERS ||--o{ PAYROLL_RECORDS : paid_via
    USERS ||--o{ AUDIT_LOGS : audited_in
```

## Domain Table Groups (38 Tables)

1. **Identity, Access & Governance:** users, branches, settings, cms_banners, cms_menus, audit_logs, login_attempts
2. **Catalog & Serialized Inventory:** categories, brands, products, branch_stock, product_serials, stock_transfers, stock_transfer_items, stock_audits, stock_audit_items
3. **Procurement & Suppliers:** suppliers, purchases, purchase_items, supplier_payments
4. **POS, Omnichannel Orders & Trade-In:** customers, sales, sale_items, sale_payments, trade_ins, online_orders, online_order_items, coupons
5. **After-Sales & Warranty:** warranty_claims, warranty_logs, sale_returns, sale_return_items
6. **Financials, Cashbook & HR/Payroll:** expense_categories, expenses, cashbook_entries, attendance_logs, leave_requests, payroll_records

## Key Accounting & Integrity Rules
- **Weighted Average Costing:** On purchase receipt, product buying cost updates dynamically based on existing stock valuation plus incoming batch cost.
- **IMEI/Serial Locking:** Serialized items transition strictly through states (in_stock -> sold -> warranty_in / replaced), preventing duplicate billing.
- **Consolidated Net Profit:** Calculated directly from realized sale gross margins minus branch-scoped operating expenses and approved payroll payouts.