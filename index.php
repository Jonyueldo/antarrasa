<?php
declare(strict_types=1);

// Katalog menu (proses 2.0) + tambah ke keranjang (proses 3.0, pelanggan).
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/proses/semua.php';
mulai_sesi();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $saya = wajib_login($conn, 'pelanggan');
    terapkan_hasil(kelola_pesanan($conn, $saya, 'tambah', ['id_menu' => $_POST['id_menu'] ?? 0, 'jumlah' => $_POST['jumlah'] ?? 1]), 'index.php');
}

$daftar_menu = ambil_katalog($conn);
$bisa_pesan = (pengguna_login()['peran'] ?? '') === 'pelanggan';
$judul = 'Katalog';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h4 mb-3">Katalog Menu</h1>
<div class="row g-3">
    <?php foreach ($daftar_menu as $m): ?>
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card h-100">
                <?php if ($m['gambar']): ?><img src="<?= e($m['gambar']) ?>" class="card-img-top" alt="<?= e($m['nama_menu']) ?>" style="height:180px;object-fit:cover"><?php endif; ?>
                <div class="card-body d-flex flex-column">
                    <h2 class="h6 mb-0"><?= e($m['nama_menu']) ?></h2>
                    <div class="small text-muted mb-2"><?= e($m['nama_merchant']) ?></div>
                    <p class="small flex-grow-1"><?= e($m['deskripsi']) ?></p>
                    <div class="fw-bold text-danger mb-2"><?= e(format_rupiah($m['harga'])) ?></div>
                    <?php if ($m['status_stok'] !== 'tersedia'): ?>
                        <span class="badge bg-secondary align-self-start">Habis</span>
                    <?php elseif ($bisa_pesan): ?>
                        <form method="post" class="d-flex gap-2">
                            <?= input_csrf() ?>
                            <input type="hidden" name="id_menu" value="<?= e($m['id_menu']) ?>">
                            <input class="form-control" type="number" name="jumlah" value="1" min="1" max="50" aria-label="Jumlah">
                            <button class="btn btn-danger text-nowrap">+ Keranjang</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$daftar_menu): ?><p class="text-muted">Belum ada menu.</p><?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
