<?php
require_once 'config/config.php';
http_response_code(403);

$backUrl = 'login.php';
$backLabel = 'Ke Halaman Login';
if (isLoggedIn()) {
    if (($_SESSION['user_role'] ?? '') === 'reseller') {
        $backUrl = 'reseller_dashboard.php';
        $backLabel = 'Kembali ke Workspace Reseller';
    } else {
        $backUrl = 'dashboard.php';
        $backLabel = 'Kembali ke Dashboard';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akses Ditolak — <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <script src="assets/js/theme.js"></script>
</head>
<body class="login-split-page">
    <div style="min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px;">
        <div class="card" style="max-width: 440px; width: 100%; margin: 0;">
            <div class="card-body" style="padding: 32px; text-align: center;">
                <div style="width: 56px; height: 56px; margin: 0 auto 16px; border-radius: 50%; background: var(--danger-bg); border: 1px solid var(--danger-border); color: var(--danger); display: flex; align-items: center; justify-content: center;">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
                </div>
                <h1 style="font-size: 22px; font-weight: 700; margin-bottom: 8px; color: var(--text-primary);">Akses Ditolak</h1>
                <p style="font-size: 13px; color: var(--text-secondary); margin-bottom: 20px;">Anda tidak memiliki hak akses untuk membuka halaman ini.</p>

                <div class="alert alert-error" style="text-align: left; margin-bottom: 24px;">
                    <span><strong>Error 403:</strong> Otorisasi role Anda tidak diizinkan mengakses resource ini.</span>
                </div>

                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <a href="<?php echo e($backUrl); ?>" class="btn btn-primary btn-full"><?php echo e($backLabel); ?></a>
                    <?php if (isLoggedIn()): ?>
                        <a href="logout.php" class="btn btn-secondary btn-full">Keluar / Logout</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
