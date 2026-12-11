<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();
$admin_page_title = 'Theme & content customizer';
$pdo = db();
$error = '';
$sectionKeys = ['hero_slides','promotions','navigation','about','contact','home_intro','home_categories','home_featured','store_promises','collection_intro','about_note','offers_intro','about_featured','product_promises','footer_links','payment_methods','expense_categories','checkout_methods'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'save_settings') {
            $values = [
                'store_name'=>trim((string)($_POST['store_name'] ?? '')),
                'store_tagline'=>trim((string)($_POST['store_tagline'] ?? '')),
                'accent_color'=>trim((string)($_POST['accent_color'] ?? '')),
                'contact_phone'=>trim((string)($_POST['contact_phone'] ?? '')),
                'contact_phone_secondary'=>trim((string)($_POST['contact_phone_secondary'] ?? '')),
                'contact_email'=>strtolower(trim((string)($_POST['contact_email'] ?? ''))),
                'address'=>trim((string)($_POST['address'] ?? '')),
                'city_label'=>trim((string)($_POST['city_label'] ?? '')),
                'country_label'=>trim((string)($_POST['country_label'] ?? '')),
                'footer_note'=>trim((string)($_POST['footer_note'] ?? '')),
                'google_maps_embed'=>trim((string)($_POST['google_maps_embed'] ?? '')),
                'currency_symbol'=>trim((string)($_POST['currency_symbol'] ?? '')),
                'vat_rate'=>trim((string)($_POST['vat_rate'] ?? '')),
                'low_stock_limit'=>trim((string)($_POST['low_stock_limit'] ?? '')),
                'announcement_text'=>trim((string)($_POST['announcement_text'] ?? '')),
                'copyright_text'=>trim((string)($_POST['copyright_text'] ?? '')),
                'credits'=>trim((string)($_POST['credits'] ?? '')),
            ];
            $vat = amount_value($values['vat_rate']);
            if ($values['store_name'] === '' || strlen($values['store_name']) > 120 || strlen($values['store_tagline']) > 220 || !preg_match('/^#[0-9a-fA-F]{6}$/',$values['accent_color']) || strlen($values['contact_phone']) > 60 || strlen($values['contact_phone_secondary']) > 60 || !filter_var($values['contact_email'],FILTER_VALIDATE_EMAIL) || strlen($values['address']) > 600 || strlen($values['city_label']) > 80 || strlen($values['country_label']) > 80 || strlen($values['footer_note']) > 300 || strlen($values['currency_symbol']) > 12 || $vat === null || $vat > 100 || !ctype_digit($values['low_stock_limit']) || (int)$values['low_stock_limit'] > 100000 || strlen($values['announcement_text']) > 300 || strlen($values['copyright_text']) > 300 || strlen($values['credits']) > 300) {
                throw new RuntimeException('Review the store name, accent color, contact email, VAT, and stock threshold.');
            }
            if ($values['google_maps_embed'] !== '' && !preg_match('~^https://(www\.)?google\.com/maps(?:/|\?|$)|^https://maps\.google\.com/~i',$values['google_maps_embed'])) { throw new RuntimeException('Use a secure Google Maps embed URL, not an iframe snippet.'); }
            $logo = upload_image($_FILES['logo'] ?? ['error'=>UPLOAD_ERR_NO_FILE],'logo');
            $favicon = upload_image($_FILES['favicon'] ?? ['error'=>UPLOAD_ERR_NO_FILE],'favicon');
            if ($logo !== null) { $values['logo'] = $logo; }
            if ($favicon !== null) { $values['favicon'] = $favicon; }
            $groups = ['store_name'=>'brand','store_tagline'=>'brand','accent_color'=>'brand','contact_phone'=>'contact','contact_phone_secondary'=>'contact','contact_email'=>'contact','address'=>'contact','city_label'=>'contact','country_label'=>'contact','google_maps_embed'=>'contact','currency_symbol'=>'commerce','vat_rate'=>'commerce','low_stock_limit'=>'commerce','announcement_text'=>'storefront','copyright_text'=>'footer','credits'=>'footer','footer_note'=>'footer'];
            $pdo->beginTransaction();
            foreach ($values as $key=>$value) { if (isset($groups[$key])) { save_setting($key,(string)$value,$groups[$key]); } }
            if (isset($values['logo'])) { save_setting('logo',$values['logo'],'brand'); }
            if (isset($values['favicon'])) { save_setting('favicon',$values['favicon'],'brand'); }
            audit('settings_updated','site_settings',null,'Brand, contact, and commerce settings updated.');
            $pdo->commit();
            flash_add('success','Store settings and theme saved.');
            redirect('/admin/settings.php');
        } elseif ($action === 'change_password') {
            $currentPassword = (string)($_POST['current_password'] ?? '');
            $newPassword = (string)($_POST['new_password'] ?? '');
            $confirmPassword = (string)($_POST['confirm_password'] ?? '');
            $admin = admin_user();
            $check = $pdo->prepare('SELECT password_hash FROM admins WHERE id=? AND is_active=1 LIMIT 1');
            $check->execute([(int)$admin['id']]);
            $hash = (string)$check->fetchColumn();
            if (!password_verify($currentPassword, $hash) || strlen($newPassword) < 12 || strlen($newPassword) > 72 || !hash_equals($newPassword, $confirmPassword)) {
                throw new RuntimeException('Verify your current password and enter matching new passwords of 12–72 characters.');
            }
            $newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost'=>12]);
            if (!is_string($newHash)) { throw new RuntimeException('A secure password hash could not be created.'); }
            $pdo->prepare('UPDATE admins SET password_hash=?,failed_attempts=0,locked_until=NULL WHERE id=?')->execute([$newHash,(int)$admin['id']]);
            session_regenerate_id(true);
            audit('password_changed','admin',(int)$admin['id'],'Administrator password changed.');
            flash_add('success','Administrator password changed successfully.');
            redirect('/admin/settings.php');
        } elseif ($action === 'save_section') {
            $id = max(0,(int)($_POST['id'] ?? 0));
            $sectionKey = trim((string)($_POST['section_key'] ?? ''));
            $title = trim((string)($_POST['title'] ?? ''));
            $eyebrow = trim((string)($_POST['eyebrow'] ?? ''));
            $body = trim((string)($_POST['body'] ?? ''));
            $ctaLabel = trim((string)($_POST['cta_label'] ?? ''));
            $ctaUrl = trim((string)($_POST['cta_url'] ?? ''));
            $sortOrder = max(0,min(10000,(int)($_POST['sort_order'] ?? 0)));
            $active = isset($_POST['is_active']) ? 1 : 0;
            if (!in_array($sectionKey,$sectionKeys,true) || strlen($title)>220 || strlen($eyebrow)>180 || strlen($body)>12000 || strlen($ctaLabel)>120 || strlen($ctaUrl)>500 || ($title==='' && !in_array($sectionKey,['payment_methods','expense_categories','checkout_methods'],true))) { throw new RuntimeException('Review the content type, title, and text lengths.'); }
            if ($ctaUrl !== '' && !str_starts_with($ctaUrl,'/') && !preg_match('~^https://~i',$ctaUrl)) { throw new RuntimeException('Links must be a site path beginning with / or a secure https URL.'); }
            $existing = null;
            if ($id>0) { $stmt=$pdo->prepare('SELECT * FROM site_sections WHERE id=?'); $stmt->execute([$id]); $existing=$stmt->fetch(); if (!$existing) { throw new RuntimeException('The content record no longer exists.'); } $sectionKey=(string)$existing['section_key']; }
            $image = upload_image($_FILES['image'] ?? ['error'=>UPLOAD_ERR_NO_FILE],'section');
            if ($image === null) { $image = (string)($existing['image_url'] ?? ''); }
            if ($id>0) {
                $stmt=$pdo->prepare('UPDATE site_sections SET title=?,eyebrow=?,body=?,image_url=?,cta_label=?,cta_url=?,sort_order=?,is_active=? WHERE id=?');
                $stmt->execute([$title,$eyebrow ?: null,$body ?: null,$image ?: null,$ctaLabel ?: null,$ctaUrl ?: null,$sortOrder,$active,$id]);
                audit('content_updated','site_section',$id,'Storefront content updated: ' . $title . '.');
                flash_add('success','Storefront content updated.');
            } else {
                $stmt=$pdo->prepare('INSERT INTO site_sections (section_key,title,eyebrow,body,image_url,cta_label,cta_url,sort_order,is_active) VALUES (?,?,?,?,?,?,?,?,?)');
                $stmt->execute([$sectionKey,$title,$eyebrow ?: null,$body ?: null,$image ?: null,$ctaLabel ?: null,$ctaUrl ?: null,$sortOrder,$active]);
                $newId=(int)$pdo->lastInsertId();
                audit('content_created','site_section',$newId,'Storefront content created: ' . $title . '.');
                flash_add('success','Storefront content added.');
            }
            redirect('/admin/settings.php#site-content');
        } elseif ($action === 'deactivate_section') {
            $id=max(0,(int)($_POST['id'] ?? 0));
            $stmt=$pdo->prepare('SELECT section_key,title FROM site_sections WHERE id=?'); $stmt->execute([$id]); $section=$stmt->fetch();
            if ($section) {
                $pdo->prepare('UPDATE site_sections SET is_active=0 WHERE id=?')->execute([$id]);
                audit('deletion','site_section',$id,'Storefront content deactivated: ' . $section['title'] . '.');
                flash_add('success','Content section deactivated.');
            }
            redirect('/admin/settings.php#site-content');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'The settings change could not be saved. Please check the image and field values.';
    }
}
$allSections=db_all('SELECT * FROM site_sections ORDER BY section_key,sort_order,id');
$settingsKeys=['store_name','store_tagline','logo','favicon','accent_color','contact_phone','contact_phone_secondary','contact_email','address','city_label','country_label','google_maps_embed','currency_symbol','vat_rate','low_stock_limit','announcement_text','copyright_text','credits','footer_note'];
$mediaPreview=static fn($path)=>media_url((string)$path);
require __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-page-heading"><div><span class="eyebrow">Storefront CMS &amp; brand controls</span><h1>Your store, your point of view.</h1><p>Update the brand, commerce rules, imagery, and every editable storefront section.</p></div><a class="button button-outline" target="_blank" rel="noopener" href="<?= e(url('/index.php')) ?>">Preview storefront ↗</a></div>
<?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div><?php endif; ?>
<section class="customizer-preview panel"><div class="customizer-preview-brand"><img src="<?= e($mediaPreview(setting('logo','assets/brand-mark.svg'))) ?>" alt="Current store logo" data-live-image><div><span class="eyebrow">Live brand preview</span><h2><?= e(setting('store_name','NexaTech')) ?></h2><p><?= e(setting('store_tagline','')) ?></p></div></div><div class="customizer-color-swatch" style="--swatch:<?= e(preg_match('/^#[0-9a-fA-F]{6}$/',setting('accent_color','#B58A52'))?setting('accent_color','#B58A52'):'#B58A52') ?>"><span>Primary accent</span><strong><?= e(setting('accent_color','#B58A52')) ?></strong></div><div class="customizer-preview-actions"><a class="button button-primary button-sm" href="<?= e(url('/products.php')) ?>" target="_blank" rel="noopener">View collection ↗</a><span>Customer-facing content is pulled from your database.</span></div></section>
<section class="panel settings-panel"><div class="panel-heading"><div><span class="eyebrow">Core store profile</span><h2>Brand, contact &amp; commerce</h2></div><span class="panel-icon">⚙</span></div><form method="post" enctype="multipart/form-data" action="<?= e(url('/admin/settings.php')) ?>" class="admin-form settings-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_settings"><div class="settings-section-label">Identity &amp; appearance</div><div class="form-grid-2"><label>Store name<input name="store_name" value="<?= e(setting('store_name')) ?>" required maxlength="120"></label><label>Tagline<input name="store_tagline" value="<?= e(setting('store_tagline')) ?>" maxlength="220"></label></div><div class="form-grid-3"><label>Primary accent<input type="color" name="accent_color" value="<?= e(setting('accent_color','#B58A52')) ?>" required></label><label>Logo image <span class="muted">JPG, PNG, WebP · max 8 MB</span><input type="file" name="logo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-image-preview></label><label>Favicon image<input type="file" name="favicon" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-image-preview></label></div><div class="settings-section-label">Store contact &amp; location</div><div class="form-grid-2"><label>Primary phone<input name="contact_phone" value="<?= e(setting('contact_phone')) ?>" maxlength="60" required></label><label>Secondary phone<input name="contact_phone_secondary" value="<?= e(setting('contact_phone_secondary')) ?>" maxlength="60"></label></div><div class="form-grid-2"><label>Contact email<input type="email" name="contact_email" value="<?= e(setting('contact_email')) ?>" maxlength="190" required></label><label>Physical address<input name="address" value="<?= e(setting('address')) ?>" maxlength="600" required></label></div><div class="form-grid-2"><label>City / location label<input name="city_label" value="<?= e(setting('city_label','')) ?>" maxlength="80"></label><label>Country label<input name="country_label" value="<?= e(setting('country_label','')) ?>" maxlength="80"></label></div><label>Google Maps embed URL <span class="muted">Secure URL only</span><input type="url" name="google_maps_embed" value="<?= e(setting('google_maps_embed')) ?>" maxlength="1000"></label><div class="settings-section-label">Commerce &amp; footer</div><div class="form-grid-3"><label>Currency symbol<input name="currency_symbol" value="<?= e(setting('currency_symbol','৳')) ?>" maxlength="12" required></label><label>VAT / tax rate %<input type="number" name="vat_rate" min="0" max="100" step="0.01" value="<?= e(setting('vat_rate','0')) ?>" required></label><label>Low-stock alert threshold<input type="number" name="low_stock_limit" min="0" max="100000" step="1" value="<?= e(setting('low_stock_limit','5')) ?>" required></label></div><label>Store announcement<input name="announcement_text" value="<?= e(setting('announcement_text')) ?>" maxlength="300"></label><div class="form-grid-2"><label>Footer copyright<input name="copyright_text" value="<?= e(setting('copyright_text')) ?>" maxlength="300"></label><label>Footer credit / sign-off<input name="credits" value="<?= e(setting('credits')) ?>" maxlength="300"></label></div><label>Footer statement<input name="footer_note" value="<?= e(setting('footer_note','')) ?>" maxlength="300"></label><button class="button button-primary" type="submit">Save store settings <span>↗</span></button></form></section>
<section class="panel password-panel"><div class="panel-heading"><div><span class="eyebrow">Administrator security</span><h2>Change sign-in password</h2></div></div><form method="post" action="<?= e(url('/admin/settings.php')) ?>" class="admin-form password-change-form"><?= csrf_field() ?><input type="hidden" name="action" value="change_password"><div class="form-grid-3"><label>Current password<input type="password" name="current_password" required autocomplete="current-password" maxlength="72"></label><label>New password <span class="muted">12–72 characters</span><input type="password" name="new_password" required autocomplete="new-password" minlength="12" maxlength="72"></label><label>Repeat new password<input type="password" name="confirm_password" required autocomplete="new-password" minlength="12" maxlength="72"></label></div><button class="button button-outline" type="submit">Update password</button></form></section>
<section class="panel content-manager" id="site-content"><div class="panel-heading"><div><span class="eyebrow">100% dynamic content</span><h2>Storefront sections</h2><p>Hero slides, offers, navigation, page copy, and payment / expense options are stored in MySQL.</p></div></div><div class="section-add-card"><form method="post" enctype="multipart/form-data" action="<?= e(url('/admin/settings.php#site-content')) ?>" class="admin-form section-add-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_section"><input type="hidden" name="id" value="0"><div class="form-grid-3"><label>Content type<select name="section_key" required><?php foreach ($sectionKeys as $key): ?><option value="<?= e($key) ?>"><?= e(ucwords(str_replace('_',' ',$key))) ?></option><?php endforeach; ?></select></label><label>Title / label<input name="title" maxlength="220" required></label><label>Eyebrow<input name="eyebrow" maxlength="180"></label></div><label>Body<textarea name="body" rows="3" maxlength="12000"></textarea></label><div class="form-grid-3"><label>CTA label<input name="cta_label" maxlength="120"></label><label>CTA URL<input name="cta_url" maxlength="500" placeholder="/products.php"></label><label>Display order<input type="number" name="sort_order" min="0" max="10000" value="1"></label></div><label>Section image<input type="file" name="image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-image-preview></label><label class="check-row"><input type="checkbox" name="is_active" value="1" checked><span><strong>Publish now</strong><small>Visible content is served immediately by the storefront.</small></span></label><button class="button button-outline" type="submit">Add a content section <span>＋</span></button></form></div>
<div class="content-section-list"><?php foreach ($allSections as $section): ?><details class="content-section-card"><summary><span class="section-key-chip"><?= e(str_replace('_',' ',$section['section_key'])) ?></span><strong><?= e($section['title']) ?></strong><span class="status-chip <?= (int)$section['is_active']?'status-success':'status-muted' ?>"><?= (int)$section['is_active']?'Published':'Hidden' ?></span><i>⌄</i></summary><div class="content-section-body"><form method="post" enctype="multipart/form-data" action="<?= e(url('/admin/settings.php#site-content')) ?>" class="admin-form section-edit-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_section"><input type="hidden" name="id" value="<?= (int)$section['id'] ?>"><input type="hidden" name="section_key" value="<?= e($section['section_key']) ?>"><div class="form-grid-2"><label>Title / label<input name="title" value="<?= e($section['title']) ?>" maxlength="220"></label><label>Eyebrow<input name="eyebrow" value="<?= e($section['eyebrow']) ?>" maxlength="180"></label></div><label>Body / description<textarea name="body" rows="4" maxlength="12000"><?= e($section['body']) ?></textarea></label><div class="form-grid-3"><label>CTA label<input name="cta_label" value="<?= e($section['cta_label']) ?>" maxlength="120"></label><label>CTA URL<input name="cta_url" value="<?= e($section['cta_url']) ?>" maxlength="500"></label><label>Display order<input type="number" name="sort_order" value="<?= (int)$section['sort_order'] ?>" min="0" max="10000"></label></div><?php if (!empty($section['image_url'])): ?><img class="section-image-preview" src="<?= e(media_url($section['image_url'])) ?>" alt="Current section image" data-live-image><?php endif; ?><label>Replace image <span class="muted">Leave empty to keep the current image</span><input type="file" name="image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-image-preview></label><label class="check-row"><input type="checkbox" name="is_active" value="1"<?= (int)$section['is_active']?' checked':'' ?>><span><strong>Published</strong><small>Uncheck to hide this section from public pages.</small></span></label><div class="section-editor-actions"><button class="button button-primary button-sm" type="submit">Save section</button></form><form method="post" action="<?= e(url('/admin/settings.php#site-content')) ?>" data-confirm="Deactivate this content section?"><?= csrf_field() ?><input type="hidden" name="action" value="deactivate_section"><input type="hidden" name="id" value="<?= (int)$section['id'] ?>"><button class="link-danger" type="submit">Deactivate</button></form></div></div></details><?php endforeach; ?></div></section>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
