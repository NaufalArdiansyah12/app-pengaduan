# Product Requirements Document (PRD)

## Sistem Pengaduan Layanan Sekolah

| Informasi Dokumen | Keterangan |
| --- | --- |
| **Nama Aplikasi** | Sistem Pengaduan Layanan Sekolah |
| **Versi** | 1.0 (Proyek Asesmen Sumatif Akhir Semester Ganjil) |
| **Lingkungan** | Web Lokal (XAMPP / Laragon) |
| **Target Pengguna** | Pelapor, Petugas, Admin |
| **Database** | `pengaduan_sekolah` |

---

## 1. Ringkasan Eksekutif & Tujuan

**Sistem Pengaduan Layanan Sekolah** adalah aplikasi web sederhana yang dirancang untuk memfasilitasi pelaporan, pemrosesan, dan pemantauan pengaduan layanan di lingkungan sekolah secara terstruktur.

Tujuan utama pengembangan aplikasi ini:

* Menyediakan sarana pelaporan layanan sekolah berbasis web yang mudah digunakan.
* Menerapkan autentikasi **login multi-user** dengan pembatasan hak akses untuk tiga peran: **Pelapor**, **Petugas**, dan **Admin**.
* Mengelola data pengaduan, kategori, dan akun pengguna menggunakan **PHP Native** dan **MySQL/MariaDB**.
* Memastikan seluruh fitur inti dapat diuji, didemonstrasikan, dan didokumentasikan sesuai standar praktik.

---

## 2. Tech Stack & Lingkungan Pengembangan

Spesifikasi teknologi yang digunakan mengacu langsung pada ketentuan jobsheet:

* **Backend:** PHP Native (tanpa framework, menggunakan `mysqli` atau `PDO` dengan *prepared statements* dan PHP Session).
* **Database:** MySQL / MariaDB.
* **Frontend:** HTML5, CSS3, dan Bootstrap (opsional untuk mempercepat tata letak responsif).
* **Server Lokal:** XAMPP atau Laragon.
* **Editor & Alat Bantu:** Visual Studio Code, Browser Web, Draw.io (Flowchart), dan DrawSQL (ERD).

---

## 3. Peran Pengguna, Hak Akses & Batasan

Nilai peran (`role`) baku pada sistem dan database menggunakan huruf kecil: `pelapor`, `petugas`, dan `admin`.

### A. Pelapor (`pelapor`)

* **Hak Akses:**
  * Login dan logout menggunakan akun terdaftar.
  * Membuat dan mengirim pengaduan baru (memilih kategori, mengisi judul, dan isi pengaduan).
  * Menerima nomor pengaduan unik dan tanggal secara otomatis setelah laporan tersimpan.
  * Melihat daftar riwayat, halaman detail, dan memantau status pengaduan miliknya sendiri (`Baru`, `Diproses`, `Selesai`).
* **Batasan:**
  * Tidak memiliki fitur pendaftaran akun mandiri (*self-registration*); akun dibuat oleh Admin.
  * Tidak dapat melihat, mengubah, atau menghapus pengaduan milik pelapor lain.
  * Tidak dapat mengubah status pengaduan.
  * Tidak dapat mengakses halaman atau menu milik Petugas dan Admin.

### B. Petugas (`petugas`)

* **Hak Akses:**
  * Login dan logout menggunakan akun petugas.
  * Melihat daftar seluruh pengaduan yang masuk beserta detail lengkapnya (nomor pengaduan, pelapor, kategori, judul, isi, tanggal, dan status).
  * Memfilter/memantau pengaduan berdasarkan `status` atau kategori.
  * Memperbarui status pengaduan sesuai alur penanganan (`Baru` → `Diproses` → `Selesai`).
* **Batasan:**
  * Tidak dapat menambah, mengubah, atau menghapus akun pengguna.
  * Tidak dapat mengakses halaman manajemen akun milik Admin.

### C. Admin (`admin`)

* **Hak Akses:**
  * Login dan logout menggunakan akun admin.
  * Memantau ringkasan sistem di dashboard dan melihat daftar seluruh akun pengguna beserta perannya (`pelapor`, `petugas`, `admin`).
  * Menambah akun pengguna baru, mengubah data akun, dan menghapus akun pengguna.
  * Mengelola data kategori pengaduan *(opsional/pendukung)* apabila diaktifkan pada implementasi.
* **Batasan:**
  * Tidak dapat menghapus akun atau menurunkan `role` miliknya sendiri yang sedang aktif login.
  * Penghapusan akun yang masih memiliki data pengaduan pada tabel `complaints` ditolak dengan pesan informatif (menjaga integritas relasi data).
  * Dilarang membagikan kata sandi akun atau menyalahgunakan akun pengguna lain.

---

## 4. Kebutuhan Fungsional (Fitur Inti)

| ID | Modul | Deskripsi Kebutuhan | Role |
| --- | --- | --- | --- |
| **F-01** | **Autentikasi (Login/Logout)** | Pengguna memasukkan `username` dan `password`. Sistem memverifikasi ke tabel `users`, meregenerasi ID sesi, menyimpan status login (`user_id`, `nama`, `role`) di `$_SESSION`, dan mengarahkan ke dashboard sesuai `role`. Login ditolak jika kredensial salah. Logout menghancurkan sesi. | Semua Role |
| **F-02** | **Pembatasan Hak Akses** | Setiap halaman terproteksi wajib memeriksa sesi aktif dan `role`. Akses langsung ke URL milik role lain harus ditolak atau dialihkan ke halaman login/dashboard masing-masing. | Semua Role |
| **F-03** | **Tambah Pengaduan** | Pelapor memilih kategori, mengisi judul, dan isi pengaduan. Sistem memvalidasi input wajib, otomatis membuat `nomor_pengaduan` unik (misalnya format `PGD-YYYYMMDD-XXX`), mengisi `tanggal` saat ini, dan menetapkan status awal `Baru`. | Pelapor |
| **F-04** | **Pemantauan & Detail Pengaduan** | Pelapor melihat daftar dan detail pengaduan yang hanya dibuat oleh akunnya sendiri (`WHERE user_id = $_SESSION['user_id']`, serta validasi kepemilikan `id` dan `user_id` di halaman detail) beserta status terkininya. | Pelapor |
| **F-05** | **Proses, Filter & Ubah Status** | Petugas melihat daftar dan detail seluruh pengaduan masuk, dapat memfilter berdasarkan `status` atau `category_id`, dan mengubah statusnya (`Baru` → `Diproses` → `Selesai` atau status valid yang tersedia). Perubahan langsung terlihat oleh Pelapor. | Petugas |
| **F-06** | **Kelola Akun Pengguna** | Admin dapat memantau ringkasan sistem, melihat daftar pengguna, menambah akun baru (dengan `username` unik dan password ter-hash), mengubah data akun, dan menghapus akun (kecuali akun sendiri yang sedang login atau akun yang masih terkait pengaduan). | Admin |
| **F-07** | **Kelola Kategori *(Opsional)*** | Jika diaktifkan sebagai fitur pendukung, Admin dapat melihat, menambah, mengubah, dan menghapus data kategori pada tabel `categories` (dengan perlindungan terhadap kategori yang masih dipakai di `complaints`). | Admin |

---

## 5. Rancangan Database

Nama database: **`pengaduan_sekolah`**. Struktur tabel dan kolom mengikuti spesifikasi minimum pada jobsheet tanpa penambahan kolom baru:

| Nama Tabel | Kolom | Keterangan / Relasi |
| --- | --- | --- |
| **`users`** | `id`, `nama`, `username`, `password`, `role` | Primary Key: `id`. `username` unik. `role`: `admin`, `petugas`, `pelapor`. |
| **`categories`** | `id`, `nama_kategori` | Primary Key: `id`. Menyimpan daftar kategori pengaduan. |
| **`complaints`** | `id`, `nomor_pengaduan`, `user_id`, `category_id`, `judul`, `isi`, `tanggal`, `status` | Primary Key: `id`. Foreign Key: `user_id` → `users(id)`, `category_id` → `categories(id)`. `status`: `Baru`, `Diproses`, `Selesai`. |

**Data Awal (Seed Data):**

* Minimal 1 akun `admin`, 1 akun `petugas`, dan 1 akun `pelapor` (menggunakan data contoh/dummy).
* Beberapa data awal pada tabel `categories` (contoh: Sarana & Prasarana, Kebersihan, Layanan Akademik, Keamanan).

---

## 6. Struktur Proyek (Folder & File)

Struktur folder dibuat modular berdasarkan peran agar mudah dibaca, dirawat, dan diamankan pembatasan aksesnya (root folder dapat menyesuaikan direktori kerja `app-pengaduan/` atau `pengaduan_sekolah/`):

```text
app-pengaduan/                 # Root folder proyek (atau pengaduan_sekolah/)
├── config/
│   ├── koneksi.php            # Koneksi PHP ke MySQL (pengaduan_sekolah)
│   └── auth.php               # Fungsi cek login & pembatasan role (session)
├── auth/
│   ├── login.php              # Halaman form login & proses autentikasi
│   └── logout.php             # Proses hapus session & redirect ke login
├── pelapor/
│   ├── index.php              # Dashboard Pelapor & daftar pengaduan milik sendiri
│   ├── tambah.php             # Form & proses tambah pengaduan baru
│   └── detail.php             # Halaman detail pengaduan milik sendiri
├── petugas/
│   ├── index.php              # Dashboard Petugas, daftar & filter seluruh pengaduan
│   ├── detail.php             # Halaman detail pengaduan lengkap untuk Petugas
│   └── ubah_status.php        # Proses update status via POST (Baru / Diproses / Selesai)
├── admin/
│   ├── index.php              # Dashboard Admin (ringkasan sistem) & daftar akun pengguna
│   ├── tambah_user.php        # Form & proses tambah akun baru
│   ├── edit_user.php          # Form & proses ubah data akun
│   ├── hapus_user.php         # Proses hapus akun pengguna via POST
│   └── kategori.php           # (Opsional) Halaman kelola kategori pengaduan
├── assets/
│   └── css/
│       └── style.css          # Styling kustom (atau integrasi Bootstrap)
├── database/
│   └── pengaduan_sekolah.sql  # File ekspor database (.sql) untuk pengumpulan
└── index.php                  # Entry point (redirect ke auth/login.php atau dashboard)
```

---

## 7. Kebutuhan Non-Fungsional & Keamanan

* **Keamanan Password:** Password disimpan menggunakan fungsi `password_hash()` (kolom `password` harus cukup panjang, minimal `VARCHAR(255)`) dan diverifikasi dengan `password_verify()`.
* **Keamanan Query:** Menggunakan *prepared statements* (`mysqli_prepare` / `PDO::prepare`) untuk mencegah *SQL Injection*.
* **Pencegahan XSS:** Seluruh data input pengguna (`nama`, `judul`, `isi`, `nama_kategori`) yang ditampilkan kembali ke HTML wajib di-escape dengan `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
* **Isolasi Data & Pencegahan IDOR:** Query pada halaman Pelapor (`pelapor/index.php` dan `pelapor/detail.php`) wajib memfilter berdasarkan kombinasi `id` pengaduan dan `user_id` pengguna yang sedang login agar pengaduan tidak dapat dilihat atau diubah oleh pelapor lain.
* **Keamanan Aksi & Validasi Input:** Aksi perubahan dan penghapusan data (`ubah_status.php`, `hapus_user.php`, serta form tambah/edit) wajib diproses melalui metode `POST`, memvalidasi isian wajib tidak kosong, memeriksa keunikan `username`, serta memvalidasi nilai `role` dan `status` terhadap daftar nilai yang diizinkan.
* **Keamanan Sesi:** Menggunakan `session_regenerate_id(true)` saat login berhasil dan membersihkan seluruh data sesi (`session_unset()`, `session_destroy()`) saat logout.
* **Privasi Data:** Hanya menggunakan data uji/contoh selama praktik; tidak memasukkan data pribadi atau pengaduan nyata yang bersifat sensitif.

---

## 8. Kriteria Penerimaan & Skenario Pengujian (Job 5)

Aplikasi dinyatakan selesai dan siap didemonstrasikan apabila seluruh skenario pengujian berikut berhasil:

1. **Login & Logout Multi-User:** Akun valid berhasil masuk sesuai role (`admin`, `petugas`, `pelapor`), akun salah ditolak, dan logout mengakhiri sesi.
2. **Pembuatan Pengaduan:** Pelapor berhasil mengirim pengaduan dengan `nomor_pengaduan` unik dan `tanggal` tersimpan otomatis dengan status `Baru`.
3. **Pemantauan & Detail Pengaduan:** Pelapor dapat melihat daftar dan detail pengaduan miliknya sendiri beserta status terbarunya.
4. **Pemantauan, Filter & Pembaruan Status:** Petugas dapat melihat daftar/detail seluruh pengaduan, memfilter berdasarkan status atau kategori, dan berhasil mengubah status pengaduan (`Baru`, `Diproses`, `Selesai`).
5. **Manajemen Akun:** Admin berhasil menambah, mengubah, dan menghapus data akun pengguna (dengan penolakan yang aman saat mencoba menghapus akun sendiri atau akun yang masih memiliki relasi pengaduan).
6. **Pembatasan Hak Akses & Isolasi Data:** Pelapor dan Petugas ditolak saat mencoba membuka URL halaman role lain, serta Pelapor tidak dapat melihat detail pengaduan milik pelapor lain (termasuk melalui manipulasi ID pada URL).
