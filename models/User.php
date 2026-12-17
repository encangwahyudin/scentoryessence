<?php
class User {
    private $conn;
    private $table_name = "users";

    public $id;
    public $username;
    public $password;
    public $nama_lengkap;
    public $email;
    public $role;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function login($username, $password) {
        $query = "SELECT id, username, password, nama_lengkap, email, role 
                  FROM " . $this->table_name . " 
                  WHERE username = :username AND is_active = 1 AND role IN ('admin', 'reseller')";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':username', $username);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (password_verify($password, $row['password'])) {
                $this->id = $row['id'];
                $this->username = $row['username'];
                $this->nama_lengkap = $row['nama_lengkap'];
                $this->email = $row['email'];
                $this->role = $row['role'];
                return true;
            }
        }
        return false;
    }

    public function create() {
        if ($this->role !== 'admin') { return false; }
        $this->username = trim((string)$this->username);
        $this->nama_lengkap = trim((string)$this->nama_lengkap);
        $this->email = trim((string)$this->email);
        $this->role = trim((string)$this->role);

        if ($this->username === '' || $this->nama_lengkap === '' || strlen((string)$this->password) < 6) {
            return false;
        }

        $chk = $this->conn->prepare("SELECT id FROM " . $this->table_name . " WHERE username = :username LIMIT 1");
        $chk->execute([':username' => $this->username]);
        if ($chk->fetch()) {
            return false;
        }

        $query = "INSERT INTO " . $this->table_name . "
                  SET username=:username, password=:password, nama_lengkap=:nama_lengkap, 
                      email=:email, role=:role";

        $stmt = $this->conn->prepare($query);

        $hashed = password_hash($this->password, PASSWORD_DEFAULT);

        $stmt->bindParam(':username', $this->username);
        $stmt->bindParam(':password', $hashed);
        $stmt->bindParam(':nama_lengkap', $this->nama_lengkap);
        $stmt->bindParam(':email', $this->email);
        $stmt->bindParam(':role', $this->role);

        if ($stmt->execute()) {
            return true;
        }
        return false;
    }

    public function readAll() {
        $query = "SELECT id, username, nama_lengkap, email, role, created_at 
                  FROM " . $this->table_name . " 
                  WHERE role = 'admin' AND is_active = 1
                  ORDER BY nama_lengkap";

        $stmt = $this->conn->prepare($query);
        $stmt->execute();

        return $stmt;
    }

    public function readOne() {
        $query = "SELECT id, username, nama_lengkap, email, role 
                  FROM " . $this->table_name . " 
                  WHERE id = :id AND role='admin' AND is_active=1";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $this->id);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $this->username = $row['username'];
            $this->nama_lengkap = $row['nama_lengkap'];
            $this->email = $row['email'];
            $this->role = $row['role'];
            return true;
        }
        return false;
    }

    public function update() {
        if ($this->role !== 'admin') { return false; }
        $this->username = trim((string)$this->username);
        $this->nama_lengkap = trim((string)$this->nama_lengkap);
        $this->email = trim((string)$this->email);
        $this->role = trim((string)$this->role);
        $id = (int)$this->id;
        if ($id <= 0 || $this->username === '' || $this->nama_lengkap === '') {
            return false;
        }

        $chk = $this->conn->prepare("SELECT id FROM " . $this->table_name . " WHERE username = :username AND id <> :id LIMIT 1");
        $chk->execute([':username' => $this->username, ':id' => $id]);
        if ($chk->fetch()) {
            return false;
        }

        $query = "UPDATE " . $this->table_name . "
                  SET username=:username, nama_lengkap=:nama_lengkap, 
                      email=:email, role=:role
                  WHERE id=:id AND role='admin' AND is_active=1";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':username', $this->username);
        $stmt->bindParam(':nama_lengkap', $this->nama_lengkap);
        $stmt->bindParam(':email', $this->email);
        $stmt->bindParam(':role', $this->role);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function delete() {
        $id = (int)$this->id;
        if ($id <= 0) {
            return false;
        }
        $query = "DELETE FROM " . $this->table_name . " WHERE id = :id AND role='admin' AND is_active=1";

        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function changePassword($new_password) {
        $id = (int)$this->id;
        if ($id <= 0 || strlen((string)$new_password) < 6) {
            return false;
        }
        $query = "UPDATE " . $this->table_name . " SET password=:password WHERE id=:id AND role='admin' AND is_active=1";

        $stmt = $this->conn->prepare($query);

        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt->bindParam(':password', $hashed_password);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }
}
?>
