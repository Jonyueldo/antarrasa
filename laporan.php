<?php
declare(strict_types=1);

// Pelaporan akun oleh pelanggan, merchant, dan driver (boundary proses 6.0).
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/proses/semua.php';
mulai_sesi();
$saya = wajib_login($conn, 'pelanggan', 'merchant', 'driver');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $data = ['id_terlapor' => $_POST['id_terlapor'] ?? 0, 'id_pesanan' => $_POST['id_pesanan'] ?? 0, 'alasan' => $_POST['alasan'] ?? ''];
    terapkan_hasil(kelola_laporan($conn, $saya, 'kirim', $data), 'laporan.php');
}

$akun = ambil_akun_terlapor($conn, $saya['id']);
$laporan_saya = ambil_laporan_saya($conn, $saya['id']);
$judul = 'Lapor Akun';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h4 mb-3">Lapor Akun</h1>
<form method="post" class="card card-body mb-4" style="max-width: 560px;">
    <?= input_csrf() ?>
    <label class="form-label" for="id_terlapor">Akun yang dilaporkan</label>
    <select class="form-select mb-3" id="id_terlapor" name="id_terlapor" required>
        <option value="">-- pilih akun --</option>
        <?php foreach ($akun as $a): ?>
            <option value="<?= e($a['id_pengguna']) ?>"><?= e($a['nama']) ?> @<?= e($a['username']) ?> (<?= e($a['peran']) ?>)</option>
        <?php endforeach; ?>
    </select>
    <label class="form-label" for="id_pesanan">Nomor pesanan terkait (opsional)</label>
    <input class="form-control mb-3" id="id_pesanan" type="number" name="id_pesanan" min="1">
    <label class="form-label" for="alasan">Alasan</label>
    <textarea class="form-control mb-3" id="alasan" name="alasan" rows="3" required></textarea>
    <button class="btn btn-danger">Kirim Laporan</button>
</form>

<h2 class="h5">Laporan Saya</h2>
<ul class="list-group">
    <?php foreach ($laporan_saya as $l): ?>
        <li class="list-group-item d-flex justify-content-between">
            <span><?= e($l['nama_terlapor'] ?? '-') ?>: <?= e($l['alasan']) ?></span>
            <span class="badge bg-secondary align-self-center"><?= e($l['status_laporan']) ?></span>
        </li>
    <?php endforeach; ?>
    <?php if (!$laporan_saya): ?><li class="list-group-item text-muted">Belum ada laporan.</li><?php endif; ?>
</ul>
<?php require __DIR__ . '/includes/footer.php'; ?>
