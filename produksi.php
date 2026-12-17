<?php
require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');
$user_id = $_SESSION['user_id'] ?? null;

$tab = $_GET['tab'] ?? 'bulk';
if (!in_array($tab, ['bulk', 'repack'])) {
    $tab = 'bulk';
}

$preset_formula_id = (int)($_GET['formula_id'] ?? 0);

$message = '';
$message_type = '';
$cta_link = '';
$cta_label = '';

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrfToken();
    $action = $_POST['action'] ?? '';

    if ($action === 'produce_bulk') {
        $formula_id = (int)($_POST['formula_id'] ?? 0);
        $volume_ml = (float)($_POST['volume_ml'] ?? 0);

        if ($formula_id <= 0 || $volume_ml <= 0) {
            $message = 'Pilih formula dan tentukan volume produksi lebih dari 0 ml!';
            $message_type = 'error';
        } else {
            try {
                $db->beginTransaction();

                $stmtF = $db->prepare("SELECT name FROM formulas WHERE id = :id FOR UPDATE");
                $stmtF->execute([':id' => $formula_id]);
                $formulaName = $stmtF->fetchColumn();

                if (!$formulaName) {
                    throw new RuntimeException('Formula tidak ditemukan!');
                }

                // Kunci seluruh bahan baku formula di dalam transaksi (urut material_id ASC mencegah deadlock)
                $stmtItems = $db->prepare("SELECT fi.*, m.name as mat_name, m.unit, m.stock 
                    FROM formula_items fi 
                    JOIN materials m ON fi.material_id = m.id 
                    WHERE fi.formula_id = :id
                    ORDER BY fi.material_id ASC FOR UPDATE");
                $stmtItems->execute([':id' => $formula_id]);
                $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

                if (empty($items)) {
                    throw new RuntimeException('Formula ini belum memiliki komposisi bahan! Silakan lengkapi di menu Formula Racikan.');
                }

                // Agregasi jika ada material duplikat dalam formula
                $materialNeeds = [];
                foreach ($items as $it) {
                    $mid = (int)$it['material_id'];
                    $needed = ($it['qty_per_100ml'] * $volume_ml) / 100;
                    if (!isset($materialNeeds[$mid])) {
                        $materialNeeds[$mid] = [
                            'material_id' => $mid,
                            'mat_name' => $it['mat_name'],
                            'unit' => $it['unit'],
                            'stock' => (float)$it['stock'],
                            'needed' => 0.0
                        ];
                    }
                    $materialNeeds[$mid]['needed'] += $needed;
                }

                $insufficient = [];
                foreach ($materialNeeds as $mn) {
                    if ($mn['stock'] < $mn['needed']) {
                        $insufficient[] = "{$mn['mat_name']} (butuh " . formatQty($mn['needed']) . " {$mn['unit']}, tersedia " . formatQty($mn['stock']) . " {$mn['unit']})";
                    }
                }
                if (!empty($insufficient)) {
                    throw new RuntimeException('Stok bahan tidak mencukupi: ' . implode('; ', $insufficient));
                }

                // 1. Deduct materials
                $deductStmt = $db->prepare("UPDATE materials SET stock = stock - :needed WHERE id = :id AND stock >= :needed_chk");
                foreach ($materialNeeds as $mn) {
                    $deductStmt->execute([
                        ':needed' => $mn['needed'],
                        ':needed_chk' => $mn['needed'],
                        ':id' => $mn['material_id']
                    ]);
                }

                // 2. Add to bulk_liquids
                $bulkStmt = $db->prepare("INSERT INTO bulk_liquids (formula_id, volume_ml, min_ml) 
                    VALUES (:fid, :vol, 100.00) 
                    ON DUPLICATE KEY UPDATE volume_ml = volume_ml + :vol_upd");
                $bulkStmt->execute([':fid' => $formula_id, ':vol' => $volume_ml, ':vol_upd' => $volume_ml]);

                // 3. Record bulk_productions
                $prodStmt = $db->prepare("INSERT INTO bulk_productions (formula_id, volume_ml, user_id) VALUES (:fid, :vol, :uid)");
                $prodStmt->execute([':fid' => $formula_id, ':vol' => $volume_ml, ':uid' => $user_id]);
                $bulkProdId = (int)$db->lastInsertId();

                // 4. Record stock movements (material deductions + bulk addition)
                foreach ($materialNeeds as $mn) {
                    recordStockMovement(
                        $db,
                        'material',
                        $mn['material_id'],
                        -(float)$mn['needed'],
                        $mn['unit'],
                        'bulk_production_material',
                        $bulkProdId,
                        "Pemakaian bahan batch bulk {$formulaName} (" . formatQty($volume_ml) . " ml)"
                    );
                }
                recordStockMovement(
                    $db,
                    'bulk',
                    $formula_id,
                    $volume_ml,
                    'ml',
                    'bulk_production',
                    $bulkProdId,
                    "Hasil produksi batch bulk {$formulaName}"
                );

                $db->commit();
                logAction('Batch Bulk', "+ " . formatQty($volume_ml) . " ml cairan bulk {$formulaName}", $db);
                $message = "Produksi batch bulk berhasil! +" . formatQty($volume_ml) . " ml cairan {$formulaName} berhasil ditambahkan ke stok bulk.";
                $message_type = 'success';
                $cta_link = "produksi.php?tab=repack&formula_id={$formula_id}";
                $cta_label = 'Lanjut Kemas ke Botol (Repack) →';
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                $message = 'Gagal memproses batch bulk: ' . $e->getMessage();
                $message_type = 'error';
            }
        }
    } elseif ($action === 'repack_product') {
        $raw_product_id = $_POST['product_id'] ?? '';
        $mode = $_POST['mode'] ?? 'existing';
        $qty = (int)($_POST['qty'] ?? 0);

        if ($qty <= 0) {
            $message = 'Tentukan jumlah botol yang ingin dikemas (qty harus lebih dari 0)!';
            $message_type = 'error';
        } elseif ($mode === 'new_variant' || strpos($raw_product_id, 'new_') === 0) {
            // Mode: Buat Varian Kemasan Baru Langsung & Repack
            $formula_id = (int)str_replace('new_', '', $raw_product_id);
            if ($formula_id <= 0) {
                $formula_id = (int)($_POST['new_formula_id'] ?? 0);
            }
            $product_name = sanitizeInput($_POST['new_product_name'] ?? '');
            $size_ml = (float)($_POST['new_size_ml'] ?? 50);
            $bottle_id = !empty($_POST['new_bottle_id']) ? (int)$_POST['new_bottle_id'] : null;
            $harga_jual = (float)($_POST['new_harga_jual'] ?? 0);

            if ($size_ml <= 0 || $harga_jual < 0) {
                $message = 'Ukuran kemasan botol harus > 0 ml dan harga jual tidak boleh negatif!';
                $message_type = 'error';
            } else {
                try {
                    $db->beginTransaction();

                    $stmtF = $db->prepare("SELECT f.name, COALESCE(b.volume_ml, 0) as bulk_stock 
                        FROM formulas f 
                        LEFT JOIN bulk_liquids b ON f.id = b.formula_id 
                        WHERE f.id = :id FOR UPDATE");
                    $stmtF->execute([':id' => $formula_id]);
                    $formulaData = $stmtF->fetch(PDO::FETCH_ASSOC);

                    if (!$formulaData) {
                        throw new RuntimeException('Formula tidak ditemukan!');
                    }

                    $bulkNeeded = $size_ml * $qty;
                    $bulkAvailable = (float)$formulaData['bulk_stock'];
                    if ($bulkAvailable < $bulkNeeded) {
                        throw new RuntimeException("Cairan bulk tidak cukup! Butuh " . formatQty($bulkNeeded) . " ml {$formulaData['name']}, tersedia " . formatQty($bulkAvailable) . " ml.");
                    }

                    $bottleMat = null;
                    if ($bottle_id) {
                        $stmtB = $db->prepare("SELECT id, name, stock, unit FROM materials WHERE id = :id FOR UPDATE");
                        $stmtB->execute([':id' => $bottle_id]);
                        $bottleMat = $stmtB->fetch(PDO::FETCH_ASSOC);
                        if (!$bottleMat) {
                            throw new RuntimeException('Material botol tidak ditemukan!');
                        }
                        if ((float)$bottleMat['stock'] < $qty) {
                            throw new RuntimeException("Stok botol kemasan '{$bottleMat['name']}' tidak cukup! Butuh {$qty} {$bottleMat['unit']}, tersedia " . formatQty($bottleMat['stock']) . " {$bottleMat['unit']}.");
                        }
                    }

                    if (empty($product_name)) {
                        $product_name = $formulaData['name'] . ' ' . $size_ml . 'ml';
                    }

                    // 1. Buat record produk baru
                    $stmtInsP = $db->prepare("INSERT INTO products (name, formula_id, bottle_material_id, size_ml, stock, min_stock, harga_jual, deskripsi) 
                        VALUES (:name, :fid, :bid, :size, :qty, 5, :harga, 'Dikemas langsung dari cairan bulk maserasi')");
                    $stmtInsP->execute([
                        ':name' => $product_name,
                        ':fid' => $formula_id,
                        ':bid' => $bottle_id,
                        ':size' => $size_ml,
                        ':qty' => $qty,
                        ':harga' => $harga_jual
                    ]);
                    $new_product_id = (int)$db->lastInsertId();

                    // 2. Potong cairan bulk
                    $deductBulk = $db->prepare("UPDATE bulk_liquids SET volume_ml = volume_ml - :needed WHERE formula_id = :fid AND volume_ml >= :needed_chk");
                    $deductBulk->execute([':needed' => $bulkNeeded, ':needed_chk' => $bulkNeeded, ':fid' => $formula_id]);

                    // 3. Potong botol kemasan jika ada
                    if ($bottleMat) {
                        $deductBot = $db->prepare("UPDATE materials SET stock = stock - :qty WHERE id = :id AND stock >= :qty_chk");
                        $deductBot->execute([':qty' => $qty, ':qty_chk' => $qty, ':id' => $bottleMat['id']]);
                    }

                    // 4. Catat riwayat repacks
                    $repackStmt = $db->prepare("INSERT INTO repacks (product_id, qty, bulk_used_ml, user_id) VALUES (:pid, :qty, :bused, :uid)");
                    $repackStmt->execute([':pid' => $new_product_id, ':qty' => $qty, ':bused' => $bulkNeeded, ':uid' => $user_id]);
                    $repackId = (int)$db->lastInsertId();

                    // 5. Catat stock movements (bulk, bottle, finished product)
                    recordStockMovement($db, 'bulk', $formula_id, -(float)$bulkNeeded, 'ml', 'repack_bulk_used', $repackId, "Repack varian baru {$product_name} ({$qty} pcs)");
                    if ($bottleMat) {
                        recordStockMovement($db, 'material', (int)$bottleMat['id'], -(float)$qty, $bottleMat['unit'], 'repack_bottle_used', $repackId, "Pemakaian botol kemasan untuk {$product_name}");
                    }
                    recordStockMovement($db, 'product', $new_product_id, (float)$qty, 'pcs', 'repack_output', $repackId, "Hasil repack produk baru {$product_name}");

                    $db->commit();
                    logAction('Repack', "+ {$qty} pcs {$product_name} (varian baru, menggunakan " . formatQty($bulkNeeded) . " ml bulk)", $db);
                    $message = "Repack berhasil! Varian produk baru '{$product_name}' dibuat dan +{$qty} botol selesai dikemas siap jual.";
                    $message_type = 'success';
                } catch (Throwable $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    $message = 'Gagal memproses repack: ' . $e->getMessage();
                    $message_type = 'error';
                }
            }
        } else {
            // Mode: Repack ke Produk Jadi yang Sudah Terdaftar
            $product_id = (int)$raw_product_id;

            if ($product_id <= 0) {
                $message = 'Pilih produk jadi parfum yang ingin dikemas!';
                $message_type = 'error';
            } else {
                try {
                    $db->beginTransaction();

                    $stmtP = $db->prepare("SELECT p.*, f.name as formula_name, b.volume_ml as bulk_stock 
                        FROM products p 
                        JOIN formulas f ON p.formula_id = f.id 
                        LEFT JOIN bulk_liquids b ON p.formula_id = b.formula_id 
                        WHERE p.id = :id FOR UPDATE");
                    $stmtP->execute([':id' => $product_id]);
                    $prod = $stmtP->fetch(PDO::FETCH_ASSOC);

                    if (!$prod) {
                        throw new RuntimeException('Produk tidak ditemukan!');
                    }

                    // Pastikan row bulk_liquids dikunci
                    $stmtLockBulk = $db->prepare("SELECT volume_ml FROM bulk_liquids WHERE formula_id = :fid FOR UPDATE");
                    $stmtLockBulk->execute([':fid' => $prod['formula_id']]);
                    $lockedBulk = $stmtLockBulk->fetchColumn();
                    $bulkAvailable = $lockedBulk !== false ? (float)$lockedBulk : 0.0;
                    $bulkNeeded = (float)$prod['size_ml'] * $qty;

                    if ($bulkAvailable < $bulkNeeded) {
                        throw new RuntimeException("Cairan bulk tidak cukup! Butuh " . formatQty($bulkNeeded) . " ml {$prod['formula_name']}, tersedia " . formatQty($bulkAvailable) . " ml.");
                    }

                    $bottleMat = null;
                    if (!empty($prod['bottle_material_id'])) {
                        $stmtB = $db->prepare("SELECT id, name, stock, unit FROM materials WHERE id = :id FOR UPDATE");
                        $stmtB->execute([':id' => $prod['bottle_material_id']]);
                        $bottleMat = $stmtB->fetch(PDO::FETCH_ASSOC);
                        if ($bottleMat && (float)$bottleMat['stock'] < $qty) {
                            throw new RuntimeException("Stok botol kemasan '{$bottleMat['name']}' tidak cukup! Butuh {$qty} {$bottleMat['unit']}, tersedia " . formatQty($bottleMat['stock']) . " {$bottleMat['unit']}.");
                        }
                    }

                    // 1. Deduct bulk liquid
                    $deductBulk = $db->prepare("UPDATE bulk_liquids SET volume_ml = volume_ml - :needed WHERE formula_id = :fid AND volume_ml >= :needed_chk");
                    $deductBulk->execute([':needed' => $bulkNeeded, ':needed_chk' => $bulkNeeded, ':fid' => $prod['formula_id']]);

                    // 2. Deduct bottle material if exists
                    if ($bottleMat) {
                        $deductBot = $db->prepare("UPDATE materials SET stock = stock - :qty WHERE id = :id AND stock >= :qty_chk");
                        $deductBot->execute([':qty' => $qty, ':qty_chk' => $qty, ':id' => $bottleMat['id']]);
                    }

                    // 3. Add to product stock
                    $addProd = $db->prepare("UPDATE products SET stock = stock + :qty WHERE id = :id");
                    $addProd->execute([':qty' => $qty, ':id' => $product_id]);

                    // 4. Record repacks
                    $repackStmt = $db->prepare("INSERT INTO repacks (product_id, qty, bulk_used_ml, user_id) VALUES (:pid, :qty, :bused, :uid)");
                    $repackStmt->execute([':pid' => $product_id, ':qty' => $qty, ':bused' => $bulkNeeded, ':uid' => $user_id]);
                    $repackId = (int)$db->lastInsertId();

                    // 5. Record stock movements
                    recordStockMovement($db, 'bulk', (int)$prod['formula_id'], -(float)$bulkNeeded, 'ml', 'repack_bulk_used', $repackId, "Repack {$prod['name']} ({$qty} pcs)");
                    if ($bottleMat) {
                        recordStockMovement($db, 'material', (int)$bottleMat['id'], -(float)$qty, $bottleMat['unit'], 'repack_bottle_used', $repackId, "Pemakaian botol kemasan untuk {$prod['name']}");
                    }
                    recordStockMovement($db, 'product', $product_id, (float)$qty, 'pcs', 'repack_output', $repackId, "Hasil repack produk {$prod['name']}");

                    $db->commit();
                    logAction('Repack', "+ {$qty} pcs {$prod['name']} (menggunakan " . formatQty($bulkNeeded) . " ml bulk)", $db);
                    $message = "Repack berhasil! +{$qty} botol {$prod['name']} selesai dikemas dan siap dijual.";
                    $message_type = 'success';
                } catch (Throwable $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    $message = 'Gagal memproses repack: ' . $e->getMessage();
                    $message_type = 'error';
                }
            }
        }
    }
}

// -----------------------------------------------------------------------------
// Data Queries
// -----------------------------------------------------------------------------

// Fetch Formulas for Bulk Batch Form
$formulas = [];
$stmtF = $db->query("SELECT f.id, f.name, COALESCE(b.volume_ml, 0) as bulk_available 
    FROM formulas f 
    LEFT JOIN bulk_liquids b ON f.id = b.formula_id 
    ORDER BY f.name ASC");
$formulas = $stmtF->fetchAll(PDO::FETCH_ASSOC);

// Fetch Formula items with stock for live bulk calculator
$formulaDetails = [];
$stmtFD = $db->query("SELECT fi.formula_id, fi.qty_per_100ml, m.id as material_id, m.name, m.unit, m.stock 
    FROM formula_items fi 
    JOIN materials m ON fi.material_id = m.id");
while ($row = $stmtFD->fetch(PDO::FETCH_ASSOC)) {
    $formulaDetails[$row['formula_id']][] = $row;
}

// Fetch ALL Bulk Liquids for Repack tab
$bulkLiquids = [];
$stmtBL = $db->query("SELECT b.formula_id, b.volume_ml, b.min_ml, f.name as formula_name 
    FROM bulk_liquids b 
    JOIN formulas f ON b.formula_id = f.id 
    ORDER BY b.volume_ml DESC, f.name ASC");
$bulkLiquids = $stmtBL->fetchAll(PDO::FETCH_ASSOC);

// Fetch All Products for Repack Form
$products = [];
$stmtP = $db->query("SELECT p.*, f.name as formula_name, COALESCE(b.volume_ml, 0) as bulk_available, 
    m.name as bottle_name, COALESCE(m.stock, 0) as bottle_stock, m.unit as bottle_unit 
    FROM products p 
    JOIN formulas f ON p.formula_id = f.id 
    LEFT JOIN bulk_liquids b ON p.formula_id = b.formula_id 
    LEFT JOIN materials m ON p.bottle_material_id = m.id 
    ORDER BY f.name ASC, p.name ASC");
$products = $stmtP->fetchAll(PDO::FETCH_ASSOC);

// Fetch Bottle Materials for creating new variants
$bottleMaterials = [];
$stmtBot = $db->query("SELECT id, name, stock, unit FROM materials WHERE category = 'Botol' ORDER BY name ASC");
$bottleMaterials = $stmtBot->fetchAll(PDO::FETCH_ASSOC);

// Fetch Production Histories
$bulkHistory = [];
$stmtBH = $db->query("SELECT bp.*, f.name as formula_name, u.nama_lengkap as user_name 
    FROM bulk_productions bp 
    JOIN formulas f ON bp.formula_id = f.id 
    LEFT JOIN users u ON bp.user_id = u.id 
    ORDER BY bp.created_at DESC LIMIT 20");
$bulkHistory = $stmtBH->fetchAll(PDO::FETCH_ASSOC);

$repackHistory = [];
$stmtRH = $db->query("SELECT r.*, p.name as product_name, p.size_ml, u.nama_lengkap as user_name 
    FROM repacks r 
    JOIN products p ON r.product_id = p.id 
    LEFT JOIN users u ON r.user_id = u.id 
    ORDER BY r.created_at DESC LIMIT 20");
$repackHistory = $stmtRH->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Produksi Parfum — <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <script src="assets/js/theme.js"></script>
</head>
<body>
    <div class="main-container">
        <?php require_once 'sidebar.php'; ?>

        <main class="main-content">
            <header class="top-nav">
                <div class="top-nav-left">
                    <button class="sidebar-toggle-btn" id="sidebarToggle" aria-label="Toggle Navigation">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                    </button>
                    <div class="page-title-box">
                        <h1>Produksi Parfum</h1>
                        <p>Batching cairan bulk maserasi & Repack botol jadi siap jual</p>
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
                        <div style="display: flex; align-items: center; justify-content: space-between; width: 100%; flex-wrap: wrap; gap: 10px;">
                            <div><?php echo e($message); ?></div>
                            <?php if (!empty($cta_link)): ?>
                                <a href="<?php echo e($cta_link); ?>" class="btn btn-primary btn-sm" style="text-decoration: none;"><?php echo e($cta_label); ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Tab Navigation -->
                <div class="card" style="margin-bottom: 24px;">
                    <div class="tabs-header">
                        <a href="produksi.php?tab=bulk" class="tab-btn <?php echo ($tab === 'bulk') ? 'active' : ''; ?>">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align: middle; margin-right: 6px;"><path d="M9 3h6l3 7H6L9 3z"/><path d="M6 10v8a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-8"/><line x1="12" y1="14" x2="12" y2="18"/></svg>
                            1. Batch Bulk (Racik Cairan)
                        </a>
                        <a href="produksi.php?tab=repack" class="tab-btn <?php echo ($tab === 'repack') ? 'active' : ''; ?>">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align: middle; margin-right: 6px;"><path d="M12 2C8 2 8 5 8 5v3h8V5s0-3-4-3z"/><rect x="6" y="8" width="12" height="14" rx="2"/><line x1="12" y1="12" x2="12" y2="16"/></svg>
                            2. Repack (Kemas ke Botol)
                        </a>
                    </div>

                    <div class="card-body">
                        <?php if ($tab === 'bulk'): ?>
                            <!-- ========================================================================= -->
                            <!-- TAB 1: BATCH BULK -->
                            <!-- ========================================================================= -->
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 24px;">
                                <!-- Form Batch Bulk -->
                                <form method="POST" action="produksi.php?tab=bulk" id="bulkForm">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="produce_bulk">
                                    
                                    <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 3h6l3 7H6L9 3z"/><path d="M6 10v8a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-8"/><line x1="12" y1="14" x2="12" y2="18"/></svg>
                                        Form Produksi Batch Bulk
                                    </h3>
                                    
                                    <div class="form-group">
                                        <label for="formulaSelect">Formula / Aroma Parfum *</label>
                                        <select id="formulaSelect" name="formula_id" required onchange="updateBulkNeeds()">
                                            <option value="">Pilih Formula...</option>
                                            <?php foreach ($formulas as $f): ?>
                                                <option value="<?php echo $f['id']; ?>" <?php echo ($preset_formula_id === (int)$f['id']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($f['name']); ?> (Bulk saat ini: <?php echo formatQty($f['bulk_available'] ?? 0); ?> ml)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="form-group">
                                        <label for="volumeInput">Volume Produksi (ml) *</label>
                                        <input type="number" id="volumeInput" name="volume_ml" step="any" min="1" required placeholder="misal: 500, 1000" oninput="updateBulkNeeds()">
                                        <span class="hint">Jumlah total cairan maserasi yang ingin dihasilkan.</span>
                                    </div>

                                    <div id="bulkNeedsBox" style="display: none; background: #121212; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 16px; margin-bottom: 20px;">
                                        <div style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--primary-accent); margin-bottom: 10px;">
                                            Estimasi Kebutuhan Bahan Baku:
                                        </div>
                                        <ul id="bulkNeedsList" style="list-style: none; display: flex; flex-direction: column; gap: 8px; font-size: 13px;">
                                        </ul>
                                    </div>

                                    <button type="submit" class="btn btn-primary btn-full" id="btnSubmitBulk">
                                        Eksekusi Batch Bulk & Potong Bahan
                                    </button>
                                </form>

                                <!-- Riwayat Batch Bulk -->
                                <div>
                                    <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 16px;">Riwayat Batch Bulk Terakhir</h3>
                                    <div class="table-responsive" style="max-height: 420px; overflow-y: auto;">
                                        <table class="table">
                                            <thead>
                                                <tr>
                                                    <th>Formula</th>
                                                    <th style="text-align: right;">Volume</th>
                                                    <th>Waktu</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (empty($bulkHistory)): ?>
                                                <tr>
                                                    <td colspan="3" style="text-align: center; color: var(--text-muted); padding: 20px;">Belum ada riwayat batch bulk.</td>
                                                </tr>
                                                <?php else: ?>
                                                <?php foreach ($bulkHistory as $bh): ?>
                                                <tr>
                                                    <td style="font-weight: 600;"><?php echo htmlspecialchars($bh['formula_name']); ?></td>
                                                    <td style="text-align: right; color: var(--primary-accent); font-weight: 700;">+<?php echo formatQty($bh['volume_ml']); ?> ml</td>
                                                    <td style="font-size: 11px; color: var(--text-muted);"><?php echo date('d M, H:i', strtotime($bh['created_at'])); ?></td>
                                                </tr>
                                                <?php endforeach; ?>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                        <?php else: ?>
                            <!-- ========================================================================= -->
                            <!-- TAB 2: REPACK BOTOL JADI -->
                            <!-- ========================================================================= -->
                            
                            <!-- 1. DAFTAR PERSEDIAAN CAIRAN BULK TERSEDIA -->
                            <div style="background: #141414; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 18px 20px; margin-bottom: 24px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
                                    <div>
                                        <h4 style="font-size: 14px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--primary-accent); margin: 0; display: flex; align-items: center; gap: 6px;">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 3h6l3 7H6L9 3z"/><path d="M6 10v8a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-8"/></svg>
                                            Persediaan Cairan Bulk Siap Repack
                                        </h4>
                                        <p style="font-size: 12px; color: var(--text-secondary); margin: 2px 0 0 0;">Cairan hasil maserasi batch yang siap dikemas ke dalam botol parfum.</p>
                                    </div>
                                    <a href="produksi.php?tab=bulk" class="btn btn-secondary btn-sm">
                                        + Tambah Batch Bulk
                                    </a>
                                </div>

                                <div class="table-responsive">
                                    <table class="table" style="background: #111111; border-radius: var(--radius-sm); overflow: hidden;">
                                        <thead>
                                            <tr>
                                                <th>Formula / Aroma</th>
                                                <th style="text-align: right;">Stok Bulk Tersedia</th>
                                                <th>Varian Produk Terdaftar</th>
                                                <th>Status</th>
                                                <th style="text-align: center;">Tindakan Cepat</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($bulkLiquids)): ?>
                                            <tr>
                                                <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 20px;">Belum ada cairan bulk dalam sistem. Silakan buat batch bulk terlebih dahulu.</td>
                                            </tr>
                                            <?php else: ?>
                                            <?php foreach ($bulkLiquids as $bl): ?>
                                                <?php 
                                                    $vol = (float)$bl['volume_ml'];
                                                    $matchingProds = array_filter($products, function($p) use ($bl) {
                                                        return (int)$p['formula_id'] === (int)$bl['formula_id'];
                                                    });
                                                ?>
                                                <tr>
                                                    <td>
                                                        <strong style="color: var(--text-primary); font-size: 13px;"><?php echo htmlspecialchars($bl['formula_name']); ?></strong>
                                                    </td>
                                                    <td style="text-align: right;">
                                                        <span style="font-size: 14px; font-weight: 700; color: <?php echo ($vol > 0) ? 'var(--primary-accent)' : 'var(--text-muted)'; ?>;">
                                                            <?php echo formatQty($vol); ?> ml
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <?php if (empty($matchingProds)): ?>
                                                            <span class="badge badge-warning" style="font-size: 10px;">Belum ada varian botol</span>
                                                        <?php else: ?>
                                                            <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                                                                <?php foreach ($matchingProds as $mp): ?>
                                                                    <span class="badge badge-info" style="font-size: 10px;">
                                                                        <?php echo htmlspecialchars($mp['size_ml']); ?>ml (Stok: <?php echo $mp['stock']; ?> pcs)
                                                                    </span>
                                                                <?php endforeach; ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($vol > 0): ?>
                                                            <span class="stock-status-pill safe"><span class="stock-dot"></span>Siap Kemas</span>
                                                        <?php else: ?>
                                                            <span class="stock-status-pill critical"><span class="stock-dot"></span>Bulk Habis</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td style="text-align: center;">
                                                        <?php if ($vol > 0): ?>
                                                            <button type="button" class="btn btn-primary btn-sm" onclick='selectBulkForRepack(<?php echo (int)$bl['formula_id']; ?>, <?php echo json_encode($bl['formula_name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?php echo (float)$vol; ?>)'>
                                                                Kemas Formula Ini
                                                            </button>
                                                        <?php else: ?>
                                                            <a href="produksi.php?tab=bulk&formula_id=<?php echo $bl['formula_id']; ?>" class="btn btn-secondary btn-sm">
                                                                Racik Batch
                                                            </a>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- 2. FORM REPACK & RIWAYAT -->
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 24px;">
                                <!-- Form Repack -->
                                <form method="POST" action="produksi.php?tab=repack" id="repackForm">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="repack_product">
                                    <input type="hidden" name="mode" id="repackMode" value="existing">
                                    <input type="hidden" name="new_formula_id" id="newFormulaId" value="">
                                    
                                    <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 16px; display: flex; align-items: center; gap: 8px;">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2C8 2 8 5 8 5v3h8V5s0-3-4-3z"/><rect x="6" y="8" width="12" height="14" rx="2"/><line x1="12" y1="12" x2="12" y2="16"/></svg>
                                        Eksekusi Repack Botol Jadi
                                    </h3>

                                    <div class="form-group">
                                        <label for="prodSelect">Pilih Formula Cairan Bulk & Kemasan *</label>
                                        <select id="prodSelect" name="product_id" required onchange="onRepackProductChange()">
                                            <option value="">Pilih Cairan Bulk / Produk Target...</option>
                                            
                                            <?php 
                                                $groupedProducts = [];
                                                foreach ($products as $p) {
                                                    $groupedProducts[$p['formula_id']][] = $p;
                                                }
                                            ?>
                                            
                                            <?php foreach ($bulkLiquids as $bl): ?>
                                                <?php 
                                                    $fid = $bl['formula_id'];
                                                    $bVol = (float)$bl['volume_ml'];
                                                    $fName = $bl['formula_name'];
                                                    $prods = $groupedProducts[$fid] ?? [];
                                                ?>
                                                <optgroup label="Cairan Bulk: <?php echo htmlspecialchars($fName); ?> (Tersedia: <?php echo formatQty($bVol); ?> ml)">
                                                    <?php if (!empty($prods)): ?>
                                                        <?php foreach ($prods as $p): ?>
                                                            <option value="<?php echo $p['id']; ?>"
                                                                data-formula-id="<?php echo $fid; ?>"
                                                                data-formula="<?php echo htmlspecialchars($fName); ?>"
                                                                data-size="<?php echo $p['size_ml']; ?>"
                                                                data-bulk="<?php echo $bVol; ?>"
                                                                data-botstock="<?php echo $p['bottle_stock'] ?? 9999; ?>"
                                                                data-botname="<?php echo htmlspecialchars($p['bottle_name'] ?? ''); ?>"
                                                                data-is-new="0"
                                                                <?php echo ($preset_formula_id === $fid) ? 'selected' : ''; ?>>
                                                                🧴 <?php echo htmlspecialchars($p['name']); ?> (Ukuran <?php echo formatQty($p['size_ml']); ?> ml) — Bulk: <?php echo formatQty($bVol); ?> ml
                                                            </option>
                                                        <?php endforeach; ?>
                                                    <?php endif; ?>
                                                    
                                                    <!-- Pilihan kemas varian baru -->
                                                    <option value="new_<?php echo $fid; ?>"
                                                        data-formula-id="<?php echo $fid; ?>"
                                                        data-formula="<?php echo htmlspecialchars($fName); ?>"
                                                        data-bulk="<?php echo $bVol; ?>"
                                                        data-is-new="1">
                                                        ✨ + Kemas <?php echo htmlspecialchars($fName); ?> ke Varian Botol Baru (Ukuran Bebas)
                                                    </option>
                                                </optgroup>
                                            <?php endforeach; ?>
                                        </select>
                                        <span class="hint">Pilih varian botol yang sudah ada atau buat varian ukuran baru secara langsung.</span>
                                    </div>

                                    <!-- Dynamic Section for New Variant Creation -->
                                    <div id="newVariantBox" style="display: none; background: #131313; border: 1px solid var(--primary-accent); border-radius: var(--radius-md); padding: 18px; margin-bottom: 20px;">
                                        <div style="font-size: 13px; font-weight: 700; color: var(--primary-accent); margin-bottom: 12px; display:flex; align-items:center; gap:6px;">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
                                            Pengaturan Varian Botol Baru: <span id="newVariantFormulaName" style="color:var(--text-primary); margin-left:4px;"></span>
                                        </div>

                                        <div class="form-group">
                                            <label for="newProdName">Nama Varian Produk Jadi *</label>
                                            <input type="text" id="newProdName" name="new_product_name" placeholder="misal: Velvet Oud 50ml Eau de Parfum">
                                        </div>

                                        <div class="form-row">
                                            <div class="form-group">
                                                <label for="newSizeMl">Ukuran Kemasan (ml per botol) *</label>
                                                <input type="number" id="newSizeMl" name="new_size_ml" step="any" min="1" value="50" oninput="updateRepackNeeds()">
                                            </div>
                                            <div class="form-group">
                                                <label for="newHargaJual">Harga Jual per Botol (Rp)</label>
                                                <input type="number" id="newHargaJual" name="new_harga_jual" step="1000" min="0" placeholder="misal: 199000">
                                            </div>
                                        </div>

                                        <div class="form-group" style="margin-bottom:0;">
                                            <label for="newBottleId">Botol Kosong Kemasan (Material)</label>
                                            <select id="newBottleId" name="new_bottle_id" onchange="updateRepackNeeds()">
                                                <option value="">Pilih Material Botol (Opsional)...</option>
                                                <?php foreach ($bottleMaterials as $bm): ?>
                                                    <option value="<?php echo $bm['id']; ?>" data-stock="<?php echo (float)$bm['stock']; ?>" data-name="<?php echo htmlspecialchars($bm['name']); ?>">
                                                        <?php echo htmlspecialchars($bm['name']); ?> (Tersedia: <?php echo formatQty($bm['stock']); ?> pcs)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label for="repackQty">Jumlah Botol yang Dikemas (Qty pcs) *</label>
                                        <input type="number" id="repackQty" name="qty" min="1" step="1" required placeholder="misal: 10, 25, 50" oninput="updateRepackNeeds()">
                                    </div>

                                    <div id="repackNeedsBox" style="display: none; background: #121212; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 16px; margin-bottom: 20px;">
                                        <div style="font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--primary-accent); margin-bottom: 10px;">
                                            Kebutuhan Repack:
                                        </div>
                                        <ul id="repackNeedsList" style="list-style: none; display: flex; flex-direction: column; gap: 8px; font-size: 13px;">
                                        </ul>
                                    </div>

                                    <button type="submit" class="btn btn-primary btn-full" id="btnSubmitRepack">
                                        Konfirmasi Repack & Tambah Stok Produk
                                    </button>
                                </form>

                                <!-- Riwayat Repack -->
                                <div>
                                    <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 16px;">Riwayat Repack Terakhir</h3>
                                    <div class="table-responsive" style="max-height: 480px; overflow-y: auto;">
                                        <table class="table">
                                            <thead>
                                                <tr>
                                                    <th>Produk Jadi</th>
                                                    <th style="text-align: right;">Jumlah Botol</th>
                                                    <th style="text-align: right;">Bulk Digunakan</th>
                                                    <th>Waktu</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (empty($repackHistory)): ?>
                                                <tr>
                                                    <td colspan="4" style="text-align: center; color: var(--text-muted); padding: 20px;">Belum ada riwayat repack.</td>
                                                </tr>
                                                <?php else: ?>
                                                <?php foreach ($repackHistory as $rh): ?>
                                                <tr>
                                                    <td style="font-weight: 600;"><?php echo htmlspecialchars($rh['product_name']); ?></td>
                                                    <td style="text-align: right; color: #4ade80; font-weight: 700;">+<?php echo $rh['qty']; ?> pcs</td>
                                                    <td style="text-align: right; color: var(--text-muted);">-<?php echo formatQty($rh['bulk_used_ml']); ?> ml</td>
                                                    <td style="font-size: 11px; color: var(--text-muted);"><?php echo date('d M, H:i', strtotime($rh['created_at'])); ?></td>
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
                </div>

            </div>
        </main>
    </div>

    <script>
    const formulaDetails = <?php echo json_encode($formulaDetails); ?>;

    function updateBulkNeeds() {
        const fid = document.getElementById('formulaSelect')?.value;
        const vol = parseFloat(document.getElementById('volumeInput')?.value) || 0;
        const box = document.getElementById('bulkNeedsBox');
        const list = document.getElementById('bulkNeedsList');
        const btn = document.getElementById('btnSubmitBulk');

        if (!fid || vol <= 0) {
            if (box) box.style.display = 'none';
            if (btn) btn.disabled = false;
            return;
        }

        const items = formulaDetails[fid] || [];
        if (items.length === 0) {
            box.style.display = 'block';
            list.innerHTML = '<li style="color: #f87171;">Formula ini belum memiliki komposisi bahan! Silakan lengkapi di menu Formula Racikan.</li>';
            btn.disabled = true;
            return;
        }

        box.style.display = 'block';
        list.innerHTML = '';
        let allOk = true;

        items.forEach(it => {
            const need = (parseFloat(it.qty_per_100ml) * vol) / 100;
            const stock = parseFloat(it.stock);
            const ok = stock >= need;
            if (!ok) allOk = false;

            const li = document.createElement('li');
            li.style.display = 'flex';
            li.style.justifyContent = 'space-between';
            const leftSpan = document.createElement('span');
            leftSpan.textContent = it.name;
            const rightSpan = document.createElement('span');
            rightSpan.style.fontWeight = '700';
            rightSpan.style.color = ok ? '#4ade80' : '#f87171';
            rightSpan.textContent = `${need.toFixed(2)} ${it.unit} (tersedia: ${stock.toFixed(2)}) ${!ok ? '· Kurang!' : '✓'}`;
            li.appendChild(leftSpan);
            li.appendChild(rightSpan);
            list.appendChild(li);
        });

        btn.disabled = !allOk;
    }

    function onRepackProductChange() {
        const select = document.getElementById('prodSelect');
        if (!select || !select.value) {
            const box = document.getElementById('newVariantBox');
            if (box) box.style.display = 'none';
            updateRepackNeeds();
            return;
        }

        const opt = select.selectedOptions[0];
        const isNew = opt.dataset.isNew === '1';
        const formulaName = opt.dataset.formula || '';
        const formulaId = opt.dataset.formulaId || '';

        const newBox = document.getElementById('newVariantBox');
        if (isNew) {
            if (newBox) newBox.style.display = 'block';
            document.getElementById('repackMode').value = 'new_variant';
            document.getElementById('newFormulaId').value = formulaId;
            document.getElementById('newVariantFormulaName').textContent = formulaName;
            
            const sizeInput = document.getElementById('newSizeMl');
            const nameInput = document.getElementById('newProdName');
            if (nameInput) {
                nameInput.value = formulaName + ' ' + (sizeInput.value || 50) + 'ml';
            }
        } else {
            if (newBox) newBox.style.display = 'none';
            document.getElementById('repackMode').value = 'existing';
            document.getElementById('newFormulaId').value = '';
        }

        updateRepackNeeds();
    }

    function selectBulkForRepack(formulaId, formulaName, volumeMl) {
        const select = document.getElementById('prodSelect');
        if (!select) return;

        let found = false;
        // Prioritas 1: Cari produk eksisting yang terhubung ke formula ini
        for (let i = 0; i < select.options.length; i++) {
            const opt = select.options[i];
            if (opt.dataset.formulaId == formulaId && opt.dataset.isNew !== '1') {
                select.selectedIndex = i;
                found = true;
                break;
            }
        }

        // Prioritas 2: Jika belum ada produk terdaftar, pilih opsi varian baru
        if (!found) {
            for (let i = 0; i < select.options.length; i++) {
                const opt = select.options[i];
                if (opt.dataset.formulaId == formulaId && opt.dataset.isNew === '1') {
                    select.selectedIndex = i;
                    break;
                }
            }
        }

        onRepackProductChange();
        const qtyInput = document.getElementById('repackQty');
        if (qtyInput) qtyInput.focus();
        const formEl = document.getElementById('repackForm');
        if (formEl) formEl.scrollIntoView({ behavior: 'smooth' });
    }

    function updateRepackNeeds() {
        const select = document.getElementById('prodSelect');
        const qty = parseInt(document.getElementById('repackQty')?.value) || 0;
        const box = document.getElementById('repackNeedsBox');
        const list = document.getElementById('repackNeedsList');
        const btn = document.getElementById('btnSubmitRepack');

        if (!select || !select.value || qty <= 0) {
            if (box) box.style.display = 'none';
            if (btn) btn.disabled = false;
            return;
        }

        const opt = select.selectedOptions[0];
        const isNew = opt.dataset.isNew === '1';
        const formulaName = opt.dataset.formula || '';
        const bulkStock = parseFloat(opt.dataset.bulk) || 0;

        let sizeMl = 0;
        let botName = '';
        let botStock = 9999;

        if (isNew) {
            sizeMl = parseFloat(document.getElementById('newSizeMl')?.value) || 50;
            const botSelect = document.getElementById('newBottleId');
            if (botSelect && botSelect.value) {
                const botOpt = botSelect.selectedOptions[0];
                botName = botOpt.dataset.name || '';
                botStock = parseFloat(botOpt.dataset.stock) || 0;
            }
        } else {
            sizeMl = parseFloat(opt.dataset.size) || 0;
            botName = opt.dataset.botname || '';
            botStock = parseFloat(opt.dataset.botstock) || 9999;
        }

        const bulkNeeded = sizeMl * qty;
        const bulkOk = bulkStock >= bulkNeeded;
        let bottleOk = true;

        if (box) box.style.display = 'block';
        if (list) list.innerHTML = '';

        const liBulk = document.createElement('li');
        liBulk.style.display = 'flex';
        liBulk.style.justifyContent = 'space-between';
        const bulkLeft = document.createElement('span');
        bulkLeft.appendChild(document.createTextNode('Cairan Bulk: '));
        const bulkBold = document.createElement('b');
        bulkBold.textContent = formulaName;
        bulkLeft.appendChild(bulkBold);
        const bulkRight = document.createElement('span');
        bulkRight.style.fontWeight = '700';
        bulkRight.style.color = bulkOk ? '#4ade80' : '#f87171';
        bulkRight.textContent = `${bulkNeeded.toFixed(1)} ml (tersedia: ${bulkStock.toFixed(1)} ml) ${!bulkOk ? '· Kurang!' : '✓'}`;
        liBulk.appendChild(bulkLeft);
        liBulk.appendChild(bulkRight);
        if (list) list.appendChild(liBulk);

        if (botName) {
            bottleOk = botStock >= qty;
            const liBot = document.createElement('li');
            liBot.style.display = 'flex';
            liBot.style.justifyContent = 'space-between';
            const botLeft = document.createElement('span');
            botLeft.appendChild(document.createTextNode('Botol Kemasan: '));
            const botBold = document.createElement('b');
            botBold.textContent = botName;
            botLeft.appendChild(botBold);
            const botRight = document.createElement('span');
            botRight.style.fontWeight = '700';
            botRight.style.color = bottleOk ? '#4ade80' : '#f87171';
            botRight.textContent = `${qty} pcs (tersedia: ${botStock} pcs) ${!bottleOk ? '· Kurang!' : '✓'}`;
            liBot.appendChild(botLeft);
            liBot.appendChild(botRight);
            if (list) list.appendChild(liBot);
        }

        if (btn) btn.disabled = !(bulkOk && bottleOk);
    }

    // Auto-trigger on page load if preset formula is passed
    document.addEventListener('DOMContentLoaded', function() {
        if (document.getElementById('formulaSelect')?.value) {
            updateBulkNeeds();
        }
        if (document.getElementById('prodSelect')?.value) {
            onRepackProductChange();
        }
    });
    </script>
</body>
</html>
