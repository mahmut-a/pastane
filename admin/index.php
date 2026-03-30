<?php
/**
 * Admin Login Page — OWASP Hardened
 * Token ile şifre sıfırlama (sadece admin panelinden oluşturulan token)
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

// ── Logout işlemi (POST ile CSRF korumalı — ORT-2) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'logout') {
    if (csrf_verify($_POST['csrf_token'] ?? '')) {
        auth_logout();
        header('Location: index.php?msg=logged_out');
        exit;
    }
}

// GET ile eski logout bağlantılarını ele al (geriye uyumluluk)
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    auth_logout();
    header('Location: index.php?msg=logged_out');
    exit;
}

// Zaten giriş yapmışsa dashboard'a yönlendir
if (auth_check()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$success = '';
$showTokenForm = isset($_GET['mode']) && $_GET['mode'] === 'token';

// ── POST işlemleri ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.';
    } else {
        $formAction = $_POST['form_action'] ?? 'login';
        
        // Normal Login
        if ($formAction === 'login') {
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';
            
            if (empty($username) || empty($password)) {
                $error = 'Kullanıcı adı ve şifre zorunludur.';
            } else {
                $result = auth_login($username, $password);
                if ($result['success']) {
                    // Beni hatırla
                    if (!empty($_POST['remember_me'])) {
                        auth_set_remember($result['user']['id']);
                    }
                    header('Location: dashboard.php');
                    exit;
                } else {
                    $error = $result['error'];
                }
            }
        }
        
        // Kurtarma Anahtarı ile şifre sıfırla
        if ($formAction === 'recovery_reset') {
            // Rate limiting
            if (!check_rate_limit('recovery_key', 5)) {
                $error = 'Çok fazla deneme. Lütfen bir dakika bekleyin.';
                $showTokenForm = true;
            } else {
                $verifyCode = trim($_POST['verification_code'] ?? '');
                $recoveryKey = trim($_POST['recovery_key'] ?? '');
                $newPass = $_POST['new_password'] ?? '';
                $confirmPass = $_POST['confirm_password'] ?? '';
                
                if (empty($verifyCode) || empty($recoveryKey) || empty($newPass)) {
                    $error = 'Tüm alanları doldurun.';
                    $showTokenForm = true;
                } else {
                    $result = auth_use_recovery_key($verifyCode, $recoveryKey, $newPass, $confirmPass);
                    if ($result['success']) {
                        $success = $result['message'];
                        $showTokenForm = false;
                    } else {
                        $error = $result['error'];
                        $showTokenForm = true;
                    }
                }
            }
        }
    }
}

// URL mesajları — sadece GET isteklerinde göster (POST hata mesajlarıyla çakışmayı önle)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (isset($_GET['msg'])) {
        switch ($_GET['msg']) {
            case 'logged_out': $success = 'Başarıyla çıkış yaptınız.'; break;
            case 'password_changed': $success = 'Şifreniz başarıyla değiştirildi. Lütfen yeni şifrenizle giriş yapın.'; break;
        }
    }
    if (isset($_GET['error'])) {
        switch ($_GET['error']) {
            case 'session_expired': $error = 'Oturumunuz sona erdi. Lütfen tekrar giriş yapın.'; break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Giriş | <?= SITE_NAME ?></title>
    <link rel="icon" type="image/x-icon" href="../img/logo.ico">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@400,0..1&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/admin.css">
    <meta name="robots" content="noindex, nofollow">
    <!-- PWA -->
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#ec6d13">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="ÖDP Admin">
    <link rel="apple-touch-icon" href="../img/logo.svg">
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-card">
            <div class="login-logo">
                <img src="../img/logo.svg" alt="<?= SITE_NAME ?>" onerror="this.style.display='none'">
                <h1>Yönetim Paneli</h1>
                <p><?= SITE_NAME ?></p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <span class="material-symbols-outlined icon">error</span>
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success">
                    <span class="material-symbols-outlined icon">check_circle</span>
                    <?= htmlspecialchars($success) ?>
                </div>
            <?php endif; ?>

            <?php if ($showTokenForm): ?>
                <!-- ═══ KURTARMA ANAHTARI İLE ŞİFRE SIFIRLAMA ═══ -->
                <form method="POST" action="index.php" data-loading>
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="recovery_reset">
                    
                    <p style="color: var(--text-secondary); font-size: 0.82rem; margin-bottom: 16px; line-height: 1.5;">
                        Admin panelinden oluşturduğunuz kurtarma anahtarını ve doğrulama kodunu girerek yeni şifrenizi belirleyin.
                    </p>
                    
                    <div class="form-group">
                        <label for="verification_code">Doğrulama Kodu</label>
                        <input type="text" id="verification_code" name="verification_code" class="form-control" 
                               placeholder="Doğrulama kodunu girin" required autocomplete="off">
                    </div>
                    
                    <div class="form-group">
                        <label for="recovery_key">Kurtarma Anahtarı</label>
                        <input type="text" id="recovery_key" name="recovery_key" class="form-control" 
                               placeholder="XXXX-XXXX-XXXX-XXXX-XXXX-XXXX" required autocomplete="off"
                               style="letter-spacing: 1px; font-family: monospace;">
                    </div>
                    
                    <div class="form-group">
                        <label for="new_password">Yeni Şifre</label>
                        <input type="password" id="new_password" name="new_password" class="form-control" 
                               placeholder="En az 8 karakter, büyük harf + rakam" required minlength="8">
                        <span class="form-hint">En az 8 karakter, 1 büyük harf, 1 küçük harf, 1 rakam</span>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">Şifreyi Onayla</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" 
                               placeholder="Şifreyi tekrar girin" required minlength="8">
                    </div>
                    
                    <button type="submit" class="btn btn-primary btn-lg btn-block">
                        <span class="material-symbols-outlined icon">lock_reset</span>
                        Şifreyi Sıfırla
                    </button>
                </form>
                
                <p style="text-align: center; margin-top: 16px;">
                    <a href="index.php" style="color: var(--primary); text-decoration: none; font-size: 0.85rem;">
                        ← Giriş sayfasına dön
                    </a>
                </p>
                
            <?php else: ?>
                <!-- ═══ NORMAL LOGIN FORMU ═══ -->
                <form method="POST" action="index.php" data-loading>
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="login">
                    
                    <div class="form-group">
                        <label for="username">Kullanıcı Adı</label>
                        <input type="text" id="username" name="username" class="form-control" 
                               placeholder="admin" required autofocus
                               value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label for="password">Şifre</label>
                        <input type="password" id="password" name="password" class="form-control" 
                               placeholder="••••••••" required>
                    </div>

                    <div class="remember-me">
                        <input type="checkbox" id="remember_me" name="remember_me" value="1">
                        <label for="remember_me">Beni hatırla (30 gün)</label>
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg btn-block">
                        <span class="material-symbols-outlined icon">login</span>
                        Giriş Yap
                    </button>
                </form>
                
                <p style="text-align: center; margin-top: 16px;">
                    <a href="index.php?mode=token" style="color: var(--text-muted); text-decoration: none; font-size: 0.8rem;">
                        <span class="material-symbols-outlined" style="font-size: 14px; vertical-align: -2px;">key</span>
                        Kurtarma anahtarım var
                    </a>
                </p>
            <?php endif; ?>
        </div>
        
        <p style="text-align: center; margin-top: 20px; font-size: 0.75rem; color: var(--text-muted);">
            Admin Panel v<?= ADMIN_VERSION ?> | Varto Yazılım
        </p>
    </div>

    <script src="assets/js/admin.js"></script>
    <script>
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('sw.js', { scope: '/admin/' })
            .then(reg => console.log('Admin SW registered'))
            .catch(err => console.log('Admin SW failed:', err));
    }
    </script>
</body>
</html>
