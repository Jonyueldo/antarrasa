<?php
declare(strict_types=1);

// Pengujian white box (basis path, condition testing, loop testing, BVA) dengan memanggil fungsi aplikasi
// secara langsung pada DB antarrasa_uji. Kode yang diuji = salinan HEAD dari siapkan_uji.php.
// Jalur yang berakhir di alihkan() (exit) dijalankan di proses PHP terpisah (php-cgi, mode CGI) dan
// $_SESSION + header Location ditangkap lewat register_shutdown_function.
// Hasil: tests/hasil/hasil_whitebox.json. Jalankan: C:\xampp\php\php.exe tests\uji_whitebox.php

require __DIR__ . '/lib_uji.php';

$siap = baca_json(folder_hasil() . '/siapkan.json');
if (!$siap || !is_dir($siap['salinan'] ?? '')) {
    fwrite(STDERR, "Lingkungan uji belum siap. Jalankan dulu: php tests\\siapkan_uji.php\n");
    exit(1);
}

// ================================================================ mode anak (php-cgi)

if (PHP_SAPI === 'cgi-fcgi') {
    $sesi = folder_kerja() . DIRECTORY_SEPARATOR . 'sesi_wb';
    if (!is_dir($sesi)) {
        mkdir($sesi, 0777, true);
    }
    session_save_path($sesi);
    session_start();
    require $siap['salinan'] . '/includes/fungsi.php';
    require $siap['salinan'] . '/includes/proses/semua.php';
    $conn = koneksi_mysql(DB_UJI);
    $GLOBALS['kembali_anak'] = '(tidak kembali: alihkan() memanggil exit)';
    register_shutdown_function(function () {
        $lokasi = null;
        foreach (headers_list() as $h) {
            if (stripos($h, 'Location:') === 0) {
                $lokasi = trim(substr($h, 9));
            }
        }
        echo "\n#HASIL#" . json_encode(['kembali' => $GLOBALS['kembali_anak'], 'lokasi' => $lokasi, 'sesi' => $_SESSION ?? null, 'kode' => http_response_code()], JSON_UNESCAPED_UNICODE);
    });
    $GLOBALS['kembali_anak'] = proses_login($conn, (string) $_GET['peran_halaman'], ['username' => $_GET['username'] ?? '', 'password' => $_GET['password'] ?? '']);
    exit;
}

// ================================================================ mode induk (CLI)

require $siap['salinan'] . '/includes/fungsi.php';
require $siap['salinan'] . '/includes/proses/semua.php';
$conn = koneksi_mysql(DB_UJI);
ini_set('error_log', folder_kerja() . DIRECTORY_SEPARATOR . 'whitebox_error_log.txt'); // error_log() dari kueri() saat injeksi kesalahan
@unlink(folder_kerja() . DIRECTORY_SEPARATOR . 'whitebox_error_log.txt');
$peringatan_php = [];
set_error_handler(function (int $no, string $pesan, string $file, int $baris) use (&$peringatan_php) {
    $peringatan_php[] = "$pesan @ " . basename($file) . ":$baris";
    return true;
});
$mulai_uji = date('Y-m-d H:i:s');

// Jalankan proses_login() di php-cgi terpisah; kembalikan ['kembali', 'lokasi', 'sesi', 'kode', 'keluaran'].
function jalankan_anak(array $param): array
{
    $cgi = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'php-cgi.exe';
    $env = getenv() + [];
    $env = array_merge($env, [
        'ANTARRASA_UJI_ANAK' => '1', 'REDIRECT_STATUS' => '1', 'GATEWAY_INTERFACE' => 'CGI/1.1', 'REQUEST_METHOD' => 'GET',
        'SCRIPT_FILENAME' => __FILE__, 'QUERY_STRING' => http_build_query($param),
    ]);
    $p = proc_open([$cgi, '-d', 'error_reporting=-1', '-d', 'display_errors=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipa, __DIR__, $env, ['bypass_shell' => true]);
    $keluaran = stream_get_contents($pipa[1]) . stream_get_contents($pipa[2]);
    proc_close($p);
    $posisi = strrpos($keluaran, '#HASIL#');
    $hasil = $posisi === false ? null : json_decode(substr($keluaran, $posisi + 7), true);
    if (!is_array($hasil)) {
        throw new RuntimeException('Proses anak tidak mengembalikan hasil: ' . substr($keluaran, 0, 300));
    }
    // Keluaran selain header CGI dan penanda hasil = warning/notice (harus kosong).
    $badan = substr($keluaran, 0, $posisi);
    $badan = trim(preg_replace('/^.*?\r?\n\r?\n/s', '', $badan, 1));
    $hasil['keluaran'] = $badan;
    return $hasil;
}

function n(string $sql): mixed
{
    return nilai_sql($GLOBALS['conn'], $sql);
}

function q(string $sql): void
{
    if (!mysqli_query($GLOBALS['conn'], $sql)) {
        throw new RuntimeException('SQL fixture gagal: ' . mysqli_error($GLOBALS['conn']) . " -- $sql");
    }
}

function teks_wb(mixed $v): string
{
    return match (true) {
        is_null($v)  => 'null',
        is_bool($v)  => $v ? 'true' : 'false',
        is_array($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        is_float($v) => var_export($v, true),
        default      => (string) $v,
    };
}

function cek(array &$h, string $label, mixed $nyata, mixed $harap): void
{
    $ok = $nyata === $harap;
    $h['actual'][] = "$label: " . teks_wb($nyata) . ($ok ? '' : ' [diharapkan ' . teks_wb($harap) . ']');
    $h['lulus'] = ($h['lulus'] ?? true) && $ok;
}

function cek_jika(array &$h, string $label, bool $ok, mixed $nyata): void
{
    $h['actual'][] = "$label: " . teks_wb($nyata) . ($ok ? '' : ' [TIDAK SESUAI]');
    $h['lulus'] = ($h['lulus'] ?? true) && $ok;
}

// ---------------------------------------------------------------- flow graph tiap unit

$UNIT = [];

$UNIT['WB-1'] = [
    'fungsi' => 'proses_login()', 'berkas' => 'includes/proses/akun.php', 'uc' => 'UC-02',
    'node' => [
        1 => ['22', '$u = cari_pengguna($conn, true, trim(username))'],
        2 => ['23', 'kondisi C1: !$u'],
        3 => ['23', 'kondisi C2: !password_verify(password, $u[\'password\'])'],
        4 => ['24', "return ['Username atau kata sandi salah.', null]"],
        5 => ['26', 'if ($blokir = pesan_blokir($u))'],
        6 => ['27', 'return [$blokir, null]'],
        7 => ['29', "if (\$u['peran'] !== \$peran_halaman)"],
        8 => ['30-31', "return ['Akun ini terdaftar sebagai {Peran}...', peran]"],
        9 => ['33-34', 'masuk_sesi($u); alihkan(beranda_peran()) -> exit'],
        10 => ['35', 'akhir fungsi (keluar)'],
    ],
    'edge' => [[1, 2], [2, 4], [2, 3], [3, 4], [3, 5], [5, 6], [5, 7], [7, 8], [7, 9], [4, 10], [6, 10], [8, 10], [9, 10]],
    'predikat' => [2, 3, 5, 7],
    'perkiraan' => 'P = 4, V(G) = 5; jalur: tidak ditemukan, sandi salah, diblokir, peran beda, sukses',
    'analisis' => 'Sesuai perkiraan. Kondisi majemuk !$u || !password_verify(...) dipecah menjadi dua node predikat (2 dan 3) karena evaluasi short-circuit; '
        . 'jika dihitung sebagai satu node, N = 9, E = 11, P = 3 sehingga V(G) = 4 dan jalur "sandi salah" tidak terpisah dari "tidak ditemukan".',
];

$UNIT['WB-2'] = [
    'fungsi' => 'pesan_blokir()', 'berkas' => 'includes/fungsi.php', 'uc' => 'UC-02, UC-15',
    'node' => [
        1 => ['159', "if (\$u['status_akun'] === 'ban_permanen')"],
        2 => ['160', "return 'Akun Anda diblokir permanen.'"],
        3 => ['162', '$menit = (int) ceil((int) $u[\'sisa_detik\'] / 60)'],
        4 => ['163', '$menit > 0 ? ... : ...'],
        5 => ['163', "sprintf('Akun Anda disuspend. Sisa waktu: %d jam %d menit.', ...)"],
        6 => ['163', 'null'],
        7 => ['164', 'akhir fungsi (return)'],
    ],
    'edge' => [[1, 2], [1, 3], [2, 7], [3, 4], [4, 5], [4, 6], [5, 7], [6, 7]],
    'predikat' => [1, 4],
    'perkiraan' => 'V(G) = 3: ban; suspend sisa > 0; tidak diblokir',
    'analisis' => 'Sesuai perkiraan. Catatan: cabang suspend tidak memeriksa status_akun, hanya sisa_detik (dihitung MySQL dari suspend_sampai); suspend yang sudah lewat otomatis dianggap aktif.',
];

$UNIT['WB-3a'] = [
    'fungsi' => 'proses_pesanan_merchant()', 'berkas' => 'includes/proses/pesanan.php', 'uc' => 'UC-17',
    'node' => [
        1 => ['143', 'if (!isset(ALUR_MERCHANT[$aksi]))'],
        2 => ['144', "return hasil('')"],
        3 => ['146-148', '[$dari, $ke] = ALUR_MERCHANT[$aksi]; $id; $alasan = null'],
        4 => ['149', "if (\$aksi === 'tolak_pesanan')"],
        5 => ['150-151', '$alasan = trim(...); if ($galat = periksa_alasan($alasan))'],
        6 => ['152', 'return $galat'],
        7 => ['156-162', 'UPDATE pesanan ... WHERE id, id_merchant, status asal; $pesan = [...]'],
        8 => ['163', '$n > 0 ?'],
        9 => ['163', 'hasil($pesan[$aksi])'],
        10 => ['163', "hasil('Pesanan sudah diambil atau statusnya berubah.', 'danger')"],
        11 => ['164', 'akhir fungsi (return)'],
    ],
    'edge' => [[1, 2], [1, 3], [3, 4], [4, 5], [4, 7], [5, 6], [5, 7], [7, 8], [8, 9], [8, 10], [2, 11], [6, 11], [9, 11], [10, 11]],
    'predikat' => [1, 4, 5, 8],
    'perkiraan' => 'V(G) = 5; jalur: aksi tidak dikenal; terima berhasil; terima 0 baris; tolak alasan galat; tolak berhasil',
    'analisis' => 'Sesuai perkiraan. Jalur "aksi tidak dikenal" hanya bisa dicapai dengan memanggil fungsi langsung, karena kelola_pesanan() hanya meneruskan aksi yang ada di ALUR_MERCHANT.',
];

$UNIT['WB-3b'] = [
    'fungsi' => 'periksa_alasan()', 'berkas' => 'includes/proses/pesanan.php', 'uc' => 'UC-17, UC-18',
    'node' => [
        1 => ['134', "if (\$alasan === '')"],
        2 => ['135', "return hasil('Alasan wajib diisi.', 'danger')"],
        3 => ['137', 'mb_strlen($alasan) > 255 ?'],
        4 => ['137', "hasil('Alasan maksimal 255 karakter.', 'danger')"],
        5 => ['137', 'null'],
        6 => ['138', 'akhir fungsi (return)'],
    ],
    'edge' => [[1, 2], [1, 3], [3, 4], [3, 5], [2, 6], [4, 6], [5, 6]],
    'predikat' => [1, 3],
    'perkiraan' => 'V(G) = 3; jalur: kosong; > 255; sah',
    'analisis' => 'Sesuai perkiraan. Panjang dihitung dengan mb_strlen (karakter, bukan byte), sejalan dengan VARCHAR(255) utf8mb4 di kolom alasan_batal.',
];

$UNIT['WB-4a'] = [
    'fungsi' => 'checkout()', 'berkas' => 'includes/proses/pesanan.php', 'uc' => 'UC-07, UC-08',
    'node' => [
        1 => ['105', '$alamat = trim(...)'],
        2 => ['106', "if (\$alamat === '')"],
        3 => ['107', "return hasil('Alamat wajib diisi.', 'danger')"],
        4 => ['109-111', 'mysqli_begin_transaction; [$item, $total] = detail_keranjang(); $merchant = array_unique(...)'],
        5 => ['112', 'C1: $item (tidak kosong)'],
        6 => ['112', 'C2: count($item) === count($_SESSION[\'keranjang\'])'],
        7 => ['112', 'C3: count($merchant) === 1'],
        8 => ['113', 'C4: !in_array(0, bisa_dipesan)'],
        9 => ['114-115', 'C5: INSERT pesanan > 0 (hasil akhir $ok)'],
        10 => ['116', 'if ($ok)'],
        11 => ['117', '$id_pesanan = mysqli_insert_id()'],
        12 => ['118', 'foreach ($item as $m)'],
        13 => ['119', '$ok = $ok && INSERT detail_pesanan > 0'],
        14 => ['122', 'if ($ok)'],
        15 => ['123-125', "commit; unset keranjang; return hasil('Pesanan dibuat...', 'success', 'riwayat.php')"],
        16 => ['127-128', "rollback; return hasil('Checkout gagal: ada menu yang habis.', 'danger')"],
        17 => ['129', 'akhir fungsi (return)'],
    ],
    'edge' => [[1, 2], [2, 3], [2, 4], [4, 5], [5, 6], [5, 10], [6, 7], [6, 10], [7, 8], [7, 10], [8, 9], [8, 10], [9, 10],
        [10, 11], [10, 14], [11, 12], [12, 13], [13, 12], [12, 14], [14, 15], [14, 16], [3, 17], [15, 17], [16, 17]],
    'predikat' => [2, 5, 6, 7, 8, 10, 12, 14],
    'perkiraan' => '4 jalur: alamat kosong; keranjang kosong (rollback); ada menu habis (rollback); sukses (commit)',
    'analisis' => 'Berbeda dari perkiraan: kondisi $ok terdiri dari 5 kondisi sederhana yang dievaluasi short-circuit (node 5-9), ditambah loop detail (node 12) '
        . 'dan pemeriksaan $ok kedua (node 14), sehingga V(G) = 9. Selain 4 jalur perkiraan ada jalur: isi keranjang tidak cocok dengan DB (C2 salah), '
        . 'dua merchant (C3 salah), INSERT pesanan gagal (C5 salah), dan INSERT detail gagal di dalam loop (rollback). '
        . 'Jalur ke-9 (node 12 -> 14 tanpa masuk loop saat $ok benar) infeasible karena C1 menjamin $item tidak kosong; edge 12->14 tetap tercakup oleh keluarnya loop setelah iterasi terakhir. '
        . 'Short-circuit di dalam baris 119 ($ok && INSERT) tidak dipecah menjadi node tersendiri karena $ok selalu benar saat loop dimulai.',
];

$UNIT['WB-4b'] = [
    'fungsi' => 'hitung_total_harga()', 'berkas' => 'includes/proses/pesanan.php', 'uc' => 'UC-08',
    'node' => [
        1 => ['43', '$total = 0.0'],
        2 => ['44', 'foreach ($baris as &$b)'],
        3 => ['45-46', "\$b['subtotal'] = harga x jumlah; \$total += subtotal"],
        4 => ['48-49', 'unset($b); return [$baris, $total]'],
    ],
    'edge' => [[1, 2], [2, 3], [3, 2], [2, 4]],
    'predikat' => [2],
    'perkiraan' => 'Loop testing: 0, 1, 2, 10 item',
    'analisis' => 'V(G) = 2 (satu predikat loop). Loop sederhana tanpa batas atas, jadi loop testing memakai: lewati loop (0), 1x, 2x, dan m = 10 kali.',
];

$UNIT['WB-5'] = [
    'fungsi' => 'kelola_ulasan()', 'berkas' => 'includes/proses/ulasan.php', 'uc' => 'UC-12',
    'node' => [
        1 => ['9', '$rating = (int) ($data[\'rating\'] ?? 0)'],
        2 => ['10', "C1: \$saya['peran'] === 'pelanggan'"],
        3 => ['10', 'C2: $rating >= 1'],
        4 => ['10', 'C3: $rating <= 5'],
        5 => ['11-12', "UPDATE pesanan SET rating ... WHERE milik pelanggan, status 'selesai', rating IS NULL"],
        6 => ['13', '$n = 0'],
        7 => ['14', '$n > 0 ?'],
        8 => ['14', "hasil('Terima kasih atas ulasan Anda.')"],
        9 => ['14', "hasil('Ulasan tidak dapat disimpan.', 'danger')"],
        10 => ['15', 'akhir fungsi (return)'],
    ],
    'edge' => [[1, 2], [2, 3], [2, 6], [3, 4], [3, 6], [4, 5], [4, 6], [5, 7], [6, 7], [7, 8], [7, 9], [8, 10], [9, 10]],
    'predikat' => [2, 3, 4, 7],
    'perkiraan' => "Condition testing peran === 'pelanggan' && rating >= 1 && rating <= 5",
    'analisis' => 'V(G) = 5: tiga kondisi sederhana (short-circuit) + pemeriksaan $n > 0. Jalur ke-5 (semua kondisi benar tetapi UPDATE 0 baris) menangkap ulasan ganda dan pesanan yang belum selesai.',
];

$UNIT['WB-6'] = [
    'fungsi' => 'verifikasi_laporan()', 'berkas' => 'includes/proses/laporan.php', 'uc' => 'UC-14, UC-15',
    'node' => [
        1 => ['46-47', "\$l = SELECT laporan JOIN pengguna WHERE id_laporan AND status 'menunggu'"],
        2 => ['49', 'C1: $l !== null'],
        3 => ['49', "C2: \$aksi === 'tolak_laporan'"],
        4 => ['49', "C3: \$l['peran'] !== 'admin' (hasil akhir \$ok)"],
        5 => ['50', 'if ($ok)'],
        6 => ['51-52', "mysqli_begin_transaction; if (\$aksi !== 'tolak_laporan')"],
        7 => ['53', '$ok = ubah_sanksi(...) >= 0'],
        8 => ['55', '$ok && ...'],
        9 => ['55-56', "UPDATE laporan SET status_laporan = 'ditolak'/'diverifikasi' > 0"],
        10 => ['57', '$ok ?'],
        11 => ['57', 'mysqli_commit'],
        12 => ['57', 'mysqli_rollback'],
        13 => ['59-60', '$pesan = [...]; return $ok ?'],
        14 => ['60', 'hasil($pesan[$aksi])'],
        15 => ['60', "hasil('Laporan tidak ditemukan atau sudah diproses.', 'danger')"],
        16 => ['61', 'akhir fungsi (return)'],
    ],
    'edge' => [[1, 2], [2, 3], [2, 5], [3, 4], [3, 5], [4, 5], [5, 6], [5, 13], [6, 7], [6, 8], [7, 8], [8, 9], [8, 10], [9, 10],
        [10, 11], [10, 12], [11, 13], [12, 13], [13, 14], [13, 15], [14, 16], [15, 16]],
    'predikat' => [2, 3, 5, 6, 8, 10, 13],
    'perkiraan' => '4 jalur: laporan tidak ada/sudah diproses; tolak laporan; suspend/ban terlapor biasa; terlapor admin (sanksi ditolak, tolak tetap boleh)',
    'analisis' => 'Dari kode: V(G) = 8. Selain 4 jalur perkiraan, ada cabang kegagalan di dalam transaksi: ubah_sanksi() gagal (node 8 salah) dan UPDATE laporan gagal '
        . '(node 9 menghasilkan $ok salah) -> rollback. Keduanya dipicu dengan injeksi kesalahan lingkungan (SET SESSION TRANSACTION READ ONLY) tanpa mengubah kode. '
        . '"Tolak laporan terhadap admin" melewati jalur yang sama dengan "tolak laporan" (C2 benar, C3 tidak dievaluasi) sehingga dicatat sebagai condition test. '
        . 'Dua jalur independen sisanya infeasible karena $ok diperiksa di node 5, 10, dan 13 secara berkorelasi (mis. 5 salah lalu 13 benar tidak mungkin).',
];

// ---------------------------------------------------------------- fixture white box (INSERT langsung ke antarrasa_uji)

q("DELETE FROM pengguna WHERE username LIKE 'wb\\_%'");
$hash = password_hash(SANDI_UJI, PASSWORD_DEFAULT);
$W = [];
foreach (['wb_pelanggan' => ['pelanggan', 'aktif', 'NULL'], 'wb_merchant' => ['merchant', 'aktif', 'NULL'], 'wb_merchant2' => ['merchant', 'aktif', 'NULL'],
    'wb_driver' => ['driver', 'aktif', 'NULL'], 'wb_admin' => ['admin', 'aktif', 'NULL'], 'wb_ban' => ['pelanggan', 'ban_permanen', 'NULL'],
    'wb_suspend' => ['pelanggan', 'suspend_sementara', 'NOW() + INTERVAL 1 HOUR']] as $u => [$peran, $status, $sampai]) {
    q("INSERT INTO pengguna (nama, username, password, peran, status_akun, suspend_sampai) VALUES ('" . ucfirst(str_replace('_', ' ', $u)) . "', '$u', '$hash', '$peran', '$status', $sampai)");
    $W[$u] = (int) mysqli_insert_id($conn);
}
$M = [];
foreach (['A' => ['wb_merchant', 19000, 'tersedia'], 'B' => ['wb_merchant', 3000, 'tersedia'], 'C' => ['wb_merchant', 5000, 'habis'], 'D' => ['wb_merchant2', 12000, 'tersedia']] as $k => [$m, $harga, $stok]) {
    q("INSERT INTO menu (id_merchant, nama_menu, harga, status_stok, status_moderasi) VALUES ({$W[$m]}, 'WB Menu $k', $harga, '$stok', 'disetujui')");
    $M[$k] = (int) mysqli_insert_id($conn);
}
function pesanan_wb(int $pelanggan, int $merchant, string $status): int
{
    q("INSERT INTO pesanan (id_pelanggan, id_merchant, alamat_antar, total_harga, status_pesanan) VALUES ($pelanggan, $merchant, 'Jl. White Box', 10000, '$status')");
    return (int) mysqli_insert_id($GLOBALS['conn']);
}
function laporan_wb(int $pelapor, int $terlapor): int
{
    q("INSERT INTO laporan (id_pelapor, id_terlapor, alasan) VALUES ($pelapor, $terlapor, 'Laporan white box')");
    return (int) mysqli_insert_id($GLOBALS['conn']);
}
$saya = fn(string $u) => ['id' => $W[$u], 'nama' => $u, 'peran' => n("SELECT peran FROM pengguna WHERE id_pengguna = {$W[$u]}")];

// ---------------------------------------------------------------- pencatat kasus white box

$kasus = [];
function kasus_wb(array &$kasus, array $UNIT, string $unit, string $id, string $teknik, string $skenario, string|array $input, string|array $expected, array $jalur, callable $uji): void
{
    $edge_graf = array_map(fn($e) => "{$e[0]}-{$e[1]}", $UNIT[$unit]['edge']);
    $edge = [];
    for ($i = 1; $i < count($jalur); $i++) {
        $edge[] = $jalur[$i - 1] . '-' . $jalur[$i];
    }
    $tidak_ada = array_diff($edge, $edge_graf);
    if ($tidak_ada) {
        throw new LogicException("$id: edge " . implode(', ', $tidak_ada) . " tidak ada di flow graph $unit");
    }
    jalankan_kasus($kasus, [
        'id' => $id, 'unit' => $unit, 'uc' => $UNIT[$unit]['uc'], 'teknik' => $teknik, 'fungsi' => $UNIT[$unit]['fungsi'],
        'skenario' => $skenario, 'input' => $input, 'expected' => $expected,
        'jalur' => implode('-', $jalur), 'node_tercakup' => array_values(array_unique($jalur)), 'edge_tercakup' => array_values(array_unique($edge)),
    ], function () use ($uji) {
        $h = ['actual' => [], 'lulus' => true];
        $uji($h);
        return $h;
    });
}

// ================================================================ WB-1 proses_login()

$login = function (array &$h, string $username, string $password, string $peran_halaman): array {
    $r = jalankan_anak(['username' => $username, 'password' => $password, 'peran_halaman' => $peran_halaman]);
    cek($h, 'keluaran warning/notice', $r['keluaran'], '');
    return $r;
};
$gagal_login = function (array &$h, array $r, string $pesan, ?string $peran_benar = null) {
    cek($h, 'kembali', $r['kembali'], ['pesan' => $pesan, 'peran_benar' => $peran_benar]);
    cek($h, 'Location', $r['lokasi'], null);
    cek($h, '$_SESSION[pengguna]', $r['sesi']['pengguna'] ?? null, null);
};

kasus_wb($kasus, $UNIT, 'WB-1', 'WB-1-P1', 'Basis path', 'Pengguna tidak ditemukan', 'username=wb_tidak_ada, password=rahasia1, peran_halaman=pelanggan',
    'Username atau kata sandi salah.; tanpa sesi & redirect', [1, 2, 4, 10], function (&$h) use ($login, $gagal_login) {
        $gagal_login($h, $login($h, 'wb_tidak_ada', SANDI_UJI, 'pelanggan'), 'Username atau kata sandi salah.');
    });
kasus_wb($kasus, $UNIT, 'WB-1', 'WB-1-P2', 'Basis path', 'Sandi salah', 'username=wb_pelanggan, password=salah123, peran_halaman=pelanggan',
    'Username atau kata sandi salah.; tanpa sesi & redirect', [1, 2, 3, 4, 10], function (&$h) use ($login, $gagal_login) {
        $gagal_login($h, $login($h, 'wb_pelanggan', 'salah123', 'pelanggan'), 'Username atau kata sandi salah.');
    });
kasus_wb($kasus, $UNIT, 'WB-1', 'WB-1-P3', 'Basis path', 'Akun diblokir', 'username=wb_ban (ban_permanen), sandi benar, peran_halaman=pelanggan',
    'Akun Anda diblokir permanen.; tanpa sesi', [1, 2, 3, 5, 6, 10], function (&$h) use ($login, $gagal_login) {
        $gagal_login($h, $login($h, 'wb_ban', SANDI_UJI, 'pelanggan'), 'Akun Anda diblokir permanen.');
    });
kasus_wb($kasus, $UNIT, 'WB-1', 'WB-1-P4', 'Basis path', 'Peran akun berbeda dengan halaman', 'username=wb_merchant, sandi benar, peran_halaman=driver',
    'Akun ini terdaftar sebagai Merchant. Silakan masuk melalui halaman login Merchant.; peran_benar=merchant; tanpa sesi', [1, 2, 3, 5, 7, 8, 10],
    function (&$h) use ($login, $gagal_login) {
        $gagal_login($h, $login($h, 'wb_merchant', SANDI_UJI, 'driver'), 'Akun ini terdaftar sebagai Merchant. Silakan masuk melalui halaman login Merchant.', 'merchant');
    });
kasus_wb($kasus, $UNIT, 'WB-1', 'WB-1-P5', 'Basis path', 'Login sukses: sesi dibuat lalu redirect (exit)', 'username=wb_pelanggan, sandi benar, peran_halaman=pelanggan',
    'Fungsi tidak kembali (exit di alihkan()); Location: index.php; $_SESSION[pengguna] = id/nama/peran', [1, 2, 3, 5, 7, 9, 10], function (&$h) use ($login, $W) {
        $r = $login($h, 'wb_pelanggan', SANDI_UJI, 'pelanggan');
        cek($h, 'kembali', $r['kembali'], '(tidak kembali: alihkan() memanggil exit)');
        cek($h, 'Location', $r['lokasi'], 'index.php');
        cek($h, 'HTTP', $r['kode'], 302);
        cek($h, '$_SESSION[pengguna]', $r['sesi']['pengguna'] ?? null, ['id' => $W['wb_pelanggan'], 'nama' => 'Wb pelanggan', 'peran' => 'pelanggan']);
    });
kasus_wb($kasus, $UNIT, 'WB-1', 'WB-1-K1', 'Condition testing', 'C1 benar (short-circuit, C2 tidak dievaluasi): username & sandi kosong', 'username="", password="", peran_halaman=admin',
    'C1 = true -> Username atau kata sandi salah.', [1, 2, 4, 10], function (&$h) use ($login, $gagal_login) {
        $gagal_login($h, $login($h, '', '', 'admin'), 'Username atau kata sandi salah.');
    });
kasus_wb($kasus, $UNIT, 'WB-1', 'WB-1-K2', 'Condition testing', 'C1 salah, C2 benar: akun ada, sandi beda huruf besar', 'username=wb_admin, password=RAHASIA1, peran_halaman=admin',
    'C1 = false, C2 = true -> Username atau kata sandi salah.', [1, 2, 3, 4, 10], function (&$h) use ($login, $gagal_login) {
        $gagal_login($h, $login($h, 'wb_admin', 'RAHASIA1', 'admin'), 'Username atau kata sandi salah.');
    });
kasus_wb($kasus, $UNIT, 'WB-1', 'WB-1-K3', 'Condition testing', 'C1 salah, C2 salah: username diapit spasi (di-trim), sandi benar', 'username="  wb_admin  ", password=rahasia1, peran_halaman=admin',
    'C1 = false, C2 = false -> lanjut; sukses, Location: admin.php', [1, 2, 3, 5, 7, 9, 10], function (&$h) use ($login) {
        $r = $login($h, '  wb_admin  ', SANDI_UJI, 'admin');
        cek($h, 'Location', $r['lokasi'], 'admin.php');
        cek($h, 'peran sesi', $r['sesi']['pengguna']['peran'] ?? null, 'admin');
    });

// ================================================================ WB-2 pesan_blokir()

$blokir = fn(string $status, int $sisa) => pesan_blokir(['status_akun' => $status, 'sisa_detik' => $sisa]);
kasus_wb($kasus, $UNIT, 'WB-2', 'WB-2-P1', 'Basis path', 'Akun diban', "status_akun=ban_permanen, sisa_detik=0", 'Akun Anda diblokir permanen.', [1, 2, 7],
    fn(&$h) => cek($h, 'kembali', $blokir('ban_permanen', 0), 'Akun Anda diblokir permanen.'));
kasus_wb($kasus, $UNIT, 'WB-2', 'WB-2-P2', 'Basis path', 'Suspend dengan sisa > 0', 'status_akun=suspend_sementara, sisa_detik=5400', 'Akun Anda disuspend. Sisa waktu: 1 jam 30 menit.', [1, 3, 4, 5, 7],
    fn(&$h) => cek($h, 'kembali', $blokir('suspend_sementara', 5400), 'Akun Anda disuspend. Sisa waktu: 1 jam 30 menit.'));
kasus_wb($kasus, $UNIT, 'WB-2', 'WB-2-P3', 'Basis path', 'Tidak diblokir', 'status_akun=aktif, sisa_detik=0', 'null (boleh masuk)', [1, 3, 4, 6, 7],
    fn(&$h) => cek($h, 'kembali', $blokir('aktif', 0), null));
foreach ([0 => null, 1 => '0 jam 1 menit', 59 => '0 jam 1 menit', 60 => '0 jam 1 menit', 61 => '0 jam 2 menit', 3600 => '1 jam 0 menit', 3601 => '1 jam 1 menit'] as $sisa => $teks_sisa) {
    $harap = $teks_sisa === null ? null : "Akun Anda disuspend. Sisa waktu: $teks_sisa.";
    kasus_wb($kasus, $UNIT, 'WB-2', "WB-2-B$sisa", 'BVA sisa_detik', "Batas sisa_detik = $sisa", "status_akun=suspend_sementara, sisa_detik=$sisa", $harap === null ? 'null' : $harap,
        $harap === null ? [1, 3, 4, 6, 7] : [1, 3, 4, 5, 7], fn(&$h) => cek($h, 'kembali', $blokir('suspend_sementara', $sisa), $harap));
}
kasus_wb($kasus, $UNIT, 'WB-2', 'WB-2-B-ban', 'BVA/prioritas', 'Ban sekaligus punya sisa suspend: cabang ban didahulukan', 'status_akun=ban_permanen, sisa_detik=3600', 'Akun Anda diblokir permanen.', [1, 2, 7],
    fn(&$h) => cek($h, 'kembali', $blokir('ban_permanen', 3600), 'Akun Anda diblokir permanen.'));
kasus_wb($kasus, $UNIT, 'WB-2', 'WB-2-DB', 'Integrasi', 'sisa_detik dari cari_pengguna() (MySQL) untuk akun suspend 1 jam', 'cari_pengguna(wb_suspend) -> pesan_blokir()',
    'Akun Anda disuspend. Sisa waktu: 1 jam 0 menit. (sisa 3541-3600 detik)', [1, 3, 4, 5, 7], function (&$h) use ($conn) {
        $u = cari_pengguna($conn, true, 'wb_suspend');
        cek_jika($h, 'sisa_detik', $u['sisa_detik'] > 3540 && $u['sisa_detik'] <= 3600, $u['sisa_detik']);
        cek($h, 'kembali', pesan_blokir($u), 'Akun Anda disuspend. Sisa waktu: 1 jam 0 menit.');
    });

// ================================================================ WB-3a proses_pesanan_merchant()  /  WB-3b periksa_alasan()

$status = fn(int $id) => n("SELECT status_pesanan FROM pesanan WHERE id_pesanan = $id");
$p_terima = pesanan_wb($W['wb_pelanggan'], $W['wb_merchant'], 'menunggu_merchant');
$p_tolak = pesanan_wb($W['wb_pelanggan'], $W['wb_merchant'], 'menunggu_merchant');
$p_multi = pesanan_wb($W['wb_pelanggan'], $W['wb_merchant'], 'menunggu_merchant');
$p_lain = pesanan_wb($W['wb_pelanggan'], $W['wb_merchant2'], 'menunggu_merchant');
$merchant = $saya('wb_merchant');

kasus_wb($kasus, $UNIT, 'WB-3a', 'WB-3a-P1', 'Basis path', 'Aksi tidak dikenal (pemanggilan langsung)', "aksi=hapus_pesanan, id_pesanan=$p_terima", "hasil('') (pesan kosong); status tidak berubah", [1, 2, 11],
    function (&$h) use ($conn, $merchant, $p_terima, $status) {
        cek($h, 'kembali', proses_pesanan_merchant($conn, $merchant, 'hapus_pesanan', ['id_pesanan' => $p_terima]), ['pesan' => '', 'tipe' => 'success', 'ke' => null]);
        cek($h, 'status', $status($p_terima), 'menunggu_merchant');
    });
kasus_wb($kasus, $UNIT, 'WB-3a', 'WB-3a-P2', 'Basis path', 'Terima berhasil', "aksi=terima_pesanan, id_pesanan=$p_terima (menunggu_merchant, milik wb_merchant)", "Pesanan #$p_terima diterima dan sedang diproses.; status diproses",
    [1, 3, 4, 7, 8, 9, 11], function (&$h) use ($conn, $merchant, $p_terima, $status) {
        cek($h, 'pesan', proses_pesanan_merchant($conn, $merchant, 'terima_pesanan', ['id_pesanan' => $p_terima])['pesan'], "Pesanan #$p_terima diterima dan sedang diproses.");
        cek($h, 'status', $status($p_terima), 'diproses');
    });
kasus_wb($kasus, $UNIT, 'WB-3a', 'WB-3a-P3', 'Basis path', 'Terima mengenai 0 baris (sudah diproses)', "aksi=terima_pesanan, id_pesanan=$p_terima (diproses)", 'Pesanan sudah diambil atau statusnya berubah.; status tetap diproses',
    [1, 3, 4, 7, 8, 10, 11], function (&$h) use ($conn, $merchant, $p_terima, $status) {
        cek($h, 'pesan', proses_pesanan_merchant($conn, $merchant, 'terima_pesanan', ['id_pesanan' => $p_terima])['pesan'], 'Pesanan sudah diambil atau statusnya berubah.');
        cek($h, 'status', $status($p_terima), 'diproses');
    });
kasus_wb($kasus, $UNIT, 'WB-3a', 'WB-3a-P4', 'Basis path', 'Tolak dengan alasan tidak sah (hanya spasi)', "aksi=tolak_pesanan, id_pesanan=$p_tolak, alasan=\"   \"", 'Alasan wajib diisi.; status tetap menunggu_merchant',
    [1, 3, 4, 5, 6, 11], function (&$h) use ($conn, $merchant, $p_tolak, $status) {
        cek($h, 'pesan', proses_pesanan_merchant($conn, $merchant, 'tolak_pesanan', ['id_pesanan' => $p_tolak, 'alasan' => '   '])['pesan'], 'Alasan wajib diisi.');
        cek($h, 'status', $status($p_tolak), 'menunggu_merchant');
    });
kasus_wb($kasus, $UNIT, 'WB-3a', 'WB-3a-P5', 'Basis path', 'Tolak berhasil', "aksi=tolak_pesanan, id_pesanan=$p_tolak, alasan=\"  Bahan habis  \"", "Pesanan #$p_tolak ditolak.; ditolak_merchant; alasan_batal = 'Bahan habis' (di-trim)",
    [1, 3, 4, 5, 7, 8, 9, 11], function (&$h) use ($conn, $merchant, $p_tolak) {
        cek($h, 'pesan', proses_pesanan_merchant($conn, $merchant, 'tolak_pesanan', ['id_pesanan' => $p_tolak, 'alasan' => '  Bahan habis  '])['pesan'], "Pesanan #$p_tolak ditolak.");
        cek($h, 'status & alasan', array_values(baris_sql($GLOBALS['conn'], "SELECT status_pesanan, alasan_batal FROM pesanan WHERE id_pesanan = $p_tolak")), ['ditolak_merchant', 'Bahan habis']);
    });
kasus_wb($kasus, $UNIT, 'WB-3a', 'WB-3a-B256', 'BVA multibyte', 'Tolak dengan alasan é x 256 (512 byte)', "aksi=tolak_pesanan, id_pesanan=$p_multi, alasan=é x 256", 'Alasan maksimal 255 karakter.; status tetap',
    [1, 3, 4, 5, 6, 11], function (&$h) use ($conn, $merchant, $p_multi, $status) {
        cek($h, 'pesan', proses_pesanan_merchant($conn, $merchant, 'tolak_pesanan', ['id_pesanan' => $p_multi, 'alasan' => str_repeat('é', 256)])['pesan'], 'Alasan maksimal 255 karakter.');
        cek($h, 'status', $status($p_multi), 'menunggu_merchant');
    });
kasus_wb($kasus, $UNIT, 'WB-3a', 'WB-3a-B255', 'BVA multibyte', 'Tolak dengan alasan é x 255 (510 byte) tersimpan utuh', "aksi=tolak_pesanan, id_pesanan=$p_multi, alasan=é x 255", "Pesanan #$p_multi ditolak.; CHAR_LENGTH(alasan_batal) = 255, tidak terpotong",
    [1, 3, 4, 5, 7, 8, 9, 11], function (&$h) use ($conn, $merchant, $p_multi) {
        cek($h, 'pesan', proses_pesanan_merchant($conn, $merchant, 'tolak_pesanan', ['id_pesanan' => $p_multi, 'alasan' => str_repeat('é', 255)])['pesan'], "Pesanan #$p_multi ditolak.");
        cek($h, 'alasan_batal tersimpan', n("SELECT alasan_batal FROM pesanan WHERE id_pesanan = $p_multi") === str_repeat('é', 255), true);
        cek($h, 'CHAR_LENGTH', (int) n("SELECT CHAR_LENGTH(alasan_batal) FROM pesanan WHERE id_pesanan = $p_multi"), 255);
    });
kasus_wb($kasus, $UNIT, 'WB-3a', 'WB-3a-X1', 'Basis path (pemilik)', 'Merchant lain menerima pesanan (WHERE id_merchant tidak cocok)', "aksi=terima_pesanan oleh wb_merchant, id_pesanan=$p_lain (milik wb_merchant2)",
    'Pesanan sudah diambil atau statusnya berubah.; status tetap', [1, 3, 4, 7, 8, 10, 11], function (&$h) use ($conn, $merchant, $p_lain, $status) {
        cek($h, 'pesan', proses_pesanan_merchant($conn, $merchant, 'terima_pesanan', ['id_pesanan' => $p_lain])['pesan'], 'Pesanan sudah diambil atau statusnya berubah.');
        cek($h, 'status', $status($p_lain), 'menunggu_merchant');
    });
kasus_wb($kasus, $UNIT, 'WB-3a', 'WB-3a-X2', 'Basis path (aksi lain)', 'Siap diambil pada pesanan diproses', "aksi=siap_diambil, id_pesanan=$p_terima (diproses)", "Pesanan #$p_terima siap diambil driver.; menunggu_driver",
    [1, 3, 4, 7, 8, 9, 11], function (&$h) use ($conn, $merchant, $p_terima, $status) {
        cek($h, 'pesan', proses_pesanan_merchant($conn, $merchant, 'siap_diambil', ['id_pesanan' => $p_terima])['pesan'], "Pesanan #$p_terima siap diambil driver.");
        cek($h, 'status', $status($p_terima), 'menunggu_driver');
    });

$alasan_galat = fn(string $p) => ['pesan' => $p, 'tipe' => 'danger', 'ke' => null];
kasus_wb($kasus, $UNIT, 'WB-3b', 'WB-3b-P1', 'Basis path', 'Alasan kosong', 'alasan=""', 'Alasan wajib diisi.', [1, 2, 6],
    fn(&$h) => cek($h, 'kembali', periksa_alasan(''), $alasan_galat('Alasan wajib diisi.')));
kasus_wb($kasus, $UNIT, 'WB-3b', 'WB-3b-P2', 'Basis path + BVA (256)', 'Alasan 256 karakter', 'alasan="a" x 256', 'Alasan maksimal 255 karakter.', [1, 3, 4, 6],
    fn(&$h) => cek($h, 'kembali', periksa_alasan(str_repeat('a', 256)), $alasan_galat('Alasan maksimal 255 karakter.')));
kasus_wb($kasus, $UNIT, 'WB-3b', 'WB-3b-P3', 'Basis path + BVA (255)', 'Alasan 255 karakter', 'alasan="a" x 255', 'null (sah)', [1, 3, 5, 6],
    fn(&$h) => cek($h, 'kembali', periksa_alasan(str_repeat('a', 255)), null));
kasus_wb($kasus, $UNIT, 'WB-3b', 'WB-3b-B1', 'BVA (min)', 'Alasan 1 karakter', 'alasan="a"', 'null (sah)', [1, 3, 5, 6],
    fn(&$h) => cek($h, 'kembali', periksa_alasan('a'), null));
kasus_wb($kasus, $UNIT, 'WB-3b', 'WB-3b-M255', 'BVA multibyte', 'é x 255 (strlen 510 byte)', 'alasan="é" x 255', 'null (sah, dihitung per karakter)', [1, 3, 5, 6],
    function (&$h) {
        cek($h, 'strlen / mb_strlen', [strlen(str_repeat('é', 255)), mb_strlen(str_repeat('é', 255))], [510, 255]);
        cek($h, 'kembali', periksa_alasan(str_repeat('é', 255)), null);
    });
kasus_wb($kasus, $UNIT, 'WB-3b', 'WB-3b-M256', 'BVA multibyte', 'é x 256', 'alasan="é" x 256', 'Alasan maksimal 255 karakter.', [1, 3, 4, 6],
    fn(&$h) => cek($h, 'kembali', periksa_alasan(str_repeat('é', 256)), $alasan_galat('Alasan maksimal 255 karakter.')));

// ================================================================ WB-4a checkout()  /  WB-4b hitung_total_harga()

$pelanggan = $saya('wb_pelanggan');
$jumlah_pesanan = fn() => (int) n('SELECT COUNT(*) FROM pesanan');
$jumlah_detail = fn() => (int) n('SELECT COUNT(*) FROM detail_pesanan');
$gagal_checkout = ['pesan' => 'Checkout gagal: ada menu yang habis.', 'tipe' => 'danger', 'ke' => null];
// Checkout yang harus gagal: kembalian = $gagal_checkout, tidak ada pesanan/detail baru (rollback), keranjang tetap.
$cek_rollback = function (array &$h, ?array $keranjang, ?array $saya_lain = null) use ($conn, $pelanggan, $jumlah_pesanan, $jumlah_detail, $gagal_checkout) {
    $_SESSION = $keranjang === null ? [] : ['keranjang' => $keranjang];
    [$p, $d] = [$jumlah_pesanan(), $jumlah_detail()];
    cek($h, 'kembali', checkout($conn, $saya_lain ?? $pelanggan, ['alamat' => 'Jl. White Box 4']), $gagal_checkout);
    cek($h, 'pesanan/detail baru', [$jumlah_pesanan() - $p, $jumlah_detail() - $d], [0, 0]);
    cek($h, 'keranjang tetap', $_SESSION['keranjang'] ?? null, $keranjang);
};

kasus_wb($kasus, $UNIT, 'WB-4a', 'WB-4a-P1', 'Basis path', 'Alamat kosong (spasi)', "alamat=\"  \", keranjang=[A=>1]", 'Alamat wajib diisi.; transaksi belum dimulai', [1, 2, 3, 17],
    function (&$h) use ($conn, $pelanggan, $M, $jumlah_pesanan) {
        $_SESSION = ['keranjang' => [$M['A'] => 1]];
        $p = $jumlah_pesanan();
        cek($h, 'kembali', checkout($conn, $pelanggan, ['alamat' => '  ']), ['pesan' => 'Alamat wajib diisi.', 'tipe' => 'danger', 'ke' => null]);
        cek($h, 'pesanan baru', $jumlah_pesanan() - $p, 0);
    });
kasus_wb($kasus, $UNIT, 'WB-4a', 'WB-4a-P2', 'Basis path + condition (C1 salah)', 'Keranjang kosong', 'alamat sah, $_SESSION tanpa keranjang', 'Checkout gagal: ada menu yang habis.; rollback',
    [1, 2, 4, 5, 10, 14, 16, 17], fn(&$h) => $cek_rollback($h, null));
kasus_wb($kasus, $UNIT, 'WB-4a', 'WB-4a-P3', 'Basis path + condition (C2 salah)', 'Keranjang berisi menu yang tidak ada di DB', 'keranjang=[A=>1, 999999=>1]', 'Checkout gagal: ada menu yang habis.; rollback',
    [1, 2, 4, 5, 6, 10, 14, 16, 17], fn(&$h) => $cek_rollback($h, [$M['A'] => 1, 999999 => 1]));
kasus_wb($kasus, $UNIT, 'WB-4a', 'WB-4a-P4', 'Basis path + condition (C3 salah)', 'Keranjang berisi dua merchant (session dimanipulasi)', 'keranjang=[A=>1 (wb_merchant), D=>1 (wb_merchant2)]', 'Checkout gagal: ada menu yang habis.; rollback',
    [1, 2, 4, 5, 6, 7, 10, 14, 16, 17], fn(&$h) => $cek_rollback($h, [$M['A'] => 1, $M['D'] => 1]));
kasus_wb($kasus, $UNIT, 'WB-4a', 'WB-4a-P5', 'Basis path + condition (C4 salah)', 'Ada menu habis', 'keranjang=[A=>1, C=>1 (habis)]', 'Checkout gagal: ada menu yang habis.; rollback',
    [1, 2, 4, 5, 6, 7, 8, 10, 14, 16, 17], fn(&$h) => $cek_rollback($h, [$M['A'] => 1, $M['C'] => 1]));
kasus_wb($kasus, $UNIT, 'WB-4a', 'WB-4a-P6', 'Basis path + condition (C5 salah)', 'INSERT pesanan gagal (id_pelanggan tidak ada -> FK gagal)', 'keranjang=[A=>1], $saya[id]=999999',
    'Checkout gagal: ada menu yang habis.; rollback', [1, 2, 4, 5, 6, 7, 8, 9, 10, 14, 16, 17],
    fn(&$h) => $cek_rollback($h, [$M['A'] => 1], ['id' => 999999, 'nama' => 'hantu', 'peran' => 'pelanggan']));
kasus_wb($kasus, $UNIT, 'WB-4a', 'WB-4a-P7', 'Basis path + condition (semua benar)', 'Checkout sukses, loop detail 2 kali', 'keranjang=[A=>2 (19000), B=>1 (3000)], alamat=Jl. White Box 7',
    "Pesanan dibuat...; ke=riwayat.php; total 41000; 2 detail; keranjang dikosongkan (commit)", [1, 2, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 12, 13, 12, 14, 15, 17],
    function (&$h) use ($conn, $pelanggan, $M, $jumlah_pesanan) {
        $_SESSION = ['keranjang' => [$M['A'] => 2, $M['B'] => 1], 'merchant_keranjang' => 0];
        $p = $jumlah_pesanan();
        $r = checkout($conn, $pelanggan, ['alamat' => 'Jl. White Box 7']);
        cek($h, 'kembali', $r, ['pesan' => 'Pesanan dibuat dan menunggu konfirmasi merchant. Anda masih bisa membatalkannya selama merchant belum menerima.', 'tipe' => 'success', 'ke' => 'riwayat.php']);
        $id = (int) n('SELECT MAX(id_pesanan) FROM pesanan');
        cek($h, 'pesanan baru', $jumlah_pesanan() - $p, 1);
        cek($h, 'status, total', array_values(baris_sql($conn, "SELECT status_pesanan, total_harga FROM pesanan WHERE id_pesanan = $id")), ['menunggu_merchant', '41000.00']);
        cek($h, 'baris detail', (int) n("SELECT COUNT(*) FROM detail_pesanan WHERE id_pesanan = $id"), 2);
        cek($h, '$_SESSION sesudah', $_SESSION, []);
    });
kasus_wb($kasus, $UNIT, 'WB-4a', 'WB-4a-P8', 'Basis path (loop, $ok salah)', 'INSERT detail gagal di dalam loop (jumlah 0 melanggar CHECK) -> rollback juga membatalkan INSERT pesanan',
    'keranjang=[A=>0] (session dimanipulasi)', 'Checkout gagal...; tidak ada pesanan maupun detail baru', [1, 2, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 12, 14, 16, 17],
    fn(&$h) => $cek_rollback($h, [$M['A'] => 0]));

$baris = fn(int $n) => array_map(fn($i) => ['id_menu' => $i, 'harga' => (string) (1000 * $i) . '.00', 'jumlah' => $i], range(1, $n));
kasus_wb($kasus, $UNIT, 'WB-4b', 'WB-4b-L0', 'Loop testing (lewati loop)', '0 item', '$baris = []', '[[], 0.0]', [1, 2, 4],
    fn(&$h) => cek($h, 'kembali', hitung_total_harga([]), [[], 0.0]));
kasus_wb($kasus, $UNIT, 'WB-4b', 'WB-4b-L1', 'Loop testing (1x)', '1 item', "[harga '19000.00' x jumlah 2]", 'subtotal 38000.0; total 38000.0', [1, 2, 3, 2, 4],
    fn(&$h) => cek($h, 'kembali', hitung_total_harga([['harga' => '19000.00', 'jumlah' => 2]]), [[['harga' => '19000.00', 'jumlah' => 2, 'subtotal' => 38000.0]], 38000.0]));
kasus_wb($kasus, $UNIT, 'WB-4b', 'WB-4b-L2', 'Loop testing (2x)', '2 item', "[19000 x 2, 3000 x 1]", 'subtotal 38000.0 & 3000.0; total 41000.0', [1, 2, 3, 2, 3, 2, 4],
    function (&$h) {
        [$b, $t] = hitung_total_harga([['harga' => '19000.00', 'jumlah' => 2], ['harga' => '3000.00', 'jumlah' => 1]]);
        cek($h, 'subtotal', array_column($b, 'subtotal'), [38000.0, 3000.0]);
        cek($h, 'total', $t, 41000.0);
    });
kasus_wb($kasus, $UNIT, 'WB-4b', 'WB-4b-L10', 'Loop testing (m = 10)', '10 item', 'item ke-i: harga 1000*i, jumlah i (i = 1..10)', 'subtotal ke-i = 1000*i^2; total 385000.0; urutan & kolom lain tetap',
    array_merge([1], array_merge(...array_fill(0, 10, [2, 3])), [2, 4]), function (&$h) use ($baris) {
        [$b, $t] = hitung_total_harga($baris(10));
        cek($h, 'subtotal', array_column($b, 'subtotal'), array_map(fn($i) => (float) (1000 * $i * $i), range(1, 10)));
        cek($h, 'urutan id_menu', array_column($b, 'id_menu'), range(1, 10));
        cek($h, 'total', $t, 385000.0);
    });

// ================================================================ WB-5 kelola_ulasan()

$p_selesai1 = pesanan_wb($W['wb_pelanggan'], $W['wb_merchant'], 'selesai');
$p_selesai2 = pesanan_wb($W['wb_pelanggan'], $W['wb_merchant'], 'selesai');
$rating = fn(int $id) => n("SELECT rating FROM pesanan WHERE id_pesanan = $id");
$ok_ulas = ['pesan' => 'Terima kasih atas ulasan Anda.', 'tipe' => 'success', 'ke' => null];
$gagal_ulas = ['pesan' => 'Ulasan tidak dapat disimpan.', 'tipe' => 'danger', 'ke' => null];

kasus_wb($kasus, $UNIT, 'WB-5', 'WB-5-P1', 'Condition (C1 salah)', 'Bukan pelanggan', "peran=merchant (wb_merchant), rating=3, id_pesanan=$p_selesai1", 'Ulasan tidak dapat disimpan.; rating tetap NULL',
    [1, 2, 6, 7, 9, 10], function (&$h) use ($conn, $saya, $p_selesai1, $rating, $gagal_ulas) {
        cek($h, 'kembali', kelola_ulasan($conn, $saya('wb_merchant'), ['id_pesanan' => $p_selesai1, 'rating' => '3']), $gagal_ulas);
        cek($h, 'rating', $rating($p_selesai1), null);
    });
kasus_wb($kasus, $UNIT, 'WB-5', 'WB-5-P2', 'Condition (C1 benar, C2 salah) + BVA', 'Rating 0', "pelanggan, rating=0, id_pesanan=$p_selesai1", 'Ulasan tidak dapat disimpan.', [1, 2, 3, 6, 7, 9, 10],
    function (&$h) use ($conn, $pelanggan, $p_selesai1, $rating, $gagal_ulas) {
        cek($h, 'kembali', kelola_ulasan($conn, $pelanggan, ['id_pesanan' => $p_selesai1, 'rating' => '0']), $gagal_ulas);
        cek($h, 'rating', $rating($p_selesai1), null);
    });
kasus_wb($kasus, $UNIT, 'WB-5', 'WB-5-P3', 'Condition (C2 benar, C3 salah) + BVA', 'Rating 6', "pelanggan, rating=6, id_pesanan=$p_selesai1", 'Ulasan tidak dapat disimpan.', [1, 2, 3, 4, 6, 7, 9, 10],
    function (&$h) use ($conn, $pelanggan, $p_selesai1, $rating, $gagal_ulas) {
        cek($h, 'kembali', kelola_ulasan($conn, $pelanggan, ['id_pesanan' => $p_selesai1, 'rating' => '6']), $gagal_ulas);
        cek($h, 'rating', $rating($p_selesai1), null);
    });
kasus_wb($kasus, $UNIT, 'WB-5', 'WB-5-P4', 'Condition (semua benar) + BVA', 'Rating 5 pada pesanan selesai', "pelanggan, rating=5, ulasan='  Enak  ', id_pesanan=$p_selesai1", 'Terima kasih atas ulasan Anda.; rating 5, ulasan "Enak"',
    [1, 2, 3, 4, 5, 7, 8, 10], function (&$h) use ($conn, $pelanggan, $p_selesai1, $ok_ulas) {
        cek($h, 'kembali', kelola_ulasan($conn, $pelanggan, ['id_pesanan' => $p_selesai1, 'rating' => '5', 'ulasan' => '  Enak  ']), $ok_ulas);
        cek($h, 'rating, ulasan', array_values(baris_sql($conn, "SELECT rating, ulasan FROM pesanan WHERE id_pesanan = $p_selesai1")), ['5', 'Enak']);
    });
kasus_wb($kasus, $UNIT, 'WB-5', 'WB-5-P5', 'Basis path (UPDATE 0 baris)', 'Semua kondisi benar tetapi pesanan sudah diulas', "pelanggan, rating=4, id_pesanan=$p_selesai1 (rating 5)", 'Ulasan tidak dapat disimpan.; rating tetap 5',
    [1, 2, 3, 4, 5, 7, 9, 10], function (&$h) use ($conn, $pelanggan, $p_selesai1, $rating, $gagal_ulas) {
        cek($h, 'kembali', kelola_ulasan($conn, $pelanggan, ['id_pesanan' => $p_selesai1, 'rating' => '4']), $gagal_ulas);
        cek($h, 'rating', $rating($p_selesai1), '5');
    });
kasus_wb($kasus, $UNIT, 'WB-5', 'WB-5-B1', 'BVA (min sah)', 'Rating 1 pada pesanan selesai lain', "pelanggan, rating=1, id_pesanan=$p_selesai2", 'Terima kasih atas ulasan Anda.; rating 1', [1, 2, 3, 4, 5, 7, 8, 10],
    function (&$h) use ($conn, $pelanggan, $p_selesai2, $rating, $ok_ulas) {
        cek($h, 'kembali', kelola_ulasan($conn, $pelanggan, ['id_pesanan' => $p_selesai2, 'rating' => '1']), $ok_ulas);
        cek($h, 'rating', $rating($p_selesai2), '1');
    });
kasus_wb($kasus, $UNIT, 'WB-5', 'WB-5-K1', 'Condition (C2 salah, input non-angka)', 'Rating "abc" (di-cast menjadi 0)', "pelanggan, rating='abc', id_pesanan=$p_selesai2", 'Ulasan tidak dapat disimpan.', [1, 2, 3, 6, 7, 9, 10],
    fn(&$h) => cek($h, 'kembali', kelola_ulasan($conn, $pelanggan, ['id_pesanan' => $p_selesai2, 'rating' => 'abc']), $gagal_ulas));

// ================================================================ WB-6 verifikasi_laporan()

$st_laporan = fn(int $id) => n("SELECT status_laporan FROM laporan WHERE id_laporan = $id");
$st_akun = fn(string $u) => n("SELECT status_akun FROM pengguna WHERE id_pengguna = {$W[$u]}");
$gagal_lap = ['pesan' => 'Laporan tidak ditemukan atau sudah diproses.', 'tipe' => 'danger', 'ke' => null];
$l_tolak = laporan_wb($W['wb_pelanggan'], $W['wb_driver']);
$l_suspend = laporan_wb($W['wb_pelanggan'], $W['wb_merchant2']);
$l_admin = laporan_wb($W['wb_pelanggan'], $W['wb_admin']); // tidak bisa lewat form (BB-41), dibuat langsung
$l_gagal = laporan_wb($W['wb_pelanggan'], $W['wb_driver']);
$l_ban = laporan_wb($W['wb_merchant'], $W['wb_suspend']);

kasus_wb($kasus, $UNIT, 'WB-6', 'WB-6-P1', 'Basis path + condition (C1 salah)', 'Laporan tidak ada', 'aksi=suspend, id_laporan=999999', 'Laporan tidak ditemukan atau sudah diproses.', [1, 2, 5, 13, 15, 16],
    fn(&$h) => cek($h, 'kembali', verifikasi_laporan($conn, 'suspend', 999999, 1), $gagal_lap));
kasus_wb($kasus, $UNIT, 'WB-6', 'WB-6-P2', 'Basis path + condition (C1 benar, C2 benar)', 'Tolak laporan', "aksi=tolak_laporan, id_laporan=$l_tolak (terlapor wb_driver)", 'Laporan ditolak.; status ditolak; wb_driver tetap aktif (commit)',
    [1, 2, 3, 5, 6, 8, 9, 10, 11, 13, 14, 16], function (&$h) use ($conn, $l_tolak, $st_laporan, $st_akun) {
        cek($h, 'kembali', verifikasi_laporan($conn, 'tolak_laporan', $l_tolak, 1), ['pesan' => 'Laporan ditolak.', 'tipe' => 'success', 'ke' => null]);
        cek($h, 'status laporan', $st_laporan($l_tolak), 'ditolak');
        cek($h, 'status wb_driver', $st_akun('wb_driver'), 'aktif');
    });
kasus_wb($kasus, $UNIT, 'WB-6', 'WB-6-P3', 'Basis path + condition (C2 salah, C3 benar)', 'Suspend terlapor biasa 2 jam', "aksi=suspend, id_laporan=$l_suspend (terlapor wb_merchant2), jam=2",
    'Laporan disetujui, akun terlapor disuspend.; suspend_sementara ~7200 detik; laporan diverifikasi (commit)', [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 13, 14, 16],
    function (&$h) use ($conn, $l_suspend, $st_laporan, $W) {
        cek($h, 'kembali', verifikasi_laporan($conn, 'suspend', $l_suspend, 2), ['pesan' => 'Laporan disetujui, akun terlapor disuspend.', 'tipe' => 'success', 'ke' => null]);
        $u = baris_sql($conn, "SELECT status_akun, TIMESTAMPDIFF(SECOND, NOW(), suspend_sampai) AS sisa FROM pengguna WHERE id_pengguna = {$W['wb_merchant2']}");
        cek($h, 'status_akun', $u['status_akun'], 'suspend_sementara');
        cek_jika($h, 'sisa detik', $u['sisa'] > 7100 && $u['sisa'] <= 7200, $u['sisa']);
        cek($h, 'status laporan', $st_laporan($l_suspend), 'diverifikasi');
    });
kasus_wb($kasus, $UNIT, 'WB-6', 'WB-6-P4', 'Basis path + condition (C2 salah, C3 salah)', 'Sanksi terhadap admin ditolak', "aksi=ban, id_laporan=$l_admin (terlapor wb_admin)", 'Laporan tidak ditemukan atau sudah diproses.; admin tetap aktif; laporan tetap menunggu',
    [1, 2, 3, 4, 5, 13, 15, 16], function (&$h) use ($conn, $l_admin, $st_laporan, $st_akun, $gagal_lap) {
        cek($h, 'kembali', verifikasi_laporan($conn, 'ban', $l_admin, 1), $gagal_lap);
        cek($h, 'status wb_admin', $st_akun('wb_admin'), 'aktif');
        cek($h, 'status laporan', $st_laporan($l_admin), 'menunggu');
    });
kasus_wb($kasus, $UNIT, 'WB-6', 'WB-6-P6', 'Basis path (injeksi kesalahan)', 'ubah_sanksi() gagal di dalam transaksi -> rollback', "SET SESSION TRANSACTION READ ONLY; aksi=suspend, id_laporan=$l_gagal (terlapor wb_driver)",
    'Laporan tidak ditemukan atau sudah diproses.; wb_driver tetap aktif; laporan tetap menunggu', [1, 2, 3, 4, 5, 6, 7, 8, 10, 12, 13, 15, 16],
    function (&$h) use ($conn, $l_gagal, $st_laporan, $st_akun, $gagal_lap) {
        q('SET SESSION TRANSACTION READ ONLY');
        $r = verifikasi_laporan($conn, 'suspend', $l_gagal, 1);
        q('SET SESSION TRANSACTION READ WRITE');
        cek($h, 'kembali', $r, $gagal_lap);
        cek($h, 'status wb_driver', $st_akun('wb_driver'), 'aktif');
        cek($h, 'status laporan', $st_laporan($l_gagal), 'menunggu');
    });
kasus_wb($kasus, $UNIT, 'WB-6', 'WB-6-P7', 'Basis path (injeksi kesalahan)', 'UPDATE laporan gagal saat tolak -> rollback', "SET SESSION TRANSACTION READ ONLY; aksi=tolak_laporan, id_laporan=$l_gagal",
    'Laporan tidak ditemukan atau sudah diproses.; laporan tetap menunggu', [1, 2, 3, 5, 6, 8, 9, 10, 12, 13, 15, 16],
    function (&$h) use ($conn, $l_gagal, $st_laporan, $gagal_lap) {
        q('SET SESSION TRANSACTION READ ONLY');
        $r = verifikasi_laporan($conn, 'tolak_laporan', $l_gagal, 1);
        q('SET SESSION TRANSACTION READ WRITE');
        cek($h, 'kembali', $r, $gagal_lap);
        cek($h, 'status laporan', $st_laporan($l_gagal), 'menunggu');
    });
kasus_wb($kasus, $UNIT, 'WB-6', 'WB-6-K1', 'Condition (C1 benar, C2 benar; C3 tidak dievaluasi)', 'Tolak laporan terhadap admin tetap boleh', "aksi=tolak_laporan, id_laporan=$l_admin (terlapor wb_admin)", 'Laporan ditolak.; status ditolak',
    [1, 2, 3, 5, 6, 8, 9, 10, 11, 13, 14, 16], function (&$h) use ($conn, $l_admin, $st_laporan) {
        cek($h, 'kembali', verifikasi_laporan($conn, 'tolak_laporan', $l_admin, 1), ['pesan' => 'Laporan ditolak.', 'tipe' => 'success', 'ke' => null]);
        cek($h, 'status laporan', $st_laporan($l_admin), 'ditolak');
    });
kasus_wb($kasus, $UNIT, 'WB-6', 'WB-6-K2', 'Condition (aksi ban)', 'Ban terlapor biasa', "aksi=ban, id_laporan=$l_ban (terlapor wb_suspend)", 'Laporan disetujui, akun terlapor diban permanen.; ban_permanen, suspend_sampai NULL',
    [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 13, 14, 16], function (&$h) use ($conn, $l_ban, $W) {
        cek($h, 'kembali', verifikasi_laporan($conn, 'ban', $l_ban, 1), ['pesan' => 'Laporan disetujui, akun terlapor diban permanen.', 'tipe' => 'success', 'ke' => null]);
        cek($h, 'status, suspend_sampai', array_values(baris_sql($conn, "SELECT status_akun, suspend_sampai FROM pengguna WHERE id_pengguna = {$W['wb_suspend']}")), ['ban_permanen', null]);
    });
kasus_wb($kasus, $UNIT, 'WB-6', 'WB-6-K3', 'Condition (C1 salah: sudah diproses)', 'Laporan yang sudah diproses diverifikasi lagi', "aksi=ban, id_laporan=$l_suspend (diverifikasi)", 'Laporan tidak ditemukan atau sudah diproses.; wb_merchant2 tetap suspend_sementara',
    [1, 2, 5, 13, 15, 16], function (&$h) use ($conn, $l_suspend, $st_akun, $gagal_lap) {
        cek($h, 'kembali', verifikasi_laporan($conn, 'ban', $l_suspend, 1), $gagal_lap);
        cek($h, 'status wb_merchant2', $st_akun('wb_merchant2'), 'suspend_sementara');
    });

restore_error_handler();

// ---------------------------------------------------------------- analisis graf & cakupan

// Rank vektor edge dari jalur-jalur (eliminasi Gauss) = jumlah jalur yang independen linear.
function rank_jalur(array $jalur_edge, array $edge): int
{
    $indeks = array_flip($edge);
    $m = [];
    foreach ($jalur_edge as $je) {
        $v = array_fill(0, count($edge), 0.0);
        foreach ($je as $e) {
            $v[$indeks[$e]] += 1.0;
        }
        $m[] = $v;
    }
    $rank = 0;
    $kolom = count($edge);
    for ($c = 0; $c < $kolom && $rank < count($m); $c++) {
        $pivot = null;
        for ($r = $rank; $r < count($m); $r++) {
            if (abs($m[$r][$c]) > 1e-9) {
                $pivot = $r;
                break;
            }
        }
        if ($pivot === null) {
            continue;
        }
        [$m[$rank], $m[$pivot]] = [$m[$pivot], $m[$rank]];
        for ($r = 0; $r < count($m); $r++) {
            if ($r !== $rank && abs($m[$r][$c]) > 1e-9) {
                $f = $m[$r][$c] / $m[$rank][$c];
                for ($k = 0; $k < $kolom; $k++) {
                    $m[$r][$k] -= $f * $m[$rank][$k];
                }
            }
        }
        $rank++;
    }
    return $rank;
}

$unit_hasil = [];
foreach ($UNIT as $kode => $u) {
    $edge = array_map(fn($e) => "{$e[0]}-{$e[1]}", $u['edge']);
    $N = count($u['node']);
    $E = count($edge);
    $P = count($u['predikat']);
    $cabang = array_values(array_filter($edge, fn($e) => in_array((int) explode('-', $e)[0], $u['predikat'], true)));
    $milik = array_values(array_filter($kasus, fn($k) => $k['unit'] === $kode));
    $lulus = array_filter($milik, fn($k) => $k['status'] === 'LULUS');
    $edge_kena = array_values(array_unique(array_merge(...array_map(fn($k) => $k['edge_tercakup'], $lulus ?: [['edge_tercakup' => []]]))));
    $node_kena = array_values(array_unique(array_merge(...array_map(fn($k) => $k['node_tercakup'], $lulus ?: [['node_tercakup' => []]]))));
    $jalur_unik = array_values(array_unique(array_map(fn($k) => $k['jalur'], $milik)));
    $rank = rank_jalur(array_map(function ($j) {
        $n = explode('-', $j);
        $e = [];
        for ($i = 1; $i < count($n); $i++) {
            $e[] = $n[$i - 1] . '-' . $n[$i];
        }
        return $e;
    }, $jalur_unik), $edge);
    $unit_hasil[$kode] = $u + [
        'N' => $N, 'E' => $E, 'P' => $P, 'vg_edge' => $E - $N + 2, 'vg_predikat' => $P + 1,
        'jalur_unik_dijalankan' => count($jalur_unik), 'rank_jalur' => $rank,
        'cakupan_node' => count(array_intersect($node_kena, array_keys($u['node']))) . '/' . $N,
        'cakupan_edge' => count(array_intersect($edge_kena, $edge)) . '/' . $E,
        'cakupan_cabang' => count(array_intersect($edge_kena, $cabang)) . '/' . count($cabang),
        'persen_cabang' => round(100 * count(array_intersect($edge_kena, $cabang)) / max(1, count($cabang)), 1),
        'cabang' => $cabang,
        'edge_belum' => array_values(array_diff($edge, $edge_kena)),
    ];
    printf("%-6s %-26s N=%-2d E=%-2d P=%d V(G)=%d/%d  jalur=%d rank=%d  edge %s  cabang %s (%.1f%%)\n", $kode, $u['fungsi'], $N, $E, $P, $E - $N + 2, $P + 1,
        count($jalur_unik), $rank, $unit_hasil[$kode]['cakupan_edge'], $unit_hasil[$kode]['cakupan_cabang'], $unit_hasil[$kode]['persen_cabang']);
}

$lulus = count(array_filter($kasus, fn($k) => $k['status'] === 'LULUS'));
$log_err = folder_kerja() . DIRECTORY_SEPARATOR . 'whitebox_error_log.txt';
tulis_json(folder_hasil() . '/hasil_whitebox.json', [
    'jenis'      => 'white box',
    'mulai'      => $mulai_uji,
    'selesai'    => date('Y-m-d H:i:s'),
    'commit'     => $siap['commit'],
    'lingkungan' => info_lingkungan(),
    'ringkasan'  => ['total' => count($kasus), 'lulus' => $lulus, 'gagal' => count($kasus) - $lulus],
    'peringatan_php' => $peringatan_php,
    'error_log_kueri' => is_file($log_err) ? array_values(array_filter(array_map('trim', file($log_err)))) : [],
    'unit'       => $unit_hasil,
    'kasus'      => $kasus,
]);
printf("\nWhite box: %d test case, %d LULUS, %d GAGAL. Peringatan PHP: %d\n", count($kasus), $lulus, count($kasus) - $lulus, count($peringatan_php));
