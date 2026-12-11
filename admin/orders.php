<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$admin_page_title = 'Web orders';
$pdo = db();
$branch = current_branch($pdo);
$branchId = (int)$branch['id'];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $orderId = max(0, (int)($_POST['order_id'] ?? 0));
    try {
        if ($action === 'confirm_order') {
            $pdo->beginTransaction();
            $orderStmt = $pdo->prepare('SELECT * FROM web_orders WHERE id=? AND branch_id=? FOR UPDATE');
            $orderStmt->execute([$orderId,$branchId]);
            $order = $orderStmt->fetch();
            if (!$order || $order['status'] !== 'pending') { throw new RuntimeException('Only a pending web order can be confirmed.'); }
            $itemStmt = $pdo->prepare('SELECT * FROM web_order_items WHERE web_order_id=? ORDER BY id');
            $itemStmt->execute([$orderId]);
            $orderItems = $itemStmt->fetchAll();
            if ($orderItems === []) { throw new RuntimeException('This order has no item lines.'); }
            $saleCost = 0.0;
            foreach ($orderItems as $orderItem) { $saleCost += (float)$orderItem['unit_cost'] * (int)$orderItem['quantity']; }
            $discountTotal = (float)$order['discount_amount'];
            foreach ($orderItems as $orderItem) { $discountTotal += (float)$orderItem['item_discount']; }
            $netBeforeTax = max(0, (float)$order['subtotal'] - $discountTotal);
            $grossProfit = round($netBeforeTax - $saleCost, 2);
            $temporary = 'TMP-' . bin2hex(random_bytes(12));
            $admin = admin_user();
            $saleStmt = $pdo->prepare("INSERT INTO sales (invoice_number,customer_id,branch_id,web_order_id,sold_at,channel,status,payment_status,subtotal,discount_amount,tax_amount,total,paid_amount,due_amount,trade_in_allowance,cost_total,gross_profit,notes,created_by) VALUES (?,?,?, ?,NOW(),'web','completed','unpaid',?,?,?,?,0,?,0,?,?,?,?)");
            $saleStmt->execute([$temporary,(int)$order['customer_id'],$branchId,$orderId,(float)$order['subtotal'],$discountTotal,(float)$order['tax_amount'],(float)$order['total'],(float)$order['total'],$saleCost,$grossProfit,'Web order ' . $order['order_number'],(int)$admin['id']]);
            $saleId = (int)$pdo->lastInsertId();
            $invoice = 'INV-' . date('Y') . '-' . str_pad((string)$saleId, 6, '0', STR_PAD_LEFT);
            $pdo->prepare('UPDATE sales SET invoice_number=? WHERE id=?')->execute([$invoice,$saleId]);
            $dueLedgerSale = $pdo->prepare("INSERT INTO customer_due_ledger (customer_id,branch_id,sale_id,entry_type,debit,credit,description,created_by,occurred_at,source_type,source_id) VALUES (?,?,?, 'sale',?,0,?,?,NOW(),'sale',?)");
            $dueLedgerSale->execute([(int)$order['customer_id'],$branchId,$saleId,(float)$order['total'],'Web order ' . $order['order_number'] . ' charged.',(int)$admin['id'],$saleId]);
            $productLock = $pdo->prepare("SELECT p.*,COALESCE(bi.stock_qty,0) AS branch_stock_qty FROM products p LEFT JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? WHERE p.id=? AND p.status='active' FOR UPDATE");
            $saleItemInsert = $pdo->prepare('INSERT INTO sale_items (sale_id,product_id,quantity,unit_price,unit_cost,item_discount,total,cost_total,warranty_months) VALUES (?,?,?,?,?,?,?,?,?)');
            $serialUpdate = $pdo->prepare("UPDATE product_serials SET status='sold',sold_sale_item_id=? WHERE id=? AND branch_id=? AND status='available'");
            foreach ($orderItems as $orderItem) {
                $productId = (int)$orderItem['product_id'];
                $qty = (int)$orderItem['quantity'];
                $productLock->execute([$branchId,$productId]);
                $product = $productLock->fetch();
                if (!$product || (int)$product['branch_stock_qty'] < $qty) { throw new RuntimeException('A product in this order no longer has enough stock. The order remains pending.'); }
                $lineTotal = round((float)$orderItem['line_total'], 2);
                $lineCost = round((float)$orderItem['unit_cost'] * $qty, 2);
                $saleItemInsert->execute([$saleId,$productId,$qty,(float)$orderItem['unit_price'],(float)$orderItem['unit_cost'],(float)$orderItem['item_discount'],$lineTotal,$lineCost,(int)$product['warranty_months']]);
                $saleItemId = (int)$pdo->lastInsertId();
                if ((int)$product['track_serial'] === 1) {
                    $available = $pdo->prepare("SELECT id FROM product_serials WHERE branch_id=? AND product_id=? AND status='available' ORDER BY id LIMIT $qty FOR UPDATE");
                    $available->execute([$branchId,$productId]);
                    $serialRows = $available->fetchAll();
                    if (count($serialRows) !== $qty) { throw new RuntimeException('There are not enough available serials to fulfill this order.'); }
                    foreach ($serialRows as $serial) {
                        $serialId = (int)$serial['id'];
                        $serialUpdate->execute([$saleItemId,$serialId,$branchId]);
                        if ($serialUpdate->rowCount() !== 1) { throw new RuntimeException('A serial was just allocated to another order.'); }
                        record_stock_movement($pdo,$productId,-1,'sale',(float)$orderItem['unit_cost'],'sale',$saleId,$serialId,'Web order ' . $order['order_number'] . ' confirmed.',$branchId);
                    }
                } else {
                    record_stock_movement($pdo,$productId,-$qty,'sale',(float)$orderItem['unit_cost'],'sale',$saleId,null,'Web order ' . $order['order_number'] . ' confirmed.',$branchId);
                }
                adjust_branch_stock($pdo,$branchId,$productId,-$qty);
            }
            $pdo->prepare("UPDATE web_orders SET status='confirmed' WHERE id=? AND branch_id=?")->execute([$orderId,$branchId]);
            audit('web_order_confirmed','web_order',$orderId,'Web order ' . $order['order_number'] . ' confirmed as invoice ' . $invoice . '.');
            $pdo->commit();
            flash_add('success','Order confirmed, stock allocated, and invoice ' . $invoice . ' created.');
            redirect('/admin/orders.php');
        } elseif ($action === 'fulfill_order') {
            $stmt = $pdo->prepare("UPDATE web_orders SET status='fulfilled' WHERE id=? AND branch_id=? AND status='confirmed'");
            $stmt->execute([$orderId,$branchId]);
            if ($stmt->rowCount() !== 1) { throw new RuntimeException('Only a confirmed order can be marked fulfilled.'); }
            audit('web_order_fulfilled','web_order',$orderId,'Web order marked fulfilled.');
            flash_add('success','Order marked fulfilled.');
            redirect('/admin/orders.php');
        } elseif ($action === 'cancel_order') {
            $stmt = $pdo->prepare("UPDATE web_orders SET status='cancelled' WHERE id=? AND branch_id=? AND status='pending'");
            $stmt->execute([$orderId,$branchId]);
            if ($stmt->rowCount() !== 1) { throw new RuntimeException('Only a pending order can be cancelled.'); }
            audit('deletion','web_order',$orderId,'Pending web order cancelled.');
            flash_add('success','Pending order cancelled.');
            redirect('/admin/orders.php');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = ($exception instanceof RuntimeException && !($exception instanceof PDOException)) ? $exception->getMessage() : 'The order could not be updated. Please review stock availability.';
    }
}
$filter = (string)($_GET['status'] ?? 'all');
$allowed = ['pending','confirmed','fulfilled','cancelled'];
if ($filter !== 'all' && !in_array($filter, $allowed, true)) { $filter = 'all'; }
$sql = 'SELECT o.*,c.name AS customer_name,c.phone AS customer_phone,(SELECT COUNT(*) FROM web_order_items oi WHERE oi.web_order_id=o.id) AS item_count,(SELECT s.id FROM sales s WHERE s.web_order_id=o.id LIMIT 1) AS sale_id FROM web_orders o JOIN customers c ON c.id=o.customer_id WHERE o.branch_id=?';
$params = [$branchId];
if ($filter !== 'all') { $sql .= ' AND o.status=?'; $params[] = $filter; }
$sql .= ' ORDER BY o.placed_at DESC,o.id DESC LIMIT 120';
$stmt = $pdo->prepare($sql); $stmt->execute($params); $orders = $stmt->fetchAll();
$itemStmt = $pdo->prepare('SELECT oi.quantity,p.name AS product_name,p.sku FROM web_order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.web_order_id=? ORDER BY oi.id');
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Storefront fulfillment · <?= e($branch['name']) ?></span><h1>Orders, from click to collection.</h1><p>Confirm stock, issue an invoice, and follow this branch’s orders through fulfillment.</p></div><span class="page-heading-mark">WEB / 01</span></div>
<?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<section class="panel orders-panel"><div class="panel-heading"><div><span class="eyebrow">Order desk</span><h2><?= count($orders) ?> orders</h2></div><form method="get" class="filter-tabs"><a class="<?= $filter==='all'?'active':'' ?>" href="<?= e(url('/admin/orders.php')) ?>">All</a><?php foreach (['pending','confirmed','fulfilled','cancelled'] as $status): ?><a class="<?= $filter===$status?'active':'' ?>" href="<?= e(url('/admin/orders.php?status=' . $status)) ?>"><?= e(ucfirst($status)) ?></a><?php endforeach; ?></form></div>
<div class="order-list"><?php foreach ($orders as $order): $itemStmt->execute([(int)$order['id']]); $orderLines=$itemStmt->fetchAll(); ?><article class="order-card"><div class="order-card-top"><div><span class="eyebrow"><?= e($order['order_number']) ?></span><h3><?= e($order['customer_name']) ?></h3><span class="order-contact"><?= e($order['customer_phone']) ?> · <?= e(date('d M Y, H:i', strtotime((string)$order['placed_at']))) ?></span></div><div class="order-status-total"><span class="status-chip <?= $order['status']==='pending'?'status-warning':($order['status']==='confirmed'?'status-success':'status-muted') ?>"><?= e(ucfirst((string)$order['status'])) ?></span><strong><?= money($order['total']) ?></strong></div></div><div class="order-card-grid"><div><span class="eyebrow">Items · <?= (int)$order['item_count'] ?></span><?php foreach ($orderLines as $line): ?><p><?= e($line['product_name']) ?> <span>× <?= (int)$line['quantity'] ?></span></p><?php endforeach; ?></div><div><span class="eyebrow">Delivery address</span><p><?= nl2br(e($order['shipping_address'])) ?></p><?php if (!empty($order['customer_note'])): ?><small><?= e($order['customer_note']) ?></small><?php endif; ?></div><div><span class="eyebrow">Payment</span><p><?= e($order['payment_method']) ?> · <?= e(ucfirst((string)$order['payment_status'])) ?></p><span class="eyebrow">VAT included</span><p><?= money($order['tax_amount']) ?></p></div></div><div class="order-card-actions"><span><?php if (!empty($order['sale_id'])): ?><a class="text-link" href="<?= e(url('/admin/invoice.php?id=' . (int)$order['sale_id'])) ?>">Invoice ready ↗</a><?php else: ?>Pending inventory allocation<?php endif; ?></span><div><?php if ($order['status']==='pending'): ?><form method="post" action="<?= e(url('/admin/orders.php')) ?>" data-confirm="Confirm this order, allocate stock, and create an invoice?"><?= csrf_field() ?><input type="hidden" name="action" value="confirm_order"><input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>"><button class="button button-primary button-sm" type="submit">Confirm order</button></form><form method="post" action="<?= e(url('/admin/orders.php')) ?>" data-confirm="Cancel this pending order?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_order"><input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>"><button class="link-danger" type="submit">Cancel</button></form><?php elseif ($order['status']==='confirmed'): ?><form method="post" action="<?= e(url('/admin/orders.php')) ?>" data-confirm="Mark this order fulfilled?"><?= csrf_field() ?><input type="hidden" name="action" value="fulfill_order"><input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>"><button class="button button-outline button-sm" type="submit">Mark fulfilled</button></form><?php endif; ?></div></div></article><?php endforeach; ?></div><?php if ($orders===[]): ?><div class="panel-empty">No orders match this view.</div><?php endif; ?></section>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
