<?php
declare(strict_types=1);

/**
 * Reseller Model
 * Mengelola data profil, relasi user, aktivasi, dan agregasi finansial reseller
 */
class Reseller {
    private PDO $conn;
    private string $table_name = "resellers";

    public ?int $id = null;
    public ?int $user_id = null;
    public string $kode_reseller = '';
    public string $nama_reseller = '';
    public ?string $telepon = null;
    public ?string $email = null;
    public ?string $alamat = null;
    public ?string $wilayah = null;
    public string $status = 'active';
    public ?string $catatan = null;

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function generateKode(): string {
        $prefix = "RSL-";
        $stmt = $this->conn->query("SELECT MAX(id) FROM {$this->table_name}");
        $maxId = (int)$stmt->fetchColumn();
        return $prefix . str_pad((string)($maxId + 1), 4, '0', STR_PAD_LEFT);
    }

    public function create(): bool {
        $useAutoKode = ($this->kode_reseller === '');
        $tempKode = $useAutoKode ? ('TMP-' . bin2hex(random_bytes(8))) : $this->kode_reseller;

        $query = "INSERT INTO {$this->table_name} 
                  (user_id, kode_reseller, nama_reseller, telepon, email, alamat, wilayah, status, catatan)
                  VALUES (:uid, :kode, :nama, :telp, :email, :alamat, :wilayah, :status, :catatan)";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':uid', $this->user_id, $this->user_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':kode', $tempKode);
        $stmt->bindValue(':nama', $this->nama_reseller);
        $stmt->bindValue(':telp', $this->telepon, $this->telepon === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':email', $this->email, $this->email === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':alamat', $this->alamat, $this->alamat === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':wilayah', $this->wilayah, $this->wilayah === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':status', $this->status);
        $stmt->bindValue(':catatan', $this->catatan, $this->catatan === null ? PDO::PARAM_NULL : PDO::PARAM_STR);

        if ($stmt->execute()) {
            $this->id = (int)$this->conn->lastInsertId();
            if ($useAutoKode) {
                $finalKode = 'RSL-' . str_pad((string)$this->id, 4, '0', STR_PAD_LEFT);
                $upd = $this->conn->prepare("UPDATE {$this->table_name} SET kode_reseller = :kode WHERE id = :id");
                $upd->execute([':kode' => $finalKode, ':id' => $this->id]);
                $this->kode_reseller = $finalKode;
            }
            return true;
        }
        return false;
    }

    public function update(): bool {
        $query = "UPDATE {$this->table_name} 
                  SET nama_reseller = :nama, telepon = :telp, email = :email, 
                      alamat = :alamat, wilayah = :wilayah, catatan = :catatan
                  WHERE id = :id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':nama', $this->nama_reseller);
        $stmt->bindValue(':telp', $this->telepon, $this->telepon === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':email', $this->email, $this->email === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':alamat', $this->alamat, $this->alamat === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':wilayah', $this->wilayah, $this->wilayah === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':catatan', $this->catatan, $this->catatan === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':id', $this->id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function setStatus(int $id, string $status): bool {
        if (!in_array($status, ['active', 'inactive'], true)) {
            return false;
        }
        $ownTx = !$this->conn->inTransaction();
        if ($ownTx) {
            $this->conn->beginTransaction();
        }
        try {
            $stmt = $this->conn->prepare("UPDATE {$this->table_name} SET status = :status WHERE id = :id");
            $stmt->execute([':status' => $status, ':id' => $id]);

            $isActive = ($status === 'active') ? 1 : 0;
            $stmtUser = $this->conn->prepare("
                UPDATE users u
                INNER JOIN {$this->table_name} r ON r.user_id = u.id
                SET u.is_active = :act
                WHERE r.id = :id AND u.role = 'reseller'
            ");
            $stmtUser->execute([':act' => $isActive, ':id' => $id]);

            if ($ownTx) {
                $this->conn->commit();
            }
            return true;
        } catch (Throwable $e) {
            if ($ownTx && $this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            error_log('setStatus Error: ' . $e->getMessage());
            return false;
        }
    }

    public function findById(int $id): ?array {
        $stmt = $this->conn->prepare("
            SELECT r.*, u.username, u.nama_lengkap as user_nama
            FROM {$this->table_name} r
            LEFT JOIN users u ON r.user_id = u.id
            WHERE r.id = :id
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findByUserId(int $userId): ?array {
        $stmt = $this->conn->prepare("
            SELECT r.*, u.username, u.nama_lengkap as user_nama
            FROM {$this->table_name} r
            LEFT JOIN users u ON r.user_id = u.id
            WHERE r.user_id = :uid
        ");
        $stmt->execute([':uid' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getAll(string $search = '', string $status = ''): array {
        $sql = "
            SELECT r.*, u.username,
                   COALESCE(stk.total_consignment, 0) as total_consignment_stock,
                   COALESCE(fin.total_tagihan, 0) as total_tagihan,
                   COALESCE(fin.total_dibayar, 0) as total_dibayar,
                   (COALESCE(fin.total_tagihan, 0) - COALESCE(fin.total_dibayar, 0)) as sisa_tagihan,
                   COALESCE(sls.total_omset, 0) as total_omset
            FROM {$this->table_name} r
            LEFT JOIN users u ON r.user_id = u.id
            LEFT JOIN (
                SELECT reseller_id, SUM(stock_consignment) as total_consignment
                FROM reseller_stocks
                GROUP BY reseller_id
            ) stk ON r.id = stk.reseller_id
            LEFT JOIN (
                SELECT reseller_id,
                       SUM(CASE WHEN status != 'CANCELLED' THEN amount ELSE 0 END) as total_tagihan,
                       SUM(CASE WHEN status != 'CANCELLED' THEN paid_amount ELSE 0 END) as total_dibayar
                FROM reseller_invoices
                GROUP BY reseller_id
            ) fin ON r.id = fin.reseller_id
            LEFT JOIN (
                SELECT reseller_id, SUM(total_omset) as total_omset
                FROM reseller_sales
                WHERE status = 'completed'
                GROUP BY reseller_id
            ) sls ON r.id = sls.reseller_id
            WHERE 1=1
        ";
        $params = [];

        if ($search !== '') {
            $sql .= " AND (r.nama_reseller LIKE :s1 OR r.kode_reseller LIKE :s2 OR r.telepon LIKE :s3)";
            $params[':s1'] = "%{$search}%";
            $params[':s2'] = "%{$search}%";
            $params[':s3'] = "%{$search}%";
        }

        if ($status !== '' && in_array($status, ['active', 'inactive'], true)) {
            $sql .= " AND r.status = :st";
            $params[':st'] = $status;
        }

        $sql .= " ORDER BY r.id DESC";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getFinancialSummary(int $resellerId): array {
        $stmt = $this->conn->prepare("
            SELECT 
                COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN amount ELSE 0 END), 0) as total_tagihan,
                COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN paid_amount ELSE 0 END), 0) as total_dibayar,
                COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN (amount - paid_amount) ELSE 0 END), 0) as sisa_tagihan
            FROM reseller_invoices
            WHERE reseller_id = :rid
        ");
        $stmt->execute([':rid' => $resellerId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: ['total_tagihan' => 0, 'total_dibayar' => 0, 'sisa_tagihan' => 0];
    }
}
