<?php
/**
 * API — Yeni Sipariş Kontrolü (Polling)
 * GET /admin/api/new-orders.php?since=TIMESTAMP
 * 
 * Admin paneli tarafından düzenli aralıklarla çağrılır.
 * Session kontrolü yapılır (sadece giriş yapmış ve yetkili adminler).
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Session kontrolü
auth_start_session();
if (!auth_check()) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'unauthorized']);
    exit;
}

if (!auth_has_permission('orders')) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'forbidden']);
    exit;
}

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

$since = $_GET['since'] ?? '';
// Sanitize
$since = preg_replace('/[^0-9\-: ]/', '', $since);

$newCount = (int) db_scalar("SELECT COUNT(*) FROM orders WHERE status = 'new'");

// since parametresi yoksa — ilk yükleme
// Son 50 siparişin ID'lerini döndür (bilinen siparişleri işaretlemek için)
if (empty($since)) {
    $existingOrders = db_fetch_all(
        "SELECT id, order_code, customer_name, customer_phone, total, status, created_at FROM orders ORDER BY created_at DESC LIMIT 50"
    );
    echo json_encode([
        'success' => true,
        'new_orders' => $existingOrders,
        'new_count' => $newCount,
        'server_time' => date('Y-m-d H:i:s'),
        'initial' => true
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Sonraki poll'lar — verilen zamandan sonra oluşturulan siparişler
$newOrders = db_fetch_all(
    "SELECT id, order_code, customer_name, customer_phone, total, status, created_at FROM orders WHERE created_at > :since ORDER BY created_at DESC",
    [':since' => $since]
);

echo json_encode([
    'success' => true,
    'new_orders' => $newOrders,
    'new_count' => $newCount,
    'server_time' => date('Y-m-d H:i:s')
], JSON_UNESCAPED_UNICODE);
