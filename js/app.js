/**
 * Main Application - Initializes all components and page functionality
 */

const app = {
  /**
   * Initialize the application
   */
  async init() {
    // Initialize loader first
    loaderComponent.init();

    // Initialize i18n
    await i18n.init();

    // Render shared components
    await this.renderComponents();

    // Setup global event listeners
    this.setupGlobalEvents();

    // Initialize page-specific functionality
    await this.initPage();
  },

  /**
   * Render shared components (header, footer)
   */
  async renderComponents() {
    // Render header if container exists
    if (document.getElementById('header-container')) {
      await headerComponent.render('header-container');
    }

    // Render footer if container exists
    if (document.getElementById('footer-container')) {
      await footerComponent.render('footer-container');
    }

    // Apply hero images from admin settings
    await this.applyHeroImages();
  },

  /**
   * Apply dynamic hero images from API settings
   */
  async applyHeroImages() {
    const info = await dataService.getInfo();
    if (!info || !info.heroImages) return;

    const page = this.getCurrentPage();
    const heroMap = {
      'index': { selector: '.hero-bg', image: info.heroImages.home, gradient: 'linear-gradient(rgba(0, 0, 0, 0.5), rgba(0, 0, 0, 0.8))' },
      'about': { selector: '.about-hero-bg', image: info.heroImages.about, gradient: 'linear-gradient(rgba(0, 0, 0, 0.5), rgba(0, 0, 0, 0.8))' },
      'products': { selector: '.products-hero-bg', image: info.heroImages.products, gradient: 'linear-gradient(to bottom, rgba(0, 0, 0, 0.3), rgba(0, 0, 0, 0.8))' },
      'contact': { selector: '.contact-hero-bg', image: info.heroImages.contact, gradient: '' }
    };

    const config = heroMap[page];
    if (!config || !config.image) return;

    const el = document.querySelector(config.selector);
    if (!el) return;

    const imageUrl = config.image.startsWith('http') ? config.image : `./${config.image}`;
    if (config.gradient) {
      el.style.backgroundImage = `${config.gradient}, url('${imageUrl}')`;
    } else {
      el.style.backgroundImage = `url('${imageUrl}')`;
    }
  },

  /**
   * Setup global event listeners
   */
  setupGlobalEvents() {
    // Re-render components on language change
    window.addEventListener('languageChanged', async () => {
      await this.renderComponents();
      this.initPage();
    });

    // Smooth scroll for anchor links
    document.addEventListener('click', (e) => {
      const link = e.target.closest('a[href^="#"]');
      if (link) {
        const targetId = link.getAttribute('href').slice(1);
        const target = document.getElementById(targetId);
        if (target) {
          e.preventDefault();
          utils.scrollTo(target);
        }
      }
    });

    // Intersection Observer for scroll animations
    this.setupScrollAnimations();
  },

  /**
   * Setup scroll-triggered animations
   */
  setupScrollAnimations() {
    const animatedElements = document.querySelectorAll('[data-animate]');

    if (animatedElements.length === 0) return;

    const observer = new IntersectionObserver((entries) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          const animation = entry.target.dataset.animate || 'fade-in-up';
          entry.target.classList.add(`animate-${animation}`);
          observer.unobserve(entry.target);
        }
      });
    }, {
      threshold: 0.1,
      rootMargin: '0px 0px -50px 0px'
    });

    animatedElements.forEach(el => observer.observe(el));
  },

  /**
   * Initialize page-specific functionality
   */
  async initPage() {
    const page = this.getCurrentPage();

    switch (page) {
      case 'index':
        await this.initHomePage();
        break;
      case 'products':
        await this.initProductsPage();
        break;
      case 'about':
        await this.initAboutPage();
        break;
      case 'contact':
        await this.initContactPage();
        break;
      case 'references':
        await this.initReferencesPage();
        break;
      case 'cart':
        this.initCartPage();
        break;
    }
  },

  /**
   * Get current page name
   */
  getCurrentPage() {
    const path = window.location.pathname;
    return router.getPageFromPath(path);
  },

  /**
   * Initialize home page
   */
  async initHomePage() {
    // Load everything in parallel instead of sequential
    await Promise.all([
      this.renderFeaturedProducts(),
      this.renderCategories(),
      this.renderFeatures()
    ]);
  },

  /**
   * Render featured products on home page
   */
  async renderFeaturedProducts() {
    const container = document.getElementById('featured-products');
    if (!container) return;

    const products = await dataService.getFeaturedProducts();

    container.innerHTML = products.slice(0, 4).map(product => `
      <div class="card" data-animate="fade-in-up">
        <div class="product-image-wrapper">
          <img src="${utils.escapeAttr(product.image)}" 
               alt="${utils.escapeAttr(i18n.localize(product.name))}" 
               class="product-image"
               loading="lazy">
          ${product.bestSeller ? `<span class="badge badge-primary product-badge">${utils.escapeHtml(i18n.t('product.bestSeller'))}</span>` : ''}
          ${product.isNew ? `<span class="badge badge-secondary product-badge">${utils.escapeHtml(i18n.t('product.new'))}</span>` : ''}
        </div>
        <div class="card-body">
          <h3 class="product-title">${utils.safeLocalize(product.name)}</h3>
          <p class="product-description">${utils.safeLocalize(product.description)}</p>
          <div class="product-footer">
            <div class="product-price">
              <span class="price-label">${utils.safeLocalize(product.unit)}</span>
              <span class="price-value">${utils.formatPrice(product.price)}</span>
            </div>
            <a href="${router.getUrl('products')}" class="btn btn-primary btn-sm">
              <span class="material-symbols-outlined">visibility</span>
              ${utils.escapeHtml(i18n.t('product.view'))}
            </a>
          </div>
        </div>
      </div>
    `).join('');
  },

  /**
   * Render categories on home page
   */
  async renderCategories() {
    const container = document.getElementById('categories-grid');
    if (!container) return;

    const categories = await dataService.getCategories();
    if (!categories.length) return;

    // Featured olanlar önce gelsin, ama tüm aktif kategorileri göster
    const sortedCategories = [...categories].sort((a, b) => (b.featured ? 1 : 0) - (a.featured ? 1 : 0));

    container.innerHTML = sortedCategories.map(category => `
      <a href="${router.getUrlWithParams('products', { category: category.id })}" class="category-card" data-animate="fade-in-up">
        <div class="category-image-wrapper">
          ${category.image ? `
            <img src="${utils.escapeAttr(category.image)}" 
                 alt="${utils.escapeAttr(i18n.localize(category.name))}" 
                 class="category-image"
                 loading="lazy">
          ` : `
            <div class="category-image-placeholder">
              <span class="material-symbols-outlined">${utils.escapeHtml(category.icon)}</span>
            </div>
          `}
          <div class="category-overlay"></div>
        </div>
        <div class="category-content">
          <h3 class="category-title">${utils.safeLocalize(category.name)}</h3>
          <p class="category-description">${utils.safeLocalize(category.description)}</p>
        </div>
      </a>
    `).join('');
  },

  /**
   * Render company features
   */
  async renderFeatures() {
    const container = document.getElementById('features-grid');
    if (!container) return;

    const info = await dataService.getInfo();
    if (!info || !info.features) return;

    container.innerHTML = info.features.map((feature, index) => `
      <div class="feature-card" data-animate="fade-in-up" style="animation-delay: ${index * 100}ms">
        <div class="feature-icon">
          <span class="material-symbols-outlined">${utils.escapeHtml(feature.icon)}</span>
        </div>
        <h3 class="feature-title">${utils.safeLocalize(feature.title)}</h3>
        <p class="feature-description">${utils.safeLocalize(feature.description)}</p>
      </div>
    `).join('');
  },

  /**
   * Initialize products page
   */
  async initProductsPage() {
    await this.renderProductsPage();
  },

  /**
   * Render products page content
   */
  async renderProductsPage() {
    // Render category filters
    await this.renderCategoryFilters();

    // Get current category from URL
    const currentCategory = utils.getUrlParam('category') || 'all';

    // Render products
    await this.renderProducts(currentCategory);
  },

  /**
   * Render category filter buttons
   */
  async renderCategoryFilters() {
    const container = document.getElementById('category-filters');
    if (!container) return;

    const categories = await dataService.getCategories();
    const currentCategory = utils.getUrlParam('category') || 'all';

    container.innerHTML = `
      <button class="category-filter ${currentCategory === 'all' ? 'active' : ''}" data-category="all">
        <span class="material-symbols-outlined">restaurant_menu</span>
        ${i18n.t('product.allCategories')}
      </button>
      ${categories.map(cat => `
        <button class="category-filter ${currentCategory === cat.id ? 'active' : ''}" data-category="${cat.id}">
          <span class="material-symbols-outlined">${cat.icon}</span>
          ${i18n.localize(cat.name)}
        </button>
      `).join('')}
    `;

    // Add click handlers
    container.querySelectorAll('.category-filter').forEach(btn => {
      btn.addEventListener('click', async () => {
        const category = btn.dataset.category;
        utils.setUrlParam('category', category === 'all' ? null : category);

        // Update active state
        container.querySelectorAll('.category-filter').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');

        // Re-render products
        await this.renderProducts(category);
      });
    });
  },

  /**
   * Render products grid
   */
  async renderProducts(categoryId = 'all') {
    const container = document.getElementById('products-grid');
    if (!container) return;

    const products = await dataService.getProductsByCategory(categoryId);

    if (products.length === 0) {
      container.innerHTML = `
        <div class="empty-state">
          <span class="material-symbols-outlined">search_off</span>
          <p>${i18n.t('product.noProductsInCategory')}</p>
        </div>
      `;
      return;
    }

    container.innerHTML = products.map(product => `
      <div class="card product-card" data-animate="fade-in-up">
        <div class="product-image-wrapper">
          <img src="${utils.escapeAttr(product.image)}" 
               alt="${utils.escapeAttr(i18n.localize(product.name))}" 
               class="product-image"
               loading="lazy">
          <div class="product-badges">
            ${product.bestSeller ? `<span class="badge badge-primary">${utils.escapeHtml(i18n.t('product.bestSeller'))}</span>` : ''}
            ${product.isNew ? `<span class="badge badge-secondary">${utils.escapeHtml(i18n.t('product.new'))}</span>` : ''}
          </div>
          ${product.rating ? `
            <div class="product-rating">
              <span class="material-symbols-outlined">star</span>
              ${utils.escapeHtml(product.rating)}
            </div>
          ` : ''}
        </div>
        <div class="card-body">
          <h3 class="product-title">${utils.safeLocalize(product.name)}</h3>
          <p class="product-description">${utils.safeLocalize(product.description)}</p>
          <div class="product-footer">
            <div class="product-price">
              <span class="price-label">${utils.safeLocalize(product.unit)}</span>
              <span class="price-value">${utils.formatPrice(product.price)}</span>
            </div>
            <button class="btn btn-primary" data-product-id="${utils.escapeAttr(product.id)}">
              <span class="material-symbols-outlined">add_shopping_cart</span>
              ${utils.escapeHtml(i18n.t('product.addToCart'))}
            </button>
          </div>
        </div>
      </div>
    `).join('');

    // Event delegation yerine inline onclick — CSP uyumlu (ORT-10)
    container.querySelectorAll('[data-product-id]').forEach(btn => {
      btn.addEventListener('click', () => app.addToCart(btn.dataset.productId));
    });
  },

  /**
   * Add product to cart
   */
  async addToCart(productId) {
    const products = await dataService.getProducts();
    const product = products.find(p => p.id === productId);
    if (!product) return;

    // Load cart from localStorage
    let cart = [];
    try {
      const stored = localStorage.getItem('cart');
      cart = stored ? JSON.parse(stored) : [];
    } catch (e) {
      cart = [];
    }

    // Check if product already in cart
    const existing = cart.find(item => item.id === productId);
    if (existing) {
      existing.quantity += 1;
    } else {
      cart.push({
        id: product.id,
        name: product.name,
        price: product.price,
        unit: product.unit,
        image: product.image,
        quantity: 1
      });
    }

    // Save cart
    localStorage.setItem('cart', JSON.stringify(cart));

    // Show feedback
    this.showCartFeedback(product);
  },

  /**
   * Show cart feedback toast
   */
  showCartFeedback(product) {
    // Create toast element
    let toast = document.getElementById('cart-toast');
    if (!toast) {
      toast = document.createElement('div');
      toast.id = 'cart-toast';
      toast.style.cssText = `
                position: fixed;
                bottom: 24px;
                right: 24px;
                background: var(--bg-card);
                border: 1px solid var(--color-primary);
                border-radius: var(--radius-xl);
                padding: 16px 24px;
                display: flex;
                align-items: center;
                gap: 12px;
                box-shadow: 0 8px 32px rgba(0,0,0,0.4);
                z-index: 9999;
                transform: translateY(100px);
                opacity: 0;
                transition: all 0.3s ease-out;
            `;
      document.body.appendChild(toast);
    }

    toast.innerHTML = `
            <span class="material-symbols-outlined" style="color: var(--color-primary); font-size: 24px;">check_circle</span>
            <div>
                <strong style="display: block; margin-bottom: 4px;">${i18n.localize(product.name)}</strong>
                <small style="color: var(--text-secondary);">${i18n.t('product.addToCart')}</small>
            </div>
            <a href="${router.getUrl('summary')}" class="btn btn-primary" style="margin-left: 16px; padding: 8px 16px;">
                <span class="material-symbols-outlined" style="font-size: 18px;">shopping_bag</span>
            </a>
        `;

    // Show toast
    setTimeout(() => {
      toast.style.transform = 'translateY(0)';
      toast.style.opacity = '1';
    }, 10);

    // Hide toast after 3 seconds
    setTimeout(() => {
      toast.style.transform = 'translateY(100px)';
      toast.style.opacity = '0';
    }, 3000);
  },

  /**
   * Initialize about page
   */
  async initAboutPage() {
    await this.renderTimeline();
    await this.renderQuote();
  },

  /**
   * Render timeline
   */
  async renderTimeline() {
    const container = document.getElementById('timeline');
    if (!container) return;

    const info = await dataService.getInfo();
    if (!info || !info.timeline) return;

    container.innerHTML = info.timeline.map((item, index) => `
      <div class="timeline-item" data-animate="fade-in-up" style="animation-delay: ${index * 150}ms">
        <div class="timeline-marker ${index === info.timeline.length - 1 ? 'active' : ''}">
          <span class="material-symbols-outlined">${utils.escapeHtml(item.icon)}</span>
        </div>
        <div class="timeline-content">
          <span class="timeline-year">${utils.escapeHtml(item.year)}</span>
          <h3 class="timeline-title">${utils.safeLocalize(item.title)}</h3>
          <p class="timeline-description">${utils.safeLocalize(item.description)}</p>
        </div>
      </div>
    `).join('');
  },

  /**
   * Render quote section
   */
  async renderQuote() {
    const container = document.getElementById('quote');
    if (!container) return;

    const info = await dataService.getInfo();
    if (!info || !info.quote) return;

    container.innerHTML = `
      <span class="material-symbols-outlined quote-icon">format_quote</span>
      <blockquote class="quote-text">"${utils.safeLocalize(info.quote.text)}"</blockquote>
      <div class="quote-author">
        <strong>${utils.escapeHtml(info.quote.author)}</strong>
        <span>${utils.safeLocalize(info.quote.title)}</span>
      </div>
    `;
  },

  /**
   * Initialize contact page
   */
  async initContactPage() {
    await this.renderContactInfo();
  },

  /**
   * Render contact info
   */
  async renderContactInfo() {
    const container = document.getElementById('contact-info');
    if (!container) return;

    const info = await dataService.getInfo();
    if (!info) return;

    // Contact info is rendered directly in HTML, this just updates dynamic content
  },

  /**
   * Initialize references page
   */
  async initReferencesPage() {
    await this.renderReferences();
  },

  /**
   * Render references grid
   */
  async renderReferences() {
    const container = document.getElementById('references-grid');
    if (!container) return;

    const references = await dataService.getReferences();

    container.innerHTML = references.map(ref => `
      <div class="card reference-card" 
           data-animate="fade-in-up"
           data-ref-id="${utils.escapeAttr(ref.id)}"
           tabindex="0"
           role="button"
           aria-label="${utils.escapeAttr(i18n.localize(ref.title))}">
        <div class="reference-image-wrapper">
          <img src="${utils.escapeAttr(ref.image)}" 
               alt="${utils.escapeAttr(i18n.localize(ref.title))}" 
               class="reference-image"
               loading="lazy">
          <div class="reference-overlay">
            <span class="material-symbols-outlined">visibility</span>
          </div>
        </div>
        <div class="card-body">
          <h3 class="reference-title">${utils.safeLocalize(ref.title)}</h3>
          <p class="reference-client">${utils.escapeHtml(ref.client)}</p>
          <span class="reference-date">${utils.escapeHtml(i18n.formatDate(ref.date))}</span>
        </div>
      </div>
    `).join('');

    // Event delegation — CSP uyumlu, inline onclick yerine
    container.querySelectorAll('.reference-card').forEach(card => {
      card.addEventListener('click', () => popupComponent.openReference(card.dataset.refId));
      card.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          popupComponent.openReference(card.dataset.refId);
        }
      });
    });
  },

  /**
   * Initialize cart page
   */
  initCartPage() {
    // Cart functionality placeholder
  }
};

// Initialize app when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
  app.init();
});

// Export for global access
window.app = app;
