<?php
declare(strict_types=1);

// Fungsi bantu bersama untuk skrip uji (prosedural, tanpa class/PHPUnit/Composer).
// Dipakai oleh siapkan_uji.php, uji_blackbox.php, uji_whitebox.php, bersihkan_uji.php, buat_laporan.php.

// Hanya boleh dijalankan dari command line (atau sebagai proses anak white box), tidak lewat Apache.
if (PHP_SAPI !== 'cli' && getenv('ANTARRASA_UJI_ANAK') !== '1') {
    http_response_code(403);
    exit('Alat uji hanya untuk command line.');
}

date_default_timezone_set('Asia/Jakarta'); // waktu laporan = WIB (php.ini XAMPP memakai Europe/Berlin)

const DB_ASLI = 'antarrasa_db';
const DB_UJI = 'antarrasa_uji';
const HOST_UJI = '127.0.0.1';
const PORT_UJI = 8099;        // server utama
const PORT_UJI_KEDUA = 8100;  // server kedua (docroot & DB sama) agar BB-36 benar-benar paralel
const SANDI_UJI = 'rahasia1';
const TABEL_APLIKASI = ['pengguna', 'menu', 'pesanan', 'detail_pesanan', 'laporan'];

// Akun data awal, dibuat lewat form register.php dengan urutan ini (akun pertama otomatis admin).
const AKUN_UJI = [
    'admin_uji'     => ['Admin Uji', 'pelanggan'],   // peran diminta pelanggan; harus menjadi admin (BB-10)
    'pelanggan_uji' => ['Pelanggan Uji', 'pelanggan'],
    'pelanggan_dua' => ['Pelanggan Dua', 'pelanggan'],
    'merchant_uji'  => ['Merchant Uji', 'merchant'],
    'merchant_dua'  => ['Merchant Dua', 'merchant'],
    'driver_uji'    => ['Driver Uji', 'driver'],
    'driver_dua'    => ['Driver Dua', 'driver'],
];

// ---- Lokasi folder ----

function folder_proyek(): string
{
    return dirname(__DIR__);
}

function folder_hasil(): string
{
    $f = __DIR__ . '/hasil';
    if (!is_dir($f)) {
        mkdir($f, 0777, true);
    }
    return $f;
}

// Folder sementara (di luar proyek): salinan kode, cookie jar, sesi, dan log server.
function folder_kerja(): string
{
    $f = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'antarrasa_uji_kerja';
    if (!is_dir($f)) {
        mkdir($f, 0777, true);
    }
    return $f;
}

function folder_salinan(): string
{
    return folder_kerja() . DIRECTORY_SEPARATOR . 'web';
}

function berkas_log_php(): string
{
    return folder_kerja() . DIRECTORY_SEPARATOR . 'php_error.log';
}

function hapus_folder(string $folder): void
{
    if (!is_dir($folder)) {
        return;
    }
    $isi = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($isi as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($folder);
}

// ---- Database ----

function koneksi_mysql(?string $db = null): mysqli
{
    mysqli_report(MYSQLI_REPORT_OFF);
    $conn = @mysqli_connect('127.0.0.1', 'root', '', $db ?? '', 3306);
    if (!$conn) {
        fwrite(STDERR, "Tidak bisa terhubung ke MySQL/MariaDB di 127.0.0.1:3306. Nyalakan MySQL XAMPP dulu.\n");
        exit(1);
    }
    mysqli_set_charset($conn, 'utf8mb4');
    return $conn;
}

function nilai_sql(mysqli $conn, string $sql): mixed
{
    $r = mysqli_query($conn, $sql);
    if (!$r instanceof mysqli_result) {
        return null;
    }
    $baris = mysqli_fetch_row($r);
    return $baris[0] ?? null;
}

function baris_sql(mysqli $conn, string $sql): ?array
{
    $r = mysqli_query($conn, $sql);
    return $r instanceof mysqli_result ? (mysqli_fetch_assoc($r) ?: null) : null;
}

function semua_sql(mysqli $conn, string $sql): array
{
    $r = mysqli_query($conn, $sql);
    return $r instanceof mysqli_result ? mysqli_fetch_all($r, MYSQLI_ASSOC) : [];
}

function hitung_baris_tabel(mysqli $conn, string $db): array
{
    $hasil = [];
    foreach (TABEL_APLIKASI as $t) {
        $hasil[$t] = (int) nilai_sql($conn, "SELECT COUNT(*) FROM `$db`.`$t`");
    }
    return $hasil;
}

function id_pengguna(mysqli $conn, string $username): int
{
    return (int) nilai_sql($conn, "SELECT id_pengguna FROM pengguna WHERE username = '" . mysqli_real_escape_string($conn, $username) . "'");
}

function info_lingkungan(): array
{
    $conn = koneksi_mysql();
    return [
        'php'       => PHP_VERSION . ' (' . PHP_OS_FAMILY . ', ' . (PHP_ZTS ? 'ZTS' : 'NTS') . ')',
        'mariadb'   => (string) nilai_sql($conn, 'SELECT VERSION()'),
        'sql_mode'  => (string) nilai_sql($conn, 'SELECT @@GLOBAL.sql_mode'),
        'os'        => php_uname('s') . ' ' . php_uname('r') . ' ' . php_uname('v') . ' (' . php_uname('m') . ')',
        'curl'      => function_exists('curl_version') ? curl_version()['version'] : '-',
        'waktu'     => date('Y-m-d H:i:s'),
        'zona'      => date_default_timezone_get(),
    ];
}

// ---- Server php -S ----

function pid_server(int $port): ?int
{
    exec('netstat -ano -p TCP', $baris);
    foreach ($baris as $b) {
        if (preg_match('/^\s*TCP\s+127\.0\.0\.1:' . $port . '\s+\S+\s+LISTENING\s+(\d+)/', $b, $m)) {
            return (int) $m[1];
        }
    }
    return null;
}

function nyalakan_server(int $port): int
{
    $akses = folder_kerja() . DIRECTORY_SEPARATOR . "akses_$port.log";
    $sesi = folder_kerja() . DIRECTORY_SEPARATOR . 'sesi';
    if (!is_dir($sesi)) {
        mkdir($sesi, 0777, true);
    }
    $perintah = [PHP_BINARY,
        '-d', 'error_reporting=-1', '-d', 'display_errors=0', '-d', 'log_errors=1',
        '-d', 'error_log=' . berkas_log_php(), '-d', 'session.save_path=' . $sesi,
        '-S', HOST_UJI . ':' . $port, '-t', folder_salinan()];
    $spec = [0 => ['file', 'NUL', 'r'], 1 => ['file', $akses, 'a'], 2 => ['file', $akses, 'a']];
    proc_open($perintah, $spec, $pipa, folder_salinan(), null, ['bypass_shell' => true, 'create_process_group' => true]);
    // Tunggu sampai server menjawab (maks. 10 detik).
    for ($i = 0; $i < 100; $i++) {
        usleep(100000);
        if ($pid = pid_server($port)) {
            return $pid;
        }
    }
    fwrite(STDERR, "Server php -S di port $port tidak menyala.\n");
    exit(1);
}

function hentikan_server(int $port): bool
{
    $pid = pid_server($port);
    if ($pid === null) {
        return false;
    }
    exec("taskkill /F /PID $pid 2>NUL");
    return true;
}

// ---- HTTP (curl) dengan satu cookie jar per pengguna ----

function berkas_jar(string $pengguna): string
{
    return folder_kerja() . DIRECTORY_SEPARATOR . 'jar_' . $pengguna . '.txt';
}

function hapus_jar(string $pengguna): void
{
    @unlink(berkas_jar($pengguna));
    unset($GLOBALS['csrf_tersimpan'][$pengguna]);
}

// Siapkan handle curl (belum dieksekusi). $data string/array; array berisi CURLFile => multipart.
function siapkan_curl(string $pengguna, string $metode, string $path, array|string|null $data = null, int $port = PORT_UJI): CurlHandle
{
    $ch = curl_init('http://' . HOST_UJI . ':' . $port . '/' . ltrim($path, '/'));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_COOKIEFILE     => berkas_jar($pengguna),
        CURLOPT_COOKIEJAR      => berkas_jar($pengguna),
        CURLOPT_TIMEOUT        => 30,
    ]);
    if ($metode === 'POST') {
        $ada_file = is_array($data) && array_filter($data, fn($v) => $v instanceof CURLFile);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $ada_file ? $data : (is_array($data) ? http_build_query($data) : (string) $data));
    }
    return $ch;
}

// Uraikan respons curl: kode, lokasi (header Location), badan, waktu (ms).
function urai_respons(CurlHandle $ch, string|false $mentah): array
{
    $mentah = (string) $mentah;
    $ukuran_header = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $header = substr($mentah, 0, $ukuran_header);
    $lokasi = preg_match('/^Location:\s*(.+?)\r?$/mi', $header, $m) ? trim($m[1]) : null;
    return [
        'kode'   => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
        'lokasi' => $lokasi,
        'badan'  => (string) substr($mentah, $ukuran_header),
        'ms'     => round(curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000, 2),
    ];
}

function http_minta(string $pengguna, string $metode, string $path, array|string|null $data = null, int $port = PORT_UJI): array
{
    $ch = siapkan_curl($pengguna, $metode, $path, $data, $port);
    $r = urai_respons($ch, curl_exec($ch));
    unset($ch); // handle dibebaskan => cookie jar ditulis ke berkas
    return $r;
}

function ambil_csrf_dari(string $html): ?string
{
    return preg_match('/name="csrf" value="([0-9a-f]+)"/', $html, $m) ? $m[1] : null;
}

// Halaman yang selalu memuat form (dan token CSRF) untuk tiap jenis pengguna.
function halaman_form(string $pengguna): string
{
    return match (true) {
        str_starts_with($pengguna, 'admin')    => 'admin.php',
        str_starts_with($pengguna, 'merchant') => 'merchant.php',
        str_starts_with($pengguna, 'pelanggan'), str_starts_with($pengguna, 'driver') => 'laporan.php',
        default => 'register.php',
    };
}

// Token CSRF diambil dari form halaman (disimpan per pengguna; token tetap sama selama sesi hidup).
function csrf(string $pengguna, ?string $halaman = null, bool $segarkan = false): string
{
    if ($segarkan || !isset($GLOBALS['csrf_tersimpan'][$pengguna])) {
        $r = http_minta($pengguna, 'GET', $halaman ?? halaman_form($pengguna));
        $token = ambil_csrf_dari($r['badan']);
        if ($token === null) {
            throw new RuntimeException("Token CSRF tidak ditemukan untuk $pengguna di " . ($halaman ?? halaman_form($pengguna)) . " (HTTP {$r['kode']} -> {$r['lokasi']})");
        }
        $GLOBALS['csrf_tersimpan'][$pengguna] = $token;
    }
    return $GLOBALS['csrf_tersimpan'][$pengguna];
}

// Pesan alert pertama di halaman (flash di header, atau galat form login/daftar): ['tipe', 'pesan'] atau null.
function ambil_alert(string $html): ?array
{
    if (!preg_match('#<div class="alert alert-([a-z]+)[^"]*">\s*(.*?)\s*(?:<div|</div>)#s', $html, $m)) {
        return null;
    }
    return ['tipe' => $m[1], 'pesan' => trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES, 'UTF-8'))];
}

// POST dengan token CSRF, lalu ikuti satu redirect (pola PRG) untuk membaca flash.
function kirim(string $pengguna, string $path, array $data, ?string $halaman_token = null, int $port = PORT_UJI): array
{
    $data = ['csrf' => csrf($pengguna, $halaman_token)] + $data;
    $r = http_minta($pengguna, 'POST', $path, $data, $port);
    return lengkapi_respons($pengguna, $r, $port);
}

function lengkapi_respons(string $pengguna, array $r, int $port = PORT_UJI): array
{
    $r['kode_post'] = $r['kode'];
    $r['flash'] = null;
    if ($r['kode'] === 302 && $r['lokasi'] !== null) {
        $ikut = http_minta($pengguna, 'GET', $r['lokasi'], null, $port);
        $r['flash'] = ambil_alert($ikut['badan']);
        $r['badan_ikut'] = $ikut['badan'];
        $r['kode_ikut'] = $ikut['kode'];
    } else {
        $r['flash'] = ambil_alert($r['badan']);
    }
    return $r;
}

function pesan_flash(array $r): string
{
    return $r['flash']['pesan'] ?? '(tanpa pesan)';
}

// Login lewat halaman login peran tertentu (jar dikosongkan dulu).
function login(string $pengguna, string $peran_halaman, string $sandi = SANDI_UJI, ?string $username = null): array
{
    hapus_jar($pengguna);
    $halaman = "login_$peran_halaman.php";
    $token = csrf($pengguna, $halaman, true);
    $r = http_minta($pengguna, 'POST', $halaman, ['csrf' => $token, 'username' => $username ?? $pengguna, 'password' => $sandi]);
    $r['flash'] = $r['kode'] === 302 ? null : ambil_alert($r['badan']);
    return $r;
}

// ---- Pencatatan hasil ----

// Jalankan satu test case. $uji() mengembalikan ['actual' => string|array, 'lulus' => bool, 'catatan' => ?string].
function jalankan_kasus(array &$daftar, array $info, callable $uji): void
{
    $mulai = hrtime(true);
    try {
        $h = $uji();
    } catch (Throwable $t) {
        $h = ['actual' => 'EXCEPTION: ' . $t->getMessage() . ' @' . basename($t->getFile()) . ':' . $t->getLine(), 'lulus' => false];
    }
    $kasus = $info + [
        'actual'    => $h['actual'],
        'status'    => $h['lulus'] ? 'LULUS' : 'GAGAL',
        'durasi_ms' => round((hrtime(true) - $mulai) / 1e6, 2),
    ];
    if (!empty($h['catatan']) || !empty($info['catatan'])) {
        $kasus['catatan'] = trim(($info['catatan'] ?? '') . ' ' . ($h['catatan'] ?? ''));
    }
    foreach ($h as $k => $v) {
        if (!in_array($k, ['actual', 'lulus', 'catatan'], true)) {
            $kasus[$k] = $v;
        }
    }
    $daftar[] = $kasus;
    printf("%-8s %-6s %s\n", $kasus['id'], $kasus['status'], is_array($kasus['actual']) ? implode(' | ', array_map('strval', $kasus['actual'])) : $kasus['actual']);
}

function tulis_json(string $berkas, array $data): void
{
    file_put_contents($berkas, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
}

function baca_json(string $berkas): ?array
{
    return is_file($berkas) ? json_decode((string) file_get_contents($berkas), true) : null;
}

// Ringkas daftar cek [label => bool] menjadi status + teks actual.
function semua_benar(array $cek): bool
{
    return !in_array(false, $cek, true);
}
