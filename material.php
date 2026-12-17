<?php
require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');

$categories = ['Bibit', 'Solvent', 'Fixative', 'Botol', 'Label', 'Packaging'];
$units = ['ml', 'gram', 'pcs'];

$message = '';
$message_type = '';

// Handle Form Submit: Add / Edit / Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    $action = $_POST['action'] ?? '';
    
    if ($action === 'save') {
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $name = sanitizeInput($_POST['name'] ?? '');
        $category = sanitizeInput($_POST['category'] ?? 'Bibit');
        $unit = sanitizeInput($_POST['unit'] ?? 'ml');
        $stock = (float)($_POST['stock'] ?? 0);
        $min_stock = (float)($_POST['min_stock'] ?? 0);
        $harga_beli = (float)($_POST['harga_beli'] ?? 0);

        if (empty($name)) {
            $message = 'Nama material wajib diisi!';
            $message_type = 'error';
        } elseif (!in_array($category, $categories, true) || !in_array($unit, $units, true)) {
            $message = 'Kategori atau satuan material tidak valid!';
            $message_type = 'error';
        } elseif ($min_stock < 0 || $stock < 0 || $harga_beli < 0) {
            $message = 'Nilai stok, batas minimum, dan harga tidak boleh negatif!';
            $message_type = 'error';
        } else {
            if ($id) {
                // Update
                $stmt = $db->prepare("UPDATE materials SET name = :name, category = :category, unit = :unit, min_stock = :min_stock, harga_beli = :harga_beli WHERE id = :id");
                $res = $stmt->execute([
                    ':name' => $name,
                    ':category' => $category,
                    ':unit' => $unit,
                    ':min_stock' => $min_stock,
                    ':harga_beli' => $harga_beli,
                    ':id' => $id
                ]);
                if ($res) {
                    logAction('Ubah Material', "Material: {$name} ({$category})", $db);
                    $message = "Material '{$name}' berhasil diperbarui!";
                    $message_type = 'success';
                } else {
                    $message = 'Gagal memperbarui material.';
                    $message_type = 'error';
                }
            } else {
                // Insert + initial stock ledger entry
                try {
                    $db->beginTransaction();
                    $stmt = $db->prepare("INSERT INTO materials (name, category, unit, stock, min_stock, harga_beli) VALUES (:name, :category, :unit, :stock, :min_stock, :harga_beli)");
                    $stmt->execute([
                        ':name' => $name,
                        ':category' => $category,
                        ':unit' => $unit,
                        ':stock' => $stock,
                        ':min_stock' => $min_stock,
                        ':harga_beli' => $harga_beli
                    ]);
                    $newMatId = (int)$db->lastInsertId();
                    if ($stock > 0) {
                        recordStockMovement(
                            $db,
                            'material',
                            $newMatId,
                            $stock,
                            $unit,
                            'material_initial_stock',
                            $newMatId,
                            "Stok awal master material {$name}"
                        );
                    }
                    $db->commit();
                    logAction('Tambah Material', "Material baru: {$name} ({$category}) stok {$stock} {$unit}", $db);
                    $message = "Material '{$name}' berhasil ditambahkan!";
                    $message_type = 'success';
                } catch (Throwable $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    $message = 'Gagal menambahkan material baru.';
                    $message_type = 'error';
                }
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            // Check if material is used in formula_items or products
            $chk = $db->prepare("SELECT COUNT(*) FROM formula_items WHERE material_id = :id");
            $chk->execute([':id' => $id]);
            $chkProd = $db->prepare("SELECT COUNT(*) FROM products WHERE bottle_material_id = :id");
            $chkProd->execute([':id' => $id]);
            if ($chk->fetchColumn() > 0 || $chkProd->fetchColumn() > 0) {
                $message = 'Material tidak dapat dihapus karena masih digunakan dalam Formula Racikan atau Produk Jadi!';
                $message_type = 'error';
            } else {
                $stmtName = $db->prepare("SELECT name FROM materials WHERE id = :id");
                $stmtName->execute([':id' => $id]);
                $delName = $stmtName->fetchColumn() ?: "ID #{$id}";

                $delStmt = $db->prepare("DELETE FROM materials WHERE id = :id");
                if ($delStmt->execute([':id' => $id])) {
                    logAction('Hapus Material', "Material dihapus: {$delName}", $db);
                    $message = "Material '{$delName}' berhasil dihapus.";
                    $message_type = 'success';
                } else {
                    $message = 'Gagal menghapus material.';
                    $message_type = 'error';
                }
            }
        }
    }
}

// Filter and Search
$search = trim($_GET['search'] ?? '');
$categoryFilter = trim($_GET['category'] ?? '');

$sql = "SELECT * FROM materials WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND name LIKE :search";
    $params[':search'] = '%' . $search . '%';
}
if (!empty($categoryFilter)) {
    $sql .= " AND category = :cat";
    $params[':cat'] = $categoryFilter;
}
$sql .= " ORDER BY category ASC, name ASC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$materials = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Master Material — <?php echo APP_NAME; ?></title>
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
                        <h1>Master Material</h1>
                        <p>Bahan baku parfum, solvent, fixative, botol, label, & kemasan</p>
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

                <!-- Controls & Filters -->
                <div class="card" style="margin-bottom: 20px;">
                    <div class="card-body" style="padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
                        <form method="GET" action="material.php" style="display: flex; gap: 12px; align-items: center; flex: 1; min-width: 280px; flex-wrap: wrap;">
                            <div class="search-wrapper">
                                <span class="search-icon">🔍</span>
                                <input type="search" name="search" placeholder="Cari nama material…" value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <select name="category" onchange="this.form.submit()" style="width: auto; min-width: 140px;">
                                <option value="">Semua Kategori</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat; ?>" <?php echo ($categoryFilter === $cat) ? 'selected' : ''; ?>><?php echo $cat; ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($search) || !empty($categoryFilter)): ?>
                                <a href="material.php" class="btn btn-secondary btn-sm">Reset</a>
                            <?php endif; ?>
                        </form>

                        <button type="button" class="btn btn-primary" onclick="openAddModal()">
                            <i>+</i> Tambah Material
                        </button>
                    </div>
                </div>

                <!-- Material Table -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Daftar Bahan Baku & Kemasan (<?php echo count($materials); ?>)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Nama Material</th>
                                    <th>Kategori</th>
                                    <th>Satuan</th>
                                    <th style="text-align: right;">Stok Saat Ini</th>
                                    <th style="text-align: right;">Batas Min.</th>
                                    <th style="text-align: right;">Est. Harga Beli</th>
                                    <th>Status Stok</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($materials)): ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 40px;">
                                        Belum ada material yang terdaftar. Klik "+ Tambah Material" untuk menambahkan.
                                    </td>
                                </tr>
                                <?php else: ?>
                                <?php foreach ($materials as $m): 
                                    $stk = (float)$m['stock'];
                                    $min = (float)$m['min_stock'];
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
                                    <td style="font-weight: 600;">
                                        <?php echo htmlspecialchars($m['name']); ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-info"><?php echo htmlspecialchars($m['category']); ?></span>
                                    </td>
                                    <td style="color: var(--text-secondary);">
                                        <?php echo htmlspecialchars($m['unit']); ?>
                                    </td>
                                    <td style="text-align: right; font-weight: 700;">
                                        <?php echo formatQty($stk); ?> <span style="font-size: 11px; color: var(--text-muted);"><?php echo $m['unit']; ?></span>
                                    </td>
                                    <td style="text-align: right; color: var(--text-secondary);">
                                        <?php echo formatQty($min); ?>
                                    </td>
                                    <td style="text-align: right; color: var(--text-secondary);">
                                        <?php echo formatCurrency($m['harga_beli'] ?? 0); ?>
                                    </td>
                                    <td>
                                        <span class="stock-status-pill <?php echo $level; ?>">
                                            <span class="stock-dot"></span>
                                            <?php echo $label; ?>
                                        </span>
                                    </td>
                                    <td style="text-align: right;">
                                        <div style="display: inline-flex; gap: 6px;">
                                            <button type="button" class="btn btn-secondary btn-sm" onclick='openEditModal(<?php echo json_encode($m, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                Edit
                                            </button>
                                            <form method="POST" action="material.php" style="display: inline;" data-confirm="Apakah Anda yakin ingin menghapus material <?php echo e($m['name']); ?>?">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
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

    <!-- Modal Form Material -->
    <div class="modal-overlay" id="materialModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Tambah Material Baru</h3>
                <button type="button" class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <form method="POST" action="material.php">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="matId" value="">
                
                <div class="modal-body">
                    <div class="form-group">
                        <label for="matName">Nama Material *</label>
                        <input type="text" id="matName" name="name" required placeholder="misal: Bibit Vanilla Bourbon, Alkohol 96%">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="matCat">Kategori *</label>
                            <select id="matCat" name="category" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat; ?>"><?php echo $cat; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="matUnit">Satuan *</label>
                            <select id="matUnit" name="unit" required>
                                <?php foreach ($units as $u): ?>
                                    <option value="<?php echo $u; ?>"><?php echo $u; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="matStock">Stok Awal</label>
                            <input type="number" id="matStock" name="stock" step="any" min="0" value="0">
                            <span class="hint" id="stockHint">Hanya diisi saat pembuatan awal. Selanjutnya bertambah via Barang Masuk.</span>
                        </div>
                        <div class="form-group">
                            <label for="matMinStock">Batas Stok Minimum *</label>
                            <input type="number" id="matMinStock" name="min_stock" step="any" min="0" value="0" required>
                            <span class="hint">Peringatan otomatis muncul bila stok menyentuh angka ini.</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="matHarga">Perkiraan Harga Beli Satuan (Rp)</label>
                        <input type="number" id="matHarga" name="harga_beli" step="any" min="0" value="0" placeholder="0">
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveMat">Simpan Material</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    const modal = document.getElementById('materialModal');

    function openAddModal() {
        document.getElementById('modalTitle').textContent = 'Tambah Material Baru';
        document.getElementById('matId').value = '';
        document.getElementById('matName').value = '';
        document.getElementById('matCat').value = 'Bibit';
        document.getElementById('matUnit').value = 'ml';
        document.getElementById('matStock').value = '0';
        document.getElementById('matStock').disabled = false;
        document.getElementById('stockHint').style.display = 'block';
        document.getElementById('matMinStock').value = '0';
        document.getElementById('matHarga').value = '0';
        modal.classList.add('active');
    }

    function openEditModal(m) {
        document.getElementById('modalTitle').textContent = 'Ubah Material: ' + m.name;
        document.getElementById('matId').value = m.id;
        document.getElementById('matName').value = m.name;
        document.getElementById('matCat').value = m.category;
        document.getElementById('matUnit').value = m.unit;
        document.getElementById('matStock').value = m.stock;
        document.getElementById('matStock').disabled = true; // stock adjusted via purchases
        document.getElementById('stockHint').style.display = 'none';
        document.getElementById('matMinStock').value = m.min_stock;
        document.getElementById('matHarga').value = m.harga_beli || 0;
        modal.classList.add('active');
    }

    function closeModal() {
        modal.classList.remove('active');
    }

    window.addEventListener('click', function(e) {
        if (e.target === modal) {
            closeModal();
        }
    });
    </script>
</body>
</html>
