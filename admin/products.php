<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$admin_page_title = 'Products & catalog';
$pdo = db();
$branch = current_branch($pdo);
$branchId = (int)$branch['id'];
$error = '';
$formValues = [];

function catalog_slug(PDO $pdo, string $table, string $name, ?int $excludeId = null): string
{
    if (!in_array($table, ['products', 'categories', 'brands'], true)) { throw new RuntimeException('Invalid catalog table.'); }
    $base = slugify($name);
    $candidate = $base;
    $suffix = 2;
    while (true) {
        $sql = "SELECT id FROM $table WHERE slug = ?";
        $params = [$candidate];
        if ($excludeId !== null) { $sql .= ' AND id <> ?'; $params[] = $excludeId; }
        $sql .= ' LIMIT 1';
        $check = $pdo->prepare($sql);
        $check->execute($params);
        if (!$check->fetchColumn()) { return $candidate; }
        $candidate = $base . '-' . $suffix++;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'product_save') {
            $id = max(0, (int)($_POST['id'] ?? 0));
            $name = trim((string)($_POST['name'] ?? ''));
            $sku = strtoupper(trim((string)($_POST['sku'] ?? '')));
            $barcode = strtoupper(trim((string)($_POST['barcode'] ?? '')));
            $short = trim((string)($_POST['short_description'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $price = amount_value($_POST['price'] ?? '');
            $cost = amount_value($_POST['cost_price'] ?? '');
            $saleRaw = trim((string)($_POST['sale_price'] ?? ''));
            $salePrice = $saleRaw === '' ? null : amount_value($saleRaw);
            $initialStock = max(0, min(1000000, (int)($_POST['initial_stock'] ?? 0)));
            $categoryId = max(0, (int)($_POST['category_id'] ?? 0));
            $brandId = max(0, (int)($_POST['brand_id'] ?? 0));
            $trackSerial = isset($_POST['track_serial']) ? 1 : 0;
            $featured = isset($_POST['is_featured']) ? 1 : 0;
            $warranty = max(0, min(120, (int)($_POST['warranty_months'] ?? 0)));
            $serials = parse_serial_list($_POST['serials'] ?? '');
            if ($name === '' || strlen($name) > 220 || !preg_match('/^[A-Z0-9._-]{2,100}$/', $sku) || ($barcode !== '' && !preg_match('/^[A-Z0-9._\/-]{2,120}$/', $barcode)) || strlen($short) > 300 || $price === null || $price <= 0 || $cost === null || ($saleRaw !== '' && ($salePrice === null || $salePrice <= 0 || $salePrice >= $price))) {
                throw new RuntimeException('Enter a product name, unique SKU, valid price, cost, and an optional sale price below the regular price.');
            }
            if ($categoryId > 0) { $check = $pdo->prepare('SELECT id FROM categories WHERE id=? AND is_active=1'); $check->execute([$categoryId]); if (!$check->fetchColumn()) { throw new RuntimeException('Choose an active category.'); } }
            if ($brandId > 0) { $check = $pdo->prepare('SELECT id FROM brands WHERE id=? AND is_active=1'); $check->execute([$brandId]); if (!$check->fetchColumn()) { throw new RuntimeException('Choose an active brand.'); } }
            $existing = null;
            if ($id > 0) { $check = $pdo->prepare('SELECT * FROM products WHERE id=? LIMIT 1'); $check->execute([$id]); $existing = $check->fetch(); if (!$existing) { throw new RuntimeException('That product record no longer exists.'); } }
            if ($existing && (int)$existing['track_serial'] !== $trackSerial && (int)$existing['stock_qty'] > 0) { throw new RuntimeException('Serial tracking cannot be changed while stock is on hand. Adjust stock to zero first.'); }
            if (!$existing && $trackSerial === 1 && count($serials) !== $initialStock) { throw new RuntimeException('For serialized stock, provide exactly one unique IMEI or serial number for each opening unit.'); }
            if (!$existing && $trackSerial === 0 && $serials !== []) { throw new RuntimeException('Serial numbers are only accepted for products using individual serial tracking.'); }
            $imagePath = $existing ? (string)$existing['image_url'] : '';
            $uploaded = upload_image($_FILES['image'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'product');
            if ($uploaded !== null) { $imagePath = $uploaded; }
            $slug = catalog_slug($pdo, 'products', $name, $id > 0 ? $id : null);
            $pdo->beginTransaction();
            if ($existing) {
                $stmt = $pdo->prepare('UPDATE products SET category_id=?,brand_id=?,name=?,slug=?,sku=?,barcode=?,short_description=?,description=?,image_url=?,price=?,sale_price=?,cost_price=?,low_stock_limit=?,track_serial=?,warranty_months=?,is_featured=? WHERE id=?');
                $lowLimit = trim((string)($_POST['low_stock_limit'] ?? ''));
                $stmt->execute([$categoryId ?: null, $brandId ?: null, $name, $slug, $sku, $barcode ?: null, $short ?: null, $description ?: null, $imagePath ?: null, $price, $salePrice, $cost, $lowLimit === '' ? null : max(0, (int)$lowLimit), $trackSerial, $warranty, $featured, $id]);
                if ((float)$existing['price'] !== $price || (float)($existing['sale_price'] ?? 0) !== (float)($salePrice ?? 0) || (float)$existing['cost_price'] !== $cost) {
                    audit('price_change', 'product', $id, 'Retail, offer, or buying price changed for ' . $name . ' (SKU ' . $sku . ').');
                }
                audit('product_updated', 'product', $id, 'Product details updated: ' . $name . '.');
                flash_add('success', 'Product details saved.');
            } else {
                $lowLimit = trim((string)($_POST['low_stock_limit'] ?? ''));
                $stmt = $pdo->prepare("INSERT INTO products (category_id,brand_id,name,slug,sku,barcode,short_description,description,image_url,price,sale_price,cost_price,stock_qty,low_stock_limit,track_serial,warranty_months,is_featured,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'active')");
                $stmt->execute([$categoryId ?: null, $brandId ?: null, $name, $slug, $sku, $barcode ?: null, $short ?: null, $description ?: null, $imagePath ?: null, $price, $salePrice, $cost, $initialStock, $lowLimit === '' ? null : max(0, (int)$lowLimit), $trackSerial, $warranty, $featured]);
                $newId = (int)$pdo->lastInsertId();
                if ($trackSerial === 1 && $serials !== []) {
                    $serialStmt = $pdo->prepare('INSERT INTO product_serials (product_id,branch_id,serial_number,status) VALUES (?,?,?,?)');
                    foreach ($serials as $serial) { $serialStmt->execute([$newId,$branchId,$serial,'available']); }
                }
                $pdo->prepare('INSERT INTO branch_inventory (branch_id,product_id,stock_qty) SELECT id,?,0 FROM branches WHERE is_active=1 ON DUPLICATE KEY UPDATE stock_qty=VALUES(stock_qty)')->execute([$newId]);
                $pdo->prepare('UPDATE branch_inventory SET stock_qty=? WHERE branch_id=? AND product_id=?')->execute([$initialStock,$branchId,$newId]);
                if ($initialStock > 0) { record_stock_movement($pdo,$newId,$initialStock,'opening',$cost,'opening',$newId,null,'Opening stock recorded during product setup.',$branchId); }
                audit('product_created', 'product', $newId, 'Product created: ' . $name . ' (SKU ' . $sku . ').');
                flash_add('success', 'Product added to the catalog.');
            }
            $pdo->commit();
            redirect('/admin/products.php');
        } elseif ($action === 'product_deactivate') {
            $id = max(0, (int)($_POST['id'] ?? 0));
            $stmt = $pdo->prepare("UPDATE products SET status='inactive' WHERE id=? AND status='active'");
            $stmt->execute([$id]);
            if ($stmt->rowCount() > 0) { audit('deletion', 'product', $id, 'Product deactivated from the catalog.'); flash_add('success', 'Product removed from the active catalog.'); }
            else { flash_add('warning', 'No active product was changed.'); }
            redirect('/admin/products.php');
        } elseif ($action === 'category_save') {
            $name = trim((string)($_POST['name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            if ($name === '' || strlen($name) > 140) { throw new RuntimeException('Enter a category name up to 140 characters.'); }
            $image = upload_image($_FILES['image'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'category');
            $stmt = $pdo->prepare('INSERT INTO categories (name,slug,description,image_url,is_active) VALUES (?,?,?,?,1)');
            $stmt->execute([$name, catalog_slug($pdo, 'categories', $name), $description ?: null, $image]);
            $newId = (int)$pdo->lastInsertId();
            audit('category_created', 'category', $newId, 'Category created: ' . $name . '.');
            flash_add('success', 'Category added.');
            redirect('/admin/products.php#catalog-taxonomy');
        } elseif ($action === 'brand_save') {
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '' || strlen($name) > 140) { throw new RuntimeException('Enter a brand name up to 140 characters.'); }
            $stmt = $pdo->prepare('INSERT INTO brands (name,slug,is_active) VALUES (?,?,1)');
            $stmt->execute([$name, catalog_slug($pdo, 'brands', $name)]);
            $newId = (int)$pdo->lastInsertId();
            audit('brand_created', 'brand', $newId, 'Brand created: ' . $name . '.');
            flash_add('success', 'Brand added.');
            redirect('/admin/products.php#catalog-taxonomy');
        } elseif ($action === 'taxonomy_deactivate') {
            $type = (string)($_POST['type'] ?? '');
            $id = max(0, (int)($_POST['id'] ?? 0));
            if (!in_array($type, ['category', 'brand'], true)) { throw new RuntimeException('Choose a valid catalog record.'); }
            $table = $type === 'category' ? 'categories' : 'brands';
            $stmt = $pdo->prepare("UPDATE $table SET is_active=0 WHERE id=?");
            $stmt->execute([$id]);
            audit('deletion', $type, $id, ucfirst($type) . ' deactivated from the catalog.');
            flash_add('success', ucfirst($type) . ' deactivated. Products already linked to it remain in the ledger.');
            redirect('/admin/products.php#catalog-taxonomy');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = ($exception instanceof RuntimeException && !($exception instanceof PDOException)) ? $exception->getMessage() : 'The change could not be saved. Check that the SKU or catalog name is unique and try again.';
        $formValues = $_POST;
    }
}
$editId = max(0, (int)($_GET['edit'] ?? ($formValues['id'] ?? 0)));
$editProduct = null;
if ($editId > 0) { $stmt = $pdo->prepare('SELECT * FROM products WHERE id=? LIMIT 1'); $stmt->execute([$editId]); $editProduct = $stmt->fetch() ?: null; }
$categories = db_all('SELECT id,name,is_active FROM categories ORDER BY name');
$brands = db_all('SELECT id,name,is_active FROM brands ORDER BY name');
$search = trim((string)($_GET['q'] ?? ''));
$listSql = 'SELECT p.*,b.name AS brand_name,c.name AS category_name FROM products p LEFT JOIN brands b ON b.id=p.brand_id LEFT JOIN categories c ON c.id=p.category_id';
$params = [];
if ($search !== '') { $listSql .= ' WHERE p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ? OR b.name LIKE ?'; $like = '%' . $search . '%'; $params = [$like, $like, $like, $like]; }
$listSql .= ' ORDER BY p.status ASC,p.name ASC LIMIT 150';
$listStmt = $pdo->prepare($listSql);
$listStmt->execute($params);
$productRows = $listStmt->fetchAll();
$defaults = ['name'=>'','sku'=>'','barcode'=>'','short_description'=>'','description'=>'','price'=>'','sale_price'=>'','cost_price'=>'','low_stock_limit'=>'','warranty_months'=>'12','category_id'=>'','brand_id'=>'','track_serial'=>'0','is_featured'=>'0','initial_stock'=>'0'];
$values = array_merge($defaults, $editProduct ?: [], $formValues);
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Catalog &amp; merchandising</span><h1>Products, thoughtfully managed.</h1><p>Product details, pricing, serial tracking, and the taxonomy behind the storefront.</p></div><a class="button button-primary" href="#product-editor">Add a product <span>＋</span></a></div>
<?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<div class="catalog-layout"><section class="panel catalog-editor" id="product-editor"><div class="panel-heading"><div><span class="eyebrow"><?= $editProduct ? 'Edit catalog record' : 'Create a product' ?></span><h2><?= $editProduct ? e($editProduct['name']) : 'New product' ?></h2></div><?php if ($editProduct): ?><a class="text-link" href="<?= e(url('/admin/products.php')) ?>">＋ New product</a><?php endif; ?></div>
<form method="post" enctype="multipart/form-data" action="<?= e(url('/admin/products.php' . ($editProduct ? '?edit=' . (int)$editProduct['id'] : ''))) ?>" class="admin-form product-form"><?= csrf_field() ?><input type="hidden" name="action" value="product_save"><input type="hidden" name="id" value="<?= (int)($editProduct['id'] ?? 0) ?>">
  <div class="form-grid-2"><label>Product name<input name="name" value="<?= e($values['name']) ?>" required maxlength="220"></label><label>SKU<input name="sku" value="<?= e($values['sku']) ?>" required maxlength="100" pattern="[A-Za-z0-9._-]{2,100}"></label></div><label>Barcode <span class="muted">Optional · scan-ready code</span><input name="barcode" value="<?= e($values['barcode']) ?>" maxlength="120" pattern="[A-Za-z0-9._/-]{2,120}"></label>
  <div class="form-grid-2"><label>Category<select name="category_id"><option value="">Unassigned</option><?php foreach ($categories as $category): ?><option value="<?= (int)$category['id'] ?>"<?= (string)$values['category_id'] === (string)$category['id'] ? ' selected' : '' ?><?= (int)$category['is_active'] ? '' : ' disabled' ?>><?= e($category['name']) ?><?= (int)$category['is_active'] ? '' : ' · inactive' ?></option><?php endforeach; ?></select></label><label>Brand<select name="brand_id"><option value="">Unassigned</option><?php foreach ($brands as $brand): ?><option value="<?= (int)$brand['id'] ?>"<?= (string)$values['brand_id'] === (string)$brand['id'] ? ' selected' : '' ?><?= (int)$brand['is_active'] ? '' : ' disabled' ?>><?= e($brand['name']) ?><?= (int)$brand['is_active'] ? '' : ' · inactive' ?></option><?php endforeach; ?></select></label></div>
  <label>Short description<input name="short_description" value="<?= e($values['short_description']) ?>" maxlength="300"></label><label>Product story<textarea name="description" rows="4"><?= e($values['description']) ?></textarea></label>
  <div class="form-grid-3"><label>Retail price<input type="number" name="price" min="0.01" step="0.01" value="<?= e($values['price']) ?>" required></label><label>Offer price <span class="muted">Optional</span><input type="number" name="sale_price" min="0.01" step="0.01" value="<?= e($values['sale_price']) ?>"></label><label>Buying cost<input type="number" name="cost_price" min="0" step="0.01" value="<?= e($values['cost_price']) ?>" required></label></div>
  <div class="form-grid-3"><label>Low-stock threshold <span class="muted">Blank uses store default</span><input type="number" name="low_stock_limit" min="0" step="1" value="<?= e($values['low_stock_limit']) ?>"></label><label>Warranty in months<input type="number" name="warranty_months" min="0" max="120" value="<?= e($values['warranty_months']) ?>"></label><?php if (!$editProduct): ?><label>Opening stock · <?= e($branch['name']) ?><input type="number" name="initial_stock" min="0" max="1000000" value="<?= e($values['initial_stock']) ?>"></label><?php else: ?><div class="form-note"><span>Live stock</span><strong><?= (int)$editProduct['stock_qty'] ?> units</strong><small>Use Inventory for every adjustment.</small></div><?php endif; ?></div>
  <label>Product image <span class="muted">JPG, PNG or WebP · max 8 MB</span><input type="file" name="image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"></label><?php if (!empty($editProduct['image_url'])): ?><img class="admin-image-preview" src="<?= e(media_url($editProduct['image_url'])) ?>" alt="Current product image"><?php endif; ?>
  <label class="check-row"><input type="checkbox" name="track_serial" value="1"<?= (string)$values['track_serial'] === '1' ? ' checked' : '' ?>><span><strong>Track each unit by IMEI / serial</strong><small>Use for phones, laptops, and other individually identified products.</small></span></label>
  <?php if (!$editProduct): ?><label>Opening serials <span class="muted">One IMEI or serial per line; required when opening stock is serialized.</span><textarea name="serials" rows="3" placeholder="Enter one unique serial per line"><?= e($formValues['serials'] ?? '') ?></textarea></label><?php endif; ?>
  <label class="check-row"><input type="checkbox" name="is_featured" value="1"<?= (string)$values['is_featured'] === '1' ? ' checked' : '' ?>><span><strong>Feature on the storefront</strong><small>Include this product in the considered edit.</small></span></label>
  <button class="button button-primary button-wide" type="submit">Save product <span>↗</span></button>
</form></section>
<section class="panel catalog-list-panel"><div class="panel-heading"><div><span class="eyebrow">Live catalog</span><h2><?= count($productRows) ?> products</h2></div><form method="get" class="table-search"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search product or SKU"><button type="submit" aria-label="Search">⌕</button></form></div>
<div class="responsive-table"><table><thead><tr><th>Product</th><th>Price</th><th>Stock</th><th>Tracking</th><th>Status</th><th></th></tr></thead><tbody><?php foreach ($productRows as $product): $stock = stock_state($product); ?><tr><td><div class="product-table-cell"><img src="<?= e(product_image($product)) ?>" alt=""><span><strong><?= e($product['name']) ?></strong><small><?= e($product['sku']) ?><?= !empty($product['barcode']) ? ' · ' . e($product['barcode']) : '' ?> · <?= e($product['brand_name'] ?? '') ?></small></span></div></td><td><?= money($product['sale_price'] ?: $product['price']) ?></td><td><?= (int)$product['stock_qty'] ?><small><?= e($stock['label']) ?></small></td><td><?= (int)$product['track_serial'] ? 'IMEI / serial' : 'Bulk quantity' ?></td><td><span class="status-chip <?= $product['status'] === 'active' ? 'status-success' : 'status-muted' ?>"><?= e(ucfirst((string)$product['status'])) ?></span></td><td class="table-actions"><a class="text-link" href="<?= e(url('/admin/products.php?edit=' . (int)$product['id'])) ?>">Edit</a><?php if ($product['status'] === 'active'): ?><form method="post" action="<?= e(url('/admin/products.php')) ?>" data-confirm="Remove this product from the active catalog?"><?= csrf_field() ?><input type="hidden" name="action" value="product_deactivate"><input type="hidden" name="id" value="<?= (int)$product['id'] ?>"><button type="submit" class="link-danger">Deactivate</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section></div>
<section class="panel taxonomy-panel" id="catalog-taxonomy"><div class="panel-heading"><div><span class="eyebrow">Store taxonomy</span><h2>Categories &amp; brands</h2></div><span class="panel-period">Manage the storefront collection filters</span></div><div class="taxonomy-grid"><div><h3>Categories <span><?= count($categories) ?></span></h3><form method="post" enctype="multipart/form-data" action="<?= e(url('/admin/products.php#catalog-taxonomy')) ?>" class="taxonomy-add-form"><?= csrf_field() ?><input type="hidden" name="action" value="category_save"><input name="name" placeholder="Category name" maxlength="140" required><input name="description" placeholder="Short description" maxlength="500"><input type="file" name="image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><button class="button button-outline button-sm" type="submit">Add category</button></form><div class="taxonomy-list"><?php foreach ($categories as $category): ?><div><span><?= e($category['name']) ?></span><span class="taxonomy-actions"><small><?= (int)$category['is_active'] ? 'Active' : 'Inactive' ?></small><?php if ((int)$category['is_active']): ?><form method="post" action="<?= e(url('/admin/products.php#catalog-taxonomy')) ?>" data-confirm="Deactivate this category?"><?= csrf_field() ?><input type="hidden" name="action" value="taxonomy_deactivate"><input type="hidden" name="type" value="category"><input type="hidden" name="id" value="<?= (int)$category['id'] ?>"><button type="submit" aria-label="Deactivate <?= e($category['name']) ?>">×</button></form><?php endif; ?></span></div><?php endforeach; ?></div></div>
<div><h3>Brands <span><?= count($brands) ?></span></h3><form method="post" action="<?= e(url('/admin/products.php#catalog-taxonomy')) ?>" class="taxonomy-add-form"><?= csrf_field() ?><input type="hidden" name="action" value="brand_save"><input name="name" placeholder="Brand name" maxlength="140" required><button class="button button-outline button-sm" type="submit">Add brand</button></form><div class="taxonomy-list"><?php foreach ($brands as $brand): ?><div><span><?= e($brand['name']) ?></span><span class="taxonomy-actions"><small><?= (int)$brand['is_active'] ? 'Active' : 'Inactive' ?></small><?php if ((int)$brand['is_active']): ?><form method="post" action="<?= e(url('/admin/products.php#catalog-taxonomy')) ?>" data-confirm="Deactivate this brand?"><?= csrf_field() ?><input type="hidden" name="action" value="taxonomy_deactivate"><input type="hidden" name="type" value="brand"><input type="hidden" name="id" value="<?= (int)$brand['id'] ?>"><button type="submit" aria-label="Deactivate <?= e($brand['name']) ?>">×</button></form><?php endif; ?></span></div><?php endforeach; ?></div></div></div></section>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
