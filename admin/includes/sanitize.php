<?php
/**
 * Input Sanitization
 * Tüm kullanıcı girdilerini temizleme fonksiyonları
 */

/**
 * Metin input'u temizle (strip tags + trim + htmlspecialchars)
 */
function sanitize_text(?string $input): string {
    if ($input === null) return '';
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

/**
 * Textarea temizle (satır sonlarını koru)
 */
function sanitize_textarea(?string $input): string {
    if ($input === null) return '';
    $input = strip_tags(trim($input));
    return htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
}

/**
 * Slug oluştur (URL-uyumlu)
 */
function sanitize_slug(?string $input): string {
    if ($input === null) return '';
    $input = mb_strtolower(trim($input), 'UTF-8');
    // Türkçe karakter dönüşümü
    $tr = ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u',
           'Ç' => 'c', 'Ğ' => 'g', 'İ' => 'i', 'Ö' => 'o', 'Ş' => 's', 'Ü' => 'u'];
    $input = strtr($input, $tr);
    $input = preg_replace('/[^a-z0-9\-]/', '-', $input);
    $input = preg_replace('/-+/', '-', $input);
    return trim($input, '-');
}

/**
 * Integer doğrula
 */
function sanitize_int($input, int $default = 0): int {
    $val = filter_var($input, FILTER_VALIDATE_INT);
    return $val !== false ? $val : $default;
}

/**
 * Float/decimal doğrula
 */
function sanitize_float($input, float $default = 0.0): float {
    $val = filter_var($input, FILTER_VALIDATE_FLOAT);
    return $val !== false ? $val : $default;
}

/**
 * E-posta doğrula
 */
function sanitize_email(?string $input): string {
    if ($input === null) return '';
    $email = filter_var(trim($input), FILTER_VALIDATE_EMAIL);
    return $email ?: '';
}

/**
 * URL doğrula
 */
function sanitize_url(?string $input): string {
    if ($input === null) return '';
    $url = filter_var(trim($input), FILTER_VALIDATE_URL);
    return $url ?: '';
}

/**
 * Telefon numarası temizle
 */
function sanitize_phone(?string $input): string {
    if ($input === null) return '';
    return preg_replace('/[^\d\+\s\-\(\)]/', '', trim($input));
}

/**
 * Tarih doğrula (YYYY-MM-DD)
 */
function sanitize_date(?string $input): string {
    if ($input === null) return '';
    $input = trim($input);
    $d = DateTime::createFromFormat('Y-m-d', $input);
    return ($d && $d->format('Y-m-d') === $input) ? $input : '';
}

/**
 * Çoklu dil alanlarını POST'tan al
 */
function get_multilang_fields(string $prefix): array {
    $result = [];
    foreach (get_supported_langs() as $lang) {
        $key = $prefix . '_' . $lang;
        $result[$key] = sanitize_text($_POST[$key] ?? '');
    }
    return $result;
}

/**
 * Çoklu dil textarea alanlarını POST'tan al
 */
function get_multilang_textarea(string $prefix): array {
    $result = [];
    foreach (get_supported_langs() as $lang) {
        $key = $prefix . '_' . $lang;
        $result[$key] = sanitize_textarea($_POST[$key] ?? '');
    }
    return $result;
}

/**
 * Output için HTML escape (zaten encode edilmiş metni gösterirken)
 */
function e(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

/**
 * Metin kısaltma
 */
function truncate(string $str, int $length = 100): string {
    if (mb_strlen($str) <= $length) return $str;
    return mb_substr($str, 0, $length) . '…';
}
