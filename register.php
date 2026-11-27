<?php
declare(strict_types=1);

// Pendaftaran akun (boundary proses 1.0 Kelola Akun). ?peran=... memilih peran otomatis.
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/proses/akun.php';
mulai_sesi();
alihkan_jika_login();

$galat = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $galat = kelola_akun($conn, 'registrasi', [
        'nama'       => $_POST['nama'] ?? '',
        'username'   => $_POST['username'] ?? '',
        'password'   => $_POST['password'] ?? '',
        'konfirmasi' => $_POST['konfirmasi'] ?? '',
        'peran'      => $_POST['peran'] ?? '',
    ]);
}
$peran_terpilih = (string) ($_POST['peran'] ?? $_GET['peran'] ?? '');

$judul = 'Daftar';
require __DIR__ . '/includes/header.php';
?>
<div class="mx-auto" style="max-width: 420px;">
    <h1 class="h4 mb-3">Daftar Akun</h1>
    <?php if ($galat): ?><div class="alert alert-danger"><?= e($galat['pesan']) ?></div><?php endif; ?>
    <form method="post" class="card card-body">
        <?= input_csrf() ?>
        <label class="form-label" for="nama">Nama</label>
        <input class="form-control mb-3" id="nama" name="nama" required value="<?= e($_POST['nama'] ?? '') ?>">
        <label class="form-label" for="username">Username</label>
        <input class="form-control mb-3" id="username" name="username" required pattern="[A-Za-z0-9_]{4,50}" value="<?= e($_POST['username'] ?? '') ?>">
        <label class="form-label" for="peran">Daftar sebagai</label>
        <select class="form-select mb-3" id="peran" name="peran">
            <?php foreach (PILIHAN_PERAN_DAFTAR as $nilai => $label): ?>
                <option value="<?= e($nilai) ?>" <?= $peran_terpilih === $nilai ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <label class="form-label" for="password">Kata sandi</label>
        <input class="form-control mb-3" id="password" type="password" name="password" required minlength="6">
        <label class="form-label" for="konfirmasi">Ulangi kata sandi</label>
        <input class="form-control mb-3" id="konfirmasi" type="password" name="konfirmasi" required>
        <button class="btn btn-danger">Daftar</button>
    </form>
    <p class="mt-3 text-center">Sudah punya akun? <a href="<?= e(halaman_login(isset(PILIHAN_PERAN_DAFTAR[$peran_terpilih]) ? $peran_terpilih : null)) ?>">Masuk</a></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
