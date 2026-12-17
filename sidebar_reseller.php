<?php
$current_page = basename($_SERVER['PHP_SELF']);
$resellerName = $_SESSION['nama_lengkap'] ?? 'Reseller';
?>
<nav class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <img src="assets/scentory2.png" alt="Scentory Essence" class="sidebar-brand-logo">
        <div class="sidebar-brand-text">
            <h2>Scentory Essence</h2>
            <p>Reseller Workspace</p>
        </div>
    </div>
    <ul class="sidebar-nav">
        <li class="nav-category">Workspace Reseller</li>
        <li class="nav-item">
            <a href="reseller_dashboard.php" class="nav-link <?php echo $current_page === 'reseller_dashboard.php' ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                <span>Dashboard Saya</span>
            </a>
        </li>
        <li class="nav-item">
            <a href="reseller_etalase.php" class="nav-link <?php echo $current_page === 'reseller_etalase.php' ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2C8 2 8 5 8 5v3h8V5s0-3-4-3z"/><rect x="6" y="8" width="12" height="14" rx="2"/><line x1="12" y1="12" x2="12" y2="16"/></svg>
                <span>Etalase Produk</span>
            </a>
        </li>
        <li class="nav-item">
            <a href="reseller_po_saya.php" class="nav-link <?php echo $current_page === 'reseller_po_saya.php' ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
                <span>Permintaan Stok (PO)</span>
            </a>
        </li>
        <li class="nav-item">
            <a href="reseller_penjualan.php" class="nav-link <?php echo $current_page === 'reseller_penjualan.php' ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                <span>Penjualan Saya</span>
            </a>
        </li>
        <li class="nav-item">
            <a href="reseller_tagihan_saya.php" class="nav-link <?php echo $current_page === 'reseller_tagihan_saya.php' ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                <span>Tagihan & Pembayaran</span>
            </a>
        </li>
        <li class="nav-item">
            <a href="reseller_laporan_saya.php" class="nav-link <?php echo $current_page === 'reseller_laporan_saya.php' ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/><line x1="2" y1="20" x2="22" y2="20"/></svg>
                <span>Laporan Kinerja</span>
            </a>
        </li>
        <li class="nav-item nav-logout">
            <a href="logout.php" class="nav-link nav-link-logout">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                <span>Keluar / Logout</span>
            </a>
        </li>
    </ul>
</nav>
<script>
(function(){var s=document.getElementById('sidebar');if(!s)return;try{var v=sessionStorage.getItem('scentory-sidebar-scroll');if(v!==null){var p=parseInt(v,10);if(!isNaN(p)&&p>=0)s.scrollTop=p;}}catch(e){}})();
</script>
<script src="assets/js/app.js?v=<?php echo @filemtime(__DIR__ . '/assets/js/app.js') ?: 1; ?>" defer></script>
