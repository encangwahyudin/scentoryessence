<p align="center">
  <img src="assets/scentory2.png" alt="Logo Scentory Essence" width="180" height="155">
</p>

<h1 align="center">Scentory Essence</h1>

<p align="center">
  Sistem operasional parfum untuk formulasi racikan, produksi cairan bulk, pengemasan produk jadi, kasir multi-channel, dan kemitraan reseller.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8%2B-111111?style=for-the-badge&logo=php&logoColor=C6A64B&labelColor=000000" alt="PHP 8+">
  <img src="https://img.shields.io/badge/MySQL-8.0-111111?style=for-the-badge&logo=mysql&logoColor=C6A64B&labelColor=000000" alt="MySQL 8.0">
  <img src="https://img.shields.io/badge/JavaScript-Vanilla-111111?style=for-the-badge&logo=javascript&logoColor=C6A64B&labelColor=000000" alt="Vanilla JavaScript">
  <img src="https://img.shields.io/badge/HTML-5-111111?style=for-the-badge&logo=html5&logoColor=C6A64B&labelColor=000000" alt="HTML5">
  <img src="https://img.shields.io/badge/CSS-3-111111?style=for-the-badge&logo=css3&logoColor=C6A64B&labelColor=000000" alt="CSS3">
</p>

---

## Tentang Scentory Essence

Scentory Essence adalah aplikasi web manajemen operasional untuk usaha parfum. Aplikasi ini menangani alur kerja dari bahan baku sampai penjualan: pencatatan material, penyusunan formula racikan per 100 ml, produksi cairan bulk, repack ke botol produk jadi, pembelian, pemantauan stok, kasir multi-channel, hingga tagihan dan laporan mitra reseller.

Ada dua peran login: **Admin/Owner** untuk mengelola seluruh operasional, dan **Reseller** untuk menjalankan workspace konsinyasi secara mandiri.

## Modul Aplikasi

### Admin / Owner

| Modul | Fungsi |
| --- | --- |
| Dashboard | Ringkasan jumlah material, volume cairan bulk, stok produk, penjualan bulan berjalan, peringatan stok menipis, produksi terbaru, dan log aktivitas terakhir. |
| Penjualan & Kasir POS | Mencatat order dari Offline Store, WhatsApp / DM, Shopee, Tokopedia, TikTok Shop, B2B / Reseller, dan Event / Pop-up, lalu mencetak struk kasir. |
| Produksi Parfum | Memproduksi cairan bulk sesuai formula dengan validasi kecukupan stok bahan, lalu melakukan repack ke botol produk jadi. |
| Pembelian & Barang Masuk | Mencatat restock material dari supplier beserta harga satuan dan total pembelian. |
| Monitoring Stok | Memantau persediaan bahan mentah, cairan bulk formula, dan parfum botolan. |
| Master Material | Mengelola data bahan baku, kategori, dan stok. |
| Formula Racikan | Menyusun Bill of Materials (BOM) standar per 100 ml cairan parfum. |
| Produk Jadi | Mengelola produk parfum botolan yang siap dijual. |
| Manajemen Aset | Mendata inventaris alat laboratorium, timbangan, crimper, dan mesin operasional. |
| Manajemen Reseller | Meregistrasi mitra konsinyasi, mengatur status akun, izin produk etalase, dan harga. |
| Purchase Order Reseller | Mengelola permintaan stok konsinyasi yang diajukan reseller. |
| Harga & Margin | Mengatur harga dasar dan harga jual produk di etalase reseller. |
| Tagihan & Pembayaran | Mencatat setoran konsinyasi dan pembayaran, termasuk void pembayaran dengan alasan yang tercatat. |
| Laporan Kemitraan | Melihat laporan konsolidasi kemitraan reseller. |
| Laporan Operasional | Melihat laporan penjualan dan pembelian. |
| Data Pendukung | Master vendor / supplier, customer, dan kategori barang. |
| Log Aktivitas | Menelusuri jejak aksi pengguna di aplikasi. |
| Akun Admin/Owner | Mengelola akun Admin/Owner dan kata sandinya. |
| Pengaturan | Mengatur identitas toko (nama, deskripsi, telepon, email, alamat) dan pesan kaki struk. |

### Reseller

| Modul | Fungsi |
| --- | --- |
| Dashboard Saya | Ringkasan workspace reseller. |
| Etalase Produk | Katalog parfum terotorisasi, stok konsinyasi, dan pengajuan penyesuaian harga jual. |
| Permintaan Stok (PO) | Mengajukan permintaan stok konsinyasi kepada Admin/Owner. |
| Penjualan Saya | Mencatat penjualan konsinyasi dari etalase reseller. |
| Tagihan & Pembayaran | Melihat kewajiban setoran hasil penjualan konsinyasi dan status pelunasan. |
| Laporan Kinerja | Rekap penjualan konsinyasi, produk terlaris, dan posisi stok etalase. |

## Teknologi

| Bagian | Teknologi |
| --- | --- |
| Backend | PHP 8+ native, PDO prepared statements, session, dan token CSRF |
| Database | MySQL 8.0 / MariaDB dengan InnoDB dan utf8mb4 |
| Frontend | HTML5, CSS3, Vanilla JavaScript, font Inter |
| Tampilan | Tema gelap dan terang yang bisa diganti dari antarmuka |
| Lingkungan | Laragon atau XAMPP, tanpa Composer maupun npm |

## Struktur Proyek

```text
ScentoryEssence2.1/
├── assets/
│   ├── css/
│   │   ├── style.css        # Gaya utama aplikasi
│   │   └── dynamic.php      # Warna aksen dari tabel pengaturan
│   ├── js/
│   │   ├── app.js           # Interaksi halaman
│   │   └── theme.js         # Pengatur tema gelap/terang
│   └── scentory2.png        # Logo Scentory Essence
├── config/
│   ├── config.php           # Session, autoload model, helper CSRF dan escaping
│   └── database.php         # Koneksi PDO, mendukung env DB_HOST, DB_NAME, DB_USER, DB_PASS
├── database/
│   ├── Schema.sql           # Skema lengkap dan seed akun owner awal
│   └── migrations/
│       └── 002_payment_void_support.sql
├── models/                  # Model PDO: User, Barang, Pembelian, Penjualan, Reseller, dll.
├── index.php                # Halaman landing
├── login.php                # Login Admin/Owner dan Reseller
├── dashboard.php            # Dashboard Admin/Owner
├── penjualan.php            # Kasir POS multi-channel
├── produksi.php             # Produksi bulk dan repack
├── pembelian.php            # Pembelian dan barang masuk
├── stok.php                 # Monitoring stok
├── material.php             # Master material
├── formula.php              # Formula racikan (BOM per 100 ml)
├── produk.php               # Produk jadi
├── aset.php                 # Manajemen aset
├── reseller*.php            # Modul kemitraan dan workspace reseller
├── laporan*.php             # Laporan operasional
├── log.php                  # Log aktivitas
├── users.php                # Manajemen akun Admin/Owner
└── pengaturan.php           # Pengaturan toko
```

## Instalasi

1. Siapkan PHP 8+, MySQL 8.0 atau MariaDB, dan web server (Laragon atau XAMPP).
2. Clone repositori ke folder web root:

   ```bash
   git clone https://github.com/encangwahyudin/scentoryessence.git
   ```

3. Jalankan seluruh isi `database/Schema.sql` melalui phpMyAdmin (tab SQL atau Import). Skrip ini membuat database `scentory_essence1` beserta seluruh tabelnya. Untuk database yang sudah berjalan, skrip yang sama bisa dijalankan ulang tanpa menghapus data; migrasi `database/migrations/002_payment_void_support.sql` menambahkan dukungan void pembayaran reseller.
4. Periksa koneksi di `config/database.php`. Nilai default untuk lokal: host `localhost`, database `scentory_essence1`, username `root`, password kosong. Nilai ini juga bisa diganti lewat environment variable `DB_HOST`, `DB_NAME`, `DB_USER`, dan `DB_PASS`.
5. Buka aplikasi di browser, misalnya `http://localhost/ScentoryEssence2.1/login.php` (sesuaikan dengan nama folder Anda), lalu masuk dengan akun owner awal:

   | Username | Password |
   | --- | --- |
   | `scentory_owner_init` | `Owner@12345` |

   Ganti kata sandi ini setelah login pertama. Akun owner awal hanya dibuat jika belum ada akun Admin/Owner aktif di database.
6. Tambahkan akun reseller melalui menu **Kemitraan > Manajemen Reseller**.

## Keamanan

- Kata sandi di-hash dengan `password_hash()` dan diverifikasi dengan `password_verify()`.
- Form login dan form POST di modul operasional utama memakai token CSRF.
- Query database memakai PDO prepared statements.
- Session memakai cookie `HttpOnly` dan `SameSite=Lax`, serta meregenerasi ID session saat login.
- Setiap request yang membutuhkan login memeriksa ulang role dan status aktif akun ke database.
- Output dinamis di-escape dengan `htmlspecialchars()` atau helper `e()`.

---

<p align="center">
  <sub>Scentory Essence, sistem operasional parfum. Dibangun dengan PHP native dan MySQL.</sub>
</p>
