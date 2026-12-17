<?php
require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');

$message = '';
$message_type = '';

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $name = sanitizeInput($_POST['name'] ?? '');
        $notes = sanitizeInput($_POST['notes'] ?? '');
        $material_ids = $_POST['material_id'] ?? [];
        $qtys = $_POST['qty'] ?? [];

        if (empty($name)) {
            $message = 'Nama formula / aroma wajib diisi!';
            $message_type = 'error';
        } elseif (empty($material_ids) || count($material_ids) === 0) {
            $message = 'Tambahkan minimal satu bahan pada komposisi formula!';
            $message_type = 'error';
        } else {
            // Validate items
            $validItems = [];
            for ($i = 0; $i < count($material_ids); $i++) {
                $matId = (int)$material_ids[$i];
                $qtyVal = (float)$qtys[$i];
                if ($matId > 0 && $qtyVal > 0) {
                    $validItems[] = ['material_id' => $matId, 'qty' => $qtyVal];
                }
            }

            if (empty($validItems)) {
                $message = 'Setiap bahan harus dipilih dan memiliki jumlah (qty per 100ml) lebih dari 0!';
                $message_type = 'error';
            } else {
                try {
                    $db->beginTransaction();

                    if ($id) {
                        // Update existing formula
                        $stmt = $db->prepare("UPDATE formulas SET name = :name, notes = :notes WHERE id = :id");
                        $stmt->execute([':name' => $name, ':notes' => $notes, ':id' => $id]);

                        // Delete old formula_items
                        $del = $db->prepare("DELETE FROM formula_items WHERE formula_id = :id");
                        $del->execute([':id' => $id]);
                        $formulaId = $id;
                        $logAct = 'Ubah Formula';
                    } else {
                        // Insert new formula
                        $stmt = $db->prepare("INSERT INTO formulas (name, notes) VALUES (:name, :notes)");
                        $stmt->execute([':name' => $name, ':notes' => $notes]);
                        $formulaId = (int)$db->lastInsertId();

                        // Initialize bulk_liquids record for this formula if not exists
                        $bstmt = $db->prepare("INSERT IGNORE INTO bulk_liquids (formula_id, volume_ml, min_ml) VALUES (:fid, 0.00, 100.00)");
                        $bstmt->execute([':fid' => $formulaId]);
                        $logAct = 'Tambah Formula';
                    }

                    // Insert formula_items
                    $itemStmt = $db->prepare("INSERT INTO formula_items (formula_id, material_id, qty_per_100ml) VALUES (:fid, :mid, :qty)");
                    foreach ($validItems as $vi) {
                        $itemStmt->execute([':fid' => $formulaId, ':mid' => $vi['material_id'], ':qty' => $vi['qty']]);
                    }

                    $db->commit();
                    logAction($logAct, "Formula: {$name} (" . count($validItems) . " bahan)", $db);
                    $message = "Formula racikan '{$name}' berhasil disimpan!";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $db->rollBack();
                    $message = 'Terjadi kesalahan sistem: ' . $e->getMessage();
                    $message_type = 'error';
                }
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            // Check if products use this formula
            $chk = $db->prepare("SELECT COUNT(*) FROM products WHERE formula_id = :id");
            $chk->execute([':id' => $id]);
            if ($chk->fetchColumn() > 0) {
                $message = 'Formula tidak dapat dihapus karena masih dikaitkan dengan Produk Jadi!';
                $message_type = 'error';
            } else {
                try {
                    $db->beginTransaction();
                    $stmtName = $db->prepare("SELECT name FROM formulas WHERE id = :id");
                    $stmtName->execute([':id' => $id]);
                    $delName = $stmtName->fetchColumn() ?: "ID #{$id}";

                    $db->prepare("DELETE FROM bulk_liquids WHERE formula_id = :id")->execute([':id' => $id]);
                    $db->prepare("DELETE FROM formula_items WHERE formula_id = :id")->execute([':id' => $id]);
                    $db->prepare("DELETE FROM formulas WHERE id = :id")->execute([':id' => $id]);

                    $db->commit();
                    logAction('Hapus Formula', "Formula dihapus: {$delName}", $db);
                    $message = "Formula '{$delName}' berhasil dihapus.";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $db->rollBack();
                    $message = 'Gagal menghapus formula: ' . $e->getMessage();
                    $message_type = 'error';
                }
            }
        }
    }
}

// Fetch all available materials for dropdown
$stmtMat = $db->query("SELECT id, name, category, unit, stock FROM materials ORDER BY category ASC, name ASC");
$allMaterials = $stmtMat->fetchAll(PDO::FETCH_ASSOC);

// Fetch all formulas with items
$stmtF = $db->query("SELECT f.*, b.volume_ml as bulk_volume 
    FROM formulas f 
    LEFT JOIN bulk_liquids b ON f.id = b.formula_id 
    ORDER BY f.name ASC");
$formulas = $stmtF->fetchAll(PDO::FETCH_ASSOC);

// Load formula items for each formula
$formulaItemsMap = [];
$stmtItems = $db->query("SELECT fi.*, m.name as material_name, m.unit, m.category, m.stock 
    FROM formula_items fi 
    JOIN materials m ON fi.material_id = m.id 
    ORDER BY fi.id ASC");
while ($it = $stmtItems->fetch(PDO::FETCH_ASSOC)) {
    $formulaItemsMap[$it['formula_id']][] = $it;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Formula Racikan — <?php echo APP_NAME; ?></title>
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
                        <h1>Formula Racikan Parfum</h1>
                        <p>Bill of Materials (BOM) standar per 100 ml cairan parfum</p>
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
                    <div class="card-body" style="padding: 18px 24px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
                        <div>
                            <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 4px;">Resep & Komposisi Formulasi</h3>
                            <p style="font-size: 13px; color: var(--text-secondary); margin: 0;">Setiap formula mendefinisikan proporsi kebutuhan bahan per 100 ml untuk produksi cairan bulk.</p>
                        </div>
                        <button type="button" class="btn btn-primary" onclick="openAddFormulaModal()">
                            <i>+</i> Buat Formula Baru
                        </button>
                    </div>
                </div>

                <!-- List of Formulas -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 20px;">
                    <?php if (empty($formulas)): ?>
                    <div class="card" style="grid-column: 1 / -1; padding: 40px; text-align: center; color: var(--text-muted);">
                        Belum ada formula racikan parfum. Klik tombol "+ Buat Formula Baru" di atas untuk menambahkan resep.
                    </div>
                    <?php else: ?>
                    <?php foreach ($formulas as $f): 
                        $fItems = $formulaItemsMap[$f['id']] ?? [];
                        $total100 = 0;
                        foreach ($fItems as $fi) { $total100 += (float)$fi['qty_per_100ml']; }
                    ?>
                    <div class="card" style="display: flex; flex-direction: column;">
                        <div class="card-top-bar" style="background: #141414;">
                            <div>
                                <h3 style="font-size: 15px; font-weight: 700; color: var(--text-primary); margin: 0;">
                                    <?php echo htmlspecialchars($f['name']); ?>
                                </h3>
                                <span style="font-size: 11px; color: var(--primary-accent);">
                                    Bulk Tersedia: <?php echo formatQty($f['bulk_volume'] ?? 0); ?> ml
                                </span>
                            </div>
                            <div style="display: flex; gap: 6px;">
                                <button type="button" class="btn btn-secondary btn-sm" onclick='openEditFormulaModal(<?php echo json_encode($f, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?php echo json_encode($fItems, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                    Edit
                                </button>
                                <form method="POST" action="formula.php" style="display: inline;" data-confirm="Hapus formula <?php echo e($f['name']); ?>?">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int)$f['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                </form>
                            </div>
                        </div>

                        <div class="card-body" style="padding: 16px 20px; flex: 1;">
                            <?php if (!empty($f['notes'])): ?>
                                <p style="font-size: 12px; color: var(--text-secondary); margin-bottom: 14px; font-style: italic; background: #121212; padding: 8px 12px; border-radius: var(--radius-sm); border-left: 2px solid var(--primary-accent);">
                                    <?php echo nl2br(htmlspecialchars($f['notes'])); ?>
                                </p>
                            <?php endif; ?>

                            <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-muted); font-weight: 700; margin-bottom: 8px;">
                                Komposisi per 100 ml:
                            </div>

                            <ul style="list-style: none; display: flex; flex-direction: column; gap: 8px;">
                                <?php foreach ($fItems as $it): ?>
                                <li style="display: flex; justify-content: space-between; align-items: center; font-size: 13px; padding-bottom: 6px; border-bottom: 1px solid var(--border-subtle);">
                                    <span style="color: var(--text-primary);">
                                        <span class="badge badge-info" style="font-size: 9px; padding: 1px 5px; margin-right: 6px;"><?php echo htmlspecialchars($it['category']); ?></span>
                                        <?php echo htmlspecialchars($it['material_name']); ?>
                                    </span>
                                    <span style="font-weight: 700; color: var(--text-primary);">
                                        <?php echo formatQty($it['qty_per_100ml']); ?> <span style="font-size: 11px; color: var(--text-muted);"><?php echo $it['unit']; ?></span>
                                    </span>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>

                        <div style="padding: 10px 20px; background: #141414; border-top: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; font-size: 12px;">
                            <span style="color: var(--text-secondary);">Total Komposisi Cairan:</span>
                            <span style="font-weight: 700; color: <?php echo ($total100 == 100) ? 'var(--primary-accent)' : 'var(--text-primary)'; ?>;">
                                <?php echo formatQty($total100); ?> ml / 100 ml
                            </span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>

            </div>
        </main>
    </div>

    <!-- Modal Form Formula -->
    <div class="modal-overlay" id="formulaModal">
        <div class="modal-content" style="max-width: 640px;">
            <div class="modal-header">
                <h3 id="fModalTitle">Buat Formula Racikan Baru</h3>
                <button type="button" class="modal-close" onclick="closeFormulaModal()">&times;</button>
            </div>
            <form method="POST" action="formula.php" id="formulaForm">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="fId" value="">

                <div class="modal-body">
                    <div class="form-group">
                        <label for="fName">Nama Formula / Aroma *</label>
                        <input type="text" id="fName" name="name" required placeholder="misal: Vanilla Oud Extrait, Aqua Di Bergamot">
                    </div>

                    <div class="form-group">
                        <label for="fNotes">Catatan Olfactory / Deskripsi Aroma (Opsional)</label>
                        <textarea id="fNotes" name="notes" placeholder="Top notes bergamot, heart notes damask rose, base notes sandalwood..."></textarea>
                    </div>

                    <div style="margin-top: 20px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                            <label style="font-size: 13px; font-weight: 700; color: var(--text-primary); margin: 0;">Komposisi Bahan per 100 ml Cairan *</label>
                            <button type="button" class="btn btn-secondary btn-sm" onclick="addMaterialRow()">+ Tambah Bahan</button>
                        </div>
                        <div id="materialRowsContainer" style="display: flex; flex-direction: column; gap: 10px;">
                            <!-- Dynamic Rows -->
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeFormulaModal()">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Formula</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    const allMaterials = <?php echo json_encode($allMaterials, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    const formulaModal = document.getElementById('formulaModal');
    const container = document.getElementById('materialRowsContainer');

    function createMaterialRow(selectedMatId = '', qty = '') {
        const row = document.createElement('div');
        row.className = 'formula-item-row';
        row.style.display = 'grid';
        row.style.gridTemplateColumns = '1fr 110px 40px';
        row.style.gap = '8px';
        row.style.alignItems = 'center';

        const sel = document.createElement('select');
        sel.name = 'material_id[]';
        sel.required = true;
        sel.style.width = '100%';

        const defaultOpt = document.createElement('option');
        defaultOpt.value = '';
        defaultOpt.textContent = 'Pilih Material Bahan...';
        sel.appendChild(defaultOpt);

        allMaterials.forEach(m => {
            const opt = document.createElement('option');
            opt.value = m.id;
            if (String(m.id) === String(selectedMatId)) {
                opt.selected = true;
            }
            opt.textContent = `${m.name} (${m.category} - ${m.unit})`;
            sel.appendChild(opt);
        });

        const qtyInput = document.createElement('input');
        qtyInput.type = 'number';
        qtyInput.name = 'qty[]';
        qtyInput.step = 'any';
        qtyInput.min = '0.01';
        qtyInput.required = true;
        qtyInput.placeholder = 'Qty (ml/gr)';
        qtyInput.value = qty;
        qtyInput.style.width = '100%';

        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'btn btn-danger btn-sm';
        delBtn.style.padding = '8px';
        delBtn.style.justifyContent = 'center';
        delBtn.title = 'Hapus baris';
        delBtn.textContent = '✕';
        delBtn.addEventListener('click', function() { row.remove(); });

        row.appendChild(sel);
        row.appendChild(qtyInput);
        row.appendChild(delBtn);
        return row;
    }

    function addMaterialRow(matId = '', qty = '') {
        container.appendChild(createMaterialRow(matId, qty));
    }

    function openAddFormulaModal() {
        document.getElementById('fModalTitle').textContent = 'Buat Formula Racikan Baru';
        document.getElementById('fId').value = '';
        document.getElementById('fName').value = '';
        document.getElementById('fNotes').value = '';
        container.innerHTML = '';
        addMaterialRow();
        addMaterialRow();
        formulaModal.classList.add('active');
    }

    function openEditFormulaModal(f, items) {
        document.getElementById('fModalTitle').textContent = 'Ubah Formula: ' + f.name;
        document.getElementById('fId').value = f.id;
        document.getElementById('fName').value = f.name;
        document.getElementById('fNotes').value = f.notes || '';
        container.innerHTML = '';
        if (items && items.length > 0) {
            items.forEach(it => {
                addMaterialRow(it.material_id, it.qty_per_100ml);
            });
        } else {
            addMaterialRow();
        }
        formulaModal.classList.add('active');
    }

    function closeFormulaModal() {
        formulaModal.classList.remove('active');
    }

    window.addEventListener('click', function(e) {
        if (e.target === formulaModal) {
            closeFormulaModal();
        }
    });
    </script>
</body>
</html>
