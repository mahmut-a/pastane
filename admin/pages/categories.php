<?php
/**
 * Categories CRUD — Kategori Yönetimi
 */
$pageTitle = 'Kategoriler';
$currentPage = 'categories';
require_once __DIR__ . '/../includes/layout.php';

$action = $_GET['action'] ?? 'list';
$editId = sanitize_int($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $postAction = $_POST['action'] ?? '';
    
    if ($postAction === 'save') {
        $id = sanitize_int($_POST['id'] ?? 0);
        $data = [
            ':slug' => sanitize_slug($_POST['name_tr']),
            ':icon' => sanitize_text($_POST['icon'] ?? ''),
            ':featured' => isset($_POST['featured']) ? 1 : 0,
        ];
        // Dinamik çok dilli alanlar
        $data = array_merge($data, db_build_lang_data('name', $_POST, 'sanitize_text'));
        $data = array_merge($data, db_build_lang_data('description', $_POST, 'sanitize_textarea', 'desc'));
        
        $imagePath = $_POST['current_image'] ?? '';
        if (!empty($_FILES['image']['name'])) {
            $upload = upload_file($_FILES['image'], 'categories');
            if ($upload['success']) $imagePath = $upload['path'];
        }
        $data[':image'] = $imagePath;
        
        $nameSql = db_build_lang_sql('name');
        $descSql = db_build_lang_sql('description', 'set', 'desc');
        
        if ($id > 0) {
            $data[':id'] = $id;
            db_execute("UPDATE categories SET slug=:slug, icon=:icon, {$nameSql}, 
                {$descSql}, image=:image, featured=:featured,
                updated_at=datetime('now') WHERE id=:id", $data);
            set_flash('success', 'Kategori güncellendi.');
        } else {
            $nameCols = db_build_lang_sql('name', 'cols');
            $nameParams = db_build_lang_sql('name', 'params');
            $descCols = db_build_lang_sql('description', 'cols');
            $descParams = db_build_lang_sql('description', 'params', 'desc');
            db_insert("INSERT INTO categories (slug, icon, {$nameCols}, {$descCols}, image, featured)
                VALUES (:slug, :icon, {$nameParams}, {$descParams}, :image, :featured)", $data);
            set_flash('success', 'Kategori eklendi.');
        }
        
        // sync kaldırıldı — API doğrudan DB'den okur
        header('Location: categories.php');
        exit;
    }
    
    if ($postAction === 'delete') {
        $id = sanitize_int($_POST['id']);
        // Ürünü olan kategori silinemez
        $productCount = db_scalar("SELECT COUNT(*) FROM products WHERE category_id = :id AND is_active = 1", [':id' => $id]);
        if ($productCount > 0) {
            set_flash('error', 'Bu kategoride ürün var. Önce ürünleri silin veya taşıyın.');
        } else {
            db_execute("UPDATE categories SET is_active = 0 WHERE id = :id", [':id' => $id]);
            // sync kaldırıldı — API doğrudan DB'den okur
            set_flash('success', 'Kategori silindi.');
        }
        header('Location: categories.php');
        exit;
    }
}

layout_header($pageTitle, $currentPage);
render_flash();

if ($action === 'new' || $action === 'edit'):
    $cat = $action === 'edit' ? db_fetch("SELECT * FROM categories WHERE id = :id AND is_active = 1", [':id' => $editId]) : null;
?>

<div class="card">
    <div class="card-header">
        <h3><?= $cat ? 'Kategori Düzenle' : 'Yeni Kategori' ?></h3>
        <a href="categories.php" class="btn btn-sm btn-secondary"><span class="material-symbols-outlined icon">arrow_back</span> Geri</a>
    </div>
    <form method="POST" enctype="multipart/form-data" data-loading>
        <div class="card-body">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= $cat['id'] ?? 0 ?>">
            <input type="hidden" name="current_image" value="<?= e($cat['image'] ?? '') ?>">

            <?php render_lang_tabs('name'); ?>
            <?php render_lang_input('name', 'name', 'Kategori Adı', $cat ?? []); ?>
            <?php render_lang_tabs('desc'); ?>
            <?php render_lang_input('desc', 'description', 'Açıklama', $cat ?? [], 'textarea'); ?>

            <div class="grid-2">
                <div class="form-group">
                    <label for="icon">Material Icon Adı</label>
                    <input type="text" id="icon" name="icon" class="form-control" placeholder="bakery_dining" value="<?= e($cat['icon'] ?? '') ?>">
                    <span class="form-hint">Google Material Symbols icon adı girin.</span>
                </div>
                <div class="form-group" style="padding-top: 28px;">
                    <label class="flex gap-8" style="align-items: center; cursor: pointer;">
                        <input type="checkbox" name="featured" <?= ($cat['featured'] ?? 0) ? 'checked' : '' ?>> Öne Çıkan
                    </label>
                </div>
            </div>

            <div class="form-group">
                <label>Kategori Görseli</label>
                <?php if (!empty($cat['image'])): ?>
                    <div id="image-preview"><div class="upload-preview"><img src="../<?= e($cat['image']) ?>" alt=""></div></div>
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
            <a href="categories.php" class="btn btn-secondary">İptal</a>
            <button type="submit" class="btn btn-primary"><span class="material-symbols-outlined icon">save</span> Kaydet</button>
        </div>
    </form>
</div>

<?php else:
    $categories = db_fetch_all("SELECT c.*, (SELECT COUNT(*) FROM products WHERE category_id = c.id AND is_active = 1) as product_count 
                                FROM categories c WHERE c.is_active = 1 ORDER BY c.sort_order, c.id");
?>

<div class="actions-row" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
    <a href="categories.php?action=new" class="btn btn-primary"><span class="material-symbols-outlined icon">add</span> Yeni Kategori</a>
    <a href="../api/csv.php?type=categories" class="btn btn-secondary btn-sm"><span class="material-symbols-outlined icon">download</span> CSV Dışa Aktar</a>
    <form method="POST" action="../api/csv.php?type=categories" enctype="multipart/form-data" style="display:inline-flex;align-items:center;gap:6px;">
        <?= csrf_field() ?>
        <input type="hidden" name="type" value="categories">
        <input type="file" name="csv_file" accept=".csv" required id="import-categories" style="display:none" onchange="this.form.submit()">
        <label for="import-categories" class="btn btn-secondary btn-sm" style="cursor:pointer;margin:0;"><span class="material-symbols-outlined icon">upload</span> CSV İçe Aktar</label>
    </form>
</div>

<div class="card">
    <div class="table-container">
        <table>
            <thead><tr><th>Görsel</th><th>Kategori</th><th>Ürün Sayısı</th><th>Durum</th><th>İşlem</th></tr></thead>
            <tbody>
            <?php if (empty($categories)): ?>
                <tr><td colspan="5" class="text-center text-muted" style="padding: 32px;">Henüz kategori eklenmemiş.</td></tr>
            <?php else: ?>
                <?php foreach ($categories as $c): ?>
                    <tr>
                        <td>
                            <?php if ($c['image']): ?>
                                <img src="../<?= e($c['image']) ?>" alt="" class="thumb">
                            <?php else: ?>
                                <div class="thumb-placeholder"><span class="material-symbols-outlined"><?= e($c['icon'] ?: 'category') ?></span></div>
                            <?php endif; ?>
                        </td>
                        <td><strong><?= e($c['name_tr']) ?></strong></td>
                        <td><span class="text-muted"><?= $c['product_count'] ?> ürün</span></td>
                        <td><?php if ($c['featured']): ?><span class="status status-approved">Öne Çıkan</span><?php endif; ?></td>
                        <td>
                            <div class="flex gap-8">
                                <a href="categories.php?action=edit&id=<?= $c['id'] ?>" class="btn btn-sm btn-icon"><span class="material-symbols-outlined">edit</span></a>
                                <form method="POST" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                    <button type="button" onclick="Admin.confirmDelete(this.form, '<?= e($c['name_tr']) ?>')" class="btn btn-sm btn-icon"><span class="material-symbols-outlined text-danger">delete</span></button>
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
