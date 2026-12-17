<?php
require_once 'config/config.php';

if (isLoggedIn()) {
    $username = $_SESSION['username'] ?? ($_SESSION['email'] ?? 'user');
    logAction('Logout', "User {$username} keluar dari sistem");
}

// Hapus seluruh data session, cookie session, dan akhiri sesi secara aman
clearAuthenticatedSession();

// Redirect ke halaman login
header('Location: login.php');
exit();
?>
