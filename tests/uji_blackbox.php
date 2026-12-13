<?php
declare(strict_types=1);

// Pengujian black box (EP, BVA, decision table, robustness, concurrency, security, performance)
// lewat HTTP ke salinan aplikasi di http://127.0.0.1:8099 (DB antarrasa_uji). Satu cookie jar per pengguna.
// Prasyarat: tests\siapkan_uji.php sudah dijalankan. Hasil: tests/hasil/hasil_blackbox.json
// Jalankan: C:\xampp\php\php.exe tests\uji_blackbox.php

require __DIR__ . '/lib_uji.php';

$siap = baca_json(folder_hasil() . '/siapkan.json');
if (!$siap || pid_server(PORT_UJI) === null || pid_server(PORT_UJI_KEDUA) === null) {
    fwrite(STDERR, "Lingkungan uji belum siap. Jalankan dulu: php tests\\siapkan_uji.php\n");
    exit(1);
}
$c = koneksi_mysql(DB_UJI);
$mulai_uji = date('Y-m-d H:i:s');
$kasus = [];
$ID = [];
foreach (array_keys(AKUN_UJI) as $u) {
    $ID[$u] = id_pengguna($c, $u);
}

// ---------------------------------------------------------------- bantuan pemeriksaan

function teks(mixed $v): string
{
    return match (true) {
        is_bool($v)  => $v ? 'ya' : 'tidak',
        is_null($v)  => 'NULL',
        is_array($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        default      => (string) $v,
    };
}

function hasil_baru(): array
{
    return ['actual' => [], 'lulus' => true];
}

// Bandingkan nilai nyata dengan harapan (===) dan catat ke actual.
function periksa(array &$h, string $label, mixed $nyata, mixed $harap): void
{
    $ok = $nyata === $harap;
    $h['actual'][] = "$label: " . teks($nyata) . ($ok ? '' : ' [diharapkan ' . teks($harap) . ']');
    $h['lulus'] = $h['lulus'] && $ok;
}

// Catat kondisi boolean dengan nilai nyata yang terbaca.
function periksa_jika(array &$h, string $label, bool $ok, mixed $nyata): void
{
    $h['actual'][] = "$label: " . teks($nyata) . ($ok ? '' : ' [TIDAK SESUAI]');
    $h['lulus'] = $h['lulus'] && $ok;
}

function db_nilai(string $sql): mixed
{
    return nilai_sql($GLOBALS['c'], $sql);
}

function db_baris(string $sql): ?array
{
    return baris_sql($GLOBALS['c'], $sql);
}

function jumlah(string $tabel, string $where = '1'): int
{
    return (int) db_nilai("SELECT COUNT(*) FROM $tabel WHERE $where");
}

function status_pesanan(int $id): ?string
{
    return db_nilai("SELECT status_pesanan FROM pesanan WHERE id_pesanan = $id");
}

function id_menu(string $nama): int
{
    return (int) db_nilai("SELECT MAX(id_menu) FROM menu WHERE nama_menu = '" . mysqli_real_escape_string($GLOBALS['c'], $nama) . "'");
}

function pesanan_terakhir(): int
{
    return (int) db_nilai('SELECT COALESCE(MAX(id_pesanan), 0) FROM pesanan');
}

function info(string $id, string $uc, string $teknik, string $skenario, string|array $input, string|array $expected, ?string $catatan = null): array
{
    $i = compact('id', 'uc', 'teknik', 'skenario', 'input', 'expected');
    if ($catatan) {
        $i['catatan'] = $catatan;
    }
    return $i;
}

// ---------------------------------------------------------------- bantuan alur aplikasi

function daftar_akun(string $jar, string $username, string $password, string $konfirmasi, string $peran = 'pelanggan', string $nama = 'Calon Uji'): array
{
    hapus_jar($jar);
    $token = csrf($jar, 'register.php', true);
    $r = http_minta($jar, 'POST', 'register.php', ['csrf' => $token, 'nama' => $nama, 'username' => $username, 'peran' => $peran, 'password' => $password, 'konfirmasi' => $konfirmasi]);
    $r['flash'] = $r['kode'] === 302 ? null : ambil_alert($r['badan']);
    return $r;
}

// Berkas PNG sah (1x1) dengan ukuran total tepat $ukuran byte (diberi padding setelah chunk IEND).
function berkas_png(int $ukuran, string $nama = 'menu.png'): CURLFile
{
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC');
    $path = folder_kerja() . DIRECTORY_SEPARATOR . "png_$ukuran.png";
    file_put_contents($path, $png . str_repeat("\0", max(0, $ukuran - strlen($png))));
    return new CURLFile($path, 'image/png', $nama);
}

function berkas_teks(): CURLFile
{
    $path = folder_kerja() . DIRECTORY_SEPARATOR . 'bukan_gambar.txt';
    file_put_contents($path, "ini berkas teks, bukan gambar\n");
    return new CURLFile($path, 'text/plain', 'bukan_gambar.txt');
}

function ajukan_menu(string $merchant, string $nama, string|int $harga, ?CURLFile $gambar = null, int $id = 0, string $deskripsi = 'Menu untuk pengujian'): array
{
    $data = ['aksi' => 'simpan', 'id_menu' => (string) $id, 'nama_menu' => $nama, 'deskripsi' => $deskripsi, 'harga' => (string) $harga];
    if ($gambar) {
        $data['gambar'] = $gambar;
    }
    return kirim($merchant, 'merchant.php', $data);
}

function aksi_menu(string $merchant, string $aksi, int $id): array
{
    return kirim($merchant, 'merchant.php', ['aksi' => $aksi, 'id_menu' => $id]);
}

function moderasi(string $aksi, int $id): array
{
    return kirim('admin_uji', 'admin.php', ['aksi' => $aksi, 'id_menu' => $id]);
}

function admin_aksi(string $aksi, array $data): array
{
    return kirim('admin_uji', 'admin.php', ['aksi' => $aksi] + $data);
}

function tambah_keranjang(string $pelanggan, int $id_menu, string|int $jumlah): array
{
    return kirim($pelanggan, 'index.php', ['id_menu' => $id_menu, 'jumlah' => (string) $jumlah]);
}

// Isi keranjang (id_menu => jumlah) yang terbaca dari halaman pesanan.php.
function isi_keranjang(string $pelanggan): array
{
    $badan = http_minta($pelanggan, 'GET', 'pesanan.php')['badan'];
    preg_match_all('/name="id_menu" value="(\d+)">\s*<input[^>]*name="jumlah" value="(\d+)"/', $badan, $m, PREG_SET_ORDER);
    $isi = [];
    foreach ($m as $b) {
        $isi[(int) $b[1]] = (int) $b[2];
    }
    return $isi;
}

function kosongkan_keranjang(string $pelanggan): void
{
    foreach (array_keys(isi_keranjang($pelanggan)) as $id) {
        kirim($pelanggan, 'pesanan.php', ['aksi' => 'ubah', 'id_menu' => $id, 'jumlah' => '0']);
    }
}

function checkout(string $pelanggan, string $alamat): array
{
    return kirim($pelanggan, 'pesanan.php', ['aksi' => 'checkout', 'alamat' => $alamat]);
}

// Buat pesanan baru lewat katalog + keranjang + checkout; mengembalikan id pesanan.
function buat_pesanan(string $pelanggan, array $item, string $alamat = 'Jl. Pengujian No. 13'): int
{
    kosongkan_keranjang($pelanggan);
    foreach ($item as $id => $jml) {
        tambah_keranjang($pelanggan, $id, $jml);
    }
    $sebelum = pesanan_terakhir();
    checkout($pelanggan, $alamat);
    $id = pesanan_terakhir();
    if ($id === $sebelum) {
        throw new RuntimeException("Gagal membuat pesanan untuk $pelanggan");
    }
    return $id;
}

function aksi_pesanan(string $pengguna, string $aksi, int $id, array $tambahan = [], int $port = PORT_UJI): array
{
    return kirim($pengguna, 'riwayat.php', ['aksi' => $aksi, 'id_pesanan' => $id] + $tambahan, null, $port);
}

// Pesanan baru yang sudah diterima merchant_uji dan siap diambil driver (status menunggu_driver).
function pesanan_siap_driver(array $item): int
{
    $id = buat_pesanan('pelanggan_uji', $item);
    aksi_pesanan('merchant_uji', 'terima_pesanan', $id);
    aksi_pesanan('merchant_uji', 'siap_diambil', $id);
    if (status_pesanan($id) !== 'menunggu_driver') {
        throw new RuntimeException("Pesanan #$id tidak sampai menunggu_driver");
    }
    return $id;
}

function nama_di_katalog(string $pengguna = 'tamu'): array
{
    preg_match_all('#<h2 class="h6 mb-0">(.*?)</h2>#s', http_minta($pengguna, 'GET', 'index.php')['badan'], $m);
    return array_map(fn($n) => html_entity_decode($n, ENT_QUOTES, 'UTF-8'), $m[1]);
}

function id_di_riwayat(string $pengguna): array
{
    preg_match_all('#<span>\#(\d+) &middot;#', http_minta($pengguna, 'GET', 'riwayat.php')['badan'], $m);
    $id = array_map('intval', $m[1]);
    sort($id);
    return $id;
}

function badge_merchant(string $merchant): ?int
{
    $badan = http_minta($merchant, 'GET', 'riwayat.php')['badan'];
    return preg_match('#title="Pesanan menunggu konfirmasi">(\d+)<span#', $badan, $m) ? (int) $m[1] : null;
}

function lapor(string $pelapor, int $terlapor, string $alasan, int|string $id_pesanan = ''): array
{
    return kirim($pelapor, 'laporan.php', ['id_terlapor' => $terlapor, 'id_pesanan' => (string) $id_pesanan, 'alasan' => $alasan]);
}

function laporan_terakhir(): int
{
    return (int) db_nilai('SELECT COALESCE(MAX(id_laporan), 0) FROM laporan');
}

// ================================================================ UC-01 Registrasi

jalankan_kasus($kasus, info('BB-10', 'UC-01', 'Decision table', 'Akun pertama pada DB kosong otomatis menjadi admin (dari siapkan_uji.php)',
    'DB antarrasa_uji kosong; daftar admin_uji dengan peran=pelanggan lewat register.php', 'Redirect ke admin.php; peran di DB = admin; akun berikutnya sesuai peran yang dipilih'),
    function () use ($siap) {
        $h = hasil_baru();
        $a = $siap['akun'];
        periksa($h, 'admin_uji redirect', $a['admin_uji']['lokasi'], 'admin.php');
        periksa($h, 'admin_uji peran DB', $a['admin_uji']['peran_db'], 'admin');
        periksa($h, 'pelanggan_uji (akun ke-2) peran DB', $a['pelanggan_uji']['peran_db'], 'pelanggan');
        periksa($h, 'merchant_uji peran DB', $a['merchant_uji']['peran_db'], 'merchant');
        periksa($h, 'driver_uji peran DB', $a['driver_uji']['peran_db'], 'driver');
        periksa($h, 'jumlah admin di DB', jumlah('pengguna', "peran = 'admin'"), 1);
        return $h;
    });

jalankan_kasus($kasus, info('BB-01', 'UC-01', 'EP valid', 'Daftar pelanggan dengan data sah',
    'username=pelanggan_tiga, peran=pelanggan, password=abc123 (6 karakter), konfirmasi=abc123', 'Redirect ke index.php; akun tersimpan dengan peran pelanggan'),
    function () {
        $h = hasil_baru();
        $r = daftar_akun('calon', 'pelanggan_tiga', 'abc123', 'abc123', 'pelanggan', 'Pelanggan Tiga');
        periksa($h, 'HTTP', $r['kode'], 302);
        periksa($h, 'Location', $r['lokasi'], 'index.php');
        periksa($h, 'peran di DB', db_nilai("SELECT peran FROM pengguna WHERE username = 'pelanggan_tiga'"), 'pelanggan');
        return $h;
    });

$galat_username = 'Nama dan peran wajib diisi; username 4-50 karakter (huruf, angka, garis bawah).';
$catatan_username = 'Teks galat di kode memakai tanda hubung biasa "4-50" dan menggabungkan galat nama/peran/username dalam satu pesan.';
$cek_ditolak = function (string $username, string $password, string $konfirmasi, string $harap, string $peran = 'pelanggan') {
    $h = hasil_baru();
    $sebelum = jumlah('pengguna');
    $r = daftar_akun('calon', $username, $password, $konfirmasi, $peran);
    periksa($h, 'HTTP', $r['kode'], 200);
    periksa($h, 'pesan', $r['flash']['pesan'] ?? null, $harap);
    periksa($h, 'jumlah pengguna bertambah', jumlah('pengguna') - $sebelum, 0);
    return $h;
};

jalankan_kasus($kasus, info('BB-02', 'UC-01', 'BVA (min-1)', 'Username 3 karakter', 'username=abc', $galat_username . ' Tidak ada akun baru.', $catatan_username),
    fn() => $cek_ditolak('abc', 'abc123', 'abc123', $galat_username));

jalankan_kasus($kasus, info('BB-03', 'UC-01', 'BVA (min, maks)', 'Username tepat 4 karakter dan tepat 50 karakter', 'username=abcd; username=' . str_repeat('u', 50), 'Keduanya berhasil (redirect index.php, tersimpan)'),
    function () {
        $h = hasil_baru();
        foreach (['abcd', str_repeat('u', 50)] as $u) {
            $r = daftar_akun('calon', $u, 'abc123', 'abc123');
            periksa($h, strlen($u) . ' karakter -> Location', $r['lokasi'], 'index.php');
            periksa($h, strlen($u) . ' karakter tersimpan', jumlah('pengguna', "username = '$u'"), 1);
        }
        return $h;
    });

jalankan_kasus($kasus, info('BB-04', 'UC-01', 'BVA (maks+1)', 'Username 51 karakter', 'username=' . str_repeat('v', 51), $galat_username, $catatan_username),
    fn() => $cek_ditolak(str_repeat('v', 51), 'abc123', 'abc123', $galat_username));

jalankan_kasus($kasus, info('BB-05', 'UC-01', 'EP invalid', 'Username berisi simbol', 'username=user!', $galat_username, $catatan_username),
    fn() => $cek_ditolak('user!', 'abc123', 'abc123', $galat_username));

$galat_sandi = 'Kata sandi minimal 6 karakter dan harus sama dengan konfirmasi.';
jalankan_kasus($kasus, info('BB-06', 'UC-01', 'BVA (min-1)', 'Kata sandi 5 karakter', 'username=sandi_pendek, password=abc12, konfirmasi=abc12', $galat_sandi),
    fn() => $cek_ditolak('sandi_pendek', 'abc12', 'abc12', $galat_sandi));

jalankan_kasus($kasus, info('BB-07', 'UC-01', 'EP invalid', 'Konfirmasi kata sandi berbeda', 'username=sandi_beda, password=abc123, konfirmasi=abc124', $galat_sandi),
    fn() => $cek_ditolak('sandi_beda', 'abc123', 'abc124', $galat_sandi));

jalankan_kasus($kasus, info('BB-08', 'UC-01', 'EP invalid', 'Username sudah dipakai', 'username=pelanggan_uji', 'Username sudah dipakai.'),
    fn() => $cek_ditolak('pelanggan_uji', 'abc123', 'abc123', 'Username sudah dipakai.'));

jalankan_kasus($kasus, info('BB-09', 'UC-01', 'EP invalid', 'POST peran=admin (manipulasi form)', 'username=calon_admin, peran=admin', $galat_username . ' Tidak ada admin baru.', $catatan_username),
    function () use ($cek_ditolak, $galat_username) {
        $h = $cek_ditolak('calon_admin', 'abc123', 'abc123', $galat_username, 'admin');
        periksa($h, 'jumlah admin', jumlah('pengguna', "peran = 'admin'"), 1);
        return $h;
    });

// ================================================================ UC-02 Login

jalankan_kasus($kasus, info('BB-11', 'UC-02', 'EP valid', 'Login benar di halaman peran yang sesuai (keempat peran)',
    'pelanggan_uji@login_pelanggan, merchant_uji@login_merchant, driver_uji@login_driver, admin_uji@login_admin (sandi rahasia1)', 'Redirect ke index.php / merchant.php / riwayat.php / admin.php'),
    function () {
        $h = hasil_baru();
        foreach (['pelanggan_uji' => ['pelanggan', 'index.php'], 'merchant_uji' => ['merchant', 'merchant.php'], 'driver_uji' => ['driver', 'riwayat.php'], 'admin_uji' => ['admin', 'admin.php']] as $u => [$peran, $beranda]) {
            $r = login($u, $peran);
            periksa($h, "$u Location", $r['lokasi'], $beranda);
            periksa($h, "$u membuka $beranda", http_minta($u, 'GET', $beranda)['kode'], 200);
        }
        // Akun pendukung untuk test berikutnya (tidak dinilai di BB-11).
        login('pelanggan_dua', 'pelanggan');
        login('merchant_dua', 'merchant');
        login('driver_dua', 'driver');
        return $h;
    });

jalankan_kasus($kasus, info('BB-12', 'UC-02', 'EP invalid', 'Kata sandi salah / username tidak terdaftar',
    'pelanggan_uji + sandi salahsandi; username tidak_ada + rahasia1', 'Username atau kata sandi salah.; tidak ada sesi'),
    function () {
        $h = hasil_baru();
        foreach (['sandi salah' => ['pelanggan_uji', 'salahsandi'], 'username tidak terdaftar' => ['tidak_ada', SANDI_UJI]] as $label => [$u, $s]) {
            $r = login('tamu_login', 'pelanggan', $s, $u);
            periksa($h, "$label HTTP", $r['kode'], 200);
            periksa($h, "$label pesan", $r['flash']['pesan'] ?? null, 'Username atau kata sandi salah.');
            periksa($h, "$label sesi (riwayat.php)", http_minta('tamu_login', 'GET', 'riwayat.php')['lokasi'], 'login.php');
        }
        return $h;
    });

jalankan_kasus($kasus, info('BB-13', 'UC-02', 'Decision table', 'merchant_uji login lewat login_driver.php', 'username=merchant_uji di login_driver.php',
    'Akun ini terdaftar sebagai Merchant. Silakan masuk melalui halaman login Merchant.; tidak ada sesi'),
    function () {
        $h = hasil_baru();
        $r = login('tamu_peran', 'driver', SANDI_UJI, 'merchant_uji');
        periksa($h, 'HTTP', $r['kode'], 200);
        periksa($h, 'pesan', $r['flash']['pesan'] ?? null, 'Akun ini terdaftar sebagai Merchant. Silakan masuk melalui halaman login Merchant.');
        periksa_jika($h, 'tautan ke login_merchant.php', str_contains($r['badan'], 'href="login_merchant.php"'), str_contains($r['badan'], 'href="login_merchant.php"'));
        periksa($h, 'sesi (merchant.php)', http_minta('tamu_peran', 'GET', 'merchant.php')['lokasi'], 'login_merchant.php');
        return $h;
    });

// ================================================================ UC-03 Kelola menu (merchant)

$pesan_ajuan = 'Pengajuan menu dikirim dan menunggu persetujuan admin.';
$galat_menu = 'Nama wajib diisi, harga harus lebih dari 0, dan gambar harus JPG/PNG/WEBP maksimal 2 MB.';

jalankan_kasus($kasus, info('BB-14', 'UC-03', 'EP valid', 'Tambah menu dengan gambar PNG < 2 MB', 'nama=Nasi Goreng Uji, harga=15000, gambar PNG 70 byte',
    $pesan_ajuan . ' Status menunggu_tambah.'),
    function () use ($pesan_ajuan, $siap) {
        $h = hasil_baru();
        $r = ajukan_menu('merchant_uji', 'Nasi Goreng Uji', 15000, berkas_png(70));
        periksa($h, 'pesan', pesan_flash($r), $pesan_ajuan);
        $m = db_baris("SELECT * FROM menu WHERE nama_menu = 'Nasi Goreng Uji'");
        periksa($h, 'status_moderasi', $m['status_moderasi'] ?? null, 'menunggu_tambah');
        periksa($h, 'harga', $m['harga'] ?? null, '15000.00');
        periksa_jika($h, 'berkas gambar tersimpan', $m && $m['gambar'] && is_file($siap['salinan'] . '/' . $m['gambar']), $m['gambar'] ?? null);
        return $h;
    });

jalankan_kasus($kasus, info('BB-15', 'UC-03', 'BVA', 'Harga 0 dan harga 1', 'harga=0 (nama Menu Harga Nol); harga=1 (nama Menu Harga Satu)', 'harga 0 -> ' . $galat_menu . ' ; harga 1 -> ' . $pesan_ajuan),
    function () use ($pesan_ajuan, $galat_menu) {
        $h = hasil_baru();
        periksa($h, 'harga 0 pesan', pesan_flash(ajukan_menu('merchant_uji', 'Menu Harga Nol', 0)), $galat_menu);
        periksa($h, 'harga 0 tersimpan', jumlah('menu', "nama_menu = 'Menu Harga Nol'"), 0);
        periksa($h, 'harga 1 pesan', pesan_flash(ajukan_menu('merchant_uji', 'Menu Harga Satu', 1)), $pesan_ajuan);
        periksa($h, 'harga 1 tersimpan', db_nilai("SELECT harga FROM menu WHERE nama_menu = 'Menu Harga Satu'"), '1.00');
        return $h;
    });

jalankan_kasus($kasus, info('BB-16', 'UC-03', 'EP invalid + BVA', 'Nama kosong; berkas .txt; gambar 2 MB + 1 byte (ditambah batas sah tepat 2 MB)',
    'nama=""; gambar=bukan_gambar.txt; gambar PNG 2.097.153 byte; gambar PNG 2.097.152 byte', 'Tiga input pertama galat dan tidak ada menu baru; tepat 2 MB berhasil'),
    function () use ($galat_menu, $pesan_ajuan) {
        $h = hasil_baru();
        $sebelum = jumlah('menu');
        periksa($h, 'nama kosong', pesan_flash(ajukan_menu('merchant_uji', '', 12000)), $galat_menu);
        periksa($h, 'berkas .txt', pesan_flash(ajukan_menu('merchant_uji', 'Menu Txt', 12000, berkas_teks())), $galat_menu);
        periksa($h, 'PNG 2 MB + 1 byte', pesan_flash(ajukan_menu('merchant_uji', 'Menu Besar', 12000, berkas_png(2 * 1024 * 1024 + 1))), $galat_menu);
        periksa($h, 'menu baru', jumlah('menu') - $sebelum, 0);
        periksa($h, 'PNG tepat 2 MB', pesan_flash(ajukan_menu('merchant_uji', 'Menu Dua MB', 12000, berkas_png(2 * 1024 * 1024))), $pesan_ajuan);
        return $h;
    });

// Persiapan menu tayang (setujui tambah lewat panel admin) untuk test berikutnya.
foreach ([['merchant_uji', 'Ayam Bakar', 19000], ['merchant_uji', 'Es Teh', 3000], ['merchant_uji', 'Menu Ubah', 20000],
    ['merchant_uji', 'Menu Hapus', 10000], ['merchant_uji', 'Menu Stok', 8000], ['merchant_dua', 'Soto Dua', 12000]] as [$m, $nama, $harga]) {
    ajukan_menu($m, $nama, $harga, berkas_png(70));
    moderasi('setujui', id_menu($nama));
}
$MENU = ['ayam' => id_menu('Ayam Bakar'), 'teh' => id_menu('Es Teh'), 'soto' => id_menu('Soto Dua')];
echo "  (persiapan: 6 menu diajukan dan disetujui admin)\n";

jalankan_kasus($kasus, info('BB-17', 'UC-03', 'EP valid', 'Ubah menu yang sudah tayang', 'Menu Ubah (Rp 20.000, disetujui) -> nama=Menu Ubah Baru, harga=25000',
    $pesan_ajuan . ' Status menunggu_ubah; katalog tetap menampilkan versi lama sampai disetujui'),
    function () use ($pesan_ajuan) {
        $h = hasil_baru();
        $id = id_menu('Menu Ubah');
        periksa($h, 'pesan', pesan_flash(ajukan_menu('merchant_uji', 'Menu Ubah Baru', 25000, null, $id)), $pesan_ajuan);
        $m = db_baris("SELECT * FROM menu WHERE id_menu = $id");
        periksa($h, 'status_moderasi', $m['status_moderasi'], 'menunggu_ubah');
        periksa($h, 'data aktif (nama, harga)', [$m['nama_menu'], $m['harga']], ['Menu Ubah', '20000.00']);
        periksa($h, 'usulan nama', json_decode((string) $m['data_usulan_json'], true)['nama_menu'] ?? null, 'Menu Ubah Baru');
        $katalog = nama_di_katalog();
        periksa($h, 'katalog memuat "Menu Ubah"', in_array('Menu Ubah', $katalog, true), true);
        periksa($h, 'katalog memuat "Menu Ubah Baru"', in_array('Menu Ubah Baru', $katalog, true), false);
        return $h;
    });

jalankan_kasus($kasus, info('BB-18', 'UC-03', 'EP valid', 'Ubah stok menjadi habis', 'Menu Stok (tersedia, disetujui) -> klik tombol stok', 'Status stok diperbarui.; status_stok habis; menu hilang dari katalog'),
    function () {
        $h = hasil_baru();
        $id = id_menu('Menu Stok');
        periksa($h, 'pesan', pesan_flash(aksi_menu('merchant_uji', 'stok', $id)), 'Status stok diperbarui.');
        periksa($h, 'status_stok', db_nilai("SELECT status_stok FROM menu WHERE id_menu = $id"), 'habis');
        periksa($h, 'katalog memuat "Menu Stok"', in_array('Menu Stok', nama_di_katalog(), true), false);
        return $h;
    });

// ================================================================ UC-04 Moderasi menu (admin)

jalankan_kasus($kasus, info('BB-19', 'UC-04', 'Decision table', 'Admin: setujui tambah, tolak tambah, setujui ubah, setujui hapus',
    'Nasi Goreng Uji (menunggu_tambah) setujui; Menu Harga Satu (menunggu_tambah) tolak; Menu Ubah (menunggu_ubah) setujui; Menu Hapus (diajukan hapus) setujui',
    'disetujui / ditolak / data usulan diterapkan / menu terhapus'),
    function () {
        $h = hasil_baru();
        $id = id_menu('Nasi Goreng Uji');
        periksa($h, 'setujui tambah pesan', pesan_flash(moderasi('setujui', $id)), 'Pengajuan menu disetujui.');
        periksa($h, 'setujui tambah status', db_nilai("SELECT status_moderasi FROM menu WHERE id_menu = $id"), 'disetujui');

        $id = id_menu('Menu Harga Satu');
        periksa($h, 'tolak tambah pesan', pesan_flash(moderasi('tolak', $id)), 'Pengajuan menu ditolak.');
        periksa($h, 'tolak tambah status', db_nilai("SELECT status_moderasi FROM menu WHERE id_menu = $id"), 'ditolak');

        $id = id_menu('Menu Ubah');
        periksa($h, 'setujui ubah pesan', pesan_flash(moderasi('setujui', $id)), 'Pengajuan menu disetujui.');
        $m = db_baris("SELECT * FROM menu WHERE id_menu = $id");
        periksa($h, 'setujui ubah data', [$m['nama_menu'], $m['harga'], $m['status_moderasi'], $m['data_usulan_json']], ['Menu Ubah Baru', '25000.00', 'disetujui', null]);
        periksa($h, 'katalog memuat "Menu Ubah Baru"', in_array('Menu Ubah Baru', nama_di_katalog(), true), true);

        $id = id_menu('Menu Hapus');
        periksa($h, 'merchant ajukan hapus', pesan_flash(aksi_menu('merchant_uji', 'hapus', $id)), 'Pengajuan hapus menu dikirim ke admin.');
        periksa($h, 'status sebelum disetujui', db_nilai("SELECT status_moderasi FROM menu WHERE id_menu = $id"), 'menunggu_hapus');
        periksa($h, 'setujui hapus pesan', pesan_flash(moderasi('setujui', $id)), 'Pengajuan menu disetujui.');
        periksa($h, 'baris menu tersisa', jumlah('menu', "id_menu = $id"), 0);
        return $h;
    });

// ================================================================ UC-06 Keranjang

jalankan_kasus($kasus, info('BB-21', 'UC-06', 'BVA', 'Tambah ke keranjang dengan jumlah 0, 1, 50, 51', 'Ayam Bakar, jumlah=0 / 1 / 50 / 51 (keranjang dikosongkan tiap kali)', 'Tersimpan 1, 1, 50, 50'),
    function () use ($MENU) {
        $h = hasil_baru();
        foreach ([0 => 1, 1 => 1, 50 => 50, 51 => 50] as $input => $harap) {
            kosongkan_keranjang('pelanggan_uji');
            tambah_keranjang('pelanggan_uji', $MENU['ayam'], $input);
            periksa($h, "jumlah=$input tersimpan", isi_keranjang('pelanggan_uji')[$MENU['ayam']] ?? 0, $harap);
        }
        kosongkan_keranjang('pelanggan_uji');
        return $h;
    });

jalankan_kasus($kasus, info('BB-22', 'UC-06', 'EP invalid', 'Tambah menu dari merchant kedua', 'keranjang: Ayam Bakar (merchant_uji); tambah Soto Dua (merchant_dua)', 'Keranjang hanya boleh berisi menu dari satu merchant.'),
    function () use ($MENU) {
        $h = hasil_baru();
        kosongkan_keranjang('pelanggan_uji');
        tambah_keranjang('pelanggan_uji', $MENU['ayam'], 1);
        $r = tambah_keranjang('pelanggan_uji', $MENU['soto'], 1);
        periksa($h, 'pesan', pesan_flash($r), 'Keranjang hanya boleh berisi menu dari satu merchant.');
        periksa($h, 'tipe alert', $r['flash']['tipe'] ?? null, 'warning');
        periksa($h, 'isi keranjang', isi_keranjang('pelanggan_uji'), [$MENU['ayam'] => 1]);
        kosongkan_keranjang('pelanggan_uji');
        return $h;
    });

// ================================================================ UC-07/08 Checkout & total harga

$O = [];
jalankan_kasus($kasus, info('BB-23', 'UC-07/08', 'EP valid', 'Checkout 2 menu', 'Ayam Bakar x2 (19000) + Es Teh x1 (3000), alamat=Jl. Uji No. 1',
    'Pesanan menunggu_merchant; total_harga 41000; 2 baris detail; redirect riwayat.php'),
    function () use ($MENU, &$O, $ID) {
        $h = hasil_baru();
        kosongkan_keranjang('pelanggan_uji');
        tambah_keranjang('pelanggan_uji', $MENU['ayam'], 2);
        tambah_keranjang('pelanggan_uji', $MENU['teh'], 1);
        $r = checkout('pelanggan_uji', 'Jl. Uji No. 1');
        periksa($h, 'Location', $r['lokasi'], 'riwayat.php');
        periksa($h, 'pesan', pesan_flash($r), 'Pesanan dibuat dan menunggu konfirmasi merchant. Anda masih bisa membatalkannya selama merchant belum menerima.');
        $O[1] = pesanan_terakhir();
        $p = db_baris("SELECT * FROM pesanan WHERE id_pesanan = {$O[1]}");
        periksa($h, 'status', $p['status_pesanan'], 'menunggu_merchant');
        periksa($h, 'total_harga', $p['total_harga'], '41000.00');
        periksa($h, 'pelanggan/merchant', [(int) $p['id_pelanggan'], (int) $p['id_merchant']], [$ID['pelanggan_uji'], $ID['merchant_uji']]);
        periksa($h, 'baris detail', jumlah('detail_pesanan', "id_pesanan = {$O[1]}"), 2);
        periksa($h, 'subtotal', array_column(semua_sql($GLOBALS['c'], "SELECT subtotal FROM detail_pesanan WHERE id_pesanan = {$O[1]} ORDER BY subtotal"), 'subtotal'), ['3000.00', '38000.00']);
        periksa($h, 'keranjang sesudah checkout', isi_keranjang('pelanggan_uji'), []);
        return $h;
    });

jalankan_kasus($kasus, info('BB-24', 'UC-07', 'EP invalid', 'Alamat kosong / hanya spasi', 'keranjang Es Teh x1; alamat="" ; alamat="   "', 'Alamat wajib diisi.; tidak ada pesanan baru'),
    function () use ($MENU) {
        $h = hasil_baru();
        kosongkan_keranjang('pelanggan_uji');
        tambah_keranjang('pelanggan_uji', $MENU['teh'], 1);
        $sebelum = jumlah('pesanan');
        periksa($h, 'alamat kosong', pesan_flash(checkout('pelanggan_uji', '')), 'Alamat wajib diisi.');
        periksa($h, 'alamat spasi', pesan_flash(checkout('pelanggan_uji', '   ')), 'Alamat wajib diisi.');
        periksa($h, 'pesanan baru', jumlah('pesanan') - $sebelum, 0);
        return $h;
    });

jalankan_kasus($kasus, info('BB-25', 'UC-07', 'Decision table', 'Menu dibuat habis sesudah masuk keranjang, lalu checkout', 'keranjang Es Teh x1; merchant ubah stok Es Teh -> habis; checkout alamat sah',
    'Checkout gagal: ada menu yang habis.; tidak ada pesanan/detail baru (rollback)'),
    function () use ($MENU) {
        $h = hasil_baru();
        periksa($h, 'isi keranjang', isi_keranjang('pelanggan_uji'), [$MENU['teh'] => 1]);
        aksi_menu('merchant_uji', 'stok', $MENU['teh']);
        periksa($h, 'stok Es Teh', db_nilai("SELECT status_stok FROM menu WHERE id_menu = {$MENU['teh']}"), 'habis');
        [$p, $d] = [jumlah('pesanan'), jumlah('detail_pesanan')];
        periksa($h, 'pesan', pesan_flash(checkout('pelanggan_uji', 'Jl. Uji No. 2')), 'Checkout gagal: ada menu yang habis.');
        periksa($h, 'pesanan/detail baru', [jumlah('pesanan') - $p, jumlah('detail_pesanan') - $d], [0, 0]);
        aksi_menu('merchant_uji', 'stok', $MENU['teh']); // kembalikan stok
        kosongkan_keranjang('pelanggan_uji');
        return $h;
    });

// ================================================================ UC-17 Proses pesanan masuk (merchant)

jalankan_kasus($kasus, info('BB-26', 'UC-17', 'EP valid', 'Merchant: Terima lalu Siap Diambil', 'merchant_uji: terima_pesanan lalu siap_diambil pada pesanan BB-23',
    'diproses -> menunggu_driver; badge navbar berkurang 1'),
    function () use (&$O) {
        $h = hasil_baru();
        $id = $O[1];
        $badge = badge_merchant('merchant_uji');
        periksa($h, 'terima pesan', pesan_flash(aksi_pesanan('merchant_uji', 'terima_pesanan', $id)), "Pesanan #$id diterima dan sedang diproses.");
        periksa($h, 'status', status_pesanan($id), 'diproses');
        periksa($h, "badge ($badge sebelum)", badge_merchant('merchant_uji'), $badge - 1);
        periksa($h, 'siap pesan', pesan_flash(aksi_pesanan('merchant_uji', 'siap_diambil', $id)), "Pesanan #$id siap diambil driver.");
        periksa($h, 'status', status_pesanan($id), 'menunggu_driver');
        return $h;
    });

jalankan_kasus($kasus, info('BB-27', 'UC-17', 'BVA', 'Tolak dengan alasan kosong, 256 karakter, 255 karakter', 'alasan=""; alasan="a"x256; alasan="a"x255',
    'Alasan wajib diisi. / Alasan maksimal 255 karakter. / berhasil ditolak_merchant (alasan 255 tersimpan)'),
    function () use ($MENU, &$O) {
        $h = hasil_baru();
        $id = $O[2] = buat_pesanan('pelanggan_uji', [$MENU['teh'] => 1]);
        periksa($h, 'alasan kosong', pesan_flash(aksi_pesanan('merchant_uji', 'tolak_pesanan', $id, ['alasan' => ''])), 'Alasan wajib diisi.');
        periksa($h, 'alasan 256', pesan_flash(aksi_pesanan('merchant_uji', 'tolak_pesanan', $id, ['alasan' => str_repeat('a', 256)])), 'Alasan maksimal 255 karakter.');
        periksa($h, 'status setelah 2 galat', status_pesanan($id), 'menunggu_merchant');
        periksa($h, 'alasan 255', pesan_flash(aksi_pesanan('merchant_uji', 'tolak_pesanan', $id, ['alasan' => str_repeat('a', 255)])), "Pesanan #$id ditolak.");
        periksa($h, 'status', status_pesanan($id), 'ditolak_merchant');
        periksa($h, 'panjang alasan_batal', (int) db_nilai("SELECT CHAR_LENGTH(alasan_batal) FROM pesanan WHERE id_pesanan = $id"), 255);
        return $h;
    });

jalankan_kasus($kasus, info('BB-28', 'UC-17', 'EP invalid', 'merchant_dua memproses pesanan milik merchant_uji', 'merchant_dua: terima_pesanan pada pesanan baru merchant_uji',
    'Pesanan sudah diambil atau statusnya berubah.; status tetap menunggu_merchant'),
    function () use ($MENU, &$O) {
        $h = hasil_baru();
        $id = $O[3] = buat_pesanan('pelanggan_uji', [$MENU['teh'] => 1]);
        periksa($h, 'terima oleh merchant_dua', pesan_flash(aksi_pesanan('merchant_dua', 'terima_pesanan', $id)), 'Pesanan sudah diambil atau statusnya berubah.');
        periksa($h, 'tolak oleh merchant_dua', pesan_flash(aksi_pesanan('merchant_dua', 'tolak_pesanan', $id, ['alasan' => 'bukan milik saya'])), 'Pesanan sudah diambil atau statusnya berubah.');
        periksa($h, 'status', status_pesanan($id), 'menunggu_merchant');
        return $h;
    });

jalankan_kasus($kasus, info('BB-29', 'UC-17', 'Robustness', 'Klik Terima dua kali', 'merchant_uji: terima_pesanan 2x pada pesanan BB-28', 'Klik pertama berhasil; klik kedua gagal; status tetap diproses'),
    function () use (&$O) {
        $h = hasil_baru();
        $id = $O[3];
        periksa($h, 'klik 1', pesan_flash(aksi_pesanan('merchant_uji', 'terima_pesanan', $id)), "Pesanan #$id diterima dan sedang diproses.");
        periksa($h, 'klik 2', pesan_flash(aksi_pesanan('merchant_uji', 'terima_pesanan', $id)), 'Pesanan sudah diambil atau statusnya berubah.');
        periksa($h, 'status', status_pesanan($id), 'diproses');
        return $h;
    });

// ================================================================ UC-18 Batalkan pesanan (pelanggan)

jalankan_kasus($kasus, info('BB-30', 'UC-18', 'EP valid', 'Batal dengan alasan saat menunggu_merchant', 'pesanan baru; aksi=batal, alasan=Salah pilih menu',
    'Pesanan #id dibatalkan.; status dibatalkan + alasan_batal'),
    function () use ($MENU, &$O) {
        $h = hasil_baru();
        $id = $O[4] = buat_pesanan('pelanggan_uji', [$MENU['teh'] => 1]);
        periksa($h, 'pesan', pesan_flash(aksi_pesanan('pelanggan_uji', 'batal', $id, ['alasan' => 'Salah pilih menu'])), "Pesanan #$id dibatalkan.");
        periksa($h, 'status & alasan', array_values(db_baris("SELECT status_pesanan, alasan_batal FROM pesanan WHERE id_pesanan = $id")), ['dibatalkan', 'Salah pilih menu']);
        return $h;
    });

jalankan_kasus($kasus, info('BB-31', 'UC-18', 'Decision table', 'Batal sesudah merchant menerima / batal tanpa alasan', 'batal pesanan BB-28 (diproses); batal pesanan baru dengan alasan=""',
    'Pesanan sudah diambil atau statusnya berubah. / Alasan wajib diisi.'),
    function () use ($MENU, &$O) {
        $h = hasil_baru();
        periksa($h, 'sesudah diterima', pesan_flash(aksi_pesanan('pelanggan_uji', 'batal', $O[3], ['alasan' => 'berubah pikiran'])), 'Pesanan sudah diambil atau statusnya berubah.');
        periksa($h, 'status pesanan diterima', status_pesanan($O[3]), 'diproses');
        $id = $O[5] = buat_pesanan('pelanggan_uji', [$MENU['teh'] => 1]);
        periksa($h, 'tanpa alasan', pesan_flash(aksi_pesanan('pelanggan_uji', 'batal', $id, ['alasan' => ''])), 'Alasan wajib diisi.');
        periksa($h, 'status pesanan baru', status_pesanan($id), 'menunggu_merchant');
        return $h;
    });

// ================================================================ UC-09 Riwayat

jalankan_kasus($kasus, info('BB-32', 'UC-09', 'EP', 'Riwayat pelanggan, merchant, admin', 'pelanggan_dua memesan Soto Dua (merchant_dua); buka riwayat.php sebagai pelanggan_uji, merchant_uji, admin_uji',
    'Pelanggan & merchant hanya melihat pesanannya sendiri; admin melihat semua'),
    function () use ($MENU, &$O, $ID) {
        $h = hasil_baru();
        $O[6] = buat_pesanan('pelanggan_dua', [$MENU['soto'] => 1]);
        $db = fn(string $w) => array_map('intval', array_column(semua_sql($GLOBALS['c'], "SELECT id_pesanan FROM pesanan WHERE $w ORDER BY id_pesanan"), 'id_pesanan'));
        $pel = id_di_riwayat('pelanggan_uji');
        $mer = id_di_riwayat('merchant_uji');
        $adm = id_di_riwayat('admin_uji');
        periksa($h, 'pelanggan_uji', $pel, $db("id_pelanggan = {$ID['pelanggan_uji']}"));
        periksa($h, 'merchant_uji', $mer, $db("id_merchant = {$ID['merchant_uji']}"));
        periksa($h, 'admin_uji (semua)', $adm, $db('1'));
        periksa($h, "pesanan #{$O[6]} milik pelanggan_dua terlihat oleh pelanggan_uji/merchant_uji", in_array($O[6], $pel, true) || in_array($O[6], $mer, true), false);
        periksa($h, 'pelanggan_dua', id_di_riwayat('pelanggan_dua'), [$O[6]]);
        return $h;
    });

// ================================================================ UC-10 Pengantaran (driver)

jalankan_kasus($kasus, info('BB-33', 'UC-10', 'EP valid', 'Driver: Terima -> Antar (lat/lng sah) -> Lokasi -> Selesai', 'pesanan BB-23 (menunggu_driver); antar lat=-6.2 lng=106.8166667; lokasi lat=-6.21 lng=106.82',
    'menuju_merchant -> diantar -> diantar (lokasi baru) -> selesai; koordinat tersimpan'),
    function () use (&$O, $ID) {
        $h = hasil_baru();
        $id = $O[1];
        periksa($h, 'terima', pesan_flash(aksi_pesanan('driver_uji', 'terima', $id)), "Pesanan #$id: Driver Menuju Merchant.");
        periksa($h, 'status/driver', [status_pesanan($id), (int) db_nilai("SELECT id_driver FROM pesanan WHERE id_pesanan = $id")], ['menuju_merchant', $ID['driver_uji']]);
        periksa($h, 'antar', pesan_flash(aksi_pesanan('driver_uji', 'antar', $id, ['lat' => '-6.2', 'lng' => '106.8166667'])), "Pesanan #$id: Sedang Diantar.");
        $p = db_baris("SELECT status_pesanan, lat_driver, lng_driver, estimasi_menit FROM pesanan WHERE id_pesanan = $id");
        periksa($h, 'status, lat, lng', [$p['status_pesanan'], $p['lat_driver'], $p['lng_driver']], ['diantar', '-6.2000000', '106.8166667']);
        periksa_jika($h, 'estimasi 15-30', $p['estimasi_menit'] >= 15 && $p['estimasi_menit'] <= 30, $p['estimasi_menit']);
        periksa($h, 'lokasi', pesan_flash(aksi_pesanan('driver_uji', 'lokasi', $id, ['lat' => '-6.21', 'lng' => '106.82'])), "Pesanan #$id: Sedang Diantar.");
        periksa($h, 'lat, lng baru', array_values(db_baris("SELECT lat_driver, lng_driver FROM pesanan WHERE id_pesanan = $id")), ['-6.2100000', '106.8200000']);
        periksa($h, 'selesai', pesan_flash(aksi_pesanan('driver_uji', 'selesai', $id)), "Pesanan #$id: Selesai.");
        periksa($h, 'status akhir', status_pesanan($id), 'selesai');
        return $h;
    });

jalankan_kasus($kasus, info('BB-34', 'UC-10', 'BVA', 'Mulai Antar dengan lat kosong, lat 90 (sah), lat 90.0001 (tidak sah)', 'tiga pesanan menuju_merchant; lat="" lng=""; lat=90 lng=106.8; lat=90.0001 lng=106.8',
    'kosong/tidak sah -> koordinat simulasi (-6.2..-6.18, 106.81..106.83); 90 disimpan; estimasi 15-30'),
    function () use ($MENU, &$O) {
        $h = hasil_baru();
        $sim_lat = fn($v) => $v !== null && (float) $v >= -6.2 && (float) $v <= -6.18;
        $sim_lng = fn($v) => $v !== null && (float) $v >= 106.81 && (float) $v <= 106.83;
        foreach ([7, 8, 9] as $k) {
            $O[$k] = pesanan_siap_driver([$MENU['teh'] => 1]);
            aksi_pesanan('driver_uji', 'terima', $O[$k]);
        }
        $kasus_lat = [7 => ['', ''], 8 => ['90', '106.8'], 9 => ['90.0001', '106.8']];
        foreach ($kasus_lat as $k => [$lat, $lng]) {
            aksi_pesanan('driver_uji', 'antar', $O[$k], ['lat' => $lat, 'lng' => $lng]);
            $p = db_baris("SELECT status_pesanan, lat_driver, lng_driver, estimasi_menit FROM pesanan WHERE id_pesanan = {$O[$k]}");
            $label = 'lat="' . $lat . '"';
            periksa($h, "$label status", $p['status_pesanan'], 'diantar');
            if ($k === 7) {
                periksa_jika($h, "$label lat/lng simulasi", $sim_lat($p['lat_driver']) && $sim_lng($p['lng_driver']), [$p['lat_driver'], $p['lng_driver']]);
            } elseif ($k === 8) {
                periksa($h, "$label lat/lng", [$p['lat_driver'], $p['lng_driver']], ['90.0000000', '106.8000000']);
            } else {
                periksa_jika($h, "$label lat simulasi, lng tersimpan", $sim_lat($p['lat_driver']) && $p['lng_driver'] === '106.8000000', [$p['lat_driver'], $p['lng_driver']]);
            }
            periksa_jika($h, "$label estimasi 15-30", $p['estimasi_menit'] >= 15 && $p['estimasi_menit'] <= 30, $p['estimasi_menit']);
        }
        return $h;
    });

jalankan_kasus($kasus, info('BB-35', 'UC-10', 'Robustness', 'driver_dua menerima pesanan yang sudah diambil driver_uji', 'pesanan menunggu_driver; driver_uji terima; driver_dua terima & antar',
    'Gagal (Pesanan sudah diambil atau statusnya berubah.); id_driver tetap driver_uji'),
    function () use ($MENU, &$O, $ID) {
        $h = hasil_baru();
        $id = $O[10] = pesanan_siap_driver([$MENU['teh'] => 1]);
        periksa($h, 'driver_uji terima', pesan_flash(aksi_pesanan('driver_uji', 'terima', $id)), "Pesanan #$id: Driver Menuju Merchant.");
        periksa($h, 'driver_dua terima', pesan_flash(aksi_pesanan('driver_dua', 'terima', $id)), 'Pesanan sudah diambil atau statusnya berubah.');
        periksa($h, 'driver_dua antar', pesan_flash(aksi_pesanan('driver_dua', 'antar', $id, ['lat' => '-6.2', 'lng' => '106.8'])), 'Pesanan sudah diambil atau statusnya berubah.');
        periksa($h, 'id_driver/status', [(int) db_nilai("SELECT id_driver FROM pesanan WHERE id_pesanan = $id"), status_pesanan($id)], [$ID['driver_uji'], 'menuju_merchant']);
        return $h;
    });

jalankan_kasus($kasus, info('BB-36', 'UC-10', 'Concurrency', 'Dua request "terima" dari dua driver dikirim bersamaan (curl_multi), diulang 20 kali',
    '20 pesanan menunggu_driver; tiap ulangan: driver_uji -> :8099 dan driver_dua -> :8100 (dua proses php -S, docroot & DB sama) dikirim paralel',
    'Setiap ulangan tepat 1 berhasil dan 1 gagal; id_driver = pemenang',
    'Dua server dipakai karena php -S di Windows melayani request satu per satu; dengan dua proses, kedua UPDATE benar-benar berjalan bersamaan di MariaDB.'),
    function () use ($MENU, $ID) {
        $h = hasil_baru();
        $ringkas = ['tepat_1_berhasil' => 0, 'pemenang_driver_uji' => 0, 'pemenang_driver_dua' => 0, 'tumpang_tindih' => 0];
        $rincian = [];
        foreach (['driver_uji', 'driver_dua'] as $d) {
            csrf($d); // token diambil dari form sebelum request paralel
        }
        for ($i = 1; $i <= 20; $i++) {
            $id = pesanan_siap_driver([$MENU['teh'] => 1]);
            $mh = curl_multi_init();
            $ch = [];
            foreach (['driver_uji' => PORT_UJI, 'driver_dua' => PORT_UJI_KEDUA] as $d => $port) {
                $ch[$d] = siapkan_curl($d, 'POST', 'riwayat.php', ['csrf' => csrf($d), 'aksi' => 'terima', 'id_pesanan' => $id], $port);
                curl_multi_add_handle($mh, $ch[$d]);
            }
            do {
                $st = curl_multi_exec($mh, $aktif);
                if ($aktif) {
                    curl_multi_select($mh, 0.05);
                }
            } while ($aktif && $st === CURLM_OK);
            $berhasil = [];
            $waktu = [];
            foreach ($ch as $d => $handle) {
                $r = urai_respons($handle, curl_multi_getcontent($handle));
                $waktu[$d] = [curl_getinfo($handle, CURLINFO_PRETRANSFER_TIME_T), curl_getinfo($handle, CURLINFO_TOTAL_TIME_T)];
                curl_multi_remove_handle($mh, $handle);
                $ch[$d] = null;
                unset($handle);
                $r = lengkapi_respons($d, $r, $d === 'driver_uji' ? PORT_UJI : PORT_UJI_KEDUA);
                if (pesan_flash($r) === "Pesanan #$id: Driver Menuju Merchant.") {
                    $berhasil[] = $d;
                } elseif (pesan_flash($r) !== 'Pesanan sudah diambil atau statusnya berubah.') {
                    $berhasil[] = "?$d:" . pesan_flash($r);
                }
            }
            unset($mh);
            $pemilik = (int) db_nilai("SELECT id_driver FROM pesanan WHERE id_pesanan = $id");
            $ok = count($berhasil) === 1 && isset($ID[$berhasil[0]]) && $ID[$berhasil[0]] === $pemilik && status_pesanan($id) === 'menuju_merchant';
            $ringkas['tepat_1_berhasil'] += (int) $ok;
            if ($ok) {
                $ringkas['pemenang_' . $berhasil[0]]++;
            }
            // Tumpang tindih: kedua request sudah terkirim sebelum salah satunya selesai (waktu relatif dari start multi).
            $ringkas['tumpang_tindih'] += (int) (max($waktu['driver_uji'][0], $waktu['driver_dua'][0]) < min($waktu['driver_uji'][1], $waktu['driver_dua'][1]));
            $rincian[] = "#$id:" . implode('+', $berhasil);
        }
        periksa($h, 'ulangan dengan tepat 1 berhasil', $ringkas['tepat_1_berhasil'], 20);
        $h['actual'][] = "pemenang driver_uji/driver_dua: {$ringkas['pemenang_driver_uji']}/{$ringkas['pemenang_driver_dua']}; request tumpang tindih: {$ringkas['tumpang_tindih']}/20";
        $h['rincian'] = $rincian;
        return $h;
    });

// ================================================================ UC-11 Lacak pengantaran

jalankan_kasus($kasus, info('BB-37', 'UC-11', 'EP', 'Pelanggan membuka riwayat saat pesanan diantar', 'pelanggan_uji membuka riwayat.php; pesanan BB-34 (lat kosong) berstatus diantar',
    'Kartu pesanan memuat posisi driver (data-lat/data-lng) dan estimasi tiba'),
    function () use (&$O) {
        $h = hasil_baru();
        $id = $O[7];
        $p = db_baris("SELECT lat_driver, lng_driver, estimasi_menit FROM pesanan WHERE id_pesanan = $id");
        $badan = http_minta('pelanggan_uji', 'GET', 'riwayat.php')['badan'];
        $kartu = '';
        foreach (explode('<div class="card mb-3">', $badan) as $bagian) {
            if (str_contains($bagian, "<span>#$id &middot;")) {
                $kartu = $bagian;
            }
        }
        periksa_jika($h, 'kartu pesanan ditemukan', $kartu !== '', $kartu !== '');
        periksa_jika($h, 'estimasi', str_contains($kartu, "Estimasi tiba &plusmn; {$p['estimasi_menit']} menit"), "Estimasi tiba ± {$p['estimasi_menit']} menit");
        periksa_jika($h, 'posisi peta', str_contains($kartu, "data-lat=\"{$p['lat_driver']}\" data-lng=\"{$p['lng_driver']}\""), "data-lat={$p['lat_driver']} data-lng={$p['lng_driver']}");
        return $h;
    });

// ================================================================ UC-12 Ulasan

jalankan_kasus($kasus, info('BB-38', 'UC-12', 'BVA', 'Rating 0, 6, 1, 5 pada pesanan selesai', 'pesanan BB-23 (selesai): rating 0, 6, lalu 1; pesanan BB-34/lat kosong diselesaikan lalu rating 5',
    '0 dan 6 -> Ulasan tidak dapat disimpan.; 1 dan 5 -> tersimpan (Terima kasih atas ulasan Anda.)'),
    function () use (&$O) {
        $h = hasil_baru();
        $ulas = fn(int $id, string $rating) => pesan_flash(aksi_pesanan('pelanggan_uji', 'ulas', $id, ['rating' => $rating, 'ulasan' => "rating $rating"]));
        periksa($h, 'rating 0', $ulas($O[1], '0'), 'Ulasan tidak dapat disimpan.');
        periksa($h, 'rating 6', $ulas($O[1], '6'), 'Ulasan tidak dapat disimpan.');
        periksa($h, 'rating setelah 0/6', db_nilai("SELECT rating FROM pesanan WHERE id_pesanan = {$O[1]}"), null);
        periksa($h, 'rating 1', $ulas($O[1], '1'), 'Terima kasih atas ulasan Anda.');
        periksa($h, 'rating tersimpan', db_nilai("SELECT rating FROM pesanan WHERE id_pesanan = {$O[1]}"), '1');
        aksi_pesanan('driver_uji', 'selesai', $O[7]);
        periksa($h, 'rating 5 (pesanan lain)', $ulas($O[7], '5'), 'Terima kasih atas ulasan Anda.');
        periksa($h, 'rating tersimpan', db_nilai("SELECT rating FROM pesanan WHERE id_pesanan = {$O[7]}"), '5');
        return $h;
    });

jalankan_kasus($kasus, info('BB-39', 'UC-12', 'Decision table', 'Ulasan kedua kalinya; ulasan pada pesanan yang belum selesai', 'pesanan BB-23 (sudah diulas) rating 4; pesanan BB-34/lat 90 (diantar) rating 5',
    'Keduanya: Ulasan tidak dapat disimpan.; data tidak berubah'),
    function () use (&$O) {
        $h = hasil_baru();
        periksa($h, 'ulasan kedua', pesan_flash(aksi_pesanan('pelanggan_uji', 'ulas', $O[1], ['rating' => '4', 'ulasan' => 'ubah'])), 'Ulasan tidak dapat disimpan.');
        periksa($h, 'rating tetap', db_nilai("SELECT rating FROM pesanan WHERE id_pesanan = {$O[1]}"), '1');
        periksa($h, 'belum selesai', pesan_flash(aksi_pesanan('pelanggan_uji', 'ulas', $O[8], ['rating' => '5', 'ulasan' => 'terlalu cepat'])), 'Ulasan tidak dapat disimpan.');
        periksa($h, 'rating pesanan diantar', db_nilai("SELECT rating FROM pesanan WHERE id_pesanan = {$O[8]}"), null);
        return $h;
    });

// ================================================================ UC-13 Lapor akun

jalankan_kasus($kasus, info('BB-40', 'UC-13', 'EP valid', 'Lapor akun dengan alasan', 'pelanggan_uji melapor driver_uji, id_pesanan = pesanan BB-23, alasan=Driver terlambat', 'Laporan terkirim.; laporan menunggu'),
    function () use (&$O, $ID) {
        $h = hasil_baru();
        periksa($h, 'pesan', pesan_flash(lapor('pelanggan_uji', $ID['driver_uji'], 'Driver terlambat', $O[1])), 'Laporan terkirim.');
        periksa($h, 'laporan di DB', array_values(db_baris('SELECT id_terlapor, id_pesanan, status_laporan FROM laporan WHERE id_laporan = ' . laporan_terakhir())), [(string) $ID['driver_uji'], (string) $O[1], 'menunggu']);
        return $h;
    });

$galat_lapor = 'Pilih akun terlapor, isi alasan, dan pastikan nomor pesanan milik Anda.';
jalankan_kasus($kasus, info('BB-41', 'UC-13', 'EP invalid', 'Lapor admin, lapor diri sendiri, alasan kosong, nomor pesanan bukan milik pelapor',
    'terlapor=admin_uji; terlapor=pelanggan_uji (diri sendiri); alasan=""; id_pesanan = pesanan pelanggan_dua', 'Semua: ' . $galat_lapor . ' Tidak ada laporan baru.',
    'Teks galat di kode menggabungkan keempat kondisi dalam satu pesan.'),
    function () use (&$O, $ID, $galat_lapor) {
        $h = hasil_baru();
        $sebelum = jumlah('laporan');
        periksa($h, 'lapor admin', pesan_flash(lapor('pelanggan_uji', $ID['admin_uji'], 'admin galak')), $galat_lapor);
        periksa($h, 'lapor diri sendiri', pesan_flash(lapor('pelanggan_uji', $ID['pelanggan_uji'], 'iseng')), $galat_lapor);
        periksa($h, 'alasan kosong', pesan_flash(lapor('pelanggan_uji', $ID['driver_uji'], '   ')), $galat_lapor);
        periksa($h, 'pesanan bukan milik pelapor', pesan_flash(lapor('pelanggan_uji', $ID['merchant_dua'], 'soto basi', $O[6])), $galat_lapor);
        periksa($h, 'laporan baru', jumlah('laporan') - $sebelum, 0);
        return $h;
    });

// ================================================================ UC-14/15 Verifikasi laporan & sanksi

jalankan_kasus($kasus, info('BB-42', 'UC-14/15', 'Decision table', 'Setujui & Suspend 1 jam', 'pelanggan_uji melapor driver_dua (driver_dua sedang login); admin aksi=suspend, jam=1; driver_dua membuka riwayat.php lalu login ulang',
    'Terlapor suspend_sementara; sesi aktifnya terputus; login ditolak dengan sisa waktu'),
    function () use ($ID) {
        $h = hasil_baru();
        periksa($h, 'driver_dua masih login', http_minta('driver_dua', 'GET', 'riwayat.php')['kode'], 200);
        lapor('pelanggan_uji', $ID['driver_dua'], 'Mencoba mengambil pesanan driver lain');
        $l = laporan_terakhir();
        periksa($h, 'pesan admin', pesan_flash(admin_aksi('suspend', ['id_laporan' => $l, 'jam' => '1'])), 'Laporan disetujui, akun terlapor disuspend.');
        $u = db_baris("SELECT status_akun, TIMESTAMPDIFF(SECOND, NOW(), suspend_sampai) AS sisa FROM pengguna WHERE id_pengguna = {$ID['driver_dua']}");
        periksa($h, 'status_akun', $u['status_akun'], 'suspend_sementara');
        periksa_jika($h, 'sisa suspend (detik)', $u['sisa'] > 3500 && $u['sisa'] <= 3600, $u['sisa']);
        periksa($h, 'status laporan', db_nilai("SELECT status_laporan FROM laporan WHERE id_laporan = $l"), 'diverifikasi');
        periksa($h, 'sesi lama (riwayat.php)', http_minta('driver_dua', 'GET', 'riwayat.php')['lokasi'], 'login.php');
        $r = login('driver_dua', 'driver');
        $pesan = $r['flash']['pesan'] ?? '';
        periksa_jika($h, 'login ditolak', $r['kode'] === 200 && (bool) preg_match('/^Akun Anda disuspend\. Sisa waktu: (1 jam 0|0 jam 59) menit\.$/', $pesan), $pesan);
        return $h;
    });

jalankan_kasus($kasus, info('BB-43', 'UC-14/15', 'Decision table', 'Setujui & Ban; Tolak laporan; verifikasi laporan yang sudah diproses',
    'laporan terhadap merchant_dua -> ban; laporan pelanggan_dua terhadap driver_uji -> tolak_laporan; laporan merchant_dua diproses lagi (suspend)',
    'ban_permanen / laporan ditolak & akun tetap aktif / Laporan tidak ditemukan atau sudah diproses.'),
    function () use ($ID) {
        $h = hasil_baru();
        lapor('pelanggan_uji', $ID['merchant_dua'], 'Menu tidak sesuai foto');
        $l_ban = laporan_terakhir();
        periksa($h, 'ban pesan', pesan_flash(admin_aksi('ban', ['id_laporan' => $l_ban])), 'Laporan disetujui, akun terlapor diban permanen.');
        periksa($h, 'status merchant_dua', db_nilai("SELECT status_akun FROM pengguna WHERE id_pengguna = {$ID['merchant_dua']}"), 'ban_permanen');
        periksa($h, 'login merchant_dua', login('merchant_dua', 'merchant')['flash']['pesan'] ?? null, 'Akun Anda diblokir permanen.');

        lapor('pelanggan_dua', $ID['driver_uji'], 'Laporan tidak berdasar');
        $l_tolak = laporan_terakhir();
        periksa($h, 'tolak pesan', pesan_flash(admin_aksi('tolak_laporan', ['id_laporan' => $l_tolak])), 'Laporan ditolak.');
        periksa($h, 'status laporan', db_nilai("SELECT status_laporan FROM laporan WHERE id_laporan = $l_tolak"), 'ditolak');
        periksa($h, 'status driver_uji', db_nilai("SELECT status_akun FROM pengguna WHERE id_pengguna = {$ID['driver_uji']}"), 'aktif');

        periksa($h, 'proses ulang', pesan_flash(admin_aksi('suspend', ['id_laporan' => $l_ban, 'jam' => '2'])), 'Laporan tidak ditemukan atau sudah diproses.');
        periksa($h, 'status merchant_dua tetap', db_nilai("SELECT status_akun FROM pengguna WHERE id_pengguna = {$ID['merchant_dua']}"), 'ban_permanen');
        return $h;
    });

// ================================================================ UC-05 Katalog (setelah ada merchant diban)

jalankan_kasus($kasus, info('BB-20', 'UC-05', 'EP', 'Katalog hanya menampilkan menu disetujui + tersedia dari merchant yang tidak diban',
    'Menu Menunggu (menunggu_tambah), Menu Stok (habis), Menu Harga Satu (ditolak), Soto Dua (merchant_dua diban); Ayam Bakar (disetujui, tersedia)',
    'Ayam Bakar tampil; menu menunggu_tambah, ditolak, habis, dan menu merchant yang diban tidak tampil'),
    function () {
        $h = hasil_baru();
        ajukan_menu('merchant_uji', 'Menu Menunggu', 7000);
        $katalog = nama_di_katalog();
        periksa($h, 'Ayam Bakar (disetujui, tersedia)', in_array('Ayam Bakar', $katalog, true), true);
        periksa($h, 'Menu Menunggu (menunggu_tambah)', in_array('Menu Menunggu', $katalog, true), false);
        periksa($h, 'Menu Harga Satu (ditolak)', in_array('Menu Harga Satu', $katalog, true), false);
        periksa($h, 'Menu Stok (habis)', in_array('Menu Stok', $katalog, true), false);
        periksa($h, 'Soto Dua (merchant diban)', in_array('Soto Dua', $katalog, true), false);
        return $h;
    });

// ================================================================ UC-16 Kelola akun (admin)

jalankan_kasus($kasus, info('BB-44', 'UC-16', 'EP', 'Pulihkan akun; hapus akun non-admin; hapus akun admin', 'pulihkan merchant_dua (ban); hapus_akun pelanggan_tiga; hapus_akun admin_uji',
    'Akun diaktifkan kembali. dan bisa login / Akun dihapus. / Tindakan gagal atau tidak ada perubahan.'),
    function () use ($ID) {
        $h = hasil_baru();
        periksa($h, 'pulihkan pesan', pesan_flash(admin_aksi('pulihkan', ['id_pengguna' => $ID['merchant_dua']])), 'Akun diaktifkan kembali.');
        periksa($h, 'status merchant_dua', db_nilai("SELECT status_akun FROM pengguna WHERE id_pengguna = {$ID['merchant_dua']}"), 'aktif');
        periksa($h, 'login merchant_dua', login('merchant_dua', 'merchant')['lokasi'], 'merchant.php');
        admin_aksi('pulihkan', ['id_pengguna' => $ID['driver_dua']]); // pembersihan sisa BB-42
        $tiga = id_pengguna($GLOBALS['c'], 'pelanggan_tiga');
        periksa($h, 'hapus non-admin pesan', pesan_flash(admin_aksi('hapus_akun', ['id_pengguna' => $tiga])), 'Akun dihapus.');
        periksa($h, 'pelanggan_tiga tersisa', jumlah('pengguna', "id_pengguna = $tiga"), 0);
        periksa($h, 'hapus admin pesan', pesan_flash(admin_aksi('hapus_akun', ['id_pengguna' => $ID['admin_uji']])), 'Tindakan gagal atau tidak ada perubahan.');
        periksa($h, 'admin_uji tersisa', jumlah('pengguna', "id_pengguna = {$ID['admin_uji']}"), 1);
        return $h;
    });

// ================================================================ Keamanan

jalankan_kasus($kasus, info('BB-45', 'Keamanan', 'Security', 'POST tanpa token CSRF / token salah', 'laporan.php tanpa csrf; merchant.php aksi=stok csrf=salah; riwayat.php aksi=batal csrf=salah; register.php tanpa csrf',
    'HTTP 400 "Permintaan tidak valid (token CSRF salah)." dan data tidak berubah'),
    function () use ($ID, $MENU, &$O) {
        $h = hasil_baru();
        $pesan = 'Permintaan tidak valid (token CSRF salah).';
        $lap = jumlah('laporan');
        $r = http_minta('pelanggan_uji', 'POST', 'laporan.php', ['id_terlapor' => $ID['driver_uji'], 'alasan' => 'tanpa token']);
        periksa($h, 'laporan.php tanpa token', [$r['kode'], trim($r['badan'])], [400, $pesan]);
        periksa($h, 'laporan baru', jumlah('laporan') - $lap, 0);
        $stok = db_nilai("SELECT status_stok FROM menu WHERE id_menu = {$MENU['ayam']}");
        $r = http_minta('merchant_uji', 'POST', 'merchant.php', ['csrf' => 'salah', 'aksi' => 'stok', 'id_menu' => $MENU['ayam']]);
        periksa($h, 'merchant.php token salah', $r['kode'], 400);
        periksa($h, 'stok Ayam Bakar', db_nilai("SELECT status_stok FROM menu WHERE id_menu = {$MENU['ayam']}"), $stok);
        $r = http_minta('pelanggan_uji', 'POST', 'riwayat.php', ['csrf' => str_repeat('0', 32), 'aksi' => 'batal', 'id_pesanan' => $O[5], 'alasan' => 'x']);
        periksa($h, 'riwayat.php token salah', $r['kode'], 400);
        periksa($h, "status pesanan #{$O[5]}", status_pesanan($O[5]), 'menunggu_merchant');
        $pg = jumlah('pengguna');
        hapus_jar('tanpa_token');
        $r = http_minta('tanpa_token', 'POST', 'register.php', ['nama' => 'X', 'username' => 'tanpa_token', 'peran' => 'pelanggan', 'password' => 'abc123', 'konfirmasi' => 'abc123']);
        periksa($h, 'register.php tanpa token', $r['kode'], 400);
        periksa($h, 'pengguna baru', jumlah('pengguna') - $pg, 0);
        return $h;
    });

jalankan_kasus($kasus, info('BB-46', 'Keamanan', 'Security', 'Pelanggan membuka admin.php dan merchant.php', 'pelanggan_uji (login) GET admin.php, GET merchant.php',
    'Dialihkan (302 ke index.php); konten admin/merchant tidak tampil'),
    function () {
        $h = hasil_baru();
        foreach (['admin.php' => 'Panel Admin', 'merchant.php' => 'Menu Saya'] as $hal => $judul) {
            $r = http_minta('pelanggan_uji', 'GET', $hal);
            periksa($h, "$hal HTTP/Location", [$r['kode'], $r['lokasi']], [302, 'index.php']);
            periksa($h, "$hal memuat \"$judul\"", str_contains($r['badan'], $judul), false);
        }
        return $h;
    });

jalankan_kasus($kasus, info('BB-47', 'Keamanan', 'Security', 'Nama menu berisi skrip', 'nama_menu=<script>alert(1)</script>, harga 5000; dilihat di merchant.php, admin.php, lalu katalog setelah disetujui',
    'Tampil ter-escape (&lt;script&gt;) di semua halaman, tidak ada <script>alert(1) mentah'),
    function () {
        $h = hasil_baru();
        $xss = '<script>alert(1)</script>';
        $aman = '&lt;script&gt;alert(1)&lt;/script&gt;';
        ajukan_menu('merchant_uji', $xss, 5000);
        $cek = function (string $label, string $badan) use (&$h, $xss, $aman) {
            periksa($h, "$label ter-escape", str_contains($badan, $aman), true);
            periksa($h, "$label skrip mentah", str_contains($badan, $xss), false);
        };
        $cek('merchant.php', http_minta('merchant_uji', 'GET', 'merchant.php')['badan']);
        $cek('admin.php', http_minta('admin_uji', 'GET', 'admin.php')['badan']);
        moderasi('setujui', id_menu($xss));
        $cek('katalog', http_minta('tamu', 'GET', 'index.php')['badan']);
        return $h;
    });

// ================================================================ Kinerja

jalankan_kasus($kasus, info('BB-48', 'Kinerja', 'Performance', 'Waktu respons katalog, riwayat, admin (masing-masing 20 permintaan)',
    'GET index.php (pelanggan_uji), riwayat.php (admin_uji, semua pesanan), admin.php (admin_uji); 20x berurutan', 'Rata-rata dan maksimum dicatat; target < 1000 ms'),
    function () {
        $h = hasil_baru();
        $ukur = [];
        foreach (['index.php' => 'pelanggan_uji', 'riwayat.php' => 'admin_uji', 'admin.php' => 'admin_uji'] as $hal => $u) {
            $ms = [];
            for ($i = 0; $i < 20; $i++) {
                $r = http_minta($u, 'GET', $hal);
                if ($r['kode'] !== 200) {
                    $h['lulus'] = false;
                }
                $ms[] = $r['ms'];
            }
            $rata = round(array_sum($ms) / count($ms), 2);
            $ukur[$hal] = ['rata_ms' => $rata, 'maks_ms' => max($ms), 'min_ms' => min($ms)];
            periksa_jika($h, "$hal ($u)", $rata < 1000 && max($ms) < 1000, "rata-rata $rata ms, maks " . max($ms) . ' ms, min ' . min($ms) . ' ms');
        }
        $h['ukuran'] = $ukur;
        $h['jumlah_pesanan_db'] = jumlah('pesanan');
        return $h;
    });

// ---------------------------------------------------------------- simpan hasil

usort($kasus, fn($a, $b) => strnatcmp($a['id'], $b['id']));
$log = is_file(berkas_log_php()) ? trim((string) file_get_contents(berkas_log_php())) : '';
$lulus = count(array_filter($kasus, fn($k) => $k['status'] === 'LULUS'));
tulis_json(folder_hasil() . '/hasil_blackbox.json', [
    'jenis'      => 'black box',
    'mulai'      => $mulai_uji,
    'selesai'    => date('Y-m-d H:i:s'),
    'commit'     => $siap['commit'],
    'lingkungan' => info_lingkungan(),
    'ringkasan'  => ['total' => count($kasus), 'lulus' => $lulus, 'gagal' => count($kasus) - $lulus],
    'log_php_server' => $log === '' ? [] : explode("\n", $log),
    'kasus'      => $kasus,
]);
printf("\nBlack box: %d test case, %d LULUS, %d GAGAL. Log PHP server: %s\n", count($kasus), $lulus, count($kasus) - $lulus, $log === '' ? 'kosong' : substr_count($log, "\n") + 1 . ' baris');
