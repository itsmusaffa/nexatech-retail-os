<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$admin_page_title = 'Point of sale';
$pdo = db();
$branch = current_branch($pdo);
$branchId = (int)$branch['id'];
$error = '';
$vatRate = max(0, min(100, (float)setting('vat_rate', '0')));
$methods = payment_options();
$restoreData = ['cart'=>[], 'payments'=>[]];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $itemsPayload = json_decode((string)($_POST['items_json'] ?? '[]'), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($itemsPayload) || $itemsPayload === [] || count($itemsPayload) > 60) { throw new RuntimeException('Add at least one product to the sale.'); }
        $cartDiscount = amount_value($_POST['cart_discount'] ?? '0');
        if ($cartDiscount === null) { throw new RuntimeException('Enter a valid cart discount.'); }
        $name = trim((string)($_POST['customer_name'] ?? ''));
        $phone = trim((string)($_POST['customer_phone'] ?? ''));
        $email = strtolower(trim((string)($_POST['customer_email'] ?? '')));
        if (strlen($name) > 180 || strlen($phone) > 60 || strlen($email) > 190 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) { throw new RuntimeException('Review the customer details and email format.'); }
        $tradeDevice = trim((string)($_POST['trade_in_device'] ?? ''));
        $tradeSerial = strtoupper(trim((string)($_POST['trade_in_serial'] ?? '')));
        $tradeCondition = trim((string)($_POST['trade_in_condition'] ?? ''));
        $tradeNotes = trim((string)($_POST['trade_in_notes'] ?? ''));
        $tradeAllowance = amount_value($_POST['trade_in_allowance'] ?? '0');
        if ($tradeAllowance === null || strlen($tradeDevice) > 180 || strlen($tradeSerial) > 140 || strlen($tradeCondition) > 80 || strlen($tradeNotes) > 500) { throw new RuntimeException('Review the trade-in allowance and device details.'); }
        $hasTradeIn = $tradeDevice !== '' || $tradeSerial !== '' || $tradeCondition !== '' || $tradeNotes !== '' || $tradeAllowance > 0;
        if ($hasTradeIn && ($tradeDevice === '' || $tradeCondition === '')) { throw new RuntimeException('A trade-in needs a device name and condition.'); }
        $paymentRows = $_POST['payments'] ?? [];
        if (!is_array($paymentRows) || $paymentRows === [] || count($paymentRows) > 10) { throw new RuntimeException('Add at least one valid payment line.'); }
        $payments = [];
        $paidTotal = 0.0;
        foreach ($paymentRows as $payment) {
            if (!is_array($payment)) { throw new RuntimeException('A payment line is invalid.'); }
            $method = trim((string)($payment['method'] ?? ''));
            $amount = amount_value($payment['amount'] ?? '');
            $reference = trim((string)($payment['reference'] ?? ''));
            if ($amount === null || $amount < 0 || !in_array($method, $methods, true) || strlen($reference) > 120) { throw new RuntimeException('Choose a valid payment method and amount for every payment line.'); }
            if ($amount > 0) { $payments[] = ['method'=>$method,'amount'=>$amount,'reference'=>$reference]; $paidTotal += $amount; }
        }
        $paidTotal = round($paidTotal, 2);

        $pdo->beginTransaction();
        $customerId = null;
        if ($phone !== '' || $name !== '') {
            $customerName = $name !== '' ? $name : 'Walk-in customer';
            if ($phone !== '') {
                $customerStmt = $pdo->prepare('INSERT INTO customers (name,phone,email) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id),name=VALUES(name),email=VALUES(email)');
                $customerStmt->execute([$customerName,$phone,$email ?: null]);
                $customerId = (int)$pdo->lastInsertId();
            } else {
                $customerStmt = $pdo->prepare('INSERT INTO customers (name,email) VALUES (?,?)');
                $customerStmt->execute([$customerName,$email ?: null]);
                $customerId = (int)$pdo->lastInsertId();
            }
        }
        $normalizedItems = [];
        $subtotal = 0.0;
        $itemDiscountTotal = 0.0;
        $costTotal = 0.0;
        $seenProductIds = [];
        $productLock = $pdo->prepare("SELECT p.*,COALESCE(bi.stock_qty,0) AS branch_stock_qty FROM products p LEFT JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? WHERE p.id=? AND p.status='active' FOR UPDATE");
        foreach ($itemsPayload as $line) {
            if (!is_array($line)) { throw new RuntimeException('A cart line is invalid.'); }
            $productId = max(0, (int)($line['product_id'] ?? 0));
            $quantity = max(0, min(10000, (int)($line['quantity'] ?? 0)));
            if ($productId > 0 && isset($seenProductIds[$productId])) { throw new RuntimeException('A product can only appear once in the cart. Refresh the cart and try again.'); }
            $seenProductIds[$productId] = true;
            $discount = amount_value($line['discount'] ?? '0');
            $serials = parse_serial_list($line['serials'] ?? []);
            if ($productId < 1 || $quantity < 1 || $discount === null) { throw new RuntimeException('Each cart line needs a product, quantity, and valid item discount.'); }
            $productLock->execute([$branchId,$productId]);
            $product = $productLock->fetch();
            if (!$product || (int)$product['branch_stock_qty'] < $quantity) { throw new RuntimeException('A product is inactive or no longer has enough stock. Review the cart.'); }
            $unitPrice = !empty($product['sale_price']) && (float)$product['sale_price'] < (float)$product['price'] ? (float)$product['sale_price'] : (float)$product['price'];
            $lineGross = round($unitPrice * $quantity, 2);
            if ($discount > $lineGross) { throw new RuntimeException('An item discount cannot exceed its line value.'); }
            if ((int)$product['track_serial'] === 1) {
                if (count($serials) !== $quantity) { throw new RuntimeException('Enter exactly one available IMEI or serial number for each serialized unit.'); }
                $marks = implode(',', array_fill(0, count($serials), '?'));
                $serialLock = $pdo->prepare("SELECT id,serial_number FROM product_serials WHERE branch_id=? AND product_id=? AND status='available' AND serial_number IN ($marks) FOR UPDATE");
                $serialLock->execute(array_merge([$branchId,$productId], $serials));
                $serialRows = $serialLock->fetchAll();
                if (count($serialRows) !== $quantity) { throw new RuntimeException('A serial number is unavailable or does not belong to this product.'); }
                $serialIds = array_map(static fn($row) => (int)$row['id'], $serialRows);
            } else {
                if ($serials !== []) { throw new RuntimeException('Remove serial numbers from bulk-quantity products.'); }
                $serialRows = [];
                $serialIds = [];
            }
            $lineTotal = round($lineGross - $discount, 2);
            $lineCost = round((float)$product['cost_price'] * $quantity, 2);
            $subtotal += $lineGross;
            $itemDiscountTotal += $discount;
            $costTotal += $lineCost;
            $normalizedItems[] = ['product'=>$product,'quantity'=>$quantity,'unit_price'=>$unitPrice,'unit_cost'=>(float)$product['cost_price'],'discount'=>$discount,'line_total'=>$lineTotal,'cost_total'=>$lineCost,'serial_rows'=>$serialRows,'serial_ids'=>$serialIds];
        }
        $subtotal = round($subtotal, 2);
        $itemDiscountTotal = round($itemDiscountTotal, 2);
        $costTotal = round($costTotal, 2);
        if ($cartDiscount > max(0, $subtotal - $itemDiscountTotal)) { throw new RuntimeException('The cart discount cannot exceed the remaining sale value.'); }
        $discountTotal = round($itemDiscountTotal + $cartDiscount, 2);
        $taxable = round($subtotal - $discountTotal, 2);
        $tax = round($taxable * $vatRate / 100, 2);
        $preAllowanceTotal = round($taxable + $tax, 2);
        if ($tradeAllowance > $preAllowanceTotal) { throw new RuntimeException('The trade-in allowance cannot exceed the sale value.'); }
        $total = round($preAllowanceTotal - $tradeAllowance, 2);
        if ($paidTotal > $total) { throw new RuntimeException('Payment lines cannot exceed the amount due after trade-in.'); }
        $dueTotal = round(max(0, $total - $paidTotal), 2);
        if ($dueTotal > 0 && ($name === '' || $phone === '')) { throw new RuntimeException('A customer name and phone are required whenever a balance remains due.'); }
        $paymentStatus = $dueTotal <= 0.009 ? 'paid' : ($paidTotal > 0 ? 'partial' : 'unpaid');
        $grossProfit = round($taxable - $costTotal - $tradeAllowance, 2);
        $admin = admin_user();
        $temporaryInvoice = 'TMP-' . bin2hex(random_bytes(12));
        $saleInsert = $pdo->prepare("INSERT INTO sales (invoice_number,customer_id,branch_id,web_order_id,sold_at,channel,status,payment_status,subtotal,discount_amount,tax_amount,total,paid_amount,due_amount,trade_in_allowance,cost_total,gross_profit,notes,created_by) VALUES (?, ?, ?, NULL, NOW(), 'pos', 'completed', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $saleInsert->execute([$temporaryInvoice,$customerId,$branchId,$paymentStatus,$subtotal,$discountTotal,$tax,$total,$paidTotal,$dueTotal,$tradeAllowance,$costTotal,$grossProfit,trim((string)($_POST['notes'] ?? '')) ?: null,(int)$admin['id']]);
        $saleId = (int)$pdo->lastInsertId();
        $invoice = 'INV-' . date('Y') . '-' . str_pad((string)$saleId, 6, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE sales SET invoice_number=? WHERE id=?')->execute([$invoice,$saleId]);
        $saleItemInsert = $pdo->prepare('INSERT INTO sale_items (sale_id,product_id,quantity,unit_price,unit_cost,item_discount,total,cost_total,warranty_months) VALUES (?,?,?,?,?,?,?,?,?)');
        $serialUpdate = $pdo->prepare("UPDATE product_serials SET status='sold',sold_sale_item_id=? WHERE id=? AND branch_id=? AND status='available'");
        foreach ($normalizedItems as $item) {
            $product = $item['product'];
            $saleItemInsert->execute([$saleId,(int)$product['id'],$item['quantity'],$item['unit_price'],$item['unit_cost'],$item['discount'],$item['line_total'],$item['cost_total'],(int)$product['warranty_months']]);
            $saleItemId = (int)$pdo->lastInsertId();
            if ($item['serial_ids'] !== []) {
                foreach ($item['serial_ids'] as $serialId) {
                    $serialUpdate->execute([$saleItemId,$serialId,$branchId]);
                    if ($serialUpdate->rowCount() !== 1) { throw new RuntimeException('A selected serial was just sold. Please refresh the cart.'); }
                    record_stock_movement($pdo,(int)$product['id'],-1,'sale',(float)$item['unit_cost'],'sale',$saleId,$serialId,'Sold on invoice ' . $invoice . '.',$branchId);
                }
            } else {
                record_stock_movement($pdo,(int)$product['id'],-(int)$item['quantity'],'sale',(float)$item['unit_cost'],'sale',$saleId,null,'Sold on invoice ' . $invoice . '.',$branchId);
            }
            adjust_branch_stock($pdo,$branchId,(int)$product['id'],-(int)$item['quantity']);
        }
        if ($customerId !== null) {
            $ledgerSale = $pdo->prepare("INSERT INTO customer_due_ledger (customer_id,branch_id,sale_id,entry_type,debit,credit,description,created_by,occurred_at,source_type,source_id) VALUES (?,?,?, 'sale',?,0,?,?,NOW(),'sale',?)");
            $ledgerSale->execute([$customerId,$branchId,$saleId,$total,'Invoice ' . $invoice . ' charged.',(int)$admin['id'],$saleId]);
        }
        $paymentInsert = $pdo->prepare('INSERT INTO sale_payments (sale_id,method,amount,reference,paid_at) VALUES (?,?,?,?,NOW())');
        $cashInsert = $pdo->prepare("INSERT INTO cash_ledger (branch_id,account_id,flow_type,source_type,source_id,amount,method,reference,note,created_by,created_at) VALUES (?,?, 'inflow','sale_payment',?,?,?,?,?,?,NOW())");
        $ledgerPayment = $customerId !== null ? $pdo->prepare("INSERT INTO customer_due_ledger (customer_id,branch_id,sale_id,entry_type,debit,credit,method,reference,description,created_by,occurred_at,source_type,source_id) VALUES (?,?,?,'payment',0,?,?,?,?,?,NOW(),'payment',?)") : null;
        foreach ($payments as $payment) {
            $paymentInsert->execute([$saleId,$payment['method'],$payment['amount'],$payment['reference'] ?: null]);
            $paymentId = (int)$pdo->lastInsertId();
            $accountId = ensure_cash_account($pdo,$branchId,$payment['method'],(int)$admin['id']);
            $cashInsert->execute([$branchId,$accountId,$paymentId,$payment['amount'],$payment['method'],$payment['reference'] ?: null,'POS receipt for ' . $invoice . '.',(int)$admin['id']]);
            if ($ledgerPayment !== null) { $ledgerPayment->execute([$customerId,$branchId,$saleId,$payment['amount'],$payment['method'],$payment['reference'] ?: null,'Payment received for ' . $invoice . '.',(int)$admin['id'],$paymentId]); }
        }
        if ($hasTradeIn) {
            $tradeStmt = $pdo->prepare('INSERT INTO trade_in_devices (sale_id,customer_id,device_name,imei_or_serial,condition_grade,allowance,notes,received_by,received_at) VALUES (?,?,?,?,?,?,?,?,NOW())');
            $tradeStmt->execute([$saleId,$customerId,$tradeDevice,$tradeSerial ?: null,$tradeCondition,$tradeAllowance,$tradeNotes ?: null,(int)$admin['id']]);
        }
        audit('sale_created','sale',$saleId,'POS sale ' . $invoice . ' completed with due ' . number_format($dueTotal,2) . ' and trade-in allowance ' . number_format($tradeAllowance,2) . '.');
        $pdo->commit();
        flash_add('success', 'Sale completed. Invoice ' . $invoice . ' is ready to print.');
        redirect('/admin/invoice.php?id=' . $saleId);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = ($exception instanceof RuntimeException && !($exception instanceof PDOException)) ? $exception->getMessage() : 'The sale could not be completed. Please review stock, serials, payment totals, and database migration status.';
        $postedItems = json_decode((string)($_POST['items_json'] ?? '[]'), true);
        $restoreData['cart'] = is_array($postedItems) ? $postedItems : [];
        $restoreData['payments'] = is_array($_POST['payments'] ?? null) ? $_POST['payments'] : [];
    }
}
$recentProducts = db_all("SELECT p.id,p.name,p.sku,p.price,p.sale_price,bi.stock_qty,p.track_serial,p.image_url,b.name AS brand_name FROM products p JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? LEFT JOIN brands b ON b.id=p.brand_id WHERE p.status='active' AND bi.stock_qty>0 ORDER BY p.is_featured DESC,p.name LIMIT 8",[$branchId]);
$paymentRows = $restoreData['payments'];
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading pos-heading"><div><span class="eyebrow">Counter · <?= e(date('D, d M')) ?></span><h1>Make it a good one.</h1><p>Search, scan by SKU or IMEI, and settle with one or more payment methods.</p></div><a class="button button-outline" href="<?= e(url('/admin/sales.php')) ?>">Recent invoices <span>↗</span></a></div>
<?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<div class="pos-layout" data-pos-root data-vat-rate="<?= e(number_format($vatRate, 4, '.', '')) ?>" data-currency="<?= e(setting('currency_symbol','৳')) ?>" data-search-url="<?= e(url('/api/search.php')) ?>" data-restore="<?= e(json_for_html($restoreData['cart'])) ?>">
  <section class="panel pos-catalog-panel"><div class="panel-heading"><div><span class="eyebrow">Product lookup</span><h2>What are we selling?</h2></div><span class="panel-icon">⌕</span></div><label class="pos-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"></circle><path d="m16 16 5 5"></path></svg><input type="search" data-pos-search placeholder="Product, SKU, barcode, or IMEI" autocomplete="off"><kbd>Scan · Enter</kbd></label><div class="pos-scan-feedback" data-pos-scan-feedback role="status" aria-live="polite">Ready to scan a barcode, SKU, or IMEI.</div><div class="pos-search-results" data-pos-results><p class="muted">Search or scan the product code and press Enter.</p></div><div class="pos-quick-heading"><span>Available now</span><small>Live stock</small></div><div class="pos-quick-grid" data-pos-quick><?php foreach ($recentProducts as $product): ?><button type="button" class="pos-quick-product" data-quick-product data-product="<?= e(json_for_html($product)) ?>"><img src="<?= e(product_image($product)) ?>" alt=""><span><strong><?= e($product['name']) ?></strong><small><?= e($product['sku']) ?> · <?= (int)$product['stock_qty'] ?> available</small></span><b><?= money($product['sale_price'] ?: $product['price']) ?></b></button><?php endforeach; ?></div></section>
  <form method="post" action="<?= e(url('/admin/pos.php')) ?>" class="panel pos-checkout-panel" data-pos-form><?= csrf_field() ?><input type="hidden" name="items_json" value="[]" data-pos-items-json><div class="panel-heading"><div><span class="eyebrow">Current sale</span><h2>Your counter</h2></div><button type="button" class="text-link" data-pos-clear>Clear <span>×</span></button></div><div class="pos-cart-empty" data-pos-empty><span>＋</span><p>Start with a product search or choose from available stock.</p></div><div class="pos-cart-list" data-pos-cart></div>
  <div class="pos-customer-fields"><div class="form-grid-2"><label>Customer name <span class="muted" data-customer-required-note>Required if a balance remains</span><input name="customer_name" maxlength="180" value="<?= e($_POST['customer_name'] ?? '') ?>" autocomplete="name" data-pos-customer-name></label><label>Phone <span class="muted" data-customer-required-note>Required if a balance remains</span><input name="customer_phone" maxlength="60" value="<?= e($_POST['customer_phone'] ?? '') ?>" autocomplete="tel" data-pos-customer-phone></label></div><label>Email <span class="muted">Optional</span><input type="email" name="customer_email" maxlength="190" value="<?= e($_POST['customer_email'] ?? '') ?>"></label></div>
  <div class="pos-discount-row"><label>Cart discount<input type="number" name="cart_discount" value="<?= e($_POST['cart_discount'] ?? '0') ?>" min="0" step="0.01" data-pos-cart-discount></label><label>Sale note<input name="notes" maxlength="1000" value="<?= e($_POST['notes'] ?? '') ?>" placeholder="Optional invoice note"></label></div>
  <details class="pos-trade-in" open><summary><span><strong>Trade-in device</strong><small>Capture the device and deduct its allowance</small></span><i>＋</i></summary><div class="pos-trade-in-fields"><div class="form-grid-2"><label>Device / model<input name="trade_in_device" maxlength="180" value="<?= e($_POST['trade_in_device'] ?? '') ?>" placeholder="e.g. iPhone 13 128 GB"></label><label>IMEI / serial <span class="muted">Optional</span><input name="trade_in_serial" maxlength="140" value="<?= e($_POST['trade_in_serial'] ?? '') ?>"></label></div><div class="form-grid-2"><label>Condition<input name="trade_in_condition" maxlength="80" value="<?= e($_POST['trade_in_condition'] ?? '') ?>" placeholder="e.g. Good · screen intact"></label><label>Allowance deduction<input type="number" name="trade_in_allowance" value="<?= e($_POST['trade_in_allowance'] ?? '0') ?>" min="0" step="0.01" data-trade-in-allowance></label></div><label>Assessment note <span class="muted">Optional</span><input name="trade_in_notes" maxlength="500" value="<?= e($_POST['trade_in_notes'] ?? '') ?>"></label></div></details>
  <div class="pos-totals"><div><span>Subtotal</span><strong data-pos-subtotal><?= money(0) ?></strong></div><div><span>Discounts</span><strong data-pos-discount><?= money(0) ?></strong></div><div><span>VAT · <?= e(number_format($vatRate, 2)) ?>%</span><strong data-pos-tax><?= money(0) ?></strong></div><div class="pos-trade-total"><span>Trade-in allowance</span><strong data-pos-trade-allowance>− <?= money(0) ?></strong></div><div class="pos-grand-total"><span>Amount due after trade-in</span><strong data-pos-total><?= money(0) ?></strong></div><div class="pos-balance-row" data-pos-balance-row><span>Paid now</span><strong data-pos-paid><?= money(0) ?></strong><span>Outstanding</span><strong data-pos-balance><?= money(0) ?></strong></div></div>
  <div class="pos-payments"><div class="purchase-lines-head"><strong>Payments</strong><button type="button" class="button button-quiet button-sm" data-add-payment>＋ Split payment</button></div><div data-payment-list>
    <?php $initialPayments = $paymentRows !== [] ? $paymentRows : [['method'=>$methods[0] ?? 'Cash','amount'=>'','reference'=>'']]; foreach ($initialPayments as $index => $payment): ?><div class="payment-row" data-payment-row><label>Method<select name="payments[<?= (int)$index ?>][method]" required><?php foreach ($methods as $method): ?><option value="<?= e($method) ?>"<?= ($payment['method'] ?? '') === $method ? ' selected' : '' ?>><?= e($method) ?></option><?php endforeach; ?></select></label><label>Amount<input type="number" name="payments[<?= (int)$index ?>][amount]" value="<?= e($payment['amount'] ?? '') ?>" min="0" step="0.01" required data-payment-amount></label><label>Reference<input name="payments[<?= (int)$index ?>][reference]" value="<?= e($payment['reference'] ?? '') ?>" maxlength="120" placeholder="Optional"></label><button type="button" class="line-remove" data-remove-payment aria-label="Remove payment">×</button></div><?php endforeach; ?>
  </div></div><button class="button button-primary button-wide pos-complete" type="submit">Complete sale <span data-pos-submit-total><?= money(0) ?></span></button><p class="pos-security-note">Payments may be split or partial. Any outstanding balance requires the customer’s name and phone; stock, serials, payments, and trade-in are committed together.</p></form>
</div>
<template id="payment-row-template"><div class="payment-row" data-payment-row><label>Method<select data-payment-method><?php foreach ($methods as $method): ?><option value="<?= e($method) ?>"><?= e($method) ?></option><?php endforeach; ?></select></label><label>Amount<input type="number" data-payment-amount min="0" step="0.01" value="0"></label><label>Reference<input data-payment-reference maxlength="120" placeholder="Optional"></label><button type="button" class="line-remove" data-remove-payment aria-label="Remove payment">×</button></div></template>
<script type="application/json" id="pos-restore-data"><?= json_for_html($restoreData) ?></script><script src="<?= e(url('/assets/js/pos.js')) ?>" defer></script>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
