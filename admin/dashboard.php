<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$admin_page_title = 'Executive overview';
$today = date('Y-m-d');
$range = (string)($_GET['range'] ?? '7d');
$from = $today;
$to = $today;
if ($range === '7d') { $from = date('Y-m-d', strtotime('-6 days')); }
elseif ($range === 'month') { $from = date('Y-m-01'); }
elseif ($range === 'custom') {
    $candidateFrom = (string)($_GET['from'] ?? '');
    $candidateTo = (string)($_GET['to'] ?? '');
    if (valid_date($candidateFrom) && valid_date($candidateTo) && $candidateFrom <= $candidateTo) {
        $from = $candidateFrom;
        $to = $candidateTo;
    } else { $range = '7d'; $from = date('Y-m-d', strtotime('-6 days')); }
}
$pdo = db();
$salesStmt = $pdo->prepare("SELECT COALESCE(SUM(total - tax_amount),0) AS revenue, COALESCE(SUM(gross_profit),0) AS gross_profit, COUNT(*) AS sale_count FROM sales WHERE status='completed' AND sold_at >= ? AND sold_at < DATE_ADD(?, INTERVAL 1 DAY)");
$salesStmt->execute([$from, $to]);
$salesKpi = $salesStmt->fetch();
$expenseStmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ?');
$expenseStmt->execute([$from, $to]);
$expenseTotal = (float)$expenseStmt->fetchColumn();
$inventoryValue = (float)db_value("SELECT COALESCE(SUM(stock_qty * cost_price),0) FROM products WHERE status='active'");
$grossProfit = (float)$salesKpi['gross_profit'];
$netProfit = $grossProfit - $expenseTotal;
$threshold = (int)setting('low_stock_limit', '5');
$lowStmt = $pdo->prepare('SELECT p.id,p.name,p.sku,p.stock_qty,p.low_stock_limit,c.name AS category_name FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.status = ? AND p.stock_qty <= COALESCE(p.low_stock_limit, ?) ORDER BY p.stock_qty ASC, p.name ASC LIMIT 10');
$lowStmt->execute(['active', $threshold]);
$lowStock = $lowStmt->fetchAll();
$paymentStmt = $pdo->prepare("SELECT sp.method, COALESCE(SUM(sp.amount),0) AS amount FROM sale_payments sp JOIN sales s ON s.id=sp.sale_id WHERE s.status='completed' AND s.sold_at >= ? AND s.sold_at < DATE_ADD(?, INTERVAL 1 DAY) GROUP BY sp.method ORDER BY amount DESC");
$paymentStmt->execute([$from, $to]);
$paymentRows = $paymentStmt->fetchAll();
$trendSalesStmt = $pdo->prepare("SELECT DATE(sold_at) AS day, COALESCE(SUM(total - tax_amount),0) AS amount FROM sales WHERE status='completed' AND sold_at >= ? AND sold_at < DATE_ADD(?, INTERVAL 1 DAY) GROUP BY DATE(sold_at)");
$trendSalesStmt->execute([$from, $to]);
$trendSales = [];
foreach ($trendSalesStmt->fetchAll() as $row) { $trendSales[(string)$row['day']] = (float)$row['amount']; }
$trendExpenseStmt = $pdo->prepare('SELECT expense_date AS day, COALESCE(SUM(amount),0) AS amount FROM expenses WHERE expense_date BETWEEN ? AND ? GROUP BY expense_date');
$trendExpenseStmt->execute([$from, $to]);
$trendExpenses = [];
foreach ($trendExpenseStmt->fetchAll() as $row) { $trendExpenses[(string)$row['day']] = (float)$row['amount']; }
$chartLabels = $chartSales = $chartExpenses = [];
$startDate = new DateTimeImmutable($from);
$endDate = new DateTimeImmutable($to);
for ($day = $startDate; $day <= $endDate; $day = $day->modify('+1 day')) {
    $key = $day->format('Y-m-d');
    $chartLabels[] = $day->format('d M');
    $chartSales[] = $trendSales[$key] ?? 0;
    $chartExpenses[] = $trendExpenses[$key] ?? 0;
}
$recentStmt = $pdo->prepare("SELECT s.id,s.invoice_number,s.sold_at,s.total,s.payment_status,c.name AS customer_name FROM sales s LEFT JOIN customers c ON c.id=s.customer_id WHERE s.status='completed' AND s.sold_at >= ? AND s.sold_at < DATE_ADD(?, INTERVAL 1 DAY) ORDER BY s.sold_at DESC LIMIT 6");
$recentStmt->execute([$from, $to]);
$recentSales = $recentStmt->fetchAll();
$chartAccent = setting('accent_color', '#B58A52');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $chartAccent)) { $chartAccent = '#B58A52'; }
$chartPayload = ['labels' => $chartLabels, 'sales' => $chartSales, 'expenses' => $chartExpenses, 'payments' => array_column($paymentRows, 'amount'), 'paymentLabels' => array_column($paymentRows, 'method'), 'currency' => setting('currency_symbol','৳'), 'accent' => $chartAccent];
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Executive summary</span><h1>Good <?= e((date('H') < 12 ? 'morning' : (date('H') < 17 ? 'afternoon' : 'evening'))) ?>, <?= e(explode(' ', (string)(admin_user()['full_name'] ?? 'there'))[0]) ?>.</h1><p>A clear view of what’s moving across the business.</p></div><form method="get" class="date-filter"><label>View <select name="range" data-range-select><option value="today"<?= $range === 'today' ? ' selected' : '' ?>>Today</option><option value="7d"<?= $range === '7d' ? ' selected' : '' ?>>7 days</option><option value="month"<?= $range === 'month' ? ' selected' : '' ?>>This month</option><option value="custom"<?= $range === 'custom' ? ' selected' : '' ?>>Custom</option></select></label><div class="custom-date-fields<?= $range === 'custom' ? ' visible' : '' ?>" data-custom-dates><input type="date" name="from" value="<?= e($from) ?>" aria-label="Start date"><span>to</span><input type="date" name="to" value="<?= e($to) ?>" aria-label="End date"></div><button class="button button-primary button-sm" type="submit">Apply</button></form></div>
<section class="kpi-grid">
  <article class="kpi-card kpi-primary"><div class="kpi-top"><span>Gross revenue</span><i>↗</i></div><strong><?= money($salesKpi['revenue']) ?></strong><small><?= (int)$salesKpi['sale_count'] ?> completed sales · ex VAT</small><span class="kpi-orbit" aria-hidden="true">N</span></article>
  <article class="kpi-card"><div class="kpi-top"><span>Gross product profit</span><i>⌁</i></div><strong><?= money($grossProfit) ?></strong><small>After product cost and discounts</small></article>
  <article class="kpi-card"><div class="kpi-top"><span>Operating expenses</span><i>−</i></div><strong><?= money($expenseTotal) ?></strong><small>Ledger total for this period</small></article>
  <article class="kpi-card kpi-net"><div class="kpi-top"><span>True net profit</span><i>◌</i></div><strong><?= money($netProfit) ?></strong><small>Gross product profit less expenses</small></article>
  <article class="kpi-card kpi-wide"><div class="kpi-top"><span>Inventory valuation</span><i>▤</i></div><strong><?= money($inventoryValue) ?></strong><small>Available units at weighted average buying cost</small></article>
</section>
<div class="dashboard-grid"><section class="panel chart-panel"><div class="panel-heading"><div><span class="eyebrow">Performance</span><h2>Sales &amp; expense trend</h2></div><span class="panel-period"><?= e(date('d M', strtotime($from))) ?> — <?= e(date('d M Y', strtotime($to))) ?></span></div><div class="chart-canvas"><canvas id="salesExpenseChart" aria-label="Sales versus expenses trend"></canvas></div><div class="chart-legend"><span><i class="legend-sales"></i>Sales</span><span><i class="legend-expense"></i>Expenses</span></div></section>
  <section class="panel payment-panel"><div class="panel-heading"><div><span class="eyebrow">Where revenue lands</span><h2>Payment mix</h2></div></div><div class="donut-wrap"><canvas id="paymentChart" aria-label="Payment method breakdown"></canvas><?php if ($paymentRows === []): ?><div class="chart-empty">No payments<br>in this period</div><?php endif; ?></div><div class="payment-list"><?php foreach ($paymentRows as $row): ?><div><span><i class="payment-dot"></i><?= e($row['method']) ?></span><strong><?= money($row['amount']) ?></strong></div><?php endforeach; ?></div></section></div>
<div class="dashboard-grid dashboard-lower"><section class="panel table-panel"><div class="panel-heading"><div><span class="eyebrow">Inventory attention</span><h2>Low-stock watch</h2></div><a class="text-link" href="<?= e(url('/admin/inventory.php')) ?>">Manage stock ↗</a></div><?php if ($lowStock === []): ?><div class="panel-empty">Everything is comfortably stocked.</div><?php else: ?><div class="responsive-table"><table><thead><tr><th>Product</th><th>SKU</th><th>Available</th><th>State</th></tr></thead><tbody><?php foreach ($lowStock as $item): ?><tr><td><strong><?= e($item['name']) ?></strong><small><?= e($item['category_name'] ?? '') ?></small></td><td><?= e($item['sku']) ?></td><td><strong><?= (int)$item['stock_qty'] ?></strong></td><td><span class="status-chip <?= (int)$item['stock_qty'] === 0 ? 'status-danger' : 'status-warning' ?>"><?= (int)$item['stock_qty'] === 0 ? 'Out of stock' : 'Reorder soon' ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
  <section class="panel table-panel"><div class="panel-heading"><div><span class="eyebrow">Latest activity</span><h2>Recent sales</h2></div><a class="text-link" href="<?= e(url('/admin/sales.php')) ?>">All sales ↗</a></div><?php if ($recentSales === []): ?><div class="panel-empty">No completed sales in this date range.</div><?php else: ?><div class="recent-sales-list"><?php foreach ($recentSales as $sale): ?><a href="<?= e(url('/admin/invoice.php?id=' . (int)$sale['id'])) ?>"><span class="recent-sale-icon">↗</span><span class="recent-sale-copy"><strong><?= e($sale['customer_name'] ?? 'Walk-in customer') ?></strong><small><?= e($sale['invoice_number']) ?> · <?= e(date('d M, H:i', strtotime((string)$sale['sold_at']))) ?></small></span><strong><?= money($sale['total']) ?></strong></a><?php endforeach; ?></div><?php endif; ?></section></div>
<script type="application/json" id="dashboard-chart-data"><?= json_for_html($chartPayload) ?></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script><script src="<?= e(url('/assets/js/dashboard.js')) ?>" defer></script>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
