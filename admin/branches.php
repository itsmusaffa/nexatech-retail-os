<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_owner();
$pdo = db();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'create_branch') {
            $code = strtoupper(trim((string)($_POST['branch_code'] ?? '')));
            $name = trim((string)($_POST['name'] ?? ''));
            $phone = trim((string)($_POST['phone'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $address = trim((string)($_POST['address'] ?? ''));
            if (!preg_match('/^[A-Z0-9_-]{2,24}$/', $code) || $name === '' || strlen($name) > 140 || strlen($phone) > 60 || ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190)) || strlen($address) > 2000) {
                throw new RuntimeException('Enter a valid branch code and name; contact fields must be valid and within their limits.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO branches (branch_code,name,phone,email,address,is_active,is_default) VALUES (?,?,?,?,?,1,0)');
            $stmt->execute([$code,$name,$phone ?: null,$email ?: null,$address ?: null]);
            $branchId = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO branch_inventory (branch_id,product_id,stock_qty) SELECT ?,id,0 FROM products')->execute([$branchId]);
            $pdo->prepare("INSERT INTO cash_accounts (branch_id,account_name,account_type,is_default,is_active,created_by) VALUES (?,'Cash','cash',1,1,?)")->execute([$branchId,(int)admin_user()['id']]);
            audit('branch_created','branch',$branchId,'Branch created: ' . $code . ' · ' . $name . '.');
            $pdo->commit();
            flash_add('success','Branch created. Assign staff and receive stock into it before making sales.');
            redirect('/admin/branches.php');
        } elseif ($action === 'set_default') {
            $branchId = max(0,(int)($_POST['branch_id'] ?? 0));
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT id,name FROM branches WHERE id=? AND is_active=1 LIMIT 1 FOR UPDATE');
            $lock->execute([$branchId]);
            $branchRow = $lock->fetch();
            if (!$branchRow) { throw new RuntimeException('Choose an active branch.'); }
            $pdo->prepare('UPDATE branches SET is_default=CASE WHEN id=? THEN 1 ELSE 0 END')->execute([$branchId]);
            audit('branch_default_changed','branch',$branchId,'Default storefront / setup branch changed to ' . $branchRow['name'] . '.');
            $pdo->commit();
            unset($_SESSION['_selected_branch_id']);
            flash_add('success','Default branch updated.');
            redirect('/admin/branches.php');
        } elseif ($action === 'set_active') {
            $branchId = max(0,(int)($_POST['branch_id'] ?? 0));
            $activeText = (string)($_POST['is_active'] ?? '');
            if (!in_array($activeText,['0','1'],true)) { throw new RuntimeException('Choose a valid branch status.'); }
            $active = (int)$activeText;
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT id,name,is_default,is_active FROM branches WHERE id=? LIMIT 1 FOR UPDATE');
            $lock->execute([$branchId]);
            $branchRow = $lock->fetch();
            if (!$branchRow) { throw new RuntimeException('That branch does not exist.'); }
            if ($active === 0 && (int)$branchRow['is_default'] === 1) { throw new RuntimeException('Choose another default branch before deactivating this one.'); }
            if ($active === 0) {
                $staffCheck = $pdo->prepare("SELECT COUNT(*) FROM admins WHERE role='staff' AND is_active=1 AND branch_id=?");
                $staffCheck->execute([$branchId]);
                $stockCheck = $pdo->prepare('SELECT COALESCE(SUM(stock_qty),0) FROM branch_inventory WHERE branch_id=?');
                $stockCheck->execute([$branchId]);
                $pendingCheck = $pdo->prepare("SELECT (SELECT COUNT(*) FROM stock_transfer_requests WHERE status='pending' AND (source_branch_id=? OR target_branch_id=?)) + (SELECT COUNT(*) FROM stock_count_submissions WHERE status='pending' AND branch_id=?)");
                $pendingCheck->execute([$branchId,$branchId,$branchId]);
                $workCheck = $pdo->prepare("SELECT
                    (SELECT COUNT(*) FROM web_orders WHERE branch_id=? AND status IN ('pending','confirmed')) +
                    (SELECT COUNT(*) FROM purchases WHERE branch_id=? AND status='pending') +
                    (SELECT COUNT(*) FROM sales s LEFT JOIN (SELECT sale_id,SUM(amount) AS paid FROM sale_payments GROUP BY sale_id) pay ON pay.sale_id=s.id WHERE s.branch_id=? AND s.status='completed' AND s.total-COALESCE(pay.paid,0)>0.009) +
                    (SELECT COUNT(*) FROM warranty_claims WHERE branch_id=? AND status<>'completed') +
                    (SELECT COUNT(*) FROM leave_records WHERE branch_id=? AND status='pending') +
                    (SELECT COUNT(*) FROM payroll_runs WHERE branch_id=? AND status IN ('pending','approved'))");
                $workCheck->execute(array_fill(0,6,$branchId));
                $accountCheck=$pdo->prepare('SELECT id FROM cash_accounts WHERE branch_id=? FOR UPDATE');
                $accountCheck->execute([$branchId]);
                $hasCashBalance=false;
                foreach ($accountCheck->fetchAll() as $cashAccount) {
                    if (abs(cash_account_balance($pdo,$branchId,(int)$cashAccount['id']))>0.009) { $hasCashBalance=true; break; }
                }
                if ((int)$staffCheck->fetchColumn()>0 || abs((float)$stockCheck->fetchColumn())>0.009 || (int)$pendingCheck->fetchColumn()>0 || (int)$workCheck->fetchColumn()>0 || $hasCashBalance) {
                    throw new RuntimeException('Before deactivation, reassign staff, clear branch stock and cash balances, and resolve open orders, purchases, customer dues, service claims, leave, payroll, counts, and transfers.');
                }
            }
            $pdo->prepare('UPDATE branches SET is_active=? WHERE id=?')->execute([$active,$branchId]);
            audit($active ? 'branch_activated' : 'branch_deactivated','branch',$branchId,($active ? 'Activated ' : 'Deactivated ') . 'branch ' . $branchRow['name'] . '.');
            $pdo->commit();
            flash_add('success',$active ? 'Branch activated.' : 'Branch deactivated. Historical records remain available.');
            redirect('/admin/branches.php');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = ($exception instanceof RuntimeException && !($exception instanceof PDOException)) ? $exception->getMessage() : 'The branch change could not be saved. Check for a duplicate branch code.';
    }
}
$rows = db_all("SELECT b.*,COALESCE(i.stock_units,0) AS stock_units,(SELECT COUNT(*) FROM admins a WHERE a.role='staff' AND a.is_active=1 AND a.branch_id=b.id) AS staff_count FROM branches b LEFT JOIN (SELECT branch_id,SUM(stock_qty) AS stock_units FROM branch_inventory GROUP BY branch_id) i ON i.branch_id=b.id ORDER BY b.is_default DESC,b.is_active DESC,b.name");
$admin_page_title = 'Branch management';
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Multi-branch operations</span><h1>One system, every location.</h1><p>Branches share a catalog and customer ledger, while stock, cashbook, attendance, and operational reports stay branch-aware.</p></div></div>
<?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<div class="branch-admin-layout"><section class="panel"><div class="panel-heading"><div><span class="eyebrow">Create a location</span><h2>New branch</h2></div></div><form method="post" class="admin-form"><?= csrf_field() ?><input type="hidden" name="action" value="create_branch"><div class="form-grid-2"><label>Branch code<input name="branch_code" maxlength="24" pattern="[A-Za-z0-9_-]{2,24}" placeholder="e.g. GULSHAN" required></label><label>Branch name<input name="name" maxlength="140" required></label></div><div class="form-grid-2"><label>Phone<input name="phone" maxlength="60"></label><label>Email<input type="email" name="email" maxlength="190"></label></div><label>Address<textarea name="address" rows="2" maxlength="2000"></textarea></label><button class="button button-primary" type="submit">Add branch <span>＋</span></button><p class="form-help">New locations start with zero inventory and a default Cash account. Add stock using an approved purchase or transfer.</p></form></section>
<section class="panel"><div class="panel-heading"><div><span class="eyebrow">Branch directory</span><h2><?= count($rows) ?> locations</h2></div><span class="panel-period">All records retained</span></div><div class="branch-list"><?php foreach ($rows as $row): ?><article class="branch-card"><div><span class="eyebrow"><?= e($row['branch_code']) ?><?= (int)$row['is_default'] ? ' · Default' : '' ?></span><h3><?= e($row['name']) ?></h3><p><?= e($row['address'] ?: 'No address recorded') ?></p><small><?= e($row['phone'] ?: 'No phone') ?><?= $row['email'] ? ' · ' . e($row['email']) : '' ?></small></div><div class="branch-card-stats"><strong><?= (int)$row['stock_units'] ?></strong><small>units on hand</small><strong><?= (int)$row['staff_count'] ?></strong><small>active staff</small></div><div class="branch-card-actions"><span class="status-chip <?= (int)$row['is_active'] ? 'status-success' : 'status-muted' ?>"><?= (int)$row['is_active'] ? 'Active' : 'Inactive' ?></span><?php if ((int)$row['is_active'] && !(int)$row['is_default']): ?><form method="post" data-confirm="Make this the default branch for new setup and unassigned web orders?"><?= csrf_field() ?><input type="hidden" name="action" value="set_default"><input type="hidden" name="branch_id" value="<?= (int)$row['id'] ?>"><button class="button button-outline button-sm" type="submit">Set default</button></form><?php endif; ?><form method="post" data-confirm="<?= (int)$row['is_active'] ? 'Deactivate' : 'Activate' ?> this branch?"><?= csrf_field() ?><input type="hidden" name="action" value="set_active"><input type="hidden" name="branch_id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="is_active" value="<?= (int)$row['is_active'] ? 0 : 1 ?>"><button class="button button-quiet button-sm" type="submit"><?= (int)$row['is_active'] ? 'Deactivate' : 'Activate' ?></button></form></div></article><?php endforeach; ?></div></section></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
