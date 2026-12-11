<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$admin_page_title = 'Sales & invoices';
$pdo = db();
$branch = current_branch($pdo);
$branchId = (int)$branch['id'];
$error = '';
$methods = payment_options();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        if ((string)($_POST['action'] ?? '') !== 'collect_due') { throw new RuntimeException('Choose a valid sales action.'); }
        $saleId = max(0, (int)($_POST['sale_id'] ?? 0));
        $amount = amount_value($_POST['amount'] ?? '');
        $method = trim((string)($_POST['method'] ?? ''));
        $reference = trim((string)($_POST['reference'] ?? ''));
        $customerName = trim((string)($_POST['customer_name'] ?? ''));
        $customerPhone = trim((string)($_POST['customer_phone'] ?? ''));
        if ($saleId < 1 || $amount === null || $amount <= 0 || !in_array($method, $methods, true) || strlen($reference) > 120) {
            throw new RuntimeException('Enter a valid collection amount, payment method, and reference.');
        }
        if ($customerName === '' || strlen($customerName) > 180 || $customerPhone === '' || strlen($customerPhone) > 60) {
            throw new RuntimeException('Customer name and phone are required to collect an outstanding balance.');
        }

        $pdo->beginTransaction();
        $saleLock = $pdo->prepare("SELECT id,customer_id,branch_id,web_order_id,invoice_number,total,status FROM sales WHERE id=? AND branch_id=? LIMIT 1 FOR UPDATE");
        $saleLock->execute([$saleId,$branchId]);
        $sale = $saleLock->fetch();
        if (!$sale || $sale['status'] !== 'completed') { throw new RuntimeException('This completed invoice could not be found.'); }
        $customerUpsert = $pdo->prepare('INSERT INTO customers (name,phone) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id),name=VALUES(name)');
        $customerUpsert->execute([$customerName,$customerPhone]);
        $customerId = (int)$pdo->lastInsertId();
        if ($customerId < 1) { throw new RuntimeException('The customer record could not be saved.'); }

        $paidStmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM sale_payments WHERE sale_id=?');
        $paidStmt->execute([$saleId]);
        $paidBefore = round((float)$paidStmt->fetchColumn(), 2);
        $total = round((float)$sale['total'], 2);
        $balanceBefore = round(max(0, $total - $paidBefore), 2);
        if ($balanceBefore <= 0 || $amount > $balanceBefore) { throw new RuntimeException('The collection exceeds this invoice’s remaining balance. Refresh the ledger and try again.'); }
        $paidAfter = round($paidBefore + $amount, 2);
        $balanceAfter = round(max(0, $total - $paidAfter), 2);
        $paymentStatus = $balanceAfter <= 0.009 ? 'paid' : ($paidAfter > 0 ? 'partial' : 'unpaid');
        $admin = admin_user();

        $paymentInsert = $pdo->prepare('INSERT INTO sale_payments (sale_id,method,amount,reference,paid_at) VALUES (?,?,?,?,NOW())');
        $paymentInsert->execute([$saleId,$method,$amount,$reference ?: null]);
        $paymentId = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE sales SET customer_id=?,paid_amount=?,due_amount=?,payment_status=? WHERE id=?')->execute([$customerId,$paidAfter,$balanceAfter,$paymentStatus,$saleId]);
        if ($sale['web_order_id'] !== null) {
            $pdo->prepare('UPDATE web_orders SET payment_status=? WHERE id=?')->execute([$paymentStatus,(int)$sale['web_order_id']]);
        }
        $accountId = ensure_cash_account($pdo,(int)$sale['branch_id'],$method,(int)$admin['id']);
        $pdo->prepare("INSERT INTO cash_ledger (branch_id,account_id,flow_type,source_type,source_id,amount,method,reference,note,created_by,created_at) VALUES (?,?, 'inflow','sale_payment',?,?,?,?,?,?,NOW())")
            ->execute([(int)$sale['branch_id'],$accountId,$paymentId,$amount,$method,$reference ?: null,'Due collection for ' . $sale['invoice_number'] . '.',(int)$admin['id']]);

        // Idempotently add this legacy invoice and its existing receipts to the customer ledger.
        $ledgerSale = $pdo->prepare("INSERT IGNORE INTO customer_due_ledger (customer_id,branch_id,sale_id,entry_type,debit,credit,description,created_by,occurred_at,source_type,source_id) SELECT ?,s.branch_id,s.id,'sale',s.total,0,CONCAT('Invoice ',s.invoice_number,' charged.'),?,s.sold_at,'sale',s.id FROM sales s WHERE s.id=?");
        $ledgerSale->execute([$customerId,(int)$admin['id'],$saleId]);
        $ledgerPayments = $pdo->prepare("INSERT IGNORE INTO customer_due_ledger (customer_id,branch_id,sale_id,entry_type,debit,credit,method,reference,description,created_by,occurred_at,source_type,source_id) SELECT ?,s.branch_id,sp.sale_id,'payment',0,sp.amount,sp.method,sp.reference,CONCAT('Payment recorded for ',s.invoice_number,'.'),?,sp.paid_at,'payment',sp.id FROM sale_payments sp JOIN sales s ON s.id=sp.sale_id WHERE sp.sale_id=?");
        $ledgerPayments->execute([$customerId,(int)$admin['id'],$saleId]);
        $pdo->prepare('UPDATE customer_due_ledger SET customer_id=?,branch_id=? WHERE sale_id=?')->execute([$customerId,(int)$sale['branch_id'],$saleId]);
        audit('due_collected','sale',$saleId,'Collected ' . number_format($amount,2) . ' ' . $method . ' against ' . $sale['invoice_number'] . '. Remaining balance ' . number_format($balanceAfter,2) . '.');
        $pdo->commit();
        $balanceMessage = $balanceAfter > 0 ? 'The invoice still has a balance of ' . setting('currency_symbol','৳') . number_format($balanceAfter,2) . '.' : 'The invoice is paid in full.';
        flash_add('success','Payment recorded. ' . $balanceMessage);
        redirect('/admin/sales.php#customer-dues');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = ($exception instanceof RuntimeException && !($exception instanceof PDOException)) ? $exception->getMessage() : 'The payment could not be recorded. Confirm that the database migration has been applied and try again.';
    }
}

// Idempotently backfill this branch's legacy invoices and receipts into the ledgers.
$ledgerKey = 'customer_due_ledger_backfilled_branch_' . $branchId;
$ledgerMarker = $pdo->prepare('SELECT setting_value FROM site_settings WHERE setting_key=? LIMIT 1');
$ledgerMarker->execute([$ledgerKey]);
if ((string)$ledgerMarker->fetchColumn() !== '1') {
    try {
        $pdo->beginTransaction();
        $backfillSales = $pdo->prepare("INSERT IGNORE INTO customer_due_ledger (customer_id,branch_id,sale_id,entry_type,debit,credit,description,created_by,occurred_at,source_type,source_id) SELECT s.customer_id,s.branch_id,s.id,'sale',s.total,0,CONCAT('Invoice ',s.invoice_number,' charged.'),s.created_by,s.sold_at,'sale',s.id FROM sales s WHERE s.branch_id=? AND s.customer_id IS NOT NULL AND s.status='completed'");
        $backfillSales->execute([$branchId]);
        $backfillPayments = $pdo->prepare("INSERT IGNORE INTO customer_due_ledger (customer_id,branch_id,sale_id,entry_type,debit,credit,method,reference,description,created_by,occurred_at,source_type,source_id) SELECT s.customer_id,s.branch_id,sp.sale_id,'payment',0,sp.amount,sp.method,sp.reference,CONCAT('Payment recorded for ',s.invoice_number,'.'),s.created_by,sp.paid_at,'payment',sp.id FROM sale_payments sp JOIN sales s ON s.id=sp.sale_id WHERE s.branch_id=? AND s.customer_id IS NOT NULL AND s.status='completed'");
        $backfillPayments->execute([$branchId]);
        $backfillCash = $pdo->prepare("INSERT IGNORE INTO cash_ledger (branch_id,account_id,flow_type,source_type,source_id,amount,method,reference,note,created_by,created_at) SELECT s.branch_id,ca.id,'inflow','sale_payment',sp.id,sp.amount,sp.method,sp.reference,CONCAT('Payment recorded for invoice ',s.invoice_number,'.'),s.created_by,sp.paid_at FROM sale_payments sp JOIN sales s ON s.id=sp.sale_id JOIN cash_accounts ca ON ca.branch_id=s.branch_id AND ca.account_name=sp.method AND ca.is_active=1 WHERE s.branch_id=?");
        $backfillCash->execute([$branchId]);
        $pdo->prepare('UPDATE customer_due_ledger SET branch_id=? WHERE branch_id IS NULL AND sale_id IN (SELECT id FROM sales WHERE branch_id=?)')->execute([$branchId,$branchId]);
        $pdo->prepare("INSERT INTO site_settings (setting_key,setting_value,setting_group) VALUES (?,'1','system') ON DUPLICATE KEY UPDATE setting_value='1'")->execute([$ledgerKey]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        if ($error === '') { $error = 'The customer ledger could not be initialized. Apply migration.sql and refresh this page.'; }
    }
}

$range = (string)($_GET['range'] ?? '30d');
$to = date('Y-m-d');
$from = match ($range) {
    'today' => $to,
    'month' => date('Y-m-01'),
    'all' => '2000-01-01',
    default => date('Y-m-d', strtotime('-29 days')),
};
$search = trim((string)($_GET['q'] ?? ''));
$sql = "SELECT s.id,s.invoice_number,s.sold_at,s.channel,s.total,c.name AS customer_name,c.phone AS customer_phone,(SELECT COUNT(*) FROM sale_items si WHERE si.sale_id=s.id) AS item_count,COALESCE(p.amount_paid,0) AS amount_paid,GREATEST(0,s.total-COALESCE(p.amount_paid,0)) AS amount_due,CASE WHEN s.total-COALESCE(p.amount_paid,0)<=0.009 THEN 'paid' WHEN COALESCE(p.amount_paid,0)>0 THEN 'partial' ELSE 'unpaid' END AS payment_status FROM sales s LEFT JOIN customers c ON c.id=s.customer_id LEFT JOIN (SELECT sale_id,SUM(amount) AS amount_paid FROM sale_payments GROUP BY sale_id) p ON p.sale_id=s.id WHERE s.branch_id=? AND s.status='completed' AND s.sold_at >= ? AND s.sold_at < DATE_ADD(?, INTERVAL 1 DAY)";
$params = [$branchId,$from,$to];
if ($search !== '') { $sql .= ' AND (s.invoice_number LIKE ? OR c.name LIKE ? OR c.phone LIKE ?)'; $like = '%' . $search . '%'; array_push($params,$like,$like,$like); }
$sql .= ' ORDER BY s.sold_at DESC LIMIT 150';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sales = $stmt->fetchAll();

$dueSalesStmt = $pdo->prepare("SELECT s.id,s.invoice_number,s.sold_at,s.total,s.customer_id,c.name AS customer_name,c.phone AS customer_phone,COALESCE(p.amount_paid,0) AS amount_paid,GREATEST(0,s.total-COALESCE(p.amount_paid,0)) AS due_amount FROM sales s LEFT JOIN customers c ON c.id=s.customer_id LEFT JOIN (SELECT sale_id,SUM(amount) AS amount_paid FROM sale_payments GROUP BY sale_id) p ON p.sale_id=s.id WHERE s.branch_id=? AND s.status='completed' AND s.total-COALESCE(p.amount_paid,0)>0.009 ORDER BY s.sold_at ASC,s.id ASC");
$dueSalesStmt->execute([$branchId]);
$dueSales = $dueSalesStmt->fetchAll();
$customerBalancesStmt = $pdo->prepare('SELECT c.id,c.name,c.phone,COUNT(DISTINCT l.sale_id) AS invoice_count,SUM(l.debit-l.credit) AS balance FROM customer_due_ledger l JOIN customers c ON c.id=l.customer_id WHERE l.branch_id=? GROUP BY c.id,c.name,c.phone HAVING SUM(l.debit-l.credit)>0.009 ORDER BY balance DESC,c.name ASC');
$customerBalancesStmt->execute([$branchId]);
$customerBalances = $customerBalancesStmt->fetchAll();
$ledgerStmt = $pdo->prepare('SELECT l.*,c.name AS customer_name,c.phone AS customer_phone,s.invoice_number FROM customer_due_ledger l LEFT JOIN customers c ON c.id=l.customer_id LEFT JOIN sales s ON s.id=l.sale_id WHERE l.branch_id=? ORDER BY l.occurred_at DESC,l.id DESC LIMIT 80');
$ledgerStmt->execute([$branchId]);
$ledgerEntries = $ledgerStmt->fetchAll();
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Completed transactions</span><h1>Sales with a paper trail.</h1><p>Invoices, payment splits, outstanding balances, and customer due history.</p></div><a class="button button-primary" href="<?= e(url('/admin/pos.php')) ?>">Open point of sale <span>↗</span></a></div>
<?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<section class="panel customer-dues-panel" id="customer-dues"><div class="panel-heading"><div><span class="eyebrow">Customer receivables · <?= e($branch['name']) ?></span><h2>Due ledger</h2><p>Outstanding balances are calculated from invoices and posted payments; each collection is recorded in the sale, customer, and cash-flow ledgers.</p></div><span class="due-count-chip"><?= count($dueSales) ?> open invoice<?= count($dueSales) === 1 ? '' : 's' ?></span></div>
<div class="due-customer-grid"><?php foreach ($customerBalances as $customer): ?><article class="due-customer-card"><span class="eyebrow">Customer balance</span><strong><?= e($customer['name']) ?></strong><small><?= e($customer['phone'] ?: 'Phone required') ?> · <?= (int)$customer['invoice_count'] ?> invoice<?= (int)$customer['invoice_count'] === 1 ? '' : 's' ?></small><b><?= money($customer['balance']) ?></b></article><?php endforeach; ?><?php if ($customerBalances === []): ?><div class="panel-empty due-empty">No customer balances are outstanding.</div><?php endif; ?></div>
<div class="due-invoice-list"><div class="due-invoice-list-heading"><strong>Collect outstanding invoices</strong><span>Customer name and phone are required</span></div><?php foreach ($dueSales as $due): ?><article class="due-invoice-card"><div class="due-invoice-overview"><div><span class="eyebrow"><?= e($due['invoice_number']) ?></span><strong><?= e($due['customer_name'] ?: 'Customer not assigned') ?></strong><small><?= e($due['customer_phone'] ?: 'Add contact details below') ?> · <?= e(date('d M Y', strtotime((string)$due['sold_at']))) ?></small></div><div class="due-invoice-amounts"><span>Total <b><?= money($due['total']) ?></b></span><span>Paid <b><?= money($due['amount_paid']) ?></b></span><span class="due-amount">Due <b><?= money($due['due_amount']) ?></b></span></div><a class="text-link" href="<?= e(url('/admin/invoice.php?id=' . (int)$due['id'])) ?>">Invoice ↗</a></div><form method="post" action="<?= e(url('/admin/sales.php#customer-dues')) ?>" class="due-collect-form"><?= csrf_field() ?><input type="hidden" name="action" value="collect_due"><input type="hidden" name="sale_id" value="<?= (int)$due['id'] ?>"><div class="due-collect-contact"><label>Customer name<input name="customer_name" value="<?= e($due['customer_name'] ?? '') ?>" maxlength="180" required></label><label>Phone<input name="customer_phone" value="<?= e($due['customer_phone'] ?? '') ?>" maxlength="60" required></label></div><div class="due-collect-payment"><label>Collect now<input type="number" name="amount" min="0.01" max="<?= e(number_format((float)$due['due_amount'],2,'.','')) ?>" step="0.01" value="<?= e(number_format((float)$due['due_amount'],2,'.','')) ?>" required></label><label>Method<select name="method" required><?php foreach ($methods as $method): ?><option value="<?= e($method) ?>"><?= e($method) ?></option><?php endforeach; ?></select></label><label>Reference<input name="reference" maxlength="120" placeholder="Optional"></label><button class="button button-primary button-sm" type="submit">Record payment <span>↗</span></button></div></form></article><?php endforeach; ?><?php if ($dueSales === []): ?><div class="panel-empty">All recorded customer balances are settled.</div><?php endif; ?></div></section>
<section class="panel due-history-panel"><div class="panel-heading"><div><span class="eyebrow">Customer ledger entries</span><h2>Recent charges &amp; receipts</h2></div><span class="panel-period">Latest <?= count($ledgerEntries) ?> entries</span></div><?php if ($ledgerEntries === []): ?><div class="panel-empty">No customer ledger activity has been recorded yet.</div><?php else: ?><div class="responsive-table"><table><thead><tr><th>Date</th><th>Customer</th><th>Invoice</th><th>Entry</th><th class="align-right">Charge</th><th class="align-right">Payment</th></tr></thead><tbody><?php foreach ($ledgerEntries as $entry): ?><tr><td><?= e(date('d M Y · H:i', strtotime((string)$entry['occurred_at']))) ?></td><td><strong><?= e($entry['customer_name'] ?: 'Customer') ?></strong><small><?= e($entry['customer_phone'] ?? '') ?></small></td><td><?= e($entry['invoice_number'] ?: '—') ?></td><td><?= e(ucfirst((string)$entry['entry_type'])) ?><?= $entry['method'] ? ' · ' . e($entry['method']) : '' ?></td><td class="align-right"><?= (float)$entry['debit'] > 0 ? money($entry['debit']) : '—' ?></td><td class="align-right"><?= (float)$entry['credit'] > 0 ? money($entry['credit']) : '—' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<section class="panel sales-panel"><div class="panel-heading"><div><span class="eyebrow">Invoice ledger</span><h2><?= count($sales) ?> sales in period</h2></div><div class="sales-tools"><form method="get" class="table-search"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Invoice, customer, phone"><select name="range"><option value="30d"<?= $range==='30d'?' selected':'' ?>>30 days</option><option value="today"<?= $range==='today'?' selected':'' ?>>Today</option><option value="month"<?= $range==='month'?' selected':'' ?>>This month</option><option value="all"<?= $range==='all'?' selected':'' ?>>All time</option></select><button type="submit" aria-label="Search">⌕</button></form></div></div>
<div class="responsive-table"><table><thead><tr><th>Invoice</th><th>Customer</th><th>Channel</th><th>Date</th><th>Items</th><th>Total</th><th>Paid</th><th>Due</th><th></th></tr></thead><tbody><?php foreach ($sales as $sale): ?><tr><td><strong><?= e($sale['invoice_number']) ?></strong><small><?= e(ucfirst((string)$sale['payment_status'])) ?></small></td><td><?= e($sale['customer_name'] ?? 'Walk-in customer') ?><small><?= e($sale['customer_phone'] ?? '') ?></small></td><td><span class="status-chip <?= $sale['channel']==='web'?'status-warning':'status-muted' ?>"><?= e(ucfirst((string)$sale['channel'])) ?></span></td><td><?= e(date('d M Y · H:i', strtotime((string)$sale['sold_at']))) ?></td><td><?= (int)$sale['item_count'] ?></td><td><strong><?= money($sale['total']) ?></strong></td><td><?= money($sale['amount_paid']) ?></td><td><?= (float)$sale['amount_due'] > 0 ? money($sale['amount_due']) : '—' ?></td><td><a class="button button-outline button-sm" href="<?= e(url('/admin/invoice.php?id=' . (int)$sale['id'])) ?>">View invoice ↗</a></td></tr><?php endforeach; ?></tbody></table></div><?php if ($sales === []): ?><div class="panel-empty">There are no completed sales in this time range.</div><?php endif; ?></section>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
