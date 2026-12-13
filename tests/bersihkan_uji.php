<?php
declare(strict_types=1);

// Membersihkan lingkungan uji: hentikan php -S, DROP DATABASE antarrasa_uji, hapus folder sementara,
// lalu bandingkan jumlah baris antarrasa_db dengan catatan sebelum uji.
// Jalankan: C:\xampp\php\php.exe tests\bersihkan_uji.php

require __DIR__ . '/lib_uji.php';

foreach ([PORT_UJI, PORT_UJI_KEDUA] as $port) {
    echo "Server :$port " . (hentikan_server($port) ? 'dihentikan' : 'tidak berjalan') . "\n";
}

// Simpan log PHP server (warning/notice/deprecated) sebagai bukti sebelum folder sementara dihapus.
$log = is_file(berkas_log_php()) ? (string) file_get_contents(berkas_log_php()) : '';
file_put_contents(folder_hasil() . '/log_php_server.txt', $log === '' ? "(kosong: tidak ada warning/notice/deprecated/error PHP)\n" : $log);
echo 'Log PHP server: ' . ($log === '' ? 'kosong' : substr_count($log, "\n") . ' baris') . "\n";

$conn = koneksi_mysql();
mysqli_query($conn, 'DROP DATABASE IF EXISTS ' . DB_UJI);
$masih_ada = (int) nilai_sql($conn, "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '" . DB_UJI . "'");
echo DB_UJI . ($masih_ada ? ' MASIH ADA' : ' dihapus') . "\n";

usleep(500000); // beri waktu proses server melepas berkas
hapus_folder(folder_kerja());
echo 'Folder sementara ' . (is_dir(folder_kerja()) ? 'masih ada' : 'dihapus') . "\n";
@rmdir(folder_kerja());

$catatan = baca_json(folder_hasil() . '/baris_asli.json') ?? [];
$sesudah = hitung_baris_tabel($conn, DB_ASLI);
$sama = isset($catatan['sebelum']) && $catatan['sebelum'] === $sesudah;
$catatan += ['sebelum' => null];
$catatan['sesudah'] = $sesudah;
$catatan['waktu_sesudah'] = date('Y-m-d H:i:s');
$catatan['sama'] = $sama;
$catatan['db_uji_dihapus'] = !$masih_ada;
tulis_json(folder_hasil() . '/baris_asli.json', $catatan);
echo "antarrasa_db (sesudah): " . json_encode($sesudah) . ' => ' . ($sama ? 'SAMA dengan sebelum uji' : 'BERBEDA!') . "\n";
exit($sama ? 0 : 1);
