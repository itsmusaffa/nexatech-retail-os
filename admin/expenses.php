<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$admin_page_title = 'Operating expenses';
$pdo = db();
$branch = current_branch($pdo);
$branchId = (int)$branch['id'];
$error = '';
$categories = sections('expense_categories');
$categoryNames = array_map(static fn($item) => (string)$item['title'], $categories);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'create_expense') {
            $category = trim((string)($_POST['category'] ?? ''));
            $title = trim((string)($_POST['title'] ?? ''));
            $amount = amount_value($_POST['amount'] ?? '');
            $date = trim((string)($_POST['expense_date'] ?? date('Y-m-d')));
            $description = trim((string)($_POST['description'] ?? ''));
            if (!in_array($category, $categoryNames, true) || $title === '' || strlen($title) > 220 || $amount === null || $amount <= 0 || !valid_date($date) || strlen($description) > 2000) { throw new RuntimeException('Choose a category, enter a valid amount, title, and date.'); }
            $accountId = max(0,(int)($_POST['account_id'] ?? 0));
            $admin = admin_user();
            $pdo->beginTransaction();
            $accountStmt = $pdo->prepare('SELECT id,account_name FROM cash_accounts WHERE id=? AND branch_id=? AND is_active=1 LIMIT 1 FOR UPDATE');
            $accountStmt->execute([$accountId,$branchId]);
            $account = $accountStmt->fetch();
            if (!$account) { throw new RuntimeException('Choose an active cash / payment account for this branch.'); }
            if (cash_account_balance($pdo,$branchId,$accountId)+0.009<$amount) { throw new RuntimeException('The selected account does not have enough available balance. Record or reconcile an opening balance first.'); }
            $stmt = $pdo->prepare("INSERT INTO expenses (branch_id,cash_account_id,status,category,title,amount,expense_date,description,created_by) VALUES (?,?, 'active',?,?,?,?,?,?)");
            $stmt->execute([$branchId,$accountId,$category,$title,$amount,$date,$description ?: null,(int)$admin['id']]);
            $id = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO cash_ledger (branch_id,account_id,flow_type,source_type,source_id,amount,method,reference,note,created_by,created_at) VALUES (?,?, 'outflow','expense',?,?,?,?,?,?,?)")->execute([$branchId,$accountId,$id,$amount,(string)$account['account_name'],'EXP-' . $id,'Expense: ' . $title,(int)$admin['id'],$date . ' ' . date('H:i:s')]);
            audit('expense_created','expense',$id,'Expense recorded for ' . $branch['name'] . ': ' . $title . ' · ' . number_format($amount,2) . '.');
            $pdo->commit();
            flash_add('success','Expense recorded in the operating ledger.');
            redirect('/admin/expenses.php');
        } elseif ($action === 'void_expense') {
            $id = max(0,(int)($_POST['id'] ?? 0));
            $admin = admin_user();
            $pdo->beginTransaction();
            $find = $pdo->prepare("SELECT title,amount,cash_account_id FROM expenses WHERE id=? AND branch_id=? AND status='active' LIMIT 1 FOR UPDATE"); $find->execute([$id,$branchId]); $row=$find->fetch();
            if ($row) {
                $pdo->prepare("UPDATE expenses SET status='void' WHERE id=? AND branch_id=? AND status='active'")->execute([$id,$branchId]);
                $pdo->prepare("INSERT INTO cashbook_entries (branch_id,account_id,flow_type,category,title,amount,reference,notes,entry_date,status,created_by) VALUES (?,?, 'inflow','Expense reversal',?,?,?,'Voided expense reversal',NOW(),'posted',?)")->execute([$branchId,(int)$row['cash_account_id'],'Reversal · ' . text_substr((string)$row['title'],0,207),(float)$row['amount'],'EXP-' . $id,(int)$admin['id']]);
                audit('expense_voided','expense',$id,'Expense reversed with a traceable cashbook credit: ' . $row['title'] . ' · ' . number_format((float)$row['amount'],2) . '.');
                flash_add('success','Expense voided. Its cashbook outflow has been reversed; the original record remains in the audit trail.');
            }
            $pdo->commit();
            redirect('/admin/expenses.php');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = ($exception instanceof RuntimeException && !($exception instanceof PDOException)) ? $exception->getMessage() : 'The expense could not be recorded.';
    }
}
$from = trim((string)($_GET['from'] ?? date('Y-m-01')));
$to = trim((string)($_GET['to'] ?? date('Y-m-d')));
if (!valid_date($from) || !valid_date($to) || $from > $to) { $from = date('Y-m-01'); $to = date('Y-m-d'); }
$stmt = $pdo->prepare("SELECT e.*,a.full_name AS admin_name,ca.account_name FROM expenses e LEFT JOIN admins a ON a.id=e.created_by LEFT JOIN cash_accounts ca ON ca.id=e.cash_account_id WHERE e.branch_id=? AND e.status='active' AND e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date DESC,e.id DESC LIMIT 250");
$stmt->execute([$branchId,$from,$to]);
$expenses = $stmt->fetchAll();
$sumStmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE branch_id=? AND status='active' AND expense_date BETWEEN ? AND ?"); $sumStmt->execute([$branchId,$from,$to]); $totalAmount=(float)$sumStmt->fetchColumn();
$cashAccounts = db_all('SELECT id,account_name,is_default FROM cash_accounts WHERE branch_id=? AND is_active=1 ORDER BY is_default DESC,account_name',[$branchId]);
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Micro to macro · <?= e($branch['name']) ?></span><h1>Every taka, accounted for.</h1><p>Small daily costs and larger operating commitments, recorded against this branch’s operating cashbook.</p></div><div class="heading-kpi"><span>Period total</span><strong><?= money($totalAmount) ?></strong></div></div>
<?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<div class="expense-layout"><section class="panel expense-form-panel"><div class="panel-heading"><div><span class="eyebrow">Record an expense</span><h2>New ledger entry</h2></div><span class="panel-icon">−</span></div><form method="post" action="<?= e(url('/admin/expenses.php')) ?>" class="admin-form"><?= csrf_field() ?><input type="hidden" name="action" value="create_expense"><label>Category<select name="category" required><option value="">Choose a category</option><?php foreach ($categories as $category): ?><option value="<?= e($category['title']) ?>"<?= (($_POST['category'] ?? '')===$category['title'])?' selected':'' ?>><?= e($category['title']) ?></option><?php endforeach; ?></select></label><label>Expense title<input name="title" value="<?= e($_POST['title'] ?? '') ?>" maxlength="220" required placeholder="e.g. Washroom &amp; Floor Cleaning Supplies"></label><div class="form-grid-2"><label>Amount<input type="number" name="amount" min="0.01" step="0.01" value="<?= e($_POST['amount'] ?? '') ?>" required></label><label>Date<input type="date" name="expense_date" value="<?= e($_POST['expense_date'] ?? date('Y-m-d')) ?>" required></label></div><label>Paid from<select name="account_id" required><option value="">Select account</option><?php foreach ($cashAccounts as $cashAccount): ?><option value="<?= (int)$cashAccount['id'] ?>"<?= (string)($_POST['account_id'] ?? '')===(string)$cashAccount['id']?' selected':'' ?>><?= e($cashAccount['account_name']) ?><?= (int)$cashAccount['is_default']?' · Default':'' ?></option><?php endforeach; ?></select></label><label>Details <span class="muted">Optional</span><textarea name="description" rows="3" maxlength="2000"><?= e($_POST['description'] ?? '') ?></textarea></label><button class="button button-primary button-wide" type="submit">Save expense <span>↗</span></button><p class="form-help">Posted expenses are reflected in this branch’s cashbook and management reports.</p></form></section>
<section class="panel expense-table-panel"><div class="panel-heading"><div><span class="eyebrow">Operating ledger</span><h2><?= count($expenses) ?> entries</h2></div><form method="get" class="expense-range"><label>From<input type="date" name="from" value="<?= e($from) ?>"></label><label>To<input type="date" name="to" value="<?= e($to) ?>"></label><button class="button button-outline button-sm" type="submit">Apply</button></form></div><div class="responsive-table"><table><thead><tr><th>Date</th><th>Expense</th><th>Category</th><th>Paid from</th><th>Recorded by</th><th class="align-right">Amount</th><th></th></tr></thead><tbody><?php foreach ($expenses as $expense): ?><tr><td><?= e(date('d M Y',strtotime((string)$expense['expense_date']))) ?></td><td><strong><?= e($expense['title']) ?></strong><?php if ($expense['description']): ?><small><?= e($expense['description']) ?></small><?php endif; ?></td><td><span class="status-chip status-muted"><?= e($expense['category']) ?></span></td><td><?= e($expense['account_name'] ?? 'Cash') ?></td><td><?= e($expense['admin_name'] ?? 'System') ?></td><td class="align-right"><strong><?= money($expense['amount']) ?></strong></td><td><form method="post" action="<?= e(url('/admin/expenses.php')) ?>" data-confirm="Void this expense and post a traceable cashbook reversal? The original record will remain in the audit trail."><?= csrf_field() ?><input type="hidden" name="action" value="void_expense"><input type="hidden" name="id" value="<?= (int)$expense['id'] ?>"><button class="link-danger" type="submit">Void &amp; reverse</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php if ($expenses===[]): ?><div class="panel-empty">No expenses were recorded in this period.</div><?php endif; ?></section></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
