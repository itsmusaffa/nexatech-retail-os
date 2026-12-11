<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$admin_page_title = 'Wholesale purchases';
$pdo = db();
$error = '';

function apply_purchase_item(PDO $pdo, array $item, int $purchaseId, int $adminId): void
{
    $productStmt = $pdo->prepare('SELECT * FROM products WHERE id=? FOR UPDATE');
    $productStmt->execute([(int)$item['product_id']]);
    $product = $productStmt->fetch();
    if (!$product) { throw new RuntimeException('A product on this purchase no longer exists.'); }
    $qty = (int)$item['quantity'];
    $serials = is_array($item['serials']) ? $item['serials'] : [];
    if ((int)$product['track_serial'] === 1 && count($serials) !== $qty) { throw new RuntimeException('Serialized products require one unique IMEI or serial number for each received unit.'); }
    if ((int)$product['track_serial'] === 0 && $serials !== []) { throw new RuntimeException('Serial numbers were supplied for a bulk-quantity product.'); }
    $unitCost = (float)$item['unit_cost'];
    $oldQty = (int)$product['stock_qty'];
    $newQty = $oldQty + $qty;
    $weightedCost = $newQty > 0 ? round((($oldQty * (float)$product['cost_price']) + ($qty * $unitCost)) / $newQty, 2) : $unitCost;
    $pdo->prepare('UPDATE products SET stock_qty=?,cost_price=? WHERE id=?')->execute([$newQty, $weightedCost, (int)$product['id']]);
    if ((float)$product['cost_price'] !== $weightedCost) {
        audit('price_change','product',(int)$product['id'],'Weighted average buying cost updated from ' . number_format((float)$product['cost_price'],2) . ' to ' . number_format($weightedCost,2) . ' during purchase receiving.');
    }
    if ((int)$product['track_serial'] === 1) {
        $serialInsert = $pdo->prepare('INSERT INTO product_serials (product_id,serial_number,status) VALUES (?,?,?)');
        foreach ($serials as $serial) {
            $serialInsert->execute([(int)$product['id'], $serial, 'available']);
            $serialId = (int)$pdo->lastInsertId();
            record_stock_movement($pdo, (int)$product['id'], 1, 'stock_in', $unitCost, 'purchase', $purchaseId, $serialId, 'Received against wholesale purchase.');
        }
    } else {
        record_stock_movement($pdo, (int)$product['id'], $qty, 'stock_in', $unitCost, 'purchase', $purchaseId, null, 'Received against wholesale purchase.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'create_purchase') {
            $supplierId = max(0, (int)($_POST['supplier_id'] ?? 0));
            $status = (string)($_POST['status'] ?? 'pending');
            $date = trim((string)($_POST['purchased_at'] ?? date('Y-m-d')));
            $discount = amount_value($_POST['discount_amount'] ?? '0');
            $tax = amount_value($_POST['tax_amount'] ?? '0');
            $notes = trim((string)($_POST['notes'] ?? ''));
            $rawItems = $_POST['items'] ?? [];
            if (!in_array($status, ['pending', 'received'], true) || !valid_date($date) || $discount === null || $tax === null || strlen($notes) > 2000 || !is_array($rawItems)) { throw new RuntimeException('Review the supplier, date, status, and purchase totals.'); }
            $supplierCheck = $pdo->prepare('SELECT id FROM suppliers WHERE id=? AND is_active=1');
            $supplierCheck->execute([$supplierId]);
            if (!$supplierCheck->fetchColumn()) { throw new RuntimeException('Choose an active supplier.'); }
            $items = [];
            $subtotal = 0.0;
            foreach ($rawItems as $raw) {
                if (!is_array($raw)) { continue; }
                $productId = max(0, (int)($raw['product_id'] ?? 0));
                $qty = max(0, min(1000000, (int)($raw['quantity'] ?? 0)));
                $unitCost = amount_value($raw['unit_cost'] ?? '');
                if ($productId < 1 && $qty === 0) { continue; }
                if ($productId < 1 || $qty < 1 || $unitCost === null) { throw new RuntimeException('Every purchase line needs a product, positive quantity, and valid unit cost.'); }
                $productCheck = $pdo->prepare('SELECT id,track_serial FROM products WHERE id=? AND status=?');
                $productCheck->execute([$productId, 'active']);
                $product = $productCheck->fetch();
                if (!$product) { throw new RuntimeException('A purchase line refers to an inactive or missing product.'); }
                $serials = parse_serial_list($raw['serials'] ?? '');
                if ((int)$product['track_serial'] === 1 && count($serials) !== $qty) { throw new RuntimeException('Provide exactly one unique serial or IMEI for each serialized unit.'); }
                if ((int)$product['track_serial'] === 0 && $serials !== []) { throw new RuntimeException('Remove serials from bulk-tracked products.'); }
                $lineTotal = round($qty * $unitCost, 2);
                $items[] = ['product_id'=>$productId,'quantity'=>$qty,'unit_cost'=>$unitCost,'line_total'=>$lineTotal,'serials'=>$serials];
                $subtotal += $lineTotal;
            }
            if ($items === [] || $discount > $subtotal) { throw new RuntimeException('Add at least one valid purchase line and keep the discount within the subtotal.'); }
            $total = round($subtotal - $discount + $tax, 2);
            $pdo->beginTransaction();
            $temporary = 'TMP-' . bin2hex(random_bytes(12));
            $admin = admin_user();
            $insert = $pdo->prepare('INSERT INTO purchases (purchase_number,supplier_id,purchased_at,status,subtotal,discount_amount,tax_amount,total,notes,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)');
            $insert->execute([$temporary,$supplierId,$date . ' ' . date('H:i:s'),$status,$subtotal,$discount,$tax,$total,$notes ?: null,(int)$admin['id']]);
            $purchaseId = (int)$pdo->lastInsertId();
            $number = 'PO-' . date('Y', strtotime($date)) . '-' . str_pad((string)$purchaseId, 6, '0', STR_PAD_LEFT);
            $pdo->prepare('UPDATE purchases SET purchase_number=? WHERE id=?')->execute([$number,$purchaseId]);
            $itemInsert = $pdo->prepare('INSERT INTO purchase_items (purchase_id,product_id,quantity,unit_cost,line_total,serials_json) VALUES (?,?,?,?,?,?)');
            foreach ($items as $item) {
                $itemInsert->execute([$purchaseId,$item['product_id'],$item['quantity'],$item['unit_cost'],$item['line_total'],json_encode($item['serials'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
                if ($status === 'received') { apply_purchase_item($pdo, $item, $purchaseId, (int)$admin['id']); }
            }
            audit('purchase_created', 'purchase', $purchaseId, 'Wholesale purchase ' . $number . ' created as ' . $status . '.');
            if ($status === 'received') { audit('purchase_received', 'purchase', $purchaseId, 'Stock received and weighted buying cost recalculated.'); }
            $pdo->commit();
            flash_add('success', $status === 'received' ? 'Purchase received and inventory updated.' : 'Pending purchase order created.');
            redirect('/admin/purchases.php');
        } elseif ($action === 'receive_purchase') {
            $purchaseId = max(0, (int)($_POST['purchase_id'] ?? 0));
            $pdo->beginTransaction();
            $purchaseStmt = $pdo->prepare('SELECT * FROM purchases WHERE id=? FOR UPDATE');
            $purchaseStmt->execute([$purchaseId]);
            $purchase = $purchaseStmt->fetch();
            if (!$purchase || $purchase['status'] !== 'pending') { throw new RuntimeException('Only a pending purchase can be received.'); }
            $itemStmt = $pdo->prepare('SELECT * FROM purchase_items WHERE purchase_id=? ORDER BY id');
            $itemStmt->execute([$purchaseId]);
            $items = $itemStmt->fetchAll();
            foreach ($items as $row) {
                $decoded = json_decode((string)($row['serials_json'] ?? '[]'), true);
                $item = ['product_id'=>(int)$row['product_id'],'quantity'=>(int)$row['quantity'],'unit_cost'=>(float)$row['unit_cost'],'serials'=>is_array($decoded) ? array_values(array_filter(array_map('strval', $decoded))) : []];
                apply_purchase_item($pdo, $item, $purchaseId, (int)admin_user()['id']);
            }
            $pdo->prepare("UPDATE purchases SET status='received' WHERE id=?")->execute([$purchaseId]);
            audit('purchase_received', 'purchase', $purchaseId, 'Pending wholesale purchase received; inventory and weighted cost updated.');
            $pdo->commit();
            flash_add('success', 'Purchase received. Stock and weighted average buying costs are updated.');
            redirect('/admin/purchases.php');
        } elseif ($action === 'cancel_purchase') {
            $purchaseId = max(0, (int)($_POST['purchase_id'] ?? 0));
            $stmt = $pdo->prepare("UPDATE purchases SET status='cancelled' WHERE id=? AND status='pending'");
            $stmt->execute([$purchaseId]);
            if ($stmt->rowCount() === 1) { audit('deletion', 'purchase', $purchaseId, 'Pending purchase cancelled.'); flash_add('success', 'Pending purchase cancelled.'); }
            else { flash_add('warning', 'Only a pending purchase can be cancelled.'); }
            redirect('/admin/purchases.php');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'The purchase could not be saved. Check product lines and serial uniqueness.';
    }
}
$suppliers = db_all('SELECT id,name FROM suppliers WHERE is_active=1 ORDER BY name');
$products = db_all("SELECT id,name,sku,cost_price,track_serial,stock_qty FROM products WHERE status='active' ORDER BY name");
$purchaseRows = db_all('SELECT p.*,s.name AS supplier_name,a.full_name AS created_by_name FROM purchases p JOIN suppliers s ON s.id=p.supplier_id LEFT JOIN admins a ON a.id=p.created_by ORDER BY p.purchased_at DESC,p.id DESC LIMIT 100');
$purchaseItemStmt = $pdo->prepare('SELECT pi.*,p.name AS product_name,p.sku FROM purchase_items pi JOIN products p ON p.id=pi.product_id WHERE pi.purchase_id=? ORDER BY pi.id');
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Wholesale &amp; supplier invoices</span><h1>Purchases, from order to shelf.</h1><p>Record supplier invoices, receive stock, and keep weighted buying costs current.</p></div><span class="page-heading-mark">PO / 26</span></div>
<?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<div class="purchase-layout"><section class="panel purchase-form-panel"><div class="panel-heading"><div><span class="eyebrow">New supplier invoice</span><h2>Create a purchase order</h2></div></div><form method="post" action="<?= e(url('/admin/purchases.php')) ?>" class="admin-form purchase-form" data-purchase-form><?= csrf_field() ?><input type="hidden" name="action" value="create_purchase"><div class="form-grid-3"><label>Supplier<select name="supplier_id" required><option value="">Choose supplier</option><?php foreach ($suppliers as $supplier): ?><option value="<?= (int)$supplier['id'] ?>"><?= e($supplier['name']) ?></option><?php endforeach; ?></select></label><label>Invoice date<input type="date" name="purchased_at" value="<?= e(date('Y-m-d')) ?>" required></label><label>Receiving status<select name="status"><option value="pending">Pending delivery</option><option value="received">Received now</option></select></label></div>
<div class="purchase-lines-head"><strong>Purchase lines</strong><button type="button" class="button button-quiet button-sm" data-add-purchase-line>＋ Add a line</button></div><div class="purchase-line-list" data-purchase-lines><div class="purchase-line-row" data-purchase-row><label>Product<select name="items[0][product_id]" data-purchase-product required><option value="">Select product</option><?php foreach ($products as $product): ?><option value="<?= (int)$product['id'] ?>" data-cost="<?= e($product['cost_price']) ?>" data-track="<?= (int)$product['track_serial'] ?>"><?= e($product['name']) ?> · <?= e($product['sku']) ?></option><?php endforeach; ?></select></label><label>Qty<input type="number" name="items[0][quantity]" min="1" max="1000000" value="1" required></label><label>Unit cost<input type="number" name="items[0][unit_cost]" min="0" step="0.01" data-purchase-cost required></label><label class="purchase-serial-field">IMEI / serials <textarea name="items[0][serials]" rows="1" placeholder="Required for serialized products"></textarea></label><button type="button" class="line-remove" data-remove-purchase-line aria-label="Remove purchase line">×</button></div></div>
<div class="form-grid-3 purchase-totals"><label>Discount<input type="number" name="discount_amount" min="0" step="0.01" value="0"></label><label>Tax / VAT amount<input type="number" name="tax_amount" min="0" step="0.01" value="0"></label><label>Reference note<input name="notes" maxlength="2000" placeholder="Supplier invoice or delivery note"></label></div><p class="form-help">When received, stock is increased atomically and the product’s weighted average buying cost is recalculated.</p><button class="button button-primary button-wide" type="submit">Save purchase order <span>↗</span></button></form></section>
<section class="panel purchase-history"><div class="panel-heading"><div><span class="eyebrow">Supplier ledger</span><h2>Recent purchase orders</h2></div><span class="panel-period"><?= count($purchaseRows) ?> records</span></div><div class="purchase-record-list"><?php foreach ($purchaseRows as $purchase): $purchaseItemStmt->execute([(int)$purchase['id']]); $lineRows = $purchaseItemStmt->fetchAll(); ?><article class="purchase-record"><div class="purchase-record-top"><div><span class="eyebrow"><?= e($purchase['purchase_number']) ?></span><h3><?= e($purchase['supplier_name']) ?></h3><small><?= e(date('d M Y', strtotime((string)$purchase['purchased_at']))) ?></small></div><span class="status-chip <?= $purchase['status'] === 'received' ? 'status-success' : ($purchase['status'] === 'pending' ? 'status-warning' : 'status-muted') ?>"><?= e(ucfirst((string)$purchase['status'])) ?></span></div><div class="purchase-lines-summary"><?php foreach ($lineRows as $line): ?><span><?= e($line['product_name']) ?> <b>× <?= (int)$line['quantity'] ?></b></span><?php endforeach; ?></div><div class="purchase-record-bottom"><strong><?= money($purchase['total']) ?></strong><span><?= e($purchase['created_by_name'] ?? 'System') ?></span><div><?php if ($purchase['status'] === 'pending'): ?><form method="post" action="<?= e(url('/admin/purchases.php')) ?>" data-confirm="Receive this purchase and add all stock to inventory?"><?= csrf_field() ?><input type="hidden" name="action" value="receive_purchase"><input type="hidden" name="purchase_id" value="<?= (int)$purchase['id'] ?>"><button class="button button-primary button-sm" type="submit">Receive stock</button></form><form method="post" action="<?= e(url('/admin/purchases.php')) ?>" data-confirm="Cancel this pending purchase order?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_purchase"><input type="hidden" name="purchase_id" value="<?= (int)$purchase['id'] ?>"><button class="link-danger" type="submit">Cancel</button></form><?php endif; ?></div></div></article><?php endforeach; ?></div></section></div>
<script type="application/json" id="purchase-products-data"><?= json_for_html($products) ?></script>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
