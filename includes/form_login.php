<?php
declare(strict_types=1);

// Template form login bersama. Halaman mengisi $peran_halaman dan $galat (hasil proses_login) sebelum memuat berkas ini.
// Warna aksen per peran, tetap dalam rumpun merah AntarRasa.
$aksen = ['pelanggan' => '#dc3545', 'merchant' => '#e8590c', 'driver' => '#c2255c', 'admin' => '#7f1d1d'][$peran_halaman];
$nama_peran = LABEL_PERAN[$peran_halaman];
$judul = 'Masuk sebagai ' . $nama_peran;
require __DIR__ . '/header.php';
?>
<style>
    .login-peran { border-top: 6px solid <?= $aksen ?>; }
    .login-peran .judul-peran { color: <?= $aksen ?>; }
    .login-peran .btn-aksen { --bs-btn-bg: <?= $aksen ?>; --bs-btn-border-color: <?= $aksen ?>; --bs-btn-color: #fff;
        --bs-btn-hover-bg: <?= $aksen ?>; --bs-btn-hover-border-color: <?= $aksen ?>; --bs-btn-hover-color: #fff;
        --bs-btn-active-bg: <?= $aksen ?>; --bs-btn-active-border-color: <?= $aksen ?>; }
    .login-peran .btn-aksen:hover { filter: brightness(0.9); }
</style>
<div class="mx-auto" style="max-width: 420px;">
    <a class="small text-decoration-none" href="login.php">&larr; Pilih peran lain</a>
    <div class="card card-body login-peran mt-2">
        <h1 class="h4 mb-3 judul-peran"><?= e($judul) ?></h1>
        <?php if ($galat): ?>
            <div class="alert alert-danger">
                <?= e($galat['pesan']) ?>
                <?php if ($galat['peran_benar']): ?>
                    <div class="mt-2"><a class="alert-link" href="<?= e(halaman_login($galat['peran_benar'])) ?>">Buka halaman login <?= e(LABEL_PERAN[$galat['peran_benar']]) ?> &rarr;</a></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <form method="post">
            <?= input_csrf() ?>
            <label class="form-label" for="username">Username</label>
            <input class="form-control mb-3" id="username" name="username" required autofocus value="<?= e($_POST['username'] ?? '') ?>">
            <label class="form-label" for="password">Kata sandi</label>
            <input class="form-control mb-3" id="password" type="password" name="password" required>
            <button class="btn btn-aksen w-100">Masuk sebagai <?= e($nama_peran) ?></button>
        </form>
    </div>
    <?php if ($peran_halaman !== 'admin'): // Admin = pengguna pertama yang mendaftar, tidak ada pendaftaran admin. ?>
        <p class="mt-3 text-center">Belum punya akun? <a href="register.php?peran=<?= e($peran_halaman) ?>">Daftar</a></p>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>
