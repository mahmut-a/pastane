/**
 * Header Component
 */

const headerComponent = {
  /**
   * Render header HTML
   */
  async render(containerId = 'header-container') {
    const container = document.getElementById(containerId);
    if (!container) return;

    const info = await dataService.getInfo();
    if (!info) return;

    const currentPage = router.getPageFromPath();

    container.innerHTML = `
      <header class="header" role="banner">
        <div class="container header-inner">
          <!-- Logo -->
          <a href="${router.getUrl('index')}" class="header-logo" aria-label="${i18n.t('nav.home')}">
            <img src="./img/logo.svg" alt="${info.company.name}" class="header-logo-img" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
            <div class="header-logo-icon" style="display:none;">
              <span class="material-symbols-outlined" aria-hidden="true">bakery_dining</span>
            </div>
          </a>
          
          <!-- Desktop Navigation -->
          <nav class="nav" role="navigation" aria-label="Ana navigasyon">
            <a href="${router.getUrl('index')}" class="nav-link ${currentPage === 'index' ? 'active' : ''}" data-i18n="nav.home">${i18n.t('nav.home')}</a>
            <a href="${router.getUrl('products')}" class="nav-link ${currentPage === 'products' ? 'active' : ''}" data-i18n="nav.products">${i18n.t('nav.products')}</a>
            <a href="${router.getUrl('about')}" class="nav-link ${currentPage === 'about' ? 'active' : ''}" data-i18n="nav.about">${i18n.t('nav.about')}</a>
            <a href="${router.getUrl('references')}" class="nav-link ${currentPage === 'references' ? 'active' : ''}" data-i18n="nav.references">${i18n.t('nav.references')}</a>
            <a href="${router.getUrl('contact')}" class="nav-link ${currentPage === 'contact' ? 'active' : ''}" data-i18n="nav.contact">${i18n.t('nav.contact')}</a>
          </nav>
          
          <!-- Header Actions -->
          <div class="header-actions">
            <!-- Language Selector -->
            <div class="lang-selector" role="listbox" aria-label="${i18n.t('accessibility.languageSelector')}">
              <button class="lang-btn" aria-haspopup="listbox" aria-expanded="false">
                <span class="lang-flag">${this.getFlag(i18n.getLang())}</span>
                <span class="lang-text">${i18n.getLang().toUpperCase()}</span>
                <span class="material-symbols-outlined" aria-hidden="true">expand_more</span>
              </button>
              <div class="lang-dropdown" role="listbox">
                <div class="lang-dropdown-header" data-i18n="language.select">${i18n.t('language.select')}</div>
                ${i18n.supportedLangs.map(langCode => {
      const meta = i18n.langMeta[langCode] || {};
      const flag = meta.flag || this.getFlag(langCode);
      const native = meta.native || langCode.toUpperCase();
      const isActive = i18n.getLang() === langCode;
      return `
                <a href="#" class="lang-option ${isActive ? 'active' : ''}" data-lang="${langCode}" role="option">
                  <span class="lang-option-inner">
                    <span class="lang-flag">${flag}</span>
                    <span>${native}</span>
                  </span>
                  <span class="material-symbols-outlined lang-check" aria-hidden="true" style="display: ${isActive ? 'block' : 'none'}">check</span>
                </a>`;
    }).join('')}
              </div>
            </div>
            
            <!-- Order Button -->
            <a href="${router.getUrl('summary')}" 
               class="btn btn-primary md:hidden lg:flex">
              <span class="material-symbols-outlined" aria-hidden="true">shopping_bag</span>
              <span class="md:hidden lg:block" data-i18n="nav.order">${i18n.t('nav.order')}</span>
            </a>
            
            <!-- Mobile Menu Button -->
            <button class="mobile-menu-btn" 
                    aria-label="${i18n.t('accessibility.openMenu')}" 
                    aria-expanded="false"
                    aria-controls="mobile-menu">
              <span class="material-symbols-outlined" aria-hidden="true">menu</span>
            </button>
          </div>
        </div>
      </header>
      
      <!-- Mobile Menu -->
      <div id="mobile-menu" class="mobile-menu" role="dialog" aria-modal="true" aria-label="Mobil menü">
        <div class="mobile-menu-panel">
          <div class="mobile-menu-header">
            <a href="${router.getUrl('index')}" class="header-logo">
              <img src="./img/logo.svg" alt="${info.company.name}" class="header-logo-img" style="height: 40px;" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
              <div class="header-logo-icon" style="display:none;">
                <span class="material-symbols-outlined">bakery_dining</span>
              </div>
            </a>
            <button class="mobile-menu-close btn-icon" aria-label="${i18n.t('accessibility.closeMenu')}">
              <span class="material-symbols-outlined">close</span>
            </button>
          </div>
          <nav class="mobile-nav">
            <a href="${router.getUrl('index')}" class="mobile-nav-link ${currentPage === 'index' ? 'active' : ''}">
              <span class="material-symbols-outlined">home</span>
              <span data-i18n="nav.home">${i18n.t('nav.home')}</span>
            </a>
            <a href="${router.getUrl('products')}" class="mobile-nav-link ${currentPage === 'products' ? 'active' : ''}">
              <span class="material-symbols-outlined">restaurant_menu</span>
              <span data-i18n="nav.products">${i18n.t('nav.products')}</span>
            </a>
            <a href="${router.getUrl('about')}" class="mobile-nav-link ${currentPage === 'about' ? 'active' : ''}">
              <span class="material-symbols-outlined">info</span>
              <span data-i18n="nav.about">${i18n.t('nav.about')}</span>
            </a>
            <a href="${router.getUrl('references')}" class="mobile-nav-link ${currentPage === 'references' ? 'active' : ''}">
              <span class="material-symbols-outlined">workspace_premium</span>
              <span data-i18n="nav.references">${i18n.t('nav.references')}</span>
            </a>
            <a href="${router.getUrl('contact')}" class="mobile-nav-link ${currentPage === 'contact' ? 'active' : ''}">
              <span class="material-symbols-outlined">call</span>
              <span data-i18n="nav.contact">${i18n.t('nav.contact')}</span>
            </a>
          </nav>
          <div class="mt-8">
            <a href="${router.getUrl('summary')}" 
               class="btn btn-primary btn-lg" 
               style="width: 100%">
              <span class="material-symbols-outlined">shopping_bag</span>
              <span data-i18n="nav.order">${i18n.t('nav.order')}</span>
            </a>
          </div>
        </div>
      </div>
    `;

    this.setupEventListeners();
  },

  /**
   * Get current page name from URL
   */
  getCurrentPage() {
    return router.getPageFromPath();
  },

  /**
   * Get flag emoji for language
   */
  getFlag(lang) {
    const meta = i18n.langMeta && i18n.langMeta[lang];
    if (meta && meta.flag) return meta.flag;
    const defaultFlags = { tr: '🇹🇷', en: '🇬🇧', de: '🇩🇪' };
    return defaultFlags[lang] || '🏳️';
  },

  /**
   * Setup event listeners
   */
  setupEventListeners() {
    // Setup language selector
    if (window.i18n) {
      i18n.setupLanguageSelector();
    }

    // Mobile menu toggle
    const menuBtn = document.querySelector('.mobile-menu-btn');
    const mobileMenu = document.getElementById('mobile-menu');
    const closeBtn = mobileMenu?.querySelector('.mobile-menu-close');

    if (menuBtn && mobileMenu) {
      menuBtn.addEventListener('click', () => this.openMobileMenu());
      closeBtn?.addEventListener('click', () => this.closeMobileMenu());

      // Close on backdrop click
      mobileMenu.addEventListener('click', (e) => {
        if (e.target === mobileMenu) {
          this.closeMobileMenu();
        }
      });

      // Close on ESC
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && mobileMenu.classList.contains('open')) {
          this.closeMobileMenu();
        }
      });
    }

    // Header scroll effect
    let lastScroll = 0;
    const header = document.querySelector('.header');

    window.addEventListener('scroll', utils.throttle(() => {
      const currentScroll = window.scrollY;

      if (header) {
        if (currentScroll > 50) {
          header.style.boxShadow = 'var(--shadow-md)';
        } else {
          header.style.boxShadow = 'none';
        }
      }

      lastScroll = currentScroll;
    }, 100));
  },

  /**
   * Open mobile menu
   */
  openMobileMenu() {
    const mobileMenu = document.getElementById('mobile-menu');
    const menuBtn = document.querySelector('.mobile-menu-btn');

    if (mobileMenu) {
      mobileMenu.classList.add('open');
      document.body.style.overflow = 'hidden';
      menuBtn?.setAttribute('aria-expanded', 'true');

      // Focus trap
      this.focusTrapCleanup = utils.trapFocus(mobileMenu.querySelector('.mobile-menu-panel'));
    }
  },

  /**
   * Close mobile menu
   */
  closeMobileMenu() {
    const mobileMenu = document.getElementById('mobile-menu');
    const menuBtn = document.querySelector('.mobile-menu-btn');

    if (mobileMenu) {
      mobileMenu.classList.remove('open');
      document.body.style.overflow = '';
      menuBtn?.setAttribute('aria-expanded', 'false');
      menuBtn?.focus();

      // Cleanup focus trap
      if (this.focusTrapCleanup) {
        this.focusTrapCleanup();
      }
    }
  }
};

// Export for use in other modules
window.headerComponent = headerComponent;
