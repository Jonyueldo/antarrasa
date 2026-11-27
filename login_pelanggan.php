<?php
declare(strict_types=1);

// Halaman login khusus Pelanggan (boundary proses 1.0 Kelola Akun).
$peran_halaman = 'pelanggan';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/proses/akun.php';
mulai_sesi();
alihkan_jika_login();

$galat = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $galat = kelola_akun($conn, 'login', ['peran_halaman' => $peran_halaman, 'username' => $_POST['username'] ?? '', 'password' => $_POST['password'] ?? '']);
}
require __DIR__ . '/includes/form_login.php';
