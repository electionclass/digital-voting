<?php
require_once __DIR__ . '/config/config.php';
header('Location: ' . (!empty($_SESSION['user']) ? 'dashboard.php' : 'login.php'));
exit;
