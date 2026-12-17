<?php
require_once 'config/config.php';

// Jika sudah login, langsung ke dashboard
if (isLoggedIn()) {
    $target = (($_SESSION['user_role'] ?? '') === 'reseller') ? 'reseller_dashboard.php' : 'dashboard.php';
    header('Location: ' . $target);
    exit();
}

$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    $username = sanitizeInput($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!empty($username) && !empty($password)) {
        $database = new Database();
        $db = $database->getConnection();
        
        $user = new User($db);
        
        if ($user->login($username, $password)) {
            $resellerProfile = null;
            if ($user->role === 'reseller') {
                $resellerModel = new Reseller($db);
                $resellerProfile = $resellerModel->findByUserId((int)$user->id);
                if (!$resellerProfile || $resellerProfile['status'] !== 'active') {
                    $error_message = 'Akun reseller belum aktif. Hubungi Admin/Owner.';
                }
            } elseif ($user->role !== 'admin') {
                $error_message = 'Role akun tidak diizinkan. Hubungi Admin/Owner.';
            }

            if ($error_message === '') {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user->id;
                $_SESSION['username'] = $user->username;
                $_SESSION['nama_lengkap'] = $user->nama_lengkap;
                $_SESSION['user_role'] = $user->role;
                $_SESSION['email'] = $user->email;
                if ($resellerProfile) {
                    $_SESSION['reseller_id'] = (int)$resellerProfile['id'];
                }

                logAction('Login', "User {$user->username} berhasil masuk", $db);
                header('Location: ' . ($user->role === 'reseller' ? 'reseller_dashboard.php' : 'dashboard.php'));
                exit();
            }
        } else {
            $error_message = 'Username atau kata sandi tidak sesuai!';
        }
    } else {
        $error_message = 'Silakan isi username dan kata sandi!';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <script src="assets/js/theme.js"></script>
</head>
<body class="login-split-page">
    <div class="login-split-container">
        
        <!-- SISI KIRI: LOGO GEDE & BRAND CHARACTER -->
        <aside class="login-split-left">
            <div class="login-left-content">
                <div class="login-brand-hero">
                    <img src="assets/scentory2.png" alt="<?php echo APP_NAME; ?>" class="login-hero-logo">
                </div>
                <div class="login-brand-info">
                    <span class="login-hero-badge">Atelier & Perfumery Operations</span>
                    <h1 class="login-hero-title"><?php echo APP_NAME; ?></h1>
                    <p class="login-hero-desc">Sistem terpusat formulasi resep racikan, produksi cairan bulk maserasi, pengemasan botol produk jadi, dan manajemen penjualan.</p>
                </div>
                <div class="login-hero-footer">
                    <span class="hero-dot-indicator"></span>
                    <span>Sistem Operasional Manufaktur Presisi</span>
                </div>
            </div>
        </aside>

        <!-- SISI KANAN: FORM LOGIN -->
        <main class="login-split-right">
            <div class="login-form-box">
                <div class="login-form-header">
                    <span class="login-form-kicker">Portal Admin/Owner & Reseller</span>
                    <h2 class="login-form-title">Selamat Datang</h2>
                    <p class="login-form-desc">Masukkan akun Admin/Owner atau Reseller untuk melanjutkan.</p>
                </div>

                <?php if ($error_message): ?>
                    <div class="alert alert-error login-compact-alert">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                        <span><?php echo htmlspecialchars($error_message); ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="login.php" class="login-form">
                    <?php echo csrfField(); ?>
                    <div class="form-group">
                        <label for="username">Username</label>
                        <div class="input-with-icon">
                            <svg class="input-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            <input type="text" id="username" name="username" required autofocus 
                                   value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>"
                                   placeholder="Masukkan username Anda">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="password">Kata Sandi</label>
                        <div class="input-with-icon">
                            <svg class="input-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            <input type="password" id="password" name="password" required placeholder="Masukkan kata sandi">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-full login-btn-main">
                        <span>Masuk ke Dashboard</span>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
                    </button>
                </form>

                <div class="login-form-footer">
                    <div class="login-security-indicator">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        <span>Sesi Aman Terenkripsi · Scentory Operations</span>
                    </div>
                    <div>
                        <a href="index.php" class="login-nav-link">← Kembali ke Halaman Utama</a>
                    </div>
                </div>
            </div>
        </main>

    </div>
</body>
</html>
