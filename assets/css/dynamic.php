<?php
// Dynamic CSS Generator based on Scentory Essence Settings
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/models/Pengaturan.php';

$database = new Database();
$db = $database->getConnection();

$warna_primary = '#C6A64B';
$warna_secondary = '#9E8235';
$warna_sidebar = '#111111';

if ($db) {
    $pengaturan = new Pengaturan($db);
    $warna_primary = $pengaturan->get('warna_primary') ?: '#C6A64B';
    $warna_secondary = $pengaturan->get('warna_secondary') ?: '#9E8235';
    $warna_sidebar = $pengaturan->get('warna_sidebar') ?: '#111111';
}

// Sanitize CSS color values (allow only valid hex colors to prevent CSS injection)
$sanitizeHex = static function (?string $val, string $fallback): string {
    $val = trim((string)$val);
    return preg_match('/^#[0-9a-fA-F]{3,8}$/', $val) ? $val : $fallback;
};

$warna_primary = $sanitizeHex($warna_primary, '#C6A64B');
$warna_secondary = $sanitizeHex($warna_secondary, '#9E8235');
$warna_sidebar = $sanitizeHex($warna_sidebar, '#111111');

header('Content-Type: text/css; charset=UTF-8');
header('Cache-Control: no-cache, must-revalidate');
header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
?>
:root {
    --primary-accent: <?php echo $warna_primary; ?>;
    --primary-accent-hover: <?php echo $warna_secondary; ?>;
    --bg-sidebar: <?php echo $warna_sidebar; ?>;
}
