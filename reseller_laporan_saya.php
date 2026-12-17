<?php
declare(strict_types=1);

require_once 'config/config.php';
$resellerId = requireActiveReseller();

$database = new Database();
$db = $database->getConnection();
$user_name = $_SESSION['nama_lengkap'] ?? 'Reseller Partner';

$startDate = sanitizeInput($_GET['start_date'] ?? date('Y-m-01'));
$endDate = sanitizeInput($_GET['end_date'] ?? date('Y-m-d'));

// 1. Sales Performance
$stmtSales = $db->prepare("
    SELECT 
        COUNT(id) as total_transaksi,
        COALESCE(SUM(total_omset), 0) as total_omset,
        COALESCE(SUM(total_owner_share), 0) as total_owner_share,
        COALESCE(SUM(total_reseller_share), 0) as total_profit
    FROM reseller_sales
    WHERE reseller_id = :rid AND status = 'completed' AND DATE(created_at) BETWEEN :sd AND :ed
");
$stmtSales->execute([':rid' => $resellerId, ':sd' => $startDate, ':ed' => $endDate]);
$salesStat = $stmtSales->fetch(PDO::FETCH_ASSOC);

// 2. Best-Selling Products
$stmtBest = $db->prepare("
    SELECT p.name as product_name, p.size_ml,
           SUM(si.qty) as total_qty_sold,
           SUM(si.subtotal_omset) as total_omset,
           SUM(si.subtotal_reseller_share) as total_profit
    FROM reseller_sale_items si
    JOIN reseller_sales s ON si.sale_id = s.id
    JOIN products p ON si.product_id = p.id
    WHERE s.reseller_id = :rid AND s.status = 'completed' AND DATE(s.created_at) BETWEEN :sd AND :ed
    GROUP BY p.id, p.name, p.size_ml
    ORDER BY total_qty_sold DESC
");
$stmtBest->execute([':rid' => $resellerId, ':sd' => $startDate, ':ed' => $endDate]);
$bestSelling = $stmtBest->fetchAll(PDO::FETCH_ASSOC);

// 3. Current Consignment Stock
$stmtStock = $db->prepare("
    SELECT p.name as product_name, p.size_ml, COALESCE(rp.harga_jual, 0) as harga_jual, COALESCE(rp.harga_dasar, 0) as harga_dasar,
           COALESCE(rs.stock_consignment, 0) as stock_consignment,
           COALESCE(rs.stock_allocated, 0) as stock_allocated,
           COALESCE(rs.stock_sold, 0) as stock_sold
    FROM reseller_stocks rs
    JOIN products p ON rs.product_id = p.id
    LEFT JOIN reseller_products rp ON (rs.reseller_id = rp.reseller_id AND rs.product_id = rp.product_id)
    WHERE rs.reseller_id = :rid
    ORDER BY p.name ASC
");
$stmtStock->execute([':rid' => $resellerId]);
$stockRows = $stmtStock->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Kinerja Saya — <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/dynamic.php">
    <script src="assets/js/theme.js"></script>
</head>
<body>
    <div class="main-container">
        <?php require_once 'sidebar.php'; ?>

        <main class="main-content">
            <header class="top-nav">
                <div class="top-nav-left">
                    <div id="dashboard-theme-control" aria-label="Pengaturan tema"></div>
                    <button class="sidebar-toggle-btn" id="sidebarToggle" aria-label="Toggle Navigation">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                    </button>
                    <div class="page-title-box">
                        <h1>Laporan Kinerja & Pendapatan</h1>
                        <p>Rekap penjualan konsinyasi, produk terlaris, dan posisi stok etalase Anda</p>
                    </div>
                </div>
                <div class="user-info">
                    <div class="user-avatar"><?php echo strtoupper(substr($user_name, 0, 1)); ?></div>
                    <div class="user-details">
                        <span class="user-name"><?php echo e($user_name); ?></span>
                        <span class="user-role">Reseller</span>
                    </div>
                </div>
            </header>

            <div class="content">
                <div class="card">
                    <div class="card-body" style="padding: 16px 20px;">
                        <form method="GET" style="display: flex; gap: 12px; align-items: flex-end; flex-wrap: wrap;">
                            <div class="form-group" style="flex: 1; min-width: 180px; margin-bottom: 0;">
                                <label>Dari Tanggal</label>
                                <input type="date" name="start_date" value="<?php echo e($startDate); ?>">
                            </div>
                            <div class="form-group" style="flex: 1; min-width: 180px; margin-bottom: 0;">
                                <label>Sampai Tanggal</label>
                                <input type="date" name="end_date" value="<?php echo e($endDate); ?>">
                            </div>
                            <div style="display: flex; gap: 8px;">
                                <button type="submit" class="btn btn-primary">Tampilkan</button>
                                <button type="button" class="btn btn-secondary" data-action="print">🖨️ Cetak</button>
                            </div>
                        </form>
                    </div>
                </div>

                <section class="kpi-grid" style="grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));">
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-materials">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Total Omset Penjualan</span>
                            <span class="kpi-value kpi-value-currency"><?php echo formatCurrency((float)$salesStat['total_omset']); ?></span>
                            <span class="kpi-status safe"><?php echo (int)$salesStat['total_transaksi']; ?> transaksi berhasil</span>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-products">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Kewajiban Setoran Owner</span>
                            <span class="kpi-value kpi-value-currency" style="color: var(--warning);"><?php echo formatCurrency((float)$salesStat['total_owner_share']); ?></span>
                            <span class="kpi-status warning">Nilai dasar produk terjual</span>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-sales">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Keuntungan Bersih Saya</span>
                            <span class="kpi-value kpi-value-currency" style="color: var(--success);">+<?php echo formatCurrency((float)$salesStat['total_profit']); ?></span>
                            <span class="kpi-status safe">Hak keuntungan reseller</span>
                        </div>
                    </div>
                </section>

                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Produk Paling Banyak Terjual</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Nama Produk</th>
                                    <th>Ukuran</th>
                                    <th style="text-align: right;">Jumlah Terjual</th>
                                    <th style="text-align: right;">Total Omset</th>
                                    <th style="text-align: right;">Keuntungan Anda</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($bestSelling)): ?>
                                    <tr><td colspan="5" class="empty-state">Belum ada data penjualan pada periode ini.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($bestSelling as $bs): ?>
                                        <tr>
                                            <td style="font-weight: 700;"><?php echo e($bs['product_name']); ?></td>
                                            <td><?php echo formatQty($bs['size_ml']); ?> ml</td>
                                            <td style="text-align: right; font-weight: 700;"><?php echo number_format((int)$bs['total_qty_sold']); ?> botol</td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$bs['total_omset']); ?></td>
                                            <td style="text-align: right; color: var(--success); font-weight: 700;">+<?php echo formatCurrency((float)$bs['total_profit']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Posisi Stok Konsinyasi Saat Ini</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Nama Produk</th>
                                    <th>Ukuran</th>
                                    <th style="text-align: right;">Harga Jual</th>
                                    <th style="text-align: right;">Stok Siap Jual</th>
                                    <th style="text-align: right;">Dalam Pengiriman</th>
                                    <th style="text-align: right;">Total Terjual</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($stockRows)): ?>
                                    <tr><td colspan="6" class="empty-state">Belum ada stok produk terdaftar.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($stockRows as $sr): ?>
                                        <tr>
                                            <td style="font-weight: 700;"><?php echo e($sr['product_name']); ?></td>
                                            <td><?php echo formatQty($sr['size_ml']); ?> ml</td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$sr['harga_jual']); ?></td>
                                            <td style="text-align: right;">
                                                <span class="stock-status-pill <?php echo (int)$sr['stock_consignment'] > 0 ? 'safe' : 'critical'; ?>">
                                                    <span class="stock-dot"></span>
                                                    <?php echo number_format((int)$sr['stock_consignment']); ?> pcs
                                                </span>
                                            </td>
                                            <td style="text-align: right;"><?php echo number_format((int)$sr['stock_allocated']); ?> pcs</td>
                                            <td style="text-align: right;"><?php echo number_format((int)$sr['stock_sold']); ?> pcs</td>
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
