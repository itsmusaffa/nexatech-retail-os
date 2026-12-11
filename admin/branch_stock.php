<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$pdo = db();
$admin = admin_user();
$branch = current_branch($pdo);
$branchId = (int)$branch['id'];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'submit_count') {
            $productId = max(0,(int)($_POST['product_id'] ?? 0));
            $counted = filter_var($_POST['counted_qty'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000000]]);
            $note = trim((string)($_POST['note'] ?? ''));
            if ($productId < 1 || $counted === false || strlen($note) > 500) { throw new RuntimeException('Choose a product and enter a valid physical count.'); }
            $pdo->beginTransaction();
            $productStmt = $pdo->prepare('SELECT id,name,track_serial FROM products WHERE id=? AND status=? FOR UPDATE');
            $productStmt->execute([$productId,'active']);
            $product = $productStmt->fetch();
            if (!$product) { throw new RuntimeException('That product is no longer active.'); }
            if ((int)$product['track_serial'] === 1) { throw new RuntimeException('Serial-tracked counts require admin reconciliation; submit a transfer request only after the IMEIs are verified.'); }
            $systemQty = current_branch_stock($pdo,$branchId,$productId,true);
            $insert = $pdo->prepare("INSERT INTO stock_count_submissions (branch_id,product_id,system_qty,counted_qty,note,status,submitted_by) VALUES (?,?,?,?,?,'pending',?)");
            $insert->execute([$branchId,$productId,$systemQty,(int)$counted,$note ?: null,(int)$admin['id']]);
            $submissionId = (int)$pdo->lastInsertId();
            audit('stock_count_submitted','stock_count',$submissionId,'Physical stock count submitted for ' . $product['name'] . ' at ' . $branch['name'] . ': system ' . $systemQty . ', counted ' . (int)$counted . '.');
            $pdo->commit();
            flash_add('success','Count submitted for admin approval. The stock ledger is unchanged until reviewed.');
            redirect('/admin/branch_stock.php');
        } elseif ($action === 'request_transfer') {
            $targetId = max(0,(int)($_POST['target_branch_id'] ?? 0));
            $productId = max(0,(int)($_POST['product_id'] ?? 0));
            $quantity = filter_var($_POST['quantity'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);
            $serials = parse_serial_list($_POST['serials'] ?? '');
            $note = trim((string)($_POST['note'] ?? ''));
            if ($targetId < 1 || $targetId === $branchId || $productId < 1 || $quantity === false || strlen($note) > 500) { throw new RuntimeException('Choose a different active target branch, product, and positive transfer quantity.'); }
            $pdo->beginTransaction();
            $targetCheck = $pdo->prepare('SELECT id FROM branches WHERE id=? AND is_active=1 LIMIT 1');
            $targetCheck->execute([$targetId]);
            if (!$targetCheck->fetchColumn()) { throw new RuntimeException('The target branch is not active.'); }
            $productStmt = $pdo->prepare('SELECT id,name,track_serial FROM products WHERE id=? AND status=? FOR UPDATE');
            $productStmt->execute([$productId,'active']);
            $product = $productStmt->fetch();
            if (!$product) { throw new RuntimeException('That product is no longer active.'); }
            $available = current_branch_stock($pdo,$branchId,$productId,true);
            if ($available < (int)$quantity) { throw new RuntimeException('The requested quantity exceeds stock currently available at your branch.'); }
            if ((int)$product['track_serial'] === 1) {
                if (count($serials) !== (int)$quantity) { throw new RuntimeException('Enter exactly one unique IMEI or serial for every tracked unit.'); }
                $marks = implode(',',array_fill(0,count($serials),'?'));
                $serialCheck = $pdo->prepare("SELECT id FROM product_serials WHERE branch_id=? AND product_id=? AND status='available' AND serial_number IN ($marks) FOR UPDATE");
                $serialCheck->execute(array_merge([$branchId,$productId],$serials));
                if (count($serialCheck->fetchAll()) !== (int)$quantity) { throw new RuntimeException('Each serial must be available at this source branch and belong to the selected product.'); }
            } elseif ($serials !== []) {
                throw new RuntimeException('Bulk-tracked products do not accept serial numbers.');
            }
            $insert = $pdo->prepare("INSERT INTO stock_transfer_requests (source_branch_id,target_branch_id,product_id,quantity,serial_numbers,note,status,requested_by) VALUES (?,?,?,?,?,?,'pending',?)");
            $insert->execute([$branchId,$targetId,$productId,(int)$quantity,json_encode($serials,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$note ?: null,(int)$admin['id']]);
            $requestId = (int)$pdo->lastInsertId();
            audit('stock_transfer_requested','stock_transfer',$requestId,'Transfer of ' . (int)$quantity . ' ' . $product['name'] . ' requested from ' . $branch['name'] . '.');
            $pdo->commit();
            flash_add('success','Transfer request submitted for admin approval.');
            redirect('/admin/branch_stock.php');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = ($exception instanceof RuntimeException && !($exception instanceof PDOException)) ? $exception->getMessage() : 'The branch stock request could not be saved.';
    }
}
$products = db_all("SELECT p.id,p.name,p.sku,p.barcode,p.track_serial,p.low_stock_limit,bi.stock_qty FROM products p JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? WHERE p.status='active' ORDER BY p.name",[$branchId]);
$branches = db_all('SELECT id,name FROM branches WHERE is_active=1 AND id<>? ORDER BY name',[$branchId]);
$countStmt = $pdo->prepare('SELECT sc.*,p.name AS product_name,p.sku,a.full_name AS submitted_by_name FROM stock_count_submissions sc JOIN products p ON p.id=sc.product_id LEFT JOIN admins a ON a.id=sc.submitted_by WHERE sc.branch_id=? ORDER BY sc.created_at DESC,sc.id DESC LIMIT 30');
$countStmt->execute([$branchId]);
$countRows = $countStmt->fetchAll();
$transferStmt = $pdo->prepare('SELECT tr.*,p.name AS product_name,p.sku,src.name AS source_name,dst.name AS target_name,a.full_name AS requester_name FROM stock_transfer_requests tr JOIN products p ON p.id=tr.product_id JOIN branches src ON src.id=tr.source_branch_id JOIN branches dst ON dst.id=tr.target_branch_id LEFT JOIN admins a ON a.id=tr.requested_by WHERE tr.source_branch_id=? OR tr.target_branch_id=? ORDER BY tr.created_at DESC,tr.id DESC LIMIT 40');
$transferStmt->execute([$branchId,$branchId]);
$transferRows = $transferStmt->fetchAll();
$admin_page_title = 'Branch stock & requests';
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Branch · <?= e($branch['branch_code']) ?></span><h1>Stock, right where it belongs.</h1><p><?= e($branch['name']) ?> stock is separate from other locations. Counts and transfers are posted only after admin approval.</p></div><?php if (admin_is_owner()): ?><a class="button button-outline" href="<?= e(url('/admin/approvals.php')) ?>">Review approvals <span>↗</span></a><?php endif; ?></div>
<?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<div class="branch-stock-grid"><section class="panel"><div class="panel-heading"><div><span class="eyebrow">Physical count submission</span><h2>Request a count correction</h2><p>Count requests do not change on-hand stock until a manager reviews them.</p></div></div><form method="post" class="admin-form"><?= csrf_field() ?><input type="hidden" name="action" value="submit_count"><label>Bulk-tracked product<select name="product_id" required><option value="">Select product</option><?php foreach ($products as $product): if ((int)$product['track_serial']===1) continue; ?><option value="<?= (int)$product['id'] ?>"><?= e($product['name']) ?> · <?= e($product['sku']) ?> · system <?= (int)$product['stock_qty'] ?></option><?php endforeach; ?></select></label><div class="form-grid-2"><label>Physical count<input type="number" name="counted_qty" min="0" max="1000000" step="1" required></label><label>Note<input name="note" maxlength="500" placeholder="Count sheet / reason"></label></div><button class="button button-outline" type="submit">Submit count for approval</button></form></section>
<section class="panel"><div class="panel-heading"><div><span class="eyebrow">Inter-branch movement</span><h2>Request a transfer</h2><p>Source stock is revalidated when the manager posts the transfer.</p></div></div><form method="post" class="admin-form"><?= csrf_field() ?><input type="hidden" name="action" value="request_transfer"><label>Destination branch<select name="target_branch_id" required><option value="">Choose destination</option><?php foreach ($branches as $target): ?><option value="<?= (int)$target['id'] ?>"><?= e($target['name']) ?></option><?php endforeach; ?></select></label><label>Product<select name="product_id" data-branch-product required><option value="">Select stock</option><?php foreach ($products as $product): ?><option value="<?= (int)$product['id'] ?>" data-track="<?= (int)$product['track_serial'] ?>" data-available="<?= (int)$product['stock_qty'] ?>"><?= e($product['name']) ?> · <?= e($product['sku']) ?> · <?= (int)$product['stock_qty'] ?> available<?= (int)$product['track_serial']?' · serial tracked':'' ?></option><?php endforeach; ?></select></label><div class="form-grid-2"><label>Quantity<input type="number" name="quantity" min="1" max="1000000" step="1" required></label><label>Reason<input name="note" maxlength="500" placeholder="Replenishment / branch request"></label></div><label>IMEI / serial numbers <span class="muted">Required for serial-tracked products; one per line</span><textarea name="serials" rows="3" placeholder="Leave empty for bulk-tracked products"></textarea></label><button class="button button-primary" type="submit">Request transfer <span>↗</span></button></form></section></div>
<section class="panel branch-onhand-panel"><div class="panel-heading"><div><span class="eyebrow">Live branch availability</span><h2><?= count($products) ?> active products</h2></div><span class="panel-period"><?= e($branch['name']) ?></span></div><div class="responsive-table"><table><thead><tr><th>Product</th><th>SKU / barcode</th><th>Tracking</th><th>On hand</th><th>Threshold</th></tr></thead><tbody><?php foreach ($products as $product): $threshold = $product['low_stock_limit'] !== null ? (int)$product['low_stock_limit'] : (int)setting('low_stock_limit','5'); ?><tr><td><strong><?= e($product['name']) ?></strong></td><td><?= e($product['sku']) ?><small><?= e($product['barcode'] ?? '') ?></small></td><td><?= (int)$product['track_serial']?'Serial tracked':'Bulk' ?></td><td><strong><?= (int)$product['stock_qty'] ?></strong></td><td><?= $threshold > 0 ? $threshold : '—' ?></td></tr><?php endforeach; ?></tbody></table></div></section>
<div class="branch-stock-grid"><section class="panel"><div class="panel-heading"><div><span class="eyebrow">Count approvals</span><h2>Recent count requests</h2></div></div><div class="branch-request-list"><?php foreach ($countRows as $row): ?><article class="branch-request-card"><div><strong><?= e($row['product_name']) ?> · <?= e($row['sku']) ?></strong><small>System <?= (int)$row['system_qty'] ?> → counted <?= (int)$row['counted_qty'] ?> · <?= e($row['submitted_by_name'] ?? 'Staff') ?></small><?php if ($row['note']): ?><small><?= e($row['note']) ?></small><?php endif; ?></div><span class="status-chip <?= $row['status']==='approved'?'status-success':($row['status']==='pending'?'status-warning':'status-muted') ?>"><?= e(ucfirst((string)$row['status'])) ?></span></article><?php endforeach; ?><?php if ($countRows===[]): ?><div class="panel-empty">No count requests yet.</div><?php endif; ?></div></section>
<section class="panel"><div class="panel-heading"><div><span class="eyebrow">Transfer requests</span><h2>Recent movements</h2></div></div><div class="branch-request-list"><?php foreach ($transferRows as $row): ?><article class="branch-request-card"><div><strong><?= e($row['product_name']) ?> × <?= (int)$row['quantity'] ?></strong><small><?= e($row['source_name']) ?> → <?= e($row['target_name']) ?> · <?= e($row['requester_name'] ?? 'Staff') ?></small><?php if ($row['review_note']): ?><small><?= e($row['review_note']) ?></small><?php endif; ?></div><span class="status-chip <?= $row['status']==='completed'?'status-success':($row['status']==='pending'?'status-warning':'status-muted') ?>"><?= e(ucfirst((string)$row['status'])) ?></span></article><?php endforeach; ?><?php if ($transferRows===[]): ?><div class="panel-empty">No branch transfer requests yet.</div><?php endif; ?></div></section></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
