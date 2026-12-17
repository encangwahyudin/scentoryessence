<?php
/**
 * SCENTORY ESSENCE — DATABASE CONFIGURATION
 * 
 * Untuk deployment di InfinityFree:
 * 1. Buka vPanel InfinityFree -> MySQL Databases
 * 2. Salin MySQL Host, Database Name, dan MySQL Username
 * 3. Isi variabel di bawah ini sesuai informasi dari vPanel Anda
 */

class Database
{
    // =========================================================================
    // PENGATURAN KONEKSI DATABASE
    // =========================================================================

    // Default lokal (Laragon/XAMPP):
    private $host = 'localhost';          // Ganti dengan MySQL Host dari InfinityFree (contoh: sql123.infinityfree.com)
    private $db_name = 'scentory_essence1';    // Ganti dengan Nama Database InfinityFree (contoh: epiz_12345678_scentory)
    private $username = 'root';           // Ganti dengan MySQL Username InfinityFree (contoh: epiz_12345678)
    private $password = '';               // Ganti dengan Password Akun Hosting vPanel Anda
    private $conn;

    public function getConnection()
    {
        $this->conn = null;

        // Membaca environment variables jika tersedia (opsional / untuk cloud hosting)
        $host = getenv('DB_HOST') ?: $this->host;
        $db_name = getenv('DB_NAME') ?: $this->db_name;
        $username = getenv('DB_USER') ?: $this->username;
        $password = getenv('DB_PASS') !== false ? getenv('DB_PASS') : $this->password;

        try {
            $this->conn = new PDO(
                "mysql:host=" . $host . ";dbname=" . $db_name . ";charset=utf8mb4",
                $username,
                $password,
                array(
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
                )
            );
            $this->conn->exec("set names utf8mb4");
        } catch (PDOException $exception) {
            echo "Koneksi database gagal: " . $exception->getMessage();
        }

        return $this->conn;
    }
}
?>