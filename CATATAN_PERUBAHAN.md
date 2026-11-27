# Catatan Perubahan — AntarRasa

Dua tugas: **(A)** halaman login terpisah per peran, **(B)** struktur kode diselaraskan dengan DFD Level 1 laporan SRS (satu prosedur per proses). Paradigma tetap prosedural (tanpa class/OOP, framework, Composer). Skema database, `config/database.php`, dan isi `uploads/` tidak diubah.

Riwayat git (repo baru dibuat untuk cadangan):

| Commit | Isi |
|---|---|
| `4594fd7` | Keadaan awal (cadangan sebelum perubahan) |
| `aff8c9b` | Tugas A — login terpisah per peran |
| `ed948de` | Tugas B — satu prosedur per proses DFD |

`.gitignore` baru: `config/database.php` (kredensial lokal) dan `uploads/menu/*` (gambar unggahan) tidak di-commit.

## 1. Daftar file baru / diubah

### File baru

| File | Fungsi |
|---|---|
| `login_pelanggan.php`, `login_merchant.php`, `login_driver.php`, `login_admin.php` | Halaman login per peran. Hanya mengisi `$peran_halaman`, memanggil `kelola_akun($conn, 'login', ...)`, lalu memuat template. |
| `includes/form_login.php` | Template tampilan login bersama: judul "Masuk sebagai {Peran}", warna aksen per peran, tautan "← Pilih peran lain", tautan daftar (kecuali admin), pesan galat + tautan ke halaman login yang benar. |
| `includes/proses/akun.php` | Proses 1.0 Kelola Akun. |
| `includes/proses/menu.php` | Proses 2.0 Kelola Menu. |
| `includes/proses/pesanan.php` | Proses 3.0 Kelola Pesanan (termasuk `hitung_total_harga()` dan `detail_keranjang()` yang dipindah dari `fungsi.php`). |
| `includes/proses/pengantaran.php` | Proses 4.0 Kelola Pengantaran (konstanta `ALUR_DRIVER` dipindah dari `riwayat.php`). |
| `includes/proses/ulasan.php` | Proses 5.0 Kelola Ulasan. |
| `includes/proses/laporan.php` | Proses 6.0 Kelola Laporan & Sanksi. |
| `includes/proses/semua.php` | Loader yang memuat keenam file proses. |
| `.gitignore`, `CATATAN_PERUBAHAN.md` | — |

### File diubah

| File | Perubahan |
|---|---|
| `includes/fungsi.php` | + `LABEL_PERAN`, `beranda_peran()`, `halaman_login()`, `hasil()`, `terapkan_hasil()`. `wajib_login()` mengarahkan ke `login_{peran}.php` bila tepat satu peran disyaratkan, selain itu ke `login.php`. `detail_keranjang()` dipindah ke proses 3.0. |
| `login.php` | Menjadi halaman pilihan "Masuk sebagai" dengan 4 kartu. |
| `register.php` | Boundary proses 1.0; `?peran=` memilih peran otomatis di dropdown. |
| `index.php`, `pesanan.php`, `merchant.php`, `riwayat.php`, `laporan.php`, `admin.php` | Menjadi boundary saja: `mulai_sesi()` → `wajib_login()` → `cek_csrf()` → panggil prosedur → `terapkan_hasil()` (flash + redirect) / tampilkan HTML. Tidak ada lagi SQL di file halaman. |
| `admin.php` | Nilai tombol hapus akun diganti dari `hapus` menjadi `hapus_akun`, supaya tidak tertukar dengan aksi menu. |

`logout.php` dan tautan "Masuk" di `includes/header.php` sudah mengarah ke `login.php`, jadi tidak perlu diubah.

### Pola aliran data

- **Masuk:** halaman menyusun array `$data` dari `$_POST`/`$_FILES`. Prosedur tidak membaca `$_POST` langsung.
- **Keluar (aksi):** `hasil(pesan, tipe, ke?)` → `['pesan', 'tipe', 'ke']`. Halaman memanggil `terapkan_hasil($hasil, $url_default)`.
- **Keluar (login/registrasi):** `null` bila berhasil (langsung redirect), atau galat `['pesan', 'peran_benar']`. `peran_benar` diisi pada penolakan peran untuk membangun tautan ke halaman login yang benar. Ini penyesuaian dari usulan `?string` di prompt, karena pesan penolakan harus disertai tautan.
- **Keluar (data tampilan):** fungsi `ambil_*()` mengembalikan baris data.

## 2. Tabel pemetaan final (untuk bab 3.4 & sequence diagram)

| Proses DFD | File | Prosedur utama | Fungsi pembantu | Halaman pemanggil | Tabel |
|---|---|---|---|---|---|
| 1.0 Kelola Akun | `includes/proses/akun.php` | `kelola_akun(mysqli $conn, string $aksi, array $data): ?array` — aksi `login`, `registrasi` | `proses_login($conn, $peran_halaman, $data)`, `proses_registrasi($conn, $data)`, `alihkan_jika_login()`; dari `fungsi.php`: `cari_pengguna()`, `pesan_blokir()`, `masuk_sesi()`, `beranda_peran()`, `halaman_login()` | `login_pelanggan.php`, `login_merchant.php`, `login_driver.php`, `login_admin.php`, `register.php` (`login.php` hanya `alihkan_jika_login()`) | pengguna |
| 2.0 Kelola Menu | `includes/proses/menu.php` | `kelola_menu(mysqli $conn, array $saya, string $aksi, array $data): array` — merchant: `simpan`, `hapus`, `stok`; admin: `setujui`, `tolak` | `simpan_menu()`, `moderasi_menu()`, `ambil_katalog()`, `ambil_menu_merchant()`, `ambil_pengajuan_menu()`; dari `fungsi.php`: `unggah_gambar()` | `merchant.php`, `admin.php`, `index.php` (katalog) | menu (+ pengguna untuk nama merchant) |
| 3.0 Kelola Pesanan | `includes/proses/pesanan.php` | `kelola_pesanan(mysqli $conn, array $saya, string $aksi, array $data): array` — `tambah`, `ubah`, `checkout`, `riwayat` | `hitung_total_harga(array $baris): array`, `detail_keranjang()`, `tambah_ke_keranjang()`, `ubah_jumlah_keranjang()`, `checkout()`, `ambil_riwayat()`, `ambil_pesanan_lengkap()` | `index.php`, `pesanan.php`, `riwayat.php` | pengguna, menu, pesanan, detail_pesanan |
| 4.0 Kelola Pengantaran | `includes/proses/pengantaran.php` | `kelola_pengantaran(mysqli $conn, array $saya, string $aksi, array $data): array` — `terima`, `tolak`, `antar`, `lokasi`, `selesai` | `ambil_daftar_tugas()`, `buat_koordinat_simulasi()`, `hitung_estimasi()`; konstanta `ALUR_DRIVER` | `riwayat.php` (peran driver) | pesanan, detail_pesanan |
| 5.0 Kelola Ulasan | `includes/proses/ulasan.php` | `kelola_ulasan(mysqli $conn, array $saya, array $data): array` | — | `riwayat.php` (peran pelanggan) | pesanan |
| 6.0 Kelola Laporan & Sanksi | `includes/proses/laporan.php` | `kelola_laporan(mysqli $conn, array $saya, string $aksi, array $data): array` — pengguna: `kirim`; admin: `suspend`, `ban`, `tolak_laporan`, `pulihkan`, `hapus_akun` | `kirim_laporan()`, `verifikasi_laporan()`, `ubah_sanksi()`, `ambil_akun_terlapor()`, `ambil_laporan_saya()`, `ambil_laporan_menunggu()`, `ambil_daftar_akun()` | `laporan.php`, `admin.php` | pengguna, pesanan, laporan |

Catatan pemetaan:
- `kelola_pesanan('riwayat')` meneruskan peran driver ke `ambil_daftar_tugas()` (4.0). Sebaliknya, `ambil_daftar_tugas()` memakai `ambil_pesanan_lengkap()` (3.0). Karena itu halaman memuat semua proses lewat `semua.php`.
- "Aktifkan kembali" dan "Hapus akun" di panel admin ditempatkan di 6.0 (melalui `ubah_sanksi()` dan `hapus_akun`) karena tabel prompt hanya memetakan `admin.php` ke 2.0 dan 6.0. Jika laporan menempatkan hapus akun di 1.0, cukup pindahkan cabang `hapus_akun`.
- `ubah_sanksi()` selalu menyertakan syarat `peran <> 'admin'`, sehingga admin tetap tidak bisa disanksi.

### Teks pesan yang disamakan dengan laporan

| Sebelum | Sesudah |
|---|---|
| Alamat pengiriman wajib diisi. | **Alamat wajib diisi.** |
| Checkout gagal: ada menu yang habis atau tidak lagi tersedia. Periksa keranjang Anda. | **Checkout gagal: ada menu yang habis.** |
| Keranjang hanya boleh berisi menu dari satu merchant. Selesaikan atau kosongkan keranjang dulu. | **Keranjang hanya boleh berisi menu dari satu merchant.** |
| Aksi tidak dapat dilakukan (pesanan sudah diambil atau statusnya berubah). | **Pesanan sudah diambil atau statusnya berubah.** |
| Terima kasih atas ulasan Anda. / Ulasan tidak dapat disimpan. | (sudah sama) |
| Laporan terkirim dan akan ditinjau admin. | **Laporan terkirim.** |

## 3. Halaman login baru & aturan penolakan peran

| URL | Peran | Tautan daftar | Beranda setelah masuk |
|---|---|---|---|
| `http://localhost/antarrasa/login.php` | Pilihan peran (4 kartu) | `register.php` | — |
| `http://localhost/antarrasa/login_pelanggan.php` | Pelanggan | `register.php?peran=pelanggan` | `index.php` |
| `http://localhost/antarrasa/login_merchant.php` | Merchant | `register.php?peran=merchant` | `merchant.php` |
| `http://localhost/antarrasa/login_driver.php` | Driver | `register.php?peran=driver` | `riwayat.php` |
| `http://localhost/antarrasa/login_admin.php` | Admin | **tidak ada** (admin = pengguna pertama yang mendaftar) | `admin.php` |

Urutan pengecekan `proses_login()` (P-SPEC 1.0):
1. Username tidak ada atau kata sandi salah → "Username atau kata sandi salah."
2. Akun diban/disuspend → pesan dari `pesan_blokir()`.
3. Peran akun ≠ peran halaman → **ditolak tanpa membuat sesi**: "Akun ini terdaftar sebagai {Peran}. Silakan masuk melalui halaman login {Peran}." disertai tautan ke halaman login peran tersebut.
4. Berhasil → `masuk_sesi()` (dengan `session_regenerate_id`) → redirect ke beranda peran.

Aturan lain:
- Pengguna yang sudah login dan membuka `login.php`, `login_*.php`, atau `register.php` diarahkan ke beranda perannya.
- `wajib_login($conn, 'merchant')` tanpa sesi → `login_merchant.php`. Hal yang sama berlaku untuk `admin` → `login_admin.php` dan `pelanggan` (`pesanan.php`, POST katalog) → `login_pelanggan.php`. Halaman multi-peran (`riwayat.php`, `laporan.php`) → `login.php`.
- `logout.php` → `login.php`.

Warna aksen: Pelanggan `#dc3545` (merah), Merchant `#e8590c` (jingga), Driver `#c2255c` (merah muda tua), Admin `#7f1d1d` (merah marun).

## 4. Hasil verifikasi

### 4.1 `php -l` (PHP 8.5.12, `C:\xampp\php\php.exe`)

Dijalankan pada seluruh 25 file PHP proyek (semua halaman, `includes/*.php`, `includes/proses/*.php`, `config/database.example.php`). Hasilnya **"No syntax errors detected"** untuk semuanya.

### 4.2 Uji alur end-to-end

Saat pengujian, Apache/MySQL XAMPP sedang mati (`http://localhost/antarrasa/` tidak bisa diakses). Agar data asli di `antarrasa_db` tidak tersentuh, pengujian dilakukan dengan cara berikut:
- MySQL XAMPP dinyalakan sementara, lalu dibuat database terpisah `antarrasa_uji` dari `database/antarrasa.sql`.
- Salinan proyek (`git archive HEAD`) dengan `config/database.php` yang menunjuk ke `antarrasa_uji` disajikan lewat `php -S 127.0.0.1:8099`.
- Skrip curl (`uji_alur.sh`) dijalankan dengan satu cookie jar per pengguna, ditambah cek langsung ke database.
- Setelah selesai, `antarrasa_uji` dihapus, server PHP dihentikan, dan MySQL dimatikan kembali. Jumlah baris `antarrasa_db.pengguna` tetap 5 seperti sebelum pengujian.

**Hasil: 65 cek lulus, 0 gagal. Log server tidak berisi warning/notice/error PHP.** Cakupan:

- Registrasi: pendaftar pertama menjadi admin → `admin.php`; tiap peran → beranda yang benar; `register.php?peran=driver` memilih Driver otomatis.
- `login.php` menampilkan 4 tombol ke `login_{pelanggan,merchant,driver,admin}.php`. Tiap halaman berjudul "Masuk sebagai {Peran}" dan punya "← Pilih peran lain". Halaman admin tanpa tautan daftar; merchant menautkan `register.php?peran=merchant`.
- Akun merchant di `login_driver.php` ditolak dengan pesan peran + tautan `login_merchant.php`, tanpa redirect dan **tanpa sesi** (`riwayat.php` tetap mengarah ke `login.php`). Kata sandi salah → pesan kredensial.
- Login tiap peran di halamannya → `merchant.php` / `riwayat.php` / `index.php` / `admin.php`. Pengguna yang sudah login dan membuka halaman login diarahkan ke beranda perannya.
- Tanpa login: `merchant.php` → `login_merchant.php`, `admin.php` → `login_admin.php`, `pesanan.php` → `login_pelanggan.php`, `laporan.php`/`riwayat.php` → `login.php`.
- Alur lengkap: merchant mengajukan 2 menu (1 dengan gambar PNG) → admin menyetujui → menu tampil di katalog → pelanggan menambah ke keranjang, mengubah jumlah, total Rp 35.000 (2×15.000 + 1×5.000, dari `hitung_total_harga()`).
- Checkout tanpa alamat → "Alamat wajib diisi."; checkout dengan menu habis → "Checkout gagal: ada menu yang habis." dan tidak ada pesanan tersimpan (rollback); checkout sah → `riwayat.php`, `total_harga` = 35000 dengan 2 baris `detail_pesanan`.
- Keranjang dua merchant ditolak: "Keranjang hanya boleh berisi menu dari satu merchant."
- Driver menerima pesanan; driver lain mencoba "Mulai Antar" dan ditolak: "Pesanan sudah diambil atau statusnya berubah." (UPDATE bersyarat). Mulai antar tanpa GPS → koordinat simulasi + estimasi 15–30 menit; perbarui lokasi dengan GPS → koordinat tersimpan; konfirmasi → `selesai`.
- Ulasan pertama → "Terima kasih atas ulasan Anda."; ulasan kedua → "Ulasan tidak dapat disimpan." (rating tetap 5).
- Lapor akun → "Laporan terkirim."; melaporkan admin ditolak.
- Admin suspend melalui verifikasi laporan → driver ditolak di `login_driver.php` ("Akun Anda disuspend. Sisa waktu: …") dan sesi lamanya ikut diputus. Ban → pelanggan ditolak di `login_pelanggan.php` ("Akun Anda diblokir permanen.").
- "Aktifkan kembali" memulihkan driver (bisa login lagi); pemulihan/sanksi akun admin gagal (terkunci); hapus akun berhasil.
- POST dengan token CSRF salah → HTTP 400; `logout.php` → `login.php`.

### 4.3 Tidak ada SQL di file halaman

Pencarian `SELECT|INSERT|UPDATE|DELETE|eksekusi(|ambil_semua|ambil_satu|mysqli_|$_SESSION[` di `*.php` root proyek tidak menemukan hasil. Semua kueri ada di `includes/proses/*.php` dan fungsi bantu di `includes/fungsi.php`.

### 4.4 Belum diuji

- Tampilan visual (warna aksen, tata letak kartu di ponsel) belum dilihat di browser; hanya diperiksa lewat HTML.
- Pengujian dilakukan dengan `php -S`, bukan Apache XAMPP. Kode tidak bergantung pada fitur khusus Apache, tetapi `uploads/menu/.htaccess` hanya berlaku di Apache.
- GPS browser (`navigator.geolocation`) dan peta Leaflet tidak diuji; nilai lat/lng dikirim langsung lewat POST.
- Alur ubah/hapus menu yang sudah tayang (`menunggu_ubah`/`menunggu_hapus`) dan "tolak" moderasi tidak diuji end-to-end. Kodenya dipindah apa adanya ke `simpan_menu()`/`moderasi_menu()`.

### Langkah uji manual di XAMPP

1. Nyalakan Apache & MySQL di XAMPP Control Panel, lalu buka `http://localhost/antarrasa/login.php` dan pastikan 4 kartu tampil.
2. Masuk dengan akun merchant di `login_driver.php`: pesan peran salah dan tautan ke halaman Merchant harus muncul, dan navbar tetap menampilkan "Masuk".
3. Masuk di `login_merchant.php` → `merchant.php`.
4. Ulangi alur lengkap di bagian 4.2 dengan browser, termasuk GPS dan peta pada `riwayat.php`.
