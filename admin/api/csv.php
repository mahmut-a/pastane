<?php
/**
 * CSV Export/Import Handler
 * Admin panelden CSV işlemleri için tek endpoint
 * 
 * GET  ?type=products|categories|reviews|settings|backup  → Export
 * POST ?type=products|categories|reviews|settings          → Import
 */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/sanitize.php';
require_once __DIR__ . '/../includes/csv.php';

// Auth zorunlu
auth_start_session();
if (!auth_check()) {
    http_response_code(403);
    die('Yetkisiz erişim.');
}

$type = sanitize_text($_GET['type'] ?? $_POST['type'] ?? '');
$validTypes = ['products', 'categories', 'reviews', 'settings', 'backup'];

// set_flash — layout.php'den bağımsız (HTML çıktı vermediğimiz için layout include edilmez)
if (!function_exists('set_flash')) {
    function set_flash(string $type, string $message): void {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $_SESSION['flash'] = ['type' => $type, 'message' => htmlspecialchars($message, ENT_QUOTES, 'UTF-8')];
    }
}

if (!in_array($type, $validTypes)) {
    http_response_code(400);
    die('Geçersiz tür.');
}

$user = auth_user();
$permissionMap = [
    'products' => 'products',
    'categories' => 'categories',
    'reviews' => 'reviews',
];

$isAdmin = ($user['role'] ?? '') === 'admin';
$allowed = $isAdmin;
if (!$allowed && isset($permissionMap[$type])) {
    $allowed = auth_has_permission($permissionMap[$type]);
}

if (!$allowed) {
    http_response_code(403);
    die('Bu işlem için yetkiniz yok.');
}

// Güvenli redirect whitelist (Open Redirect koruması - A01)
$redirectMap = [
    'products' => '../pages/products.php',
    'categories' => '../pages/categories.php',
    'reviews' => '../pages/reviews.php',
    'settings' => '../pages/settings.php',
];

// ═══ EXPORT (GET) ═══
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    log_security_event('csv_export', 'info', $_SESSION['user_id'] ?? null, "Exported: $type");
    
    switch ($type) {
        case 'products':   export_products(); break;
        case 'categories': export_categories(); break;
        case 'reviews':    export_reviews(); break;
        case 'settings':   export_settings(); break;
        case 'backup':     export_all_backup(); break;
    }
}

// ═══ IMPORT (POST) ═══
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF doğrula
    if (!csrf_verify($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        die('CSRF token geçersiz.');
    }
    
    if (empty($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        set_flash('error', 'CSV dosyası seçilmedi veya yükleme hatası.');
        // Open redirect koruması: sadece whitelist'ten yönlendir
        header('Location: ' . ($redirectMap[$type] ?? '../pages/settings.php'));
        exit;
    }
    
    log_security_event('csv_import', 'info', $_SESSION['user_id'] ?? null, "Import attempt: $type, file: " . ($_FILES['csv_file']['name'] ?? 'unknown'));
    
    $result = match($type) {
        'products'   => import_products($_FILES['csv_file']),
        'categories' => import_categories($_FILES['csv_file']),
        'reviews'    => import_reviews($_FILES['csv_file']),
        'settings'   => import_settings($_FILES['csv_file']),
        default      => ['success' => false, 'error' => 'Geçersiz tür.']
    };
    
    if ($result['success']) {
        $msg = $result['message'];
        if (!empty($result['errors'])) {
            $msg .= "\n" . implode("\n", array_slice($result['errors'], 0, 5));
        }
        set_flash('success', $msg);
    } else {
        set_flash('error', $result['error']);
    }
    
    // Kaynak sayfaya yönlendir (whitelist'ten — open redirect koruması)
    header('Location: ' . ($redirectMap[$type] ?? '../pages/settings.php'));
    exit;
}
