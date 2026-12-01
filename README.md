# Pengaduan Sterida — Sistem Pengaduan Layanan Sekolah

**Pengaduan Sterida** adalah aplikasi web untuk mencatat, memantau, dan menindaklanjuti pengaduan layanan maupun fasilitas sekolah. Aplikasi ini memiliki **3 peran pengguna** (**Pelapor**, **Petugas**, dan **Admin**) dengan tampilan serta hak akses yang berbeda untuk setiap peran.

---

## 1. Akun Demo untuk Login

Buka aplikasi di browser melalui `http://localhost/app-pengaduan/`, lalu masuk menggunakan salah satu akun berikut:

| Peran | Username | Password | Nama Akun | Kegunaan Utama |
| :--- | :--- | :--- | :--- | :--- |
| **Pelapor 1** | `pelapor1` | `pelapor123` | Siti Rahmawati | Mengirim pengaduan + foto, melihat timeline status, mengubah/menghapus laporan berstatus `Baru` |
| **Pelapor 2** | `pelapor2` | `pelapor123` | Andi Pratama | Akun pelapor kedua untuk menguji bahwa setiap pelapor hanya melihat laporannya sendiri |
| **Petugas** | `petugas` | `petugas123` | Budi Santoso | Meninjau laporan masuk, mengubah status (`Baru` → `Diproses` → `Selesai`), dan mencetak laporan |
| **Admin** | `admin` | `admin123` | Administrator Sekolah | Mengelola data user, mengelola kategori pengaduan, melihat grafik tren, dan mencetak laporan |

> **Tips Uji Coba Cepat:**
> 1. Masuk sebagai **`pelapor1`** (`pelapor123`) untuk mengirim laporan baru beserta foto.
> 2. Keluar, lalu masuk sebagai **`petugas`** (`petugas123`) untuk memproses laporan tersebut.
> 3. Masuk kembali sebagai **`pelapor1`** untuk melihat perubahan status pada timeline, atau masuk sebagai **`admin`** (`admin123`) untuk melihat statistik keseluruhan.

---

## 2. Cara Menjalankan Aplikasi (XAMPP / LAMPP)

1. **Nyalakan Apache & MySQL** di XAMPP / LAMPP Control Panel.
2. **Import Database:**
   - Buka **phpMyAdmin** (`http://localhost/phpmyadmin`).
   - Import file `database/pengaduan_sekolah.sql`.
   - *(Opsional)* Jika database `pengaduan_sekolah` sudah ada sebelumnya dan belum memiliki kolom `foto`, jalankan query ini di tab **SQL** phpMyAdmin:
     ```sql
     USE `pengaduan_sekolah`;
     ALTER TABLE `complaints`
     ADD COLUMN `foto` VARCHAR(255) NULL DEFAULT NULL AFTER `isi`;
     ```
3. **Cek Koneksi Database:** Sesuaikan pengaturan host, username, password, dan nama database (`pengaduan_sekolah`) di file `config/koneksi.php` jika berbeda dari default XAMPP.
4. **Izin Folder Upload (khusus Linux/LAMPP):** Pastikan folder `uploads/pengaduan/` bisa ditulisi web server:
   ```bash
   chmod 0777 uploads/pengaduan
   ```
5. **Akses Aplikasi:** Buka `http://localhost/app-pengaduan/` di browser.

---

## 3. Panduan Demo Fitur per Peran

### A. Panel Pelapor (`pelapor1` / `pelapor123`)

1. **Dashboard Pelapor (`pelapor/index.php`)**
   - Menampilkan kartu ringkasan status pengaduan pribadi (`Total`, `Baru`, `Diproses`, `Selesai`).
   - Menampilkan kartu **Status Laporan Terakhir** lengkap dengan timeline progres (`Baru` → `Diproses` → `Selesai`).
2. **Membuat Pengaduan Baru & Upload Foto (`pelapor/pengaduan.php`)**
   - Buka menu **Pengaduan Saya**, lalu klik tombol **+ Buat Pengaduan Baru**.
   - Pilih **Kategori Layanan**, isi **Judul Pengaduan**, dan tulis **Isi / Rincian Pengaduan**.
   - Pada kolom **Lampiran Foto (Opsional)**, seret & lepas (*drag and drop*) file gambar ke area upload atau klik untuk memilih file (`JPG`, `PNG`, `WEBP`, `GIF`, maksimal **3 MB**). Pratinjau foto akan langsung muncul.
   - Klik **Kirim Pengaduan**. Nomor laporan (contoh: `PGD-20261201-001`) dibuat otomatis dengan status `Baru`.
3. **Melihat Detail, Mengubah, dan Menghapus**
   - Klik **Detail** untuk membuka modal detail berisi informasi laporan, timeline 3 tahap, dan lampiran foto (klik foto untuk membuka ukuran penuh).
   - Laporan yang masih berstatus **`Baru`** dapat diubah (termasuk mengganti atau menghapus foto) maupun dihapus.
   - Laporan yang sudah berstatus **`Diproses`** atau **`Selesai`** tidak dapat diubah atau dihapus lagi oleh pelapor.

---

### B. Panel Petugas (`petugas` / `petugas123`)

1. **Dashboard Petugas (`petugas/index.php`)**
   - Menampilkan ringkasan antrean prioritas (*Menunggu Tindakan*, *Sedang Diproses*, *Masuk Hari Ini*, *Tuntas*).
   - Menampilkan daftar laporan yang perlu segera ditindaklanjuti dan laporan yang sedang ditangani.
2. **Kelola Pengaduan & Auto-Save Status (`petugas/kelola_pengaduan.php`)**
   - Gunakan tab status (`Semua`, `Baru`, `Diproses`, `Selesai`), filter kategori, atau kolom pencarian untuk menemukan laporan.
   - Pada kolom **Tindak Lanjut**, pilih status baru pada dropdown (`Baru` / `Diproses` / `Selesai`). Perubahan status akan **tersimpan otomatis** tanpa perlu menekan tombol simpan tambahan.
   - Klik **Detail** untuk membaca uraian lengkap dan melihat foto bukti dari pelapor.
3. **Laporan Petugas (`petugas/laporan.php`)**
   - Saring data berdasarkan status, kategori, dan rentang tanggal, lalu klik **Cetak Laporan** untuk mencetak atau menyimpan sebagai PDF.

---

### C. Panel Admin (`admin` / `admin123`)

1. **Dashboard Admin (`admin/index.php`)**
   - Menampilkan statistik keseluruhan sistem dan grafik tren laporan masuk vs selesai dengan pilihan rentang waktu (`7 Hari`, `30 Hari`, `12 Bulan`).
2. **Kelola User (`admin/kelola_user.php`)**
   - Tambah akun baru (`admin`, `petugas`, atau `pelapor`), ubah data/password akun, cari pengguna, atau hapus akun yang tidak memiliki riwayat pengaduan.
3. **Kelola Kategori (`admin/kategori.php`)**
   - Tambah, ubah, dan hapus kategori pengaduan. Kategori yang sedang digunakan oleh laporan tidak dapat dihapus demi menjaga keutuhan data.
4. **Laporan Keseluruhan (`admin/laporan.php`)**
   - Melihat rekap seluruh pengaduan dari semua pelapor, menyaring data, dan mencetak laporan resmi.

---

## 4. Pintasan Navigasi

- **`Ctrl + K` (atau `Cmd + K`):** Memfokuskan kursor ke kolom **Cari menu...** pada sidebar untuk mencari menu dengan cepat.
- **Pencarian Atas (Top Navbar):** Mencari laporan secara cepat sesuai peran yang sedang login.

---

## 5. Struktur Folder Proyek

```text
app-pengaduan/
├── admin/                  # Halaman khusus Admin (Dashboard, Kelola User, Kategori, Laporan)
├── assets/
│   ├── css/style.css       # Tampilan utama aplikasi
│   └── img/favicon.svg     # Ikon tab browser Pengaduan Sterida
├── auth/                   # Halaman login dan konfirmasi keluar
├── config/
│   ├── auth.php            # Fungsi autentikasi, layout, grafik, modal detail, dan upload foto
│   └── koneksi.php         # Konfigurasi koneksi PDO MySQL
├── database/
│   └── pengaduan_sekolah.sql # Struktur tabel dan data akun/contoh awal
├── pelapor/                # Halaman khusus Pelapor (Dashboard, Pengaduan Saya)
├── petugas/                # Halaman khusus Petugas (Dashboard, Kelola Pengaduan, Laporan)
├── uploads/pengaduan/      # Folder penyimpanan foto lampiran pengaduan
├── index.php               # Pengarah halaman awal sesuai status login & peran
└── README.md               # Dokumentasi dan panduan penggunaan aplikasi
```
