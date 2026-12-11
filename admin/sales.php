<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$admin_page_title = 'Sales & invoices';
$range = (string)($_GET['range'] ?? '30d');
$to = date('Y-m-d');
$from = match ($range) {
    'today' => $to,
    'month' => date('Y-m-01'),
    'all' => '2000-01-01',
    default => date('Y-m-d', strtotime('-29 days')),
};
$search = trim((string)($_GET['q'] ?? ''));
$sql = "SELECT s.*,c.name AS customer_name,c.phone AS customer_phone,(SELECT COUNT(*) FROM sale_items si WHERE si.sale_id=s.id) AS item_count,(SELECT COALESCE(SUM(sp.amount),0) FROM sale_payments sp WHERE sp.sale_id=s.id) AS amount_paid FROM sales s LEFT JOIN customers c ON c.id=s.customer_id WHERE s.status='completed' AND s.sold_at >= ? AND s.sold_at < DATE_ADD(?, INTERVAL 1 DAY)";
$params = [$from,$to];
if ($search !== '') { $sql .= ' AND (s.invoice_number LIKE ? OR c.name LIKE ? OR c.phone LIKE ?)'; $like = '%' . $search . '%'; array_push($params,$like,$like,$like); }
$sql .= ' ORDER BY s.sold_at DESC LIMIT 150';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$sales = $stmt->fetchAll();
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Completed transactions</span><h1>Sales with a paper trail.</h1><p>Every POS and web sale, its payment split, and a print-ready invoice.</p></div><a class="button button-primary" href="<?= e(url('/admin/pos.php')) ?>">Open point of sale <span>↗</span></a></div>
<section class="panel sales-panel"><div class="panel-heading"><div><span class="eyebrow">Invoice ledger</span><h2><?= count($sales) ?> sales in period</h2></div><div class="sales-tools"><form method="get" class="table-search"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Invoice, customer, phone"><select name="range"><option value="30d"<?= $range==='30d'?' selected':'' ?>>30 days</option><option value="today"<?= $range==='today'?' selected':'' ?>>Today</option><option value="month"<?= $range==='month'?' selected':'' ?>>This month</option><option value="all"<?= $range==='all'?' selected':'' ?>>All time</option></select><button type="submit" aria-label="Search">⌕</button></form></div></div>
<div class="responsive-table"><table><thead><tr><th>Invoice</th><th>Customer</th><th>Channel</th><th>Date</th><th>Items</th><th>Total</th><th>Paid</th><th></th></tr></thead><tbody><?php foreach ($sales as $sale): ?><tr><td><strong><?= e($sale['invoice_number']) ?></strong><small><?= e(ucfirst((string)$sale['payment_status'])) ?></small></td><td><?= e($sale['customer_name'] ?? 'Walk-in customer') ?><small><?= e($sale['customer_phone'] ?? '') ?></small></td><td><span class="status-chip <?= $sale['channel']==='web'?'status-warning':'status-muted' ?>"><?= e(ucfirst((string)$sale['channel'])) ?></span></td><td><?= e(date('d M Y · H:i', strtotime((string)$sale['sold_at']))) ?></td><td><?= (int)$sale['item_count'] ?></td><td><strong><?= money($sale['total']) ?></strong></td><td><?= money($sale['amount_paid']) ?></td><td><a class="button button-outline button-sm" href="<?= e(url('/admin/invoice.php?id=' . (int)$sale['id'])) ?>">View invoice ↗</a></td></tr><?php endforeach; ?></tbody></table></div><?php if ($sales === []): ?><div class="panel-empty">There are no completed sales in this time range.</div><?php endif; ?></section>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
