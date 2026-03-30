<?php
/**
 * Admin — Kullanıcı Yönetimi
 * Kullanıcı listeleme, oluşturma, kullanıcı adı güncelleme, silme
 */

$pageTitle = 'Kullanıcı Yönetimi';
$currentPage = 'users';
include __DIR__ . '/../includes/layout.php';

if ((auth_user()['role'] ?? '') !== 'admin') {
    set_flash('error', 'Bu sayfa iÃ§in admin yetkisi gerekir.');
    header('Location: ../dashboard.php');
    exit;
}

// POST İşlemleri
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        set_flash('error', 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.');
        header('Location: users.php');
        exit;
    }
    $postAction = $_POST['action'] ?? '';
    
    // Yeni kullanıcı oluştur
    if ($postAction === 'create_user') {
        $newUsername = sanitize_text($_POST['username'] ?? '');
        $newPassword = $_POST['password'] ?? '';
        $newRole = sanitize_text($_POST['role'] ?? 'editor');
        
        // Validasyon
        if (empty($newUsername) || mb_strlen($newUsername) < 3 || mb_strlen($newUsername) > 50) {
            set_flash('error', 'Kullanıcı adı 3-50 karakter olmalıdır.');
            header('Location: users.php');
            exit;
        }
        
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $newUsername)) {
            set_flash('error', 'Kullanıcı adı sadece harf, rakam ve alt çizgi içerebilir.');
            header('Location: users.php');
            exit;
        }
        
        // Şifre güçlülük kontrolü
        $passErrors = validate_password_strength($newPassword);
        if (!empty($passErrors)) {
            set_flash('error', implode(' ', $passErrors));
            header('Location: users.php');
            exit;
        }
        
        // Kullanıcı adı benzersizliği
        $exists = db_scalar("SELECT COUNT(*) FROM users WHERE username = :u", [':u' => $newUsername]);
        if ($exists) {
            set_flash('error', 'Bu kullanıcı adı zaten kullanılıyor.');
            header('Location: users.php');
            exit;
        }
        
        // Rol kontrolü
        $allowedRoles = ['admin', 'editor'];
        if (!in_array($newRole, $allowedRoles)) {
            $newRole = 'editor';
        }
        
        // Editor ise izinleri kaydet
        $permissions = null; // Admin: null = tüm erişim
        if ($newRole === 'editor') {
            $selectedPerms = $_POST['permissions'] ?? [];
            if (is_array($selectedPerms) && !empty($selectedPerms)) {
                $permissions = json_encode(array_values($selectedPerms));
            } else {
                $permissions = '[]'; // Hiçbir izin seçilmediyse boş array
            }
        }
        
        // Oluştur
        $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
        db_execute(
            "INSERT INTO users (username, password_hash, role, must_change_password, permissions) VALUES (:u, :p, :r, 1, :perms)",
            [':u' => $newUsername, ':p' => $hashedPassword, ':r' => $newRole, ':perms' => $permissions]
        );
        
        log_security_event('user_created', 'info', auth_user()['id'], "User '$newUsername' created with role '$newRole'");
        set_flash('success', "Kullanıcı <strong>$newUsername</strong> oluşturuldu. İlk girişte şifre değiştirmesi gerekecek.");
        header('Location: users.php');
        exit;
    }
    
    // Kullanıcı izinlerini güncelle
    if ($postAction === 'update_permissions') {
        $userId = sanitize_int($_POST['user_id'] ?? 0);
        $targetUser = db_fetch("SELECT username, role FROM users WHERE id = :id", [':id' => $userId]);
        
        if (!$targetUser) {
            set_flash('error', 'Kullanıcı bulunamadı.');
            header('Location: users.php');
            exit;
        }
        
        // Admin kullanıcıların izinleri değiştirilemez
        if ($targetUser['role'] === 'admin') {
            set_flash('error', 'Admin kullanıcıların izinleri değiştirilemez.');
            header('Location: users.php');
            exit;
        }
        
        $selectedPerms = $_POST['permissions'] ?? [];
        if (is_array($selectedPerms) && !empty($selectedPerms)) {
            $permissions = json_encode(array_values($selectedPerms));
        } else {
            $permissions = '[]';
        }
        
        db_execute("UPDATE users SET permissions = :p WHERE id = :id",
            [':p' => $permissions, ':id' => $userId]);
        
        log_security_event('permissions_changed', 'info', auth_user()['id'], 
            "Permissions updated for '{$targetUser['username']}': $permissions");
        set_flash('success', "<strong>{$targetUser['username']}</strong> kullanıcısının erişim izinleri güncellendi.");
        header('Location: users.php');
        exit;
    }
    
    // Kullanıcı adı güncelle
    if ($postAction === 'update_username') {
        $userId = sanitize_int($_POST['user_id'] ?? 0);
        $newUsername = sanitize_text($_POST['new_username'] ?? '');
        
        if (empty($newUsername) || mb_strlen($newUsername) < 3 || mb_strlen($newUsername) > 50) {
            set_flash('error', 'Kullanıcı adı 3-50 karakter olmalıdır.');
            header('Location: users.php');
            exit;
        }
        
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $newUsername)) {
            set_flash('error', 'Kullanıcı adı sadece harf, rakam ve alt çizgi içerebilir.');
            header('Location: users.php');
            exit;
        }
        
        // Benzersizlik
        $exists = db_scalar("SELECT COUNT(*) FROM users WHERE username = :u AND id != :id", [':u' => $newUsername, ':id' => $userId]);
        if ($exists) {
            set_flash('error', 'Bu kullanıcı adı zaten kullanılıyor.');
            header('Location: users.php');
            exit;
        }
        
        $oldUser = db_fetch("SELECT username FROM users WHERE id = :id", [':id' => $userId]);
        if (!$oldUser) {
            set_flash('error', 'Kullanıcı bulunamadı.');
            header('Location: users.php');
            exit;
        }
        
        db_execute("UPDATE users SET username = :u WHERE id = :id",
            [':u' => $newUsername, ':id' => $userId]);
        
        // Kendi adını değiştiriyorsa session'ı güncelle
        if ((int)$userId === (int)auth_user()['id']) {
            $_SESSION['username'] = $newUsername;
        }
        
        log_security_event('username_changed', 'info', auth_user()['id'], "Username changed: '{$oldUser['username']}' → '$newUsername'");
        set_flash('success', "Kullanıcı adı <strong>{$oldUser['username']}</strong> → <strong>$newUsername</strong> olarak güncellendi.");
        header('Location: users.php');
        exit;
    }
    
    // Kullanıcı sil
    if ($postAction === 'delete_user') {
        $userId = sanitize_int($_POST['user_id'] ?? 0);
        
        // Kendini silemez
        if ((int)$userId === (int)auth_user()['id']) {
            set_flash('error', 'Kendi hesabınızı silemezsiniz.');
            header('Location: users.php');
            exit;
        }
        
        $targetUser = db_fetch("SELECT username FROM users WHERE id = :id", [':id' => $userId]);
        if (!$targetUser) {
            set_flash('error', 'Kullanıcı bulunamadı.');
            header('Location: users.php');
            exit;
        }
        
        db_execute("DELETE FROM users WHERE id = :id", [':id' => $userId]);
        log_security_event('user_deleted', 'info', auth_user()['id'], "User '{$targetUser['username']}' deleted");
        set_flash('success', "Kullanıcı <strong>{$targetUser['username']}</strong> silindi.");
        header('Location: users.php');
        exit;
    }
    
    // Şifre sıfırla
    if ($postAction === 'reset_password') {
        $userId = sanitize_int($_POST['user_id'] ?? 0);
        $newPassword = $_POST['new_password'] ?? '';
        
        $passErrors = validate_password_strength($newPassword);
        if (!empty($passErrors)) {
            set_flash('error', implode(' ', $passErrors));
            header('Location: users.php');
            exit;
        }
        
        $targetUser = db_fetch("SELECT username FROM users WHERE id = :id", [':id' => $userId]);
        if (!$targetUser) {
            set_flash('error', 'Kullanıcı bulunamadı.');
            header('Location: users.php');
            exit;
        }
        
        $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
        
        // Explicit transaction — shared hosting WAL uyumluluğu
        $db = get_db();
        try {
            $db->beginTransaction();
            $stmt = $db->prepare("UPDATE users SET password_hash = :p, must_change_password = 1 WHERE id = :id");
            $stmt->execute([':p' => $hashedPassword, ':id' => $userId]);
            $db->commit();
            $db->exec("PRAGMA wal_checkpoint(FULL)");
        } catch (\Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            set_flash('error', 'Veritabanı hatası: ' . $e->getMessage());
            header('Location: users.php');
            exit;
        }
        
        log_security_event('password_reset_by_admin', 'info', auth_user()['id'], "Password reset for user '{$targetUser['username']}'");
        set_flash('success', "Kullanıcı <strong>{$targetUser['username']}</strong> şifresi sıfırlandı. İlk girişte değiştirmesi gerekecek.");
        header('Location: users.php');
        exit;
    }
}

// Kullanıcı listesi
$users = db_fetch_all("SELECT * FROM users ORDER BY id ASC");
$currentUserId = auth_user()['id'];

layout_header($pageTitle, $currentPage);
render_flash();
?>

<div class="grid-2">
    <!-- SOL: Kullanıcı Listesi -->
    <div class="card">
        <div class="card-header">
            <h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">group</span> Kullanıcılar (<?= count($users) ?>)</h3>
        </div>
        <div class="card-body" style="padding: 0;">
            <div class="table-container">
                <table>
                    <thead>
                        <tr><th>ID</th><th>Kullanıcı Adı</th><th>Rol</th><th>Son Giriş</th><th>İşlem</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td><strong>#<?= $u['id'] ?></strong></td>
                            <td>
                                <?= e($u['username']) ?>
                                <?php if ($u['id'] == $currentUserId): ?>
                                    <span class="badge badge-primary" style="font-size: 0.6rem; margin-left: 4px;">Sen</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $u['role'] === 'admin' ? 'badge-primary' : 'badge-secondary' ?>" style="font-size: 0.65rem;">
                                    <?= $u['role'] === 'admin' ? '👑 Admin' : '📝 Editor' ?>
                                </span>
                            </td>
                            <td class="text-muted" style="font-size: 0.8rem;">
                                <?= $u['last_login'] ? date('d.m.Y H:i', strtotime($u['last_login'])) : '—' ?>
                            </td>
                            <td>
                                <div style="display: flex; gap: 4px;">
                                    <button type="button" onclick="Admin.openModal('edit-<?= $u['id'] ?>')" class="btn btn-sm btn-secondary" title="Düzenle">
                                        <span class="material-symbols-outlined" style="font-size: 16px;">edit</span>
                                    </button>
                                    <button type="button" onclick="Admin.openModal('reset-<?= $u['id'] ?>')" class="btn btn-sm btn-secondary" title="Şifre Sıfırla">
                                        <span class="material-symbols-outlined" style="font-size: 16px;">lock_reset</span>
                                    </button>
                                    <?php if ($u['id'] != $currentUserId): ?>
                                    <form method="POST" onsubmit="return confirm('Bu kullanıcıyı silmek istediğinizden emin misiniz?')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_user">
                                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" title="Sil">
                                            <span class="material-symbols-outlined" style="font-size: 16px;">delete</span>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    <?php if ($u['role'] === 'editor'): ?>
                                    <button type="button" onclick="Admin.openModal('perms-<?= $u['id'] ?>')" class="btn btn-sm btn-secondary" title="İzinler">
                                        <span class="material-symbols-outlined" style="font-size: 16px;">admin_panel_settings</span>
                                    </button>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Kullanıcı Adı Düzenleme Modal -->
                                <div id="edit-<?= $u['id'] ?>" class="modal-overlay hidden" onclick="if(event.target===this)Admin.closeModal('edit-<?= $u['id'] ?>')">
                                    <div class="modal">
                                        <div class="modal-header">
                                            <h3>Kullanıcı Adı Düzenle</h3>
                                            <button class="modal-close" onclick="Admin.closeModal('edit-<?= $u['id'] ?>')">×</button>
                                        </div>
                                        <form method="POST">
                                            <div class="modal-body">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="update_username">
                                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                <div class="form-group">
                                                    <label>Mevcut</label>
                                                    <input type="text" class="form-control" value="<?= e($u['username']) ?>" disabled>
                                                </div>
                                                <div class="form-group">
                                                    <label>Yeni Kullanıcı Adı</label>
                                                    <input type="text" name="new_username" class="form-control" value="<?= e($u['username']) ?>" required minlength="3" maxlength="50" pattern="[a-zA-Z0-9_]+">
                                                    <small class="text-muted">Sadece harf, rakam ve alt çizgi.</small>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="submit" class="btn btn-primary">Güncelle</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                                
                                <!-- Şifre Sıfırlama Modal -->
                                <div id="reset-<?= $u['id'] ?>" class="modal-overlay hidden" onclick="if(event.target===this)Admin.closeModal('reset-<?= $u['id'] ?>')">
                                    <div class="modal">
                                        <div class="modal-header">
                                            <h3>Şifre Sıfırla: <?= e($u['username']) ?></h3>
                                            <button class="modal-close" onclick="Admin.closeModal('reset-<?= $u['id'] ?>')">×</button>
                                        </div>
                                        <form method="POST" action="users.php">
                                            <div class="modal-body">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="reset_password">
                                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                <div class="form-group">
                                                    <label>Yeni Şifre</label>
                                                    <input type="password" name="new_password" class="form-control" required minlength="8"
                                                           placeholder="Güçlü bir şifre girin">
                                                </div>
                                                <div style="background: var(--surface-hover); border-radius: 8px; padding: 10px; font-size: 0.78rem; color: var(--text-secondary); line-height: 1.6;">
                                                    <strong style="color: var(--text-primary);">&#x1F512; Şifre Gereksinimleri:</strong><br>
                                                    • En az <strong>8 karakter</strong><br>
                                                    • En az <strong>1 büyük harf</strong> (A-Z)<br>
                                                    • En az <strong>1 küçük harf</strong> (a-z)<br>
                                                    • En az <strong>1 rakam</strong> (0-9)
                                                </div>
                                                <div style="margin-top: 8px; font-size: 0.75rem; color: var(--warning); display:flex; align-items:center; gap:4px;">
                                                    <span class="material-symbols-outlined" style="font-size:14px;">info</span>
                                                    Kullanıcı ilk girişinde bu şifreyi değiştirmek zorunda kalacak.
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="submit" class="btn btn-primary">Şifreyi Sıfırla</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>

                                <?php if ($u['role'] === 'editor'): ?>
                                <!-- İzin Yönetimi Modal -->
                                <?php
                                $userPerms = $u['permissions'] ?? null;
                                $userPermsArr = ($userPerms !== null && $userPerms !== '') ? (json_decode($userPerms, true) ?: []) : null;
                                $allPages = get_all_admin_pages();
                                ?>
                                <div id="perms-<?= $u['id'] ?>" class="modal-overlay hidden" onclick="if(event.target===this)Admin.closeModal('perms-<?= $u['id'] ?>')">
                                    <div class="modal">
                                        <div class="modal-header">
                                            <h3><span class="material-symbols-outlined" style="vertical-align:-3px;margin-right:4px;font-size:18px;">admin_panel_settings</span> Erişim İzinleri: <?= e($u['username']) ?></h3>
                                            <button class="modal-close" onclick="Admin.closeModal('perms-<?= $u['id'] ?>')">×</button>
                                        </div>
                                        <form method="POST" action="users.php">
                                            <div class="modal-body">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="update_permissions">
                                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                                <p style="font-size:0.8rem;color:var(--text-secondary);margin-bottom:12px;">Bu kullanıcının erişebileceği sayfaları seçin:</p>
                                                <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;">
                                                    <?php foreach ($allPages as $pageKey => $pageInfo):
                                                        if (in_array($pageKey, ['dashboard', 'settings'])) continue; // Her zaman erişim
                                                        $checked = ($userPermsArr === null) || in_array($pageKey, $userPermsArr ?? []);
                                                    ?>
                                                    <label style="display:flex;align-items:center;gap:6px;padding:6px 8px;border-radius:6px;cursor:pointer;font-size:0.82rem;background:var(--surface-hover);">
                                                        <input type="checkbox" name="permissions[]" value="<?= $pageKey ?>" <?= $checked ? 'checked' : '' ?>>
                                                        <span class="material-symbols-outlined" style="font-size:16px;color:var(--text-muted);"><?= $pageInfo['icon'] ?></span>
                                                        <?= $pageInfo['label'] ?>
                                                    </label>
                                                    <?php endforeach; ?>
                                                </div>
                                                <div style="margin-top:10px;font-size:0.72rem;color:var(--text-muted);">
                                                    <span class="material-symbols-outlined" style="font-size:12px;vertical-align:-2px;">info</span>
                                                    Dashboard ve Ayarlar sayfaları otomatik olarak herkes için erişilebilir.
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="submit" class="btn btn-primary">Kaydet</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- SAĞ: Yeni Kullanıcı Oluştur -->
    <div>
        <div class="card">
            <div class="card-header">
                <h3><span class="material-symbols-outlined icon" style="vertical-align: -4px; margin-right: 4px;">person_add</span> Yeni Kullanıcı</h3>
            </div>
            <form method="POST" action="users.php" data-loading>
                <div class="card-body">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_user">
                    
                    <div class="form-group">
                        <label for="username">Kullanıcı Adı</label>
                        <input type="text" id="username" name="username" class="form-control" required minlength="3" maxlength="50" pattern="[a-zA-Z0-9_]+" placeholder="ornek_kullanici">
                        <small class="text-muted">3-50 karakter. Sadece harf, rakam ve alt çizgi.</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="password">Şifre</label>
                        <input type="password" id="password" name="password" class="form-control" required minlength="8" placeholder="Güçlü bir şifre girin">
                        <div style="background: var(--surface-hover); border-radius: 6px; padding: 8px; font-size: 0.75rem; color: var(--text-secondary); line-height: 1.5; margin-top: 4px;">
                            <strong>Gereksinimler:</strong> En az 8 karakter, 1 büyük harf, 1 küçük harf, 1 rakam
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="role">Rol</label>
                        <select id="role" name="role" class="form-control" onchange="togglePermissions(this.value)">
                            <option value="admin">👑 Admin — Tam yetki</option>
                            <option value="editor" selected>📝 Editor — Seçili sayfalara erişim</option>
                        </select>
                    </div>
                    
                    <!-- İzin seçimi (sadece Editor rolünde görünür) -->
                    <div id="permissions-panel" style="margin-bottom: 12px;">
                        <label style="font-weight: 600; font-size: 0.82rem; margin-bottom: 8px; display: block;">
                            <span class="material-symbols-outlined" style="vertical-align: -4px; font-size: 16px; margin-right: 2px;">admin_panel_settings</span>
                            Erişim İzinleri
                        </label>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 4px;">
                            <?php $allPagesForCreate = get_all_admin_pages(); ?>
                            <?php foreach ($allPagesForCreate as $pk => $pi):
                                if (in_array($pk, ['dashboard', 'settings'])) continue;
                            ?>
                            <label style="display:flex;align-items:center;gap:5px;padding:5px 7px;border-radius:6px;cursor:pointer;font-size:0.78rem;background:var(--surface-hover);">
                                <input type="checkbox" name="permissions[]" value="<?= $pk ?>" checked>
                                <span class="material-symbols-outlined" style="font-size:14px;color:var(--text-muted);"><?= $pi['icon'] ?></span>
                                <?= $pi['label'] ?>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <small class="text-muted" style="display:block;margin-top:4px;font-size:0.7rem;">Dashboard ve Ayarlar otomatik erişilebilir.</small>
                    </div>
                    
                    <div style="background: rgba(236, 109, 19, 0.1); border: 1px solid rgba(236, 109, 19, 0.25); border-radius: 8px; padding: 12px; font-size: 0.8rem; color: var(--text-secondary);">
                        <span class="material-symbols-outlined" style="vertical-align: -4px; font-size: 16px; color: var(--color-primary); margin-right: 4px;">info</span>
                        Oluşturulan kullanıcı ilk girişinde şifresini değiştirmek zorundadır.
                    </div>
                </div>
                <div class="card-footer">
                    <button type="submit" class="btn btn-primary">
                        <span class="material-symbols-outlined icon">person_add</span> Kullanıcı Oluştur
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function togglePermissions(role) {
    const panel = document.getElementById('permissions-panel');
    if (panel) {
        panel.style.display = role === 'editor' ? 'block' : 'none';
    }
}
// İlk yüklemede kontrol et
document.addEventListener('DOMContentLoaded', () => {
    const roleEl = document.getElementById('role');
    if (roleEl) togglePermissions(roleEl.value);
});
</script>

<?php layout_footer(); ?>
