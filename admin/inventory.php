<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$admin_page_title = 'Inventory & stock ledger';
$pdo = db();
$branch = current_branch($pdo);
$branchId = (int)$branch['id'];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $productId = max(0, (int)($_POST['product_id'] ?? 0));
    $direction = (string)($_POST['direction'] ?? 'in');
    $quantity = max(0, min(1000000, (int)($_POST['quantity'] ?? 0)));
    $note = trim((string)($_POST['note'] ?? ''));
    $serials = parse_serial_list($_POST['serials'] ?? '');
    if ($productId < 1 || !in_array($direction, ['in', 'out'], true) || $quantity < 1 || strlen($note) > 255) {
        $error = 'Choose a product, a positive quantity, and a short adjustment note.';
    } else {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT * FROM products WHERE id=? AND status=? FOR UPDATE');
            $stmt->execute([$productId, 'active']);
            $product = $stmt->fetch();
            if (!$product) { throw new RuntimeException('The selected product is no longer active.'); }
            $delta = $direction === 'in' ? $quantity : -$quantity;
            $branchStock = current_branch_stock($pdo,$branchId,$productId,true);
            if ($branchStock + $delta < 0) { throw new RuntimeException('There is not enough stock at this branch for that removal.'); }
            if ((int)$product['track_serial'] === 1) {
                if (count($serials) !== $quantity) { throw new RuntimeException('Serialized adjustments require exactly one unique IMEI or serial number per unit.'); }
                if ($direction === 'in') {
                    $insert = $pdo->prepare('INSERT INTO product_serials (product_id,branch_id,serial_number,status) VALUES (?,?,?,?)');
                    foreach ($serials as $serial) {
                        $insert->execute([$productId,$branchId,$serial,'available']);
                        $serialId = (int)$pdo->lastInsertId();
                        record_stock_movement($pdo,$productId,1,'adjustment_in',(float)$product['cost_price'],'adjustment',null,$serialId,$note ?: 'Manual stock-in adjustment.',$branchId);
                    }
                } else {
                    $marks = implode(',', array_fill(0, count($serials), '?'));
                    $select = $pdo->prepare("SELECT id,serial_number FROM product_serials WHERE branch_id=? AND product_id=? AND status='available' AND serial_number IN ($marks) FOR UPDATE");
                    $select->execute(array_merge([$branchId,$productId],$serials));
                    $found = $select->fetchAll();
                    if (count($found) !== $quantity) { throw new RuntimeException('Every selected serial must belong to this product and still be available.'); }
                    $remove = $pdo->prepare("UPDATE product_serials SET status='removed' WHERE id=? AND branch_id=? AND status='available'");
                    foreach ($found as $serial) {
                        $remove->execute([(int)$serial['id'],$branchId]);
                        if ($remove->rowCount() !== 1) { throw new RuntimeException('A serial was just changed at this branch. Refresh and try again.'); }
                        record_stock_movement($pdo,$productId,-1,'adjustment_out',(float)$product['cost_price'],'adjustment',null,(int)$serial['id'],$note ?: 'Manual stock-out adjustment.',$branchId);
                    }
                }
            } elseif ($serials !== []) {
                throw new RuntimeException('This product uses bulk quantity tracking and does not accept serial numbers.');
            } else {
                record_stock_movement($pdo,$productId,$delta,$direction === 'in' ? 'adjustment_in' : 'adjustment_out',(float)$product['cost_price'],'adjustment',null,null,$note ?: 'Manual stock adjustment.',$branchId);
            }
            adjust_branch_stock($pdo,$branchId,$productId,$delta);
            audit('stock_adjustment', 'product', $productId, 'Manual ' . ($direction === 'in' ? 'stock-in' : 'stock-out') . ' adjustment of ' . $quantity . ' unit(s) for ' . $product['name'] . '.');
            $pdo->commit();
            flash_add('success', 'Inventory adjustment posted to the stock ledger.');
            redirect('/admin/inventory.php');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $error = ($exception instanceof RuntimeException && !($exception instanceof PDOException)) ? $exception->getMessage() : 'The adjustment could not be applied. Check that serial numbers are unique and try again.';
        }
    }
}
$search = trim((string)($_GET['q'] ?? ''));
$params = [$branchId,'active'];
$sql = 'SELECT p.*,bi.stock_qty AS branch_stock_qty,b.name AS brand_name,c.name AS category_name FROM products p JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? LEFT JOIN brands b ON b.id=p.brand_id LEFT JOIN categories c ON c.id=p.category_id WHERE p.status=?';
if ($search !== '') { $sql .= ' AND (p.name LIKE ? OR p.sku LIKE ? OR b.name LIKE ?)'; $like = '%' . $search . '%'; array_push($params, $like, $like, $like); }
$sql .= ' ORDER BY bi.stock_qty ASC,p.name ASC LIMIT 150';
$productStmt = $pdo->prepare($sql);
$productStmt->execute($params);
$products = $productStmt->fetchAll();
$movementStmt = $pdo->prepare('SELECT m.*,p.name AS product_name,p.sku,a.full_name AS admin_name FROM stock_movements m JOIN products p ON p.id=m.product_id LEFT JOIN admins a ON a.id=m.created_by WHERE m.branch_id=? ORDER BY m.created_at DESC,m.id DESC LIMIT 40');
$movementStmt->execute([$branchId]);
$movements = $movementStmt->fetchAll();
$serialStmt = $pdo->prepare("SELECT ps.serial_number FROM product_serials ps WHERE ps.product_id=? AND ps.branch_id=? AND ps.status='available' ORDER BY ps.id LIMIT 20");
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Stock control · <?= e($branch['name']) ?></span><h1>Inventory, in full view.</h1><p>Every unit in, out, returned, or adjusted at this branch is recorded in one traceable ledger.</p></div><a class="button button-outline" href="<?= e(url('/admin/purchases.php')) ?>">Receive a purchase <span>↗</span></a></div>
<?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<div class="inventory-layout"><section class="panel adjustment-panel"><div class="panel-heading"><div><span class="eyebrow">Manual adjustment</span><h2>Post a stock movement</h2></div><span class="panel-icon">▤</span></div><form method="post" action="<?= e(url('/admin/inventory.php')) ?>" class="admin-form"><?= csrf_field() ?><div class="form-grid-2"><label>Product<select name="product_id" required data-stock-product><option value="">Select a product</option><?php foreach ($products as $product): ?><option value="<?= (int)$product['id'] ?>" data-track="<?= (int)$product['track_serial'] ?>" data-available="<?= (int)$product['branch_stock_qty'] ?>"><?= e($product['name']) ?> · <?= e($product['sku']) ?> (<?= (int)$product['branch_stock_qty'] ?> available)</option><?php endforeach; ?></select></label><label>Movement<select name="direction" required><option value="in">Stock in</option><option value="out">Stock out</option></select></label></div><div class="form-grid-2"><label>Quantity<input type="number" name="quantity" min="1" step="1" required></label><label>Adjustment note<input name="note" maxlength="255" placeholder="Reason for the movement" required></label></div><label data-serial-field>Serials / IMEIs <span class="muted">One identifier per unit. Required for individually tracked products.</span><textarea name="serials" rows="4" placeholder="Enter one serial or IMEI per line"></textarea></label><div class="form-note"><strong data-serial-hint>Select a product to see tracking requirements.</strong><small>Stock is locked and revalidated before the adjustment is committed.</small></div><button class="button button-primary button-wide" type="submit">Post adjustment <span>↗</span></button></form></section>
<section class="panel inventory-table-panel"><div class="panel-heading"><div><span class="eyebrow">Live availability</span><h2>Stock on hand</h2></div><form method="get" class="table-search"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Product, SKU, brand"><button type="submit" aria-label="Search">⌕</button></form></div><div class="responsive-table"><table><thead><tr><th>Product</th><th>Stock</th><th>Mode</th><th>Inventory value · branch</th><th></th></tr></thead><tbody><?php foreach ($products as $product): $stockForState=$product; $stockForState['stock_qty']=$product['branch_stock_qty']; $state = stock_state($stockForState); ?><tr><td><div class="product-table-cell"><img src="<?= e(product_image($product)) ?>" alt=""><span><strong><?= e($product['name']) ?></strong><small><?= e($product['sku']) ?> · <?= e($product['category_name'] ?? '') ?></small></span></div></td><td><strong><?= (int)$product['branch_stock_qty'] ?></strong><small class="<?= e($state['class']) ?>"><?= e($state['label']) ?></small></td><td><?= (int)$product['track_serial'] ? 'Individual serials' : 'Bulk quantity' ?></td><td><?= money((float)$product['branch_stock_qty'] * (float)$product['cost_price']) ?></td><td><?php if ((int)$product['track_serial']): $serialStmt->execute([(int)$product['id'],$branchId]); $availableSerials = array_column($serialStmt->fetchAll(), 'serial_number'); ?><details class="serial-details"><summary>Serials</summary><div><?= e(implode(', ', $availableSerials)) ?></div></details><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section></div>
<section class="panel table-panel movement-panel"><div class="panel-heading"><div><span class="eyebrow">Immutable movement history</span><h2>Recent stock movements</h2></div><span class="panel-period"><?= e($branch['name']) ?> · most recent 40 entries</span></div><div class="responsive-table"><table><thead><tr><th>When</th><th>Product</th><th>Movement</th><th>Units</th><th>Unit cost</th><th>Reference / note</th><th>Recorded by</th></tr></thead><tbody><?php foreach ($movements as $movement): ?><tr><td><?= e(date('d M Y, H:i', strtotime((string)$movement['created_at']))) ?></td><td><strong><?= e($movement['product_name']) ?></strong><small><?= e($movement['sku']) ?></small></td><td><span class="status-chip <?= (float)$movement['quantity'] >= 0 ? 'status-success' : 'status-muted' ?>"><?= e(str_replace('_', ' ', ucfirst((string)$movement['movement_type']))) ?></span></td><td class="<?= (float)$movement['quantity'] >= 0 ? 'movement-positive' : 'movement-negative' ?>"><?= (float)$movement['quantity'] > 0 ? '+' : '' ?><?= e(number_format((float)$movement['quantity'], 0)) ?></td><td><?= money($movement['unit_cost']) ?></td><td><?= e($movement['note'] ?: ($movement['reference_type'] ?? '')) ?></td><td><?= e($movement['admin_name'] ?? 'System') ?></td></tr><?php endforeach; ?></tbody></table></div></section>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
