<?php
/**
 * Admin Panel Configuration
 * Veritabanı bağlantısı, sabit tanımları ve OWASP güvenlik ayarları
 * 
 * OWASP Top 10 Coverage:
 *   A01 - Broken Access Control → auth_require(), role-based access
 *   A02 - Cryptographic Failures → bcrypt, HTTPS-only cookies, secure session
 *   A03 - Injection → PDO prepared statements only
 *   A04 - Insecure Design → defense in depth, multi-layer validation
 *   A05 - Security Misconfiguration → strict defaults, error hiding
 *   A06 - Vulnerable Components → zero third-party dependencies
 *   A07 - Auth Failures → brute-force, lockout, session fingerprint
 *   A08 - Data Integrity → CSRF tokens, JSON schema validation
 *   A09 - Security Logging → login_logs, security_events tables
 *   A10 - SSRF → no outbound HTTP, all data from DB/files
 */

// ── Hata Yönetimi (A05: Security Misconfiguration) ──
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', dirname(dirname(__DIR__)) . '/data/error.log');
error_reporting(E_ALL);

// Zaman dilimi
date_default_timezone_set('Europe/Istanbul');

// ── Session Güvenliği (A02, A07) ──
ini_set('session.cookie_httponly', 1);
// HTTPS otomatik algıla — HTTP'de çalışabilsin, HTTPS'te güvenli olsun
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || 
           (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ||
           (!empty($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
ini_set('session.cookie_secure', $isHttps ? 1 : 0);
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_samesite', 'Lax'); // Strict → Lax (logout redirect uyumu için)
ini_set('session.use_only_cookies', 1);
ini_set('session.use_trans_sid', 0);
ini_set('session.sid_length', 48);
ini_set('session.sid_bits_per_character', 6);
ini_set('session.gc_maxlifetime', 1800);

// ── Temel Yollar ──
define('ADMIN_ROOT', dirname(__DIR__));
define('SITE_ROOT', dirname(ADMIN_ROOT));

// Hosting yapısına göre yol belirleme:
// Subdomain deploy'da uploads ve data admin klasörü altında olmalı
// Lokal geliştirmede SITE_ROOT altında da olabilir (geriye uyumluluk)
define('DATA_DIR', is_dir(ADMIN_ROOT . '/data') ? ADMIN_ROOT . '/data' : SITE_ROOT . '/data');
define('DB_PATH', DATA_DIR . '/pastane.db');
define('UPLOADS_DIR', ADMIN_ROOT . '/uploads');

// ── Güvenlik Sabitleri ──
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_DURATION', 15 * 60);          // 15 dakika
define('SESSION_LIFETIME', 30 * 60);          // 30 dakika
define('CSRF_TOKEN_LIFETIME', 3600);          // 1 saat
// Session fingerprint salt — env > persistent file > auto-generate (KRTK-3)
$_envSalt = getenv('SESSION_FINGERPRINT_SALT');
if ($_envSalt) {
    define('SESSION_FINGERPRINT_SALT', $_envSalt);
} else {
    $_saltFile = DATA_DIR . '/.session_salt';
    if (file_exists($_saltFile)) {
        define('SESSION_FINGERPRINT_SALT', trim(file_get_contents($_saltFile)));
    } else {
        $_autoSalt = bin2hex(random_bytes(32));
        @file_put_contents($_saltFile, $_autoSalt);
        define('SESSION_FINGERPRINT_SALT', $_autoSalt);
    }
}
unset($_envSalt, $_saltFile, $_autoSalt);

// ── Şifre Politikası (A07) ──
define('PASSWORD_MIN_LENGTH', 8);
define('PASSWORD_REQUIRE_UPPERCASE', true);
define('PASSWORD_REQUIRE_LOWERCASE', true);
define('PASSWORD_REQUIRE_NUMBER', true);
define('PASSWORD_REQUIRE_SPECIAL', false); // İsteğe bağlı

// ── Dosya Yükleme Sabitleri ──
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5MB
define('ALLOWED_MIME_TYPES', [
    'image/jpeg',
    'image/png',
    'image/webp',
    'image/svg+xml',
    'image/gif'
]);
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'webp', 'svg', 'gif']);

// ── Site Bilgileri ──
define('SITE_NAME', 'Öz Diyarbakır Pastanesi');
define('SITE_DOMAIN', 'ozdiyarbakirpastanesi.com');
define('ADMIN_VERSION', '2.0.0');

// ── Desteklenen Diller (varsayılan — DB'den güncellenebilir) ──
define('DEFAULT_SUPPORTED_LANGS', ['tr', 'en', 'de']);
define('DEFAULT_LANG', 'tr');

// Dil bilgileri (bayrak, isim)
define('LANG_META', [
    'tr' => ['flag' => '🇹🇷', 'name' => 'Türkçe', 'native' => 'Türkçe'],
    'en' => ['flag' => '🇬🇧', 'name' => 'İngilizce', 'native' => 'English'],
    'de' => ['flag' => '🇩🇪', 'name' => 'Almanca', 'native' => 'Deutsch'],
    'fr' => ['flag' => '🇫🇷', 'name' => 'Fransızca', 'native' => 'Français'],
    'ar' => ['flag' => '🇸🇦', 'name' => 'Arapça', 'native' => 'العربية'],
    'ku' => ['flag' => '🟡', 'name' => 'Kürtçe', 'native' => 'Kurdî'],
    'ru' => ['flag' => '🇷🇺', 'name' => 'Rusça', 'native' => 'Русский'],
    'es' => ['flag' => '🇪🇸', 'name' => 'İspanyolca', 'native' => 'Español'],
    'it' => ['flag' => '🇮🇹', 'name' => 'İtalyanca', 'native' => 'Italiano'],
    'nl' => ['flag' => '🇳🇱', 'name' => 'Hollandaca', 'native' => 'Nederlands'],
    'pt' => ['flag' => '🇵🇹', 'name' => 'Portekizce', 'native' => 'Português'],
    'ja' => ['flag' => '🇯🇵', 'name' => 'Japonca', 'native' => '日本語'],
    'zh' => ['flag' => '🇨🇳', 'name' => 'Çince', 'native' => '中文'],
    'ko' => ['flag' => '🇰🇷', 'name' => 'Korece', 'native' => '한국어'],
    'sv' => ['flag' => '🇸🇪', 'name' => 'İsveççe', 'native' => 'Svenska'],
    'az' => ['flag' => '🇦🇿', 'name' => 'Azerbaycanca', 'native' => 'Azərbaycan'],
]);

/**
 * Desteklenen dilleri getir (DB'den öncelikli, yoksa varsayılan)
 * DB henüz hazır olmadan çağrılırsa varsayılanı döndürür
 */
function get_supported_langs(): array {
    static $langs = null;
    if ($langs !== null) return $langs;
    
    try {
        $db = get_db();
        $row = $db->query("SELECT value FROM settings WHERE key = 'supported_langs'")->fetch();
        if ($row && !empty($row['value'])) {
            $decoded = json_decode($row['value'], true);
            if (is_array($decoded) && !empty($decoded)) {
                $langs = $decoded;
                return $langs;
            }
        }
    } catch (\Exception $e) {
        // DB henüz hazır değil — varsayılanı kullan
    }
    
    $langs = DEFAULT_SUPPORTED_LANGS;
    return $langs;
}

// Geriye uyumluluk
if (!defined('SUPPORTED_LANGS')) {
    define('SUPPORTED_LANGS', get_supported_langs());
}

/**
 * DB satırından çok dilli alan oluştur
 * Örnek: build_multilang_field($row, 'name') → ['tr' => 'Baklava', 'en' => 'Baklava', 'de' => '']
 * Falling back to TR value if translation is empty
 */
function build_multilang_field(array $row, string $field, string $fallback = ''): array {
    $langs = get_supported_langs();
    $result = [];
    $trValue = $row[$field . '_tr'] ?? $fallback;
    foreach ($langs as $lang) {
        $value = $row[$field . '_' . $lang] ?? '';
        $result[$lang] = ($value !== '') ? $value : $trValue;
    }
    return $result;
}

// ── Varsayılan Admin (ilk kurulumda) ──
define('DEFAULT_ADMIN_USER', getenv('ADMIN_USER') ?: 'admin');
// İlk girişte must_change_password = 1 → şifre değiştirmek zorunlu
define('DEFAULT_ADMIN_PASS', getenv('ADMIN_PASS') ?: 'ChangeMe1');

// ── Rate Limiting ──
define('RATE_LIMIT_LOGIN', 10);         // Dakikada maks login denemesi (IP bazlı)
define('RATE_LIMIT_API', 30);           // Dakikada maks API isteği
define('RATE_LIMIT_PASSWORD_RESET', 3); // Dakikada maks şifre sıfırlama

/**
 * Veritabanı bağlantısını al (Singleton)
 * A03: PDO ile prepared statements zorunlu
 */
function get_db(): PDO {
    static $db = null;
    if ($db === null) {
        $dir = dirname(DB_PATH);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        
        $db = new PDO('sqlite:' . DB_PATH);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        // A03: Emulated prepares kapalı — gerçek parametre binding
        $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $db->exec('PRAGMA journal_mode=WAL');
        $db->exec('PRAGMA foreign_keys=ON');
    }
    return $db;
}

/**
 * Şifre güçlülük doğrulama (A07)
 */
function validate_password_strength(string $password): array {
    $errors = [];
    
    if (strlen($password) < PASSWORD_MIN_LENGTH) {
        $errors[] = 'Şifre en az ' . PASSWORD_MIN_LENGTH . ' karakter olmalı.';
    }
    if (PASSWORD_REQUIRE_UPPERCASE && !preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Şifre en az bir büyük harf içermeli.';
    }
    if (PASSWORD_REQUIRE_LOWERCASE && !preg_match('/[a-z]/', $password)) {
        $errors[] = 'Şifre en az bir küçük harf içermeli.';
    }
    if (PASSWORD_REQUIRE_NUMBER && !preg_match('/[0-9]/', $password)) {
        $errors[] = 'Şifre en az bir rakam içermeli.';
    }
    if (PASSWORD_REQUIRE_SPECIAL && !preg_match('/[^a-zA-Z0-9]/', $password)) {
        $errors[] = 'Şifre en az bir özel karakter içermeli.';
    }
    
    // Yaygın zayıf şifreler
    $commonPasswords = ['password', '12345678', 'qwerty', 'admin123', 'letmein', 'welcome', 'abc12345'];
    if (in_array(strtolower($password), $commonPasswords)) {
        $errors[] = 'Bu şifre çok yaygın, lütfen daha güçlü bir şifre seçin.';
    }
    
    return $errors;
}

/**
 * Session fingerprint oluştur (A07: Session hijacking koruması)
 * NOT: Sadece User-Agent kullanılır. HTTP_ACCEPT header'ı GET ve POST
 * isteklerinde farklılık gösterebilir (CDN/proxy katmanları tarafından),
 * bu da fingerprint mismatch'e ve sahte "session expired" hatalarına yol açar.
 */
function generate_session_fingerprint(): string {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    return hash('sha256', SESSION_FINGERPRINT_SALT . $ua);
}
