<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$offersIntro = sections('offers_intro')[0] ?? [];
$page_title = (string)($offersIntro['title'] ?? 'Current offers');
$meta_description = (string)($offersIntro['body'] ?? setting('store_tagline', ''));
$promotions = sections('promotions');
$branchId = (int)current_branch()['id'];
$onSale = db_all("SELECT p.*,bi.stock_qty AS branch_stock_qty,b.name AS brand_name,c.name AS category_name FROM products p JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? LEFT JOIN brands b ON b.id=p.brand_id LEFT JOIN categories c ON c.id=p.category_id WHERE p.status='active' AND p.sale_price IS NOT NULL AND p.sale_price < p.price ORDER BY p.is_featured DESC, p.name ASC",[$branchId]);
require __DIR__ . '/includes/store_header.php';
?>
<section class="page-hero page-hero-quiet wrap"><span class="eyebrow"><?= e($offersIntro['eyebrow'] ?? '') ?></span><h1><?= nl2br(e($offersIntro['title'] ?? '')) ?></h1><p><?= e($offersIntro['body'] ?? setting('announcement_text', '')) ?></p></section>
<?php if ($promotions !== []): ?><section class="promo-grid wrap"><?php foreach ($promotions as $promo): ?><article class="promo-card reveal"><div class="promo-image"><img loading="lazy" src="<?= e(media_url($promo['image_url'])) ?>" alt="<?= e($promo['title']) ?>"><span><?= e($promo['eyebrow']) ?></span></div><div class="promo-content"><h2><?= e($promo['title']) ?></h2><p><?= e($promo['body']) ?></p><a class="text-link" href="<?= e(url((string)$promo['cta_url'])) ?>"><?= e($promo['cta_label']) ?> <span>↗</span></a></div></article><?php endforeach; ?></section><?php endif; ?>
<?php if ($onSale !== []): ?><section class="featured-section section-pad"><div class="section-heading wrap"><div><span class="eyebrow">A considered offer</span><h2>Selected pieces,<br><em>special prices.</em></h2></div></div><div class="product-grid wrap"><?php foreach ($onSale as $product): include __DIR__ . '/includes/product_card.php'; endforeach; ?></div></section><?php endif; ?>
<?php require __DIR__ . '/includes/store_footer.php'; ?>
