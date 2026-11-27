<?php
declare(strict_types=1);

// Admin: moderasi menu (proses 2.0), verifikasi laporan & sanksi serta daftar akun (proses 6.0).
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/proses/semua.php';
mulai_sesi();
$saya = wajib_login($conn, 'admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $aksi = (string) ($_POST['aksi'] ?? '');
    $hasil = in_array($aksi, ['setujui', 'tolak'], true)
        ? kelola_menu($conn, $saya, $aksi, ['id_menu' => $_POST['id_menu'] ?? 0])
        : kelola_laporan($conn, $saya, $aksi, ['id_laporan' => $_POST['id_laporan'] ?? 0, 'jam' => $_POST['jam'] ?? 1, 'id_pengguna' => $_POST['id_pengguna'] ?? 0]);
    terapkan_hasil($hasil, 'admin.php');
}

$pengajuan = ambil_pengajuan_menu($conn);
$akun = ambil_daftar_akun($conn);
$statistik = array_count_values(array_column($akun, 'peran'));
$laporan = ambil_laporan_menunggu($conn);

$judul = 'Admin';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h4 mb-3">Panel Admin</h1>

<h2 class="h5">Moderasi Menu (<?= count($pengajuan) ?>)</h2>
<div class="table-responsive mb-4">
    <table class="table bg-white align-middle">
        <thead><tr><th>Pengajuan</th><th>Merchant</th><th>Data saat ini</th><th>Usulan</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($pengajuan as $m): $u = json_decode((string) $m['data_usulan_json'], true); ?>
            <tr>
                <td><span class="badge bg-warning text-dark"><?= e(str_replace('menunggu_', '', $m['status_moderasi'])) ?></span></td>
                <td><?= e($m['nama_merchant']) ?></td>
                <td>
                    <?php if ($m['gambar']): ?><img src="<?= e($m['gambar']) ?>" alt="" width="40" height="40" class="rounded" style="object-fit:cover"><?php endif; ?>
                    <?= e($m['nama_menu']) ?> &middot; <?= e(format_rupiah($m['harga'])) ?>
                    <div class="small text-muted"><?= e($m['deskripsi']) ?></div>
                </td>
                <td>
                    <?php if ($u): ?>
                        <?php if ($u['gambar']): ?><img src="<?= e($u['gambar']) ?>" alt="" width="40" height="40" class="rounded" style="object-fit:cover"><?php endif; ?>
                        <?= e($u['nama_menu']) ?> &middot; <?= e(format_rupiah($u['harga'])) ?>
                        <div class="small text-muted"><?= e($u['deskripsi']) ?></div>
                    <?php else: ?>-<?php endif; ?>
                </td>
                <td class="text-end text-nowrap">
                    <?php foreach (['setujui' => 'success', 'tolak' => 'outline-danger'] as $aksi => $warna): ?>
                        <form method="post" class="d-inline"><?= input_csrf() ?>
                            <input type="hidden" name="aksi" value="<?= $aksi ?>"><input type="hidden" name="id_menu" value="<?= e($m['id_menu']) ?>">
                            <button class="btn btn-sm btn-<?= $warna ?>"><?= ucfirst($aksi) ?></button>
                        </form>
                    <?php endforeach; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$pengajuan): ?><tr><td colspan="5" class="text-muted">Tidak ada pengajuan.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<h2 class="h5">Laporan Masuk (<?= count($laporan) ?>)</h2>
<div class="table-responsive mb-4">
    <table class="table bg-white align-middle">
        <thead><tr><th>Pelapor</th><th>Terlapor</th><th>Pesanan</th><th>Alasan</th><th>Tindakan</th></tr></thead>
        <tbody>
        <?php foreach ($laporan as $l): ?>
            <tr>
                <td><?= e($l['nama_pelapor']) ?></td>
                <td><?= e($l['nama_terlapor']) ?> (<?= e($l['peran_terlapor']) ?>)</td>
                <td><?= $l['id_pesanan'] ? '#' . e($l['id_pesanan']) : '-' ?></td>
                <td><?= e($l['alasan']) ?></td>
                <td>
                    <form method="post" class="d-flex flex-wrap gap-1"><?= input_csrf() ?>
                        <input type="hidden" name="id_laporan" value="<?= e($l['id_laporan']) ?>">
                        <?php if ($l['peran_terlapor'] !== 'admin'): ?>
                            <input class="form-control form-control-sm" style="width:70px" type="number" name="jam" value="24" min="1" max="8760" aria-label="Lama suspend (jam)">
                            <button class="btn btn-sm btn-warning" name="aksi" value="suspend">Setujui &amp; Suspend (jam)</button>
                            <button class="btn btn-sm btn-danger" name="aksi" value="ban" onclick="return confirm('Ban permanen akun ini?')">Setujui &amp; Ban Permanen</button>
                        <?php endif; ?>
                        <button class="btn btn-sm btn-outline-secondary" name="aksi" value="tolak_laporan">Tolak Laporan</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$laporan): ?><tr><td colspan="5" class="text-muted">Tidak ada laporan baru.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<h2 class="h5">Akun (<?= count($akun) ?>)</h2>
<div class="d-flex flex-wrap gap-2 mb-2">
    <?php foreach (['pelanggan', 'merchant', 'driver', 'admin'] as $r): ?>
        <span class="badge bg-light text-dark border fs-6"><?= e(ucfirst($r)) ?>: <?= e($statistik[$r] ?? 0) ?></span>
    <?php endforeach; ?>
</div>
<div class="table-responsive">
    <table class="table bg-white align-middle">
        <thead><tr><th>Username</th><th>Nama</th><th>Peran</th><th>Status</th><th>Tindakan</th></tr></thead>
        <tbody>
        <?php foreach ($akun as $a): ?>
            <tr>
                <td><?= e($a['username']) ?></td>
                <td><?= e($a['nama']) ?></td>
                <td><?= e($a['peran']) ?></td>
                <td>
                    <?php if ($a['status_akun'] === 'ban_permanen'): ?><span class="badge bg-danger">Ban permanen</span>
                    <?php elseif ($a['sisa_detik'] > 0): ?><span class="badge bg-warning text-dark">Suspend s/d <?= e($a['suspend_sampai']) ?></span>
                    <?php else: ?><span class="badge bg-success">Aktif</span><?php endif; ?>
                </td>
                <td class="text-nowrap">
                    <?php if ($a['peran'] === 'admin'): ?>
                        <span class="text-muted small">Terkunci</span>
                    <?php else: ?>
                        <form method="post" class="d-inline"><?= input_csrf() ?>
                            <input type="hidden" name="id_pengguna" value="<?= e($a['id_pengguna']) ?>">
                            <?php if ($a['status_akun'] === 'ban_permanen' || $a['sisa_detik'] > 0): ?>
                                <button class="btn btn-sm btn-outline-success" name="aksi" value="pulihkan">Aktifkan Kembali</button>
                            <?php endif; ?>
                            <button class="btn btn-sm btn-outline-danger" name="aksi" value="hapus_akun" onclick="return confirm('Hapus akun ini?')">Hapus Akun</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
