/**
 * i18n - Internationalization Module
 * Handles language switching and text translations
 */

const i18n = {
  currentLang: 'tr',
  translations: {},
  supportedLangs: ['tr', 'en', 'de'],
  langMeta: {},

  /**
   * Initialize the i18n system
   */
  async init() {
    // Try to load supported languages from API
    try {
      const basePath = window.location.pathname.includes('/html/') ? '../' : './';
      const apiBase = (window.CONFIG && CONFIG.api && CONFIG.api.baseUrl) ? CONFIG.api.baseUrl : basePath + 'admin/api';
      const resp = await fetch(apiBase + '/info.php');
      if (resp.ok) {
        const info = await resp.json();
        if (info.supportedLangs && Array.isArray(info.supportedLangs) && info.supportedLangs.length > 0) {
          this.supportedLangs = info.supportedLangs.map(l => l.code);
          this.langMeta = {};
          info.supportedLangs.forEach(l => {
            this.langMeta[l.code] = { flag: l.flag, name: l.name, native: l.native };
          });
        }
      }
    } catch (e) {
      // Use defaults if API fails
    }

    // Check URL parameter first
    const urlParams = new URLSearchParams(window.location.search);
    const urlLang = urlParams.get('lang');

    if (urlLang && this.supportedLangs.includes(urlLang)) {
      this.currentLang = urlLang;
      localStorage.setItem('lang', urlLang);
    } else {
      // Check localStorage (user already chose)
      const storedLang = localStorage.getItem('lang');
      if (storedLang && this.supportedLangs.includes(storedLang)) {
        this.currentLang = storedLang;
      } else {
        // Detect browser/phone language
        const browserLang = (navigator.language || navigator.userLanguage || 'tr').split('-')[0].toLowerCase();
        this.currentLang = this.supportedLangs.includes(browserLang) ? browserLang : 'tr';
      }
    }

    // Load translations for current language
    await this.loadTranslations(this.currentLang);

    // Update HTML lang attribute
    document.documentElement.lang = this.currentLang;

    // Apply translations to page
    this.applyTranslations();

    // Setup language selector
    this.setupLanguageSelector();

    // Setup link interception for language preservation
    this.setupLinkInterception();

    return this;
  },

  /**
   * Setup link interception to preserve language across pages
   */
  setupLinkInterception() {
    // Router module handles language-aware URLs natively.
    // No need to intercept links - all hrefs are already generated
    // with the correct language-specific route via router.getUrl().
  },

  /**
   * Load translation file for a language
   */
  async loadTranslations(lang) {
    try {
      // Calculate base path based on current page location
      const path = window.location.pathname;
      const basePath = path.includes('/html/') ? '../' : './';

      const response = await fetch(`${basePath}data/translations/${lang}.json`);
      if (!response.ok) throw new Error(`Failed to load ${lang} translations`);
      this.translations = await response.json();
    } catch (error) {
      console.error('Translation load error:', error);
      // Fallback to Turkish if other language fails
      if (lang !== 'tr') {
        await this.loadTranslations('tr');
      }
    }
  },

  /**
   * Get a translation by key path (e.g., 'nav.home')
   */
  t(keyPath, replacements = {}) {
    const keys = keyPath.split('.');
    let value = this.translations;

    for (const key of keys) {
      if (value && typeof value === 'object' && key in value) {
        value = value[key];
      } else {
        console.warn(`Translation not found: ${keyPath}`);
        return keyPath;
      }
    }

    if (typeof value !== 'string') {
      return keyPath;
    }

    // Handle replacements like {year}
    return value.replace(/\{(\w+)\}/g, (match, key) => {
      return replacements[key] !== undefined ? replacements[key] : match;
    });
  },

  /**
   * Get localized value from an object with lang keys
   */
  localize(obj) {
    if (!obj) return '';
    if (typeof obj === 'string') return obj;
    return obj[this.currentLang] || obj['tr'] || obj['en'] || '';
  },

  /**
   * Apply translations to all elements with data-i18n attribute
   */
  applyTranslations() {
    const elements = document.querySelectorAll('[data-i18n]');

    elements.forEach(el => {
      const key = el.getAttribute('data-i18n');
      const attr = el.getAttribute('data-i18n-attr');
      const value = this.t(key, { year: new Date().getFullYear() });

      if (attr) {
        el.setAttribute(attr, value);
      } else {
        el.textContent = value;
      }
    });

    // Update placeholders
    const placeholders = document.querySelectorAll('[data-i18n-placeholder]');
    placeholders.forEach(el => {
      const key = el.getAttribute('data-i18n-placeholder');
      el.placeholder = this.t(key);
    });

    // Update aria-labels
    const ariaLabels = document.querySelectorAll('[data-i18n-aria]');
    ariaLabels.forEach(el => {
      const key = el.getAttribute('data-i18n-aria');
      el.setAttribute('aria-label', this.t(key));
    });
  },

  /**
   * Switch to a different language
   */
  async switchLanguage(lang) {
    if (!this.supportedLangs.includes(lang)) return;
    if (lang === this.currentLang) return;

    this.currentLang = lang;
    localStorage.setItem('lang', lang);

    await this.loadTranslations(lang);
    document.documentElement.lang = lang;
    this.applyTranslations();

    // Dispatch event for other components to react
    window.dispatchEvent(new CustomEvent('languageChanged', { detail: { lang } }));

    // Navigate to the same page with the new language's route
    if (window.router) {
      router.navigateToLang(lang);
    }

    // Update language selector UI
    this.updateLanguageSelector();
  },

  /**
   * Setup language selector dropdown
   */
  setupLanguageSelector() {
    const selectors = document.querySelectorAll('.lang-selector');

    selectors.forEach(selector => {
      const options = selector.querySelectorAll('.lang-option');

      options.forEach(option => {
        option.addEventListener('click', (e) => {
          e.preventDefault();
          const lang = option.getAttribute('data-lang');
          this.switchLanguage(lang);
        });
      });
    });

    this.updateLanguageSelector();
  },

  /**
   * Update language selector UI to reflect current language
   */
  updateLanguageSelector() {
    const flags = {};
    const names = {};
    this.supportedLangs.forEach(code => {
      const meta = this.langMeta[code];
      flags[code] = meta ? meta.flag : '🏳️';
      names[code] = code.toUpperCase();
    });

    // Update button text
    const buttons = document.querySelectorAll('.lang-btn');
    buttons.forEach(btn => {
      const flagEl = btn.querySelector('.lang-flag');
      const textEl = btn.querySelector('.lang-text');

      if (flagEl) flagEl.textContent = flags[this.currentLang];
      if (textEl) textEl.textContent = names[this.currentLang];
    });

    // Update active state on options
    const options = document.querySelectorAll('.lang-option');
    options.forEach(option => {
      const lang = option.getAttribute('data-lang');
      option.classList.toggle('active', lang === this.currentLang);

      const checkmark = option.querySelector('.lang-check');
      if (checkmark) {
        checkmark.style.display = lang === this.currentLang ? 'block' : 'none';
      }
    });
  },

  /**
   * Get current language code
   */
  getLang() {
    return this.currentLang;
  },

  /**
   * Get Intl locale string for current language
   */
  getLocale() {
    const knownLocales = { tr: 'tr-TR', en: 'en-US', de: 'de-DE', fr: 'fr-FR', ar: 'ar-SA', ku: 'ku-TR', ru: 'ru-RU', es: 'es-ES', it: 'it-IT', nl: 'nl-NL', pt: 'pt-PT', ja: 'ja-JP', zh: 'zh-CN', ko: 'ko-KR', sv: 'sv-SE', az: 'az-AZ' };
    const lang = this.currentLang;
    return knownLocales[lang] || (lang + '-' + lang.toUpperCase());
  },

  /**
   * Format date according to current locale
   */
  formatDate(dateString) {
    const locale = this.getLocale();
    return new Intl.DateTimeFormat(locale, {
      year: 'numeric',
      month: 'long',
      day: 'numeric'
    }).format(new Date(dateString));
  },

  /**
   * Format currency
   */
  formatCurrency(amount) {
    const locale = this.getLocale();
    return new Intl.NumberFormat(locale, {
      style: 'currency',
      currency: 'TRY',
      minimumFractionDigits: 0,
      maximumFractionDigits: 0
    }).format(amount);
  }
};

// Export for use in other modules
window.i18n = i18n;
