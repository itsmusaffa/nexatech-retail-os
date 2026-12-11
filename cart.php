<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$page_title = 'Your bag';
$branchId = (int)current_branch()['id'];
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) { $_SESSION['cart'] = []; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'add') {
        $productId = max(0, (int)($_POST['product_id'] ?? 0));
        $qty = max(1, min(99, (int)($_POST['quantity'] ?? 1)));
        $stmt = db()->prepare("SELECT p.id,p.name,COALESCE(bi.stock_qty,0) AS stock_qty FROM products p LEFT JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? WHERE p.id=? AND p.status='active' LIMIT 1");
        $stmt->execute([$branchId,$productId]);
        $product = $stmt->fetch();
        if (!$product || (int)$product['stock_qty'] <= 0) {
            flash_add('error', 'That piece is currently unavailable.');
        } else {
            $current = (int)($_SESSION['cart'][$productId] ?? 0);
            $_SESSION['cart'][$productId] = min((int)$product['stock_qty'], $current + $qty);
            flash_add('success', (string)$product['name'] . ' added to your bag.');
        }
    } elseif ($action === 'update') {
        $items = $_POST['items'] ?? [];
        if (is_array($items)) {
            foreach ($items as $id => $value) {
                $productId = (int)$id;
                $qty = (int)$value;
                if ($productId < 1 || $qty < 1) { unset($_SESSION['cart'][$productId]); continue; }
                $stmt = db()->prepare("SELECT COALESCE(bi.stock_qty,0) FROM products p LEFT JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? WHERE p.id=? AND p.status='active' LIMIT 1");
                $stmt->execute([$branchId,$productId]);
                $stock = $stmt->fetchColumn();
                if ($stock === false || (int)$stock <= 0) { unset($_SESSION['cart'][$productId]); }
                else { $_SESSION['cart'][$productId] = min(99, (int)$stock, $qty); }
            }
        }
        flash_add('success', 'Your bag has been updated.');
    } elseif ($action === 'remove') {
        unset($_SESSION['cart'][(int)($_POST['product_id'] ?? 0)]);
        flash_add('success', 'The item was removed from your bag.');
    }
    redirect('/cart.php');
}
$cart = $_SESSION['cart'];
$products = [];
$subtotal = 0.0;
if ($cart !== []) {
    $ids = array_values(array_filter(array_map('intval', array_keys($cart)), static fn($id) => $id > 0));
    if ($ids !== []) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = db()->prepare("SELECT p.*,bi.stock_qty AS branch_stock_qty,b.name AS brand_name,c.name AS category_name FROM products p LEFT JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? LEFT JOIN brands b ON b.id=p.brand_id LEFT JOIN categories c ON c.id=p.category_id WHERE p.id IN ($marks) AND p.status='active'");
        $stmt->execute(array_merge([$branchId],$ids));
        $products = $stmt->fetchAll();
    }
}
foreach ($products as &$product) {
    $id = (int)$product['id'];
    $qty = min((int)$product['branch_stock_qty'], (int)($cart[$id] ?? 0));
    if ($qty <= 0) { unset($_SESSION['cart'][$id]); continue; }
    $_SESSION['cart'][$id] = $qty;
    $product['cart_qty'] = $qty;
    $product['stock_qty'] = $product['branch_stock_qty'];
    $unitPrice = !empty($product['sale_price']) && (float)$product['sale_price'] < (float)$product['price'] ? (float)$product['sale_price'] : (float)$product['price'];
    $product['line_total'] = $unitPrice * $qty;
    $subtotal += $product['line_total'];
}
unset($product);
$taxEstimate = $subtotal * max(0, (float)setting('vat_rate', '0')) / 100;
require __DIR__ . '/includes/store_header.php';
?>
<section class="cart-page wrap"><div class="cart-heading"><span class="eyebrow">Your considered choices</span><h1>Your bag<span class="cart-heading-count"><?= count($products) ?></span></h1></div>
<?php if ($products === []): ?><div class="empty-state cart-empty"><span class="empty-orbit">⌕</span><h2>Your bag is taking a quiet moment.</h2><p>Find something useful, beautiful, or a little bit of both.</p><a class="button button-primary" href="<?= e(url('/products.php')) ?>">Explore the collection <span>↗</span></a></div><?php else: ?>
  <div class="cart-layout"><div class="cart-items"><form method="post" action="<?= e(url('/cart.php')) ?>" id="cart-update-form"><?= csrf_field() ?><input type="hidden" name="action" value="update"></form><div class="cart-table-head"><span>Piece</span><span>Quantity</span><span>Total</span></div>
    <?php foreach ($products as $product): $unit = !empty($product['sale_price']) && (float)$product['sale_price'] < (float)$product['price'] ? (float)$product['sale_price'] : (float)$product['price']; ?>
    <article class="cart-item"><a class="cart-item-image" href="<?= e(url('/product-details.php?slug=' . rawurlencode((string)$product['slug']))) ?>"><img src="<?= e(product_image($product)) ?>" alt="<?= e($product['name']) ?>"></a><div class="cart-item-copy"><span class="eyebrow"><?= e($product['brand_name'] ?? '') ?></span><h2><a href="<?= e(url('/product-details.php?slug=' . rawurlencode((string)$product['slug']))) ?>"><?= e($product['name']) ?></a></h2><span><?= money($unit) ?></span><form method="post" action="<?= e(url('/cart.php')) ?>" class="remove-form"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>"><button type="submit">Remove</button></form></div><label class="cart-quantity"><span class="sr-only">Quantity of <?= e($product['name']) ?></span><input form="cart-update-form" type="number" name="items[<?= (int)$product['id'] ?>]" value="<?= (int)$product['cart_qty'] ?>" min="1" max="<?= (int)$product['stock_qty'] ?>"></label><strong class="cart-line-total"><?= money($product['line_total']) ?></strong></article>
    <?php endforeach; ?></div>
    <aside class="cart-summary"><span class="eyebrow">Order summary</span><h2>A good choice.</h2><div class="summary-line"><span>Subtotal</span><strong><?= money($subtotal) ?></strong></div><div class="summary-line"><span>VAT estimate</span><strong><?= money($taxEstimate) ?></strong></div><p class="summary-note">Delivery and final VAT are confirmed at checkout.</p><button class="button button-outline button-wide" type="submit" form="cart-update-form">Update bag</button><a class="button button-primary button-wide" href="<?= e(url('/checkout.php')) ?>">Continue to checkout <span>↗</span></a><a class="text-link continue-link" href="<?= e(url('/products.php')) ?>">Continue exploring <span>↗</span></a></aside>
  </div>
<?php endif; ?></section>
<?php require __DIR__ . '/includes/store_footer.php'; ?>
