<?php
declare(strict_types=1);

// Proses DFD 2.0 Kelola Menu (tabel menu): pengajuan merchant dan moderasi admin.

// Prosedur utama 2.0. Aksi merchant: simpan/hapus/stok; aksi admin: setujui/tolak.
// $data: id_menu, nama_menu, deskripsi, harga, gambar (satu elemen $_FILES).
function kelola_menu(mysqli $conn, array $saya, string $aksi, array $data): array
{
    $id = (int) ($data['id_menu'] ?? 0);
    if ($aksi === 'setujui' || $aksi === 'tolak') {
        return $saya['peran'] === 'admin' ? moderasi_menu($conn, $aksi, $id) : hasil('Aksi tidak diizinkan.', 'danger');
    }
    if ($saya['peran'] !== 'merchant') {
        return hasil('Aksi tidak diizinkan.', 'danger');
    }

    $menu = ambil_satu($conn, 'SELECT * FROM menu WHERE id_menu = ? AND id_merchant = ?', 'ii', [$id, $saya['id']]);
    // Menu yang belum pernah tayang boleh diubah/dihapus langsung tanpa persetujuan.
    $belum_tayang = $menu && in_array($menu['status_moderasi'], ['menunggu_tambah', 'ditolak'], true);

    if ($aksi === 'simpan') {
        return simpan_menu($conn, $saya, $id, $menu, $belum_tayang, $data);
    }
    if ($aksi === 'hapus' && $menu) {
        $belum_tayang
            ? eksekusi($conn, 'DELETE FROM menu WHERE id_menu = ?', 'i', [$id])
            : eksekusi($conn, "UPDATE menu SET status_moderasi = 'menunggu_hapus', data_usulan_json = NULL WHERE id_menu = ?", 'i', [$id]);
        return hasil($belum_tayang ? 'Menu dihapus.' : 'Pengajuan hapus menu dikirim ke admin.');
    }
    if ($aksi === 'stok' && $menu) {
        eksekusi($conn, "UPDATE menu SET status_stok = IF(status_stok = 'tersedia', 'habis', 'tersedia') WHERE id_menu = ?", 'i', [$id]);
        return hasil('Status stok diperbarui.');
    }
    return hasil('');
}

// Tambah menu baru, ubah langsung (belum tayang), atau ajukan perubahan (sudah tayang).
function simpan_menu(mysqli $conn, array $saya, int $id, ?array $menu, bool $belum_tayang, array $data): array
{
    $nama = trim((string) ($data['nama_menu'] ?? ''));
    $deskripsi = trim((string) ($data['deskripsi'] ?? ''));
    $harga = (float) ($data['harga'] ?? 0);
    $gambar = unggah_gambar($data['gambar'] ?? []);
    if ($nama === '' || $harga <= 0 || $gambar === false) {
        return hasil('Nama wajib diisi, harga harus lebih dari 0, dan gambar harus JPG/PNG/WEBP maksimal 2 MB.', 'danger',
            'merchant.php' . ($id ? "?edit=$id" : ''));
    }
    if ($id === 0) {
        eksekusi($conn, 'INSERT INTO menu (id_merchant, nama_menu, deskripsi, harga, gambar) VALUES (?, ?, ?, ?, ?)', 'issds', [$saya['id'], $nama, $deskripsi, $harga, $gambar]);
    } elseif ($belum_tayang) {
        eksekusi($conn, "UPDATE menu SET nama_menu = ?, deskripsi = ?, harga = ?, gambar = COALESCE(?, gambar), status_moderasi = 'menunggu_tambah' WHERE id_menu = ?", 'ssdsi', [$nama, $deskripsi, $harga, $gambar, $id]);
    } elseif ($menu) {
        $usulan = json_encode(['nama_menu' => $nama, 'deskripsi' => $deskripsi, 'harga' => $harga, 'gambar' => $gambar ?? $menu['gambar']]);
        eksekusi($conn, "UPDATE menu SET status_moderasi = 'menunggu_ubah', data_usulan_json = ? WHERE id_menu = ?", 'si', [$usulan, $id]);
    }
    return hasil('Pengajuan menu dikirim dan menunggu persetujuan admin.');
}

// Admin menyetujui/menolak pengajuan tambah, ubah, atau hapus menu.
function moderasi_menu(mysqli $conn, string $aksi, int $id): array
{
    $m = ambil_satu($conn, "SELECT * FROM menu WHERE id_menu = ? AND status_moderasi LIKE 'menunggu%'", 'i', [$id]);
    $jenis = $m['status_moderasi'] ?? '';
    if ($aksi === 'setujui' && $jenis === 'menunggu_hapus') {
        eksekusi($conn, 'DELETE FROM menu WHERE id_menu = ?', 'i', [$id]);
    } elseif ($aksi === 'setujui' && $jenis === 'menunggu_ubah') {
        $u = json_decode((string) $m['data_usulan_json'], true);
        eksekusi($conn, "UPDATE menu SET nama_menu = ?, deskripsi = ?, harga = ?, gambar = ?, status_moderasi = 'disetujui', data_usulan_json = NULL WHERE id_menu = ?",
            'ssdsi', [$u['nama_menu'], $u['deskripsi'], $u['harga'], $u['gambar'], $id]);
    } elseif ($m) {
        // Tolak tambah => ditolak; tolak ubah/hapus => kembali ke versi yang sudah disetujui.
        $status = ($aksi === 'tolak' && $jenis === 'menunggu_tambah') ? 'ditolak' : 'disetujui';
        eksekusi($conn, 'UPDATE menu SET status_moderasi = ?, data_usulan_json = NULL WHERE id_menu = ?', 'si', [$status, $id]);
    }
    return $m
        ? hasil('Pengajuan menu ' . ($aksi === 'setujui' ? 'disetujui.' : 'ditolak.'))
        : hasil('Pengajuan tidak ditemukan.', 'danger');
}

// ---- Aliran data keluar untuk tampilan ----

// Katalog: menu tayang yang stoknya tersedia, dari merchant yang tidak diban.
function ambil_katalog(mysqli $conn): array
{
    return ambil_semua($conn, 'SELECT m.*, p.nama AS nama_merchant FROM menu m JOIN pengguna p ON p.id_pengguna = m.id_merchant
        WHERE ' . MENU_TAMPIL . " AND m.status_stok = 'tersedia' AND p.status_akun <> 'ban_permanen' ORDER BY p.nama, m.nama_menu");
}

function ambil_menu_merchant(mysqli $conn, int $id_merchant): array
{
    return ambil_semua($conn, 'SELECT * FROM menu WHERE id_merchant = ? ORDER BY id_menu DESC', 'i', [$id_merchant]);
}

function ambil_pengajuan_menu(mysqli $conn): array
{
    return ambil_semua($conn, "SELECT m.*, p.nama AS nama_merchant FROM menu m JOIN pengguna p ON p.id_pengguna = m.id_merchant
        WHERE m.status_moderasi LIKE 'menunggu%' ORDER BY m.id_menu");
}
