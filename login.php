<?php
declare(strict_types=1);

// Halaman pilihan "Masuk sebagai": tiap peran punya halaman login sendiri.
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/proses/akun.php';
mulai_sesi();
alihkan_jika_login();

$pilihan = [
    'pelanggan' => ['🍽️', 'Pesan makanan dari katalog dan lacak pengantaran.', '#dc3545'],
    'merchant'  => ['🏪', 'Kelola menu toko dan lihat pesanan masuk.', '#e8590c'],
    'driver'    => ['🛵', 'Ambil tugas antar dan perbarui lokasi.', '#c2255c'],
    'admin'     => ['🛡️', 'Moderasi menu, laporan, dan akun.', '#7f1d1d'],
];
$judul = 'Masuk';
require __DIR__ . '/includes/header.php';
?>
<div class="mx-auto" style="max-width: 760px;">
    <h1 class="h4 mb-3 text-center">Masuk sebagai</h1>
    <div class="row g-3">
        <?php foreach ($pilihan as $peran => [$ikon, $keterangan, $warna]): ?>
            <div class="col-12 col-sm-6">
                <a class="card h-100 text-decoration-none text-body shadow-sm" style="border-top: 6px solid <?= $warna ?>;" href="<?= e(halaman_login($peran)) ?>">
                    <div class="card-body d-flex align-items-center gap-3 py-4">
                        <span class="fs-1" aria-hidden="true"><?= $ikon ?></span>
                        <span>
                            <span class="d-block h5 mb-1" style="color: <?= $warna ?>;"><?= e(LABEL_PERAN[$peran]) ?></span>
                            <span class="small text-muted"><?= e($keterangan) ?></span>
                        </span>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="mt-4 text-center">Belum punya akun? <a href="register.php">Daftar</a></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
