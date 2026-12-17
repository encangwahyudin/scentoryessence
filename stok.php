<?php
require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');

$tab = $_GET['tab'] ?? 'material';
if (!in_array($tab, ['material', 'bulk', 'fg'])) {
    $tab = 'material';
}

$levelFilter = $_GET['level'] ?? 'all';
$search = trim($_GET['search'] ?? '');

$items = [];

if ($tab === 'material') {
    $sql = "SELECT id, name, category as sub, stock, min_stock, unit FROM materials WHERE 1=1";
    $params = [];
    if (!empty($search)) {
        $sql .= " AND name LIKE :s";
        $params[':s'] = '%' . $search . '%';
    }
    $sql .= " ORDER BY (stock <= min_stock) DESC, (stock <= min_stock * 1.5) DESC, name ASC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $stk = (float)$r['stock'];
        $min = (float)$r['min_stock'];
        $lvl = ($stk <= $min) ? 'critical' : (($stk <= ($min * 1.5)) ? 'low' : 'safe');
        $items[] = [
            'id' => $r['id'],
            'name' => $r['name'],
            'sub' => $r['sub'],
            'stock' => $stk,
            'min' => $min,
            'unit' => $r['unit'],
            'level' => $lvl,
            'action_link' => 'pembelian.php'
        ];
    }
} elseif ($tab === 'bulk') {
    $sql = "SELECT b.formula_id as id, f.name, 'Cairan Bulk Maserasi' as sub, b.volume_ml as stock, b.min_ml as min_stock, 'ml' as unit 
        FROM bulk_liquids b 
        JOIN formulas f ON b.formula_id = f.id 
        WHERE 1=1";
    $params = [];
    if (!empty($search)) {
        $sql .= " AND f.name LIKE :s";
        $params[':s'] = '%' . $search . '%';
    }
    $sql .= " ORDER BY (b.volume_ml <= b.min_ml) DESC, (b.volume_ml <= b.min_ml * 1.5) DESC, f.name ASC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $stk = (float)$r['stock'];
        $min = (float)$r['min_stock'];
        $lvl = ($stk <= $min) ? 'critical' : (($stk <= ($min * 1.5)) ? 'low' : 'safe');
        $items[] = [
            'id' => $r['id'],
            'name' => $r['name'],
            'sub' => $r['sub'],
            'stock' => $stk,
            'min' => $min,
            'unit' => $r['unit'],
            'level' => $lvl,
            'action_link' => ($stk > 0) ? 'produksi.php?tab=repack&formula_id=' . $r['id'] : 'produksi.php?tab=bulk'
        ];
    }
} elseif ($tab === 'fg') {
    $sql = "SELECT p.id, p.name, CONCAT(p.size_ml, ' ml · ', f.name) as sub, p.stock, p.min_stock, 'pcs' as unit 
        FROM products p 
        JOIN formulas f ON p.formula_id = f.id 
        WHERE 1=1";
    $params = [];
    if (!empty($search)) {
        $sql .= " AND (p.name LIKE :s OR f.name LIKE :s)";
        $params[':s'] = '%' . $search . '%';
    }
    $sql .= " ORDER BY (p.stock <= p.min_stock) DESC, (p.stock <= p.min_stock * 1.5) DESC, p.name ASC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $stk = (int)$r['stock'];
        $min = (int)$r['min_stock'];
        $lvl = ($stk <= $min) ? 'critical' : (($stk <= ($min * 1.5)) ? 'low' : 'safe');
        $items[] = [
            'id' => $r['id'],
            'name' => $r['name'],
            'sub' => $r['sub'],
            'stock' => $stk,
            'min' => $min,
            'unit' => $r['unit'],
            'level' => $lvl,
            'action_link' => 'produksi.php?tab=repack'
        ];
    }
}

// Filter by level if specified
if ($levelFilter !== 'all') {
    $items = array_values(array_filter($items, function($it) use ($levelFilter) {
        return $it['level'] === $levelFilter;
    }));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitoring Stok — <?php echo APP_NAME; ?></title>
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
                        <h1>Monitoring Stok Persediaan</h1>
                        <p>Pantau persediaan bahan mentah, cairan bulk formula, dan parfum botolan</p>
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
                <!-- Tabs -->
                <div class="card" style="margin-bottom: 24px;">
                    <div class="tabs-header">
                        <a href="stok.php?tab=material&level=<?php echo urlencode($levelFilter); ?>" class="tab-btn <?php echo ($tab === 'material') ? 'active' : ''; ?>">
                            🧪 Material Bahan Baku
                        </a>
                        <a href="stok.php?tab=bulk&level=<?php echo urlencode($levelFilter); ?>" class="tab-btn <?php echo ($tab === 'bulk') ? 'active' : ''; ?>">
                            ⚗️ Cairan Bulk
                        </a>
                        <a href="stok.php?tab=fg&level=<?php echo urlencode($levelFilter); ?>" class="tab-btn <?php echo ($tab === 'fg') ? 'active' : ''; ?>">
                            🧴 Produk Jadi (FG)
                        </a>
                    </div>

                    <div class="card-body" style="padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
                        <form method="GET" action="stok.php" style="display: flex; gap: 12px; align-items: center; flex: 1; min-width: 280px; flex-wrap: wrap;">
                            <input type="hidden" name="tab" value="<?php echo htmlspecialchars($tab); ?>">
                            <div class="search-wrapper">
                                <span class="search-icon">🔍</span>
                                <input type="search" name="search" placeholder="Cari nama item persediaan…" value="<?php echo htmlspecialchars($search); ?>">
                            </div>

                            <div style="display: flex; gap: 6px; align-items: center;">
                                <a href="stok.php?tab=<?php echo $tab; ?>&level=all&search=<?php echo urlencode($search); ?>" 
                                   class="btn btn-sm <?php echo ($levelFilter === 'all') ? 'btn-primary' : 'btn-secondary'; ?>">
                                    Semua
                                </a>
                                <a href="stok.php?tab=<?php echo $tab; ?>&level=critical&search=<?php echo urlencode($search); ?>" 
                                   class="btn btn-sm <?php echo ($levelFilter === 'critical') ? 'btn-danger' : 'btn-secondary'; ?>" style="<?php echo ($levelFilter === 'critical') ? 'background: #dc2626; color: white;' : ''; ?>">
                                    Kritis
                                </a>
                                <a href="stok.php?tab=<?php echo $tab; ?>&level=low&search=<?php echo urlencode($search); ?>" 
                                   class="btn btn-sm <?php echo ($levelFilter === 'low') ? 'btn-warning' : 'btn-secondary'; ?>" style="<?php echo ($levelFilter === 'low') ? 'background: #d97706; color: white;' : ''; ?>">
                                    Rendah
                                </a>
                                <a href="stok.php?tab=<?php echo $tab; ?>&level=safe&search=<?php echo urlencode($search); ?>" 
                                   class="btn btn-sm <?php echo ($levelFilter === 'safe') ? 'btn-success' : 'btn-secondary'; ?>" style="<?php echo ($levelFilter === 'safe') ? 'background: #16a34a; color: white;' : ''; ?>">
                                    Aman
                                </a>
                            </div>

                            <?php if (!empty($search) || $levelFilter !== 'all'): ?>
                                <a href="stok.php?tab=<?php echo $tab; ?>" class="btn btn-secondary btn-sm">Reset</a>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>

                <!-- Stock List -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Daftar Status Persediaan (<?php echo count($items); ?>)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Nama Item</th>
                                    <th>Kategori / Keterangan</th>
                                    <th style="text-align: right;">Stok Tersedia</th>
                                    <th style="text-align: right;">Batas Minimum</th>
                                    <th>Status Level</th>
                                    <th style="text-align: right;">Tindakan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($items)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 40px;">
                                        Tidak ada item yang sesuai dengan filter atau pencarian.
                                    </td>
                                </tr>
                                <?php else: ?>
                                <?php foreach ($items as $it): 
                                    $label = ($it['level'] === 'critical') ? 'Kritis' : (($it['level'] === 'low') ? 'Rendah' : 'Aman');
                                ?>
                                <tr>
                                    <td style="font-weight: 700; color: var(--text-primary);">
                                        <?php echo htmlspecialchars($it['name']); ?>
                                    </td>
                                    <td style="color: var(--text-muted); font-size: 12px;">
                                        <?php echo htmlspecialchars($it['sub']); ?>
                                    </td>
                                    <td style="text-align: right; font-weight: 700; font-size: 14px;">
                                        <?php echo formatQty($it['stock']); ?> <span style="font-size: 11px; color: var(--text-muted);"><?php echo $it['unit']; ?></span>
                                    </td>
                                    <td style="text-align: right; color: var(--text-secondary);">
                                        <?php echo formatQty($it['min']); ?> <?php echo $it['unit']; ?>
                                    </td>
                                    <td>
                                        <span class="stock-status-pill <?php echo $it['level']; ?>">
                                            <span class="stock-dot"></span>
                                            <?php echo $label; ?>
                                        </span>
                                    </td>
                                    <td style="text-align: right;">
                                        <a href="<?php echo $it['action_link']; ?>" class="btn btn-secondary btn-sm">
                                            <?php 
                                            if ($tab === 'material') echo '📦 Restock';
                                            elseif ($tab === 'bulk') echo ($it['stock'] > 0) ? '🧴 Kemas (Repack)' : '⚗️ Batch';
                                            else echo '🧴 Repack';
                                            ?>
                                        </a>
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
