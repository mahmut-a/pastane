<?php
/**
 * Dashboard — Ana Kontrol Paneli
 */
$pageTitle = 'Gösterge Paneli';
$currentPage = 'dashboard';
require_once __DIR__ . '/includes/layout.php';

$canViewReviews = auth_has_permission('reviews');
$canViewOrders = auth_has_permission('orders');

// İstatistikler
$totalProducts = db_scalar("SELECT COUNT(*) FROM products WHERE is_active = 1");
$totalCategories = db_scalar("SELECT COUNT(*) FROM categories WHERE is_active = 1");
$totalReviews = db_scalar("SELECT COUNT(*) FROM reviews WHERE status = 'approved'");
$totalOrders = db_scalar("SELECT COUNT(*) FROM orders");
$pendingCount = db_scalar("SELECT COUNT(*) FROM reviews WHERE status = 'pending'");
$newOrderCount = db_scalar("SELECT COUNT(*) FROM orders WHERE status = 'new'");
$totalRefs = db_scalar("SELECT COUNT(*) FROM reference_items WHERE is_active = 1");
$monthlyRevenue = db_scalar("SELECT COALESCE(SUM(total), 0) FROM orders WHERE status != 'cancelled' AND created_at > datetime('now', '-30 day')") ?: 0;

// Son siparişler
$recentOrders = $canViewOrders
    ? db_fetch_all("SELECT * FROM orders ORDER BY created_at DESC LIMIT 5")
    : [];

// Onay bekleyen yorumlar
$pendingReviewsList = $canViewReviews
    ? db_fetch_all("SELECT * FROM reviews WHERE status = 'pending' ORDER BY created_at DESC LIMIT 5")
    : [];

layout_header($pageTitle, $currentPage);
render_flash();
?>

<!-- Stats -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-icon orange"><span class="material-symbols-outlined">bakery_dining</span></div>
        <div class="stat-info">
            <h4>Toplam Ürün</h4>
            <div class="stat-value"><?= $totalProducts ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue"><span class="material-symbols-outlined">category</span></div>
        <div class="stat-info">
            <h4>Kategoriler</h4>
            <div class="stat-value"><?= $totalCategories ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green"><span class="material-symbols-outlined">rate_review</span></div>
        <div class="stat-info">
            <h4>Onaylı Yorumlar</h4>
            <div class="stat-value"><?= $totalReviews ?></div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon yellow"><span class="material-symbols-outlined">shopping_cart</span></div>
        <div class="stat-info">
            <h4>Siparişler</h4>
            <div class="stat-value"><?= $totalOrders ?></div>
        </div>
    </div>
    <div class="stat-card" style="border-left: 3px solid var(--accent);">
        <div class="stat-icon orange"><span class="material-symbols-outlined">payments</span></div>
        <div class="stat-info">
            <h4>Aylık Gelir</h4>
            <div class="stat-value"><?= number_format($monthlyRevenue, 0, ',', '.') ?> ₺</div>
            <a href="pages/reports.php" style="font-size: 0.7rem; color: var(--accent);">Detaylı Rapor →</a>
        </div>
    </div>
</div>

<div class="grid-2">
    <!-- Onay Bekleyen Yorumlar -->
    <?php if ($canViewReviews): ?>
    <div class="card">
        <div class="card-header">
            <h3>
                <span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px; color: var(--warning);">pending</span>
                Onay Bekleyen Yorumlar (<?= $pendingCount ?>)
            </h3>
            <a href="pages/reviews.php" class="btn btn-sm btn-secondary">Tümünü Gör</a>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (empty($pendingReviewsList)): ?>
                <div class="empty-state" style="padding: 32px;">
                    <span class="material-symbols-outlined icon">check_circle</span>
                    <h4>Bekleyen yorum yok</h4>
                </div>
            <?php else: ?>
                <table>
                    <tbody>
                    <?php foreach ($pendingReviewsList as $r): ?>
                        <tr>
                            <td>
                                <strong><?= e($r['author_name']) ?></strong>
                                <br><small class="text-muted"><?= e(truncate($r['content'], 60)) ?></small>
                            </td>
                            <td class="text-right" style="white-space: nowrap;">
                                <form method="POST" action="pages/reviews.php" style="display: inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="approve">
                                    <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                    <button class="btn btn-sm btn-success" title="Onayla"><span class="material-symbols-outlined icon" style="font-size:16px;">check</span></button>
                                </form>
                                <form method="POST" action="pages/reviews.php" style="display: inline; margin-left: 4px;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="reject">
                                    <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                    <button class="btn btn-sm btn-danger" title="Reddet"><span class="material-symbols-outlined icon" style="font-size:16px;">close</span></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Son Siparişler -->
    <?php if ($canViewOrders): ?>
    <div class="card">
        <div class="card-header">
            <h3>
                <span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px; color: var(--info);">receipt_long</span>
                Son Siparişler
            </h3>
            <a href="pages/orders.php" class="btn btn-sm btn-secondary">Tümünü Gör</a>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (empty($recentOrders)): ?>
                <div class="empty-state" style="padding: 32px;">
                    <span class="material-symbols-outlined icon">inbox</span>
                    <h4>Henüz sipariş yok</h4>
                </div>
            <?php else: ?>
                <table>
                    <tbody>
                    <?php foreach ($recentOrders as $o): ?>
                        <tr>
                            <td>
                                <strong><?= e($o['customer_name']) ?></strong>
                                <br><small class="text-muted"><?= e($o['customer_phone']) ?></small>
                            </td>
                            <td><span class="status status-<?= $o['status'] ?>"><?= ucfirst($o['status']) ?></span></td>
                            <td class="text-right"><?= number_format($o['total'], 0, ',', '.') ?> ₺</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Hızlı Erişim -->
<div class="card mt-20">
    <div class="card-header"><h3>Hızlı Erişim</h3></div>
    <div class="card-body flex gap-12" style="flex-wrap: wrap;">
        <a href="pages/products.php?action=new" class="btn btn-primary"><span class="material-symbols-outlined icon">add</span> Yeni Ürün</a>
        <a href="pages/categories.php?action=new" class="btn btn-secondary"><span class="material-symbols-outlined icon">add</span> Yeni Kategori</a>
        <a href="pages/references.php?action=new" class="btn btn-secondary"><span class="material-symbols-outlined icon">add</span> Yeni Referans</a>
        <a href="pages/reports.php" class="btn btn-secondary"><span class="material-symbols-outlined icon">analytics</span> Satış Raporları</a>
        <a href="pages/settings.php" class="btn btn-secondary"><span class="material-symbols-outlined icon">settings</span> Site Ayarları</a>
    </div>
</div>

<!-- Sistem Sağlığı -->
<?php
$dbSize = file_exists(DB_PATH) ? filesize(DB_PATH) : 0;
$dbSizeMB = round($dbSize / 1024 / 1024, 2);
$lastMaint = db_fetch("SELECT value FROM settings WHERE key = '_last_maintenance'");
$lastVacuum = db_fetch("SELECT value FROM settings WHERE key = '_last_vacuum'");
$uploadsSize = 0;
if (is_dir(UPLOADS_DIR)) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(UPLOADS_DIR, RecursiveDirectoryIterator::SKIP_DOTS));
    foreach ($it as $f) { $uploadsSize += $f->getSize(); }
}
$uploadsSizeMB = round($uploadsSize / 1024 / 1024, 2);
$tableCounts = [
    'rate_limits' => db_scalar("SELECT COUNT(*) FROM rate_limits"),
    'security_events' => db_scalar("SELECT COUNT(*) FROM security_events"),
    'login_logs' => db_scalar("SELECT COUNT(*) FROM login_logs"),
];
?>
<div class="card mt-20">
    <div class="card-header"><h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">monitor_heart</span> Sistem Sağlığı</h3></div>
    <div class="card-body">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
            <div>
                <div class="text-muted" style="font-size: 12px; margin-bottom: 4px;">Veritabanı Boyutu</div>
                <div style="font-size: 20px; font-weight: 700; color: <?= $dbSizeMB > 50 ? '#ef4444' : ($dbSizeMB > 20 ? '#f59e0b' : '#22c55e') ?>;">
                    <?= $dbSizeMB ?> MB
                </div>
            </div>
            <div>
                <div class="text-muted" style="font-size: 12px; margin-bottom: 4px;">Uploads Boyutu</div>
                <div style="font-size: 20px; font-weight: 700;"><?= $uploadsSizeMB ?> MB</div>
            </div>
            <div>
                <div class="text-muted" style="font-size: 12px; margin-bottom: 4px;">Son Bakım</div>
                <div style="font-size: 14px; font-weight: 600;"><?= $lastMaint ? date('d.m.Y H:i', strtotime($lastMaint['value'])) : 'Henüz yapılmadı' ?></div>
            </div>
            <div>
                <div class="text-muted" style="font-size: 12px; margin-bottom: 4px;">Son VACUUM</div>
                <div style="font-size: 14px; font-weight: 600;"><?= $lastVacuum ? date('d.m.Y H:i', strtotime($lastVacuum['value'])) : 'Henüz yapılmadı' ?></div>
            </div>
        </div>
        <div style="margin-top: 12px; padding-top: 12px; border-top: 1px solid var(--border-primary); font-size: 12px; color: var(--text-muted);">
            Log kayıtları: Rate <?= $tableCounts['rate_limits'] ?> · Güvenlik <?= $tableCounts['security_events'] ?> · Giriş <?= $tableCounts['login_logs'] ?>
            <span style="margin-left: 8px;">— Otomatik temizleme aktif ✓</span>
        </div>
    </div>
</div>

<?php layout_footer(); ?>
