<?php
declare(strict_types=1);

require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$resellerModel = new Reseller($db);

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'Admin');

$startDate = sanitizeInput($_GET['start_date'] ?? date('Y-m-01'));
$endDate = sanitizeInput($_GET['end_date'] ?? date('Y-m-d'));
$filterResellerId = isset($_GET['reseller_id']) && $_GET['reseller_id'] !== '' ? (int)$_GET['reseller_id'] : null;

$allResellers = $resellerModel->getAll('', '');

// 1. Sales Report per Reseller
$sqlSales = "
    SELECT r.id as reseller_id, r.kode_reseller, r.nama_reseller,
           COUNT(s.id) as total_transaksi,
           COALESCE(SUM(s.total_omset), 0) as total_omset,
           COALESCE(SUM(s.total_owner_share), 0) as total_owner_share,
           COALESCE(SUM(s.total_reseller_share), 0) as total_reseller_profit
    FROM resellers r
    LEFT JOIN reseller_sales s ON (r.id = s.reseller_id AND s.status = 'completed' AND DATE(s.created_at) BETWEEN :sd AND :ed)
    WHERE 1=1
";
$params = [':sd' => $startDate, ':ed' => $endDate];
if ($filterResellerId !== null) {
    $sqlSales .= " AND r.id = :rid";
    $params[':rid'] = $filterResellerId;
}
$sqlSales .= " GROUP BY r.id ORDER BY total_omset DESC";
$stmtSales = $db->prepare($sqlSales);
$stmtSales->execute($params);
$salesReport = $stmtSales->fetchAll(PDO::FETCH_ASSOC);

// 2. Consignment Stock Report
$sqlStock = "
    SELECT r.id as reseller_id, r.kode_reseller, r.nama_reseller, p.name as product_name, p.size_ml,
           COALESCE(rs.stock_consignment, 0) as stock_consignment,
           COALESCE(rs.stock_allocated, 0) as stock_allocated,
           COALESCE(rs.stock_sold, 0) as stock_sold,
           COALESCE(rp.harga_dasar, 0) as harga_dasar,
           (COALESCE(rs.stock_consignment, 0) * COALESCE(rp.harga_dasar, 0)) as consignment_asset_value
    FROM reseller_stocks rs
    JOIN resellers r ON rs.reseller_id = r.id
    JOIN products p ON rs.product_id = p.id
    LEFT JOIN reseller_products rp ON (rs.reseller_id = rp.reseller_id AND rs.product_id = rp.product_id)
    WHERE (rs.stock_consignment > 0 OR rs.stock_allocated > 0 OR rs.stock_sold > 0)
";
$paramsStock = [];
if ($filterResellerId !== null) {
    $sqlStock .= " AND r.id = :rid";
    $paramsStock[':rid'] = $filterResellerId;
}
$sqlStock .= " ORDER BY r.nama_reseller ASC, p.name ASC";
$stmtStock = $db->prepare($sqlStock);
$stmtStock->execute($paramsStock);
$stockReport = $stmtStock->fetchAll(PDO::FETCH_ASSOC);

// 3. Receivable & Payment Settlement Report (exclude CANCELLED invoices)
$sqlFin = "
    SELECT r.id as reseller_id, r.kode_reseller, r.nama_reseller,
           COALESCE(inv.total_tagihan, 0) as total_tagihan,
           COALESCE(inv.total_bayar, 0) as total_bayar,
           (COALESCE(inv.total_tagihan, 0) - COALESCE(inv.total_bayar, 0)) as sisa_piutang
    FROM resellers r
    LEFT JOIN (
        SELECT reseller_id,
               SUM(CASE WHEN status != 'CANCELLED' THEN amount ELSE 0 END) as total_tagihan,
               SUM(CASE WHEN status != 'CANCELLED' THEN paid_amount ELSE 0 END) as total_bayar
        FROM reseller_invoices
        GROUP BY reseller_id
    ) inv ON r.id = inv.reseller_id
    WHERE 1=1
";
$paramsFin = [];
if ($filterResellerId !== null) {
    $sqlFin .= " AND r.id = :rid";
    $paramsFin[':rid'] = $filterResellerId;
}
$sqlFin .= " ORDER BY sisa_piutang DESC";
$stmtFin = $db->prepare($sqlFin);
$stmtFin->execute($paramsFin);
$finReport = $stmtFin->fetchAll(PDO::FETCH_ASSOC);

// Overall Totals
$grandOmset = array_sum(array_column($salesReport, 'total_omset'));
$grandOwnerShare = array_sum(array_column($salesReport, 'total_owner_share'));
$grandResellerProfit = array_sum(array_column($salesReport, 'total_reseller_profit'));
$grandAssetValue = array_sum(array_column($stockReport, 'consignment_asset_value'));
$grandPiutang = array_sum(array_column($finReport, 'sisa_piutang'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Kemitraan Reseller — <?php echo APP_NAME; ?></title>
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
                        <h1>Laporan Konsolidasi Kemitraan</h1>
                        <p>Rekapitulasi omzet penjualan reseller, stok konsinyasi fisik, dan piutang mitra</p>
                    </div>
                </div>
                <div class="user-info">
                    <div class="user-avatar"><?php echo strtoupper(substr($user_name, 0, 1)); ?></div>
                    <div class="user-details">
                        <span class="user-name"><?php echo e($user_name); ?></span>
                        <span class="user-role"><?php echo ucfirst($role); ?></span>
                    </div>
                </div>
            </header>

            <div class="content">
                <!-- Filter Bar -->
                <div class="card">
                    <div class="card-body" style="padding: 16px 20px;">
                        <form method="GET" action="reseller_laporan.php" class="report-filter-grid">
                            <div class="form-group">
                                <label>Dari Tanggal</label>
                                <input type="date" name="start_date" value="<?php echo e($startDate); ?>">
                            </div>
                            <div class="form-group">
                                <label>Sampai Tanggal</label>
                                <input type="date" name="end_date" value="<?php echo e($endDate); ?>">
                            </div>
                            <div class="form-group">
                                <label>Mitra Reseller</label>
                                <select name="reseller_id">
                                    <option value="">Semua Reseller</option>
                                    <?php foreach ($allResellers as $r): ?>
                                        <option value="<?php echo (int)$r['id']; ?>" <?php echo $filterResellerId === (int)$r['id'] ? 'selected' : ''; ?>>
                                            <?php echo e($r['nama_reseller']); ?> (<?php echo e($r['kode_reseller']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="report-filter-submit" style="gap: 8px;">
                                <button type="submit" class="btn btn-primary">Terapkan Filter</button>
                                <button type="button" class="btn btn-secondary" data-action="print">🖨️ Cetak</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- KPI Consolidated -->
                <section class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-sales">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Total Omset Reseller</span>
                            <span class="kpi-value kpi-value-currency"><?php echo formatCurrency($grandOmset); ?></span>
                            <span class="kpi-status safe"><?php echo date('d/m/Y', strtotime($startDate)); ?> – <?php echo date('d/m/Y', strtotime($endDate)); ?></span>
                        </div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-products">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Bagian Setoran Owner</span>
                            <span class="kpi-value kpi-value-currency" style="color: var(--primary-accent);"><?php echo formatCurrency($grandOwnerShare); ?></span>
                            <span class="kpi-status safe">Kewajiban setoran harga dasar</span>
                        </div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-materials">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Profit Mitra Reseller</span>
                            <span class="kpi-value kpi-value-currency" style="color: var(--success);">+<?php echo formatCurrency($grandResellerProfit); ?></span>
                            <span class="kpi-status safe">Akumulasi margin reseller</span>
                        </div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-bulk">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Piutang Berjalan</span>
                            <span class="kpi-value kpi-value-currency" style="color: <?php echo $grandPiutang > 0 ? 'var(--warning)' : 'var(--success)'; ?>;"><?php echo formatCurrency($grandPiutang); ?></span>
                            <span class="kpi-status <?php echo $grandPiutang > 0 ? 'warning' : 'safe'; ?>">Aset konsinyasi: <?php echo formatCurrency($grandAssetValue); ?></span>
                        </div>
                    </div>
                </section>

                <!-- TABLE 1: PENJUALAN PER RESELLER -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">1. Laporan Kinerja Penjualan Per Reseller</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Kode</th>
                                    <th>Nama Reseller</th>
                                    <th style="text-align: right;">Total Transaksi</th>
                                    <th style="text-align: right;">Total Omset Pembeli</th>
                                    <th style="text-align: right;">Hak Setoran Owner</th>
                                    <th style="text-align: right;">Keuntungan Mitra</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($salesReport)): ?>
                                    <tr><td colspan="6" class="empty-state">Tidak ada aktivitas penjualan pada periode ini.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($salesReport as $sr): ?>
                                        <tr>
                                            <td><span class="badge badge-primary"><?php echo e($sr['kode_reseller']); ?></span></td>
                                            <td style="font-weight: 700;"><?php echo e($sr['nama_reseller']); ?></td>
                                            <td style="text-align: right;"><?php echo number_format((int)$sr['total_transaksi']); ?> trx</td>
                                            <td style="text-align: right; font-weight: 700;"><?php echo formatCurrency((float)$sr['total_omset']); ?></td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$sr['total_owner_share']); ?></td>
                                            <td style="text-align: right; color: var(--success); font-weight: 700;">+<?php echo formatCurrency((float)$sr['total_reseller_profit']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- TABLE 2: STOK KONSINYASI FISIK -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">2. Laporan Stok Konsinyasi di Tangan Reseller</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Reseller</th>
                                    <th>Produk Parfum</th>
                                    <th>Ukuran</th>
                                    <th style="text-align: right;">Siap Jual</th>
                                    <th style="text-align: right;">Dalam Pengiriman</th>
                                    <th style="text-align: right;">Total Terjual</th>
                                    <th style="text-align: right;">Harga Dasar Owner</th>
                                    <th style="text-align: right;">Nilai Aset Konsinyasi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($stockReport)): ?>
                                    <tr><td colspan="8" class="empty-state">Tidak ada data stok konsinyasi.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($stockReport as $stk): ?>
                                        <tr>
                                            <td style="font-weight: 700;"><?php echo e($stk['nama_reseller']); ?></td>
                                            <td><?php echo e($stk['product_name']); ?></td>
                                            <td><?php echo formatQty($stk['size_ml']); ?> ml</td>
                                            <td style="text-align: right; font-weight: 700;"><?php echo number_format((int)$stk['stock_consignment']); ?> pcs</td>
                                            <td style="text-align: right;"><?php echo number_format((int)$stk['stock_allocated']); ?> pcs</td>
                                            <td style="text-align: right;"><?php echo number_format((int)$stk['stock_sold']); ?> pcs</td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$stk['harga_dasar']); ?></td>
                                            <td style="text-align: right; font-weight: 700; color: var(--primary-accent);"><?php echo formatCurrency((float)$stk['consignment_asset_value']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- TABLE 3: KEUANGAN & PIUTANG -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">3. Laporan Tagihan & Pelunasan Piutang Konsinyasi</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Kode</th>
                                    <th>Nama Reseller</th>
                                    <th style="text-align: right;">Total Tagihan Aktif</th>
                                    <th style="text-align: right;">Total Pembayaran Diterima</th>
                                    <th style="text-align: right;">Sisa Piutang Berjalan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($finReport)): ?>
                                    <tr><td colspan="5" class="empty-state">Tidak ada data keuangan.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($finReport as $fn): ?>
                                        <tr>
                                            <td><span class="badge badge-primary"><?php echo e($fn['kode_reseller']); ?></span></td>
                                            <td style="font-weight: 700;"><?php echo e($fn['nama_reseller']); ?></td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$fn['total_tagihan']); ?></td>
                                            <td style="text-align: right; color: var(--success);"><?php echo formatCurrency((float)$fn['total_bayar']); ?></td>
                                            <td style="text-align: right; font-weight: 700; color: <?php echo (float)$fn['sisa_piutang'] > 0 ? 'var(--warning)' : 'var(--success)'; ?>;">
                                                <?php echo formatCurrency((float)$fn['sisa_piutang']); ?>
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
