-- Migrasi minggu 12: UC-17 Proses Pesanan Masuk (merchant) & UC-18 Batalkan Pesanan (pelanggan).
-- Jalankan: C:\xampp\mysql\bin\mysql.exe -u root < database/migrasi_minggu12.sql
-- Aman untuk data lama dan aman dijalankan ulang:
--   * ENUM baru memuat semua nilai lama, jadi baris yang ada tidak berubah;
--   * ADD COLUMN IF NOT EXISTS (MariaDB XAMPP) dilewati bila kolom sudah ada.
-- Cadangkan dulu: mysqldump.exe -u root --databases antarrasa_db --result-file=database/backup_sebelum_minggu12.sql

USE antarrasa_db;
SET NAMES utf8mb4;

-- Status awal pesanan kini menunggu konfirmasi merchant.
ALTER TABLE pesanan
  MODIFY status_pesanan ENUM('menunggu_merchant', 'diproses', 'menunggu_driver', 'menuju_merchant', 'diantar', 'selesai',
    'ditolak_merchant', 'ditolak_driver', 'dibatalkan') NOT NULL DEFAULT 'menunggu_merchant';

-- Alasan penolakan merchant atau pembatalan pelanggan.
ALTER TABLE pesanan
  ADD COLUMN IF NOT EXISTS alasan_batal VARCHAR(255) NULL AFTER status_pesanan;
