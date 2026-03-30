<?php
/**
 * References CRUD — Referans Yönetimi
 */
$pageTitle = 'Referanslar';
$currentPage = 'references';
require_once __DIR__ . '/../includes/layout.php';

$action = $_GET['action'] ?? 'list';
$editId = sanitize_int($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $postAction = $_POST['action'] ?? '';
    
    if ($postAction === 'save') {
        $id = sanitize_int($_POST['id'] ?? 0);
        $data = [
            ':client' => sanitize_text($_POST['client'] ?? ''),
            ':category' => sanitize_text($_POST['category'] ?? ''),
            ':event_date' => sanitize_date($_POST['event_date'] ?? ''),
        ];
        // Dinamik çok dilli alanlar
        $data = array_merge($data, db_build_lang_data('title', $_POST, 'sanitize_text'));
        $data = array_merge($data, db_build_lang_data('description', $_POST, 'sanitize_textarea', 'desc'));
        
        $imagePath = $_POST['current_image'] ?? '';
        if (!empty($_FILES['image']['name'])) {
            $upload = upload_file($_FILES['image'], 'references');
            if ($upload['success']) $imagePath = $upload['path'];
        }
        $data[':image'] = $imagePath;
        
        $titleSql = db_build_lang_sql('title');
        $descSql = db_build_lang_sql('description', 'set', 'desc');
        
        if ($id > 0) {
            $data[':id'] = $id;
            db_execute("UPDATE reference_items SET {$titleSql},
                {$descSql},
                client=:client, category=:category, event_date=:event_date, image=:image,
                updated_at=datetime('now') WHERE id=:id", $data);
            set_flash('success', 'Referans güncellendi.');
        } else {
            $titleCols = db_build_lang_sql('title', 'cols');
            $titleParams = db_build_lang_sql('title', 'params');
            $descCols = db_build_lang_sql('description', 'cols');
            $descParams = db_build_lang_sql('description', 'params', 'desc');
            db_insert("INSERT INTO reference_items ({$titleCols}, {$descCols}, client, category, event_date, image)
                VALUES ({$titleParams}, {$descParams}, :client, :category, :event_date, :image)", $data);
            set_flash('success', 'Referans eklendi.');
        }
        
        // sync kaldırıldı — API doğrudan DB'den okur
        header('Location: references.php');
        exit;
    }
    
    if ($postAction === 'delete') {
        db_execute("UPDATE reference_items SET is_active = 0 WHERE id = :id", [':id' => sanitize_int($_POST['id'])]);
        // sync kaldırıldı — API doğrudan DB'den okur
        set_flash('success', 'Referans silindi.');
        header('Location: references.php');
        exit;
    }
}

$refCats = db_fetch_all("SELECT * FROM reference_categories");

layout_header($pageTitle, $currentPage);
render_flash();

if ($action === 'new' || $action === 'edit'):
    $ref = $action === 'edit' ? db_fetch("SELECT * FROM reference_items WHERE id = :id AND is_active = 1", [':id' => $editId]) : null;
?>

<div class="card">
    <div class="card-header">
        <h3><?= $ref ? 'Referans Düzenle' : 'Yeni Referans' ?></h3>
        <a href="references.php" class="btn btn-sm btn-secondary"><span class="material-symbols-outlined icon">arrow_back</span> Geri</a>
    </div>
    <form method="POST" enctype="multipart/form-data" data-loading>
        <div class="card-body">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= $ref['id'] ?? 0 ?>">
            <input type="hidden" name="current_image" value="<?= e($ref['image'] ?? '') ?>">

            <?php render_lang_tabs('title'); ?>
            <?php render_lang_input('title', 'title', 'Başlık', $ref ?? []); ?>
            <?php render_lang_tabs('desc'); ?>
            <?php render_lang_input('desc', 'description', 'Açıklama', $ref ?? [], 'textarea'); ?>

            <div class="grid-2">
                <div class="form-group">
                    <label for="client">Müşteri / Kurum</label>
                    <input type="text" id="client" name="client" class="form-control" value="<?= e($ref['client'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="category">Kategori</label>
                    <select id="category" name="category" class="form-control">
                        <?php foreach ($refCats as $rc): ?>
                            <option value="<?= e($rc['id']) ?>" <?= ($ref['category'] ?? '') === $rc['id'] ? 'selected' : '' ?>><?= e($rc['name_tr']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="event_date">Etkinlik Tarihi</label>
                <input type="date" id="event_date" name="event_date" class="form-control" value="<?= e($ref['event_date'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label>Görsel</label>
                <?php if (!empty($ref['image'])): ?>
                    <div id="image-preview"><div class="upload-preview"><img src="../<?= e($ref['image']) ?>" alt=""></div></div>
                <?php else: ?>
                    <div id="image-preview"></div>
                <?php endif; ?>
                <div class="upload-area mt-16" data-preview="image-preview">
                    <span class="material-symbols-outlined icon">cloud_upload</span>
                    <p>Görsel yükleyin</p>
                    <input type="file" name="image" id="image-input" accept="image/*">
                </div>
            </div>
        </div>
        <div class="card-footer">
            <a href="references.php" class="btn btn-secondary">İptal</a>
            <button type="submit" class="btn btn-primary"><span class="material-symbols-outlined icon">save</span> Kaydet</button>
        </div>
    </form>
</div>

<?php else:
    $references = db_fetch_all("SELECT * FROM reference_items WHERE is_active = 1 ORDER BY sort_order, event_date DESC");
?>

<div class="actions-row">
    <a href="references.php?action=new" class="btn btn-primary"><span class="material-symbols-outlined icon">add</span> Yeni Referans</a>
</div>

<div class="card">
    <div class="table-container">
        <table>
            <thead><tr><th>Görsel</th><th>Başlık</th><th>Müşteri</th><th>Tarih</th><th>İşlem</th></tr></thead>
            <tbody>
            <?php if (empty($references)): ?>
                <tr><td colspan="5" class="text-center text-muted" style="padding: 32px;">Henüz referans eklenmemiş.</td></tr>
            <?php else: ?>
                <?php foreach ($references as $r): ?>
                    <tr>
                        <td><?php if ($r['image']): ?><img src="../<?= e($r['image']) ?>" alt="" class="thumb"><?php else: ?><div class="thumb-placeholder"><span class="material-symbols-outlined">image</span></div><?php endif; ?></td>
                        <td><strong><?= e($r['title_tr']) ?></strong></td>
                        <td class="text-muted"><?= e($r['client'] ?? '-') ?></td>
                        <td class="text-muted"><?= $r['event_date'] ?: '-' ?></td>
                        <td>
                            <div class="flex gap-8">
                                <a href="references.php?action=edit&id=<?= $r['id'] ?>" class="btn btn-sm btn-icon"><span class="material-symbols-outlined">edit</span></a>
                                <form method="POST" style="display:inline;"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>">
                                    <button type="button" onclick="Admin.confirmDelete(this.form, '<?= e($r['title_tr']) ?>')" class="btn btn-sm btn-icon"><span class="material-symbols-outlined text-danger">delete</span></button>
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

<?php endif; ?>
<?php layout_footer(); ?>
