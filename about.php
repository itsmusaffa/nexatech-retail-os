<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$section = sections('about')[0] ?? null;
$page_title = (string)($section['title'] ?? setting('store_name',''));
$aboutNote = sections('about_note')[0] ?? [];
$aboutFeatured = sections('about_featured')[0] ?? [];
$branchId = (int)current_branch()['id'];
$featured = db_all("SELECT p.*,bi.stock_qty AS branch_stock_qty,b.name AS brand_name,c.name AS category_name FROM products p JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? LEFT JOIN brands b ON b.id=p.brand_id LEFT JOIN categories c ON c.id=p.category_id WHERE p.status='active' AND p.is_featured=1 ORDER BY p.id LIMIT 3",[$branchId]);
require __DIR__ . '/includes/store_header.php';
?>
<section class="about-hero wrap"><div class="about-image"><img src="<?= e(media_url($section['image_url'] ?? '')) ?>" alt="<?= e($section['title'] ?? setting('store_name')) ?>"><span class="image-caption"><?= e(setting('address')) ?></span></div><div class="about-copy"><span class="eyebrow"><?= e($section['eyebrow'] ?? '') ?></span><h1><?= e($section['title'] ?? setting('store_name')) ?></h1><p class="about-body"><?= nl2br(e($section['body'] ?? '')) ?></p><a class="button button-primary" href="<?= e(url((string)($section['cta_url'] ?? '/products.php'))) ?>"><?= e($section['cta_label'] ?? 'Explore the collection') ?> <span>↗</span></a></div></section>
<section class="about-note section-pad"><div class="about-note-inner wrap"><span class="eyebrow"><?= e($aboutNote['title'] ?? '') ?></span><p><?= e($aboutNote['body'] ?? '') ?></p><div class="about-note-signature"><span><?= e(setting('store_name', 'NexaTech')) ?></span><i></i><span><?= e(setting('contact_phone')) ?></span></div></div></section>
<section class="featured-section section-pad"><div class="section-heading wrap"><div><span class="eyebrow"><?= e($aboutFeatured['eyebrow'] ?? '') ?></span><h2><?= e($aboutFeatured['title'] ?? '') ?></h2></div><a class="text-link" href="<?= e(url((string)($aboutFeatured['cta_url'] ?? '/products.php'))) ?>"><?= e($aboutFeatured['cta_label'] ?? '') ?> <span>↗</span></a></div><div class="product-grid wrap"><?php foreach ($featured as $product): include __DIR__ . '/includes/product_card.php'; endforeach; ?></div></section>
<?php require __DIR__ . '/includes/store_footer.php'; ?>
