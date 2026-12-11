<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_owner();
$pdo = db();
$error = '';
$admin = admin_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $decision = (string)($_POST['decision'] ?? '');
    $note = trim((string)($_POST['review_note'] ?? ''));
    try {
        if (!in_array($decision,['approve','reject'],true) || strlen($note)>500) { throw new RuntimeException('Choose an approval decision and keep the review note under 500 characters.'); }
        $pdo->beginTransaction();
        if ($action === 'review_count') {
            $id = max(0,(int)($_POST['request_id'] ?? 0));
            $requestStmt = $pdo->prepare('SELECT * FROM stock_count_submissions WHERE id=? LIMIT 1 FOR UPDATE');
            $requestStmt->execute([$id]);
            $request = $requestStmt->fetch();
            if (!$request || $request['status'] !== 'pending') { throw new RuntimeException('That stock-count request is no longer pending.'); }
            $productStmt = $pdo->prepare('SELECT id,name,cost_price,track_serial FROM products WHERE id=? AND status=? FOR UPDATE');
            $productStmt->execute([(int)$request['product_id'],'active']);
            $product = $productStmt->fetch();
            if (!$product || (int)$product['track_serial'] === 1) { throw new RuntimeException('This count cannot be approved automatically. Reconcile the serial-tracked stock with an admin adjustment.'); }
            $current = current_branch_stock($pdo,(int)$request['branch_id'],(int)$request['product_id'],true);
            if ($decision === 'approve') {
                if ($current !== (int)$request['system_qty']) { throw new RuntimeException('Stock changed after this count was submitted. Reject it and submit a fresh physical count.'); }
                $delta = (int)$request['counted_qty'] - $current;
                if ($delta !== 0) {
                    adjust_branch_stock($pdo,(int)$request['branch_id'],(int)$request['product_id'],$delta);
                    record_stock_movement($pdo,(int)$request['product_id'],$delta,'count_adjustment',(float)$product['cost_price'],'stock_count',$id,null,$note ?: 'Approved branch physical count.',(int)$request['branch_id']);
                }
                $status = 'approved';
                audit('stock_count_approved','stock_count',$id,'Approved count for ' . $product['name'] . ': ' . $current . ' → ' . (int)$request['counted_qty'] . '.');
            } else {
                $status = 'rejected';
                audit('stock_count_rejected','stock_count',$id,'Rejected count request for ' . $product['name'] . '.');
            }
            $pdo->prepare('UPDATE stock_count_submissions SET status=?,review_note=?,reviewed_by=?,reviewed_at=NOW() WHERE id=?')->execute([$status,$note ?: null,(int)$admin['id'],$id]);
        } elseif ($action === 'review_transfer') {
            $id = max(0,(int)($_POST['request_id'] ?? 0));
            $requestStmt = $pdo->prepare('SELECT * FROM stock_transfer_requests WHERE id=? LIMIT 1 FOR UPDATE');
            $requestStmt->execute([$id]);
            $request = $requestStmt->fetch();
            if (!$request || $request['status'] !== 'pending') { throw new RuntimeException('That transfer request is no longer pending.'); }
            $sourceId = (int)$request['source_branch_id'];
            $targetId = (int)$request['target_branch_id'];
            $productId = (int)$request['product_id'];
            $productStmt = $pdo->prepare('SELECT id,name,cost_price,track_serial FROM products WHERE id=? AND status=? FOR UPDATE');
            $productStmt->execute([$productId,'active']);
            $product = $productStmt->fetch();
            if (!$product) { throw new RuntimeException('The requested product is no longer active.'); }
            if ($decision === 'approve') {
                $branches = $pdo->prepare('SELECT id FROM branches WHERE id IN (?,?) AND is_active=1 ORDER BY id FOR UPDATE');
                $branches->execute([$sourceId,$targetId]);
                if (count($branches->fetchAll()) !== 2) { throw new RuntimeException('Both transfer branches must remain active.'); }
                $lockIds = [$sourceId,$targetId]; sort($lockIds,SORT_NUMERIC);
                foreach ($lockIds as $lockId) { current_branch_stock($pdo,$lockId,$productId,true); }
                $qty = (int)$request['quantity'];
                if (current_branch_stock($pdo,$sourceId,$productId) < $qty) { throw new RuntimeException('Source branch stock is no longer sufficient. Reject the request and submit a new one.'); }
                $serials = json_decode((string)($request['serial_numbers'] ?? '[]'),true,512,JSON_THROW_ON_ERROR);
                $serials = is_array($serials) ? array_values(array_unique(array_filter(array_map('strval',$serials),static fn($v)=>trim($v)!==''))) : [];
                if ((int)$product['track_serial'] === 1) {
                    if (count($serials) !== $qty) { throw new RuntimeException('The stored serial list does not match the requested quantity.'); }
                    $marks = implode(',',array_fill(0,count($serials),'?'));
                    $serialCheck = $pdo->prepare("SELECT id,serial_number FROM product_serials WHERE branch_id=? AND product_id=? AND status='available' AND serial_number IN ($marks) FOR UPDATE");
                    $serialCheck->execute(array_merge([$sourceId,$productId],$serials));
                    $serialRows = $serialCheck->fetchAll();
                    if (count($serialRows) !== $qty) { throw new RuntimeException('A requested IMEI/serial is no longer available at the source branch.'); }
                } elseif ($serials !== []) {
                    throw new RuntimeException('Bulk products must not contain serial numbers.');
                }
                adjust_branch_stock($pdo,$sourceId,$productId,-$qty);
                adjust_branch_stock($pdo,$targetId,$productId,$qty);
                if ((int)$product['track_serial'] === 1) {
                    $moveSerial = $pdo->prepare('UPDATE product_serials SET branch_id=? WHERE id=? AND branch_id=? AND status=?');
                    foreach ($serialRows as $serial) {
                        $serialId = (int)$serial['id'];
                        $moveSerial->execute([$targetId,$serialId,$sourceId,'available']);
                        if ($moveSerial->rowCount() !== 1) { throw new RuntimeException('A serial changed during transfer posting.'); }
                        record_stock_movement($pdo,$productId,-1,'transfer_out',(float)$product['cost_price'],'stock_transfer',$id,$serialId,$note ?: 'Approved inter-branch transfer.', $sourceId);
                        record_stock_movement($pdo,$productId,1,'transfer_in',(float)$product['cost_price'],'stock_transfer',$id,$serialId,$note ?: 'Approved inter-branch transfer.', $targetId);
                    }
                } else {
                    record_stock_movement($pdo,$productId,-$qty,'transfer_out',(float)$product['cost_price'],'stock_transfer',$id,null,$note ?: 'Approved inter-branch transfer.',$sourceId);
                    record_stock_movement($pdo,$productId,$qty,'transfer_in',(float)$product['cost_price'],'stock_transfer',$id,null,$note ?: 'Approved inter-branch transfer.',$targetId);
                }
                $status = 'completed';
                audit('stock_transfer_approved','stock_transfer',$id,'Transferred ' . $qty . ' ' . $product['name'] . ' from branch ' . $sourceId . ' to ' . $targetId . '.');
            } else {
                $status = 'rejected';
                audit('stock_transfer_rejected','stock_transfer',$id,'Rejected transfer request for ' . $product['name'] . '.');
            }
            $pdo->prepare('UPDATE stock_transfer_requests SET status=?,reviewed_by=?,reviewed_at=NOW(),review_note=? WHERE id=?')->execute([$status,(int)$admin['id'],$note ?: null,$id]);
        } elseif ($action === 'review_leave') {
            $id=max(0,(int)($_POST['request_id']??0));
            $requestStmt=$pdo->prepare('SELECT lr.*,a.full_name FROM leave_records lr JOIN employee_profiles ep ON ep.id=lr.employee_id JOIN admins a ON a.id=ep.admin_id WHERE lr.id=? LIMIT 1 FOR UPDATE');
            $requestStmt->execute([$id]); $leave=$requestStmt->fetch();
            if (!$leave || $leave['status']!=='pending') { throw new RuntimeException('That leave record is no longer pending.'); }
            $status=$decision==='approve'?'approved':'rejected';
            $pdo->prepare('UPDATE leave_records SET status=?,review_note=?,reviewed_by=?,reviewed_at=NOW() WHERE id=?')->execute([$status,$note?:null,(int)$admin['id'],$id]);
            audit('leave_record_'.$status,'leave_record',$id,ucfirst($status).' leave for '.$leave['full_name'].' · '.$leave['leave_type'].' from '.$leave['start_date'].' to '.$leave['end_date'].'.');
        } elseif ($action === 'review_payroll') {
            $id=max(0,(int)($_POST['request_id']??0));
            $requestStmt=$pdo->prepare('SELECT * FROM payroll_runs WHERE id=? LIMIT 1 FOR UPDATE');
            $requestStmt->execute([$id]); $run=$requestStmt->fetch();
            if (!$run || $run['status']!=='pending') { throw new RuntimeException('That payroll run is no longer pending approval.'); }
            $itemCheck=$pdo->prepare('SELECT COUNT(*) FROM payroll_items WHERE payroll_run_id=?'); $itemCheck->execute([$id]);
            if ((int)$itemCheck->fetchColumn()<1 || (float)$run['net_total']<=0) { throw new RuntimeException('A payroll run needs employee pay lines and a positive net total.'); }
            $status=$decision==='approve'?'approved':'rejected';
            $pdo->prepare('UPDATE payroll_runs SET status=?,approved_by=?,approved_at=?,reviewed_by=?,reviewed_at=NOW(),review_note=? WHERE id=?')->execute([$status,$decision==='approve'?(int)$admin['id']:null,$decision==='approve'?date('Y-m-d H:i:s'):null,(int)$admin['id'],$note?:null,$id]);
            audit('payroll_run_'.$status,'payroll_run',$id,ucfirst($status).' payroll run for branch '.$run['branch_id'].' covering '.$run['period_start'].' to '.$run['period_end'].' with net total '.number_format((float)$run['net_total'],2).'.');
        } else {
            throw new RuntimeException('Choose a valid approval queue.');
        }
        $pdo->commit();
        $successMessage=match ($action) {
            'review_leave' => $decision==='approve'?'Leave record approved.':'Leave record rejected.',
            'review_payroll' => $decision==='approve'?'Payroll run approved; it can now be paid from the branch cashbook.':'Payroll run rejected; revise the draft before resubmitting.',
            default => $decision==='approve'?'Request approved and posted.':'Request rejected; stock remains unchanged.',
        };
        flash_add('success',$successMessage);
        redirect('/admin/approvals.php');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = ($exception instanceof RuntimeException && !($exception instanceof PDOException)) ? $exception->getMessage() : 'The approval could not be saved. Refresh the queue and verify the request.';
    }
}
$countRows = db_all("SELECT sc.*,p.name AS product_name,p.sku,b.name AS branch_name,a.full_name AS requester_name FROM stock_count_submissions sc JOIN products p ON p.id=sc.product_id JOIN branches b ON b.id=sc.branch_id LEFT JOIN admins a ON a.id=sc.submitted_by WHERE sc.status='pending' ORDER BY sc.created_at ASC,sc.id ASC LIMIT 100");
$transferRows = db_all("SELECT tr.*,p.name AS product_name,p.sku,src.name AS source_name,dst.name AS target_name,a.full_name AS requester_name FROM stock_transfer_requests tr JOIN products p ON p.id=tr.product_id JOIN branches src ON src.id=tr.source_branch_id JOIN branches dst ON dst.id=tr.target_branch_id LEFT JOIN admins a ON a.id=tr.requested_by WHERE tr.status='pending' ORDER BY tr.created_at ASC,tr.id ASC LIMIT 100");
$leaveRows = db_all("SELECT lr.*,a.full_name AS employee_name,b.name AS branch_name FROM leave_records lr JOIN employee_profiles ep ON ep.id=lr.employee_id JOIN admins a ON a.id=ep.admin_id JOIN branches b ON b.id=lr.branch_id WHERE lr.status='pending' ORDER BY lr.created_at ASC,lr.id ASC LIMIT 100");
$payrollRows = db_all("SELECT pr.*,b.name AS branch_name,a.full_name AS creator_name,(SELECT COUNT(*) FROM payroll_items pi WHERE pi.payroll_run_id=pr.id) AS employee_count FROM payroll_runs pr JOIN branches b ON b.id=pr.branch_id LEFT JOIN admins a ON a.id=pr.created_by WHERE pr.status='pending' ORDER BY pr.created_at ASC,pr.id ASC LIMIT 100");
$pendingTotal=count($countRows)+count($transferRows)+count($leaveRows)+count($payrollRows);
$admin_page_title = 'Branch approvals';
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Controlled business workflows</span><h1>Review before it moves.</h1><p>Stock counts, inter-branch transfers, admin-managed leave, and payroll all require explicit review. Posted decisions retain audit trails.</p></div><span class="due-count-chip"><?= $pendingTotal ?> pending</span></div>
<?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<div class="branch-stock-grid"><section class="panel"><div class="panel-heading"><div><span class="eyebrow">Physical stock counts</span><h2><?= count($countRows) ?> awaiting review</h2></div></div><div class="branch-request-list"><?php foreach ($countRows as $row): ?><article class="branch-request-card"><div><strong><?= e($row['product_name']) ?> · <?= e($row['sku']) ?></strong><small><?= e($row['branch_name']) ?> · system <?= (int)$row['system_qty'] ?> → counted <?= (int)$row['counted_qty'] ?> · <?= e($row['requester_name'] ?? 'Staff') ?></small><?php if ($row['note']): ?><small><?= e($row['note']) ?></small><?php endif; ?><small>Delta <?= (int)$row['counted_qty']-(int)$row['system_qty'] > 0 ? '+' : '' ?><?= (int)$row['counted_qty']-(int)$row['system_qty'] ?></small></div><form method="post" class="approval-actions"><?= csrf_field() ?><input type="hidden" name="action" value="review_count"><input type="hidden" name="request_id" value="<?= (int)$row['id'] ?>"><label class="sr-only">Review note<input name="review_note" maxlength="500" placeholder="Optional review note"></label><button class="button button-primary button-sm" name="decision" value="approve" type="submit">Approve &amp; post</button><button class="button button-quiet button-sm" name="decision" value="reject" type="submit">Reject</button></form></article><?php endforeach; ?><?php if ($countRows===[]): ?><div class="panel-empty">No stock counts need review.</div><?php endif; ?></div></section>
<section class="panel"><div class="panel-heading"><div><span class="eyebrow">Inter-branch transfers</span><h2><?= count($transferRows) ?> awaiting review</h2></div></div><div class="branch-request-list"><?php foreach ($transferRows as $row): $serials=json_decode((string)($row['serial_numbers'] ?? '[]'),true); ?><article class="branch-request-card"><div><strong><?= e($row['product_name']) ?> × <?= (int)$row['quantity'] ?></strong><small><?= e($row['source_name']) ?> → <?= e($row['target_name']) ?> · requested by <?= e($row['requester_name'] ?? 'Staff') ?></small><?php if (is_array($serials) && $serials!==[]): ?><small>IMEI / serials: <?= e(implode(', ',$serials)) ?></small><?php endif; ?><?php if ($row['note']): ?><small><?= e($row['note']) ?></small><?php endif; ?></div><form method="post" class="approval-actions"><?= csrf_field() ?><input type="hidden" name="action" value="review_transfer"><input type="hidden" name="request_id" value="<?= (int)$row['id'] ?>"><label class="sr-only">Review note<input name="review_note" maxlength="500" placeholder="Optional review note"></label><button class="button button-primary button-sm" name="decision" value="approve" type="submit">Approve &amp; post</button><button class="button button-quiet button-sm" name="decision" value="reject" type="submit">Reject</button></form></article><?php endforeach; ?><?php if ($transferRows===[]): ?><div class="panel-empty">No transfers need review.</div><?php endif; ?></div></section></div>
<div class="branch-stock-grid"><section class="panel"><div class="panel-heading"><div><span class="eyebrow">Admin-managed leave</span><h2><?= count($leaveRows) ?> awaiting review</h2></div></div><div class="branch-request-list"><?php foreach ($leaveRows as $row): ?><article class="branch-request-card"><div><strong><?= e($row['employee_name']) ?> · <?= e($row['leave_type']) ?></strong><small><?= e($row['branch_name']) ?> · <?= e(date('d M Y',strtotime((string)$row['start_date']))) ?> – <?= e(date('d M Y',strtotime((string)$row['end_date']))) ?> · <?= e(number_format((float)$row['days'],1)) ?> days</small><?php if ($row['note']): ?><small><?= e($row['note']) ?></small><?php endif; ?></div><form method="post" class="approval-actions"><?= csrf_field() ?><input type="hidden" name="action" value="review_leave"><input type="hidden" name="request_id" value="<?= (int)$row['id'] ?>"><label class="sr-only">Review note<input name="review_note" maxlength="500" placeholder="Optional review note"></label><button class="button button-primary button-sm" name="decision" value="approve" type="submit">Approve</button><button class="button button-quiet button-sm" name="decision" value="reject" type="submit">Reject</button></form></article><?php endforeach; ?><?php if ($leaveRows===[]): ?><div class="panel-empty">No leave records need review.</div><?php endif; ?></div></section>
<section class="panel"><div class="panel-heading"><div><span class="eyebrow">Salary approvals</span><h2><?= count($payrollRows) ?> awaiting approval</h2></div></div><div class="branch-request-list"><?php foreach ($payrollRows as $row): ?><article class="branch-request-card"><div><strong><?= e($row['branch_name']) ?> · <?= e(date('d M Y',strtotime((string)$row['period_start']))) ?> – <?= e(date('d M Y',strtotime((string)$row['period_end']))) ?></strong><small><?= (int)$row['employee_count'] ?> employees · prepared by <?= e($row['creator_name']??'Admin') ?></small><small>Gross <?= money($row['gross_total']) ?> · deductions <?= money($row['deduction_total']) ?> · net <?= money($row['net_total']) ?></small><?php if ($row['notes']): ?><small><?= e($row['notes']) ?></small><?php endif; ?></div><form method="post" class="approval-actions"><?= csrf_field() ?><input type="hidden" name="action" value="review_payroll"><input type="hidden" name="request_id" value="<?= (int)$row['id'] ?>"><label class="sr-only">Review note<input name="review_note" maxlength="500" placeholder="Optional review note"></label><button class="button button-primary button-sm" name="decision" value="approve" type="submit">Approve</button><button class="button button-quiet button-sm" name="decision" value="reject" type="submit">Reject</button></form><a class="text-link" href="<?= e(url('/admin/payroll.php?run_id='.(int)$row['id'])) ?>">Open run ↗</a></article><?php endforeach; ?><?php if ($payrollRows===[]): ?><div class="panel-empty">No payroll runs need approval.</div><?php endif; ?></div></section></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
