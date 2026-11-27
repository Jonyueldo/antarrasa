<?php
declare(strict_types=1);

// Proses DFD 5.0 Kelola Ulasan (tabel pesanan): rating & ulasan sekali untuk pesanan selesai.

// Prosedur utama 5.0. $data: id_pesanan, rating (1-5), ulasan.
function kelola_ulasan(mysqli $conn, array $saya, array $data): array
{
    $rating = (int) ($data['rating'] ?? 0);
    $n = $saya['peran'] === 'pelanggan' && $rating >= 1 && $rating <= 5
        ? eksekusi($conn, "UPDATE pesanan SET rating = ?, ulasan = ? WHERE id_pesanan = ? AND id_pelanggan = ?
            AND status_pesanan = 'selesai' AND rating IS NULL", 'isii', [$rating, trim((string) ($data['ulasan'] ?? '')), (int) ($data['id_pesanan'] ?? 0), $saya['id']])
        : 0;
    return $n > 0 ? hasil('Terima kasih atas ulasan Anda.') : hasil('Ulasan tidak dapat disimpan.', 'danger');
}
