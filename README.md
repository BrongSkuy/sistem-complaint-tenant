# TenantCare — Sistem Informasi Complaint Tenant

Aplikasi web **Sistem Informasi Complaint Tenant (TenantCare)** untuk pengelolaan pengaduan penghuni gedung (apartemen, perkantoran, dan area komersial) berbasis **PHP 8+ Native Modular**, **6 Modul CRUD**, **4 Role Bawaan + Role Kustom**, dan **Database-Driven RBAC Dinamis**.

Dirancang dengan arsitektur **Dual-Driver** sehingga berjalan stabil di **Vercel Serverless + Turso (libSQL)** untuk hosting live sekaligus **100% kompatibel dengan XAMPP (Apache + MySQL PDO)** untuk pengujian lokal dan pengumpulan tugas akademik.

> **Identitas Proyek UAS Pemrograman Web II — Universitas Pamulang**
> - **Nama:** Muhammad Faiz Rabbani
> - **NIM:** `231011402539`
> - **Kelas:** `07TPLE001`
> - **Topik:** Rancangan Aplikasi Sistem Informasi Complaint Tenant
> - **Live Demo (Vercel + Turso):** https://sistem-complaint-tenant.vercel.app/

---

## Fitur Utama

1. **6 Modul CRUD Penuh (Create, Read, Update, Delete)**
   - **Tiket Complaint:** Pelaporan keluhan, nomor tiket otomatis (`CMP-YYYYMM-XXXX`), perhitungan target SLA (`due_at`), upload foto bukti sebelum & sesudah perbaikan (`complaint_media`), timeline progres, penugasan teknisi, serta rating 1–5 bintang.
   - **Unit Properti:** Pengelolaan unit gedung (Apartemen/Office/Retail), status hunian (`Occupied`, `Vacant`, `Maintenance`), dan penautan penghuni (Tenant).
   - **Kategori Keluhan & SLA:** Master kategori kerusakan beserta target jam SLA respons dan penyelesaian.
   - **Manajemen Pengguna (Users):** CRUD akun lintas peran, penetapan role, status aktif/nonaktif, dan reset password bcrypt.
   - **Manajemen Role & Matriks RBAC:** Pembuatan role kustom baru + pengaturan matriks izin granular (33 *permission* lintas 8 modul) berbasis database secara *real-time*.
   - **Pengumuman Gedung:** Publikasi jadwal pemeliharaan, utilitas, keamanan, dan informasi gedung pada dashboard.
2. **4 Role Default + Pengelolaan RBAC Dinamis**
   - `Super Admin`, `Building Manager`, `Teknisi`, `Tenant` (plus kemampuan tambah role kustom).
   - Perubahan hak akses langsung memengaruhi menu sidebar, tombol aksi, dan proteksi HTTP `403 Forbidden` di server beserta pencatatan **Audit Trail** (`activity_logs`).
3. **Laporan SLA, Cetak PDF & Export CSV**
   - Rekapitulasi kinerja penyelesaian keluhan per periode, persentase kepatuhan SLA, cetak bersih (`@media print`), dan unduh CSV.

---

## Akun Demo Siap Uji

Halaman login menyediakan tombol **Akun Demo Cepat** untuk mengisi kredensial otomatis:

| Role | Email Login | Password |
| :--- | :--- | :--- |
| **Super Admin** | `admin@tenantcare.id` | `Admin123!` |
| **Building Manager** | `manager@tenantcare.id` | `Manager123!` |
| **Teknisi** | `teknisi@tenantcare.id` | `Teknisi123!` |
| **Tenant (Penghuni)** | `tenant@tenantcare.id` | `Tenant123!` |

---

## Cara Menjalankan

### A. Mode Lokal (XAMPP / MySQL)
1. Letakkan folder proyek di `C:\xampp\htdocs\uas` (atau buat Directory Junction).
2. Jalankan **Apache** dan **MySQL** di XAMPP Control Panel.
3. Buka `http://localhost/phpmyadmin`, lalu **Import** file [`database/UAS_07TPLE001_231011402539_MUHAMMAD-FAIZ-RABBANI.sql`](database/UAS_07TPLE001_231011402539_MUHAMMAD-FAIZ-RABBANI.sql) (otomatis membuat database `db_complaint_tenant` beserta 12 tabel dan data demo).
4. Akses `http://localhost/uas/` di browser.

### B. Mode Cloud Live (Vercel + Turso)
1. Buat database di **Turso**, lalu salin `TURSO_DATABASE_URL` dan `TURSO_AUTH_TOKEN`.
2. Salin `.env.example` menjadi `.env`, isi kedua variabel Turso, lalu jalankan:
   ```bash
   php scripts/init_turso.php
   ```
3. Import repository ini di **Vercel**, tambahkan Environment Variables `TURSO_DATABASE_URL` dan `TURSO_AUTH_TOKEN` pada menu *Project Settings > Environment Variables*, lalu **Deploy**.
