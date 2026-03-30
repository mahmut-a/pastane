<?php
/**
 * Public API — Yorum Gönderme & Listeleme (OWASP Hardened)
 * GET  /admin/api/reviews.php — Onaylı yorumları getir
 * POST /admin/api/reviews.php — Yeni yorum gönder
 * 
 * A03: Prepared statements, A04: Content validation, A07: Rate limiting
 */
require_once __DIR__ . '/base.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Rate limiting — public GET (A07)
    if (!check_rate_limit('reviews_get', 30)) {
        json_error('Çok fazla istek. Lütfen bekleyin.', 429);
    }
    // Onaylı yorumları listele — cache header ile
    header('Cache-Control: public, max-age=300'); // 5 dakika browser cache
    
    $reviews = db_fetch_all(
        "SELECT author_name, content, rating, created_at FROM reviews WHERE status = 'approved' ORDER BY created_at DESC LIMIT 50"
    );
    
    json_response(['success' => true, 'reviews' => $reviews, 'count' => count($reviews)]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    rate_limit('review', 3);
    
    $input = get_json_body();
    check_honeypot($input);
    
    $name = sanitize_text($input['author_name'] ?? '');
    $content = sanitize_textarea($input['content'] ?? '');
    $rating = sanitize_int($input['rating'] ?? 5);
    
    // Validasyon (A04)
    if (empty($name) || mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        json_error('Geçerli bir ad girin (2-100 karakter).');
    }
    if (empty($content) || mb_strlen($content) < 5 || mb_strlen($content) > 1000) {
        json_error('Yorum 5-1000 karakter arasında olmalıdır.');
    }
    if ($rating < 1 || $rating > 5) {
        $rating = 5;
    }
    
    // Spam kontrolü — aynı IP'den son 24 saatte max 5 yorum
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $recentReviews = db_scalar(
        "SELECT COUNT(*) FROM reviews WHERE ip_address = :ip AND created_at > datetime('now', '-1 day')",
        [':ip' => $ip]
    );
    if ($recentReviews >= 5) {
        json_error('Günlük yorum limitine ulaştınız. Lütfen yarın tekrar deneyin.', 429);
    }
    
    // Duplicate kontrolü — aynı içerik
    $duplicate = db_scalar(
        "SELECT COUNT(*) FROM reviews WHERE ip_address = :ip AND content = :c",
        [':ip' => $ip, ':c' => $content]
    );
    if ($duplicate > 0) {
        json_error('Bu yorumu zaten gönderdiniz.');
    }
    
    $id = db_insert(
        "INSERT INTO reviews (author_name, content, rating, ip_address) VALUES (:name, :content, :rating, :ip)",
        [':name' => $name, ':content' => $content, ':rating' => $rating, ':ip' => $ip]
    );
    
    log_security_event('review_submitted', 'info', null, "Review #$id from $ip, rating: $rating");
    
    json_response(['success' => true, 'message' => 'Yorumunuz gönderildi, onay bekliyor.', 'id' => $id], 201);
}

json_error('Method not allowed', 405);
