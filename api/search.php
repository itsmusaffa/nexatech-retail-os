<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

$posMode = ($_GET['pos'] ?? '') === '1';
if ($posMode) {
    require_admin();
}
$query = trim((string)($_GET['q'] ?? ''));
if ($query === '') {
    echo json_encode(['items' => []], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    exit;
}
$query = text_substr($query, 0, 80);
$like = '%' . $query . '%';
if ($posMode) {
    $stmt = db()->prepare("SELECT p.id, p.name, p.slug, p.sku, p.price, p.sale_price, p.stock_qty, p.track_serial, p.image_url, b.name AS brand_name FROM products p LEFT JOIN brands b ON b.id = p.brand_id WHERE p.status = ? AND p.stock_qty > 0 AND (p.name LIKE ? OR p.sku LIKE ? OR b.name LIKE ? OR EXISTS (SELECT 1 FROM product_serials ps WHERE ps.product_id=p.id AND ps.status='available' AND ps.serial_number LIKE ?)) ORDER BY p.is_featured DESC, p.name ASC LIMIT 12");
    $stmt->execute(['active', $like, $like, $like, $like]);
} else {
    $stmt = db()->prepare('SELECT p.id, p.name, p.slug, p.sku, p.price, p.sale_price, p.stock_qty, p.track_serial, p.image_url, b.name AS brand_name FROM products p LEFT JOIN brands b ON b.id = p.brand_id WHERE p.status = ? AND (p.name LIKE ? OR p.sku LIKE ? OR b.name LIKE ?) ORDER BY p.is_featured DESC, p.name ASC LIMIT 12');
    $stmt->execute(['active', $like, $like, $like]);
}
$items = $stmt->fetchAll();
if ($posMode) {
    $serialStmt = db()->prepare('SELECT serial_number FROM product_serials WHERE product_id = ? AND status = ? ORDER BY id ASC LIMIT 30');
    foreach ($items as &$item) {
        $serialStmt->execute([(int)$item['id'], 'available']);
        $item['serials'] = array_column($serialStmt->fetchAll(), 'serial_number');
    }
    unset($item);
}
echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
