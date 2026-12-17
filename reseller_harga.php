<?php
declare(strict_types=1);

require_once 'config/config.php';
requireRole(['admin']);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { requireCsrfToken(); }

$database = new Database();
$db = $database->getConnection();

$rpModel = new ResellerProduct($db);

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'Admin');

$message = '';
$message_type = '';

$userId = (int)($_SESSION['user_id'] ?? 1);

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = sanitizeInput($_POST['action']);

    if ($action === 'approve_proposal') {
        $proposalId = (int)($_POST['proposal_id'] ?? 0);
        $notes = sanitizeInput($_POST['owner_notes'] ?? 'Disetujui oleh Owner');
        if ($proposalId > 0 && $rpModel->reviewPriceProposal($proposalId, true, $userId, $notes)) {
            logAction('Approve Proposal Harga Reseller', "Proposal ID {$proposalId} disetujui", $db);
            $message = 'Pengajuan perubahan harga berhasil disetujui dan harga jual telah diperbarui!';
            $message_type = 'success';
        } else {
            $message = $rpModel->getLastError() ?: 'Gagal memproses persetujuan harga.';
            $message_type = 'error';
        }
    } elseif ($action === 'reject_proposal') {
        $proposalId = (int)($_POST['proposal_id'] ?? 0);
        $notes = sanitizeInput($_POST['owner_notes'] ?? 'Ditolak oleh Owner');
        if ($proposalId > 0 && $rpModel->reviewPriceProposal($proposalId, false, $userId, $notes)) {
            logAction('Reject Proposal Harga Reseller', "Proposal ID {$proposalId} ditolak: {$notes}", $db);
            $message = 'Pengajuan perubahan harga telah ditolak.';
            $message_type = 'info';
        } else {
            $message = $rpModel->getLastError() ?: 'Gagal menolak pengajuan harga.';
            $message_type = 'error';
        }
    } elseif ($action === 'quick_update_price') {
        $resellerId = (int)($_POST['reseller_id'] ?? 0);
        $productId = (int)($_POST['product_id'] ?? 0);
        $hargaDasar = (float)($_POST['harga_dasar'] ?? 0);
        $hargaJual = (float)($_POST['harga_jual'] ?? 0);

        if ($resellerId > 0 && $productId > 0 && $hargaDasar > 0 && $hargaJual >= $hargaDasar) {
            try {
                $db->beginTransaction();
                $rpModel->updateBasePrice($resellerId, $productId, $hargaDasar);
                $rpModel->updateSellingPrice($resellerId, $productId, $hargaJual);
                $db->commit();
                logAction('Update Harga Reseller', "Harga reseller {$resellerId} produk {$productId} diubah (Dasar: {$hargaDasar}, Jual: {$hargaJual})", $db);
                $message = 'Harga dasar dan harga jual reseller berhasil diperbarui!';
                $message_type = 'success';
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $message = 'Gagal memperbarui harga: ' . $e->getMessage();
                $message_type = 'error';
            }
        } else {
            $message = 'Harga tidak valid! Harga jual harus lebih besar atau sama dengan harga dasar.';
            $message_type = 'error';
        }
    }
}

// Fetch pending proposals
$pendingProposals = $rpModel->getPendingProposals();

// Fetch price matrix across resellers
$sqlMatrix = "
    SELECT rp.*, r.nama_reseller, r.kode_reseller, p.name as product_name, p.size_ml,
           (rp.harga_jual - rp.harga_dasar) as margin
    FROM reseller_products rp
    JOIN resellers r ON rp.reseller_id = r.id
    JOIN products p ON rp.product_id = p.id
    ORDER BY r.nama_reseller ASC, p.name ASC
";
$priceMatrix = $db->query($sqlMatrix)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Harga & Margin Reseller — <?php echo APP_NAME; ?></title>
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
                        <h1>Harga & Margin Reseller</h1>
                        <p>Persetujuan pengajuan harga jual mitra dan matriks harga dasar Owner</p>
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

                <!-- PENDING PRICE PROPOSALS SECTION -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Pengajuan Perubahan Harga Dari Reseller (Pending)</span>
                        <span class="badge badge-warning"><?php echo count($pendingProposals); ?> Pengajuan</span>
                    </div>
                    <?php if (empty($pendingProposals)): ?>
                        <div class="empty-state">Tidak ada pengajuan perubahan harga yang menunggu persetujuan.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Reseller</th>
                                        <th>Produk</th>
                                        <th style="text-align: right;">Harga Dasar</th>
                                        <th style="text-align: right;">Harga Saat Ini</th>
                                        <th style="text-align: right;">Harga Diajukan</th>
                                        <th style="text-align: right;">Margin Baru</th>
                                        <th>Alasan</th>
                                        <th style="text-align: right;">Aksi Persetujuan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pendingProposals as $pr): ?>
                                        <tr>
                                            <td class="text-muted"><?php echo date('d/m/Y H:i', strtotime($pr['created_at'])); ?></td>
                                            <td>
                                                <div style="font-weight: 700;"><?php echo e($pr['nama_reseller']); ?></div>
                                                <span class="text-muted"><?php echo e($pr['kode_reseller']); ?></span>
                                            </td>
                                            <td style="font-weight: 600;"><?php echo e($pr['product_name']); ?></td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$pr['harga_dasar']); ?></td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$pr['harga_lama']); ?></td>
                                            <td style="text-align: right; font-weight: 700; color: var(--primary-accent);"><?php echo formatCurrency((float)$pr['harga_diajukan']); ?></td>
                                            <td style="text-align: right; font-weight: 700; color: var(--success);">+<?php echo formatCurrency((float)$pr['proposed_margin']); ?></td>
                                            <td class="text-muted"><?php echo e($pr['alasan'] ?: '—'); ?></td>
                                            <td style="text-align: right;">
                                                <div class="btn-group" style="justify-content: flex-end;">
                                                    <form method="POST" style="display:inline;" data-confirm="Setujui perubahan harga jual untuk <?php echo e($pr['product_name']); ?>?">
                                                        <?php echo csrfField(); ?>
                                                        <input type="hidden" name="action" value="approve_proposal">
                                                        <input type="hidden" name="proposal_id" value="<?php echo (int)$pr['id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-success">✓ Setujui</button>
                                                    </form>
                                                    <form method="POST" style="display:inline;" data-confirm="Tolak pengajuan perubahan harga ini?">
                                                        <?php echo csrfField(); ?>
                                                        <input type="hidden" name="action" value="reject_proposal">
                                                        <input type="hidden" name="proposal_id" value="<?php echo (int)$pr['id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-danger">✗ Tolak</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- PRICE MATRIX SECTION -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Matriks Harga Dasar & Harga Jual Reseller (<?php echo count($priceMatrix); ?>)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Reseller</th>
                                    <th>Produk</th>
                                    <th>Status</th>
                                    <th style="text-align: right;">Harga Dasar Owner</th>
                                    <th style="text-align: right;">Harga Jual Reseller</th>
                                    <th style="text-align: right;">Margin Reseller</th>
                                    <th>Ubah Langsung (Owner)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($priceMatrix)): ?>
                                    <tr>
                                        <td colspan="7" class="empty-state">Belum ada produk yang diotorisasikan ke reseller.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($priceMatrix as $m): ?>
                                        <tr>
                                            <td>
                                                <div style="font-weight: 700;"><?php echo e($m['nama_reseller']); ?></div>
                                                <span class="text-muted"><?php echo e($m['kode_reseller']); ?></span>
                                            </td>
                                            <td>
                                                <span style="font-weight: 600;"><?php echo e($m['product_name']); ?></span>
                                                <span class="text-muted">(<?php echo formatQty($m['size_ml']); ?> ml)</span>
                                            </td>
                                            <td>
                                                <span class="stock-status-pill <?php echo $m['status'] === 'active' ? 'safe' : 'critical'; ?>">
                                                    <span class="stock-dot"></span>
                                                    <?php echo $m['status'] === 'active' ? 'Aktif' : 'Nonaktif'; ?>
                                                </span>
                                            </td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$m['harga_dasar']); ?></td>
                                            <td style="text-align: right; font-weight: 600;"><?php echo formatCurrency((float)$m['harga_jual']); ?></td>
                                            <td style="text-align: right; color: var(--success); font-weight: 700;">+<?php echo formatCurrency((float)$m['margin']); ?></td>
                                            <td>
                                                <form method="POST" style="display: flex; gap: 6px; align-items: center;">
                                                    <?php echo csrfField(); ?>
                                                    <input type="hidden" name="action" value="quick_update_price">
                                                    <input type="hidden" name="reseller_id" value="<?php echo (int)$m['reseller_id']; ?>">
                                                    <input type="hidden" name="product_id" value="<?php echo (int)$m['product_id']; ?>">
                                                    <input type="number" step="0.01" min="1" name="harga_dasar" value="<?php echo (float)$m['harga_dasar']; ?>" title="Harga Dasar" style="width: 115px; padding: 6px 8px;" required>
                                                    <input type="number" step="0.01" min="1" name="harga_jual" value="<?php echo (float)$m['harga_jual']; ?>" title="Harga Jual" style="width: 115px; padding: 6px 8px;" required>
                                                    <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                                                </form>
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
