<?php
/**
 * Reviews — Yorum Moderasyonu
 */
$pageTitle = 'Yorumlar';
$currentPage = 'reviews';
require_once __DIR__ . '/../includes/layout.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $postAction = $_POST['action'] ?? '';
    $id = sanitize_int($_POST['id'] ?? 0);
    $user = auth_user();
    
    if ($postAction === 'approve' && $id > 0) {
        db_execute("UPDATE reviews SET status = 'approved', moderated_at = datetime('now'), moderated_by = :uid WHERE id = :id",
            [':uid' => $user['id'], ':id' => $id]);
        set_flash('success', 'Yorum onaylandı.');
    }
    
    if ($postAction === 'reject' && $id > 0) {
        db_execute("UPDATE reviews SET status = 'rejected', moderated_at = datetime('now'), moderated_by = :uid WHERE id = :id",
            [':uid' => $user['id'], ':id' => $id]);
        set_flash('success', 'Yorum reddedildi.');
    }
    
    if ($postAction === 'delete' && $id > 0) {
        db_execute("DELETE FROM reviews WHERE id = :id", [':id' => $id]);
        set_flash('success', 'Yorum silindi.');
    }
    
    header('Location: reviews.php' . (isset($_POST['tab']) ? '?tab=' . urlencode($_POST['tab']) : ''));
    exit;
}

$tab = $_GET['tab'] ?? 'pending';
$validTabs = ['pending', 'approved', 'rejected', 'all'];
if (!in_array($tab, $validTabs)) $tab = 'pending';

$whereClause = $tab === 'all' ? '' : 'WHERE status = :status';
$params = $tab === 'all' ? [] : [':status' => $tab];
$reviews = db_fetch_all("SELECT * FROM reviews $whereClause ORDER BY created_at DESC", $params);

$counts = [
    'pending' => db_scalar("SELECT COUNT(*) FROM reviews WHERE status = 'pending'"),
    'approved' => db_scalar("SELECT COUNT(*) FROM reviews WHERE status = 'approved'"),
    'rejected' => db_scalar("SELECT COUNT(*) FROM reviews WHERE status = 'rejected'"),
    'all' => db_scalar("SELECT COUNT(*) FROM reviews"),
];

layout_header($pageTitle, $currentPage);
render_flash();
?>

<div class="tabs">
    <?php foreach (['pending' => 'Bekleyen', 'approved' => 'Onaylı', 'rejected' => 'Reddedilen', 'all' => 'Tümü'] as $key => $label): ?>
        <a href="?tab=<?= $key ?>" class="tab <?= $tab === $key ? 'active' : '' ?>"><?= $label ?> (<?= $counts[$key] ?>)</a>
    <?php endforeach; ?>
</div>

<div class="actions-row" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin: 12px 0;">
    <a href="../api/csv.php?type=reviews" class="btn btn-secondary btn-sm"><span class="material-symbols-outlined icon">download</span> CSV Dışa Aktar</a>
    <form method="POST" action="../api/csv.php?type=reviews" enctype="multipart/form-data" style="display:inline-flex;align-items:center;gap:6px;">
        <?= csrf_field() ?>
        <input type="hidden" name="type" value="reviews">
        <input type="file" name="csv_file" accept=".csv" required id="import-reviews" style="display:none" onchange="this.form.submit()">
        <label for="import-reviews" class="btn btn-secondary btn-sm" style="cursor:pointer;margin:0;"><span class="material-symbols-outlined icon">upload</span> CSV İçe Aktar</label>
    </form>
</div>

<div class="card">
    <div class="table-container">
        <table>
            <thead><tr><th>Yazar</th><th>Yorum</th><th>Puan</th><th>Tarih</th><th>Durum</th><th>İşlem</th></tr></thead>
            <tbody>
            <?php if (empty($reviews)): ?>
                <tr><td colspan="6" class="text-center text-muted" style="padding: 32px;">Bu kategoride yorum yok.</td></tr>
            <?php else: ?>
                <?php foreach ($reviews as $r): ?>
                    <tr>
                        <td><strong><?= e($r['author_name']) ?></strong><br><small class="text-muted"><?= e($r['ip_address'] ?? '') ?></small></td>
                        <td style="max-width: 300px;"><?= e($r['content']) ?></td>
                        <td><?= str_repeat('⭐', $r['rating']) ?></td>
                        <td class="text-muted" style="white-space: nowrap;"><?= date('d.m.Y H:i', strtotime($r['created_at'])) ?></td>
                        <td><span class="status status-<?= $r['status'] ?>"><?= ucfirst($r['status']) ?></span></td>
                        <td>
                            <div class="flex gap-8">
                                <?php if ($r['status'] !== 'approved'): ?>
                                    <form method="POST" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="hidden" name="tab" value="<?= $tab ?>">
                                        <button class="btn btn-sm btn-success" title="Onayla"><span class="material-symbols-outlined" style="font-size:16px;">check</span></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($r['status'] !== 'rejected'): ?>
                                    <form method="POST" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="hidden" name="tab" value="<?= $tab ?>">
                                        <button class="btn btn-sm btn-icon" title="Reddet"><span class="material-symbols-outlined text-danger" style="font-size:16px;">block</span></button>
                                    </form>
                                <?php endif; ?>
                                <form method="POST" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="hidden" name="tab" value="<?= $tab ?>">
                                    <button type="button" onclick="Admin.confirmDelete(this.form, '<?= e($r['author_name']) ?>')" class="btn btn-sm btn-icon"><span class="material-symbols-outlined text-danger" style="font-size:16px;">delete</span></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php layout_footer(); ?>
