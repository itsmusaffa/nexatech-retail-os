<?php $stockProduct=$product; if (array_key_exists('branch_stock_qty',$product)) { $stockProduct['stock_qty']=$product['branch_stock_qty']; }
$stock = stock_state($stockProduct); ?>
<article class="product-card reveal">
  <a class="product-visual" href="<?= e(url('/product-details.php?slug=' . rawurlencode((string)$product['slug']))) ?>">
    <img loading="lazy" src="<?= e(product_image($product)) ?>" alt="<?= e($product['name']) ?>">
    <?php if (!empty($product['sale_price']) && (float)$product['sale_price'] < (float)$product['price']): ?><span class="product-ribbon">Considered offer</span><?php endif; ?>
    <span class="stock-pill <?= e($stock['class']) ?>"><i></i><?= e($stock['label']) ?></span>
  </a>
  <div class="product-copy">
    <div class="product-meta"><span><?= e($product['brand_name'] ?? '') ?></span><span><?= e($product['category_name'] ?? '') ?></span></div>
    <h3><a href="<?= e(url('/product-details.php?slug=' . rawurlencode((string)$product['slug']))) ?>"><?= e($product['name']) ?></a></h3>
    <p><?= e($product['short_description'] ?? '') ?></p>
    <div class="product-buy-row"><div class="product-price"><?php if (!empty($product['sale_price']) && (float)$product['sale_price'] < (float)$product['price']): ?><strong><?= money($product['sale_price']) ?></strong><del><?= money($product['price']) ?></del><?php else: ?><strong><?= money($product['price']) ?></strong><?php endif; ?></div>
      <?php if ((int)($product['branch_stock_qty'] ?? $product['stock_qty']) > 0): ?>
      <form method="post" action="<?= e(url('/cart.php')) ?>" class="quick-add-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>"><input type="hidden" name="quantity" value="1">
        <button class="round-add" type="submit" aria-label="Add <?= e($product['name']) ?> to bag"><span>+</span></button>
      </form>
      <?php else: ?><a class="round-add disabled" href="<?= e(url('/product-details.php?slug=' . rawurlencode((string)$product['slug']))) ?>" aria-label="View out of stock product"><span>↗</span></a><?php endif; ?>
    </div>
  </div>
</article>
