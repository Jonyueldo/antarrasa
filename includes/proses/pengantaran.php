<?php
declare(strict_types=1);

// Proses DFD 4.0 Kelola Pengantaran (tabel pesanan, detail_pesanan): alur status oleh driver.

// aksi driver => [status asal, status tujuan]
const ALUR_DRIVER = [
    'terima'  => ['menunggu_driver', 'menuju_merchant'],
    'tolak'   => ['menunggu_driver', 'ditolak_driver'],
    'antar'   => ['menuju_merchant', 'diantar'],
    'lokasi'  => ['diantar', 'diantar'],
    'selesai' => ['diantar', 'selesai'],
];

// Prosedur utama 4.0. $data: id_pesanan, lat, lng (GPS browser, boleh kosong).
function kelola_pengantaran(mysqli $conn, array $saya, string $aksi, array $data): array
{
    if ($saya['peran'] !== 'driver' || !isset(ALUR_DRIVER[$aksi])) {
        return hasil('');
    }
    [$dari, $ke] = ALUR_DRIVER[$aksi];
    $id = (int) ($data['id_pesanan'] ?? 0);
    $lat = $lng = $estimasi = null;
    if ($aksi === 'antar' || $aksi === 'lokasi') {
        // Koordinat dari GPS browser; jika kosong/tidak valid pakai simulasi.
        [$lat_sim, $lng_sim] = buat_koordinat_simulasi();
        $lat = is_numeric($data['lat'] ?? '') && abs((float) $data['lat']) <= 90 ? (float) $data['lat'] : $lat_sim;
        $lng = is_numeric($data['lng'] ?? '') && abs((float) $data['lng']) <= 180 ? (float) $data['lng'] : $lng_sim;
        $estimasi = $aksi === 'antar' ? hitung_estimasi() : null;
    }
    // UPDATE bersyarat: hanya jika status masih $dari dan pesanan belum punya driver atau milik driver ini.
    $n = eksekusi($conn, 'UPDATE pesanan SET status_pesanan = ?, id_driver = ?, lat_driver = COALESCE(?, lat_driver),
        lng_driver = COALESCE(?, lng_driver), estimasi_menit = COALESCE(?, estimasi_menit)
        WHERE id_pesanan = ? AND status_pesanan = ? AND COALESCE(id_driver, ?) = ?',
        'siddiisii', [$ke, $saya['id'], $lat, $lng, $estimasi, $id, $dari, $saya['id'], $saya['id']]);
    return $n > 0
        ? hasil('Pesanan #' . $id . ': ' . LABEL_STATUS[$ke][0] . '.')
        : hasil('Pesanan sudah diambil atau statusnya berubah.', 'danger');
}

// Daftar tugas driver: pesanan miliknya + pesanan baru yang menunggu driver.
function ambil_daftar_tugas(mysqli $conn, array $saya): array
{
    return ambil_pesanan_lengkap($conn, "p.id_driver = ? OR p.status_pesanan = 'menunggu_driver'", 'i', [$saya['id']]);
}

// Koordinat acak sekitar Jakarta bila GPS tidak tersedia: [lat, lng].
function buat_koordinat_simulasi(): array
{
    return [-6.2 + random_int(0, 2000) / 100000, 106.81 + random_int(0, 2000) / 100000];
}

// Estimasi waktu tiba (menit), disimulasikan.
function hitung_estimasi(): int
{
    return random_int(15, 30);
}
