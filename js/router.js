/**
 * Router Module - Centralized route management with i18n support
 * Manages clean URLs and language-specific routes
 */

const router = {
    // Route definitions: page name → { lang: slug }
    routes: {
        index: { tr: '/', en: '/', de: '/' },
        products: { tr: '/urunler', en: '/products', de: '/produkte' },
        about: { tr: '/hakkimizda', en: '/about', de: '/ueber-uns' },
        references: { tr: '/referanslar', en: '/references', de: '/referenzen' },
        contact: { tr: '/iletisim', en: '/contact', de: '/kontakt' },
        summary: { tr: '/siparis', en: '/summary', de: '/zusammenfassung' },
        privacy: { tr: '/gizlilik', en: '/privacy', de: '/datenschutz' },
        terms: { tr: '/kullanim-sartlari', en: '/terms', de: '/agb' },
    },

    /**
     * Get the current page name from URL path
     * Checks all language routes to find a match
     */
    getPageFromPath(path) {
        // Normalize: remove trailing slash and leading slash
        if (!path) path = window.location.pathname;
        const cleanPath = path.replace(/\/$/, '') || '/';

        // Check each route in all languages
        for (const [page, langs] of Object.entries(this.routes)) {
            for (const [lang, slug] of Object.entries(langs)) {
                if (slug === cleanPath) {
                    return page;
                }
            }
        }

        // Fallback: try to extract from filename (for .html direct access)
        const filename = cleanPath.split('/').pop().replace('.html', '') || 'index';
        if (this.routes[filename]) {
            return filename;
        }

        return 'index';
    },

    /**
     * Get the URL for a given page in the specified (or current) language
     * @param {string} page - Page name (e.g., 'products', 'about')
     * @param {string} [lang] - Language code; defaults to current i18n language
     * @returns {string} The URL path
     */
    getUrl(page, lang) {
        if (!lang) {
            lang = (window.i18n && i18n.currentLang) || localStorage.getItem('lang') || 'tr';
        }

        const route = this.routes[page];
        if (!route) {
            console.warn(`Route not found for page: ${page}`);
            return '/';
        }

        return route[lang] || route['tr'] || '/';
    },

    /**
     * Get URL with query parameters preserved
     * @param {string} page - Page name
     * @param {Object} [params] - Additional query params
     * @param {string} [lang] - Language code
     * @returns {string} Full URL with query string
     */
    getUrlWithParams(page, params = {}, lang) {
        let url = this.getUrl(page, lang);
        const searchParams = new URLSearchParams();

        for (const [key, value] of Object.entries(params)) {
            if (value !== null && value !== undefined) {
                searchParams.set(key, value);
            }
        }

        const queryString = searchParams.toString();
        if (queryString) {
            url += '?' + queryString;
        }

        return url;
    },

    /**
     * Navigate to the same page in a different language
     * @param {string} newLang - Target language code
     */
    navigateToLang(newLang) {
        const currentPage = this.getPageFromPath();
        const newUrl = this.getUrl(currentPage, newLang);

        // Preserve query parameters (except lang)
        const currentParams = new URLSearchParams(window.location.search);
        currentParams.delete('lang');

        const queryString = currentParams.toString();
        const fullUrl = queryString ? `${newUrl}?${queryString}` : newUrl;

        if (window.location.pathname !== newUrl) {
            window.location.href = fullUrl;
        } else {
            // Same URL, just update state
            history.replaceState({}, '', fullUrl);
        }
    }
};

// Export for global use
window.router = router;
