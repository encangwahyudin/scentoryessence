<?php
declare(strict_types=1);

require_once 'config/config.php';
$resellerId = requireActiveReseller();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { requireCsrfToken(); }

$database = new Database();
$db = $database->getConnection();

$poModel = new ResellerPO($db);
$rpModel = new ResellerProduct($db);
$user_name = $_SESSION['nama_lengkap'] ?? 'Reseller Partner';

$message = '';
$message_type = '';

$userId = (int)($_SESSION['user_id'] ?? 1);

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = sanitizeInput($_POST['action']);

    if ($action === 'create_po') {
        $productsInput = $_POST['items'] ?? [];
        $catatan = sanitizeInput($_POST['catatan'] ?? '');

        $items = [];
        if (is_array($productsInput)) {
            foreach ($productsInput as $pid => $qty) {
                $qty = (int)$qty;
                if ($qty > 0) {
                    $items[] = [
                        'product_id' => (int)$pid,
                        'qty' => $qty
                    ];
                }
            }
        }

        if (empty($items)) {
            $message = 'Silakan tentukan jumlah produk yang ingin dipesan!';
            $message_type = 'error';
        } else {
            $poId = $poModel->createPO($resellerId, $items, $catatan, 'SUBMITTED');
            if ($poId) {
                logAction('Buat PO Konsinyasi Reseller', "PO ID {$poId} diajukan oleh Reseller {$resellerId}", $db);
                $message = 'Permintaan Purchase Order berhasil diajukan dan sedang menunggu persetujuan Owner!';
                $message_type = 'success';
            } else {
                $message = 'Gagal membuat Purchase Order. Pastikan produk telah diotorisasi dan aktif.';
                $message_type = 'error';
            }
        }
    } elseif ($action === 'receive_po') {
        $poId = (int)($_POST['po_id'] ?? 0);
        if ($poId > 0 && $poModel->receivePO($poId, $resellerId)) {
            logAction('Terima Barang PO Reseller', "PO ID {$poId} dikonfirmasi telah diterima oleh Reseller {$resellerId}", $db);
            $message = 'Penerimaan barang konsinyasi berhasil dikonfirmasi! Stok telah masuk ke etalase Anda.';
            $message_type = 'success';
        } else {
            $message = 'Gagal mengonfirmasi penerimaan barang. Pastikan status PO adalah SHIPPED.';
            $message_type = 'error';
        }
    } elseif ($action === 'cancel_po') {
        $poId = (int)($_POST['po_id'] ?? 0);
        $reason = sanitizeInput($_POST['reason'] ?? 'Dibatalkan oleh Reseller');
        if ($poId > 0 && $poModel->cancelPO($poId, $userId, 'reseller', $reason, $resellerId)) {
            logAction('Batalkan PO Reseller', "PO ID {$poId} dibatalkan oleh Reseller {$resellerId}", $db);
            $message = 'Purchase Order berhasil dibatalkan.';
            $message_type = 'info';
        } else {
            $message = 'Gagal membatalkan Purchase Order.';
            $message_type = 'error';
        }
    }
}

$etalaseProducts = $rpModel->getResellerEtalase($resellerId, true);
$myPOs = $poModel->getAllPOs($resellerId);

$viewPoId = (int)($_GET['view_po'] ?? 0);
$selectedPO = $viewPoId > 0 ? $poModel->getPOById($viewPoId, $resellerId) : null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Permintaan Stok (PO Saya) — <?php echo APP_NAME; ?></title>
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
                        <h1>Permintaan Stok Konsinyasi (PO)</h1>
                        <p>Pengajuan restock produk etalase dan konfirmasi penerimaan pengiriman</p>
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

                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Riwayat Permintaan Stok (<?php echo count($myPOs); ?>)</span>
                        <button type="button" class="btn btn-primary btn-sm" data-action="open-modal" data-target="createPoModal">
                            <i>+</i> Buat Permintaan Stok Baru
                        </button>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>No. PO</th>
                                    <th>Tanggal Pengajuan</th>
                                    <th style="text-align: right;">Total Qty</th>
                                    <th style="text-align: right;">Est. Nilai Dasar</th>
                                    <th>Status</th>
                                    <th>Catatan</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($myPOs)): ?>
                                    <tr><td colspan="7" class="empty-state">Belum ada Purchase Order yang dibuat.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($myPOs as $po): ?>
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
                                            <td><code style="font-weight: 700; color: var(--primary-accent);"><?php echo e($po['po_no']); ?></code></td>
                                            <td class="text-muted"><?php echo date('d/m/Y H:i', strtotime($po['created_at'])); ?></td>
                                            <td style="text-align: right; font-weight: 700;"><?php echo number_format((int)$po['total_items']); ?> pcs</td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$po['total_estimated_value']); ?></td>
                                            <td><span class="badge badge-<?php echo $badgeClass; ?>"><?php echo e($po['status']); ?></span></td>
                                            <td class="text-muted"><?php echo e($po['catatan'] ?: '—'); ?></td>
                                            <td style="text-align: right;">
                                                <div class="btn-group" style="justify-content: flex-end;">
                                                    <a href="reseller_po_saya.php?view_po=<?php echo (int)$po['id']; ?>#detailPoSection" class="btn btn-secondary btn-sm">Detail</a>
                                                    <?php if ($po['status'] === 'SHIPPED'): ?>
                                                        <form method="POST" style="display:inline;" data-confirm="Konfirmasi bahwa barang fisik telah Anda terima di gerai?">
                                                            <?php echo csrfField(); ?>
                                                            <input type="hidden" name="action" value="receive_po">
                                                            <input type="hidden" name="po_id" value="<?php echo (int)$po['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-success">✓ Konfirmasi Terima</button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <?php if (in_array($po['status'], ['DRAFT', 'SUBMITTED'], true)): ?>
                                                        <form method="POST" style="display:inline;" data-confirm="Batalkan pengajuan Purchase Order ini?">
                                                            <?php echo csrfField(); ?>
                                                            <input type="hidden" name="action" value="cancel_po">
                                                            <input type="hidden" name="po_id" value="<?php echo (int)$po['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-danger">Batalkan</button>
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

                <?php if ($selectedPO): ?>
                <div class="card" id="detailPoSection">
                    <div class="card-top-bar">
                        <h3 class="table-title">
                            Rincian PO: <?php echo e($selectedPO['po_no']); ?>
                            <span class="badge badge-primary"><?php echo e($selectedPO['status']); ?></span>
                        </h3>
                        <a href="reseller_po_saya.php" class="btn btn-secondary btn-sm">&times; Tutup Detail</a>
                    </div>
                    <div class="card-body">
                        <div class="dashboard-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); margin-bottom: 20px;">
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Total Qty Diminta</span></div>
                                <div class="card-value"><?php echo number_format((int)$selectedPO['total_items']); ?> <span style="font-size: 14px; font-weight: 500; color: var(--text-secondary);">pcs</span></div>
                            </div>
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Nilai Dasar Kewajiban</span></div>
                                <div class="card-value" style="font-size: 20px; color: var(--primary-accent);"><?php echo formatCurrency((float)$selectedPO['total_estimated_value']); ?></div>
                                <div class="card-subtitle">Kewajiban setoran timbul setelah terjual</div>
                            </div>
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Status Pemrosesan</span></div>
                                <div class="card-value" style="font-size: 18px;"><?php echo e($selectedPO['status']); ?></div>
                                <div class="card-subtitle"><?php echo e($selectedPO['catatan'] ?: '—'); ?></div>
                            </div>
                        </div>

                        <div class="table-responsive" style="margin-bottom: 20px; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Produk</th>
                                        <th>Ukuran</th>
                                        <th style="text-align: right;">Harga Dasar</th>
                                        <th style="text-align: right;">Qty Diminta</th>
                                        <th style="text-align: right;">Qty Disetujui</th>
                                        <th style="text-align: right;">Subtotal Nilai</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($selectedPO['items'] as $item): ?>
                                        <tr>
                                            <td style="font-weight: 700;"><?php echo e($item['product_name']); ?></td>
                                            <td><?php echo formatQty($item['size_ml']); ?> ml</td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$item['harga_dasar_snapshot']); ?></td>
                                            <td style="text-align: right; font-weight: 700;"><?php echo (int)$item['qty_requested']; ?></td>
                                            <td style="text-align: right; font-weight: 700; color: var(--primary-accent);"><?php echo (int)$item['qty_approved']; ?></td>
                                            <td style="text-align: right; font-weight: 600;"><?php echo formatCurrency((float)$item['subtotal']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($selectedPO['status'] === 'SHIPPED'): ?>
                            <div class="alert alert-info d-flex justify-content-between align-items-center" style="margin-bottom: 0; flex-wrap: wrap;">
                                <div>
                                    <strong>Barang Sedang Dikirim Oleh Owner!</strong> Jika paket sudah diterima di gerai Anda, konfirmasi penerimaan agar stok masuk ke etalase Anda.
                                </div>
                                <form method="POST" data-confirm="Konfirmasi bahwa barang fisik telah Anda terima?">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="receive_po">
                                    <input type="hidden" name="po_id" value="<?php echo (int)$selectedPO['id']; ?>">
                                    <button type="submit" class="btn btn-success">✓ Konfirmasi Terima Barang</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- MODAL CREATE PO -->
    <div id="createPoModal" class="modal-overlay">
        <div class="modal-content" style="max-width: 720px;">
            <div class="modal-header">
                <h3>Pengajuan Permintaan Stok Konsinyasi (PO)</h3>
                <button type="button" class="modal-close" data-action="close-modal" data-target="createPoModal">&times;</button>
            </div>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="create_po">
                <div class="modal-body">
                    <p class="text-muted" style="margin-bottom: 14px;">
                        Tentukan jumlah botol yang ingin Anda minta dari katalog etalase terotorisasi. Stok pusat Owner akan dialokasikan setelah PO disetujui.
                    </p>
                    <div class="table-responsive" style="margin-bottom: 16px; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Produk Etalase</th>
                                    <th style="text-align: right;">Stok Saat Ini</th>
                                    <th style="text-align: right;">Harga Dasar Owner</th>
                                    <th style="text-align: center;">Jumlah Minta (Pcs)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($etalaseProducts)): ?>
                                    <tr><td colspan="4" class="empty-state">Belum ada produk di etalase Anda. Hubungi Owner untuk otorisasi produk.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($etalaseProducts as $p): ?>
                                        <tr>
                                            <td>
                                                <div style="font-weight: 700;"><?php echo e($p['product_name']); ?></div>
                                                <div class="text-muted"><?php echo formatQty($p['size_ml']); ?> ml</div>
                                            </td>
                                            <td style="text-align: right;"><?php echo number_format((int)$p['stock_consignment']); ?> pcs</td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$p['harga_dasar']); ?></td>
                                            <td style="text-align: center;">
                                                <input type="number" min="0" name="items[<?php echo (int)$p['product_id']; ?>]" value="0" style="width: 90px; text-align: center;">
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Catatan Permintaan (Opsional)</label>
                        <textarea name="catatan" rows="2" placeholder="Catatan pengiriman atau instruksi khusus..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-modal" data-target="createPoModal">Batal</button>
                    <button type="submit" class="btn btn-primary" <?php echo empty($etalaseProducts) ? 'disabled' : ''; ?>>Kirim Permintaan PO</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
