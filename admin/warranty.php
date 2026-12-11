<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$admin_page_title = 'Warranty & service desk';
$pdo = db();
$branch = current_branch($pdo);
$branchId = (int)$branch['id'];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'create_claim') {
            $invoiceNumber = strtoupper(trim((string)($_POST['invoice_number'] ?? '')));
            $productId = max(0,(int)($_POST['product_id'] ?? 0));
            $claimType = (string)($_POST['claim_type'] ?? 'warranty');
            $serialNumber = trim((string)($_POST['serial_number'] ?? ''));
            $unitReceived = isset($_POST['unit_received']);
            $issue = trim((string)($_POST['issue'] ?? ''));
            if ($invoiceNumber === '' || strlen($invoiceNumber) > 50 || $productId < 1 || !in_array($claimType,['warranty','refund','replacement'],true) || $issue === '' || strlen($issue) > 4000 || strlen($serialNumber) > 140) { throw new RuntimeException('Enter a valid invoice, claim type, product, and service issue.'); }
            $pdo->beginTransaction();
            $productCheck = $pdo->prepare('SELECT track_serial,cost_price FROM products WHERE id=? AND status=? FOR UPDATE');
            $productCheck->execute([$productId,'active']);
            $claimProduct = $productCheck->fetch();
            if (!$claimProduct) { throw new RuntimeException('Choose an active product.'); }
            $saleStmt = $pdo->prepare("SELECT id,customer_id,branch_id FROM sales WHERE invoice_number=? AND branch_id=? AND status='completed' LIMIT 1 FOR UPDATE");
            $saleStmt->execute([$invoiceNumber,$branchId]);
            $sale = $saleStmt->fetch();
            if (!$sale) { throw new RuntimeException('No completed sale matches that invoice number.'); }
            $saleItemStmt = $pdo->prepare('SELECT id FROM sale_items WHERE sale_id=? AND product_id=? ORDER BY id LIMIT 1 FOR UPDATE');
            $saleItemStmt->execute([(int)$sale['id'],$productId]);
            $saleItemId = $saleItemStmt->fetchColumn();
            if (!$saleItemId) { throw new RuntimeException('The selected product is not on that invoice.'); }
            if ($serialNumber !== '') {
                $serialStmt = $pdo->prepare("SELECT ps.id,ps.sold_sale_item_id FROM product_serials ps WHERE ps.branch_id=? AND ps.product_id=? AND ps.serial_number=? AND ps.status='sold' LIMIT 1 FOR UPDATE");
                $serialStmt->execute([$branchId,$productId,$serialNumber]);
                $serialRow = $serialStmt->fetch();
                if (!$serialRow || (int)$serialRow['sold_sale_item_id'] !== (int)$saleItemId) { throw new RuntimeException('That serial is not linked to the selected product on this invoice.'); }
            } else {
                $serialRow = null;
                if ((int)$claimProduct['track_serial'] === 1) { throw new RuntimeException('Enter the IMEI or serial number for this individually tracked product.'); }
            }
            $admin = admin_user();
            $temporary = 'TMP-' . bin2hex(random_bytes(12));
            $insert = $pdo->prepare("INSERT INTO warranty_claims (claim_number,claim_type,unit_received,customer_id,branch_id,sale_id,sale_item_id,product_id,serial_number,issue,status,received_at,created_by) VALUES (?,?,?,?,?,?,?,?,?,?, 'received',NOW(),?)");
            $insert->execute([$temporary,$claimType,$unitReceived ? 1 : 0,(int)($sale['customer_id'] ?? 0) ?: null,$branchId,(int)$sale['id'],(int)$saleItemId,$productId,$serialNumber ?: null,$issue,(int)$admin['id']]);
            $claimId = (int)$pdo->lastInsertId();
            $claimNumber = 'WR-' . str_pad((string)$claimId, 6, '0', STR_PAD_LEFT);
            $pdo->prepare('UPDATE warranty_claims SET claim_number=? WHERE id=?')->execute([$claimNumber,$claimId]);
            if ($unitReceived) {
                $serialId = null;
                if ($serialNumber !== '') {
                    $serialStatus = $pdo->prepare("UPDATE product_serials SET status='service' WHERE id=? AND branch_id=? AND status='sold'");
                    $serialStatus->execute([(int)$serialRow['id'],$branchId]);
                    if ($serialStatus->rowCount() !== 1) { throw new RuntimeException('The sold serial changed before service intake.'); }
                    $serialId = (int)$serialRow['id'];
                }
                record_stock_movement($pdo,$productId,1,'return',(float)$claimProduct['cost_price'],'warranty',$claimId,$serialId,'Customer unit received for claim ' . $claimNumber . '.',$branchId);
                record_stock_movement($pdo,$productId,-1,'adjustment_out',(float)$claimProduct['cost_price'],'warranty',$claimId,$serialId,'Returned unit quarantined for service; excluded from sellable stock.',$branchId);
            }
            audit('warranty_claim_created','warranty_claim',$claimId,'Warranty claim ' . $claimNumber . ' opened for invoice ' . $invoiceNumber . '.');
            $pdo->commit();
            flash_add('success','Warranty / service claim ' . $claimNumber . ' opened.');
            redirect('/admin/warranty.php');
        } elseif ($action === 'advance_claim') {
            $claimId = max(0,(int)($_POST['claim_id'] ?? 0));
            $next = (string)($_POST['next_status'] ?? '');
            $pdo->beginTransaction();
            $claimStmt = $pdo->prepare('SELECT * FROM warranty_claims WHERE id=? AND branch_id=? FOR UPDATE');
            $claimStmt->execute([$claimId,$branchId]);
            $claim = $claimStmt->fetch();
            $allowedNext = ['received'=>'sent_to_service','sent_to_service'=>'ready','ready'=>'completed'];
            if (!$claim || !isset($allowedNext[$claim['status']]) || $allowedNext[$claim['status']] !== $next) { throw new RuntimeException('That service status transition is not available.'); }
            $update = $pdo->prepare("UPDATE warranty_claims SET status=?,completed_at=CASE WHEN ?='completed' THEN NOW() ELSE completed_at END WHERE id=?");
            $update->execute([$next,$next,$claimId]);
            if ($next === 'completed' && $claim['claim_type'] === 'warranty' && (int)$claim['unit_received'] === 1) {
                if (!empty($claim['serial_number'])) {
                    $serialUpdate = $pdo->prepare("UPDATE product_serials SET status='sold' WHERE branch_id=? AND product_id=? AND serial_number=? AND status='service'");
                    $serialUpdate->execute([$branchId,(int)$claim['product_id'],(string)$claim['serial_number']]);
                    if ($serialUpdate->rowCount() !== 1) { throw new RuntimeException('The repaired unit serial is no longer marked as in service.'); }
                }
            }
            if ($next === 'completed' && $claim['claim_type'] === 'replacement') {
                $replacementProductStmt = $pdo->prepare('SELECT p.*,COALESCE(bi.stock_qty,0) AS branch_stock_qty FROM products p LEFT JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? WHERE p.id=? AND p.status=? FOR UPDATE');
                $replacementProductStmt->execute([$branchId,(int)$claim['product_id'],'active']);
                $replacementProduct = $replacementProductStmt->fetch();
                if (!$replacementProduct || (int)$replacementProduct['branch_stock_qty'] < 1) { throw new RuntimeException('No replacement unit is currently available. The claim remains at Ready.'); }
                $replacementSerialId = null;
                if ((int)$replacementProduct['track_serial'] === 1) {
                    $availableStmt = $pdo->prepare("SELECT id FROM product_serials WHERE branch_id=? AND product_id=? AND status='available' ORDER BY id LIMIT 1 FOR UPDATE");
                    $availableStmt->execute([$branchId,(int)$replacementProduct['id']]);
                    $availableSerial = $availableStmt->fetch();
                    if (!$availableSerial) { throw new RuntimeException('No available IMEI / serial is ready for replacement.'); }
                    $replacementSerialId = (int)$availableSerial['id'];
                    $serialOut = $pdo->prepare("UPDATE product_serials SET status='sold',sold_sale_item_id=? WHERE id=? AND branch_id=? AND status='available'");
                    $serialOut->execute([(int)$claim['sale_item_id'],$replacementSerialId,$branchId]);
                    if ($serialOut->rowCount() !== 1) { throw new RuntimeException('The replacement serial changed before issue.'); }
                }
                record_stock_movement($pdo,(int)$replacementProduct['id'],-1,'replacement',(float)$replacementProduct['cost_price'],'warranty_claim',$claimId,$replacementSerialId,'Replacement issued for claim ' . $claim['claim_number'] . '.',$branchId);
                adjust_branch_stock($pdo,$branchId,(int)$replacementProduct['id'],-1);
            }
            audit('warranty_status_changed','warranty_claim',$claimId,'Claim ' . $claim['claim_number'] . ' moved from ' . $claim['status'] . ' to ' . $next . '.');
            $pdo->commit();
            flash_add('success','Claim status updated.');
            redirect('/admin/warranty.php');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = ($exception instanceof RuntimeException && !($exception instanceof PDOException)) ? $exception->getMessage() : 'The service claim could not be saved.';
    }
}
$products = db_all("SELECT id,name,sku,track_serial FROM products WHERE status='active' ORDER BY name");
$claims = db_all('SELECT w.*,c.name AS customer_name,s.invoice_number,p.name AS product_name,p.sku,a.full_name AS admin_name FROM warranty_claims w LEFT JOIN customers c ON c.id=w.customer_id LEFT JOIN sales s ON s.id=w.sale_id JOIN products p ON p.id=w.product_id LEFT JOIN admins a ON a.id=w.created_by WHERE w.branch_id=? ORDER BY w.received_at DESC,w.id DESC LIMIT 150',[$branchId]);
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Aftercare &amp; repair workflow · <?= e($branch['name']) ?></span><h1>Service, with care.</h1><p>Link each branch’s claims to the sale, product, and serial while keeping the customer journey visible.</p></div><span class="page-heading-mark">WR / 01</span></div>
<?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<div class="warranty-layout"><section class="panel warranty-form-panel"><div class="panel-heading"><div><span class="eyebrow">Open a claim</span><h2>Warranty / repair intake</h2></div></div><form method="post" action="<?= e(url('/admin/warranty.php')) ?>" class="admin-form"><?= csrf_field() ?><input type="hidden" name="action" value="create_claim"><label>Invoice number<input name="invoice_number" value="<?= e($_POST['invoice_number'] ?? '') ?>" required maxlength="50" placeholder="INV-2026-000001"></label><label>Claim type<select name="claim_type" required><option value="warranty"<?= (($_POST['claim_type'] ?? 'warranty')==='warranty')?' selected':'' ?>>Warranty / repair</option><option value="refund"<?= (($_POST['claim_type'] ?? '')==='refund')?' selected':'' ?>>Return / refund request</option><option value="replacement"<?= (($_POST['claim_type'] ?? '')==='replacement')?' selected':'' ?>>Replacement request</option></select></label><label>Product<select name="product_id" required data-warranty-product><option value="">Select product on invoice</option><?php foreach ($products as $product): ?><option value="<?= (int)$product['id'] ?>" data-track="<?= (int)$product['track_serial'] ?>"<?= (string)($_POST['product_id'] ?? '')===(string)$product['id']?' selected':'' ?>><?= e($product['name']) ?> · <?= e($product['sku']) ?></option><?php endforeach; ?></select></label><label>IMEI / serial <span class="muted">Required for individually tracked products</span><input name="serial_number" value="<?= e($_POST['serial_number'] ?? '') ?>" maxlength="140" data-warranty-serial></label><label class="check-row"><input type="checkbox" name="unit_received" value="1"<?= !isset($_POST['action']) || isset($_POST['unit_received']) ? ' checked' : '' ?>><span><strong>Physical unit received by the service desk</strong><small>Incoming returns are logged and quarantined, not counted as sellable stock.</small></span></label><label>Customer-reported issue<textarea name="issue" rows="5" maxlength="4000" required><?= e($_POST['issue'] ?? '') ?></textarea></label><button class="button button-primary button-wide" type="submit">Open service claim <span>↗</span></button></form></section>
<section class="panel warranty-board"><div class="panel-heading"><div><span class="eyebrow">Active service desk</span><h2><?= count($claims) ?> claims</h2></div></div><div class="warranty-claim-list"><?php foreach ($claims as $claim): $nextStatus = ['received'=>'sent_to_service','sent_to_service'=>'ready','ready'=>'completed'][$claim['status']] ?? null; ?><article class="warranty-claim"><div class="claim-card-top"><div><span class="eyebrow"><?= e($claim['claim_number']) ?> · <?= e(ucfirst((string)$claim['claim_type'])) ?> · <?= e(date('d M Y',strtotime((string)$claim['received_at']))) ?></span><h3><?= e($claim['product_name']) ?></h3><small><?= e($claim['invoice_number'] ?? 'No invoice') ?><?php if ($claim['serial_number']): ?> · <?= e($claim['serial_number']) ?><?php endif; ?></small></div><span class="status-chip <?= $claim['status']==='completed'?'status-success':($claim['status']==='ready'?'status-warning':'status-muted') ?>"><?= e(str_replace('_',' ',ucfirst((string)$claim['status']))) ?></span></div><p class="claim-issue"><?= nl2br(e($claim['issue'])) ?></p><div class="claim-card-bottom"><span><?= e($claim['customer_name'] ?? 'Customer not linked') ?> · <?= e($claim['admin_name'] ?? 'System') ?></span><?php if ($nextStatus !== null): ?><form method="post" action="<?= e(url('/admin/warranty.php')) ?>" data-confirm="Move this claim to <?= e(str_replace('_',' ',$nextStatus)) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="advance_claim"><input type="hidden" name="claim_id" value="<?= (int)$claim['id'] ?>"><input type="hidden" name="next_status" value="<?= e($nextStatus) ?>"><button class="button button-outline button-sm" type="submit">Move to <?= e(str_replace('_',' ',$nextStatus)) ?> <span>→</span></button></form><?php endif; ?></div></article><?php endforeach; ?></div><?php if ($claims===[]): ?><div class="panel-empty">No warranty or repair claims yet.</div><?php endif; ?></section></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
