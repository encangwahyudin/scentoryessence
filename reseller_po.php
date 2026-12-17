<?php
declare(strict_types=1);

require_once 'config/config.php';
requireRole(['admin']);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { requireCsrfToken(); }

$database = new Database();
$db = $database->getConnection();

$poModel = new ResellerPO($db);
$resellerModel = new Reseller($db);

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'Admin');

$message = '';
$message_type = '';

$userId = (int)($_SESSION['user_id'] ?? 1);

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = sanitizeInput($_POST['action']);
    $poId = (int)($_POST['po_id'] ?? 0);

    if ($action === 'approve' && $poId > 0) {
        $notes = sanitizeInput($_POST['notes'] ?? '');
        $approvedQtys = [];
        if (isset($_POST['qty_approved']) && is_array($_POST['qty_approved'])) {
            foreach ($_POST['qty_approved'] as $pid => $q) {
                $approvedQtys[(int)$pid] = (int)$q;
            }
        }

        if ($poModel->approvePO($poId, $userId, !empty($approvedQtys) ? $approvedQtys : null, $notes)) {
            logAction('Approve PO Reseller', "PO ID {$poId} disetujui & stok pusat dialokasikan", $db);
            $message = 'Purchase Order berhasil disetujui dan stok pusat telah dialokasikan!';
            $message_type = 'success';
        } else {
            $message = 'Gagal menyetujui PO! Pastikan stok pusat Finished Goods mencukupi dan jumlah disetujui > 0.';
            $message_type = 'error';
        }
    } elseif ($action === 'reject' && $poId > 0) {
        $reason = sanitizeInput($_POST['reason'] ?? 'Permintaan tidak dapat dipenuhi.');
        if ($poModel->rejectPO($poId, $userId, $reason)) {
            logAction('Reject PO Reseller', "PO ID {$poId} ditolak: {$reason}", $db);
            $message = 'Purchase Order telah ditolak.';
            $message_type = 'info';
        } else {
            $message = 'Gagal menolak PO.';
            $message_type = 'error';
        }
    } elseif ($action === 'ship' && $poId > 0) {
        $notes = sanitizeInput($_POST['shipping_notes'] ?? '');
        if ($poModel->shipPO($poId, $userId, $notes)) {
            logAction('Ship PO Reseller', "PO ID {$poId} dikirim ke reseller", $db);
            $message = 'Status PO diubah menjadi SHIPPED (Dalam Pengiriman).';
            $message_type = 'success';
        } else {
            $message = 'Gagal memproses pengiriman PO.';
            $message_type = 'error';
        }
    } elseif ($action === 'cancel' && $poId > 0) {
        $reason = sanitizeInput($_POST['reason'] ?? 'Dibatalkan oleh Owner');
        if ($poModel->cancelPO($poId, $userId, 'admin', $reason)) {
            logAction('Cancel PO Reseller', "PO ID {$poId} dibatalkan & stok dikembalikan", $db);
            $message = 'Purchase Order berhasil dibatalkan dan stok telah dikembalikan ke pusat.';
            $message_type = 'info';
        } else {
            $message = 'Gagal membatalkan PO.';
            $message_type = 'error';
        }
    }
}

// Filters
$filterResellerId = isset($_GET['reseller_id']) && $_GET['reseller_id'] !== '' ? (int)$_GET['reseller_id'] : null;
$filterStatus = sanitizeInput($_GET['status'] ?? '');

$allPOs = $poModel->getAllPOs($filterResellerId, $filterStatus);
$allResellers = $resellerModel->getAll('', '');

// Detail PO if requested
$selectedPoId = (int)($_GET['view_po'] ?? 0);
$selectedPO = $selectedPoId > 0 ? $poModel->getPOById($selectedPoId) : null;

$pendingCount = count(array_filter($allPOs, fn($p) => in_array($p['status'], ['SUBMITTED', 'DRAFT'], true)));
$shippingCount = count(array_filter($allPOs, fn($p) => in_array($p['status'], ['APPROVED', 'PREPARING', 'SHIPPED'], true)));
$receivedCount = count(array_filter($allPOs, fn($p) => $p['status'] === 'RECEIVED'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Order Konsinyasi — <?php echo APP_NAME; ?></title>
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
                        <h1>Purchase Order Reseller</h1>
                        <p>Persetujuan permintaan stok konsinyasi, alokasi gudang pusat, dan pengiriman</p>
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
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo e($message_type); ?>">
                        <?php echo e($message); ?>
                    </div>
                <?php endif; ?>

                <!-- KPI Cards -->
                <section class="kpi-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));">
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-products">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Menunggu Persetujuan</span>
                            <span class="kpi-value"><?php echo $pendingCount; ?> <small>PO</small></span>
                            <span class="kpi-status <?php echo $pendingCount > 0 ? 'warning' : 'safe'; ?>">Perlu tinjauan Owner</span>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-bulk">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Proses / Pengiriman</span>
                            <span class="kpi-value"><?php echo $shippingCount; ?> <small>PO</small></span>
                            <span class="kpi-status safe">Stok pusat teralokasi</span>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-sales">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Selesai Diterima</span>
                            <span class="kpi-value"><?php echo $receivedCount; ?> <small>PO</small></span>
                            <span class="kpi-status safe">Masuk etalase reseller</span>
                        </div>
                    </div>
                </section>

                <!-- Filter Bar -->
                <div class="card">
                    <div class="card-body" style="padding: 16px 20px;">
                        <form method="GET" action="reseller_po.php" style="display: flex; gap: 12px; align-items: flex-end; flex-wrap: wrap;">
                            <div class="form-group" style="flex: 2; min-width: 220px; margin-bottom: 0;">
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
                            <div class="form-group" style="flex: 1; min-width: 200px; margin-bottom: 0;">
                                <label>Status Permintaan</label>
                                <select name="status">
                                    <option value="">Semua Status</option>
                                    <option value="SUBMITTED" <?php echo $filterStatus === 'SUBMITTED' ? 'selected' : ''; ?>>Menunggu Persetujuan</option>
                                    <option value="APPROVED" <?php echo $filterStatus === 'APPROVED' ? 'selected' : ''; ?>>Disetujui / Siap Kirim</option>
                                    <option value="SHIPPED" <?php echo $filterStatus === 'SHIPPED' ? 'selected' : ''; ?>>Dalam Pengiriman</option>
                                    <option value="RECEIVED" <?php echo $filterStatus === 'RECEIVED' ? 'selected' : ''; ?>>Selesai Diterima</option>
                                    <option value="REJECTED" <?php echo $filterStatus === 'REJECTED' ? 'selected' : ''; ?>>Ditolak</option>
                                    <option value="CANCELLED" <?php echo $filterStatus === 'CANCELLED' ? 'selected' : ''; ?>>Dibatalkan</option>
                                </select>
                            </div>
                            <div style="display: flex; gap: 8px;">
                                <button type="submit" class="btn btn-primary">Filter</button>
                                <?php if ($filterResellerId !== null || $filterStatus !== ''): ?>
                                    <a href="reseller_po.php" class="btn btn-secondary">Reset</a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Table POs -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Daftar Purchase Order Konsinyasi (<?php echo count($allPOs); ?>)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>No. PO</th>
                                    <th>Tanggal</th>
                                    <th>Reseller</th>
                                    <th style="text-align: right;">Total Qty</th>
                                    <th style="text-align: right;">Est. Nilai Dasar</th>
                                    <th>Status</th>
                                    <th>Catatan</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($allPOs)): ?>
                                    <tr>
                                        <td colspan="8" class="empty-state">Tidak ada Purchase Order ditemukan.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($allPOs as $po): ?>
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
                                            <td>
                                                <div style="font-weight: 700;"><?php echo e($po['nama_reseller']); ?></div>
                                                <span class="text-muted"><?php echo e($po['kode_reseller']); ?></span>
                                            </td>
                                            <td style="text-align: right; font-weight: 700;"><?php echo number_format((int)$po['total_items']); ?> <span class="text-muted">botol</span></td>
                                            <td style="text-align: right; font-weight: 600;"><?php echo formatCurrency((float)$po['total_estimated_value']); ?></td>
                                            <td><span class="badge badge-<?php echo $badgeClass; ?>"><?php echo e($po['status']); ?></span></td>
                                            <td class="text-muted" style="max-width: 240px;"><?php echo e($po['catatan'] ?: '—'); ?></td>
                                            <td style="text-align: right;">
                                                <a href="reseller_po.php?view_po=<?php echo (int)$po['id']; ?>#detailPoCard" class="btn btn-secondary btn-sm">Detail & Proses</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- DETAIL PO VIEW -->
                <?php if ($selectedPO): ?>
                <div class="card" id="detailPoCard">
                    <div class="card-top-bar">
                        <h3 class="table-title">
                            Detail PO: <?php echo e($selectedPO['po_no']); ?>
                            <span class="badge badge-primary"><?php echo e($selectedPO['status']); ?></span>
                        </h3>
                        <a href="reseller_po.php" class="btn btn-secondary btn-sm">&times; Tutup Detail</a>
                    </div>
                    <div class="card-body">
                        <div class="dashboard-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); margin-bottom: 20px;">
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Reseller Pemesan</span></div>
                                <div class="card-value" style="font-size: 18px;"><?php echo e($selectedPO['nama_reseller']); ?></div>
                                <div class="card-subtitle">Telp: <?php echo e($selectedPO['telepon'] ?: '—'); ?></div>
                            </div>
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Total Barang</span></div>
                                <div class="card-value"><?php echo number_format((int)$selectedPO['total_items']); ?> <span style="font-size: 14px; font-weight: 500; color: var(--text-secondary);">botol</span></div>
                                <div class="card-subtitle">Tanggal: <?php echo date('d M Y, H:i', strtotime($selectedPO['created_at'])); ?></div>
                            </div>
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Estimasi Nilai Dasar Owner</span></div>
                                <div class="card-value" style="font-size: 20px; color: var(--primary-accent);"><?php echo formatCurrency((float)$selectedPO['total_estimated_value']); ?></div>
                                <div class="card-subtitle">Tagihan timbul setelah terjual</div>
                            </div>
                        </div>

                        <h4 style="font-size: 14px; font-weight: 700; margin-bottom: 12px;">Item Produk Yang Diminta</h4>
                        <div class="table-responsive" style="margin-bottom: 24px; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Produk</th>
                                        <th>Ukuran</th>
                                        <th style="text-align: right;">Harga Dasar Snapshot</th>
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

                        <div style="border-top: 1px solid var(--border-color); padding-top: 20px;">
                            <h4 style="font-size: 14px; font-weight: 700; margin-bottom: 14px;">Tindakan Operasional Owner</h4>
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px;">
                                <?php if (in_array($selectedPO['status'], ['SUBMITTED', 'DRAFT'], true)): ?>
                                    <form method="POST" data-confirm="Setujui Purchase Order ini dan alokasikan stok pusat?">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="po_id" value="<?php echo (int)$selectedPO['id']; ?>">
                                        <div class="form-group">
                                            <label>Catatan Persetujuan (Opsional)</label>
                                            <input type="text" name="notes" placeholder="Catatan persetujuan...">
                                        </div>
                                        <button type="submit" class="btn btn-success btn-full">✓ Setujui & Alokasikan Stok</button>
                                    </form>

                                    <form method="POST" data-confirm="Tolak Purchase Order ini?">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="reject">
                                        <input type="hidden" name="po_id" value="<?php echo (int)$selectedPO['id']; ?>">
                                        <div class="form-group">
                                            <label>Alasan Penolakan *</label>
                                            <input type="text" name="reason" placeholder="Alasan penolakan..." required>
                                        </div>
                                        <button type="submit" class="btn btn-danger btn-full">✗ Tolak Permintaan</button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($selectedPO['status'] === 'APPROVED'): ?>
                                    <form method="POST" data-confirm="Kirimkan barang konsinyasi ke alamat reseller?">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="ship">
                                        <input type="hidden" name="po_id" value="<?php echo (int)$selectedPO['id']; ?>">
                                        <div class="form-group">
                                            <label>No. Resi / Kurir / Ekspedisi</label>
                                            <input type="text" name="shipping_notes" placeholder="Misal: JNE REG - JNE123456">
                                        </div>
                                        <button type="submit" class="btn btn-primary btn-full">Proses Pengiriman (SHIPPED)</button>
                                    </form>
                                <?php endif; ?>

                                <?php if (in_array($selectedPO['status'], ['SUBMITTED', 'APPROVED', 'PREPARING', 'SHIPPED'], true)): ?>
                                    <form method="POST" data-confirm="Batalkan PO ini? Seluruh stok teralokasi akan dikembalikan ke pusat.">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="cancel">
                                        <input type="hidden" name="po_id" value="<?php echo (int)$selectedPO['id']; ?>">
                                        <div class="form-group">
                                            <label>Alasan Pembatalan *</label>
                                            <input type="text" name="reason" placeholder="Alasan pembatalan..." required>
                                        </div>
                                        <button type="submit" class="btn btn-outline-danger btn-full">Batalkan PO</button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($selectedPO['status'] === 'RECEIVED'): ?>
                                    <div class="alert alert-success" style="margin-bottom: 0; grid-column: 1 / -1;">
                                        ✓ Barang telah diterima oleh Reseller pada <?php echo date('d/m/Y H:i', strtotime($selectedPO['received_at'])); ?> dan masuk ke etalase konsinyasi mereka.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>
</html>
