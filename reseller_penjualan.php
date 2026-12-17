<?php
declare(strict_types=1);

require_once 'config/config.php';
$resellerId = requireActiveReseller();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { requireCsrfToken(); }

$database = new Database();
$db = $database->getConnection();

$saleModel = new ResellerSale($db);
$rpModel = new ResellerProduct($db);
$user_name = $_SESSION['nama_lengkap'] ?? 'Reseller Partner';

$message = '';
$message_type = '';

$userId = (int)($_SESSION['user_id'] ?? 1);

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = sanitizeInput($_POST['action']);

    if ($action === 'create_sale') {
        $customerName = sanitizeInput($_POST['customer_name'] ?? 'Pelanggan Toko');
        $catatan = sanitizeInput($_POST['catatan'] ?? '');
        $productId = (int)($_POST['product_id'] ?? 0);
        $qty = (int)($_POST['qty'] ?? 0);

        if ($productId > 0 && $qty > 0) {
            $items = [['product_id' => $productId, 'qty' => $qty]];
            $saleId = $saleModel->createSale($resellerId, $items, $customerName, $catatan);
            if ($saleId) {
                logAction('Penjualan Etalase Reseller', "Penjualan ID {$saleId} dicatat oleh Reseller {$resellerId}", $db);
                $message = 'Transaksi penjualan etalase berhasil dicatat! Stok konsinyasi telah dipotong dan tagihan setoran telah diterbitkan.';
                $message_type = 'success';
            } else {
                $message = $saleModel->getLastError() ?: 'Gagal mencatat penjualan! Pastikan stok konsinyasi etalase Anda mencukupi.';
                $message_type = 'error';
            }
        } else {
            $message = 'Pilih produk dan masukkan jumlah penjualan yang valid!';
            $message_type = 'error';
        }
    } elseif ($action === 'cancel_sale') {
        $saleId = (int)($_POST['sale_id'] ?? 0);
        $reason = sanitizeInput($_POST['reason'] ?? 'Dibatalkan oleh Reseller');

        if ($saleId > 0 && $saleModel->cancelSale($saleId, $userId, $reason, $resellerId, false)) {
            logAction('Batal Penjualan Reseller', "Penjualan ID {$saleId} dibatalkan oleh Reseller {$resellerId}", $db);
            $message = 'Transaksi penjualan berhasil dibatalkan dan stok konsinyasi telah dikembalikan ke etalase Anda.';
            $message_type = 'info';
        } else {
            $message = $saleModel->getLastError() ?: 'Gagal membatalkan transaksi!';
            $message_type = 'error';
        }
    }
}

$etalase = $rpModel->getResellerEtalase($resellerId, true);
$sales = $saleModel->getAllSales($resellerId);

$viewSaleId = (int)($_GET['view_sale'] ?? 0);
$selectedSale = $viewSaleId > 0 ? $saleModel->getSaleById($viewSaleId, $resellerId) : null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penjualan Saya — <?php echo APP_NAME; ?></title>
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
                        <h1>Kasir Penjualan Konsinyasi</h1>
                        <p>Catat penjualan pelanggan dari stok konsinyasi etalase Anda</p>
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
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo e($message_type); ?>">
                        <?php echo e($message); ?>
                    </div>
                <?php endif; ?>

                <!-- FORM KASIR PENJUALAN -->
                <div class="card">
                    <div class="card-top-bar">
                        <span class="table-title">Input Transaksi Penjualan Etalase Baru</span>
                    </div>
                    <div class="card-body">
                        <form method="POST" id="cashierForm">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="create_sale">

                            <div class="form-row">
                                <div class="form-group" style="grid-column: span 2;">
                                    <label for="saleProductId">Pilih Produk Dari Etalase *</label>
                                    <select name="product_id" id="saleProductId" required>
                                        <option value="">-- Pilih Produk Konsinyasi --</option>
                                        <?php foreach ($etalase as $item): ?>
                                            <option value="<?php echo (int)$item['product_id']; ?>" 
                                                data-stok="<?php echo (int)$item['stock_consignment']; ?>"
                                                data-dasar="<?php echo (float)$item['harga_dasar']; ?>"
                                                data-jual="<?php echo (float)$item['harga_jual']; ?>">
                                                <?php echo e($item['product_name']); ?> (<?php echo formatQty($item['size_ml']); ?>ml) — Stok: <?php echo (int)$item['stock_consignment']; ?> pcs — Jual: <?php echo formatCurrency((float)$item['harga_jual']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="saleQty">Jumlah Terjual (Pcs) *</label>
                                    <input type="number" min="1" name="qty" id="saleQty" value="1" required>
                                </div>
                                <div class="form-group">
                                    <label for="saleCustomer">Nama Pelanggan</label>
                                    <input type="text" id="saleCustomer" name="customer_name" value="Pelanggan Umum">
                                </div>
                            </div>

                            <div class="dashboard-grid" id="previewCalcBox" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); margin-bottom: 20px;">
                                <div class="dashboard-card">
                                    <div class="card-header"><span class="card-title">Total Omset Pembeli</span></div>
                                    <div class="card-value" id="prevOmset" style="font-size: 20px;">Rp 0</div>
                                </div>
                                <div class="dashboard-card">
                                    <div class="card-header"><span class="card-title">Kewajiban Setoran Owner</span></div>
                                    <div class="card-value" id="prevOwner" style="font-size: 20px; color: var(--warning);">Rp 0</div>
                                </div>
                                <div class="dashboard-card">
                                    <div class="card-header"><span class="card-title">Keuntungan Anda</span></div>
                                    <div class="card-value" id="prevProfit" style="font-size: 20px; color: var(--success);">+Rp 0</div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="saleNotes">Catatan Transaksi</label>
                                <input type="text" id="saleNotes" name="catatan" placeholder="Catatan pembayaran tunai / transfer / no. struk...">
                            </div>

                            <button type="submit" class="btn btn-primary" id="btnSubmitSale">
                                Catat Penjualan & Potong Stok
                            </button>
                        </form>
                    </div>
                </div>

                <!-- RIWAYAT PENJUALAN RESELLER -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Riwayat Transaksi Penjualan Saya (<?php echo count($sales); ?>)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>No. Transaksi</th>
                                    <th>Tanggal</th>
                                    <th>Pelanggan</th>
                                    <th style="text-align: right;">Total Omset</th>
                                    <th style="text-align: right;">Kewajiban Owner</th>
                                    <th style="text-align: right;">Keuntungan</th>
                                    <th>Status</th>
                                    <th>Tagihan</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($sales)): ?>
                                    <tr><td colspan="9" class="empty-state">Belum ada transaksi penjualan tercatat.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($sales as $s): ?>
                                        <tr>
                                            <td><code style="font-weight: 700; color: var(--primary-accent);"><?php echo e($s['sale_no']); ?></code></td>
                                            <td class="text-muted"><?php echo date('d/m/Y H:i', strtotime($s['created_at'])); ?></td>
                                            <td><?php echo e($s['customer_name']); ?></td>
                                            <td style="text-align: right; font-weight: 700;"><?php echo formatCurrency((float)$s['total_omset']); ?></td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$s['total_owner_share']); ?></td>
                                            <td style="text-align: right; color: var(--success); font-weight: 700;">+<?php echo formatCurrency((float)$s['total_reseller_share']); ?></td>
                                            <td>
                                                <span class="badge badge-<?php echo $s['status'] === 'completed' ? 'success' : 'danger'; ?>">
                                                    <?php echo strtoupper(e($s['status'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if (!empty($s['invoice_status'])): ?>
                                                    <span class="badge badge-<?php echo $s['invoice_status'] === 'PAID' ? 'success' : ($s['invoice_status'] === 'PARTIALLY_PAID' ? 'warning' : 'danger'); ?>">
                                                        <?php echo e($s['invoice_status']); ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="text-align: right;">
                                                <div class="btn-group" style="justify-content: flex-end;">
                                                    <a href="reseller_penjualan.php?view_sale=<?php echo (int)$s['id']; ?>#detailSaleSection" class="btn btn-secondary btn-sm">Detail</a>
                                                    <?php if ($s['status'] === 'completed' && ($s['invoice_status'] ?? 'UNPAID') === 'UNPAID'): ?>
                                                        <form method="POST" style="display:inline;" data-confirm="Batalkan transaksi <?php echo e($s['sale_no']); ?>? Stok konsinyasi akan dikembalikan ke etalase.">
                                                            <?php echo csrfField(); ?>
                                                            <input type="hidden" name="action" value="cancel_sale">
                                                            <input type="hidden" name="sale_id" value="<?php echo (int)$s['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-danger">Batal</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- DETAIL SALE RECEIPT -->
                <?php if ($selectedSale): ?>
                <div class="card" id="detailSaleSection">
                    <div class="card-top-bar">
                        <h3 class="table-title">Bukti Transaksi Penjualan: <?php echo e($selectedSale['sale_no']); ?></h3>
                        <a href="reseller_penjualan.php" class="btn btn-secondary btn-sm">&times; Tutup Rincian</a>
                    </div>
                    <div class="card-body">
                        <div class="dashboard-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); margin-bottom: 20px;">
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Total Omset Pembeli</span></div>
                                <div class="card-value" style="font-size: 20px;"><?php echo formatCurrency((float)$selectedSale['total_omset']); ?></div>
                                <div class="card-subtitle">Pelanggan: <?php echo e($selectedSale['customer_name']); ?></div>
                            </div>
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Kewajiban Setoran Owner</span></div>
                                <div class="card-value" style="font-size: 20px; color: var(--warning);"><?php echo formatCurrency((float)$selectedSale['total_owner_share']); ?></div>
                                <div class="card-subtitle">Status Invoice: <?php echo e($selectedSale['invoice_status'] ?: 'UNPAID'); ?></div>
                            </div>
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Keuntungan Bersih Reseller</span></div>
                                <div class="card-value" style="font-size: 20px; color: var(--success);">+<?php echo formatCurrency((float)$selectedSale['total_reseller_share']); ?></div>
                                <div class="card-subtitle">Margin selisih harga jual</div>
                            </div>
                        </div>

                        <div class="table-responsive" style="margin-bottom: 20px; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Produk</th>
                                        <th>Ukuran</th>
                                        <th style="text-align: right;">Qty</th>
                                        <th style="text-align: right;">Harga Jual</th>
                                        <th style="text-align: right;">Harga Dasar</th>
                                        <th style="text-align: right;">Subtotal Omset</th>
                                        <th style="text-align: right;">Keuntungan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($selectedSale['items'] as $item): ?>
                                        <tr>
                                            <td style="font-weight: 700;"><?php echo e($item['product_name']); ?></td>
                                            <td><?php echo formatQty($item['size_ml']); ?> ml</td>
                                            <td style="text-align: right; font-weight: 700;"><?php echo (int)$item['qty']; ?> pcs</td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$item['harga_jual_snapshot']); ?></td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$item['harga_dasar_snapshot']); ?></td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$item['subtotal_omset']); ?></td>
                                            <td style="text-align: right; color: var(--success); font-weight: 700;">+<?php echo formatCurrency((float)$item['subtotal_reseller_share']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div style="display: flex; justify-content: flex-end;">
                            <button type="button" class="btn btn-secondary" data-action="print">🖨️ Cetak Struk Penjualan</button>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script nonce="<?php echo cspNonce(); ?>">
    function calculateSaleEstimates(select) {
        var opt = select.options[select.selectedIndex];
        var dasar = parseFloat((opt && opt.getAttribute('data-dasar')) || 0);
        var jual = parseFloat((opt && opt.getAttribute('data-jual')) || 0);
        var stok = parseInt((opt && opt.getAttribute('data-stok')) || 0, 10);
        var qty = parseInt(document.getElementById('saleQty').value || 1, 10);

        if (qty < 1) qty = 1;

        var omset = jual * qty;
        var owner = dasar * qty;
        var profit = (jual - dasar) * qty;

        document.getElementById('prevOmset').textContent = 'Rp ' + Number(omset).toLocaleString('id-ID');
        document.getElementById('prevOwner').textContent = 'Rp ' + Number(owner).toLocaleString('id-ID');
        document.getElementById('prevProfit').textContent = '+Rp ' + Number(profit).toLocaleString('id-ID');

        var btn = document.getElementById('btnSubmitSale');
        if (select.value && stok < qty) {
            btn.disabled = true;
            btn.textContent = 'Stok Tidak Cukup (Tersedia: ' + stok + ')';
        } else {
            btn.disabled = false;
            btn.textContent = 'Catat Penjualan & Potong Stok';
        }
    }

    var saleSelect = document.getElementById('saleProductId');
    var saleQtyInput = document.getElementById('saleQty');
    if (saleSelect) {
        saleSelect.addEventListener('change', function() { calculateSaleEstimates(saleSelect); });
        saleQtyInput.addEventListener('input', function() { calculateSaleEstimates(saleSelect); });
        calculateSaleEstimates(saleSelect);
    }
    </script>
</body>
</html>
