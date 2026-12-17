<?php
require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');

// Date filter (default 30 days)
$startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
$endDate = $_GET['end_date'] ?? date('Y-m-d');

// 1. Total Penjualan
$stmtSales = $db->prepare("SELECT 
    COUNT(*) as total_orders,
    COALESCE(SUM(total_harga), 0) as total_omzet
    FROM sales_orders 
    WHERE DATE(created_at) BETWEEN :s AND :e AND status <> 'cancelled'");
$stmtSales->execute([':s' => $startDate, ':e' => $endDate]);
$salesSummary = $stmtSales->fetch(PDO::FETCH_ASSOC);

// 2. Total Pembelian Bahan Baku
$stmtPurchases = $db->prepare("SELECT 
    COUNT(*) as total_purchases,
    COALESCE(SUM(total_harga), 0) as total_expense
    FROM purchases 
    WHERE DATE(created_at) BETWEEN :s AND :e");
$stmtPurchases->execute([':s' => $startDate, ':e' => $endDate]);
$purchaseSummary = $stmtPurchases->fetch(PDO::FETCH_ASSOC);

$omzet = (float)($salesSummary['total_omzet'] ?? 0);
$expense = (float)($purchaseSummary['total_expense'] ?? 0);
$profit = $omzet - $expense;

// 3. Penjualan per Channel
$stmtChannels = $db->prepare("SELECT channel, COUNT(*) as count, SUM(total_harga) as total 
    FROM sales_orders 
    WHERE DATE(created_at) BETWEEN :s AND :e AND status <> 'cancelled' 
    GROUP BY channel ORDER BY total DESC");
$stmtChannels->execute([':s' => $startDate, ':e' => $endDate]);
$channelStats = $stmtChannels->fetchAll(PDO::FETCH_ASSOC);

// 4. Produk Terlaris
$stmtTopProducts = $db->prepare("SELECT p.name, SUM(si.qty) as total_qty, SUM(si.subtotal) as total_revenue 
    FROM sales_items si 
    JOIN products p ON si.product_id = p.id 
    JOIN sales_orders o ON si.order_id = o.id 
    WHERE DATE(o.created_at) BETWEEN :s AND :e AND o.status <> 'cancelled' 
    GROUP BY p.id ORDER BY total_qty DESC LIMIT 10");
$stmtTopProducts->execute([':s' => $startDate, ':e' => $endDate]);
$topProducts = $stmtTopProducts->fetchAll(PDO::FETCH_ASSOC);

// 5. Pembelian Bahan per Kategori
$stmtMatCats = $db->prepare("SELECT m.category, SUM(p.total_harga) as total_cost, COUNT(p.id) as tx_count 
    FROM purchases p 
    JOIN materials m ON p.material_id = m.id 
    WHERE DATE(p.created_at) BETWEEN :s AND :e 
    GROUP BY m.category ORDER BY total_cost DESC");
$stmtMatCats->execute([':s' => $startDate, ':e' => $endDate]);
$matCategoryStats = $stmtMatCats->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Operasional — <?php echo APP_NAME; ?></title>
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
                        <h1>Laporan Operasional</h1>
                        <p>Performa omzet penjualan parfum, biaya restock bahan, dan analisis channel</p>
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
                <!-- Filter Rentang Waktu -->
                <div class="card" style="margin-bottom: 24px;">
                    <div class="card-body" style="padding: 16px 20px;">
                        <form method="GET" action="laporan.php" style="display: flex; gap: 14px; align-items: center; flex-wrap: wrap;">
                            <span style="font-size: 13px; font-weight: 600; color: var(--text-secondary);">Periode:</span>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <input type="date" name="start_date" value="<?php echo htmlspecialchars($startDate); ?>" style="width: auto;">
                                <span style="color: var(--text-muted);">s/d</span>
                                <input type="date" name="end_date" value="<?php echo htmlspecialchars($endDate); ?>" style="width: auto;">
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">Terapkan Filter</button>
                            <a href="laporan.php" class="btn btn-secondary btn-sm">30 Hari Terakhir</a>
                            <button type="button" class="btn btn-secondary btn-sm" onclick="window.print()" style="margin-left: auto;">🖨️ Cetak Laporan</button>
                        </form>
                    </div>
                </div>

                <!-- Highlight KPI Cards -->
                <div class="dashboard-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); margin-bottom: 28px;">
                    <div class="dashboard-card">
                        <div class="card-header">
                            <span class="card-title">Total Pendapatan (Omzet)</span>
                            <div class="card-icon">💰</div>
                        </div>
                        <div class="card-value" style="color: var(--primary-accent);"><?php echo formatCurrency($omzet); ?></div>
                        <div class="card-subtitle"><?php echo $salesSummary['total_orders'] ?? 0; ?> pesanan berhasil</div>
                    </div>

                    <div class="dashboard-card">
                        <div class="card-header">
                            <span class="card-title">Belanja Bahan Baku</span>
                            <div class="card-icon">📦</div>
                        </div>
                        <div class="card-value" style="color: #f87171;"><?php echo formatCurrency($expense); ?></div>
                        <div class="card-subtitle"><?php echo $purchaseSummary['total_purchases'] ?? 0; ?> kali restock material</div>
                    </div>

                    <div class="dashboard-card">
                        <div class="card-header">
                            <span class="card-title">Estimasi Margin Bersih</span>
                            <div class="card-icon">📈</div>
                        </div>
                        <div class="card-value" style="color: <?php echo ($profit >= 0) ? '#4ade80' : '#f87171'; ?>;">
                            <?php echo formatCurrency($profit); ?>
                        </div>
                        <div class="card-subtitle">Omzet dikurangi pengeluaran bahan</div>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 24px;">
                    <!-- Produk Terlaris -->
                    <div class="card">
                        <div class="card-top-bar">
                            <h3 class="table-title"><i>🏆</i> Produk Parfum Terlaris</h3>
                        </div>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Nama Produk</th>
                                        <th style="text-align: right;">Terjual</th>
                                        <th style="text-align: right;">Total Nilai</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($topProducts)): ?>
                                    <tr>
                                        <td colspan="3" style="text-align: center; color: var(--text-muted); padding: 30px;">
                                            Belum ada transaksi penjualan pada rentang waktu ini.
                                        </td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach ($topProducts as $idx => $tp): ?>
                                    <tr>
                                        <td>
                                            <span style="font-weight: 700; color: var(--text-primary);">
                                                #<?php echo ($idx + 1); ?> <?php echo htmlspecialchars($tp['name']); ?>
                                            </span>
                                        </td>
                                        <td style="text-align: right; font-weight: 700; color: #4ade80;">
                                            <?php echo $tp['total_qty']; ?> botol
                                        </td>
                                        <td style="text-align: right; color: var(--primary-accent); font-weight: 600;">
                                            <?php echo formatCurrency($tp['total_revenue']); ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Penjualan per Saluran (Channel) -->
                    <div class="card">
                        <div class="card-top-bar">
                            <h3 class="table-title"><i>📊</i> Kontribusi Saluran Penjualan</h3>
                        </div>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Saluran (Channel)</th>
                                        <th style="text-align: right;">Order</th>
                                        <th style="text-align: right;">Total Omzet</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($channelStats)): ?>
                                    <tr>
                                        <td colspan="3" style="text-align: center; color: var(--text-muted); padding: 30px;">
                                            Belum ada data penjualan per saluran.
                                        </td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach ($channelStats as $cs): ?>
                                    <tr>
                                        <td>
                                            <span class="badge badge-info" style="font-size: 11px;"><?php echo htmlspecialchars($cs['channel']); ?></span>
                                        </td>
                                        <td style="text-align: right; font-weight: 600;">
                                            <?php echo $cs['count']; ?> order
                                        </td>
                                        <td style="text-align: right; color: var(--primary-accent); font-weight: 700;">
                                            <?php echo formatCurrency($cs['total']); ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Pembelian per Kategori Material -->
                    <div class="card" style="grid-column: 1 / -1;">
                        <div class="card-top-bar">
                            <h3 class="table-title"><i>🧪</i> Alokasi Pembelian Bahan Mentah & Kemasan</h3>
                        </div>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Kategori Material</th>
                                        <th style="text-align: right;">Frekuensi Masuk</th>
                                        <th style="text-align: right;">Total Biaya Belanja</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($matCategoryStats)): ?>
                                    <tr>
                                        <td colspan="3" style="text-align: center; color: var(--text-muted); padding: 30px;">
                                            Belum ada data pembelian bahan pada rentang waktu ini.
                                        </td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach ($matCategoryStats as $mcs): ?>
                                    <tr>
                                        <td style="font-weight: 600; color: var(--text-primary);">
                                            <?php echo htmlspecialchars($mcs['category']); ?>
                                        </td>
                                        <td style="text-align: right; font-weight: 600;">
                                            <?php echo $mcs['tx_count']; ?> kali
                                        </td>
                                        <td style="text-align: right; color: var(--primary-accent); font-weight: 700;">
                                            <?php echo formatCurrency($mcs['total_cost']); ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </main>
    </div>
</body>
</html>
