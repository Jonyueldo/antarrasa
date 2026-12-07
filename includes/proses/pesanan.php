<?php
declare(strict_types=1);

// Proses DFD 3.0 Kelola Pesanan (tabel pengguna, menu, pesanan, detail_pesanan).
// Keranjang disimpan di session: keranjang[id_menu] = jumlah, merchant_keranjang = id merchant (satu merchant).

// aksi merchant => [status asal, status tujuan] (UC-17 Proses Pesanan Masuk)
const ALUR_MERCHANT = [
    'terima_pesanan' => ['menunggu_merchant', 'diproses'],
    'tolak_pesanan'  => ['menunggu_merchant', 'ditolak_merchant'],
    'siap_diambil'   => ['diproses', 'menunggu_driver'],
];
// aksi pelanggan => [status asal, status tujuan] (UC-18 Batalkan Pesanan)
const ALUR_PELANGGAN = [
    'batal' => ['menunggu_merchant', 'dibatalkan'],
];

// Prosedur utama 3.0. Aksi pelanggan: tambah, ubah, checkout, batal; aksi merchant: terima_pesanan, tolak_pesanan,
// siap_diambil (=> hasil()); semua peran: riwayat (=> ['daftar', 'item']).
function kelola_pesanan(mysqli $conn, array $saya, string $aksi, array $data): array
{
    if ($aksi === 'riwayat') {
        return ambil_riwayat($conn, $saya);
    }
    if (isset(ALUR_MERCHANT[$aksi])) {
        return $saya['peran'] === 'merchant' ? proses_pesanan_merchant($conn, $saya, $aksi, $data) : hasil('Aksi tidak diizinkan.', 'danger');
    }
    if ($saya['peran'] !== 'pelanggan') {
        return hasil('Aksi tidak diizinkan.', 'danger');
    }
    return match ($aksi) {
        'tambah'   => tambah_ke_keranjang($conn, $data),
        'ubah'     => ubah_jumlah_keranjang($data),
        'checkout' => checkout($conn, $saya, $data),
        'batal'    => batalkan_pesanan($conn, $saya, $data),
        default    => hasil(''),
    };
}

// subtotal = harga x jumlah; total = jumlah semua subtotal. Mengembalikan [baris + subtotal, total].
function hitung_total_harga(array $baris): array
{
    $total = 0.0;
    foreach ($baris as &$b) {
        $b['subtotal'] = (float) $b['harga'] * (int) $b['jumlah'];
        $total += $b['subtotal'];
    }
    unset($b);
    return [$baris, $total];
}

// Isi keranjang dengan harga & ketersediaan terkini dari database: [baris[], total].
function detail_keranjang(mysqli $conn): array
{
    $keranjang = $_SESSION['keranjang'] ?? [];
    if (!$keranjang) {
        return [[], 0.0];
    }
    $id = array_keys($keranjang);
    $in = implode(',', array_fill(0, count($id), '?'));
    $baris = ambil_semua($conn, "SELECT *, (" . MENU_TAMPIL . " AND status_stok = 'tersedia') AS bisa_dipesan
        FROM menu WHERE id_menu IN ($in)", str_repeat('i', count($id)), $id);
    foreach ($baris as &$b) {
        $b['jumlah'] = $keranjang[$b['id_menu']];
    }
    unset($b);
    return hitung_total_harga($baris);
}

// $data: id_menu, jumlah. Keranjang hanya boleh berisi menu dari satu merchant.
function tambah_ke_keranjang(mysqli $conn, array $data): array
{
    $id = (int) ($data['id_menu'] ?? 0);
    $jumlah = max(1, min(50, (int) ($data['jumlah'] ?? 1)));
    $menu = ambil_satu($conn, 'SELECT nama_menu, id_merchant FROM menu WHERE id_menu = ? AND status_stok = \'tersedia\' AND ' . MENU_TAMPIL, 'i', [$id]);
    $merchant_keranjang = empty($_SESSION['keranjang']) ? null : ($_SESSION['merchant_keranjang'] ?? null);

    if (!$menu) {
        return hasil('Menu tidak tersedia.', 'danger');
    }
    if ($merchant_keranjang !== null && $merchant_keranjang !== (int) $menu['id_merchant']) {
        return hasil('Keranjang hanya boleh berisi menu dari satu merchant.', 'warning');
    }
    $_SESSION['merchant_keranjang'] = (int) $menu['id_merchant'];
    $_SESSION['keranjang'][$id] = min(50, ($_SESSION['keranjang'][$id] ?? 0) + $jumlah);
    return hasil($menu['nama_menu'] . ' ditambahkan ke keranjang.');
}

// $data: id_menu, jumlah (0 = hapus item).
function ubah_jumlah_keranjang(array $data): array
{
    $id = (int) ($data['id_menu'] ?? 0);
    $jumlah = min(50, (int) ($data['jumlah'] ?? 0));
    if ($jumlah > 0 && isset($_SESSION['keranjang'][$id])) {
        $_SESSION['keranjang'][$id] = $jumlah;
    } else {
        unset($_SESSION['keranjang'][$id]);
    }
    return hasil('');
}

// $data: alamat. Harga & ketersediaan dibaca ulang di dalam transaksi; semua item tersimpan atau tidak sama sekali.
function checkout(mysqli $conn, array $saya, array $data): array
{
    $alamat = trim((string) ($data['alamat'] ?? ''));
    if ($alamat === '') {
        return hasil('Alamat wajib diisi.', 'danger');
    }
    mysqli_begin_transaction($conn);
    [$item, $total] = detail_keranjang($conn);
    $merchant = array_unique(array_column($item, 'id_merchant'));
    $ok = $item && count($item) === count($_SESSION['keranjang']) && count($merchant) === 1
        && !in_array(0, array_map('intval', array_column($item, 'bisa_dipesan')), true)
        && eksekusi($conn, "INSERT INTO pesanan (id_pelanggan, id_merchant, alamat_antar, total_harga, status_pesanan) VALUES (?, ?, ?, ?, 'menunggu_merchant')",
            'iisd', [$saya['id'], $merchant[0], $alamat, $total]) > 0;
    if ($ok) {
        $id_pesanan = mysqli_insert_id($conn);
        foreach ($item as $m) {
            $ok = $ok && eksekusi($conn, 'INSERT INTO detail_pesanan (id_pesanan, id_menu, jumlah, subtotal) VALUES (?, ?, ?, ?)', 'iiid', [$id_pesanan, $m['id_menu'], $m['jumlah'], $m['subtotal']]) > 0;
        }
    }
    if ($ok) {
        mysqli_commit($conn);
        unset($_SESSION['keranjang'], $_SESSION['merchant_keranjang']);
        return hasil('Pesanan dibuat dan menunggu konfirmasi merchant. Anda masih bisa membatalkannya selama merchant belum menerima.', 'success', 'riwayat.php');
    }
    mysqli_rollback($conn);
    return hasil('Checkout gagal: ada menu yang habis.', 'danger');
}

// Alasan tolak/batal: setelah trim wajib diisi, maksimal 255 karakter. null = sah, array = hasil() galat.
function periksa_alasan(string $alasan): ?array
{
    if ($alasan === '') {
        return hasil('Alasan wajib diisi.', 'danger');
    }
    return mb_strlen($alasan) > 255 ? hasil('Alasan maksimal 255 karakter.', 'danger') : null;
}

// UC-17. $data: id_pesanan, alasan (wajib untuk tolak_pesanan). Hanya pesanan milik merchant yang login.
function proses_pesanan_merchant(mysqli $conn, array $saya, string $aksi, array $data): array
{
    if (!isset(ALUR_MERCHANT[$aksi])) {
        return hasil('');
    }
    [$dari, $ke] = ALUR_MERCHANT[$aksi];
    $id = (int) ($data['id_pesanan'] ?? 0);
    $alasan = null;
    if ($aksi === 'tolak_pesanan') {
        $alasan = trim((string) ($data['alasan'] ?? ''));
        if ($galat = periksa_alasan($alasan)) {
            return $galat;
        }
    }
    // UPDATE bersyarat: status asal + pemilik, aman dari klik ganda dan pembatalan pelanggan yang bersamaan.
    $n = eksekusi($conn, 'UPDATE pesanan SET status_pesanan = ?, alasan_batal = COALESCE(?, alasan_batal)
        WHERE id_pesanan = ? AND id_merchant = ? AND status_pesanan = ?', 'ssiis', [$ke, $alasan, $id, $saya['id'], $dari]);
    $pesan = [
        'terima_pesanan' => "Pesanan #$id diterima dan sedang diproses.",
        'tolak_pesanan'  => "Pesanan #$id ditolak.",
        'siap_diambil'   => "Pesanan #$id siap diambil driver.",
    ];
    return $n > 0 ? hasil($pesan[$aksi]) : hasil('Pesanan sudah diambil atau statusnya berubah.', 'danger');
}

// UC-18 («extend» UC-09). $data: id_pesanan, alasan. Hanya pesanan milik pelanggan yang login & belum diterima merchant.
function batalkan_pesanan(mysqli $conn, array $saya, array $data): array
{
    [$dari, $ke] = ALUR_PELANGGAN['batal'];
    $id = (int) ($data['id_pesanan'] ?? 0);
    $alasan = trim((string) ($data['alasan'] ?? ''));
    if ($galat = periksa_alasan($alasan)) {
        return $galat;
    }
    $n = eksekusi($conn, 'UPDATE pesanan SET status_pesanan = ?, alasan_batal = ?
        WHERE id_pesanan = ? AND id_pelanggan = ? AND status_pesanan = ?', 'ssiis', [$ke, $alasan, $id, $saya['id'], $dari]);
    return $n > 0 ? hasil("Pesanan #$id dibatalkan.") : hasil('Pesanan sudah diambil atau statusnya berubah.', 'danger');
}

// Badge navbar merchant: jumlah pesanan baru yang menunggu konfirmasinya.
function hitung_pesanan_baru(mysqli $conn, int $id_merchant): int
{
    return (int) (ambil_satu($conn, "SELECT COUNT(*) AS n FROM pesanan WHERE id_merchant = ? AND status_pesanan = 'menunggu_merchant'",
        'i', [$id_merchant])['n'] ?? 0);
}

// Riwayat pesanan per peran; driver memakai daftar tugas dari proses 4.0.
function ambil_riwayat(mysqli $conn, array $saya): array
{
    return match ($saya['peran']) {
        'pelanggan' => ambil_pesanan_lengkap($conn, 'p.id_pelanggan = ?', 'i', [$saya['id']]),
        'merchant'  => ambil_pesanan_lengkap($conn, 'p.id_merchant = ?', 'i', [$saya['id']]),
        'driver'    => ambil_daftar_tugas($conn, $saya),
        default     => ambil_pesanan_lengkap($conn, '1 = 1', '', []),
    };
}

// Pesanan + nama pihak terkait + item (satu query untuk semua item): ['daftar' => [], 'item' => [id_pesanan => []]].
// Urutan: menunggu konfirmasi merchant paling atas, pesanan yang sudah berakhir paling bawah, lalu terbaru dulu.
function ambil_pesanan_lengkap(mysqli $conn, string $where, string $tipe, array $param): array
{
    $daftar = ambil_semua($conn, "SELECT p.*, pl.nama AS nama_pelanggan, mc.nama AS nama_merchant, dr.nama AS nama_driver
        FROM pesanan p
        LEFT JOIN pengguna pl ON pl.id_pengguna = p.id_pelanggan
        LEFT JOIN pengguna mc ON mc.id_pengguna = p.id_merchant
        LEFT JOIN pengguna dr ON dr.id_pengguna = p.id_driver
        WHERE $where ORDER BY p.status_pesanan = 'menunggu_merchant' DESC,
            p.status_pesanan IN ('selesai', 'ditolak_merchant', 'dibatalkan'), p.id_pesanan DESC", $tipe, $param);

    $item = [];
    if ($daftar) {
        $id_pesanan = array_column($daftar, 'id_pesanan');
        $in = implode(',', array_fill(0, count($id_pesanan), '?'));
        $baris = ambil_semua($conn, "SELECT d.*, m.nama_menu FROM detail_pesanan d LEFT JOIN menu m ON m.id_menu = d.id_menu
            WHERE d.id_pesanan IN ($in)", str_repeat('i', count($id_pesanan)), $id_pesanan);
        foreach ($baris as $b) {
            $item[$b['id_pesanan']][] = $b;
        }
    }
    return ['daftar' => $daftar, 'item' => $item];
}
