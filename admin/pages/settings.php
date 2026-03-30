<?php
/**
 * Settings — Site Ayarları, Şifre Yönetimi, Güvenlik Paneli
 * OWASP: A07, A09
 */
$pageTitle = 'Ayarlar';
$currentPage = 'settings';
require_once __DIR__ . '/../includes/layout.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = $_POST['action'] ?? '';
    
    // Şifre değiştirme için ayrı CSRF kontrolü — csrf_require() HTTP 403 die() ile 
    // kullanıcıya net mesaj vermiyordu, bu yüzden manual kontrol yapıyoruz
    if (!csrf_verify()) {
        error_log("[SETTINGS] CSRF verification FAILED for action: $postAction");
        set_flash('error', 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.');
        header('Location: settings.php');
        exit;
    }
    
    // Site ayarları kaydet
    if ($postAction === 'save_settings') {
        // Kaydedilebilir tüm ayar anahtarları (güvenlik: whitelist)
        $allowedKeys = [
            'site_phone', 'site_email', 'site_address', 'site_district', 'site_city',
            'whatsapp_number', 'instagram_url', 'facebook_url', 'tiktok_url',
            'google_maps_url', 'google_maps_embed',
            'working_hours_weekday', 'working_hours_weekend',
        ];
        // Meta açıklama — tüm aktif diller için
        foreach (get_supported_langs() as $lang) {
            $allowedKeys[] = 'meta_description_' . $lang;
        }
        
        // Sadece POST'ta GERÇEKTEN bulunan alanları kaydet
        // Bu sayede İletişim formu Sosyal Medya'yı, Sosyal Medya formu İletişim'i silmez
        $savedCount = 0;
        foreach ($allowedKeys as $key) {
            if (!array_key_exists($key, $_POST)) continue; // POST'ta yoksa atla
            $value = sanitize_text($_POST[$key]);
            db_set_setting($key, $value);
            $savedCount++;
        }
        log_security_event('settings_updated', 'info', auth_user()['id'], "Site settings updated ($savedCount keys)");
        set_flash('success', 'Ayarlar kaydedildi.');
        header('Location: settings.php');
        exit;
    }
    
    // Şifre değiştir (güçlülük kontrolü + onay)
    if ($postAction === 'change_password') {
        $user = auth_user();
        $result = auth_change_password(
            $user['id'],
            $_POST['current_password'] ?? '',
            $_POST['new_password'] ?? '',
            $_POST['confirm_password'] ?? ''
        );
        
        if ($result['success']) {
            // Şifre değişti → oturumu kapat, login sayfasına yönlendir
            auth_logout();
            header('Location: ../index.php?msg=password_changed');
            exit;
        } else {
            set_flash('error', $result['error']);
            header('Location: settings.php#password');
            exit;
        }
    }
    
    // Kurtarma Anahtarı oluştur
    if ($postAction === 'generate_recovery_key') {
        $user = auth_user();
        $result = auth_generate_recovery_key($user['id']);
        if ($result['success']) {
            set_flash('success', 
                "<div style='margin-bottom: 8px;'>🔑 <strong>Kurtarma Anahtarınız oluşturuldu:</strong></div>" .
                "<code style='user-select: all; font-size: 1.1em; background: var(--surface-hover); padding: 8px 14px; border-radius: 6px; display: block; text-align: center; letter-spacing: 2px; font-weight: 700;'>{$result['key']}</code>" .
                "<div style='margin-top: 8px; font-size: 0.8rem; color: var(--text-muted);'>⚠️ Bu anahtarı hemen güvenli bir yere kaydedin. Tekrar gösterilmeyecektir.<br>Şifrenizi unutursanız bu anahtarla sıfırlayabilirsiniz.</div>",
                true
            );
        } else {
            set_flash('error', $result['error']);
        }
        header('Location: settings.php#recovery');
        exit;
    }
    
    // Güvenlik olaylarını temizle
    if ($postAction === 'clear_security_logs') {
        db_execute("DELETE FROM security_events WHERE created_at < datetime('now', '-7 day')");
        db_execute("DELETE FROM login_logs WHERE created_at < datetime('now', '-30 day')");
        db_execute("DELETE FROM rate_limits WHERE created_at < datetime('now', '-1 hour')");
        log_security_event('logs_cleared', 'info', auth_user()['id'], 'Security logs cleared');
        set_flash('success', 'Eski güvenlik logları temizlendi.');
        header('Location: settings.php#security');
        exit;
    }
    
    // Hero görsel kaydet
    if ($postAction === 'save_hero_images') {
        $heroKeys = ['hero_image_home', 'hero_image_about', 'hero_image_products', 'hero_image_contact'];
        $heroLabels = ['Ana Sayfa', 'Hakkımızda', 'Ürünler', 'İletişim'];
        
        foreach ($heroKeys as $i => $key) {
            // URL olarak girilmişse
            $urlValue = sanitize_text($_POST[$key . '_url'] ?? '');
            if (!empty($urlValue)) {
                db_set_setting($key, $urlValue);
                continue;
            }
            
            // Dosya yüklenmişse
            if (!empty($_FILES[$key]['name']) && $_FILES[$key]['error'] === UPLOAD_ERR_OK) {
                $result = upload_file($_FILES[$key], 'hero');
                if ($result['success']) {
                    // Eski dosyayı sil
                    $oldPath = get_setting($key);
                    if ($oldPath && str_starts_with($oldPath, 'uploads/')) {
                        delete_file($oldPath);
                    }
                    db_set_setting($key, $result['path']);
                } else {
                    set_flash('error', $heroLabels[$i] . ': ' . $result['error']);
                    header('Location: settings.php#hero');
                    exit;
                }
            }
        }
        log_security_event('hero_images_updated', 'info', auth_user()['id'], 'Hero images updated');
        set_flash('success', 'Hero görselleri kaydedildi.');
        header('Location: settings.php#hero');
        exit;
    }
    
    // Dil ayarlarını kaydet
    if ($postAction === 'save_languages') {
        $langAction = $_POST['lang_action'] ?? '';
        $langCode = preg_replace('/[^a-z]/', '', strtolower($_POST['lang_code'] ?? ''));
        
        // Geçerli dil kodu kontrolü
        if (empty($langCode) || !isset(LANG_META[$langCode])) {
            set_flash('error', 'Geçersiz dil kodu.');
            header('Location: settings.php#languages');
            exit;
        }
        
        // Mevcut dilleri al
        $currentLangs = get_supported_langs();
        
        if ($langAction === 'add' && !in_array($langCode, $currentLangs)) {
            $currentLangs[] = $langCode;
            
            // Yeni dil için DB kolonlarını ekle (migration)
            $db = get_db();
            $langTables = [
                'categories' => ['name', 'description'],
                'products' => ['name', 'description', 'unit'],
                'reference_items' => ['title', 'description'],
                'reference_categories' => ['name'],
            ];
            foreach ($langTables as $table => $fields) {
                foreach ($fields as $field) {
                    $col = "{$field}_{$langCode}";
                    try {
                        $db->exec("ALTER TABLE {$table} ADD COLUMN {$col} TEXT");
                    } catch (\PDOException $e) {
                        // Kolon zaten var
                    }
                }
            }
            $msg = LANG_META[$langCode]['native'] . ' dili eklendi.';
        } elseif ($langAction === 'remove' && $langCode !== 'tr') {
            $currentLangs = array_values(array_diff($currentLangs, [$langCode]));
            $msg = LANG_META[$langCode]['native'] . ' dili kaldırıldı.';
        } else {
            set_flash('error', 'Geçersiz işlem.');
            header('Location: settings.php#languages');
            exit;
        }
        
        // Türkçe her zaman başta
        if (!in_array('tr', $currentLangs)) array_unshift($currentLangs, 'tr');
        
        db_set_setting('supported_langs', json_encode(array_values($currentLangs)));
        
        log_security_event('languages_updated', 'info', auth_user()['id'], 'Languages: ' . implode(', ', $currentLangs));
        set_flash('success', $msg);
        header('Location: settings.php#languages');
        exit;
    }
}

// Mevcut ayarları getir
// Login logları
$loginLogs = db_fetch_all("SELECT * FROM login_logs ORDER BY created_at DESC LIMIT 20");

// Güvenlik olayları
$securityEvents = db_fetch_all("SELECT * FROM security_events ORDER BY created_at DESC LIMIT 30");

// Güvenlik istatistikleri
$secStats = [
    'failed_logins_24h' => db_scalar("SELECT COUNT(*) FROM login_logs WHERE success = 0 AND created_at > datetime('now', '-1 day')"),
    'lockouts_24h' => db_scalar("SELECT COUNT(*) FROM security_events WHERE event_type = 'account_locked' AND created_at > datetime('now', '-1 day')"),
    'rate_limits_24h' => db_scalar("SELECT COUNT(*) FROM security_events WHERE event_type = 'rate_limit_exceeded' AND created_at > datetime('now', '-1 day')"),
    'total_events' => db_scalar("SELECT COUNT(*) FROM security_events"),
];

// Kullanıcı bilgisi
$currentUserFull = db_fetch("SELECT * FROM users WHERE id = :id", [':id' => auth_user()['id']]);

layout_header($pageTitle, $currentPage);
render_flash();

// ═══ İlk giriş şifre değişikliği zorunluluğu — SADECE şifre formu göster ═══
// DB'den kontrol et — session tutarsızlıklarını önler
if ($currentUserFull && (int)($currentUserFull['must_change_password'] ?? 0) === 1):
?>
    <div class="alert alert-warning" style="background: rgba(255,165,0,0.1); border-left: 4px solid #ffa500; padding: 16px; margin-bottom: 20px;">
        <span class="material-symbols-outlined icon" style="color: #ffa500;">warning</span>
        <strong>Güvenlik Uyarısı:</strong> İlk girişinizde varsayılan şifrenizi değiştirmeniz zorunludur. Devam etmek için yeni bir şifre belirleyin.
    </div>
    
    <div style="max-width: 500px; margin: 0 auto;">
        <div class="card" id="password">
            <div class="card-header"><h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">lock</span> Şifre Değiştir</h3></div>
            <form method="POST" action="settings.php">
                <div class="card-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">
                    
                    <div class="form-group">
                        <label for="current_password">Mevcut Şifre</label>
                        <input type="password" id="current_password" name="current_password" class="form-control" required autocomplete="current-password"
                               placeholder="Size verilen şifreyi girin">
                    </div>
                    <div class="form-group">
                        <label for="new_password">Yeni Şifre</label>
                        <input type="password" id="new_password" name="new_password" class="form-control" required minlength="8" autocomplete="new-password"
                               oninput="checkPasswordStrength(this.value)" placeholder="En az 8 karakter">
                        <div id="password-strength" style="margin-top: 6px;"></div>
                        <span class="form-hint">En az 8 karakter, 1 büyük harf, 1 küçük harf, 1 rakam</span>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Yeni Şifre (Tekrar)</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="8" autocomplete="new-password"
                               placeholder="Yeni şifrenizi tekrar girin">
                    </div>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center;">
                        <span class="material-symbols-outlined icon">key</span> Şifreyi Değiştir
                    </button>
                </div>
            </form>
        </div>
    </div>

<?php
// Şifre güçlülük göstergesi JS
?>
<div id="settings-page-config" data-csrf-token="<?= e(csrf_token()) ?>" data-restore-endpoint="../api/restore.php" hidden></div>
<script src="../assets/js/settings.js"></script>
<?php
layout_footer();
exit; // must_change_password modunda sayfanın geri kalanını gösterme
endif;
?>

<!-- ═══ SEKMELİ AYARLAR ARAYÜZÜ ═══ -->
<style>
.settings-header {
    display: flex; align-items: center; gap: 16px; margin-bottom: 24px;
    padding: 20px 24px; background: linear-gradient(135deg, rgba(236,109,19,0.08), rgba(236,109,19,0.02));
    border-radius: 12px; border: 1px solid rgba(236,109,19,0.12);
}
.settings-header-icon {
    width: 52px; height: 52px; border-radius: 12px;
    background: linear-gradient(135deg, #ec6d13, #f59e0b);
    display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.settings-header-icon .material-symbols-outlined { font-size: 26px; color: #fff; }
.settings-header-info h2 { font-size: 1.05rem; font-weight: 700; margin: 0 0 4px; }
.settings-header-info p { font-size: 0.78rem; color: var(--text-muted); margin: 0; }
.settings-tabs { display: flex; gap: 2px; border-bottom: 2px solid var(--border-primary); margin-bottom: 24px; overflow-x: auto; padding-bottom: 0; scroll-snap-type: x mandatory; -webkit-overflow-scrolling: touch; scrollbar-width: none; -ms-overflow-style: none; }
.settings-tabs::-webkit-scrollbar { display: none; }
.settings-tabs .tab-btn { padding: 10px 14px; font-size: 0.8rem; font-weight: 600; color: var(--text-muted); background: none; border: none; cursor: pointer; border-bottom: 2px solid transparent; margin-bottom: -2px; display: flex; align-items: center; gap: 6px; white-space: nowrap; transition: all 0.25s ease; border-radius: 8px 8px 0 0; scroll-snap-align: start; position: relative; }
.settings-tabs .tab-btn:hover { color: var(--text-primary); background: var(--surface-hover); }
.settings-tabs .tab-btn.active { color: var(--accent); border-bottom-color: var(--accent); background: rgba(236,109,19,0.06); }
.settings-tabs .tab-btn .material-symbols-outlined { font-size: 18px; }
.settings-tabs .tab-btn .tab-label { display: inline; }
@media (max-width: 640px) {
    .settings-tabs .tab-btn { padding: 9px 10px; font-size: 0.75rem; gap: 4px; }
    .settings-tabs .tab-btn .tab-label { display: none; }
}
.tab-panel { display: none; }
.tab-panel.active { display: block; animation: settingsFadeIn 0.3s ease; }
@keyframes settingsFadeIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }
.settings-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
@media (max-width: 768px) { .settings-grid { grid-template-columns: 1fr; } }
</style>

<!-- Sayfa Başlığı -->
<div class="settings-header">
    <div class="settings-header-icon">
        <span class="material-symbols-outlined">settings</span>
    </div>
    <div class="settings-header-info">
        <h2>Site Ayarları</h2>
        <p>İletişim, sosyal medya, güvenlik ve yedekleme ayarlarınızı buradan yönetebilirsiniz.</p>
    </div>
</div>

<div class="settings-tabs" id="settings-tabs">
    <button class="tab-btn active" onclick="switchTab('general')" data-tab="general">
        <span class="material-symbols-outlined">tune</span> <span class="tab-label">Genel</span>
    </button>
    <button class="tab-btn" onclick="switchTab('hero')" data-tab="hero">
        <span class="material-symbols-outlined">image</span> <span class="tab-label">Görseller</span>
    </button>
    <button class="tab-btn" onclick="switchTab('account')" data-tab="account">
        <span class="material-symbols-outlined">person</span> <span class="tab-label">Hesap</span>
    </button>
    <button class="tab-btn" onclick="switchTab('security')" data-tab="security">
        <span class="material-symbols-outlined">shield</span> <span class="tab-label">Güvenlik</span>
    </button>
    <button class="tab-btn" onclick="switchTab('data')" data-tab="data">
        <span class="material-symbols-outlined">backup</span> <span class="tab-label">Yedekleme</span>
    </button>
    <button class="tab-btn" onclick="switchTab('languages')" data-tab="languages">
        <span class="material-symbols-outlined">translate</span> <span class="tab-label">Diller</span>
    </button>
</div>

<!-- ═══ SEKME 1: GENEL AYARLAR ═══ -->
<div class="tab-panel active" id="tab-general">
<div class="settings-grid">
    <!-- Site Bilgileri -->
    <div class="card">
        <div class="card-header"><h3><span class="material-symbols-outlined icon" style="vertical-align:-4px;margin-right:4px;">contact_phone</span> İletişim Bilgileri</h3></div>
        <form method="POST" action="settings.php" data-loading>
            <div class="card-body">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_settings">
                
                <div class="form-group">
                    <label for="site_phone">Telefon</label>
                    <input type="text" id="site_phone" name="site_phone" class="form-control" value="<?= e(get_setting('site_phone')) ?>">
                </div>
                <div class="form-group">
                    <label for="site_email">E-posta</label>
                    <input type="email" id="site_email" name="site_email" class="form-control" value="<?= e(get_setting('site_email')) ?>">
                </div>
                <div class="form-group">
                    <label for="site_address">Adres (Sokak/Cadde)</label>
                    <textarea id="site_address" name="site_address" class="form-control"><?= e(get_setting('site_address')) ?></textarea>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="form-group">
                        <label for="site_district">İlçe</label>
                        <input type="text" id="site_district" name="site_district" class="form-control" value="<?= e(get_setting('site_district', 'Varto')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="site_city">İl</label>
                        <input type="text" id="site_city" name="site_city" class="form-control" value="<?= e(get_setting('site_city', 'Muş')) ?>">
                    </div>
                </div>
                
                <h4 style="margin: 16px 0 8px; color: var(--text-secondary);">Çalışma Saatleri</h4>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="form-group">
                        <label for="working_hours_weekday">Hafta İçi</label>
                        <input type="text" id="working_hours_weekday" name="working_hours_weekday" class="form-control" placeholder="08:00 - 22:00" value="<?= e(get_setting('working_hours_weekday')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="working_hours_weekend">Hafta Sonu</label>
                        <input type="text" id="working_hours_weekend" name="working_hours_weekend" class="form-control" placeholder="09:00 - 23:00" value="<?= e(get_setting('working_hours_weekend')) ?>">
                    </div>
                </div>
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-primary"><span class="material-symbols-outlined icon">save</span> Kaydet</button>
            </div>
        </form>
    </div>

    <!-- Sosyal Medya & SEO -->
    <div class="card">
        <div class="card-header"><h3><span class="material-symbols-outlined icon" style="vertical-align:-4px;margin-right:4px;">share</span> Sosyal Medya & SEO</h3></div>
        <form method="POST" action="settings.php" data-loading>
            <div class="card-body">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_settings">
                
                <div class="form-group">
                    <label for="whatsapp_number">WhatsApp No</label>
                    <input type="text" id="whatsapp_number" name="whatsapp_number" class="form-control" placeholder="905xxxxxxxxx" value="<?= e(get_setting('whatsapp_number')) ?>">
                </div>
                <div class="form-group">
                    <label for="instagram_url">Instagram URL</label>
                    <input type="url" id="instagram_url" name="instagram_url" class="form-control" value="<?= e(get_setting('instagram_url')) ?>">
                </div>
                <div class="form-group">
                    <label for="facebook_url">Facebook URL</label>
                    <input type="url" id="facebook_url" name="facebook_url" class="form-control" value="<?= e(get_setting('facebook_url')) ?>">
                </div>
                <div class="form-group">
                    <label for="tiktok_url">TikTok URL</label>
                    <input type="url" id="tiktok_url" name="tiktok_url" class="form-control" value="<?= e(get_setting('tiktok_url')) ?>">
                </div>
                
                <h4 style="margin: 16px 0 8px; color: var(--text-secondary);">Google Harita</h4>
                <div class="form-group">
                    <label for="google_maps_url">Google Maps Linki</label>
                    <input type="url" id="google_maps_url" name="google_maps_url" class="form-control" placeholder="https://maps.app.goo.gl/..." value="<?= e(get_setting('google_maps_url')) ?>">
                </div>
                <div class="form-group">
                    <label for="google_maps_embed">Google Maps Embed URL</label>
                    <input type="url" id="google_maps_embed" name="google_maps_embed" class="form-control" placeholder="https://www.google.com/maps/embed?pb=..." value="<?= e(get_setting('google_maps_embed')) ?>">
                </div>
                
                <h4 style="margin: 16px 0 8px; color: var(--text-secondary);">SEO Meta Açıklaması</h4>
                <?php render_lang_tabs('meta'); ?>
                <?php 
                $metaValues = [];
                foreach (get_supported_langs() as $ml) {
                    $metaValues['meta_description_' . $ml] = get_setting('meta_description_' . $ml);
                }
                render_lang_input('meta', 'meta_description', 'Meta Açıklama', $metaValues, 'textarea'); 
                ?>
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-primary"><span class="material-symbols-outlined icon">save</span> Kaydet</button>
            </div>
        </form>
    </div>
</div>
</div>

<!-- ═══ SEKME 2: HERO GÖRSELLERİ ═══ -->
<div class="tab-panel" id="tab-hero">
    <div class="card">
        <div class="card-header"><h3><span class="material-symbols-outlined icon" style="vertical-align:-4px;margin-right:4px;">image</span> Hero Görselleri</h3></div>
        <form method="POST" enctype="multipart/form-data" data-loading>
            <div class="card-body">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_hero_images">
                
                <p class="text-muted" style="font-size: 0.82rem; margin-bottom: 16px; line-height: 1.5;">
                    Her sayfanın hero bölümü için görsel yükleyin veya URL girin. Boş bırakılan alanlarda mevcut görsel korunur.
                </p>
                
                <?php
                $heroSettings = [
                    ['key' => 'hero_image_home', 'label' => 'Ana Sayfa', 'icon' => 'home'],
                    ['key' => 'hero_image_about', 'label' => 'Hakkımızda', 'icon' => 'info'],
                    ['key' => 'hero_image_products', 'label' => 'Ürünler', 'icon' => 'bakery_dining'],
                    ['key' => 'hero_image_contact', 'label' => 'İletişim', 'icon' => 'mail'],
                ];
                foreach ($heroSettings as $hero): 
                    $currentVal = get_setting($hero['key']);
                ?>
                <div style="background: var(--surface-hover); border-radius: 8px; padding: 12px; margin-bottom: 12px;">
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                        <span class="material-symbols-outlined" style="font-size: 18px; color: var(--color-primary);"><?= $hero['icon'] ?></span>
                        <strong style="font-size: 0.85rem;"><?= $hero['label'] ?></strong>
                        <?php if ($currentVal): ?>
                            <span class="status status-approved" style="font-size: 0.65rem; margin-left: auto;">Ayarlanmış</span>
                        <?php else: ?>
                            <span class="status status-pending" style="font-size: 0.65rem; margin-left: auto;">Varsayılan</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($currentVal): ?>
                        <div style="margin-bottom: 8px; border-radius: 6px; overflow: hidden; max-height: 80px;">
                            <img src="<?= e(str_starts_with($currentVal, 'http') ? $currentVal : '../' . $currentVal) ?>" 
                                 style="width: 100%; height: 80px; object-fit: cover;" alt="Hero Preview"
                                 onerror="this.style.display='none'">
                        </div>
                    <?php endif; ?>
                    <div class="form-group" style="margin-bottom: 6px;">
                        <label for="<?= $hero['key'] ?>" style="font-size: 0.75rem;">Dosya Yükle</label>
                        <input type="file" id="<?= $hero['key'] ?>" name="<?= $hero['key'] ?>" accept="image/*" class="form-control" style="font-size: 0.8rem; padding: 6px;">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="<?= $hero['key'] ?>_url" style="font-size: 0.75rem;">veya URL</label>
                        <input type="url" id="<?= $hero['key'] ?>_url" name="<?= $hero['key'] ?>_url" class="form-control" style="font-size: 0.8rem;" placeholder="https://..." value="<?= e(str_starts_with($currentVal, 'http') ? $currentVal : '') ?>">
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="card-footer">
                <button type="submit" class="btn btn-primary"><span class="material-symbols-outlined icon">save</span> Görselleri Kaydet</button>
            </div>
        </form>
    </div>
</div>

<!-- ═══ SEKME 3: HESAP ═══ -->
<div class="tab-panel" id="tab-account">
<div class="settings-grid">
    <!-- Şifre Değiştirme -->
    <div class="card">
        <div class="card-header"><h3><span class="material-symbols-outlined icon" style="vertical-align:-4px;margin-right:4px;">lock</span> Şifre Değiştir</h3></div>
            <form method="POST" data-loading>
                <div class="card-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">
                    
                    <?php if ($currentUserFull['password_changed_at']): ?>
                        <p class="text-muted" style="font-size: 0.8rem; margin-bottom: 12px;">
                            Son şifre değişikliği: <?= date('d.m.Y H:i', strtotime($currentUserFull['password_changed_at'])) ?>
                        </p>
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label for="current_password">Mevcut Şifre</label>
                        <input type="password" id="current_password" name="current_password" class="form-control" required autocomplete="current-password">
                    </div>
                    <div class="form-group">
                        <label for="new_password">Yeni Şifre</label>
                        <input type="password" id="new_password" name="new_password" class="form-control" required minlength="8" autocomplete="new-password"
                               oninput="checkPasswordStrength(this.value)">
                        <div id="password-strength" style="margin-top: 6px;"></div>
                        <span class="form-hint">En az 8 karakter, 1 büyük harf, 1 küçük harf, 1 rakam</span>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Yeni Şifre (Tekrar)</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="8" autocomplete="new-password">
                    </div>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-primary"><span class="material-symbols-outlined icon">key</span> Değiştir</button>
                </div>
            </form>
        </div>
        
        <!-- Kurtarma Anahtarı -->
        <div class="card mb-20" id="recovery">
            <div class="card-header"><h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">key</span> Kurtarma Anahtarı</h3></div>
            <form method="POST" data-loading>
                <div class="card-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="generate_recovery_key">
                    
                    <?php
                    $currentUser = auth_user();
                    $hasKey = !empty(db_fetch("SELECT recovery_key_hash FROM users WHERE id = :id AND recovery_key_hash IS NOT NULL", [':id' => $currentUser['id']]));
                    ?>
                    
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 14px; padding: 12px; background: var(--bg-input); border-radius: 8px;">
                        <?php if ($hasKey): ?>
                            <span class="material-symbols-outlined" style="font-size: 20px; color: var(--success);">check_circle</span>
                            <span style="font-size: 0.85rem;">Aktif kurtarma anahtarınız <strong>mevcut</strong>.</span>
                        <?php else: ?>
                            <span class="material-symbols-outlined" style="font-size: 20px; color: var(--warning);">warning</span>
                            <span style="font-size: 0.85rem;">Henüz kurtarma anahtarı oluşturmadınız.</span>
                        <?php endif; ?>
                    </div>
                    
                    <p class="text-muted" style="font-size: 0.82rem; margin-bottom: 8px; line-height: 1.5;">
                        Şifrenizi unutursanız bu anahtarla sıfırlayabilirsiniz. Anahtar <strong>süresiz</strong> ve <strong>tek kullanımlıktır</strong>. 
                        Kullanıldıktan sonra yenisini oluşturmanız gerekir.
                    </p>
                    
                    <div style="padding: 10px; background: rgba(239, 68, 68, 0.06); border: 1px solid rgba(239, 68, 68, 0.15); border-radius: 6px; font-size: 0.78rem; color: var(--text-secondary);">
                        <span class="material-symbols-outlined" style="vertical-align: -3px; font-size: 14px; color: var(--danger); margin-right: 2px;">warning</span>
                        <?php if ($hasKey): ?>
                            Yeniden oluşturursanız eski anahtarınız <strong>geçersiz</strong> olur.
                        <?php else: ?>
                            Anahtarı oluşturunca güvenli bir yere not edin. Tekrar gösterilmez.
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-primary" onclick="return confirm('<?= $hasKey ? 'Mevcut anahtarınız geçersiz olacak. Devam?' : 'Kurtarma anahtarı oluşturulacak. Devam?' ?>')">
                        <span class="material-symbols-outlined icon">key</span>
                        <?= $hasKey ? 'Yeniden Oluştur' : 'Anahtar Oluştur' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
</div>

<!-- ═══ SEKME 4: GÜVENLİK ═══ -->
<div class="tab-panel" id="tab-security">
<div class="settings-grid">
    <!-- Güvenlik Özeti -->
    <div class="card">
        <div class="card-header">
            <h3><span class="material-symbols-outlined icon" style="vertical-align:-4px;margin-right:4px;">shield</span> Güvenlik Durumu</h3>
            </div>
            <div class="card-body">
                <div class="grid-2" style="gap: 12px;">
                    <div style="background: var(--surface-hover); border-radius: 8px; padding: 12px; text-align: center;">
                        <div style="font-size: 1.5rem; font-weight: 700; color: <?= $secStats['failed_logins_24h'] > 5 ? '#e74c3c' : 'var(--success)' ?>;"><?= $secStats['failed_logins_24h'] ?></div>
                        <div class="text-muted" style="font-size: 0.75rem;">Başarısız Giriş (24s)</div>
                    </div>
                    <div style="background: var(--surface-hover); border-radius: 8px; padding: 12px; text-align: center;">
                        <div style="font-size: 1.5rem; font-weight: 700; color: <?= $secStats['lockouts_24h'] > 0 ? '#e74c3c' : 'var(--success)' ?>;"><?= $secStats['lockouts_24h'] ?></div>
                        <div class="text-muted" style="font-size: 0.75rem;">Hesap Kilitleme (24s)</div>
                    </div>
                    <div style="background: var(--surface-hover); border-radius: 8px; padding: 12px; text-align: center;">
                        <div style="font-size: 1.5rem; font-weight: 700; color: <?= $secStats['rate_limits_24h'] > 0 ? '#ffa500' : 'var(--success)' ?>;"><?= $secStats['rate_limits_24h'] ?></div>
                        <div class="text-muted" style="font-size: 0.75rem;">Rate Limit (24s)</div>
                    </div>
                    <div style="background: var(--surface-hover); border-radius: 8px; padding: 12px; text-align: center;">
                        <div style="font-size: 1.5rem; font-weight: 700;"><?= $secStats['total_events'] ?></div>
                        <div class="text-muted" style="font-size: 0.75rem;">Toplam Olay</div>
                    </div>
                </div>
                
                <form method="POST" style="margin-top: 12px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="clear_security_logs">
                    <button type="submit" class="btn btn-sm btn-icon" style="width: 100%; justify-content: center; gap: 6px; color: var(--text-muted);">
                        <span class="material-symbols-outlined" style="font-size: 16px;">delete_sweep</span> Eski logları temizle
                    </button>
                </form>
            </div>
        </div>
        
        <!-- Güvenlik Olayları -->
        <div class="card mb-20">
            <div class="card-header"><h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">security</span> Güvenlik Olayları</h3></div>
            <div class="table-container" style="max-height: 300px; overflow-y: auto;">
                <table>
                    <thead><tr><th>Olay</th><th>Seviye</th><th>IP</th><th>Tarih</th></tr></thead>
                    <tbody>
                    <?php if (empty($securityEvents)): ?>
                        <tr><td colspan="4" class="text-center text-muted" style="padding: 16px;">Güvenlik olayı yok.</td></tr>
                    <?php else: ?>
                        <?php foreach ($securityEvents as $evt): ?>
                            <tr>
                                <td style="max-width: 200px; word-break: break-word;">
                                    <small><?= e($evt['event_type']) ?></small>
                                    <?php if ($evt['details']): ?>
                                        <br><small class="text-muted"><?= e(substr($evt['details'], 0, 80)) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="status status-<?= match($evt['severity']) { 
                                        'critical' => 'rejected', 
                                        'warning' => 'pending', 
                                        default => 'approved' 
                                    } ?>" style="font-size: 0.7rem;"><?= ucfirst($evt['severity']) ?></span>
                                </td>
                                <td class="text-muted" style="font-size: 0.75rem;"><?= e($evt['ip_address'] ?? '-') ?></td>
                                <td class="text-muted" style="font-size: 0.75rem; white-space: nowrap;"><?= date('d.m H:i', strtotime($evt['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Giriş Logları -->
        <div class="card">
            <div class="card-header"><h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">history</span> Giriş Logları</h3></div>
            <div class="table-container" style="max-height: 300px; overflow-y: auto;">
                <table>
                    <thead><tr><th>Kullanıcı</th><th>IP</th><th>Durum</th><th>Tarih</th></tr></thead>
                    <tbody>
                    <?php foreach ($loginLogs as $log): ?>
                        <tr>
                            <td><?= e($log['username'] ?? '-') ?></td>
                            <td class="text-muted" style="font-size: 0.8rem;"><?= e($log['ip_address'] ?? '-') ?></td>
                            <td><span class="status status-<?= $log['success'] ? 'approved' : 'rejected' ?>" style="font-size: 0.7rem;"><?= $log['success'] ? 'OK' : 'FAIL' ?></span></td>
                            <td class="text-muted" style="font-size: 0.8rem; white-space: nowrap;"><?= date('d.m H:i', strtotime($log['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ═══ SEKME 5: VERİ YÖNETİMİ & YEDEKLEME ═══ -->
<div class="tab-panel" id="tab-data">
    <!-- Veri Yönetimi (Import / Export) -->
    <div class="card" style="margin-bottom: 16px;" id="data-management">
        <div class="card-header"><h3><span class="material-symbols-outlined icon" style="vertical-align:-4px;margin-right:4px;">swap_vert</span> Veri Yönetimi</h3></div>
            <div class="card-body">
                <!-- Export -->
                <h4 style="font-size: 0.85rem; margin-bottom: 10px; color: var(--text-primary);">📤 Dışa Aktar (CSV)</h4>
                <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px;">
                    <a href="../api/csv.php?type=products" class="btn btn-sm btn-secondary"><span class="material-symbols-outlined icon">inventory_2</span> Ürünler</a>
                    <a href="../api/csv.php?type=categories" class="btn btn-sm btn-secondary"><span class="material-symbols-outlined icon">category</span> Kategoriler</a>
                    <a href="../api/csv.php?type=reviews" class="btn btn-sm btn-secondary"><span class="material-symbols-outlined icon">reviews</span> Yorumlar</a>
                    <a href="../api/csv.php?type=settings" class="btn btn-sm btn-secondary"><span class="material-symbols-outlined icon">settings</span> Ayarlar</a>
                </div>
                
                <div style="border-top: 1px solid var(--border-primary); padding-top: 12px; margin-bottom: 16px;">
                    <a href="../api/csv.php?type=backup" class="btn btn-sm btn-primary"><span class="material-symbols-outlined icon">backup</span> Tam Veritabanı Yedeği (.db)</a>
                    <p class="text-muted" style="font-size: 0.7rem; margin-top: 6px;">SQLite veritabanının tam kopyasını indirir. Taşıma veya geri yükleme için kullanılabilir.</p>
                </div>
                
                <!-- Import -->
                <div style="border-top: 1px solid var(--border-primary); padding-top: 12px;">
                    <h4 style="font-size: 0.85rem; margin-bottom: 10px; color: var(--text-primary);">📥 İçe Aktar (CSV)</h4>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 12px;">
                        <form method="POST" action="../api/csv.php?type=products" enctype="multipart/form-data">
                            <?= csrf_field() ?>
                            <input type="hidden" name="type" value="products">
                            <input type="hidden" name="redirect" value="../pages/settings.php">
                            <input type="file" name="csv_file" accept=".csv" required id="import-prod-settings" style="display:none" onchange="this.form.submit()">
                            <label for="import-prod-settings" class="btn btn-sm btn-secondary" style="cursor:pointer;display:flex;width:100%;justify-content:center;"><span class="material-symbols-outlined icon">upload</span> Ürünler</label>
                        </form>
                        <form method="POST" action="../api/csv.php?type=categories" enctype="multipart/form-data">
                            <?= csrf_field() ?>
                            <input type="hidden" name="type" value="categories">
                            <input type="hidden" name="redirect" value="../pages/settings.php">
                            <input type="file" name="csv_file" accept=".csv" required id="import-cat-settings" style="display:none" onchange="this.form.submit()">
                            <label for="import-cat-settings" class="btn btn-sm btn-secondary" style="cursor:pointer;display:flex;width:100%;justify-content:center;"><span class="material-symbols-outlined icon">upload</span> Kategoriler</label>
                        </form>
                        <form method="POST" action="../api/csv.php?type=reviews" enctype="multipart/form-data">
                            <?= csrf_field() ?>
                            <input type="hidden" name="type" value="reviews">
                            <input type="hidden" name="redirect" value="../pages/settings.php">
                            <input type="file" name="csv_file" accept=".csv" required id="import-rev-settings" style="display:none" onchange="this.form.submit()">
                            <label for="import-rev-settings" class="btn btn-sm btn-secondary" style="cursor:pointer;display:flex;width:100%;justify-content:center;"><span class="material-symbols-outlined icon">upload</span> Yorumlar</label>
                        </form>
                        <form method="POST" action="../api/csv.php?type=settings" enctype="multipart/form-data">
                            <?= csrf_field() ?>
                            <input type="hidden" name="type" value="settings">
                            <input type="hidden" name="redirect" value="../pages/settings.php">
                            <input type="file" name="csv_file" accept=".csv" required id="import-set-settings" style="display:none" onchange="this.form.submit()">
                            <label for="import-set-settings" class="btn btn-sm btn-secondary" style="cursor:pointer;display:flex;width:100%;justify-content:center;"><span class="material-symbols-outlined icon">upload</span> Ayarlar</label>
                        </form>
                    </div>
                    
                    <p class="text-muted" style="font-size: 0.7rem; line-height: 1.5;">
                        <strong>CSV Format:</strong> UTF-8, noktalı virgül (;) ayraçlı. İlk satır sütun başlıkları.<br>
                        Mevcut ID'li satırlar güncellenir, yeni ID'li satırlar eklenir.
                    </p>
                </div>
            </div>
        </div>

<!-- Şifre Güçlülük Göstergesi JS -->


<?php
// ═══ Yedekleme Bölümü (Sadece Admin) ═══
if (auth_user()['role'] === 'admin'):
    // DB istatistikleri
    $dbFile = DB_PATH;
    $dbSize = file_exists($dbFile) ? filesize($dbFile) : 0;
    $dbSizeHuman = $dbSize > 1048576 ? number_format($dbSize / 1048576, 1) . ' MB' : number_format($dbSize / 1024, 1) . ' KB';
    
    $tableStats = [];
    $statTables = ['users', 'categories', 'products', 'orders', 'reviews', 'reference_items', 'settings'];
    foreach ($statTables as $tbl) {
        $tableStats[$tbl] = (int)db_scalar("SELECT COUNT(*) FROM $tbl");
    }
    
    // Uploads boyutu
    $uploadsSize = 0;
    $uploadsCount = 0;
    if (is_dir(UPLOADS_DIR)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(UPLOADS_DIR, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) { $uploadsSize += $file->getSize(); $uploadsCount++; }
        }
    }
    $uploadsSizeHuman = $uploadsSize > 1048576 ? number_format($uploadsSize / 1048576, 1) . ' MB' : number_format($uploadsSize / 1024, 1) . ' KB';
    
    // Otomatik yedek listesi
    $autoBackups = [];
    $backupDir = DATA_DIR . '/backups';
    if (is_dir($backupDir)) {
        $files = glob($backupDir . '/auto_before_restore_*.db');
        if ($files) {
            rsort($files);
            foreach (array_slice($files, 0, 5) as $f) {
                $autoBackups[] = [
                    'name' => basename($f),
                    'size' => filesize($f),
                    'date' => date('d.m.Y H:i', filemtime($f))
                ];
            }
        }
    }
?>

<!-- ═══ VERİ YEDEKLEME & GERİ YÜKLEME ═══ -->
<div id="backup" style="margin-top: 28px;">
    
    <!-- Yedek İndirme -->
    <div class="card" style="margin-bottom: 16px;">
        <div class="card-header">
            <h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">cloud_download</span> Yedek İndir</h3>
        </div>
        <div class="card-body">
            <!-- DB İstatistikleri -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px; margin-bottom: 20px;">
                <div style="background: var(--bg-input); border: 1px solid var(--border); border-radius: 8px; padding: 12px; text-align: center;">
                    <div style="font-size: 0.65rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px;">Veritabanı</div>
                    <div style="font-size: 1.2rem; font-weight: 800; color: var(--accent);"><?= $dbSizeHuman ?></div>
                </div>
                <div style="background: var(--bg-input); border: 1px solid var(--border); border-radius: 8px; padding: 12px; text-align: center;">
                    <div style="font-size: 0.65rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px;">Görseller</div>
                    <div style="font-size: 1.2rem; font-weight: 800; color: var(--accent);"><?= $uploadsCount ?></div>
                    <div style="font-size: 0.65rem; color: var(--text-muted);"><?= $uploadsSizeHuman ?></div>
                </div>
                <?php foreach (['products' => '🧁 Ürün', 'orders' => '📦 Sipariş', 'categories' => '📂 Kategori', 'reviews' => '⭐ Yorum'] as $tKey => $tLabel): ?>
                <div style="background: var(--bg-input); border: 1px solid var(--border); border-radius: 8px; padding: 12px; text-align: center;">
                    <div style="font-size: 0.65rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px;"><?= $tLabel ?></div>
                    <div style="font-size: 1.2rem; font-weight: 800; color: var(--text-primary);"><?= $tableStats[$tKey] ?? 0 ?></div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <!-- İndirme Butonları -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px;">
                <a href="../api/backup.php?type=db" class="btn btn-secondary" style="justify-content: center; padding: 14px; flex-direction: column; gap: 4px; text-decoration: none;">
                    <span class="material-symbols-outlined" style="font-size: 24px; color: var(--info);">database</span>
                    <strong style="font-size: 0.82rem;">Veritabanı</strong>
                    <span style="font-size: 0.65rem; color: var(--text-muted);">.db dosyası</span>
                </a>
                <a href="../api/backup.php?type=uploads" class="btn btn-secondary" style="justify-content: center; padding: 14px; flex-direction: column; gap: 4px; text-decoration: none;">
                    <span class="material-symbols-outlined" style="font-size: 24px; color: var(--warning);">photo_library</span>
                    <strong style="font-size: 0.82rem;">Görseller</strong>
                    <span style="font-size: 0.65rem; color: var(--text-muted);">.zip arşivi</span>
                </a>
                <a href="../api/backup.php?type=full" class="btn btn-primary" style="justify-content: center; padding: 14px; flex-direction: column; gap: 4px; text-decoration: none;">
                    <span class="material-symbols-outlined" style="font-size: 24px;">cloud_download</span>
                    <strong style="font-size: 0.82rem;">Tam Yedek</strong>
                    <span style="font-size: 0.65rem; opacity: 0.8;">DB + Görseller + Çeviriler</span>
                </a>
            </div>
        </div>
    </div>
    
    <!-- Yedek Geri Yükleme -->
    <div class="card" style="margin-bottom: 16px;">
        <div class="card-header">
            <h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">cloud_upload</span> Yedek Geri Yükle</h3>
        </div>
        <div class="card-body">
            <!-- Uyarı -->
            <div style="margin-bottom: 16px; padding: 12px; background: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.25); border-radius: 8px; font-size: 0.8rem; color: var(--danger);">
                <span class="material-symbols-outlined" style="vertical-align: -4px; font-size: 16px; margin-right: 4px;">warning</span>
                <strong>Dikkat:</strong> Geri yükleme mevcut verilerin üzerine yazacaktır. İşlem öncesi otomatik yedek alınır.
            </div>
            
            <!-- Uyumluluk Bilgisi -->
            <div style="margin-bottom: 16px; padding: 12px; background: rgba(59, 130, 246, 0.08); border: 1px solid rgba(59, 130, 246, 0.2); border-radius: 8px; font-size: 0.8rem; color: var(--text-secondary);">
                <span class="material-symbols-outlined" style="vertical-align: -4px; font-size: 16px; color: var(--info); margin-right: 4px;">info</span>
                <strong>Eski sürüm uyumluluğu:</strong> Eski sürüm yedekleri sorunsuzca yüklenebilir. 
                Eksik tablolar ve kolonlar (sipariş kodu, hatırla-beni vb.) otomatik oluşturulur.
            </div>
            
            <!-- Yükleme Alanı -->
            <div id="restore-drop-zone" style="border: 2px dashed var(--border); border-radius: 10px; padding: 32px; text-align: center; cursor: pointer; transition: all 0.2s; position: relative;"
                 onclick="document.getElementById('restore-file').click()">
                <input type="file" id="restore-file" accept=".db,.zip" style="display: none;">
                <span id="restore-icon" class="material-symbols-outlined" style="font-size: 40px; color: var(--text-muted); display: block; margin-bottom: 8px;">upload_file</span>
                <div id="restore-label" style="font-size: 0.9rem; color: var(--text-secondary); margin-bottom: 4px;">
                    Yedek dosyasını sürükleyin veya tıklayarak seçin
                </div>
                <div style="font-size: 0.72rem; color: var(--text-muted);">
                    Desteklenen: <code>.db</code> (veritabanı) veya <code>.zip</code> (tam yedek) · Maks 100MB
                </div>
            </div>
            
            <!-- Seçilen Dosya Bilgisi -->
            <div id="restore-file-info" style="display: none; margin-top: 12px; padding: 12px; background: var(--bg-input); border: 1px solid var(--border); border-radius: 8px;">
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <span class="material-symbols-outlined" style="font-size: 24px; color: var(--accent);">description</span>
                        <div>
                            <div id="restore-file-name" style="font-weight: 700; font-size: 0.88rem;"></div>
                            <div id="restore-file-size" style="font-size: 0.72rem; color: var(--text-muted);"></div>
                        </div>
                    </div>
                    <button type="button" onclick="clearRestoreFile()" class="btn btn-sm btn-icon" title="Kaldır">
                        <span class="material-symbols-outlined" style="font-size: 16px;">close</span>
                    </button>
                </div>
            </div>
            
            <!-- Geri Yükleme Butonu -->
            <button type="button" id="restore-btn" onclick="confirmRestore()" class="btn btn-danger" style="margin-top: 12px; width: 100%; justify-content: center; display: none;">
                <span class="material-symbols-outlined icon">restore</span>
                Geri Yükle
            </button>
            
            <!-- İlerleme -->
            <div id="restore-progress" style="display: none; margin-top: 12px;">
                <div style="display: flex; align-items: center; gap: 10px; padding: 16px; background: var(--bg-input); border-radius: 8px;">
                    <span class="material-symbols-outlined" style="font-size: 24px; color: var(--accent); animation: spin 1s linear infinite;">sync</span>
                    <div>
                        <div style="font-weight: 700; font-size: 0.88rem;">Geri yükleniyor...</div>
                        <div id="restore-progress-text" style="font-size: 0.75rem; color: var(--text-muted);">Dosya yükleniyor ve doğrulanıyor</div>
                    </div>
                </div>
            </div>
            
            <!-- Sonuç -->
            <div id="restore-result" style="display: none; margin-top: 12px;"></div>
        </div>
    </div>
    
    <?php if (!empty($autoBackups)): ?>
    <!-- Otomatik Yedekler -->
    <div class="card">
        <div class="card-header">
            <h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">history</span> Otomatik Yedekler</h3>
            <span style="font-size: 0.7rem; color: var(--text-muted);">Geri yükleme öncesi otomatik alınır</span>
        </div>
        <div class="card-body" style="padding: 0;">
            <div class="table-container">
                <table>
                    <thead><tr><th>Dosya</th><th>Boyut</th><th>Tarih</th></tr></thead>
                    <tbody>
                    <?php foreach ($autoBackups as $ab): ?>
                        <tr>
                            <td><code style="font-size: 0.75rem;"><?= e($ab['name']) ?></code></td>
                            <td class="text-muted" style="font-size: 0.8rem;"><?= number_format($ab['size'] / 1024, 1) ?> KB</td>
                            <td class="text-muted" style="font-size: 0.8rem;"><?= $ab['date'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>



<?php endif; ?>

</div> <!-- /tab-data -->

<!-- ═══ SEKME 6: DİL YÖNETİMİ ═══ -->
<div class="tab-panel" id="tab-languages">
<?php 
    $activeLangs = get_supported_langs();
    $allLangs = LANG_META;
    $availableLangs = array_diff_key($allLangs, array_flip($activeLangs));
?>
    <div class="card" style="margin-bottom: 16px;">
        <div class="card-header">
            <h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">translate</span> Dil Yönetimi</h3>
        </div>
        <div class="card-body">
            <div style="margin-bottom: 20px; padding: 12px 14px; background: rgba(59, 130, 246, 0.08); border: 1px solid rgba(59, 130, 246, 0.2); border-radius: 8px; font-size: 0.8rem; color: var(--text-secondary); line-height: 1.6;">
                <span class="material-symbols-outlined" style="vertical-align: -4px; font-size: 16px; color: var(--info); margin-right: 4px;">info</span>
                Yeni dil eklendiğinde veritabanı kolonları otomatik oluşturulur ve formlarda yeni dil sekmeleri görünür.
            </div>
            
            <label style="font-size: 0.78rem; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em; display: block; margin-bottom: 10px;">Aktif Diller (<?= count($activeLangs) ?>)</label>
            <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 24px;">
                <?php foreach ($activeLangs as $lang): 
                    $meta = $allLangs[$lang] ?? ['flag' => '🏳️', 'name' => strtoupper($lang), 'native' => strtoupper($lang)];
                    $isTr = $lang === 'tr';
                ?>
                <div style="display: inline-flex; align-items: center; gap: 8px; padding: 8px 14px; background: rgba(236,109,19,0.07); border: 1px solid rgba(236,109,19,0.25); border-radius: 10px; font-size: 0.88rem;">
                    <span style="font-size: 1.2rem;"><?= $meta['flag'] ?></span>
                    <span style="font-weight: 600;"><?= $meta['native'] ?></span>
                    <span style="font-size: 0.72rem; color: var(--text-muted);"><?= strtoupper($lang) ?></span>
                    <?php if ($isTr): ?>
                    <span style="font-size: 0.6rem; background: var(--accent); color: #fff; padding: 2px 6px; border-radius: 4px; font-weight: 700;">BİRİNCİL</span>
                    <?php else: ?>
                    <button type="button" onclick="langAction('remove','<?= $lang ?>')" style="background: none; border: none; cursor: pointer; color: var(--text-muted); font-size: 18px; padding: 0; line-height: 1; transition: color 0.2s;" onmouseover="this.style.color='var(--danger)'" onmouseout="this.style.color='var(--text-muted)'" title="Kaldır">
                        <span class="material-symbols-outlined" style="font-size: 18px;">close</span>
                    </button>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            
            <?php if (!empty($availableLangs)): ?>
            <div style="border-top: 1px solid var(--border-primary); padding-top: 20px;">
                <label style="font-size: 0.78rem; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em; display: block; margin-bottom: 10px;">Yeni Dil Ekle</label>
                <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-bottom: 16px;">
                    <select id="new-lang-select" class="form-control" style="max-width: 280px; padding: 10px 14px;">
                        <option value="">— Dil seçin —</option>
                        <?php foreach ($availableLangs as $lc => $m): ?>
                        <option value="<?= $lc ?>"><?= $m['flag'] ?> <?= $m['native'] ?> (<?= $m['name'] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" onclick="langAction('add', document.getElementById('new-lang-select').value)" class="btn btn-primary" style="padding: 10px 20px;">
                        <span class="material-symbols-outlined icon">add</span> Ekle
                    </button>
                </div>
            </div>
            <?php endif; ?>
            <p style="font-size: 0.75rem; color: var(--text-muted); margin: 8px 0 0;">
                <span class="material-symbols-outlined" style="font-size: 14px; vertical-align: -2px;">info</span>
                Dil kaldırmak mevcut çevirileri silmez, sadece formlarda gizler.
            </p>
        </div>
    </div>
</div> <!-- /tab-languages -->



<div id="settings-page-config" data-csrf-token="<?= e(csrf_token()) ?>" data-restore-endpoint="../api/restore.php" hidden></div>
<script src="../assets/js/settings.js"></script>

<?php layout_footer(); ?>
