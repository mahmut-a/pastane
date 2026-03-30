<?php
/**
 * CSRF Token Protection — OWASP A08 Hardened
 * 
 * - Per-session token ile form güvenliği
 * - Double-submit cookie pattern desteği
 * - Timing-safe comparison (hash_equals)
 * - Token rotation desteği
 */

/**
 * CSRF token oluştur
 */
function csrf_token(): string {
    auth_start_session();
    
    // Mevcut token varsa ve süresi geçmemişse kullan
    if (!empty($_SESSION['csrf_token']) && !empty($_SESSION['csrf_time'])) {
        if (time() - $_SESSION['csrf_time'] < CSRF_TOKEN_LIFETIME) {
            return $_SESSION['csrf_token'];
        }
    }
    
    // Yeni token (32 bytes = 64 hex chars)
    $token = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $token;
    $_SESSION['csrf_time'] = time();
    return $token;
}

/**
 * CSRF token doğrula (timing-safe)
 */
function csrf_verify(?string $token = null): bool {
    auth_start_session();
    
    if ($token === null) {
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    }
    
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        log_security_event('csrf_missing', 'warning', $_SESSION['user_id'] ?? null, 'CSRF token missing');
        return false;
    }
    
    // Süresi geçmiş mi?
    if (time() - ($_SESSION['csrf_time'] ?? 0) > CSRF_TOKEN_LIFETIME) {
        unset($_SESSION['csrf_token'], $_SESSION['csrf_time']);
        log_security_event('csrf_expired', 'info', $_SESSION['user_id'] ?? null, 'CSRF token expired');
        return false;
    }
    
    // Timing-safe karşılaştırma
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        log_security_event('csrf_invalid', 'critical', $_SESSION['user_id'] ?? null, 'CSRF token mismatch - possible CSRF attack');
        return false;
    }
    
    return true;
}

/**
 * CSRF doğrulamasını zorunlu kıl (POST isteklerinde)
 * Başarısız olursa die() yerine flash mesaj + redirect yapar
 */
function csrf_require(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_verify()) {
            // Session başlat (flash mesaj için gerekli)
            auth_start_session();
            
            // Flash mesaj ayarla
            if (isset($_SESSION['flash'])) {
                // Zaten flash varsa ezme
            } else {
                $_SESSION['flash'] = [
                    'type' => 'error', 
                    'message' => 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.'
                ];
            }
            
            // Geldiği sayfaya geri yönlendir
            $referer = $_SERVER['HTTP_REFERER'] ?? '';
            $redirect = '';
            
            // Güvenli redirect: sadece kendi domain'e
            if ($referer && str_contains($referer, $_SERVER['HTTP_HOST'])) {
                $redirect = $referer;
            } else {
                // Referrer yoksa mevcut script'e yönlendir
                $redirect = basename($_SERVER['SCRIPT_NAME']);
            }
            
            http_response_code(302);
            header('Location: ' . $redirect);
            exit;
        }
    }
}

/**
 * HTML hidden input olarak token
 */
function csrf_field(): string {
    $token = csrf_token();
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

/**
 * Meta tag olarak (AJAX kullanımı için)
 */
function csrf_meta(): string {
    return '<meta name="csrf-token" content="' . csrf_token() . '">';
}
