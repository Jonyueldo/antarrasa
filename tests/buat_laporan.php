<?php
declare(strict_types=1);

// Menyusun tests/hasil/HASIL_PENGUJIAN.md dari hasil_blackbox.json, hasil_whitebox.json, baris_asli.json,
// dan hasil putaran 1 (sebelum perbaikan defect) di tests/hasil/putaran1/.
// Jalankan setelah bersihkan_uji.php: C:\xampp\php\php.exe tests\buat_laporan.php

require __DIR__ . '/lib_uji.php';

$bb = baca_json(folder_hasil() . '/hasil_blackbox.json');
$wb = baca_json(folder_hasil() . '/hasil_whitebox.json');
$asli = baca_json(folder_hasil() . '/baris_asli.json');
$bb1 = baca_json(folder_hasil() . '/putaran1/hasil_blackbox.json');
$wb1 = baca_json(folder_hasil() . '/putaran1/hasil_whitebox.json');
$siap = baca_json(folder_hasil() . '/siapkan.json');
if (!$bb || !$wb || !$asli) {
    fwrite(STDERR, "Hasil uji belum lengkap. Jalankan siapkan_uji, uji_blackbox, uji_whitebox, dan bersihkan_uji dulu.\n");
    exit(1);
}

const NAMA_UC = [
    'UC-01' => 'Registrasi akun', 'UC-02' => 'Login per peran', 'UC-03' => 'Kelola menu (merchant)', 'UC-04' => 'Moderasi menu (admin)',
    'UC-05' => 'Lihat katalog', 'UC-06' => 'Kelola keranjang', 'UC-07' => 'Checkout pesanan', 'UC-08' => 'Hitung total harga',
    'UC-09' => 'Lihat riwayat pesanan', 'UC-10' => 'Kelola pengantaran (driver)', 'UC-11' => 'Lacak pengantaran', 'UC-12' => 'Beri rating & ulasan',
    'UC-13' => 'Laporkan akun', 'UC-14' => 'Verifikasi laporan', 'UC-15' => 'Sanksi suspend/ban', 'UC-16' => 'Kelola akun (pulihkan/hapus)',
    'UC-17' => 'Proses pesanan masuk (merchant)', 'UC-18' => 'Batalkan pesanan (pelanggan)',
];

function sel(mixed $v): string
{
    $t = is_array($v) ? implode('; ', array_map(fn($x) => is_scalar($x) ? (string) $x : json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $v)) : (string) $v;
    $t = str_replace(["\r", "\n", '|'], [' ', ' ', '\\|'], $t);
    return preg_replace(['/(<\/?[a-z][^>]*>)/i', '/(&lt;\S*?&gt;)/'], '`$1`', $t);
}

function status_ikon(string $s): string
{
    return $s === 'LULUS' ? '✅ LULUS' : '❌ GAGAL';
}

// "UC-07/08" -> [UC-07, UC-08]; "UC-02, UC-15" -> [UC-02, UC-15]
function daftar_uc(string $uc): array
{
    $hasil = [];
    foreach (preg_split('/\s*,\s*/', $uc) as $bagian) {
        if (preg_match('/^UC-(\d{2})((?:\/\d{2})*)$/', $bagian, $m)) {
            $hasil[] = 'UC-' . $m[1];
            foreach (array_filter(explode('/', $m[2])) as $n) {
                $hasil[] = 'UC-' . $n;
            }
        }
    }
    return $hasil;
}

function commit_defect(string $id): string
{
    return trim((string) shell_exec('git -C ' . escapeshellarg(folder_proyek()) . ' log --format=%h -1 --grep=' . escapeshellarg("^$id:")));
}

$L = $bb['lingkungan'];
$md = [];
$md[] = '# Hasil Pengujian AntarRasa — Minggu 13 (Software Testing and Validation)';
$md[] = '';
$md[] = '> Berkas ini disusun oleh `tests/buat_laporan.php` dari `hasil_blackbox.json`, `hasil_whitebox.json`, dan `baris_asli.json`. '
    . 'Bagian naratif (defect dan "Belum diuji") ditulis di skrip tersebut. Cara menjalankan ulang ada di [`tests/README.md`](../README.md).';
$md[] = '';

// ---------------------------------------------------------------- 1. Lingkungan
$md[] = '## 1. Lingkungan uji';
$md[] = '';
$md[] = '| Komponen | Nilai |';
$md[] = '|---|---|';
$md[] = "| OS | {$L['os']} |";
$md[] = "| PHP | {$L['php']}, CLI `C:\\xampp\\php\\php.exe` + `php-cgi.exe` (proses anak white box) |";
$md[] = "| Server web uji | `php -S 127.0.0.1:8099` dan `:8100` (docroot = salinan `git archive HEAD`, `error_reporting=-1`, log ke berkas) |";
$md[] = "| Database | {$L['mariadb']} (XAMPP), database terpisah `antarrasa_uji` dari `database/antarrasa.sql`; `sql_mode` = `{$L['sql_mode']}` |";
$md[] = "| curl | {$L['curl']} (ekstensi PHP curl, satu cookie jar per pengguna) |";
$md[] = "| Commit yang diuji | `{$bb['commit']}` (putaran akhir)" . ($bb1 ? "; putaran 1: `{$bb1['commit']}`" : '') . ' |';
$md[] = "| Waktu uji (WIB) | black box {$bb['mulai']} – {$bb['selesai']}; white box {$wb['mulai']} – {$wb['selesai']}" . ($bb1 ? "; putaran 1 black box {$bb1['mulai']}" : '') . ' |';
$md[] = '';

// ---------------------------------------------------------------- 2. Black box
$md[] = '## 2. Black box';
$md[] = '';
$md[] = "Putaran akhir: **{$bb['ringkasan']['lulus']} / {$bb['ringkasan']['total']} lulus**. Log PHP server: " . ($bb['log_php_server'] ? count($bb['log_php_server']) . ' baris' : '**kosong** (tidak ada warning/notice/deprecated)') . '.';
$md[] = '';
$md[] = '| ID | UC | Teknik | Skenario | Input | Expected | Actual | Status |';
$md[] = '|---|---|---|---|---|---|---|---|';
$catatan = [];
foreach ($bb['kasus'] as $k) {
    $md[] = '| ' . implode(' | ', [$k['id'], $k['uc'], sel($k['teknik']), sel($k['skenario']), sel($k['input']), sel($k['expected']), sel($k['actual']), status_ikon($k['status'])]) . ' |';
    if (!empty($k['catatan'])) {
        $catatan[] = "- **{$k['id']}**: " . sel($k['catatan']);
    }
}
$md[] = '';
if ($catatan) {
    $md[] = 'Catatan per test case (perbedaan teks pesan dengan rencana uji ditulis apa adanya dari kode; ini **bukan** defect):';
    $md[] = '';
    array_push($md, ...$catatan);
    $md[] = '';
}
$bb36 = array_values(array_filter($bb['kasus'], fn($k) => $k['id'] === 'BB-36'))[0] ?? null;
if ($bb36 && !empty($bb36['rincian'])) {
    $md[] = '<details><summary>Rincian BB-36 (pesanan:pemenang tiap ulangan)</summary>';
    $md[] = '';
    $md[] = implode(', ', $bb36['rincian']);
    $md[] = '';
    $md[] = '</details>';
    $md[] = '';
}
if ($bb1) {
    $md[] = '### Putaran 1 (sebelum perbaikan DEF-02) vs putaran akhir';
    $md[] = '';
    $md[] = "Putaran 1: {$bb1['ringkasan']['lulus']} / {$bb1['ringkasan']['total']} lulus (commit `{$bb1['commit']}`). Putaran akhir: {$bb['ringkasan']['lulus']} / {$bb['ringkasan']['total']} lulus (commit `{$bb['commit']}`). "
        . 'Test yang statusnya berubah:';
    $md[] = '';
    $md[] = '| ID | Putaran 1 | Actual putaran 1 | Putaran akhir |';
    $md[] = '|---|---|---|---|';
    $akhir = array_column($bb['kasus'], null, 'id');
    foreach ($bb1['kasus'] as $k) {
        if (($akhir[$k['id']]['status'] ?? null) !== $k['status']) {
            $md[] = "| {$k['id']} | " . status_ikon($k['status']) . ' | ' . sel($k['actual']) . ' | ' . status_ikon($akhir[$k['id']]['status']) . ' |';
        }
    }
    $md[] = '';
}

// ---------------------------------------------------------------- 3. White box
$md[] = '## 3. White box';
$md[] = '';
$md[] = "Putaran akhir: **{$wb['ringkasan']['lulus']} / {$wb['ringkasan']['total']} lulus**" . ($wb1 ? " (putaran 1: {$wb1['ringkasan']['lulus']} / {$wb1['ringkasan']['total']})" : '')
    . '. Peringatan PHP selama pemanggilan langsung: ' . count($wb['peringatan_php']) . '.';
$md[] = '';
$md[] = 'Cara membaca: setiap node diberi nomor dan dipetakan ke baris kode. Kondisi majemuk yang dievaluasi short-circuit dipecah menjadi satu node per kondisi sederhana. '
    . 'P = jumlah node predikat (keluaran 2 cabang). Jalur yang dijalankan dicek independensinya dengan eliminasi Gauss atas vektor edge (kolom "rank"). '
    . 'Cakupan cabang dihitung dari daftar edge yang keluar dari node predikat dan dilewati test yang LULUS.';
$md[] = '';
if ($wb['error_log_kueri']) {
    $md[] = 'Galat SQL yang memang dipicu oleh injeksi kesalahan (dicatat `kueri()` lewat `error_log`):';
    $md[] = '';
    foreach ($wb['error_log_kueri'] as $e) {
        $md[] = '- `' . preg_replace('/^\[[^\]]+\]\s*/', '', $e) . '`';
    }
    $md[] = '';
}
foreach ($wb['unit'] as $kode => $u) {
    $md[] = "### $kode — `{$u['fungsi']}` (`{$u['berkas']}`, {$u['uc']})";
    $md[] = '';
    $md[] = '**Flow graph — node → baris kode**';
    $md[] = '';
    $md[] = '```text';
    foreach ($u['node'] as $n => [$baris, $ket]) {
        $md[] = sprintf('%3d  [baris %-7s] %s', $n, $baris, $ket);
    }
    $md[] = '```';
    $md[] = '';
    $md[] = '**Edge:** ' . implode(', ', array_map(fn($e) => "{$e[0]}→{$e[1]}", $u['edge']));
    $md[] = '';
    $md[] = '**Node predikat:** ' . implode(', ', $u['predikat']);
    $md[] = '';
    $md[] = "| N | E | P | V(G) = E − N + 2 | V(G) = P + 1 | Jalur unik dijalankan | Rank (independen) |";
    $md[] = '|---|---|---|---|---|---|---|';
    $md[] = "| {$u['N']} | {$u['E']} | {$u['P']} | {$u['E']} − {$u['N']} + 2 = **{$u['vg_edge']}** | {$u['P']} + 1 = **{$u['vg_predikat']}** | {$u['jalur_unik_dijalankan']} | {$u['rank_jalur']} |";
    $md[] = '';
    $md[] = '- Perkiraan rencana uji: ' . sel($u['perkiraan']);
    $md[] = '- Hasil analisis kode: ' . sel($u['analisis']) . ($u['vg_edge'] === $u['vg_predikat'] ? ' Kedua rumus V(G) memberi hasil yang sama.' : ' **Kedua rumus berbeda.**');
    $md[] = '';
    $md[] = '| Path / test | Teknik | Urutan node | Input | Expected | Actual | Status |';
    $md[] = '|---|---|---|---|---|---|---|';
    foreach (array_filter($wb['kasus'], fn($k) => $k['unit'] === $kode) as $k) {
        $md[] = '| ' . implode(' | ', [$k['id'], sel($k['teknik']), str_replace('-', '→', $k['jalur']), sel($k['input']), sel($k['expected']), sel($k['actual']), status_ikon($k['status'])]) . ' |';
    }
    $md[] = '';
    $md[] = "**Cakupan:** node {$u['cakupan_node']}, edge {$u['cakupan_edge']}, cabang {$u['cakupan_cabang']} = **{$u['persen_cabang']}%**"
        . ($u['edge_belum'] ? ' (edge belum tercakup: ' . implode(', ', $u['edge_belum']) . ')' : '') . '.';
    $md[] = '';
}
$md[] = '### Ringkasan cakupan cabang';
$md[] = '';
$md[] = '| Unit | Fungsi | V(G) | Test | Edge tercakup | Cabang tercakup | % cabang |';
$md[] = '|---|---|---|---|---|---|---|';
foreach ($wb['unit'] as $kode => $u) {
    $n = count(array_filter($wb['kasus'], fn($k) => $k['unit'] === $kode));
    $md[] = "| $kode | `{$u['fungsi']}` | {$u['vg_edge']} | $n | {$u['cakupan_edge']} | {$u['cakupan_cabang']} | {$u['persen_cabang']}% |";
}
$md[] = '';

// ---------------------------------------------------------------- 4. Defect
$def01 = commit_defect('DEF-01');
$def02 = commit_defect('DEF-02');
$status_bb = array_column($bb['kasus'], 'status', 'id');
$md[] = '## 4. Daftar defect';
$md[] = '';
$md[] = '| ID | Ditemukan oleh | Deskripsi | Perbaikan (commit) | Hasil uji ulang |';
$md[] = '|---|---|---|---|---|';
$md[] = "| DEF-01 | Log uji minggu 12 (server dengan `error_reporting=-1`); direproduksi dengan `php -r` sebelum perbaikan | `halaman_login(null)` memanggil `isset(LABEL_PERAN[\$peran])` dengan `\$peran = null` sehingga PHP 8.5 memberi *Deprecated: Using null as an array offset*. Terjadi setiap kali halaman multi-peran (`riwayat.php`, `laporan.php`) dibuka tanpa sesi atau sesi diputus. "
    . "| `$def01`: syarat menjadi `\$peran !== null && isset(LABEL_PERAN[\$peran])` (`includes/fungsi.php`) | Lulus. `halaman_login(null)` = `login.php` tanpa Deprecated. BB-12 dan BB-42 melewati jalur ini (riwayat.php → login.php), dan log PHP server kedua putaran **kosong**. Perbaikan di-commit sebelum putaran 1, jadi putaran 1 tidak memuat versi lama. |";
$md[] = "| DEF-02 | BB-18 dan BB-20 (putaran 1, commit `" . ($bb1['commit'] ?? '?') . "`) | Langkah: merchant mengubah stok \"Menu Stok\" menjadi habis, lalu katalog `index.php` dibuka. Hasil salah: menu tetap tampil (dengan badge \"Habis\") karena `ambil_katalog()` tidak memfilter `status_stok`. Expected UC-05: katalog hanya menampilkan menu `disetujui` + `tersedia`. "
    . "| `$def02`: tambah `m.status_stok = 'tersedia'` di `ambil_katalog()` (`includes/proses/menu.php`), hapus cabang badge \"Habis\" yang menjadi kode mati di `index.php` | BB-18 " . status_ikon($status_bb['BB-18']) . ', BB-20 ' . status_ikon($status_bb['BB-20'])
    . "; regresi seluruh black box {$bb['ringkasan']['lulus']}/{$bb['ringkasan']['total']} dan white box {$wb['ringkasan']['lulus']}/{$wb['ringkasan']['total']} lulus. |";
$md[] = '';
$md[] = 'Tidak ada defect lain. Pengamatan yang **bukan** defect (perilaku sesuai kode/desain dan tidak bertentangan dengan expected):';
$md[] = '- Checkout dengan keranjang kosong memberi pesan "Checkout gagal: ada menu yang habis." (WB-4a-P2). Tombol checkout memang tidak tampil saat keranjang kosong, jadi kasus ini hanya bisa dicapai lewat POST manual.';
$md[] = '- `pesan_blokir()` membulatkan sisa waktu ke atas per menit: sisa 1, 59, dan 60 detik sama-sama tampil "0 jam 1 menit" (WB-2-B1/B59/B60).';
$md[] = '- `sql_mode` MariaDB XAMPP tidak strict. Data tidak sah tetap ditolak oleh validasi PHP dan oleh constraint FK/CHECK, yang tetap berlaku di mode non-strict (WB-4a-P6, WB-4a-P8).';
$md[] = '';

// ---------------------------------------------------------------- 5. Ringkasan
$kel = ['Black box fungsional' => [], 'Keamanan' => [], 'Kinerja' => [], 'White box' => $wb['kasus']];
foreach ($bb['kasus'] as $k) {
    $kel[$k['uc'] === 'Keamanan' ? 'Keamanan' : ($k['uc'] === 'Kinerja' ? 'Kinerja' : 'Black box fungsional')][] = $k;
}
$md[] = '## 5. Ringkasan';
$md[] = '';
$md[] = '| Jenis | Test case | Lulus | Gagal | % lulus |';
$md[] = '|---|---|---|---|---|';
$tot = $lul = 0;
foreach ($kel as $nama => $daftar) {
    $l = count(array_filter($daftar, fn($k) => $k['status'] === 'LULUS'));
    $tot += count($daftar);
    $lul += $l;
    $md[] = "| $nama | " . count($daftar) . " | $l | " . (count($daftar) - $l) . ' | ' . round(100 * $l / max(1, count($daftar)), 1) . '% |';
}
$md[] = "| **Total** | **$tot** | **$lul** | **" . ($tot - $lul) . '** | **' . round(100 * $lul / max(1, $tot), 1) . '%** |';
$md[] = '';
$md[] = 'Satu test case black box bisa berisi beberapa cek. Contohnya BB-36 (20 ulangan konkurensi) dan BB-21 (4 nilai batas). Status LULUS berarti **semua** cek di dalamnya sesuai.';
$md[] = '';
$md[] = '### Matriks keterlacakan UC → test case';
$md[] = '';
$md[] = '| UC | Nama (ringkas) | Black box | White box | Jumlah |';
$md[] = '|---|---|---|---|---|';
$tanpa = [];
foreach (NAMA_UC as $uc => $nama) {
    $b = array_column(array_filter($bb['kasus'], fn($k) => in_array($uc, daftar_uc($k['uc']), true)), 'id');
    $w = array_values(array_unique(array_column(array_filter($wb['kasus'], fn($k) => in_array($uc, daftar_uc($k['uc']), true)), 'unit')));
    $jw = count(array_filter($wb['kasus'], fn($k) => in_array($uc, daftar_uc($k['uc']), true)));
    if (!$b && !$w) {
        $tanpa[] = $uc;
    }
    $md[] = "| $uc | $nama | " . ($b ? implode(', ', $b) : '-') . ' | ' . ($w ? implode(', ', $w) . " ($jw test)" : '-') . ' | ' . (count($b) + $jw) . ' |';
}
$md[] = '| Keamanan | CSRF, kontrol akses, XSS | BB-45, BB-46, BB-47 | - | 3 |';
$md[] = '| Kinerja | Waktu respons | BB-48 | - | 1 |';
$md[] = '';
$md[] = $tanpa ? '**UC tanpa test: ' . implode(', ', $tanpa) . '**' : 'Semua UC-01 s/d UC-18 tercakup minimal 1 test case.';
$md[] = '';
$md[] = 'Nama UC di atas adalah ringkasan dari skenario uji. Nomor UC mengikuti rencana uji (UC-17 dan UC-18 sesuai catatan minggu 12).';
$md[] = '';

// ---------------------------------------------------------------- 6. Data asli
$md[] = '## 6. Bukti data asli aman (`antarrasa_db`)';
$md[] = '';
$md[] = 'Skrip uji hanya menjalankan `SELECT COUNT(*)` pada `antarrasa_db`. Semua penulisan dilakukan di `antarrasa_uji`, yang dibuat dari `database/antarrasa.sql` dengan nama database diganti, lalu di-`DROP` setelah selesai.';
$md[] = '';
$md[] = "| Tabel | Sebelum ({$asli['waktu_sebelum']}) | Sesudah ({$asli['waktu_sesudah']}) |";
$md[] = '|---|---|---|';
foreach (TABEL_APLIKASI as $t) {
    $md[] = "| `$t` | {$asli['sebelum'][$t]} | {$asli['sesudah'][$t]} |";
}
$md[] = '';
$md[] = 'Hasil: ' . ($asli['sama'] ? '**sama persis**' : '**BERBEDA**') . '. `antarrasa_uji` ' . ($asli['db_uji_dihapus'] ? 'sudah dihapus' : 'MASIH ADA') . ', server `php -S` dihentikan, dan folder sementara dihapus. '
    . 'Angka yang sama (pengguna 6, menu 2, pesanan 10, detail_pesanan 14, laporan 2) juga tercatat sebelum putaran 1, sebelum perbaikan apa pun.';
$md[] = '';

// ---------------------------------------------------------------- 7. Belum diuji
$md[] = '## 7. Belum diuji / keterbatasan';
$md[] = '';
$md[] = '- **Tampilan visual di browser**: tata letak, warna, modal Bootstrap, dan tampilan ponsel tidak dilihat. Pemeriksaan dilakukan lewat HTML dan isi DB saja.';
$md[] = '- **JavaScript sisi klien**: GPS browser (`navigator.geolocation`), peta Leaflet/OpenStreetMap, validasi HTML5 (`required`, `maxlength`, `min/max`), dan dialog `confirm()` tidak dijalankan. Nilai lat/lng dikirim langsung lewat POST.';
$md[] = '- **Apache vs `php -S`**: semua uji HTTP memakai server bawaan PHP, bukan Apache XAMPP. `uploads/menu/.htaccess` dan `tests/.htaccess` hanya berlaku di Apache sehingga tidak teruji. Header atau konfigurasi yang khusus Apache juga tidak teruji.';
$md[] = '- **Konkurensi**: BB-36 menguji dua request paralel (dua proses `php -S`, 20 ulangan, semuanya tumpang tindih waktunya). Ini belum membuktikan perilaku di bawah beban tinggi atau lebih dari dua klien. Konkurensi pada aksi merchant dan batal pelanggan hanya diuji berurutan (BB-29, BB-31).';
$md[] = '- **Kinerja**: BB-48 diukur dengan data uji kecil (puluhan pesanan) di mesin lokal. Waktu respons dengan ribuan pesanan belum diukur.';
$md[] = '- **Cakupan white box** dihitung manual dari daftar edge berdasarkan jalur yang dideklarasikan tiap test. Jalur dipastikan lewat keluaran yang membedakannya (pesan, isi DB, sesi), bukan alat cakupan otomatis, karena Xdebug/PCOV tidak terpasang.';
$md[] = '- **Sesi kedaluwarsa, unggah file paralel, nama file gambar berbahaya selain ekstensi/MIME**, dan migrasi `database/migrasi_minggu12.sql` tidak diuji ulang minggu ini.';
$md[] = '- Jalur infeasible white box (1 di `checkout()`, 2 di `verifikasi_laporan()`) tidak bisa dijalankan. Alasannya dijelaskan di bagian 3.';
$md[] = '';

file_put_contents(folder_hasil() . '/HASIL_PENGUJIAN.md', implode("\n", $md) . "\n");
echo 'Ditulis: ' . folder_hasil() . DIRECTORY_SEPARATOR . "HASIL_PENGUJIAN.md ($tot test case, $lul lulus)\n";
