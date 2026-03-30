<?php
/**
 * Products CRUD — Ürün Yönetimi
 */
$pageTitle = 'Ürünler';
$currentPage = 'products';
require_once __DIR__ . '/../includes/layout.php';

$action = $_GET['action'] ?? 'list';
$editId = sanitize_int($_GET['id'] ?? 0);

// POST işlemleri
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $postAction = $_POST['action'] ?? '';
    
    if ($postAction === 'save') {
        $id = sanitize_int($_POST['id'] ?? 0);
        $data = [
            ':cat' => sanitize_int($_POST['category_id']),
            ':slug' => sanitize_slug($_POST['name_tr']),
            ':price' => sanitize_float($_POST['price']),
            ':featured' => isset($_POST['featured']) ? 1 : 0,
            ':best_seller' => isset($_POST['best_seller']) ? 1 : 0,
            ':is_new' => isset($_POST['is_new']) ? 1 : 0,
            ':rating' => sanitize_float($_POST['rating'] ?? 0),
        ];
        // Dinamik çok dilli alanlar
        $data = array_merge($data, db_build_lang_data('name', $_POST, 'sanitize_text'));
        $data = array_merge($data, db_build_lang_data('description', $_POST, 'sanitize_textarea', 'desc'));
        $data = array_merge($data, db_build_lang_data('unit', $_POST, 'sanitize_text'));
        
        // Görsel yükleme
        $imagePath = $_POST['current_image'] ?? '';
        if (!empty($_FILES['image']['name'])) {
            $upload = upload_file($_FILES['image'], 'products');
            if ($upload['success']) {
                $imagePath = $upload['path'];
            } else {
                set_flash('error', 'Görsel yüklenemedi: ' . $upload['error']);
            }
        }
        $data[':image'] = $imagePath;
        
        $nameSql = db_build_lang_sql('name');
        $descSql = db_build_lang_sql('description', 'set', 'desc');
        $unitSql = db_build_lang_sql('unit');
        
        if ($id > 0) {
            // Güncelle
            $data[':id'] = $id;
            db_execute("UPDATE products SET category_id=:cat, slug=:slug, {$nameSql}, 
                {$descSql}, price=:price, 
                {$unitSql}, image=:image, 
                featured=:featured, best_seller=:best_seller, is_new=:is_new, rating=:rating,
                updated_at=datetime('now') WHERE id=:id", $data);
            set_flash('success', 'Ürün güncellendi.');
        } else {
            // Yeni ekle
            $nameCols = db_build_lang_sql('name', 'cols');
            $nameParams = db_build_lang_sql('name', 'params');
            $descCols = db_build_lang_sql('description', 'cols');
            $descParams = db_build_lang_sql('description', 'params', 'desc');
            $unitCols = db_build_lang_sql('unit', 'cols');
            $unitParams = db_build_lang_sql('unit', 'params');
            db_insert("INSERT INTO products (category_id, slug, {$nameCols}, {$descCols},
                price, {$unitCols}, image, featured, best_seller, is_new, rating)
                VALUES (:cat, :slug, {$nameParams}, {$descParams},
                :price, {$unitParams}, :image, :featured, :best_seller, :is_new, :rating)", $data);
            set_flash('success', 'Ürün eklendi.');
        }
        
        // sync kaldırıldı — API doğrudan DB'den okur
        header('Location: products.php');
        exit;
    }
    
    if ($postAction === 'delete') {
        $id = sanitize_int($_POST['id']);
        db_execute("UPDATE products SET is_active = 0 WHERE id = :id", [':id' => $id]);
        // sync kaldırıldı — API doğrudan DB'den okur
        set_flash('success', 'Ürün silindi.');
        header('Location: products.php');
        exit;
    }
}

// Kategoriler (form için)
$categories = db_fetch_all("SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order, name_tr");

layout_header($pageTitle, $currentPage);
render_flash();

// ========== FORM ==========
if ($action === 'new' || $action === 'edit'):
    $product = $action === 'edit' ? db_fetch("SELECT * FROM products WHERE id = :id AND is_active = 1", [':id' => $editId]) : null;
    if ($action === 'edit' && !$product) { echo '<div class="alert alert-error">Ürün bulunamadı.</div>'; layout_footer(); exit; }
?>

<div class="card">
    <div class="card-header">
        <h3><?= $product ? 'Ürün Düzenle' : 'Yeni Ürün' ?></h3>
        <a href="products.php" class="btn btn-sm btn-secondary"><span class="material-symbols-outlined icon">arrow_back</span> Geri</a>
    </div>
    <form method="POST" action="products.php" enctype="multipart/form-data" data-loading>
        <div class="card-body">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= $product['id'] ?? 0 ?>">
            <input type="hidden" name="current_image" value="<?= e($product['image'] ?? '') ?>">

            <!-- Çoklu Dil: İsim -->
            <?php render_lang_tabs('name'); ?>
            <?php render_lang_input('name', 'name', 'Ürün Adı', $product ?? []); ?>

            <!-- Çoklu Dil: Açıklama -->
            <?php render_lang_tabs('desc'); ?>
            <?php render_lang_input('desc', 'description', 'Açıklama', $product ?? [], 'textarea'); ?>

            <div class="grid-2">
                <div class="form-group">
                    <label for="category_id">Kategori</label>
                    <select id="category_id" name="category_id" class="form-control" required>
                        <option value="">Seçin...</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= ($product['category_id'] ?? '') == $c['id'] ? 'selected' : '' ?>>
                                <?= e($c['name_tr']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="price">Fiyat (₺)</label>
                    <input type="number" id="price" name="price" class="form-control" step="0.01" min="0" required
                           value="<?= $product['price'] ?? '' ?>">
                </div>
            </div>

            <div class="grid-2">
                <div>
                    <?php render_lang_tabs('unit'); ?>
                    <?php render_lang_input('unit', 'unit', 'Birim', $product ?? []); ?>
                </div>
                <div class="form-group">
                    <label for="rating">Puan</label>
                    <input type="number" id="rating" name="rating" class="form-control" step="0.1" min="0" max="5" value="<?= $product['rating'] ?? '0' ?>">
                </div>
            </div>

            <!-- Görsel -->
            <div class="form-group">
                <label>Ürün Görseli</label>
                <?php if (!empty($product['image'])): ?>
                    <div id="image-preview"><div class="upload-preview"><img src="../<?= e($product['image']) ?>" alt="Ürün görseli"></div></div>
                <?php else: ?>
                    <div id="image-preview"></div>
                <?php endif; ?>
                <div class="upload-area mt-16" data-preview="image-preview">
                    <span class="material-symbols-outlined icon">cloud_upload</span>
                    <p>Görsel yüklemek için tıklayın veya sürükleyin</p>
                    <input type="file" name="image" id="image-input" accept="image/*">
                </div>
            </div>

            <!-- Flags -->
            <div class="flex gap-16" style="flex-wrap: wrap;">
                <label class="flex gap-8" style="align-items: center; cursor: pointer;">
                    <input type="checkbox" name="featured" <?= ($product['featured'] ?? 0) ? 'checked' : '' ?>> Öne Çıkan
                </label>
                <label class="flex gap-8" style="align-items: center; cursor: pointer;">
                    <input type="checkbox" name="best_seller" <?= ($product['best_seller'] ?? 0) ? 'checked' : '' ?>> Çok Satan
                </label>
                <label class="flex gap-8" style="align-items: center; cursor: pointer;">
                    <input type="checkbox" name="is_new" <?= ($product['is_new'] ?? 0) ? 'checked' : '' ?>> Yeni
                </label>
            </div>
        </div>
        <div class="card-footer">
            <a href="products.php" class="btn btn-secondary">İptal</a>
            <button type="submit" class="btn btn-primary"><span class="material-symbols-outlined icon">save</span> Kaydet</button>
        </div>
    </form>
</div>

<?php else:
// ========== LIST ==========
    $products = db_fetch_all("SELECT p.*, c.name_tr as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE p.is_active = 1 ORDER BY p.sort_order, p.id");
?>

<div class="actions-row" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
    <a href="products.php?action=new" class="btn btn-primary"><span class="material-symbols-outlined icon">add</span> Yeni Ürün</a>
    <a href="../api/csv.php?type=products" class="btn btn-secondary btn-sm"><span class="material-symbols-outlined icon">download</span> CSV Dışa Aktar</a>
    <form method="POST" action="../api/csv.php?type=products" enctype="multipart/form-data" style="display:inline-flex;align-items:center;gap:6px;">
        <?= csrf_field() ?>
        <input type="hidden" name="type" value="products">
        <input type="file" name="csv_file" accept=".csv" required id="import-products" style="display:none" onchange="this.form.submit()">
        <label for="import-products" class="btn btn-secondary btn-sm" style="cursor:pointer;margin:0;"><span class="material-symbols-outlined icon">upload</span> CSV İçe Aktar</label>
    </form>
</div>

<div class="card">
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Görsel</th><th>Ürün Adı</th><th>Kategori</th><th>Fiyat</th><th>Durum</th><th>İşlem</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($products)): ?>
                <tr><td colspan="6" class="text-center text-muted" style="padding: 32px;">Henüz ürün eklenmemiş.</td></tr>
            <?php else: ?>
                <?php foreach ($products as $p): ?>
                    <tr>
                        <td>
                            <?php if ($p['image']): ?>
                                <img src="../<?= e($p['image']) ?>" alt="" class="thumb" onerror="this.style.display='none'">
                            <?php else: ?>
                                <div class="thumb-placeholder"><span class="material-symbols-outlined">image</span></div>
                            <?php endif; ?>
                        </td>
                        <td><strong><?= e($p['name_tr']) ?></strong></td>
                        <td><span class="text-muted"><?= e($p['category_name'] ?? '-') ?></span></td>
                        <td><?= number_format($p['price'], 0, ',', '.') ?> ₺</td>
                        <td>
                            <?php if ($p['featured']): ?><span class="status status-approved">Öne Çıkan</span><?php endif; ?>
                            <?php if ($p['best_seller']): ?><span class="status status-new">Çok Satan</span><?php endif; ?>
                        </td>
                        <td>
                            <div class="flex gap-8">
                                <a href="products.php?action=edit&id=<?= $p['id'] ?>" class="btn btn-sm btn-icon" title="Düzenle"><span class="material-symbols-outlined">edit</span></a>
                                <form method="POST" style="display: inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                    <button type="button" onclick="Admin.confirmDelete(this.form, '<?= e($p['name_tr']) ?>')" class="btn btn-sm btn-icon" title="Sil">
                                        <span class="material-symbols-outlined text-danger">delete</span>
                                    </button>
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
