<?php
require_once 'config/config.php';

// Redirect to dashboard if already logged in
if (isLoggedIn()) {
    $target = (($_SESSION['user_role'] ?? '') === 'reseller') ? 'reseller_dashboard.php' : 'dashboard.php';
    header('Location: ' . $target);
    exit();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <script id="scentory-theme-preload">(function(){try{var t=localStorage.getItem('scentory-theme');document.documentElement.setAttribute('data-theme',t==='light'?'light':'dark');}catch(e){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> — Luxury Perfumery Operations</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <style>
        .landing-hero {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            min-height: 75vh;
            padding: 60px 20px 40px;
            position: relative;
        }

        .landing-hero::before {
            content: '';
            position: absolute;
            top: 5%;
            left: 50%;
            transform: translateX(-50%);
            width: 500px;
            height: 500px;
            background: radial-gradient(circle, rgba(198, 166, 75, 0.12) 0%, transparent 70%);
            pointer-events: none;
        }

        .landing-logo-wrap {
            margin-bottom: 24px;
        }

        .landing-logo {
            width: 96px;
            height: auto;
            max-height: 84px;
            object-fit: contain;
            border: none !important;
            filter: drop-shadow(0 6px 25px rgba(198, 166, 75, 0.35));
        }

        .landing-badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            color: var(--primary-accent);
            background: rgba(198, 166, 75, 0.1);
            border: 1px solid rgba(198, 166, 75, 0.25);
            padding: 5px 14px;
            border-radius: var(--radius-full);
            margin-bottom: 16px;
        }

        .landing-hero h1 {
            font-size: 38px;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: var(--text-primary);
            text-transform: uppercase;
            margin-bottom: 14px;
            max-width: 700px;
            line-height: 1.2;
        }

        .landing-hero p {
            font-size: 15px;
            color: var(--text-secondary);
            max-width: 600px;
            line-height: 1.6;
            margin-bottom: 32px;
        }

        .landing-features {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            max-width: 1100px;
            width: 100%;
            margin: 0 auto 60px;
            padding: 0 24px;
        }

        .feature-box {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            padding: 24px 22px;
            text-align: left;
            transition: var(--transition);
        }

        .feature-box:hover {
            border-color: #383838;
            transform: translateY(-2px);
            background: var(--bg-card-hover);
        }

        .feature-icon {
            width: 42px;
            height: 42px;
            border-radius: var(--radius-md);
            background: rgba(198, 166, 75, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 16px;
            color: var(--primary-accent);
        }

        .feature-box h3 {
            font-size: 15px;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 6px;
        }

        .feature-box p {
            font-size: 13px;
            color: var(--text-secondary);
            line-height: 1.5;
            margin: 0;
        }
    </style>
    <script src="assets/js/theme.js"></script>
</head>
<body style="background-color: var(--bg-main);">
    <div id="landing-theme-control" aria-label="Pengaturan tema"></div>
    <header style="border-bottom: 1px solid var(--border-color); padding: 16px 32px; display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto;">
        <div style="display: flex; align-items: center; gap: 12px;">
            <img src="assets/scentory2.png" alt="Logo" style="width: 32px; height: 32px; object-fit: contain; border: none;">
            <span style="font-weight: 700; font-size: 15px; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-primary);"><?php echo APP_NAME; ?></span>
        </div>
        <a href="login.php" class="btn btn-primary btn-sm">Buka Portal Masuk</a>
    </header>

    <main class="landing-hero">
        <div class="landing-logo-wrap">
            <img src="assets/scentory2.png" alt="Scentory Essence" class="landing-logo">
        </div>
        <span class="landing-badge">Atelier & Perfumery Operations</span>
        <h1>Scentory Essence Operasional</h1>
        <p>Sistem manajemen terpusat untuk manufaktur parfum dan enterprise POS kasir. Kelola bahan konsentrat, formulasi resep per 100ml, produksi cairan bulk maserasi, hingga pengemasan botol dan penjualan.</p>
        <div style="display: flex; gap: 14px; flex-wrap: wrap; justify-content: center;">
            <a href="login.php" class="btn btn-primary" style="padding: 12px 28px; font-size: 14px;">Masuk ke Dashboard</a>
        </div>
    </main>

    <section class="landing-features">
        <div class="feature-box">
            <div class="feature-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2v7.527a2 2 0 0 1-.211.896L4.72 20.55a1 1 0 0 0 .9 1.45h12.76a1 1 0 0 0 .9-1.45l-5.069-10.127A2 2 0 0 1 14 9.527V2"/><path d="M8.5 2h7"/></svg>
            </div>
            <h3>Master Material</h3>
            <p>Kelola bahan baku bibit parfum, solvent alkohol, fixative DPG, botol atomizer, label, dan packaging.</p>
        </div>
        <div class="feature-box">
            <div class="feature-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/><line x1="8" y1="7" x2="16" y2="7"/></svg>
            </div>
            <h3>Formula Racikan / BOM</h3>
            <p>Rincian komposisi takaran bahan per 100 ml cairan bulk maserasi dengan kalkulasi proporsional presisi.</p>
        </div>
        <div class="feature-box">
            <div class="feature-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6l3 7H6L9 3z"/><path d="M6 10v8a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-8"/><line x1="12" y1="14" x2="12" y2="18"/></svg>
            </div>
            <h3>Produksi & Repack</h3>
            <p>Eksekusi batching cairan bulk dan repacking ke botol produk jadi dengan validasi stok bahan otomatis.</p>
        </div>
        <div class="feature-box">
            <div class="feature-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
            </div>
            <h3>Multi-Channel POS</h3>
            <p>Pencatatan order dari Toko Offline, WhatsApp, Shopee, Tokopedia, TikTok, dan cetak nota kasir thermal.</p>
        </div>
    </section>

    <footer style="text-align: center; padding: 24px 20px; font-size: 12px; color: var(--text-muted); border-top: 1px solid var(--border-color); max-width: 1200px; margin: 0 auto;">
        &copy; <?php echo date('Y'); ?> <?php echo APP_NAME; ?>. Minimalist Enterprise Perfumery Operations.
    </footer>
</body>
</html>
