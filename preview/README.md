# Visual preview

Run `node preview/server.js` from the project root, then open `http://localhost:4173` in a browser.

This preview is a static, read-only rendering of the storefront plus a sample admin ERP overview with branch comparison, cashbook, people/attendance, payroll, approvals, and report panels. It reuses the project's CSS and JavaScript, and its storefront search and bag interactions run in the browser. It does **not** execute PHP, connect to MySQL, save orders, generate real CSV exports, process checkout, or authenticate administrators. Figures are illustrative; use the root PHP application plus a MySQL database for real workflows.
