<?php
/**
 * API — Veritabanı Yedekleme
 * GET /admin/api/backup.php?type=db|uploads|full
 * 
 * Güvenlik: Sadece admin rolü erişebilir
 * DB: SQLite VACUUM INTO ile temiz yedek alınır
 * Uploads: ZIP arşivi olarak indirilir
 * Full: DB + Uploads tek ZIP'te
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

auth_start_session();
if (!auth_check()) {
    http_response_code(401);
    die('Yetkisiz erişim.');
}

$user = auth_user();
if ($user['role'] !== 'admin') {
    http_response_code(403);
    die('Bu işlem için admin yetkisi gerekli.');
}

$type = $_GET['type'] ?? 'db';
$dateSuffix = date('Y-m-d_H-i');

try {
    switch ($type) {
        case 'db':
            downloadDatabaseBackup($dateSuffix);
            break;
        case 'uploads':
            downloadUploadsBackup($dateSuffix);
            break;
        case 'full':
            downloadFullBackup($dateSuffix);
            break;
        default:
            http_response_code(400);
            die('Geçersiz yedek türü.');
    }
} catch (Exception $e) {
    log_security_event('backup_error', 'warning', auth_user()['id'] ?? null, 'Backup failed: ' . $e->getMessage());
    http_response_code(500);
    die('Yedekleme sırasında bir hata oluştu. Lütfen tekrar deneyin.');
}

/**
 * Sadece veritabanı yedeği indir
 */
function downloadDatabaseBackup(string $dateSuffix): void {
    $db = get_db();
    $tempDir = sys_get_temp_dir();
    $tempFile = $tempDir . '/pastane_backup_' . bin2hex(random_bytes(8)) . '.db';
    
    // Yol doğrulama — path traversal ve SQL injection koruması (A01, A03)
    if (!preg_match('/^[a-zA-Z0-9_\-\/\\:. ]+$/', $tempFile)) {
        throw new Exception('Geçersiz geçici dosya yolu.');
    }
    
    // SQLite VACUUM INTO — tutarlı, kilitlemesiz yedek
    $stmt = $db->prepare("VACUUM INTO :path");
    $stmt->execute([':path' => $tempFile]);
    
    $filename = "pastane_db_$dateSuffix.db";
    
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tempFile));
    header('Cache-Control: no-cache');
    
    readfile($tempFile);
    @unlink($tempFile);
    
    log_security_event('backup_download', 'info', auth_user()['id'], "Database backup downloaded: $filename");
    exit;
}

/**
 * Uploads klasörünü ZIP olarak indir
 */
function downloadUploadsBackup(string $dateSuffix): void {
    if (!class_exists('ZipArchive')) {
        throw new Exception('ZIP eklentisi yüklü değil. php-zip paketini kurun.');
    }
    
    $uploadsDir = UPLOADS_DIR;
    if (!is_dir($uploadsDir)) {
        throw new Exception('Uploads klasörü bulunamadı.');
    }
    
    $tempFile = sys_get_temp_dir() . '/pastane_uploads_' . uniqid() . '.zip';
    $zip = new ZipArchive();
    
    if ($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
        throw new Exception('ZIP dosyası oluşturulamadı.');
    }
    
    addDirToZip($zip, $uploadsDir, 'uploads');
    $zip->close();
    
    $filename = "pastane_uploads_$dateSuffix.zip";
    
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tempFile));
    header('Cache-Control: no-cache');
    
    readfile($tempFile);
    @unlink($tempFile);
    
    log_security_event('backup_download', 'info', auth_user()['id'], "Uploads backup downloaded: $filename");
    exit;
}

/**
 * Tam yedek (DB + Uploads) ZIP olarak indir
 */
function downloadFullBackup(string $dateSuffix): void {
    if (!class_exists('ZipArchive')) {
        throw new Exception('ZIP eklentisi yüklü değil. php-zip paketini kurun.');
    }
    
    $tempFile = sys_get_temp_dir() . '/pastane_full_' . uniqid() . '.zip';
    $zip = new ZipArchive();
    
    if ($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
        throw new Exception('ZIP dosyası oluşturulamadı.');
    }
    
    // 1. DB yedeği
    $db = get_db();
    $dbTemp = sys_get_temp_dir() . '/pastane_db_' . bin2hex(random_bytes(8)) . '.db';
    
    // Yol doğrulama (A03)
    if (!preg_match('/^[a-zA-Z0-9_\-\/\\:. ]+$/', $dbTemp)) {
        throw new Exception('Geçersiz geçici dosya yolu.');
    }
    $stmt = $db->prepare("VACUUM INTO :path");
    $stmt->execute([':path' => $dbTemp]);
    $zip->addFile($dbTemp, 'pastane.db');
    
    // 2. Uploads klasörü
    if (is_dir(UPLOADS_DIR)) {
        addDirToZip($zip, UPLOADS_DIR, 'uploads');
    }
    
    // 3. Ayarlar + istatistik meta dosyası
    $meta = [
        'backup_date' => date('Y-m-d H:i:s'),
        'backup_type' => 'full',
        'admin_version' => ADMIN_VERSION,
        'php_version' => PHP_VERSION,
        'tables' => []
    ];
    $tables = ['users', 'categories', 'products', 'orders', 'reviews', 'reference_items', 'settings'];
    foreach ($tables as $tableName) {
        $meta['tables'][$tableName] = (int)db_scalar("SELECT COUNT(*) FROM $tableName");
    }
    $zip->addFromString('backup_meta.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    
    // 4. Translations
    $translationsDir = DATA_DIR . '/translations';
    if (is_dir($translationsDir)) {
        addDirToZip($zip, $translationsDir, 'translations');
    }
    
    $zip->close();
    @unlink($dbTemp);
    
    $filename = "pastane_full_backup_$dateSuffix.zip";
    
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tempFile));
    header('Cache-Control: no-cache');
    
    readfile($tempFile);
    @unlink($tempFile);
    
    log_security_event('backup_download', 'info', auth_user()['id'], "Full backup downloaded: $filename");
    exit;
}

/**
 * Klasörü ZIP'e ekle (recursive)
 */
function addDirToZip(ZipArchive $zip, string $dir, string $zipPath): void {
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    
    foreach ($files as $file) {
        $filePath = $file->getRealPath();
        $relativePath = $zipPath . '/' . substr($filePath, strlen($dir) + 1);
        $relativePath = str_replace('\\', '/', $relativePath);
        
        if ($file->isDir()) {
            $zip->addEmptyDir($relativePath);
        } else {
            // Geçici ve büyük dosyaları atla
            if ($file->getSize() > 50 * 1024 * 1024) continue; // 50MB üzeri atla
            $zip->addFile($filePath, $relativePath);
        }
    }
}
