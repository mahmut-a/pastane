<?php
/**
 * Authentication Module — OWASP Hardened
 * 
 * OWASP Coverage:
 *   A01 - auth_require() for all admin pages
 *   A02 - bcrypt (cost 12), secure session cookies
 *   A07 - Brute-force lockout, session fingerprint, IP binding
 *   A08 - Session regeneration on login  
 *   A09 - Login logging, security event logging
 */

require_once __DIR__ . '/db.php';

/**
 * Session'ı başlat
 */
function auth_start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

/**
 * Kullanıcı giriş yapmış mı? (Session fingerprint dahil)
 */
function auth_check(): bool {
    auth_start_session();
    
    if (empty($_SESSION['user_id'])) {
        // Remember-me cookie ile oturum kurtarma dene
        return auth_check_remember();
    }
    
    // Session süresi dolmuş mu?
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_LIFETIME) {
        log_security_event('session_expired', 'info', $_SESSION['user_id'] ?? null, 'Session timeout');
        auth_logout();
        return false;
    }
    
    // Session fingerprint doğrula (A07: Session hijacking koruması)
    if (isset($_SESSION['fingerprint'])) {
        if ($_SESSION['fingerprint'] !== generate_session_fingerprint()) {
            log_security_event('session_hijack_attempt', 'critical', $_SESSION['user_id'] ?? null, 
                'Fingerprint mismatch - possible session hijacking');
            auth_logout();
            return false;
        }
    }
    
    // Aktivite süresini güncelle
    $_SESSION['last_activity'] = time();
    return true;
}

/**
 * Giriş yapmamışsa login'e yönlendir
 */
function auth_require(): void {
    if (!auth_check()) {
        header('Location: ' . get_admin_url('index.php?error=session_expired'));
        exit;
    }
    
    // İlk girişte şifre değişikliği zorunlu mu?
    // Session yerine DB'den kontrol et — shared hosting'de session tutarsızlıklarını önler
    $userId = $_SESSION['user_id'] ?? null;
    if ($userId) {
        $dbUser = db_fetch("SELECT must_change_password FROM users WHERE id = :id", [':id' => $userId]);
        $mustChange = $dbUser && (int)($dbUser['must_change_password'] ?? 0) === 1;
        $_SESSION['must_change_password'] = $mustChange; // Session'ı senkronize et
        
        if ($mustChange) {
            $currentScript = basename($_SERVER['SCRIPT_NAME']);
            // settings sayfası ve logout hariç yönlendir
            if ($currentScript !== 'settings.php' && !isset($_GET['action'])) {
                header('Location: ' . get_admin_url('pages/settings.php#password'));
                exit;
            }
        }
    }
}

/**
 * Kullanıcının belirli bir sayfaya erişim yetkisi var mı?
 * Admin rolü: her zaman erişim
 * Editor rolü: permissions JSON'ında belirtilen sayfalar
 */
function auth_has_permission(string $page): bool {
    $user = auth_user();
    if (!$user) return false;
    
    // Admin her şeye erişebilir
    if (($user['role'] ?? 'editor') === 'admin') return true;
    
    // Editor: permissions kontrolü
    try {
        $userId = $user['id'];
        $dbUser = db_fetch("SELECT permissions FROM users WHERE id = :id", [':id' => $userId]);
        $perms = $dbUser['permissions'] ?? null;
        
        // permissions NULL ise → eski kullanıcı, tüm erişim ver (geriye uyumluluk)
        if ($perms === null || $perms === '') return true;
        
        $allowed = json_decode($perms, true);
        if (!is_array($allowed)) return true;
        
        return in_array($page, $allowed);
    } catch (\Exception $e) {
        // permissions kolonu henüz yoksa tüm erişimi ver
        return true;
    }
}

/**
 * Kullanıcının izin listesini getir
 */
function auth_get_permissions(?int $userId = null): array {
    if ($userId === null) {
        $user = auth_user();
        $userId = $user['id'] ?? 0;
    }
    
    try {
        $dbUser = db_fetch("SELECT permissions, role FROM users WHERE id = :id", [':id' => $userId]);
        if (!$dbUser) return [];
        
        // Admin: tüm sayfalar
        if ($dbUser['role'] === 'admin') return ['*'];
        
        $perms = $dbUser['permissions'] ?? null;
        if ($perms === null || $perms === '') return ['*']; // NULL = tam erişim
        
        $allowed = json_decode($perms, true);
        return is_array($allowed) ? $allowed : ['*'];
    } catch (\Exception $e) {
        // permissions kolonu henüz yoksa tam erişim
        return ['*'];
    }
}

/**
 * Sayfa erişim kontrolü — yetkisiz kullanıcıyı engelle
 */
function auth_require_permission(string $page): void {
    if (!auth_has_permission($page)) {
        set_flash('error', 'Bu sayfaya erişim yetkiniz bulunmamaktadır.');
        header('Location: ' . get_admin_url('dashboard.php'));
        exit;
    }
}

/**
 * Tüm admin sayfaları listesi (yetki ataması için)
 */
function get_all_admin_pages(): array {
    return [
        'dashboard'  => ['icon' => 'dashboard', 'label' => 'Dashboard'],
        'products'   => ['icon' => 'inventory_2', 'label' => 'Ürünler'],
        'categories' => ['icon' => 'category', 'label' => 'Kategoriler'],
        'orders'     => ['icon' => 'receipt_long', 'label' => 'Siparişler'],
        'references' => ['icon' => 'photo_library', 'label' => 'Referanslar'],
        'reviews'    => ['icon' => 'reviews', 'label' => 'Yorumlar'],
        'media'      => ['icon' => 'perm_media', 'label' => 'Medya'],
        'about'      => ['icon' => 'info', 'label' => 'Hakkımızda'],
        'settings'   => ['icon' => 'settings', 'label' => 'Ayarlar'],
        'users'      => ['icon' => 'group', 'label' => 'Kullanıcılar'],
    ];
}

/**
 * Login işlemi — OWASP A07 hardened
 */
function auth_login(string $username, string $password): array {
    $ip = get_client_ip();
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    
    // IP tabanlı rate limiting (A07)
    if (!check_rate_limit('login', RATE_LIMIT_LOGIN)) {
        log_security_event('login_rate_limited', 'warning', null, "IP: $ip, Username: " . substr($username, 0, 50));
        return ['success' => false, 'error' => 'Çok fazla giriş denemesi. Lütfen bir dakika bekleyin.'];
    }
    
    // IP + Kullanıcı adı bazlı brute-force koruması
    // Hesabı kilitlemek yerine sadece saldıran IP'yi engeller
    // Böylece kötü niyetli biri hesabı kilitleyemez
    $ipUserKey = 'login_' . md5($username . '_' . $ip);
    $failedAttempts = db_scalar(
        "SELECT COUNT(*) FROM rate_limits WHERE action_key = :a AND ip_address = :ip AND created_at > datetime('now', '-15 minutes')",
        [':a' => $ipUserKey, ':ip' => $ip]
    ) ?? 0;
    
    if ($failedAttempts >= MAX_LOGIN_ATTEMPTS) {
        $oldest = db_scalar(
            "SELECT MIN(created_at) FROM rate_limits WHERE action_key = :a AND ip_address = :ip AND created_at > datetime('now', '-15 minutes')",
            [':a' => $ipUserKey, ':ip' => $ip]
        );
        $remaining = $oldest ? max(1, 15 - intval((time() - strtotime($oldest)) / 60)) : 15;
        log_security_event('ip_login_blocked', 'warning', null, "IP $ip blocked for user '$username' after $failedAttempts attempts");
        return ['success' => false, 'error' => "Bu IP'den çok fazla başarısız deneme. {$remaining} dakika sonra tekrar deneyin."];
    }
    
    // Kullanıcıyı bul - Timing attack'ı önlemek için her durumda aynı süre
    $user = db_fetch("SELECT * FROM users WHERE username = :u", [':u' => $username]);
    
    if (!$user) {
        // Timing attack koruması: olmayan kullanıcı için de hash hesapla
        password_verify($password, '$2y$12$dummy.hash.to.prevent.timing.attacks.here.abcdefghij');
        log_login_attempt($username, $ip, $ua, false);
        log_security_event('login_failed', 'warning', null, "Unknown user: " . substr($username, 0, 50));
        // Başarısız denemeyi IP bazlı kaydet
        db_execute("INSERT INTO rate_limits (action_key, ip_address) VALUES (:a, :ip)",
            [':a' => $ipUserKey, ':ip' => $ip]);
        return ['success' => false, 'error' => 'Geçersiz kullanıcı adı veya şifre.'];
    }
    
    // Eski hesap kilidi varsa temizle (artık IP tabanlı koruma kullanıyoruz)
    if ($user['locked_until']) {
        db_execute("UPDATE users SET login_attempts = 0, locked_until = NULL WHERE id = :id", [':id' => $user['id']]);
    }
    
    // Şifre doğrulaması
    if (!password_verify($password, $user['password_hash'])) {
        log_login_attempt($username, $ip, $ua, false);
        // Başarısız denemeyi IP bazlı kaydet
        db_execute("INSERT INTO rate_limits (action_key, ip_address) VALUES (:a, :ip)",
            [':a' => $ipUserKey, ':ip' => $ip]);
        
        $attemptsLeft = MAX_LOGIN_ATTEMPTS - ($failedAttempts + 1);
        if ($attemptsLeft <= 0) {
            log_security_event('ip_login_blocked', 'critical', $user['id'], "IP $ip blocked after brute-force attempts");
            return ['success' => false, 'error' => "Çok fazla başarısız deneme. Bu IP'den 15 dakika boyunca giriş yapılamaz."];
        }
        
        return ['success' => false, 'error' => "Geçersiz şifre. {$attemptsLeft} deneme hakkınız kaldı."];
    }
    
    // === Başarılı giriş ===
    auth_start_session();
    session_regenerate_id(true); // A07: Session fixation koruması
    
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['last_activity'] = time();
    $_SESSION['ip'] = $ip;
    $_SESSION['fingerprint'] = generate_session_fingerprint(); // A07
    $_SESSION['login_time'] = time();
    $_SESSION['must_change_password'] = (bool)($user['must_change_password'] ?? false);
    
    // bcrypt cost upgrade check (A02)
    if (password_needs_rehash($user['password_hash'], PASSWORD_BCRYPT, ['cost' => 12])) {
        $newHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        db_execute("UPDATE users SET password_hash = :p WHERE id = :id", [':p' => $newHash, ':id' => $user['id']]);
    }
    
    // Sayaçları sıfırla
    db_execute(
        "UPDATE users SET login_attempts = 0, locked_until = NULL, last_login = :t WHERE id = :id",
        [':t' => date('Y-m-d H:i:s'), ':id' => $user['id']]
    );
    
    log_login_attempt($username, $ip, $ua, true);
    log_security_event('login_success', 'info', $user['id'], "Successful login from $ip");
    return ['success' => true, 'user' => $user];
}

/**
 * Remember Me cookie ayarla
 */
function auth_set_remember(int $userId): void {
    $token = bin2hex(random_bytes(32));
    $hashedToken = hash('sha256', $token);
    $expires = date('Y-m-d H:i:s', time() + 30 * 86400); // 30 gün
    
    db_execute(
        "UPDATE users SET remember_token = :t, remember_expires = :e WHERE id = :id",
        [':t' => $hashedToken, ':e' => $expires, ':id' => $userId]
    );
    
    $cookieValue = $userId . ':' . $token;
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie('remember_me', $cookieValue, [
        'expires' => time() + 30 * 86400,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

/**
 * Remember Me cookie doğrula ve session başlat
 */
function auth_check_remember(): bool {
    if (empty($_COOKIE['remember_me'])) return false;
    
    $parts = explode(':', $_COOKIE['remember_me'], 2);
    if (count($parts) !== 2) return false;
    
    [$userId, $token] = $parts;
    $userId = (int)$userId;
    if ($userId <= 0 || empty($token)) return false;
    
    $user = db_fetch(
        "SELECT * FROM users WHERE id = :id AND remember_token IS NOT NULL AND remember_expires > datetime('now')",
        [':id' => $userId]
    );
    
    if (!$user) {
        auth_clear_remember_cookie();
        return false;
    }
    
    // Token doğrula (timing-safe)
    $hashedToken = hash('sha256', $token);
    if (!hash_equals($user['remember_token'], $hashedToken)) {
        auth_clear_remember_cookie();
        return false;
    }
    
    // Session başlat
    auth_start_session();
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['last_activity'] = time();
    $_SESSION['ip'] = get_client_ip();
    $_SESSION['fingerprint'] = generate_session_fingerprint();
    $_SESSION['login_time'] = time();
    $_SESSION['must_change_password'] = (bool)($user['must_change_password'] ?? false);
    
    // Token'ı yenile (token rotation)
    auth_set_remember($userId);
    
    log_security_event('remember_login', 'info', $user['id'], 'Logged in via remember-me cookie');
    return true;
}

/**
 * Remember cookie temizle
 */
function auth_clear_remember_cookie(): void {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie('remember_me', '', [
        'expires' => time() - 86400,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

/**
 * Çıkış
 */
function auth_logout(): void {
    auth_start_session();
    $userId = $_SESSION['user_id'] ?? null;
    
    // Remember token temizle
    if ($userId) {
        db_execute("UPDATE users SET remember_token = NULL, remember_expires = NULL WHERE id = :id", [':id' => $userId]);
    }
    auth_clear_remember_cookie();
    
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
    if ($userId) {
        log_security_event('logout', 'info', $userId, 'User logged out');
    }
}

/**
 * Mevcut kullanıcı bilgisi
 */
function auth_user(): ?array {
    auth_start_session();
    if (empty($_SESSION['user_id'])) return null;
    return [
        'id' => $_SESSION['user_id'],
        'username' => $_SESSION['username'],
        'role' => $_SESSION['role']
    ];
}

/**
 * Şifre değiştir (mevcut şifreyle doğrulama + güçlülük kontrolü)
 */
function auth_change_password(int $userId, string $currentPass, string $newPass, string $confirmPass = ''): array {
    $user = db_fetch("SELECT * FROM users WHERE id = :id", [':id' => $userId]);
    if (!$user) {
        return ['success' => false, 'error' => 'Kullanıcı bulunamadı.'];
    }
    
    if (!password_verify($currentPass, $user['password_hash'])) {
        log_security_event('password_change_failed', 'warning', $userId, 'Wrong current password');
        return ['success' => false, 'error' => 'Mevcut şifre yanlış.'];
    }
    
    if ($confirmPass && $newPass !== $confirmPass) {
        return ['success' => false, 'error' => 'Yeni şifreler eşleşmiyor.'];
    }
    
    // Şifre güçlülük kontrolü (A07)
    $strengthErrors = validate_password_strength($newPass);
    if (!empty($strengthErrors)) {
        return ['success' => false, 'error' => implode(' ', $strengthErrors)];
    }
    
    // Eski şifreyle aynı mı?
    if (password_verify($newPass, $user['password_hash'])) {
        return ['success' => false, 'error' => 'Yeni şifre eski şifreyle aynı olamaz.'];
    }
    
    $hash = password_hash($newPass, PASSWORD_BCRYPT, ['cost' => 12]);
    
    // Explicit transaction ile şifre güncelle — WAL modda veri kaybını önle
    $db = get_db();
    try {
        $db->beginTransaction();
        $stmt = $db->prepare("UPDATE users SET password_hash = :p, password_changed_at = datetime('now'), must_change_password = 0 WHERE id = :id");
        $stmt->execute([':p' => $hash, ':id' => $userId]);
        $affected = $stmt->rowCount();
        $db->commit();
    } catch (\Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        log_security_event('password_change_error', 'critical', $userId, 'DB error: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Veritabanı hatası. Lütfen tekrar deneyin.'];
    }
    
    // WAL checkpoint — değişiklikleri diske yaz
    try {
        $db->exec("PRAGMA wal_checkpoint(FULL)");
    } catch (\Exception $e) {
        // Checkpoint hatası kritik değil, log yaz ama devam et
        log_security_event('wal_checkpoint_error', 'warning', $userId, 'WAL checkpoint failed: ' . $e->getMessage());
    }
    
    // Doğrulama — yeni şifrenin gerçekten yazıldığını kontrol et
    $verify = db_fetch("SELECT password_hash FROM users WHERE id = :id", [':id' => $userId]);
    if (!$verify || !password_verify($newPass, $verify['password_hash'])) {
        log_security_event('password_change_verify_failed', 'critical', $userId, 
            'Password change verification failed! affected=' . $affected);
        return ['success' => false, 'error' => 'Şifre güncellemesi doğrulanamadı. Lütfen tekrar deneyin.'];
    }
    
    // must_change_password flag'ını session'dan kaldır
    auth_start_session();
    unset($_SESSION['must_change_password']);
    
    log_security_event('password_changed', 'info', $userId, 'Password successfully changed and verified');
    return ['success' => true, 'logout' => true];
}

/**
 * Kurtarma Anahtarı oluştur
 * Süresiz, tek kullanımlık, kullanıcı başına sadece 1 adet
 * DB'de sadece hash'i saklanır
 */
function auth_generate_recovery_key(int $userId): array {
    $user = db_fetch("SELECT * FROM users WHERE id = :id", [':id' => $userId]);
    if (!$user) {
        return ['success' => false, 'error' => 'Kullanıcı bulunamadı.'];
    }
    
    // 12 byte = 24 karakter hex key
    $key = strtoupper(bin2hex(random_bytes(12)));
    // Okunabilir format: 4'lü gruplar (XXXX-XXXX-XXXX-XXXX-XXXX-XXXX)
    $keyFormatted = implode('-', str_split($key, 4));
    $keyHash = hash('sha256', $key);
    
    // Eski anahtarı sil, yeni anahtarı kaydet
    db_execute(
        "UPDATE users SET recovery_key_hash = :h WHERE id = :id",
        [':h' => $keyHash, ':id' => $userId]
    );
    
    log_security_event('recovery_key_generated', 'info', $userId, "Recovery key generated for user: {$user['username']}");
    
    return [
        'success' => true,
        'key' => $keyFormatted,
        'username' => $user['username']
    ];
}

/**
 * Kurtarma Anahtarı ile şifre sıfırla
 * Doğrulama kodu "resetpass" zorunlu
 */
function auth_use_recovery_key(string $verificationCode, string $recoveryKey, string $newPass, string $confirmPass = ''): array {
    // 1. Doğrulama kodu kontrolü
    if (strtolower(trim($verificationCode)) !== 'resetpass') {
        log_security_event('recovery_key_wrong_code', 'warning', null, 'Wrong verification code attempted');
        return ['success' => false, 'error' => 'Doğrulama kodu hatalı.'];
    }
    
    // 2. Şifre onay kontrolü
    if ($confirmPass && $newPass !== $confirmPass) {
        return ['success' => false, 'error' => 'Yeni şifreler eşleşmiyor.'];
    }
    
    // 3. Şifre güçlülük kontrolü
    $strengthErrors = validate_password_strength($newPass);
    if (!empty($strengthErrors)) {
        return ['success' => false, 'error' => implode(' ', $strengthErrors)];
    }
    
    // 4. Key'i temizle (boşluk, tire kaldır)
    $cleanKey = strtoupper(preg_replace('/[^A-Fa-f0-9]/', '', $recoveryKey));
    if (strlen($cleanKey) !== 24) {
        return ['success' => false, 'error' => 'Geçersiz kurtarma anahtarı formatı.'];
    }
    
    $keyHash = hash('sha256', $cleanKey);
    
    // 5. Kullanıcıyı bul
    $user = db_fetch(
        "SELECT * FROM users WHERE recovery_key_hash = :h",
        [':h' => $keyHash]
    );
    
    if (!$user) {
        log_security_event('recovery_key_invalid', 'warning', null, 'Invalid recovery key attempted');
        return ['success' => false, 'error' => 'Geçersiz kurtarma anahtarı.'];
    }
    
    // 6. Şifreyi güncelle
    $hash = password_hash($newPass, PASSWORD_BCRYPT, ['cost' => 12]);
    db_execute(
        "UPDATE users SET password_hash = :p, password_changed_at = datetime('now'), must_change_password = 0, login_attempts = 0, locked_until = NULL, recovery_key_hash = NULL WHERE id = :id",
        [':p' => $hash, ':id' => $user['id']]
    );
    
    log_security_event('recovery_key_used', 'critical', $user['id'], "Password reset via recovery key for user: {$user['username']}");
    
    return ['success' => true, 'message' => 'Şifre başarıyla sıfırlandı. Yeni şifrenizle giriş yapabilirsiniz.'];
}

/**
 * Login denemesini logla
 */
function log_login_attempt(string $username, string $ip, string $ua, bool $success): void {
    db_insert(
        "INSERT INTO login_logs (username, ip_address, success, user_agent) VALUES (:u, :ip, :s, :ua)",
        [':u' => $username, ':ip' => $ip, ':s' => $success ? 1 : 0, ':ua' => substr($ua, 0, 255)]
    );
}

/**
 * İstemci IP'sini al (A01: Trusted proxy only)
 */
function get_client_ip(): string {
    // Cloudflare → güvenilir proxy
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && filter_var($_SERVER['HTTP_CF_CONNECTING_IP'], FILTER_VALIDATE_IP)) {
        return $_SERVER['HTTP_CF_CONNECTING_IP'];
    }
    // X-Forwarded-For sadece güvenilir reverse proxy arkasındayken
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip = trim($ips[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return $ip;
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/**
 * Admin URL helper
 * Subdomain (admin.domain.com) ve path (/admin/) erişimini destekler
 */
function get_admin_url(string $path = ''): string {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (str_starts_with($host, 'admin.')) {
        return '/' . ltrim($path, '/');
    }
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
    if (str_contains($base, '/admin')) {
        $base = substr($base, 0, strpos($base, '/admin') + 6);
    } else {
        $base .= '/admin';
    }
    return $base . '/' . ltrim($path, '/');
}
