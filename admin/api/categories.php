<?php
/**
 * Public API — Kategorileri Getir
 * GET /api/categories.php
 */
require_once __DIR__ . '/base.php';

header('Cache-Control: public, max-age=300');

$categories = db_fetch_all("SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order, id");

$result = [];
foreach ($categories as $c) {
    $result[] = [
        'id' => $c['slug'],
        'icon' => $c['icon'] ?? 'restaurant_menu',
        'name' => build_multilang_field($c, 'name'),
        'description' => build_multilang_field($c, 'description'),
        'image' => asset_url($c['image'] ?? ''),
        'featured' => (bool) ($c['featured'] ?? 1)
    ];
}

json_response(['success' => true, 'categories' => $result, 'count' => count($result)]);
