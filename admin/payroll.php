<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_owner();
$pdo=db();
$branch=current_branch($pdo);
$branchId=(int)$branch['id'];
$error='';
$admin=admin_user();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $action=(string)($_POST['action']??'');
    try {
        if ($action==='save_run') {
            $runId=max(0,(int)($_POST['run_id']??0));
            $start=trim((string)($_POST['period_start']??''));
            $end=trim((string)($_POST['period_end']??''));
            $notes=trim((string)($_POST['notes']??''));
            $rawItems=$_POST['items']??[];
            if (!valid_date($start) || !valid_date($end) || $start>$end || strlen($notes)>3000 || !is_array($rawItems) || count($rawItems)>500) { throw new RuntimeException('Choose a valid payroll period and review the number of employees and notes.'); }
            $pdo->beginTransaction();
            $employeeMap=[];
            foreach (db_all("SELECT ep.id,ep.admin_id,ep.base_salary,a.full_name FROM employee_profiles ep JOIN admins a ON a.id=ep.admin_id WHERE ep.branch_id=? AND ep.is_active=1 AND a.is_active=1 FOR UPDATE",[$branchId]) as $employee) { $employeeMap[(int)$employee['id']]=$employee; }
            $items=[]; $gross=0.0; $deductions=0.0; $net=0.0;
            foreach ($rawItems as $employeeKey=>$row) {
                if (!is_array($row)) { throw new RuntimeException('An employee payroll line is invalid.'); }
                $employeeId=max(0,(int)$employeeKey);
                if ($employeeId<1 || !isset($employeeMap[$employeeId])) { throw new RuntimeException('A payroll line contains an inactive employee or another branch. Refresh and try again.'); }
                $base=amount_value($row['base_pay']??'');
                $overtime=amount_value($row['overtime_pay']??'0');
                $bonus=amount_value($row['bonus']??'0');
                $deduct=amount_value($row['deductions']??'0');
                $note=trim((string)($row['note']??''));
                if ($base===null || $overtime===null || $bonus===null || $deduct===null || strlen($note)>500) { throw new RuntimeException('Enter valid non-negative amounts and short notes for every payroll line.'); }
                $lineGross=round($base+$overtime+$bonus,2);
                $lineNet=round($lineGross-$deduct,2);
                if ($lineNet<0) { throw new RuntimeException('Deductions cannot exceed gross pay for ' . $employeeMap[$employeeId]['full_name'] . '.'); }
                $items[]=['employee_id'=>$employeeId,'base_pay'=>$base,'overtime_pay'=>$overtime,'bonus'=>$bonus,'deductions'=>$deduct,'net_pay'=>$lineNet,'note'=>$note];
                $gross+=$lineGross; $deductions+=$deduct; $net+=$lineNet;
            }
            if ($items===[]) { throw new RuntimeException('Add at least one employee to the payroll run.'); }
            $gross=round($gross,2); $deductions=round($deductions,2); $net=round($net,2);
            if ($runId>0) {
                $lock=$pdo->prepare("SELECT id,status FROM payroll_runs WHERE id=? AND branch_id=? LIMIT 1 FOR UPDATE");
                $lock->execute([$runId,$branchId]); $run=$lock->fetch();
                if (!$run || !in_array($run['status'],['draft','rejected'],true)) { throw new RuntimeException('Only a draft or rejected payroll run can be edited.'); }
                $pdo->prepare("UPDATE payroll_runs SET period_start=?,period_end=?,status='draft',gross_total=?,deduction_total=?,net_total=?,notes=?,review_note=NULL,reviewed_by=NULL,reviewed_at=NULL,approved_by=NULL,approved_at=NULL WHERE id=? AND branch_id=?")->execute([$start,$end,$gross,$deductions,$net,$notes?:null,$runId,$branchId]);
                $pdo->prepare('DELETE FROM payroll_items WHERE payroll_run_id=?')->execute([$runId]);
                $savedRunId=$runId;
            } else {
                $insert=$pdo->prepare("INSERT INTO payroll_runs (branch_id,period_start,period_end,status,gross_total,deduction_total,net_total,notes,created_by) VALUES (?,?,?,'draft',?,?,?,?,?)");
                $insert->execute([$branchId,$start,$end,$gross,$deductions,$net,$notes?:null,(int)$admin['id']]);
                $savedRunId=(int)$pdo->lastInsertId();
            }
            $itemInsert=$pdo->prepare('INSERT INTO payroll_items (payroll_run_id,employee_id,base_pay,overtime_pay,bonus,deductions,net_pay,note) VALUES (?,?,?,?,?,?,?,?)');
            foreach ($items as $item) { $itemInsert->execute([$savedRunId,$item['employee_id'],$item['base_pay'],$item['overtime_pay'],$item['bonus'],$item['deductions'],$item['net_pay'],$item['note']?:null]); }
            audit('payroll_run_saved','payroll_run',$savedRunId,'Saved payroll draft for ' . $branch['name'] . ' covering ' . $start . ' to ' . $end . ' for ' . count($items) . ' employee(s).');
            $pdo->commit();
            flash_add('success','Payroll draft saved. Review every adjustment before submitting it for approval.');
            redirect('/admin/payroll.php?run_id=' . $savedRunId);
        } elseif ($action==='submit_run') {
            $runId=max(0,(int)($_POST['run_id']??0));
            $pdo->beginTransaction();
            $lock=$pdo->prepare("SELECT id,status FROM payroll_runs WHERE id=? AND branch_id=? LIMIT 1 FOR UPDATE");
            $lock->execute([$runId,$branchId]); $run=$lock->fetch();
            $count=$pdo->prepare('SELECT COUNT(*) FROM payroll_items WHERE payroll_run_id=?'); $count->execute([$runId]);
            if (!$run || $run['status']!=='draft' || (int)$count->fetchColumn()<1) { throw new RuntimeException('Only a non-empty draft payroll run can be submitted.'); }
            $pdo->prepare("UPDATE payroll_runs SET status='pending' WHERE id=? AND branch_id=? AND status='draft'")->execute([$runId,$branchId]);
            audit('payroll_run_submitted','payroll_run',$runId,'Payroll run submitted for owner approval.');
            $pdo->commit();
            flash_add('success','Payroll run submitted to the approval queue.');
            redirect('/admin/payroll.php?run_id=' . $runId);
        } elseif ($action==='mark_paid') {
            $runId=max(0,(int)($_POST['run_id']??0));
            $accountId=max(0,(int)($_POST['account_id']??0));
            $pdo->beginTransaction();
            $lock=$pdo->prepare("SELECT * FROM payroll_runs WHERE id=? AND branch_id=? LIMIT 1 FOR UPDATE");
            $lock->execute([$runId,$branchId]); $run=$lock->fetch();
            if (!$run || $run['status']!=='approved' || (float)$run['net_total']<=0) { throw new RuntimeException('Only an approved payroll run with a positive net total can be paid.'); }
            $accountStmt=$pdo->prepare('SELECT id,account_name FROM cash_accounts WHERE id=? AND branch_id=? AND is_active=1 LIMIT 1 FOR UPDATE');
            $accountStmt->execute([$accountId,$branchId]); $account=$accountStmt->fetch();
            if (!$account) { throw new RuntimeException('Choose an active payout account for this branch.'); }
            if (cash_account_balance($pdo,$branchId,$accountId)+0.009<(float)$run['net_total']) { throw new RuntimeException('The selected account does not have enough available balance to cover payroll.'); }
            $title='Payroll ' . date('d M Y',strtotime((string)$run['period_start'])) . ' – ' . date('d M Y',strtotime((string)$run['period_end']));
            $pdo->prepare("INSERT INTO cashbook_entries (branch_id,account_id,flow_type,category,title,amount,reference,notes,entry_date,status,created_by) VALUES (?,?, 'outflow','Payroll',?,?,?,? ,NOW(),'posted',?)")->execute([$branchId,$accountId,$title,(float)$run['net_total'],'PAY-' . $runId,'Payroll payout for approved run ' . $runId . '.',(int)$admin['id']]);
            $pdo->prepare("UPDATE payroll_runs SET status='paid',paid_by=?,paid_at=NOW() WHERE id=? AND branch_id=? AND status='approved'")->execute([(int)$admin['id'],$runId,$branchId]);
            audit('payroll_run_paid','payroll_run',$runId,'Paid payroll of ' . number_format((float)$run['net_total'],2) . ' from ' . $account['account_name'] . '.');
            $pdo->commit();
            flash_add('success','Payroll payout posted to the cashbook.');
            redirect('/admin/payroll.php?run_id=' . $runId);
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error=($exception instanceof RuntimeException&&!($exception instanceof PDOException))?$exception->getMessage():'The payroll run could not be saved. Check that the period is unique and the account has enough funds.';
    }
}
$employees=db_all("SELECT ep.*,a.full_name,a.email FROM employee_profiles ep JOIN admins a ON a.id=ep.admin_id WHERE ep.branch_id=? AND ep.is_active=1 AND a.is_active=1 ORDER BY a.full_name",[$branchId]);
$accountRows=db_all('SELECT id,account_name,is_default FROM cash_accounts WHERE branch_id=? AND is_active=1 ORDER BY is_default DESC,account_name',[$branchId]);
$runId=max(0,(int)($_GET['run_id']??0));
$editRun=null; $editItems=[];
if ($runId>0) {
    $runStmt=$pdo->prepare('SELECT pr.*,a.full_name AS created_by_name,ap.full_name AS approver_name,pb.full_name AS paid_by_name FROM payroll_runs pr LEFT JOIN admins a ON a.id=pr.created_by LEFT JOIN admins ap ON ap.id=pr.reviewed_by LEFT JOIN admins pb ON pb.id=pr.paid_by WHERE pr.id=? AND pr.branch_id=? LIMIT 1');
    $runStmt->execute([$runId,$branchId]); $editRun=$runStmt->fetch()?:null;
    if ($editRun) { foreach (db_all('SELECT * FROM payroll_items WHERE payroll_run_id=? ORDER BY id',[$runId]) as $item) { $editItems[(int)$item['employee_id']]=$item; } }
}
$startDefault=(string)($editRun['period_start']??date('Y-m-01'));
$endDefault=(string)($editRun['period_end']??date('Y-m-t'));
$runRows=db_all('SELECT pr.*,a.full_name AS created_by_name,(SELECT COUNT(*) FROM payroll_items pi WHERE pi.payroll_run_id=pr.id) AS employee_count FROM payroll_runs pr LEFT JOIN admins a ON a.id=pr.created_by WHERE pr.branch_id=? ORDER BY pr.period_start DESC,pr.id DESC LIMIT 40',[$branchId]);
$admin_page_title='Payroll runs & payouts';
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Salary operations · <?= e($branch['name']) ?></span><h1>Pay accurately, with approval.</h1><p>Create admin-entered payroll by period, capture overtime, bonuses and deductions, route it for approval, and post paid runs to the cashbook.</p></div><a class="button button-outline" href="<?= e(url('/admin/attendance.php')) ?>">People &amp; attendance <span>↗</span></a></div>
<?php if ($error!==''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<?php if ($editRun && in_array($editRun['status'],['draft','rejected'],true)): ?><section class="panel payroll-editor"><div class="panel-heading"><div><span class="eyebrow">Editable payroll · <?= e(ucfirst((string)$editRun['status'])) ?></span><h2>Adjust employee pay</h2></div><a class="text-link" href="<?= e(url('/admin/payroll.php')) ?>">New draft ↗</a></div><form method="post" class="admin-form" data-payroll-form><?= csrf_field() ?><input type="hidden" name="action" value="save_run"><input type="hidden" name="run_id" value="<?= (int)$editRun['id'] ?>"><div class="form-grid-2"><label>Period start<input type="date" name="period_start" value="<?= e($startDefault) ?>" required></label><label>Period end<input type="date" name="period_end" value="<?= e($endDefault) ?>" required></label></div><?php if ($employees===[]): ?><div class="panel-empty">Create employee profiles in People &amp; attendance before preparing payroll.</div><?php else: ?><div class="responsive-table"><table><thead><tr><th>Employee</th><th>Base pay</th><th>Overtime</th><th>Bonus</th><th>Deductions</th><th>Net</th><th>Note</th></tr></thead><tbody><?php foreach ($employees as $employee): $item=$editItems[(int)$employee['id']]??null; ?><tr><td><strong><?= e($employee['full_name']) ?></strong><small><?= e($employee['job_title']) ?> · <?= e(ucwords(str_replace('_',' ',$employee['salary_basis']))) ?></small></td><td><input class="payroll-number" type="number" name="items[<?= (int)$employee['id'] ?>][base_pay]" min="0" step="0.01" value="<?= e($item['base_pay']??$employee['base_salary']) ?>" required></td><td><input class="payroll-number" type="number" name="items[<?= (int)$employee['id'] ?>][overtime_pay]" min="0" step="0.01" value="<?= e($item['overtime_pay']??'0') ?>" required></td><td><input class="payroll-number" type="number" name="items[<?= (int)$employee['id'] ?>][bonus]" min="0" step="0.01" value="<?= e($item['bonus']??'0') ?>" required></td><td><input class="payroll-number" type="number" name="items[<?= (int)$employee['id'] ?>][deductions]" min="0" step="0.01" value="<?= e($item['deductions']??'0') ?>" required></td><td><strong><?= $item?money($item['net_pay']):'—' ?></strong></td><td><input type="text" name="items[<?= (int)$employee['id'] ?>][note]" maxlength="500" value="<?= e($item['note']??'') ?>" placeholder="Optional"></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?><label>Run note<textarea name="notes" rows="2" maxlength="3000"><?= e($editRun['notes']??'') ?></textarea></label><div class="payroll-editor-actions"><button class="button button-primary" type="submit">Save payroll draft</button></div></form></section><?php elseif (!$editRun): ?><section class="panel payroll-editor"><div class="panel-heading"><div><span class="eyebrow">New payroll draft</span><h2>Prepare a branch payroll run</h2></div></div><form method="post" class="admin-form" data-payroll-form><?= csrf_field() ?><input type="hidden" name="action" value="save_run"><input type="hidden" name="run_id" value="0"><div class="form-grid-2"><label>Period start<input type="date" name="period_start" value="<?= e($startDefault) ?>" required></label><label>Period end<input type="date" name="period_end" value="<?= e($endDefault) ?>" required></label></div><?php if ($employees===[]): ?><div class="panel-empty">Create employee profiles in People &amp; attendance before preparing payroll.</div><?php else: ?><div class="responsive-table"><table><thead><tr><th>Employee</th><th>Base pay</th><th>Overtime</th><th>Bonus</th><th>Deductions</th><th>Net</th><th>Note</th></tr></thead><tbody><?php foreach ($employees as $employee): ?><tr><td><strong><?= e($employee['full_name']) ?></strong><small><?= e($employee['job_title']) ?> · <?= e(ucwords(str_replace('_',' ',$employee['salary_basis']))) ?></small></td><td><input class="payroll-number" type="number" name="items[<?= (int)$employee['id'] ?>][base_pay]" min="0" step="0.01" value="<?= e($employee['base_salary']) ?>" required></td><td><input class="payroll-number" type="number" name="items[<?= (int)$employee['id'] ?>][overtime_pay]" min="0" step="0.01" value="0" required></td><td><input class="payroll-number" type="number" name="items[<?= (int)$employee['id'] ?>][bonus]" min="0" step="0.01" value="0" required></td><td><input class="payroll-number" type="number" name="items[<?= (int)$employee['id'] ?>][deductions]" min="0" step="0.01" value="0" required></td><td><strong>—</strong></td><td><input type="text" name="items[<?= (int)$employee['id'] ?>][note]" maxlength="500" placeholder="Optional"></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?><label>Run note<textarea name="notes" rows="2" maxlength="3000" placeholder="Period notes / adjustments"></textarea></label><button class="button button-primary" type="submit">Save payroll draft</button></form></section><?php endif; ?>
<?php if ($editRun): ?><section class="panel payroll-detail"><div class="panel-heading"><div><span class="eyebrow">Payroll run · <?= e($editRun['period_start']) ?> – <?= e($editRun['period_end']) ?></span><h2><?= e(ucfirst((string)$editRun['status'])) ?> · <?= money($editRun['net_total']) ?></h2><p>Gross <?= money($editRun['gross_total']) ?> · deductions <?= money($editRun['deduction_total']) ?> · <?= e($editRun['created_by_name']??'Admin') ?><?php if ($editRun['review_note']): ?> · Review: <?= e($editRun['review_note']) ?><?php endif; ?></p></div><span class="status-chip <?= $editRun['status']==='paid'?'status-success':($editRun['status']==='pending'?'status-warning':'status-muted') ?>"><?= e(ucfirst((string)$editRun['status'])) ?></span></div><?php if ($editItems!==[]): ?><div class="responsive-table"><table><thead><tr><th>Employee</th><th>Base</th><th>Overtime</th><th>Bonus</th><th>Deductions</th><th>Net pay</th></tr></thead><tbody><?php foreach ($editItems as $item): $empName=db_value('SELECT a.full_name FROM employee_profiles ep JOIN admins a ON a.id=ep.admin_id WHERE ep.id=?',[(int)$item['employee_id']]); ?><tr><td><?= e($empName?:'Employee') ?></td><td><?= money($item['base_pay']) ?></td><td><?= money($item['overtime_pay']) ?></td><td><?= money($item['bonus']) ?></td><td><?= money($item['deductions']) ?></td><td><strong><?= money($item['net_pay']) ?></strong></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?><div class="payroll-editor-actions"><?php if ($editRun['status']==='draft'): ?><form method="post" data-confirm="Submit this payroll run for owner approval?"><?= csrf_field() ?><input type="hidden" name="action" value="submit_run"><input type="hidden" name="run_id" value="<?= (int)$editRun['id'] ?>"><button class="button button-outline" type="submit">Submit for approval</button></form><?php elseif ($editRun['status']==='approved'): ?><form method="post" data-confirm="Pay this approved payroll and post the payout as a cashbook outflow?"><?= csrf_field() ?><input type="hidden" name="action" value="mark_paid"><input type="hidden" name="run_id" value="<?= (int)$editRun['id'] ?>"><label>Payout account<select name="account_id" required><?php foreach ($accountRows as $account): ?><option value="<?= (int)$account['id'] ?>"><?= e($account['account_name']) ?></option><?php endforeach; ?></select></label><button class="button button-primary" type="submit">Mark paid &amp; post</button></form><?php endif; ?></div></section><?php endif; ?>
<section class="panel payroll-history"><div class="panel-heading"><div><span class="eyebrow">Payroll register</span><h2><?= count($runRows) ?> runs · <?= e($branch['name']) ?></h2></div></div><div class="responsive-table"><table><thead><tr><th>Period</th><th>Employees</th><th>Status</th><th>Gross</th><th>Deductions</th><th>Net total</th><th></th></tr></thead><tbody><?php foreach ($runRows as $row): ?><tr><td><?= e(date('d M Y',strtotime((string)$row['period_start']))) ?> – <?= e(date('d M Y',strtotime((string)$row['period_end']))) ?></td><td><?= (int)$row['employee_count'] ?></td><td><span class="status-chip <?= $row['status']==='paid'?'status-success':($row['status']==='pending'?'status-warning':'status-muted') ?>"><?= e(ucfirst((string)$row['status'])) ?></span></td><td><?= money($row['gross_total']) ?></td><td><?= money($row['deduction_total']) ?></td><td><strong><?= money($row['net_total']) ?></strong></td><td><a class="button button-outline button-sm" href="<?= e(url('/admin/payroll.php?run_id='.(int)$row['id'])) ?>">View / edit ↗</a></td></tr><?php endforeach; ?></tbody></table></div><?php if ($runRows===[]): ?><div class="panel-empty">No payroll runs have been created for this branch.</div><?php endif; ?></section>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
