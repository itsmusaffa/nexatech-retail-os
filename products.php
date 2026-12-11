<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$collectionIntro = sections('collection_intro')[0] ?? [];
$page_title = (string)($collectionIntro['title'] ?? setting('store_tagline',''));
$meta_description = (string)($collectionIntro['body'] ?? setting('store_tagline',''));
$q = trim((string)($_GET['q'] ?? ''));
$categorySlug = trim((string)($_GET['category'] ?? ''));
$brandSlug = trim((string)($_GET['brand'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'recommended');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 18;
$branchId = (int)current_branch()['id'];
$conditions = ["p.status = 'active'"];
$params = [$branchId];
if ($q !== '') {
    $conditions[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.short_description LIKE ? OR b.name LIKE ?)';
    $like = '%' . text_substr($q, 0, 80) . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($categorySlug !== '') {
    $conditions[] = 'c.slug = ?';
    $params[] = $categorySlug;
}
if ($brandSlug !== '') {
    $conditions[] = 'b.slug = ?';
    $params[] = $brandSlug;
}
$orderBy = match ($sort) {
    'price_low' => 'COALESCE(p.sale_price, p.price) ASC, p.name ASC',
    'price_high' => 'COALESCE(p.sale_price, p.price) DESC, p.name ASC',
    'newest' => 'p.created_at DESC, p.id DESC',
    'name' => 'p.name ASC',
    default => 'p.is_featured DESC, p.name ASC',
};
$where = implode(' AND ', $conditions);
$countStmt = db()->prepare("SELECT COUNT(*) FROM products p JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? LEFT JOIN brands b ON b.id=p.brand_id LEFT JOIN categories c ON c.id=p.category_id WHERE $where");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$offset = ($page - 1) * $perPage;
$stmt = db()->prepare("SELECT p.*,bi.stock_qty AS branch_stock_qty,b.name AS brand_name,b.slug AS brand_slug,c.name AS category_name,c.slug AS category_slug FROM products p JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? LEFT JOIN brands b ON b.id=p.brand_id LEFT JOIN categories c ON c.id=p.category_id WHERE $where ORDER BY $orderBy LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$products = $stmt->fetchAll();
$categories = db_all('SELECT name, slug FROM categories WHERE is_active = 1 ORDER BY name');
$brands = db_all('SELECT name, slug FROM brands WHERE is_active = 1 ORDER BY name');
require __DIR__ . '/includes/store_header.php';
?>
<section class="collection-hero wrap"><div><span class="eyebrow"><?= e($collectionIntro['eyebrow'] ?? '') ?></span><h1><?= nl2br(e($collectionIntro['title'] ?? '')) ?></h1><p><?= e($collectionIntro['body'] ?? '') ?></p></div><div class="collection-hero-image"><img src="<?= e(media_url($collectionIntro['image_url'] ?? '')) ?>" alt="<?= e($collectionIntro['title'] ?? '') ?>"><span><?= e($collectionIntro['cta_label'] ?? '') ?></span></div></section>
<section class="collection-section wrap">
  <div class="collection-toolbar"><div class="collection-count"><strong><?= (int)$total ?></strong> considered pieces<?php if ($q !== ''): ?> <span>for “<?= e($q) ?>”</span><?php endif; ?></div><form method="get" class="sort-form"><input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="category" value="<?= e($categorySlug) ?>"><input type="hidden" name="brand" value="<?= e($brandSlug) ?>"><label for="sort">Sort by</label><select name="sort" id="sort" data-auto-submit><option value="recommended"<?= $sort === 'recommended' ? ' selected' : '' ?>>Recommended</option><option value="price_low"<?= $sort === 'price_low' ? ' selected' : '' ?>>Price: low to high</option><option value="price_high"<?= $sort === 'price_high' ? ' selected' : '' ?>>Price: high to low</option><option value="newest"<?= $sort === 'newest' ? ' selected' : '' ?>>Newest</option><option value="name"<?= $sort === 'name' ? ' selected' : '' ?>>Name</option></select></form></div>
  <div class="collection-layout"><aside class="collection-filters"><form method="get"><input type="hidden" name="q" value="<?= e($q) ?>"><div class="filter-group"><h2>Category</h2><a class="filter-choice<?= $categorySlug === '' ? ' selected' : '' ?>" href="<?= e(url('/products.php?' . http_build_query(['q' => $q, 'brand' => $brandSlug, 'sort' => $sort]))) ?>">All categories</a><?php foreach ($categories as $category): ?><a class="filter-choice<?= $categorySlug === $category['slug'] ? ' selected' : '' ?>" href="<?= e(url('/products.php?' . http_build_query(['q' => $q, 'category' => $category['slug'], 'brand' => $brandSlug, 'sort' => $sort]))) ?>"><?= e($category['name']) ?></a><?php endforeach; ?></div><div class="filter-group"><h2>Brand</h2><a class="filter-choice<?= $brandSlug === '' ? ' selected' : '' ?>" href="<?= e(url('/products.php?' . http_build_query(['q' => $q, 'category' => $categorySlug, 'sort' => $sort]))) ?>">All brands</a><?php foreach ($brands as $brand): ?><a class="filter-choice<?= $brandSlug === $brand['slug'] ? ' selected' : '' ?>" href="<?= e(url('/products.php?' . http_build_query(['q' => $q, 'category' => $categorySlug, 'brand' => $brand['slug'], 'sort' => $sort]))) ?>"><?= e($brand['name']) ?></a><?php endforeach; ?></div><a class="clear-filters" href="<?= e(url('/products.php')) ?>">Clear filters ↗</a></form></aside>
    <div class="collection-results"><div class="product-grid product-grid-3"><?php foreach ($products as $product): include __DIR__ . '/includes/product_card.php'; endforeach; ?></div><?php if ($products === []): ?><div class="empty-state"><span class="empty-orbit">⌕</span><h2>Nothing quite like that yet.</h2><p>Try another word, category, or brand to explore the collection.</p><a class="button button-outline" href="<?= e(url('/products.php')) ?>">View all products</a></div><?php endif; ?>
    <?php $pages = (int)ceil($total / $perPage); if ($pages > 1): ?><nav class="pagination" aria-label="Collection pages"><?php for ($n = 1; $n <= $pages; $n++): ?><a class="<?= $n === $page ? 'active' : '' ?>" href="<?= e(url('/products.php?' . http_build_query(['q' => $q, 'category' => $categorySlug, 'brand' => $brandSlug, 'sort' => $sort, 'page' => $n]))) ?>"><?= (int)$n ?></a><?php endfor; ?></nav><?php endif; ?></div></div>
</section>
<?php require __DIR__ . '/includes/store_footer.php'; ?>
