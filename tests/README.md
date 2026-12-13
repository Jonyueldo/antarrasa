# Pengujian AntarRasa (Minggu 13)

Alat uji black box dan white box. Semuanya ditulis prosedural (fungsi PHP biasa, tanpa class, PHPUnit, atau Composer).
Pengujian **tidak menyentuh data asli**: database yang dipakai adalah `antarrasa_uji`, dan kode yang disajikan adalah salinan `git archive HEAD` di folder sementara.

| Berkas | Isi |
|---|---|
| `lib_uji.php` | Fungsi bantu bersama: koneksi DB, `php -S`, curl + cookie jar per pengguna, token CSRF, pencatat hasil |
| `siapkan_uji.php` | Mencatat jumlah baris `antarrasa_db`, membuat ulang `antarrasa_uji` dari `database/antarrasa.sql`, menyalin kode, menyalakan server, dan membuat 7 akun lewat form `register.php` |
| `uji_blackbox.php` | 48 test case black box BB-01 s/d BB-48 lewat HTTP → `hasil/hasil_blackbox.json` |
| `uji_whitebox.php` | White box WB-1 s/d WB-6 (basis path, condition, loop, BVA) dengan memanggil fungsi langsung → `hasil/hasil_whitebox.json` |
| `buat_laporan.php` | Menyusun `hasil/HASIL_PENGUJIAN.md` dari berkas JSON |
| `bersihkan_uji.php` | Menghentikan server, `DROP DATABASE antarrasa_uji`, menghapus folder sementara, dan membandingkan jumlah baris `antarrasa_db` |

## Prasyarat
- XAMPP di `C:\xampp` dengan PHP 8.5 CLI (`C:\xampp\php\php.exe`) dan `php-cgi.exe` (ada bawaan XAMPP). Ekstensi `curl`, `mysqli`, `mbstring`, `fileinfo`, dan `phar` aktif.
- MySQL/MariaDB XAMPP berjalan di `127.0.0.1:3306` dengan user `root` tanpa sandi. Nyalakan lewat XAMPP Control Panel atau:
  `C:\xampp\mysql\bin\mysqld.exe --defaults-file=C:\xampp\mysql\bin\my.ini --standalone` (biarkan jendelanya terbuka).
- Port `8099` dan `8100` bebas. Apache tidak perlu dinyalakan.
- `git` ada di PATH. Kode yang diuji adalah **commit HEAD**, jadi commit dulu perubahan yang ingin diuji.

## Menjalankan (PowerShell)
```powershell
cd C:\xampp\htdocs\antarrasa
C:\xampp\php\php.exe tests\siapkan_uji.php     # DB uji + salinan kode + php -S :8099/:8100 + 7 akun
C:\xampp\php\php.exe tests\uji_blackbox.php    # BB-01..BB-48 (sekitar 1 menit)
C:\xampp\php\php.exe tests\uji_whitebox.php    # WB-1..WB-6
C:\xampp\php\php.exe tests\bersihkan_uji.php   # hentikan server, DROP antarrasa_uji, bandingkan antarrasa_db
C:\xampp\php\php.exe tests\buat_laporan.php    # tulis tests\hasil\HASIL_PENGUJIAN.md
```
Jangan menyalurkan keluaran `siapkan_uji.php` ke pipe (`| Tee-Object`, `| tail`). Di Windows, proses `php -S` yang dinyalakannya mewarisi handle stdout, sehingga pipe baru selesai setelah server dihentikan. Kalau perlu log, alihkan ke berkas (`> siapkan.log`).

Urutannya penting: black box dijalankan pada DB yang baru disiapkan (test saling bergantung secara berurutan, misalnya pesanan BB-23 dipakai lagi di BB-26 dan BB-33). White box membuat datanya sendiri (akun berawalan `wb_`), jadi boleh dijalankan sebelum atau sesudah black box. Untuk mengulang, mulai lagi dari `siapkan_uji.php`.

Akun data awal (semua dengan kata sandi `rahasia1`): `admin_uji` (akun pertama, otomatis admin), `pelanggan_uji`, `pelanggan_dua`, `merchant_uji`, `merchant_dua`, `driver_uji`, `driver_dua`.

## Cara kerja singkat
- **Black box:** setiap pengguna punya cookie jar sendiri (`jar_<pengguna>.txt` di folder sementara). Token CSRF diambil dari form halaman, lalu request POST dikirim tanpa mengikuti redirect. Kode HTTP dan header `Location` diperiksa, redirect diikuti sekali untuk membaca pesan flash, dan isi DB dicek bila perlu.
  BB-36 (konkurensi) mengirim dua request "terima" secara paralel lewat `curl_multi` ke **dua proses** `php -S` (`:8099` dan `:8100`, docroot dan DB sama). Ini perlu karena satu `php -S` di Windows melayani request satu per satu.
- **White box:** fungsi dari salinan HEAD di-`require` dan dipanggil langsung dengan koneksi ke `antarrasa_uji`. `proses_login()` (yang berakhir di `alihkan()` → `exit`) dijalankan di proses `php-cgi` terpisah. Proses itu menangkap `$_SESSION` dan header `Location` lewat `register_shutdown_function` (di CLI, `headers_list()` selalu kosong). Jalur kegagalan di dalam transaksi dipicu dengan `SET SESSION TRANSACTION READ ONLY`, FK yang tidak ada, atau CHECK `jumlah > 0`, tanpa mengubah kode.
- Server uji dijalankan dengan `error_reporting=-1` dan log ke berkas. Isinya disalin ke `hasil/log_php_server.txt` saat dibersihkan.

## Membersihkan
`bersihkan_uji.php` menghentikan kedua server (PID dari `netstat`), menjalankan `DROP DATABASE antarrasa_uji`, menghapus `%TEMP%\antarrasa_uji_kerja` (salinan kode, jar, sesi, log), lalu menulis jumlah baris `antarrasa_db` sebelum/sesudah ke `hasil/baris_asli.json`. Skrip keluar dengan kode 1 bila jumlahnya berbeda.
Jika MySQL dinyalakan manual untuk pengujian, matikan lagi dengan `C:\xampp\mysql\bin\mysqladmin.exe -u root shutdown`.

Alat uji hanya bisa dijalankan dari command line. `tests/.htaccess` menolak akses lewat Apache, dan `lib_uji.php` menolak SAPI selain CLI.
