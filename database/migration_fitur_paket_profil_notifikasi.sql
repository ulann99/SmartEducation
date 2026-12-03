-- ============================================================================
-- Migrasi Penambahan & Penyempurnaan Fitur:
-- 1. Paket Belajar (durasi, fasilitas)
-- 2. Data Pribadi (users.no_telepon, users.alamat, siswa.jenis_kelamin)
-- 3. Sistem Notifikasi Terintegrasi (id_user, role_target, kategori, event_key, link_tujuan, read_at)
-- ============================================================================

-- 1. Tabel paket_belajar: tambah durasi & fasilitas
ALTER TABLE `paket_belajar`
    ADD COLUMN `durasi` VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '1 Bulan' AFTER `harga`,
    ADD COLUMN `fasilitas` TEXT COLLATE utf8mb4_unicode_ci NULL AFTER `deskripsi`;

UPDATE `paket_belajar`
SET `fasilitas` = CONCAT('Materi ', COALESCE(NULLIF(TRIM(`deskripsi`), ''), `nama_paket`), ', Modul Belajar, Latihan Soal & Evaluasi Berkala')
WHERE `fasilitas` IS NULL OR TRIM(`fasilitas`) = '';

-- 2. Tabel users: tambah no_telepon & alamat untuk semua role
ALTER TABLE `users`
    ADD COLUMN `no_telepon` VARCHAR(20) COLLATE utf8mb4_unicode_ci NULL AFTER `email`,
    ADD COLUMN `alamat` TEXT COLLATE utf8mb4_unicode_ci NULL AFTER `no_telepon`;

-- Sinkronisasi awal no_telepon & alamat akun siswa dari tabel siswa jika masih kosong
UPDATE `users` u
INNER JOIN `siswa` s ON s.id_siswa = u.id_siswa
SET
    u.no_telepon = COALESCE(NULLIF(TRIM(u.no_telepon), ''), NULLIF(TRIM(s.no_hp), '')),
    u.alamat = COALESCE(NULLIF(TRIM(u.alamat), ''), NULLIF(TRIM(s.alamat_rumah), ''))
WHERE u.id_siswa IS NOT NULL;

-- 3. Tabel siswa: tambah jenis_kelamin opsional untuk tampilan Data Siswa pada Data Pribadi
ALTER TABLE `siswa`
    ADD COLUMN `jenis_kelamin` ENUM('Laki-laki', 'Perempuan') COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `nama_lengkap`;

-- 4. Tabel notifikasi: dukung notifikasi berbasis user & role (Admin, Superadmin, Siswa/Orang Tua)
ALTER TABLE `notifikasi`
    MODIFY COLUMN `id_siswa` INT NULL DEFAULT NULL,
    ADD COLUMN `id_user` INT NULL AFTER `id_notifikasi`,
    ADD COLUMN `role_target` VARCHAR(30) COLLATE utf8mb4_unicode_ci NULL AFTER `id_siswa`,
    ADD COLUMN `kategori` VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'umum' AFTER `role_target`,
    ADD COLUMN `referensi_tipe` VARCHAR(50) COLLATE utf8mb4_unicode_ci NULL AFTER `pesan`,
    ADD COLUMN `referensi_id` INT NULL AFTER `referensi_tipe`,
    ADD COLUMN `event_key` VARCHAR(120) COLLATE utf8mb4_unicode_ci NULL AFTER `referensi_id`,
    ADD COLUMN `link_tujuan` VARCHAR(255) COLLATE utf8mb4_unicode_ci NULL AFTER `event_key`,
    ADD COLUMN `read_at` DATETIME NULL AFTER `status_baca`,
    ADD KEY `idx_notifikasi_user_status` (`id_user`, `status_baca`),
    ADD UNIQUE KEY `uniq_notifikasi_user_event` (`id_user`, `event_key`),
    ADD CONSTRAINT `fk_notifikasi_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

-- Backfill notifikasi siswa yang sudah ada agar terhubung dengan akun user-nya
UPDATE `notifikasi` n
INNER JOIN `users` u ON u.id_siswa = n.id_siswa
SET
    n.id_user = u.id,
    n.role_target = 'siswa_orang_tua'
WHERE n.id_user IS NULL
  AND n.id_siswa IS NOT NULL;
