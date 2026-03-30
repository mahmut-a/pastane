<?php
/**
 * Public API — Sipariş Oluşturma (OWASP Hardened)
 * POST /admin/api/orders.php
 * 
 * A03: Prepared statements, A04: Input validation, A07: Rate limiting, A09: Logging
 */
require_once __DIR__ . '/base.php';

require_post();
rate_limit('order', 5);

$input = get_json_body();
check_honeypot($input);

$name = sanitize_text($input['customer_name'] ?? '');
$phone = sanitize_phone($input['customer_phone'] ?? '');
$note = sanitize_textarea($input['customer_note'] ?? '');
$items = $input['items'] ?? [];

// Validasyon (A04)
if (empty($name) || mb_strlen($name) < 2 || mb_strlen($name) > 100) {
    json_error('Geçerli bir ad girin (2-100 karakter).');
}
if (empty($phone) || strlen($phone) < 10) {
    json_error('Geçerli bir telefon numarası girin.');
}
if (!is_array($items) || count($items) === 0 || count($items) > 50) {
    json_error('Sepette 1-50 arası ürün olmalıdır.');
}

$requestedProductIds = [];
foreach ($items as $item) {
    $productId = sanitize_text($item['id'] ?? '');
    if ($productId !== '') {
        $requestedProductIds[$productId] = true;
    }
}

if (empty($requestedProductIds)) {
    json_error('Sepette geçerli ürün bulunamadı.');
}

$productParams = [];
$productPlaceholders = [];
foreach (array_keys($requestedProductIds) as $index => $productId) {
    $placeholder = ':slug' . $index;
    $productPlaceholders[] = $placeholder;
    $productParams[$placeholder] = $productId;
}

$products = db_fetch_all(
    "SELECT slug, name_tr, price, image FROM products WHERE is_active = 1 AND slug IN (" . implode(', ', $productPlaceholders) . ")",
    $productParams
);

$productsBySlug = [];
foreach ($products as $product) {
    $productsBySlug[$product['slug']] = $product;
}

// Ürünleri DB'den canonical olarak çözümle (A03, A04)
$cleanItems = [];
$calculatedTotal = 0;
foreach ($items as $item) {
    $productId = sanitize_text($item['id'] ?? '');
    $itemQty = sanitize_int($item['quantity'] ?? 1);

    if ($productId === '' || $itemQty <= 0 || $itemQty > 100 || !isset($productsBySlug[$productId])) {
        continue;
    }

    $product = $productsBySlug[$productId];
    $itemPrice = sanitize_float($product['price'] ?? 0);
    if ($itemPrice <= 0) {
        continue;
    }

    $cleanItems[] = [
        'id' => $productId,
        'name' => $product['name_tr'],
        'price' => $itemPrice,
        'quantity' => $itemQty,
        'image' => sanitize_text($product['image'] ?? ''),
    ];
    $calculatedTotal += $itemPrice * $itemQty;
}

if (empty($cleanItems)) {
    json_error('Sepette geçerli ürün bulunamadı.');
}

if ($calculatedTotal <= 0 || $calculatedTotal > 999999) {
    json_error('Geçersiz toplam tutar.');
}

$orderCode = generate_order_code();

$orderId = db_insert(
    "INSERT INTO orders (order_code, customer_name, customer_phone, customer_note, items, total, source) VALUES (:code, :name, :phone, :note, :items, :total, 'web')",
    [
        ':code' => $orderCode,
        ':name' => $name,
        ':phone' => $phone,
        ':note' => $note,
        ':items' => json_encode($cleanItems, JSON_UNESCAPED_UNICODE),
        ':total' => $calculatedTotal,
    ]
);

log_security_event('order_created', 'info', null, "Order #$orderId ($orderCode) created, total: $calculatedTotal");

json_response(['success' => true, 'order_id' => $orderId, 'order_code' => $orderCode], 201);
