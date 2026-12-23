<?php
declare(strict_types=1);

require_once __DIR__ . '/config/koneksi.php';

if (!empty($_SESSION['user'])) {
    header('Location: data_ikan.php');
    exit;
}

header('Location: login.php');
exit;
