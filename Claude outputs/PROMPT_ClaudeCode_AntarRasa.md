Kamu bekerja di proyek PHP prosedural "AntarRasa" (folder ini, dijalankan di XAMPP: Apache + PHP + MySQL, database `antarrasa_db` dari `database/antarrasa.sql`). Ada dua tugas: (A) menambah halaman login terpisah per peran, dan (B) menyelaraskan struktur kode dengan laporan SRS kelompok. Baca dulu semua file (`*.php`, `includes/`, `config/database.example.php`, `database/antarrasa.sql`) sebelum mengubah apa pun.

## Aturan umum (wajib)
- Tetap paradigma terstruktur/prosedural: fungsi dan prosedur PHP biasa, TANPA class/OOP, tanpa framework, tanpa Composer.
- Perilaku yang sudah benar TIDAK boleh berubah (alur keranjang satu merchant, checkout bertransaksi, moderasi menu, alur driver dengan UPDATE bersyarat, ulasan sekali, laporan & sanksi, admin tidak bisa disanksi).
- Pertahankan keamanan yang sudah ada: `cek_csrf()` di setiap POST, prepared statement lewat `kueri()/ambil_semua()/ambil_satu()/eksekusi()`, `e()` untuk output, `password_hash/password_verify`, `session_regenerate_id`, pengecekan ulang akun ke database di `wajib_login()`.
- Skema database TIDAK diubah. Jangan sentuh `config/database.php` dan isi `uploads/`.
- Gaya kode mengikuti yang sudah ada: `declare(strict_types=1);`, nama fungsi & variabel bahasa Indonesia snake_case, komentar singkat bahasa Indonesia, Bootstrap 5 dari CDN.
- Sebelum mengubah file, cek apakah folder ini repo git. Jika belum, jalankan `git init` dan commit keadaan awal sebagai cadangan. Commit lagi setelah tiap tugas selesai.

## Tugas A — Login terpisah untuk Pelanggan, Merchant, Driver, Admin
1. Ubah `login.php` menjadi halaman pilihan "Masuk sebagai": empat kartu/tombol besar (Pelanggan, Merchant, Driver, Admin), masing-masing berisi ikon/teks singkat dan mengarah ke halaman login yang berbeda:
   - `login_pelanggan.php`, `login_merchant.php`, `login_driver.php`, `login_admin.php`.
2. Keempat halaman login memakai SATU prosedur bersama (mis. `proses_login(mysqli $conn, string $peran_halaman): ?string` yang mengembalikan pesan galat atau melakukan redirect) dan satu template tampilan bersama (mis. `includes/form_login.php`), sehingga tiap file login hanya beberapa baris yang mengisi `$peran_halaman` lalu memuat prosedur & template. Jangan menyalin-tempel logika login empat kali.
3. Aturan login per halaman (urutan pengecekan mengikuti P-SPEC 1.0 di laporan):
   - username/kata sandi salah → "Username atau kata sandi salah."
   - akun diban/disuspend → pesan dari `pesan_blokir()` (tetap seperti sekarang).
   - kredensial benar tetapi peran akun ≠ peran halaman → tolak, jangan buat sesi, tampilkan "Akun ini terdaftar sebagai {Peran}. Silakan masuk melalui halaman login {Peran}." beserta tautan ke halaman yang benar.
   - berhasil → `masuk_sesi()` lalu arahkan ke beranda peran (pelanggan → `index.php`, merchant → `merchant.php`, driver → `riwayat.php`, admin → `admin.php`).
4. Tampilan tiap halaman login dibedakan jelas: judul "Masuk sebagai {Peran}", warna aksen berbeda per peran (tetap selaras tema merah AntarRasa), dan tautan "← Pilih peran lain" ke `login.php`.
5. Pendaftaran: halaman login Pelanggan/Merchant/Driver punya tautan "Belum punya akun? Daftar" ke `register.php?peran={peran}` yang otomatis memilih peran itu di dropdown. Halaman login Admin TIDAK punya tautan daftar (admin = pengguna pertama yang mendaftar, aturan ini tetap).
6. Sesuaikan semua titik masuk:
   - `wajib_login()`: bila belum login atau akun diblokir, arahkan ke halaman login peran yang diminta jika tepat satu peran disyaratkan (mis. `wajib_login($conn, 'merchant')` → `login_merchant.php`); selain itu ke `login.php`.
   - `logout.php` → `login.php`; tautan "Masuk" di `includes/header.php` → `login.php`.
   - Jika pengguna yang sudah login membuka halaman login mana pun → arahkan ke beranda perannya.
   - Setelah registrasi berhasil, perilaku tetap seperti sekarang (langsung masuk dan diarahkan ke beranda peran).

## Tugas B — Selaraskan kode dengan laporan SRS (satu prosedur per proses DFD)
Laporan memodelkan sistem dengan DFD Level 1 berisi 6 proses, dan bab 3.4 menyatakan setiap proses diimplementasikan sebagai satu prosedur. Saat ini logika POST masih langsung di file halaman. Pindahkan logika pemrosesan ke folder `includes/proses/` (satu file per proses), sementara file halaman hanya menjadi "boundary": memanggil `mulai_sesi()`, `wajib_login()`, `cek_csrf()`, memanggil prosedur, lalu menampilkan HTML.

| Proses DFD | File baru | Prosedur utama | Halaman pemanggil | Tabel |
|---|---|---|---|---|
| 1.0 Kelola Akun | `includes/proses/akun.php` | `kelola_akun()` (berisi/menjalankan `proses_registrasi()` dan `proses_login()`) | `register.php`, `login_*.php` | pengguna |
| 2.0 Kelola Menu | `includes/proses/menu.php` | `kelola_menu()` (aksi simpan/hapus/stok merchant, setujui/tolak admin) | `merchant.php`, `admin.php` | menu |
| 3.0 Kelola Pesanan | `includes/proses/pesanan.php` | `kelola_pesanan()` (tambah ke keranjang, ubah jumlah, checkout, ambil riwayat per peran) + `hitung_total_harga()` | `index.php`, `pesanan.php`, `riwayat.php` | pengguna, menu, pesanan, detail_pesanan |
| 4.0 Kelola Pengantaran | `includes/proses/pengantaran.php` | `kelola_pengantaran()` + `ambil_daftar_tugas()`, `buat_koordinat_simulasi()`, `hitung_estimasi()` | `riwayat.php` (peran driver) | pesanan, detail_pesanan |
| 5.0 Kelola Ulasan | `includes/proses/ulasan.php` | `kelola_ulasan()` | `riwayat.php` (peran pelanggan) | pesanan |
| 6.0 Kelola Laporan & Sanksi | `includes/proses/laporan.php` | `kelola_laporan()` + `verifikasi_laporan()`, `ubah_sanksi()` | `laporan.php`, `admin.php` | pengguna, pesanan, laporan |

Ketentuan:
- Parameter prosedur = aliran data masuk (mis. `kelola_pesanan(mysqli $conn, array $saya, string $aksi, array $data)`), nilai kembali = aliran data keluar/pesan hasil. Tidak boleh membaca `$_POST` langsung di dalam prosedur; halaman yang meneruskan datanya.
- `hitung_total_harga()` menghitung subtotal = harga × jumlah dan total = Σ subtotal (dipakai `detail_keranjang()` dan checkout).
- Fungsi bantu umum (CSRF, sesi, query, format) tetap di `includes/fungsi.php`; `config/database.example.php` (dan `config/database.php` milik pengguna, tanpa diubah) cukup tetap memuat `fungsi.php`. Muat file proses yang dibutuhkan dengan `require_once` di halaman masing-masing (atau satu loader `includes/proses/semua.php`).
- Samakan teks pesan dengan laporan: "Alamat wajib diisi", "Checkout gagal: ada menu yang habis", "Keranjang hanya boleh berisi menu dari satu merchant", "Pesanan sudah diambil atau statusnya berubah", "Terima kasih atas ulasan Anda", "Ulasan tidak dapat disimpan", "Laporan terkirim". Pesan lain biarkan.
- Jangan menambah fitur di luar yang diminta (tanpa pembayaran, promo, chat, notifikasi).

## Verifikasi (wajib, laporkan hasilnya)
1. Jalankan `php -l` pada setiap file PHP yang diubah/dibuat; semua harus "No syntax errors". (Di Windows, PHP XAMPP ada di `C:\xampp\php\php.exe`.)
2. Jika server lokal bisa diakses (`http://localhost/antarrasa/`), uji alur berikut; jika tidak bisa, tuliskan langkah uji manualnya:
   - `login.php` menampilkan 4 tombol, masing-masing membuka halaman login yang benar.
   - Login akun merchant di `login_driver.php` ditolak dengan pesan peran salah dan tidak membuat sesi; login di `login_merchant.php` berhasil → `merchant.php`.
   - Akun ban/suspend tetap ditolak di halaman login perannya.
   - Membuka `merchant.php` tanpa login → diarahkan ke `login_merchant.php`.
   - Alur lengkap tetap jalan: merchant ajukan menu → admin setujui → pelanggan tambah keranjang & checkout → driver terima, mulai antar, perbarui lokasi, konfirmasi → pelanggan beri ulasan → pengguna lapor akun → admin suspend → akun terlapor tidak bisa login.
3. Pastikan tidak ada lagi query SQL/logika bisnis di file halaman selain memanggil prosedur (kecuali pengambilan data tampilan sederhana yang memang milik halaman).

## Keluaran akhir
Buat `CATATAN_PERUBAHAN.md` di root proyek berisi:
- daftar file baru/diubah beserta fungsinya;
- tabel pemetaan final: Proses DFD → file → nama prosedur & fungsi pembantu → halaman pemanggil → tabel (nama persis seperti di kode, untuk memperbarui bab 3.4 dan sequence diagram di laporan);
- daftar URL halaman login baru dan aturan penolakan peran;
- hasil verifikasi (perintah yang dijalankan dan hasilnya) serta hal yang belum bisa diuji.
