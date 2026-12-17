<?php
// Aliasing barang.php to material.php for Scentory Essence
require_once 'config/config.php';
requireRole(['admin']);
header('Location: material.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
exit();
