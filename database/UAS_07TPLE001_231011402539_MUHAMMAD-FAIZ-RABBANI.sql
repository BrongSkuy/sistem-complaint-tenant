-- ============================================================================
-- UAS PEMROGRAMAN WEB II — UNIVERSITAS PAMULANG (UNPAM)
-- Aplikasi : TenantCare — Sistem Informasi Complaint Tenant
-- Mahasiswa: Muhammad Faiz Rabbani
-- NIM      : 231011402539
-- Kelas    : 07TPLE001
-- Dialek   : MySQL 8.0 / MariaDB (InnoDB, utf8mb4_unicode_ci)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `db_complaint_tenant`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE `db_complaint_tenant`;

DROP TABLE IF EXISTS `activity_logs`;
DROP TABLE IF EXISTS `announcements`;
DROP TABLE IF EXISTS `complaint_logs`;
DROP TABLE IF EXISTS `complaint_media`;
DROP TABLE IF EXISTS `complaints`;
DROP TABLE IF EXISTS `complaint_categories`;
DROP TABLE IF EXISTS `units`;
DROP TABLE IF EXISTS `user_sessions`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `role_permissions`;
DROP TABLE IF EXISTS `permissions`;
DROP TABLE IF EXISTS `roles`;

-- 1. Tabel Master Role (RBAC)
CREATE TABLE `roles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `slug` VARCHAR(60) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `is_system` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Master Permission (RBAC)
CREATE TABLE `permissions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `module` VARCHAR(60) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `slug` VARCHAR(80) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_permissions_slug` (`slug`),
  KEY `idx_permissions_module` (`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Pivot Role-Permission (RBAC)
CREATE TABLE `role_permissions` (
  `role_id` INT UNSIGNED NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Pengguna (Users)
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id` INT UNSIGNED NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `username` VARCHAR(60) NOT NULL,
  `email` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role_id`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Unit Properti / Tenant
CREATE TABLE `units` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `unit_code` VARCHAR(30) NOT NULL,
  `building_name` VARCHAR(100) NOT NULL,
  `floor` VARCHAR(30) NOT NULL,
  `unit_type` VARCHAR(60) NOT NULL,
  `area_sqm` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('occupied','vacant','maintenance') NOT NULL DEFAULT 'vacant',
  `tenant_user_id` INT UNSIGNED DEFAULT NULL,
  `notes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_units_code` (`unit_code`),
  KEY `idx_units_tenant` (`tenant_user_id`),
  CONSTRAINT `fk_units_tenant` FOREIGN KEY (`tenant_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel Kategori Keluhan & Target SLA
CREATE TABLE `complaint_categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(16) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `sla_response_hours` INT UNSIGNED NOT NULL DEFAULT 4,
  `sla_resolve_hours` INT UNSIGNED NOT NULL DEFAULT 24,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabel Transaksi Tiket Complaint
CREATE TABLE `complaints` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ticket_number` VARCHAR(30) NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `unit_id` INT UNSIGNED NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `assigned_to` INT UNSIGNED DEFAULT NULL,
  `title` VARCHAR(160) NOT NULL,
  `description` TEXT NOT NULL,
  `priority` ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
  `status` ENUM('open','assigned','in_progress','resolved','closed','rejected') NOT NULL DEFAULT 'open',
  `photo_before_id` INT UNSIGNED DEFAULT NULL,
  `photo_after_id` INT UNSIGNED DEFAULT NULL,
  `resolution_notes` TEXT DEFAULT NULL,
  `rating` TINYINT UNSIGNED DEFAULT NULL,
  `feedback_text` TEXT DEFAULT NULL,
  `due_at` DATETIME DEFAULT NULL,
  `resolved_at` DATETIME DEFAULT NULL,
  `closed_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_complaints_ticket` (`ticket_number`),
  KEY `idx_complaints_status` (`status`),
  KEY `idx_complaints_priority` (`priority`),
  KEY `idx_complaints_tenant` (`tenant_id`),
  KEY `idx_complaints_assigned` (`assigned_to`),
  CONSTRAINT `fk_complaints_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_complaints_unit` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_complaints_category` FOREIGN KEY (`category_id`) REFERENCES `complaint_categories` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_complaints_assigned` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tabel Media Bukti Foto Keluhan (Serverless-Ready Base64)
CREATE TABLE `complaint_media` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `complaint_id` INT UNSIGNED NOT NULL,
  `media_type` ENUM('before','after','comment') NOT NULL DEFAULT 'before',
  `original_name` VARCHAR(140) NOT NULL,
  `mime_type` VARCHAR(60) NOT NULL,
  `file_size` INT UNSIGNED NOT NULL DEFAULT 0,
  `file_data` LONGTEXT NOT NULL,
  `uploaded_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_media_complaint` (`complaint_id`),
  CONSTRAINT `fk_media_complaint` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_media_uploader` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Tabel Timeline Riwayat & Komentar Tiket
CREATE TABLE `complaint_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `complaint_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action_type` VARCHAR(40) NOT NULL,
  `old_status` VARCHAR(30) DEFAULT NULL,
  `new_status` VARCHAR(30) DEFAULT NULL,
  `note` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_clogs_complaint` (`complaint_id`),
  CONSTRAINT `fk_clogs_complaint` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_clogs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Tabel Pengumuman & Jadwal Maintenance Gedung
CREATE TABLE `announcements` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(160) NOT NULL,
  `content` TEXT NOT NULL,
  `category` ENUM('maintenance','utilities','security','general') NOT NULL DEFAULT 'general',
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `is_published` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_announcements_dates` (`start_date`, `end_date`),
  CONSTRAINT `fk_announcements_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Tabel Audit Log Aktivitas & Keamanan RBAC
CREATE TABLE `activity_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(50) NOT NULL,
  `module` VARCHAR(60) NOT NULL,
  `target_id` INT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(255) NOT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_alogs_created` (`created_at`),
  KEY `idx_alogs_module` (`module`),
  CONSTRAINT `fk_alogs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Tabel Penyimpanan Sesi Terpusat (Kompatibel Vercel Serverless & XAMPP)
CREATE TABLE `user_sessions` (
  `id` VARCHAR(128) NOT NULL,
  `payload` LONGTEXT NOT NULL,
  `last_activity` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sessions_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed tabel `roles`
INSERT INTO roles (id, name, slug, description, is_system, created_at, updated_at) VALUES (1, 'Super Admin', 'super_admin', 'Administrator utama dengan akses penuh seluruh modul termasuk pengelolaan RBAC.', 1, '2026-11-01 08:00:00', '2026-11-01 08:00:00');
INSERT INTO roles (id, name, slug, description, is_system, created_at, updated_at) VALUES (2, 'Building Manager', 'building_manager', 'Manajer pengelola gedung yang memverifikasi, menugaskan tiket, mengelola unit, pengumuman, dan laporan.', 1, '2026-11-01 08:00:00', '2026-11-01 08:00:00');
INSERT INTO roles (id, name, slug, description, is_system, created_at, updated_at) VALUES (3, 'Teknisi', 'technician', 'Tim engineering/teknisi lapangan yang menangani pengerjaan perbaikan dan unggah bukti selesai.', 1, '2026-11-01 08:00:00', '2026-11-01 08:00:00');
INSERT INTO roles (id, name, slug, description, is_system, created_at, updated_at) VALUES (4, 'Tenant', 'tenant', 'Penghuni/penyewa unit gedung yang melaporkan keluhan, memantau progres, dan memberi rating layanan.', 1, '2026-11-01 08:00:00', '2026-11-01 08:00:00');

-- Seed tabel `permissions`
INSERT INTO permissions (id, module, name, slug, description) VALUES (1, 'Dashboard', 'Lihat Dashboard & Statistik', 'dashboard.view', 'Mengakses halaman utama dashboard dan ringkasan KPI.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (2, 'Tiket Complaint', 'Lihat Semua Tiket Gedung', 'complaints.view_all', 'Melihat seluruh daftar tiket complaint dari semua unit.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (3, 'Tiket Complaint', 'Lihat Tiket Sendiri / Ditugaskan', 'complaints.view_own', 'Melihat tiket yang dibuat sendiri atau ditugaskan ke akun.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (4, 'Tiket Complaint', 'Buat Tiket Keluhan', 'complaints.create', 'Membuat laporan tiket keluhan tenant baru.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (5, 'Tiket Complaint', 'Ubah Tiket Keluhan', 'complaints.edit', 'Mengubah informasi tiket keluhan.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (6, 'Tiket Complaint', 'Hapus Tiket Keluhan', 'complaints.delete', 'Menghapus data tiket keluhan beserta lampiran.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (7, 'Tiket Complaint', 'Tugaskan Tiket ke Teknisi', 'complaints.assign', 'Menetapkan teknisi penanggung jawab atau menolak tiket.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (8, 'Tiket Complaint', 'Proses Pengerjaan & Bukti Selesai', 'complaints.process', 'Mengubah status pengerjaan (In Progress/Resolved) dan upload foto bukti.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (9, 'Tiket Complaint', 'Tutup Tiket & Beri Rating', 'complaints.close', 'Menutup tiket selesai dan memberikan ulasan/rating kepuasan.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (10, 'Unit Properti', 'Lihat Daftar Unit', 'units.view', 'Melihat data unit gedung dan status hunian.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (11, 'Unit Properti', 'Tambah Unit Properti', 'units.create', 'Menambahkan data unit properti baru.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (12, 'Unit Properti', 'Ubah Unit Properti', 'units.edit', 'Mengedit data unit properti dan penghuni terhubung.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (13, 'Unit Properti', 'Hapus Unit Properti', 'units.delete', 'Menghapus data unit properti.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (14, 'Kategori & SLA', 'Lihat Kategori Keluhan', 'categories.view', 'Melihat daftar kategori keluhan dan standar SLA.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (15, 'Kategori & SLA', 'Tambah Kategori Keluhan', 'categories.create', 'Menambahkan kategori keluhan dan SLA baru.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (16, 'Kategori & SLA', 'Ubah Kategori Keluhan', 'categories.edit', 'Mengubah kategori keluhan dan durasi target SLA.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (17, 'Kategori & SLA', 'Hapus Kategori Keluhan', 'categories.delete', 'Menghapus kategori keluhan.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (18, 'Pengguna', 'Lihat Daftar Pengguna', 'users.view', 'Melihat daftar seluruh akun pengguna sistem.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (19, 'Pengguna', 'Tambah Pengguna', 'users.create', 'Membuat akun pengguna baru dan menetapkan role.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (20, 'Pengguna', 'Ubah Pengguna', 'users.edit', 'Mengedit profil, role, atau status aktif pengguna.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (21, 'Pengguna', 'Hapus Pengguna', 'users.delete', 'Menghapus akun pengguna.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (22, 'Role & RBAC', 'Lihat Daftar Role', 'roles.view', 'Melihat daftar role yang terdaftar di sistem.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (23, 'Role & RBAC', 'Tambah Role Baru', 'roles.create', 'Menambahkan role kustom baru.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (24, 'Role & RBAC', 'Ubah Role', 'roles.edit', 'Mengubah nama dan deskripsi role.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (25, 'Role & RBAC', 'Hapus Role Kustom', 'roles.delete', 'Menghapus role kustom non-sistem.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (26, 'Role & RBAC', 'Kelola Matriks Hak Akses (RBAC)', 'roles.manage_permissions', 'Mengatur centang hak akses (permission) untuk setiap role secara dinamis.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (27, 'Pengumuman', 'Lihat Pengumuman Gedung', 'announcements.view', 'Membaca pengumuman dan jadwal pemeliharaan gedung.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (28, 'Pengumuman', 'Buat Pengumuman', 'announcements.create', 'Mempublikasikan pengumuman gedung baru.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (29, 'Pengumuman', 'Ubah Pengumuman', 'announcements.edit', 'Mengubah isi dan periode pengumuman gedung.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (30, 'Pengumuman', 'Hapus Pengumuman', 'announcements.delete', 'Menghapus pengumuman gedung.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (31, 'Laporan & Audit', 'Lihat Laporan Rekapitulasi', 'reports.view', 'Mengakses laporan statistik SLA dan rekap complaint.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (32, 'Laporan & Audit', 'Cetak & Export CSV Laporan', 'reports.export', 'Mencetak laporan PDF dan mengekspor data CSV.');
INSERT INTO permissions (id, module, name, slug, description) VALUES (33, 'Laporan & Audit', 'Lihat Audit Trail Aktivitas', 'activity_logs.view', 'Melihat log aktivitas pengguna dan audit akses RBAC.');

-- Seed tabel `role_permissions`
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 1);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 2);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 3);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 4);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 5);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 6);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 7);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 8);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 9);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 10);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 11);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 12);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 13);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 14);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 15);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 16);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 17);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 18);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 19);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 20);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 21);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 22);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 23);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 24);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 25);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 26);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 27);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 28);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 29);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 30);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 31);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 32);
INSERT INTO role_permissions (role_id, permission_id) VALUES (1, 33);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 1);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 2);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 3);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 4);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 5);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 6);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 7);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 8);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 9);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 10);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 11);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 12);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 14);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 15);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 16);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 18);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 27);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 28);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 29);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 30);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 31);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 32);
INSERT INTO role_permissions (role_id, permission_id) VALUES (2, 33);
INSERT INTO role_permissions (role_id, permission_id) VALUES (3, 1);
INSERT INTO role_permissions (role_id, permission_id) VALUES (3, 3);
INSERT INTO role_permissions (role_id, permission_id) VALUES (3, 8);
INSERT INTO role_permissions (role_id, permission_id) VALUES (3, 10);
INSERT INTO role_permissions (role_id, permission_id) VALUES (3, 14);
INSERT INTO role_permissions (role_id, permission_id) VALUES (3, 27);
INSERT INTO role_permissions (role_id, permission_id) VALUES (4, 1);
INSERT INTO role_permissions (role_id, permission_id) VALUES (4, 3);
INSERT INTO role_permissions (role_id, permission_id) VALUES (4, 4);
INSERT INTO role_permissions (role_id, permission_id) VALUES (4, 5);
INSERT INTO role_permissions (role_id, permission_id) VALUES (4, 9);
INSERT INTO role_permissions (role_id, permission_id) VALUES (4, 27);

-- Seed tabel `users`
INSERT INTO users (id, role_id, full_name, username, email, phone, password_hash, is_active, last_login_at, created_at, updated_at) VALUES (1, 1, 'Muhammad Faiz Rabbani', 'admin', 'admin@tenantcare.id', '0812-8001-2539', '$2y$10$ErCSjjd4q9nI5RA8ltv8huqrK6fhNlQAe1hePVWyfGlzFS7buPd0m', 1, '2026-11-22 08:30:00', '2026-11-01 08:00:00', '2026-11-22 08:30:00');
INSERT INTO users (id, role_id, full_name, username, email, phone, password_hash, is_active, last_login_at, created_at, updated_at) VALUES (2, 2, 'Siti Rahmawati', 'manager', 'manager@tenantcare.id', '0812-8002-1102', '$2y$10$TtobAJQoJYVr5lrJwgNLQ.anMc5FTb0f9u1XwkAxPP43MnmcupLhG', 1, '2026-11-22 09:00:00', '2026-11-01 08:15:00', '2026-11-22 09:00:00');
INSERT INTO users (id, role_id, full_name, username, email, phone, password_hash, is_active, last_login_at, created_at, updated_at) VALUES (3, 3, 'Budi Santoso', 'teknisi', 'teknisi@tenantcare.id', '0813-8003-2203', '$2y$10$yhUuXeiM/YDrSguuXdpwQ.lWThgzxxODKQmr1qRLQXqsmzBdKGR4a', 1, '2026-11-22 09:15:00', '2026-11-01 08:20:00', '2026-11-22 09:15:00');
INSERT INTO users (id, role_id, full_name, username, email, phone, password_hash, is_active, last_login_at, created_at, updated_at) VALUES (4, 3, 'Dedi Kurniawan', 'dedi_eng', 'dedi@tenantcare.id', '0813-8004-2204', '$2y$10$yhUuXeiM/YDrSguuXdpwQ.lWThgzxxODKQmr1qRLQXqsmzBdKGR4a', 1, '2026-11-21 16:40:00', '2026-11-01 08:25:00', '2026-11-21 16:40:00');
INSERT INTO users (id, role_id, full_name, username, email, phone, password_hash, is_active, last_login_at, created_at, updated_at) VALUES (5, 4, 'Andi Pratama', 'tenant', 'tenant@tenantcare.id', '0857-9001-3305', '$2y$10$GTfc9EUFy2oxxeA7bDzGo.8lzAEYZkb59w0htWn.x8EsOnv4N49Xa', 1, '2026-11-22 10:05:00', '2026-11-02 09:00:00', '2026-11-22 10:05:00');
INSERT INTO users (id, role_id, full_name, username, email, phone, password_hash, is_active, last_login_at, created_at, updated_at) VALUES (6, 4, 'Rina Kusuma', 'rina_tnt', 'rina@tenantcare.id', '0857-9002-3306', '$2y$10$GTfc9EUFy2oxxeA7bDzGo.8lzAEYZkb59w0htWn.x8EsOnv4N49Xa', 1, '2026-11-21 14:20:00', '2026-11-02 09:30:00', '2026-11-21 14:20:00');
INSERT INTO users (id, role_id, full_name, username, email, phone, password_hash, is_active, last_login_at, created_at, updated_at) VALUES (7, 4, 'Hendra Wijaya', 'hendra', 'hendra@tenantcare.id', '0858-9003-3307', '$2y$10$GTfc9EUFy2oxxeA7bDzGo.8lzAEYZkb59w0htWn.x8EsOnv4N49Xa', 1, '2026-11-20 11:10:00', '2026-11-03 10:00:00', '2026-11-20 11:10:00');

-- Seed tabel `units`
INSERT INTO units (id, unit_code, building_name, floor, unit_type, area_sqm, status, tenant_user_id, notes, created_at, updated_at) VALUES (1, 'TWR-A-101', 'Tower A (Residential)', 'Lantai 1', 'Apartemen 2BR', 54.0, 'occupied', 5, 'Unit sudut dekat lift utama, AC split 2 unit.', '2026-11-01 09:00:00', '2026-11-01 09:00:00');
INSERT INTO units (id, unit_code, building_name, floor, unit_type, area_sqm, status, tenant_user_id, notes, created_at, updated_at) VALUES (2, 'TWR-A-205', 'Tower A (Residential)', 'Lantai 2', 'Apartemen 1BR', 36.5, 'occupied', 6, 'Menghadap taman selatan, terpasang water heater.', '2026-11-01 09:05:00', '2026-11-01 09:05:00');
INSERT INTO units (id, unit_code, building_name, floor, unit_type, area_sqm, status, tenant_user_id, notes, created_at, updated_at) VALUES (3, 'TWR-A-308', 'Tower A (Residential)', 'Lantai 3', 'Studio', 28.0, 'vacant', NULL, 'Siap huni, renovasi cat baru selesai Oktober 2026.', '2026-11-01 09:10:00', '2026-11-01 09:10:00');
INSERT INTO units (id, unit_code, building_name, floor, unit_type, area_sqm, status, tenant_user_id, notes, created_at, updated_at) VALUES (4, 'TWR-B-102', 'Tower B (Commercial)', 'Lantai 1', 'Retail / Kios', 48.0, 'occupied', 5, 'Unit komersial kedai kopi & co-working.', '2026-11-01 09:15:00', '2026-11-01 09:15:00');
INSERT INTO units (id, unit_code, building_name, floor, unit_type, area_sqm, status, tenant_user_id, notes, created_at, updated_at) VALUES (5, 'TWR-B-302', 'Tower B (Commercial)', 'Lantai 3', 'Office Suite', 85.0, 'occupied', 7, 'Kantor konsultan IT, daya listrik 6600 VA.', '2026-11-01 09:20:00', '2026-11-01 09:20:00');
INSERT INTO units (id, unit_code, building_name, floor, unit_type, area_sqm, status, tenant_user_id, notes, created_at, updated_at) VALUES (6, 'TWR-B-405', 'Tower B (Commercial)', 'Lantai 4', 'Office Suite', 92.5, 'maintenance', NULL, 'Sedang pengecekan ulang panel MCB dan plafon.', '2026-11-01 09:25:00', '2026-11-18 11:00:00');
INSERT INTO units (id, unit_code, building_name, floor, unit_type, area_sqm, status, tenant_user_id, notes, created_at, updated_at) VALUES (7, 'TWR-A-502', 'Tower A (Residential)', 'Lantai 5', 'Apartemen 3BR', 78.0, 'occupied', 6, 'Unit keluarga besar dengan balkon luas.', '2026-11-01 09:30:00', '2026-11-01 09:30:00');
INSERT INTO units (id, unit_code, building_name, floor, unit_type, area_sqm, status, tenant_user_id, notes, created_at, updated_at) VALUES (8, 'TWR-B-201', 'Tower B (Commercial)', 'Lantai 2', 'Retail / Kios', 42.0, 'vacant', NULL, 'Lokasi strategis dekat eskalator lantai 2.', '2026-11-01 09:35:00', '2026-11-01 09:35:00');

-- Seed tabel `complaint_categories`
INSERT INTO complaint_categories (id, code, name, description, sla_response_hours, sla_resolve_hours, is_active, created_at, updated_at) VALUES (1, 'ELC', 'Kelistrikan & ME', 'Gangguan panel MCB, stop kontak, lampu koridor/unit, dan instalasi listrik.', 2, 12, 1, '2026-11-01 08:30:00', '2026-11-01 08:30:00');
INSERT INTO complaint_categories (id, code, name, description, sla_response_hours, sla_resolve_hours, is_active, created_at, updated_at) VALUES (2, 'PLB', 'Plumbing & Kebocoran Air', 'Pipa bocor, saluran mampet, tekanan air rendah, dan rembesan plafon.', 2, 18, 1, '2026-11-01 08:30:00', '2026-11-01 08:30:00');
INSERT INTO complaint_categories (id, code, name, description, sla_response_hours, sla_resolve_hours, is_active, created_at, updated_at) VALUES (3, 'HVC', 'AC & Tata Udara (HVAC)', 'AC tidak dingin, unit indoor menetes air, bising, atau masalah ducting.', 4, 24, 1, '2026-11-01 08:30:00', '2026-11-01 08:30:00');
INSERT INTO complaint_categories (id, code, name, description, sla_response_hours, sla_resolve_hours, is_active, created_at, updated_at) VALUES (4, 'CLN', 'Kebersihan & Housekeeping', 'Kebersihan koridor, pengelolaan sampah lantai, bau saluran, dan pest control.', 4, 12, 1, '2026-11-01 08:30:00', '2026-11-01 08:30:00');
INSERT INTO complaint_categories (id, code, name, description, sla_response_hours, sla_resolve_hours, is_active, created_at, updated_at) VALUES (5, 'SEC', 'Keamanan & Kartu Akses', 'Kendala akses lift, smart door lock, CCTV lorong, dan keamanan parkir.', 1, 8, 1, '2026-11-01 08:30:00', '2026-11-01 08:30:00');
INSERT INTO complaint_categories (id, code, name, description, sla_response_hours, sla_resolve_hours, is_active, created_at, updated_at) VALUES (6, 'STR', 'Struktur & Bangunan', 'Retak dinding, engsel pintu/jendela, keramik lepas, dan perbaikan plafon.', 6, 48, 1, '2026-11-01 08:30:00', '2026-11-01 08:30:00');

-- Seed tabel `complaints`
INSERT INTO complaints (id, ticket_number, tenant_id, unit_id, category_id, assigned_to, title, description, priority, status, photo_before_id, photo_after_id, resolution_notes, rating, feedback_text, due_at, resolved_at, closed_at, created_at, updated_at) VALUES (1, 'CMP-202611-0001', 5, 1, 3, 3, 'AC Ruang Tamu Menetes Air ke Lantai', 'Sejak kemarin malam unit indoor AC di ruang tamu meneteskan air cukup deras sehingga membasahi area sofa dan stop kontak di bawahnya.', 'high', 'closed', 1, 2, 'Pipa drainase yang tersumbat lendir telah dibersihkan dengan vacuum pump, filter dicuci, dan tekanan freon dicek normal (135 PSI).', 5, 'Penanganan sangat cepat dan teknisi Pak Budi ramah serta membersihkan sisa air dengan rapi.', '2026-11-12 09:00:00', '2026-11-11 15:20:00', '2026-11-11 18:00:00', '2026-11-11 09:00:00', '2026-11-11 18:00:00');
INSERT INTO complaints (id, ticket_number, tenant_id, unit_id, category_id, assigned_to, title, description, priority, status, photo_before_id, photo_after_id, resolution_notes, rating, feedback_text, due_at, resolved_at, closed_at, created_at, updated_at) VALUES (2, 'CMP-202611-0002', 6, 2, 2, 4, 'Keran Wastafel Kamar Mandi Bocor Halus', 'Terdapat rembesan air terus-menerus pada sambungan fleksibel di bawah wastafel kamar mandi utama.', 'medium', 'closed', NULL, NULL, 'Selang fleksibel dan seal karet telah diganti dengan komponen baru serta diuji tekanan selama 30 menit tanpa rembesan.', 4, 'Sudah tidak bocor lagi, terima kasih tim engineering.', '2026-11-14 04:30:00', '2026-11-13 16:15:00', '2026-11-13 20:00:00', '2026-11-13 10:30:00', '2026-11-13 20:00:00');
INSERT INTO complaints (id, ticket_number, tenant_id, unit_id, category_id, assigned_to, title, description, priority, status, photo_before_id, photo_after_id, resolution_notes, rating, feedback_text, due_at, resolved_at, closed_at, created_at, updated_at) VALUES (3, 'CMP-202611-0003', 7, 5, 1, 3, 'MCB Jalur Ruang Meeting Sering Trip', 'Setiap kali proyektor dan AC ruang meeting dinyalakan bersamaan, MCB grup 2 langsung turun. Mengganggu jadwal rapat klien.', 'urgent', 'resolved', NULL, NULL, 'Ditemukan konektor terminal MCB 16A longgar dan mulai panas. Sudah dilakukan penggantian MCB Schneider 20A sesuai kapasitas kabel dan balancing beban.', NULL, NULL, '2026-11-19 21:00:00', '2026-11-19 15:45:00', NULL, '2026-11-19 09:00:00', '2026-11-19 15:45:00');
INSERT INTO complaints (id, ticket_number, tenant_id, unit_id, category_id, assigned_to, title, description, priority, status, photo_before_id, photo_after_id, resolution_notes, rating, feedback_text, due_at, resolved_at, closed_at, created_at, updated_at) VALUES (4, 'CMP-202611-0004', 5, 4, 2, 4, 'Saluran Pembuangan Pantry Kios Meluap', 'Air pembuangan sink pantry di kios TWR-B-102 sangat lambat turun dan menimbulkan bau tidak sedap saat jam operasional siang.', 'high', 'in_progress', NULL, NULL, 'Tim sedang melakukan pembersihan grease trap dan flushing jalur pipa utama menggunakan spiral cable.', NULL, NULL, '2026-12-08 18:00:00', NULL, NULL, '2026-11-26 10:00:00', '2026-11-26 14:30:00');
INSERT INTO complaints (id, ticket_number, tenant_id, unit_id, category_id, assigned_to, title, description, priority, status, photo_before_id, photo_after_id, resolution_notes, rating, feedback_text, due_at, resolved_at, closed_at, created_at, updated_at) VALUES (5, 'CMP-202611-0005', 6, 7, 5, 3, 'Kartu Akses Lift Lantai 5 Tidak Terbaca', 'Dua kartu akses milik penghuni unit TWR-A-502 gagal men-tap tombol lantai 5 pada lift penumpang B.', 'high', 'assigned', NULL, NULL, NULL, NULL, NULL, '2026-11-25 23:30:00', NULL, NULL, '2026-11-25 15:30:00', '2026-11-25 16:10:00');
INSERT INTO complaints (id, ticket_number, tenant_id, unit_id, category_id, assigned_to, title, description, priority, status, photo_before_id, photo_after_id, resolution_notes, rating, feedback_text, due_at, resolved_at, closed_at, created_at, updated_at) VALUES (6, 'CMP-202611-0006', 5, 1, 1, NULL, 'Lampu Downlight Koridor Depan Unit Berkedip', 'Dua buah lampu LED downlight tepat di depan pintu unit TWR-A-101 berkedip sejak kemarin sore dan cukup gelap di malam hari.', 'medium', 'open', NULL, NULL, NULL, NULL, NULL, '2026-12-10 18:00:00', NULL, NULL, '2026-11-26 17:00:00', '2026-11-26 17:00:00');
INSERT INTO complaints (id, ticket_number, tenant_id, unit_id, category_id, assigned_to, title, description, priority, status, photo_before_id, photo_after_id, resolution_notes, rating, feedback_text, due_at, resolved_at, closed_at, created_at, updated_at) VALUES (7, 'CMP-202611-0007', 7, 5, 3, 4, 'Suhu AC Central Area Kerja Kurang Dingin', 'Sejak pagi ini hembusan udara AC central di sisi barat kantor terasa hangat sekitar 27 derajat Celcius.', 'medium', 'in_progress', NULL, NULL, 'Pengecekan aktuator valve chilled water sedang berlangsung di ruang AHU lantai 3.', NULL, NULL, '2026-12-09 18:00:00', NULL, NULL, '2026-11-26 11:00:00', '2026-11-26 13:20:00');
INSERT INTO complaints (id, ticket_number, tenant_id, unit_id, category_id, assigned_to, title, description, priority, status, photo_before_id, photo_after_id, resolution_notes, rating, feedback_text, due_at, resolved_at, closed_at, created_at, updated_at) VALUES (8, 'CMP-202611-0008', 6, 2, 4, 3, 'Area Ruang Sampah Lantai 2 Perlu Disinfeksi', 'Mohon penjadwalan penyemprotan disinfektan pada ruang tempat sampah sementara lantai 2 karena mulai muncul bau menyengat.', 'low', 'resolved', NULL, NULL, 'Tim housekeeping telah melakukan pencucian lantai, penggantian kantong limbah, dan penyemprotan cairan disinfektan.', NULL, NULL, '2026-11-24 20:00:00', '2026-11-24 14:00:00', NULL, '2026-11-24 08:00:00', '2026-11-24 14:00:00');
INSERT INTO complaints (id, ticket_number, tenant_id, unit_id, category_id, assigned_to, title, description, priority, status, photo_before_id, photo_after_id, resolution_notes, rating, feedback_text, due_at, resolved_at, closed_at, created_at, updated_at) VALUES (9, 'CMP-202611-0009', 5, 1, 6, NULL, 'Engsel Pintu Balkon Longgar & Berdecit', 'Engsel bawah pintu kaca balkon mulai longgar sehingga pintu agak susah dikunci rapat saat angin kencang.', 'low', 'open', NULL, NULL, NULL, NULL, NULL, '2026-12-12 18:00:00', NULL, NULL, '2026-11-26 16:00:00', '2026-11-26 16:00:00');
INSERT INTO complaints (id, ticket_number, tenant_id, unit_id, category_id, assigned_to, title, description, priority, status, photo_before_id, photo_after_id, resolution_notes, rating, feedback_text, due_at, resolved_at, closed_at, created_at, updated_at) VALUES (10, 'CMP-202611-0010', 7, 5, 5, NULL, 'Permintaan Tambahan Slot Parkir VIP Gratis', 'Mengajukan penambahan 3 kartu parkir VIP tanpa biaya tambahan di luar kontrak sewa kantor.', 'low', 'rejected', NULL, NULL, 'Pengajuan penambahan slot parkir di luar fasilitas kontrak dikelola oleh Divisi Leasing/Marketing, bukan tiket gangguan teknis.', NULL, NULL, '2026-11-18 19:00:00', NULL, '2026-11-18 13:30:00', '2026-11-18 11:00:00', '2026-11-18 13:30:00');

-- Seed tabel `complaint_media`
INSERT INTO complaint_media (id, complaint_id, media_type, original_name, mime_type, file_size, file_data, uploaded_by, created_at) VALUES (1, 1, 'before', 'bukti_ac_bocor_sebelum.png', 'image/png', 3531, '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', 5, '2026-11-11 09:00:00');
INSERT INTO complaint_media (id, complaint_id, media_type, original_name, mime_type, file_size, file_data, uploaded_by, created_at) VALUES (2, 1, 'after', 'bukti_ac_selesai_sesudah.png', 'image/png', 3527, 'iVBORw0KGgoAAAANSUhEUgAAAeAAAAEsCAMAAAAsIJBoAAAAYFBMVEX////9/f36+vv4+vz3+vr19/j09fbx9fnu9vXv8PLe4uXR1dvL1eHD3dvGzNK7wMimrbeZo7KUo7iXn6uBmqV9jpt0gJBtfJJxeYZNeoUPdm5bZndNV2g7Q1QbIzUPFypIv2Y4AAANIklEQVR42u2diXbyOBJGTVg6sieWaS84kU3e/y2nSosXskz/E/oEkvsdMKVySXJ0rcUETPaKfrQymgDACMAIwAjACMAIwAjAAEYARgBGAEYARgBGAAYwAjACMAIwAjACMPo+wIZmvQPAriw3Zek+zNi9vvZFac8fAd6XZTGskXevYx93ld1UCmfFt/Vg83k3HYTuYD/KJ5sxX5dk3pZrAPy9gM+VLUex2rJwr2NZdMluN9bKjtc6eas+xs6AX3O/Nfo4F6NkmXe9nq10f3H51+SMZdVlOS4rk5jKrKpHVwJ8HAWNDKqddsd6OOfJlp15GJ6jd0ixM+BhmAHbIRppf+VeXSVmeI3OWJa47LIyjdmtq0fXAZzLdCnNuTv7Xtg3h2TLwwTAwXuYYuc5OPZY2WWO/esMWOfgUU6Pcx5OE+UWu7Uvay+GWVamp9J+XT26DmCFOHhG2gv78yHZ8vDjcRW9c+xiDjYafN4p0uPrRQ9+F/BUwzlfVmY84FX16DqAZXDUdZSJ7Tw+JFsa2sncqaNs8sbYmaIM2Pn42u/DyRG68sUQfVgP0aGs3SCuZWVWYvbr6tGVFlmyBBpTq7aFNHtqYWslbavz7I2x0zisqzBX2CYssgS1fbPIEldaZOm43cSyKl1/LSobZddF9eiO3+h4k78ahTGsfi7gsQzXZIj3ohGAAYwAjACMAIwAjACMAAxgBGAEYARgBGAEYARgBGAAIwAjACMAIwAjAKP3AL+gHy0AAxgBGAEYARj9G4C36EcLwABGAEYARgBGAEYARgAGMAIwAjACMAIwAjACMIARgNFPAvwfdF8CMIAvAGfofgRgAAMYwAjACMAIwAjACMAABjCAEYARgBGA0TcDvp17EiAAAxjAAAYwgAEMYAADGMAABjCAAXxNwLunp6fmpcmf8ualfXraSCokRM+yL0UE+/HFP4Pr5aXZhnTcAPgGAT8GkrJ5eg7JOZELQhvZzfZjyKSEn6oGwPcA2OP0YB+XCSPWc2Q32xGwRjw9lwC+B8DmJW0fl4nG2OfEbrYfJ6Ztox0bwDc/Bz9/AFiw5n+HiGgvAZsXmz9Jx9b9TzsA3+EQHSbl0Dlnex6iJea5ogff7yLL+MRj6tGK9PnlFBfTT88CVxdfAL59wC/TldHjMvHsB2cdgv+Odth6V/uiS2jhDGDe6AAwgBGAAQxgAAMYwAAGMIABDGAAAxjAAOa7SQAGMIARgBGAEYARgAEMYAADGMAIwAjACMAIwAjAAAYwgBGAEYDR7QMuhmHIs7Ns62SLV57iGisxj6/Gp9NG3GWMn+zRznHyyEcTk0PKloW8IVmNoxYdsztxuvOqJnQ9wGOeVS4262wHUIdBMAxdtQIs58QY4ye7OM9x52wv2GJysGvAPmmFv5FzImYfN9lm1KC5JnQ9wOc8eygTsMkOgLX990PuLgDLcwK88fZmEXfO3DFLSTusAIfkIPyzckjZXZkV/Tlb1oSuB7g691Mvm+0I+OGcVXU2PqwB22EGbH2Pt3aOO9e9FhWTg10CDsnzXuz9OWWv2qytztmyJnTFRZapxtbPqWWyZ8BCwY3j2fr9Q5qD45yts+94Nrp9HVKcBIx+Uo3JeDK0Otin5AQ4ZDdDNpjznAVdE7BRrHHITfZGe653lYMMvpntL4boxbZpwxw8xwmwOpuTg132YJ9cDNE++5CrvawJXQ+wzLtp0RRtGUbj1CkroVLG2/34MeDChWXzHHfO8nMxJ8thBViTy0WWZm9dI9tlTeh6Q7Qdh6HwQ24X7dwPwvEySRe22VC8AezjdWU0btQu5jh/GdTP2daAffIYL5NC9qx4lQOYapJ9HWR5owPAAAYwAjACMAIwAjACMIABDGAAAxgBGAEYAfjPlVcHAP8h4KHrujy3b8t2i3a1nx6F8wHuHR6z272HS6tWo3qnznfVV7v/r6Hc7wUsf3ref61N3GfxnwDu88uq3L/F6XcDlqdsXd11Ju/8v+pN2zXqaqrgUPvY9WXmk1Xfl4em64pFZMwf3ZJRg+Z8Ypk+j4UFTwCs1VdDl/JdRq1z2KHbS9EhWGpuzVxYMKKzqeTpbOOqbPoDfjHgotOtflKnrYuDtkVj9TNT+uGp4NDd0lYuJN0+bxpp4X6OTPmjWzJq0Jwvcw/CJBQWPTJyuL4bWn8MMd+bqIsczhcdglupr5l3BSM69XPZhZGHm/+AXzwH6zkvxkP24Pb2qN8+cA/ZRgFvsuDQ3bK8GUKyaYvMyfzpNlNkyh/dklGD5nzSv2U+DoVFj3zUstpkkVvM9ybqIofzxxSCndY37wpGdG58nIbOf8BvHqJTyz24zpoI+CE0S3C40IouJou2UbDFKtLnj24tVILmfNnQ16mwIdXqT5AIOOR7E3WZIzx8cGSZdg2pnAcXp53wmP4AAJcyurlDri3Vhg9Wagt5h5vmakkeus3OSUTZrSJ9/uh2mQ+a8wnMzs6FhVr7IsHZpHyXURc5QnkhWGtuV7syt3a6dQm/HbBrZKyu+lY6QWa67hhaKDgmUD4p6ydr4iXOHOnzR7fPKN+SWADOjCumwkKtepnkF/BtO+W7iLrIEcoLwbo1l4BXTjeX0Fe80XGvJzlvdAAYwAjACMAIwAjACMAABjCAEYARgBGAEYARgAEMYAADGMAIwAjA6HYAv/xkARjAvwDwXz9Vfwz4Bk8MAF8L8I32fgBfB/DNDvAAvgbgG57DAXwFwLe8SgPwlwHf9kIcwF8FfOOXWgD+IuBbv5gG8NcA3/zbJQD+EuDbf0MMwAAG8Ff5fifh6wL++yfonwO+h/9aABjADNFf5/t9hAEMYABfge+3EQYwgAEMYAD/IeAxPrNwF3r5QWR5tc6NzvV6D/TG34VXUs7f6Vh+T9n410MruQ696w/RBvC/BvhLH+BbAc7mhLxUdXZweg9Fo6lwp+Osr8OdFF0lPrElKNgAvmnAY+2cVase++SXu+eXtXuQW95qauPvdLzv8/Cb5h66oDcu2gC+bcByD/IhWJN/M2zqsi2K1qf8DXkzW+ltjlOE3HY5cAfwzQM+JLozYPmdgv5QVZX2bOcGU0sfb8Uo1fhuwL/prcovAY6MEucV4Nr2ep/k3KeOuvrayIBcNlNEHKIBfMOA5dc/yn4FeDMBLvtWkPYhVXT+1vcyDbsJcFxkMUTf8BCdywVQvgTcT4usbD/KUNx3IbXXX49odGx2eYqIl0kAvmHAvNEBYADzViWAAQxgAAMYwHyig090ABjA9/e5aD42y8dmAXzPgH/fNxv4bhLfTQIwgPl+MID5hj+AuUcHgLnLDoCzLyLOMgBzpzsAc69KAHO3WQBzv2ju+M4d3wHMr64gACMAIwAjACMAAxjAAEYARgBGAEYARgAGMIB/NWB0VwIwgNEPFIABjACMAIwAjACMAIwADGAEYARgBOCr6wTSfwr41DRNuc3tp82nu0//s7GTUTbNSQt9U1asJbxISFusign+XA7IrCqw79cZqrEXh+aDbdvUUsbpKPbxFP7IPBya1Glqv9fbu8rvMRoVt9sYsNxOu+4Q8HZ7SDA+7R//HPDK/Cxb3r1TTGu25fF/1Xx672Wyi+YgT7Hb3XbbnEJdrZJrdvJa2a2toi1GWUuQ1Xxhu40By+206y4BS6eRF9u2hTn68/m0DYa68qYNfUScbR5TVdOW05meoid3KHUuq83TrlBLAKKb1m9PWtDxFEF1+XZfLOupTo2vyB9g6E9LsunQQn0SvN3W2lurvfTgfJtXpylum5fbw0lPIdNGW7LspSbjd5tYbghYbqdd9wl438nL6TE/SoPoX3PaBkNdVWG60Ir7ptjGlA2d71hqZ0vRkzuUmpyaLe0KtUyAiyI2vRRUJMBld7yo5xQq8gdYhu59AVjrmI5dzpF93F1K9ytDwdqjffFS/W67OyXbhjMmlhi3PmC5vflp/3PABwV8rIttJ3OVDGunaKjr0cYucKqkC8aUmRrSnxspm1m2fHJqtrQr1BIB6xQaEUlBuwR4a8rWruo5hYr8Afoa3wDWOqZjXwA2zbZ5DHNwbSqdiXLpkYmZt+WMaVaAJezHAS5qf47XR23oIrV44V21NRFwI1PRlFoDTtlWgKNTs81jqRY59eD85MfyADCWa3TJ063qiYDjAb4HWOtYHIRfUB3VbkyzPS3g/CXTRRp1g73m9+EQfdeAjQxwcrLvD11dKmzxecO7TiaPgHeN3U4p/0xD9JRt2fLJqdkmEr7ICbC0nMy41hdQJsCdka61que08xVp1g+GaK1jqk/Xx3sfJlP+0a4A1+W0hop2EQfvJeB3Fll3DNhfJoXlj5U1jJ79yVBX1Wq3SSuZKRVg+CXPlG0NeHL6RVbqi1rkNETL/rJtZDCWS6O0FpL2Fv+qnrpOiyz72SIr1FfX4TLp6If3/JQvAZc6VsfDnuxwAbUE/M5l0v0C5o0O3skCMIARgBGAEYARgAGMAIwAjACMAIwAjACMAAxgBGAEYPQ9gP8LWESLWPBzZsUAAAAASUVORK5CYII=', 3, '2026-11-11 15:20:00');

-- Seed tabel `complaint_logs`
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (1, 1, 5, 'created', NULL, 'open', 'Tiket keluhan baru dibuat oleh Tenant beserta foto kondisi awal.', '2026-11-11 09:00:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (2, 1, 2, 'assigned', 'open', 'assigned', 'Tiket diverifikasi dan ditugaskan kepada Teknisi Budi Santoso.', '2026-11-11 09:45:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (3, 1, 3, 'status_changed', 'assigned', 'in_progress', 'Teknisi tiba di Unit TWR-A-101, memulai pembongkaran casing AC indoor.', '2026-11-11 11:10:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (4, 1, 3, 'resolved', 'in_progress', 'resolved', 'Drainase selesai dibersihkan, pengujian 30 menit tidak menetes. Foto bukti sesudah diunggah.', '2026-11-11 15:20:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (5, 1, 5, 'closed', 'resolved', 'closed', 'Tenant mengonfirmasi AC sudah dingin normal dan memberikan rating 5/5.', '2026-11-11 18:00:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (6, 2, 6, 'created', NULL, 'open', 'Laporan kebocoran halus pada sambungan wastafel kamar mandi utama.', '2026-11-13 10:30:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (7, 2, 4, 'resolved', 'in_progress', 'resolved', 'Selang fleksibel dan seal karet diganti baru, diuji tekanan 30 menit tanpa rembesan.', '2026-11-13 16:15:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (8, 2, 6, 'closed', 'resolved', 'closed', 'Tenant mengonfirmasi sudah tidak bocor dan memberikan rating 4/5.', '2026-11-13 20:00:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (9, 3, 7, 'created', NULL, 'open', 'Tiket urgent dilaporkan untuk ruang meeting TWR-B-302.', '2026-11-19 09:00:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (10, 3, 2, 'assigned', 'open', 'assigned', 'Diprioritaskan ke Budi Santoso (Tim Elektrikal).', '2026-11-19 09:20:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (11, 3, 3, 'resolved', 'in_progress', 'resolved', 'MCB telah diganti 20A dan beban diuji penuh tanpa trip.', '2026-11-19 15:45:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (12, 4, 5, 'created', NULL, 'open', 'Laporan saluran pantry mampet di unit komersial TWR-B-102.', '2026-11-26 10:00:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (13, 4, 2, 'assigned', 'open', 'assigned', 'Ditugaskan ke Teknisi Dedi Kurniawan (Tim Plumbing).', '2026-11-26 10:40:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (14, 4, 4, 'status_changed', 'assigned', 'in_progress', 'Sedang pembersihan grease trap dan flushing jalur pembuangan.', '2026-11-26 14:30:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (15, 5, 6, 'created', NULL, 'open', 'Laporan kartu akses lift lantai 5 tidak terbaca.', '2026-11-25 15:30:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (16, 5, 2, 'assigned', 'open', 'assigned', 'Ditugaskan ke Budi Santoso untuk pengecekan reader RFID Lift B.', '2026-11-25 16:10:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (17, 6, 5, 'created', NULL, 'open', 'Tiket keluhan baru dibuat oleh Tenant.', '2026-11-26 17:00:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (18, 7, 7, 'created', NULL, 'open', 'Laporan suhu AC central area kerja sisi barat kurang dingin.', '2026-11-26 11:00:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (19, 7, 4, 'status_changed', 'assigned', 'in_progress', 'Pengecekan aktuator valve chilled water sedang berlangsung di ruang AHU lantai 3.', '2026-11-26 13:20:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (20, 8, 6, 'created', NULL, 'open', 'Permintaan disinfeksi ruang sampah lantai 2.', '2026-11-24 08:00:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (21, 8, 3, 'resolved', 'in_progress', 'resolved', 'Pencucian lantai dan penyemprotan disinfektan selesai dilaksanakan.', '2026-11-24 14:00:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (22, 9, 5, 'created', NULL, 'open', 'Laporan engsel pintu balkon longgar dan berdecit.', '2026-11-26 16:00:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (23, 10, 7, 'created', NULL, 'open', 'Pengajuan tiket permintaan tambahan slot parkir VIP.', '2026-11-18 11:00:00');
INSERT INTO complaint_logs (id, complaint_id, user_id, action_type, old_status, new_status, note, created_at) VALUES (24, 10, 2, 'rejected', 'open', 'rejected', 'Ditolak karena permintaan administratif leasing berada di luar ruang lingkup keluhan teknis.', '2026-11-18 13:30:00');

-- Seed tabel `announcements`
INSERT INTO announcements (id, title, content, category, start_date, end_date, is_published, created_by, created_at, updated_at) VALUES (1, 'Pemeliharaan Berkala Panel Genset & Uji Beban Bulanan', 'Akan dilakukan pengujian genset gedung pada hari Minggu pukul 09.00 - 11.00 WIB. Akan terjadi perpindahan suplai listrik selama kurang lebih 15 detik. Mohon simpan pekerjaan perangkat elektronik Anda.', 'utilities', '2026-11-22', '2027-06-30', 1, 2, '2026-11-20 09:00:00', '2026-11-20 09:00:00');
INSERT INTO announcements (id, title, content, category, start_date, end_date, is_published, created_by, created_at, updated_at) VALUES (2, 'Jadwal Pengurasan Ground Water Tank Tower A & B', 'Demi menjaga kualitas air bersih penghuni, tim engineering akan melaksanakan pembersihan tangki air utama pada tanggal 25 November 2026 pukul 13.00 - 16.00 WIB. Tekanan air mungkin sedikit berkurang sementara.', 'maintenance', '2026-11-22', '2026-11-26', 1, 2, '2026-11-21 10:00:00', '2026-11-21 10:00:00');
INSERT INTO announcements (id, title, content, category, start_date, end_date, is_published, created_by, created_at, updated_at) VALUES (3, 'Pembaruan Sistem Keamanan Akses Parkir Basement', 'Mulai 1 Desember 2026 seluruh kendaraan penghuni wajib menggunakan stiker RFID aktif pada palang parkir otomatis Basement 1 & 2. Registrasi ulang dapat dilakukan di meja Building Management.', 'security', '2026-11-18', '2027-06-30', 1, 1, '2026-11-18 08:30:00', '2026-11-18 08:30:00');
INSERT INTO announcements (id, title, content, category, start_date, end_date, is_published, created_by, created_at, updated_at) VALUES (4, 'Layanan Pelaporan Keluhan 24/7 Melalui Portal TenantCare', 'Seluruh penghuni kini dapat melaporkan kendala teknis unit, mengunggah foto bukti, serta memantau status pengerjaan teknisi secara real-time melalui aplikasi TenantCare.', 'general', '2026-11-01', '2027-06-30', 1, 1, '2026-11-01 08:00:00', '2026-11-01 08:00:00');

-- Seed tabel `activity_logs`
INSERT INTO activity_logs (id, user_id, action, module, target_id, description, ip_address, created_at) VALUES (1, 1, 'seed', 'system', NULL, 'Inisialisasi awal sistem TenantCare beserta 4 role default dan 33 izin RBAC.', '127.0.0.1', '2026-11-01 08:00:00');
INSERT INTO activity_logs (id, user_id, action, module, target_id, description, ip_address, created_at) VALUES (2, 2, 'assign', 'complaints', 4, 'Menugaskan tiket CMP-202611-0004 kepada teknisi Dedi Kurniawan.', '127.0.0.1', '2026-11-26 10:40:00');
INSERT INTO activity_logs (id, user_id, action, module, target_id, description, ip_address, created_at) VALUES (3, 3, 'update', 'complaints', 3, 'Menyelesaikan perbaikan MCB pada tiket CMP-202611-0003 (status: Resolved).', '127.0.0.1', '2026-11-19 15:45:00');
INSERT INTO activity_logs (id, user_id, action, module, target_id, description, ip_address, created_at) VALUES (4, 5, 'create', 'complaints', 6, 'Membuat tiket keluhan baru CMP-202611-0006 untuk Unit TWR-A-101.', '127.0.0.1', '2026-11-26 17:00:00');

SET FOREIGN_KEY_CHECKS = 1;
