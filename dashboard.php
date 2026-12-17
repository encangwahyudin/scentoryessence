<?php
require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');

// --- Data Queries ---

// 1. Material Stats
$stmtMat = $db->query("SELECT
    COUNT(*) as total_mats,
    SUM(CASE WHEN stock <= min_stock THEN 1 ELSE 0 END) as critical_count,
    SUM(CASE WHEN stock > min_stock AND stock <= (min_stock * 1.5) THEN 1 ELSE 0 END) as low_count
    FROM materials");
$matStats = $stmtMat->fetch(PDO::FETCH_ASSOC);

// 2. Bulk Liquid Stats
$stmtBulk = $db->query("SELECT
    COALESCE(SUM(volume_ml), 0) as total_bulk_ml,
    COUNT(*) as total_bulk_formulas
    FROM bulk_liquids");
$bulkStats = $stmtBulk->fetch(PDO::FETCH_ASSOC);

// 3. Product Stats
$stmtProd = $db->query("SELECT
    COALESCE(SUM(stock), 0) as total_product_stock,
    COUNT(*) as total_variants,
    SUM(CASE WHEN stock <= min_stock THEN 1 ELSE 0 END) as prod_critical
    FROM products");
$prodStats = $stmtProd->fetch(PDO::FETCH_ASSOC);

// 4. Sales This Month
$stmtSales = $db->query("SELECT
    COUNT(*) as total_orders,
    COALESCE(SUM(total_harga), 0) as total_omzet
    FROM sales_orders
    WHERE MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE()) AND status <> 'cancelled'");
$salesStats = $stmtSales->fetch(PDO::FETCH_ASSOC);

// 5. Stock Attention Items
$attentionItems = [];
$stmtAttMat = $db->query("SELECT id, name, category, unit, stock, min_stock FROM materials WHERE stock <= (min_stock * 1.5) ORDER BY (stock / GREATEST(min_stock, 1)) ASC LIMIT 5");
while ($row = $stmtAttMat->fetch(PDO::FETCH_ASSOC)) {
    $stock = (float)$row['stock'];
    $min = (float)$row['min_stock'];
    $attentionItems[] = [
        'name' => $row['name'],
        'sub' => $row['category'] . ' · Min ' . formatQty($min) . ' ' . $row['unit'],
        'stock_text' => formatQty($stock) . ' ' . $row['unit'],
        'level' => ($stock <= $min) ? 'critical' : 'low',
        'link' => 'material.php?search=' . urlencode($row['name'])
    ];
}
$stmtAttProd = $db->query("SELECT id, name, size_ml, stock, min_stock FROM products WHERE stock <= (min_stock * 1.5) ORDER BY (stock / GREATEST(min_stock, 1)) ASC LIMIT 5");
while ($row = $stmtAttProd->fetch(PDO::FETCH_ASSOC)) {
    $stock = (int)$row['stock'];
    $min = (int)$row['min_stock'];
    $attentionItems[] = [
        'name' => $row['name'],
        'sub' => 'Parfum ' . $row['size_ml'] . 'ml · Min ' . $min . ' pcs',
        'stock_text' => $stock . ' pcs',
        'level' => ($stock <= $min) ? 'critical' : 'low',
        'link' => 'produk.php?search=' . urlencode($row['name'])
    ];
}

// 6. Recent Activity Logs
$recentLogs = [];
$stmtLogs = $db->query("SELECT action, detail, user_email, created_at FROM audit_logs ORDER BY created_at DESC LIMIT 7");
if ($stmtLogs) {
    $recentLogs = $stmtLogs->fetchAll(PDO::FETCH_ASSOC);
}

// 7. Recent Productions
$recentProductions = [];
$stmtProd2 = $db->query("SELECT bp.volume_ml, bp.created_at, f.name as formula_name, u.nama_lengkap as user_name
    FROM bulk_productions bp
    LEFT JOIN formulas f ON bp.formula_id = f.id
    LEFT JOIN users u ON bp.user_id = u.id
    ORDER BY bp.created_at DESC LIMIT 5");
if ($stmtProd2) {
    $recentProductions = $stmtProd2->fetchAll(PDO::FETCH_ASSOC);
}

// Greeting based on time
$hour = (int)date('G');
if ($hour < 12) $greeting = 'Selamat Pagi';
elseif ($hour < 15) $greeting = 'Selamat Siang';
elseif ($hour < 18) $greeting = 'Selamat Sore';
else $greeting = 'Selamat Malam';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <script src="assets/js/theme.js"></script>
</head>
<body>
    <div class="main-container">
        <?php require_once 'sidebar.php'; ?>

        <main class="main-content">
            <header class="top-nav">
                <div class="top-nav-left">
                    <div id="dashboard-theme-control" aria-label="Pengaturan tema dashboard"></div>
                    <button class="sidebar-toggle-btn" id="sidebarToggle" aria-label="Toggle Navigation">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                    </button>
                    <div class="page-title-box">
                        <h1>Dashboard</h1>
                        <p>Ringkasan operasional manufaktur dan penjualan parfum</p>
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

                <!-- Hero Welcome -->
                <section class="hero-welcome">
                    <div class="hero-text">
                        <div class="hero-atelier-pill">
                            <span class="hero-status-pulse"></span>
                            <span>Fragrance Atelier & Operations · Precision Batching</span>
                        </div>
                        <span class="hero-greeting"><?php echo $greeting; ?>,</span>
                        <h2 class="hero-name"><?php echo htmlspecialchars($user_name); ?></h2>
                        <p class="hero-desc">Pusat kendali formulasi racikan, maserasi cairan bulk, pengemasan botol produk jadi, dan monitoring penjualan omnichannel Scentory Essence.</p>
                    </div>
                    <div class="hero-actions">
                        <?php if ($role === 'admin'): ?>
                        <a href="produksi.php?tab=bulk" class="hero-action-btn">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6l3 7H6L9 3z"/><path d="M6 10v8a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-8"/></svg>
                            Batch Bulk
                        </a>
                        <a href="produksi.php?tab=repack" class="hero-action-btn">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2C8 2 8 5 8 5v3h8V5s0-3-4-3z"/><rect x="6" y="8" width="12" height="14" rx="2"/></svg>
                            Repack Botol
                        </a>
                        <?php endif; ?>
                        <?php if ($role === 'admin'): ?>
                        <a href="penjualan.php" class="hero-action-btn hero-action-primary">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            Order Baru
                        </a>
                        <?php endif; ?>
                        <a href="stok.php" class="hero-action-btn">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M9 14l2 2 4-4"/></svg>
                            Cek Stok
                        </a>
                    </div>
                </section>

                <!-- KPI Stat Cards -->
                <section class="kpi-grid">
                    <!-- Card 1: Materials -->
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-materials">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2v7.527a2 2 0 0 1-.211.896L4.72 20.55a1 1 0 0 0 .9 1.45h12.76a1 1 0 0 0 .9-1.45l-5.069-10.127A2 2 0 0 1 14 9.527V2"/><path d="M8.5 2h7"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Bahan Baku</span>
                            <span class="kpi-value"><?php echo $matStats['total_mats'] ?? 0; ?> <small>item</small></span>
                            <span class="kpi-status <?php echo (($matStats['critical_count'] ?? 0) > 0) ? 'danger' : ((($matStats['low_count'] ?? 0) > 0) ? 'warning' : 'safe'); ?>">
                                <?php if (($matStats['critical_count'] ?? 0) > 0): ?>
                                    <?php echo $matStats['critical_count']; ?> stok kritis
                                <?php elseif (($matStats['low_count'] ?? 0) > 0): ?>
                                    <?php echo $matStats['low_count']; ?> menipis
                                <?php else: ?>
                                    Semua aman
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>

                    <!-- Card 2: Bulk Liquid -->
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-bulk">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6l3 7H6L9 3z"/><path d="M6 10v8a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-8"/><line x1="12" y1="14" x2="12" y2="18"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Cairan Bulk</span>
                            <span class="kpi-value"><?php echo formatQty($bulkStats['total_bulk_ml'] ?? 0); ?> <small>ml</small></span>
                            <span class="kpi-status safe"><?php echo $bulkStats['total_bulk_formulas'] ?? 0; ?> formula aktif</span>
                        </div>
                    </div>

                    <!-- Card 3: Finished Products -->
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-products">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2C8 2 8 5 8 5v3h8V5s0-3-4-3z"/><rect x="6" y="8" width="12" height="14" rx="2"/><line x1="12" y1="12" x2="12" y2="16"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Produk Jadi</span>
                            <span class="kpi-value"><?php echo number_format($prodStats['total_product_stock'] ?? 0); ?> <small>botol</small></span>
                            <span class="kpi-status safe"><?php echo $prodStats['total_variants'] ?? 0; ?> varian</span>
                        </div>
                    </div>

                    <!-- Card 4: Monthly Sales -->
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-sales">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Omzet Bulan Ini</span>
                            <span class="kpi-value kpi-value-currency"><?php echo formatCurrency($salesStats['total_omzet'] ?? 0); ?></span>
                            <span class="kpi-status safe"><?php echo $salesStats['total_orders'] ?? 0; ?> transaksi</span>
                        </div>
                    </div>
                </section>

                <!-- Bottom Grid: Attention + Activity -->
                <section class="dash-bottom-grid">

                    <!-- Stock Attention Table -->
                    <div class="card">
                        <div class="card-top-bar">
                            <div class="table-title">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                                Perhatian Stok
                            </div>
                            <a href="stok.php" class="btn btn-secondary btn-sm">Lihat Semua</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Item</th>
                                        <th>Kategori</th>
                                        <th style="text-align:right">Stok</th>
                                        <th>Level</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($attentionItems)): ?>
                                    <tr><td colspan="4" class="empty-state">Semua persediaan aman, tidak ada item kritis.</td></tr>
                                    <?php else: ?>
                                    <?php foreach ($attentionItems as $item): ?>
                                    <tr>
                                        <td><a href="<?php echo e($item['link']); ?>" class="table-link"><?php echo htmlspecialchars($item['name']); ?></a></td>
                                        <td class="text-muted"><?php echo htmlspecialchars($item['sub']); ?></td>
                                        <td style="text-align:right; font-weight:700"><?php echo htmlspecialchars($item['stock_text']); ?></td>
                                        <td><span class="stock-status-pill <?php echo $item['level']; ?>"><span class="stock-dot"></span><?php echo ($item['level'] === 'critical') ? 'Kritis' : 'Rendah'; ?></span></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Activity Feed -->
                    <div class="card">
                        <div class="card-top-bar">
                            <div class="table-title">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                Aktivitas Terbaru
                            </div>
                            <?php if ($role === 'admin'): ?>
                            <a href="log.php" class="btn btn-secondary btn-sm">Buka Log</a>
                            <?php endif; ?>
                        </div>
                        <div class="activity-feed">
                            <?php if (empty($recentLogs)): ?>
                            <p class="empty-state">Belum ada riwayat aktivitas tercatat.</p>
                            <?php else: ?>
                            <?php foreach ($recentLogs as $log): ?>
                            <div class="activity-item">
                                <div class="activity-dot"></div>
                                <div class="activity-body">
                                    <div class="activity-action"><?php echo htmlspecialchars($log['action']); ?></div>
                                    <div class="activity-detail"><?php echo htmlspecialchars($log['detail']); ?></div>
                                    <div class="activity-meta"><?php echo htmlspecialchars($log['user_email'] ?? 'System'); ?> · <?php echo date('d M Y, H:i', strtotime($log['created_at'])); ?></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                </section>

                <!-- Recent Bulk Batch Productions -->
                <section class="card" style="margin-top: 24px;">
                    <div class="card-top-bar">
                        <div class="table-title">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6l3 7H6L9 3z"/><path d="M6 10v8a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-8"/><line x1="12" y1="14" x2="12" y2="18"/></svg>
                            Batch Produksi Bulk Terbaru
                        </div>
                        <?php if ($role === 'admin'): ?>
                        <a href="produksi.php?tab=bulk" class="btn btn-secondary btn-sm">Buka Modul Produksi</a>
                        <?php endif; ?>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Formula Racikan</th>
                                    <th style="text-align:right">Volume Batch</th>
                                    <th>Operator Lab</th>
                                    <th style="text-align:right">Waktu Batching</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recentProductions)): ?>
                                <tr><td colspan="4" class="empty-state">Belum ada riwayat batch produksi cairan bulk yang tercatat.</td></tr>
                                <?php else: ?>
                                <?php foreach ($recentProductions as $prod): ?>
                                <tr>
                                    <td>
                                        <span class="table-link" style="font-weight:600; color:var(--text-primary);"><?php echo htmlspecialchars($prod['formula_name'] ?? 'Formula Khusus'); ?></span>
                                    </td>
                                    <td style="text-align:right; font-weight:700; color:var(--primary-accent);">
                                        +<?php echo formatQty($prod['volume_ml']); ?> ml
                                    </td>
                                    <td>
                                        <span class="text-muted"><?php echo htmlspecialchars($prod['user_name'] ?? 'Staf Lab'); ?></span>
                                    </td>
                                    <td style="text-align:right;" class="text-muted">
                                        <?php echo date('d M Y, H:i', strtotime($prod['created_at'])); ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </main>
    </div>
</body>
</html>
