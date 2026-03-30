<?php
/**
 * Secure File Upload
 * Güvenli dosya yükleme işlemleri
 */

require_once __DIR__ . '/config.php';

/**
 * Dosya yükle
 * 
 * @param array  $file    $_FILES['input_name']
 * @param string $subdir  Hedef alt klasör (products, categories, references)
 * @return array ['success' => bool, 'path' => string|null, 'error' => string|null]
 */
function upload_file(array $file, string $subdir = ''): array {
    // Yükleme hatası kontrolü
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors = [
            UPLOAD_ERR_INI_SIZE => 'Dosya sunucu limitini aşıyor.',
            UPLOAD_ERR_FORM_SIZE => 'Dosya form limitini aşıyor.',
            UPLOAD_ERR_PARTIAL => 'Dosya kısmen yüklendi.',
            UPLOAD_ERR_NO_FILE => 'Dosya seçilmedi.',
            UPLOAD_ERR_NO_TMP_DIR => 'Geçici klasör bulunamadı.',
            UPLOAD_ERR_CANT_WRITE => 'Dosya yazılamadı.',
        ];
        return ['success' => false, 'path' => null, 'error' => $errors[$file['error']] ?? 'Bilinmeyen hata.'];
    }
    
    // Boyut kontrolü
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        $maxMB = MAX_UPLOAD_SIZE / (1024 * 1024);
        return ['success' => false, 'path' => null, 'error' => "Dosya boyutu {$maxMB}MB'ı aşıyor."];
    }
    
    // Uzantı kontrolü
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTENSIONS)) {
        return ['success' => false, 'path' => null, 'error' => 'İzin verilmeyen dosya türü. Sadece: ' . implode(', ', ALLOWED_EXTENSIONS)];
    }
    
    // MIME tipi kontrolü
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!in_array($mimeType, ALLOWED_MIME_TYPES)) {
        return ['success' => false, 'path' => null, 'error' => 'İzin verilmeyen MIME tipi: ' . $mimeType];
    }
    
    // SVG değilse gerçek resim mi kontrol et
    if ($ext !== 'svg') {
        $imageInfo = @getimagesize($file['tmp_name']);
        if ($imageInfo === false) {
            return ['success' => false, 'path' => null, 'error' => 'Dosya geçerli bir resim değil.'];
        }
    }
    
    // Güvenli dosya adı oluştur
    $newName = uniqid('img_', true) . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    
    // Hedef klasörü oluştur
    $targetDir = UPLOADS_DIR;
    if ($subdir) {
        // Path traversal engelleme
        $subdir = preg_replace('/[^a-zA-Z0-9_\-]/', '', $subdir);
        $targetDir .= '/' . $subdir;
    }
    
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }
    
    $targetPath = $targetDir . '/' . $newName;
    
    // Dosyayı taşı
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        return ['success' => false, 'path' => null, 'error' => 'Dosya yüklenemedi.'];
    }
    
    // SVG XSS koruması — zararlı içerik temizleme (A07)
    if ($ext === 'svg') {
        $svgContent = file_get_contents($targetPath);
        if ($svgContent !== false) {
            // Script tagları, event handler'lar ve javascript: URI'ları kaldır
            $dangerousPatterns = [
                '/<script\b[^>]*>.*?<\/script>/si',
                '/\bon\w+\s*=\s*["\'][^"\']*["\']/si',
                '/\bon\w+\s*=\s*\S+/si',
                '/javascript\s*:/si',
                '/data\s*:\s*text\/html/si',
                '/<foreignObject\b[^>]*>.*?<\/foreignObject>/si',
                '/<iframe\b[^>]*>.*?<\/iframe>/si',
                '/<embed\b[^>]*\/?>/si',
                '/<object\b[^>]*>.*?<\/object>/si',
            ];
            $cleanSvg = preg_replace($dangerousPatterns, '', $svgContent);
            file_put_contents($targetPath, $cleanSvg);
        }
    }
    
    // Dosya izinlerini ayarla (PHP çalıştırma yasağı)
    chmod($targetPath, 0644);
    
    // Göreceli yol döndür (frontend için)
    $relativePath = 'uploads/' . ($subdir ? $subdir . '/' : '') . $newName;
    
    return ['success' => true, 'path' => $relativePath, 'error' => null];
}

/**
 * Dosya sil
 */
function delete_file(?string $relativePath): bool {
    if (empty($relativePath)) return false;
    
    // Path traversal engelleme
    $relativePath = str_replace(['..', '\\'], ['', '/'], $relativePath);
    
    $fullPath = ADMIN_ROOT . '/' . $relativePath;
    
    if (file_exists($fullPath) && str_starts_with(realpath($fullPath), realpath(UPLOADS_DIR))) {
        return unlink($fullPath);
    }
    
    return false;
}

/**
 * Uploads klasöründeki dosyaları listele
 */
function list_uploads(string $subdir = ''): array {
    $dir = UPLOADS_DIR;
    if ($subdir) {
        $subdir = preg_replace('/[^a-zA-Z0-9_\-]/', '', $subdir);
        $dir .= '/' . $subdir;
    }
    
    if (!is_dir($dir)) return [];
    
    $files = [];
    $iterator = new DirectoryIterator($dir);
    foreach ($iterator as $item) {
        if ($item->isDot() || $item->isDir()) continue;
        $ext = strtolower($item->getExtension());
        if (!in_array($ext, ALLOWED_EXTENSIONS)) continue;
        
        $relativePath = 'uploads/' . ($subdir ? $subdir . '/' : '') . $item->getFilename();
        $files[] = [
            'name' => $item->getFilename(),
            'path' => $relativePath,
            'size' => $item->getSize(),
            'modified' => $item->getMTime(),
            'extension' => $ext
        ];
    }
    
    // En yeniden eskiye sırala
    usort($files, fn($a, $b) => $b['modified'] - $a['modified']);
    return $files;
}

/**
 * Dosya boyutunu okunabilir formata çevir
 */
function format_file_size(int $bytes): string {
    if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
    if ($bytes >= 1024) return round($bytes / 1024, 1) . ' KB';
    return $bytes . ' B';
}
