<?php
declare(strict_types=1);

require_once 'config/config.php';
requireRole(['admin']);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { requireCsrfToken(); }

$database = new Database();
$db = $database->getConnection();

$resellerModel = new Reseller($db);
$rpModel = new ResellerProduct($db);

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'Admin');

$message = '';
$message_type = '';

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = sanitizeInput($_POST['action']);

    if ($action === 'create') {
        $nama = sanitizeInput($_POST['nama_reseller'] ?? '');
        $telp = sanitizeInput($_POST['telepon'] ?? '');
        $email = sanitizeInput($_POST['email'] ?? '');
        $alamat = sanitizeInput($_POST['alamat'] ?? '');
        $wilayah = sanitizeInput($_POST['wilayah'] ?? '');
        $catatan = sanitizeInput($_POST['catatan'] ?? '');
        $username = sanitizeInput($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($nama === '' || $username === '' || strlen((string)$password) < 8) {
            $message = 'Nama, username, dan password reseller wajib diisi. Password minimal 8 karakter!';
            $message_type = 'error';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Format alamat email tidak valid!';
            $message_type = 'error';
        } else {
            $db->beginTransaction();
            try {
                $stmtCheck = $db->prepare("SELECT id FROM users WHERE username = :u FOR UPDATE");
                $stmtCheck->execute([':u' => $username]);
                if ($stmtCheck->fetch()) {
                    throw new RuntimeException("Username '{$username}' sudah digunakan!");
                }

                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmtUser = $db->prepare("
                    INSERT INTO users (username, password, nama_lengkap, email, role, is_active)
                    VALUES (:u, :p, :n, :e, 'reseller', 1)
                ");
                $stmtUser->execute([
                    ':u' => $username,
                    ':p' => $hash,
                    ':n' => $nama,
                    ':e' => $email ?: null
                ]);
                $newUserId = (int)$db->lastInsertId();

                $resellerModel->user_id = $newUserId;
                $resellerModel->kode_reseller = ''; // Auto-generated atomically inside create()
                $resellerModel->nama_reseller = $nama;
                $resellerModel->telepon = $telp ?: null;
                $resellerModel->email = $email ?: null;
                $resellerModel->alamat = $alamat ?: null;
                $resellerModel->wilayah = $wilayah ?: null;
                $resellerModel->status = 'active';
                $resellerModel->catatan = $catatan ?: null;

                if ($resellerModel->create()) {
                    $db->commit();
                    logAction('Tambah Reseller', "Reseller {$nama} ({$resellerModel->kode_reseller}) ditambahkan", $db);
                    $message = "Reseller '{$nama}' ({$resellerModel->kode_reseller}) berhasil didaftarkan!";
                    $message_type = 'success';
                } else {
                    throw new RuntimeException("Gagal menyimpan data reseller.");
                }
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $message = $e->getMessage();
                $message_type = 'error';
            }
        }
    } elseif ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $nama = sanitizeInput($_POST['nama_reseller'] ?? '');
        $email = sanitizeInput($_POST['email'] ?? '');

        if ($id <= 0 || $nama === '') {
            $message = 'Nama reseller wajib diisi!';
            $message_type = 'error';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Format alamat email tidak valid!';
            $message_type = 'error';
        } else {
            $resellerModel->id = $id;
            $resellerModel->nama_reseller = $nama;
            $resellerModel->telepon = sanitizeInput($_POST['telepon'] ?? '') ?: null;
            $resellerModel->email = $email ?: null;
            $resellerModel->alamat = sanitizeInput($_POST['alamat'] ?? '') ?: null;
            $resellerModel->wilayah = sanitizeInput($_POST['wilayah'] ?? '') ?: null;
            $resellerModel->catatan = sanitizeInput($_POST['catatan'] ?? '') ?: null;

            if ($resellerModel->update()) {
                logAction('Update Reseller', "Update info reseller ID {$id}", $db);
                $message = 'Informasi reseller berhasil diperbarui!';
                $message_type = 'success';
            } else {
                $message = 'Gagal memperbarui reseller!';
                $message_type = 'error';
            }
        }
    } elseif ($action === 'toggle_status') {
        $id = (int)($_POST['id'] ?? 0);
        $newStatus = sanitizeInput($_POST['status'] ?? '');
        if ($id > 0 && in_array($newStatus, ['active', 'inactive'], true)) {
            if ($resellerModel->setStatus($id, $newStatus)) {
                logAction('Status Reseller', "Status reseller ID {$id} diubah menjadi {$newStatus}", $db);
                $message = "Status akun reseller berhasil diubah menjadi: " . strtoupper($newStatus);
                $message_type = 'success';
            } else {
                $message = 'Gagal mengubah status reseller!';
                $message_type = 'error';
            }
        }
    } elseif ($action === 'authorize_product') {
        $resellerId = (int)($_POST['reseller_id'] ?? 0);
        $productId = (int)($_POST['product_id'] ?? 0);
        $hargaDasar = (float)($_POST['harga_dasar'] ?? 0);
        $hargaJual = (float)($_POST['harga_jual'] ?? 0);

        if ($resellerId > 0 && $productId > 0 && $hargaDasar > 0 && $hargaJual >= $hargaDasar) {
            if ($rpModel->authorizeProduct($resellerId, $productId, $hargaDasar, $hargaJual)) {
                logAction('Otorisasi Produk Reseller', "Reseller {$resellerId} diberi otorisasi produk {$productId} (Dasar: {$hargaDasar}, Jual: {$hargaJual})", $db);
                $message = 'Produk berhasil diotorisasi untuk etalase reseller!';
                $message_type = 'success';
            } else {
                $message = 'Gagal menambahkan otorisasi produk!';
                $message_type = 'error';
            }
        } else {
            $message = 'Data produk atau harga tidak valid! Harga jual harus lebih besar atau sama dengan harga dasar.';
            $message_type = 'error';
        }
    } elseif ($action === 'remove_authorization') {
        $resellerId = (int)($_POST['reseller_id'] ?? 0);
        $productId = (int)($_POST['product_id'] ?? 0);
        if ($resellerId > 0 && $productId > 0) {
            if ($rpModel->removeAuthorization($resellerId, $productId)) {
                logAction('Nonaktifkan Otorisasi Produk Reseller', "Reseller {$resellerId} dinonaktifkan izin produk {$productId}", $db);
                $message = 'Otorisasi produk berhasil dinonaktifkan (riwayat dan relasi stok tetap terjaga).';
                $message_type = 'info';
            } else {
                $message = $rpModel->getLastError() ?: 'Gagal menonaktifkan otorisasi produk.';
                $message_type = 'error';
            }
        }
    } elseif ($action === 'restore_authorization') {
        $resellerId = (int)($_POST['reseller_id'] ?? 0);
        $productId = (int)($_POST['product_id'] ?? 0);
        if ($resellerId > 0 && $productId > 0 && $rpModel->restoreAuthorization($resellerId, $productId)) {
            logAction('Aktifkan Otorisasi Produk Reseller', "Reseller {$resellerId} diaktifkan kembali izin produk {$productId}", $db);
            $message = 'Otorisasi produk berhasil diaktifkan kembali untuk etalase reseller.';
            $message_type = 'success';
        }
    }
}

// Fetch Resellers
$search = sanitizeInput($_GET['search'] ?? '');
$filterStatus = sanitizeInput($_GET['status'] ?? '');
$resellers = $resellerModel->getAll($search, $filterStatus);

// Products catalog for authorization form
$allProducts = $db->query("SELECT id, name, size_ml, stock, harga_jual FROM products ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Selected reseller for product management
$selectedResellerId = (int)($_GET['manage_products'] ?? 0);
$selectedReseller = $selectedResellerId > 0 ? $resellerModel->findById($selectedResellerId) : null;
$selectedEtalase = $selectedResellerId > 0 ? $rpModel->getResellerEtalase($selectedResellerId, false) : [];

// Aggregate metrics
$totalResellers = count($resellers);
$activeResellers = count(array_filter($resellers, fn($r) => $r['status'] === 'active'));
$totalConsignmentUnits = array_sum(array_column($resellers, 'total_consignment_stock'));
$totalSisaPiutang = array_sum(array_column($resellers, 'sisa_tagihan'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Reseller — <?php echo APP_NAME; ?></title>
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
                        <h1>Manajemen Reseller</h1>
                        <p>Registrasi mitra konsinyasi, status akun, dan otorisasi katalog produk etalase</p>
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
                        <div class="kpi-icon kpi-icon-materials">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Total Mitra Reseller</span>
                            <span class="kpi-value"><?php echo (int)$totalResellers; ?> <small>mitra</small></span>
                            <span class="kpi-status safe"><?php echo (int)$activeResellers; ?> akun aktif</span>
                        </div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-products">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Stok Konsinyasi di Mitra</span>
                            <span class="kpi-value"><?php echo number_format((int)$totalConsignmentUnits); ?> <small>botol</small></span>
                            <span class="kpi-status safe">Siap jual di etalase mitra</span>
                        </div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-icon kpi-icon-sales">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-label">Total Piutang Reseller</span>
                            <span class="kpi-value kpi-value-currency"><?php echo formatCurrency($totalSisaPiutang); ?></span>
                            <span class="kpi-status <?php echo $totalSisaPiutang > 0 ? 'warning' : 'safe'; ?>">
                                <?php echo $totalSisaPiutang > 0 ? 'Menunggu pelunasan' : 'Semua lunas'; ?>
                            </span>
                        </div>
                    </div>
                </section>

                <!-- Filter & Action Bar -->
                <div class="card">
                    <div class="card-body" style="padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
                        <form method="GET" action="reseller.php" style="display: flex; gap: 12px; align-items: center; flex: 1; min-width: 280px; flex-wrap: wrap;">
                            <div class="search-wrapper">
                                <span class="search-icon">🔍</span>
                                <input type="search" name="search" placeholder="Cari nama, kode, atau telepon…" value="<?php echo e($search); ?>">
                            </div>
                            <select name="status" data-autosubmit style="width: auto; min-width: 150px;">
                                <option value="">Semua Status</option>
                                <option value="active" <?php echo $filterStatus === 'active' ? 'selected' : ''; ?>>Aktif</option>
                                <option value="inactive" <?php echo $filterStatus === 'inactive' ? 'selected' : ''; ?>>Nonaktif</option>
                            </select>
                            <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
                            <?php if ($search !== '' || $filterStatus !== ''): ?>
                                <a href="reseller.php" class="btn btn-secondary btn-sm">Reset</a>
                            <?php endif; ?>
                        </form>
                        <button type="button" class="btn btn-primary" data-action="open-modal" data-target="addResellerModal">
                            <i>+</i> Daftarkan Reseller Baru
                        </button>
                    </div>
                </div>

                <!-- Table Resellers -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Daftar Mitra Reseller (<?php echo count($resellers); ?>)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Kode</th>
                                    <th>Nama Reseller</th>
                                    <th>Kontak & Wilayah</th>
                                    <th>Akun Login</th>
                                    <th>Status</th>
                                    <th style="text-align: right;">Stok Konsinyasi</th>
                                    <th style="text-align: right;">Total Tagihan</th>
                                    <th style="text-align: right;">Sisa Bayar</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($resellers)): ?>
                                    <tr>
                                        <td colspan="9" class="empty-state">Belum ada data reseller terdaftar.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($resellers as $r): ?>
                                        <tr>
                                            <td><span class="badge badge-primary"><?php echo e($r['kode_reseller']); ?></span></td>
                                            <td>
                                                <div style="font-weight: 700; color: var(--text-primary);"><?php echo e($r['nama_reseller']); ?></div>
                                                <?php if (!empty($r['alamat'])): ?>
                                                    <div class="text-muted"><?php echo e($r['alamat']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div><?php echo e($r['telepon'] ?: '—'); ?></div>
                                                <span class="text-muted"><?php echo e($r['wilayah'] ?: '—'); ?></span>
                                            </td>
                                            <td>
                                                <?php if (!empty($r['username'])): ?>
                                                    <code style="color: var(--primary-accent);">@<?php echo e($r['username']); ?></code>
                                                <?php else: ?>
                                                    <span class="text-muted">Belum terhubung</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="stock-status-pill <?php echo $r['status'] === 'active' ? 'safe' : 'critical'; ?>">
                                                    <span class="stock-dot"></span>
                                                    <?php echo $r['status'] === 'active' ? 'Aktif' : 'Nonaktif'; ?>
                                                </span>
                                            </td>
                                            <td style="text-align: right; font-weight: 700;"><?php echo number_format((int)$r['total_consignment_stock']); ?> <span class="text-muted">botol</span></td>
                                            <td style="text-align: right;"><?php echo formatCurrency((float)$r['total_tagihan']); ?></td>
                                            <td style="text-align: right; font-weight: 700; color: <?php echo (float)$r['sisa_tagihan'] > 0 ? 'var(--warning)' : 'var(--success)'; ?>;">
                                                <?php echo formatCurrency((float)$r['sisa_tagihan']); ?>
                                            </td>
                                            <td style="text-align: right;">
                                                <div class="btn-group" style="justify-content: flex-end;">
                                                    <a href="reseller.php?manage_products=<?php echo (int)$r['id']; ?>#etalaseSection" class="btn btn-secondary btn-sm">Etalase</a>
                                                    <button type="button" class="btn btn-secondary btn-sm" data-action="open-edit" data-item="<?php echo jsonAttr($r); ?>">Edit</button>
                                                    <form method="POST" style="display:inline;" data-confirm="Ubah status akun reseller <?php echo e($r['nama_reseller']); ?>?">
                                                        <?php echo csrfField(); ?>
                                                        <input type="hidden" name="action" value="toggle_status">
                                                        <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                                        <input type="hidden" name="status" value="<?php echo $r['status'] === 'active' ? 'inactive' : 'active'; ?>">
                                                        <button type="submit" class="btn btn-sm <?php echo $r['status'] === 'active' ? 'btn-danger' : 'btn-success'; ?>">
                                                            <?php echo $r['status'] === 'active' ? 'Nonaktifkan' : 'Aktifkan'; ?>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- MANAGE PRODUCTS FOR SELECTED RESELLER -->
                <?php if ($selectedReseller): ?>
                <div class="card" id="etalaseSection">
                    <div class="card-top-bar">
                        <h3 class="table-title">
                            Otorisasi Etalase: <?php echo e($selectedReseller['nama_reseller']); ?>
                            <span class="badge badge-primary"><?php echo e($selectedReseller['kode_reseller']); ?></span>
                        </h3>
                        <a href="reseller.php" class="btn btn-secondary btn-sm">&times; Tutup Etalase</a>
                    </div>
                    <div class="card-body">
                        <form method="POST" style="margin-bottom: 24px; padding-bottom: 20px; border-bottom: 1px solid var(--border-color);">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="authorize_product">
                            <input type="hidden" name="reseller_id" value="<?php echo (int)$selectedReseller['id']; ?>">

                            <h4 style="font-size: 14px; font-weight: 700; margin-bottom: 14px; color: var(--primary-accent);">Beri Izin / Perbarui Harga Produk di Etalase</h4>
                            <div class="form-row">
                                <div class="form-group" style="grid-column: span 2;">
                                    <label for="authProductId">Pilih Produk Master *</label>
                                    <select name="product_id" id="authProductId" required>
                                        <option value="">-- Pilih Produk Jadi --</option>
                                        <?php foreach ($allProducts as $p): ?>
                                            <option value="<?php echo (int)$p['id']; ?>" data-harga="<?php echo (float)$p['harga_jual']; ?>">
                                                <?php echo e($p['name']); ?> (<?php echo formatQty($p['size_ml']); ?> ml) — Stok Pusat: <?php echo (int)$p['stock']; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="authHargaDasar">Harga Dasar Owner (Rp) *</label>
                                    <input type="number" step="0.01" min="1" name="harga_dasar" id="authHargaDasar" required placeholder="Nilai setoran">
                                </div>
                                <div class="form-group">
                                    <label for="authHargaJual">Harga Jual Reseller (Rp) *</label>
                                    <input type="number" step="0.01" min="1" name="harga_jual" id="authHargaJual" required placeholder="Harga ke konsumen">
                                </div>
                            </div>
                            <div style="display: flex; justify-content: flex-end;">
                                <button type="submit" class="btn btn-primary">Otorisasi Produk</button>
                            </div>
                        </form>

                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Nama Produk</th>
                                        <th>Ukuran</th>
                                        <th>Status Izin</th>
                                        <th style="text-align: right;">Harga Dasar</th>
                                        <th style="text-align: right;">Harga Jual</th>
                                        <th style="text-align: right;">Margin</th>
                                        <th style="text-align: right;">Konsinyasi</th>
                                        <th style="text-align: right;">Alokasi</th>
                                        <th style="text-align: right;">Terjual</th>
                                        <th style="text-align: right;">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($selectedEtalase)): ?>
                                        <tr>
                                            <td colspan="10" class="empty-state">Belum ada produk yang diotorisasi untuk reseller ini.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($selectedEtalase as $ep): ?>
                                            <tr>
                                                <td style="font-weight: 700;"><?php echo e($ep['product_name']); ?></td>
                                                <td><?php echo formatQty($ep['size_ml']); ?> ml</td>
                                                <td>
                                                    <span class="stock-status-pill <?php echo $ep['rp_status'] === 'active' ? 'safe' : 'critical'; ?>">
                                                        <span class="stock-dot"></span>
                                                        <?php echo $ep['rp_status'] === 'active' ? 'Aktif' : 'Nonaktif'; ?>
                                                    </span>
                                                </td>
                                                <td style="text-align: right;"><?php echo formatCurrency((float)$ep['harga_dasar']); ?></td>
                                                <td style="text-align: right; font-weight: 600;"><?php echo formatCurrency((float)$ep['harga_jual']); ?></td>
                                                <td style="text-align: right; color: var(--success); font-weight: 700;">+<?php echo formatCurrency((float)$ep['reseller_margin']); ?></td>
                                                <td style="text-align: right; font-weight: 700;"><?php echo number_format((int)$ep['stock_consignment']); ?></td>
                                                <td style="text-align: right;"><?php echo number_format((int)$ep['stock_allocated']); ?></td>
                                                <td style="text-align: right;"><?php echo number_format((int)$ep['stock_sold']); ?></td>
                                                <td style="text-align: right;">
                                                    <?php if ($ep['rp_status'] === 'active'): ?>
                                                        <form method="POST" style="display:inline;" data-confirm="Nonaktifkan izin produk <?php echo e($ep['product_name']); ?> dari etalase reseller? Riwayat stok konsinyasi tetap dipertahankan.">
                                                            <?php echo csrfField(); ?>
                                                            <input type="hidden" name="action" value="remove_authorization">
                                                            <input type="hidden" name="reseller_id" value="<?php echo (int)$selectedReseller['id']; ?>">
                                                            <input type="hidden" name="product_id" value="<?php echo (int)$ep['product_id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-danger">Nonaktifkan Izin</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <form method="POST" style="display:inline;">
                                                            <?php echo csrfField(); ?>
                                                            <input type="hidden" name="action" value="restore_authorization">
                                                            <input type="hidden" name="reseller_id" value="<?php echo (int)$selectedReseller['id']; ?>">
                                                            <input type="hidden" name="product_id" value="<?php echo (int)$ep['product_id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-success">Aktifkan Izin</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- MODAL ADD RESELLER -->
    <div id="addResellerModal" class="modal-overlay">
        <div class="modal-content" style="max-width: 620px;">
            <div class="modal-header">
                <h3>Registrasi Mitra Reseller Baru</h3>
                <button type="button" class="modal-close" data-action="close-modal" data-target="addResellerModal">&times;</button>
            </div>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="create">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nama Reseller / Toko Mitra *</label>
                            <input type="text" name="nama_reseller" required placeholder="Contoh: Toko Wangi Elegan">
                        </div>
                        <div class="form-group">
                            <label>Wilayah / Kota</label>
                            <input type="text" name="wilayah" placeholder="Contoh: Jakarta Barat">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>No. Telepon / WhatsApp</label>
                            <input type="text" name="telepon" placeholder="0812xxxxxxxx">
                        </div>
                        <div class="form-group">
                            <label>Email Reseller</label>
                            <input type="email" name="email" placeholder="reseller@example.com">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Alamat Lengkap</label>
                        <textarea name="alamat" rows="2" placeholder="Alamat gerai / toko reseller..."></textarea>
                    </div>

                    <hr style="border: 0; border-top: 1px solid var(--border-color); margin: 18px 0;">
                    <h4 style="font-size: 13px; font-weight: 700; color: var(--primary-accent); margin-bottom: 4px;">Akun Login Reseller</h4>
                    <p class="text-muted" style="margin-bottom: 14px;">Buat akun untuk akses ke Workspace Reseller mandiri.</p>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Username *</label>
                            <input type="text" name="username" placeholder="Username login" required>
                        </div>
                        <div class="form-group">
                            <label>Password *</label>
                            <input type="password" name="password" placeholder="Minimal 8 karakter" minlength="8" required>
                        </div>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Catatan Kemitraan</label>
                        <textarea name="catatan" rows="2" placeholder="Catatan internal Owner..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-modal" data-target="addResellerModal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan & Daftarkan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL EDIT RESELLER -->
    <div id="editResellerModal" class="modal-overlay">
        <div class="modal-content" style="max-width: 580px;">
            <div class="modal-header">
                <h3>Ubah Data Reseller</h3>
                <button type="button" class="modal-close" data-action="close-modal" data-target="editResellerModal">&times;</button>
            </div>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="editId">
                <div class="modal-body">
                    <div class="form-group">
                        <label>Nama Reseller *</label>
                        <input type="text" name="nama_reseller" id="editNama" required>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>No. Telepon / WhatsApp</label>
                            <input type="text" name="telepon" id="editTelepon">
                        </div>
                        <div class="form-group">
                            <label>Wilayah / Kota</label>
                            <input type="text" name="wilayah" id="editWilayah">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Email Reseller</label>
                        <input type="email" name="email" id="editEmail">
                    </div>
                    <div class="form-group">
                        <label>Alamat Lengkap</label>
                        <textarea name="alamat" id="editAlamat" rows="2"></textarea>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label>Catatan</label>
                        <textarea name="catatan" id="editCatatan" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-modal" data-target="editResellerModal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <script nonce="<?php echo cspNonce(); ?>">
    function editReseller(data) {
        document.getElementById('editId').value = data.id;
        document.getElementById('editNama').value = data.nama_reseller || '';
        document.getElementById('editTelepon').value = data.telepon || '';
        document.getElementById('editWilayah').value = data.wilayah || '';
        document.getElementById('editEmail').value = data.email || '';
        document.getElementById('editAlamat').value = data.alamat || '';
        document.getElementById('editCatatan').value = data.catatan || '';
        if (window.scentoryOpenModal) window.scentoryOpenModal('editResellerModal');
    }
    function onSelectProduct(select) {
        var opt = select.options[select.selectedIndex];
        var harga = parseFloat(opt.getAttribute('data-harga') || 0);
        if (harga > 0) {
            var dasar = Math.round(harga * 0.85);
            document.getElementById('authHargaDasar').value = dasar;
            document.getElementById('authHargaJual').value = harga;
        }
    }
    document.addEventListener('click', function(e) {
        var editBtn = e.target.closest ? e.target.closest('[data-action="open-edit"]') : null;
        if (editBtn) {
            e.preventDefault();
            editReseller(JSON.parse(editBtn.getAttribute('data-item')));
        }
    });
    var authSelect = document.getElementById('authProductId');
    if (authSelect) {
        authSelect.addEventListener('change', function() { onSelectProduct(authSelect); });
    }
    </script>
</body>
</html>
