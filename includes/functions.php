<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }
    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}

function media_url(?string $path): string
{
    $path = trim((string)$path);
    if ($path === '') {
        return url('/assets/brand-mark.svg');
    }
    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }
    return url('/' . ltrim($path, '/'));
}

function db_all(string $sql, array $params = []): array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function db_value(string $sql, array $params = []): mixed
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $sent = $_POST['_csrf'] ?? '';
    $known = $_SESSION['_csrf_token'] ?? '';
    if (!is_string($sent) || !is_string($known) || $known === '' || !hash_equals($known, $sent)) {
        http_response_code(419);
        exit('Your session token expired. Go back, refresh the page, and try again.');
    }
}

function flash_add(string $type, string $message): void
{
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
}

function flash_render(): void
{
    $items = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    foreach ($items as $item) {
        $type = in_array(($item['type'] ?? ''), ['success', 'error', 'warning', 'info'], true) ? $item['type'] : 'info';
        echo '<div class="flash flash-' . e($type) . '" role="status"><span>' . e($item['message'] ?? '') . '</span><button type="button" class="flash-close" aria-label="Dismiss">×</button></div>';
    }
}

function redirect(string $path): void
{
    header('Location: ' . url($path), true, 303);
    exit;
}

function normalize_taka_mojibake(string $value): string
{
    $taka = "\u{09F3}";
    // Recover the Taka glyph when legacy SQL imports decoded its UTF-8 bytes as Latin-1/Windows-1252.
    $brokenForms = [
        "\u{00C3}\u{00A0}\u{00C2}\u{00A7}\u{00C2}\u{00B3}",
        "\u{00E0}\u{00A7}\u{00B3}",
        "\u{00E0}\u{00A7}",
    ];
    return str_replace($brokenForms, $taka, $value);
}

function normalize_currency_symbol(string $symbol): string
{
    $symbol = trim(normalize_taka_mojibake($symbol));
    return $symbol !== '' ? $symbol : "\u{09F3}";
}

function setting(string $key, string $default = ''): string
{
    $all = $GLOBALS['_site_settings_cache'] ?? null;
    if (!is_array($all)) {
        $settingsRows = db_all('SELECT setting_key, setting_value FROM site_settings');
        $all = [];
        foreach ($settingsRows as $row) {
            $all[(string)$row['setting_key']] = (string)($row['setting_value'] ?? '');
        }
        $GLOBALS['_site_settings_cache'] = $all;
    }
    $value = array_key_exists($key, $all) ? (string)$all[$key] : $default;
    return $key === 'currency_symbol' ? normalize_currency_symbol($value) : normalize_taka_mojibake($value);
}

function save_setting(string $key, string $value, string $group): void
{
    $stmt = db()->prepare('INSERT INTO site_settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), setting_group = VALUES(setting_group)');
    $stmt->execute([$key, $value, $group]);
    $GLOBALS['_site_settings_cache'][$key] = $value;
}

function sections(string $key, bool $activeOnly = true): array
{
    $sql = 'SELECT * FROM site_sections WHERE section_key = ?';
    if ($activeOnly) {
        $sql .= ' AND is_active = 1';
    }
    $sql .= ' ORDER BY sort_order ASC, id ASC';
    $stmt = db()->prepare($sql);
    $stmt->execute([$key]);
    return $stmt->fetchAll();
}

function section_by_id(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM site_sections WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function money(float|int|string|null $amount): string
{
    return e(setting('currency_symbol', '৳')) . number_format((float)$amount, 2);
}

function admin_user(): ?array
{
    $admin = $_SESSION['admin'] ?? null;
    return is_array($admin) ? $admin : null;
}

function require_admin(): array
{
    $admin = admin_user();
    if (!$admin || empty($admin['id'])) {
        flash_add('warning', 'Sign in to access the retail workspace.');
        redirect('/auth/login.php');
    }

    $now = time();
    if (empty($_SESSION['_admin_checked_at']) || ($now - (int)$_SESSION['_admin_checked_at']) > 300) {
        $stmt = db()->prepare('SELECT id, full_name, email, role, is_active FROM admins WHERE id = ? LIMIT 1');
        $stmt->execute([(int)$admin['id']]);
        $current = $stmt->fetch();
        if (!$current || (int)$current['is_active'] !== 1) {
            unset($_SESSION['admin']);
            flash_add('error', 'This administrator account is not active.');
            redirect('/auth/login.php');
        }
        $_SESSION['admin'] = $current;
        $_SESSION['_admin_checked_at'] = $now;
        $admin = $current;
    }
    if (!headers_sent()) {
        header('Cache-Control: no-store, private, max-age=0');
        header('Pragma: no-cache');
    }
    return $admin;
}

function audit(string $action, ?string $entityType = null, ?int $entityId = null, ?string $description = null): void
{
    $admin = admin_user();
    $stmt = db()->prepare('INSERT INTO audit_logs (admin_id, action, entity_type, entity_id, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $admin ? (int)$admin['id'] : null,
        $action,
        $entityType,
        $entityId,
        $description,
        substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45),
        substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 255),
    ]);
}

function record_stock_movement(
    PDO $pdo,
    int $productId,
    float $quantity,
    string $type,
    float $unitCost = 0,
    ?string $referenceType = null,
    ?int $referenceId = null,
    ?int $serialId = null,
    ?string $note = null
): void {
    $admin = admin_user();
    $stmt = $pdo->prepare('INSERT INTO stock_movements (product_id, serial_id, movement_type, quantity, unit_cost, reference_type, reference_id, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$productId, $serialId, $type, $quantity, $unitCost, $referenceType, $referenceId, $note, $admin ? (int)$admin['id'] : null]);
}

function stock_state(array $product): array
{
    $qty = (int)($product['stock_qty'] ?? 0);
    $limit = array_key_exists('low_stock_limit', $product) && $product['low_stock_limit'] !== null
        ? (int)$product['low_stock_limit']
        : (int)setting('low_stock_limit', '5');
    if ($qty <= 0) {
        return ['label' => 'Out of Stock', 'class' => 'stock-out'];
    }
    if ($limit > 0 && $qty <= $limit) {
        return ['label' => 'Limited Stock', 'class' => 'stock-low'];
    }
    return ['label' => 'In Stock', 'class' => 'stock-in'];
}

function payment_options(): array
{
    $items = sections('payment_methods');
    return array_map(static fn($row) => (string)$row['title'], $items);
}

function checkout_options(): array
{
    $items = sections('checkout_methods');
    return array_map(static fn($row) => (string)$row['title'], $items);
}

function parse_serial_list(mixed $input): array
{
    if (is_array($input)) {
        $parts = $input;
    } else {
        $parts = preg_split('/[\r\n,;]+/', (string)$input) ?: [];
    }
    $items = [];
    foreach ($parts as $value) {
        $value = trim((string)$value);
        if ($value !== '') {
            $items[] = $value;
        }
    }
    return array_values(array_unique($items));
}

function upload_image(array $file, string $prefix = 'image'): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !isset($file['tmp_name']) || !is_uploaded_file((string)$file['tmp_name'])) {
        throw new RuntimeException('The image upload could not be verified. Please choose the file again.');
    }
    $size = (int)($file['size'] ?? 0);
    if ($size < 1 || $size > 8 * 1024 * 1024) {
        throw new RuntimeException('Images must be smaller than 8 MB.');
    }
    $extension = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowed = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    if (!isset($allowed[$extension])) {
        throw new RuntimeException('Use a JPG, PNG, or WebP image.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, (string)$file['tmp_name']);
    if ($mime !== $allowed[$extension]) {
        throw new RuntimeException('The file extension does not match the detected image type.');
    }
    $directory = APP_ROOT . '/assets/uploads';
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('The image upload directory could not be created.');
    }
    $safePrefix = preg_replace('/[^a-z0-9-]/i', '-', $prefix) ?: 'image';
    $filename = strtolower($safePrefix) . '-' . bin2hex(random_bytes(16)) . '.' . $extension;
    if (!move_uploaded_file((string)$file['tmp_name'], $directory . '/' . $filename)) {
        throw new RuntimeException('The image could not be saved. Check the upload folder permissions.');
    }
    return 'assets/uploads/' . $filename;
}

function slugify(string $value): string
{
    $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    return trim($value, '-') ?: 'item';
}

function text_substr(string $value, int $start, int $length): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($value, $start, $length, 'UTF-8');
    }
    return substr($value, $start, $length);
}

function amount_value(mixed $value): ?float
{
    $text = trim((string)$value);
    if ($text === '' || !preg_match('/^\\d{1,11}(?:\\.\\d{1,2})?$/D', $text)) {
        return null;
    }
    return round((float)$text, 2);
}

function valid_date(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date instanceof DateTime && $date->format('Y-m-d') === $value;
}

function product_image(array $product): string
{
    return media_url((string)($product['image_url'] ?? ''));
}

function json_for_html(mixed $value): string
{
    return json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}
