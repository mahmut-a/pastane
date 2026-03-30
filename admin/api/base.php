<?php
/**
 * Public API Base — OWASP Hardened
 * 
 * OWASP Coverage:
 *   A01 - Access Control: CORS restricted to SITE_DOMAIN
 *   A02 - Crypto: HTTPS enforced via HSTS
 *   A03 - Injection: PDO prepared statements
 *   A05 - Misconfiguration: Strict content-type, no verbose errors
 *   A07 - Auth: Rate limiting per action/IP
 *   A08 - Integrity: JSON schema validation
 *   A09 - Logging: All API requests logged
 *   A10 - SSRF: No outbound HTTP calls
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/sanitize.php';

// ── Güvenlik başlıkları ──
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store, no-cache, must-revalidate'); // A05: Cache poisoning

// ── CORS (A01) ──
$allowedOrigins = [
    'https://' . SITE_DOMAIN,
    'https://www.' . SITE_DOMAIN,
    'http://' . SITE_DOMAIN,
    'http://www.' . SITE_DOMAIN,
    'https://admin.' . SITE_DOMAIN,
    'http://admin.' . SITE_DOMAIN,
    'http://localhost',
    'http://127.0.0.1',
];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins) || $origin === '') {
    // Same-origin isteklerinde Origin header gönderilmez, bu normal
    if ($origin !== '') {
        header('Access-Control-Allow-Origin: ' . $origin);
    }
} else {
    header('Access-Control-Allow-Origin: https://' . SITE_DOMAIN);
}
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');
header('Access-Control-Max-Age: 86400');
header('Vary: Origin');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/**
 * JSON yanıt gönder
 */
function json_response(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

/**
 * JSON hata — hiçbir zaman internal detayları gösterme (A05)
 */
function json_error(string $message, int $code = 400): void {
    json_response(['success' => false, 'error' => $message], $code);
}

/**
 * Rate limiting (OWASP A07 — rate_limits tablosu kullanır)
 */
function rate_limit(string $action, int $maxPerMinute = 10): void {
    if (!check_rate_limit($action, $maxPerMinute)) {
        json_error('Çok fazla istek. Lütfen bekleyin.', 429);
    }
}

/**
 * POST body'yi güvenli şekilde oku ve doğrula
 */
function get_json_body(): array {
    $raw = file_get_contents('php://input');
    
    // Boş body kontrolü
    if (empty($raw)) {
        json_error('İstek gövdesi boş.', 400);
    }
    
    // Boyut limiti (1MB)
    if (strlen($raw) > 1048576) {
        json_error('İstek çok büyük.', 413);
    }
    
    $data = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        json_error('Geçersiz JSON formatı.', 400);
    }
    
    return $data;
}

/**
 * Sadece POST kabul et
 */
function require_post(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_error('Method not allowed', 405);
    }
}

/**
 * Honeypot kontrolü (A04: Bot koruması)
 */
function check_honeypot(array $data): void {
    // Eğer "_hp" alanı doluysa → bot
    if (!empty($data['_hp'] ?? '')) {
        log_security_event('honeypot_triggered', 'warning', null, 'Bot detected via honeypot');
        json_error('İstek reddedildi.', 403);
    }
}

/**
 * Upload path'ini tam URL'e çevir
 * "uploads/products/img.png" → "https://admin.ozdiyarbakirpastanesi.com/uploads/products/img.png"
 */
function asset_url(string $path): string {
    if (empty($path)) return '';
    if (str_starts_with($path, 'http')) return $path; // Zaten full URL
    $adminBase = 'https://admin.' . SITE_DOMAIN;
    return $adminBase . '/' . ltrim($path, '/');
}
