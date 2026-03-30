<?php
/**
 * Public API — Referansları Getir
 * GET /api/references.php
 */
require_once __DIR__ . '/base.php';

header('Cache-Control: public, max-age=300');

$refs = db_fetch_all("SELECT * FROM reference_items WHERE is_active = 1 ORDER BY sort_order, id");
$refCats = db_fetch_all("SELECT * FROM reference_categories");

$references = [];
foreach ($refs as $r) {
    $references[] = [
        'id' => 'ref-' . str_pad($r['id'], 3, '0', STR_PAD_LEFT),
        'title' => build_multilang_field($r, 'title'),
        'description' => build_multilang_field($r, 'description'),
        'date' => $r['event_date'] ?? '',
        'category' => $r['category'] ?? '',
        'image' => asset_url($r['image'] ?? ''),
        'client' => $r['client'] ?? ''
    ];
}

$categories = [];
foreach ($refCats as $rc) {
    $categories[] = [
        'id' => $rc['id'],
        'name' => build_multilang_field($rc, 'name')
    ];
}

json_response(['success' => true, 'references' => $references, 'categories' => $categories]);
