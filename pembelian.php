<?php
require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');
$user_id = $_SESSION['user_id'] ?? null;

$message = '';
$message_type = '';

// Handle Incoming Material Restock Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_purchase') {
        $material_id = (int)($_POST['material_id'] ?? 0);
        $qty = (float)($_POST['qty'] ?? 0);
        $harga_satuan = (float)($_POST['harga_satuan'] ?? 0);
        $supplier = sanitizeInput($_POST['supplier'] ?? '');
        $total_harga = $qty * $harga_satuan;

        if ($material_id <= 0 || $qty <= 0 || $harga_satuan < 0) {
            $message = 'Pilih material bahan baku dan masukkan jumlah masuk serta harga yang valid!';
            $message_type = 'error';
        } else {
            try {
                $db->beginTransaction();

                $stmtM = $db->prepare("SELECT id, name, unit, stock FROM materials WHERE id = :id FOR UPDATE");
                $stmtM->execute([':id' => $material_id]);
                $mat = $stmtM->fetch(PDO::FETCH_ASSOC);

                if (!$mat) {
                    throw new RuntimeException('Material tidak ditemukan!');
                }

                // 1. Insert into purchases table
                $stmtP = $db->prepare("INSERT INTO purchases (material_id, qty, harga_satuan, total_harga, supplier, user_id) 
                    VALUES (:mid, :qty, :harga, :total, :sup, :uid)");
                $stmtP->execute([
                    ':mid' => $material_id,
                    ':qty' => $qty,
                    ':harga' => $harga_satuan,
                    ':total' => $total_harga,
                    ':sup' => $supplier,
                    ':uid' => $user_id
                ]);
                $purchaseId = (int)$db->lastInsertId();

                // 2. Increase material stock
                $stmtUpdate = $db->prepare("UPDATE materials SET stock = stock + :qty, harga_beli = IF(:harga > 0, :harga_upd, harga_beli) WHERE id = :id");
                $stmtUpdate->execute([':qty' => $qty, ':harga' => $harga_satuan, ':harga_upd' => $harga_satuan, ':id' => $material_id]);

                // 3. Record stock movement ledger
                $supText = !empty($supplier) ? " dari {$supplier}" : "";
                recordStockMovement(
                    $db,
                    'material',
                    $material_id,
                    $qty,
                    $mat['unit'],
                    'purchase',
                    $purchaseId,
                    "Pembelian / barang masuk {$mat['name']}{$supText}"
                );

                $db->commit();
                logAction('Barang Masuk', "{$mat['name']} +{$qty} {$mat['unit']}{$supText}", $db);
                $message = "Barang masuk berhasil dicatat! Stok {$mat['name']} bertambah +{$qty} {$mat['unit']}.";
                $message_type = 'success';
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $message = 'Gagal mencatat pembelian: ' . $e->getMessage();
                $message_type = 'error';
            }
        }
    }
}

// Fetch all materials for selection
$stmtMats = $db->query("SELECT id, name, category, unit, stock, harga_beli FROM materials ORDER BY category ASC, name ASC");
$allMaterials = $stmtMats->fetchAll(PDO::FETCH_ASSOC);

// Fetch recent purchases
$search = trim($_GET['search'] ?? '');
$sql = "SELECT p.*, m.name as material_name, m.category, m.unit, u.nama_lengkap as user_name 
    FROM purchases p 
    JOIN materials m ON p.material_id = m.id 
    LEFT JOIN users u ON p.user_id = u.id 
    WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (m.name LIKE :search OR p.supplier LIKE :search)";
    $params[':search'] = '%' . $search . '%';
}
$sql .= " ORDER BY p.created_at DESC LIMIT 50";

$stmtPurchases = $db->prepare($sql);
$stmtPurchases->execute($params);
$purchases = $stmtPurchases->fetchAll(PDO::FETCH_ASSOC);

// Calculate totals this month
$stmtSum = $db->query("SELECT COUNT(*) as total_count, COALESCE(SUM(total_harga), 0) as total_spent 
    FROM purchases 
    WHERE MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())");
$spentStats = $stmtSum->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembelian & Barang Masuk — <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <script src="assets/js/theme.js"></script>
</head>
<body>
    <div class="main-container">
        <?php require_once 'sidebar.php'; ?>

        <main class="main-content">
            <header class="top-nav">
                <div class="top-nav-left">
                    <button class="sidebar-toggle-btn" id="sidebarToggle" aria-label="Toggle Navigation">☰</button>
                    <div class="page-title-box">
                        <h1>Pembelian & Barang Masuk</h1>
                        <p>Pencatatan restock bahan baku, solvent, botol, dan kemasan dari supplier</p>
                    </div>
                </div>
                <div class="user-info">
                    <div class="user-avatar"><?php echo strtoupper(substr($user_name, 0, 1)); ?></div>
                    <div class="user-details">
                        <span class="user-name"><?php echo htmlspecialchars($user_name); ?></span>
                        <span class="user-role"><?php echo ucfirst($role); ?></span>
                    </div>
                </div>
            </header>

            <div class="content">
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo ($message_type === 'success') ? 'success' : 'error'; ?>">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <div class="dashboard-grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); margin-bottom: 24px;">
                    <div class="dashboard-card">
                        <div class="card-header">
                            <span class="card-title">Restock Bulan Ini</span>
                            <div class="card-icon">📦</div>
                        </div>
                        <div class="card-value"><?php echo $spentStats['total_count'] ?? 0; ?> <span style="font-size: 14px; font-weight: normal; color: var(--text-secondary);">kali masuk</span></div>
                        <div class="card-subtitle">Transaksi restock material tercatat</div>
                    </div>

                    <div class="dashboard-card">
                        <div class="card-header">
                            <span class="card-title">Pengeluaran Bahan Baku</span>
                            <div class="card-icon">💳</div>
                        </div>
                        <div class="card-value"><?php echo formatCurrency($spentStats['total_spent'] ?? 0); ?></div>
                        <div class="card-subtitle">Total belanja material bulan ini</div>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 24px;">
                    <!-- Form Catat Barang Masuk -->
                    <div class="card">
                        <div class="card-top-bar">
                            <h3 class="table-title"><i>📥</i> Catat Barang Masuk Baru</h3>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="pembelian.php">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="add_purchase">

                                <div class="form-group">
                                    <label for="materialSelect">Pilih Material Bahan Baku / Kemasan *</label>
                                    <select id="materialSelect" name="material_id" required onchange="handleMaterialChange()">
                                        <option value="">Pilih Material...</option>
                                        <?php foreach ($allMaterials as $m): ?>
                                            <option value="<?php echo $m['id']; ?>" 
                                                data-unit="<?php echo e($m['unit']); ?>" 
                                                data-price="<?php echo e($m['harga_beli'] ?? 0); ?>"
                                                data-stock="<?php echo e($m['stock']); ?>">
                                                [<?php echo e($m['category']); ?>] <?php echo e($m['name']); ?> (Stok: <?php echo formatQty($m['stock']); ?> <?php echo e($m['unit']); ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="qtyInput">Jumlah Masuk *</label>
                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            <input type="number" id="qtyInput" name="qty" step="any" min="0.01" required placeholder="0" oninput="calculateTotal()">
                                            <span id="unitBadge" style="font-size: 13px; font-weight: 600; color: var(--text-secondary); min-width: 40px;">ml</span>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label for="priceInput">Harga Satuan (Rp)</label>
                                        <input type="number" id="priceInput" name="harga_satuan" step="any" min="0" value="0" placeholder="0" oninput="calculateTotal()">
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="supplierInput">Nama Supplier / Vendor (Opsional)</label>
                                    <input type="text" id="supplierInput" name="supplier" placeholder="misal: PT Fragrance Indo, Toko Botol Cikarang">
                                </div>

                                <div style="background: #121212; border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 12px 16px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;">
                                    <span style="font-size: 13px; color: var(--text-secondary);">Total Estimasi Biaya:</span>
                                    <span id="totalText" style="font-size: 16px; font-weight: 700; color: var(--primary-accent);">Rp 0</span>
                                </div>

                                <button type="submit" class="btn btn-primary btn-full">
                                    Simpan & Tambahkan ke Stok Material
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Riwayat Barang Masuk -->
                    <div class="card">
                        <div class="card-top-bar">
                            <h3 class="table-title"><i>📋</i> Riwayat Barang Masuk Terakhir</h3>
                            <form method="GET" action="pembelian.php" style="display: flex; gap: 6px;">
                                <input type="search" name="search" placeholder="Cari..." value="<?php echo htmlspecialchars($search); ?>" style="width: 140px; padding: 6px 10px; font-size: 12px;">
                                <button type="submit" class="btn btn-secondary btn-sm">Cari</button>
                            </form>
                        </div>
                        <div class="table-responsive" style="max-height: 480px; overflow-y: auto;">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Material</th>
                                        <th style="text-align: right;">Jumlah</th>
                                        <th>Supplier</th>
                                        <th style="text-align: right;">Total Biaya</th>
                                        <th>Tanggal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($purchases)): ?>
                                    <tr>
                                        <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 30px;">
                                            Belum ada data barang masuk.
                                        </td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach ($purchases as $p): ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight: 600; color: var(--text-primary);">
                                                <?php echo htmlspecialchars($p['material_name']); ?>
                                            </div>
                                            <span class="badge badge-info" style="font-size: 9px; padding: 1px 5px;"><?php echo $p['category']; ?></span>
                                        </td>
                                        <td style="text-align: right; font-weight: 700; color: #4ade80;">
                                            +<?php echo formatQty($p['qty']); ?> <?php echo $p['unit']; ?>
                                        </td>
                                        <td style="color: var(--text-secondary); font-size: 12px;">
                                            <?php echo htmlspecialchars($p['supplier'] ?: '—'); ?>
                                        </td>
                                        <td style="text-align: right; color: var(--primary-accent); font-weight: 600;">
                                            <?php echo formatCurrency($p['total_harga']); ?>
                                        </td>
                                        <td style="font-size: 11px; color: var(--text-muted);">
                                            <?php echo date('d M Y, H:i', strtotime($p['created_at'])); ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <script>
    function handleMaterialChange() {
        const select = document.getElementById('materialSelect');
        const opt = select.selectedOptions[0];
        if (opt && opt.value) {
            document.getElementById('unitBadge').textContent = opt.dataset.unit || 'ml';
            document.getElementById('priceInput').value = opt.dataset.price || '0';
        } else {
            document.getElementById('unitBadge').textContent = 'ml';
        }
        calculateTotal();
    }

    function calculateTotal() {
        const qty = parseFloat(document.getElementById('qtyInput').value) || 0;
        const price = parseFloat(document.getElementById('priceInput').value) || 0;
        const total = qty * price;
        document.getElementById('totalText').textContent = 'Rp ' + total.toLocaleString('id-ID');
    }
    </script>
</body>
</html>
