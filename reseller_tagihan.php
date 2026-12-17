<?php
declare(strict_types=1);

require_once 'config/config.php';
requireRole(['admin']);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { requireCsrfToken(); }

$database = new Database();
$db = $database->getConnection();

$invModel = new ResellerInvoice($db);
$payModel = new ResellerPayment($db);
$saleModel = new ResellerSale($db);
$resellerModel = new Reseller($db);

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'Admin');

$message = '';
$message_type = '';

$userId = (int)($_SESSION['user_id'] ?? 1);

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = sanitizeInput($_POST['action']);

    if ($action === 'record_payment') {
        $resellerId = (int)($_POST['reseller_id'] ?? 0);
        $amount = (float)($_POST['amount'] ?? 0);
        $method = sanitizeInput($_POST['payment_method'] ?? 'Transfer Bank');
        $date = sanitizeInput($_POST['payment_date'] ?? date('Y-m-d'));
        $ref = sanitizeInput($_POST['reference_no'] ?? '');
        $notes = sanitizeInput($_POST['catatan'] ?? '');

        if ($resellerId > 0 && $amount > 0) {
            $paymentId = $payModel->recordPayment($resellerId, $amount, $method, $date, $ref ?: null, $notes, null, $userId);
            if ($paymentId) {
                logAction('Catat Pembayaran Reseller', "Pembayaran ID {$paymentId} sejumlah " . formatCurrency($amount) . " untuk Reseller ID {$resellerId}", $db);
                $message = "Pembayaran sebesar " . formatCurrency($amount) . " berhasil dicatat dan dialokasikan ke tagihan konsinyasi!";
                $message_type = 'success';
            } else {
                $message = $payModel->getLastError() ?: 'Gagal mencatat pembayaran!';
                $message_type = 'error';
            }
        } else {
            $message = 'Nominal pembayaran atau reseller tidak valid!';
            $message_type = 'error';
        }
    } elseif ($action === 'void_payment') {
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        $reason = sanitizeInput($_POST['void_reason'] ?? '');
        if ($paymentId > 0 && $reason !== '') {
            if ($payModel->voidPayment($paymentId, $userId, $reason)) {
                logAction('Void Pembayaran Reseller', "Pembayaran ID {$paymentId} di-void. Alasan: {$reason}", $db);
                $message = "Pembayaran berhasil di-VOID! Riwayat tetap tersimpan dan saldo tagihan terkait telah disesuaikan.";
                $message_type = 'info';
            } else {
                $message = $payModel->getLastError() ?: 'Gagal melakukan void pembayaran.';
                $message_type = 'error';
            }
        } else {
            $message = 'Alasan void pembayaran wajib diisi!';
            $message_type = 'error';
        }
    } elseif ($action === 'cancel_sale_admin') {
        $saleId = (int)($_POST['sale_id'] ?? 0);
        $reason = sanitizeInput($_POST['cancel_reason'] ?? '');
        if ($saleId > 0 && $reason !== '') {
            if ($saleModel->cancelSale($saleId, $userId, $reason, null, true)) {
                logAction('Batal Penjualan Reseller (Admin)', "Penjualan ID {$saleId} dibatalkan beserta void pembayaran terkait. Alasan: {$reason}", $db);
                $message = 'Transaksi penjualan reseller berhasil dibatalkan! Pembayaran terkait (jika ada) di-void, tagihan dibatalkan, dan stok konsinyasi dikembalikan.';
                $message_type = 'info';
            } else {
                $message = $saleModel->getLastError() ?: 'Gagal membatalkan transaksi penjualan.';
                $message_type = 'error';
            }
        } else {
            $message = 'Alasan pembatalan transaksi wajib diisi!';
            $message_type = 'error';
        }
    }
}

// Filters
$filterResellerId = isset($_GET['reseller_id']) && $_GET['reseller_id'] !== '' ? (int)$_GET['reseller_id'] : null;
$filterStatus = sanitizeInput($_GET['status'] ?? '');

$invoices = $invModel->getAllInvoices($filterResellerId, $filterStatus);
$payments = $payModel->getAllPayments($filterResellerId);
$allResellers = $resellerModel->getAll('', '');

// Metrics: ONLY include non-CANCELLED invoices in active receivables & totals!
$activeInvoices = array_filter($invoices, static fn($inv) => ($inv['status'] ?? '') !== 'CANCELLED');
$totalTagihanAll = array_sum(array_map(static fn($inv) => (float)$inv['amount'], $activeInvoices));
$totalPaidAll = array_sum(array_map(static fn($inv) => (float)$inv['paid_amount'], $activeInvoices));
$totalSisaAll = max(0.0, $totalTagihanAll - $totalPaidAll);

// Invoice detail view
$viewInvId = (int)($_GET['view_invoice'] ?? 0);
$selectedInvoice = $viewInvId > 0 ? $invModel->getInvoiceById($viewInvId) : null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tagihan & Pembayaran Konsinyasi — <?php echo APP_NAME; ?></title>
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
                        <h1>Tagihan & Pembayaran Konsinyasi</h1>
                        <p>Rekonsiliasi tagihan setoran reseller, pencatatan pembayaran, dan void transaksi</p>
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
                <section class="kpi-grid" style="grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));">
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-products">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Total Tagihan Aktif</span>
                            <span class="kpi-value kpi-value-currency"><?php echo formatCurrency($totalTagihanAll); ?></span>
                            <span class="kpi-status safe">Tidak termasuk invoice dibatalkan</span>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-sales">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Total Pembayaran Diterima</span>
                            <span class="kpi-value kpi-value-currency" style="color: var(--success);"><?php echo formatCurrency($totalPaidAll); ?></span>
                            <span class="kpi-status safe">Terverifikasi aktif pada tagihan</span>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-bulk">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Sisa Piutang Konsinyasi</span>
                            <span class="kpi-value kpi-value-currency" style="color: <?php echo $totalSisaAll > 0 ? 'var(--warning)' : 'var(--success)'; ?>;"><?php echo formatCurrency($totalSisaAll); ?></span>
                            <span class="kpi-status <?php echo $totalSisaAll > 0 ? 'warning' : 'safe'; ?>">
                                <?php echo $totalSisaAll > 0 ? 'Kewajiban berjalan' : 'Semua piutang lunas'; ?>
                            </span>
                        </div>
                    </div>
                </section>

                <!-- Filter & Record Payment Bar -->
                <div class="card">
                    <div class="card-body" style="padding: 16px 20px; display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap;">
                        <form method="GET" action="reseller_tagihan.php" style="display: flex; gap: 12px; align-items: flex-end; flex: 1; min-width: 280px; flex-wrap: wrap;">
                            <div class="form-group" style="flex: 2; min-width: 200px; margin-bottom: 0;">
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
                            <div class="form-group" style="flex: 1; min-width: 180px; margin-bottom: 0;">
                                <label>Status Tagihan</label>
                                <select name="status">
                                    <option value="">Semua Status</option>
                                    <option value="UNPAID" <?php echo $filterStatus === 'UNPAID' ? 'selected' : ''; ?>>Belum Bayar (UNPAID)</option>
                                    <option value="PARTIALLY_PAID" <?php echo $filterStatus === 'PARTIALLY_PAID' ? 'selected' : ''; ?>>Sebagian (PARTIALLY_PAID)</option>
                                    <option value="PAID" <?php echo $filterStatus === 'PAID' ? 'selected' : ''; ?>>Lunas (PAID)</option>
                                    <option value="CANCELLED" <?php echo $filterStatus === 'CANCELLED' ? 'selected' : ''; ?>>Dibatalkan (CANCELLED)</option>
                                </select>
                            </div>
                            <div style="display: flex; gap: 8px;">
                                <button type="submit" class="btn btn-secondary">Filter</button>
                                <?php if ($filterResellerId !== null || $filterStatus !== ''): ?>
                                    <a href="reseller_tagihan.php" class="btn btn-secondary">Reset</a>
                                <?php endif; ?>
                            </div>
                        </form>
                        <button type="button" class="btn btn-primary" data-action="open-modal" data-target="recordPaymentModal">
                            <i>+</i> Catat Pembayaran Reseller
                        </button>
                    </div>
                </div>

                <!-- TABLE TAGIHAN -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Tagihan Konsinyasi Reseller (<?php echo count($invoices); ?>)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>No. Invoice</th>
                                    <th>Tanggal</th>
                                    <th>Reseller</th>
                                    <th>Ref. Penjualan</th>
                                    <th style="text-align: right;">Kewajiban Owner</th>
                                    <th style="text-align: right;">Sudah Dibayar</th>
                                    <th style="text-align: right;">Sisa Tagihan</th>
                                    <th>Status</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($invoices)): ?>
                                    <tr>
                                        <td colspan="9" class="empty-state">Tidak ada data tagihan ditemukan.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($invoices as $inv): ?>
                                        <?php
                                        $badgeClass = match($inv['status']) {
                                            'PAID' => 'success',
                                            'PARTIALLY_PAID' => 'warning',
                                            'UNPAID', 'CANCELLED' => 'danger',
                                            default => 'secondary'
                                        };
                                        $isCancelled = ($inv['status'] === 'CANCELLED');
                                        ?>
                                        <tr>
                                            <td><code style="font-weight: 700; color: var(--primary-accent);"><?php echo e($inv['invoice_no']); ?></code></td>
                                            <td class="text-muted"><?php echo date('d/m/Y H:i', strtotime($inv['created_at'])); ?></td>
                                            <td>
                                                <div style="font-weight: 700;"><?php echo e($inv['nama_reseller']); ?></div>
                                                <span class="text-muted"><?php echo e($inv['kode_reseller']); ?></span>
                                            </td>
                                            <td><code><?php echo e($inv['sale_no']); ?></code></td>
                                            <td style="text-align: right; font-weight: 700;"><?php echo formatCurrency((float)$inv['amount']); ?></td>
                                            <td style="text-align: right; color: var(--success);"><?php echo formatCurrency((float)$inv['paid_amount']); ?></td>
                                            <td style="text-align: right; font-weight: 700; color: <?php echo $isCancelled ? 'var(--text-muted)' : 'var(--warning)'; ?>;">
                                                <?php echo formatCurrency((float)$inv['sisa_tagihan']); ?>
                                            </td>
                                            <td><span class="badge badge-<?php echo $badgeClass; ?>"><?php echo e($inv['status']); ?></span></td>
                                            <td style="text-align: right;">
                                                <div class="btn-group" style="justify-content: flex-end;">
                                                    <a href="reseller_tagihan.php?view_invoice=<?php echo (int)$inv['id']; ?>#detailInvoiceSection" class="btn btn-secondary btn-sm">Rincian</a>
                                                    <?php if (!$isCancelled && ($inv['sale_status'] ?? 'completed') === 'completed'): ?>
                                                        <button type="button" class="btn btn-sm btn-danger"
                                                            data-action="open-cancel-sale"
                                                            data-sale-id="<?php echo (int)$inv['sale_id']; ?>"
                                                            data-sale-no="<?php echo e($inv['sale_no']); ?>"
                                                            data-paid="<?php echo (float)$inv['paid_amount']; ?>">
                                                            Batalkan Transaksi
                                                        </button>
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

                <!-- RIWAYAT PEMBAYARAN TABLE -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Riwayat Pembayaran & Setoran Reseller (<?php echo count($payments); ?>)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>No. Pembayaran</th>
                                    <th>Tanggal Bayar</th>
                                    <th>Reseller</th>
                                    <th style="text-align: right;">Nominal</th>
                                    <th>Metode</th>
                                    <th>Referensi</th>
                                    <th>Status</th>
                                    <th>Catatan / Void</th>
                                    <th>Oleh</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($payments)): ?>
                                    <tr>
                                        <td colspan="10" class="empty-state">Belum ada riwayat pembayaran tercatat.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($payments as $pay):
                                        $payStatus = $pay['status'] ?? 'ACTIVE';
                                        $isVoid = ($payStatus === 'VOID');
                                    ?>
                                        <tr>
                                            <td><code style="font-weight: 700;"><?php echo e($pay['payment_no']); ?></code></td>
                                            <td class="text-muted"><?php echo date('d/m/Y', strtotime($pay['payment_date'])); ?></td>
                                            <td>
                                                <div style="font-weight: 700;"><?php echo e($pay['nama_reseller']); ?></div>
                                                <span class="text-muted"><?php echo e($pay['kode_reseller']); ?></span>
                                            </td>
                                            <td style="text-align: right; font-weight: 700; color: <?php echo $isVoid ? 'var(--text-muted)' : 'var(--success)'; ?>; <?php echo $isVoid ? 'text-decoration: line-through;' : ''; ?>">
                                                <?php echo formatCurrency((float)$pay['amount']); ?>
                                            </td>
                                            <td><span class="badge badge-outline"><?php echo e($pay['payment_method']); ?></span></td>
                                            <td><code><?php echo e($pay['reference_no'] ?: '—'); ?></code></td>
                                            <td>
                                                <span class="badge badge-<?php echo $isVoid ? 'danger' : 'success'; ?>">
                                                    <?php echo e($payStatus); ?>
                                                </span>
                                            </td>
                                            <td class="text-muted" style="max-width: 240px;">
                                                <?php if ($isVoid): ?>
                                                    <div style="color: var(--danger);">Void: <?php echo e($pay['void_reason'] ?: '—'); ?></div>
                                                    <?php if (!empty($pay['voided_at'])): ?>
                                                        <div>oleh @<?php echo e($pay['voided_by_name'] ?: 'Admin'); ?> · <?php echo date('d/m/Y H:i', strtotime($pay['voided_at'])); ?></div>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <?php echo e($pay['catatan'] ?: '—'); ?>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-muted">@<?php echo e($pay['creator_name'] ?: 'System'); ?></td>
                                            <td style="text-align: right;">
                                                <?php if (!$isVoid): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-danger"
                                                        data-action="open-void-payment"
                                                        data-payment-id="<?php echo (int)$pay['id']; ?>"
                                                        data-payment-no="<?php echo e($pay['payment_no']); ?>"
                                                        data-amount="<?php echo e(formatCurrency((float)$pay['amount'])); ?>">
                                                        Void
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- DETAIL INVOICE CARD -->
                <?php if ($selectedInvoice): ?>
                <div class="card" id="detailInvoiceSection">
                    <div class="card-top-bar">
                        <h3 class="table-title">
                            Rincian Tagihan: <?php echo e($selectedInvoice['invoice_no']); ?>
                            <span class="badge badge-<?php echo $selectedInvoice['status'] === 'PAID' ? 'success' : ($selectedInvoice['status'] === 'PARTIALLY_PAID' ? 'warning' : 'danger'); ?>"><?php echo e($selectedInvoice['status']); ?></span>
                        </h3>
                        <a href="reseller_tagihan.php" class="btn btn-secondary btn-sm">&times; Tutup Rincian</a>
                    </div>
                    <div class="card-body">
                        <div class="dashboard-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); margin-bottom: 20px;">
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Reseller</span></div>
                                <div class="card-value" style="font-size: 18px;"><?php echo e($selectedInvoice['nama_reseller']); ?></div>
                                <div class="card-subtitle">Telp: <?php echo e($selectedInvoice['telepon'] ?: '—'); ?></div>
                            </div>
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Transaksi Terkait</span></div>
                                <div class="card-value" style="font-size: 18px;"><?php echo e($selectedInvoice['sale_no']); ?></div>
                                <div class="card-subtitle">Pembeli: <?php echo e($selectedInvoice['customer_name']); ?></div>
                            </div>
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Kewajiban Setoran Owner</span></div>
                                <div class="card-value" style="font-size: 20px; color: var(--primary-accent);"><?php echo formatCurrency((float)$selectedInvoice['amount']); ?></div>
                                <div class="card-subtitle">
                                    Sisa: <?php echo formatCurrency($selectedInvoice['status'] === 'CANCELLED' ? 0 : ((float)$selectedInvoice['amount'] - (float)$selectedInvoice['paid_amount'])); ?>
                                </div>
                            </div>
                        </div>

                        <h4 style="font-size: 14px; font-weight: 700; margin-bottom: 12px;">Produk Konsinyasi Yang Terjual</h4>
                        <div class="table-responsive" style="margin-bottom: 24px; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Produk</th>
                                        <th>Ukuran</th>
                                        <th style="text-align: right;">Qty Terjual</th>
                                        <th style="text-align: right;">Harga Dasar Owner</th>
                                        <th style="text-align: right;">Subtotal Setoran</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($selectedInvoice['items'] as $item): ?>
                                        <tr>
                                            <td style="font-weight: 700;"><?php echo e($item['product_name']); ?></td>
                                            <td><?php echo formatQty($item['size_ml']); ?> ml</td>
                                            <td style="text-align: right; font-weight: 700;"><?php echo (int)$item['qty']; ?> pcs</td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$item['harga_dasar_snapshot']); ?></td>
                                            <td style="text-align: right; font-weight: 600;"><?php echo formatCurrency((float)$item['subtotal_owner_share']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if (!empty($selectedInvoice['allocations'])): ?>
                            <h4 style="font-size: 14px; font-weight: 700; margin-bottom: 12px;">Riwayat Alokasi Pembayaran Masuk</h4>
                            <div class="table-responsive" style="border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>No. Pembayaran</th>
                                            <th>Tanggal Bayar</th>
                                            <th>Metode</th>
                                            <th>Referensi</th>
                                            <th>Status</th>
                                            <th style="text-align: right;">Jumlah Dialokasikan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($selectedInvoice['allocations'] as $al):
                                            $alVoid = (($al['payment_status'] ?? 'ACTIVE') === 'VOID');
                                        ?>
                                            <tr>
                                                <td><code><?php echo e($al['payment_no']); ?></code></td>
                                                <td class="text-muted"><?php echo date('d/m/Y', strtotime($al['payment_date'])); ?></td>
                                                <td><?php echo e($al['payment_method']); ?></td>
                                                <td><code><?php echo e($al['reference_no'] ?: '—'); ?></code></td>
                                                <td>
                                                    <span class="badge badge-<?php echo $alVoid ? 'danger' : 'success'; ?>">
                                                        <?php echo e($al['payment_status'] ?? 'ACTIVE'); ?>
                                                    </span>
                                                </td>
                                                <td style="text-align: right; font-weight: 700; color: <?php echo $alVoid ? 'var(--text-muted)' : 'var(--success)'; ?>; <?php echo $alVoid ? 'text-decoration: line-through;' : ''; ?>">
                                                    <?php echo formatCurrency((float)$al['allocated_amount']); ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- MODAL RECORD PAYMENT -->
    <div id="recordPaymentModal" class="modal-overlay">
        <div class="modal-content" style="max-width: 580px;">
            <div class="modal-header">
                <h3>Pencatatan Pembayaran Konsinyasi</h3>
                <button type="button" class="modal-close" data-action="close-modal" data-target="recordPaymentModal">&times;</button>
            </div>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="record_payment">
                <div class="modal-body">
                    <div class="form-group">
                        <label>Mitra Reseller *</label>
                        <select name="reseller_id" required>
                            <option value="">-- Pilih Reseller --</option>
                            <?php foreach ($allResellers as $r): ?>
                                <?php if ((float)$r['sisa_tagihan'] <= 0 && $r['status'] !== 'active') continue; ?>
                                <option value="<?php echo (int)$r['id']; ?>">
                                    <?php echo e($r['nama_reseller']); ?> (Sisa Piutang: <?php echo formatCurrency((float)$r['sisa_tagihan']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nominal Pembayaran (Rp) *</label>
                            <input type="number" step="0.01" min="1" name="amount" required placeholder="Contoh: 500000">
                        </div>
                        <div class="form-group">
                            <label>Metode Pembayaran</label>
                            <select name="payment_method">
                                <option value="Transfer Bank BCA">Transfer Bank BCA</option>
                                <option value="Transfer Bank Mandiri">Transfer Bank Mandiri</option>
                                <option value="Transfer Bank BNI / BRI">Transfer Bank BNI / BRI</option>
                                <option value="QRIS / E-Wallet">QRIS / E-Wallet</option>
                                <option value="Tunai / Cash">Tunai / Cash</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Tanggal Pembayaran *</label>
                            <input type="date" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>No. Referensi / Resi Transfer</label>
                            <input type="text" name="reference_no" placeholder="Contoh: TRX123456789">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Catatan Pembayaran</label>
                        <textarea name="catatan" rows="2" placeholder="Catatan internal..."></textarea>
                    </div>
                    <div class="alert alert-info" style="margin-bottom: 0;">
                        Pembayaran dialokasikan otomatis ke tagihan aktif tertua (FIFO) dan tidak dapat melebihi total sisa piutang aktif.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-modal" data-target="recordPaymentModal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Pembayaran</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL VOID PAYMENT -->
    <div id="voidPaymentModal" class="modal-overlay">
        <div class="modal-content" style="max-width: 480px;">
            <div class="modal-header">
                <h3>Void Pembayaran Konsinyasi</h3>
                <button type="button" class="modal-close" data-action="close-modal" data-target="voidPaymentModal">&times;</button>
            </div>
            <form method="POST" data-confirm="Yakin ingin me-VOID pembayaran ini? Saldo tagihan terkait akan dikembalikan menjadi belum lunas.">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="void_payment">
                <input type="hidden" name="payment_id" id="voidPaymentId">
                <div class="modal-body">
                    <div class="alert alert-warning">
                        Anda akan me-void pembayaran <strong id="voidPaymentLabel"></strong>. Riwayat pembayaran tidak dihapus dan tetap tercatat sebagai <strong>VOID</strong> di audit sistem.
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="voidReasonInput">Alasan Void Pembayaran *</label>
                        <textarea id="voidReasonInput" name="void_reason" rows="3" required placeholder="Contoh: Salah nominal transfer / pembatalan transaksi terkait..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-modal" data-target="voidPaymentModal">Batal</button>
                    <button type="submit" class="btn btn-danger">Konfirmasi Void Pembayaran</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL CANCEL PAID SALE (ADMIN) -->
    <div id="cancelSaleModal" class="modal-overlay">
        <div class="modal-content" style="max-width: 500px;">
            <div class="modal-header">
                <h3>Batalkan Transaksi Penjualan Reseller</h3>
                <button type="button" class="modal-close" data-action="close-modal" data-target="cancelSaleModal">&times;</button>
            </div>
            <form method="POST" data-confirm="Batalkan transaksi penjualan ini? Stok konsinyasi akan dikembalikan ke etalase reseller.">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="cancel_sale_admin">
                <input type="hidden" name="sale_id" id="cancelSaleId">
                <div class="modal-body">
                    <div class="alert alert-warning" id="cancelSaleWarning">
                        Transaksi <strong id="cancelSaleNoLabel"></strong> akan dibatalkan, invoice menjadi <strong>CANCELLED</strong>, dan stok dikembalikan ke reseller.
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="cancelSaleReason">Alasan Pembatalan *</label>
                        <textarea id="cancelSaleReason" name="cancel_reason" rows="3" required placeholder="Contoh: Retur pelanggan / kesalahan input kasir reseller..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-modal" data-target="cancelSaleModal">Tutup</button>
                    <button type="submit" class="btn btn-danger">Batalkan Transaksi & Void Pembayaran</button>
                </div>
            </form>
        </div>
    </div>

    <script nonce="<?php echo cspNonce(); ?>">
    document.addEventListener('click', function(e) {
        var voidBtn = e.target.closest ? e.target.closest('[data-action="open-void-payment"]') : null;
        if (voidBtn) {
            e.preventDefault();
            document.getElementById('voidPaymentId').value = voidBtn.getAttribute('data-payment-id');
            document.getElementById('voidPaymentLabel').textContent = voidBtn.getAttribute('data-payment-no') + ' (' + voidBtn.getAttribute('data-amount') + ')';
            document.getElementById('voidReasonInput').value = '';
            if (window.scentoryOpenModal) window.scentoryOpenModal('voidPaymentModal');
            return;
        }
        var cancelBtn = e.target.closest ? e.target.closest('[data-action="open-cancel-sale"]') : null;
        if (cancelBtn) {
            e.preventDefault();
            var paid = parseFloat(cancelBtn.getAttribute('data-paid') || '0');
            var saleNo = cancelBtn.getAttribute('data-sale-no');
            document.getElementById('cancelSaleId').value = cancelBtn.getAttribute('data-sale-id');
            document.getElementById('cancelSaleNoLabel').textContent = saleNo;
            var warnEl = document.getElementById('cancelSaleWarning');
            warnEl.textContent = '';
            warnEl.appendChild(document.createTextNode('Transaksi '));
            var strongNo = document.createElement('strong');
            strongNo.textContent = saleNo;
            warnEl.appendChild(strongNo);
            if (paid > 0) {
                warnEl.appendChild(document.createTextNode(' sudah memiliki pembayaran aktif sebesar '));
                var strongPaid = document.createElement('strong');
                strongPaid.textContent = 'Rp ' + paid.toLocaleString('id-ID');
                warnEl.appendChild(strongPaid);
                warnEl.appendChild(document.createTextNode('. Pembatalan ini akan otomatis me-VOID pembayaran terkait tanpa menghapus riwayat, membatalkan invoice, dan mengembalikan stok konsinyasi reseller.'));
            } else {
                warnEl.appendChild(document.createTextNode(' akan dibatalkan, invoice menjadi CANCELLED, dan stok konsinyasi akan dikembalikan ke reseller.'));
            }
            document.getElementById('cancelSaleReason').value = '';
            if (window.scentoryOpenModal) window.scentoryOpenModal('cancelSaleModal');
        }
    });
    </script>
</body>
</html>
