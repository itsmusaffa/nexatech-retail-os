<?php
$storeName = setting('store_name', 'NexaTech');
$storeTagline = setting('store_tagline', '');
$accent = setting('accent_color', '#B58A52');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
    $accent = '#B58A52';
}
$navItems = sections('navigation');
$cartQty = array_sum(array_map('intval', $_SESSION['cart'] ?? []));
$activeFile = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
$pageTitle = trim((string)($page_title ?? ''));
$fullTitle = $pageTitle !== '' ? $pageTitle . ' — ' . $storeName : $storeName;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($fullTitle) ?></title>
  <meta name="description" content="<?= e($meta_description ?? $storeTagline) ?>">
  <meta name="theme-color" content="<?= e($accent) ?>">
  <link rel="icon" href="<?= e(media_url(setting('favicon', 'assets/favicon.svg'))) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(url('/assets/css/app.css')) ?>">
  <script src="<?= e(url('/assets/js/app.js')) ?>" defer></script>
</head>
<body class="storefront" data-base-url="<?= e(BASE_URL) ?>" data-currency="<?= e(setting('currency_symbol','৳')) ?>" style="--accent:<?= e($accent) ?>">
  <?php if (setting('announcement_text') !== ''): ?>
  <div class="announcement-bar"><span><?= e(setting('announcement_text')) ?></span><a href="<?= e(url('/offers.php')) ?>" aria-label="View offers">Explore <span aria-hidden="true">↗</span></a></div>
  <?php endif; ?>
  <header class="site-header" data-header>
    <a class="brand-lockup" href="<?= e(url('/index.php')) ?>" aria-label="<?= e($storeName) ?> home">
      <img src="<?= e(media_url(setting('logo', 'assets/brand-mark.svg'))) ?>" width="36" height="36" alt="">
      <span class="brand-wordmark"><strong><?= e($storeName) ?></strong><small><?= e($storeTagline) ?></small></span>
    </a>
    <nav class="desktop-nav" aria-label="Main navigation">
      <span class="nav-pill" data-nav-pill aria-hidden="true"></span>
      <?php foreach ($navItems as $item): $target = trim((string)($item['cta_url'] ?? '')); $isActive = $target !== '' && str_contains($target, $activeFile); ?>
        <a class="nav-link<?= $isActive ? ' active' : '' ?>" href="<?= e(url($target !== '' ? $target : '/products.php')) ?>"><span><?= e($item['title']) ?></span></a>
      <?php endforeach; ?>
    </nav>
    <div class="header-actions">
      <button class="icon-button search-trigger" type="button" data-search-open aria-label="Search the collection"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"></circle><path d="m16 16 5 5"></path></svg></button>
      <button class="icon-button theme-toggle" type="button" data-theme-toggle aria-label="Toggle light or dark mode"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"></path></svg></button>
      <a class="cart-link" href="<?= e(url('/cart.php')) ?>" aria-label="Shopping bag, <?= (int)$cartQty ?> items"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l1 13H4L5 8Z"></path><path d="M9 9V6a3 3 0 0 1 6 0v3"></path></svg><span class="cart-count"><?= (int)$cartQty ?></span></a>
      <button class="menu-toggle" type="button" data-menu-toggle aria-expanded="false" aria-label="Open navigation"><span></span><span></span></button>
    </div>
  </header>
  <nav class="mobile-nav" data-mobile-nav aria-label="Mobile navigation">
    <?php foreach ($navItems as $item): $target = trim((string)($item['cta_url'] ?? '')); ?>
      <a href="<?= e(url($target !== '' ? $target : '/products.php')) ?>"><?= e($item['title']) ?><span aria-hidden="true">↗</span></a>
    <?php endforeach; ?>
    <a href="<?= e(url('/cart.php')) ?>">Shopping bag <span><?= (int)$cartQty ?> items</span></a>
  </nav>
  <div class="search-overlay" data-search-overlay aria-hidden="true">
    <div class="search-panel" role="dialog" aria-modal="true" aria-label="Search products">
      <button class="search-close icon-button" type="button" data-search-close aria-label="Close search">×</button>
      <p class="eyebrow">Find something considered</p>
      <label class="search-field"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"></circle><path d="m16 16 5 5"></path></svg><input type="search" data-search-input data-search-url="<?= e(url('/api/search.php')) ?>" placeholder="Search products, brands, or SKU" autocomplete="off"><kbd>ESC</kbd></label>
      <div class="search-results" data-search-results><p class="muted">Start typing to explore the collection.</p></div>
    </div>
  </div>
  <main id="main-content">
    <div class="page-flashes wrap"> <?php flash_render(); ?> </div>
