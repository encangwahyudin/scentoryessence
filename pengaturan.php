<?php
require_once 'config/config.php';
requireRole(['admin']);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { requireCsrfToken(); }

require_once 'models/Pengaturan.php';

$database = new Database();
$db = $database->getConnection();

$pengaturan = new Pengaturan($db);

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update') {
    requireCsrfToken();
    $settings = [
        'nama_toko' => sanitizeInput($_POST['nama_toko'] ?? 'Scentory Essence'),
        'deskripsi_toko' => sanitizeInput($_POST['deskripsi_toko'] ?? ''),
        'alamat_toko' => sanitizeInput($_POST['alamat_toko'] ?? ''),
        'telepon_toko' => sanitizeInput($_POST['telepon_toko'] ?? ''),
        'email_toko' => sanitizeInput($_POST['email_toko'] ?? ''),
        'catatan_struk' => sanitizeInput($_POST['catatan_struk'] ?? '')
    ];
    
    if ($pengaturan->updateAll($settings)) {
        logAction('Ubah Pengaturan', 'Pengaturan informasi usaha diperbarui', $db);
        $message = 'Pengaturan berhasil diperbarui!';
        $message_type = 'success';
    } else {
        $message = 'Gagal memperbarui pengaturan!';
        $message_type = 'error';
    }
}

$settings = $pengaturan->getAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan — <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <script src="assets/js/theme.js"></script>
</head>
<body>
    <div class="main-container">
        <?php require_once 'sidebar.php'; ?>

        <main class="main-content">
            <header class="top-nav">
                <div class="top-nav-left">
                    <button class="sidebar-toggle-btn" id="sidebarToggle" aria-label="Toggle Navigation">☰</button>
                    <div class="page-title-box">
                        <h1>Pengaturan Usaha & Aplikasi</h1>
                        <p>Informasi identitas toko parfum, kontak layanan, dan format struk kasir</p>
                    </div>
                </div>
                <div class="user-info">
                    <div class="user-avatar"><?php echo strtoupper(substr($user_name, 0, 1)); ?></div>
                    <div class="user-details">
                        <span class="user-name"><?php echo htmlspecialchars($user_name); ?></span>
                        <span class="user-role"><?php echo ucfirst($role); ?></span>
                    </div>
                </div>
            </header>

            <div class="content">
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo ($message_type === 'success') ? 'success' : 'error'; ?>">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <div class="card" style="max-width: 720px;">
                    <div class="card-top-bar">
                        <h3 class="table-title"><i>⚙️</i> Informasi Usaha & Toko</h3>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="pengaturan.php">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="update">

                            <div class="form-group">
                                <label for="namaToko">Nama Usaha / Toko *</label>
                                <input type="text" id="namaToko" name="nama_toko" required value="<?php echo htmlspecialchars($settings['nama_toko'] ?? APP_NAME); ?>">
                            </div>

                            <div class="form-group">
                                <label for="deskToko">Deskripsi Singkat Usaha</label>
                                <input type="text" id="deskToko" name="deskripsi_toko" value="<?php echo htmlspecialchars($settings['deskripsi_toko'] ?? ''); ?>" placeholder="misal: Luxury Perfumery & Fragrance Studio">
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="telpToko">Nomor Telepon / WhatsApp</label>
                                    <input type="text" id="telpToko" name="telepon_toko" value="<?php echo htmlspecialchars($settings['telepon_toko'] ?? ''); ?>" placeholder="0812-xxxx-xxxx">
                                </div>
                                <div class="form-group">
                                    <label for="emailToko">Email Layanan</label>
                                    <input type="email" id="emailToko" name="email_toko" value="<?php echo htmlspecialchars($settings['email_toko'] ?? ''); ?>" placeholder="contact@scentory.id">
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="alamatToko">Alamat Toko / Studio Operasional</label>
                                <textarea id="alamatToko" name="alamat_toko"><?php echo htmlspecialchars($settings['alamat_toko'] ?? ''); ?></textarea>
                            </div>

                            <div class="form-group">
                                <label for="catatanStruk">Pesan Kaki Struk Kasir (Receipt Footer)</label>
                                <input type="text" id="catatanStruk" name="catatan_struk" value="<?php echo htmlspecialchars($settings['catatan_struk'] ?? ''); ?>" placeholder="misal: Keep your scent memorable.">
                            </div>

                            <div style="margin-top: 24px; padding-top: 18px; border-top: 1px solid var(--border-color); display: flex; justify-content: flex-end;">
                                <button type="submit" class="btn btn-primary">
                                    Simpan Perubahan Pengaturan
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

            </div>
        </main>
    </div>
</body>
</html>
