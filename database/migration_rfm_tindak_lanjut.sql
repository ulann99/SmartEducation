-- ============================================================================
-- Migrasi Tabel Riwayat Tindakan & Evaluasi Analisis RFM
-- SMART EDUCATION PAREPARE
-- ============================================================================
-- Catatan:
-- 1. Tabel `rfm_tindak_lanjut` berelasi ke `siswa`, `users`, `pendaftaran`,
--    `paket_belajar`, dan `notifikasi` sehingga riwayat tindakan Admin tetap
--    permanen dan tidak hilang saat `analisis_rfm` dihitung ulang.
-- 2. Tidak mengubah rumus ataupun batas segmentasi pada `analisis_rfm`.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `rfm_tindak_lanjut` (
  `id_tindak_lanjut` INT NOT NULL AUTO_INCREMENT,
  `id_siswa` INT NOT NULL,
  `id_admin` INT NULL,
  `id_pendaftaran` INT NULL,
  `id_paket_terkait` INT NULL,
  `periode_analisis` VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Semua Waktu',
  `segmen_saat_tindakan` VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kategori_tindakan` ENUM('penawaran_perpanjangan','pengingat_pembayaran','tindak_lanjut_berisiko') COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal_tindakan` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `jenis_tindakan` VARCHAR(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status_tindakan` VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Belum Selesai',
  `hasil_komunikasi` TEXT COLLATE utf8mb4_unicode_ci NULL,
  `catatan` TEXT COLLATE utf8mb4_unicode_ci NULL,
  `jumlah_tagihan_saat_itu` INT NOT NULL DEFAULT 0,
  `total_nominal_saat_itu` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `id_notifikasi` INT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_tindak_lanjut`),
  KEY `idx_rfm_tl_siswa` (`id_siswa`, `tanggal_tindakan`),
  KEY `idx_rfm_tl_admin` (`id_admin`),
  KEY `idx_rfm_tl_kategori` (`kategori_tindakan`, `status_tindakan`),
  CONSTRAINT `fk_rfm_tl_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_rfm_tl_admin` FOREIGN KEY (`id_admin`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_rfm_tl_pendaftaran` FOREIGN KEY (`id_pendaftaran`) REFERENCES `pendaftaran` (`id_pendaftaran`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_rfm_tl_paket` FOREIGN KEY (`id_paket_terkait`) REFERENCES `paket_belajar` (`id_paket`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_rfm_tl_notifikasi` FOREIGN KEY (`id_notifikasi`) REFERENCES `notifikasi` (`id_notifikasi`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
