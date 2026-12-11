(() => {
  'use strict';
  const body = document.body;
  const baseUrl = body?.dataset.baseUrl || '';
  const currency = body?.dataset.currency || '৳';
  const money = (value) => `${currency}${Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  const safeImage = (src) => {
    const value = String(src || '');
    if (/^https:\/\//i.test(value)) return value;
    if (/^(assets\/|\/)/i.test(value)) return value.startsWith('/') ? `${baseUrl}${value}` : `${baseUrl}/${value}`;
    return `${baseUrl}/assets/brand-mark.svg`;
  };

  // Persist the theme. The view-transition pseudo-element creates the circular light/dark ripple.
  try {
    if (localStorage.getItem('nexa-theme') === 'dark') body?.classList.add('theme-dark');
  } catch (_) { /* private browsing may disable storage */ }
  const toggleTheme = (button) => {
    const rect = button.getBoundingClientRect();
    const x = rect.left + rect.width / 2;
    const y = rect.top + rect.height / 2;
    const radius = Math.hypot(Math.max(x, window.innerWidth - x), Math.max(y, window.innerHeight - y));
    const change = () => body?.classList.toggle('theme-dark');
    if (document.startViewTransition) {
      const transition = document.startViewTransition(change);
      transition.ready.then(() => {
        document.documentElement.animate(
          { clipPath: [`circle(0px at ${x}px ${y}px)`, `circle(${radius}px at ${x}px ${y}px)`] },
          { duration: 650, easing: 'cubic-bezier(.2,.7,.2,1)', pseudoElement: '::view-transition-new(root)' }
        );
      }).catch(() => {});
    } else {
      change();
    }
    try { localStorage.setItem('nexa-theme', body?.classList.contains('theme-dark') ? 'dark' : 'light'); } catch (_) {}
  };
  document.querySelectorAll('[data-theme-toggle]').forEach((button) => button.addEventListener('click', () => toggleTheme(button)));

  // Sliding navigation pill follows the active destination and hovered link.
  const nav = document.querySelector('.desktop-nav');
  const pill = nav?.querySelector('[data-nav-pill]');
  if (nav && pill) {
    const links = [...nav.querySelectorAll('.nav-link')];
    const active = links.find((link) => link.classList.contains('active')) || links[0];
    const movePill = (link) => {
      if (!link) { pill.style.opacity = '0'; return; }
      const navRect = nav.getBoundingClientRect();
      const linkRect = link.getBoundingClientRect();
      pill.style.left = `${linkRect.left - navRect.left}px`;
      pill.style.width = `${linkRect.width}px`;
      pill.style.opacity = '1';
    };
    requestAnimationFrame(() => movePill(active));
    links.forEach((link) => {
      link.addEventListener('mouseenter', () => movePill(link));
      link.addEventListener('focus', () => movePill(link));
    });
    nav.addEventListener('mouseleave', () => movePill(active));
    window.addEventListener('resize', () => movePill(active), { passive: true });
  }

  // Floating mobile navigation.
  const menuButton = document.querySelector('[data-menu-toggle]');
  const mobileNav = document.querySelector('[data-mobile-nav]');
  if (menuButton && mobileNav) {
    menuButton.addEventListener('click', () => {
      const open = mobileNav.classList.toggle('open');
      menuButton.setAttribute('aria-expanded', String(open));
      menuButton.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
    });
    mobileNav.addEventListener('click', (event) => {
      if (event.target.closest('a')) {
        mobileNav.classList.remove('open');
        menuButton.setAttribute('aria-expanded', 'false');
      }
    });
  }

  // Full-screen Ajax search. Product content is inserted as text nodes, never HTML.
  const overlay = document.querySelector('[data-search-overlay]');
  const searchInput = document.querySelector('[data-search-input]');
  const results = document.querySelector('[data-search-results]');
  let searchTimer = 0;
  const closeSearch = () => {
    overlay?.classList.remove('open');
    overlay?.setAttribute('aria-hidden', 'true');
    body?.classList.remove('search-open');
  };
  document.querySelectorAll('[data-search-open]').forEach((button) => button.addEventListener('click', () => {
    overlay?.classList.add('open');
    overlay?.setAttribute('aria-hidden', 'false');
    body?.classList.add('search-open');
    window.setTimeout(() => searchInput?.focus(), 80);
  }));
  document.querySelectorAll('[data-search-close]').forEach((button) => button.addEventListener('click', closeSearch));
  overlay?.addEventListener('click', (event) => { if (event.target === overlay) closeSearch(); });
  const showSearchMessage = (message) => {
    if (!results) return;
    results.replaceChildren();
    const p = document.createElement('p');
    p.className = 'muted';
    p.textContent = message;
    results.append(p);
  };
  const renderSearchResults = (items) => {
    if (!results) return;
    results.replaceChildren();
    if (!items.length) { showSearchMessage('No products match that search. Try a brand, product name, or SKU.'); return; }
    const searchUrl = searchInput?.dataset.searchUrl || `${baseUrl}/api/search.php`;
    const root = searchUrl.replace(/\/api\/search\.php(?:\?.*)?$/, '');
    items.forEach((item) => {
      const link = document.createElement('a');
      link.className = 'search-result';
      link.href = `${root}/product-details.php?slug=${encodeURIComponent(item.slug || '')}`;
      const image = document.createElement('img');
      image.src = safeImage(item.image_url);
      image.alt = '';
      image.loading = 'lazy';
      const copy = document.createElement('span');
      const title = document.createElement('strong');
      title.textContent = item.name || '';
      const meta = document.createElement('small');
      meta.textContent = [item.brand_name, item.sku].filter(Boolean).join(' · ');
      copy.append(title, meta);
      const price = document.createElement('b');
      price.textContent = money(item.sale_price && Number(item.sale_price) < Number(item.price) ? item.sale_price : item.price);
      link.append(image, copy, price);
      results.append(link);
    });
  };
  searchInput?.addEventListener('input', () => {
    window.clearTimeout(searchTimer);
    const query = searchInput.value.trim();
    if (query.length < 1) { showSearchMessage('Start typing to explore the collection.'); return; }
    searchTimer = window.setTimeout(async () => {
      const url = new URL(searchInput.dataset.searchUrl || `${baseUrl}/api/search.php`, window.location.origin);
      url.searchParams.set('q', query);
      try {
        const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!response.ok) throw new Error('Search unavailable');
        const data = await response.json();
        renderSearchResults(Array.isArray(data.items) ? data.items : []);
      } catch (_) { showSearchMessage('Search is temporarily unavailable. Browse the collection instead.'); }
    }, 220);
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeSearch();
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
      const posSearch = document.querySelector('[data-pos-search]');
      if (posSearch) { event.preventDefault(); posSearch.focus(); }
      else if (overlay) { event.preventDefault(); document.querySelector('[data-search-open]')?.click(); }
    }
  });

  // Hero split-carousel controls and gentle auto-advance.
  const hero = document.querySelector('[data-hero-carousel]');
  if (hero) {
    const slides = [...hero.querySelectorAll('[data-hero-slide]')];
    const dots = [...hero.querySelectorAll('[data-hero-dot]')];
    let index = Math.max(0, slides.findIndex((slide) => slide.classList.contains('active')));
    let timer;
    const show = (next) => {
      if (!slides.length) return;
      index = (next + slides.length) % slides.length;
      slides.forEach((slide, n) => { slide.classList.toggle('active', n === index); slide.setAttribute('aria-hidden', n === index ? 'false' : 'true'); });
      dots.forEach((dot, n) => dot.classList.toggle('active', n === index));
    };
    hero.querySelector('[data-hero-prev]')?.addEventListener('click', () => show(index - 1));
    hero.querySelector('[data-hero-next]')?.addEventListener('click', () => show(index + 1));
    dots.forEach((dot) => dot.addEventListener('click', () => show(Number(dot.dataset.heroDot || 0))));
    const start = () => { if (slides.length > 1) timer = window.setInterval(() => show(index + 1), 6500); };
    const stop = () => window.clearInterval(timer);
    hero.addEventListener('mouseenter', stop);
    hero.addEventListener('mouseleave', start);
    start();
  }

  // Reveal on scroll with a low-motion fallback.
  const revealNodes = document.querySelectorAll('.reveal');
  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver((entries, current) => {
      entries.forEach((entry) => { if (entry.isIntersecting) { entry.target.classList.add('is-visible'); current.unobserve(entry.target); } });
    }, { threshold: 0.12, rootMargin: '0px 0px -25px 0px' });
    revealNodes.forEach((node) => observer.observe(node));
  } else revealNodes.forEach((node) => node.classList.add('is-visible'));

  // Header elevation after a small scroll.
  const header = document.querySelector('[data-header]');
  const syncHeader = () => header?.classList.toggle('scrolled', window.scrollY > 18);
  window.addEventListener('scroll', syncHeader, { passive: true });
  syncHeader();

  // Accessible dismiss buttons and destructive-action confirmations.
  document.querySelectorAll('.flash-close').forEach((button) => button.addEventListener('click', () => button.closest('.flash')?.remove()));
  document.querySelectorAll('form[data-confirm]').forEach((form) => form.addEventListener('submit', (event) => {
    const prompt = form.dataset.confirm || 'Continue with this change?';
    if (!window.confirm(prompt)) event.preventDefault();
  }));
  document.querySelectorAll('[data-print]').forEach((button) => button.addEventListener('click', () => window.print()));
  document.querySelectorAll('[data-print-thermal]').forEach((button) => button.addEventListener('click', () => {
    body?.classList.add('thermal-mode');
    const cleanup = () => body?.classList.remove('thermal-mode');
    window.addEventListener('afterprint', cleanup, { once: true });
    window.print();
    window.setTimeout(cleanup, 4000);
  }));
  document.querySelectorAll('[data-password-toggle]').forEach((button) => button.addEventListener('click', () => {
    const input = button.parentElement?.querySelector('input');
    if (!input) return;
    const visible = input.type === 'text';
    input.type = visible ? 'password' : 'text';
    button.textContent = visible ? 'Show' : 'Hide';
  }));
  document.querySelectorAll('[data-demo-fill]').forEach((button) => button.addEventListener('click', () => {
    const email = document.querySelector('input[name="email"]');
    const password = document.querySelector('input[name="password"]');
    if (email) email.value = button.dataset.email || '';
    if (password) password.value = button.dataset.password || '';
    password?.focus();
  }));

  // Dashboard custom ranges and safe product image previews.
  const rangeSelect = document.querySelector('[data-range-select]');
  const customDates = document.querySelector('[data-custom-dates]');
  const updateRange = () => customDates?.classList.toggle('visible', rangeSelect?.value === 'custom');
  rangeSelect?.addEventListener('change', () => {
    updateRange();
    if (rangeSelect.value !== 'custom') rangeSelect.form?.requestSubmit();
  });
  updateRange();
  document.querySelectorAll('[data-auto-submit]').forEach((select) => select.addEventListener('change', () => select.form?.requestSubmit()));
  document.querySelectorAll('[data-image-preview]').forEach((input) => input.addEventListener('change', () => {
    const file = input.files?.[0];
    if (!file || !/^image\/(jpeg|png|webp)$/.test(file.type)) return;
    const label = input.closest('label');
    if (!label) return;
    let preview = label.querySelector('.upload-live-preview');
    if (!preview) { preview = document.createElement('img'); preview.className = 'upload-live-preview'; preview.alt = 'Selected image preview'; label.append(preview); }
    if (preview.dataset.objectUrl) URL.revokeObjectURL(preview.dataset.objectUrl);
    const objectUrl = URL.createObjectURL(file);
    preview.src = objectUrl;
    preview.dataset.objectUrl = objectUrl;
    preview.style.maxWidth = '130px';
    preview.style.maxHeight = '95px';
    preview.style.objectFit = 'cover';
    preview.style.marginTop = '7px';
  }));

  // Mobile admin navigation drawer.
  const adminToggle = document.querySelector('[data-admin-menu]');
  const adminSidebar = document.querySelector('[data-admin-sidebar]');
  const adminOverlay = document.querySelector('[data-admin-overlay]');
  const closeAdmin = () => { adminSidebar?.classList.remove('open'); adminOverlay?.classList.remove('open'); };
  adminToggle?.addEventListener('click', () => { adminSidebar?.classList.toggle('open'); adminOverlay?.classList.toggle('open'); });
  adminOverlay?.addEventListener('click', closeAdmin);
  adminSidebar?.querySelectorAll('a').forEach((link) => link.addEventListener('click', closeAdmin));
})();
