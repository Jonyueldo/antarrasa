<?php
declare(strict_types=1);

// Loader: memuat keenam proses DFD Level 1 (satu file per proses).
require_once __DIR__ . '/akun.php';        // 1.0 Kelola Akun
require_once __DIR__ . '/menu.php';        // 2.0 Kelola Menu
require_once __DIR__ . '/pesanan.php';     // 3.0 Kelola Pesanan
require_once __DIR__ . '/pengantaran.php'; // 4.0 Kelola Pengantaran
require_once __DIR__ . '/ulasan.php';      // 5.0 Kelola Ulasan
require_once __DIR__ . '/laporan.php';     // 6.0 Kelola Laporan & Sanksi
