<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$section = sections('contact')[0] ?? null;
$page_title = (string)($section['title'] ?? setting('store_name',''));
$error = '';
$values = ['name' => '', 'email' => '', 'phone' => '', 'subject' => '', 'message' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $honeypotInput = $_POST['company_website'] ?? '';
    $honeypot = is_string($honeypotInput) ? trim($honeypotInput) : 'filled';
    if ($honeypot !== '') {
        // Discard likely bot submissions without revealing that the trap was triggered.
        flash_add('success', 'Thank you for your note. Our team will be in touch shortly.');
        redirect('/contact.php');
    }
    foreach ($values as $key => $_) { $values[$key] = trim((string)($_POST[$key] ?? '')); }
    if ($values['name'] === '' || strlen($values['name']) > 180 || !filter_var($values['email'], FILTER_VALIDATE_EMAIL) || strlen($values['email']) > 190 || strlen($values['phone']) > 60 || $values['subject'] === '' || strlen($values['subject']) > 220 || $values['message'] === '' || strlen($values['message']) > 5000) {
        $error = 'Please check the required fields and try again.';
    } else {
        $ipAddress = substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
        $rate = db()->prepare('SELECT COUNT(*) FROM contact_messages WHERE ip_address = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
        $rate->execute([$ipAddress]);
        if ((int)$rate->fetchColumn() >= 5) {
            $error = 'Several messages were sent recently. Please wait a little before trying again.';
        } else {
            $stmt = db()->prepare('INSERT INTO contact_messages (name, email, phone, subject, message, ip_address) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$values['name'], $values['email'], $values['phone'] ?: null, $values['subject'], $values['message'], $ipAddress]);
            flash_add('success', 'Thank you for your note. Our team will be in touch shortly.');
            redirect('/contact.php');
        }
    }
}
$mapUrl = setting('google_maps_embed');
if (!preg_match('~^https://(www\.)?google\.com/maps(?:/|\?|$)|^https://maps\.google\.com/~i', $mapUrl)) { $mapUrl = ''; }
require __DIR__ . '/includes/store_header.php';
?>
<section class="contact-hero wrap"><div class="contact-heading"><span class="eyebrow"><?= e($section['eyebrow'] ?? '') ?></span><h1><?= e($section['title'] ?? 'Get in touch') ?></h1><p><?= e($section['body'] ?? '') ?></p></div><div class="contact-mark"><span><?= e(setting('store_name', 'NexaTech')) ?></span><i>↗</i></div></section>
<section class="contact-layout wrap"><div class="contact-details"><div class="contact-detail"><span class="eyebrow">Talk with us</span><a href="tel:<?= e(preg_replace('/[^+0-9]/', '', setting('contact_phone'))) ?>"><?= e(setting('contact_phone')) ?></a><a href="tel:<?= e(preg_replace('/[^+0-9]/', '', setting('contact_phone_secondary'))) ?>"><?= e(setting('contact_phone_secondary')) ?></a></div><div class="contact-detail"><span class="eyebrow">Write to us</span><a href="mailto:<?= e(setting('contact_email')) ?>"><?= e(setting('contact_email')) ?></a></div><div class="contact-detail"><span class="eyebrow">Find the showroom</span><p><?= e(setting('address')) ?></p></div><?php if ($mapUrl !== ''): ?><div class="map-frame"><iframe src="<?= e($mapUrl) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Map showing the NexaTech showroom"></iframe></div><?php endif; ?></div>
  <div class="contact-form-card"><span class="eyebrow">A note to our team</span><h2>How can we help?</h2><p>Product advice, service support, or anything else on your mind.</p><?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
    <form method="post" action="<?= e(url('/contact.php')) ?>" class="contact-form"><?= csrf_field() ?><div class="contact-honeypot" aria-hidden="true"><label for="contact-company-website">Company website</label><input id="contact-company-website" name="company_website" type="text" tabindex="-1" autocomplete="off"></div><div class="form-row"><label>Your name<input name="name" value="<?= e($values['name']) ?>" required maxlength="180" autocomplete="name"></label><label>Email address<input type="email" name="email" value="<?= e($values['email']) ?>" required maxlength="190" autocomplete="email"></label></div><div class="form-row"><label>Phone <span class="muted">Optional</span><input name="phone" value="<?= e($values['phone']) ?>" maxlength="60" autocomplete="tel"></label><label>Subject<input name="subject" value="<?= e($values['subject']) ?>" required maxlength="220"></label></div><label>Your message<textarea name="message" rows="5" required maxlength="5000"><?= e($values['message']) ?></textarea></label><button class="button button-primary" type="submit">Send your note <span>↗</span></button></form>
  </div></section>
<?php require __DIR__ . '/includes/store_footer.php'; ?>
