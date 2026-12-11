<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$page_title = 'Secure checkout';
$cart = $_SESSION['cart'] ?? [];
if (!is_array($cart) || $cart === []) { redirect('/cart.php'); }
$branch = current_branch();
$branchId = (int)$branch['id'];
$ids = array_values(array_filter(array_map('intval', array_keys($cart)), static fn($id) => $id > 0));
if ($ids === []) { $_SESSION['cart'] = []; redirect('/cart.php'); }
$marks = implode(',', array_fill(0, count($ids), '?'));
$stmt = db()->prepare("SELECT p.*,COALESCE(bi.stock_qty,0) AS branch_stock_qty,b.name AS brand_name FROM products p LEFT JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? LEFT JOIN brands b ON b.id=p.brand_id WHERE p.id IN ($marks) AND p.status='active'");
$stmt->execute(array_merge([$branchId],$ids));
$products = $stmt->fetchAll();
if ($products === []) { $_SESSION['cart'] = []; redirect('/cart.php'); }
$cartItems = [];
$subtotal = 0.0;
foreach ($products as $product) {
    $qty = min((int)$product['branch_stock_qty'], (int)($cart[(int)$product['id']] ?? 0));
    if ($qty < 1) { continue; }
    $unitPrice = !empty($product['sale_price']) && (float)$product['sale_price'] < (float)$product['price'] ? (float)$product['sale_price'] : (float)$product['price'];
    $lineTotal = round($unitPrice * $qty, 2);
    $cartItems[] = ['product' => $product, 'quantity' => $qty, 'unit_price' => $unitPrice, 'line_total' => $lineTotal];
    $subtotal += $lineTotal;
}
if ($cartItems === []) { $_SESSION['cart'] = []; redirect('/cart.php'); }
$taxRate = max(0, min(100, (float)setting('vat_rate', '0')));
$tax = round($subtotal * $taxRate / 100, 2);
$total = round($subtotal + $tax, 2);
$methods = checkout_options();
$error = '';
$form = ['name' => '', 'phone' => '', 'email' => '', 'address' => '', 'note' => '', 'payment_method' => $methods[0] ?? 'Cash on Delivery'];
$orderNumber = (string)($_GET['order'] ?? '');
$confirmation = null;
if ($orderNumber !== '' && hash_equals((string)($_SESSION['last_order_number'] ?? ''), $orderNumber)) {
    $orderStmt = db()->prepare('SELECT o.*, c.name AS customer_name FROM web_orders o JOIN customers c ON c.id=o.customer_id WHERE o.order_number = ? LIMIT 1');
    $orderStmt->execute([$orderNumber]);
    $confirmation = $orderStmt->fetch() ?: null;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($form as $key => $_) { $form[$key] = trim((string)($_POST[$key] ?? $form[$key])); }
    if ($form['name'] === '' || strlen($form['name']) > 180 || $form['phone'] === '' || strlen($form['phone']) > 60 || $form['address'] === '' || strlen($form['address']) > 2000 || strlen($form['note']) > 1000 || ($form['email'] !== '' && !filter_var($form['email'], FILTER_VALIDATE_EMAIL))) {
        $error = 'Please review your name, phone, email, and delivery address.';
    } elseif (!in_array($form['payment_method'], $methods, true)) {
        $error = 'Choose an available payment method.';
    } else {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $customerStmt = $pdo->prepare('INSERT INTO customers (name, phone, email, address) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), name = VALUES(name), email = VALUES(email), address = VALUES(address)');
            $customerStmt->execute([$form['name'], $form['phone'], $form['email'] !== '' ? $form['email'] : null, $form['address']]);
            $customerId = (int)$pdo->lastInsertId();
            $placedAt = date('Y-m-d H:i:s');
            $temporaryNumber = 'TMP-' . bin2hex(random_bytes(12));
            $orderStmt = $pdo->prepare("INSERT INTO web_orders (order_number,customer_id,branch_id,placed_at,status,payment_method,payment_status,subtotal,discount_amount,tax_amount,total,shipping_address,customer_note) VALUES (?,?,?,?,'pending',?,'unpaid',?,0,?,?,?,?)");
            $orderStmt->execute([$temporaryNumber,$customerId,$branchId,$placedAt,$form['payment_method'],$subtotal,$tax,$total,$form['address'],$form['note'] !== '' ? $form['note'] : null]);
            $orderId = (int)$pdo->lastInsertId();
            $generatedNumber = 'WEB-' . date('Y') . '-' . str_pad((string)$orderId, 6, '0', STR_PAD_LEFT);
            $pdo->prepare('UPDATE web_orders SET order_number = ? WHERE id = ?')->execute([$generatedNumber, $orderId]);
            $productLock = $pdo->prepare("SELECT p.id,p.name,p.price,p.sale_price,p.cost_price,COALESCE(bi.stock_qty,0) AS branch_stock_qty FROM products p LEFT JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? WHERE p.id=? AND p.status='active' FOR UPDATE");
            $itemInsert = $pdo->prepare('INSERT INTO web_order_items (web_order_id, product_id, quantity, unit_price, unit_cost, item_discount, line_total) VALUES (?, ?, ?, ?, ?, 0, ?)');
            foreach ($cartItems as $item) {
                $p = $item['product'];
                $productLock->execute([$branchId,(int)$p['id']]);
                $lockedProduct = $productLock->fetch();
                if (!$lockedProduct || (int)$lockedProduct['branch_stock_qty'] < (int)$item['quantity']) {
                    throw new RuntimeException('One of the pieces in your bag has just sold through. Please review your bag.');
                }
                $currentPrice = !empty($lockedProduct['sale_price']) && (float)$lockedProduct['sale_price'] < (float)$lockedProduct['price'] ? (float)$lockedProduct['sale_price'] : (float)$lockedProduct['price'];
                if (round($currentPrice, 2) !== round((float)$item['unit_price'], 2)) {
                    throw new RuntimeException('A price changed while your order was being prepared. Please review your bag.');
                }
                $itemInsert->execute([$orderId, (int)$p['id'], (int)$item['quantity'], $currentPrice, (float)$lockedProduct['cost_price'], (float)$item['line_total']]);
            }
            $pdo->commit();
            $_SESSION['cart'] = [];
            $_SESSION['last_order_number'] = $generatedNumber;
            flash_add('success', 'Your order has been placed. We will confirm it shortly.');
            redirect('/checkout.php?order=' . rawurlencode($generatedNumber));
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $error = ($exception instanceof RuntimeException && !($exception instanceof PDOException)) ? $exception->getMessage() : 'We could not place the order right now. Please try again.';
        }
    }
}
require __DIR__ . '/includes/store_header.php';
?>
<?php if ($confirmation): ?>
<section class="order-confirmation wrap"><div class="confirmation-mark">✓</div><span class="eyebrow">Order received · <?= e($confirmation['order_number']) ?></span><h1>Thank you,<br><em><?= e($confirmation['customer_name']) ?>.</em></h1><p>Your order is in good hands. Our team will confirm availability and delivery details using the contact number you shared.</p><div class="confirmation-card"><div><span>Order reference</span><strong><?= e($confirmation['order_number']) ?></strong></div><div><span>Order total</span><strong><?= money($confirmation['total']) ?></strong></div><div><span>Payment method</span><strong><?= e($confirmation['payment_method']) ?></strong></div><div><span>Current status</span><strong><?= e(ucfirst((string)$confirmation['status'])) ?></strong></div></div><a class="button button-primary" href="<?= e(url('/products.php')) ?>">Back to the collection <span>↗</span></a></section>
<?php else: ?>
<section class="checkout-page wrap"><div class="checkout-heading"><span class="eyebrow">A secure, considered checkout</span><h1>Almost <em>yours.</em></h1></div><div class="checkout-layout"><div class="checkout-form-wrap"><h2>Delivery details</h2><?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?><form method="post" action="<?= e(url('/checkout.php')) ?>" class="checkout-form"><?= csrf_field() ?><label>Full name<input name="name" value="<?= e($form['name']) ?>" required maxlength="180" autocomplete="name"></label><div class="form-row"><label>Phone number<input name="phone" value="<?= e($form['phone']) ?>" required maxlength="60" autocomplete="tel"></label><label>Email <span class="muted">Optional</span><input type="email" name="email" value="<?= e($form['email']) ?>" maxlength="190" autocomplete="email"></label></div><label>Delivery address<textarea name="address" rows="3" required maxlength="2000" autocomplete="street-address"><?= e($form['address']) ?></textarea></label><label>Payment method<select name="payment_method" required><?php foreach ($methods as $method): ?><option value="<?= e($method) ?>"<?= $form['payment_method'] === $method ? ' selected' : '' ?>><?= e($method) ?></option><?php endforeach; ?></select></label><label>Delivery note <span class="muted">Optional</span><textarea name="note" rows="2" maxlength="1000"><?= e($form['note']) ?></textarea></label><button class="button button-primary button-wide" type="submit">Place order · <?= money($total) ?> <span>↗</span></button></form></div><aside class="checkout-summary"><span class="eyebrow">Your order</span><h2><?= count($cartItems) ?> pieces</h2><?php foreach ($cartItems as $item): ?><div class="checkout-item"><img src="<?= e(product_image($item['product'])) ?>" alt="<?= e($item['product']['name']) ?>"><div><strong><?= e($item['product']['name']) ?></strong><span><?= (int)$item['quantity'] ?> × <?= money($item['unit_price']) ?></span></div><b><?= money($item['line_total']) ?></b></div><?php endforeach; ?><div class="summary-line"><span>Subtotal</span><strong><?= money($subtotal) ?></strong></div><div class="summary-line"><span>VAT · <?= e(number_format($taxRate, 2)) ?>%</span><strong><?= money($tax) ?></strong></div><div class="summary-line summary-total"><span>Total</span><strong><?= money($total) ?></strong></div><p class="summary-note">Your order remains pending until a team member confirms availability. No payment is taken on this page.</p></aside></div></section>
<?php endif; ?>
<?php require __DIR__ . '/includes/store_footer.php'; ?>
