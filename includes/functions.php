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

function canonical_admin_role(mixed $role): ?string
{
    $role = strtolower(trim((string)$role));
    if ($role === 'owner') { return 'admin'; }
    return in_array($role, ['admin', 'staff'], true) ? $role : null;
}

function ensure_branch_setup(?PDO $pdo = null): int
{
    static $defaultBranchId = null;
    if (is_int($defaultBranchId) && $defaultBranchId > 0) { return $defaultBranchId; }
    $pdo ??= db();
    $startedHere = !$pdo->inTransaction();
    if ($startedHere) { $pdo->beginTransaction(); }
    try {
        $defaultStmt = $pdo->query("SELECT id FROM branches WHERE is_default=1 AND is_active=1 ORDER BY id LIMIT 1 FOR UPDATE");
        $defaultBranchId = (int)($defaultStmt->fetchColumn() ?: 0);
        if ($defaultBranchId < 1) {
            $branchName = trim(setting('store_name', 'NexaTech')) . ' Main Branch';
            $branchName = text_substr($branchName, 0, 140);
            $createBranch = $pdo->prepare("INSERT INTO branches (branch_code,name,is_active,is_default) VALUES ('MAIN',?,1,1) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id),is_active=1,is_default=1");
            $createBranch->execute([$branchName]);
            $defaultBranchId = (int)$pdo->lastInsertId();
        }
        $pdo->prepare('UPDATE branches SET is_default=CASE WHEN id=? THEN 1 ELSE 0 END')->execute([$defaultBranchId]);

        $marker = $pdo->prepare('SELECT setting_value FROM site_settings WHERE setting_key=? LIMIT 1 FOR UPDATE');
        $marker->execute(['branch_inventory_backfilled_v1']);
        if ((string)$marker->fetchColumn() !== '1') {
            $seedStock = $pdo->prepare('INSERT INTO branch_inventory (branch_id,product_id,stock_qty) SELECT ?,id,GREATEST(stock_qty,0) FROM products ON DUPLICATE KEY UPDATE stock_qty=VALUES(stock_qty)');
            $seedStock->execute([$defaultBranchId]);
            foreach (['product_serials','purchases','web_orders','sales','stock_movements','expenses','warranty_claims','customer_due_ledger','cash_ledger'] as $table) {
                $pdo->prepare("UPDATE $table SET branch_id=? WHERE branch_id IS NULL")->execute([$defaultBranchId]);
            }
            $pdo->prepare("UPDATE admins SET branch_id=? WHERE role='staff' AND branch_id IS NULL")->execute([$defaultBranchId]);
            $pdo->prepare("INSERT INTO site_settings (setting_key,setting_value,setting_group) VALUES (?,'1','system') ON DUPLICATE KEY UPDATE setting_value='1'")->execute(['branch_inventory_backfilled_v1']);
        }
        // Keep an owner-selected default account; Cash is only the fallback if none remains active.
        $cashStmt = $pdo->prepare("INSERT INTO cash_accounts (branch_id,account_name,account_type,is_default,is_active) VALUES (?,?,'cash',0,1) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id),is_active=1");
        $cashStmt->execute([$defaultBranchId, 'Cash']);
        $cashAccountStmt = $pdo->prepare("SELECT id FROM cash_accounts WHERE branch_id=? AND account_name='Cash' AND is_active=1 LIMIT 1 FOR UPDATE");
        $cashAccountStmt->execute([$defaultBranchId]);
        $cashAccountId = (int)$cashAccountStmt->fetchColumn();
        $selectedDefaultStmt = $pdo->prepare("SELECT id FROM cash_accounts WHERE branch_id=? AND is_active=1 AND is_default=1 AND account_name<>'Cash' ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $selectedDefaultStmt->execute([$defaultBranchId]);
        $defaultAccountId = (int)$selectedDefaultStmt->fetchColumn();
        if ($defaultAccountId < 1) { $defaultAccountId = $cashAccountId; }
        if ($defaultAccountId > 0) {
            $pdo->prepare('UPDATE cash_accounts SET is_default=CASE WHEN id=? THEN 1 ELSE 0 END WHERE branch_id=?')->execute([$defaultAccountId,$defaultBranchId]);
        }
        $cashMarker = $pdo->prepare('SELECT setting_value FROM site_settings WHERE setting_key=? LIMIT 1 FOR UPDATE');
        $cashMarker->execute(['cashbook_branch_backfilled_v1']);
        if ((string)$cashMarker->fetchColumn() !== '1') {
            $pdo->exec("INSERT INTO cash_accounts (branch_id,account_name,account_type,is_default,is_active)
                SELECT m.branch_id,m.method,CASE WHEN LOWER(m.method) LIKE '%cash%' OR LOWER(m.method) LIKE '%delivery%' THEN 'cash' WHEN LOWER(m.method) LIKE '%bkash%' OR LOWER(m.method) LIKE '%nagad%' OR LOWER(m.method) LIKE '%rocket%' OR LOWER(m.method) LIKE '%wallet%' THEN 'mobile_wallet' WHEN LOWER(m.method) LIKE '%card%' THEN 'card' WHEN LOWER(m.method) LIKE '%bank%' THEN 'bank' ELSE 'other' END,0,1
                FROM (SELECT branch_id,method FROM cash_ledger WHERE branch_id IS NOT NULL AND method<>'' UNION SELECT s.branch_id,sp.method FROM sale_payments sp JOIN sales s ON s.id=sp.sale_id WHERE s.branch_id IS NOT NULL AND sp.method<>'') m
                GROUP BY m.branch_id,m.method ON DUPLICATE KEY UPDATE is_active=1");
            $pdo->exec('UPDATE cash_ledger cl JOIN cash_accounts ca ON ca.branch_id=cl.branch_id AND ca.account_name=cl.method SET cl.account_id=ca.id WHERE cl.account_id IS NULL');
            $pdo->exec('UPDATE expenses e JOIN cash_accounts ca ON ca.branch_id=e.branch_id AND ca.is_default=1 SET e.cash_account_id=ca.id WHERE e.cash_account_id IS NULL');
            $pdo->exec("INSERT IGNORE INTO cash_ledger (branch_id,account_id,flow_type,source_type,source_id,amount,method,reference,note,created_by,created_at) SELECT e.branch_id,e.cash_account_id,'outflow','expense',e.id,e.amount,ca.account_name,NULL,CONCAT('Expense: ',e.title),e.created_by,CONCAT(e.expense_date,' 00:00:00') FROM expenses e JOIN cash_accounts ca ON ca.id=e.cash_account_id WHERE e.status='active' AND e.branch_id IS NOT NULL AND e.cash_account_id IS NOT NULL");
            $pdo->prepare("INSERT INTO site_settings (setting_key,setting_value,setting_group) VALUES (?,'1','system') ON DUPLICATE KEY UPDATE setting_value='1'")->execute(['cashbook_branch_backfilled_v1']);
        }
        $paymentLedgerMarker = $pdo->prepare('SELECT setting_value FROM site_settings WHERE setting_key=? LIMIT 1 FOR UPDATE');
        $paymentLedgerMarker->execute(['sale_payment_cash_backfilled_v1']);
        if ((string)$paymentLedgerMarker->fetchColumn() !== '1') {
            $pdo->exec("UPDATE sales s
                LEFT JOIN (SELECT sale_id,SUM(amount) AS paid FROM sale_payments GROUP BY sale_id) p ON p.sale_id=s.id
                SET s.paid_amount=COALESCE(p.paid,0),
                    s.due_amount=GREATEST(0,s.total-COALESCE(p.paid,0)),
                    s.payment_status=CASE
                        WHEN GREATEST(0,s.total-COALESCE(p.paid,0))<=0.009 THEN 'paid'
                        WHEN COALESCE(p.paid,0)>0 THEN 'partial'
                        ELSE 'unpaid'
                    END
                WHERE s.status='completed'");
            $pdo->exec("INSERT IGNORE INTO cash_ledger (branch_id,account_id,flow_type,source_type,source_id,amount,method,reference,note,created_by,created_at)
                SELECT s.branch_id,ca.id,'inflow','sale_payment',sp.id,sp.amount,sp.method,sp.reference,
                    CONCAT('Payment recorded for invoice ',s.invoice_number,'.'),s.created_by,sp.paid_at
                FROM sale_payments sp
                JOIN sales s ON s.id=sp.sale_id
                JOIN cash_accounts ca ON ca.branch_id=s.branch_id AND ca.account_name=sp.method AND ca.is_active=1
                WHERE s.branch_id IS NOT NULL AND s.status='completed'");
            $pdo->prepare("INSERT INTO site_settings (setting_key,setting_value,setting_group) VALUES (?,'1','system') ON DUPLICATE KEY UPDATE setting_value='1'")->execute(['sale_payment_cash_backfilled_v1']);
        }
        if ($startedHere) { $pdo->commit(); }
    } catch (Throwable $exception) {
        if ($startedHere && $pdo->inTransaction()) { $pdo->rollBack(); }
        throw $exception;
    }
    return $defaultBranchId;
}

function current_branch(?PDO $pdo = null): array
{
    $pdo ??= db();
    $defaultId = ensure_branch_setup($pdo);
    $admin = admin_user();
    $branchId = $defaultId;
    if ($admin && canonical_admin_role($admin['role'] ?? '') === 'staff') {
        $branchId = max(0, (int)($admin['branch_id'] ?? 0));
        $check = $pdo->prepare('SELECT id FROM branches WHERE id=? AND is_active=1 LIMIT 1');
        $check->execute([$branchId]);
        if (!$check->fetchColumn()) {
            $branchId = $defaultId;
            $pdo->prepare("UPDATE admins SET branch_id=? WHERE id=? AND role='staff'")->execute([$branchId,(int)$admin['id']]);
            $_SESSION['admin']['branch_id'] = $branchId;
        }
    } elseif ($admin) {
        $requested = $_GET['branch_id'] ?? null;
        if (is_scalar($requested) && preg_match('/^[1-9][0-9]*$/', (string)$requested)) {
            $check = $pdo->prepare('SELECT id FROM branches WHERE id=? AND is_active=1 LIMIT 1');
            $check->execute([(int)$requested]);
            if ($check->fetchColumn()) { $_SESSION['_selected_branch_id'] = (int)$requested; }
        }
        $branchId = max(0, (int)($_SESSION['_selected_branch_id'] ?? $defaultId));
    }
    $stmt = $pdo->prepare('SELECT * FROM branches WHERE id=? AND is_active=1 LIMIT 1');
    $stmt->execute([$branchId]);
    $branch = $stmt->fetch();
    if (!$branch) {
        $stmt->execute([$defaultId]);
        $branch = $stmt->fetch();
        $branchId = $defaultId;
    }
    return $branch ?: ['id'=>$defaultId,'branch_code'=>'MAIN','name'=>'Main Branch','address'=>'','is_default'=>1];
}

function ensure_cash_account(PDO $pdo, int $branchId, string $method, ?int $createdBy = null): int
{
    $name = trim($method);
    if ($name === '') { $name = 'Cash'; }
    $name = text_substr($name, 0, 100);
    $find = $pdo->prepare('SELECT id FROM cash_accounts WHERE branch_id=? AND account_name=? AND is_active=1 LIMIT 1');
    $find->execute([$branchId,$name]);
    $existing = (int)$find->fetchColumn();
    if ($existing > 0) { return $existing; }
    $lower = strtolower($name);
    $type = (str_contains($lower, 'cash') || str_contains($lower, 'delivery')) ? 'cash' : ((str_contains($lower, 'bkash') || str_contains($lower, 'nagad') || str_contains($lower, 'rocket') || str_contains($lower, 'wallet')) ? 'mobile_wallet' : (str_contains($lower, 'card') ? 'card' : (str_contains($lower, 'bank') ? 'bank' : 'other')));
    $default = (int)db_value('SELECT COUNT(*) FROM cash_accounts WHERE branch_id=? AND is_active=1 AND is_default=1',[$branchId]) === 0 ? 1 : 0;
    $insert = $pdo->prepare('INSERT INTO cash_accounts (branch_id,account_name,account_type,is_default,is_active,created_by) VALUES (?,?,?,?,1,?) ON DUPLICATE KEY UPDATE is_active=1');
    $insert->execute([$branchId,$name,$type,$default,$createdBy]);
    $find->execute([$branchId,$name]);
    return (int)$find->fetchColumn();
}

function cash_account_balance(PDO $pdo, int $branchId, int $accountId, ?string $asOf = null): float
{
    $cashDate = $asOf !== null ? ' AND created_at<=?' : '';
    $cash = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN flow_type='inflow' THEN amount ELSE -amount END),0) FROM cash_ledger WHERE branch_id=? AND account_id=?$cashDate");
    $cashArgs = [$branchId,$accountId];
    if ($asOf !== null) { $cashArgs[] = $asOf; }
    $cash->execute($cashArgs);
    $manualDate = $asOf !== null ? ' AND entry_date<=?' : '';
    $manual = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN flow_type='inflow' THEN amount ELSE -amount END),0) FROM cashbook_entries WHERE branch_id=? AND account_id=? AND status='posted'$manualDate");
    $manualArgs = [$branchId,$accountId];
    if ($asOf !== null) { $manualArgs[] = $asOf; }
    $manual->execute($manualArgs);
    $transferDate = $asOf !== null ? ' AND transfer_date<=?' : '';
    $transfer = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN source_account_id=? THEN -amount WHEN target_account_id=? THEN amount ELSE 0 END),0) FROM cash_transfers WHERE branch_id=? AND status='posted' AND (source_account_id=? OR target_account_id=?)$transferDate");
    $transferArgs = [$accountId,$accountId,$branchId,$accountId,$accountId];
    if ($asOf !== null) { $transferArgs[] = $asOf; }
    $transfer->execute($transferArgs);
    return round((float)$cash->fetchColumn()+(float)$manual->fetchColumn()+(float)$transfer->fetchColumn(),2);
}

function adjust_branch_stock(PDO $pdo, int $branchId, int $productId, int $delta): int
{
    $pdo->prepare('INSERT IGNORE INTO branch_inventory (branch_id,product_id,stock_qty) VALUES (?,?,0)')->execute([$branchId,$productId]);
    $lock = $pdo->prepare('SELECT stock_qty FROM branch_inventory WHERE branch_id=? AND product_id=? FOR UPDATE');
    $lock->execute([$branchId,$productId]);
    $current = (int)$lock->fetchColumn();
    $next = $current + $delta;
    if ($next < 0) { throw new RuntimeException('There is not enough stock at this branch for that movement.'); }
    $pdo->prepare('UPDATE branch_inventory SET stock_qty=? WHERE branch_id=? AND product_id=?')->execute([$next,$branchId,$productId]);
    $pdo->prepare('UPDATE products SET stock_qty=(SELECT COALESCE(SUM(bi.stock_qty),0) FROM branch_inventory bi WHERE bi.product_id=?) WHERE id=?')->execute([$productId,$productId]);
    return $next;
}

function current_branch_stock(PDO $pdo, int $branchId, int $productId, bool $lock = false): int
{
    $sql = 'SELECT stock_qty FROM branch_inventory WHERE branch_id=? AND product_id=?' . ($lock ? ' FOR UPDATE' : '');
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$branchId,$productId]);
    return (int)($stmt->fetchColumn() ?: 0);
}

function admin_user(): ?array
{
    $admin = $_SESSION['admin'] ?? null;
    if (!is_array($admin)) { return null; }
    $role = canonical_admin_role($admin['role'] ?? '');
    if ($role === null) { return null; }
    $admin['role'] = $role;
    return $admin;
}

function admin_is_owner(?array $admin = null): bool
{
    $admin ??= admin_user();
    return is_array($admin) && canonical_admin_role($admin['role'] ?? '') === 'admin';
}

function require_admin(): array
{
    $admin = admin_user();
    if (!$admin || empty($admin['id'])) {
        flash_add('warning', 'Sign in to access the retail workspace.');
        redirect('/auth/login.php');
    }

    // Refresh role and activation on every request so revoked staff access takes effect immediately.
    $stmt = db()->prepare('SELECT id, full_name, email, role, branch_id, is_active FROM admins WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$admin['id']]);
    $current = $stmt->fetch();
    $role = $current ? canonical_admin_role($current['role'] ?? '') : null;
    if (!$current || (int)$current['is_active'] !== 1 || $role === null) {
        unset($_SESSION['admin'], $_SESSION['_admin_checked_at']);
        flash_add('error', 'This administrator account is not active.');
        redirect('/auth/login.php');
    }
    if ((string)$current['role'] !== $role) {
        // Canonicalize legacy role labels such as the original seed's "owner" to "admin".
        db()->prepare('UPDATE admins SET role = ? WHERE id = ?')->execute([$role, (int)$current['id']]);
    }
    $defaultBranchId = ensure_branch_setup(db());
    if ($role === 'staff' && empty($current['branch_id'])) {
        $current['branch_id'] = $defaultBranchId;
        db()->prepare("UPDATE admins SET branch_id=? WHERE id=? AND role='staff'")->execute([$defaultBranchId,(int)$current['id']]);
    }
    $current['role'] = $role;
    $_SESSION['admin'] = $current;
    $_SESSION['_admin_checked_at'] = time();

    $scriptPath = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($role === 'staff' && preg_match('~(?:^|/)admin/[^/]+\.php$~i', $scriptPath)) {
        $staffPages = ['pos.php', 'sales.php', 'orders.php', 'warranty.php', 'invoice.php', 'branch_stock.php'];
        if (!in_array(basename($scriptPath), $staffPages, true)) {
            http_response_code(403);
            exit('This staff account is not permitted to access that page.');
        }
    }
    if (!headers_sent()) {
        header('Cache-Control: no-store, private, max-age=0');
        header('Pragma: no-cache');
    }
    return $current;
}

function require_owner(): array
{
    $admin = require_admin();
    if (!admin_is_owner($admin)) {
        http_response_code(403);
        exit('Administrator access only.');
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
    ?string $note = null,
    ?int $branchId = null
): void {
    $admin = admin_user();
    $stmt = $pdo->prepare('INSERT INTO stock_movements (product_id, branch_id, serial_id, movement_type, quantity, unit_cost, reference_type, reference_id, note, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$productId, $branchId, $serialId, $type, $quantity, $unitCost, $referenceType, $referenceId, $note, $admin ? (int)$admin['id'] : null]);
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
    if (function_exists('iconv')) {
        $transliterated = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($transliterated !== false) { $value = $transliterated; }
    }
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    return trim($value, '-') ?: 'item';
}

function text_substr(string $value, int $start, int $length): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($value, $start, $length, 'UTF-8');
    }
    if ($length <= 0) { return ''; }
    if ($start < 0) {
        if (preg_match_all('/./us', $value, $characters) !== false) {
            $start = max(0, count($characters[0]) + $start);
            return implode('', array_slice($characters[0], $start, $length));
        }
        return substr($value, $start, $length);
    }
    $pattern = '/^(?:.{' . $start . '})(.{0,' . $length . '})/us';
    if (preg_match($pattern, $value, $matches) === 1) {
        return $matches[1] ?? '';
    }
    // Invalid UTF-8 should not trigger a regular-expression warning; preserve the old byte fallback.
    return substr($value, $start, $length);
}

function amount_value(mixed $value): ?float
{
    $text = trim((string)$value);
    if ($text === '' || !preg_match('/^\d{1,11}(?:\.\d{1,2})?$/D', $text)) {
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
