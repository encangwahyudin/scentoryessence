<?php
require_once 'config/config.php';
?><!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Instalasi Scentory Essence</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body style="padding:32px;background:var(--bg-main);color:var(--text-primary);">
    <main class="card" style="max-width:760px;margin:40px auto;padding:28px;">
        <h1>Instalasi Scentory Essence</h1>
        <p>Untuk instalasi baru, gunakan schema kanonik Scentory Essence. Installer lama mengarah ke schema POS Minimart yang bukan database utama aplikasi ini, sehingga proses otomatis telah dinonaktifkan untuk mencegah database yang salah terbuat.</p>
        <ol>
            <li>Buat database MySQL kosong, misalnya <code>scentory_essence1</code>.</li>
            <li>Pilih database target di phpMyAdmin, lalu import <code>database/scentory_essence.sql</code> (atau alias <code>database/schema.sql</code>). Keduanya berisi schema lengkap dua role dan modul reseller, tanpa perintah USE yang mengganti database aktif.</li>
            <li>Periksa host, nama database, username, dan password pada <code>config/database.php</code>.</li>
            <li>Login memakai akun Admin/Owner yang tersedia pada seed database.</li>
            <li>Buat akun reseller melalui menu <strong>Kemitraan → Manajemen Reseller</strong>.</li>
        </ol>
        <p><strong>Database lama yang sudah berisi data:</strong> backup terlebih dahulu. Jalankan <code>database/000_database_preflight.sql</code>; pastikan database aktif benar dan tabel users, materials, bulk_liquids, products ditemukan. Setelah itu jalankan <code>database/migrations/001_two_roles_reseller_module.sql</code> satu kali. Migrasi mengarsipkan metadata akun Kasir/Gudang tanpa password lalu menghapus akun loginnya; role ENUM berakhir hanya admin/reseller.</p>
        <p><a class="btn btn-primary" href="login.php">Ke halaman login</a></p>
    </main>
</body>
</html>
