/**
 * Data Service — API-based with static fallback
 * Tüm veriler admin panelindeki SQLite DB'den API ile gelir
 * API erişilemezse statik fallback veriler kullanılır
 */

const dataService = {
    cache: {},
    _cacheTTL: 5 * 60 * 1000, // 5 dakika
    _fallbackTTL: 30 * 1000,  // API yokken 30 saniye sonra tekrar dene

    /**
     * API base URL
     */
    getApiUrl(endpoint) {
        return CONFIG.api.baseUrl + '/' + endpoint;
    },

    /**
     * Genel API fetch (cache + fallback destekli)
     */
    async fetchApi(endpoint, cacheKey) {
        // Cache varsa döndür
        if (this.cache[cacheKey] && Date.now() - this.cache[cacheKey].ts < this._cacheTTL) {
            return this.cache[cacheKey].data;
        }

        try {
            const response = await fetch(this.getApiUrl(endpoint));
            if (!response.ok) throw new Error(`API error: ${response.status}`);
            const data = await response.json();
            this.cache[cacheKey] = { data, ts: Date.now() };
            return data;
        } catch (error) {
            console.warn(`API unavailable (${endpoint}), using fallback data.`);
            // Fallback veriyi döndür
            const fallback = this._getFallback(cacheKey);
            if (fallback) {
                this.cache[cacheKey] = { data: fallback, ts: Date.now() - this._cacheTTL + this._fallbackTTL };
            }
            return fallback;
        }
    },

    /**
     * Statik fallback veriler — API erişilemezken site çalışır
     */
    _getFallback(key) {
        const fallbacks = {
            info: {
                company: {
                    name: 'Öz Diyarbakır Pastanesi',
                    slogan: { tr: "Varto'nun Lezzet Durağı", en: "Varto's Taste Stop", de: "Vartos Geschmacksstopp" },
                    description: { tr: "1974'ten beri Varto'da yanınızdayız.", en: 'Since 1974 in Varto.', de: 'Seit 1974 in Varto.' },
                    founded: 1974,
                    domain: 'ozdiyarbakirpastanesi.com'
                },
                contact: {
                    address: {
                        street: 'Cumhuriyet Caddesi',
                        district: 'Varto',
                        city: 'Muş',
                        postalCode: '49600',
                        country: { tr: 'Türkiye', en: 'Turkey', de: 'Türkei' }
                    },
                    phone: '+90 436 711 22 33',
                    email: 'info@ozdiyarbakirpastanesi.com',
                    whatsapp: '+904367112233',
                    googleMapsUrl: '',
                    googleMapsEmbed: ''
                },
                social: { instagram: '', facebook: '', tiktok: '' },
                workingHours: {
                    isAlwaysOpen: false,
                    alwaysOpenText: { tr: '7/24 Açık', en: 'Open 24/7', de: '24/7 Geöffnet' },
                    schedule: [
                        { days: { tr: 'Pazartesi - Cuma', en: 'Mon - Fri', de: 'Mo - Fr' }, openTime: '08:00', closeTime: '22:00' },
                        { days: { tr: 'Cumartesi - Pazar', en: 'Sat - Sun', de: 'Sa - So' }, openTime: '09:00', closeTime: '23:00' }
                    ]
                },
                heroImages: { home: '', about: '', products: '', contact: '' },
                features: [
                    { icon: 'local_fire_department', title: { tr: 'Günlük Taze Üretim', en: 'Daily Fresh Production', de: 'Täglich Frisch' }, description: { tr: 'Her gün taptaze ürünlerle müşterilerimizi ağırlıyoruz.', en: 'We serve our customers with fresh products every day.', de: 'Wir servieren unseren Kunden jeden Tag frische Produkte.' } },
                    { icon: 'eco', title: { tr: 'Doğal Malzeme', en: 'Natural Ingredients', de: 'Natürliche Zutaten' }, description: { tr: 'Katkı maddesi kullanmadan, en doğal malzemelerle üretim yapıyoruz.', en: 'We produce with the most natural ingredients without additives.', de: 'Wir produzieren mit den natürlichsten Zutaten ohne Zusatzstoffe.' } },
                    { icon: 'workspace_premium', title: { tr: 'Usta Eller', en: 'Master Hands', de: 'Meisterhände' }, description: { tr: 'Yılların deneyimiyle, geleneksel tarifleri modern dokunuşlarla sunuyoruz.', en: 'With years of experience, we present traditional recipes with modern touches.', de: 'Mit jahrelanger Erfahrung präsentieren wir traditionelle Rezepte mit modernen Akzenten.' } }
                ],
                cta: {
                    title: { tr: 'Özel günleriniz için sipariş verin!', en: 'Order for your special occasions!', de: 'Bestellen Sie für Ihre besonderen Anlässe!' },
                    description: { tr: 'Doğum günü, nişan, düğün veya özel kutlamalarınız için kişiye özel pasta tasarımları yapıyoruz.', en: 'We design custom cakes for birthdays, engagements, weddings or special celebrations.', de: 'Wir entwerfen individuelle Kuchen für Geburtstage, Verlobungen, Hochzeiten oder besondere Feiern.' }
                },
                supportedLangs: [
                    { code: 'tr', flag: '🇹🇷', name: 'Türkçe', native: 'Türkçe' },
                    { code: 'en', flag: '🇬🇧', name: 'İngilizce', native: 'English' },
                    { code: 'de', flag: '🇩🇪', name: 'Almanca', native: 'Deutsch' }
                ],
                timeline: [],
                quote: null
            },
            categories: { categories: [] },
            products: { products: [] },
            references: { references: [], categories: [] }
        };
        return fallbacks[key] || null;
    },

    /**
     * Site bilgilerini getir
     */
    async getInfo() {
        const data = await this.fetchApi('info.php', 'info');
        return data;
    },

    /**
     * Kategorileri getir
     */
    async getCategories() {
        const data = await this.fetchApi('categories.php', 'categories');
        return data?.categories || [];
    },

    /**
     * Ürünleri getir
     */
    async getProducts() {
        const data = await this.fetchApi('products.php', 'products');
        return data?.products || [];
    },

    /**
     * Öne çıkan ürünleri getir
     */
    async getFeaturedProducts() {
        const products = await this.getProducts();
        return products.filter(p => p.featured || p.bestSeller);
    },

    /**
     * Kategoriye göre ürünleri getir
     */
    async getProductsByCategory(categoryId) {
        const products = await this.getProducts();
        if (categoryId === 'all') return products;
        return products.filter(p => p.categoryId === categoryId);
    },

    /**
     * Tek ürün getir
     */
    async getProduct(productId) {
        const products = await this.getProducts();
        return products.find(p => p.id === productId);
    },

    /**
     * Referansları getir
     */
    async getReferences() {
        const data = await this.fetchApi('references.php', 'references');
        return data?.references || [];
    },

    /**
     * Referans kategorilerini getir
     */
    async getReferenceCategories() {
        const data = await this.fetchApi('references.php', 'references');
        return data?.categories || [];
    },

    /**
     * Tek referans getir
     */
    async getReference(refId) {
        const refs = await this.getReferences();
        return refs.find(r => r.id === refId);
    },

    /**
     * Cache temizle
     */
    clearCache() {
        this.cache = {};
    }
};

// Export
window.dataService = dataService;

