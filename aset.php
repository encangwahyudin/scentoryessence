<?php
require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');

$conditions = ['Baik', 'Rusak', 'Perlu Perbaikan'];
$locations = ['Laboratorium Formulasi', 'Area Packing & Repack', 'Gudang Bahan Mentah', 'Ruang Maserasi & Bulk', 'Toko / Front Store'];

$message = '';
$message_type = '';

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $name = sanitizeInput($_POST['name'] ?? '');
        $qty = (int)($_POST['qty'] ?? 1);
        $location = sanitizeInput($_POST['location'] ?? 'Laboratorium');
        $condition_status = sanitizeInput($_POST['condition_status'] ?? 'Baik');
        $notes = sanitizeInput($_POST['notes'] ?? '');

        if (empty($name)) {
            $message = 'Nama aset operasional wajib diisi!';
            $message_type = 'error';
        } elseif ($qty <= 0) {
            $message = 'Jumlah aset harus lebih dari 0!';
            $message_type = 'error';
        } else {
            if ($id) {
                $stmt = $db->prepare("UPDATE assets SET name = :name, qty = :qty, location = :loc, condition_status = :cond, notes = :notes WHERE id = :id");
                $res = $stmt->execute([
                    ':name' => $name,
                    ':qty' => $qty,
                    ':loc' => $location,
                    ':cond' => $condition_status,
                    ':notes' => $notes,
                    ':id' => $id
                ]);
                if ($res) {
                    logAction('Ubah Aset', "Aset: {$name} ({$qty} unit)", $db);
                    $message = "Aset '{$name}' berhasil diperbarui!";
                    $message_type = 'success';
                } else {
                    $message = 'Gagal memperbarui aset.';
                    $message_type = 'error';
                }
            } else {
                $stmt = $db->prepare("INSERT INTO assets (name, qty, location, condition_status, notes) VALUES (:name, :qty, :loc, :cond, :notes)");
                $res = $stmt->execute([
                    ':name' => $name,
                    ':qty' => $qty,
                    ':loc' => $location,
                    ':cond' => $condition_status,
                    ':notes' => $notes
                ]);
                if ($res) {
                    logAction('Tambah Aset', "Aset baru: {$name} ({$qty} unit)", $db);
                    $message = "Aset '{$name}' berhasil ditambahkan!";
                    $message_type = 'success';
                } else {
                    $message = 'Gagal menambahkan aset.';
                    $message_type = 'error';
                }
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            $stmtName = $db->prepare("SELECT name FROM assets WHERE id = :id");
            $stmtName->execute([':id' => $id]);
            $delName = $stmtName->fetchColumn() ?: "ID #{$id}";

            $delStmt = $db->prepare("DELETE FROM assets WHERE id = :id");
            if ($delStmt->execute([':id' => $id])) {
                logAction('Hapus Aset', "Aset dihapus: {$delName}", $db);
                $message = "Aset '{$delName}' berhasil dihapus.";
                $message_type = 'success';
            } else {
                $message = 'Gagal menghapus aset.';
                $message_type = 'error';
            }
        }
    }
}

// Fetch Assets
$search = trim($_GET['search'] ?? '');
$sql = "SELECT * FROM assets WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (name LIKE :s OR location LIKE :s)";
    $params[':s'] = '%' . $search . '%';
}
$sql .= " ORDER BY location ASC, name ASC";

$stmtAssets = $db->prepare($sql);
$stmtAssets->execute($params);
$assets = $stmtAssets->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Aset — <?php echo APP_NAME; ?></title>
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
                        <h1>Manajemen Aset & Peralatan</h1>
                        <p>Inventaris alat laboratorium parfum, timbangan, crimper, dan mesin operasional</p>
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

                <div class="card" style="margin-bottom: 24px;">
                    <div class="card-body" style="padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
                        <form method="GET" action="aset.php" style="display: flex; gap: 12px; align-items: center; flex: 1; min-width: 280px;">
                            <div class="search-wrapper">
                                <span class="search-icon">🔍</span>
                                <input type="search" name="search" placeholder="Cari nama atau lokasi aset…" value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <?php if (!empty($search)): ?>
                                <a href="aset.php" class="btn btn-secondary btn-sm">Reset</a>
                            <?php endif; ?>
                        </form>

                        <button type="button" class="btn btn-primary" onclick="openAddAssetModal()">
                            <i>+</i> Tambah Aset Baru
                        </button>
                    </div>
                </div>

                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Daftar Inventaris Aset (<?php echo count($assets); ?>)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Nama Aset & Peralatan</th>
                                    <th>Lokasi Penempatan</th>
                                    <th style="text-align: right;">Jumlah (Unit)</th>
                                    <th>Kondisi</th>
                                    <th>Catatan / Keterangan</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($assets)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 40px;">
                                        Belum ada aset operasional yang tercatat. Klik "+ Tambah Aset Baru" untuk menambahkan.
                                    </td>
                                </tr>
                                <?php else: ?>
                                <?php foreach ($assets as $a): 
                                    $condClass = ($a['condition_status'] === 'Baik') ? 'safe' : (($a['condition_status'] === 'Perlu Perbaikan') ? 'low' : 'critical');
                                ?>
                                <tr>
                                    <td style="font-weight: 700; color: var(--text-primary);">
                                        <?php echo htmlspecialchars($a['name']); ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-info"><?php echo htmlspecialchars($a['location']); ?></span>
                                    </td>
                                    <td style="text-align: right; font-weight: 700;">
                                        <?php echo $a['qty']; ?> unit
                                    </td>
                                    <td>
                                        <span class="stock-status-pill <?php echo $condClass; ?>">
                                            <span class="stock-dot"></span>
                                            <?php echo htmlspecialchars($a['condition_status']); ?>
                                        </span>
                                    </td>
                                    <td style="color: var(--text-secondary); font-size: 12px;">
                                        <?php echo htmlspecialchars($a['notes'] ?: '—'); ?>
                                    </td>
                                    <td style="text-align: right;">
                                        <div style="display: inline-flex; gap: 6px;">
                                            <button type="button" class="btn btn-secondary btn-sm" onclick='openEditAssetModal(<?php echo json_encode($a, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                Edit
                                            </button>
                                            <form method="POST" action="aset.php" style="display: inline;" data-confirm="Hapus aset <?php echo e($a['name']); ?>?">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>">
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

    <!-- Modal Form Aset -->
    <div class="modal-overlay" id="assetModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="aModalTitle">Tambah Aset Baru</h3>
                <button type="button" class="modal-close" onclick="closeAssetModal()">&times;</button>
            </div>
            <form method="POST" action="aset.php">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="assetId" value="">

                <div class="modal-body">
                    <div class="form-group">
                        <label for="assetName">Nama Aset & Peralatan *</label>
                        <input type="text" id="assetName" name="name" required placeholder="misal: Timbangan Analitik 0.01g, Mesin Crimper Botol">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="assetQty">Jumlah (Unit) *</label>
                            <input type="number" id="assetQty" name="qty" min="1" step="1" value="1" required>
                        </div>
                        <div class="form-group">
                            <label for="assetCond">Kondisi Alat *</label>
                            <select id="assetCond" name="condition_status" required>
                                <?php foreach ($conditions as $c): ?>
                                    <option value="<?php echo $c; ?>"><?php echo $c; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="assetLoc">Lokasi Penempatan *</label>
                        <select id="assetLoc" name="location" required>
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?php echo $loc; ?>"><?php echo $loc; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="assetNotes">Catatan / Keterangan Perawatan</label>
                        <textarea id="assetNotes" name="notes" placeholder="Jadwal kalibrasi rutin, nomor seri, kontak teknisi..."></textarea>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeAssetModal()">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Aset</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    const aModal = document.getElementById('assetModal');

    function openAddAssetModal() {
        document.getElementById('aModalTitle').textContent = 'Tambah Aset Baru';
        document.getElementById('assetId').value = '';
        document.getElementById('assetName').value = '';
        document.getElementById('assetQty').value = '1';
        document.getElementById('assetCond').value = 'Baik';
        document.getElementById('assetLoc').value = 'Laboratorium Formulasi';
        document.getElementById('assetNotes').value = '';
        aModal.classList.add('active');
    }

    function openEditAssetModal(a) {
        document.getElementById('aModalTitle').textContent = 'Ubah Aset: ' + a.name;
        document.getElementById('assetId').value = a.id;
        document.getElementById('assetName').value = a.name;
        document.getElementById('assetQty').value = a.qty;
        document.getElementById('assetCond').value = a.condition_status;
        document.getElementById('assetLoc').value = a.location;
        document.getElementById('assetNotes').value = a.notes || '';
        aModal.classList.add('active');
    }

    function closeAssetModal() {
        aModal.classList.remove('active');
    }

    window.addEventListener('click', function(e) {
        if (e.target === aModal) {
            closeAssetModal();
        }
    });
    </script>
</body>
</html>
