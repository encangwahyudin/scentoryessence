<?php
require_once 'config/config.php';
requireRole(['admin']);
header('Location: laporan.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
exit();
