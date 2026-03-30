<?php
/**
 * Media Library — Medya Kütüphanesi
 */
$pageTitle = 'Medya Kütüphanesi';
$currentPage = 'media';
require_once __DIR__ . '/../includes/layout.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $postAction = $_POST['action'] ?? '';
    
    if ($postAction === 'upload') {
        $subdir = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_POST['subdir'] ?? 'general');
        if (!empty($_FILES['files']['name'][0])) {
            $successCount = 0;
            $errorCount = 0;
            
            foreach ($_FILES['files']['name'] as $i => $name) {
                $file = [
                    'name' => $_FILES['files']['name'][$i],
                    'type' => $_FILES['files']['type'][$i],
                    'tmp_name' => $_FILES['files']['tmp_name'][$i],
                    'error' => $_FILES['files']['error'][$i],
                    'size' => $_FILES['files']['size'][$i],
                ];
                $result = upload_file($file, $subdir);
                if ($result['success']) {
                    $successCount++;
                } else {
                    $errorCount++;
                }
            }
            
            if ($successCount > 0) set_flash('success', "$successCount dosya yüklendi." . ($errorCount > 0 ? " $errorCount dosya başarısız." : ''));
            else set_flash('error', 'Dosya yüklenemedi.');
        }
        header('Location: media.php?dir=' . urlencode($subdir));
        exit;
    }
    
    if ($postAction === 'delete') {
        $path = $_POST['path'] ?? '';
        if (delete_file($path)) {
            set_flash('success', 'Dosya silindi.');
        } else {
            set_flash('error', 'Dosya silinemedi.');
        }
        header('Location: media.php?dir=' . urlencode($_POST['subdir'] ?? ''));
        exit;
    }
}

// Mevcut klasörler
$subdirs = ['general' => 'Genel', 'products' => 'Ürünler', 'categories' => 'Kategoriler', 'references' => 'Referanslar'];
$currentDir = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_GET['dir'] ?? 'general');
if (!array_key_exists($currentDir, $subdirs)) $currentDir = 'general';

$files = list_uploads($currentDir);

layout_header($pageTitle, $currentPage);
render_flash();
?>

<!-- Upload -->
<div class="card mb-20">
    <form method="POST" enctype="multipart/form-data" data-loading>
        <div class="card-body">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload">
            <input type="hidden" name="subdir" value="<?= $currentDir ?>">
            
            <div class="upload-area" data-preview="upload-previews">
                <span class="material-symbols-outlined icon">cloud_upload</span>
                <p>Dosyaları sürükleyin veya tıklayarak seçin (maks. <?= MAX_UPLOAD_SIZE / (1024*1024) ?>MB)</p>
                <input type="file" name="files[]" multiple accept="image/*">
            </div>
            <div id="upload-previews" class="mt-16"></div>
        </div>
        <div class="card-footer">
            <button type="submit" class="btn btn-primary"><span class="material-symbols-outlined icon">upload</span> Yükle</button>
        </div>
    </form>
</div>

<!-- Klasör Tabs -->
<div class="tabs">
    <?php foreach ($subdirs as $key => $label): ?>
        <a href="?dir=<?= $key ?>" class="tab <?= $currentDir === $key ? 'active' : '' ?>"><?= $label ?></a>
    <?php endforeach; ?>
</div>

<!-- File Grid -->
<?php if (empty($files)): ?>
    <div class="card">
        <div class="empty-state">
            <span class="material-symbols-outlined icon">folder_open</span>
            <h4>Bu klasör boş</h4>
            <p>Yukarıdan dosya yükleyerek başlayın.</p>
        </div>
    </div>
<?php else: ?>
    <div class="media-grid">
        <?php foreach ($files as $f): ?>
            <div class="media-item">
                <img src="../<?= e($f['path']) ?>" alt="<?= e($f['name']) ?>" loading="lazy" onerror="this.src='data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%2250%25%22 x=%2250%25%22 text-anchor=%22middle%22 dominant-baseline=%22middle%22 font-size=%2220%22>📄</text></svg>'">
                <div class="media-item-info">
                    <p title="<?= e($f['name']) ?>"><?= e($f['name']) ?></p>
                    <div class="flex" style="justify-content: space-between; align-items: center; margin-top: 4px;">
                        <small class="text-muted"><?= format_file_size($f['size']) ?></small>
                        <form method="POST" style="display:inline;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="path" value="<?= e($f['path']) ?>">
                            <input type="hidden" name="subdir" value="<?= $currentDir ?>">
                            <button type="button" onclick="Admin.confirmDelete(this.form, '<?= e($f['name']) ?>')" 
                                    class="btn btn-sm btn-icon" style="padding: 2px 4px;" title="Sil">
                                <span class="material-symbols-outlined text-danger" style="font-size: 16px;">delete</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="text-muted mt-16 text-center"><?= count($files) ?> dosya</p>
<?php endif; ?>

<?php layout_footer(); ?>
