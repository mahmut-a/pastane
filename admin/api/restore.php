<?php
/**
 * API — Yedek Geri Yükleme (Restore)
 * POST /admin/api/restore.php
 * 
 * Desteklenen formatlar:
 *   - .db dosyası → Sadece veritabanı geri yükle
 *   - .zip dosyası → Tam yedek geri yükle (DB + uploads + translations)
 * 
 * Güvenlik:
 *   - Sadece admin rolü
 *   - CSRF koruması
 *   - SQLite integrity check
 *   - Mevcut DB otomatik yedekleme (geri alınabilir)
 *   - Migration sistemi eski sürüm DB'leri otomatik günceller
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';

auth_start_session();
if (!auth_check()) {
    sendJson(401, ['error' => 'Yetkisiz erişim.']);
}

$user = auth_user();
if ($user['role'] !== 'admin') {
    sendJson(403, ['error' => 'Bu işlem için admin yetkisi gerekli.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(405, ['error' => 'Sadece POST desteklenir.']);
}

// CSRF doğrulama
if (!csrf_verify()) {
    sendJson(403, ['error' => 'CSRF doğrulaması başarısız.']);
}

// Dosya kontrolü
if (empty($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
    $errorMessages = [
        UPLOAD_ERR_INI_SIZE => 'Dosya php.ini limitini aşıyor.',
        UPLOAD_ERR_FORM_SIZE => 'Dosya form limitini aşıyor.',
        UPLOAD_ERR_PARTIAL => 'Dosya kısmen yüklendi.',
        UPLOAD_ERR_NO_FILE => 'Dosya seçilmedi.',
        UPLOAD_ERR_NO_TMP_DIR => 'Geçici klasör bulunamadı.',
        UPLOAD_ERR_CANT_WRITE => 'Dosya yazılamadı.',
    ];
    $code = $_FILES['backup_file']['error'] ?? UPLOAD_ERR_NO_FILE;
    sendJson(400, ['error' => $errorMessages[$code] ?? 'Dosya yükleme hatası.']);
}

$file = $_FILES['backup_file'];
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

// Boyut limiti: 100MB
if ($file['size'] > 100 * 1024 * 1024) {
    sendJson(400, ['error' => 'Dosya 100MB limitini aşıyor.']);
}

try {
    if ($ext === 'db') {
        $result = restoreDatabase($file['tmp_name']);
    } elseif ($ext === 'zip') {
        $result = restoreFullBackup($file['tmp_name']);
    } else {
        sendJson(400, ['error' => 'Desteklenmeyen dosya formatı. .db veya .zip dosyası yükleyin.']);
    }
    
    sendJson(200, $result);
} catch (Exception $e) {
    sendJson(500, ['error' => 'Geri yükleme hatası: ' . $e->getMessage()]);
}

// ═══════════════════════════════════════
// Fonksiyonlar
// ═══════════════════════════════════════

/**
 * Sadece veritabanını geri yükle
 */
function restoreDatabase(string $uploadedPath): array {
    // 1. Yüklenen DB'yi doğrula
    validateSqliteFile($uploadedPath);
    
    // 2. Mevcut DB'yi yedekle (güvenlik ağı)
    $autoBackupPath = createAutoBackup();
    
    // 3. Mevcut bağlantıyı kapat
    // PDO singleton'ı sıfırla — doğrudan erişemiyoruz, dosyayı değiştireceğiz
    
    // 4. DB dosyasını değiştir
    $dbPath = DB_PATH;
    
    // WAL ve SHM dosyalarını temizle
    @unlink($dbPath . '-wal');
    @unlink($dbPath . '-shm');
    
    // Yeni DB'yi kopyala
    if (!copy($uploadedPath, $dbPath)) {
        // Kopyalama başarısız → eski yedeği geri yükle
        if ($autoBackupPath && file_exists($autoBackupPath)) {
            copy($autoBackupPath, $dbPath);
        }
        throw new Exception('Veritabanı dosyası kopyalanamadı.');
    }
    
    // 5. Yeni DB'ye migration uygula (eski sürüm uyumluluğu)
    $migrationResult = applyMigrations($dbPath);
    
    log_restore_event('db', $autoBackupPath);
    
    return [
        'success' => true,
        'message' => 'Veritabanı başarıyla geri yüklendi.',
        'auto_backup' => basename($autoBackupPath),
        'migrations' => $migrationResult
    ];
}

/**
 * Tam yedek geri yükle (ZIP)
 */
function restoreFullBackup(string $uploadedPath): array {
    if (!class_exists('ZipArchive')) {
        throw new Exception('ZIP eklentisi yüklü değil.');
    }
    
    $zip = new ZipArchive();
    if ($zip->open($uploadedPath) !== TRUE) {
        throw new Exception('ZIP dosyası açılamadı.');
    }
    
    // ZIP içeriğini kontrol et
    $hasDb = false;
    $hasUploads = false;
    $hasMeta = false;
    
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if ($name === 'pastane.db') $hasDb = true;
        if (str_starts_with($name, 'uploads/')) $hasUploads = true;
        if ($name === 'backup_meta.json') $hasMeta = true;
    }
    
    if (!$hasDb) {
        $zip->close();
        throw new Exception('ZIP içinde pastane.db bulunamadı. Geçerli bir tam yedek dosyası yükleyin.');
    }
    
    // Geçici klasöre çıkar
    $tempDir = sys_get_temp_dir() . '/pastane_restore_' . uniqid();
    mkdir($tempDir, 0755, true);
    $zip->extractTo($tempDir);
    $zip->close();
    
    $results = ['db' => false, 'uploads' => 0, 'translations' => 0];
    
    try {
        // 1. DB geri yükle
        $dbFile = $tempDir . '/pastane.db';
        if (file_exists($dbFile)) {
            validateSqliteFile($dbFile);
            $autoBackupPath = createAutoBackup();
            
            @unlink(DB_PATH . '-wal');
            @unlink(DB_PATH . '-shm');
            
            if (!copy($dbFile, DB_PATH)) {
                if ($autoBackupPath && file_exists($autoBackupPath)) {
                    copy($autoBackupPath, DB_PATH);
                }
                throw new Exception('Veritabanı kopyalanamadı.');
            }
            
            $migrationResult = applyMigrations(DB_PATH);
            $results['db'] = true;
        }
        
        // 2. Uploads geri yükle
        $uploadsSource = $tempDir . '/uploads';
        if (is_dir($uploadsSource)) {
            $results['uploads'] = copyDir($uploadsSource, UPLOADS_DIR);
        }
        
        // 3. Translations geri yükle
        $translationsSource = $tempDir . '/translations';
        $translationsTarget = DATA_DIR . '/translations';
        if (is_dir($translationsSource)) {
            $results['translations'] = copyDir($translationsSource, $translationsTarget);
        }
        
    } finally {
        // Geçici klasörü temizle
        deleteDir($tempDir);
    }
    
    log_restore_event('full', $autoBackupPath ?? '');
    
    $msg = 'Tam yedek başarıyla geri yüklendi.';
    if ($results['db']) $msg .= ' DB geri yüklendi.';
    if ($results['uploads'] > 0) $msg .= " {$results['uploads']} görsel dosyası geri yüklendi.";
    if ($results['translations'] > 0) $msg .= " {$results['translations']} çeviri dosyası geri yüklendi.";
    
    return [
        'success' => true,
        'message' => $msg,
        'auto_backup' => isset($autoBackupPath) ? basename($autoBackupPath) : null,
        'migrations' => $migrationResult ?? [],
        'details' => $results
    ];
}

/**
 * SQLite dosyasını doğrula
 */
function validateSqliteFile(string $path): void {
    // 1. Magic bytes kontrolü (SQLite header)
    $header = file_get_contents($path, false, null, 0, 16);
    if (strpos($header, 'SQLite format 3') !== 0) {
        throw new Exception('Bu geçerli bir SQLite veritabanı dosyası değil.');
    }
    
    // 2. Dosyayı açıp integrity check yap
    try {
        $testDb = new PDO('sqlite:' . $path);
        $testDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        $result = $testDb->query("PRAGMA integrity_check")->fetchColumn();
        if ($result !== 'ok') {
            throw new Exception("Veritabanı bütünlük kontrolü başarısız: $result");
        }
        
        // 3. Temel tabloların varlığını kontrol et
        $tables = $testDb->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        $requiredTables = ['users', 'categories', 'products'];
        $missingTables = array_diff($requiredTables, $tables);
        
        if (!empty($missingTables)) {
            throw new Exception('Eksik tablolar: ' . implode(', ', $missingTables) . '. Bu bir pastane admin DB dosyası olmayabilir.');
        }
        
        $testDb = null; // Bağlantıyı kapat
    } catch (PDOException $e) {
        throw new Exception('Veritabanı açılamadı: ' . $e->getMessage());
    }
}

/**
 * Mevcut DB'nin otomatik yedeğini oluştur
 */
function createAutoBackup(): string {
    $backupDir = DATA_DIR . '/backups';
    if (!is_dir($backupDir)) {
        mkdir($backupDir, 0755, true);
    }
    
    $backupPath = $backupDir . '/auto_before_restore_' . date('Y-m-d_H-i-s') . '.db';
    
    if (file_exists(DB_PATH)) {
        // WAL modundaki verileri ana dosyaya yaz
        $db = get_db();
        $db->exec("PRAGMA wal_checkpoint(TRUNCATE)");
        
        copy(DB_PATH, $backupPath);
    }
    
    // Eski otomatik yedekleri temizle — son 5 tane tut
    $backups = glob($backupDir . '/auto_before_restore_*.db');
    if ($backups && count($backups) > 5) {
        sort($backups);
        $toDelete = array_slice($backups, 0, count($backups) - 5);
        foreach ($toDelete as $old) {
            @unlink($old);
        }
    }
    
    return $backupPath;
}

/**
 * Eski sürüm DB'lerine migration uygula
 */
function applyMigrations(string $dbPath): array {
    $applied = [];
    
    try {
        $db = new PDO('sqlite:' . $dbPath);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('PRAGMA journal_mode=WAL');
        $db->exec('PRAGMA foreign_keys=ON');
        
        // Migration 1: order_code kolonu
        try {
            $db->exec("ALTER TABLE orders ADD COLUMN order_code TEXT UNIQUE");
            $applied[] = 'order_code kolonu eklendi';
            
            // Mevcut siparişlere kod ata
            $existing = $db->query("SELECT id FROM orders WHERE order_code IS NULL")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($existing as $row) {
                $code = strtoupper(bin2hex(random_bytes(3)));
                $db->prepare("UPDATE orders SET order_code = :c WHERE id = :id")
                   ->execute([':c' => $code, ':id' => $row['id']]);
            }
            if (count($existing) > 0) {
                $applied[] = count($existing) . ' siparişe kod atandı';
            }
        } catch (PDOException $e) { /* Zaten var */ }
        
        // Migration 2: remember_token kolonu
        try {
            $db->exec("ALTER TABLE users ADD COLUMN remember_token TEXT");
            $db->exec("ALTER TABLE users ADD COLUMN remember_expires DATETIME");
            $applied[] = 'remember_token kolonları eklendi';
        } catch (PDOException $e) { /* Zaten var */ }
        
        // Migration 3: recovery_key_hash kolonu
        try {
            $db->exec("ALTER TABLE users ADD COLUMN recovery_key_hash TEXT");
            $applied[] = 'recovery_key_hash kolonu eklendi';
        } catch (PDOException $e) { /* Zaten var */ }
        
        // Migration 4: Eksik tabloları oluştur
        $tables = $db->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        
        if (!in_array('security_events', $tables)) {
            $db->exec("CREATE TABLE IF NOT EXISTS security_events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                event_type TEXT NOT NULL,
                severity TEXT DEFAULT 'info',
                user_id INTEGER,
                ip_address TEXT,
                details TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )");
            $applied[] = 'security_events tablosu oluşturuldu';
        }
        
        if (!in_array('rate_limits', $tables)) {
            $db->exec("CREATE TABLE IF NOT EXISTS rate_limits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                action_key TEXT NOT NULL,
                ip_address TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )");
            $applied[] = 'rate_limits tablosu oluşturuldu';
        }
        
        if (!in_array('password_reset_tokens', $tables)) {
            $db->exec("CREATE TABLE IF NOT EXISTS password_reset_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                token_hash TEXT NOT NULL,
                expires_at DATETIME NOT NULL,
                used INTEGER DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id)
            )");
            $applied[] = 'password_reset_tokens tablosu oluşturuldu';
        }
        
        if (!in_array('login_logs', $tables)) {
            $db->exec("CREATE TABLE IF NOT EXISTS login_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT,
                ip_address TEXT,
                success INTEGER,
                user_agent TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )");
            $applied[] = 'login_logs tablosu oluşturuldu';
        }
        
        // İndeksleri oluştur
        $db->exec("CREATE INDEX IF NOT EXISTS idx_rate_limits_lookup ON rate_limits(action_key, ip_address, created_at)");
        $db->exec("CREATE INDEX IF NOT EXISTS idx_security_events_type ON security_events(event_type, created_at)");
        $db->exec("CREATE INDEX IF NOT EXISTS idx_login_logs_lookup ON login_logs(ip_address, created_at)");
        $db->exec("CREATE INDEX IF NOT EXISTS idx_orders_status ON orders(status, created_at)");
        $db->exec("CREATE INDEX IF NOT EXISTS idx_orders_date ON orders(created_at)");
        
        $db = null;
    } catch (Exception $e) {
        $applied[] = 'Migration hatası: ' . $e->getMessage();
    }
    
    return $applied;
}

/**
 * Klasörü kopyala (recursive), dosya sayısını döndür
 */
function copyDir(string $src, string $dst): int {
    if (!is_dir($dst)) {
        mkdir($dst, 0755, true);
    }
    
    $count = 0;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    
    foreach ($iterator as $item) {
        $target = $dst . '/' . substr($item->getPathname(), strlen($src) + 1);
        $target = str_replace('\\', '/', $target);
        
        if ($item->isDir()) {
            if (!is_dir($target)) mkdir($target, 0755, true);
        } else {
            $dir = dirname($target);
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            copy($item->getPathname(), $target);
            $count++;
        }
    }
    
    return $count;
}

/**
 * Klasörü sil (recursive)
 */
function deleteDir(string $dir): void {
    if (!is_dir($dir)) return;
    
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    
    foreach ($items as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    @rmdir($dir);
}

/**
 * Restore olayını logla
 */
function log_restore_event(string $type, string $autoBackup): void {
    // Bu noktada DB değişmiş olabilir, yeni DB'ye log yazıyoruz
    try {
        $db = new PDO('sqlite:' . DB_PATH);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('PRAGMA journal_mode=WAL');
        
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $userId = $_SESSION['user_id'] ?? 0;
        
        $stmt = $db->prepare("INSERT INTO security_events (event_type, severity, user_id, ip_address, details) VALUES (:t, :s, :u, :ip, :d)");
        $stmt->execute([
            ':t' => 'backup_restored',
            ':s' => 'critical',
            ':u' => $userId,
            ':ip' => $ip,
            ':d' => "Backup restored (type: $type, auto-backup: $autoBackup)"
        ]);
        $db = null;
    } catch (Exception $e) {
        // Log yazılamazsa sessiz kal
    }
}

/**
 * JSON yanıt gönder
 */
function sendJson(int $code, array $data): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
