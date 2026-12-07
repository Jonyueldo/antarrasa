<?php
declare(strict_types=1);

// Keranjang (session) dan checkout (boundary proses 3.0 Kelola Pesanan).
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/proses/semua.php';
mulai_sesi();
$saya = wajib_login($conn, 'pelanggan');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $data = ['id_menu' => $_POST['id_menu'] ?? 0, 'jumlah' => $_POST['jumlah'] ?? 0, 'alamat' => $_POST['alamat'] ?? ''];
    terapkan_hasil(kelola_pesanan($conn, $saya, (string) ($_POST['aksi'] ?? ''), $data), 'pesanan.php');
}

[$item, $total] = detail_keranjang($conn);
$judul = 'Keranjang';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h4 mb-3">Keranjang</h1>
<?php if (!$item): ?>
    <p class="text-muted">Keranjang kosong. <a href="index.php">Lihat katalog</a></p>
<?php else: ?>
    <div class="table-responsive">
        <table class="table bg-white align-middle">
            <thead><tr><th>Menu</th><th>Harga</th><th style="width:140px">Jumlah</th><th class="text-end">Subtotal</th></tr></thead>
            <tbody>
            <?php foreach ($item as $m): ?>
                <tr>
                    <td><?= e($m['nama_menu']) ?><?= $m['bisa_dipesan'] ? '' : ' <span class="badge bg-secondary">Tidak tersedia</span>' ?></td>
                    <td><?= e(format_rupiah($m['harga'])) ?></td>
                    <td>
                        <form method="post" class="d-flex gap-1">
                            <?= input_csrf() ?>
                            <input type="hidden" name="aksi" value="ubah">
                            <input type="hidden" name="id_menu" value="<?= e($m['id_menu']) ?>">
                            <input class="form-control form-control-sm" type="number" name="jumlah" value="<?= e($m['jumlah']) ?>" min="0" max="50" aria-label="Jumlah <?= e($m['nama_menu']) ?>">
                            <button class="btn btn-sm btn-outline-secondary">OK</button>
                        </form>
                    </td>
                    <td class="text-end"><?= e(format_rupiah($m['subtotal'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr><th colspan="3" class="text-end">Total</th><th class="text-end"><?= e(format_rupiah($total)) ?></th></tr></tfoot>
        </table>
    </div>
    <p class="small text-muted">Isi jumlah 0 untuk menghapus item.</p>
    <form method="post" class="card card-body">
        <?= input_csrf() ?>
        <input type="hidden" name="aksi" value="checkout">
        <label class="form-label" for="alamat">Alamat pengiriman</label>
        <textarea class="form-control mb-3" id="alamat" name="alamat" rows="2" required></textarea>
        <p class="small text-muted">Setelah dipesan, pesanan menunggu konfirmasi merchant dan masih bisa Anda batalkan sampai merchant menerimanya.</p>
        <button class="btn btn-danger">Pesan Sekarang</button>
    </form>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
