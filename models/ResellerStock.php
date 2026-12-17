<?php
declare(strict_types=1);

/**
 * ResellerStock Model
 * Mengelola stok fisik konsinyasi di tangan reseller dan ledger mutasi
 */
class ResellerStock {
    private PDO $conn;
    private string $table_name = "reseller_stocks";

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function getStock(int $resellerId, int $productId): ?array {
        $stmt = $this->conn->prepare("
            SELECT rs.*, p.name as product_name, p.size_ml
            FROM {$this->table_name} rs
            JOIN products p ON rs.product_id = p.id
            WHERE rs.reseller_id = :rid AND rs.product_id = :pid
        ");
        $stmt->execute([':rid' => $resellerId, ':pid' => $productId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getAllConsignmentStock(int $resellerId): array {
        $stmt = $this->conn->prepare("
            SELECT rs.*, p.name as product_name, p.size_ml, rp.harga_dasar, rp.harga_jual,
                   (rs.stock_consignment * rp.harga_dasar) as estimated_consignment_value
            FROM {$this->table_name} rs
            JOIN products p ON rs.product_id = p.id
            LEFT JOIN reseller_products rp ON (rs.reseller_id = rp.reseller_id AND rs.product_id = rp.product_id)
            WHERE rs.reseller_id = :rid AND (rs.stock_consignment > 0 OR rs.stock_allocated > 0)
            ORDER BY p.name ASC
        ");
        $stmt->execute([':rid' => $resellerId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getAllResellersConsignmentSummary(): array {
        $stmt = $this->conn->query("
            SELECT r.id as reseller_id, r.kode_reseller, r.nama_reseller, r.status,
                   COALESCE(SUM(rs.stock_consignment), 0) as total_consignment_units,
                   COALESCE(SUM(rs.stock_allocated), 0) as total_allocated_units,
                   COALESCE(SUM(rs.stock_sold), 0) as total_sold_units,
                   COALESCE(SUM(rs.stock_consignment * rp.harga_dasar), 0) as total_consignment_asset_value
            FROM resellers r
            LEFT JOIN reseller_stocks rs ON r.id = rs.reseller_id
            LEFT JOIN reseller_products rp ON (rs.reseller_id = rp.reseller_id AND rs.product_id = rp.product_id)
            GROUP BY r.id
            ORDER BY r.nama_reseller ASC
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
