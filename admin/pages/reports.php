<?php
/**
 * Reports — Satış Raporları & Analizler
 * Gelir, sipariş trendi, ürün performansı, müşteri analizi
 */
$pageTitle = 'Raporlar';
$currentPage = 'reports';
require_once __DIR__ . '/../includes/layout.php';

// ── Tarih filtresi ──
$range = sanitize_text($_GET['range'] ?? '30');
$validRanges = ['7' => 'Son 7 Gün', '14' => 'Son 14 Gün', '30' => 'Son 30 Gün', '90' => 'Son 3 Ay', '180' => 'Son 6 Ay', '365' => 'Son 1 Yıl', 'all' => 'Tüm Zamanlar'];
if (!array_key_exists($range, $validRanges)) $range = '30';

$dateCondition = $range === 'all' ? '' : "AND created_at > datetime('now', '-{$range} day')";
$prevDateCondition = $range === 'all' ? '' : "AND created_at > datetime('now', '-" . ((int)$range * 2) . " day') AND created_at <= datetime('now', '-{$range} day')";

// ── CSV dışa aktarma ──
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $exportOrders = db_fetch_all("SELECT id, customer_name, customer_phone, total, status, source, created_at FROM orders WHERE 1=1 $dateCondition ORDER BY created_at DESC");
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="satis-raporu-' . date('Y-m-d') . '.csv"');
    $output = fopen('php://output', 'w');
    // BOM for UTF-8 Excel support
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($output, ['Sipariş No', 'Müşteri', 'Telefon', 'Tutar (₺)', 'Durum', 'Kaynak', 'Tarih'], ';');
    foreach ($exportOrders as $o) {
        $statusMap = ['new' => 'Yeni', 'processing' => 'İşleniyor', 'completed' => 'Tamamlandı', 'cancelled' => 'İptal'];
        fputcsv($output, [
            $o['id'],
            $o['customer_name'],
            $o['customer_phone'],
            number_format($o['total'], 2, ',', '.'),
            $statusMap[$o['status']] ?? $o['status'],
            $o['source'],
            date('d.m.Y H:i', strtotime($o['created_at']))
        ], ';');
    }
    fclose($output);
    exit;
}

// ═══════════════════════════════════════════════════
// ── RAPOR VERİLERİ ──
// ═══════════════════════════════════════════════════

// 1) GENEL ÖZET
$totalRevenue = db_scalar("SELECT COALESCE(SUM(total), 0) FROM orders WHERE status != 'cancelled' $dateCondition") ?: 0;
$totalOrders = db_scalar("SELECT COUNT(*) FROM orders WHERE 1=1 $dateCondition") ?: 0;
$completedOrders = db_scalar("SELECT COUNT(*) FROM orders WHERE status = 'completed' $dateCondition") ?: 0;
$avgOrderValue = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;
$cancelledOrders = db_scalar("SELECT COUNT(*) FROM orders WHERE status = 'cancelled' $dateCondition") ?: 0;
$cancelRate = $totalOrders > 0 ? round(($cancelledOrders / $totalOrders) * 100, 1) : 0;

// Önceki dönem karşılaştırma
$prevRevenue = db_scalar("SELECT COALESCE(SUM(total), 0) FROM orders WHERE status != 'cancelled' $prevDateCondition") ?: 0;
$prevOrders = db_scalar("SELECT COUNT(*) FROM orders WHERE 1=1 $prevDateCondition") ?: 0;
$revenueChange = $prevRevenue > 0 ? round((($totalRevenue - $prevRevenue) / $prevRevenue) * 100, 1) : 0;
$ordersChange = $prevOrders > 0 ? round((($totalOrders - $prevOrders) / $prevOrders) * 100, 1) : 0;

// 2) GÜNLÜK TREND (Grafik için)
$dailyTrend = db_fetch_all("
    SELECT 
        date(created_at) as day,
        COUNT(*) as order_count,
        COALESCE(SUM(CASE WHEN status != 'cancelled' THEN total ELSE 0 END), 0) as revenue
    FROM orders 
    WHERE 1=1 $dateCondition
    GROUP BY date(created_at) 
    ORDER BY day ASC
");

// 3) SAATLIK DAĞILIM
$hourlyDist = db_fetch_all("
    SELECT 
        CAST(strftime('%H', created_at) AS INTEGER) as hour,
        COUNT(*) as order_count
    FROM orders 
    WHERE 1=1 $dateCondition
    GROUP BY hour 
    ORDER BY hour
");
$hourlyData = array_fill(0, 24, 0);
foreach ($hourlyDist as $h) { $hourlyData[(int)$h['hour']] = (int)$h['order_count']; }
$peakHour = array_search(max($hourlyData), $hourlyData);

// 4) EN ÇOK SATILAN ÜRÜNLER
$allOrders = db_fetch_all("SELECT items, total FROM orders WHERE status != 'cancelled' $dateCondition");
$productStats = [];
foreach ($allOrders as $order) {
    $items = json_decode($order['items'], true);
    if (!is_array($items)) continue;
    foreach ($items as $item) {
        $name = $item['name'] ?? 'Bilinmeyen';
        if (!isset($productStats[$name])) {
            $productStats[$name] = ['name' => $name, 'qty' => 0, 'revenue' => 0, 'orders' => 0];
        }
        $productStats[$name]['qty'] += ($item['quantity'] ?? 1);
        $productStats[$name]['revenue'] += ($item['price'] ?? 0) * ($item['quantity'] ?? 1);
        $productStats[$name]['orders']++;
    }
}
usort($productStats, fn($a, $b) => $b['revenue'] - $a['revenue']);
$topProducts = array_slice($productStats, 0, 10);
$maxProductRevenue = !empty($topProducts) ? $topProducts[0]['revenue'] : 1;

// 5) MÜŞTERİ ANALİZİ
$topCustomers = db_fetch_all("
    SELECT 
        customer_name,
        customer_phone,
        COUNT(*) as order_count,
        COALESCE(SUM(total), 0) as total_spent
    FROM orders 
    WHERE status != 'cancelled' $dateCondition
    GROUP BY customer_phone 
    ORDER BY total_spent DESC 
    LIMIT 10
");
$uniqueCustomers = db_scalar("SELECT COUNT(DISTINCT customer_phone) FROM orders WHERE 1=1 $dateCondition") ?: 0;
$repeatCustomers = db_scalar("SELECT COUNT(*) FROM (SELECT customer_phone FROM orders WHERE 1=1 $dateCondition GROUP BY customer_phone HAVING COUNT(*) > 1)") ?: 0;
$repeatRate = $uniqueCustomers > 0 ? round(($repeatCustomers / $uniqueCustomers) * 100, 1) : 0;

// 6) DURUM DAĞILIMI
$statusDist = db_fetch_all("
    SELECT status, COUNT(*) as cnt, COALESCE(SUM(total), 0) as total 
    FROM orders 
    WHERE 1=1 $dateCondition
    GROUP BY status
");
$statusMap = ['new' => ['label' => 'Yeni', 'color' => '#3b82f6'], 'processing' => ['label' => 'İşleniyor', 'color' => '#f59e0b'], 'completed' => ['label' => 'Tamamlandı', 'color' => '#22c55e'], 'cancelled' => ['label' => 'İptal', 'color' => '#ef4444']];

// 7) HAFTALIK KARŞILAŞTIRMA
$weeklyComp = db_fetch_all("
    SELECT 
        CASE strftime('%w', created_at)
            WHEN '0' THEN 'Paz'
            WHEN '1' THEN 'Pzt'
            WHEN '2' THEN 'Sal'
            WHEN '3' THEN 'Çar'
            WHEN '4' THEN 'Per'
            WHEN '5' THEN 'Cum'
            WHEN '6' THEN 'Cmt'
        END as day_name,
        CAST(strftime('%w', created_at) AS INTEGER) as day_num,
        COUNT(*) as order_count,
        COALESCE(SUM(CASE WHEN status != 'cancelled' THEN total ELSE 0 END), 0) as revenue
    FROM orders 
    WHERE 1=1 $dateCondition
    GROUP BY day_num 
    ORDER BY day_num
");
$weeklyData = [];
$dayNames = ['Paz', 'Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt'];
foreach ($dayNames as $i => $name) {
    $weeklyData[$i] = ['name' => $name, 'orders' => 0, 'revenue' => 0];
}
foreach ($weeklyComp as $w) {
    $weeklyData[(int)$w['day_num']] = ['name' => $w['day_name'], 'orders' => (int)$w['order_count'], 'revenue' => (float)$w['revenue']];
}
$maxWeeklyRevenue = max(array_column($weeklyData, 'revenue')) ?: 1;

layout_header($pageTitle, $currentPage);
render_flash();
?>

<!-- ═══ TARİH FİLTRESİ & EXPORT ═══ -->
<div class="actions-row" style="margin-bottom: 24px;">
    <div class="tabs" style="margin-bottom: 0; border-bottom: none;">
        <?php foreach ($validRanges as $key => $label): ?>
            <a href="?range=<?= $key ?>" class="tab <?= $range === $key ? 'active' : '' ?>" style="font-size: 0.8rem; padding: 8px 14px;"><?= $label ?></a>
        <?php endforeach; ?>
    </div>
    <a href="?range=<?= $range ?>&export=csv" class="btn btn-secondary btn-sm" style="white-space: nowrap;">
        <span class="material-symbols-outlined icon" style="font-size: 16px;">download</span>
        CSV İndir
    </a>
</div>

<!-- ═══ GENEL ÖZET KARTLARI ═══ -->
<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
    <!-- Toplam Gelir -->
    <div class="stat-card" style="border-left: 3px solid var(--accent);">
        <div class="stat-icon orange">
            <span class="material-symbols-outlined">payments</span>
        </div>
        <div class="stat-info">
            <h4>Toplam Gelir</h4>
            <div class="stat-value"><?= number_format($totalRevenue, 0, ',', '.') ?> ₺</div>
            <?php if ($range !== 'all' && $revenueChange != 0): ?>
                <div style="font-size: 0.75rem; margin-top: 4px; color: <?= $revenueChange >= 0 ? 'var(--success)' : 'var(--danger)' ?>;">
                    <span class="material-symbols-outlined" style="font-size: 14px; vertical-align: -2px;"><?= $revenueChange >= 0 ? 'trending_up' : 'trending_down' ?></span>
                    %<?= abs($revenueChange) ?> <?= $revenueChange >= 0 ? 'artış' : 'düşüş' ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Toplam Sipariş -->
    <div class="stat-card" style="border-left: 3px solid var(--info);">
        <div class="stat-icon blue">
            <span class="material-symbols-outlined">receipt_long</span>
        </div>
        <div class="stat-info">
            <h4>Toplam Sipariş</h4>
            <div class="stat-value"><?= $totalOrders ?></div>
            <?php if ($range !== 'all' && $ordersChange != 0): ?>
                <div style="font-size: 0.75rem; margin-top: 4px; color: <?= $ordersChange >= 0 ? 'var(--success)' : 'var(--danger)' ?>;">
                    <span class="material-symbols-outlined" style="font-size: 14px; vertical-align: -2px;"><?= $ordersChange >= 0 ? 'trending_up' : 'trending_down' ?></span>
                    %<?= abs($ordersChange) ?> <?= $ordersChange >= 0 ? 'artış' : 'düşüş' ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Ortalama Sipariş -->
    <div class="stat-card" style="border-left: 3px solid var(--success);">
        <div class="stat-icon green">
            <span class="material-symbols-outlined">avg_pace</span>
        </div>
        <div class="stat-info">
            <h4>Ort. Sipariş Tutarı</h4>
            <div class="stat-value"><?= number_format($avgOrderValue, 0, ',', '.') ?> ₺</div>
        </div>
    </div>
    
    <!-- Tamamlanma / İptal -->
    <div class="stat-card" style="border-left: 3px solid var(--warning);">
        <div class="stat-icon yellow">
            <span class="material-symbols-outlined">verified</span>
        </div>
        <div class="stat-info">
            <h4>Tamamlanan / İptal</h4>
            <div class="stat-value"><?= $completedOrders ?> / <?= $cancelledOrders ?></div>
            <div style="font-size: 0.75rem; margin-top: 4px; color: var(--text-muted);">
                İptal oranı: %<?= $cancelRate ?>
            </div>
        </div>
    </div>
</div>

<!-- ═══ GELİR GRAFİĞİ ═══ -->
<div class="card mb-20">
    <div class="card-header">
        <h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">show_chart</span> Gelir Trendi</h3>
        <span class="text-muted" style="font-size: 0.8rem;"><?= $validRanges[$range] ?></span>
    </div>
    <div class="card-body" style="padding: 20px; overflow-x: auto;">
        <?php if (empty($dailyTrend)): ?>
            <div class="empty-state" style="padding: 32px;">
                <span class="material-symbols-outlined icon">query_stats</span>
                <h4>Bu dönemde sipariş verisi yok</h4>
            </div>
        <?php else: ?>
            <?php 
                $maxRevenue = max(array_column($dailyTrend, 'revenue')) ?: 1;
                $chartHeight = 200;
                $barWidth = max(4, min(40, (int)(800 / count($dailyTrend)) - 4));
            ?>
            <div id="revenue-chart" style="position: relative; height: <?= $chartHeight + 40 ?>px; min-width: <?= count($dailyTrend) * ($barWidth + 4) + 60 ?>px;">
                <!-- Y Ekseni -->
                <div style="position: absolute; left: 0; top: 0; height: <?= $chartHeight ?>px; width: 55px; display: flex; flex-direction: column; justify-content: space-between;">
                    <?php for ($i = 4; $i >= 0; $i--): ?>
                        <span style="font-size: 0.65rem; color: var(--text-muted); text-align: right; width: 50px;"><?= number_format($maxRevenue / 4 * $i, 0, ',', '.') ?></span>
                    <?php endfor; ?>
                </div>
                <!-- Grid çizgileri -->
                <?php for ($i = 0; $i < 5; $i++): ?>
                    <div style="position: absolute; left: 55px; right: 0; top: <?= ($chartHeight / 4) * $i ?>px; border-bottom: 1px solid var(--border); opacity: 0.4;"></div>
                <?php endfor; ?>
                <!-- Barlar -->
                <div style="position: absolute; left: 60px; right: 0; bottom: 28px; height: <?= $chartHeight ?>px; display: flex; align-items: flex-end; gap: 2px;">
                    <?php foreach ($dailyTrend as $i => $day): ?>
                        <?php 
                            $h = $maxRevenue > 0 ? round(($day['revenue'] / $maxRevenue) * $chartHeight) : 0;
                            $dateStr = date('d.m', strtotime($day['day']));
                            $showLabel = count($dailyTrend) <= 31 || $i % max(1, (int)(count($dailyTrend) / 15)) === 0;
                        ?>
                        <div style="flex: 1; max-width: <?= $barWidth ?>px; display: flex; flex-direction: column; align-items: center; position: relative;" 
                             title="<?= $dateStr ?> — <?= number_format($day['revenue'], 0, ',', '.') ?> ₺ (<?= $day['order_count'] ?> sipariş)">
                            <div style="width: 100%; height: <?= max(2, $h) ?>px; background: linear-gradient(180deg, var(--accent) 0%, rgba(236, 109, 19, 0.6) 100%); border-radius: 3px 3px 0 0; transition: opacity 0.2s; cursor: pointer;" 
                                 onmouseover="this.style.opacity='0.8'" onmouseout="this.style.opacity='1'"></div>
                            <?php if ($showLabel): ?>
                                <span style="font-size: 0.55rem; color: var(--text-muted); margin-top: 4px; white-space: nowrap; transform: rotate(-45deg); transform-origin: left top; position: absolute; bottom: -24px; left: 50%;"><?= $dateStr ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="grid-2">
    <!-- ═══ EN ÇOK SATILAN ÜRÜNLER ═══ -->
    <div class="card mb-20">
        <div class="card-header">
            <h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">trophy</span> En Çok Satan Ürünler</h3>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (empty($topProducts)): ?>
                <div class="empty-state" style="padding: 32px;">
                    <span class="material-symbols-outlined icon">inventory_2</span>
                    <h4>Henüz ürün verisi yok</h4>
                </div>
            <?php else: ?>
                <div style="padding: 16px;">
                    <?php foreach ($topProducts as $rank => $p): ?>
                        <?php $pct = round(($p['revenue'] / $maxProductRevenue) * 100); ?>
                        <div style="margin-bottom: 14px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <span style="width: 22px; height: 22px; border-radius: 50%; background: <?= $rank < 3 ? 'var(--accent)' : 'var(--bg-input)' ?>; color: <?= $rank < 3 ? '#fff' : 'var(--text-muted)' ?>; font-size: 0.7rem; font-weight: 700; display: flex; align-items: center; justify-content: center;"><?= $rank + 1 ?></span>
                                    <span style="font-size: 0.85rem; font-weight: 500;"><?= e($p['name']) ?></span>
                                </div>
                                <div style="text-align: right;">
                                    <span style="font-size: 0.85rem; font-weight: 600;"><?= number_format($p['revenue'], 0, ',', '.') ?> ₺</span>
                                    <span style="font-size: 0.7rem; color: var(--text-muted); margin-left: 6px;"><?= $p['qty'] ?> adet</span>
                                </div>
                            </div>
                            <div style="height: 6px; background: var(--bg-input); border-radius: 3px; overflow: hidden;">
                                <div style="height: 100%; width: <?= $pct ?>%; background: linear-gradient(90deg, var(--accent), rgba(236, 109, 19, 0.6)); border-radius: 3px; transition: width 0.6s ease;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ═══ HAFTALIK DAĞILIM ═══ -->
    <div class="card mb-20">
        <div class="card-header">
            <h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">calendar_month</span> Haftanın Günlerine Göre</h3>
        </div>
        <div class="card-body">
            <div style="display: flex; align-items: flex-end; gap: 8px; height: 160px; padding-bottom: 24px;">
                <?php foreach ($weeklyData as $wd): ?>
                    <?php $h = $maxWeeklyRevenue > 0 ? round(($wd['revenue'] / $maxWeeklyRevenue) * 136) : 0; ?>
                    <div style="flex: 1; display: flex; flex-direction: column; align-items: center; position: relative;" 
                         title="<?= $wd['name'] ?> — <?= number_format($wd['revenue'], 0, ',', '.') ?> ₺ (<?= $wd['orders'] ?> sipariş)">
                        <span style="font-size: 0.65rem; color: var(--text-muted); margin-bottom: 4px;"><?= number_format($wd['revenue'] / 1000, 1) ?>k</span>
                        <div style="width: 100%; max-width: 48px; height: <?= max(4, $h) ?>px; background: linear-gradient(180deg, var(--info) 0%, rgba(59, 130, 246, 0.4) 100%); border-radius: 4px 4px 0 0; cursor: pointer; transition: opacity 0.2s;"
                             onmouseover="this.style.opacity='0.7'" onmouseout="this.style.opacity='1'"></div>
                        <span style="font-size: 0.75rem; font-weight: 600; color: var(--text-secondary); margin-top: 6px;"><?= $wd['name'] ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="grid-2">
    <!-- ═══ SAATLIK DAĞILIM ═══ -->
    <div class="card mb-20">
        <div class="card-header">
            <h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">schedule</span> Saatlik Sipariş Dağılımı</h3>
            <span class="text-muted" style="font-size: 0.75rem;">Yoğun saat: <?= sprintf('%02d:00', $peakHour) ?></span>
        </div>
        <div class="card-body" style="overflow-x: auto;">
            <?php $maxHourly = max($hourlyData) ?: 1; ?>
            <div style="display: flex; align-items: flex-end; gap: 2px; height: 120px; padding-bottom: 20px; min-width: 400px;">
                <?php for ($h = 0; $h < 24; $h++): ?>
                    <?php 
                        $val = $hourlyData[$h];
                        $barH = round(($val / $maxHourly) * 100);
                        $isPeak = $h === $peakHour;
                    ?>
                    <div style="flex: 1; display: flex; flex-direction: column; align-items: center; position: relative;" title="<?= sprintf('%02d:00', $h) ?> — <?= $val ?> sipariş">
                        <div style="width: 100%; max-width: 20px; height: <?= max(2, $barH) ?>px; background: <?= $isPeak ? 'var(--accent)' : 'rgba(236, 109, 19, 0.35)' ?>; border-radius: 2px 2px 0 0;"></div>
                        <?php if ($h % 3 === 0): ?>
                            <span style="font-size: 0.55rem; color: var(--text-muted); margin-top: 4px; position: absolute; bottom: -16px;"><?= sprintf('%02d', $h) ?></span>
                        <?php endif; ?>
                    </div>
                <?php endfor; ?>
            </div>
        </div>
    </div>

    <!-- ═══ DURUM DAĞILIMI ═══ -->
    <div class="card mb-20">
        <div class="card-header">
            <h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">donut_small</span> Sipariş Durumları</h3>
        </div>
        <div class="card-body">
            <?php if (empty($statusDist)): ?>
                <div class="empty-state" style="padding: 24px;">
                    <span class="material-symbols-outlined icon">pending</span>
                    <h4>Veri yok</h4>
                </div>
            <?php else: ?>
                <?php foreach ($statusDist as $sd): 
                    $sPct = $totalOrders > 0 ? round(($sd['cnt'] / $totalOrders) * 100) : 0;
                    $sInfo = $statusMap[$sd['status']] ?? ['label' => $sd['status'], 'color' => '#888'];
                ?>
                    <div style="margin-bottom: 16px;">
                        <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <span style="width: 10px; height: 10px; border-radius: 50%; background: <?= $sInfo['color'] ?>;"></span>
                                <span style="font-size: 0.85rem;"><?= $sInfo['label'] ?></span>
                            </div>
                            <div style="font-size: 0.85rem;">
                                <strong><?= $sd['cnt'] ?></strong>
                                <span class="text-muted" style="font-size: 0.75rem;">(%<?= $sPct ?>)</span>
                                <span class="text-muted" style="font-size: 0.75rem; margin-left: 4px;"><?= number_format($sd['total'], 0, ',', '.') ?> ₺</span>
                            </div>
                        </div>
                        <div style="height: 8px; background: var(--bg-input); border-radius: 4px; overflow: hidden;">
                            <div style="height: 100%; width: <?= $sPct ?>%; background: <?= $sInfo['color'] ?>; border-radius: 4px; transition: width 0.6s ease;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ═══ MÜŞTERİ ANALİTİĞİ ═══ -->
<div class="grid-2">
    <div class="card mb-20">
        <div class="card-header">
            <h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">group</span> Müşteri İstatistikleri</h3>
        </div>
        <div class="card-body">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div style="padding: 16px; background: var(--bg-input); border-radius: var(--radius); text-align: center;">
                    <div style="font-size: 1.6rem; font-weight: 700; color: var(--text-primary);"><?= $uniqueCustomers ?></div>
                    <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 2px;">Benzersiz Müşteri</div>
                </div>
                <div style="padding: 16px; background: var(--bg-input); border-radius: var(--radius); text-align: center;">
                    <div style="font-size: 1.6rem; font-weight: 700; color: var(--accent);"><?= $repeatCustomers ?></div>
                    <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 2px;">Tekrar Eden (%<?= $repeatRate ?>)</div>
                </div>
            </div>
            <div style="padding: 12px 16px; background: rgba(236, 109, 19, 0.08); border-radius: var(--radius); border-left: 3px solid var(--accent);">
                <div style="font-size: 0.8rem; color: var(--text-secondary);">
                    <span class="material-symbols-outlined" style="font-size: 16px; vertical-align: -3px; color: var(--accent);">insights</span>
                    Müşteri başına ortalama <strong><?= $uniqueCustomers > 0 ? number_format($totalRevenue / $uniqueCustomers, 0, ',', '.') : 0 ?> ₺</strong> harcama,
                    <strong><?= $uniqueCustomers > 0 ? round($totalOrders / $uniqueCustomers, 1) : 0 ?></strong> sipariş
                </div>
            </div>
        </div>
    </div>

    <!-- EN İYİ MÜŞTERİLER -->
    <div class="card mb-20">
        <div class="card-header">
            <h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">star</span> En İyi Müşteriler</h3>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (empty($topCustomers)): ?>
                <div class="empty-state" style="padding: 24px;">
                    <span class="material-symbols-outlined icon">person_off</span>
                    <h4>Müşteri verisi yok</h4>
                </div>
            <?php else: ?>
                <table>
                    <thead><tr><th>#</th><th>Müşteri</th><th>Sipariş</th><th>Toplam</th></tr></thead>
                    <tbody>
                    <?php foreach ($topCustomers as $i => $c): ?>
                        <tr>
                            <td>
                                <?php if ($i < 3): ?>
                                    <span style="width: 22px; height: 22px; border-radius: 50%; background: <?= ['#ffd700', '#c0c0c0', '#cd7f32'][$i] ?>; color: #000; font-size: 0.7rem; font-weight: 700; display: inline-flex; align-items: center; justify-content: center;"><?= $i + 1 ?></span>
                                <?php else: ?>
                                    <span class="text-muted"><?= $i + 1 ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= e($c['customer_name']) ?></strong>
                                <br><small class="text-muted"><?= e($c['customer_phone']) ?></small>
                            </td>
                            <td><?= $c['order_count'] ?></td>
                            <td><strong><?= number_format($c['total_spent'], 0, ',', '.') ?> ₺</strong></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php layout_footer(); ?>
