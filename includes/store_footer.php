<?php
$footerLinks = sections('navigation');
?>
  </main>
  <footer class="site-footer">
    <div class="footer-main wrap">
      <div class="footer-brand">
        <a class="brand-lockup" href="<?= e(url('/index.php')) ?>"><img src="<?= e(media_url(setting('logo', 'assets/brand-mark.svg'))) ?>" width="36" height="36" alt=""><span class="brand-wordmark"><strong><?= e(setting('store_name', 'NexaTech')) ?></strong><small><?= e(setting('store_tagline', '')) ?></small></span></a>
        <p><?= e(setting('credits', '')) ?></p>
      </div>
      <div class="footer-column"><h3>Explore</h3><?php foreach ($footerLinks as $link): ?><a href="<?= e(url((string)($link['cta_url'] ?: '/products.php'))) ?>"><?= e($link['title']) ?></a><?php endforeach; ?></div>
      <div class="footer-column"><h3>Get in touch</h3><a href="tel:<?= e(preg_replace('/[^+0-9]/', '', setting('contact_phone'))) ?>"><?= e(setting('contact_phone')) ?></a><a href="mailto:<?= e(setting('contact_email')) ?>"><?= e(setting('contact_email')) ?></a><p><?= e(setting('address')) ?></p></div>
      <div class="footer-note"><span class="footer-orbit" aria-hidden="true">N</span><p><?= nl2br(e(setting('footer_note',''))) ?></p><a class="text-link" href="<?= e(url('/contact.php')) ?>">Visit the showroom <span aria-hidden="true">↗</span></a></div>
    </div>
    <div class="footer-bottom wrap"><span><?= e(setting('copyright_text', '')) ?></span><a href="<?= e(url('/auth/login.php')) ?>">Retail workspace</a><span><?= e(setting('city_label','')) ?><?= setting('country_label') !== '' ? ', ' . e(setting('country_label')) : '' ?> · <?= e(date('Y')) ?></span></div>
  </footer>
  <div class="toast-stack" data-toast-stack aria-live="polite"></div>
</body>
</html>
