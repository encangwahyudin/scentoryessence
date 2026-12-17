<?php
declare(strict_types=1);

/**
 * ResellerInvoice Model
 * Mengelola tagihan konsinyasi barang terjual, saldo kewajiban, dan status pembayaran
 */
class ResellerInvoice {
    private PDO $conn;
    private string $table_name = "reseller_invoices";

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function getInvoiceById(int $invoiceId, ?int $resellerId = null): ?array {
        $sql = "
            SELECT inv.*, r.nama_reseller, r.kode_reseller, r.telepon, s.sale_no, s.customer_name, s.status as sale_status, s.created_at as sale_date
            FROM {$this->table_name} inv
            JOIN resellers r ON inv.reseller_id = r.id
            JOIN reseller_sales s ON inv.sale_id = s.id
            WHERE inv.id = :id
        ";
        $params = [':id' => $invoiceId];
        if ($resellerId !== null) {
            $sql .= " AND inv.reseller_id = :rid";
            $params[':rid'] = $resellerId;
        }
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        $inv = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$inv) {
            return null;
        }

        // Ambil item produk dalam tagihan
        $stmtItems = $this->conn->prepare("
            SELECT si.*, p.name as product_name, p.size_ml
            FROM reseller_sale_items si
            JOIN products p ON si.product_id = p.id
            WHERE si.sale_id = :sid
        ");
        $stmtItems->execute([':sid' => $inv['sale_id']]);
        $inv['items'] = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

        // Ambil riwayat alokasi pembayaran (termasuk status ACTIVE/VOID)
        $stmtAlloc = $this->conn->prepare("
            SELECT rpa.*, rp.payment_no, rp.payment_method, rp.payment_date, rp.reference_no,
                   rp.status as payment_status, rp.void_reason
            FROM reseller_payment_allocations rpa
            JOIN reseller_payments rp ON rpa.payment_id = rp.id
            WHERE rpa.invoice_id = :invid
            ORDER BY rpa.id DESC
        ");
        $stmtAlloc->execute([':invid' => $invoiceId]);
        $inv['allocations'] = $stmtAlloc->fetchAll(PDO::FETCH_ASSOC);

        return $inv;
    }

    public function getAllInvoices(?int $resellerId = null, string $status = ''): array {
        $sql = "
            SELECT inv.*, r.nama_reseller, r.kode_reseller, s.sale_no, s.status as sale_status,
                   CASE WHEN inv.status = 'CANCELLED' THEN 0 ELSE (inv.amount - inv.paid_amount) END as sisa_tagihan
            FROM {$this->table_name} inv
            JOIN resellers r ON inv.reseller_id = r.id
            JOIN reseller_sales s ON inv.sale_id = s.id
            WHERE 1=1
        ";
        $params = [];
        if ($resellerId !== null) {
            $sql .= " AND inv.reseller_id = :rid";
            $params[':rid'] = $resellerId;
        }
        if ($status !== '' && in_array($status, ['UNPAID', 'PARTIALLY_PAID', 'PAID', 'CANCELLED'], true)) {
            $sql .= " AND inv.status = :st";
            $params[':st'] = $status;
        }
        $sql .= " ORDER BY inv.id DESC";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getUnpaidInvoices(int $resellerId): array {
        $stmt = $this->conn->prepare("
            SELECT inv.*, s.sale_no, (inv.amount - inv.paid_amount) as sisa_tagihan
            FROM {$this->table_name} inv
            JOIN reseller_sales s ON inv.sale_id = s.id
            WHERE inv.reseller_id = :rid AND inv.status IN ('UNPAID', 'PARTIALLY_PAID')
            ORDER BY inv.id ASC
        ");
        $stmt->execute([':rid' => $resellerId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
