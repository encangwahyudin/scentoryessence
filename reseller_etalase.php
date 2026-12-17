<?php
declare(strict_types=1);

require_once 'config/config.php';
$resellerId = requireActiveReseller();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { requireCsrfToken(); }

$database = new Database();
$db = $database->getConnection();

$rpModel = new ResellerProduct($db);
$user_name = $_SESSION['nama_lengkap'] ?? 'Reseller Partner';

$message = '';
$message_type = '';

// Handle Price Proposal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'propose_price') {
    $productId = (int)($_POST['product_id'] ?? 0);
    $hargaDiajukan = (float)($_POST['harga_diajukan'] ?? 0);
    $alasan = sanitizeInput($_POST['alasan'] ?? '');

    if ($productId > 0 && $hargaDiajukan > 0) {
        $cur = $rpModel->getProductForReseller($resellerId, $productId, true);
        if (!$cur) {
            $message = 'Produk aktif tidak ditemukan di etalase Anda!';
            $message_type = 'error';
        } elseif ($hargaDiajukan < (float)$cur['harga_dasar']) {
            $message = 'Harga yang diajukan tidak boleh lebih rendah dari harga dasar Owner (' . formatCurrency((float)$cur['harga_dasar']) . ')!';
            $message_type = 'error';
        } else {
            if ($rpModel->proposePriceChange($resellerId, $productId, $hargaDiajukan, $alasan)) {
                logAction('Pengajuan Harga Reseller', "Reseller {$resellerId} mengajukan harga produk {$productId} menjadi {$hargaDiajukan}", $db);
                $message = 'Pengajuan perubahan harga berhasil dikirim dan menunggu persetujuan Owner!';
                $message_type = 'success';
            } else {
                $message = 'Gagal mengajukan perubahan harga!';
                $message_type = 'error';
            }
        }
    } else {
        $message = 'Nominal harga yang diajukan tidak valid!';
        $message_type = 'error';
    }
}

$etalase = $rpModel->getResellerEtalase($resellerId, true);

$myProposals = $db->prepare("
    SELECT rpp.*, p.name as product_name
    FROM reseller_price_proposals rpp
    JOIN products p ON rpp.product_id = p.id
    WHERE rpp.reseller_id = :rid
    ORDER BY rpp.id DESC
");
$myProposals->execute([':rid' => $resellerId]);
$proposalsList = $myProposals->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Etalase Produk Saya — <?php echo APP_NAME; ?></title>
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
                        <h1>Etalase Produk & Harga Jual</h1>
                        <p>Katalog parfum terotorisasi, stok konsinyasi fisik, dan pengajuan penyesuaian harga</p>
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
                        <span class="table-title">Katalog Produk Terotorisasi (<?php echo count($etalase); ?>)</span>
                        <a href="reseller_po_saya.php" class="btn btn-primary btn-sm">+ Ajukan Permintaan Stok (PO)</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Nama Produk</th>
                                    <th>Ukuran</th>
                                    <th style="text-align: right;">Stok Siap Jual</th>
                                    <th style="text-align: right;">Dalam Pengiriman</th>
                                    <th style="text-align: right;">Harga Dasar Owner</th>
                                    <th style="text-align: right;">Harga Jual Resmi</th>
                                    <th style="text-align: right;">Margin Anda</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($etalase)): ?>
                                    <tr><td colspan="8" class="empty-state">Belum ada produk yang diotorisasi oleh Owner untuk akun Anda.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($etalase as $item): ?>
                                        <tr>
                                            <td>
                                                <div style="font-weight: 700;"><?php echo e($item['product_name']); ?></div>
                                                <?php if (!empty($item['deskripsi'])): ?>
                                                    <div class="text-muted"><?php echo e($item['deskripsi']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo formatQty($item['size_ml']); ?> ml</td>
                                            <td style="text-align: right;">
                                                <span class="stock-status-pill <?php echo (int)$item['stock_consignment'] > 0 ? 'safe' : 'critical'; ?>">
                                                    <span class="stock-dot"></span>
                                                    <?php echo number_format((int)$item['stock_consignment']); ?> pcs
                                                </span>
                                            </td>
                                            <td style="text-align: right;"><?php echo number_format((int)$item['stock_allocated']); ?> pcs</td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$item['harga_dasar']); ?></td>
                                            <td style="text-align: right; font-weight: 700; color: var(--primary-accent);"><?php echo formatCurrency((float)$item['harga_jual']); ?></td>
                                            <td style="text-align: right; font-weight: 700; color: var(--success);">+<?php echo formatCurrency((float)$item['reseller_margin']); ?></td>
                                            <td style="text-align: right;">
                                                <button type="button" class="btn btn-sm btn-secondary"
                                                    data-action="open-propose"
                                                    data-pid="<?php echo (int)$item['product_id']; ?>"
                                                    data-name="<?php echo e($item['product_name']); ?>"
                                                    data-dasar="<?php echo (float)$item['harga_dasar']; ?>"
                                                    data-jual="<?php echo (float)$item['harga_jual']; ?>">
                                                    Ajukan Ubah Harga
                                                </button>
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
                        <span class="table-title">Riwayat Pengajuan Perubahan Harga (<?php echo count($proposalsList); ?>)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Produk</th>
                                    <th style="text-align: right;">Harga Lama</th>
                                    <th style="text-align: right;">Harga Diajukan</th>
                                    <th>Alasan</th>
                                    <th>Status</th>
                                    <th>Catatan Owner</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($proposalsList)): ?>
                                    <tr><td colspan="7" class="empty-state">Belum ada riwayat pengajuan harga.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($proposalsList as $pr): ?>
                                        <?php
                                        $badgeClass = match($pr['status']) {
                                            'approved' => 'success',
                                            'rejected' => 'danger',
                                            default => 'warning'
                                        };
                                        ?>
                                        <tr>
                                            <td class="text-muted"><?php echo date('d/m/Y H:i', strtotime($pr['created_at'])); ?></td>
                                            <td style="font-weight: 700;"><?php echo e($pr['product_name']); ?></td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$pr['harga_lama']); ?></td>
                                            <td style="text-align: right; font-weight: 700; color: var(--primary-accent);"><?php echo formatCurrency((float)$pr['harga_diajukan']); ?></td>
                                            <td class="text-muted"><?php echo e($pr['alasan'] ?: '—'); ?></td>
                                            <td><span class="badge badge-<?php echo $badgeClass; ?>"><?php echo strtoupper(e($pr['status'])); ?></span></td>
                                            <td class="text-muted"><?php echo e($pr['owner_notes'] ?: '—'); ?></td>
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

    <!-- MODAL PENGAJUAN HARGA -->
    <div id="proposeModal" class="modal-overlay">
        <div class="modal-content" style="max-width: 520px;">
            <div class="modal-header">
                <h3>Pengajuan Perubahan Harga Jual</h3>
                <button type="button" class="modal-close" data-action="close-modal" data-target="proposeModal">&times;</button>
            </div>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="propose_price">
                <input type="hidden" name="product_id" id="propProductId">
                <div class="modal-body">
                    <div class="form-group">
                        <label>Nama Produk</label>
                        <input type="text" id="propProductName" readonly>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Harga Dasar Owner</label>
                            <input type="text" id="propHargaDasar" readonly>
                        </div>
                        <div class="form-group">
                            <label>Harga Jual Saat Ini</label>
                            <input type="text" id="propHargaJualCur" readonly>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Harga Jual Baru Yang Diajukan (Rp) *</label>
                        <input type="number" step="0.01" min="1" name="harga_diajukan" id="propHargaDiajukan" required>
                        <span class="hint">Harga baru tidak boleh lebih rendah dari harga dasar Owner.</span>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Alasan Perubahan Harga *</label>
                        <textarea name="alasan" rows="3" required placeholder="Contoh: Menyesuaikan daya beli pasar lokal / biaya promosi..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-modal" data-target="proposeModal">Batal</button>
                    <button type="submit" class="btn btn-primary">Kirim Pengajuan</button>
                </div>
            </form>
        </div>
    </div>

    <script nonce="<?php echo cspNonce(); ?>">
    document.addEventListener('click', function(e) {
        var proposeBtn = e.target.closest ? e.target.closest('[data-action="open-propose"]') : null;
        if (proposeBtn) {
            e.preventDefault();
            var dasar = parseFloat(proposeBtn.getAttribute('data-dasar') || '0');
            var jual = parseFloat(proposeBtn.getAttribute('data-jual') || '0');
            document.getElementById('propProductId').value = proposeBtn.getAttribute('data-pid');
            document.getElementById('propProductName').value = proposeBtn.getAttribute('data-name');
            document.getElementById('propHargaDasar').value = 'Rp ' + dasar.toLocaleString('id-ID');
            document.getElementById('propHargaJualCur').value = 'Rp ' + jual.toLocaleString('id-ID');
            document.getElementById('propHargaDiajukan').value = jual;
            document.getElementById('propHargaDiajukan').min = dasar;
            if (window.scentoryOpenModal) window.scentoryOpenModal('proposeModal');
        }
    });
    </script>
</body>
</html>
