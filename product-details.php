<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$slug = trim((string)($_GET['slug'] ?? ''));
$branchId = (int)current_branch()['id'];
$stmt = db()->prepare("SELECT p.*,bi.stock_qty AS branch_stock_qty,b.name AS brand_name,c.name AS category_name,c.slug AS category_slug FROM products p LEFT JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? LEFT JOIN brands b ON b.id=p.brand_id LEFT JOIN categories c ON c.id=p.category_id WHERE p.slug=? AND p.status='active' LIMIT 1");
$stmt->execute([$branchId,$slug]);
$product = $stmt->fetch();
if (!$product) {
    http_response_code(404);
    $page_title = 'Product not found';
    require __DIR__ . '/includes/store_header.php';
    echo '<section class="empty-state wrap"><span class="empty-orbit">↗</span><h1>We couldn’t find that piece.</h1><p>The product may have moved or sold through.</p><a class="button button-outline" href="' . e(url('/products.php')) . '">Return to the collection</a></section>';
    require __DIR__ . '/includes/store_footer.php';
    exit;
}
$page_title = (string)$product['name'];
$meta_description = (string)($product['short_description'] ?? '');
$product['stock_qty'] = (int)($product['branch_stock_qty'] ?? 0);
$stock = stock_state($product);
$relatedStmt = db()->prepare("SELECT p.*,bi.stock_qty AS branch_stock_qty,b.name AS brand_name,c.name AS category_name FROM products p JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? LEFT JOIN brands b ON b.id=p.brand_id LEFT JOIN categories c ON c.id=p.category_id WHERE p.status='active' AND p.category_id=? AND p.id<>? ORDER BY p.is_featured DESC,p.id DESC LIMIT 4");
$relatedStmt->execute([$branchId,(int)$product['category_id'],(int)$product['id']]);
$related = $relatedStmt->fetchAll();
$productPromises = sections('product_promises');
require __DIR__ . '/includes/store_header.php';
?>
<section class="product-detail wrap">
  <div class="detail-breadcrumb"><a href="<?= e(url('/products.php')) ?>">Collection</a><span>/</span><?php if (!empty($product['category_name'])): ?><a href="<?= e(url('/products.php?category=' . rawurlencode((string)$product['category_slug']))) ?>"><?= e($product['category_name']) ?></a><span>/</span><?php endif; ?><span><?= e($product['name']) ?></span></div>
  <div class="detail-layout"><div class="detail-visual"><img src="<?= e(product_image($product)) ?>" alt="<?= e($product['name']) ?>"><span class="detail-image-label"><?= e($product['brand_name'] ?? '') ?> / <?= e($product['sku']) ?></span></div>
    <div class="detail-copy"><span class="eyebrow"><?= e($product['brand_name'] ?? '') ?> · <?= e($product['category_name'] ?? '') ?></span><h1><?= e($product['name']) ?></h1><p class="detail-lead"><?= e($product['short_description']) ?></p><div class="detail-price"><?php if (!empty($product['sale_price']) && (float)$product['sale_price'] < (float)$product['price']): ?><strong><?= money($product['sale_price']) ?></strong><del><?= money($product['price']) ?></del><span class="offer-mark">Offer</span><?php else: ?><strong><?= money($product['price']) ?></strong><?php endif; ?></div><div class="detail-stock"><span class="stock-pill <?= e($stock['class']) ?>"><i></i><?= e($stock['label']) ?></span><span>SKU <?= e($product['sku']) ?></span></div>
      <p class="detail-description"><?= nl2br(e($product['description'])) ?></p>
      <?php if ((int)$product['stock_qty'] > 0): ?><form method="post" action="<?= e(url('/cart.php')) ?>" class="detail-add-form"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>"><label>Quantity<input type="number" name="quantity" value="1" min="1" max="<?= (int)$product['stock_qty'] ?>" required></label><button class="button button-primary" type="submit">Add to bag <span aria-hidden="true">↗</span></button></form><?php else: ?><button class="button button-disabled" type="button" disabled>Currently unavailable</button><?php endif; ?>
      <div class="detail-assurance"><?php foreach ($productPromises as $index => $promise): ?><div><span><?= $index === 0 ? '◇' : '↗' ?></span><p><strong><?= e($promise['title']) ?></strong><small><?= $index === 0 ? (int)$product['warranty_months'] . ' ' . e($promise['body']) : e($promise['body']) ?></small></p></div><?php endforeach; ?></div>
    </div>
  </div>
</section>
<?php if ($related !== []): ?><section class="related-section section-pad"><div class="section-heading wrap"><div><span class="eyebrow">Alongside this</span><h2>Good company.</h2></div><a class="text-link" href="<?= e(url('/products.php?category=' . rawurlencode((string)$product['category_slug']))) ?>">More in <?= e($product['category_name'] ?? 'the collection') ?> <span>↗</span></a></div><div class="product-grid wrap"><?php foreach ($related as $product): include __DIR__ . '/includes/product_card.php'; endforeach; ?></div></section><?php endif; ?>
<?php require __DIR__ . '/includes/store_footer.php'; ?>
