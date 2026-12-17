<?php
require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');

$message = '';
$message_type = '';

// Handle POST submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $name = sanitizeInput($_POST['name'] ?? '');
        $formula_id = (int)($_POST['formula_id'] ?? 0);
        $bottle_material_id = !empty($_POST['bottle_material_id']) ? (int)$_POST['bottle_material_id'] : null;
        $size_ml = (float)($_POST['size_ml'] ?? 50.0);
        $stock = (int)($_POST['stock'] ?? 0);
        $min_stock = (int)($_POST['min_stock'] ?? 0);
        $harga_jual = (float)($_POST['harga_jual'] ?? 0);
        $deskripsi = sanitizeInput($_POST['deskripsi'] ?? '');

        if (empty($name)) {
            $message = 'Nama produk parfum wajib diisi!';
            $message_type = 'error';
        } elseif ($formula_id <= 0) {
            $message = 'Pilih formula racikan parfum yang terkait!';
            $message_type = 'error';
        } elseif ($size_ml <= 0 || $stock < 0 || $min_stock < 0 || $harga_jual < 0) {
            $message = 'Ukuran isi botol harus > 0 dan nilai stok/harga tidak boleh negatif!';
            $message_type = 'error';
        } else {
            if ($id) {
                // Update
                $stmt = $db->prepare("UPDATE products SET 
                    name = :name, 
                    formula_id = :fid, 
                    bottle_material_id = :bid, 
                    size_ml = :size, 
                    min_stock = :min_stk, 
                    harga_jual = :harga, 
                    deskripsi = :desk 
                    WHERE id = :id");
                $res = $stmt->execute([
                    ':name' => $name,
                    ':fid' => $formula_id,
                    ':bid' => $bottle_material_id,
                    ':size' => $size_ml,
                    ':min_stk' => $min_stock,
                    ':harga' => $harga_jual,
                    ':desk' => $deskripsi,
                    ':id' => $id
                ]);
                if ($res) {
                    logAction('Ubah Produk', "Produk: {$name}", $db);
                    $message = "Produk '{$name}' berhasil diperbarui!";
                    $message_type = 'success';
                } else {
                    $message = 'Gagal memperbarui produk.';
                    $message_type = 'error';
                }
            } else {
                // Insert + initial stock ledger entry
                try {
                    $db->beginTransaction();
                    $stmt = $db->prepare("INSERT INTO products (name, formula_id, bottle_material_id, size_ml, stock, min_stock, harga_jual, deskripsi) 
                        VALUES (:name, :fid, :bid, :size, :stock, :min_stk, :harga, :desk)");
                    $stmt->execute([
                        ':name' => $name,
                        ':fid' => $formula_id,
                        ':bid' => $bottle_material_id,
                        ':size' => $size_ml,
                        ':stock' => $stock,
                        ':min_stk' => $min_stock,
                        ':harga' => $harga_jual,
                        ':desk' => $deskripsi
                    ]);
                    $newProdId = (int)$db->lastInsertId();
                    if ($stock > 0) {
                        recordStockMovement(
                            $db,
                            'product',
                            $newProdId,
                            (float)$stock,
                            'pcs',
                            'product_initial_stock',
                            $newProdId,
                            "Stok awal produk jadi {$name}"
                        );
                    }
                    $db->commit();
                    logAction('Tambah Produk', "Produk baru: {$name} ({$size_ml} ml)", $db);
                    $message = "Produk '{$name}' berhasil ditambahkan!";
                    $message_type = 'success';
                } catch (Throwable $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    $message = 'Gagal menambahkan produk baru.';
                    $message_type = 'error';
                }
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            // Check if product is referenced in sales_items or reseller tables
            $chk = $db->prepare("SELECT COUNT(*) FROM sales_items WHERE product_id = :id");
            $chk->execute([':id' => $id]);
            $chkRs = $db->prepare("SELECT COUNT(*) FROM reseller_sale_items WHERE product_id = :id");
            $chkRs->execute([':id' => $id]);
            $chkPo = $db->prepare("SELECT COUNT(*) FROM reseller_po_items WHERE product_id = :id");
            $chkPo->execute([':id' => $id]);
            if ($chk->fetchColumn() > 0 || $chkRs->fetchColumn() > 0 || $chkPo->fetchColumn() > 0) {
                $message = 'Produk tidak dapat dihapus karena sudah memiliki riwayat transaksi penjualan atau PO reseller!';
                $message_type = 'error';
            } else {
                $stmtName = $db->prepare("SELECT name FROM products WHERE id = :id");
                $stmtName->execute([':id' => $id]);
                $delName = $stmtName->fetchColumn() ?: "ID #{$id}";

                $delStmt = $db->prepare("DELETE FROM products WHERE id = :id");
                if ($delStmt->execute([':id' => $id])) {
                    logAction('Hapus Produk', "Produk dihapus: {$delName}", $db);
                    $message = "Produk '{$delName}' berhasil dihapus.";
                    $message_type = 'success';
                } else {
                    $message = 'Gagal menghapus produk.';
                    $message_type = 'error';
                }
            }
        }
    }
}

// Fetch all formulas for dropdown
$stmtF = $db->query("SELECT id, name FROM formulas ORDER BY name ASC");
$allFormulas = $stmtF->fetchAll(PDO::FETCH_ASSOC);

// Fetch all bottle materials for dropdown
$stmtB = $db->query("SELECT id, name, stock FROM materials WHERE category = 'Botol' ORDER BY name ASC");
$allBottles = $stmtB->fetchAll(PDO::FETCH_ASSOC);

// Fetch products list with details
$search = trim($_GET['search'] ?? '');
$sql = "SELECT p.*, f.name as formula_name, b.volume_ml as bulk_stock, m.name as bottle_name 
    FROM products p 
    JOIN formulas f ON p.formula_id = f.id 
    LEFT JOIN bulk_liquids b ON p.formula_id = b.formula_id 
    LEFT JOIN materials m ON p.bottle_material_id = m.id 
    WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (p.name LIKE :search OR f.name LIKE :search)";
    $params[':search'] = '%' . $search . '%';
}
$sql .= " ORDER BY p.name ASC";

$stmtP = $db->prepare($sql);
$stmtP->execute($params);
$products = $stmtP->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Produk Jadi — <?php echo APP_NAME; ?></title>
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
                        <h1>Produk Jadi Parfum</h1>
                        <p>Katalog parfum botolan siap jual dan penetapan harga retail</p>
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

                <!-- Controls & Filter Bar -->
                <div class="card" style="margin-bottom: 24px;">
                    <div class="card-body" style="padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
                        <form method="GET" action="produk.php" style="display: flex; gap: 12px; align-items: center; flex: 1; min-width: 280px;">
                            <div class="search-wrapper">
                                <span class="search-icon">🔍</span>
                                <input type="search" name="search" placeholder="Cari varian atau formula…" value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <?php if (!empty($search)): ?>
                                <a href="produk.php" class="btn btn-secondary btn-sm">Reset</a>
                            <?php endif; ?>
                        </form>

                        <button type="button" class="btn btn-primary" onclick="openAddProductModal()">
                            <i>+</i> Tambah Produk Baru
                        </button>
                    </div>
                </div>

                <!-- Products Table -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Daftar Produk Parfum Siap Jual (<?php echo count($products); ?>)</span>
                        <a href="produksi.php?tab=repack" class="btn btn-secondary btn-sm">🧴 Buka Menu Repack</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Nama Produk & Varian</th>
                                    <th>Formula Aroma</th>
                                    <th>Ukuran Botol</th>
                                    <th>Material Botol</th>
                                    <th style="text-align: right;">Harga Jual</th>
                                    <th style="text-align: right;">Stok Botol</th>
                                    <th>Status</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($products)): ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 40px;">
                                        Belum ada produk parfum yang terdaftar. Klik "+ Tambah Produk Baru" untuk menambahkan.
                                    </td>
                                </tr>
                                <?php else: ?>
                                <?php foreach ($products as $p): 
                                    $stk = (int)$p['stock'];
                                    $min = (int)$p['min_stock'];
                                    if ($stk <= $min) {
                                        $level = 'critical';
                                        $label = 'Kritis';
                                    } elseif ($stk <= ($min * 1.5)) {
                                        $level = 'low';
                                        $label = 'Rendah';
                                    } else {
                                        $level = 'safe';
                                        $label = 'Aman';
                                    }
                                ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 700; color: var(--text-primary);">
                                            <?php echo htmlspecialchars($p['name']); ?>
                                        </div>
                                        <?php if (!empty($p['deskripsi'])): ?>
                                            <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">
                                                <?php echo htmlspecialchars($p['deskripsi']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span style="font-size: 12px; color: var(--primary-accent); font-weight: 600;">
                                            <?php echo htmlspecialchars($p['formula_name']); ?>
                                        </span>
                                    </td>
                                    <td style="color: var(--text-secondary);">
                                        <?php echo formatQty($p['size_ml']); ?> ml
                                    </td>
                                    <td style="color: var(--text-muted); font-size: 12px;">
                                        <?php echo htmlspecialchars($p['bottle_name'] ?? '—'); ?>
                                    </td>
                                    <td style="text-align: right; font-weight: 700; color: var(--primary-accent);">
                                        <?php echo formatCurrency($p['harga_jual']); ?>
                                    </td>
                                    <td style="text-align: right; font-weight: 700;">
                                        <?php echo $stk; ?> <span style="font-size: 11px; color: var(--text-muted);">botol</span>
                                    </td>
                                    <td>
                                        <span class="stock-status-pill <?php echo $level; ?>">
                                            <span class="stock-dot"></span>
                                            <?php echo $label; ?>
                                        </span>
                                    </td>
                                    <td style="text-align: right;">
                                        <div style="display: inline-flex; gap: 6px;">
                                            <button type="button" class="btn btn-secondary btn-sm" onclick='openEditProductModal(<?php echo json_encode($p, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                Edit
                                            </button>
                                            <form method="POST" action="produk.php" style="display: inline;" data-confirm="Hapus produk <?php echo e($p['name']); ?>?">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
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

            </div>
        </main>
    </div>

    <!-- Modal Form Product -->
    <div class="modal-overlay" id="productModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="pModalTitle">Tambah Produk Jadi Baru</h3>
                <button type="button" class="modal-close" onclick="closeProductModal()">&times;</button>
            </div>
            <form method="POST" action="produk.php">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="prodId" value="">

                <div class="modal-body">
                    <div class="form-group">
                        <label for="prodName">Nama Produk & Varian *</label>
                        <input type="text" id="prodName" name="name" required placeholder="misal: Scentory Signature 50ml, Velvet Oud 30ml">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="prodFormula">Formula / Cairan Bulk *</label>
                            <select id="prodFormula" name="formula_id" required>
                                <option value="">Pilih Formula...</option>
                                <?php foreach ($allFormulas as $f): ?>
                                    <option value="<?php echo $f['id']; ?>"><?php echo htmlspecialchars($f['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="prodBottle">Material Botol Kemasan (Opsional)</label>
                            <select id="prodBottle" name="bottle_material_id">
                                <option value="">Tanpa Botol Tertentu</option>
                                <?php foreach ($allBottles as $b): ?>
                                    <option value="<?php echo $b['id']; ?>"><?php echo htmlspecialchars($b['name']); ?> (Stok: <?php echo $b['stock']; ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="prodSize">Isi Bersih per Botol (ml) *</label>
                            <input type="number" id="prodSize" name="size_ml" step="any" min="1" value="50" required>
                        </div>
                        <div class="form-group">
                            <label for="prodHarga">Harga Jual Retail (Rp) *</label>
                            <input type="number" id="prodHarga" name="harga_jual" step="1000" min="0" value="150000" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="prodStock">Stok Awal (botol)</label>
                            <input type="number" id="prodStock" name="stock" min="0" value="0">
                            <span class="hint" id="pStockHint">Stok selanjutnya bertambah otomatis saat Repack.</span>
                        </div>
                        <div class="form-group">
                            <label for="prodMinStock">Batas Stok Minimum *</label>
                            <input type="number" id="prodMinStock" name="min_stock" min="0" value="5" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="prodDesc">Deskripsi Singkat / Olfactory Notes</label>
                        <textarea id="prodDesc" name="deskripsi" placeholder="Aroma segar citrus berpadu dengan kehangatan kayu oud mewah..."></textarea>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeProductModal()">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Produk</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    const pModal = document.getElementById('productModal');

    function openAddProductModal() {
        document.getElementById('pModalTitle').textContent = 'Tambah Produk Jadi Baru';
        document.getElementById('prodId').value = '';
        document.getElementById('prodName').value = '';
        document.getElementById('prodFormula').value = '';
        document.getElementById('prodBottle').value = '';
        document.getElementById('prodSize').value = '50';
        document.getElementById('prodHarga').value = '250000';
        document.getElementById('prodStock').value = '0';
        document.getElementById('prodStock').disabled = false;
        document.getElementById('pStockHint').style.display = 'block';
        document.getElementById('prodMinStock').value = '5';
        document.getElementById('prodDesc').value = '';
        pModal.classList.add('active');
    }

    function openEditProductModal(p) {
        document.getElementById('pModalTitle').textContent = 'Ubah Produk: ' + p.name;
        document.getElementById('prodId').value = p.id;
        document.getElementById('prodName').value = p.name;
        document.getElementById('prodFormula').value = p.formula_id;
        document.getElementById('prodBottle').value = p.bottle_material_id || '';
        document.getElementById('prodSize').value = p.size_ml;
        document.getElementById('prodHarga').value = p.harga_jual;
        document.getElementById('prodStock').value = p.stock;
        document.getElementById('prodStock').disabled = true; // stock updated via repack
        document.getElementById('pStockHint').style.display = 'none';
        document.getElementById('prodMinStock').value = p.min_stock;
        document.getElementById('prodDesc').value = p.deskripsi || '';
        pModal.classList.add('active');
    }

    function closeProductModal() {
        pModal.classList.remove('active');
    }

    window.addEventListener('click', function(e) {
        if (e.target === pModal) {
            closeProductModal();
        }
    });
    </script>
</body>
</html>
