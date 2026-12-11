<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

if (admin_user()) {
    redirect(admin_is_owner() ? '/admin/dashboard.php' : '/admin/pos.php');
}
$error = '';
$emailValue = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $emailValue = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
    $emailHash = hash('sha256', $emailValue);
    $pdo = db();

    $limit = $pdo->prepare('SELECT COUNT(*) AS attempts, MIN(attempted_at) AS oldest FROM login_attempts WHERE ip_address = ? AND success = 0 AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
    $limit->execute([$ip]);
    $attemptWindow = $limit->fetch();
    if ((int)($attemptWindow['attempts'] ?? 0) >= 5) {
        $seconds = max(1, 900 - (time() - strtotime((string)$attemptWindow['oldest'])));
        $error = 'Too many unsuccessful sign-in attempts. Try again in about ' . (int)ceil($seconds / 60) . ' minute(s).';
    } else {
        $stmt = $pdo->prepare('SELECT id, full_name, email, password_hash, role, is_active, failed_attempts, locked_until FROM admins WHERE email = ? LIMIT 1');
        $stmt->execute([$emailValue]);
        $account = $stmt->fetch();
        $locked = $account && !empty($account['locked_until']) && strtotime((string)$account['locked_until']) > time();
        $valid = $account && !$locked && (int)$account['is_active'] === 1 && canonical_admin_role($account['role'] ?? '') !== null && password_verify($password, (string)$account['password_hash']);

        if ($valid) {
            session_regenerate_id(true);
            $pdo->prepare('UPDATE admins SET failed_attempts = 0, locked_until = NULL, last_login = NOW() WHERE id = ?')->execute([(int)$account['id']]);
            $pdo->prepare('INSERT INTO login_attempts (email_hash, ip_address, success) VALUES (?, ?, 1)')->execute([$emailHash, $ip]);
            $_SESSION['admin'] = [
                'id' => (int)$account['id'],
                'full_name' => (string)$account['full_name'],
                'email' => (string)$account['email'],
                'role' => (string)canonical_admin_role($account['role']),
            ];
            $_SESSION['_admin_checked_at'] = time();
            audit('admin_login', 'admin', (int)$account['id'], 'Administrator signed in.');
            flash_add('success', 'Welcome back, ' . (string)$account['full_name'] . '.');
            redirect(admin_is_owner($_SESSION['admin']) ? '/admin/dashboard.php' : '/admin/pos.php');
        }

        if ($account && !$locked) {
            $previous = strtotime((string)($account['locked_until'] ?? ''));
            $count = $previous !== false && $previous <= time() ? 1 : (int)$account['failed_attempts'] + 1;
            $pdo->prepare('UPDATE admins SET failed_attempts = ?, locked_until = CASE WHEN ? >= 5 THEN DATE_ADD(NOW(), INTERVAL 15 MINUTE) ELSE NULL END WHERE id = ?')
                ->execute([$count, $count, (int)$account['id']]);
        }
        $pdo->prepare('INSERT INTO login_attempts (email_hash, ip_address, success) VALUES (?, ?, 0)')->execute([$emailHash, $ip]);
        audit('admin_login_failed', 'admin', $account ? (int)$account['id'] : null, 'Unsuccessful administrator sign-in attempt.');
        $error = 'The email or password is not correct, or this account is temporarily unavailable.';
    }
}
$accent = setting('accent_color', '#B58A52');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) { $accent = '#B58A52'; }
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Workspace sign in · <?= e(setting('store_name', 'NexaTech')) ?></title><link rel="icon" href="<?= e(media_url(setting('favicon', 'assets/favicon.svg'))) ?>"><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"><link rel="stylesheet" href="<?= e(url('/assets/css/app.css')) ?>"><script src="<?= e(url('/assets/js/app.js')) ?>" defer></script></head>
<body class="login-page" style="--accent:<?= e($accent) ?>">
  <div class="login-art"><div class="login-art-copy"><a class="brand-lockup light-brand" href="<?= e(url('/index.php')) ?>"><img src="<?= e(media_url(setting('logo', 'assets/brand-mark.svg'))) ?>" alt="" width="40" height="40"><span class="brand-wordmark"><strong><?= e(setting('store_name', 'NexaTech')) ?></strong><small><?= e(setting('store_tagline', '')) ?></small></span></a><span class="login-art-kicker">Retail, with intention</span><h1>Clarity for<br>every corner<br>of the business.</h1><p>One calm, connected workspace for products, people, and the numbers that matter.</p><span class="login-art-index">01 — 04 <i></i></span></div><img class="login-art-image" src="https://images.unsplash.com/photo-1497366754035-f200968a6e72?auto=format&fit=crop&w=1800&q=90" alt="A considered, light-filled retail workspace"></div>
  <main class="login-panel"><a class="back-store" href="<?= e(url('/index.php')) ?>">← Back to the store</a><div class="login-form-wrap"><div class="login-emblem"><img src="<?= e(media_url(setting('logo', 'assets/brand-mark.svg'))) ?>" width="42" height="42" alt=""></div><p class="eyebrow">Secure workspace access</p><h2>Welcome back.</h2><p class="login-subtitle">Sign in to your <?= e(setting('store_name', 'NexaTech')) ?> retail workspace.</p>
    <?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
    <?php flash_render(); ?>
    <form method="post" action="<?= e(url('/auth/login.php')) ?>" class="login-form" autocomplete="on">
      <?= csrf_field() ?>
      <label>Email address<input type="email" name="email" value="<?= e($emailValue) ?>" required autocomplete="username" maxlength="190"></label>
      <label>Password<span class="password-input"><input type="password" name="password" required autocomplete="current-password" maxlength="120"><button type="button" data-password-toggle>Show</button></span></label>
      <button type="submit" class="button button-primary button-wide">Sign in securely <span aria-hidden="true">↗</span></button>
    </form>
    <p class="demo-note">For security, administrator credentials are not autofilled here. Change the seeded demo password before making this workspace public.</p>
  </div><div class="login-bottom"><span>Protected session · Secure cookie</span><span><?= e(date('Y')) ?> · <?= e(setting('store_name', 'NexaTech')) ?></span></div></main>
</body></html>
