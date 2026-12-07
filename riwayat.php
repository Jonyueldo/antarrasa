<?php
declare(strict_types=1);

// Daftar pesanan semua peran + proses pesanan merchant & pembatalan pelanggan (proses 3.0),
// aksi driver (proses 4.0), dan ulasan pelanggan (proses 5.0).
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/proses/semua.php';
mulai_sesi();
$saya = wajib_login($conn);
$peran = $saya['peran'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $aksi = (string) ($_POST['aksi'] ?? '');
    $id = $_POST['id_pesanan'] ?? 0;
    $hasil = match (true) {
        // Aksi merchant/pelanggan atas pesanan; peran dicek di dalam kelola_pesanan().
        isset(ALUR_MERCHANT[$aksi]) || isset(ALUR_PELANGGAN[$aksi])
                                                  => kelola_pesanan($conn, $saya, $aksi, ['id_pesanan' => $id, 'alasan' => $_POST['alasan'] ?? '']),
        $peran === 'driver'                       => kelola_pengantaran($conn, $saya, $aksi, ['id_pesanan' => $id, 'lat' => $_POST['lat'] ?? '', 'lng' => $_POST['lng'] ?? '']),
        $peran === 'pelanggan' && $aksi === 'ulas' => kelola_ulasan($conn, $saya, ['id_pesanan' => $id, 'rating' => $_POST['rating'] ?? 0, 'ulasan' => $_POST['ulasan'] ?? '']),
        default                                   => hasil(''),
    };
    terapkan_hasil($hasil, 'riwayat.php');
}

// Driver: daftar tugas (4.0); peran lain: riwayat pesanan (3.0).
['daftar' => $daftar, 'item' => $item] = $peran === 'driver' ? ambil_daftar_tugas($conn, $saya) : kelola_pesanan($conn, $saya, 'riwayat', []);

// Tombol aksi driver per status.
$tombol_driver = [
    'menunggu_driver' => ['terima' => ['Terima', 'success'], 'tolak' => ['Tolak', 'outline-danger']],
    'menuju_merchant' => ['antar' => ['Mulai Antar', 'primary']],
    'diantar'         => ['lokasi' => ['Perbarui Lokasi', 'outline-primary'], 'selesai' => ['Konfirmasi Pesanan Diterima', 'success']],
];
// Tombol aksi merchant per status (UC-17).
$tombol_merchant = [
    'menunggu_merchant' => ['terima_pesanan' => ['Terima', 'success'], 'tolak_pesanan' => ['Tolak', 'outline-danger']],
    'diproses'          => ['siap_diambil' => ['Siap Diambil', 'primary']],
];
// Tombol aksi pelanggan per status (UC-18).
$tombol_pelanggan = [
    'menunggu_merchant' => ['batal' => ['Batalkan Pesanan', 'outline-danger']],
];
$tombol_pesanan = ['merchant' => $tombol_merchant, 'pelanggan' => $tombol_pelanggan][$peran] ?? [];
// Aksi yang wajib disertai alasan: dibuka lewat modal, bukan dikirim langsung. aksi => judul modal.
$aksi_beralasan = ['tolak_pesanan' => 'Tolak Pesanan', 'batal' => 'Batalkan Pesanan'];
$pakai_peta = true;
$judul = ['pelanggan' => 'Pesanan Saya', 'merchant' => 'Pesanan Masuk', 'driver' => 'Tugas Antar'][$peran] ?? 'Semua Pesanan';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h4 mb-3"><?= e($judul) ?></h1>
<?php foreach ($daftar as $o): ?>
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>#<?= e($o['id_pesanan']) ?> &middot; <?= e($o['tanggal_pesan']) ?></span>
            <?= badge_status($o['status_pesanan']) ?>
        </div>
        <div class="card-body">
            <div class="small text-muted mb-2">
                Pelanggan: <?= e($o['nama_pelanggan'] ?? '-') ?> &middot; Merchant: <?= e($o['nama_merchant'] ?? '-') ?> &middot; Driver: <?= e($o['nama_driver'] ?? '-') ?>
            </div>
            <ul class="mb-2">
                <?php foreach ($item[$o['id_pesanan']] ?? [] as $d): ?>
                    <li><?= e($d['nama_menu'] ?? '(menu dihapus)') ?> &times; <?= e($d['jumlah']) ?> = <?= e(format_rupiah($d['subtotal'])) ?></li>
                <?php endforeach; ?>
            </ul>
            <div class="small">Alamat antar: <?= e($o['alamat_antar']) ?></div>
            <div class="fw-bold mb-2">Total: <?= e(format_rupiah($o['total_harga'])) ?></div>

            <?php if (in_array($o['status_pesanan'], ['ditolak_merchant', 'dibatalkan'], true) && $o['alasan_batal'] !== null): ?>
                <div class="border border-danger-subtle bg-danger-subtle rounded small px-2 py-1 mb-2">Alasan: <?= e($o['alasan_batal']) ?></div>
            <?php endif; ?>

            <?php if ($o['status_pesanan'] === 'diantar' && $o['lat_driver'] !== null): ?>
                <div class="alert alert-info py-2 mb-2">Estimasi tiba &plusmn; <?= e($o['estimasi_menit']) ?> menit</div>
                <div class="peta rounded border mb-2" style="height:220px" data-lat="<?= e($o['lat_driver']) ?>" data-lng="<?= e($o['lng_driver']) ?>"></div>
            <?php endif; ?>

            <?php if ($o['rating'] !== null): ?>
                <div class="text-warning" aria-label="Rating <?= e($o['rating']) ?> dari 5"><?= str_repeat('&#9733;', (int) $o['rating']) . str_repeat('&#9734;', 5 - (int) $o['rating']) ?></div>
                <div class="small fst-italic mb-2"><?= e($o['ulasan']) ?></div>
            <?php elseif ($peran === 'pelanggan' && $o['status_pesanan'] === 'selesai'): ?>
                <form method="post" class="d-flex flex-wrap gap-2 align-items-center">
                    <?= input_csrf() ?>
                    <input type="hidden" name="aksi" value="ulas">
                    <input type="hidden" name="id_pesanan" value="<?= e($o['id_pesanan']) ?>">
                    <select class="form-select form-select-sm w-auto" name="rating" aria-label="Rating">
                        <?php for ($b = 5; $b >= 1; $b--): ?><option value="<?= $b ?>"><?= str_repeat('&#9733;', $b) ?></option><?php endfor; ?>
                    </select>
                    <input class="form-control form-control-sm flex-grow-1 w-auto" name="ulasan" placeholder="Komentar (opsional)" aria-label="Komentar">
                    <button class="btn btn-sm btn-warning">Kirim Ulasan</button>
                </form>
            <?php endif; ?>

            <?php if ($peran === 'driver'): ?>
                <?php foreach ($tombol_driver[$o['status_pesanan']] ?? [] as $aksi => [$label, $warna]): ?>
                    <form method="post" class="d-inline" <?= in_array($aksi, ['antar', 'lokasi'], true) ? 'data-gps' : '' ?>>
                        <?= input_csrf() ?>
                        <input type="hidden" name="aksi" value="<?= e($aksi) ?>">
                        <input type="hidden" name="id_pesanan" value="<?= e($o['id_pesanan']) ?>">
                        <input type="hidden" name="lat"><input type="hidden" name="lng">
                        <button class="btn btn-sm btn-<?= e($warna) ?>"><?= e($label) ?></button>
                    </form>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php foreach ($tombol_pesanan[$o['status_pesanan']] ?? [] as $aksi => [$label, $warna]): ?>
                <?php if (isset($aksi_beralasan[$aksi])): $id_modal = 'modal-' . $aksi . '-' . $o['id_pesanan']; ?>
                    <button type="button" class="btn btn-sm btn-<?= e($warna) ?>" data-bs-toggle="modal" data-bs-target="#<?= e($id_modal) ?>"><?= e($label) ?></button>
                    <div class="modal fade" id="<?= e($id_modal) ?>" tabindex="-1" aria-labelledby="<?= e($id_modal) ?>-judul" aria-hidden="true">
                        <div class="modal-dialog">
                            <form method="post" class="modal-content">
                                <?= input_csrf() ?>
                                <input type="hidden" name="aksi" value="<?= e($aksi) ?>">
                                <input type="hidden" name="id_pesanan" value="<?= e($o['id_pesanan']) ?>">
                                <div class="modal-header">
                                    <h2 class="modal-title fs-5" id="<?= e($id_modal) ?>-judul"><?= e($aksi_beralasan[$aksi]) ?> #<?= e($o['id_pesanan']) ?></h2>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                                </div>
                                <div class="modal-body">
                                    <label class="form-label" for="<?= e($id_modal) ?>-alasan">Alasan <span class="text-danger">*</span></label>
                                    <textarea class="form-control" id="<?= e($id_modal) ?>-alasan" name="alasan" rows="3" required maxlength="255"></textarea>
                                    <div class="form-text">Wajib diisi, maksimal 255 karakter.</div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Kembali</button>
                                    <button class="btn btn-danger"><?= e($aksi_beralasan[$aksi]) ?></button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <form method="post" class="d-inline">
                        <?= input_csrf() ?>
                        <input type="hidden" name="aksi" value="<?= e($aksi) ?>">
                        <input type="hidden" name="id_pesanan" value="<?= e($o['id_pesanan']) ?>">
                        <button class="btn btn-sm btn-<?= e($warna) ?>"><?= e($label) ?></button>
                    </form>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>
<?php endforeach; ?>
<?php if (!$daftar): ?><p class="text-muted">Belum ada pesanan.</p><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
