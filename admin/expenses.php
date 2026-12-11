<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$admin_page_title = 'Operating expenses';
$pdo = db();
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
            $admin = admin_user();
            $stmt = $pdo->prepare('INSERT INTO expenses (category,title,amount,expense_date,description,created_by) VALUES (?,?,?,?,?,?)');
            $stmt->execute([$category,$title,$amount,$date,$description ?: null,(int)$admin['id']]);
            $id = (int)$pdo->lastInsertId();
            audit('expense_created','expense',$id,'Expense recorded: ' . $title . ' · ' . number_format($amount,2) . '.');
            flash_add('success','Expense recorded in the operating ledger.');
            redirect('/admin/expenses.php');
        } elseif ($action === 'delete_expense') {
            $id = max(0,(int)($_POST['id'] ?? 0));
            $find = $pdo->prepare('SELECT title,amount FROM expenses WHERE id=?'); $find->execute([$id]); $row=$find->fetch();
            if ($row) {
                audit('deletion','expense',$id,'Expense entry removed: ' . $row['title'] . ' · ' . number_format((float)$row['amount'],2) . '.');
                $pdo->prepare('DELETE FROM expenses WHERE id=?')->execute([$id]);
                flash_add('success','Expense entry removed and logged.');
            }
            redirect('/admin/expenses.php');
        }
    } catch (Throwable $exception) {
        $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'The expense could not be recorded.';
    }
}
$from = trim((string)($_GET['from'] ?? date('Y-m-01')));
$to = trim((string)($_GET['to'] ?? date('Y-m-d')));
if (!valid_date($from) || !valid_date($to) || $from > $to) { $from = date('Y-m-01'); $to = date('Y-m-d'); }
$stmt = $pdo->prepare('SELECT e.*,a.full_name AS admin_name FROM expenses e LEFT JOIN admins a ON a.id=e.created_by WHERE e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date DESC,e.id DESC LIMIT 250');
$stmt->execute([$from,$to]);
$expenses = $stmt->fetchAll();
$sumStmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ?'); $sumStmt->execute([$from,$to]); $totalAmount=(float)$sumStmt->fetchColumn();
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Micro to macro</span><h1>Every taka, accounted for.</h1><p>Small daily costs and larger operating commitments, all flowing into true net profit.</p></div><div class="heading-kpi"><span>Period total</span><strong><?= money($totalAmount) ?></strong></div></div>
<?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<div class="expense-layout"><section class="panel expense-form-panel"><div class="panel-heading"><div><span class="eyebrow">Record an expense</span><h2>New ledger entry</h2></div><span class="panel-icon">−</span></div><form method="post" action="<?= e(url('/admin/expenses.php')) ?>" class="admin-form"><?= csrf_field() ?><input type="hidden" name="action" value="create_expense"><label>Category<select name="category" required><option value="">Choose a category</option><?php foreach ($categories as $category): ?><option value="<?= e($category['title']) ?>"<?= (($_POST['category'] ?? '')===$category['title'])?' selected':'' ?>><?= e($category['title']) ?></option><?php endforeach; ?></select></label><label>Expense title<input name="title" value="<?= e($_POST['title'] ?? '') ?>" maxlength="220" required placeholder="e.g. Washroom &amp; Floor Cleaning Supplies"></label><div class="form-grid-2"><label>Amount<input type="number" name="amount" min="0.01" step="0.01" value="<?= e($_POST['amount'] ?? '') ?>" required></label><label>Date<input type="date" name="expense_date" value="<?= e($_POST['expense_date'] ?? date('Y-m-d')) ?>" required></label></div><label>Details <span class="muted">Optional</span><textarea name="description" rows="3" maxlength="2000"><?= e($_POST['description'] ?? '') ?></textarea></label><button class="button button-primary button-wide" type="submit">Save expense <span>↗</span></button><p class="form-help">Entries immediately reduce true net profit in the executive overview.</p></form></section>
<section class="panel expense-table-panel"><div class="panel-heading"><div><span class="eyebrow">Operating ledger</span><h2><?= count($expenses) ?> entries</h2></div><form method="get" class="expense-range"><label>From<input type="date" name="from" value="<?= e($from) ?>"></label><label>To<input type="date" name="to" value="<?= e($to) ?>"></label><button class="button button-outline button-sm" type="submit">Apply</button></form></div><div class="responsive-table"><table><thead><tr><th>Date</th><th>Expense</th><th>Category</th><th>Recorded by</th><th class="align-right">Amount</th><th></th></tr></thead><tbody><?php foreach ($expenses as $expense): ?><tr><td><?= e(date('d M Y',strtotime((string)$expense['expense_date']))) ?></td><td><strong><?= e($expense['title']) ?></strong><?php if ($expense['description']): ?><small><?= e($expense['description']) ?></small><?php endif; ?></td><td><span class="status-chip status-muted"><?= e($expense['category']) ?></span></td><td><?= e($expense['admin_name'] ?? 'System') ?></td><td class="align-right"><strong><?= money($expense['amount']) ?></strong></td><td><form method="post" action="<?= e(url('/admin/expenses.php')) ?>" data-confirm="Remove this expense entry? The deletion will be recorded in the audit log."><?= csrf_field() ?><input type="hidden" name="action" value="delete_expense"><input type="hidden" name="id" value="<?= (int)$expense['id'] ?>"><button class="link-danger" type="submit">Remove</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php if ($expenses===[]): ?><div class="panel-empty">No expenses were recorded in this period.</div><?php endif; ?></section></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
