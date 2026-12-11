'use strict';

const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');
const { URL } = require('node:url');

const PREVIEW_ROOT = __dirname;
const PROJECT_ROOT = path.resolve(__dirname, '..');
const PORT = Math.max(1024, Number(process.env.PORT || 4173));
const catalog = JSON.parse(fs.readFileSync(path.join(PREVIEW_ROOT, 'catalog.json'), 'utf8'));
const products = catalog.products;
const mimeTypes = {
  '.css': 'text/css; charset=utf-8', '.html': 'text/html; charset=utf-8', '.js': 'text/javascript; charset=utf-8',
  '.json': 'application/json; charset=utf-8', '.svg': 'image/svg+xml', '.png': 'image/png', '.jpg': 'image/jpeg',
  '.jpeg': 'image/jpeg', '.webp': 'image/webp', '.ico': 'image/x-icon'
};
const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[char]);
const money = (value) => `৳${Number(value || 0).toLocaleString('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const priceOf = (product) => Number(product.sale_price && Number(product.sale_price) < Number(product.price) ? product.sale_price : product.price);
const stockState = (product) => Number(product.stock_qty) <= 0 ? ['Out of Stock', 'stock-out'] : (Number(product.low_stock_limit) > 0 && Number(product.stock_qty) <= Number(product.low_stock_limit) ? ['Limited Stock', 'stock-low'] : ['In Stock', 'stock-in']);

function send(res, status, type, body, extra = {}) {
  res.writeHead(status, {
    'Content-Type': type,
    'Cache-Control': 'no-store',
    'X-Content-Type-Options': 'nosniff',
    'Referrer-Policy': 'strict-origin-when-cross-origin',
    ...extra
  });
  res.end(body);
}

function productPage(product) {
  const [stockLabel, stockClass] = stockState(product);
  const page = `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#B58A52"><meta name="description" content="${escapeHtml(product.short_description)}"><title>${escapeHtml(product.name)} — NexaTech</title><link rel="icon" href="/assets/favicon.svg"><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"><link rel="stylesheet" href="/assets/css/app.css"><link rel="stylesheet" href="/preview/preview.css"><script src="/assets/js/app.js" defer></script><script src="/preview/preview.js" defer></script></head><body class="storefront" data-base-url="" data-currency="৳" style="--accent:#B58A52"><div class="announcement-bar"><span>Complimentary delivery across Dhaka on orders over ৳10,000.</span><a href="/#offers">Explore <span>↗</span></a></div><header class="site-header" data-header><a class="brand-lockup" href="/"><img src="/assets/brand-mark.svg" width="36" height="36" alt=""><span class="brand-wordmark"><strong>NexaTech</strong><small>Technology, considered.</small></span></a><nav class="desktop-nav"><span class="nav-pill" data-nav-pill></span><a class="nav-link active" href="/#collection"><span>Shop</span></a><a class="nav-link" href="/#categories"><span>Collections</span></a><a class="nav-link" href="/#offers"><span>Offers</span></a><a class="nav-link" href="/admin/dashboard.php"><span>Workspace</span></a></nav><div class="header-actions"><button class="icon-button theme-toggle" type="button" data-theme-toggle aria-label="Toggle light or dark mode"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2m0 16v2M2 12h2m16 0h2"></path></svg></button><a class="cart-link" href="/cart.php" data-preview-cart aria-label="Shopping bag"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l1 13H4L5 8Z"></path><path d="M9 9V6a3 3 0 0 1 6 0v3"></path></svg><span class="cart-count" data-preview-cart-count>0</span></a><a class="workspace-link" href="/admin/dashboard.php">Workspace ↗</a><button class="menu-toggle" type="button" data-menu-toggle aria-expanded="false" aria-label="Open navigation"><span></span><span></span></button></div></header><nav class="mobile-nav" data-mobile-nav><a href="/#collection">Shop <span>↗</span></a><a href="/#categories">Collections <span>↗</span></a><a href="/admin/dashboard.php">Retail workspace <span>↗</span></a><a href="/cart.php" data-preview-cart>Shopping bag <span data-preview-mobile-count>0 items</span></a></nav><main id="main-content"><section class="product-detail wrap" data-preview-detail-slug="${escapeHtml(product.slug)}"><div class="detail-breadcrumb"><a href="/#collection">Collection</a><span>/</span><a href="/#categories">${escapeHtml(product.category_name)}</a><span>/</span><span>${escapeHtml(product.name)}</span></div><div class="detail-layout"><div class="detail-visual"><img data-detail-image src="${escapeHtml(product.image_url)}" alt="${escapeHtml(product.name)}"><span class="detail-image-label">${escapeHtml(product.brand_name)} / ${escapeHtml(product.sku)}</span></div><div class="detail-copy"><span class="eyebrow" data-detail-brand>${escapeHtml(product.brand_name)} · ${escapeHtml(product.category_name)}</span><h1 data-detail-title>${escapeHtml(product.name)}</h1><p class="detail-lead" data-detail-short>${escapeHtml(product.short_description)}</p><div class="detail-price"><strong data-detail-price>${money(priceOf(product))}</strong>${product.sale_price && Number(product.sale_price) < Number(product.price) ? `<del>${money(product.price)}</del><span class="offer-mark">Offer</span>` : ''}</div><div class="detail-stock"><span class="stock-pill ${stockClass}" data-detail-stock><i></i>${stockLabel}</span><span data-detail-sku>SKU ${escapeHtml(product.sku)}</span></div><p class="detail-description" data-detail-description>${escapeHtml(product.description)}</p><button class="button button-primary" type="button" data-preview-add="${Number(product.id)}" ${Number(product.stock_qty) <= 0 ? 'disabled' : ''}>${Number(product.stock_qty) > 0 ? 'Add to bag' : 'Currently unavailable'} <span>↗</span></button><div class="detail-assurance"><div><span>◇</span><p><strong>Warranty support</strong><small data-detail-warranty>${Number(product.warranty_months)} months, supported locally.</small></p></div><div><span>↗</span><p><strong>Thoughtful delivery</strong><small>Delivery from our local showroom, with care taken at every step.</small></p></div></div><p class="detail-preview-note"><strong>Preview note:</strong> Adding to bag uses this browser only. The full checkout is in the PHP/MySQL app.</p></div></div></section><section class="featured-section section-pad"><div class="section-heading wrap"><div><span class="eyebrow">Good company</span><h2>More to consider.</h2></div><a class="text-link" href="/#collection">Back to collection ↗</a></div><div class="product-grid wrap" data-preview-products></div></section></main><footer class="site-footer"><div class="footer-bottom wrap"><span>© 2026 NexaTech Retail. Thoughtful technology, every day.</span><a href="/">Back to storefront</a><span>Dhaka, Bangladesh</span></div></footer><div class="preview-cart-layer" data-preview-cart-layer aria-hidden="true"><section class="preview-cart-panel" role="dialog" aria-modal="true" aria-label="Your shopping bag"><div class="preview-cart-head"><div><span class="eyebrow">Your considered choices</span><h2>Your bag</h2></div><button type="button" data-preview-cart-close aria-label="Close bag">×</button></div><div class="preview-cart-items" data-preview-cart-items></div><div class="preview-cart-bottom"><div><span>Preview subtotal</span><strong data-preview-cart-total>৳0.00</strong></div><p>Read-only visual preview · checkout requires the PHP/MySQL application.</p><button type="button" class="button button-primary button-wide" data-preview-checkout>Continue to checkout ↗</button></div></section></div><div class="preview-toast" data-preview-toast role="status" aria-live="polite"></div><a class="preview-mode-badge" href="/admin/dashboard.php"><span></span> Live UI preview · demo data <b>Workspace ↗</b></a></body></html>`;
  return page;
}

const server = http.createServer((req, res) => {
  let requested;
  try { requested = new URL(req.url, 'http://preview.local'); } catch (_) { return send(res, 400, 'text/plain; charset=utf-8', 'Bad request'); }
  const pathname = decodeURIComponent(requested.pathname);

  if (req.method !== 'GET' && req.method !== 'HEAD') return send(res, 405, 'text/plain; charset=utf-8', 'Preview is read-only.');
  if (pathname === '/' || pathname === '/index.html' || pathname === '/index.php') {
    return send(res, 200, 'text/html; charset=utf-8', fs.readFileSync(path.join(PREVIEW_ROOT, 'index.html')));
  }
  if (pathname === '/admin' || pathname === '/admin/' || pathname === '/admin/dashboard.php' || pathname.startsWith('/admin/')) {
    return send(res, 200, 'text/html; charset=utf-8', fs.readFileSync(path.join(PREVIEW_ROOT, 'admin.html')));
  }
  if (pathname === '/api/search.php') {
    const q = (requested.searchParams.get('q') || '').trim().toLocaleLowerCase();
    const items = q ? products.filter((product) => [product.name, product.sku, product.brand_name, product.category_name, product.short_description].join(' ').toLocaleLowerCase().includes(q)).slice(0, 8) : [];
    return send(res, 200, 'application/json; charset=utf-8', JSON.stringify({ items }));
  }
  if (pathname === '/product-details.php') {
    const slug = requested.searchParams.get('slug') || '';
    const product = products.find((item) => item.slug === slug);
    if (!product) return send(res, 404, 'text/html; charset=utf-8', '<!doctype html><html><meta charset="utf-8"><title>Piece not found</title><body><h1>We couldn’t find that piece.</h1><p><a href="/">Return to NexaTech</a></p></body></html>');
    return send(res, 200, 'text/html; charset=utf-8', productPage(product));
  }
  const redirects = { '/products.php': '/#collection', '/offers.php': '/#offers', '/about.php': '/#story', '/contact.php': '/#footer', '/cart.php': '/#preview-cart', '/checkout.php': '/#collection', '/auth/login.php': '/admin/dashboard.php' };
  if (redirects[pathname]) return send(res, 302, 'text/plain; charset=utf-8', '', { Location: redirects[pathname] });

  const safePath = path.resolve(PROJECT_ROOT, `.${pathname}`);
  if (!safePath.startsWith(`${PROJECT_ROOT}${path.sep}`) || !fs.existsSync(safePath) || !fs.statSync(safePath).isFile()) return send(res, 404, 'text/plain; charset=utf-8', 'Not found');
  const extension = path.extname(safePath).toLowerCase();
  if (extension === '.php' || extension === '.sql' || extension === '.md' || extension === '.env') return send(res, 404, 'text/plain; charset=utf-8', 'Not found');
  return send(res, 200, mimeTypes[extension] || 'application/octet-stream', fs.readFileSync(safePath));
});

server.listen(PORT, '0.0.0.0', () => {
  console.log(`NexaTech visual preview listening on 0.0.0.0:${PORT}`);
  console.log('Preview mode: static demo data; PHP/MySQL workflows are not connected.');
});
