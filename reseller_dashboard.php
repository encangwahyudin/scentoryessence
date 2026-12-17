<?php
declare(strict_types=1);

require_once 'config/config.php';
$resellerId = requireActiveReseller();

$database = new Database();
$db = $database->getConnection();

$resellerModel = new Reseller($db);
$poModel = new ResellerPO($db);

$resellerProfile = $resellerModel->findById($resellerId);
$user_name = $_SESSION['nama_lengkap'] ?? ($resellerProfile['nama_reseller'] ?? 'Reseller');

// 1. KPI Financials
$finSummary = $resellerModel->getFinancialSummary($resellerId);
$totalTagihan = (float)$finSummary['total_tagihan'];
$totalDibayar = (float)$finSummary['total_dibayar'];
$sisaTagihan = (float)$finSummary['sisa_tagihan'];

// 2. Sales Summary
$stmtSales = $db->prepare("
    SELECT 
        COALESCE(SUM(total_omset), 0) as total_omset,
        COALESCE(SUM(total_owner_share), 0) as total_owner,
        COALESCE(SUM(total_reseller_share), 0) as total_profit,
        COUNT(id) as total_transaksi
    FROM reseller_sales
    WHERE reseller_id = :rid AND status = 'completed'
");
$stmtSales->execute([':rid' => $resellerId]);
$salesStat = $stmtSales->fetch(PDO::FETCH_ASSOC);

$totalOmset = (float)$salesStat['total_omset'];
$totalProfit = (float)$salesStat['total_profit'];
$totalTrx = (int)$salesStat['total_transaksi'];

// 3. Stock Summary
$stmtStock = $db->prepare("
    SELECT 
        COALESCE(SUM(stock_consignment), 0) as stock_consignment,
        COALESCE(SUM(stock_allocated), 0) as stock_allocated,
        COALESCE(SUM(stock_sold), 0) as stock_sold
    FROM reseller_stocks
    WHERE reseller_id = :rid
");
$stmtStock->execute([':rid' => $resellerId]);
$stockStat = $stmtStock->fetch(PDO::FETCH_ASSOC);

$stokEtalase = (int)$stockStat['stock_consignment'];
$stokDalamProses = (int)$stockStat['stock_allocated'];
$stokTerjual = (int)$stockStat['stock_sold'];

// 4. Recent Sales (5)
$stmtRecentSales = $db->prepare("
    SELECT s.*, inv.status as invoice_status
    FROM reseller_sales s
    LEFT JOIN reseller_invoices inv ON s.id = inv.sale_id
    WHERE s.reseller_id = :rid
    ORDER BY s.id DESC LIMIT 5
");
$stmtRecentSales->execute([':rid' => $resellerId]);
$recentSales = $stmtRecentSales->fetchAll(PDO::FETCH_ASSOC);

// 5. Recent POs (5)
$recentPOs = array_slice($poModel->getAllPOs($resellerId), 0, 5);

// 6. Notifications: Price proposals status updates
$stmtPriceNotice = $db->prepare("
    SELECT rpp.*, p.name as product_name
    FROM reseller_price_proposals rpp
    JOIN products p ON rpp.product_id = p.id
    WHERE rpp.reseller_id = :rid AND rpp.status IN ('approved', 'rejected')
    ORDER BY rpp.id DESC LIMIT 3
");
$stmtPriceNotice->execute([':rid' => $resellerId]);
$priceNotices = $stmtPriceNotice->fetchAll(PDO::FETCH_ASSOC);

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
    <title>Workspace Reseller — <?php echo APP_NAME; ?></title>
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
                        <h1>Workspace Mitra: <?php echo e($resellerProfile['nama_reseller']); ?></h1>
                        <p>Kode Mitra: <?php echo e($resellerProfile['kode_reseller']); ?> · Wilayah: <?php echo e($resellerProfile['wilayah'] ?: 'Pusat'); ?></p>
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
                <?php if ($sisaTagihan > 0): ?>
                    <div class="alert alert-warning d-flex justify-content-between align-items-center" style="flex-wrap: wrap;">
                        <div>
                            <strong>Tagihan Konsinyasi Berjalan:</strong> Anda memiliki sisa kewajiban setoran sebesar <strong><?php echo formatCurrency($sisaTagihan); ?></strong> untuk produk terjual.
                        </div>
                        <a href="reseller_tagihan_saya.php" class="btn btn-sm btn-secondary">Lihat Rincian Tagihan</a>
                    </div>
                <?php endif; ?>

                <?php foreach ($priceNotices as $pn): ?>
                    <div class="alert alert-<?php echo $pn['status'] === 'approved' ? 'success' : 'error'; ?>">
                        <span>
                            Pemberitahuan Harga: Pengajuan harga jual <strong><?php echo e($pn['product_name']); ?></strong> menjadi <strong><?php echo formatCurrency((float)$pn['harga_diajukan']); ?></strong> telah <strong><?php echo strtoupper(e($pn['status'])); ?></strong> oleh Owner.
                            <?php if (!empty($pn['owner_notes'])): ?>(Catatan: <?php echo e($pn['owner_notes']); ?>)<?php endif; ?>
                        </span>
                    </div>
                <?php endforeach; ?>

                <!-- Hero Welcome -->
                <section class="hero-welcome">
                    <div class="hero-text">
                        <div class="hero-atelier-pill">
                            <span class="hero-status-pulse"></span>
                            <span>Kemitraan Konsinyasi · <?php echo e($resellerProfile['kode_reseller']); ?></span>
                        </div>
                        <span class="hero-greeting"><?php echo $greeting; ?>,</span>
                        <h2 class="hero-name"><?php echo e($resellerProfile['nama_reseller']); ?></h2>
                        <p class="hero-desc">Kelola stok etalase konsinyasi, ajukan permintaan stok (PO), catat penjualan pelanggan, dan pantau tagihan setoran Anda dalam satu workspace.</p>
                    </div>
                    <div class="hero-actions">
                        <a href="reseller_penjualan.php" class="hero-action-btn hero-action-primary">+ Catat Penjualan</a>
                        <a href="reseller_po_saya.php" class="hero-action-btn">Ajukan PO Stok</a>
                        <a href="reseller_etalase.php" class="hero-action-btn">Etalase Produk</a>
                        <a href="reseller_tagihan_saya.php" class="hero-action-btn">Tagihan & Setoran</a>
                    </div>
                </section>

                <!-- KPI Cards -->
                <section class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-products">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2C8 2 8 5 8 5v3h8V5s0-3-4-3z"/><rect x="6" y="8" width="12" height="14" rx="2"/><line x1="12" y1="12" x2="12" y2="16"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Stok Siap Jual</span>
                            <span class="kpi-value"><?php echo number_format($stokEtalase); ?> <small>botol</small></span>
                            <span class="kpi-status safe">Dalam pengiriman: <?php echo number_format($stokDalamProses); ?> botol</span>
                        </div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-materials">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Total Omset</span>
                            <span class="kpi-value kpi-value-currency"><?php echo formatCurrency($totalOmset); ?></span>
                            <span class="kpi-status safe"><?php echo number_format($stokTerjual); ?> botol (<?php echo $totalTrx; ?> trx)</span>
                        </div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-sales">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Keuntungan Bersih</span>
                            <span class="kpi-value kpi-value-currency" style="color: var(--success);">+<?php echo formatCurrency($totalProfit); ?></span>
                            <span class="kpi-status safe">Margin harga jual - dasar</span>
                        </div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-bulk">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Sisa Tagihan Setoran</span>
                            <span class="kpi-value kpi-value-currency" style="color: <?php echo $sisaTagihan > 0 ? 'var(--warning)' : 'var(--success)'; ?>;"><?php echo formatCurrency($sisaTagihan); ?></span>
                            <span class="kpi-status <?php echo $sisaTagihan > 0 ? 'warning' : 'safe'; ?>">Disetor: <?php echo formatCurrency($totalDibayar); ?></span>
                        </div>
                    </div>
                </section>

                <!-- Bottom Grid -->
                <section class="dash-bottom-grid" style="grid-template-columns: repeat(auto-fit, minmax(360px, 1fr));">
                    <div class="table-container" style="margin-bottom: 0;">
                        <div class="table-header">
                            <span class="table-title">Penjualan Etalase Terbaru</span>
                            <a href="reseller_penjualan.php" class="btn btn-secondary btn-sm">Lihat Semua</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>No. Transaksi</th>
                                        <th>Tanggal</th>
                                        <th>Pelanggan</th>
                                        <th style="text-align: right;">Omset</th>
                                        <th style="text-align: right;">Profit</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($recentSales)): ?>
                                        <tr><td colspan="5" class="empty-state">Belum ada transaksi penjualan tercatat.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($recentSales as $rs): ?>
                                            <tr>
                                                <td><code><?php echo e($rs['sale_no']); ?></code></td>
                                                <td class="text-muted"><?php echo date('d/m H:i', strtotime($rs['created_at'])); ?></td>
                                                <td><?php echo e($rs['customer_name']); ?></td>
                                                <td style="text-align: right; font-weight: 700;"><?php echo formatCurrency((float)$rs['total_omset']); ?></td>
                                                <td style="text-align: right; color: var(--success); font-weight: 700;">+<?php echo formatCurrency((float)$rs['total_reseller_share']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="table-container" style="margin-bottom: 0;">
                        <div class="table-header">
                            <span class="table-title">Status Permintaan Stok (PO)</span>
                            <a href="reseller_po_saya.php" class="btn btn-secondary btn-sm">Lihat Semua</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>No. PO</th>
                                        <th>Tanggal</th>
                                        <th style="text-align: right;">Qty</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($recentPOs)): ?>
                                        <tr><td colspan="4" class="empty-state">Belum ada pengajuan Purchase Order.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($recentPOs as $po): ?>
                                            <?php
                                            $badgeClass = match($po['status']) {
                                                'SUBMITTED' => 'warning',
                                                'APPROVED' => 'info',
                                                'SHIPPED' => 'primary',
                                                'RECEIVED' => 'success',
                                                'REJECTED', 'CANCELLED' => 'danger',
                                                default => 'secondary'
                                            };
                                            ?>
                                            <tr>
                                                <td><code><?php echo e($po['po_no']); ?></code></td>
                                                <td class="text-muted"><?php echo date('d/m/Y', strtotime($po['created_at'])); ?></td>
                                                <td style="text-align: right; font-weight: 700;"><?php echo (int)$po['total_items']; ?> pcs</td>
                                                <td><span class="badge badge-<?php echo $badgeClass; ?>"><?php echo e($po['status']); ?></span></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </div>
        </main>
    </div>
</body>
</html>
