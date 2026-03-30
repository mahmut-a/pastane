<?php
/**
 * Admin — Hakkımızda Sayfası Yönetimi (Geliştirilmiş UI/UX)
 * Zaman tüneli ve alıntı (quote) düzenleme
 */
$pageTitle = 'Hakkımızda';
$currentPage = 'about';
require_once __DIR__ . '/../includes/layout.php';

// POST İşlemleri
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        set_flash('error', 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.');
        header('Location: about.php');
        exit;
    }
    $postAction = $_POST['action'] ?? '';
    
    if ($postAction === 'save_about_data') {
        // Timeline
        $timelineCount = sanitize_int($_POST['timeline_count'] ?? 0);
        $timeline = [];
        for ($i = 0; $i < $timelineCount; $i++) {
            $year = sanitize_text($_POST["timeline_{$i}_year"] ?? '');
            $icon = sanitize_text($_POST["timeline_{$i}_icon"] ?? 'star');
            if (empty($year)) continue;
            
            $timeline[] = [
                'year' => $year,
                'icon' => $icon,
                'title' => [],
                'description' => []
            ];
            $lastIdx = count($timeline) - 1;
            foreach (get_supported_langs() as $tl) {
                $timeline[$lastIdx]['title'][$tl] = sanitize_text($_POST["timeline_{$i}_title_{$tl}"] ?? '');
                $timeline[$lastIdx]['description'][$tl] = sanitize_text($_POST["timeline_{$i}_desc_{$tl}"] ?? '');
            }
        }
        if (!empty($timeline)) {
            db_execute("INSERT OR REPLACE INTO settings (key, value, updated_at) VALUES (:k, :v, datetime('now'))",
                [':k' => 'about_timeline', ':v' => json_encode($timeline, JSON_UNESCAPED_UNICODE)]);
        }
        
        // Quote
        $quoteTextTr = sanitize_text($_POST['quote_text_tr'] ?? '');
        if (!empty($quoteTextTr)) {
            $quoteText = [];
            $quoteTitle = [];
            foreach (get_supported_langs() as $ql) {
                $quoteText[$ql] = sanitize_text($_POST['quote_text_' . $ql] ?? '');
                $quoteTitle[$ql] = sanitize_text($_POST['quote_title_' . $ql] ?? '');
            }
            $quote = [
                'text' => $quoteText,
                'author' => sanitize_text($_POST['quote_author'] ?? ''),
                'title' => $quoteTitle
            ];
            db_execute("INSERT OR REPLACE INTO settings (key, value, updated_at) VALUES (:k, :v, datetime('now'))",
                [':k' => 'about_quote', ':v' => json_encode($quote, JSON_UNESCAPED_UNICODE)]);
        }
        
        log_security_event('about_data_updated', 'info', auth_user()['id'], 'Hakkımızda sayfası güncellendi');
        set_flash('success', 'Hakkımızda sayfası verileri kaydedildi.');
        header('Location: about.php');
        exit;
    }
}

// Mevcut veriler
$timelineJson = get_setting('about_timeline');
$quoteJson = get_setting('about_quote');
$currentTimeline = $timelineJson ? json_decode($timelineJson, true) : [
    ['year' => '1974', 'icon' => 'store', 'title' => ['tr' => 'Kuruluş', 'en' => 'Founded', 'de' => 'Gründung'], 'description' => ['tr' => 'Varto\'da küçük bir dükkânda yolculuğumuz başladı.', 'en' => 'Our journey started in a small shop in Varto.', 'de' => 'Unsere Reise begann in einem kleinen Laden in Varto.']],
    ['year' => '2005', 'icon' => 'trending_up', 'title' => ['tr' => 'Büyüme', 'en' => 'Growth', 'de' => 'Wachstum'], 'description' => ['tr' => 'Artan müşteri talebiyle daha büyük bir mekâna taşındık.', 'en' => 'We moved to a larger location.', 'de' => 'Umgezogen.']],
    ['year' => '2015', 'icon' => 'precision_manufacturing', 'title' => ['tr' => 'Yenilik', 'en' => 'Innovation', 'de' => 'Innovation'], 'description' => ['tr' => 'Modern üretim teknolojileri ile kapasitemizi artırdık.', 'en' => 'We increased capacity.', 'de' => 'Kapazität erhöht.']],
    ['year' => '2024', 'icon' => 'language', 'title' => ['tr' => 'Dijitalleşme', 'en' => 'Digitalization', 'de' => 'Digitalisierung'], 'description' => ['tr' => 'Online varlığımızı güçlendirdik.', 'en' => 'Strengthened online presence.', 'de' => 'Online stärker.']]
];
$currentQuote = $quoteJson ? json_decode($quoteJson, true) : [
    'text' => ['tr' => 'Her dilimde tazelik, her lokmada mutluluk.', 'en' => 'Freshness in every slice, happiness in every bite.', 'de' => 'Frische in jeder Scheibe.'],
    'author' => 'Öz Diyarbakır Pastanesi',
    'title' => ['tr' => 'Kurucu', 'en' => 'Founder', 'de' => 'Gründer']
];
if (!is_array($currentTimeline)) $currentTimeline = [];
if (!is_array($currentQuote)) $currentQuote = [];

layout_header($pageTitle, $currentPage);
render_flash();
?>

<style>
/* Hakkımızda sayfa özel stilleri */
.about-header {
    display: flex; align-items: center; gap: 16px; margin-bottom: 24px;
    padding: 20px 24px; background: linear-gradient(135deg, rgba(236,109,19,0.08), rgba(236,109,19,0.02));
    border-radius: 12px; border: 1px solid rgba(236,109,19,0.12);
}
.about-header-icon {
    width: 52px; height: 52px; border-radius: 12px;
    background: linear-gradient(135deg, #ec6d13, #f59e0b);
    display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.about-header-icon .material-symbols-outlined { font-size: 26px; color: #fff; }
.about-header-info h2 { font-size: 1.05rem; font-weight: 700; margin: 0 0 4px; }
.about-header-info p { font-size: 0.78rem; color: var(--text-muted); margin: 0; line-height: 1.4; }
.about-tabs { display: flex; gap: 4px; margin-bottom: 20px; }
.about-tab { padding: 10px 18px; font-size: 0.82rem; font-weight: 600; color: var(--text-muted);
    background: none; border: none; cursor: pointer; border-bottom: 2px solid transparent;
    display: flex; align-items: center; gap: 6px; white-space: nowrap; transition: all 0.2s;
    border-radius: 8px 8px 0 0; }
.about-tab:hover { color: var(--text-primary); background: var(--surface-hover); }
.about-tab.active { color: var(--accent); border-bottom-color: var(--accent); background: rgba(236,109,19,0.06); }
.about-tab .material-symbols-outlined { font-size: 18px; }
.about-tab .count-badge { font-size: 0.65rem; background: rgba(236,109,19,0.15); color: var(--accent);
    padding: 1px 7px; border-radius: 10px; font-weight: 700; }
.about-panel { display: none; }
.about-panel.active { display: block; animation: fadeIn 0.3s ease; }
@keyframes fadeIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
.timeline-preview { display: flex; gap: 12px; overflow-x: auto; padding: 16px 20px; background: var(--bg-card);
    border-radius: 10px; border: 1px solid var(--border-primary); margin-bottom: 20px; }
.timeline-preview-item { display: flex; flex-direction: column; align-items: center; gap: 6px;
    padding: 12px 18px; min-width: 110px; border-radius: 10px; background: var(--surface-hover);
    border: 1px solid var(--border-primary); transition: all 0.2s; flex-shrink: 0; text-align: center; }
.timeline-preview-item:hover { border-color: var(--accent); background: rgba(236,109,19,0.04); }
.timeline-preview-item .material-symbols-outlined { font-size: 22px; color: var(--accent); }
.timeline-preview-year { font-size: 0.85rem; font-weight: 800; color: var(--accent); }
.timeline-preview-title { font-size: 0.7rem; color: var(--text-muted); max-width: 100px;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.timeline-form-item { background: var(--surface-hover); border-radius: 10px; padding: 16px;
    margin-bottom: 14px; position: relative; border: 1px solid var(--border-primary); transition: all 0.2s; }
.timeline-form-item:hover { border-color: rgba(236,109,19,0.3); }
.timeline-item-header { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; }
.timeline-item-number { width: 28px; height: 28px; border-radius: 50%; background: rgba(236,109,19,0.1);
    color: var(--accent); font-size: 0.75rem; font-weight: 800;
    display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.timeline-item-header span { font-size: 0.82rem; font-weight: 600; color: var(--text-secondary); }
.quote-preview { padding: 24px; background: linear-gradient(135deg, rgba(236,109,19,0.06), rgba(245,158,11,0.03));
    border-radius: 12px; border: 1px solid rgba(236,109,19,0.12); margin-bottom: 20px; text-align: center; }
.quote-preview-icon { font-size: 32px; color: rgba(236,109,19,0.35); margin-bottom: 8px; }
.quote-preview-text { font-size: 0.95rem; font-style: italic; color: var(--text-primary); line-height: 1.6; margin-bottom: 10px; }
.quote-preview-author { font-size: 0.8rem; color: var(--text-muted); }
.quote-preview-author strong { color: var(--text-primary); }
</style>

<!-- Sayfa Başlığı -->
<div class="about-header">
    <div class="about-header-icon">
        <span class="material-symbols-outlined">info</span>
    </div>
    <div class="about-header-info">
        <h2>Hakkımızda Sayfası Yönetimi</h2>
        <p>Zaman tüneli olaylarını ve alıntıyı düzenleyin. Değişiklikler web sitesine anında yansır.</p>
    </div>
</div>

<!-- Sekmeler -->
<div class="about-tabs">
    <button class="about-tab active" onclick="switchAboutTab('timeline')" data-tab="timeline">
        <span class="material-symbols-outlined">timeline</span> Zaman Tüneli
        <span class="count-badge"><?= count($currentTimeline) ?></span>
    </button>
    <button class="about-tab" onclick="switchAboutTab('quote')" data-tab="quote">
        <span class="material-symbols-outlined">format_quote</span> Alıntı
    </button>
</div>

<form method="POST" data-loading>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_about_data">
    <input type="hidden" name="timeline_count" id="timeline_count" value="<?= count($currentTimeline) ?>">

    <!-- ═══ SEKME 1: ZAMAN TÜNELİ ═══ -->
    <div class="about-panel active" id="panel-timeline">
        
        <!-- Önizleme -->
        <?php if (!empty($currentTimeline)): ?>
        <div class="timeline-preview">
            <?php foreach ($currentTimeline as $item): ?>
            <div class="timeline-preview-item">
                <span class="material-symbols-outlined"><?= e($item['icon']) ?></span>
                <div class="timeline-preview-year"><?= e($item['year']) ?></div>
                <div class="timeline-preview-title"><?= e($item['title']['tr'] ?? '') ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <h3>
                    <span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">edit_calendar</span>
                    Olaylar
                </h3>
                <button type="button" onclick="addTimelineItem()" class="btn btn-sm btn-primary">
                    <span class="material-symbols-outlined icon">add</span> Yeni Olay
                </button>
            </div>
            <div class="card-body">
                <div id="timeline-items">
                    <?php foreach ($currentTimeline as $i => $item): ?>
                    <div class="timeline-form-item" data-index="<?= $i ?>">
                        <div class="timeline-item-header">
                            <div class="timeline-item-number"><?= $i + 1 ?></div>
                            <span><?= e($item['year']) ?> — <?= e($item['title']['tr'] ?? '') ?></span>
                            <button type="button" onclick="this.closest('.timeline-form-item').remove(); updateTimelineCount();" class="btn btn-sm btn-icon" style="margin-left: auto; color: var(--text-muted);" title="Kaldır">
                                <span class="material-symbols-outlined" style="font-size: 16px;">delete</span>
                            </button>
                        </div>
                        <div style="display: grid; grid-template-columns: 90px 1fr; gap: 10px; margin-bottom: 10px;">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label style="font-size: 0.7rem;">Yıl</label>
                                <input type="text" name="timeline_<?= $i ?>_year" value="<?= e($item['year']) ?>" class="form-control" style="font-size: 0.85rem; font-weight: 700; text-align: center;" required>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label style="font-size: 0.7rem;">İkon 
                                    <a href="https://fonts.google.com/icons" target="_blank" style="font-size: 0.65rem; color: var(--accent); text-decoration: none;">açık kaynak →</a>
                                </label>
                                <input type="text" name="timeline_<?= $i ?>_icon" value="<?= e($item['icon']) ?>" class="form-control" style="font-size: 0.8rem;">
                            </div>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 8px; margin-bottom: 8px;">
                            <?php foreach (get_supported_langs() as $tl): $tmeta = LANG_META[$tl] ?? ['flag' => '🏳️', 'native' => strtoupper($tl)]; ?>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label style="font-size: 0.7rem;"><?= $tmeta['flag'] ?> Başlık (<?= strtoupper($tl) ?>)</label>
                                <input type="text" name="timeline_<?= $i ?>_title_<?= $tl ?>" value="<?= e($item['title'][$tl] ?? '') ?>" class="form-control" style="font-size: 0.8rem;" <?= $tl === 'tr' ? 'required' : '' ?>>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 8px;">
                            <?php foreach (get_supported_langs() as $tl): $tmeta = LANG_META[$tl] ?? ['flag' => '🏳️', 'native' => strtoupper($tl)]; ?>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label style="font-size: 0.7rem;"><?= $tmeta['flag'] ?> Açıklama (<?= strtoupper($tl) ?>)</label>
                                <textarea name="timeline_<?= $i ?>_desc_<?= $tl ?>" class="form-control" style="font-size: 0.8rem; min-height: 48px;"><?= e($item['description'][$tl] ?? '') ?></textarea>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <?php if (empty($currentTimeline)): ?>
                <div style="text-align: center; padding: 32px; color: var(--text-muted);">
                    <span class="material-symbols-outlined" style="font-size: 40px; display: block; margin-bottom: 8px; opacity: 0.4;">timeline</span>
                    <p style="font-size: 0.85rem;">Henüz zaman tüneli olayı eklenmemiş.</p>
                    <button type="button" onclick="addTimelineItem()" class="btn btn-sm btn-primary" style="margin-top: 8px;">
                        <span class="material-symbols-outlined icon">add</span> İlk Olayı Ekle
                    </button>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ═══ SEKME 2: ALINTI ═══ -->
    <div class="about-panel" id="panel-quote">
        
        <!-- Önizleme -->
        <div class="quote-preview">
            <span class="material-symbols-outlined quote-preview-icon">format_quote</span>
            <div class="quote-preview-text">"<?= e($currentQuote['text']['tr'] ?? 'Alıntı metni...') ?>"</div>
            <div class="quote-preview-author">
                <strong><?= e($currentQuote['author'] ?? 'Yazar') ?></strong>
                 · <?= e($currentQuote['title']['tr'] ?? 'Ünvan') ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3>
                    <span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">format_quote</span>
                    Alıntı Düzenle
                </h3>
            </div>
            <div class="card-body">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; margin-bottom: 14px;">
                    <?php foreach (get_supported_langs() as $ql): $qmeta = LANG_META[$ql] ?? ['flag' => '🏳️', 'native' => strtoupper($ql)]; ?>
                    <div class="form-group"><label style="font-size: 0.75rem;"><?= $qmeta['flag'] ?> Metin (<?= strtoupper($ql) ?>)</label><textarea name="quote_text_<?= $ql ?>" class="form-control" style="font-size: 0.8rem; min-height: 80px;"><?= e($currentQuote['text'][$ql] ?? '') ?></textarea></div>
                    <?php endforeach; ?>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px;">
                    <div class="form-group"><label style="font-size: 0.75rem;">Yazar</label><input type="text" name="quote_author" value="<?= e($currentQuote['author'] ?? '') ?>" class="form-control" style="font-size: 0.8rem;"></div>
                    <?php foreach (get_supported_langs() as $ql): $qmeta = LANG_META[$ql] ?? ['flag' => '🏳️', 'native' => strtoupper($ql)]; ?>
                    <div class="form-group"><label style="font-size: 0.75rem;"><?= $qmeta['flag'] ?> Ünvan (<?= strtoupper($ql) ?>)</label><input type="text" name="quote_title_<?= $ql ?>" value="<?= e($currentQuote['title'][$ql] ?? '') ?>" class="form-control" style="font-size: 0.8rem;"></div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Kaydet Butonu (Fixed) -->
    <div style="position: sticky; bottom: 0; background: var(--bg-primary); padding: 14px 0; border-top: 1px solid var(--border-primary); margin-top: 20px; z-index: 10;">
        <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center; padding: 12px;">
            <span class="material-symbols-outlined icon">save</span> Tüm Değişiklikleri Kaydet
        </button>
    </div>
</form>

<script>
function switchAboutTab(tabId) {
    document.querySelectorAll('.about-panel').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.about-tab').forEach(b => b.classList.remove('active'));
    const panel = document.getElementById('panel-' + tabId);
    const btn = document.querySelector('[data-tab="' + tabId + '"]');
    if (panel) panel.classList.add('active');
    if (btn) btn.classList.add('active');
}

function addTimelineItem() {
    const container = document.getElementById('timeline-items');
    const idx = container.querySelectorAll('.timeline-form-item').length;
    
    const html = `
    <div class="timeline-form-item" data-index="${idx}">
        <div class="timeline-item-header">
            <div class="timeline-item-number">${idx + 1}</div>
            <span>Yeni Olay</span>
            <button type="button" onclick="this.closest('.timeline-form-item').remove(); updateTimelineCount();" class="btn btn-sm btn-icon" style="margin-left: auto; color: var(--text-muted);" title="Kaldır">
                <span class="material-symbols-outlined" style="font-size: 16px;">delete</span>
            </button>
        </div>
        <div style="display: grid; grid-template-columns: 90px 1fr; gap: 10px; margin-bottom: 10px;">
            <div class="form-group" style="margin-bottom: 0;">
                <label style="font-size: 0.7rem;">Yıl</label>
                <input type="text" name="timeline_${idx}_year" value="" class="form-control" style="font-size: 0.85rem; font-weight: 700; text-align: center;" required>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label style="font-size: 0.7rem;">İkon <a href="https://fonts.google.com/icons" target="_blank" style="font-size: 0.65rem; color: var(--accent); text-decoration: none;">açık kaynak →</a></label>
                <input type="text" name="timeline_${idx}_icon" value="star" class="form-control" style="font-size: 0.8rem;">
            </div>
        </div>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 8px; margin-bottom: 8px;">
            <?php foreach (get_supported_langs() as $tl): $tmeta = LANG_META[$tl] ?? ['flag' => '🏳️', 'native' => strtoupper($tl)]; ?>
            <div class="form-group" style="margin-bottom: 0;">
                <label style="font-size: 0.7rem;"><?= $tmeta['flag'] ?> Başlık (<?= strtoupper($tl) ?>)</label>
                <input type="text" name="timeline_${idx}_title_<?= $tl ?>" value="" class="form-control" style="font-size: 0.8rem;" <?= $tl === 'tr' ? 'required' : '' ?>>
            </div>
            <?php endforeach; ?>
        </div>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 8px;">
            <?php foreach (get_supported_langs() as $tl): $tmeta = LANG_META[$tl] ?? ['flag' => '🏳️', 'native' => strtoupper($tl)]; ?>
            <div class="form-group" style="margin-bottom: 0;">
                <label style="font-size: 0.7rem;"><?= $tmeta['flag'] ?> Açıklama (<?= strtoupper($tl) ?>)</label>
                <textarea name="timeline_${idx}_desc_<?= $tl ?>" class="form-control" style="font-size: 0.8rem; min-height: 48px;"></textarea>
            </div>
            <?php endforeach; ?>
        </div>
    </div>`;
    
    container.insertAdjacentHTML('beforeend', html);
    updateTimelineCount();
    // Yeni öğeye scroll
    container.lastElementChild.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function updateTimelineCount() {
    const items = document.querySelectorAll('.timeline-form-item');
    document.getElementById('timeline_count').value = items.length;
    items.forEach((item, i) => {
        // Numarayı güncelle
        const numEl = item.querySelector('.timeline-item-number');
        if (numEl) numEl.textContent = i + 1;
        // Input name'lerini güncelle
        item.querySelectorAll('[name]').forEach(el => {
            el.name = el.name.replace(/timeline_\d+_/, `timeline_${i}_`);
        });
    });
    // Tab badge güncelle
    const badge = document.querySelector('[data-tab="timeline"] .count-badge');
    if (badge) badge.textContent = items.length;
}
</script>

<?php layout_footer(); ?>
