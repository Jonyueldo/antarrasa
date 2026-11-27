<?php
declare(strict_types=1);

// Proses DFD 6.0 Kelola Laporan & Sanksi (tabel pengguna, pesanan, laporan).

// Prosedur utama 6.0. Aksi pengguna: kirim; aksi admin: suspend/ban/tolak_laporan (verifikasi), pulihkan, hapus_akun.
function kelola_laporan(mysqli $conn, array $saya, string $aksi, array $data): array
{
    if ($aksi === 'kirim') {
        return $saya['peran'] !== 'admin' ? kirim_laporan($conn, $saya, $data) : hasil('Aksi tidak diizinkan.', 'danger');
    }
    if ($saya['peran'] !== 'admin') {
        return hasil('Aksi tidak diizinkan.', 'danger');
    }
    $id_pengguna = (int) ($data['id_pengguna'] ?? 0);
    return match ($aksi) {
        'suspend', 'ban', 'tolak_laporan' => verifikasi_laporan($conn, $aksi, (int) ($data['id_laporan'] ?? 0), (int) ($data['jam'] ?? 1)),
        'pulihkan'   => ubah_sanksi($conn, $id_pengguna, 'aktif') > 0
            ? hasil('Akun diaktifkan kembali.') : hasil('Tindakan gagal atau tidak ada perubahan.', 'danger'),
        'hapus_akun' => eksekusi($conn, "DELETE FROM pengguna WHERE id_pengguna = ? AND peran <> 'admin'", 'i', [$id_pengguna]) > 0
            ? hasil('Akun dihapus.') : hasil('Tindakan gagal atau tidak ada perubahan.', 'danger'),
        default      => hasil(''),
    };
}

// $data: id_terlapor, id_pesanan (opsional), alasan. Admin tidak bisa dilaporkan.
function kirim_laporan(mysqli $conn, array $saya, array $data): array
{
    $terlapor = (int) ($data['id_terlapor'] ?? 0);
    $id_pesanan = (int) ($data['id_pesanan'] ?? 0) ?: null;
    $alasan = trim((string) ($data['alasan'] ?? ''));
    $sah_terlapor = ambil_satu($conn, "SELECT 1 FROM pengguna WHERE id_pengguna = ? AND id_pengguna <> ? AND peran <> 'admin'", 'ii', [$terlapor, $saya['id']]);
    // Nomor pesanan (opsional) harus pesanan yang melibatkan pelapor.
    $sah_pesanan = $id_pesanan === null || ambil_satu($conn, 'SELECT 1 FROM pesanan WHERE id_pesanan = ? AND ? IN (id_pelanggan, id_merchant, id_driver)', 'ii', [$id_pesanan, $saya['id']]);

    if (!$sah_terlapor || !$sah_pesanan || $alasan === '') {
        return hasil('Pilih akun terlapor, isi alasan, dan pastikan nomor pesanan milik Anda.', 'danger');
    }
    eksekusi($conn, 'INSERT INTO laporan (id_pelapor, id_terlapor, id_pesanan, alasan) VALUES (?, ?, ?, ?)', 'iiis', [$saya['id'], $terlapor, $id_pesanan, $alasan]);
    return hasil('Laporan terkirim.');
}

// Verifikasi laporan: satu-satunya tempat menjatuhkan suspend/ban. Terlapor diambil dari laporan, bukan dari form.
function verifikasi_laporan(mysqli $conn, string $aksi, int $id_laporan, int $jam): array
{
    $l = ambil_satu($conn, "SELECT l.id_terlapor, p.peran FROM laporan l JOIN pengguna p ON p.id_pengguna = l.id_terlapor
        WHERE l.id_laporan = ? AND l.status_laporan = 'menunggu'", 'i', [$id_laporan]);
    // Akun admin tidak bisa disanksi; laporan terhadapnya hanya bisa ditolak.
    $ok = $l !== null && ($aksi === 'tolak_laporan' || $l['peran'] !== 'admin');
    if ($ok) {
        mysqli_begin_transaction($conn);
        if ($aksi !== 'tolak_laporan') {
            $ok = ubah_sanksi($conn, (int) $l['id_terlapor'], $aksi === 'suspend' ? 'suspend_sementara' : 'ban_permanen', $jam) >= 0;
        }
        $ok = $ok && eksekusi($conn, 'UPDATE laporan SET status_laporan = ? WHERE id_laporan = ?', 'si',
            [$aksi === 'tolak_laporan' ? 'ditolak' : 'diverifikasi', $id_laporan]) > 0;
        $ok ? mysqli_commit($conn) : mysqli_rollback($conn);
    }
    $pesan = ['suspend' => 'Laporan disetujui, akun terlapor disuspend.', 'ban' => 'Laporan disetujui, akun terlapor diban permanen.', 'tolak_laporan' => 'Laporan ditolak.'];
    return $ok ? hasil($pesan[$aksi]) : hasil('Laporan tidak ditemukan atau sudah diproses.', 'danger');
}

// Ubah status akun: aktif (cabut sanksi), suspend_sementara ($jam jam, 1-8760), ban_permanen.
// Akun admin tidak pernah tersentuh. Mengembalikan jumlah baris terdampak, -1 bila gagal.
function ubah_sanksi(mysqli $conn, int $id_pengguna, string $status, int $jam = 1): int
{
    $syarat = " WHERE id_pengguna = ? AND peran <> 'admin'";
    return match ($status) {
        'suspend_sementara' => eksekusi($conn, "UPDATE pengguna SET status_akun = 'suspend_sementara', suspend_sampai = NOW() + INTERVAL ? HOUR" . $syarat,
            'ii', [max(1, min(8760, $jam)), $id_pengguna]),
        'ban_permanen'      => eksekusi($conn, "UPDATE pengguna SET status_akun = 'ban_permanen', suspend_sampai = NULL" . $syarat, 'i', [$id_pengguna]),
        default             => eksekusi($conn, "UPDATE pengguna SET status_akun = 'aktif', suspend_sampai = NULL" . $syarat, 'i', [$id_pengguna]),
    };
}

// ---- Aliran data keluar untuk tampilan ----

// Akun yang boleh dilaporkan oleh $id_pelapor (bukan diri sendiri, bukan admin).
function ambil_akun_terlapor(mysqli $conn, int $id_pelapor): array
{
    return ambil_semua($conn, "SELECT id_pengguna, nama, username, peran FROM pengguna WHERE id_pengguna <> ? AND peran <> 'admin' ORDER BY peran, nama", 'i', [$id_pelapor]);
}

function ambil_laporan_saya(mysqli $conn, int $id_pelapor): array
{
    return ambil_semua($conn, 'SELECT l.*, p.nama AS nama_terlapor FROM laporan l LEFT JOIN pengguna p ON p.id_pengguna = l.id_terlapor
        WHERE l.id_pelapor = ? ORDER BY l.id_laporan DESC', 'i', [$id_pelapor]);
}

function ambil_laporan_menunggu(mysqli $conn): array
{
    return ambil_semua($conn, "SELECT l.*, a.nama AS nama_pelapor, b.nama AS nama_terlapor, b.peran AS peran_terlapor FROM laporan l
        JOIN pengguna a ON a.id_pengguna = l.id_pelapor JOIN pengguna b ON b.id_pengguna = l.id_terlapor
        WHERE l.status_laporan = 'menunggu' ORDER BY l.id_laporan");
}

// Semua akun beserta sisa waktu suspend (detik) untuk panel admin.
function ambil_daftar_akun(mysqli $conn): array
{
    return ambil_semua($conn, 'SELECT *, GREATEST(COALESCE(TIMESTAMPDIFF(SECOND, NOW(), suspend_sampai), 0), 0) AS sisa_detik FROM pengguna ORDER BY peran, nama');
}
