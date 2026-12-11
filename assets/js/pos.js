(() => {
  'use strict';
  const root = document.querySelector('[data-pos-root]');
  if (!root) return;
  const form = root.querySelector('[data-pos-form]');
  const queryInput = root.querySelector('[data-pos-search]');
  const results = root.querySelector('[data-pos-results]');
  const quick = root.querySelector('[data-pos-quick]');
  const cartContainer = root.querySelector('[data-pos-cart]');
  const empty = root.querySelector('[data-pos-empty]');
  const itemsField = root.querySelector('[data-pos-items-json]');
  const cartDiscount = root.querySelector('[data-pos-cart-discount]');
  const paymentList = root.querySelector('[data-payment-list]');
  const template = document.querySelector('#payment-row-template');
  const currency = root.dataset.currency || '৳';
  const vatRate = Number(root.dataset.vatRate || 0);
  const searchEndpoint = root.dataset.searchUrl || '/api/search.php';
  const cart = new Map();
  let queryTimer = 0;
  let latestTotal = 0;
  const formatMoney = (amount) => `${currency}${Number(amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  const safeImage = (value) => {
    const source = String(value || '');
    if (/^https:\/\//i.test(source)) return source;
    if (/^(assets\/|\/)/i.test(source)) return source.startsWith('/') ? `${document.body.dataset.baseUrl || ''}${source}` : `${document.body.dataset.baseUrl || ''}/${source}`;
    return `${document.body.dataset.baseUrl || ''}/assets/brand-mark.svg`;
  };
  const splitSerials = (value) => String(value || '').split(/[\n,;]+/).map((part) => part.trim()).filter(Boolean);
  const unitPrice = (product) => product.sale_price && Number(product.sale_price) < Number(product.price) ? Number(product.sale_price) : Number(product.price);
  const showMessage = (text) => {
    if (!results) return;
    results.replaceChildren();
    const note = document.createElement('p');
    note.className = 'muted';
    note.textContent = text;
    results.append(note);
  };

  const updatePayload = () => {
    if (!itemsField) return;
    const payload = [...cart.values()].map((item) => ({
      product_id: Number(item.id), quantity: Number(item.quantity), discount: Number(item.discount || 0), serials: splitSerials(item.serialText),
      name: String(item.name || ''), sku: String(item.sku || ''), price: Number(item.price || 0), sale_price: item.sale_price ? Number(item.sale_price) : null,
      stock_qty: Number(item.stock_qty || 0), image_url: String(item.image_url || ''), track_serial: Number(item.track_serial || 0)
    }));
    itemsField.value = JSON.stringify(payload);
  };

  const renderCart = () => {
    if (!cartContainer) return;
    cartContainer.replaceChildren();
    if (empty) empty.hidden = cart.size > 0;
    cart.forEach((item) => {
      const line = document.createElement('div');
      line.className = 'pos-cart-line';
      line.dataset.lineId = String(item.id);
      const copy = document.createElement('div');
      const title = document.createElement('strong');
      title.textContent = item.name || '';
      const meta = document.createElement('small');
      meta.textContent = `${item.sku || ''} · ${formatMoney(unitPrice(item))}`;
      copy.append(title, meta);
      const qty = document.createElement('input');
      qty.type = 'number'; qty.min = '1'; qty.max = String(Math.max(1, Number(item.stock_qty || 1))); qty.step = '1'; qty.value = String(item.quantity); qty.dataset.qty = '';
      qty.setAttribute('aria-label', `Quantity of ${item.name || 'product'}`);
      const discount = document.createElement('input');
      discount.type = 'number'; discount.min = '0'; discount.step = '0.01'; discount.value = String(item.discount || 0); discount.dataset.discount = '';
      discount.setAttribute('aria-label', `Item discount for ${item.name || 'product'}`);
      const total = document.createElement('strong');
      total.textContent = formatMoney(Math.max(0, unitPrice(item) * Number(item.quantity) - Number(item.discount || 0)));
      total.dataset.lineTotal = '';
      const remove = document.createElement('button');
      remove.type = 'button'; remove.className = 'line-remove'; remove.dataset.removeLine = ''; remove.textContent = '×'; remove.setAttribute('aria-label', `Remove ${item.name || 'product'}`);
      line.append(copy, qty, discount, total, remove);
      if (Number(item.track_serial) === 1) {
        const serialInput = document.createElement('input');
        serialInput.type = 'text'; serialInput.className = 'serial-input'; serialInput.value = item.serialText || '';
        serialInput.placeholder = `IMEI / serial · enter ${item.quantity} number(s), comma separated`;
        serialInput.dataset.serials = '';
        serialInput.setAttribute('aria-label', `IMEI or serial numbers for ${item.name || 'product'}`);
        line.append(serialInput);
      }
      cartContainer.append(line);
    });
    updatePayload();
    recalculate();
  };

  const addProduct = (product, serial = '') => {
    const id = Number(product.id);
    if (!id || Number(product.stock_qty) < 1) return;
    const current = cart.get(id);
    if (current) {
      if (current.quantity < Number(current.stock_qty)) current.quantity += 1;
      if (serial && Number(current.track_serial) === 1) current.serialText = [current.serialText, serial].filter(Boolean).join(', ');
    } else {
      cart.set(id, { ...product, id, quantity: 1, discount: 0, serialText: serial || '' });
    }
    renderCart();
  };

  const renderResults = (items, query) => {
    if (!results) return;
    results.replaceChildren();
    if (!items.length) { showMessage('No matching stock was found. Check the product name, SKU, or IMEI.'); return; }
    items.forEach((product) => {
      const row = document.createElement('div'); row.className = 'pos-result';
      const image = document.createElement('img'); image.src = safeImage(product.image_url); image.alt = ''; image.loading = 'lazy';
      const copy = document.createElement('span'); copy.className = 'pos-result-copy';
      const title = document.createElement('strong'); title.textContent = product.name || '';
      const meta = document.createElement('small'); meta.textContent = `${product.sku || ''} · ${Number(product.stock_qty || 0)} available${Number(product.track_serial) ? ' · serial tracked' : ''}`;
      copy.append(title, meta);
      const action = document.createElement('span'); action.className = 'pos-result-action';
      const price = document.createElement('strong'); price.textContent = formatMoney(unitPrice(product));
      const add = document.createElement('button'); add.type = 'button'; add.textContent = '+'; add.setAttribute('aria-label', `Add ${product.name || 'product'} to sale`);
      add.addEventListener('click', () => {
        const exactSerial = Number(product.track_serial) === 1 && Array.isArray(product.serials) && product.serials.includes(query) ? query : '';
        addProduct(product, exactSerial);
      });
      action.append(price, add);
      row.append(image, copy, action);
      results.append(row);
    });
  };

  queryInput?.addEventListener('input', () => {
    window.clearTimeout(queryTimer);
    const query = queryInput.value.trim();
    if (!query) { showMessage('Search the live product and serial ledger.'); return; }
    queryTimer = window.setTimeout(async () => {
      const endpoint = new URL(searchEndpoint, window.location.origin);
      endpoint.searchParams.set('q', query);
      endpoint.searchParams.set('pos', '1');
      try {
        const response = await fetch(endpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!response.ok) throw new Error('Lookup failed');
        const data = await response.json();
        renderResults(Array.isArray(data.items) ? data.items : [], query);
      } catch (_) { showMessage('Live lookup is temporarily unavailable.'); }
    }, 200);
  });

  quick?.querySelectorAll('[data-quick-product]').forEach((button) => button.addEventListener('click', () => {
    try { addProduct(JSON.parse(button.dataset.product || '{}')); } catch (_) {}
  }));

  cartContainer?.addEventListener('input', (event) => {
    const line = event.target.closest('[data-line-id]');
    if (!line) return;
    const item = cart.get(Number(line.dataset.lineId));
    if (!item) return;
    if (event.target.matches('[data-qty]')) {
      const qty = Math.max(1, Math.min(Number(item.stock_qty || 1), parseInt(event.target.value, 10) || 1));
      item.quantity = qty; event.target.value = String(qty);
      const serial = line.querySelector('[data-serials]');
      if (serial) serial.placeholder = `IMEI / serial · enter ${qty} number(s), comma separated`;
    } else if (event.target.matches('[data-discount]')) {
      const discount = Math.max(0, Number(event.target.value || 0));
      item.discount = Number.isFinite(discount) ? Math.round(discount * 100) / 100 : 0;
    } else if (event.target.matches('[data-serials]')) {
      item.serialText = event.target.value;
    }
    updatePayload();
    recalculate();
  });
  cartContainer?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-remove-line]');
    if (!button) return;
    const line = button.closest('[data-line-id]');
    if (line) cart.delete(Number(line.dataset.lineId));
    renderCart();
  });
  root.querySelector('[data-pos-clear]')?.addEventListener('click', () => { cart.clear(); renderCart(); });
  cartDiscount?.addEventListener('input', recalculate);

  const paymentRows = () => [...(paymentList?.querySelectorAll('[data-payment-row]') || [])];
  const updatePaymentNames = () => paymentRows().forEach((row, index) => {
    const method = row.querySelector('select'); const amount = row.querySelector('[data-payment-amount]'); const reference = row.querySelector('input[name*="reference"], [data-payment-reference]');
    if (method) { method.name = `payments[${index}][method]`; method.required = true; }
    if (amount) { amount.name = `payments[${index}][amount]`; amount.required = true; }
    if (reference) reference.name = `payments[${index}][reference]`;
    const remove = row.querySelector('[data-remove-payment]');
    if (remove) remove.disabled = paymentRows().length <= 1;
  });
  const addPayment = () => {
    if (!template || !paymentList) return;
    const fragment = template.content.cloneNode(true);
    const row = fragment.querySelector('[data-payment-row]');
    const amount = row?.querySelector('[data-payment-amount]');
    if (amount) amount.value = '0.00';
    paymentList.append(fragment);
    updatePaymentNames();
  };
  root.querySelector('[data-add-payment]')?.addEventListener('click', addPayment);
  paymentList?.addEventListener('click', (event) => {
    const button = event.target.closest('[data-remove-payment]');
    if (!button || paymentRows().length <= 1) return;
    button.closest('[data-payment-row]')?.remove();
    updatePaymentNames();
  });
  paymentList?.addEventListener('input', (event) => { if (event.target.matches('[data-payment-amount]')) { event.target.dataset.touched = '1'; } });

  const recalculate = () => {
    let subtotal = 0; let itemDiscounts = 0;
    cart.forEach((item) => { subtotal += unitPrice(item) * Number(item.quantity); itemDiscounts += Number(item.discount || 0); });
    const totalDiscount = Math.min(subtotal, itemDiscounts + Math.max(0, Number(cartDiscount?.value || 0)));
    const taxable = Math.max(0, subtotal - totalDiscount);
    const tax = Math.round(taxable * vatRate) / 100;
    latestTotal = Math.round((taxable + tax) * 100) / 100;
    const target = (selector, value) => { const node = root.querySelector(selector); if (node) node.textContent = formatMoney(value); };
    target('[data-pos-subtotal]', subtotal);
    target('[data-pos-discount]', totalDiscount);
    target('[data-pos-tax]', tax);
    target('[data-pos-total]', latestTotal);
    target('[data-pos-submit-total]', latestTotal);
    cart.forEach((item) => {
      const line = cartContainer?.querySelector(`[data-line-id="${Number(item.id)}"]`);
      const total = line?.querySelector('[data-line-total]');
      if (total) total.textContent = formatMoney(Math.max(0, unitPrice(item) * Number(item.quantity) - Number(item.discount || 0)));
    });
    const rows = paymentRows();
    if (rows.length === 1) {
      const amount = rows[0].querySelector('[data-payment-amount]');
      if (amount && !amount.dataset.touched) amount.value = latestTotal.toFixed(2);
      else if (amount && Number(amount.value || 0) === 0 && latestTotal > 0) amount.value = latestTotal.toFixed(2);
    }
  };

  form?.addEventListener('submit', (event) => {
    updatePayload();
    const lines = [...cart.values()];
    if (lines.length === 0) { event.preventDefault(); showMessage('Add at least one product to the sale.'); return; }
    for (const item of lines) {
      if (Number(item.track_serial) === 1 && splitSerials(item.serialText).length !== Number(item.quantity)) {
        event.preventDefault();
        const serial = cartContainer?.querySelector(`[data-line-id="${Number(item.id)}"] [data-serials]`);
        serial?.focus();
        showMessage(`Enter exactly ${item.quantity} available IMEI or serial number(s) for ${item.name}.`);
        return;
      }
      if (Number(item.discount || 0) > unitPrice(item) * Number(item.quantity)) {
        event.preventDefault(); showMessage(`The item discount for ${item.name} exceeds its line value.`); return;
      }
    }
    const totalCents = Math.round(latestTotal * 100);
    const paidCents = paymentRows().reduce((sum, row) => sum + Math.round(Number(row.querySelector('[data-payment-amount]')?.value || 0) * 100), 0);
    if (paidCents !== totalCents) { event.preventDefault(); showMessage(`Payment lines total ${formatMoney(paidCents / 100)}; the sale total is ${formatMoney(latestTotal)}.`); return; }
  });

  // Restore the cart after a server-side validation error without trusting values for checkout.
  try {
    const restore = JSON.parse(document.querySelector('#pos-restore-data')?.textContent || '{}');
    if (Array.isArray(restore.cart)) {
      restore.cart.forEach((line) => {
        if (!line || !Number(line.product_id) || !line.name) return;
        const serials = Array.isArray(line.serials) ? line.serials.join(', ') : String(line.serials || '');
        cart.set(Number(line.product_id), {
          id: Number(line.product_id), name: String(line.name), sku: String(line.sku || ''), price: Number(line.price || 0), sale_price: line.sale_price ? Number(line.sale_price) : null,
          stock_qty: Number(line.stock_qty || 1), image_url: String(line.image_url || ''), track_serial: Number(line.track_serial || 0), quantity: Math.max(1, Number(line.quantity || 1)), discount: Number(line.discount || 0), serialText: serials
        });
      });
    }
    if (Array.isArray(restore.payments) && restore.payments.length > 1 && template && paymentList) {
      restore.payments.slice(1).forEach((payment) => {
        const fragment = template.content.cloneNode(true);
        const row = fragment.querySelector('[data-payment-row]');
        if (row) {
          const method = row.querySelector('select'); const amount = row.querySelector('[data-payment-amount]'); const reference = row.querySelector('[data-payment-reference]');
          if (method && payment.method) method.value = payment.method;
          if (amount) { amount.value = payment.amount || '0'; amount.dataset.touched = '1'; }
          if (reference) reference.value = payment.reference || '';
          paymentList.append(fragment);
        }
      });
    }
  } catch (_) { /* A malformed restored cart is ignored; server-side validation remains authoritative. */ }
  updatePaymentNames();
  renderCart();
  if (paymentRows().length === 1) {
    const amount = paymentRows()[0].querySelector('[data-payment-amount]');
    if (amount && !amount.value) amount.value = latestTotal.toFixed(2);
  }
  recalculate();
})();
