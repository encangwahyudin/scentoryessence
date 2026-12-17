<?php
require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');

$search = trim($_GET['search'] ?? '');
$sql = "SELECT * FROM audit_logs WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (action LIKE :s OR detail LIKE :s OR user_email LIKE :s)";
    $params[':s'] = '%' . $search . '%';
}
$sql .= " ORDER BY created_at DESC LIMIT 200";

$stmtLogs = $db->prepare($sql);
$stmtLogs->execute($params);
$logs = $stmtLogs->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Aktivitas — <?php echo APP_NAME; ?></title>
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
                        <h1>Log Aktivitas Sistem</h1>
                        <p>Catatan riwayat audit operasional, perubahan resep, batching, dan transaksi</p>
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
                <div class="card" style="margin-bottom: 24px;">
                    <div class="card-body" style="padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
                        <form method="GET" action="log.php" style="display: flex; gap: 12px; align-items: center; flex: 1; min-width: 280px;">
                            <div class="search-wrapper">
                                <span class="search-icon">🔍</span>
                                <input type="search" name="search" placeholder="Cari aksi, detail, atau pengguna…" value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <?php if (!empty($search)): ?>
                                <a href="log.php" class="btn btn-secondary btn-sm">Reset</a>
                            <?php endif; ?>
                        </form>
                        <span style="font-size: 12px; color: var(--text-muted);">Menampilkan maksimal 200 aktivitas terakhir</span>
                    </div>
                </div>

                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Riwayat Audit Operasional (<?php echo count($logs); ?>)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Aksi</th>
                                    <th>Detail Operasional</th>
                                    <th>Pengguna / Email</th>
                                    <th style="text-align: right;">Waktu</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($logs)): ?>
                                <tr>
                                    <td colspan="4" style="text-align: center; color: var(--text-muted); padding: 40px;">
                                        Belum ada riwayat aktivitas yang tercatat.
                                    </td>
                                </tr>
                                <?php else: ?>
                                <?php foreach ($logs as $l): ?>
                                <tr>
                                    <td>
                                        <span class="badge badge-info" style="font-size: 11px; padding: 3px 8px;">
                                            <?php echo htmlspecialchars($l['action']); ?>
                                        </span>
                                    </td>
                                    <td style="color: var(--text-primary); font-size: 13px;">
                                        <?php echo htmlspecialchars($l['detail']); ?>
                                    </td>
                                    <td style="color: var(--text-secondary); font-size: 12px;">
                                        <?php echo htmlspecialchars($l['user_email'] ?: 'System'); ?>
                                    </td>
                                    <td style="text-align: right; font-size: 12px; color: var(--text-muted); white-space: nowrap;">
                                        <?php echo date('d M Y, H:i:s', strtotime($l['created_at'])); ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </main>
    </div>
</body>
</html>
