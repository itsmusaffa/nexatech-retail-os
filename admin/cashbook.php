<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_owner();
$pdo = db();
$branch = current_branch($pdo);
$branchId = (int)$branch['id'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $admin = admin_user();
    try {
        if ($action === 'create_account') {
            $name = trim((string)($_POST['account_name'] ?? ''));
            $type = (string)($_POST['account_type'] ?? 'other');
            $makeDefault = isset($_POST['is_default']) ? 1 : 0;
            if ($name === '' || strlen($name)>100 || !in_array($type,['cash','mobile_wallet','bank','card','other'],true)) { throw new RuntimeException('Enter a unique account name and choose a valid account type.'); }
            $pdo->beginTransaction();
            if ($makeDefault) { $pdo->prepare('UPDATE cash_accounts SET is_default=0 WHERE branch_id=?')->execute([$branchId]); }
            $insert = $pdo->prepare('INSERT INTO cash_accounts (branch_id,account_name,account_type,is_default,is_active,created_by) VALUES (?,?,?,?,1,?)');
            $insert->execute([$branchId,$name,$type,$makeDefault,(int)$admin['id']]);
            $id = (int)$pdo->lastInsertId();
            audit('cash_account_created','cash_account',$id,'Created ' . $type . ' account ' . $name . ' for ' . $branch['name'] . '.');
            $pdo->commit();
            flash_add('success','Cashbook account created.');
            redirect('/admin/cashbook.php');
        } elseif ($action === 'set_default_account') {
            $accountId = max(0,(int)($_POST['account_id'] ?? 0));
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT id,account_name FROM cash_accounts WHERE id=? AND branch_id=? AND is_active=1 LIMIT 1 FOR UPDATE');
            $lock->execute([$accountId,$branchId]);
            $account = $lock->fetch();
            if (!$account) { throw new RuntimeException('Choose an active account belonging to this branch.'); }
            $pdo->prepare('UPDATE cash_accounts SET is_default=0 WHERE branch_id=?')->execute([$branchId]);
            $pdo->prepare('UPDATE cash_accounts SET is_default=1 WHERE id=? AND branch_id=?')->execute([$accountId,$branchId]);
            audit('cash_account_default_changed','cash_account',$accountId,'Default cashbook account changed to ' . $account['account_name'] . '.');
            $pdo->commit();
            flash_add('success','Default account updated.');
            redirect('/admin/cashbook.php');
        } elseif ($action === 'deactivate_account') {
            $accountId = max(0,(int)($_POST['account_id'] ?? 0));
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT id,account_name,is_default FROM cash_accounts WHERE id=? AND branch_id=? AND is_active=1 LIMIT 1 FOR UPDATE');
            $lock->execute([$accountId,$branchId]);
            $account = $lock->fetch();
            if (!$account) { throw new RuntimeException('That active branch account could not be found.'); }
            if ((int)$account['is_default']===1) { throw new RuntimeException('Choose another default account before deactivating this one.'); }
            $balance = cash_account_balance($pdo,$branchId,$accountId);
            if (abs($balance)>0.009) { throw new RuntimeException('Transfer or reconcile this account to a zero balance before deactivating it.'); }
            $pdo->prepare('UPDATE cash_accounts SET is_active=0 WHERE id=? AND branch_id=?')->execute([$accountId,$branchId]);
            audit('cash_account_deactivated','cash_account',$accountId,'Deactivated account ' . $account['account_name'] . '; historical movements were retained.');
            $pdo->commit();
            flash_add('success','Account deactivated; its historical cashbook records remain available.');
            redirect('/admin/cashbook.php');
        } elseif ($action === 'post_entry') {
            $accountId = max(0,(int)($_POST['account_id'] ?? 0));
            $flow = (string)($_POST['flow_type'] ?? '');
            $category = trim((string)($_POST['category'] ?? ''));
            $title = trim((string)($_POST['title'] ?? ''));
            $amount = amount_value($_POST['amount'] ?? '');
            $date = trim((string)($_POST['entry_date'] ?? date('Y-m-d')));
            $reference = trim((string)($_POST['reference'] ?? ''));
            $notes = trim((string)($_POST['notes'] ?? ''));
            if (!in_array($flow,['inflow','outflow'],true) || $category==='' || strlen($category)>100 || in_array(strtolower($category),['payroll','expense reversal'],true) || $title==='' || strlen($title)>220 || $amount===null || $amount<=0 || !valid_date($date) || strlen($reference)>120 || strlen($notes)>3000) { throw new RuntimeException('Review the transaction type, category, title, positive amount, date, and reference. Payroll and expense-reversal categories are reserved for controlled workflows.'); }
            $pdo->beginTransaction();
            $accountStmt = $pdo->prepare('SELECT id,account_name FROM cash_accounts WHERE id=? AND branch_id=? AND is_active=1 LIMIT 1 FOR UPDATE');
            $accountStmt->execute([$accountId,$branchId]);
            $account = $accountStmt->fetch();
            if (!$account) { throw new RuntimeException('Choose an active cashbook account for this branch.'); }
            if ($flow==='outflow' && cash_account_balance($pdo,$branchId,$accountId) < $amount) { throw new RuntimeException('This outflow exceeds the account’s current available balance. Record or reconcile an opening balance first.'); }
            $insert = $pdo->prepare("INSERT INTO cashbook_entries (branch_id,account_id,flow_type,category,title,amount,reference,notes,entry_date,status,created_by) VALUES (?,?,?,?,?,?,?,?,?,'posted',?)");
            $insert->execute([$branchId,$accountId,$flow,$category,$title,$amount,$reference ?: null,$notes ?: null,$date . ' ' . date('H:i:s'),(int)$admin['id']]);
            $id = (int)$pdo->lastInsertId();
            audit('cashbook_entry_posted','cashbook_entry',$id,ucfirst($flow) . ' ' . number_format($amount,2) . ' against ' . $account['account_name'] . ': ' . $title . '.');
            $pdo->commit();
            flash_add('success','Cashbook transaction posted.');
            redirect('/admin/cashbook.php');
        } elseif ($action === 'post_transfer') {
            $sourceId = max(0,(int)($_POST['source_account_id'] ?? 0));
            $targetId = max(0,(int)($_POST['target_account_id'] ?? 0));
            $amount = amount_value($_POST['amount'] ?? '');
            $reference = trim((string)($_POST['reference'] ?? ''));
            $notes = trim((string)($_POST['notes'] ?? ''));
            $date = trim((string)($_POST['transfer_date'] ?? date('Y-m-d')));
            if ($sourceId<1 || $targetId<1 || $sourceId===$targetId || $amount===null || $amount<=0 || !valid_date($date) || strlen($reference)>120 || strlen($notes)>255) { throw new RuntimeException('Choose two different accounts and enter a positive transfer amount and valid date.'); }
            $pdo->beginTransaction();
            $locks = $pdo->prepare('SELECT id,account_name FROM cash_accounts WHERE branch_id=? AND is_active=1 AND id IN (?,?) ORDER BY id FOR UPDATE');
            $locks->execute([$branchId,$sourceId,$targetId]);
            $lockedAccounts = $locks->fetchAll();
            if (count($lockedAccounts)!==2) { throw new RuntimeException('Both transfer accounts must be active and belong to this branch.'); }
            $sourceBalance = cash_account_balance($pdo,$branchId,$sourceId);
            if ($sourceBalance + 0.009 < $amount) { throw new RuntimeException('The source account does not have enough available balance.'); }
            $insert = $pdo->prepare("INSERT INTO cash_transfers (branch_id,source_account_id,target_account_id,amount,reference,notes,transfer_date,status,created_by) VALUES (?,?,?,?,?,?,?,'posted',?)");
            $insert->execute([$branchId,$sourceId,$targetId,$amount,$reference ?: null,$notes ?: null,$date . ' ' . date('H:i:s'),(int)$admin['id']]);
            $id = (int)$pdo->lastInsertId();
            $names = [];
            foreach ($lockedAccounts as $row) { $names[(int)$row['id']] = (string)$row['account_name']; }
            audit('cash_transfer_posted','cash_transfer',$id,'Transferred ' . number_format($amount,2) . ' from ' . $names[$sourceId] . ' to ' . $names[$targetId] . '.');
            $pdo->commit();
            flash_add('success','Internal account transfer posted. Branch cash totals are unchanged.');
            redirect('/admin/cashbook.php');
        } elseif ($action === 'close_account') {
            $accountId = max(0,(int)($_POST['account_id'] ?? 0));
            $closeDate = trim((string)($_POST['closing_date'] ?? date('Y-m-d')));
            $counted = amount_value($_POST['counted_balance'] ?? '');
            $note = trim((string)($_POST['note'] ?? ''));
            if ($accountId<1 || !valid_date($closeDate) || $counted===null || strlen($note)>255) { throw new RuntimeException('Choose a valid account, closing date, counted balance, and short note.'); }
            $pdo->beginTransaction();
            $accountStmt = $pdo->prepare('SELECT id,account_name FROM cash_accounts WHERE id=? AND branch_id=? AND is_active=1 LIMIT 1 FOR UPDATE');
            $accountStmt->execute([$accountId,$branchId]);
            $account = $accountStmt->fetch();
            if (!$account) { throw new RuntimeException('Choose an active account belonging to this branch.'); }
            $exists = $pdo->prepare('SELECT id FROM cash_closings WHERE account_id=? AND closing_date=? LIMIT 1 FOR UPDATE');
            $exists->execute([$accountId,$closeDate]);
            if ($exists->fetchColumn()) { throw new RuntimeException('A closing already exists for this account and date.'); }
            $expected = cash_account_balance($pdo,$branchId,$accountId,$closeDate . ' 23:59:59');
            $variance = round($counted-$expected,2);
            $insert = $pdo->prepare('INSERT INTO cash_closings (branch_id,account_id,closing_date,expected_balance,counted_balance,variance,note,closed_by,closed_at) VALUES (?,?,?,?,?,?,?,?,NOW())');
            $insert->execute([$branchId,$accountId,$closeDate,$expected,$counted,$variance,$note ?: null,(int)$admin['id']]);
            $id = (int)$pdo->lastInsertId();
            audit('cash_account_closed','cash_closing',$id,'Closed ' . $account['account_name'] . ' for ' . $closeDate . ' with variance ' . number_format($variance,2) . '.');
            $pdo->commit();
            flash_add('success','Cash count recorded with a variance of ' . setting('currency_symbol','৳') . number_format($variance,2) . '.');
            redirect('/admin/cashbook.php');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = ($exception instanceof RuntimeException && !($exception instanceof PDOException)) ? $exception->getMessage() : 'The cashbook change could not be saved. Check the account, balance, and unique constraints.';
    }
}

$from = trim((string)($_GET['from'] ?? date('Y-m-01')));
$to = trim((string)($_GET['to'] ?? date('Y-m-d')));
if (!valid_date($from) || !valid_date($to) || $from>$to) { $from=date('Y-m-01'); $to=date('Y-m-d'); }
$accounts = db_all('SELECT * FROM cash_accounts WHERE branch_id=? ORDER BY is_active DESC,is_default DESC,account_name',[$branchId]);
$accountMap = [];
$accountBalances = [];
foreach ($accounts as $account) {
    $accountId = (int)$account['id'];
    $accountMap[$accountId] = (string)$account['account_name'];
    $accountBalances[$accountId] = cash_account_balance($pdo,$branchId,$accountId);
}
$accountFilter = max(0,(int)($_GET['account_id'] ?? 0));
if ($accountFilter>0 && (!isset($accountMap[$accountFilter]) || (int)array_values(array_filter($accounts,static fn($a)=>(int)$a['id']===$accountFilter))[0]['is_active']!==1)) { $accountFilter=0; }
$cashAccountWhere=$accountFilter>0?' AND account_id=?':'';
$manualAccountWhere=$accountFilter>0?' AND account_id=?':'';
$dateParams=[$branchId,$from,$to];
$cashSummaryStmt=$pdo->prepare("SELECT COUNT(*) AS movement_count,COALESCE(SUM(CASE WHEN flow_type='inflow' THEN amount ELSE 0 END),0) AS inflow_total,COALESCE(SUM(CASE WHEN flow_type='outflow' THEN amount ELSE 0 END),0) AS outflow_total FROM cash_ledger WHERE branch_id=? AND created_at>=? AND created_at<DATE_ADD(?,INTERVAL 1 DAY)$cashAccountWhere");
$cashSummaryStmt->execute($accountFilter>0?array_merge($dateParams,[$accountFilter]):$dateParams);
$cashSummary=$cashSummaryStmt->fetch();
$manualSummaryStmt=$pdo->prepare("SELECT COUNT(*) AS movement_count,COALESCE(SUM(CASE WHEN flow_type='inflow' THEN amount ELSE 0 END),0) AS inflow_total,COALESCE(SUM(CASE WHEN flow_type='outflow' THEN amount ELSE 0 END),0) AS outflow_total FROM cashbook_entries WHERE branch_id=? AND status='posted' AND entry_date>=? AND entry_date<DATE_ADD(?,INTERVAL 1 DAY)$manualAccountWhere");
$manualSummaryStmt->execute($accountFilter>0?array_merge($dateParams,[$accountFilter]):$dateParams);
$manualSummary=$manualSummaryStmt->fetch();
if ($accountFilter>0) {
    $transferSummaryStmt=$pdo->prepare("SELECT COUNT(*) AS movement_count,COALESCE(SUM(CASE WHEN target_account_id=? THEN amount ELSE 0 END),0) AS inflow_total,COALESCE(SUM(CASE WHEN source_account_id=? THEN amount ELSE 0 END),0) AS outflow_total FROM cash_transfers WHERE branch_id=? AND status='posted' AND transfer_date>=? AND transfer_date<DATE_ADD(?,INTERVAL 1 DAY) AND (source_account_id=? OR target_account_id=?)");
    $transferSummaryStmt->execute([$accountFilter,$accountFilter,$branchId,$from,$to,$accountFilter,$accountFilter]);
} else {
    $transferSummaryStmt=$pdo->prepare("SELECT COUNT(*)*2 AS movement_count,COALESCE(SUM(amount),0) AS inflow_total,COALESCE(SUM(amount),0) AS outflow_total FROM cash_transfers WHERE branch_id=? AND status='posted' AND transfer_date>=? AND transfer_date<DATE_ADD(?,INTERVAL 1 DAY)");
    $transferSummaryStmt->execute($dateParams);
}
$transferSummary=$transferSummaryStmt->fetch();
$movementCount=(int)$cashSummary['movement_count']+(int)$manualSummary['movement_count']+(int)$transferSummary['movement_count'];
$inflowTotal=(float)$cashSummary['inflow_total']+(float)$manualSummary['inflow_total']+(float)$transferSummary['inflow_total'];
$outflowTotal=(float)$cashSummary['outflow_total']+(float)$manualSummary['outflow_total']+(float)$transferSummary['outflow_total'];
$pageSize=100;
$pageCount=max(1,(int)ceil($movementCount/$pageSize));
$page=max(1,min($pageCount,(int)($_GET['page']??1)));
$offset=($page-1)*$pageSize;
$cashRowsSql="SELECT cl.id AS movement_id,cl.account_id,cl.created_at AS entry_at,cl.flow_type,cl.amount,cl.method,cl.reference,COALESCE(NULLIF(cl.note,''),cl.source_type) AS title,cl.source_type AS category,'Cash flow' AS source,NULL AS detail,COALESCE(ca.account_name,'Cash account') AS account_name FROM cash_ledger cl LEFT JOIN cash_accounts ca ON ca.id=cl.account_id WHERE cl.branch_id=? AND cl.created_at>=? AND cl.created_at<DATE_ADD(?,INTERVAL 1 DAY)".($accountFilter>0?' AND cl.account_id=?':'');
$manualRowsSql="SELECT ce.id AS movement_id,ce.account_id,ce.entry_date AS entry_at,ce.flow_type,ce.amount,'Manual' AS method,ce.reference,ce.title,ce.category,'Cashbook' AS source,ce.notes AS detail,COALESCE(ca.account_name,'Cash account') AS account_name FROM cashbook_entries ce LEFT JOIN cash_accounts ca ON ca.id=ce.account_id WHERE ce.branch_id=? AND ce.status='posted' AND ce.entry_date>=? AND ce.entry_date<DATE_ADD(?,INTERVAL 1 DAY)".($accountFilter>0?' AND ce.account_id=?':'');
$sourceTransferRowsSql="SELECT ct.id AS movement_id,ct.source_account_id AS account_id,ct.transfer_date AS entry_at,'outflow' AS flow_type,ct.amount,'Transfer' AS method,ct.reference,CONCAT('To ',COALESCE(dst.account_name,'account')) AS title,'Internal transfer' AS category,'Transfer' AS source,ct.notes AS detail,COALESCE(src.account_name,'Cash account') AS account_name FROM cash_transfers ct LEFT JOIN cash_accounts src ON src.id=ct.source_account_id LEFT JOIN cash_accounts dst ON dst.id=ct.target_account_id WHERE ct.branch_id=? AND ct.status='posted' AND ct.transfer_date>=? AND ct.transfer_date<DATE_ADD(?,INTERVAL 1 DAY)".($accountFilter>0?' AND ct.source_account_id=?':'');
$targetTransferRowsSql="SELECT ct.id AS movement_id,ct.target_account_id AS account_id,ct.transfer_date AS entry_at,'inflow' AS flow_type,ct.amount,'Transfer' AS method,ct.reference,CONCAT('From ',COALESCE(src.account_name,'account')) AS title,'Internal transfer' AS category,'Transfer' AS source,ct.notes AS detail,COALESCE(dst.account_name,'Cash account') AS account_name FROM cash_transfers ct LEFT JOIN cash_accounts src ON src.id=ct.source_account_id LEFT JOIN cash_accounts dst ON dst.id=ct.target_account_id WHERE ct.branch_id=? AND ct.status='posted' AND ct.transfer_date>=? AND ct.transfer_date<DATE_ADD(?,INTERVAL 1 DAY)".($accountFilter>0?' AND ct.target_account_id=?':'');
$rowParams=[];
for ($i=0;$i<4;$i++) {
    $rowParams=array_merge($rowParams,$dateParams);
    if ($accountFilter>0) { $rowParams[]=$accountFilter; }
}
$rowsSql='SELECT * FROM ('.$cashRowsSql.' UNION ALL '.$manualRowsSql.' UNION ALL '.$sourceTransferRowsSql.' UNION ALL '.$targetTransferRowsSql.') movement_rows ORDER BY entry_at DESC,source ASC,movement_id DESC,account_id ASC LIMIT '.$pageSize.' OFFSET '.$offset;
$rows=db_all($rowsSql,$rowParams);
$pageUrl=static fn(int $targetPage):string=>url('/admin/cashbook.php?'.http_build_query(['account_id'=>$accountFilter,'from'=>$from,'to'=>$to,'page'=>$targetPage]));
$currentBalance=$accountFilter>0?($accountBalances[$accountFilter]??0.0):array_sum(array_map(static fn($a)=>(int)$a['is_active']===1?($accountBalances[(int)$a['id']]??0.0):0.0,$accounts));
$closingDate=trim((string)($_GET['closing_date'] ?? date('Y-m-d'))); if (!valid_date($closingDate)) { $closingDate=date('Y-m-d'); }
$closingRows=db_all('SELECT cc.*,ca.account_name,a.full_name AS closed_by_name FROM cash_closings cc JOIN cash_accounts ca ON ca.id=cc.account_id LEFT JOIN admins a ON a.id=cc.closed_by WHERE cc.branch_id=? ORDER BY cc.closing_date DESC,cc.id DESC LIMIT 30',[$branchId]);
$activeAccounts=array_values(array_filter($accounts,static fn($a)=>(int)$a['is_active']===1));
$admin_page_title='Cashbook & account controls';
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Branch cash control · <?= e($branch['name']) ?></span><h1>Every movement, in one book.</h1><p>Sales receipts, operating expenses, manual inflows/outflows, account transfers, and physical cash closings. This is an operational cashbook, not double-entry accounting.</p></div><div class="heading-kpi"><span>Current branch balance</span><strong><?= money($currentBalance) ?></strong></div></div>
<?php if ($error!==''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<section class="cashbook-account-grid"><?php foreach ($accounts as $account): ?><article class="panel cashbook-account-card"><div><span class="eyebrow"><?= e(ucwords(str_replace('_',' ',$account['account_type']))) ?><?= (int)$account['is_default']?' · Default':'' ?></span><h2><?= e($account['account_name']) ?></h2></div><strong><?= money($accountBalances[(int)$account['id']]??0) ?></strong><span class="status-chip <?= (int)$account['is_active']?'status-success':'status-muted' ?>"><?= (int)$account['is_active']?'Active':'Inactive' ?></span><?php if ((int)$account['is_active']): ?><div class="cashbook-account-actions"><?php if (!(int)$account['is_default']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="set_default_account"><input type="hidden" name="account_id" value="<?= (int)$account['id'] ?>"><button class="button button-outline button-sm" type="submit">Make default</button></form><form method="post" data-confirm="Deactivate this account? Historical entries remain, and the current balance must be zero."><?= csrf_field() ?><input type="hidden" name="action" value="deactivate_account"><input type="hidden" name="account_id" value="<?= (int)$account['id'] ?>"><button class="button button-quiet button-sm" type="submit">Deactivate</button></form><?php endif; ?></div><?php endif; ?></article><?php endforeach; ?></section>
<div class="cashbook-workflow-grid"><section class="panel"><div class="panel-heading"><div><span class="eyebrow">Post directly</span><h2>Record a cash movement</h2><p>Use for non-sale income or operating movements; sale receipts and expenses are added from their own workflows.</p></div></div><form method="post" class="admin-form"><?= csrf_field() ?><input type="hidden" name="action" value="post_entry"><div class="form-grid-2"><label>Account<select name="account_id" required><?php foreach ($activeAccounts as $account): ?><option value="<?= (int)$account['id'] ?>"<?= (int)$account['is_default']?' selected':'' ?>><?= e($account['account_name']) ?></option><?php endforeach; ?></select></label><label>Flow<select name="flow_type" required><option value="inflow">Money in</option><option value="outflow">Money out</option></select></label></div><div class="form-grid-2"><label>Category<input name="category" maxlength="100" required placeholder="e.g. Owner contribution"></label><label>Title<input name="title" maxlength="220" required></label></div><div class="form-grid-2"><label>Amount<input type="number" name="amount" min="0.01" step="0.01" required></label><label>Date<input type="date" name="entry_date" value="<?= e(date('Y-m-d')) ?>" required></label></div><div class="form-grid-2"><label>Reference<input name="reference" maxlength="120"></label><label>Notes<input name="notes" maxlength="3000"></label></div><button class="button button-primary" type="submit">Post movement</button></form></section>
<section class="panel"><div class="panel-heading"><div><span class="eyebrow">Account to account</span><h2>Transfer funds</h2><p>Transfers reduce one account and increase another; they do not change the branch total.</p></div></div><form method="post" class="admin-form"><?= csrf_field() ?><input type="hidden" name="action" value="post_transfer"><div class="form-grid-2"><label>From<select name="source_account_id" required><?php foreach ($activeAccounts as $account): ?><option value="<?= (int)$account['id'] ?>"><?= e($account['account_name']) ?></option><?php endforeach; ?></select></label><label>To<select name="target_account_id" required><?php foreach ($activeAccounts as $account): ?><option value="<?= (int)$account['id'] ?>"><?= e($account['account_name']) ?></option><?php endforeach; ?></select></label></div><div class="form-grid-2"><label>Amount<input type="number" name="amount" min="0.01" step="0.01" required></label><label>Date<input type="date" name="transfer_date" value="<?= e(date('Y-m-d')) ?>" required></label></div><div class="form-grid-2"><label>Reference<input name="reference" maxlength="120"></label><label>Notes<input name="notes" maxlength="255"></label></div><button class="button button-outline" type="submit">Post internal transfer</button></form></section>
<section class="panel"><div class="panel-heading"><div><span class="eyebrow">Account setup</span><h2>Add a cash / bank account</h2></div></div><form method="post" class="admin-form"><?= csrf_field() ?><input type="hidden" name="action" value="create_account"><div class="form-grid-2"><label>Account name<input name="account_name" maxlength="100" required placeholder="e.g. bKash Main"></label><label>Account type<select name="account_type"><option value="cash">Cash</option><option value="mobile_wallet">Mobile wallet</option><option value="bank">Bank</option><option value="card">Card</option><option value="other">Other</option></select></label></div><label class="check-row"><input type="checkbox" name="is_default" value="1"><span><strong>Make default account</strong><small>The POS uses database-managed payment methods and maps each payment to an account of the same name.</small></span></label><button class="button button-outline" type="submit">Create account</button></form></section>
<section class="panel"><div class="panel-heading"><div><span class="eyebrow">Physical close</span><h2>Record a cash count</h2><p>Variance compares counted funds with posted activity through the closing date.</p></div></div><form method="post" class="admin-form"><?= csrf_field() ?><input type="hidden" name="action" value="close_account"><div class="form-grid-2"><label>Account<select name="account_id" required><?php foreach ($activeAccounts as $account): ?><option value="<?= (int)$account['id'] ?>"><?= e($account['account_name']) ?></option><?php endforeach; ?></select></label><label>Closing date<input type="date" name="closing_date" value="<?= e($closingDate) ?>" required></label></div><div class="form-grid-2"><label>Counted balance<input type="number" name="counted_balance" min="0" step="0.01" required></label><label>Note<input name="note" maxlength="255"></label></div><button class="button button-outline" type="submit">Save cash count</button></form></section></div>
<section class="panel cashbook-entries-panel"><div class="panel-heading"><div><span class="eyebrow">Branch statement</span><h2><?= number_format($movementCount) ?> movements</h2><small>Page <?= (int)$page ?> of <?= (int)$pageCount ?> · 100 per page</small></div><form method="get" class="cashbook-filter"><label>Account<select name="account_id"><option value="0">All accounts</option><?php foreach ($accounts as $account): if (!(int)$account['is_active']) continue; ?><option value="<?= (int)$account['id'] ?>"<?= $accountFilter===(int)$account['id']?' selected':'' ?>><?= e($account['account_name']) ?></option><?php endforeach; ?></select></label><label>From<input type="date" name="from" value="<?= e($from) ?>"></label><label>To<input type="date" name="to" value="<?= e($to) ?>"></label><button class="button button-outline button-sm" type="submit">Apply</button></form></div><div class="cashbook-summary-row"><span>In <strong><?= money($inflowTotal) ?></strong></span><span>Out <strong><?= money($outflowTotal) ?></strong></span><span>Net <strong><?= money($inflowTotal-$outflowTotal) ?></strong></span></div><small class="cashbook-summary-note">Totals cover the full filtered date range; statement rows are paginated.</small><div class="responsive-table"><table><thead><tr><th>When</th><th>Movement</th><th>Account</th><th>Category / method</th><th>Reference</th><th class="align-right">Amount</th></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><td><?= e(date('d M Y · H:i',strtotime((string)$row['entry_at']))) ?></td><td><strong><?= e($row['title']) ?></strong><small><?= e(ucfirst((string)$row['source'])) ?><?= !empty($row['detail'])?' · '.e($row['detail']):'' ?></small></td><td><?= e($row['account_name']) ?></td><td><?= e(ucwords(str_replace('_',' ',(string)$row['category']))) ?> · <?= e($row['method']) ?></td><td><?= e($row['reference'] ?: '—') ?></td><td class="align-right <?= $row['flow_type']==='inflow'?'movement-positive':'movement-negative' ?>"><strong><?= $row['flow_type']==='inflow'?'+':'−' ?><?= money($row['amount']) ?></strong></td></tr><?php endforeach; ?></tbody></table></div><?php if ($pageCount>1): ?><nav class="cashbook-pagination" aria-label="Cashbook statement pages"><?php if ($page>1): ?><a class="button button-outline button-sm" href="<?= e($pageUrl($page-1)) ?>">← Newer</a><?php endif; ?><span>Page <?= (int)$page ?> of <?= (int)$pageCount ?></span><?php if ($page<$pageCount): ?><a class="button button-outline button-sm" href="<?= e($pageUrl($page+1)) ?>">Older →</a><?php endif; ?></nav><?php endif; ?><?php if ($rows===[]): ?><div class="panel-empty"><?= $movementCount===0?'No cashbook movements were recorded for this period.':'No movements appear on this page.' ?></div><?php endif; ?></section>
<section class="panel cash-closing-panel"><div class="panel-heading"><div><span class="eyebrow">Daily reconciliation</span><h2>Recent cash counts</h2></div><span class="panel-period"><?= count($closingRows) ?> close records</span></div><div class="responsive-table"><table><thead><tr><th>Date</th><th>Account</th><th>Expected</th><th>Counted</th><th>Variance</th><th>Closed by</th></tr></thead><tbody><?php foreach ($closingRows as $closing): ?><tr><td><?= e(date('d M Y',strtotime((string)$closing['closing_date']))) ?></td><td><strong><?= e($closing['account_name']) ?></strong><?php if ($closing['note']): ?><small><?= e($closing['note']) ?></small><?php endif; ?></td><td><?= money($closing['expected_balance']) ?></td><td><?= money($closing['counted_balance']) ?></td><td class="<?= (float)$closing['variance']===0.0?'movement-positive':'movement-negative' ?>"><?= money($closing['variance']) ?></td><td><?= e($closing['closed_by_name']??'System') ?></td></tr><?php endforeach; ?></tbody></table></div><?php if ($closingRows===[]): ?><div class="panel-empty">No cash counts have been closed yet.</div><?php endif; ?></section>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
