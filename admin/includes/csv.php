<?php
/**
 * CSV Import/Export Engine
 * Ürün, Kategori, Yorum ve Ayarlar için CSV import/export
 * 
 * Güvenlik: auth_require() + CSRF koruması ile çalışır
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/auth.php';

// ═══ EXPORT FONKSİYONLARI ═══

/**
 * CSV dosyası olarak çıktı gönder
 */
function csv_export(string $filename, array $headers, array $rows): void {
    // UTF-8 BOM — Excel'de Türkçe karakter desteği
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    
    $output = fopen('php://output', 'w');
    
    // UTF-8 BOM
    fwrite($output, "\xEF\xBB\xBF");
    
    // Header satırı
    fputcsv($output, $headers, ';');
    
    // Data satırları
    foreach ($rows as $row) {
        fputcsv($output, $row, ';');
    }
    
    fclose($output);
    exit;
}

/**
 * Kategorileri CSV olarak export et
 */
function export_categories(): void {
    $categories = db_fetch_all("SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order, id");
    $langs = get_supported_langs();
    
    $headers = ['id', 'slug', 'icon'];
    foreach ($langs as $l) { $headers[] = 'name_' . $l; }
    foreach ($langs as $l) { $headers[] = 'description_' . $l; }
    $headers = array_merge($headers, ['image', 'featured', 'sort_order']);
    
    $rows = [];
    foreach ($categories as $c) {
        $row = [$c['id'], $c['slug'], $c['icon']];
        foreach ($langs as $l) { $row[] = $c['name_' . $l] ?? ''; }
        foreach ($langs as $l) { $row[] = $c['description_' . $l] ?? ''; }
        $row = array_merge($row, [$c['image'], $c['featured'], $c['sort_order']]);
        $rows[] = $row;
    }
    
    csv_export('kategoriler_' . date('Y-m-d') . '.csv', $headers, $rows);
}

/**
 * Ürünleri CSV olarak export et
 */
function export_products(): void {
    $products = db_fetch_all("SELECT p.*, c.name_tr as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE p.is_active = 1 ORDER BY p.sort_order, p.id");
    $langs = get_supported_langs();
    
    $headers = ['id', 'category_id', 'category_name', 'slug'];
    foreach ($langs as $l) { $headers[] = 'name_' . $l; }
    foreach ($langs as $l) { $headers[] = 'description_' . $l; }
    $headers[] = 'price';
    foreach ($langs as $l) { $headers[] = 'unit_' . $l; }
    $headers = array_merge($headers, ['image', 'featured', 'best_seller', 'is_new', 'rating', 'sort_order']);
    
    $rows = [];
    foreach ($products as $p) {
        $row = [$p['id'], $p['category_id'], $p['category_name'], $p['slug']];
        foreach ($langs as $l) { $row[] = $p['name_' . $l] ?? ''; }
        foreach ($langs as $l) { $row[] = $p['description_' . $l] ?? ''; }
        $row[] = $p['price'];
        foreach ($langs as $l) { $row[] = $p['unit_' . $l] ?? ''; }
        $row = array_merge($row, [$p['image'], $p['featured'], $p['best_seller'], $p['is_new'], $p['rating'], $p['sort_order']]);
        $rows[] = $row;
    }
    
    csv_export('urunler_' . date('Y-m-d') . '.csv', $headers, $rows);
}

/**
 * Yorumları CSV olarak export et
 */
function export_reviews(): void {
    $reviews = db_fetch_all("SELECT * FROM reviews ORDER BY created_at DESC");
    
    $headers = ['id', 'author_name', 'content', 'rating', 'status', 'ip_address', 'created_at', 'moderated_at'];
    
    $rows = [];
    foreach ($reviews as $r) {
        $rows[] = [
            $r['id'], $r['author_name'], $r['content'], $r['rating'],
            $r['status'], $r['ip_address'], $r['created_at'], $r['moderated_at']
        ];
    }
    
    csv_export('yorumlar_' . date('Y-m-d') . '.csv', $headers, $rows);
}

/**
 * Ayarları CSV olarak export et
 */
function export_settings(): void {
    $settings = db_fetch_all("SELECT key, value FROM settings WHERE key NOT LIKE '\_%' ORDER BY key");
    
    $headers = ['key', 'value'];
    $rows = [];
    foreach ($settings as $s) {
        $rows[] = [$s['key'], $s['value']];
    }
    
    csv_export('ayarlar_' . date('Y-m-d') . '.csv', $headers, $rows);
}

/**
 * Tüm veriyi tek ZIP olarak export et (tam yedek)
 */
function export_all_backup(): void {
    // DB dosyasını doğrudan kopyala
    $dbPath = DB_PATH;
    if (!file_exists($dbPath)) {
        set_flash('error', 'Veritabanı dosyası bulunamadı.');
        return;
    }
    
    $backupName = 'pastane_backup_' . date('Y-m-d_His') . '.db';
    
    header('Content-Type: application/x-sqlite3');
    header('Content-Disposition: attachment; filename="' . $backupName . '"');
    header('Content-Length: ' . filesize($dbPath));
    header('Cache-Control: no-cache, no-store, must-revalidate');
    
    readfile($dbPath);
    exit;
}


// ═══ IMPORT FONKSİYONLARI ═══

/**
 * CSV dosyasını oku ve satırlara ayır
 */
function csv_read(array $file): array {
    // Dosya kontrolü
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Dosya yüklenemedi.'];
    }
    
    // Boyut limiti (2MB)
    if ($file['size'] > 2 * 1024 * 1024) {
        return ['success' => false, 'error' => 'Dosya 2MB limitini aşıyor.'];
    }
    
    // Uzantı kontrolü
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext !== 'csv') {
        return ['success' => false, 'error' => 'Sadece CSV dosyası kabul edilir.'];
    }
    
    // İçeriği oku
    $content = file_get_contents($file['tmp_name']);
    if ($content === false) {
        return ['success' => false, 'error' => 'Dosya okunamadı.'];
    }
    
    // BOM temizle
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
    
    // Satırlara ayır (Windows/Unix line endings)
    $lines = preg_split('/\r?\n/', trim($content));
    if (count($lines) < 2) {
        return ['success' => false, 'error' => 'CSV dosyası boş veya sadece header satırı içeriyor.'];
    }
    
    // Header
    $headers = str_getcsv($lines[0], ';');
    $headers = array_map('trim', $headers);
    
    // Data satırları
    $rows = [];
    for ($i = 1; $i < count($lines); $i++) {
        $line = trim($lines[$i]);
        if (empty($line)) continue;
        
        $values = str_getcsv($line, ';');
        if (count($values) !== count($headers)) continue; // Sütun sayısı uyumsuz → atla
        
        $row = array_combine($headers, $values);
        $rows[] = $row;
    }
    
    if (empty($rows)) {
        return ['success' => false, 'error' => 'CSV dosyasında geçerli veri satırı bulunamadı.'];
    }
    
    return ['success' => true, 'headers' => $headers, 'rows' => $rows];
}

/**
 * Kategorileri CSV'den import et
 */
function import_categories(array $file): array {
    $result = csv_read($file);
    if (!$result['success']) return $result;
    
    $required = ['name_tr'];
    foreach ($required as $r) {
        if (!in_array($r, $result['headers'])) {
            return ['success' => false, 'error' => "Zorunlu sütun eksik: $r"];
        }
    }
    
    $imported = 0;
    $updated = 0;
    $errors = [];
    
    foreach ($result['rows'] as $i => $row) {
        $name_tr = sanitize_text($row['name_tr'] ?? '');
        if (empty($name_tr)) {
            $errors[] = "Satır " . ($i + 2) . ": name_tr boş.";
            continue;
        }
        
        $data = [
            ':slug' => sanitize_slug($name_tr),
            ':icon' => sanitize_text($row['icon'] ?? ''),
            ':image' => sanitize_text($row['image'] ?? ''),
            ':featured' => (int)($row['featured'] ?? 0),
            ':sort_order' => (int)($row['sort_order'] ?? 0),
        ];
        // Dinamik çok dilli alanlar
        foreach (get_supported_langs() as $l) {
            $data[':name_' . $l] = sanitize_text($row['name_' . $l] ?? '');
            $data[':desc_' . $l] = sanitize_textarea($row['description_' . $l] ?? '');
        }
        
        // ID varsa güncelle, yoksa ekle
        $existingId = isset($row['id']) && (int)$row['id'] > 0 ? (int)$row['id'] : 0;
        
        $nameSql = db_build_lang_sql('name');
        $descSql = db_build_lang_sql('description', 'set', 'desc');
        
        if ($existingId > 0 && db_fetch("SELECT id FROM categories WHERE id = :id", [':id' => $existingId])) {
            $data[':id'] = $existingId;
            db_execute("UPDATE categories SET slug=:slug, icon=:icon, {$nameSql},
                {$descSql}, image=:image, 
                featured=:featured, sort_order=:sort_order, is_active=1, updated_at=datetime('now') WHERE id=:id", $data);
            $updated++;
        } else {
            $nameCols = db_build_lang_sql('name', 'cols');
            $nameParams = db_build_lang_sql('name', 'params');
            $descCols = db_build_lang_sql('description', 'cols');
            $descParams = db_build_lang_sql('description', 'params', 'desc');
            db_insert("INSERT INTO categories (slug, icon, {$nameCols}, {$descCols}, image, featured, sort_order)
                VALUES (:slug, :icon, {$nameParams}, {$descParams}, :image, :featured, :sort_order)", $data);
            $imported++;
        }
    }
    
    $msg = "$imported yeni kategori eklendi, $updated güncellendi.";
    if (!empty($errors)) $msg .= " " . count($errors) . " satır atlandı.";
    
    return ['success' => true, 'message' => $msg, 'errors' => $errors];
}

/**
 * Ürünleri CSV'den import et
 */
function import_products(array $file): array {
    $result = csv_read($file);
    if (!$result['success']) return $result;
    
    $required = ['name_tr', 'category_id', 'price'];
    foreach ($required as $r) {
        if (!in_array($r, $result['headers'])) {
            return ['success' => false, 'error' => "Zorunlu sütun eksik: $r"];
        }
    }
    
    $imported = 0;
    $updated = 0;
    $errors = [];
    
    foreach ($result['rows'] as $i => $row) {
        $name_tr = sanitize_text($row['name_tr'] ?? '');
        $catId = sanitize_int($row['category_id'] ?? 0);
        $price = sanitize_float($row['price'] ?? 0);
        
        if (empty($name_tr)) { $errors[] = "Satır " . ($i + 2) . ": name_tr boş."; continue; }
        if ($catId <= 0) { $errors[] = "Satır " . ($i + 2) . ": category_id geçersiz."; continue; }
        if ($price <= 0) { $errors[] = "Satır " . ($i + 2) . ": price geçersiz."; continue; }
        
        // Kategori var mı?
        if (!db_fetch("SELECT id FROM categories WHERE id = :id AND is_active = 1", [':id' => $catId])) {
            $errors[] = "Satır " . ($i + 2) . ": Kategori ID $catId bulunamadı.";
            continue;
        }
        
        $data = [
            ':cat' => $catId,
            ':slug' => sanitize_slug($name_tr),
            ':price' => $price,
            ':image' => sanitize_text($row['image'] ?? ''),
            ':featured' => (int)($row['featured'] ?? 0),
            ':best_seller' => (int)($row['best_seller'] ?? 0),
            ':is_new' => (int)($row['is_new'] ?? 0),
            ':rating' => sanitize_float($row['rating'] ?? 0),
            ':sort_order' => (int)($row['sort_order'] ?? 0),
        ];
        // Dinamik çok dilli alanlar
        foreach (get_supported_langs() as $l) {
            $data[':name_' . $l] = sanitize_text($row['name_' . $l] ?? '');
            $data[':desc_' . $l] = sanitize_textarea($row['description_' . $l] ?? '');
            $data[':unit_' . $l] = sanitize_text($row['unit_' . $l] ?? '');
        }
        
        $existingId = isset($row['id']) && (int)$row['id'] > 0 ? (int)$row['id'] : 0;
        
        $nameSql = db_build_lang_sql('name');
        $descSql = db_build_lang_sql('description', 'set', 'desc');
        $unitSql = db_build_lang_sql('unit');
        
        if ($existingId > 0 && db_fetch("SELECT id FROM products WHERE id = :id", [':id' => $existingId])) {
            $data[':id'] = $existingId;
            db_execute("UPDATE products SET category_id=:cat, slug=:slug, {$nameSql},
                {$descSql}, price=:price,
                {$unitSql}, image=:image,
                featured=:featured, best_seller=:best_seller, is_new=:is_new, rating=:rating,
                sort_order=:sort_order, is_active=1, updated_at=datetime('now') WHERE id=:id", $data);
            $updated++;
        } else {
            $nameCols = db_build_lang_sql('name', 'cols');
            $nameParams = db_build_lang_sql('name', 'params');
            $descCols = db_build_lang_sql('description', 'cols');
            $descParams = db_build_lang_sql('description', 'params', 'desc');
            $unitCols = db_build_lang_sql('unit', 'cols');
            $unitParams = db_build_lang_sql('unit', 'params');
            db_insert("INSERT INTO products (category_id, slug, {$nameCols}, {$descCols},
                price, {$unitCols}, image, featured, best_seller, is_new, rating, sort_order)
                VALUES (:cat, :slug, {$nameParams}, {$descParams},
                :price, {$unitParams}, :image, :featured, :best_seller, :is_new, :rating, :sort_order)", $data);
            $imported++;
        }
    }
    
    $msg = "$imported yeni ürün eklendi, $updated güncellendi.";
    if (!empty($errors)) $msg .= " " . count($errors) . " satır atlandı.";
    
    return ['success' => true, 'message' => $msg, 'errors' => $errors];
}

/**
 * Yorumları CSV'den import et
 */
function import_reviews(array $file): array {
    $result = csv_read($file);
    if (!$result['success']) return $result;
    
    $required = ['author_name', 'content', 'rating'];
    foreach ($required as $r) {
        if (!in_array($r, $result['headers'])) {
            return ['success' => false, 'error' => "Zorunlu sütun eksik: $r"];
        }
    }
    
    $imported = 0;
    $errors = [];
    
    foreach ($result['rows'] as $i => $row) {
        $name = sanitize_text($row['author_name'] ?? '');
        $content = sanitize_textarea($row['content'] ?? '');
        $rating = sanitize_int($row['rating'] ?? 5);
        
        if (empty($name) || mb_strlen($name) < 2) { $errors[] = "Satır " . ($i + 2) . ": author_name geçersiz."; continue; }
        if (empty($content) || mb_strlen($content) < 5) { $errors[] = "Satır " . ($i + 2) . ": content çok kısa."; continue; }
        if ($rating < 1 || $rating > 5) $rating = 5;
        
        $status = $row['status'] ?? 'approved';
        if (!in_array($status, ['pending', 'approved', 'rejected'])) $status = 'approved';
        
        db_insert("INSERT INTO reviews (author_name, content, rating, status, created_at) VALUES (:n, :c, :r, :s, :d)", [
            ':n' => $name,
            ':c' => $content,
            ':r' => $rating,
            ':s' => $status,
            ':d' => $row['created_at'] ?? date('Y-m-d H:i:s')
        ]);
        $imported++;
    }
    
    $msg = "$imported yorum import edildi.";
    if (!empty($errors)) $msg .= " " . count($errors) . " satır atlandı.";
    
    return ['success' => true, 'message' => $msg, 'errors' => $errors];
}

/**
 * Ayarları CSV'den import et
 */
function import_settings(array $file): array {
    $result = csv_read($file);
    if (!$result['success']) return $result;
    
    if (!in_array('key', $result['headers']) || !in_array('value', $result['headers'])) {
        return ['success' => false, 'error' => "Zorunlu sütunlar eksik: key, value"];
    }
    
    $imported = 0;
    $protectedKeys = ['_last_maintenance', '_last_vacuum']; // Sistem anahtarları korunur
    
    foreach ($result['rows'] as $row) {
        $key = sanitize_text($row['key'] ?? '');
        $value = $row['value'] ?? '';
        
        if (empty($key) || in_array($key, $protectedKeys)) continue;
        
        db_execute("INSERT OR REPLACE INTO settings (key, value, updated_at) VALUES (:k, :v, datetime('now'))", [
            ':k' => $key,
            ':v' => sanitize_textarea($value)
        ]);
        $imported++;
    }
    
    return ['success' => true, 'message' => "$imported ayar import edildi."];
}
