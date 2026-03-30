<?php
/**
 * Public API — Ürünleri Getir
 * GET /api/products.php
 */
require_once __DIR__ . '/base.php';

header('Cache-Control: public, max-age=300'); // 5 dakika cache

$products = db_fetch_all("
    SELECT p.*, c.slug as category_slug 
    FROM products p 
    JOIN categories c ON p.category_id = c.id 
    WHERE p.is_active = 1 
    ORDER BY p.sort_order, p.id
");

$result = [];
foreach ($products as $p) {
    $result[] = [
        'id' => $p['slug'],
        'categoryId' => $p['category_slug'],
        'name' => build_multilang_field($p, 'name'),
        'description' => build_multilang_field($p, 'description'),
        'price' => (float) $p['price'],
        'unit' => build_multilang_field($p, 'unit', 'Adet'),
        'image' => asset_url($p['image'] ?? ''),
        'featured' => (bool) ($p['featured'] ?? 0),
        'bestSeller' => (bool) ($p['best_seller'] ?? 0),
        'isNew' => (bool) ($p['is_new'] ?? 0),
        'rating' => $p['rating'] ? (float) $p['rating'] : null
    ];
}

json_response(['success' => true, 'products' => $result, 'count' => count($result)]);
