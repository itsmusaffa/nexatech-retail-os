<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_owner();
$pdo=db();
$currentBranch=current_branch($pdo);
$currentBranchId=(int)$currentBranch['id'];
$branchRows=db_all('SELECT id,name,branch_code,is_active FROM branches ORDER BY is_active DESC,is_default DESC,name');
$branchMap=[]; foreach ($branchRows as $row) { $branchMap[(int)$row['id']]=$row; }
$scope=(string)($_GET['report_branch']??'all');
if (!in_array($scope,['all','current'],true) && !(ctype_digit($scope) && isset($branchMap[(int)$scope]))) { $scope='all'; }
$selectedBranchIds=$scope==='all'?array_keys($branchMap):[($scope==='current'?$currentBranchId:(int)$scope)];
if ($selectedBranchIds===[]) { $selectedBranchIds=[$currentBranchId]; }
$selectedReportBranch=($scope!=='all'&&$scope!=='current')?($branchMap[(int)$scope]??null):null;
$scopeLabel='All branches · active and inactive';
if ($scope==='current') { $scopeLabel=(string)$currentBranch['name']; }
elseif ($selectedReportBranch) { $scopeLabel=(string)$selectedReportBranch['name'].((int)$selectedReportBranch['is_active']===1?'':' · inactive history'); }
$makeBranchFilter=static function(string $column) use ($scope,$currentBranchId,$selectedBranchIds): array {
    if ($scope==='all') { return [' AND '.$column.' IN ('.implode(',',array_fill(0,count($selectedBranchIds),'?')).')',array_values(array_map('intval',$selectedBranchIds))]; }
    $id=$scope==='current'?$currentBranchId:(int)$scope;
    return [' AND '.$column.'=?',[$id]];
};
$from=trim((string)($_GET['from']??date('Y-m-01')));
$to=trim((string)($_GET['to']??date('Y-m-d')));
if (!valid_date($from) || !valid_date($to) || $from>$to || (strtotime($to)-strtotime($from))>366*86400) { $from=date('Y-m-01'); $to=date('Y-m-d'); }
$branchIds=array_values(array_map('intval',$selectedBranchIds));
$branchMarks=implode(',',array_fill(0,count($branchIds),'?'));
[$salesBranchSql,$salesBranchParams]=$makeBranchFilter('s.branch_id');
[$expenseBranchSql,$expenseBranchParams]=$makeBranchFilter('e.branch_id');
[$manualBranchSql,$manualBranchParams]=$makeBranchFilter('ce.branch_id');
[$payrollBranchSql,$payrollBranchParams]=$makeBranchFilter('pr.branch_id');
[$paymentBranchSql,$paymentBranchParams]=$makeBranchFilter('s.branch_id');
[$inventoryBranchSql,$inventoryBranchParams]=$makeBranchFilter('bi.branch_id');

$salesStmt=$pdo->prepare("SELECT COALESCE(SUM(s.total-s.tax_amount),0) AS revenue,COALESCE(SUM(s.gross_profit),0) AS gross_profit,COUNT(*) AS sale_count FROM sales s WHERE s.status='completed' AND s.sold_at>=? AND s.sold_at<DATE_ADD(?,INTERVAL 1 DAY)$salesBranchSql");
$salesStmt->execute(array_merge([$from,$to],$salesBranchParams));
$salesSummary=$salesStmt->fetch();
$collectionStmt=$pdo->prepare("SELECT COALESCE(SUM(sp.amount),0) FROM sale_payments sp JOIN sales s ON s.id=sp.sale_id WHERE s.status='completed' AND sp.paid_at>=? AND sp.paid_at<DATE_ADD(?,INTERVAL 1 DAY)$paymentBranchSql");
$collectionStmt->execute(array_merge([$from,$to],$paymentBranchParams));
$cashCollected=(float)$collectionStmt->fetchColumn();
$expenseStmt=$pdo->prepare("SELECT COALESCE(SUM(e.amount),0) FROM expenses e WHERE e.status='active' AND e.expense_date BETWEEN ? AND ?$expenseBranchSql");
$expenseStmt->execute(array_merge([$from,$to],$expenseBranchParams));
$expenseTotal=(float)$expenseStmt->fetchColumn();
$manualStmt=$pdo->prepare("SELECT COALESCE(SUM(ce.amount),0) FROM cashbook_entries ce WHERE ce.status='posted' AND ce.flow_type='outflow' AND ce.category NOT IN ('Payroll','Expense reversal') AND ce.entry_date>=? AND ce.entry_date<DATE_ADD(?,INTERVAL 1 DAY)$manualBranchSql");
$manualStmt->execute(array_merge([$from,$to],$manualBranchParams));
$manualOutflow=(float)$manualStmt->fetchColumn();
$payrollStmt=$pdo->prepare("SELECT COALESCE(SUM(pr.net_total),0) FROM payroll_runs pr WHERE pr.status='paid' AND pr.paid_at>=? AND pr.paid_at<DATE_ADD(?,INTERVAL 1 DAY)$payrollBranchSql");
$payrollStmt->execute(array_merge([$from,$to],$payrollBranchParams));
$paidPayroll=(float)$payrollStmt->fetchColumn();
$expenseTotal+=$manualOutflow+$paidPayroll;
$inventoryValue=(float)db_value("SELECT COALESCE(SUM(bi.stock_qty*p.cost_price),0) FROM branch_inventory bi JOIN products p ON p.id=bi.product_id WHERE p.status='active'$inventoryBranchSql",$inventoryBranchParams);
$dueStmt=$pdo->prepare("SELECT COALESCE(SUM(GREATEST(0,s.total-COALESCE(pay.paid,0))),0) FROM sales s LEFT JOIN (SELECT sale_id,SUM(amount) AS paid FROM sale_payments GROUP BY sale_id) pay ON pay.sale_id=s.id WHERE s.status='completed' AND s.total-COALESCE(pay.paid,0)>0.009$salesBranchSql");
$dueStmt->execute($salesBranchParams);
$openDue=(float)$dueStmt->fetchColumn();
$netProfit=(float)$salesSummary['gross_profit']-$expenseTotal;

$branchSales=[];
$branchSalesStmt=$pdo->prepare("SELECT b.id,b.name,b.branch_code,b.is_active,COALESCE(SUM(s.total-s.tax_amount),0) AS revenue,COALESCE(SUM(s.gross_profit),0) AS gross_profit,COUNT(s.id) AS sale_count FROM branches b LEFT JOIN sales s ON s.branch_id=b.id AND s.status='completed' AND s.sold_at>=? AND s.sold_at<DATE_ADD(?,INTERVAL 1 DAY) WHERE b.id IN ($branchMarks) GROUP BY b.id,b.name,b.branch_code,b.is_active ORDER BY revenue DESC,b.name");
$branchSalesStmt->execute(array_merge([$from,$to],$branchIds));
$branchSales=$branchSalesStmt->fetchAll();
$branchExpenseMap=[];
foreach (['expenses'=>'SELECT branch_id,COALESCE(SUM(amount),0) AS total FROM expenses WHERE status=\'active\' AND expense_date BETWEEN ? AND ? AND branch_id IN ('.$branchMarks.') GROUP BY branch_id',
          'manual'=>'SELECT branch_id,COALESCE(SUM(amount),0) AS total FROM cashbook_entries WHERE status=\'posted\' AND flow_type=\'outflow\' AND category NOT IN (\'Payroll\',\'Expense reversal\') AND entry_date>=? AND entry_date<DATE_ADD(?,INTERVAL 1 DAY) AND branch_id IN ('.$branchMarks.') GROUP BY branch_id',
          'payroll'=>'SELECT branch_id,COALESCE(SUM(net_total),0) AS total FROM payroll_runs WHERE status=\'paid\' AND paid_at>=? AND paid_at<DATE_ADD(?,INTERVAL 1 DAY) AND branch_id IN ('.$branchMarks.') GROUP BY branch_id'] as $kind=>$sql) {
    $stmt=$pdo->prepare($sql); $stmt->execute(array_merge([$from,$to],$branchIds));
    foreach ($stmt->fetchAll() as $row) { $id=(int)$row['branch_id']; $branchExpenseMap[$id]=($branchExpenseMap[$id]??0)+(float)$row['total']; }
}
foreach ($branchSales as &$branchSale) { $id=(int)$branchSale['id']; $branchSale['operating_expense']=$branchExpenseMap[$id]??0.0; $branchSale['net_profit']=(float)$branchSale['gross_profit']-(float)$branchSale['operating_expense']; }
unset($branchSale);
$topStmt=$pdo->prepare("SELECT p.name,p.sku,SUM(si.quantity) AS units,
    SUM(si.total-COALESCE((GREATEST(0,s.discount_amount-(s.subtotal-line_totals.lines_total))+s.trade_in_allowance)*si.total/NULLIF(line_totals.lines_total,0),0)) AS sales_total,
    SUM(si.cost_total) AS cost_total
    FROM sale_items si
    JOIN sales s ON s.id=si.sale_id
    JOIN (SELECT sale_id,SUM(total) AS lines_total FROM sale_items GROUP BY sale_id) line_totals ON line_totals.sale_id=s.id
    JOIN products p ON p.id=si.product_id
    WHERE s.status='completed' AND s.sold_at>=? AND s.sold_at<DATE_ADD(?,INTERVAL 1 DAY)$salesBranchSql
    GROUP BY p.id,p.name,p.sku ORDER BY units DESC,sales_total DESC LIMIT 12");
$topStmt->execute(array_merge([$from,$to],$salesBranchParams));
$topProducts=$topStmt->fetchAll();
[$lowBranchSql,$lowBranchParams]=$makeBranchFilter('bi.branch_id');
$lowRows=db_all("SELECT b.name AS branch_name,p.name,p.sku,bi.stock_qty,COALESCE(p.low_stock_limit,?) AS threshold FROM branch_inventory bi JOIN branches b ON b.id=bi.branch_id JOIN products p ON p.id=bi.product_id WHERE b.is_active=1 AND p.status='active' AND bi.stock_qty<=COALESCE(p.low_stock_limit,?)$lowBranchSql ORDER BY bi.stock_qty ASC,p.name ASC LIMIT 50",array_merge([(int)setting('low_stock_limit','5'),(int)setting('low_stock_limit','5')],$lowBranchParams));
$currentCash=0.0;
foreach ($branchIds as $id) { foreach (db_all('SELECT id FROM cash_accounts WHERE branch_id=?',[$id]) as $account) { $currentCash+=cash_account_balance($pdo,$id,(int)$account['id']); } }

$export=(string)($_GET['export']??'');
if (in_array($export,['sales','expenses','inventory','branches'],true)) {
    $filterFor=static function(string $column) use($makeBranchFilter): array { return $makeBranchFilter($column); };
    if ($export==='sales') {
        [$filter,$filterParams]=$filterFor('s.branch_id');
        $rows=db_all("SELECT s.invoice_number,s.sold_at,b.name AS branch,c.name AS customer,s.channel,s.total,s.tax_amount,s.paid_amount,s.due_amount,s.gross_profit FROM sales s LEFT JOIN branches b ON b.id=s.branch_id LEFT JOIN customers c ON c.id=s.customer_id WHERE s.status='completed' AND s.sold_at>=? AND s.sold_at<DATE_ADD(?,INTERVAL 1 DAY)$filter ORDER BY s.sold_at DESC,s.id DESC",array_merge([$from,$to],$filterParams));
        $header=['Invoice','Sold at','Branch','Customer','Channel','Total','VAT','Paid','Due','Gross profit'];
        $matrix=array_map(static fn($r)=>[$r['invoice_number'],$r['sold_at'],$r['branch'],$r['customer'],$r['channel'],$r['total'],$r['tax_amount'],$r['paid_amount'],$r['due_amount'],$r['gross_profit']],$rows);
        $filename='sales-report-'.$from.'-to-'.$to.'.csv';
    } elseif ($export==='expenses') {
        [$ef,$ep]=$filterFor('e.branch_id'); [$mf,$mp]=$filterFor('ce.branch_id'); [$pf,$pp]=$filterFor('pr.branch_id');
        $sql="SELECT e.expense_date AS movement_date,b.name AS branch,e.category,e.title,e.amount,'Operating expense' AS source FROM expenses e JOIN branches b ON b.id=e.branch_id WHERE e.status='active' AND e.expense_date BETWEEN ? AND ?$ef UNION ALL SELECT DATE(ce.entry_date),b.name,ce.category,ce.title,ce.amount,'Cashbook outflow' FROM cashbook_entries ce JOIN branches b ON b.id=ce.branch_id WHERE ce.status='posted' AND ce.flow_type='outflow' AND ce.category NOT IN ('Payroll','Expense reversal') AND ce.entry_date>=? AND ce.entry_date<DATE_ADD(?,INTERVAL 1 DAY)$mf UNION ALL SELECT DATE(pr.paid_at),b.name,'Payroll',CONCAT('Payroll ',pr.period_start,' to ',pr.period_end),pr.net_total,'Payroll payout' FROM payroll_runs pr JOIN branches b ON b.id=pr.branch_id WHERE pr.status='paid' AND pr.paid_at>=? AND pr.paid_at<DATE_ADD(?,INTERVAL 1 DAY)$pf ORDER BY movement_date DESC";
        $rows=db_all($sql,array_merge([$from,$to],$ep,[$from,$to],$mp,[$from,$to],$pp));
        $header=['Date','Branch','Category','Title','Amount','Source'];
        $matrix=array_map(static fn($r)=>[$r['movement_date'],$r['branch'],$r['category'],$r['title'],$r['amount'],$r['source']],$rows);
        $filename='expense-report-'.$from.'-to-'.$to.'.csv';
    } elseif ($export==='inventory') {
        [$filter,$params]=$filterFor('bi.branch_id');
        $rows=db_all("SELECT b.name AS branch,p.sku,p.name AS product,bi.stock_qty,p.cost_price,(bi.stock_qty*p.cost_price) AS inventory_value FROM branch_inventory bi JOIN branches b ON b.id=bi.branch_id JOIN products p ON p.id=bi.product_id WHERE b.is_active=1 AND p.status='active'$filter ORDER BY b.name,p.name",$params);
        $header=['Branch','SKU','Product','Units','Unit cost','Inventory value'];
        $matrix=array_map(static fn($r)=>[$r['branch'],$r['sku'],$r['product'],$r['stock_qty'],$r['cost_price'],$r['inventory_value']],$rows);
        $filename='inventory-current-stock.csv';
    } else {
        $header=['Branch','Branch code','Branch status','Revenue ex VAT','Sales count','Gross product profit','Operating outflows','Estimated net result'];
        $matrix=array_map(static fn($r)=>[$r['name'],$r['branch_code'],(int)$r['is_active']===1?'Active':'Inactive',$r['revenue'],$r['sale_count'],$r['gross_profit'],$r['operating_expense'],$r['net_profit']],$branchSales);
        $filename='branch-summary-'.$from.'-to-'.$to.'.csv';
    }
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Cache-Control: no-store, private');
    $out=fopen('php://output','wb');
    if ($out!==false) {
        fwrite($out,"\xEF\xBB\xBF");
        fputcsv($out,$header);
        foreach ($matrix as $line) { fputcsv($out,array_map(static function($cell){ if (is_string($cell) && preg_match('/^[\s]*[=+@-]/u',$cell)) { return "'".$cell; } return $cell; },$line)); }
        fclose($out);
    }
    exit;
}
$exportUrl=static fn(string $kind)=>url('/admin/reports.php?'.http_build_query(['report_branch'=>$scope,'from'=>$from,'to'=>$to,'export'=>$kind]));
$admin_page_title='Management reports & exports';
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading report-page-heading"><div><span class="eyebrow">Management reporting · <?= e($scopeLabel) ?></span><h1>One view across every branch.</h1><p>Consolidated or location-specific sales, gross product profit, operating outflows, stock valuation, collections, and outstanding customer balances. Not a double-entry accounting ledger.</p></div><div class="report-export-actions"><a class="button button-outline button-sm" href="<?= e($exportUrl('sales')) ?>">Sales CSV ↓</a><a class="button button-outline button-sm" href="<?= e($exportUrl('expenses')) ?>">Expense CSV ↓</a><a class="button button-outline button-sm" href="<?= e($exportUrl('inventory')) ?>">Current stock CSV ↓</a><a class="button button-primary button-sm" href="<?= e($exportUrl('branches')) ?>">Branch summary CSV ↓</a></div></div>
<section class="panel report-filter-panel"><form method="get" class="report-filters"><label>Branches<select name="report_branch"><option value="all"<?= $scope==='all'?' selected':'' ?>>All branches · current and historical records</option><option value="current"<?= $scope==='current'?' selected':'' ?>>Current branch · <?= e($currentBranch['name']) ?></option><?php foreach ($branchRows as $branchOption): ?><option value="<?= (int)$branchOption['id'] ?>"<?= $scope===(string)$branchOption['id']?' selected':'' ?>><?= e($branchOption['name']) ?><?= (int)$branchOption['is_active']===1?'':' · Inactive' ?></option><?php endforeach; ?></select></label><label>From<input type="date" name="from" value="<?= e($from) ?>" required></label><label>To<input type="date" name="to" value="<?= e($to) ?>" required></label><button class="button button-primary button-sm" type="submit">Run report</button></form></section>
<section class="report-kpi-grid"><article class="kpi-card kpi-primary"><div class="kpi-top"><span>Revenue · ex VAT</span><i>↗</i></div><strong><?= money($salesSummary['revenue']) ?></strong><small><?= (int)$salesSummary['sale_count'] ?> completed sales · <?= e($from) ?> to <?= e($to) ?></small></article><article class="kpi-card"><div class="kpi-top"><span>Gross product profit</span><i>⌁</i></div><strong><?= money($salesSummary['gross_profit']) ?></strong><small>After product costs and discounts</small></article><article class="kpi-card"><div class="kpi-top"><span>Operating outflows</span><i>−</i></div><strong><?= money($expenseTotal) ?></strong><small>Expenses, manual outflows, and paid payroll</small></article><article class="kpi-card kpi-net"><div class="kpi-top"><span>Estimated net operating result</span><i>◌</i></div><strong><?= money($netProfit) ?></strong><small>Gross product profit less recorded operating outflows</small></article><article class="kpi-card"><div class="kpi-top"><span>Cash collected</span><i>৳</i></div><strong><?= money($cashCollected) ?></strong><small>Receipts recorded in the selected period</small></article><article class="kpi-card"><div class="kpi-top"><span>Current cash balance</span><i>◉</i></div><strong><?= money($currentCash) ?></strong><small>Across selected branch accounts</small></article><article class="kpi-card"><div class="kpi-top"><span>Inventory valuation</span><i>▤</i></div><strong><?= money($inventoryValue) ?></strong><small>On-hand stock at weighted average cost</small></article><article class="kpi-card"><div class="kpi-top"><span>Open customer balances</span><i>◷</i></div><strong><?= money($openDue) ?></strong><small>Unpaid or partially paid completed invoices</small></article></section>
<div class="reports-grid"><section class="panel"><div class="panel-heading"><div><span class="eyebrow">Branch comparison</span><h2><?= count($branchSales) ?> locations in scope</h2></div><span class="panel-period"><?= e($scopeLabel) ?></span></div><div class="responsive-table"><table><thead><tr><th>Branch</th><th>Sales</th><th>Revenue ex VAT</th><th>Gross profit</th><th>Expenses / payroll</th><th>Estimated net result</th></tr></thead><tbody><?php foreach ($branchSales as $row): ?><tr><td><strong><?= e($row['name']) ?></strong><small><?= e($row['branch_code']) ?><?= (int)$row['is_active']===1?'':' · Inactive history' ?></small></td><td><?= (int)$row['sale_count'] ?></td><td><?= money($row['revenue']) ?></td><td><?= money($row['gross_profit']) ?></td><td><?= money($row['operating_expense']) ?></td><td><strong><?= money($row['net_profit']) ?></strong></td></tr><?php endforeach; ?></tbody></table></div></section>
<section class="panel"><div class="panel-heading"><div><span class="eyebrow">Top-selling items</span><h2>Product movement</h2></div></div><div class="responsive-table"><table><thead><tr><th>Product</th><th>Units</th><th>Sales value</th><th>Product profit</th></tr></thead><tbody><?php foreach ($topProducts as $row): ?><tr><td><strong><?= e($row['name']) ?></strong><small><?= e($row['sku']) ?></small></td><td><?= (int)$row['units'] ?></td><td><?= money($row['sales_total']) ?></td><td><?= money((float)$row['sales_total']-(float)$row['cost_total']) ?></td></tr><?php endforeach; ?><?php if ($topProducts===[]): ?><tr><td colspan="4">No completed sales in this period.</td></tr><?php endif; ?></tbody></table></div></section></div>
<div class="reports-grid"><section class="panel"><div class="panel-heading"><div><span class="eyebrow">Inventory attention</span><h2><?= count($lowRows) ?> low-stock records</h2></div><a class="text-link" href="<?= e(url('/admin/branches.php')) ?>">Branches ↗</a></div><div class="responsive-table"><table><thead><tr><th>Branch</th><th>Product</th><th>Available</th><th>Threshold</th></tr></thead><tbody><?php foreach ($lowRows as $row): ?><tr><td><?= e($row['branch_name']) ?></td><td><strong><?= e($row['name']) ?></strong><small><?= e($row['sku']) ?></small></td><td><strong><?= (int)$row['stock_qty'] ?></strong></td><td><?= (int)$row['threshold'] ?></td></tr><?php endforeach; ?><?php if ($lowRows===[]): ?><tr><td colspan="4">No low-stock products in the selected scope.</td></tr><?php endif; ?></tbody></table></div></section>
<section class="panel report-note-panel"><div class="panel-heading"><div><span class="eyebrow">Interpretation</span><h2>Operational management report</h2></div></div><ul><li><strong>Revenue:</strong> completed sales total less tax.</li><li><strong>Gross product profit:</strong> stored sale profit before operating expenses.</li><li><strong>Outflows:</strong> active expense records, manual cashbook outflows, and payroll actually paid.</li><li><strong>Cash collected:</strong> recorded sale-payment receipts, which may differ from sales in the same period.</li><li><strong>Inventory valuation:</strong> current on-hand branch stock multiplied by current weighted buying cost; the date filter does not make this a historical stock snapshot.</li></ul><p>This report supports multi-branch management; it does not create a double-entry general ledger or independently certify accounting balances.</p></section></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
