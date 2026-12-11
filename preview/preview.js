(() => {
  'use strict';
  const currency = document.body.dataset.currency || '৳';
  const money = (amount) => `${currency}${Number(amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  const cartKey = 'nexatech-ui-preview-cart';
  let catalog = { categories: [], products: [] };
  let selectedFilter = 'all';
  let showAll = false;
  let toastTimer = 0;
  const byId = (id) => catalog.products.find((product) => Number(product.id) === Number(id));
  const setImage = (image, url, alt = '') => {
    image.src = url || '/assets/brand-mark.svg';
    image.alt = alt;
    image.loading = 'lazy';
    image.addEventListener('error', () => { image.src = '/assets/brand-mark.svg'; }, { once: true });
  };
  const readCart = () => {
    try {
      const value = JSON.parse(localStorage.getItem(cartKey) || '[]');
      return Array.isArray(value) ? value.filter((item) => byId(item.id) && Number(item.quantity) > 0) : [];
    } catch (_) { return []; }
  };
  const writeCart = (cart) => {
    try { localStorage.setItem(cartKey, JSON.stringify(cart)); } catch (_) {}
    renderCart();
  };
  const flashToast = (message) => {
    const toast = document.querySelector('[data-preview-toast]');
    if (!toast) return;
    toast.textContent = message;
    toast.classList.add('show');
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(() => toast.classList.remove('show'), 2200);
  };
  const stockInfo = (product) => {
    const qty = Number(product.stock_qty || 0);
    const limit = Number(product.low_stock_limit || 0);
    if (qty <= 0) return { label: 'Out of Stock', className: 'stock-out' };
    if (limit > 0 && qty <= limit) return { label: 'Limited Stock', className: 'stock-low' };
    return { label: 'In Stock', className: 'stock-in' };
  };
  const effectivePrice = (product) => Number(product.sale_price && Number(product.sale_price) < Number(product.price) ? product.sale_price : product.price);
  const makeCard = (product) => {
    const article = document.createElement('article');
    article.className = 'product-card is-visible';
    const visual = document.createElement('a');
    visual.className = 'product-visual';
    visual.href = `/product-details.php?slug=${encodeURIComponent(product.slug)}`;
    const image = document.createElement('img');
    setImage(image, product.image_url, product.name);
    visual.append(image);
    const stock = stockInfo(product);
    const pill = document.createElement('span');
    pill.className = `stock-pill ${stock.className}`;
    pill.innerHTML = '<i></i>';
    pill.append(document.createTextNode(stock.label));
    visual.append(pill);
    if (product.sale_price && Number(product.sale_price) < Number(product.price)) {
      const ribbon = document.createElement('span');
      ribbon.className = 'product-ribbon';
      ribbon.textContent = 'Considered offer';
      visual.append(ribbon);
    }
    const copy = document.createElement('div');
    copy.className = 'product-copy';
    const meta = document.createElement('div');
    meta.className = 'product-meta';
    const brand = document.createElement('span'); brand.textContent = product.brand_name || '';
    const category = document.createElement('span'); category.textContent = product.category_name || '';
    meta.append(brand, category);
    const title = document.createElement('h3');
    const titleLink = document.createElement('a');
    titleLink.href = visual.href;
    titleLink.textContent = product.name;
    title.append(titleLink);
    const description = document.createElement('p');
    description.textContent = product.short_description || '';
    const buy = document.createElement('div');
    buy.className = 'product-buy-row';
    const price = document.createElement('div');
    price.className = 'product-price';
    const value = document.createElement('strong'); value.textContent = money(effectivePrice(product)); price.append(value);
    if (product.sale_price && Number(product.sale_price) < Number(product.price)) {
      const old = document.createElement('del'); old.textContent = money(product.price); price.append(old);
    }
    const add = document.createElement('button');
    add.type = 'button';
    add.className = `round-add${Number(product.stock_qty) <= 0 ? ' disabled' : ''}`;
    add.dataset.previewAdd = String(product.id);
    add.setAttribute('aria-label', `Add ${product.name} to bag`);
    add.textContent = Number(product.stock_qty) > 0 ? '+' : '↗';
    add.disabled = Number(product.stock_qty) <= 0;
    buy.append(price, add);
    copy.append(meta, title, description, buy);
    article.append(visual, copy);
    return article;
  };
  const renderProducts = () => {
    const root = document.querySelector('[data-preview-products]');
    if (!root) return;
    root.replaceChildren();
    let list = catalog.products;
    if (selectedFilter !== 'all') list = list.filter((product) => product.category_name === selectedFilter);
    else if (!showAll) list = list.slice(0, 8);
    if (!list.length) {
      const empty = document.createElement('p'); empty.className = 'preview-product-empty'; empty.textContent = 'No pieces in this edit yet.'; root.append(empty); return;
    }
    list.forEach((product) => root.append(makeCard(product)));
  };
  const renderCategories = () => {
    const root = document.querySelector('[data-preview-categories]');
    if (!root) return;
    root.replaceChildren();
    catalog.categories.forEach((item) => {
      const link = document.createElement('a');
      link.className = 'category-card is-visible';
      link.href = '#collection';
      link.dataset.previewCategory = item.name;
      const image = document.createElement('img'); setImage(image, item.image, item.name);
      const scrim = document.createElement('span'); scrim.className = 'category-scrim';
      const label = document.createElement('span'); label.className = 'category-name'; label.append(document.createTextNode(item.name));
      const arrow = document.createElement('i'); arrow.textContent = '↗'; label.append(arrow);
      link.append(image, scrim, label);
      root.append(link);
    });
  };
  const renderCart = () => {
    const cart = readCart();
    const count = cart.reduce((sum, item) => sum + Number(item.quantity), 0);
    document.querySelectorAll('[data-preview-cart-count]').forEach((node) => { node.textContent = String(count); });
    document.querySelectorAll('[data-preview-mobile-count]').forEach((node) => { node.textContent = `${count} item${count === 1 ? '' : 's'}`; });
    document.querySelectorAll('[data-preview-cart]').forEach((node) => node.setAttribute('aria-label', `Shopping bag, ${count} items`));
    const list = document.querySelector('[data-preview-cart-items]');
    const totalNode = document.querySelector('[data-preview-cart-total]');
    if (!list || !totalNode) return;
    list.replaceChildren();
    if (!cart.length) {
      const empty = document.createElement('p'); empty.className = 'preview-cart-empty'; empty.textContent = 'Your bag is taking a quiet moment. Add something considered from the collection.'; list.append(empty);
    }
    let total = 0;
    cart.forEach((item) => {
      const product = byId(item.id); if (!product) return;
      total += effectivePrice(product) * Number(item.quantity);
      const row = document.createElement('article'); row.className = 'preview-cart-item';
      const image = document.createElement('img'); setImage(image, product.image_url, '');
      const copy = document.createElement('div');
      const title = document.createElement('strong'); title.textContent = product.name;
      const qty = document.createElement('small'); qty.textContent = `${item.quantity} × ${money(effectivePrice(product))}`;
      const remove = document.createElement('button'); remove.type = 'button'; remove.dataset.previewRemove = String(product.id); remove.textContent = 'Remove';
      copy.append(title, qty, remove);
      const line = document.createElement('strong'); line.textContent = money(effectivePrice(product) * Number(item.quantity));
      row.append(image, copy, line); list.append(row);
    });
    totalNode.textContent = money(total);
  };
  const openCart = () => { const layer = document.querySelector('[data-preview-cart-layer]'); layer?.classList.add('open'); layer?.setAttribute('aria-hidden', 'false'); document.body.classList.add('search-open'); };
  const closeCart = () => { const layer = document.querySelector('[data-preview-cart-layer]'); layer?.classList.remove('open'); layer?.setAttribute('aria-hidden', 'true'); document.body.classList.remove('search-open'); };

  fetch('/preview/catalog.json', { headers: { Accept: 'application/json' } })
    .then((response) => { if (!response.ok) throw new Error('Preview catalog unavailable'); return response.json(); })
    .then((data) => {
      catalog = data;
      renderCategories();
      renderProducts();
      renderCart();
      if (window.location.hash === '#preview-cart') openCart();
      const filters = document.querySelector('[data-preview-filters]');
      filters?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-filter]'); if (!button) return;
        selectedFilter = button.dataset.filter || 'all';
        filters.querySelectorAll('[data-filter]').forEach((item) => item.classList.toggle('active', item === button));
        renderProducts();
      });
      document.querySelectorAll('[data-preview-category]').forEach((link) => link.addEventListener('click', () => {
        selectedFilter = link.dataset.previewCategory || 'all'; showAll = true;
        filters?.querySelectorAll('[data-filter]').forEach((button) => button.classList.toggle('active', button.dataset.filter === selectedFilter));
        renderProducts();
      }));
      document.querySelector('[data-preview-show-all]')?.addEventListener('click', (event) => {
        event.preventDefault(); showAll = true; selectedFilter = 'all';
        filters?.querySelectorAll('[data-filter]').forEach((button) => button.classList.toggle('active', button.dataset.filter === 'all'));
        renderProducts(); document.querySelector('#collection')?.scrollIntoView({ behavior: 'smooth' });
      });
      const detailRoot = document.querySelector('[data-preview-detail-slug]');
      if (detailRoot) {
        const product = catalog.products.find((item) => item.slug === detailRoot.dataset.previewDetailSlug);
        if (product) {
          const image = detailRoot.querySelector('[data-detail-image]'); if (image) setImage(image, product.image_url, product.name);
          const title = detailRoot.querySelector('[data-detail-title]'); if (title) title.textContent = product.name;
          const short = detailRoot.querySelector('[data-detail-short]'); if (short) short.textContent = product.short_description;
          const description = detailRoot.querySelector('[data-detail-description]'); if (description) description.textContent = product.description;
          const brand = detailRoot.querySelector('[data-detail-brand]'); if (brand) brand.textContent = `${product.brand_name} · ${product.category_name}`;
          const sku = detailRoot.querySelector('[data-detail-sku]'); if (sku) sku.textContent = `SKU ${product.sku}`;
          const price = detailRoot.querySelector('[data-detail-price]'); if (price) price.textContent = money(effectivePrice(product));
          const stock = detailRoot.querySelector('[data-detail-stock]'); if (stock) { const state = stockInfo(product); stock.className = `stock-pill ${state.className}`; stock.innerHTML = '<i></i>'; stock.append(document.createTextNode(state.label)); }
          const add = detailRoot.querySelector('[data-preview-add]'); if (add) { add.dataset.previewAdd = String(product.id); add.disabled = Number(product.stock_qty) <= 0; if (add.disabled) add.textContent = 'Currently unavailable'; }
          const warranty = detailRoot.querySelector('[data-detail-warranty]'); if (warranty) warranty.textContent = `${product.warranty_months} months, supported locally.`;
        }
      }
    })
    .catch(() => {
      const grid = document.querySelector('[data-preview-products]');
      if (grid) { const note = document.createElement('p'); note.className = 'preview-product-empty'; note.textContent = 'The preview catalogue did not load. Refresh to try again.'; grid.append(note); }
    });

  document.addEventListener('click', (event) => {
    const add = event.target.closest('[data-preview-add]');
    if (add && !add.disabled) {
      const product = byId(add.dataset.previewAdd); if (!product) return;
      const cart = readCart();
      const existing = cart.find((item) => Number(item.id) === Number(product.id));
      if (existing) existing.quantity = Math.min(Number(product.stock_qty), Number(existing.quantity) + 1);
      else cart.push({ id: Number(product.id), quantity: 1 });
      writeCart(cart); flashToast(`${product.name} added to your bag.`); return;
    }
    if (event.target.closest('[data-preview-cart]')) { event.preventDefault(); openCart(); return; }
    const remove = event.target.closest('[data-preview-remove]');
    if (remove) { writeCart(readCart().filter((item) => Number(item.id) !== Number(remove.dataset.previewRemove))); flashToast('Item removed from your preview bag.'); return; }
    if (event.target.closest('[data-preview-cart-close]')) { closeCart(); return; }
    if (event.target.matches('[data-preview-cart-layer]')) { closeCart(); return; }
    if (event.target.closest('[data-preview-checkout]')) { window.alert('This is a visual preview. Checkout and payment run in the PHP/MySQL application after deployment.'); }
  });
  document.addEventListener('keydown', (event) => { if (event.key === 'Escape') closeCart(); });
  window.addEventListener('storage', renderCart);
})();
