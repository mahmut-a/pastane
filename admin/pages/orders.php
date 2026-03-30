<?php
/**
 * Orders — Sipariş Yönetimi (Geliştirilmiş)
 * Detaylı modal, ürün görselleri, durum yönetimi
 */
$pageTitle = 'Siparişler';
$currentPage = 'orders';
require_once __DIR__ . '/../includes/layout.php';

$statusFilter = sanitize_text($_GET['status'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $id = sanitize_int($_POST['id'] ?? 0);
    $postAction = $_POST['action'] ?? '';
    
    if ($postAction === 'update_status' && $id > 0) {
        $newStatus = sanitize_text($_POST['status'] ?? '');
        $validStatuses = ['new', 'processing', 'completed', 'cancelled'];
        if (in_array($newStatus, $validStatuses)) {
            db_execute("UPDATE orders SET status = :s, updated_at = datetime('now') WHERE id = :id", [':s' => $newStatus, ':id' => $id]);
            set_flash('success', 'Sipariş durumu güncellendi.');
        }
    }
    
    if ($postAction === 'delete' && $id > 0) {
        db_execute("DELETE FROM orders WHERE id = :id", [':id' => $id]);
        set_flash('success', 'Sipariş silindi.');
    }
    
    header('Location: orders.php' . ($statusFilter ? '?status=' . $statusFilter : ''));
    exit;
}

$where = $statusFilter ? "WHERE status = :s" : "";
$params = $statusFilter ? [':s' => $statusFilter] : [];
$orders = db_fetch_all("SELECT * FROM orders $where ORDER BY created_at DESC", $params);

$counts = [
    '' => db_scalar("SELECT COUNT(*) FROM orders"),
    'new' => db_scalar("SELECT COUNT(*) FROM orders WHERE status = 'new'"),
    'processing' => db_scalar("SELECT COUNT(*) FROM orders WHERE status = 'processing'"),
    'completed' => db_scalar("SELECT COUNT(*) FROM orders WHERE status = 'completed'"),
    'cancelled' => db_scalar("SELECT COUNT(*) FROM orders WHERE status = 'cancelled'"),
];

$statusLabels = [
    'new' => ['label' => 'Yeni', 'icon' => 'fiber_new', 'color' => '#3b82f6'],
    'processing' => ['label' => 'İşleniyor', 'icon' => 'pending', 'color' => '#f59e0b'],
    'completed' => ['label' => 'Tamamlandı', 'icon' => 'check_circle', 'color' => '#22c55e'],
    'cancelled' => ['label' => 'İptal', 'icon' => 'cancel', 'color' => '#ef4444'],
];

layout_header($pageTitle, $currentPage);
render_flash();
?>

<div class="tabs">
    <?php foreach (['' => 'Tümü', 'new' => 'Yeni', 'processing' => 'İşleniyor', 'completed' => 'Tamamlandı', 'cancelled' => 'İptal'] as $key => $label): ?>
        <a href="?status=<?= $key ?>" class="tab <?= $statusFilter === $key ? 'active' : '' ?>"><?= $label ?> (<?= $counts[$key] ?? 0 ?>)</a>
    <?php endforeach; ?>
</div>

<div class="card" id="orders-table-card">
    <div class="table-container">
        <table>
            <thead><tr><th>#</th><th>Kod</th><th>Müşteri</th><th>Telefon</th><th>Ürün</th><th>Tutar</th><th>Durum</th><th>Tarih</th><th>İşlem</th></tr></thead>
            <tbody id="orders-tbody">
            <?php if (empty($orders)): ?>
                <tr><td colspan="9" class="text-center text-muted" style="padding: 32px;">Sipariş bulunamadı.</td></tr>
            <?php else: ?>
                <?php foreach ($orders as $o): 
                    $items = json_decode($o['items'], true);
                    $itemCount = is_array($items) ? array_sum(array_column($items, 'quantity')) : 0;
                    $st = $statusLabels[$o['status']] ?? $statusLabels['new'];
                ?>
                    <tr data-order-id="<?= $o['id'] ?>" onclick="Admin.openModal('order-<?= $o['id'] ?>')" style="cursor: pointer;" title="Detay için tıklayın">
                        <td><strong>#<?= $o['id'] ?></strong></td>
                        <td><code style="background: var(--surface-hover); padding: 2px 6px; border-radius: 4px; font-weight: 700; letter-spacing: 1px;"><?= e($o['order_code'] ?? '—') ?></code></td>
                        <td><strong><?= e($o['customer_name']) ?></strong></td>
                        <td class="text-muted"><?= e($o['customer_phone']) ?></td>
                        <td>
                            <span style="display: inline-flex; align-items: center; gap: 4px; font-size: 0.8rem;">
                                <span class="material-symbols-outlined" style="font-size: 16px; color: var(--color-primary);">shopping_bag</span>
                                <?= $itemCount ?> ürün
                            </span>
                        </td>
                        <td><strong><?= number_format($o['total'], 0, ',', '.') ?> ₺</strong></td>
                        <td>
                            <span style="display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 20px; font-size: 0.72rem; font-weight: 700; background: <?= $st['color'] ?>15; color: <?= $st['color'] ?>; border: 1px solid <?= $st['color'] ?>30;">
                                <span class="material-symbols-outlined" style="font-size: 14px;"><?= $st['icon'] ?></span>
                                <?= $st['label'] ?>
                            </span>
                        </td>
                        <td class="text-muted" style="white-space: nowrap; font-size: 0.8rem;"><?= date('d.m.Y H:i', strtotime($o['created_at'])) ?></td>
                        <td onclick="event.stopPropagation()">
                            <div style="display: flex; gap: 4px;">
                                <form method="POST" onsubmit="return confirm('Siparişi silmek istediğinize emin misiniz?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $o['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-icon" title="Sil" style="color: #ef4444;">
                                        <span class="material-symbols-outlined" style="font-size: 16px;">delete</span>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    
                    <!-- ═══ Detaylı Sipariş Modal ═══ -->
                    <div id="order-<?= $o['id'] ?>" class="modal-overlay hidden" onclick="if(event.target===this)Admin.closeModal('order-<?= $o['id'] ?>')">
                        <div class="modal" style="max-width: 640px;">
                            <div class="modal-header" style="border-bottom: 1px solid var(--border-primary);">
                                <div>
                                    <h3 style="display: flex; align-items: center; gap: 8px;">
                                        Sipariş #<?= $o['id'] ?>
                                        <code style="font-size: 0.7em; background: var(--surface-hover); padding: 2px 8px; border-radius: 4px; letter-spacing: 1px;"><?= e($o['order_code'] ?? '') ?></code>
                                        <span style="display: inline-flex; align-items: center; gap: 3px; padding: 2px 8px; border-radius: 12px; font-size: 0.6em; font-weight: 700; background: <?= $st['color'] ?>15; color: <?= $st['color'] ?>;">
                                            <span class="material-symbols-outlined" style="font-size: 12px;"><?= $st['icon'] ?></span>
                                            <?= $st['label'] ?>
                                        </span>
                                    </h3>
                                    <small class="text-muted"><?= date('d M Y, H:i', strtotime($o['created_at'])) ?> · <?= e($o['source'] ?? 'web') ?></small>
                                </div>
                                <button class="modal-close" onclick="Admin.closeModal('order-<?= $o['id'] ?>')">×</button>
                            </div>
                            <div class="modal-body" style="padding: 0;">
                                <!-- Müşteri Bilgileri -->
                                <div style="padding: 16px 20px; background: var(--surface-hover);">
                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                                        <div>
                                            <span class="text-muted" style="font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.05em;">Müşteri</span>
                                            <div style="font-weight: 700; font-size: 0.95rem; display: flex; align-items: center; gap: 6px;">
                                                <span class="material-symbols-outlined" style="font-size: 18px; color: var(--color-primary);">person</span>
                                                <?= e($o['customer_name']) ?>
                                            </div>
                                        </div>
                                        <div>
                                            <span class="text-muted" style="font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.05em;">Telefon</span>
                                            <div style="font-weight: 700; font-size: 0.95rem; display: flex; align-items: center; gap: 6px;">
                                                <span class="material-symbols-outlined" style="font-size: 18px; color: var(--color-primary);">call</span>
                                                <a href="tel:<?= e($o['customer_phone']) ?>" style="text-decoration: none; color: inherit;"><?= e($o['customer_phone']) ?></a>
                                            </div>
                                        </div>
                                    </div>
                                    <?php if ($o['customer_note']): ?>
                                        <div style="margin-top: 10px; padding: 8px 12px; background: rgba(236, 109, 19, 0.08); border-left: 3px solid var(--color-primary); border-radius: 4px;">
                                            <span class="text-muted" style="font-size: 0.7rem;">Not:</span>
                                            <div style="font-size: 0.85rem;"><?= e($o['customer_note']) ?></div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Ürün Listesi -->
                                <div style="padding: 16px 20px;">
                                    <h4 style="margin-bottom: 12px; display: flex; align-items: center; gap: 6px; font-size: 0.85rem; color: var(--text-secondary);">
                                        <span class="material-symbols-outlined" style="font-size: 18px;">inventory_2</span>
                                        Sipariş İçeriği (<?= $itemCount ?> ürün)
                                    </h4>
                                    <?php
                                    if (is_array($items)):
                                        foreach ($items as $item):
                                            $itemTotal = ($item['price'] ?? 0) * ($item['quantity'] ?? 1);
                                    ?>
                                    <div style="display: flex; align-items: center; gap: 12px; padding: 10px 0; border-bottom: 1px solid var(--border-primary);">
                                        <?php 
                                            $imgSrc = '';
                                            if (!empty($item['image'])) {
                                                $imgSrc = html_entity_decode($item['image']); // sanitize_text encodes
                                                // ./ prefix'ini kaldır
                                                if (str_starts_with($imgSrc, './')) $imgSrc = substr($imgSrc, 2);
                                                // Tam URL ise olduğu gibi kullan
                                                if (!str_starts_with($imgSrc, 'http')) {
                                                    // uploads/ veya başka relative yol
                                                    $imgSrc = '../' . ltrim($imgSrc, '/');
                                                }
                                            }
                                        ?>
                                        <?php if (!empty($imgSrc)): ?>
                                            <img src="<?= e($imgSrc) ?>" 
                                                 alt="<?= e($item['name'] ?? '') ?>"
                                                 style="width: 52px; height: 52px; border-radius: 8px; object-fit: cover; flex-shrink: 0; border: 1px solid var(--border-primary);"
                                                 onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                            <div style="display: none; width: 52px; height: 52px; border-radius: 8px; background: rgba(236,109,19,0.08); align-items: center; justify-content: center; flex-shrink: 0;">
                                                <span class="material-symbols-outlined" style="font-size: 24px; color: var(--accent);">bakery_dining</span>
                                            </div>
                                        <?php else: ?>
                                            <div style="width: 52px; height: 52px; border-radius: 8px; background: rgba(236,109,19,0.08); display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                                <span class="material-symbols-outlined" style="font-size: 24px; color: var(--accent);">bakery_dining</span>
                                            </div>
                                        <?php endif; ?>
                                        <div style="flex: 1; min-width: 0;">
                                            <div style="font-weight: 700; font-size: 0.88rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= e($item['name'] ?? '-') ?></div>
                                            <div class="text-muted" style="font-size: 0.75rem;"><?= number_format($item['price'] ?? 0, 0, ',', '.') ?> ₺ × <?= $item['quantity'] ?? 1 ?></div>
                                        </div>
                                        <div style="font-weight: 700; color: var(--color-primary); white-space: nowrap;"><?= number_format($itemTotal, 0, ',', '.') ?> ₺</div>
                                    </div>
                                    <?php endforeach; endif; ?>
                                    
                                    <!-- Toplam -->
                                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 14px 0; margin-top: 4px;">
                                        <span style="font-size: 1rem; font-weight: 700;">Toplam</span>
                                        <span style="font-size: 1.25rem; font-weight: 900; color: var(--color-primary);"><?= number_format($o['total'], 0, ',', '.') ?> ₺</span>
                                    </div>
                                </div>
                                
                                <!-- Durum Değiştirme -->
                                <div style="padding: 20px; background: var(--surface-hover); border-top: 1px solid var(--border-primary);">
                                    <form method="POST" style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="id" value="<?= $o['id'] ?>">
                                        <span class="text-muted" style="font-size: 0.82rem; white-space: nowrap;">Durumu değiştir:</span>
                                        <select name="status" class="form-control" style="flex: 1; min-width: 160px; padding: 10px 14px; font-size: 0.9rem;">
                                            <option value="new" <?= $o['status'] === 'new' ? 'selected' : '' ?>>🔵 Yeni</option>
                                            <option value="processing" <?= $o['status'] === 'processing' ? 'selected' : '' ?>>🟡 İşleniyor</option>
                                            <option value="completed" <?= $o['status'] === 'completed' ? 'selected' : '' ?>>🟢 Tamamlandı</option>
                                            <option value="cancelled" <?= $o['status'] === 'cancelled' ? 'selected' : '' ?>>🔴 İptal</option>
                                        </select>
                                        <button type="submit" class="btn btn-primary" style="padding: 10px 24px; font-size: 0.9rem;">
                                            <span class="material-symbols-outlined icon">check</span> Güncelle
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php layout_footer(); ?>
