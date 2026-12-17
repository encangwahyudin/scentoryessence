<?php
require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    header('Location: penjualan.php');
    exit();
}

// 1. Try fetching from sales_orders
$stmtOrder = $db->prepare("SELECT o.*, u.nama_lengkap as kasir_name 
    FROM sales_orders o 
    LEFT JOIN users u ON o.user_id = u.id 
    WHERE o.id = :id");
$stmtOrder->execute([':id' => $id]);
$order = $stmtOrder->fetch(PDO::FETCH_ASSOC);

$items = [];
$isNewSchema = false;

if ($order) {
    $isNewSchema = true;
    $stmtItems = $db->prepare("SELECT si.*, p.name as product_name, p.size_ml 
        FROM sales_items si 
        JOIN products p ON si.product_id = p.id 
        WHERE si.order_id = :id");
    $stmtItems->execute([':id' => $id]);
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
} else {
    // Try legacy penjualan table
    require_once 'models/Penjualan.php';
    $penjualan = new Penjualan($db);
    $penjualan->id = $id;
    if ($penjualan->readOne()) {
        $detail_stmt = $penjualan->getDetailPenjualan($id);
        while ($row = $detail_stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = [
                'product_name' => $row['nama_barang'],
                'qty' => $row['jumlah'],
                'harga_satuan' => $row['harga_satuan'],
                'subtotal' => $row['subtotal']
            ];
        }
        $order = [
            'order_no' => $penjualan->no_transaksi,
            'customer' => 'Customer #' . ($penjualan->customer_id ?? '1'),
            'channel' => 'Offline Store',
            'status' => 'paid',
            'total_harga' => $penjualan->total_harga,
            'created_at' => $penjualan->tanggal_penjualan,
            'kasir_name' => 'Kasir'
        ];
    }
}

if (!$order) {
    echo "Pesanan tidak ditemukan!";
    exit();
}

// Store settings
require_once 'models/Pengaturan.php';
$pengaturan = new Pengaturan($db);
$nama_toko = $pengaturan->get('nama_toko') ?? APP_NAME;
$alamat_toko = $pengaturan->get('alamat_toko') ?? 'Jl. Kemang Raya No. 42B, Jakarta Selatan';
$telepon_toko = $pengaturan->get('telepon_toko') ?? '0812-8899-7700';
$catatan_struk = $pengaturan->get('catatan_struk') ?? 'Keep your scent memorable.';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk Penjualan — <?php echo htmlspecialchars($order['order_no']); ?></title>
    <style>
        body {
            font-family: 'Courier New', Courier, monospace;
            background: #f4f4f4;
            color: #111;
            padding: 20px;
            margin: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .receipt-card {
            background: white;
            width: 320px;
            padding: 24px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            border-radius: 4px;
        }

        .receipt-header {
            text-align: center;
            border-bottom: 1px dashed #444;
            padding-bottom: 14px;
            margin-bottom: 14px;
        }

        .receipt-header h1 {
            font-size: 17px;
            margin: 0 0 4px 0;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .receipt-header p {
            margin: 2px 0;
            font-size: 11px;
            color: #555;
        }

        .receipt-meta {
            font-size: 11px;
            margin-bottom: 12px;
            border-bottom: 1px dashed #444;
            padding-bottom: 10px;
        }

        .meta-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 3px;
        }

        .receipt-items {
            margin-bottom: 14px;
            border-bottom: 1px dashed #444;
            padding-bottom: 12px;
        }

        .item-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 6px;
            font-size: 12px;
        }

        .item-desc {
            font-size: 11px;
            color: #666;
            margin-bottom: 6px;
        }

        .receipt-total {
            font-size: 13px;
            font-weight: bold;
            display: flex;
            justify-content: space-between;
            margin-bottom: 14px;
        }

        .receipt-footer {
            text-align: center;
            font-size: 10px;
            color: #666;
            margin-top: 14px;
            border-top: 1px dashed #444;
            padding-top: 12px;
        }

        .print-actions {
            margin-top: 20px;
            display: flex;
            gap: 10px;
        }

        .btn-print {
            padding: 8px 18px;
            background: #C6A64B;
            color: black;
            border: none;
            font-weight: bold;
            cursor: pointer;
            border-radius: 4px;
            font-family: sans-serif;
            font-size: 13px;
        }

        .btn-close {
            padding: 8px 18px;
            background: #ddd;
            color: #222;
            border: none;
            cursor: pointer;
            border-radius: 4px;
            font-family: sans-serif;
            font-size: 13px;
            text-decoration: none;
        }

        @media print {
            body {
                background: white;
                padding: 0;
            }
            .receipt-card {
                box-shadow: none;
                width: 100%;
                padding: 0;
            }
            .print-actions {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="receipt-card">
        <div class="receipt-header">
            <h1><?php echo htmlspecialchars($nama_toko); ?></h1>
            <p><?php echo htmlspecialchars($alamat_toko); ?></p>
            <p>Telp: <?php echo htmlspecialchars($telepon_toko); ?></p>
        </div>

        <div class="receipt-meta">
            <div class="meta-row">
                <span>No. Order:</span>
                <span><strong><?php echo htmlspecialchars($order['order_no']); ?></strong></span>
            </div>
            <div class="meta-row">
                <span>Waktu:</span>
                <span><?php echo date('d/m/Y H:i', strtotime($order['created_at'])); ?></span>
            </div>
            <div class="meta-row">
                <span>Customer:</span>
                <span><?php echo htmlspecialchars($order['customer']); ?></span>
            </div>
            <div class="meta-row">
                <span>Channel:</span>
                <span><?php echo htmlspecialchars($order['channel']); ?></span>
            </div>
            <div class="meta-row">
                <span>Kasir:</span>
                <span><?php echo htmlspecialchars($order['kasir_name'] ?? 'Staff'); ?></span>
            </div>
        </div>

        <div class="receipt-items">
            <?php foreach ($items as $it): ?>
                <div class="item-row">
                    <span><?php echo htmlspecialchars($it['product_name']); ?></span>
                    <span>Rp <?php echo number_format($it['subtotal'], 0, ',', '.'); ?></span>
                </div>
                <div class="item-desc">
                    <?php echo $it['qty']; ?> x @ Rp <?php echo number_format($it['harga_satuan'], 0, ',', '.'); ?>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="receipt-total">
            <span>TOTAL PEMBAYARAN</span>
            <span>Rp <?php echo number_format($order['total_harga'], 0, ',', '.'); ?></span>
        </div>

        <div class="receipt-footer">
            <p style="font-weight: bold; margin-bottom: 4px;"><?php echo htmlspecialchars($catatan_struk); ?></p>
            <p>Barang yang sudah dibeli tidak dapat ditukar kembali kecuali cacat produksi bawaan.</p>
        </div>
    </div>

    <div class="print-actions">
        <button class="btn-print" onclick="window.print()">🖨️ Cetak Struk</button>
        <button class="btn-close" onclick="window.close()">Tutup</button>
    </div>
</body>
</html>
