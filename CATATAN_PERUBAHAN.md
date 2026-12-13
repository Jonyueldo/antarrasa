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

---

# Minggu 12 — Proses pesanan merchant & pembatalan

Dua use case baru melengkapi alur pesanan:
- **UC-17 Proses Pesanan Masuk** (aktor Merchant): merchant menerima atau menolak pesanan baru, lalu menandainya "siap diambil".
- **UC-18 Batalkan Pesanan** (aktor Pelanggan, «extend» UC-09 Lihat Riwayat Pesanan): pelanggan membatalkan pesanan yang belum diterima merchant.

Paradigma tetap prosedural. Pola boundary → prosedur → `hasil()` dipertahankan, dan semua perubahan status memakai UPDATE bersyarat. `config/database.php` dan `uploads/` tidak diubah.

| Commit | Isi |
|---|---|
| `05f29f2` | Tugas 1 — migrasi database (`migrasi_minggu12.sql`, `antarrasa.sql`, `.gitignore`) |
| `21d576c` | Tugas 2 — alur status di proses 3.0 + `LABEL_STATUS` |
| `5fa5812` | Tugas 3 — tampilan `riwayat.php`, badge navbar, keterangan checkout |

Sebelum Tugas 1 tidak ada perubahan pada file yang dilacak git, sehingga tidak perlu commit keadaan awal. Berkas di `Claude outputs/` yang belum dilacak dibiarkan.

## M12-1. Daftar file baru / diubah

| File | Status | Fungsi / perubahan |
|---|---|---|
| `database/migrasi_minggu12.sql` | baru | Migrasi untuk database yang sudah berisi data: `status_pesanan` menjadi ENUM 9 nilai dengan DEFAULT `'menunggu_merchant'` (semua nilai lama tetap valid), ditambah kolom `alasan_batal VARCHAR(255) NULL` (`ADD COLUMN IF NOT EXISTS`, sehingga aman dijalankan ulang). |
| `database/backup_sebelum_minggu12.sql` | baru, **tidak di-commit** | Cadangan `antarrasa_db` sebelum migrasi (`mysqldump --result-file`, UTF-8). |
| `database/antarrasa.sql` | diubah | Instalasi baru langsung memakai ENUM baru dan kolom `alasan_batal`. |
| `.gitignore` | diubah | + `database/backup_sebelum_minggu12.sql` (berisi data asli). |
| `includes/proses/pesanan.php` | diubah | Proses 3.0: konstanta `ALUR_MERCHANT` dan `ALUR_PELANGGAN`; cabang aksi baru di `kelola_pesanan()`; fungsi baru `proses_pesanan_merchant()`, `batalkan_pesanan()`, `periksa_alasan()`, `hitung_pesanan_baru()`; `checkout()` menyimpan `menunggu_merchant` dengan pesan sukses baru; urutan `ambil_pesanan_lengkap()` menaruh `menunggu_merchant` paling atas. |
| `includes/fungsi.php` | diubah | `LABEL_STATUS`: 9 status beserta label dan warna badge. |
| `riwayat.php` | diubah | Boundary: aksi `terima_pesanan`/`tolak_pesanan`/`siap_diambil`/`batal` diteruskan ke `kelola_pesanan()`. `$tombol_merchant` dan `$tombol_pelanggan` (pola sama dengan `$tombol_driver`). Modal Bootstrap untuk alasan Tolak/Batalkan. Kotak "Alasan: …" untuk semua peran. |
| `includes/header.php` | diubah | Badge jumlah pesanan baru pada tautan "Pesanan Masuk" milik merchant, diambil dari `hitung_pesanan_baru()` (tanpa SQL di header). |
| `pesanan.php` | diubah | Keterangan di atas tombol "Pesan Sekarang": pesanan menunggu konfirmasi merchant dan masih bisa dibatalkan. |

## M12-2. Tabel transisi status final

Alur lengkap (bagian driver tidak berubah; driver hanya melihat `menunggu_driver` dan pesanan miliknya):

```
checkout ──> menunggu_merchant ──terima_pesanan──> diproses ──siap_diambil──> menunggu_driver ──terima──> menuju_merchant ──antar──> diantar ──selesai──> selesai
                   │ tolak_pesanan (merchant, alasan wajib) ──> ditolak_merchant          └──tolak (driver)──> ditolak_driver
                   │ batal (pelanggan, alasan wajib)        ──> dibatalkan
```

| Aksi (`aksi`) | Aktor | Status asal | Status tujuan | Fungsi | Pesan berhasil |
|---|---|---|---|---|---|
| `checkout` | Pelanggan | — (INSERT) | `menunggu_merchant` | `checkout()` | "Pesanan dibuat dan menunggu konfirmasi merchant. Anda masih bisa membatalkannya selama merchant belum menerima." |
| `terima_pesanan` | Merchant | `menunggu_merchant` | `diproses` | `proses_pesanan_merchant()` | "Pesanan #{id} diterima dan sedang diproses." |
| `tolak_pesanan` | Merchant | `menunggu_merchant` | `ditolak_merchant` (+ `alasan_batal`) | `proses_pesanan_merchant()` | "Pesanan #{id} ditolak." |
| `siap_diambil` | Merchant | `diproses` | `menunggu_driver` | `proses_pesanan_merchant()` | "Pesanan #{id} siap diambil driver." |
| `batal` | Pelanggan | `menunggu_merchant` | `dibatalkan` (+ `alasan_batal`) | `batalkan_pesanan()` | "Pesanan #{id} dibatalkan." |
| `terima` | Driver | `menunggu_driver` | `menuju_merchant` | `kelola_pengantaran()` | "Pesanan #{id}: Driver Menuju Merchant." *(lama)* |
| `tolak` | Driver | `menunggu_driver` | `ditolak_driver` | `kelola_pengantaran()` | "Pesanan #{id}: Ditolak Driver." *(lama)* |
| `antar` | Driver | `menuju_merchant` | `diantar` | `kelola_pengantaran()` | "Pesanan #{id}: Sedang Diantar." *(lama)* |
| `lokasi` | Driver | `diantar` | `diantar` | `kelola_pengantaran()` | "Pesanan #{id}: Sedang Diantar." *(lama)* |
| `selesai` | Driver | `diantar` | `selesai` | `kelola_pengantaran()` | "Pesanan #{id}: Selesai." *(lama)* |

Pesan gagal (tipe `danger`):

| Kondisi | Pesan | Fungsi |
|---|---|---|
| `tolak_pesanan`/`batal`: alasan kosong setelah `trim` (dicek sebelum UPDATE) | "Alasan wajib diisi." | `periksa_alasan()` |
| `tolak_pesanan`/`batal`: alasan lebih dari 255 karakter (hanya mungkin lewat POST manual karena textarea memakai `maxlength="255"`) | "Alasan maksimal 255 karakter." *(tambahan; prompt hanya menyebut batasnya, tidak menyebut teks pesannya)* | `periksa_alasan()` |
| UPDATE mengenai 0 baris: klik ganda, status sudah berubah, atau pesanan bukan milik pengguna yang login | "Pesanan sudah diambil atau statusnya berubah." | `proses_pesanan_merchant()`, `batalkan_pesanan()` |
| Peran tidak sesuai (mis. driver/pelanggan/admin mengirim `terima_pesanan`, merchant mengirim `batal`) | "Aksi tidak diizinkan." | `kelola_pesanan()` |

Syarat UPDATE (seluruhnya prepared statement melalui `eksekusi()`):
- Merchant: `UPDATE pesanan SET status_pesanan = ?, alasan_batal = COALESCE(?, alasan_batal) WHERE id_pesanan = ? AND id_merchant = <id merchant login> AND status_pesanan = <status asal>`
- Pelanggan: `UPDATE pesanan SET status_pesanan = ?, alasan_batal = ? WHERE id_pesanan = ? AND id_pelanggan = <id pelanggan login> AND status_pesanan = 'menunggu_merchant'`

Karena merchant menerima dan pelanggan membatalkan dengan syarat status asal yang sama (`menunggu_merchant`), hanya satu dari keduanya yang bisa berhasil bila terjadi balapan. Pihak lainnya menerima pesan "Pesanan sudah diambil atau statusnya berubah."

Label dan badge (`LABEL_STATUS`, kelas ditempel setelah `bg-`):

| Status | Label | Badge |
|---|---|---|
| `menunggu_merchant` | Menunggu Konfirmasi Merchant | `warning-subtle text-warning-emphasis border border-warning` (kuning muda, bergaris) |
| `diproses` | Sedang Disiapkan Merchant | `dark` |
| `menunggu_driver` | Siap Diambil – Menunggu Driver | `warning text-dark` (warna lama) |
| `menuju_merchant` | Driver Menuju Merchant | `info text-dark` |
| `diantar` | Sedang Diantar | `primary` |
| `selesai` | Selesai | `success` |
| `ditolak_merchant` | Ditolak Merchant | `danger` |
| `ditolak_driver` | Ditolak Driver | `secondary` |
| `dibatalkan` | Dibatalkan | `danger-subtle text-danger-emphasis border border-danger` (merah muda, bergaris) |

## M12-3. Fungsi & konstanta baru / diubah (untuk sequence diagram)

| Signature | Status | Keterangan |
|---|---|---|
| `const ALUR_MERCHANT` | baru | `['terima_pesanan' => ['menunggu_merchant', 'diproses'], 'tolak_pesanan' => ['menunggu_merchant', 'ditolak_merchant'], 'siap_diambil' => ['diproses', 'menunggu_driver']]` |
| `const ALUR_PELANGGAN` | baru | `['batal' => ['menunggu_merchant', 'dibatalkan']]` |
| `kelola_pesanan(mysqli $conn, array $saya, string $aksi, array $data): array` | diubah | Aksi di `ALUR_MERCHANT` → `proses_pesanan_merchant()` hanya bila peran merchant. `batal` → `batalkan_pesanan()` hanya bila peran pelanggan. Selain itu → "Aksi tidak diizinkan." |
| `proses_pesanan_merchant(mysqli $conn, array $saya, string $aksi, array $data): array` | baru | `$data`: `id_pesanan`, `alasan` (wajib untuk `tolak_pesanan`). Menjalankan UPDATE bersyarat lalu `hasil()`. |
| `batalkan_pesanan(mysqli $conn, array $saya, array $data): array` | baru | `$data`: `id_pesanan`, `alasan`. Menjalankan UPDATE bersyarat lalu `hasil()`. |
| `periksa_alasan(string $alasan): ?array` | baru | `null` = sah; `array` = `hasil()` galat ("Alasan wajib diisi." / "Alasan maksimal 255 karakter."). Menerima alasan yang sudah di-`trim`. |
| `hitung_pesanan_baru(mysqli $conn, int $id_merchant): int` | baru | `COUNT(*)` pesanan `menunggu_merchant` milik merchant; dipakai `includes/header.php`. |
| `checkout(mysqli $conn, array $saya, array $data): array` | diubah | INSERT dengan `status_pesanan = 'menunggu_merchant'` secara eksplisit; pesan sukses baru. |
| `ambil_pesanan_lengkap(mysqli $conn, string $where, string $tipe, array $param): array` | diubah (signature tetap) | `ORDER BY status = 'menunggu_merchant' DESC, status IN ('selesai','ditolak_merchant','dibatalkan'), id_pesanan DESC`. Urutan antar-status lama tidak berubah. |
| `const LABEL_STATUS` (`fungsi.php`) | diubah | 9 status (tabel di atas). |

Sequence UC-17 (contoh Terima): Merchant → `riwayat.php` (POST `aksi=terima_pesanan`, `id_pesanan`, `csrf`) → `mulai_sesi()` → `wajib_login($conn)` → `cek_csrf()` → `kelola_pesanan($conn, $saya, 'terima_pesanan', ['id_pesanan', 'alasan'])` → `proses_pesanan_merchant()` → `eksekusi()` (UPDATE bersyarat pada tabel `pesanan`) → `hasil()` → `terapkan_hasil()` (flash + redirect `riwayat.php`). Tolak memakai alur yang sama dengan tambahan `periksa_alasan()` sebelum `eksekusi()`.

Sequence UC-18: Pelanggan → `riwayat.php` → (sama) → `kelola_pesanan($conn, $saya, 'batal', …)` → `batalkan_pesanan()` → `periksa_alasan()` → `eksekusi()` → `hasil()` → `terapkan_hasil()`.

## M12-4. Ringkasan struktur untuk class diagram

Tiap file proses dapat digambarkan sebagai satu "class" `«procedural module»` tanpa atribut. Semua fungsinya publik (PHP prosedural tidak memiliki visibilitas).

**`includes/proses/akun.php` — 1.0 Kelola Akun** · konstanta `PILIHAN_PERAN_DAFTAR`
- `kelola_akun(mysqli $conn, string $aksi, array $data): ?array`
- `proses_login(mysqli $conn, string $peran_halaman, array $data): ?array`
- `proses_registrasi(mysqli $conn, array $data): ?array`
- `alihkan_jika_login(): void`

**`includes/proses/menu.php` — 2.0 Kelola Menu**
- `kelola_menu(mysqli $conn, array $saya, string $aksi, array $data): array`
- `simpan_menu(mysqli $conn, array $saya, int $id, ?array $menu, bool $belum_tayang, array $data): array`
- `moderasi_menu(mysqli $conn, string $aksi, int $id): array`
- `ambil_katalog(mysqli $conn): array`
- `ambil_menu_merchant(mysqli $conn, int $id_merchant): array`
- `ambil_pengajuan_menu(mysqli $conn): array`

**`includes/proses/pesanan.php` — 3.0 Kelola Pesanan** · konstanta `ALUR_MERCHANT`, `ALUR_PELANGGAN` *(baru)*
- `kelola_pesanan(mysqli $conn, array $saya, string $aksi, array $data): array`
- `hitung_total_harga(array $baris): array`
- `detail_keranjang(mysqli $conn): array`
- `tambah_ke_keranjang(mysqli $conn, array $data): array`
- `ubah_jumlah_keranjang(array $data): array`
- `checkout(mysqli $conn, array $saya, array $data): array`
- `periksa_alasan(string $alasan): ?array` *(baru)*
- `proses_pesanan_merchant(mysqli $conn, array $saya, string $aksi, array $data): array` *(baru)*
- `batalkan_pesanan(mysqli $conn, array $saya, array $data): array` *(baru)*
- `hitung_pesanan_baru(mysqli $conn, int $id_merchant): int` *(baru)*
- `ambil_riwayat(mysqli $conn, array $saya): array`
- `ambil_pesanan_lengkap(mysqli $conn, string $where, string $tipe, array $param): array`

**`includes/proses/pengantaran.php` — 4.0 Kelola Pengantaran** · konstanta `ALUR_DRIVER` (tidak berubah)
- `kelola_pengantaran(mysqli $conn, array $saya, string $aksi, array $data): array`
- `ambil_daftar_tugas(mysqli $conn, array $saya): array`
- `buat_koordinat_simulasi(): array`
- `hitung_estimasi(): int`

**`includes/proses/ulasan.php` — 5.0 Kelola Ulasan**
- `kelola_ulasan(mysqli $conn, array $saya, array $data): array`

**`includes/proses/laporan.php` — 6.0 Kelola Laporan & Sanksi**
- `kelola_laporan(mysqli $conn, array $saya, string $aksi, array $data): array`
- `kirim_laporan(mysqli $conn, array $saya, array $data): array`
- `verifikasi_laporan(mysqli $conn, string $aksi, int $id_laporan, int $jam): array`
- `ubah_sanksi(mysqli $conn, int $id_pengguna, string $status, int $jam = 1): int`
- `ambil_akun_terlapor(mysqli $conn, int $id_pelapor): array`
- `ambil_laporan_saya(mysqli $conn, int $id_pelapor): array`
- `ambil_laporan_menunggu(mysqli $conn): array`
- `ambil_daftar_akun(mysqli $conn): array`

`includes/proses/semua.php` hanya loader (tanpa fungsi). Fungsi bantu bersama tetap berada di `includes/fungsi.php` (`hasil()`, `terapkan_hasil()`, `cek_csrf()`, `kueri()`/`ambil_semua()`/`ambil_satu()`/`eksekusi()`, `wajib_login()`, `badge_status()`, dll.; tidak ada fungsi baru di file ini).

**Tabel database** (diambil dari `information_schema` instalasi baru; skema `antarrasa_db` hasil migrasi identik):

| Tabel | Kolom : tipe |
|---|---|
| `pengguna` | `id_pengguna` INT PK AI · `nama` VARCHAR(100) · `username` VARCHAR(50) UNIQUE · `password` VARCHAR(255) · `peran` ENUM('pelanggan','merchant','driver','admin') = 'pelanggan' · `status_akun` ENUM('aktif','suspend_sementara','ban_permanen') = 'aktif' · `suspend_sampai` DATETIME NULL |
| `menu` | `id_menu` INT PK AI · `id_merchant` INT FK→pengguna · `nama_menu` VARCHAR(100) · `deskripsi` TEXT NULL · `harga` DECIMAL(12,2) · `gambar` VARCHAR(255) NULL · `status_stok` ENUM('tersedia','habis') = 'tersedia' · `status_moderasi` ENUM('menunggu_tambah','menunggu_ubah','menunggu_hapus','disetujui','ditolak') = 'menunggu_tambah' · `data_usulan_json` TEXT NULL |
| `pesanan` | `id_pesanan` INT PK AI · `id_pelanggan` INT NULL FK · `id_merchant` INT NULL FK · `id_driver` INT NULL FK · `tanggal_pesan` DATETIME = CURRENT_TIMESTAMP · `alamat_antar` TEXT · `total_harga` DECIMAL(12,2) · **`status_pesanan` ENUM('menunggu_merchant','diproses','menunggu_driver','menuju_merchant','diantar','selesai','ditolak_merchant','ditolak_driver','dibatalkan') = 'menunggu_merchant'** · **`alasan_batal` VARCHAR(255) NULL** *(baru)* · `lat_driver` DECIMAL(10,7) NULL · `lng_driver` DECIMAL(10,7) NULL · `estimasi_menit` INT NULL · `rating` TINYINT NULL (CHECK 1–5) · `ulasan` TEXT NULL |
| `detail_pesanan` | `id_detail` INT PK AI · `id_pesanan` INT FK→pesanan (CASCADE) · `id_menu` INT NULL FK→menu (SET NULL) · `jumlah` INT (CHECK > 0) · `subtotal` DECIMAL(12,2) |
| `laporan` | `id_laporan` INT PK AI · `id_pelapor` INT FK · `id_terlapor` INT FK · `id_pesanan` INT NULL FK · `alasan` TEXT · `status_laporan` ENUM('menunggu','diverifikasi','ditolak') = 'menunggu' · `tanggal_lapor` DATETIME = CURRENT_TIMESTAMP |

## M12-5. Hasil verifikasi

MySQL XAMPP (MariaDB 10.11.16) dan Apache sedang mati saat pekerjaan dimulai. MySQL dinyalakan sementara (`mysqld --defaults-file=mysql\bin\my.ini --standalone`) dan dimatikan kembali (`mysqladmin -u root shutdown`) setelah selesai. Apache tidak dinyalakan.

| # | Perintah / langkah | Hasil |
|---|---|---|
| 1 | `mysqldump.exe -u root --databases antarrasa_db --routines --single-transaction --default-character-set=utf8mb4 --result-file=database/backup_sebelum_minggu12.sql` | Berhasil, 10.390 byte, teks ASCII/UTF-8 (bukan UTF-16), 5 `INSERT INTO`. |
| 2 | `mysql.exe -u root < database/migrasi_minggu12.sql` (dijalankan **2×**) | Kedua kali berhasil. `SHOW COLUMNS`: ENUM 9 nilai dengan DEFAULT `menunggu_merchant`, `alasan_batal varchar(255) NULL`. 7 pesanan lama (`selesai`, 4 berulasan) utuh. |
| 3 | Migrasi pada DB sementara dari skema lama (`git show 4594fd7:database/antarrasa.sql`) yang berisi kelima status lama | Kelima nilai lama tetap; INSERT tanpa status → `menunggu_merchant`. DB sementara dihapus. |
| 4 | `php.exe -l` (PHP 8.5.12) pada `includes/fungsi.php`, `includes/header.php`, `includes/proses/pesanan.php`, `pesanan.php`, `riwayat.php` | Semua **"No syntax errors detected"**. |
| 5 | Uji end-to-end: DB `antarrasa_uji` dibuat dari `database/antarrasa.sql` baru (sekaligus menguji skema instalasi baru); salinan `git archive HEAD` disajikan lewat `php -S 127.0.0.1:8099`; skrip curl `uji_minggu12.sh` dengan satu cookie jar per pengguna + cek langsung ke DB | **86 lulus, 0 gagal** (rincian di bawah). |
| 6 | `grep -nE 'SELECT\|INSERT\|UPDATE\|DELETE\|eksekusi(\|ambil_semua\|ambil_satu\|kueri(\|mysqli_\|$_SESSION[' *.php includes/header.php` | Tidak ada hasil, jadi tidak ada SQL di file halaman maupun header. `grep '$_POST' includes/proses/*.php` juga tidak ada hasil. |
| 7 | `git diff 28f19c2 HEAD \| grep '^+.*(alert(\|confirm()'` | Tidak ada `alert()`/`confirm()` baru. |
| 8 | Setelah uji: `DROP DATABASE antarrasa_uji`, server PHP dihentikan | `antarrasa_db` tetap 6 pengguna / 7 pesanan, sama seperti sebelum uji. |

Cakupan 86 cek (uji pertama menghasilkan 8 "gagal" karena kesalahan skrip: token CSRF diambil dari halaman yang tidak punya form. Setelah skrip diperbaiki dan dijalankan ulang di DB bersih, semuanya lulus):
- **Checkout** → "Pesanan dibuat dan menunggu konfirmasi merchant. …"; status DB `menunggu_merchant`; label "Menunggu Konfirmasi Merchant"; tombol "Batalkan Pesanan" dan modal (`required maxlength="255"`) tampil di pelanggan; pesanan **belum** tampil di daftar tugas driver.
- **Badge navbar**: merchant A = 1 → 2 (pesanan merchant B tidak ikut dihitung), merchant B = 1; turun setelah terima/tolak/batal; = 0 saat tidak ada pesanan baru; tampil juga setelah login ulang.
- **Terima** → "Pesanan #1 diterima dan sedang diproses.", status `diproses`, label "Sedang Disiapkan Merchant", driver belum melihat pesanan; klik ganda → "Pesanan sudah diambil atau statusnya berubah."; pelanggan batal (POST manual) → pesan yang sama dan status tetap `diproses`; tombol batal hilang.
- **Siap Diambil** → "Pesanan #1 siap diambil driver.", status `menunggu_driver`, label "Siap Diambil – Menunggu Driver", **pesanan muncul di daftar tugas driver**; lalu alur driver lama: terima → antar (koordinat simulasi) → perbarui lokasi → selesai; ulasan pertama diterima dan ulasan kedua ditolak.
- **Tolak**: alasan kosong → "Alasan wajib diisi."; alasan berisi spasi saja → "Alasan wajib diisi."; 256 karakter → "Alasan maksimal 255 karakter."; status tetap. Dengan alasan → "Pesanan #2 ditolak.", `ditolak_merchant`, `alasan_batal` tersimpan, "Alasan: …" tampil di pelanggan (HTML di-escape: `&lt;b&gt;`) dan admin; tidak ada tombol batal; tolak ulang ditolak.
- **Kepemilikan**: merchant A terima/tolak pesanan merchant B → gagal, data pesanan B tidak berubah (`alasan_batal` tetap NULL); pelanggan 2 membatalkan pesanan pelanggan 1 → gagal; `siap_diambil` sebelum diterima → gagal.
- **Peran**: driver/pelanggan/admin mengirim aksi merchant, merchant mengirim `batal` → "Aksi tidak diizinkan.".
- **Batal**: tanpa alasan → "Alasan wajib diisi."; dengan alasan → "Pesanan #3 dibatalkan.", status `dibatalkan`, alasan tampil di pelanggan dan merchant B; batal ganda ditolak; merchant menerima setelah dibatalkan (balapan) → "Pesanan sudah diambil atau statusnya berubah.".
- **Urutan**: pesanan lama berstatus `menunggu_merchant` tampil di atas pesanan lebih baru berstatus `diproses`.
- **Regresi**: keranjang satu merchant; checkout menu habis → rollback; alamat wajib; login merchant di `login_driver.php` ditolak dengan pesan peran; login per peran; lapor → suspend (sesi driver diputus, login ditolak "Akun Anda disuspend…") → ban (login ditolak "Akun Anda diblokir permanen."); moderasi menu setujui/tolak; CSRF salah → HTTP 400 dan status tidak berubah.

Log PHP (`error_reporting=-1`): tidak ada warning/notice/error dari kode minggu 12. Ada satu **Deprecated lama** (PHP 8.5): `Using null as an array offset` di `halaman_login()` (`includes/fungsi.php`, `isset(LABEL_PERAN[$peran])` dengan `$peran = null`). Pesan ini muncul saat sesi pengguna yang tersuspend diputus di halaman multi-peran. Kode tersebut berasal dari minggu lalu dan tidak diubah karena di luar lingkup tugas ini. Perbaikan satu baris bila diinginkan: `$peran !== null && isset(LABEL_PERAN[$peran])`.

### Belum diuji

- Tampilan visual di browser: modal Bootstrap (buka/tutup, validasi `required` di browser), warna badge, dan tata letak di ponsel. Ini baru diperiksa lewat HTML.
- Pengujian memakai `php -S`, bukan Apache XAMPP, dan database uji `antarrasa_uji`, bukan `antarrasa_db` (data asli sengaja tidak disentuh; hanya migrasi yang dijalankan ke sana).
- Balapan yang benar-benar bersamaan (dua request di milidetik yang sama) tidak disimulasikan. Yang diuji adalah urutan berurutan. Kebenarannya bergantung pada UPDATE bersyarat atomik di InnoDB.
- `ADD COLUMN IF NOT EXISTS` adalah sintaks MariaDB (bawaan XAMPP). Di MySQL Oracle, baris itu perlu dijalankan tanpa `IF NOT EXISTS` (dan hanya sekali).

### Langkah uji manual di XAMPP

1. Nyalakan Apache & MySQL. Migrasi sudah diterapkan ke `antarrasa_db`. Untuk komputer lain jalankan `C:\xampp\mysql\bin\mysql.exe -u root < database\migrasi_minggu12.sql`.
2. Masuk sebagai pelanggan → tambah menu → Keranjang → "Pesan Sekarang" → pesan "menunggu konfirmasi merchant" dan badge "Menunggu Konfirmasi Merchant".
3. Di jendela privat, masuk sebagai driver → pesanan belum ada di Tugas Antar.
4. Masuk sebagai merchant pemilik menu → navbar "Pesanan Masuk [1]" → Terima → Siap Diambil → driver kini melihat pesanan dan menyelesaikannya → pelanggan memberi ulasan.
5. Buat pesanan baru → merchant klik Tolak → isi alasan berupa spasi saja → "Alasan wajib diisi." → isi alasan → pelanggan melihat "Ditolak Merchant" dan "Alasan: …".
6. Buat pesanan baru → pelanggan klik "Batalkan Pesanan" → isi alasan → "Dibatalkan".
7. POST manual (DevTools → salin form, ubah `id_pesanan`) untuk batal setelah diterima dan untuk pesanan merchant lain → "Pesanan sudah diambil atau statusnya berubah.".

## M12-6. Screenshot yang disarankan untuk laporan

Akun di `antarrasa_db` saat ini: admin `admin`, pelanggan `Eldo`/`samm`/`user`, merchant `Gatot`, driver `Jack` (**sedang disuspend**; aktifkan dulu lewat Admin → "Aktifkan Kembali", atau daftarkan driver baru). Kata sandi tidak tercatat di sini.

| # | Screenshot | Akun | Langkah |
|---|---|---|---|
| 1 | Keranjang dengan keterangan "menunggu konfirmasi merchant" | Pelanggan (`Eldo`) | Tambah menu Gatot → buka Keranjang. |
| 2 | Flash sukses checkout + badge "Menunggu Konfirmasi Merchant" + tombol "Batalkan Pesanan" | Pelanggan | Isi alamat → Pesan Sekarang (otomatis ke Pesanan Saya). |
| 3 | Tugas Antar tanpa pesanan baru tersebut | Driver | Buka Tugas Antar segera setelah langkah 2. |
| 4 | Navbar merchant dengan badge jumlah + "Pesanan Masuk" (pesanan baru paling atas, tombol Terima/Tolak) | Merchant (`Gatot`) | Login merchant → klik Pesanan Masuk. Buat 2 pesanan dulu agar badge = 2. |
| 5 | Modal "Tolak Pesanan #…" dengan textarea alasan | Merchant | Klik Tolak. |
| 6 | Flash "Alasan wajib diisi." | Merchant | Di modal, isi alasan dengan spasi saja → Tolak Pesanan. |
| 7 | Flash "Pesanan #… ditolak." + badge "Ditolak Merchant" + kotak "Alasan: …" | Merchant, lalu Pelanggan | Tolak dengan alasan; buka Pesanan Saya di pelanggan. |
| 8 | Flash "Pesanan #… diterima dan sedang diproses." + badge "Sedang Disiapkan Merchant" + tombol "Siap Diambil" | Merchant | Klik Terima pada pesanan lain. |
| 9 | Flash "Pesanan #… siap diambil driver." + badge "Siap Diambil – Menunggu Driver" | Merchant | Klik Siap Diambil. |
| 10 | Pesanan muncul di Tugas Antar (tombol Terima/Tolak driver) | Driver | Buka Tugas Antar. |
| 11 | Pesanan selesai + ulasan | Driver, lalu Pelanggan | Terima → Mulai Antar → Konfirmasi; pelanggan Kirim Ulasan. |
| 12 | Modal "Batalkan Pesanan #…" | Pelanggan | Buat pesanan baru → klik Batalkan Pesanan. |
| 13 | Flash "Pesanan #… dibatalkan." + badge "Dibatalkan" + "Alasan: …" | Pelanggan (dan Merchant) | Isi alasan → Batalkan Pesanan. |
| 14 | Flash "Pesanan sudah diambil atau statusnya berubah." | Pelanggan | Buka Pesanan Saya di dua tab; di tab merchant klik Terima; di tab pelanggan yang lama klik Batalkan. |
| 15 | Semua Pesanan admin dengan berbagai badge status | Admin | Login admin → Semua Pesanan. |
| 16 | Struktur tabel `pesanan` setelah migrasi | — | phpMyAdmin → `antarrasa_db` → `pesanan` → Structure (kolom `status_pesanan`, `alasan_batal`). |

---

# Minggu 13 — Pengujian

Software Testing and Validation: black box dan white box untuk seluruh program, dijalankan dengan cara yang sama seperti verifikasi minggu 11–12 (DB `antarrasa_uji`, salinan `git archive HEAD` + `php -S 127.0.0.1:8099`, curl dengan satu cookie jar per pengguna). Laporan lengkap ada di [`tests/hasil/HASIL_PENGUJIAN.md`](tests/hasil/HASIL_PENGUJIAN.md), dan cara menjalankannya di [`tests/README.md`](tests/README.md).

| Commit | Isi |
|---|---|
| `71fa7a9` | DEF-01 — `halaman_login()`: `$peran !== null && isset(LABEL_PERAN[$peran])` (Deprecated PHP 8.5 dari log uji minggu 12) |
| `b35aa8c` | Tugas 1 — `tests/lib_uji.php`, `siapkan_uji.php`, `bersihkan_uji.php`, `tests/README.md`, `tests/.htaccess` |
| `ff0682a` | Tugas 2 — `tests/uji_blackbox.php` (BB-01..BB-48) + hasil putaran 1 |
| `63d4aab` | Tugas 3 — `tests/uji_whitebox.php` (WB-1..WB-6) |
| `0eb1d5e` | DEF-02 — katalog tidak menampilkan menu habis (`ambil_katalog()`, `index.php`) |
| (commit ini) | Tugas 4 — `tests/buat_laporan.php`, `tests/hasil/*` (hasil JSON, laporan, log server, bukti baris), README, catatan ini |

## M13-1. Hasil

| Putaran | Commit | Black box | White box |
|---|---|---|---|
| 1 | `71fa7a9` | 46 / 48 lulus (BB-18, BB-20 gagal) | 63 / 63 lulus |
| Regresi sesudah DEF-02 | `0eb1d5e` | **48 / 48** | **63 / 63** |

- Total putaran akhir: **111 test case, 111 lulus (100%)**. Log PHP server (`error_reporting=-1`) kosong di kedua putaran, jadi tidak ada warning/notice/deprecated.
- White box: V(G) = E − N + 2 = P + 1 di semua unit. Hasilnya: `proses_login` 5, `pesan_blokir` 3, `proses_pesanan_merchant` 5, `periksa_alasan` 3, `checkout` 9, `hitung_total_harga` 2, `kelola_ulasan` 5, `verifikasi_laporan` 8. Cakupan cabang 100% di setiap unit.
- Perbedaan dengan perkiraan rencana uji: `checkout()` punya 9 jalur, bukan 4 (5 kondisi short-circuit di `$ok`, loop detail, rollback detail; 1 jalur infeasible). `verifikasi_laporan()` punya V(G) = 8 (6 jalur feasible dijalankan, termasuk 2 jalur rollback lewat injeksi `READ ONLY`; 2 infeasible). Penjelasannya ada di laporan bagian 3.
- Data asli: jumlah baris `antarrasa_db` sebelum dan sesudah uji sama (pengguna 6, menu 2, pesanan 10, detail_pesanan 14, laporan 2). `antarrasa_uji` sudah di-DROP dan server dihentikan.

## M13-2. Defect

| ID | Ditemukan oleh | Masalah | Perbaikan |
|---|---|---|---|
| DEF-01 | Log uji minggu 12 | `halaman_login(null)` → *Deprecated: Using null as an array offset* (PHP 8.5) | `71fa7a9` |
| DEF-02 | BB-18, BB-20 | Katalog tetap menampilkan menu `habis` (dengan badge "Habis"), padahal expected UC-05 hanya menampilkan `disetujui` + `tersedia` | `0eb1d5e`: filter `status_stok = 'tersedia'` di `ambil_katalog()`, hapus cabang badge yang menjadi kode mati di `index.php` |

Perbedaan teks pesan antara rencana uji dan kode (galat username "4-50 karakter" digabung dengan galat nama/peran; galat lapor digabung dalam satu pesan) dicatat sebagai catatan test case, bukan defect.

## M13-3. Catatan teknis
- MySQL XAMPP sedang mati saat mulai, jadi dinyalakan sementara (`mysqld --standalone`). Apache tidak dinyalakan.
- BB-36 memakai dua proses `php -S` (`:8099` dan `:8100`) karena satu `php -S` di Windows melayani request satu per satu. Hasilnya, 20/20 pasangan request benar-benar tumpang tindih dan setiap ulangan menghasilkan tepat satu pemenang.
- White box `proses_login()` dijalankan lewat `php-cgi` dalam mode CGI, karena di CLI `headers_list()` selalu kosong. `$_SESSION` dan `Location` ditangkap dengan `register_shutdown_function`.
- `sql_mode` MariaDB XAMPP tidak strict. Constraint FK dan CHECK tetap ditegakkan, dan keduanya dipakai sebagai injeksi kesalahan di WB-4a.
