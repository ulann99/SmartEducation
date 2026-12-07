-- ============================================================================
-- Migrasi Penjadwalan Otomatis Satu Bulan Penuh (CSP + Backtracking)
-- SMART EDUCATION PAREPARE
-- 1. Jam sekolah reguler & jeda perjalanan per siswa (tabel siswa)
-- 2. Ketersediaan waktu mengajar tutor (tabel tutor)
-- 3. Kolom periode & indeks tanggal pada tabel jadwal
-- ============================================================================

-- 1. Tambah kolom jam sekolah & jeda perjalanan pada tabel siswa
ALTER TABLE `siswa`
    ADD COLUMN `jam_sekolah_mulai` TIME NOT NULL DEFAULT '07:00:00' AFTER `kelas`,
    ADD COLUMN `jam_pulang_sekolah` TIME NOT NULL DEFAULT '13:00:00' AFTER `jam_sekolah_mulai`,
    ADD COLUMN `jam_pulang_jumat` TIME NULL DEFAULT '11:30:00' AFTER `jam_pulang_sekolah`,
    ADD COLUMN `sekolah_sabtu` TINYINT(1) NOT NULL DEFAULT 0 AFTER `jam_pulang_jumat`,
    ADD COLUMN `jam_pulang_sabtu` TIME NULL DEFAULT '12:00:00' AFTER `sekolah_sabtu`,
    ADD COLUMN `jeda_perjalanan_menit` INT NOT NULL DEFAULT 30 AFTER `jam_pulang_sabtu`,
    ADD COLUMN `jadwal_sekolah_json` TEXT NULL AFTER `jeda_perjalanan_menit`;

-- Backfill jam sekolah awal yang bervariasi sesuai jenjang & pola siswa (tidak seragam)
UPDATE `siswa`
SET
    `jam_sekolah_mulai` = CASE
        WHEN UPPER(COALESCE(`jenjang`, '')) = 'TK' THEN '08:00:00'
        ELSE '07:00:00'
    END,
    `jam_pulang_sekolah` = CASE
        WHEN UPPER(COALESCE(`jenjang`, '')) = 'TK' THEN '10:30:00'
        WHEN UPPER(COALESCE(`jenjang`, '')) = 'SD' THEN IF(`id_siswa` % 2 = 0, '12:30:00', '13:00:00')
        WHEN UPPER(COALESCE(`jenjang`, '')) = 'SMP' THEN IF(`id_siswa` % 2 = 0, '13:30:00', '14:00:00')
        WHEN UPPER(COALESCE(`jenjang`, '')) = 'SMA' THEN IF(`id_siswa` % 2 = 0, '15:00:00', '15:30:00')
        ELSE '13:00:00'
    END,
    `jam_pulang_jumat` = CASE
        WHEN UPPER(COALESCE(`jenjang`, '')) = 'TK' THEN '10:00:00'
        ELSE '11:30:00'
    END,
    `sekolah_sabtu` = CASE
        WHEN UPPER(COALESCE(`jenjang`, '')) = 'SD' AND (`id_siswa` % 3 = 0) THEN 1
        ELSE 0
    END,
    `jam_pulang_sabtu` = '11:30:00',
    `jeda_perjalanan_menit` = CASE
        WHEN UPPER(COALESCE(`jenjang`, '')) = 'TK' THEN 20
        ELSE 30
    END;

-- 2. Tambah ketersediaan waktu tutor pada tabel tutor
ALTER TABLE `tutor`
    ADD COLUMN `hari_tersedia` VARCHAR(100) NOT NULL DEFAULT 'Senin,Selasa,Rabu,Kamis,Jumat,Sabtu' AFTER `keahlian`,
    ADD COLUMN `jam_tersedia_mulai` TIME NOT NULL DEFAULT '10:00:00' AFTER `hari_tersedia`,
    ADD COLUMN `jam_tersedia_selesai` TIME NOT NULL DEFAULT '17:00:00' AFTER `jam_tersedia_mulai`;

-- 3. Tambah periode & indeks tanggal pada tabel jadwal
ALTER TABLE `jadwal`
    ADD COLUMN `periode` VARCHAR(7) NULL DEFAULT NULL AFTER `tanggal`,
    ADD KEY `idx_jadwal_tanggal` (`tanggal`),
    ADD KEY `idx_jadwal_periode` (`periode`),
    ADD KEY `idx_jadwal_kelas_status` (`id_kelas`, `status_jadwal`);
