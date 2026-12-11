<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$admin_page_title = 'Supplier directory';
$pdo = db();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'save_supplier') {
            $id = max(0, (int)($_POST['id'] ?? 0));
            $name = trim((string)($_POST['name'] ?? ''));
            $contact = trim((string)($_POST['contact_person'] ?? ''));
            $phone = trim((string)($_POST['phone'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $address = trim((string)($_POST['address'] ?? ''));
            $notes = trim((string)($_POST['notes'] ?? ''));
            if ($name === '' || strlen($name) > 180 || strlen($contact) > 160 || strlen($phone) > 60 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) || strlen($address) > 2000 || strlen($notes) > 2000) { throw new RuntimeException('Review supplier name, contact details, and email format.'); }
            if ($id > 0) {
                $stmt = $pdo->prepare('UPDATE suppliers SET name=?,contact_person=?,phone=?,email=?,address=?,notes=? WHERE id=?');
                $stmt->execute([$name,$contact ?: null,$phone ?: null,$email ?: null,$address ?: null,$notes ?: null,$id]);
                audit('supplier_updated', 'supplier', $id, 'Supplier details updated: ' . $name . '.');
                flash_add('success', 'Supplier details updated.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO suppliers (name,contact_person,phone,email,address,notes,is_active) VALUES (?,?,?,?,?,?,1)');
                $stmt->execute([$name,$contact ?: null,$phone ?: null,$email ?: null,$address ?: null,$notes ?: null]);
                $newId = (int)$pdo->lastInsertId();
                audit('supplier_created', 'supplier', $newId, 'Supplier added: ' . $name . '.');
                flash_add('success', 'Supplier added to the directory.');
            }
            redirect('/admin/suppliers.php');
        } elseif ($action === 'deactivate_supplier') {
            $id = max(0, (int)($_POST['id'] ?? 0));
            $stmt = $pdo->prepare('UPDATE suppliers SET is_active=0 WHERE id=? AND is_active=1');
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 1) { audit('deletion', 'supplier', $id, 'Supplier deactivated.'); flash_add('success', 'Supplier deactivated; purchase history is preserved.'); }
            redirect('/admin/suppliers.php');
        }
    } catch (Throwable $exception) {
        $error = ($exception instanceof RuntimeException && !($exception instanceof PDOException)) ? $exception->getMessage() : 'Supplier details could not be saved.';
    }
}
$editId = max(0, (int)($_GET['edit'] ?? 0));
$editSupplier = null;
if ($editId > 0) { $stmt=$pdo->prepare('SELECT * FROM suppliers WHERE id=?'); $stmt->execute([$editId]); $editSupplier=$stmt->fetch() ?: null; }
$rows = db_all('SELECT s.*,COUNT(p.id) AS purchase_count FROM suppliers s LEFT JOIN purchases p ON p.supplier_id=s.id GROUP BY s.id ORDER BY s.is_active DESC,s.name');
$postValues = (($_POST['action'] ?? '') === 'save_supplier') ? $_POST : [];
$values = array_merge(['name'=>'','contact_person'=>'','phone'=>'','email'=>'','address'=>'','notes'=>''], $editSupplier ?: [], $postValues);
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Wholesale relationships</span><h1>Good partners, well kept.</h1><p>Supplier contacts, notes, and purchasing history in one directory.</p></div><span class="page-heading-mark">SUP / 01</span></div>
<?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<div class="supplier-layout"><section class="panel supplier-editor"><div class="panel-heading"><div><span class="eyebrow"><?= $editSupplier ? 'Edit supplier' : 'Add a partner' ?></span><h2><?= $editSupplier ? e($editSupplier['name']) : 'Supplier details' ?></h2></div><?php if ($editSupplier): ?><a class="text-link" href="<?= e(url('/admin/suppliers.php')) ?>">＋ New</a><?php endif; ?></div><form method="post" action="<?= e(url('/admin/suppliers.php' . ($editSupplier ? '?edit=' . (int)$editSupplier['id'] : ''))) ?>" class="admin-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_supplier"><input type="hidden" name="id" value="<?= (int)($editSupplier['id'] ?? 0) ?>"><label>Supplier name<input name="name" value="<?= e($values['name']) ?>" required maxlength="180"></label><label>Contact person<input name="contact_person" value="<?= e($values['contact_person']) ?>" maxlength="160"></label><div class="form-grid-2"><label>Phone<input name="phone" value="<?= e($values['phone']) ?>" maxlength="60"></label><label>Email<input type="email" name="email" value="<?= e($values['email']) ?>" maxlength="190"></label></div><label>Address<textarea name="address" rows="3" maxlength="2000"><?= e($values['address']) ?></textarea></label><label>Notes<textarea name="notes" rows="3" maxlength="2000"><?= e($values['notes']) ?></textarea></label><button class="button button-primary button-wide" type="submit">Save supplier <span>↗</span></button></form></section>
<section class="panel supplier-list"><div class="panel-heading"><div><span class="eyebrow">Supplier directory</span><h2><?= count($rows) ?> partners</h2></div></div><div class="supplier-card-list"><?php foreach ($rows as $supplier): ?><article class="supplier-card"><div class="supplier-monogram"><?= e(strtoupper(substr((string)$supplier['name'],0,1))) ?></div><div class="supplier-card-copy"><div class="supplier-card-heading"><div><h3><?= e($supplier['name']) ?></h3><span class="status-chip <?= (int)$supplier['is_active'] ? 'status-success' : 'status-muted' ?>"><?= (int)$supplier['is_active'] ? 'Active' : 'Inactive' ?></span></div><strong><?= (int)$supplier['purchase_count'] ?> POs</strong></div><p><?= e($supplier['contact_person'] ?? '') ?><?= !empty($supplier['contact_person']) && !empty($supplier['phone']) ? ' · ' : '' ?><?= e($supplier['phone'] ?? '') ?></p><div class="supplier-card-bottom"><span><?= e($supplier['email'] ?? '') ?></span><a class="text-link" href="<?= e(url('/admin/suppliers.php?edit=' . (int)$supplier['id'])) ?>">Edit <span>↗</span></a><?php if ((int)$supplier['is_active']): ?><form method="post" action="<?= e(url('/admin/suppliers.php')) ?>" data-confirm="Deactivate this supplier? Existing purchase records will remain."><?= csrf_field() ?><input type="hidden" name="action" value="deactivate_supplier"><input type="hidden" name="id" value="<?= (int)$supplier['id'] ?>"><button type="submit" class="link-danger">Deactivate</button></form><?php endif; ?></div></div></article><?php endforeach; ?></div></section></div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
