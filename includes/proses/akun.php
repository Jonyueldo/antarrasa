<?php
declare(strict_types=1);

// Proses DFD 1.0 Kelola Akun (tabel pengguna): registrasi, login per peran.

const PILIHAN_PERAN_DAFTAR = ['pelanggan' => 'Pelanggan', 'merchant' => 'Merchant (penjual)', 'driver' => 'Driver (kurir)'];

// Prosedur utama 1.0: meneruskan aksi ke subproses. Mengembalikan galat ['pesan', 'peran_benar'] atau null.
function kelola_akun(mysqli $conn, string $aksi, array $data): ?array
{
    return match ($aksi) {
        'login'      => proses_login($conn, (string) ($data['peran_halaman'] ?? ''), $data),
        'registrasi' => proses_registrasi($conn, $data),
        default      => ['pesan' => 'Aksi tidak dikenal.', 'peran_benar' => null],
    };
}

// P-SPEC 1.0 login: kredensial -> status blokir -> kecocokan peran halaman -> masuk sesi.
// Berhasil = redirect ke beranda peran; gagal = galat, tanpa membuat sesi.
function proses_login(mysqli $conn, string $peran_halaman, array $data): ?array
{
    $u = cari_pengguna($conn, true, trim((string) ($data['username'] ?? '')));
    if (!$u || !password_verify((string) ($data['password'] ?? ''), $u['password'])) {
        return ['pesan' => 'Username atau kata sandi salah.', 'peran_benar' => null];
    }
    if ($blokir = pesan_blokir($u)) {
        return ['pesan' => $blokir, 'peran_benar' => null];
    }
    if ($u['peran'] !== $peran_halaman) {
        $label = LABEL_PERAN[$u['peran']];
        return ['pesan' => "Akun ini terdaftar sebagai $label. Silakan masuk melalui halaman login $label.", 'peran_benar' => $u['peran']];
    }
    masuk_sesi($u);
    alihkan(beranda_peran($u['peran']));
}

// Registrasi akun baru; pengguna pertama otomatis menjadi admin. Berhasil = masuk sesi & redirect.
function proses_registrasi(mysqli $conn, array $data): ?array
{
    $nama = trim((string) ($data['nama'] ?? ''));
    $username = trim((string) ($data['username'] ?? ''));
    $password = (string) ($data['password'] ?? '');
    $peran = (string) ($data['peran'] ?? '');

    if ($nama === '' || !preg_match('/^[A-Za-z0-9_]{4,50}$/', $username) || !isset(PILIHAN_PERAN_DAFTAR[$peran])) {
        $pesan = 'Nama dan peran wajib diisi; username 4-50 karakter (huruf, angka, garis bawah).';
    } elseif (strlen($password) < 6 || $password !== (string) ($data['konfirmasi'] ?? '')) {
        $pesan = 'Kata sandi minimal 6 karakter dan harus sama dengan konfirmasi.';
    } elseif (cari_pengguna($conn, true, $username)) {
        $pesan = 'Username sudah dipakai.';
    } else {
        if ((int) ambil_satu($conn, 'SELECT COUNT(*) AS n FROM pengguna')['n'] === 0) {
            $peran = 'admin';
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (eksekusi($conn, 'INSERT INTO pengguna (nama, username, password, peran) VALUES (?, ?, ?, ?)', 'ssss', [$nama, $username, $hash, $peran]) > 0) {
            masuk_sesi(['id_pengguna' => mysqli_insert_id($conn), 'nama' => $nama, 'peran' => $peran]);
            alihkan(beranda_peran($peran));
        }
        $pesan = 'Pendaftaran gagal, coba lagi.';
    }
    return ['pesan' => $pesan, 'peran_benar' => null];
}

// Pengguna yang sudah login tidak perlu membuka halaman login/daftar.
function alihkan_jika_login(): void
{
    if ($p = pengguna_login()) {
        alihkan(beranda_peran($p['peran']));
    }
}
