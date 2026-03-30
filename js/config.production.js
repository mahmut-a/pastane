/**
 * Site Configuration — PRODUCTION
 * Custom Admin API ayarları ve site konfigürasyonu
 * 
 * NOT: config.js artık otomatik algılama kullanıyor.
 * Bu dosya geriye uyumluluk için korunuyor.
 * Canlıda config.js zaten doğru çalışır.
 */

// Geçerli domaini ve protokolü otomatik algıla
const _origin = window.location.origin;
const _basePath = window.location.pathname.includes('/html/') ? '/..' : '';

// Production: admin subdomain'de barındırılıyor
const _productionDomain = 'ozdiyarbakirpastanesi.com';
const _isProduction = window.location.hostname === _productionDomain || window.location.hostname === 'www.' + _productionDomain;
const _apiBase = _isProduction
    ? 'https://admin.' + _productionDomain + '/api'
    : _origin + _basePath + '/admin/api';

const CONFIG = {
    // Custom Admin API ayarları
    api: {
        // API base URL — production'da admin subdomain, lokalde /admin/api
        baseUrl: _apiBase,

        // Endpoints
        ordersEndpoint: _apiBase + '/orders.php',
        reviewsEndpoint: _apiBase + '/reviews.php'
    },

    // Site URL (frontend)
    siteUrl: _origin,

    // Üretim domaini
    productionDomain: _productionDomain,

    // Debug mode - console'a log yaz
    debug: false
};

// Export for use in other modules
window.CONFIG = CONFIG;

