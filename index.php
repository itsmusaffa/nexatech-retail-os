<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$meta_description = setting('store_tagline', 'Thoughtful technology, selected for everyday life.');
$slides = sections('hero_slides');
$categories = db_all('SELECT id, name, slug, description, image_url FROM categories WHERE is_active = 1 ORDER BY id ASC');
$branchId = (int)current_branch()['id'];
$featured = db_all("SELECT p.*,bi.stock_qty AS branch_stock_qty,b.name AS brand_name,c.name AS category_name FROM products p JOIN branch_inventory bi ON bi.product_id=p.id AND bi.branch_id=? LEFT JOIN brands b ON b.id=p.brand_id LEFT JOIN categories c ON c.id=p.category_id WHERE p.status='active' AND p.is_featured=1 ORDER BY p.id ASC LIMIT 8",[$branchId]);
$promotions = sections('promotions');
$homeIntro = sections('home_intro')[0] ?? [];
$page_title = (string)($homeIntro['title'] ?? setting('store_tagline',''));
$homeCategories = sections('home_categories')[0] ?? [];
$homeFeatured = sections('home_featured')[0] ?? [];
$promises = sections('store_promises');
require __DIR__ . '/includes/store_header.php';
?>
<section class="hero-carousel" data-hero-carousel>
  <div class="hero-frame">
    <?php foreach ($slides as $index => $slide): ?>
    <article class="hero-slide<?= $index === 0 ? ' active' : '' ?>" data-hero-slide aria-hidden="<?= $index === 0 ? 'false' : 'true' ?>">
      <div class="hero-image-wrap"><img src="<?= e(media_url($slide['image_url'])) ?>" alt="<?= e($slide['title']) ?>"<?= $index === 0 ? '' : ' loading="lazy"' ?>></div>
      <div class="hero-shade"></div>
      <div class="hero-copy wrap"><span class="eyebrow hero-eyebrow"><?= e($slide['eyebrow']) ?></span><h1><?= e($slide['title']) ?></h1><p><?= e($slide['body']) ?></p><a class="button button-light" href="<?= e(url((string)$slide['cta_url'])) ?>"><?= e($slide['cta_label']) ?><span aria-hidden="true">↗</span></a><span class="hero-slide-number">0<?= (int)$slide['sort_order'] ?> <i></i> 0<?= count($slides) ?></span></div>
    </article>
    <?php endforeach; ?>
    <div class="hero-controls" aria-label="Hero carousel controls"><button type="button" data-hero-prev aria-label="Previous slide">←</button><div class="hero-dots"><?php foreach ($slides as $index => $slide): ?><button type="button" data-hero-dot="<?= (int)$index ?>" aria-label="Show slide <?= (int)($index + 1) ?>" class="<?= $index === 0 ? 'active' : '' ?>"></button><?php endforeach; ?></div><button type="button" data-hero-next aria-label="Next slide">→</button></div>
  </div>
  <div class="hero-caption wrap"><span><?= e(setting('store_name', 'NexaTech')) ?></span><span><?= e(setting('store_tagline', '')) ?></span></div>
</section>

<section class="intro-strip wrap reveal"><div class="intro-mark">N<span>°</span></div><p><?= e($homeIntro['title'] ?? '') ?><br><em><?= e($homeIntro['body'] ?? '') ?></em></p><a class="text-link" href="<?= e(url((string)($homeIntro['cta_url'] ?? '/about.php'))) ?>"><?= e($homeIntro['cta_label'] ?? '') ?> <span aria-hidden="true">↗</span></a></section>

<section class="category-section section-pad">
  <div class="section-heading wrap"><div><span class="eyebrow"><?= e($homeCategories['eyebrow'] ?? '') ?></span><h2><?= e($homeCategories['title'] ?? '') ?></h2><p class="section-aside"><?= e($homeCategories['body'] ?? '') ?></p></div><a class="text-link" href="<?= e(url((string)($homeCategories['cta_url'] ?? '/products.php'))) ?>"><?= e($homeCategories['cta_label'] ?? '') ?> <span aria-hidden="true">↗</span></a></div>
  <div class="category-grid wrap">
    <?php foreach ($categories as $category): ?>
      <a class="category-card reveal" href="<?= e(url('/products.php?category=' . rawurlencode((string)$category['slug']))) ?>"><img loading="lazy" src="<?= e(media_url($category['image_url'])) ?>" alt="<?= e($category['name']) ?>"><span class="category-scrim"></span><span class="category-name"><?= e($category['name']) ?><i>↗</i></span></a>
    <?php endforeach; ?>
  </div>
</section>

<section class="featured-section section-pad">
  <div class="section-heading wrap"><div><span class="eyebrow"><?= e($homeFeatured['eyebrow'] ?? '') ?></span><h2><?= nl2br(e($homeFeatured['title'] ?? '')) ?></h2></div><p class="section-aside"><?= e($homeFeatured['body'] ?? '') ?></p></div>
  <div class="product-grid wrap"><?php foreach ($featured as $product): include __DIR__ . '/includes/product_card.php'; endforeach; ?></div>
  <div class="center-action"><a class="button button-outline" href="<?= e(url((string)($homeFeatured['cta_url'] ?? '/products.php'))) ?>"><?= e($homeFeatured['cta_label'] ?? '') ?> <span aria-hidden="true">↗</span></a></div>
</section>

<?php if ($promotions !== []): $promo = $promotions[0]; ?>
<section class="editorial-promo wrap reveal">
  <div class="editorial-image"><img loading="lazy" src="<?= e(media_url($promo['image_url'])) ?>" alt="<?= e($promo['title']) ?>"><span class="editorial-stamp"><?= e(setting('store_name', 'NexaTech')) ?><i>·</i> <?= e(setting('city_label','')) ?></span></div>
  <div class="editorial-copy"><span class="eyebrow"><?= e($promo['eyebrow']) ?></span><h2><?= e($promo['title']) ?></h2><p><?= e($promo['body']) ?></p><a class="text-link" href="<?= e(url((string)$promo['cta_url'])) ?>"><?= e($promo['cta_label']) ?> <span aria-hidden="true">↗</span></a></div>
</section>
<?php endif; ?>

<section class="promise-band"><div class="wrap promise-grid"><?php foreach ($promises as $promise): ?><div><span class="promise-number"><?= e($promise['eyebrow']) ?></span><div><h3><?= e($promise['title']) ?></h3><p><?= e($promise['body']) ?></p></div></div><?php endforeach; ?></div></section>
<?php require __DIR__ . '/includes/store_footer.php'; ?>
