<?php
declare(strict_types=1);

/**
 * ResellerPayment Model
 * Mengelola pencatatan pembayaran konsinyasi dan alokasi pelunasan tagihan secara presisi
 */
class ResellerPayment {
    private PDO $conn;
    private string $table_name = "reseller_payments";
    private string $alloc_table = "reseller_payment_allocations";
    private string $lastError = '';

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function getLastError(): string {
        return $this->lastError;
    }

    public function generatePaymentNo(): string {
        $prefix = "PAY-RSL-" . date("Ymd") . "-";
        $stmt = $this->conn->query("SELECT COALESCE(MAX(id), 0) + 1 FROM {$this->table_name}");
        $next = (int)$stmt->fetchColumn();
        return $prefix . str_pad((string)$next, 4, '0', STR_PAD_LEFT);
    }

    public function recordPayment(
        int $resellerId, 
        float $amount, 
        string $paymentMethod = 'Transfer Bank', 
        string $paymentDate = '', 
        ?string $referenceNo = null, 
        string $catatan = '', 
        ?array $manualAllocations = null, 
        ?int $createdByUserId = null
    ): ?int {
        $this->lastError = '';
        $amount = round($amount, 2);
        if ($amount <= 0) {
            $this->lastError = 'Nominal pembayaran harus lebih besar dari 0.';
            return null;
        }

        if ($paymentDate === '') {
            $paymentDate = date('Y-m-d');
        }

        $this->conn->beginTransaction();
        try {
            // 1. Kunci tagihan yang belum lunas milik reseller
            $stmtUnpaid = $this->conn->prepare("
                SELECT id, amount, paid_amount 
                FROM reseller_invoices 
                WHERE reseller_id = :rid AND status IN ('UNPAID', 'PARTIALLY_PAID')
                ORDER BY id ASC FOR UPDATE
            ");
            $stmtUnpaid->execute([':rid' => $resellerId]);
            $unpaidInvoices = $stmtUnpaid->fetchAll(PDO::FETCH_ASSOC);

            $totalOutstanding = 0.0;
            $invoiceMap = [];
            foreach ($unpaidInvoices as $inv) {
                $sisa = round((float)$inv['amount'] - (float)$inv['paid_amount'], 2);
                if ($sisa > 0) {
                    $totalOutstanding = round($totalOutstanding + $sisa, 2);
                    $invoiceMap[(int)$inv['id']] = $inv;
                }
            }

            if ($totalOutstanding <= 0) {
                throw new RuntimeException('Reseller ini tidak memiliki tagihan aktif yang perlu dibayar.');
            }
            if ($amount > $totalOutstanding + 0.01) {
                throw new RuntimeException('Nominal pembayaran (' . number_format($amount, 0, ',', '.') . ') melebihi total sisa tagihan aktif (' . number_format($totalOutstanding, 0, ',', '.') . ').');
            }

            // 2. Catat Header Pembayaran dengan nomor sementara unik lalu perbarui dengan ID atomik
            $tempPayNo = 'TMP-' . bin2hex(random_bytes(8));
            $stmtHead = $this->conn->prepare("
                INSERT INTO {$this->table_name}
                (payment_no, reseller_id, amount, payment_method, reference_no, catatan, payment_date, status, created_by)
                VALUES (:pno, :rid, :amount, :method, :ref, :catatan, :pdate, 'ACTIVE', :uid)
            ");
            $stmtHead->execute([
                ':pno' => $tempPayNo,
                ':rid' => $resellerId,
                ':amount' => $amount,
                ':method' => $paymentMethod,
                ':ref' => $referenceNo,
                ':catatan' => $catatan,
                ':pdate' => $paymentDate,
                ':uid' => $createdByUserId
            ]);
            $paymentId = (int)$this->conn->lastInsertId();

            $paymentNo = 'PAY-RSL-' . date('Ymd') . '-' . str_pad((string)$paymentId, 4, '0', STR_PAD_LEFT);
            $this->conn->prepare("UPDATE {$this->table_name} SET payment_no = :pno WHERE id = :id")
                ->execute([':pno' => $paymentNo, ':id' => $paymentId]);

            // 3. Alokasikan pembayaran ke tagihan-tagihan reseller
            $stmtAlloc = $this->conn->prepare("
                INSERT INTO {$this->alloc_table} (payment_id, invoice_id, allocated_amount)
                VALUES (:pid, :invid, :alloc)
            ");

            $stmtUpdInv = $this->conn->prepare("
                UPDATE reseller_invoices
                SET paid_amount = paid_amount + :alloc_amt,
                    status = IF(paid_amount + :alloc_chk >= amount - 0.009, 'PAID', 'PARTIALLY_PAID')
                WHERE id = :invid
            ");

            $remainingToAllocate = $amount;

            if (!empty($manualAllocations)) {
                foreach ($manualAllocations as $invid => $allocAmt) {
                    $invid = (int)$invid;
                    $allocAmt = round((float)$allocAmt, 2);
                    if ($allocAmt <= 0 || !isset($invoiceMap[$invid])) {
                        continue;
                    }
                    $inv = $invoiceMap[$invid];
                    $sisaTagihan = round((float)$inv['amount'] - (float)$inv['paid_amount'], 2);
                    $actualAlloc = min($allocAmt, $sisaTagihan, $remainingToAllocate);
                    if ($actualAlloc > 0) {
                        $stmtAlloc->execute([':pid' => $paymentId, ':invid' => $invid, ':alloc' => $actualAlloc]);
                        $stmtUpdInv->execute([':alloc_amt' => $actualAlloc, ':alloc_chk' => $actualAlloc, ':invid' => $invid]);
                        $remainingToAllocate = round($remainingToAllocate - $actualAlloc, 2);
                    }
                    if ($remainingToAllocate <= 0.009) {
                        break;
                    }
                }
                if ($remainingToAllocate > 0.01) {
                    throw new RuntimeException('Total alokasi manual harus sama dengan nominal pembayaran.');
                }
            } else {
                // Auto-allocation FIFO ke tagihan tertua
                foreach ($unpaidInvoices as $inv) {
                    if ($remainingToAllocate <= 0.009) {
                        break;
                    }
                    $sisa = round((float)$inv['amount'] - (float)$inv['paid_amount'], 2);
                    if ($sisa <= 0) {
                        continue;
                    }
                    $allocAmt = min($remainingToAllocate, $sisa);
                    $stmtAlloc->execute([':pid' => $paymentId, ':invid' => $inv['id'], ':alloc' => $allocAmt]);
                    $stmtUpdInv->execute([':alloc_amt' => $allocAmt, ':alloc_chk' => $allocAmt, ':invid' => $inv['id']]);
                    $remainingToAllocate = round($remainingToAllocate - $allocAmt, 2);
                }
            }

            $this->conn->commit();
            return $paymentId;
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            $this->lastError = $e->getMessage();
            error_log("recordPayment Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Void pembayaran di dalam transaksi DB yang sudah aktif.
     * Tidak menghapus record pembayaran/alokasi; membalik saldo paid_amount invoice terkait.
     */
    public function voidPaymentInsideTransaction(int $paymentId, int $actorUserId, string $reason = ''): array {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->table_name} WHERE id = :id FOR UPDATE");
        $stmt->execute([':id' => $paymentId]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$payment) {
            throw new RuntimeException('Data pembayaran tidak ditemukan.');
        }
        if (($payment['status'] ?? 'ACTIVE') !== 'ACTIVE') {
            throw new RuntimeException('Pembayaran ini sudah berstatus VOID.');
        }

        $stmtAlloc = $this->conn->prepare("
            SELECT id, invoice_id, allocated_amount
            FROM {$this->alloc_table}
            WHERE payment_id = :pid
            ORDER BY invoice_id ASC
        ");
        $stmtAlloc->execute([':pid' => $paymentId]);
        $allocations = $stmtAlloc->fetchAll(PDO::FETCH_ASSOC);

        foreach ($allocations as $al) {
            $invId = (int)$al['invoice_id'];
            $allocAmt = (float)$al['allocated_amount'];

            $stmtInv = $this->conn->prepare("SELECT id, amount, paid_amount, status FROM reseller_invoices WHERE id = :invid FOR UPDATE");
            $stmtInv->execute([':invid' => $invId]);
            $inv = $stmtInv->fetch(PDO::FETCH_ASSOC);
            if (!$inv) {
                continue;
            }

            $newPaid = max(0.0, round((float)$inv['paid_amount'] - $allocAmt, 2));
            $invStatus = $inv['status'];
            if ($invStatus !== 'CANCELLED') {
                if ($newPaid <= 0.009) {
                    $newPaid = 0.0;
                    $invStatus = 'UNPAID';
                } elseif ($newPaid + 0.009 < (float)$inv['amount']) {
                    $invStatus = 'PARTIALLY_PAID';
                } else {
                    $invStatus = 'PAID';
                }
            }

            $this->conn->prepare("
                UPDATE reseller_invoices
                SET paid_amount = :paid, status = :st
                WHERE id = :invid
            ")->execute([
                ':paid' => $newPaid,
                ':st' => $invStatus,
                ':invid' => $invId
            ]);
        }

        $cleanReason = trim($reason) !== '' ? trim($reason) : 'Void pembayaran oleh Admin/Owner';
        $this->conn->prepare("
            UPDATE {$this->table_name}
            SET status = 'VOID', void_reason = :reason, voided_by = :uid, voided_at = NOW()
            WHERE id = :pid
        ")->execute([
            ':reason' => $cleanReason,
            ':uid' => $actorUserId,
            ':pid' => $paymentId
        ]);

        return $payment;
    }

    public function voidPayment(int $paymentId, int $actorUserId, string $reason = ''): bool {
        $this->lastError = '';
        $this->conn->beginTransaction();
        try {
            $this->voidPaymentInsideTransaction($paymentId, $actorUserId, $reason);
            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            $this->lastError = $e->getMessage();
            error_log('voidPayment Error: ' . $e->getMessage());
            return false;
        }
    }

    public function getPaymentById(int $paymentId): ?array {
        $stmt = $this->conn->prepare("
            SELECT p.*, r.nama_reseller, r.kode_reseller, u.username as creator_name, vu.username as voided_by_name
            FROM {$this->table_name} p
            JOIN resellers r ON p.reseller_id = r.id
            LEFT JOIN users u ON p.created_by = u.id
            LEFT JOIN users vu ON p.voided_by = vu.id
            WHERE p.id = :id
        ");
        $stmt->execute([':id' => $paymentId]);
        $payment = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$payment) {
            return null;
        }

        $stmtAlloc = $this->conn->prepare("
            SELECT rpa.*, inv.invoice_no, inv.amount as invoice_amount, inv.status as invoice_status, s.sale_no
            FROM {$this->alloc_table} rpa
            JOIN reseller_invoices inv ON rpa.invoice_id = inv.id
            JOIN reseller_sales s ON inv.sale_id = s.id
            WHERE rpa.payment_id = :pid
        ");
        $stmtAlloc->execute([':pid' => $paymentId]);
        $payment['allocations'] = $stmtAlloc->fetchAll(PDO::FETCH_ASSOC);

        return $payment;
    }

    public function getAllPayments(?int $resellerId = null, string $status = ''): array {
        $sql = "
            SELECT p.*, r.nama_reseller, r.kode_reseller, u.username as creator_name,
                   vu.username as voided_by_name,
                   COUNT(rpa.id) as total_invoices_settled
            FROM {$this->table_name} p
            JOIN resellers r ON p.reseller_id = r.id
            LEFT JOIN users u ON p.created_by = u.id
            LEFT JOIN users vu ON p.voided_by = vu.id
            LEFT JOIN {$this->alloc_table} rpa ON p.id = rpa.payment_id
            WHERE 1=1
        ";
        $params = [];
        if ($resellerId !== null) {
            $sql .= " AND p.reseller_id = :rid";
            $params[':rid'] = $resellerId;
        }
        if ($status !== '' && in_array($status, ['ACTIVE', 'VOID'], true)) {
            $sql .= " AND p.status = :st";
            $params[':st'] = $status;
        }
        $sql .= " GROUP BY p.id ORDER BY p.id DESC";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
