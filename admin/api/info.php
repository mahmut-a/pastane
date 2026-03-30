<?php
/**
 * Public API — Site Bilgileri
 * GET /admin/api/info.php
 * 
 * Tüm veriler DB settings tablosundan gelir.
 * JSON fallback kaldırıldı — tüm veri admin panelinden yönetilir.
 */
require_once __DIR__ . '/base.php';

// Rate limiting — public GET (A07)
if (!check_rate_limit('info_get', 60)) {
    json_error('Çok fazla istek. Lütfen bekleyin.', 429);
}

header('Cache-Control: public, max-age=600'); // 10 dakika cache

// Settings tablosundan oku
function api_get_setting(string $key, string $default = ''): string {
    $row = db_fetch("SELECT value FROM settings WHERE key = :k", [':k' => $key]);
    return $row ? $row['value'] : $default;
}

// DB'den gelen değerler
$phone = api_get_setting('site_phone', '+90 436 711 12 34');
$email = api_get_setting('site_email', 'info@ozdiyarbakirpastanesi.com');
$address = api_get_setting('site_address', 'Kültür Mahallesi, Cumhuriyet Caddesi No:12');
$whatsapp = api_get_setting('whatsapp_number', '904367111234');
$instagram = api_get_setting('instagram_url', 'https://instagram.com/ozdiyarbakirpastanesi');
$facebook = api_get_setting('facebook_url', 'https://facebook.com/ozdiyarbakirpastanesi');
$tiktok = api_get_setting('tiktok_url', '');
$hoursWeekday = api_get_setting('working_hours_weekday', '08:00 - 22:00');
$hoursWeekend = api_get_setting('working_hours_weekend', '09:00 - 23:00');
$mapsUrl = api_get_setting('google_maps_url', 'https://maps.app.goo.gl/FVPQy1GyhFESLns57');
$mapsEmbed = api_get_setting('google_maps_embed', 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d773.271962295584!2d41.45589079430248!3d39.17272355902959!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x407276c1dde1331d%3A0x56462792a4dce430!2s%C3%96z%20Diyarbak%C4%B1r%20Pastanesi!5e0!3m2!1str!2str!4v1767902845215!5m2!1str!2str');

// Adres — tam string olarak kullan, parçalama yapma
$street = $address;
$district = api_get_setting('site_district', 'Varto');
$city = api_get_setting('site_city', 'Muş');

// Çalışma saatleri parçalama
$weekdayParts = array_map('trim', explode('-', $hoursWeekday));
$weekendParts = array_map('trim', explode('-', $hoursWeekend));

// Hero görselleri — admin'den yönetilebilir
$heroHome = api_get_setting('hero_image_home', '');
$heroAbout = api_get_setting('hero_image_about', '');
$heroProducts = api_get_setting('hero_image_products', '');
$heroContact = api_get_setting('hero_image_contact', '');

// Hakkımızda verileri — DB'de varsa oku, yoksa varsayılan
$timelineJson = api_get_setting('about_timeline', '');
$quoteJson = api_get_setting('about_quote', '');

$defaultTimeline = [
    ['year' => '1974', 'icon' => 'store', 'title' => ['tr' => 'Kuruluş', 'en' => 'Founded', 'de' => 'Gründung'], 'description' => ['tr' => 'Varto\'da küçük bir dükkânda yolculuğumuz başladı.', 'en' => 'Our journey started in a small shop in Varto.', 'de' => 'Unsere Reise begann in einem kleinen Laden in Varto.']],
    ['year' => '2005', 'icon' => 'trending_up', 'title' => ['tr' => 'Büyüme', 'en' => 'Growth', 'de' => 'Wachstum'], 'description' => ['tr' => 'Artan müşteri talebiyle daha büyük bir mekâna taşındık.', 'en' => 'We moved to a larger location due to increasing demand.', 'de' => 'Wir sind aufgrund steigender Nachfrage in größere Räumlichkeiten umgezogen.']],
    ['year' => '2015', 'icon' => 'precision_manufacturing', 'title' => ['tr' => 'Yenilik', 'en' => 'Innovation', 'de' => 'Innovation'], 'description' => ['tr' => 'Modern üretim teknolojileri ile kapasitemizi artırdık.', 'en' => 'We increased our capacity with modern production technologies.', 'de' => 'Wir haben unsere Kapazität mit modernen Produktionstechnologien erhöht.']],
    ['year' => '2024', 'icon' => 'language', 'title' => ['tr' => 'Dijitalleşme', 'en' => 'Digitalization', 'de' => 'Digitalisierung'], 'description' => ['tr' => 'Online varlığımızı güçlendirdik, yeni nesil lezzetler üretiyoruz.', 'en' => 'We strengthened our online presence and produce next-generation flavors.', 'de' => 'Wir haben unsere Online-Präsenz gestärkt und produzieren Aromen der nächsten Generation.']]
];

$defaultQuote = [
    'text' => ['tr' => 'Her dilimde tazelik, her lokmada mutluluk.', 'en' => 'Freshness in every slice, happiness in every bite.', 'de' => 'Frische in jeder Scheibe, Glück in jedem Bissen.'],
    'author' => 'Öz Diyarbakır Pastanesi',
    'title' => ['tr' => 'Kurucu', 'en' => 'Founder', 'de' => 'Gründer']
];

$timeline = $timelineJson ? json_decode($timelineJson, true) : $defaultTimeline;
$quote = $quoteJson ? json_decode($quoteJson, true) : $defaultQuote;

// Geçersiz JSON durumunda fallback
if (!is_array($timeline)) $timeline = $defaultTimeline;
if (!is_array($quote)) $quote = $defaultQuote;

$info = [
    'company' => [
        'name' => 'Öz Diyarbakır Pastanesi',
        'slogan' => ['tr' => 'Varto\'nun Lezzet Durağı', 'en' => 'Varto\'s Taste Stop', 'de' => 'Vartos Geschmacksstopp'],
        'description' => ['tr' => '1974\'ten beri Varto\'da yanınızdayız.', 'en' => 'Since 1974 in Varto.', 'de' => 'Seit 1974 in Varto.'],
        'founded' => 1974,
        'domain' => 'ozdiyarbakirpastanesi.com'
    ],
    'contact' => [
        'address' => [
            'street' => $street,
            'district' => $district,
            'city' => $city,
            'postalCode' => '49600',
            'country' => ['tr' => 'Türkiye', 'en' => 'Turkey', 'de' => 'Türkei']
        ],
        'phone' => $phone,
        'email' => $email,
        'whatsapp' => $whatsapp,
        'googleMapsUrl' => $mapsUrl,
        'googleMapsEmbed' => $mapsEmbed
    ],
    'social' => [
        'instagram' => $instagram,
        'facebook' => $facebook,
        'tiktok' => $tiktok
    ],
    'workingHours' => [
        'isAlwaysOpen' => false,
        'alwaysOpenText' => ['tr' => '7/24 Açık', 'en' => 'Open 24/7', 'de' => '24/7 Geöffnet'],
        'schedule' => [
            ['days' => ['tr' => 'Pazartesi - Cuma', 'en' => 'Mon - Fri', 'de' => 'Mo - Fr'], 'openTime' => $weekdayParts[0] ?? '08:00', 'closeTime' => $weekdayParts[1] ?? '22:00'],
            ['days' => ['tr' => 'Cumartesi - Pazar', 'en' => 'Sat - Sun', 'de' => 'Sa - So'], 'openTime' => $weekendParts[0] ?? '09:00', 'closeTime' => $weekendParts[1] ?? '23:00'],
        ]
    ],
    'heroImages' => [
        'home' => asset_url($heroHome),
        'about' => asset_url($heroAbout),
        'products' => asset_url($heroProducts),
        'contact' => asset_url($heroContact)
    ],
    'features' => [
        [
            'icon' => 'local_fire_department',
            'title' => ['tr' => 'Günlük Taze Üretim', 'en' => 'Daily Fresh Production', 'de' => 'Täglich Frisch'],
            'description' => ['tr' => 'Her gün taptaze ürünlerle müşterilerimizi ağırlıyoruz.', 'en' => 'We serve our customers with fresh products every day.', 'de' => 'Wir servieren unseren Kunden jeden Tag frische Produkte.']
        ],
        [
            'icon' => 'eco',
            'title' => ['tr' => 'Doğal Malzeme', 'en' => 'Natural Ingredients', 'de' => 'Natürliche Zutaten'],
            'description' => ['tr' => 'Katkı maddesi kullanmadan, en doğal malzemelerle üretim yapıyoruz.', 'en' => 'We produce with the most natural ingredients without additives.', 'de' => 'Wir produzieren mit den natürlichsten Zutaten ohne Zusatzstoffe.']
        ],
        [
            'icon' => 'workspace_premium',
            'title' => ['tr' => 'Usta Eller', 'en' => 'Master Hands', 'de' => 'Meisterhände'],
            'description' => ['tr' => 'Yılların deneyimiyle, geleneksel tarifleri modern dokunuşlarla sunuyoruz.', 'en' => 'With years of experience, we present traditional recipes with modern touches.', 'de' => 'Mit jahrelanger Erfahrung präsentieren wir traditionelle Rezepte mit modernen Akzenten.']
        ]
    ],
    'cta' => [
        'title' => ['tr' => 'Özel günleriniz için sipariş verin!', 'en' => 'Order for your special occasions!', 'de' => 'Bestellen Sie für Ihre besonderen Anlässe!'],
        'description' => ['tr' => 'Doğum günü, nişan, düğün veya özel kutlamalarınız için kişiye özel pasta tasarımları yapıyoruz.', 'en' => 'We design custom cakes for birthdays, engagements, weddings or special celebrations.', 'de' => 'Wir entwerfen individuelle Kuchen für Geburtstage, Verlobungen, Hochzeiten oder besondere Feiern.']
    ],
    'supportedLangs' => array_values(array_map(function($lang) {
        $meta = LANG_META[$lang] ?? ['flag' => '🏳️', 'name' => strtoupper($lang), 'native' => strtoupper($lang)];
        return [
            'code' => $lang,
            'flag' => $meta['flag'],
            'name' => $meta['name'],
            'native' => $meta['native']
        ];
    }, get_supported_langs())),
    'timeline' => $timeline,
    'quote' => $quote
];

json_response($info);
