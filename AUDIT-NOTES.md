# NexaTech Retail OS — six-area self-audit

**Audit date:** 11 December 2026  
**Scope:** Existing PHP 8.x / MySQL or MariaDB retail system, shared-hosting deployment, English UI, Bangladesh Taka (৳), branch-scoped inventory, consolidated owner reporting, operational cashbook, and owner-managed HR/payroll.

This is a strict source/static audit with targeted corrections. It is **not** a claim of defect-free software or a production certification. PHP/MySQL runtime testing was not available in this workspace.

## Six-area checklist

| Area | Status | Findings / verification |
|---|---|---|
| 1. Schema and SQL | **FIXED · static PASS** | Fresh schema has 38 InnoDB tables, no native JSON columns, and no foreign-key declarations. JSON-like payload columns use LONGTEXT. The migration drops 26 legacy FK constraints, adds branch/cashbook/ERP tables, and backfills payment summaries. SQL parser accepted all 64 fresh-schema and 54 migration statements (after omitting the valid `SET NAMES` line unsupported by the parser). The 16 tables created in the migration have matching column names to the fresh schema. A seeded sale-item total was corrected from 66,700 to 66,800; arithmetic checks now reconcile both seeded sales, all three sale lines, and all three receipt rows. A live legacy-database import was not possible; confirm the named legacy constraints exist before applying the one-time migration. |
| 2. PHP, routing, encoding, and Taka | **STATIC PASS** | Cached PHP AST parser accepted all 40 PHP files; `node --check` accepted all 5 JavaScript files. A corrected source scan resolved all 95 literal `__DIR__` include targets. Root/subfolder `BASE_URL`, UTF-8 handling, Taka formatting, and `mb_substr`/`iconv` fallbacks were reviewed in source. This is not PHP CLI lint or request/runtime verification. |
| 3. RBAC and web security | **FIXED · source PASS** | `require_admin()` refreshes role/activation from the database on each request and rejects staff from admin pages outside an explicit POS/sales/orders/warranty/invoice/branch-stock allowlist. `require_owner()` explicitly denies staff. Staff navigation hides dashboard, purchase, expense, cashbook, reporting, HR/payroll, approvals, settings, security, and backup links; direct requests to protected admin routes are also guarded. A source scan found `csrf_field()` in all 60 detected POST forms. PDO native prepares, output escaping, session flags, login throttling, and server-side branch assignment were reviewed. These regex/source checks do not replace penetration, browser, or role-matrix tests. |
| 4. Retail workflows and invoices | **FIXED · source/static PASS** | POS recalculates totals server-side from current product prices and branch stock; validates discounts, split/partial receipts, due/customer details, available serials, and trade-in allowance inside the sale transaction. Exact SKU/barcode/available-serial matches are ranked for scan-to-add. Payment and due summaries are backfilled; cash/due ledgers use idempotent source keys. Due collection recalculates remaining balance under a sale lock and posts receipt, customer-ledger, and cash-ledger entries. Purchase receipt now allocates invoice discounts proportionally across lines for weighted buying-cost updates; purchase VAT remains separately recorded on the header and excluded from product cost. Reports allocate sale-level cart discounts and trade-in allowances across product lines. Invoices include payment/warranty/serial/trade-in details, with A4 and 80 mm thermal styles. No interactive POS, database workflow, or physical print test ran. |
| 5. Branch scope, cashbook, expense guards, and backup | **FIXED · static PASS / restore unverified** | Staff use only their assigned active branch; owners can select branches, and consolidated reports include inactive-branch history. Cashbook totals combine sale receipts, expenses, manual entries, transfers, and closings; expense/manual/transfer outflows check account balances under row locks. The pure-PHP SQL backup quotes values, hex-encodes binary fields, streams rows, closes metadata cursors, and now detects short/failed writes before sending. Delivered SQL declares no views, triggers, procedures, functions, or events; the backup exports base tables only, so inspect a live upgraded database for any externally added objects. No generated backup was restored or imported here. |
| 6. Audited package | **PASS** | Rebuilt `/home/user/NexaTech-Retail-OS.zip` after all source and documentation edits. Its 61-file manifest matches the project and the ZIP integrity test passed. |

## Confirmed corrections in this audit

- Repaired the seeded sale line whose stored total did not equal quantity × unit price less item discount.
- Completed idempotent backfills for legacy sale payment summaries and corresponding cashbook receipts; preserved an owner-selected non-Cash default account and use Cash as fallback.
- Corrected management product sales totals to allocate sale-level discounts and trade-in allowance proportionally across lines.
- Prioritized exact SKU/barcode/available-serial matches in POS search and return the matching serial for scan-to-add.
- Prevented already-locked accounts from accumulating repeated failed-login counters; released the backup metadata cursor explicitly.
- Allocated invoice-level purchase discounts across received item lines when updating weighted buying cost. Purchase VAT remains on the invoice header, not added to product cost.
- Made backup stream writes fail closed on short/failed writes and checked stream finalization before returning a download.
- Retained InnoDB for transaction and row-lock safety; removed strict FK dependencies from the fresh schema and kept JSON-like payloads as LONGTEXT.

## Static validation details

- PHP AST parsing: **40/40 files accepted**. PHP CLI and `php -l` are unavailable.
- JavaScript syntax: **5/5 files passed** `node --check`.
- SQL syntax: **64 fresh-schema + 54 migration statements parsed**; four selected edited SQL queries also parsed.
- PHP SQL scan: **351 call sites; 312 parsed, 38 dynamic/encapsed expressions unresolved, and 1 parser limitation**. The parser rejects valid MySQL `SHOW FULL TABLES WHERE Table_type='BASE TABLE'`. No missing-column references were reported among the parsed subset; this does not validate the unresolved statements against a live schema.
- Include/form scans: **95/95** literal `__DIR__` targets resolve; **60/60** detected POST forms include `csrf_field()`.
- Schema scan: **38/38** fresh tables use InnoDB; 0 native JSON columns; 0 fresh-schema FK declarations. The migration creates 16 tables whose column names match those in the fresh schema.
- Seed checks: both demo sales reconcile subtotal, item totals, cost, gross profit, total, paid amount, and due against the associated rows.

## Limits and deployment cautions

No PHP CLI, MySQL/MariaDB server, or Composer CLI is available here. No import, migration, integration, role-isolation, concurrent-stock/cash, backup-restore, browser, or physical-print test has run. The 38 unresolved/dynamic SQL call sites are not covered by the parser, and the one-time migration's named legacy FK drops need confirmation against the actual existing database. The backup format captures base tables and rows, not externally added views/triggers/routines/events. The seeded demo credential remains `admin@nexatech.com` / `Admin@1234`; the application does not force password rotation, so change it while access is restricted before public deployment.

Before production use, run PHP lint and database-backed smoke/integration tests on a protected staging copy; verify migration against the actual legacy schema, staff/owner access, branch scoping, cash balance races, purchase discount costing policy, payroll and dues, backup restore, and A4/thermal output. Do not treat this checklist as a guarantee of zero defects.
