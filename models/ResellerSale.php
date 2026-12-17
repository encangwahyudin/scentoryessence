<?php
declare(strict_types=1);

/**
 * ResellerSale Model
 * Mengelola penjualan etalase konsinyasi, pembentukan tagihan setoran Owner, dan kalkulasi profit reseller
 */
class ResellerSale {
    private PDO $conn;
    private string $table_name = "reseller_sales";
    private string $items_table = "reseller_sale_items";
    private string $lastError = '';

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function getLastError(): string {
        return $this->lastError;
    }

    public function generateSaleNo(): string {
        $prefix = "SLS-RSL-" . date("Ymd") . "-";
        $stmt = $this->conn->query("SELECT COALESCE(MAX(id), 0) + 1 FROM {$this->table_name}");
        $next = (int)$stmt->fetchColumn();
        return $prefix . str_pad((string)$next, 4, '0', STR_PAD_LEFT);
    }

    public function createSale(int $resellerId, array $items, string $customerName = 'Pelanggan Umum', string $catatan = ''): ?int {
        $this->lastError = '';
        if (empty($items)) {
            $this->lastError = 'Item penjualan tidak boleh kosong.';
            return null;
        }

        // Agregasi jumlah per product_id agar item duplikat tidak lolos cek stok parsial
        $aggregated = [];
        foreach ($items as $it) {
            $pid = (int)($it['product_id'] ?? 0);
            $qty = (int)($it['qty'] ?? 0);
            if ($pid > 0 && $qty > 0) {
                $aggregated[$pid] = ($aggregated[$pid] ?? 0) + $qty;
            }
        }
        if (empty($aggregated)) {
            $this->lastError = 'Tidak ada item yang dapat diproses.';
            return null;
        }
        ksort($aggregated);

        $this->conn->beginTransaction();
        try {
            $stmtReseller = $this->conn->prepare("SELECT status FROM resellers WHERE id = :rid FOR UPDATE");
            $stmtReseller->execute([':rid' => $resellerId]);
            if ($stmtReseller->fetchColumn() !== 'active') {
                throw new RuntimeException('Akun reseller tidak aktif atau tidak ditemukan.');
            }

            $totalOmset = 0.0;
            $totalOwnerShare = 0.0;
            $totalResellerShare = 0.0;
            $validatedItems = [];

            foreach ($aggregated as $pid => $qty) {
                // 1. Ambil harga dasar dan harga jual resmi dari reseller_products
                $stmtRp = $this->conn->prepare("
                    SELECT rp.harga_dasar, rp.harga_jual, p.name as product_name
                    FROM reseller_products rp
                    JOIN products p ON rp.product_id = p.id
                    WHERE rp.reseller_id = :rid AND rp.product_id = :pid AND rp.status = 'active'
                ");
                $stmtRp->execute([':rid' => $resellerId, ':pid' => $pid]);
                $rp = $stmtRp->fetch(PDO::FETCH_ASSOC);
                if (!$rp) {
                    throw new RuntimeException("Produk ID {$pid} tidak ditemukan pada etalase aktif reseller.");
                }

                $hargaDasar = (float)$rp['harga_dasar'];
                $hargaJual = (float)$rp['harga_jual'];

                // 2. Kunci dan validasi stok konsinyasi reseller
                $stmtStk = $this->conn->prepare("
                    SELECT stock_consignment FROM reseller_stocks 
                    WHERE reseller_id = :rid AND product_id = :pid FOR UPDATE
                ");
                $stmtStk->execute([':rid' => $resellerId, ':pid' => $pid]);
                $stockRow = $stmtStk->fetch(PDO::FETCH_ASSOC);
                $currentStock = $stockRow ? (int)$stockRow['stock_consignment'] : 0;

                if ($currentStock < $qty) {
                    throw new RuntimeException("Stok konsinyasi tidak cukup untuk {$rp['product_name']}. Tersedia: {$currentStock}, Dijual: {$qty}");
                }

                $subOmset = $hargaJual * $qty;
                $subOwner = $hargaDasar * $qty;
                $subReseller = ($hargaJual - $hargaDasar) * $qty;

                $totalOmset += $subOmset;
                $totalOwnerShare += $subOwner;
                $totalResellerShare += $subReseller;

                $validatedItems[] = [
                    'product_id' => $pid,
                    'qty' => $qty,
                    'harga_dasar' => $hargaDasar,
                    'harga_jual' => $hargaJual,
                    'subtotal_omset' => $subOmset,
                    'subtotal_owner_share' => $subOwner,
                    'subtotal_reseller_share' => $subReseller
                ];
            }

            // Insert Header Penjualan dengan nomor sementara unik lalu update dengan ID atomik
            $tempSaleNo = 'TMP-' . bin2hex(random_bytes(8));
            $stmtHead = $this->conn->prepare("
                INSERT INTO {$this->table_name}
                (sale_no, reseller_id, customer_name, total_omset, total_owner_share, total_reseller_share, status, catatan)
                VALUES (:sno, :rid, :cust, :omset, :owner, :rsl, 'completed', :catatan)
            ");
            $stmtHead->execute([
                ':sno' => $tempSaleNo,
                ':rid' => $resellerId,
                ':cust' => $customerName ?: 'Pelanggan Umum',
                ':omset' => $totalOmset,
                ':owner' => $totalOwnerShare,
                ':rsl' => $totalResellerShare,
                ':catatan' => $catatan
            ]);
            $saleId = (int)$this->conn->lastInsertId();

            $saleNo = 'SLS-RSL-' . date('Ymd') . '-' . str_pad((string)$saleId, 4, '0', STR_PAD_LEFT);
            $this->conn->prepare("UPDATE {$this->table_name} SET sale_no = :sno WHERE id = :id")
                ->execute([':sno' => $saleNo, ':id' => $saleId]);

            // Insert Items & Potong Stok Konsinyasi
            $stmtItem = $this->conn->prepare("
                INSERT INTO {$this->items_table}
                (sale_id, product_id, qty, harga_dasar_snapshot, harga_jual_snapshot, subtotal_omset, subtotal_owner_share, subtotal_reseller_share)
                VALUES (:sid, :pid, :qty, :hd, :hj, :somset, :sowner, :srsl)
            ");

            $stmtDeduct = $this->conn->prepare("
                UPDATE reseller_stocks 
                SET stock_consignment = stock_consignment - :qty,
                    stock_sold = stock_sold + :qty_sold
                WHERE reseller_id = :rid AND product_id = :pid AND stock_consignment >= :qty_chk
            ");

            foreach ($validatedItems as $v) {
                $stmtItem->execute([
                    ':sid' => $saleId,
                    ':pid' => $v['product_id'],
                    ':qty' => $v['qty'],
                    ':hd' => $v['harga_dasar'],
                    ':hj' => $v['harga_jual'],
                    ':somset' => $v['subtotal_omset'],
                    ':sowner' => $v['subtotal_owner_share'],
                    ':srsl' => $v['subtotal_reseller_share']
                ]);

                $stmtDeduct->execute([
                    ':qty' => $v['qty'],
                    ':qty_sold' => $v['qty'],
                    ':qty_chk' => $v['qty'],
                    ':rid' => $resellerId,
                    ':pid' => $v['product_id']
                ]);

                // Catat mutasi penjualan konsinyasi pada ledger
                recordStockMovement(
                    $this->conn,
                    'reseller_consignment',
                    $v['product_id'],
                    -(float)$v['qty'],
                    'pcs',
                    'reseller_sale',
                    $saleId,
                    "Penjualan konsinyasi {$saleNo} Reseller ID {$resellerId}"
                );
            }

            // 3. Otomatis terbitkan tagihan kewajiban ke Owner (reseller_invoices)
            $invNo = "INV-RSL-" . date("Ymd") . "-" . str_pad((string)$saleId, 4, '0', STR_PAD_LEFT);
            $stmtInv = $this->conn->prepare("
                INSERT INTO reseller_invoices
                (invoice_no, reseller_id, sale_id, amount, paid_amount, status)
                VALUES (:inv, :rid, :sid, :amount, 0.00, 'UNPAID')
            ");
            $stmtInv->execute([
                ':inv' => $invNo,
                ':rid' => $resellerId,
                ':sid' => $saleId,
                ':amount' => $totalOwnerShare
            ]);

            $this->conn->commit();
            return $saleId;
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            $this->lastError = $e->getMessage();
            error_log("createSale Error: " . $e->getMessage());
            return null;
        }
    }

    public function cancelSale(
        int $saleId,
        int $actorUserId,
        string $reason = '',
        ?int $resellerId = null,
        bool $allowVoidPayments = false
    ): bool {
        $this->lastError = '';
        $this->conn->beginTransaction();
        try {
            $sql = "SELECT * FROM {$this->table_name} WHERE id = :id";
            $params = [':id' => $saleId];
            if ($resellerId !== null) {
                $sql .= " AND reseller_id = :rid";
                $params[':rid'] = $resellerId;
            }
            $sql .= " FOR UPDATE";

            $stmt = $this->conn->prepare($sql);
            $stmt->execute($params);
            $sale = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$sale || $sale['status'] !== 'completed') {
                throw new RuntimeException("Transaksi tidak ditemukan atau sudah dibatalkan.");
            }

            // Cek apakah invoice sudah terbayar
            $stmtInv = $this->conn->prepare("SELECT * FROM reseller_invoices WHERE sale_id = :sid FOR UPDATE");
            $stmtInv->execute([':sid' => $saleId]);
            $inv = $stmtInv->fetch(PDO::FETCH_ASSOC);

            if ($inv && (float)$inv['paid_amount'] > 0) {
                if (!$allowVoidPayments) {
                    throw new RuntimeException("Transaksi ini sudah memiliki pembayaran parsial/lunas pada tagihan. Hubungi Admin/Owner untuk membatalkan pembayaran (void) terlebih dahulu.");
                }

                // Admin mode: void seluruh pembayaran aktif yang teralokasi ke invoice ini tanpa menghapus riwayat
                $stmtLinkedPays = $this->conn->prepare("
                    SELECT DISTINCT rp.id
                    FROM reseller_payment_allocations rpa
                    JOIN reseller_payments rp ON rpa.payment_id = rp.id
                    WHERE rpa.invoice_id = :invid AND rp.status = 'ACTIVE'
                    ORDER BY rp.id ASC
                ");
                $stmtLinkedPays->execute([':invid' => $inv['id']]);
                $linkedPayIds = $stmtLinkedPays->fetchAll(PDO::FETCH_COLUMN);

                $paymentModel = new ResellerPayment($this->conn);
                $voidNote = "Otomatis void karena pembatalan transaksi {$sale['sale_no']}" . (trim($reason) !== '' ? ": " . trim($reason) : '');
                foreach ($linkedPayIds as $pidToVoid) {
                    $paymentModel->voidPaymentInsideTransaction((int)$pidToVoid, $actorUserId, $voidNote);
                }

                // Pastikan paid_amount invoice kembali 0 setelah void
                $stmtInv->execute([':sid' => $saleId]);
                $inv = $stmtInv->fetch(PDO::FETCH_ASSOC);
                if ($inv && (float)$inv['paid_amount'] > 0.009) {
                    throw new RuntimeException("Gagal membalik seluruh pembayaran terkait tagihan ini.");
                }
            }

            // Kembalikan stok konsinyasi
            $stmtItems = $this->conn->prepare("SELECT * FROM {$this->items_table} WHERE sale_id = :sid ORDER BY product_id ASC");
            $stmtItems->execute([':sid' => $saleId]);
            $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

            $stmtLockStk = $this->conn->prepare("
                SELECT id FROM reseller_stocks
                WHERE reseller_id = :rid AND product_id = :pid FOR UPDATE
            ");
            $stmtRestore = $this->conn->prepare("
                UPDATE reseller_stocks 
                SET stock_consignment = stock_consignment + :qty,
                    stock_sold = GREATEST(0, stock_sold - :qty_sold)
                WHERE reseller_id = :rid AND product_id = :pid
            ");

            foreach ($items as $it) {
                $pid = (int)$it['product_id'];
                $qty = (int)$it['qty'];

                $stmtLockStk->execute([':rid' => $sale['reseller_id'], ':pid' => $pid]);
                $stmtRestore->execute([
                    ':qty' => $qty,
                    ':qty_sold' => $qty,
                    ':rid' => $sale['reseller_id'],
                    ':pid' => $pid
                ]);

                recordStockMovement(
                    $this->conn,
                    'reseller_consignment',
                    $pid,
                    (float)$qty,
                    'pcs',
                    'reseller_sale_cancellation',
                    $saleId,
                    "Reversal pembatalan penjualan {$sale['sale_no']} Reseller ID {$sale['reseller_id']}"
                );
            }

            // Update status invoice ke CANCELLED (tetap simpan riwayat alokasi/pembayaran void)
            if ($inv) {
                $this->conn->prepare("UPDATE reseller_invoices SET status = 'CANCELLED', paid_amount = 0.00 WHERE id = :invid")
                    ->execute([':invid' => $inv['id']]);
            }

            // Update status transaksi ke cancelled
            $cleanReason = trim($reason) !== '' ? trim($reason) : 'Dibatalkan';
            $this->conn->prepare("
                UPDATE {$this->table_name}
                SET status = 'cancelled',
                    catatan = CONCAT(COALESCE(catatan, ''), ' | Dibatalkan: ', :reason)
                WHERE id = :id
            ")->execute([':reason' => $cleanReason, ':id' => $saleId]);

            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            $this->lastError = $e->getMessage();
            error_log("cancelSale Error: " . $e->getMessage());
            return false;
        }
    }

    public function getSaleById(int $saleId, ?int $resellerId = null): ?array {
        $sql = "
            SELECT s.*, r.nama_reseller, r.kode_reseller, inv.invoice_no, inv.status as invoice_status, inv.paid_amount
            FROM {$this->table_name} s
            JOIN resellers r ON s.reseller_id = r.id
            LEFT JOIN reseller_invoices inv ON s.id = inv.sale_id
            WHERE s.id = :id
        ";
        $params = [':id' => $saleId];
        if ($resellerId !== null) {
            $sql .= " AND s.reseller_id = :rid";
            $params[':rid'] = $resellerId;
        }
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        $sale = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$sale) {
            return null;
        }

        $stmtItems = $this->conn->prepare("
            SELECT si.*, p.name as product_name, p.size_ml
            FROM {$this->items_table} si
            JOIN products p ON si.product_id = p.id
            WHERE si.sale_id = :sid
        ");
        $stmtItems->execute([':sid' => $saleId]);
        $sale['items'] = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

        return $sale;
    }

    public function getAllSales(?int $resellerId = null, string $status = ''): array {
        $sql = "
            SELECT s.*, r.nama_reseller, r.kode_reseller, inv.invoice_no, inv.status as invoice_status
            FROM {$this->table_name} s
            JOIN resellers r ON s.reseller_id = r.id
            LEFT JOIN reseller_invoices inv ON s.id = inv.sale_id
            WHERE 1=1
        ";
        $params = [];
        if ($resellerId !== null) {
            $sql .= " AND s.reseller_id = :rid";
            $params[':rid'] = $resellerId;
        }
        if ($status !== '') {
            $sql .= " AND s.status = :st";
            $params[':st'] = $status;
        }
        $sql .= " ORDER BY s.id DESC";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
