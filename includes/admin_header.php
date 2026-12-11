<?php
$admin = admin_user();
$branch = current_branch();
$branchId = (int)$branch['id'];
$adminNav = [
    ['label' => 'Overview', 'href' => '/admin/dashboard.php', 'icon' => '◫'],
    ['label' => 'Point of sale', 'href' => '/admin/pos.php', 'icon' => '＋'],
    ['label' => 'Products', 'href' => '/admin/products.php', 'icon' => '◇'],
    ['label' => 'Branch stock', 'href' => '/admin/branch_stock.php', 'icon' => '▤'],
    ['label' => 'Inventory ledger', 'href' => '/admin/inventory.php', 'icon' => '▥'],
    ['label' => 'Purchases', 'href' => '/admin/purchases.php', 'icon' => '↙'],
    ['label' => 'Suppliers', 'href' => '/admin/suppliers.php', 'icon' => '◉'],
    ['label' => 'Web orders', 'href' => '/admin/orders.php', 'icon' => '▣'],
    ['label' => 'Sales & invoices', 'href' => '/admin/sales.php', 'icon' => '↗'],
    ['label' => 'Warranty desk', 'href' => '/admin/warranty.php', 'icon' => '⌁'],
    ['label' => 'Expenses', 'href' => '/admin/expenses.php', 'icon' => '−'],
    ['label' => 'Cashbook', 'href' => '/admin/cashbook.php', 'icon' => '৳'],
    ['label' => 'People & attendance', 'href' => '/admin/attendance.php', 'icon' => '◉'],
    ['label' => 'Payroll', 'href' => '/admin/payroll.php', 'icon' => '▣'],
    ['label' => 'Approvals', 'href' => '/admin/approvals.php', 'icon' => '✓'],
    ['label' => 'Branches', 'href' => '/admin/branches.php', 'icon' => '⌂'],
    ['label' => 'Reports & exports', 'href' => '/admin/reports.php', 'icon' => '▦'],
    ['label' => 'Settings & content', 'href' => '/admin/settings.php', 'icon' => '⚙'],
    ['label' => 'Security activity', 'href' => '/admin/security.php', 'icon' => '◇'],
];
$isOwner = admin_is_owner($admin);
if (!$isOwner) {
    $staffNavPages = ['pos.php', 'sales.php', 'orders.php', 'warranty.php', 'invoice.php', 'branch_stock.php'];
    $adminNav = array_values(array_filter($adminNav, static fn(array $nav): bool => in_array(basename($nav['href']), $staffNavPages, true)));
}
$branchRows = $isOwner ? db_all('SELECT id,name,is_default FROM branches WHERE is_active=1 ORDER BY is_default DESC,name') : [];
$brandTarget = $isOwner ? '/admin/dashboard.php' : '/admin/pos.php';
$stockThreshold = max(0, (int)setting('low_stock_limit', '5'));
$lowStockCount = (int)db_value("SELECT COUNT(*) FROM branch_inventory bi JOIN products p ON p.id=bi.product_id WHERE bi.branch_id=? AND p.status='active' AND bi.stock_qty <= COALESCE(p.low_stock_limit, ?)", [$branchId,$stockThreshold]);
$currentFile = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
$adminTitle = (string)($admin_page_title ?? 'Retail workspace');
$adminAccent = setting('accent_color', '#B58A52');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $adminAccent)) { $adminAccent = '#B58A52'; }
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($adminTitle) ?> · <?= e(setting('store_name', 'NexaTech')) ?> Retail OS</title>
  <meta name="theme-color" content="<?= e($adminAccent) ?>">
  <link rel="icon" href="<?= e(media_url(setting('favicon', 'assets/favicon.svg'))) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(url('/assets/css/app.css')) ?>"><script src="<?= e(url('/assets/js/app.js')) ?>" defer></script>
</head>
<body class="admin-shell" data-base-url="<?= e(BASE_URL) ?>" data-currency="<?= e(setting('currency_symbol','৳')) ?>" style="--accent:<?= e($adminAccent) ?>">
  <aside class="admin-sidebar" data-admin-sidebar>
    <a class="admin-brand" href="<?= e(url($brandTarget)) ?>"><img src="<?= e(media_url(setting('logo', 'assets/brand-mark.svg'))) ?>" alt="" width="35" height="35"><span><strong><?= e(setting('store_name', 'NexaTech')) ?></strong><small>RETAIL OS</small></span></a>
    <div class="sidebar-section-label">Workspace</div>
    <nav class="admin-nav" aria-label="Admin navigation">
      <?php foreach ($adminNav as $nav): $isActive = $currentFile === basename($nav['href']); ?>
      <a class="admin-nav-link<?= $isActive ? ' active' : '' ?>" href="<?= e(url($nav['href'])) ?>"><span class="admin-nav-icon" aria-hidden="true"><?= e($nav['icon']) ?></span><span><?= e($nav['label']) ?></span><?php if ($isActive): ?><i></i><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot"><span class="online-dot"></span><span>System ready</span><a href="<?= e(url('/index.php')) ?>" target="_blank" rel="noopener">View storefront ↗</a></div>
  </aside>
  <div class="admin-overlay" data-admin-overlay></div>
  <div class="admin-workspace">
    <header class="admin-topbar">
      <button class="admin-menu-toggle" type="button" data-admin-menu aria-label="Toggle sidebar">☰</button>
      <div class="admin-breadcrumb"><span><?= e(setting('store_name', 'NexaTech')) ?></span><b>/</b><strong><?= e($adminTitle) ?></strong></div>
      <?php if ($isOwner): ?><form class="branch-switcher" method="get" action="<?= e(url('/admin/branch_stock.php')) ?>"><label class="sr-only" for="active-branch-select">Active branch</label><select id="active-branch-select" name="branch_id" data-branch-switch><?php foreach ($branchRows as $branchRow): ?><option value="<?= (int)$branchRow['id'] ?>"<?= (int)$branchRow['id']===$branchId?' selected':'' ?>><?= e($branchRow['name']) ?><?= (int)$branchRow['is_default']?' · Default':'' ?></option><?php endforeach; ?></select></form><?php else: ?><span class="branch-current-pill" title="Your assigned branch"><?= e($branch['name']) ?></span><?php endif; ?>
      <div class="admin-top-actions"><span class="top-date"><?= e(date('D, d M Y')) ?></span><div class="avatar-dot"><?= e(strtoupper(substr((string)($admin['full_name'] ?? 'A'), 0, 1))) ?></div><div class="admin-account"><strong><?= e($admin['full_name'] ?? 'Administrator') ?></strong><small><?= e(ucfirst((string)($admin['role'] ?? 'admin'))) ?></small></div><form method="post" action="<?= e(url('/auth/logout.php')) ?>" class="logout-form"><?= csrf_field() ?><button type="submit" class="button button-quiet button-sm">Sign out</button></form></div>
    </header>
    <main class="admin-main">
      <?php if ($lowStockCount > 0): ?><div class="low-stock-banner" role="status"><span class="low-stock-banner-icon" aria-hidden="true">!</span><div><strong>Stock needs attention</strong><span><?= $lowStockCount ?> active product<?= $lowStockCount === 1 ? '' : 's' ?> at or below the reorder threshold.</span></div><?php if ($isOwner): ?><a href="<?= e(url('/admin/inventory.php')) ?>">Review inventory <span aria-hidden="true">↗</span></a><?php else: ?><span class="low-stock-banner-hint">Check availability before promising a device.</span><?php endif; ?></div><?php endif; ?>
      <div class="admin-flashes"><?php flash_render(); ?></div>
