<?php
/**
 * Admin Layout Template
 * Her admin sayfasında include edilir
 * 
 * Kullanım:
 *   $pageTitle = 'Ürünler';
 *   $currentPage = 'products';
 *   include __DIR__ . '/includes/layout.php';
 *   // ... sayfa içeriği layout_content() fonksiyonunda
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/upload.php';

auth_require();

$user = auth_user();

// Sayfa bazlı yetki kontrolü
$currentPage = $currentPage ?? '';
$alwaysAccessible = ['dashboard', ''];

// Şifre değiştirmesi gereken kullanıcılar settings'e erişebilmeli
$mustChangePassword = isset($_SESSION['must_change_password']) && $_SESSION['must_change_password'];
if ($mustChangePassword && $currentPage === 'settings') {
    // Şifre değişikliği zorunlu — erişime izin ver
} elseif (!in_array($currentPage, $alwaysAccessible) && function_exists('auth_require_permission')) {
    try {
        auth_require_permission($currentPage);
    } catch (\Exception $e) {
        // Permission kontrolü hata verirse erişime izin ver
    }
}

// Onay bekleyen yorum sayısı (sidebar badge)
$pendingReviews = db_scalar("SELECT COUNT(*) FROM reviews WHERE status = 'pending'") ?? 0;
$newOrders = db_scalar("SELECT COUNT(*) FROM orders WHERE status = 'new'") ?? 0;

/**
 * Layout header'ı render et
 */
function layout_header(string $pageTitle, string $currentPage): void {
    global $user, $pendingReviews, $newOrders;
    
    $navItems = [
        ['id' => 'dashboard', 'icon' => 'dashboard', 'label' => 'Gösterge Paneli', 'url' => 'dashboard.php'],
        ['id' => 'divider', 'label' => 'İçerik Yönetimi'],
        ['id' => 'products', 'icon' => 'bakery_dining', 'label' => 'Ürünler', 'url' => 'pages/products.php'],
        ['id' => 'categories', 'icon' => 'category', 'label' => 'Kategoriler', 'url' => 'pages/categories.php'],
        ['id' => 'references', 'icon' => 'stars', 'label' => 'Referanslar', 'url' => 'pages/references.php'],
        ['id' => 'about', 'icon' => 'info', 'label' => 'Hakkımızda', 'url' => 'pages/about.php'],
        ['id' => 'divider2', 'label' => 'Müşteri'],
        ['id' => 'reviews', 'icon' => 'rate_review', 'label' => 'Yorumlar', 'url' => 'pages/reviews.php', 'badge' => $pendingReviews],
        ['id' => 'orders', 'icon' => 'shopping_cart', 'label' => 'Siparişler', 'url' => 'pages/orders.php', 'badge' => $newOrders],
        ['id' => 'reports', 'icon' => 'analytics', 'label' => 'Raporlar', 'url' => 'pages/reports.php'],
        ['id' => 'divider3', 'label' => 'Sistem'],
        ['id' => 'users', 'icon' => 'group', 'label' => 'Kullanıcılar', 'url' => 'pages/users.php'],
        ['id' => 'settings', 'icon' => 'settings', 'label' => 'Ayarlar', 'url' => 'pages/settings.php'],
        ['id' => 'media', 'icon' => 'photo_library', 'label' => 'Medya', 'url' => 'pages/media.php'],
    ];
    
    // Base URL hesapla (pages/ içindeyse farklı)
    $inPages = str_contains($_SERVER['SCRIPT_NAME'], '/pages/');
    $base = $inPages ? '../' : '';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | Admin</title>
    <link rel="icon" type="image/x-icon" href="<?= $base ?>../img/logo.ico">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@400,0..1&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $base ?>assets/css/admin.css">
    <meta name="robots" content="noindex, nofollow">
    <!-- PWA -->
    <link rel="manifest" href="<?= $base ?>manifest.json">
    <meta name="theme-color" content="#ec6d13">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="ÖDP Admin">
    <link rel="apple-touch-icon" href="<?= $base ?>../img/logo.svg">
</head>
<body data-api-base="<?= $base ?>api/">
<div class="admin-layout">
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-brand">
            <img src="<?= $base ?>../img/logo.svg" alt="Logo" onerror="this.style.display='none'">
            <span>Admin Panel</span>
        </div>
        <nav class="sidebar-nav">
            <?php foreach ($navItems as $item): ?>
                <?php if (str_starts_with($item['id'], 'divider')): ?>
                    <div class="nav-section">
                        <div class="nav-section-title"><?= $item['label'] ?></div>
                    </div>
                <?php else: ?>
                    <?php 
                    $pageId = $item['id'];
                    $isPublicPage = in_array($pageId, ['dashboard']);
                    if (!$isPublicPage && function_exists('auth_has_permission') && !auth_has_permission($pageId)) continue;
                    ?>
                    <a href="<?= $base . $item['url'] ?>" class="nav-link <?= $currentPage === $item['id'] ? 'active' : '' ?>">
                        <span class="material-symbols-outlined icon"><?= $item['icon'] ?></span>
                        <?= $item['label'] ?>
                        <?php if (!empty($item['badge']) && $item['badge'] > 0): ?>
                            <span class="badge"><?= $item['badge'] ?></span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-footer">
            v<?= ADMIN_VERSION ?> · <?= SITE_NAME ?>
        </div>
    </aside>

    <!-- Main -->
    <div class="main-content">
        <header class="top-header">
            <div class="top-header-left">
                <button class="hamburger material-symbols-outlined" aria-label="Menü">menu</button>
                <h2><?= e($pageTitle) ?></h2>
            </div>
            <div class="top-header-right">
                <?php 
                    $host = $_SERVER['HTTP_HOST'] ?? '';
                    if (str_starts_with($host, 'admin.')) {
                        $siteUrl = 'https://' . substr($host, 6);
                    } else {
                        $siteUrl = $base . '../index.html';
                    }
                ?>

                <a href="<?= $siteUrl ?>" target="_blank" class="btn btn-sm btn-secondary" title="Siteyi görüntüle">
                    <span class="material-symbols-outlined icon">open_in_new</span>
                    Site
                </a>
                <a href="<?= $base ?>pages/orders.php" class="btn btn-sm btn-icon" id="notification-bell" title="Siparişler" style="position: relative;">
                    <span class="material-symbols-outlined">notifications</span>
                    <span id="notification-badge" style="display:none;position:absolute;top:-4px;right:-4px;background:#ef4444;color:#fff;font-size:0.6rem;font-weight:800;min-width:18px;height:18px;border-radius:50%;align-items:center;justify-content:center;line-height:1;">0</span>
                </a>
                <div class="user-badge">
                    <span class="material-symbols-outlined icon">person</span>
                    <?= e($user['username']) ?>
                </div>
                <form method="POST" action="<?= $base ?>index.php" style="display:inline;margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="logout">
                    <button type="submit" class="btn btn-sm btn-icon" title="Çıkış">
                        <span class="material-symbols-outlined">logout</span>
                    </button>
                </form>
            </div>
        </header>
        <div class="page-body">
<?php
}

/**
 * Layout footer'ı render et
 */
function layout_footer(): void {
?>
        </div>
    </div>
</div>
<script src="<?= str_contains($_SERVER['SCRIPT_NAME'], '/pages/') ? '../' : '' ?>assets/js/admin.js"></script>
<script>
if ('serviceWorker' in navigator) {
    const swBase = '<?= str_contains($_SERVER['SCRIPT_NAME'], '/pages/') ? '../' : '' ?>';
    navigator.serviceWorker.register(swBase + 'sw.js', { scope: '/admin/' })
        .then(reg => console.log('Admin SW registered'))
        .catch(err => console.log('Admin SW failed:', err));
}
</script>
</body>
</html>
<?php
}

/**
 * Flash mesaj göster (session-based)
 */
function set_flash(string $type, string $message, bool $raw = false): void {
    auth_start_session();
    $_SESSION['flash'] = ['type' => $type, 'message' => $raw ? $message : e($message)];
}

function get_flash(): ?array {
    auth_start_session();
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function render_flash(): void {
    $flash = get_flash();
    if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] ?>">
            <span class="material-symbols-outlined icon"><?= $flash['type'] === 'success' ? 'check_circle' : ($flash['type'] === 'error' ? 'error' : 'info') ?></span>
            <?= $flash['message'] ?>
        </div>
    <?php endif;
}

/**
 * Multilang form alanları oluştur (dinamik dil desteği)
 */
function render_lang_tabs(string $groupId): void {
    $langs = get_supported_langs();
    $langMeta = LANG_META;
?>
    <div class="lang-tabs" data-group="<?= $groupId ?>">
        <?php foreach ($langs as $i => $lang): 
            $meta = $langMeta[$lang] ?? ['flag' => '🏳️', 'native' => strtoupper($lang)];
            $isActive = $i === 0 ? 'active' : '';
        ?>
        <button type="button" class="lang-tab <?= $isActive ?>" data-lang="<?= $lang ?>"><?= $meta['flag'] ?> <?= $meta['native'] ?></button>
        <?php endforeach; ?>
    </div>
<?php
}

function render_lang_input(string $groupId, string $fieldName, string $label, array $values = [], string $type = 'text'): void {
    $langs = get_supported_langs();
    $langMeta = LANG_META;
    foreach ($langs as $i => $lang) {
        $key = $fieldName . '_' . $lang;
        $val = $values[$key] ?? '';
        $isActive = $i === 0 ? 'active' : '';
        $required = $i === 0 ? 'required' : '';
        $meta = $langMeta[$lang] ?? ['flag' => '🏳️', 'native' => strtoupper($lang)];
?>
    <div class="lang-content <?= $isActive ?>" data-group="<?= $groupId ?>" data-lang="<?= $lang ?>">
        <div class="form-group">
            <label for="<?= $key ?>"><?= $label ?> (<?= $meta['flag'] ?> <?= strtoupper($lang) ?>)</label>
            <?php if ($type === 'textarea'): ?>
                <textarea id="<?= $key ?>" name="<?= $key ?>" class="form-control" <?= $required ?>><?= e($val) ?></textarea>
            <?php else: ?>
                <input type="text" id="<?= $key ?>" name="<?= $key ?>" class="form-control" value="<?= e($val) ?>" <?= $required ?>>
            <?php endif; ?>
        </div>
    </div>
<?php
    }
}


/**
 * JSON sync fonksiyonları kaldırıldı.
 * Frontend artık doğrudan /admin/api/ endpointlerinden DB'yi okur.
 * Eski fonksiyonlar: sync_products_json(), sync_categories_json(), sync_references_json()
 */

