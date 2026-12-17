<?php
declare(strict_types=1);

require_once 'config/config.php';
$resellerId = requireActiveReseller();

$database = new Database();
$db = $database->getConnection();

$invModel = new ResellerInvoice($db);
$payModel = new ResellerPayment($db);
$resellerModel = new Reseller($db);
$user_name = $_SESSION['nama_lengkap'] ?? 'Reseller Partner';

$filterStatus = sanitizeInput($_GET['status'] ?? '');

$invoices = $invModel->getAllInvoices($resellerId, $filterStatus);
$payments = $payModel->getAllPayments($resellerId);
$finSummary = $resellerModel->getFinancialSummary($resellerId);

$totalTagihan = (float)$finSummary['total_tagihan'];
$totalDibayar = (float)$finSummary['total_dibayar'];
$sisaTagihan = (float)$finSummary['sisa_tagihan'];

$viewInvId = (int)($_GET['view_invoice'] ?? 0);
$selectedInvoice = $viewInvId > 0 ? $invModel->getInvoiceById($viewInvId, $resellerId) : null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tagihan & Pembayaran Saya — <?php echo APP_NAME; ?></title>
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
                        <h1>Tagihan & Riwayat Pembayaran</h1>
                        <p>Kewajiban setoran hasil penjualan konsinyasi dan status pelunasan Anda</p>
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
                <section class="kpi-grid" style="grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));">
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-products">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Total Kewajiban Aktif</span>
                            <span class="kpi-value kpi-value-currency"><?php echo formatCurrency($totalTagihan); ?></span>
                            <span class="kpi-status safe">Timbul dari produk terjual</span>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-sales">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Total Telah Disetor</span>
                            <span class="kpi-value kpi-value-currency" style="color: var(--success);"><?php echo formatCurrency($totalDibayar); ?></span>
                            <span class="kpi-status safe">Diverifikasi Owner</span>
                        </div>
                    </div>
                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-bulk">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Sisa Tagihan Berjalan</span>
                            <span class="kpi-value kpi-value-currency" style="color: <?php echo $sisaTagihan > 0 ? 'var(--warning)' : 'var(--success)'; ?>;"><?php echo formatCurrency($sisaTagihan); ?></span>
                            <span class="kpi-status <?php echo $sisaTagihan > 0 ? 'warning' : 'safe'; ?>">
                                <?php echo $sisaTagihan <= 0 ? 'Tidak ada tunggakan' : 'Perlu disetor ke Owner'; ?>
                            </span>
                        </div>
                    </div>
                </section>

                <div class="alert alert-info" style="display: block;">
                    <div style="font-weight: 700; margin-bottom: 6px;">Informasi Rekening Penyetoran Hasil Konsinyasi</div>
                    <div style="margin-bottom: 6px;">Silakan setorkan hasil penjualan konsinyasi (berdasarkan harga dasar Owner) ke rekening resmi:</div>
                    <div style="display: flex; gap: 20px; flex-wrap: wrap;">
                        <div><strong>Bank BCA:</strong> <code>678.5242.2525</code> a.n. Encang Wahyudin</div>
                        <div><strong>Bank Mandiri:</strong> <code>17300.2286.3592</code> a.n. Encang Wahyudin</div>
                    </div>
                </div>

                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Daftar Tagihan Konsinyasi Saya (<?php echo count($invoices); ?>)</span>
                        <form method="GET" style="display: flex; gap: 8px; align-items: center;">
                            <select name="status" data-autosubmit style="width: auto; padding: 6px 10px;">
                                <option value="">Semua Status</option>
                                <option value="UNPAID" <?php echo $filterStatus === 'UNPAID' ? 'selected' : ''; ?>>Belum Lunas (UNPAID)</option>
                                <option value="PARTIALLY_PAID" <?php echo $filterStatus === 'PARTIALLY_PAID' ? 'selected' : ''; ?>>Sebagian (PARTIALLY_PAID)</option>
                                <option value="PAID" <?php echo $filterStatus === 'PAID' ? 'selected' : ''; ?>>Lunas (PAID)</option>
                                <option value="CANCELLED" <?php echo $filterStatus === 'CANCELLED' ? 'selected' : ''; ?>>Dibatalkan (CANCELLED)</option>
                            </select>
                        </form>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>No. Invoice</th>
                                    <th>Tanggal</th>
                                    <th>Ref. Penjualan</th>
                                    <th style="text-align: right;">Kewajiban Setoran</th>
                                    <th style="text-align: right;">Sudah Dibayar</th>
                                    <th style="text-align: right;">Sisa Kewajiban</th>
                                    <th>Status</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($invoices)): ?>
                                    <tr><td colspan="8" class="empty-state">Tidak ada tagihan konsinyasi ditemukan.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($invoices as $inv): ?>
                                        <?php
                                        $badgeClass = match($inv['status']) {
                                            'PAID' => 'success',
                                            'PARTIALLY_PAID' => 'warning',
                                            'UNPAID', 'CANCELLED' => 'danger',
                                            default => 'secondary'
                                        };
                                        ?>
                                        <tr>
                                            <td><code style="font-weight: 700; color: var(--primary-accent);"><?php echo e($inv['invoice_no']); ?></code></td>
                                            <td class="text-muted"><?php echo date('d/m/Y H:i', strtotime($inv['created_at'])); ?></td>
                                            <td><code><?php echo e($inv['sale_no']); ?></code></td>
                                            <td style="text-align: right; font-weight: 700;"><?php echo formatCurrency((float)$inv['amount']); ?></td>
                                            <td style="text-align: right; color: var(--success);"><?php echo formatCurrency((float)$inv['paid_amount']); ?></td>
                                            <td style="text-align: right; font-weight: 700; color: <?php echo $inv['status'] === 'CANCELLED' ? 'var(--text-muted)' : 'var(--warning)'; ?>;"><?php echo formatCurrency((float)$inv['sisa_tagihan']); ?></td>
                                            <td><span class="badge badge-<?php echo $badgeClass; ?>"><?php echo e($inv['status']); ?></span></td>
                                            <td style="text-align: right;">
                                                <a href="reseller_tagihan_saya.php?view_invoice=<?php echo (int)$inv['id']; ?>#detailInvoiceCard" class="btn btn-secondary btn-sm">Rincian</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Riwayat Pembayaran & Setoran Yang Diterima Owner (<?php echo count($payments); ?>)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>No. Pembayaran</th>
                                    <th>Tanggal</th>
                                    <th style="text-align: right;">Nominal Disetor</th>
                                    <th>Metode</th>
                                    <th>Referensi</th>
                                    <th>Status</th>
                                    <th>Catatan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($payments)): ?>
                                    <tr><td colspan="7" class="empty-state">Belum ada catatan pembayaran yang diterima.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($payments as $pay):
                                        $payStatus = $pay['status'] ?? 'ACTIVE';
                                        $isVoid = ($payStatus === 'VOID');
                                    ?>
                                        <tr>
                                            <td><code><?php echo e($pay['payment_no']); ?></code></td>
                                            <td class="text-muted"><?php echo date('d/m/Y', strtotime($pay['payment_date'])); ?></td>
                                            <td style="text-align: right; font-weight: 700; color: <?php echo $isVoid ? 'var(--text-muted)' : 'var(--success)'; ?>; <?php echo $isVoid ? 'text-decoration: line-through;' : ''; ?>">
                                                <?php echo formatCurrency((float)$pay['amount']); ?>
                                            </td>
                                            <td><span class="badge badge-outline"><?php echo e($pay['payment_method']); ?></span></td>
                                            <td><code><?php echo e($pay['reference_no'] ?: '—'); ?></code></td>
                                            <td><span class="badge badge-<?php echo $isVoid ? 'danger' : 'success'; ?>"><?php echo e($payStatus); ?></span></td>
                                            <td class="text-muted"><?php echo e($isVoid ? ('Void: ' . ($pay['void_reason'] ?: '—')) : ($pay['catatan'] ?: '—')); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <?php if ($selectedInvoice): ?>
                <div class="card" id="detailInvoiceCard">
                    <div class="card-top-bar">
                        <h3 class="table-title">Rincian Tagihan: <?php echo e($selectedInvoice['invoice_no']); ?></h3>
                        <a href="reseller_tagihan_saya.php" class="btn btn-secondary btn-sm">&times; Tutup Rincian</a>
                    </div>
                    <div class="card-body">
                        <div class="dashboard-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); margin-bottom: 20px;">
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Total Kewajiban Setoran</span></div>
                                <div class="card-value" style="font-size: 20px;"><?php echo formatCurrency((float)$selectedInvoice['amount']); ?></div>
                            </div>
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Sudah Disetorkan</span></div>
                                <div class="card-value" style="font-size: 20px; color: var(--success);"><?php echo formatCurrency((float)$selectedInvoice['paid_amount']); ?></div>
                            </div>
                            <div class="dashboard-card">
                                <div class="card-header"><span class="card-title">Sisa Tunggakan</span></div>
                                <div class="card-value" style="font-size: 20px; color: var(--warning);">
                                    <?php echo formatCurrency($selectedInvoice['status'] === 'CANCELLED' ? 0 : ((float)$selectedInvoice['amount'] - (float)$selectedInvoice['paid_amount'])); ?>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive" style="margin-bottom: 20px; border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Produk</th>
                                        <th>Ukuran</th>
                                        <th style="text-align: right;">Qty Terjual</th>
                                        <th style="text-align: right;">Harga Dasar</th>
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
                            <h4 style="font-size: 14px; font-weight: 700; margin-bottom: 12px;">Alokasi Pelunasan</h4>
                            <div class="table-responsive" style="border: 1px solid var(--border-color); border-radius: var(--radius-md);">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>No. Pembayaran</th>
                                            <th>Tanggal</th>
                                            <th>Metode</th>
                                            <th>Status</th>
                                            <th style="text-align: right;">Jumlah Alokasi</th>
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
                                                <td><span class="badge badge-<?php echo $alVoid ? 'danger' : 'success'; ?>"><?php echo e($al['payment_status'] ?? 'ACTIVE'); ?></span></td>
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
</body>
</html>
