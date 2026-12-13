# Hasil Pengujian AntarRasa — Minggu 13 (Software Testing and Validation)

> Berkas ini disusun oleh `tests/buat_laporan.php` dari `hasil_blackbox.json`, `hasil_whitebox.json`, dan `baris_asli.json`. Bagian naratif (defect dan "Belum diuji") ditulis di skrip tersebut. Cara menjalankan ulang ada di [`tests/README.md`](../README.md).

## 1. Lingkungan uji

| Komponen | Nilai |
|---|---|
| OS | Windows NT 10.0 build 26300 (Windows 11) (AMD64) |
| PHP | 8.5.12 (Windows, ZTS), CLI `C:\xampp\php\php.exe` + `php-cgi.exe` (proses anak white box) |
| Server web uji | `php -S 127.0.0.1:8099` dan `:8100` (docroot = salinan `git archive HEAD`, `error_reporting=-1`, log ke berkas) |
| Database | 10.11.16-MariaDB (XAMPP), database terpisah `antarrasa_uji` dari `database/antarrasa.sql`; `sql_mode` = `NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION` |
| curl | 8.23.0 (ekstensi PHP curl, satu cookie jar per pengguna) |
| Commit yang diuji | `0eb1d5e` (putaran akhir); putaran 1: `71fa7a9` |
| Waktu uji (WIB) | black box 2026-12-13 15:44:20 – 2026-12-13 15:44:56; white box 2026-12-13 15:44:56 – 2026-12-13 15:44:59; putaran 1 black box 2026-12-13 15:31:09 |

## 2. Black box

Putaran akhir: **48 / 48 lulus**. Log PHP server: **kosong** (tidak ada warning/notice/deprecated).

| ID | UC | Teknik | Skenario | Input | Expected | Actual | Status |
|---|---|---|---|---|---|---|---|
| BB-01 | UC-01 | EP valid | Daftar pelanggan dengan data sah | username=pelanggan_tiga, peran=pelanggan, password=abc123 (6 karakter), konfirmasi=abc123 | Redirect ke index.php; akun tersimpan dengan peran pelanggan | HTTP: 302; Location: index.php; peran di DB: pelanggan | ✅ LULUS |
| BB-02 | UC-01 | BVA (min-1) | Username 3 karakter | username=abc | Nama dan peran wajib diisi; username 4-50 karakter (huruf, angka, garis bawah). Tidak ada akun baru. | HTTP: 200; pesan: Nama dan peran wajib diisi; username 4-50 karakter (huruf, angka, garis bawah).; jumlah pengguna bertambah: 0 | ✅ LULUS |
| BB-03 | UC-01 | BVA (min, maks) | Username tepat 4 karakter dan tepat 50 karakter | username=abcd; username=uuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuuu | Keduanya berhasil (redirect index.php, tersimpan) | 4 karakter -> Location: index.php; 4 karakter tersimpan: 1; 50 karakter -> Location: index.php; 50 karakter tersimpan: 1 | ✅ LULUS |
| BB-04 | UC-01 | BVA (maks+1) | Username 51 karakter | username=vvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvvv | Nama dan peran wajib diisi; username 4-50 karakter (huruf, angka, garis bawah). | HTTP: 200; pesan: Nama dan peran wajib diisi; username 4-50 karakter (huruf, angka, garis bawah).; jumlah pengguna bertambah: 0 | ✅ LULUS |
| BB-05 | UC-01 | EP invalid | Username berisi simbol | username=user! | Nama dan peran wajib diisi; username 4-50 karakter (huruf, angka, garis bawah). | HTTP: 200; pesan: Nama dan peran wajib diisi; username 4-50 karakter (huruf, angka, garis bawah).; jumlah pengguna bertambah: 0 | ✅ LULUS |
| BB-06 | UC-01 | BVA (min-1) | Kata sandi 5 karakter | username=sandi_pendek, password=abc12, konfirmasi=abc12 | Kata sandi minimal 6 karakter dan harus sama dengan konfirmasi. | HTTP: 200; pesan: Kata sandi minimal 6 karakter dan harus sama dengan konfirmasi.; jumlah pengguna bertambah: 0 | ✅ LULUS |
| BB-07 | UC-01 | EP invalid | Konfirmasi kata sandi berbeda | username=sandi_beda, password=abc123, konfirmasi=abc124 | Kata sandi minimal 6 karakter dan harus sama dengan konfirmasi. | HTTP: 200; pesan: Kata sandi minimal 6 karakter dan harus sama dengan konfirmasi.; jumlah pengguna bertambah: 0 | ✅ LULUS |
| BB-08 | UC-01 | EP invalid | Username sudah dipakai | username=pelanggan_uji | Username sudah dipakai. | HTTP: 200; pesan: Username sudah dipakai.; jumlah pengguna bertambah: 0 | ✅ LULUS |
| BB-09 | UC-01 | EP invalid | POST peran=admin (manipulasi form) | username=calon_admin, peran=admin | Nama dan peran wajib diisi; username 4-50 karakter (huruf, angka, garis bawah). Tidak ada admin baru. | HTTP: 200; pesan: Nama dan peran wajib diisi; username 4-50 karakter (huruf, angka, garis bawah).; jumlah pengguna bertambah: 0; jumlah admin: 1 | ✅ LULUS |
| BB-10 | UC-01 | Decision table | Akun pertama pada DB kosong otomatis menjadi admin (dari siapkan_uji.php) | DB antarrasa_uji kosong; daftar admin_uji dengan peran=pelanggan lewat register.php | Redirect ke admin.php; peran di DB = admin; akun berikutnya sesuai peran yang dipilih | admin_uji redirect: admin.php; admin_uji peran DB: admin; pelanggan_uji (akun ke-2) peran DB: pelanggan; merchant_uji peran DB: merchant; driver_uji peran DB: driver; jumlah admin di DB: 1 | ✅ LULUS |
| BB-11 | UC-02 | EP valid | Login benar di halaman peran yang sesuai (keempat peran) | pelanggan_uji@login_pelanggan, merchant_uji@login_merchant, driver_uji@login_driver, admin_uji@login_admin (sandi rahasia1) | Redirect ke index.php / merchant.php / riwayat.php / admin.php | pelanggan_uji Location: index.php; pelanggan_uji membuka index.php: 200; merchant_uji Location: merchant.php; merchant_uji membuka merchant.php: 200; driver_uji Location: riwayat.php; driver_uji membuka riwayat.php: 200; admin_uji Location: admin.php; admin_uji membuka admin.php: 200 | ✅ LULUS |
| BB-12 | UC-02 | EP invalid | Kata sandi salah / username tidak terdaftar | pelanggan_uji + sandi salahsandi; username tidak_ada + rahasia1 | Username atau kata sandi salah.; tidak ada sesi | sandi salah HTTP: 200; sandi salah pesan: Username atau kata sandi salah.; sandi salah sesi (riwayat.php): login.php; username tidak terdaftar HTTP: 200; username tidak terdaftar pesan: Username atau kata sandi salah.; username tidak terdaftar sesi (riwayat.php): login.php | ✅ LULUS |
| BB-13 | UC-02 | Decision table | merchant_uji login lewat login_driver.php | username=merchant_uji di login_driver.php | Akun ini terdaftar sebagai Merchant. Silakan masuk melalui halaman login Merchant.; tidak ada sesi | HTTP: 200; pesan: Akun ini terdaftar sebagai Merchant. Silakan masuk melalui halaman login Merchant.; tautan ke login_merchant.php: ya; sesi (merchant.php): login_merchant.php | ✅ LULUS |
| BB-14 | UC-03 | EP valid | Tambah menu dengan gambar PNG < 2 MB | nama=Nasi Goreng Uji, harga=15000, gambar PNG 70 byte | Pengajuan menu dikirim dan menunggu persetujuan admin. Status menunggu_tambah. | pesan: Pengajuan menu dikirim dan menunggu persetujuan admin.; status_moderasi: menunggu_tambah; harga: 15000.00; berkas gambar tersimpan: uploads/menu/515a755fefb1c18693deec71.png | ✅ LULUS |
| BB-15 | UC-03 | BVA | Harga 0 dan harga 1 | harga=0 (nama Menu Harga Nol); harga=1 (nama Menu Harga Satu) | harga 0 -> Nama wajib diisi, harga harus lebih dari 0, dan gambar harus JPG/PNG/WEBP maksimal 2 MB. ; harga 1 -> Pengajuan menu dikirim dan menunggu persetujuan admin. | harga 0 pesan: Nama wajib diisi, harga harus lebih dari 0, dan gambar harus JPG/PNG/WEBP maksimal 2 MB.; harga 0 tersimpan: 0; harga 1 pesan: Pengajuan menu dikirim dan menunggu persetujuan admin.; harga 1 tersimpan: 1.00 | ✅ LULUS |
| BB-16 | UC-03 | EP invalid + BVA | Nama kosong; berkas .txt; gambar 2 MB + 1 byte (ditambah batas sah tepat 2 MB) | nama=""; gambar=bukan_gambar.txt; gambar PNG 2.097.153 byte; gambar PNG 2.097.152 byte | Tiga input pertama galat dan tidak ada menu baru; tepat 2 MB berhasil | nama kosong: Nama wajib diisi, harga harus lebih dari 0, dan gambar harus JPG/PNG/WEBP maksimal 2 MB.; berkas .txt: Nama wajib diisi, harga harus lebih dari 0, dan gambar harus JPG/PNG/WEBP maksimal 2 MB.; PNG 2 MB + 1 byte: Nama wajib diisi, harga harus lebih dari 0, dan gambar harus JPG/PNG/WEBP maksimal 2 MB.; menu baru: 0; PNG tepat 2 MB: Pengajuan menu dikirim dan menunggu persetujuan admin. | ✅ LULUS |
| BB-17 | UC-03 | EP valid | Ubah menu yang sudah tayang | Menu Ubah (Rp 20.000, disetujui) -> nama=Menu Ubah Baru, harga=25000 | Pengajuan menu dikirim dan menunggu persetujuan admin. Status menunggu_ubah; katalog tetap menampilkan versi lama sampai disetujui | pesan: Pengajuan menu dikirim dan menunggu persetujuan admin.; status_moderasi: menunggu_ubah; data aktif (nama, harga): ["Menu Ubah","20000.00"]; usulan nama: Menu Ubah Baru; katalog memuat "Menu Ubah": ya; katalog memuat "Menu Ubah Baru": tidak | ✅ LULUS |
| BB-18 | UC-03 | EP valid | Ubah stok menjadi habis | Menu Stok (tersedia, disetujui) -> klik tombol stok | Status stok diperbarui.; status_stok habis; menu hilang dari katalog | pesan: Status stok diperbarui.; status_stok: habis; katalog memuat "Menu Stok": tidak | ✅ LULUS |
| BB-19 | UC-04 | Decision table | Admin: setujui tambah, tolak tambah, setujui ubah, setujui hapus | Nasi Goreng Uji (menunggu_tambah) setujui; Menu Harga Satu (menunggu_tambah) tolak; Menu Ubah (menunggu_ubah) setujui; Menu Hapus (diajukan hapus) setujui | disetujui / ditolak / data usulan diterapkan / menu terhapus | setujui tambah pesan: Pengajuan menu disetujui.; setujui tambah status: disetujui; tolak tambah pesan: Pengajuan menu ditolak.; tolak tambah status: ditolak; setujui ubah pesan: Pengajuan menu disetujui.; setujui ubah data: ["Menu Ubah Baru","25000.00","disetujui",null]; katalog memuat "Menu Ubah Baru": ya; merchant ajukan hapus: Pengajuan hapus menu dikirim ke admin.; status sebelum disetujui: menunggu_hapus; setujui hapus pesan: Pengajuan menu disetujui.; baris menu tersisa: 0 | ✅ LULUS |
| BB-20 | UC-05 | EP | Katalog hanya menampilkan menu disetujui + tersedia dari merchant yang tidak diban | Menu Menunggu (menunggu_tambah), Menu Stok (habis), Menu Harga Satu (ditolak), Soto Dua (merchant_dua diban); Ayam Bakar (disetujui, tersedia) | Ayam Bakar tampil; menu menunggu_tambah, ditolak, habis, dan menu merchant yang diban tidak tampil | Ayam Bakar (disetujui, tersedia): ya; Menu Menunggu (menunggu_tambah): tidak; Menu Harga Satu (ditolak): tidak; Menu Stok (habis): tidak; Soto Dua (merchant diban): tidak | ✅ LULUS |
| BB-21 | UC-06 | BVA | Tambah ke keranjang dengan jumlah 0, 1, 50, 51 | Ayam Bakar, jumlah=0 / 1 / 50 / 51 (keranjang dikosongkan tiap kali) | Tersimpan 1, 1, 50, 50 | jumlah=0 tersimpan: 1; jumlah=1 tersimpan: 1; jumlah=50 tersimpan: 50; jumlah=51 tersimpan: 50 | ✅ LULUS |
| BB-22 | UC-06 | EP invalid | Tambah menu dari merchant kedua | keranjang: Ayam Bakar (merchant_uji); tambah Soto Dua (merchant_dua) | Keranjang hanya boleh berisi menu dari satu merchant. | pesan: Keranjang hanya boleh berisi menu dari satu merchant.; tipe alert: warning; isi keranjang: {"4":1} | ✅ LULUS |
| BB-23 | UC-07/08 | EP valid | Checkout 2 menu | Ayam Bakar x2 (19000) + Es Teh x1 (3000), alamat=Jl. Uji No. 1 | Pesanan menunggu_merchant; total_harga 41000; 2 baris detail; redirect riwayat.php | Location: riwayat.php; pesan: Pesanan dibuat dan menunggu konfirmasi merchant. Anda masih bisa membatalkannya selama merchant belum menerima.; status: menunggu_merchant; total_harga: 41000.00; pelanggan/merchant: [2,4]; baris detail: 2; subtotal: ["3000.00","38000.00"]; keranjang sesudah checkout: [] | ✅ LULUS |
| BB-24 | UC-07 | EP invalid | Alamat kosong / hanya spasi | keranjang Es Teh x1; alamat="" ; alamat="   " | Alamat wajib diisi.; tidak ada pesanan baru | alamat kosong: Alamat wajib diisi.; alamat spasi: Alamat wajib diisi.; pesanan baru: 0 | ✅ LULUS |
| BB-25 | UC-07 | Decision table | Menu dibuat habis sesudah masuk keranjang, lalu checkout | keranjang Es Teh x1; merchant ubah stok Es Teh -> habis; checkout alamat sah | Checkout gagal: ada menu yang habis.; tidak ada pesanan/detail baru (rollback) | isi keranjang: {"5":1}; stok Es Teh: habis; pesan: Checkout gagal: ada menu yang habis.; pesanan/detail baru: [0,0] | ✅ LULUS |
| BB-26 | UC-17 | EP valid | Merchant: Terima lalu Siap Diambil | merchant_uji: terima_pesanan lalu siap_diambil pada pesanan BB-23 | diproses -> menunggu_driver; badge navbar berkurang 1 | terima pesan: Pesanan #1 diterima dan sedang diproses.; status: diproses; badge (1 sebelum): 0; siap pesan: Pesanan #1 siap diambil driver.; status: menunggu_driver | ✅ LULUS |
| BB-27 | UC-17 | BVA | Tolak dengan alasan kosong, 256 karakter, 255 karakter | alasan=""; alasan="a"x256; alasan="a"x255 | Alasan wajib diisi. / Alasan maksimal 255 karakter. / berhasil ditolak_merchant (alasan 255 tersimpan) | alasan kosong: Alasan wajib diisi.; alasan 256: Alasan maksimal 255 karakter.; status setelah 2 galat: menunggu_merchant; alasan 255: Pesanan #2 ditolak.; status: ditolak_merchant; panjang alasan_batal: 255 | ✅ LULUS |
| BB-28 | UC-17 | EP invalid | merchant_dua memproses pesanan milik merchant_uji | merchant_dua: terima_pesanan pada pesanan baru merchant_uji | Pesanan sudah diambil atau statusnya berubah.; status tetap menunggu_merchant | terima oleh merchant_dua: Pesanan sudah diambil atau statusnya berubah.; tolak oleh merchant_dua: Pesanan sudah diambil atau statusnya berubah.; status: menunggu_merchant | ✅ LULUS |
| BB-29 | UC-17 | Robustness | Klik Terima dua kali | merchant_uji: terima_pesanan 2x pada pesanan BB-28 | Klik pertama berhasil; klik kedua gagal; status tetap diproses | klik 1: Pesanan #3 diterima dan sedang diproses.; klik 2: Pesanan sudah diambil atau statusnya berubah.; status: diproses | ✅ LULUS |
| BB-30 | UC-18 | EP valid | Batal dengan alasan saat menunggu_merchant | pesanan baru; aksi=batal, alasan=Salah pilih menu | Pesanan #id dibatalkan.; status dibatalkan + alasan_batal | pesan: Pesanan #4 dibatalkan.; status & alasan: ["dibatalkan","Salah pilih menu"] | ✅ LULUS |
| BB-31 | UC-18 | Decision table | Batal sesudah merchant menerima / batal tanpa alasan | batal pesanan BB-28 (diproses); batal pesanan baru dengan alasan="" | Pesanan sudah diambil atau statusnya berubah. / Alasan wajib diisi. | sesudah diterima: Pesanan sudah diambil atau statusnya berubah.; status pesanan diterima: diproses; tanpa alasan: Alasan wajib diisi.; status pesanan baru: menunggu_merchant | ✅ LULUS |
| BB-32 | UC-09 | EP | Riwayat pelanggan, merchant, admin | pelanggan_dua memesan Soto Dua (merchant_dua); buka riwayat.php sebagai pelanggan_uji, merchant_uji, admin_uji | Pelanggan & merchant hanya melihat pesanannya sendiri; admin melihat semua | pelanggan_uji: [1,2,3,4,5]; merchant_uji: [1,2,3,4,5]; admin_uji (semua): [1,2,3,4,5,6]; pesanan #6 milik pelanggan_dua terlihat oleh pelanggan_uji/merchant_uji: tidak; pelanggan_dua: [6] | ✅ LULUS |
| BB-33 | UC-10 | EP valid | Driver: Terima -> Antar (lat/lng sah) -> Lokasi -> Selesai | pesanan BB-23 (menunggu_driver); antar lat=-6.2 lng=106.8166667; lokasi lat=-6.21 lng=106.82 | menuju_merchant -> diantar -> diantar (lokasi baru) -> selesai; koordinat tersimpan | terima: Pesanan #1: Driver Menuju Merchant.; status/driver: ["menuju_merchant",6]; antar: Pesanan #1: Sedang Diantar.; status, lat, lng: ["diantar","-6.2000000","106.8166667"]; estimasi 15-30: 25; lokasi: Pesanan #1: Sedang Diantar.; lat, lng baru: ["-6.2100000","106.8200000"]; selesai: Pesanan #1: Selesai.; status akhir: selesai | ✅ LULUS |
| BB-34 | UC-10 | BVA | Mulai Antar dengan lat kosong, lat 90 (sah), lat 90.0001 (tidak sah) | tiga pesanan menuju_merchant; lat="" lng=""; lat=90 lng=106.8; lat=90.0001 lng=106.8 | kosong/tidak sah -> koordinat simulasi (-6.2..-6.18, 106.81..106.83); 90 disimpan; estimasi 15-30 | lat="" status: diantar; lat="" lat/lng simulasi: ["-6.1836600","106.8165400"]; lat="" estimasi 15-30: 26; lat="90" status: diantar; lat="90" lat/lng: ["90.0000000","106.8000000"]; lat="90" estimasi 15-30: 15; lat="90.0001" status: diantar; lat="90.0001" lat simulasi, lng tersimpan: ["-6.1900200","106.8000000"]; lat="90.0001" estimasi 15-30: 29 | ✅ LULUS |
| BB-35 | UC-10 | Robustness | driver_dua menerima pesanan yang sudah diambil driver_uji | pesanan menunggu_driver; driver_uji terima; driver_dua terima & antar | Gagal (Pesanan sudah diambil atau statusnya berubah.); id_driver tetap driver_uji | driver_uji terima: Pesanan #10: Driver Menuju Merchant.; driver_dua terima: Pesanan sudah diambil atau statusnya berubah.; driver_dua antar: Pesanan sudah diambil atau statusnya berubah.; id_driver/status: [6,"menuju_merchant"] | ✅ LULUS |
| BB-36 | UC-10 | Concurrency | Dua request "terima" dari dua driver dikirim bersamaan (curl_multi), diulang 20 kali | 20 pesanan menunggu_driver; tiap ulangan: driver_uji -> :8099 dan driver_dua -> :8100 (dua proses php -S, docroot & DB sama) dikirim paralel | Setiap ulangan tepat 1 berhasil dan 1 gagal; id_driver = pemenang | ulangan dengan tepat 1 berhasil: 20; pemenang driver_uji/driver_dua: 9/11; request tumpang tindih: 20/20 | ✅ LULUS |
| BB-37 | UC-11 | EP | Pelanggan membuka riwayat saat pesanan diantar | pelanggan_uji membuka riwayat.php; pesanan BB-34 (lat kosong) berstatus diantar | Kartu pesanan memuat posisi driver (data-lat/data-lng) dan estimasi tiba | kartu pesanan ditemukan: ya; estimasi: Estimasi tiba ± 26 menit; posisi peta: data-lat=-6.1836600 data-lng=106.8165400 | ✅ LULUS |
| BB-38 | UC-12 | BVA | Rating 0, 6, 1, 5 pada pesanan selesai | pesanan BB-23 (selesai): rating 0, 6, lalu 1; pesanan BB-34/lat kosong diselesaikan lalu rating 5 | 0 dan 6 -> Ulasan tidak dapat disimpan.; 1 dan 5 -> tersimpan (Terima kasih atas ulasan Anda.) | rating 0: Ulasan tidak dapat disimpan.; rating 6: Ulasan tidak dapat disimpan.; rating setelah 0/6: NULL; rating 1: Terima kasih atas ulasan Anda.; rating tersimpan: 1; rating 5 (pesanan lain): Terima kasih atas ulasan Anda.; rating tersimpan: 5 | ✅ LULUS |
| BB-39 | UC-12 | Decision table | Ulasan kedua kalinya; ulasan pada pesanan yang belum selesai | pesanan BB-23 (sudah diulas) rating 4; pesanan BB-34/lat 90 (diantar) rating 5 | Keduanya: Ulasan tidak dapat disimpan.; data tidak berubah | ulasan kedua: Ulasan tidak dapat disimpan.; rating tetap: 1; belum selesai: Ulasan tidak dapat disimpan.; rating pesanan diantar: NULL | ✅ LULUS |
| BB-40 | UC-13 | EP valid | Lapor akun dengan alasan | pelanggan_uji melapor driver_uji, id_pesanan = pesanan BB-23, alasan=Driver terlambat | Laporan terkirim.; laporan menunggu | pesan: Laporan terkirim.; laporan di DB: ["6","1","menunggu"] | ✅ LULUS |
| BB-41 | UC-13 | EP invalid | Lapor admin, lapor diri sendiri, alasan kosong, nomor pesanan bukan milik pelapor | terlapor=admin_uji; terlapor=pelanggan_uji (diri sendiri); alasan=""; id_pesanan = pesanan pelanggan_dua | Semua: Pilih akun terlapor, isi alasan, dan pastikan nomor pesanan milik Anda. Tidak ada laporan baru. | lapor admin: Pilih akun terlapor, isi alasan, dan pastikan nomor pesanan milik Anda.; lapor diri sendiri: Pilih akun terlapor, isi alasan, dan pastikan nomor pesanan milik Anda.; alasan kosong: Pilih akun terlapor, isi alasan, dan pastikan nomor pesanan milik Anda.; pesanan bukan milik pelapor: Pilih akun terlapor, isi alasan, dan pastikan nomor pesanan milik Anda.; laporan baru: 0 | ✅ LULUS |
| BB-42 | UC-14/15 | Decision table | Setujui & Suspend 1 jam | pelanggan_uji melapor driver_dua (driver_dua sedang login); admin aksi=suspend, jam=1; driver_dua membuka riwayat.php lalu login ulang | Terlapor suspend_sementara; sesi aktifnya terputus; login ditolak dengan sisa waktu | driver_dua masih login: 200; pesan admin: Laporan disetujui, akun terlapor disuspend.; status_akun: suspend_sementara; sisa suspend (detik): 3600; status laporan: diverifikasi; sesi lama (riwayat.php): login.php; login ditolak: Akun Anda disuspend. Sisa waktu: 1 jam 0 menit. | ✅ LULUS |
| BB-43 | UC-14/15 | Decision table | Setujui & Ban; Tolak laporan; verifikasi laporan yang sudah diproses | laporan terhadap merchant_dua -> ban; laporan pelanggan_dua terhadap driver_uji -> tolak_laporan; laporan merchant_dua diproses lagi (suspend) | ban_permanen / laporan ditolak & akun tetap aktif / Laporan tidak ditemukan atau sudah diproses. | ban pesan: Laporan disetujui, akun terlapor diban permanen.; status merchant_dua: ban_permanen; login merchant_dua: Akun Anda diblokir permanen.; tolak pesan: Laporan ditolak.; status laporan: ditolak; status driver_uji: aktif; proses ulang: Laporan tidak ditemukan atau sudah diproses.; status merchant_dua tetap: ban_permanen | ✅ LULUS |
| BB-44 | UC-16 | EP | Pulihkan akun; hapus akun non-admin; hapus akun admin | pulihkan merchant_dua (ban); hapus_akun pelanggan_tiga; hapus_akun admin_uji | Akun diaktifkan kembali. dan bisa login / Akun dihapus. / Tindakan gagal atau tidak ada perubahan. | pulihkan pesan: Akun diaktifkan kembali.; status merchant_dua: aktif; login merchant_dua: merchant.php; hapus non-admin pesan: Akun dihapus.; pelanggan_tiga tersisa: 0; hapus admin pesan: Tindakan gagal atau tidak ada perubahan.; admin_uji tersisa: 1 | ✅ LULUS |
| BB-45 | Keamanan | Security | POST tanpa token CSRF / token salah | laporan.php tanpa csrf; merchant.php aksi=stok csrf=salah; riwayat.php aksi=batal csrf=salah; register.php tanpa csrf | HTTP 400 "Permintaan tidak valid (token CSRF salah)." dan data tidak berubah | laporan.php tanpa token: [400,"Permintaan tidak valid (token CSRF salah)."]; laporan baru: 0; merchant.php token salah: 400; stok Ayam Bakar: tersedia; riwayat.php token salah: 400; status pesanan #5: menunggu_merchant; register.php tanpa token: 400; pengguna baru: 0 | ✅ LULUS |
| BB-46 | Keamanan | Security | Pelanggan membuka admin.php dan merchant.php | pelanggan_uji (login) GET admin.php, GET merchant.php | Dialihkan (302 ke index.php); konten admin/merchant tidak tampil | admin.php HTTP/Location: [302,"index.php"]; admin.php memuat "Panel Admin": tidak; merchant.php HTTP/Location: [302,"index.php"]; merchant.php memuat "Menu Saya": tidak | ✅ LULUS |
| BB-47 | Keamanan | Security | Nama menu berisi skrip | nama_menu=`<script>`alert(1)`</script>`, harga 5000; dilihat di merchant.php, admin.php, lalu katalog setelah disetujui | Tampil ter-escape (`&lt;script&gt;`) di semua halaman, tidak ada `<script>`alert(1) mentah | merchant.php ter-escape: ya; merchant.php skrip mentah: tidak; admin.php ter-escape: ya; admin.php skrip mentah: tidak; katalog ter-escape: ya; katalog skrip mentah: tidak | ✅ LULUS |
| BB-48 | Kinerja | Performance | Waktu respons katalog, riwayat, admin (masing-masing 20 permintaan) | GET index.php (pelanggan_uji), riwayat.php (admin_uji, semua pesanan), admin.php (admin_uji); 20x berurutan | Rata-rata dan maksimum dicatat; target < 1000 ms | index.php (pelanggan_uji): rata-rata 39.92 ms, maks 64.59 ms, min 18.8 ms; riwayat.php (admin_uji): rata-rata 49.24 ms, maks 62.05 ms, min 27.82 ms; admin.php (admin_uji): rata-rata 39.66 ms, maks 62.56 ms, min 14.49 ms | ✅ LULUS |

Catatan per test case (perbedaan teks pesan dengan rencana uji ditulis apa adanya dari kode; ini **bukan** defect):

- **BB-02**: Teks galat di kode memakai tanda hubung biasa "4-50" dan menggabungkan galat nama/peran/username dalam satu pesan.
- **BB-04**: Teks galat di kode memakai tanda hubung biasa "4-50" dan menggabungkan galat nama/peran/username dalam satu pesan.
- **BB-05**: Teks galat di kode memakai tanda hubung biasa "4-50" dan menggabungkan galat nama/peran/username dalam satu pesan.
- **BB-09**: Teks galat di kode memakai tanda hubung biasa "4-50" dan menggabungkan galat nama/peran/username dalam satu pesan.
- **BB-36**: Dua server dipakai karena php -S di Windows melayani request satu per satu; dengan dua proses, kedua UPDATE benar-benar berjalan bersamaan di MariaDB.
- **BB-41**: Teks galat di kode menggabungkan keempat kondisi dalam satu pesan.

<details><summary>Rincian BB-36 (pesanan:pemenang tiap ulangan)</summary>

#11:driver_uji, #12:driver_uji, #13:driver_uji, #14:driver_dua, #15:driver_dua, #16:driver_dua, #17:driver_dua, #18:driver_uji, #19:driver_dua, #20:driver_uji, #21:driver_dua, #22:driver_dua, #23:driver_dua, #24:driver_uji, #25:driver_uji, #26:driver_uji, #27:driver_dua, #28:driver_dua, #29:driver_uji, #30:driver_dua

</details>

### Putaran 1 (sebelum perbaikan DEF-02) vs putaran akhir

Putaran 1: 46 / 48 lulus (commit `71fa7a9`). Putaran akhir: 48 / 48 lulus (commit `0eb1d5e`). Test yang statusnya berubah:

| ID | Putaran 1 | Actual putaran 1 | Putaran akhir |
|---|---|---|---|
| BB-18 | ❌ GAGAL | pesan: Status stok diperbarui.; status_stok: habis; katalog memuat "Menu Stok": ya [diharapkan tidak] | ✅ LULUS |
| BB-20 | ❌ GAGAL | Ayam Bakar (disetujui, tersedia): ya; Menu Menunggu (menunggu_tambah): tidak; Menu Harga Satu (ditolak): tidak; Menu Stok (habis): ya [diharapkan tidak]; Soto Dua (merchant diban): tidak | ✅ LULUS |

## 3. White box

Putaran akhir: **63 / 63 lulus** (putaran 1: 63 / 63). Peringatan PHP selama pemanggilan langsung: 0.

Cara membaca: setiap node diberi nomor dan dipetakan ke baris kode. Kondisi majemuk yang dievaluasi short-circuit dipecah menjadi satu node per kondisi sederhana. P = jumlah node predikat (keluaran 2 cabang). Jalur yang dijalankan dicek independensinya dengan eliminasi Gauss atas vektor edge (kolom "rank"). Cakupan cabang dihitung dari daftar edge yang keluar dari node predikat dan dilewati test yang LULUS.

Galat SQL yang memang dipicu oleh injeksi kesalahan (dicatat `kueri()` lewat `error_log`):

- `Cannot add or update a child row: a foreign key constraint fails (`antarrasa_uji`.`pesanan`, CONSTRAINT `fk_pesanan_pelanggan` FOREIGN KEY (`id_pelanggan`) REFERENCES `pengguna` (`id_pengguna`) ON DELETE SET NULL)`
- `CONSTRAINT `chk_jumlah` failed for `antarrasa_uji`.`detail_pesanan``
- `Cannot execute statement in a READ ONLY transaction`
- `Cannot execute statement in a READ ONLY transaction`

### WB-1 — `proses_login()` (`includes/proses/akun.php`, UC-02)

**Flow graph — node → baris kode**

```text
  1  [baris 22     ] $u = cari_pengguna($conn, true, trim(username))
  2  [baris 23     ] kondisi C1: !$u
  3  [baris 23     ] kondisi C2: !password_verify(password, $u['password'])
  4  [baris 24     ] return ['Username atau kata sandi salah.', null]
  5  [baris 26     ] if ($blokir = pesan_blokir($u))
  6  [baris 27     ] return [$blokir, null]
  7  [baris 29     ] if ($u['peran'] !== $peran_halaman)
  8  [baris 30-31  ] return ['Akun ini terdaftar sebagai {Peran}...', peran]
  9  [baris 33-34  ] masuk_sesi($u); alihkan(beranda_peran()) -> exit
 10  [baris 35     ] akhir fungsi (keluar)
```

**Edge:** 1→2, 2→4, 2→3, 3→4, 3→5, 5→6, 5→7, 7→8, 7→9, 4→10, 6→10, 8→10, 9→10

**Node predikat:** 2, 3, 5, 7

| N | E | P | V(G) = E − N + 2 | V(G) = P + 1 | Jalur unik dijalankan | Rank (independen) |
|---|---|---|---|---|---|---|
| 10 | 13 | 4 | 13 − 10 + 2 = **5** | 4 + 1 = **5** | 5 | 5 |

- Perkiraan rencana uji: P = 4, V(G) = 5; jalur: tidak ditemukan, sandi salah, diblokir, peran beda, sukses
- Hasil analisis kode: Sesuai perkiraan. Kondisi majemuk !$u \|\| !password_verify(...) dipecah menjadi dua node predikat (2 dan 3) karena evaluasi short-circuit; jika dihitung sebagai satu node, N = 9, E = 11, P = 3 sehingga V(G) = 4 dan jalur "sandi salah" tidak terpisah dari "tidak ditemukan". Kedua rumus V(G) memberi hasil yang sama.

| Path / test | Teknik | Urutan node | Input | Expected | Actual | Status |
|---|---|---|---|---|---|---|
| WB-1-P1 | Basis path | 1→2→4→10 | username=wb_tidak_ada, password=rahasia1, peran_halaman=pelanggan | Username atau kata sandi salah.; tanpa sesi & redirect | keluaran warning/notice: ; kembali: {"pesan":"Username atau kata sandi salah.","peran_benar":null}; Location: null; $_SESSION[pengguna]: null | ✅ LULUS |
| WB-1-P2 | Basis path | 1→2→3→4→10 | username=wb_pelanggan, password=salah123, peran_halaman=pelanggan | Username atau kata sandi salah.; tanpa sesi & redirect | keluaran warning/notice: ; kembali: {"pesan":"Username atau kata sandi salah.","peran_benar":null}; Location: null; $_SESSION[pengguna]: null | ✅ LULUS |
| WB-1-P3 | Basis path | 1→2→3→5→6→10 | username=wb_ban (ban_permanen), sandi benar, peran_halaman=pelanggan | Akun Anda diblokir permanen.; tanpa sesi | keluaran warning/notice: ; kembali: {"pesan":"Akun Anda diblokir permanen.","peran_benar":null}; Location: null; $_SESSION[pengguna]: null | ✅ LULUS |
| WB-1-P4 | Basis path | 1→2→3→5→7→8→10 | username=wb_merchant, sandi benar, peran_halaman=driver | Akun ini terdaftar sebagai Merchant. Silakan masuk melalui halaman login Merchant.; peran_benar=merchant; tanpa sesi | keluaran warning/notice: ; kembali: {"pesan":"Akun ini terdaftar sebagai Merchant. Silakan masuk melalui halaman login Merchant.","peran_benar":"merchant"}; Location: null; $_SESSION[pengguna]: null | ✅ LULUS |
| WB-1-P5 | Basis path | 1→2→3→5→7→9→10 | username=wb_pelanggan, sandi benar, peran_halaman=pelanggan | Fungsi tidak kembali (exit di alihkan()); Location: index.php; $_SESSION[pengguna] = id/nama/peran | keluaran warning/notice: ; kembali: (tidak kembali: alihkan() memanggil exit); Location: index.php; HTTP: 302; $_SESSION[pengguna]: {"id":11,"nama":"Wb pelanggan","peran":"pelanggan"} | ✅ LULUS |
| WB-1-K1 | Condition testing | 1→2→4→10 | username="", password="", peran_halaman=admin | C1 = true -> Username atau kata sandi salah. | keluaran warning/notice: ; kembali: {"pesan":"Username atau kata sandi salah.","peran_benar":null}; Location: null; $_SESSION[pengguna]: null | ✅ LULUS |
| WB-1-K2 | Condition testing | 1→2→3→4→10 | username=wb_admin, password=RAHASIA1, peran_halaman=admin | C1 = false, C2 = true -> Username atau kata sandi salah. | keluaran warning/notice: ; kembali: {"pesan":"Username atau kata sandi salah.","peran_benar":null}; Location: null; $_SESSION[pengguna]: null | ✅ LULUS |
| WB-1-K3 | Condition testing | 1→2→3→5→7→9→10 | username="  wb_admin  ", password=rahasia1, peran_halaman=admin | C1 = false, C2 = false -> lanjut; sukses, Location: admin.php | keluaran warning/notice: ; Location: admin.php; peran sesi: admin | ✅ LULUS |

**Cakupan:** node 10/10, edge 13/13, cabang 8/8 = **100%**.

### WB-2 — `pesan_blokir()` (`includes/fungsi.php`, UC-02, UC-15)

**Flow graph — node → baris kode**

```text
  1  [baris 159    ] if ($u['status_akun'] === 'ban_permanen')
  2  [baris 160    ] return 'Akun Anda diblokir permanen.'
  3  [baris 162    ] $menit = (int) ceil((int) $u['sisa_detik'] / 60)
  4  [baris 163    ] $menit > 0 ? ... : ...
  5  [baris 163    ] sprintf('Akun Anda disuspend. Sisa waktu: %d jam %d menit.', ...)
  6  [baris 163    ] null
  7  [baris 164    ] akhir fungsi (return)
```

**Edge:** 1→2, 1→3, 2→7, 3→4, 4→5, 4→6, 5→7, 6→7

**Node predikat:** 1, 4

| N | E | P | V(G) = E − N + 2 | V(G) = P + 1 | Jalur unik dijalankan | Rank (independen) |
|---|---|---|---|---|---|---|
| 7 | 8 | 2 | 8 − 7 + 2 = **3** | 2 + 1 = **3** | 3 | 3 |

- Perkiraan rencana uji: V(G) = 3: ban; suspend sisa > 0; tidak diblokir
- Hasil analisis kode: Sesuai perkiraan. Catatan: cabang suspend tidak memeriksa status_akun, hanya sisa_detik (dihitung MySQL dari suspend_sampai); suspend yang sudah lewat otomatis dianggap aktif. Kedua rumus V(G) memberi hasil yang sama.

| Path / test | Teknik | Urutan node | Input | Expected | Actual | Status |
|---|---|---|---|---|---|---|
| WB-2-P1 | Basis path | 1→2→7 | status_akun=ban_permanen, sisa_detik=0 | Akun Anda diblokir permanen. | kembali: Akun Anda diblokir permanen. | ✅ LULUS |
| WB-2-P2 | Basis path | 1→3→4→5→7 | status_akun=suspend_sementara, sisa_detik=5400 | Akun Anda disuspend. Sisa waktu: 1 jam 30 menit. | kembali: Akun Anda disuspend. Sisa waktu: 1 jam 30 menit. | ✅ LULUS |
| WB-2-P3 | Basis path | 1→3→4→6→7 | status_akun=aktif, sisa_detik=0 | null (boleh masuk) | kembali: null | ✅ LULUS |
| WB-2-B0 | BVA sisa_detik | 1→3→4→6→7 | status_akun=suspend_sementara, sisa_detik=0 | null | kembali: null | ✅ LULUS |
| WB-2-B1 | BVA sisa_detik | 1→3→4→5→7 | status_akun=suspend_sementara, sisa_detik=1 | Akun Anda disuspend. Sisa waktu: 0 jam 1 menit. | kembali: Akun Anda disuspend. Sisa waktu: 0 jam 1 menit. | ✅ LULUS |
| WB-2-B59 | BVA sisa_detik | 1→3→4→5→7 | status_akun=suspend_sementara, sisa_detik=59 | Akun Anda disuspend. Sisa waktu: 0 jam 1 menit. | kembali: Akun Anda disuspend. Sisa waktu: 0 jam 1 menit. | ✅ LULUS |
| WB-2-B60 | BVA sisa_detik | 1→3→4→5→7 | status_akun=suspend_sementara, sisa_detik=60 | Akun Anda disuspend. Sisa waktu: 0 jam 1 menit. | kembali: Akun Anda disuspend. Sisa waktu: 0 jam 1 menit. | ✅ LULUS |
| WB-2-B61 | BVA sisa_detik | 1→3→4→5→7 | status_akun=suspend_sementara, sisa_detik=61 | Akun Anda disuspend. Sisa waktu: 0 jam 2 menit. | kembali: Akun Anda disuspend. Sisa waktu: 0 jam 2 menit. | ✅ LULUS |
| WB-2-B3600 | BVA sisa_detik | 1→3→4→5→7 | status_akun=suspend_sementara, sisa_detik=3600 | Akun Anda disuspend. Sisa waktu: 1 jam 0 menit. | kembali: Akun Anda disuspend. Sisa waktu: 1 jam 0 menit. | ✅ LULUS |
| WB-2-B3601 | BVA sisa_detik | 1→3→4→5→7 | status_akun=suspend_sementara, sisa_detik=3601 | Akun Anda disuspend. Sisa waktu: 1 jam 1 menit. | kembali: Akun Anda disuspend. Sisa waktu: 1 jam 1 menit. | ✅ LULUS |
| WB-2-B-ban | BVA/prioritas | 1→2→7 | status_akun=ban_permanen, sisa_detik=3600 | Akun Anda diblokir permanen. | kembali: Akun Anda diblokir permanen. | ✅ LULUS |
| WB-2-DB | Integrasi | 1→3→4→5→7 | cari_pengguna(wb_suspend) -> pesan_blokir() | Akun Anda disuspend. Sisa waktu: 1 jam 0 menit. (sisa 3541-3600 detik) | sisa_detik: 3597; kembali: Akun Anda disuspend. Sisa waktu: 1 jam 0 menit. | ✅ LULUS |

**Cakupan:** node 7/7, edge 8/8, cabang 4/4 = **100%**.

### WB-3a — `proses_pesanan_merchant()` (`includes/proses/pesanan.php`, UC-17)

**Flow graph — node → baris kode**

```text
  1  [baris 143    ] if (!isset(ALUR_MERCHANT[$aksi]))
  2  [baris 144    ] return hasil('')
  3  [baris 146-148] [$dari, $ke] = ALUR_MERCHANT[$aksi]; $id; $alasan = null
  4  [baris 149    ] if ($aksi === 'tolak_pesanan')
  5  [baris 150-151] $alasan = trim(...); if ($galat = periksa_alasan($alasan))
  6  [baris 152    ] return $galat
  7  [baris 156-162] UPDATE pesanan ... WHERE id, id_merchant, status asal; $pesan = [...]
  8  [baris 163    ] $n > 0 ?
  9  [baris 163    ] hasil($pesan[$aksi])
 10  [baris 163    ] hasil('Pesanan sudah diambil atau statusnya berubah.', 'danger')
 11  [baris 164    ] akhir fungsi (return)
```

**Edge:** 1→2, 1→3, 3→4, 4→5, 4→7, 5→6, 5→7, 7→8, 8→9, 8→10, 2→11, 6→11, 9→11, 10→11

**Node predikat:** 1, 4, 5, 8

| N | E | P | V(G) = E − N + 2 | V(G) = P + 1 | Jalur unik dijalankan | Rank (independen) |
|---|---|---|---|---|---|---|
| 11 | 14 | 4 | 14 − 11 + 2 = **5** | 4 + 1 = **5** | 5 | 5 |

- Perkiraan rencana uji: V(G) = 5; jalur: aksi tidak dikenal; terima berhasil; terima 0 baris; tolak alasan galat; tolak berhasil
- Hasil analisis kode: Sesuai perkiraan. Jalur "aksi tidak dikenal" hanya bisa dicapai dengan memanggil fungsi langsung, karena kelola_pesanan() hanya meneruskan aksi yang ada di ALUR_MERCHANT. Kedua rumus V(G) memberi hasil yang sama.

| Path / test | Teknik | Urutan node | Input | Expected | Actual | Status |
|---|---|---|---|---|---|---|
| WB-3a-P1 | Basis path | 1→2→11 | aksi=hapus_pesanan, id_pesanan=31 | hasil('') (pesan kosong); status tidak berubah | kembali: {"pesan":"","tipe":"success","ke":null}; status: menunggu_merchant | ✅ LULUS |
| WB-3a-P2 | Basis path | 1→3→4→7→8→9→11 | aksi=terima_pesanan, id_pesanan=31 (menunggu_merchant, milik wb_merchant) | Pesanan #31 diterima dan sedang diproses.; status diproses | pesan: Pesanan #31 diterima dan sedang diproses.; status: diproses | ✅ LULUS |
| WB-3a-P3 | Basis path | 1→3→4→7→8→10→11 | aksi=terima_pesanan, id_pesanan=31 (diproses) | Pesanan sudah diambil atau statusnya berubah.; status tetap diproses | pesan: Pesanan sudah diambil atau statusnya berubah.; status: diproses | ✅ LULUS |
| WB-3a-P4 | Basis path | 1→3→4→5→6→11 | aksi=tolak_pesanan, id_pesanan=32, alasan="   " | Alasan wajib diisi.; status tetap menunggu_merchant | pesan: Alasan wajib diisi.; status: menunggu_merchant | ✅ LULUS |
| WB-3a-P5 | Basis path | 1→3→4→5→7→8→9→11 | aksi=tolak_pesanan, id_pesanan=32, alasan="  Bahan habis  " | Pesanan #32 ditolak.; ditolak_merchant; alasan_batal = 'Bahan habis' (di-trim) | pesan: Pesanan #32 ditolak.; status & alasan: ["ditolak_merchant","Bahan habis"] | ✅ LULUS |
| WB-3a-B256 | BVA multibyte | 1→3→4→5→6→11 | aksi=tolak_pesanan, id_pesanan=33, alasan=é x 256 | Alasan maksimal 255 karakter.; status tetap | pesan: Alasan maksimal 255 karakter.; status: menunggu_merchant | ✅ LULUS |
| WB-3a-B255 | BVA multibyte | 1→3→4→5→7→8→9→11 | aksi=tolak_pesanan, id_pesanan=33, alasan=é x 255 | Pesanan #33 ditolak.; CHAR_LENGTH(alasan_batal) = 255, tidak terpotong | pesan: Pesanan #33 ditolak.; alasan_batal tersimpan: true; CHAR_LENGTH: 255 | ✅ LULUS |
| WB-3a-X1 | Basis path (pemilik) | 1→3→4→7→8→10→11 | aksi=terima_pesanan oleh wb_merchant, id_pesanan=34 (milik wb_merchant2) | Pesanan sudah diambil atau statusnya berubah.; status tetap | pesan: Pesanan sudah diambil atau statusnya berubah.; status: menunggu_merchant | ✅ LULUS |
| WB-3a-X2 | Basis path (aksi lain) | 1→3→4→7→8→9→11 | aksi=siap_diambil, id_pesanan=31 (diproses) | Pesanan #31 siap diambil driver.; menunggu_driver | pesan: Pesanan #31 siap diambil driver.; status: menunggu_driver | ✅ LULUS |

**Cakupan:** node 11/11, edge 14/14, cabang 8/8 = **100%**.

### WB-3b — `periksa_alasan()` (`includes/proses/pesanan.php`, UC-17, UC-18)

**Flow graph — node → baris kode**

```text
  1  [baris 134    ] if ($alasan === '')
  2  [baris 135    ] return hasil('Alasan wajib diisi.', 'danger')
  3  [baris 137    ] mb_strlen($alasan) > 255 ?
  4  [baris 137    ] hasil('Alasan maksimal 255 karakter.', 'danger')
  5  [baris 137    ] null
  6  [baris 138    ] akhir fungsi (return)
```

**Edge:** 1→2, 1→3, 3→4, 3→5, 2→6, 4→6, 5→6

**Node predikat:** 1, 3

| N | E | P | V(G) = E − N + 2 | V(G) = P + 1 | Jalur unik dijalankan | Rank (independen) |
|---|---|---|---|---|---|---|
| 6 | 7 | 2 | 7 − 6 + 2 = **3** | 2 + 1 = **3** | 3 | 3 |

- Perkiraan rencana uji: V(G) = 3; jalur: kosong; > 255; sah
- Hasil analisis kode: Sesuai perkiraan. Panjang dihitung dengan mb_strlen (karakter, bukan byte), sejalan dengan VARCHAR(255) utf8mb4 di kolom alasan_batal. Kedua rumus V(G) memberi hasil yang sama.

| Path / test | Teknik | Urutan node | Input | Expected | Actual | Status |
|---|---|---|---|---|---|---|
| WB-3b-P1 | Basis path | 1→2→6 | alasan="" | Alasan wajib diisi. | kembali: {"pesan":"Alasan wajib diisi.","tipe":"danger","ke":null} | ✅ LULUS |
| WB-3b-P2 | Basis path + BVA (256) | 1→3→4→6 | alasan="a" x 256 | Alasan maksimal 255 karakter. | kembali: {"pesan":"Alasan maksimal 255 karakter.","tipe":"danger","ke":null} | ✅ LULUS |
| WB-3b-P3 | Basis path + BVA (255) | 1→3→5→6 | alasan="a" x 255 | null (sah) | kembali: null | ✅ LULUS |
| WB-3b-B1 | BVA (min) | 1→3→5→6 | alasan="a" | null (sah) | kembali: null | ✅ LULUS |
| WB-3b-M255 | BVA multibyte | 1→3→5→6 | alasan="é" x 255 | null (sah, dihitung per karakter) | strlen / mb_strlen: [510,255]; kembali: null | ✅ LULUS |
| WB-3b-M256 | BVA multibyte | 1→3→4→6 | alasan="é" x 256 | Alasan maksimal 255 karakter. | kembali: {"pesan":"Alasan maksimal 255 karakter.","tipe":"danger","ke":null} | ✅ LULUS |

**Cakupan:** node 6/6, edge 7/7, cabang 4/4 = **100%**.

### WB-4a — `checkout()` (`includes/proses/pesanan.php`, UC-07, UC-08)

**Flow graph — node → baris kode**

```text
  1  [baris 105    ] $alamat = trim(...)
  2  [baris 106    ] if ($alamat === '')
  3  [baris 107    ] return hasil('Alamat wajib diisi.', 'danger')
  4  [baris 109-111] mysqli_begin_transaction; [$item, $total] = detail_keranjang(); $merchant = array_unique(...)
  5  [baris 112    ] C1: $item (tidak kosong)
  6  [baris 112    ] C2: count($item) === count($_SESSION['keranjang'])
  7  [baris 112    ] C3: count($merchant) === 1
  8  [baris 113    ] C4: !in_array(0, bisa_dipesan)
  9  [baris 114-115] C5: INSERT pesanan > 0 (hasil akhir $ok)
 10  [baris 116    ] if ($ok)
 11  [baris 117    ] $id_pesanan = mysqli_insert_id()
 12  [baris 118    ] foreach ($item as $m)
 13  [baris 119    ] $ok = $ok && INSERT detail_pesanan > 0
 14  [baris 122    ] if ($ok)
 15  [baris 123-125] commit; unset keranjang; return hasil('Pesanan dibuat...', 'success', 'riwayat.php')
 16  [baris 127-128] rollback; return hasil('Checkout gagal: ada menu yang habis.', 'danger')
 17  [baris 129    ] akhir fungsi (return)
```

**Edge:** 1→2, 2→3, 2→4, 4→5, 5→6, 5→10, 6→7, 6→10, 7→8, 7→10, 8→9, 8→10, 9→10, 10→11, 10→14, 11→12, 12→13, 13→12, 12→14, 14→15, 14→16, 3→17, 15→17, 16→17

**Node predikat:** 2, 5, 6, 7, 8, 10, 12, 14

| N | E | P | V(G) = E − N + 2 | V(G) = P + 1 | Jalur unik dijalankan | Rank (independen) |
|---|---|---|---|---|---|---|
| 17 | 24 | 8 | 24 − 17 + 2 = **9** | 8 + 1 = **9** | 8 | 8 |

- Perkiraan rencana uji: 4 jalur: alamat kosong; keranjang kosong (rollback); ada menu habis (rollback); sukses (commit)
- Hasil analisis kode: Berbeda dari perkiraan: kondisi $ok terdiri dari 5 kondisi sederhana yang dievaluasi short-circuit (node 5-9), ditambah loop detail (node 12) dan pemeriksaan $ok kedua (node 14), sehingga V(G) = 9. Selain 4 jalur perkiraan ada jalur: isi keranjang tidak cocok dengan DB (C2 salah), dua merchant (C3 salah), INSERT pesanan gagal (C5 salah), dan INSERT detail gagal di dalam loop (rollback). Jalur ke-9 (node 12 -> 14 tanpa masuk loop saat $ok benar) infeasible karena C1 menjamin $item tidak kosong; edge 12->14 tetap tercakup oleh keluarnya loop setelah iterasi terakhir. Short-circuit di dalam baris 119 ($ok && INSERT) tidak dipecah menjadi node tersendiri karena $ok selalu benar saat loop dimulai. Kedua rumus V(G) memberi hasil yang sama.

| Path / test | Teknik | Urutan node | Input | Expected | Actual | Status |
|---|---|---|---|---|---|---|
| WB-4a-P1 | Basis path | 1→2→3→17 | alamat="  ", keranjang=[A=>1] | Alamat wajib diisi.; transaksi belum dimulai | kembali: {"pesan":"Alamat wajib diisi.","tipe":"danger","ke":null}; pesanan baru: 0 | ✅ LULUS |
| WB-4a-P2 | Basis path + condition (C1 salah) | 1→2→4→5→10→14→16→17 | alamat sah, $_SESSION tanpa keranjang | Checkout gagal: ada menu yang habis.; rollback | kembali: {"pesan":"Checkout gagal: ada menu yang habis.","tipe":"danger","ke":null}; pesanan/detail baru: [0,0]; keranjang tetap: null | ✅ LULUS |
| WB-4a-P3 | Basis path + condition (C2 salah) | 1→2→4→5→6→10→14→16→17 | keranjang=[A=>1, 999999=>1] | Checkout gagal: ada menu yang habis.; rollback | kembali: {"pesan":"Checkout gagal: ada menu yang habis.","tipe":"danger","ke":null}; pesanan/detail baru: [0,0]; keranjang tetap: {"12":1,"999999":1} | ✅ LULUS |
| WB-4a-P4 | Basis path + condition (C3 salah) | 1→2→4→5→6→7→10→14→16→17 | keranjang=[A=>1 (wb_merchant), D=>1 (wb_merchant2)] | Checkout gagal: ada menu yang habis.; rollback | kembali: {"pesan":"Checkout gagal: ada menu yang habis.","tipe":"danger","ke":null}; pesanan/detail baru: [0,0]; keranjang tetap: {"12":1,"15":1} | ✅ LULUS |
| WB-4a-P5 | Basis path + condition (C4 salah) | 1→2→4→5→6→7→8→10→14→16→17 | keranjang=[A=>1, C=>1 (habis)] | Checkout gagal: ada menu yang habis.; rollback | kembali: {"pesan":"Checkout gagal: ada menu yang habis.","tipe":"danger","ke":null}; pesanan/detail baru: [0,0]; keranjang tetap: {"12":1,"14":1} | ✅ LULUS |
| WB-4a-P6 | Basis path + condition (C5 salah) | 1→2→4→5→6→7→8→9→10→14→16→17 | keranjang=[A=>1], $saya[id]=999999 | Checkout gagal: ada menu yang habis.; rollback | kembali: {"pesan":"Checkout gagal: ada menu yang habis.","tipe":"danger","ke":null}; pesanan/detail baru: [0,0]; keranjang tetap: {"12":1} | ✅ LULUS |
| WB-4a-P7 | Basis path + condition (semua benar) | 1→2→4→5→6→7→8→9→10→11→12→13→12→13→12→14→15→17 | keranjang=[A=>2 (19000), B=>1 (3000)], alamat=Jl. White Box 7 | Pesanan dibuat...; ke=riwayat.php; total 41000; 2 detail; keranjang dikosongkan (commit) | kembali: {"pesan":"Pesanan dibuat dan menunggu konfirmasi merchant. Anda masih bisa membatalkannya selama merchant belum menerima.","tipe":"success","ke":"riwayat.php"}; pesanan baru: 1; status, total: ["menunggu_merchant","41000.00"]; baris detail: 2; $_SESSION sesudah: [] | ✅ LULUS |
| WB-4a-P8 | Basis path (loop, $ok salah) | 1→2→4→5→6→7→8→9→10→11→12→13→12→14→16→17 | keranjang=[A=>0] (session dimanipulasi) | Checkout gagal...; tidak ada pesanan maupun detail baru | kembali: {"pesan":"Checkout gagal: ada menu yang habis.","tipe":"danger","ke":null}; pesanan/detail baru: [0,0]; keranjang tetap: {"12":0} | ✅ LULUS |

**Cakupan:** node 17/17, edge 24/24, cabang 16/16 = **100%**.

### WB-4b — `hitung_total_harga()` (`includes/proses/pesanan.php`, UC-08)

**Flow graph — node → baris kode**

```text
  1  [baris 43     ] $total = 0.0
  2  [baris 44     ] foreach ($baris as &$b)
  3  [baris 45-46  ] $b['subtotal'] = harga x jumlah; $total += subtotal
  4  [baris 48-49  ] unset($b); return [$baris, $total]
```

**Edge:** 1→2, 2→3, 3→2, 2→4

**Node predikat:** 2

| N | E | P | V(G) = E − N + 2 | V(G) = P + 1 | Jalur unik dijalankan | Rank (independen) |
|---|---|---|---|---|---|---|
| 4 | 4 | 1 | 4 − 4 + 2 = **2** | 1 + 1 = **2** | 4 | 2 |

- Perkiraan rencana uji: Loop testing: 0, 1, 2, 10 item
- Hasil analisis kode: V(G) = 2 (satu predikat loop). Loop sederhana tanpa batas atas, jadi loop testing memakai: lewati loop (0), 1x, 2x, dan m = 10 kali. Kedua rumus V(G) memberi hasil yang sama.

| Path / test | Teknik | Urutan node | Input | Expected | Actual | Status |
|---|---|---|---|---|---|---|
| WB-4b-L0 | Loop testing (lewati loop) | 1→2→4 | $baris = [] | [[], 0.0] | kembali: [[],0] | ✅ LULUS |
| WB-4b-L1 | Loop testing (1x) | 1→2→3→2→4 | [harga '19000.00' x jumlah 2] | subtotal 38000.0; total 38000.0 | kembali: [[{"harga":"19000.00","jumlah":2,"subtotal":38000}],38000] | ✅ LULUS |
| WB-4b-L2 | Loop testing (2x) | 1→2→3→2→3→2→4 | [19000 x 2, 3000 x 1] | subtotal 38000.0 & 3000.0; total 41000.0 | subtotal: [38000,3000]; total: 41000.0 | ✅ LULUS |
| WB-4b-L10 | Loop testing (m = 10) | 1→2→3→2→3→2→3→2→3→2→3→2→3→2→3→2→3→2→3→2→3→2→4 | item ke-i: harga 1000*i, jumlah i (i = 1..10) | subtotal ke-i = 1000*i^2; total 385000.0; urutan & kolom lain tetap | subtotal: [1000,4000,9000,16000,25000,36000,49000,64000,81000,100000]; urutan id_menu: [1,2,3,4,5,6,7,8,9,10]; total: 385000.0 | ✅ LULUS |

**Cakupan:** node 4/4, edge 4/4, cabang 2/2 = **100%**.

### WB-5 — `kelola_ulasan()` (`includes/proses/ulasan.php`, UC-12)

**Flow graph — node → baris kode**

```text
  1  [baris 9      ] $rating = (int) ($data['rating'] ?? 0)
  2  [baris 10     ] C1: $saya['peran'] === 'pelanggan'
  3  [baris 10     ] C2: $rating >= 1
  4  [baris 10     ] C3: $rating <= 5
  5  [baris 11-12  ] UPDATE pesanan SET rating ... WHERE milik pelanggan, status 'selesai', rating IS NULL
  6  [baris 13     ] $n = 0
  7  [baris 14     ] $n > 0 ?
  8  [baris 14     ] hasil('Terima kasih atas ulasan Anda.')
  9  [baris 14     ] hasil('Ulasan tidak dapat disimpan.', 'danger')
 10  [baris 15     ] akhir fungsi (return)
```

**Edge:** 1→2, 2→3, 2→6, 3→4, 3→6, 4→5, 4→6, 5→7, 6→7, 7→8, 7→9, 8→10, 9→10

**Node predikat:** 2, 3, 4, 7

| N | E | P | V(G) = E − N + 2 | V(G) = P + 1 | Jalur unik dijalankan | Rank (independen) |
|---|---|---|---|---|---|---|
| 10 | 13 | 4 | 13 − 10 + 2 = **5** | 4 + 1 = **5** | 5 | 5 |

- Perkiraan rencana uji: Condition testing peran === 'pelanggan' && rating >= 1 && rating <= 5
- Hasil analisis kode: V(G) = 5: tiga kondisi sederhana (short-circuit) + pemeriksaan $n > 0. Jalur ke-5 (semua kondisi benar tetapi UPDATE 0 baris) menangkap ulasan ganda dan pesanan yang belum selesai. Kedua rumus V(G) memberi hasil yang sama.

| Path / test | Teknik | Urutan node | Input | Expected | Actual | Status |
|---|---|---|---|---|---|---|
| WB-5-P1 | Condition (C1 salah) | 1→2→6→7→9→10 | peran=merchant (wb_merchant), rating=3, id_pesanan=38 | Ulasan tidak dapat disimpan.; rating tetap NULL | kembali: {"pesan":"Ulasan tidak dapat disimpan.","tipe":"danger","ke":null}; rating: null | ✅ LULUS |
| WB-5-P2 | Condition (C1 benar, C2 salah) + BVA | 1→2→3→6→7→9→10 | pelanggan, rating=0, id_pesanan=38 | Ulasan tidak dapat disimpan. | kembali: {"pesan":"Ulasan tidak dapat disimpan.","tipe":"danger","ke":null}; rating: null | ✅ LULUS |
| WB-5-P3 | Condition (C2 benar, C3 salah) + BVA | 1→2→3→4→6→7→9→10 | pelanggan, rating=6, id_pesanan=38 | Ulasan tidak dapat disimpan. | kembali: {"pesan":"Ulasan tidak dapat disimpan.","tipe":"danger","ke":null}; rating: null | ✅ LULUS |
| WB-5-P4 | Condition (semua benar) + BVA | 1→2→3→4→5→7→8→10 | pelanggan, rating=5, ulasan='  Enak  ', id_pesanan=38 | Terima kasih atas ulasan Anda.; rating 5, ulasan "Enak" | kembali: {"pesan":"Terima kasih atas ulasan Anda.","tipe":"success","ke":null}; rating, ulasan: ["5","Enak"] | ✅ LULUS |
| WB-5-P5 | Basis path (UPDATE 0 baris) | 1→2→3→4→5→7→9→10 | pelanggan, rating=4, id_pesanan=38 (rating 5) | Ulasan tidak dapat disimpan.; rating tetap 5 | kembali: {"pesan":"Ulasan tidak dapat disimpan.","tipe":"danger","ke":null}; rating: 5 | ✅ LULUS |
| WB-5-B1 | BVA (min sah) | 1→2→3→4→5→7→8→10 | pelanggan, rating=1, id_pesanan=39 | Terima kasih atas ulasan Anda.; rating 1 | kembali: {"pesan":"Terima kasih atas ulasan Anda.","tipe":"success","ke":null}; rating: 1 | ✅ LULUS |
| WB-5-K1 | Condition (C2 salah, input non-angka) | 1→2→3→6→7→9→10 | pelanggan, rating='abc', id_pesanan=39 | Ulasan tidak dapat disimpan. | kembali: {"pesan":"Ulasan tidak dapat disimpan.","tipe":"danger","ke":null} | ✅ LULUS |

**Cakupan:** node 10/10, edge 13/13, cabang 8/8 = **100%**.

### WB-6 — `verifikasi_laporan()` (`includes/proses/laporan.php`, UC-14, UC-15)

**Flow graph — node → baris kode**

```text
  1  [baris 46-47  ] $l = SELECT laporan JOIN pengguna WHERE id_laporan AND status 'menunggu'
  2  [baris 49     ] C1: $l !== null
  3  [baris 49     ] C2: $aksi === 'tolak_laporan'
  4  [baris 49     ] C3: $l['peran'] !== 'admin' (hasil akhir $ok)
  5  [baris 50     ] if ($ok)
  6  [baris 51-52  ] mysqli_begin_transaction; if ($aksi !== 'tolak_laporan')
  7  [baris 53     ] $ok = ubah_sanksi(...) >= 0
  8  [baris 55     ] $ok && ...
  9  [baris 55-56  ] UPDATE laporan SET status_laporan = 'ditolak'/'diverifikasi' > 0
 10  [baris 57     ] $ok ?
 11  [baris 57     ] mysqli_commit
 12  [baris 57     ] mysqli_rollback
 13  [baris 59-60  ] $pesan = [...]; return $ok ?
 14  [baris 60     ] hasil($pesan[$aksi])
 15  [baris 60     ] hasil('Laporan tidak ditemukan atau sudah diproses.', 'danger')
 16  [baris 61     ] akhir fungsi (return)
```

**Edge:** 1→2, 2→3, 2→5, 3→4, 3→5, 4→5, 5→6, 5→13, 6→7, 6→8, 7→8, 8→9, 8→10, 9→10, 10→11, 10→12, 11→13, 12→13, 13→14, 13→15, 14→16, 15→16

**Node predikat:** 2, 3, 5, 6, 8, 10, 13

| N | E | P | V(G) = E − N + 2 | V(G) = P + 1 | Jalur unik dijalankan | Rank (independen) |
|---|---|---|---|---|---|---|
| 16 | 22 | 7 | 22 − 16 + 2 = **8** | 7 + 1 = **8** | 6 | 6 |

- Perkiraan rencana uji: 4 jalur: laporan tidak ada/sudah diproses; tolak laporan; suspend/ban terlapor biasa; terlapor admin (sanksi ditolak, tolak tetap boleh)
- Hasil analisis kode: Dari kode: V(G) = 8. Selain 4 jalur perkiraan, ada cabang kegagalan di dalam transaksi: ubah_sanksi() gagal (node 8 salah) dan UPDATE laporan gagal (node 9 menghasilkan $ok salah) -> rollback. Keduanya dipicu dengan injeksi kesalahan lingkungan (SET SESSION TRANSACTION READ ONLY) tanpa mengubah kode. "Tolak laporan terhadap admin" melewati jalur yang sama dengan "tolak laporan" (C2 benar, C3 tidak dievaluasi) sehingga dicatat sebagai condition test. Dua jalur independen sisanya infeasible karena $ok diperiksa di node 5, 10, dan 13 secara berkorelasi (mis. 5 salah lalu 13 benar tidak mungkin). Kedua rumus V(G) memberi hasil yang sama.

| Path / test | Teknik | Urutan node | Input | Expected | Actual | Status |
|---|---|---|---|---|---|---|
| WB-6-P1 | Basis path + condition (C1 salah) | 1→2→5→13→15→16 | aksi=suspend, id_laporan=999999 | Laporan tidak ditemukan atau sudah diproses. | kembali: {"pesan":"Laporan tidak ditemukan atau sudah diproses.","tipe":"danger","ke":null} | ✅ LULUS |
| WB-6-P2 | Basis path + condition (C1 benar, C2 benar) | 1→2→3→5→6→8→9→10→11→13→14→16 | aksi=tolak_laporan, id_laporan=5 (terlapor wb_driver) | Laporan ditolak.; status ditolak; wb_driver tetap aktif (commit) | kembali: {"pesan":"Laporan ditolak.","tipe":"success","ke":null}; status laporan: ditolak; status wb_driver: aktif | ✅ LULUS |
| WB-6-P3 | Basis path + condition (C2 salah, C3 benar) | 1→2→3→4→5→6→7→8→9→10→11→13→14→16 | aksi=suspend, id_laporan=6 (terlapor wb_merchant2), jam=2 | Laporan disetujui, akun terlapor disuspend.; suspend_sementara ~7200 detik; laporan diverifikasi (commit) | kembali: {"pesan":"Laporan disetujui, akun terlapor disuspend.","tipe":"success","ke":null}; status_akun: suspend_sementara; sisa detik: 7200; status laporan: diverifikasi | ✅ LULUS |
| WB-6-P4 | Basis path + condition (C2 salah, C3 salah) | 1→2→3→4→5→13→15→16 | aksi=ban, id_laporan=7 (terlapor wb_admin) | Laporan tidak ditemukan atau sudah diproses.; admin tetap aktif; laporan tetap menunggu | kembali: {"pesan":"Laporan tidak ditemukan atau sudah diproses.","tipe":"danger","ke":null}; status wb_admin: aktif; status laporan: menunggu | ✅ LULUS |
| WB-6-P6 | Basis path (injeksi kesalahan) | 1→2→3→4→5→6→7→8→10→12→13→15→16 | SET SESSION TRANSACTION READ ONLY; aksi=suspend, id_laporan=8 (terlapor wb_driver) | Laporan tidak ditemukan atau sudah diproses.; wb_driver tetap aktif; laporan tetap menunggu | kembali: {"pesan":"Laporan tidak ditemukan atau sudah diproses.","tipe":"danger","ke":null}; status wb_driver: aktif; status laporan: menunggu | ✅ LULUS |
| WB-6-P7 | Basis path (injeksi kesalahan) | 1→2→3→5→6→8→9→10→12→13→15→16 | SET SESSION TRANSACTION READ ONLY; aksi=tolak_laporan, id_laporan=8 | Laporan tidak ditemukan atau sudah diproses.; laporan tetap menunggu | kembali: {"pesan":"Laporan tidak ditemukan atau sudah diproses.","tipe":"danger","ke":null}; status laporan: menunggu | ✅ LULUS |
| WB-6-K1 | Condition (C1 benar, C2 benar; C3 tidak dievaluasi) | 1→2→3→5→6→8→9→10→11→13→14→16 | aksi=tolak_laporan, id_laporan=7 (terlapor wb_admin) | Laporan ditolak.; status ditolak | kembali: {"pesan":"Laporan ditolak.","tipe":"success","ke":null}; status laporan: ditolak | ✅ LULUS |
| WB-6-K2 | Condition (aksi ban) | 1→2→3→4→5→6→7→8→9→10→11→13→14→16 | aksi=ban, id_laporan=9 (terlapor wb_suspend) | Laporan disetujui, akun terlapor diban permanen.; ban_permanen, suspend_sampai NULL | kembali: {"pesan":"Laporan disetujui, akun terlapor diban permanen.","tipe":"success","ke":null}; status, suspend_sampai: ["ban_permanen",null] | ✅ LULUS |
| WB-6-K3 | Condition (C1 salah: sudah diproses) | 1→2→5→13→15→16 | aksi=ban, id_laporan=6 (diverifikasi) | Laporan tidak ditemukan atau sudah diproses.; wb_merchant2 tetap suspend_sementara | kembali: {"pesan":"Laporan tidak ditemukan atau sudah diproses.","tipe":"danger","ke":null}; status wb_merchant2: suspend_sementara | ✅ LULUS |

**Cakupan:** node 16/16, edge 22/22, cabang 14/14 = **100%**.

### Ringkasan cakupan cabang

| Unit | Fungsi | V(G) | Test | Edge tercakup | Cabang tercakup | % cabang |
|---|---|---|---|---|---|---|
| WB-1 | `proses_login()` | 5 | 8 | 13/13 | 8/8 | 100% |
| WB-2 | `pesan_blokir()` | 3 | 12 | 8/8 | 4/4 | 100% |
| WB-3a | `proses_pesanan_merchant()` | 5 | 9 | 14/14 | 8/8 | 100% |
| WB-3b | `periksa_alasan()` | 3 | 6 | 7/7 | 4/4 | 100% |
| WB-4a | `checkout()` | 9 | 8 | 24/24 | 16/16 | 100% |
| WB-4b | `hitung_total_harga()` | 2 | 4 | 4/4 | 2/2 | 100% |
| WB-5 | `kelola_ulasan()` | 5 | 7 | 13/13 | 8/8 | 100% |
| WB-6 | `verifikasi_laporan()` | 8 | 9 | 22/22 | 14/14 | 100% |

## 4. Daftar defect

| ID | Ditemukan oleh | Deskripsi | Perbaikan (commit) | Hasil uji ulang |
|---|---|---|---|---|
| DEF-01 | Log uji minggu 12 (server dengan `error_reporting=-1`); direproduksi dengan `php -r` sebelum perbaikan | `halaman_login(null)` memanggil `isset(LABEL_PERAN[$peran])` dengan `$peran = null` sehingga PHP 8.5 memberi *Deprecated: Using null as an array offset*. Terjadi setiap kali halaman multi-peran (`riwayat.php`, `laporan.php`) dibuka tanpa sesi atau sesi diputus. | `71fa7a9`: syarat menjadi `$peran !== null && isset(LABEL_PERAN[$peran])` (`includes/fungsi.php`) | Lulus. `halaman_login(null)` = `login.php` tanpa Deprecated. BB-12 dan BB-42 melewati jalur ini (riwayat.php → login.php), dan log PHP server kedua putaran **kosong**. Perbaikan di-commit sebelum putaran 1, jadi putaran 1 tidak memuat versi lama. |
| DEF-02 | BB-18 dan BB-20 (putaran 1, commit `71fa7a9`) | Langkah: merchant mengubah stok "Menu Stok" menjadi habis, lalu katalog `index.php` dibuka. Hasil salah: menu tetap tampil (dengan badge "Habis") karena `ambil_katalog()` tidak memfilter `status_stok`. Expected UC-05: katalog hanya menampilkan menu `disetujui` + `tersedia`. | `0eb1d5e`: tambah `m.status_stok = 'tersedia'` di `ambil_katalog()` (`includes/proses/menu.php`), hapus cabang badge "Habis" yang menjadi kode mati di `index.php` | BB-18 ✅ LULUS, BB-20 ✅ LULUS; regresi seluruh black box 48/48 dan white box 63/63 lulus. |

Tidak ada defect lain. Pengamatan yang **bukan** defect (perilaku sesuai kode/desain dan tidak bertentangan dengan expected):
- Checkout dengan keranjang kosong memberi pesan "Checkout gagal: ada menu yang habis." (WB-4a-P2). Tombol checkout memang tidak tampil saat keranjang kosong, jadi kasus ini hanya bisa dicapai lewat POST manual.
- `pesan_blokir()` membulatkan sisa waktu ke atas per menit: sisa 1, 59, dan 60 detik sama-sama tampil "0 jam 1 menit" (WB-2-B1/B59/B60).
- `sql_mode` MariaDB XAMPP tidak strict. Data tidak sah tetap ditolak oleh validasi PHP dan oleh constraint FK/CHECK, yang tetap berlaku di mode non-strict (WB-4a-P6, WB-4a-P8).

## 5. Ringkasan

| Jenis | Test case | Lulus | Gagal | % lulus |
|---|---|---|---|---|
| Black box fungsional | 44 | 44 | 0 | 100% |
| Keamanan | 3 | 3 | 0 | 100% |
| Kinerja | 1 | 1 | 0 | 100% |
| White box | 63 | 63 | 0 | 100% |
| **Total** | **111** | **111** | **0** | **100%** |

Satu test case black box bisa berisi beberapa cek. Contohnya BB-36 (20 ulangan konkurensi) dan BB-21 (4 nilai batas). Status LULUS berarti **semua** cek di dalamnya sesuai.

### Matriks keterlacakan UC → test case

| UC | Nama (ringkas) | Black box | White box | Jumlah |
|---|---|---|---|---|
| UC-01 | Registrasi akun | BB-01, BB-02, BB-03, BB-04, BB-05, BB-06, BB-07, BB-08, BB-09, BB-10 | - | 10 |
| UC-02 | Login per peran | BB-11, BB-12, BB-13 | WB-1, WB-2 (20 test) | 23 |
| UC-03 | Kelola menu (merchant) | BB-14, BB-15, BB-16, BB-17, BB-18 | - | 5 |
| UC-04 | Moderasi menu (admin) | BB-19 | - | 1 |
| UC-05 | Lihat katalog | BB-20 | - | 1 |
| UC-06 | Kelola keranjang | BB-21, BB-22 | - | 2 |
| UC-07 | Checkout pesanan | BB-23, BB-24, BB-25 | WB-4a (8 test) | 11 |
| UC-08 | Hitung total harga | BB-23 | WB-4a, WB-4b (12 test) | 13 |
| UC-09 | Lihat riwayat pesanan | BB-32 | - | 1 |
| UC-10 | Kelola pengantaran (driver) | BB-33, BB-34, BB-35, BB-36 | - | 4 |
| UC-11 | Lacak pengantaran | BB-37 | - | 1 |
| UC-12 | Beri rating & ulasan | BB-38, BB-39 | WB-5 (7 test) | 9 |
| UC-13 | Laporkan akun | BB-40, BB-41 | - | 2 |
| UC-14 | Verifikasi laporan | BB-42, BB-43 | WB-6 (9 test) | 11 |
| UC-15 | Sanksi suspend/ban | BB-42, BB-43 | WB-2, WB-6 (21 test) | 23 |
| UC-16 | Kelola akun (pulihkan/hapus) | BB-44 | - | 1 |
| UC-17 | Proses pesanan masuk (merchant) | BB-26, BB-27, BB-28, BB-29 | WB-3a, WB-3b (15 test) | 19 |
| UC-18 | Batalkan pesanan (pelanggan) | BB-30, BB-31 | WB-3b (6 test) | 8 |
| Keamanan | CSRF, kontrol akses, XSS | BB-45, BB-46, BB-47 | - | 3 |
| Kinerja | Waktu respons | BB-48 | - | 1 |

Semua UC-01 s/d UC-18 tercakup minimal 1 test case.

Nama UC di atas adalah ringkasan dari skenario uji. Nomor UC mengikuti rencana uji (UC-17 dan UC-18 sesuai catatan minggu 12).

## 6. Bukti data asli aman (`antarrasa_db`)

Skrip uji hanya menjalankan `SELECT COUNT(*)` pada `antarrasa_db`. Semua penulisan dilakukan di `antarrasa_uji`, yang dibuat dari `database/antarrasa.sql` dengan nama database diganti, lalu di-`DROP` setelah selesai.

| Tabel | Sebelum (2026-12-13 15:44:14) | Sesudah (2026-12-13 15:45:15) |
|---|---|---|
| `pengguna` | 6 | 6 |
| `menu` | 2 | 2 |
| `pesanan` | 10 | 10 |
| `detail_pesanan` | 14 | 14 |
| `laporan` | 2 | 2 |

Hasil: **sama persis**. `antarrasa_uji` sudah dihapus, server `php -S` dihentikan, dan folder sementara dihapus. Angka yang sama (pengguna 6, menu 2, pesanan 10, detail_pesanan 14, laporan 2) juga tercatat sebelum putaran 1, sebelum perbaikan apa pun.

## 7. Belum diuji / keterbatasan

- **Tampilan visual di browser**: tata letak, warna, modal Bootstrap, dan tampilan ponsel tidak dilihat. Pemeriksaan dilakukan lewat HTML dan isi DB saja.
- **JavaScript sisi klien**: GPS browser (`navigator.geolocation`), peta Leaflet/OpenStreetMap, validasi HTML5 (`required`, `maxlength`, `min/max`), dan dialog `confirm()` tidak dijalankan. Nilai lat/lng dikirim langsung lewat POST.
- **Apache vs `php -S`**: semua uji HTTP memakai server bawaan PHP, bukan Apache XAMPP. `uploads/menu/.htaccess` dan `tests/.htaccess` hanya berlaku di Apache sehingga tidak teruji. Header atau konfigurasi yang khusus Apache juga tidak teruji.
- **Konkurensi**: BB-36 menguji dua request paralel (dua proses `php -S`, 20 ulangan, semuanya tumpang tindih waktunya). Ini belum membuktikan perilaku di bawah beban tinggi atau lebih dari dua klien. Konkurensi pada aksi merchant dan batal pelanggan hanya diuji berurutan (BB-29, BB-31).
- **Kinerja**: BB-48 diukur dengan data uji kecil (puluhan pesanan) di mesin lokal. Waktu respons dengan ribuan pesanan belum diukur.
- **Cakupan white box** dihitung manual dari daftar edge berdasarkan jalur yang dideklarasikan tiap test. Jalur dipastikan lewat keluaran yang membedakannya (pesan, isi DB, sesi), bukan alat cakupan otomatis, karena Xdebug/PCOV tidak terpasang.
- **Sesi kedaluwarsa, unggah file paralel, nama file gambar berbahaya selain ekstensi/MIME**, dan migrasi `database/migrasi_minggu12.sql` tidak diuji ulang minggu ini.
- Jalur infeasible white box (1 di `checkout()`, 2 di `verifikasi_laporan()`) tidak bisa dijalankan. Alasannya dijelaskan di bagian 3.

