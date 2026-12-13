<?php
declare(strict_types=1);

// Menyiapkan lingkungan uji yang terpisah dari data asli:
// 1) catat jumlah baris antarrasa_db; 2) buat ulang antarrasa_uji dari database/antarrasa.sql;
// 3) salin kode (git archive HEAD) ke folder sementara dengan config/database.php -> antarrasa_uji;
// 4) nyalakan php -S di 127.0.0.1:8099 (dan :8100 untuk uji konkurensi);
// 5) buat 7 akun data awal lewat form register.php (akun pertama otomatis admin).
// Jalankan: C:\xampp\php\php.exe tests\siapkan_uji.php

require __DIR__ . '/lib_uji.php';

if (PHP_SAPI !== 'cli' || !extension_loaded('curl') || !class_exists('PharData')) {
    fwrite(STDERR, "Butuh PHP CLI dengan ekstensi curl dan phar.\n");
    exit(1);
}

// 1) Data asli: hanya dibaca (SELECT COUNT).
$conn = koneksi_mysql();
$asli = hitung_baris_tabel($conn, DB_ASLI);
tulis_json(folder_hasil() . '/baris_asli.json', ['sebelum' => $asli, 'waktu_sebelum' => date('Y-m-d H:i:s')]);
echo "antarrasa_db (sebelum): " . json_encode($asli) . "\n";

// Bersihkan sisa uji sebelumnya.
hentikan_server(PORT_UJI);
hentikan_server(PORT_UJI_KEDUA);
hapus_folder(folder_kerja());
folder_kerja();

// 2) Database uji dari skrip instalasi; nama database diganti agar tidak menyentuh antarrasa_db.
$sql = (string) file_get_contents(folder_proyek() . '/database/antarrasa.sql');
$jumlah_ganti = 0;
$sql = str_replace(DB_ASLI, DB_UJI, $sql, $jumlah_ganti);
if ($jumlah_ganti < 2 || str_contains($sql, DB_ASLI)) {
    fwrite(STDERR, "Gagal mengganti nama database di antarrasa.sql.\n");
    exit(1);
}
mysqli_query($conn, 'DROP DATABASE IF EXISTS ' . DB_UJI);
if (!mysqli_multi_query($conn, $sql)) {
    fwrite(STDERR, 'Impor gagal: ' . mysqli_error($conn) . "\n");
    exit(1);
}
do {
    if ($r = mysqli_store_result($conn)) {
        mysqli_free_result($r);
    }
} while (mysqli_more_results($conn) && mysqli_next_result($conn));
if (mysqli_errno($conn)) {
    fwrite(STDERR, 'Impor gagal: ' . mysqli_error($conn) . "\n");
    exit(1);
}
$tabel = array_column(semua_sql($conn, "SELECT table_name AS t FROM information_schema.tables WHERE table_schema = '" . DB_UJI . "' ORDER BY 1"), 't');
echo DB_UJI . " dibuat: " . implode(', ', $tabel) . "\n";

// 3) Salinan kode dari commit HEAD (bukan working tree) di folder sementara.
$tar = folder_kerja() . DIRECTORY_SEPARATOR . 'head.tar';
$commit = trim((string) shell_exec('git -C ' . escapeshellarg(folder_proyek()) . ' rev-parse --short HEAD'));
exec('git -C ' . escapeshellarg(folder_proyek()) . ' archive --format=tar -o ' . escapeshellarg($tar) . ' HEAD', $keluaran, $kode);
if ($kode !== 0) {
    fwrite(STDERR, "git archive gagal.\n");
    exit(1);
}
(new PharData($tar))->extractTo(folder_salinan(), null, true);
unlink($tar);
hapus_folder(folder_salinan() . '/tests'); // alat uji tidak ikut disajikan server
$config = str_replace("'" . DB_ASLI . "'", "'" . DB_UJI . "'", (string) file_get_contents(folder_salinan() . '/config/database.example.php'));
file_put_contents(folder_salinan() . '/config/database.php', $config);
if (!is_dir(folder_salinan() . '/uploads/menu')) {
    mkdir(folder_salinan() . '/uploads/menu', 0777, true);
}
echo "Salinan kode (HEAD $commit): " . folder_salinan() . "\n";

// 4) Server uji.
@unlink(berkas_log_php());
$pid1 = nyalakan_server(PORT_UJI);
$pid2 = nyalakan_server(PORT_UJI_KEDUA);
echo "php -S menyala: " . HOST_UJI . ':' . PORT_UJI . " (PID $pid1), " . HOST_UJI . ':' . PORT_UJI_KEDUA . " (PID $pid2)\n";

// 5) Data awal lewat form register.php (bukan INSERT langsung).
$akun = [];
$uji = koneksi_mysql(DB_UJI);
foreach (AKUN_UJI as $username => [$nama, $peran]) {
    hapus_jar($username);
    $token = csrf($username, 'register.php', true);
    $r = http_minta($username, 'POST', 'register.php', [
        'csrf' => $token, 'nama' => $nama, 'username' => $username, 'peran' => $peran,
        'password' => SANDI_UJI, 'konfirmasi' => SANDI_UJI,
    ]);
    $db = baris_sql($uji, "SELECT id_pengguna, peran, status_akun FROM pengguna WHERE username = '$username'");
    $akun[$username] = ['peran_diminta' => $peran, 'kode' => $r['kode'], 'lokasi' => $r['lokasi'], 'id' => (int) ($db['id_pengguna'] ?? 0), 'peran_db' => $db['peran'] ?? null];
    printf("  daftar %-14s -> HTTP %d %s, peran di DB: %s\n", $username, $r['kode'], $r['lokasi'] ?? '-', $db['peran'] ?? '(tidak tersimpan)');
    if (!$db) {
        fwrite(STDERR, "Pendaftaran $username gagal: " . (ambil_alert($r['badan'])['pesan'] ?? '?') . "\n");
        exit(1);
    }
}

tulis_json(folder_hasil() . '/siapkan.json', [
    'waktu'    => date('Y-m-d H:i:s'),
    'commit'   => $commit,
    'salinan'  => folder_salinan(),
    'server'   => [PORT_UJI => $pid1, PORT_UJI_KEDUA => $pid2],
    'tabel'    => $tabel,
    'akun'     => $akun,
    'lingkungan' => info_lingkungan(),
]);
echo "Siap. Lanjutkan dengan tests\\uji_blackbox.php dan tests\\uji_whitebox.php.\n";
