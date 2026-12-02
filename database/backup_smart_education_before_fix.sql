-- MySQL dump 10.13  Distrib 8.0.30, for Win64 (x86_64)
--
-- Host: localhost    Database: smart_education
-- ------------------------------------------------------
-- Server version	8.0.30

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `analisis_rfm`
--

DROP TABLE IF EXISTS `analisis_rfm`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `analisis_rfm` (
  `id_rfm` int NOT NULL AUTO_INCREMENT,
  `id_siswa` int NOT NULL,
  `periode_analisis` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `recency_days` int NOT NULL DEFAULT '999',
  `frequency_count` int NOT NULL DEFAULT '0',
  `monetary_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `r_score` tinyint NOT NULL,
  `f_score` tinyint NOT NULL,
  `m_score` tinyint NOT NULL,
  `total_rfm_score` tinyint NOT NULL,
  `segmentasi` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal_analisis` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_rfm`),
  UNIQUE KEY `unique_siswa_periode` (`id_siswa`,`periode_analisis`),
  CONSTRAINT `fk_analisis_rfm_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `analisis_rfm`
--

LOCK TABLES `analisis_rfm` WRITE;
/*!40000 ALTER TABLE `analisis_rfm` DISABLE KEYS */;
INSERT INTO `analisis_rfm` VALUES (1,1,'Semua Waktu',999,0,0.00,1,1,1,3,'Berisiko','2026-11-27 00:39:36'),(2,2,'Semua Waktu',16,2,420000.00,3,2,2,7,'Perlu Pengingat','2026-11-27 00:39:36'),(3,7,'Semua Waktu',11,2,420000.00,3,2,2,7,'Perlu Pengingat','2026-11-27 00:39:36'),(4,11,'Semua Waktu',999,0,0.00,1,1,1,3,'Berisiko','2026-11-27 00:39:36'),(5,8,'Semua Waktu',10,1,290000.00,3,1,1,5,'Perlu Pengingat','2026-11-27 00:39:36'),(6,12,'Semua Waktu',1,1,340000.00,3,1,1,5,'Perlu Pengingat','2026-11-27 00:39:36'),(7,4,'Semua Waktu',999,0,0.00,1,1,1,3,'Berisiko','2026-11-27 00:39:36'),(8,10,'Semua Waktu',8,2,530000.00,3,2,2,7,'Perlu Pengingat','2026-11-27 00:39:36'),(9,9,'Semua Waktu',9,2,615000.00,3,2,2,7,'Perlu Pengingat','2026-11-27 00:39:36'),(10,3,'Semua Waktu',15,2,530000.00,3,2,2,7,'Perlu Pengingat','2026-11-27 00:39:36'),(11,6,'Semua Waktu',999,0,0.00,1,1,1,3,'Berisiko','2026-11-27 00:39:36'),(12,5,'Semua Waktu',13,2,420000.00,3,2,2,7,'Perlu Pengingat','2026-11-27 00:39:36'),(13,1,'6 Bulan Terakhir',999,0,0.00,1,1,1,3,'Berisiko','2026-11-27 00:52:48'),(14,2,'6 Bulan Terakhir',16,2,420000.00,3,2,2,7,'Perlu Pengingat','2026-11-27 00:52:48'),(15,7,'6 Bulan Terakhir',11,2,420000.00,3,2,2,7,'Perlu Pengingat','2026-11-27 00:52:48'),(16,11,'6 Bulan Terakhir',999,0,0.00,1,1,1,3,'Berisiko','2026-11-27 00:52:48'),(17,8,'6 Bulan Terakhir',10,1,290000.00,3,1,1,5,'Perlu Pengingat','2026-11-27 00:52:48'),(18,12,'6 Bulan Terakhir',1,1,340000.00,3,1,1,5,'Perlu Pengingat','2026-11-27 00:52:48'),(19,4,'6 Bulan Terakhir',999,0,0.00,1,1,1,3,'Berisiko','2026-11-27 00:52:48'),(20,10,'6 Bulan Terakhir',8,2,530000.00,3,2,2,7,'Perlu Pengingat','2026-11-27 00:52:48'),(21,9,'6 Bulan Terakhir',9,2,615000.00,3,2,2,7,'Perlu Pengingat','2026-11-27 00:52:48'),(22,3,'6 Bulan Terakhir',15,2,530000.00,3,2,2,7,'Perlu Pengingat','2026-11-27 00:52:48'),(23,6,'6 Bulan Terakhir',999,0,0.00,1,1,1,3,'Berisiko','2026-11-27 00:52:48'),(24,5,'6 Bulan Terakhir',13,2,420000.00,3,2,2,7,'Perlu Pengingat','2026-11-27 00:52:48');
/*!40000 ALTER TABLE `analisis_rfm` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `anggota_kelas`
--

DROP TABLE IF EXISTS `anggota_kelas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `anggota_kelas` (
  `id_anggota` int NOT NULL AUTO_INCREMENT,
  `id_kelas` int NOT NULL,
  `id_siswa` int NOT NULL,
  `tanggal_gabung` date NOT NULL,
  PRIMARY KEY (`id_anggota`),
  UNIQUE KEY `unik_anggota_kelas` (`id_kelas`,`id_siswa`),
  KEY `idx_id_siswa` (`id_siswa`),
  CONSTRAINT `fk_anggota_kelas_kelas` FOREIGN KEY (`id_kelas`) REFERENCES `kelas` (`id_kelas`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_anggota_kelas_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `anggota_kelas`
--

LOCK TABLES `anggota_kelas` WRITE;
/*!40000 ALTER TABLE `anggota_kelas` DISABLE KEYS */;
/*!40000 ALTER TABLE `anggota_kelas` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kelas`
--

DROP TABLE IF EXISTS `kelas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `kelas` (
  `id_kelas` int NOT NULL AUTO_INCREMENT,
  `kode_kelas` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nama_kelas` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_paket` int DEFAULT NULL,
  `id_tutor` int DEFAULT NULL,
  `id_ruangan` int DEFAULT NULL,
  `max_siswa` int NOT NULL DEFAULT '15',
  `hari` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `jam_mulai` time DEFAULT NULL,
  `jam_selesai` time DEFAULT NULL,
  `status_kelas` enum('Aktif','Selesai','Batal') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Aktif',
  PRIMARY KEY (`id_kelas`),
  UNIQUE KEY `unik_kode_kelas` (`kode_kelas`),
  KEY `idx_tutor` (`id_tutor`),
  KEY `idx_kelas_id_ruangan` (`id_ruangan`),
  CONSTRAINT `fk_kelas_tutor` FOREIGN KEY (`id_tutor`) REFERENCES `tutor` (`id_tutor`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kelas`
--

LOCK TABLES `kelas` WRITE;
/*!40000 ALTER TABLE `kelas` DISABLE KEYS */;
INSERT INTO `kelas` VALUES (1,'KLS-2026-001','Calistung A',NULL,1,2,15,NULL,NULL,NULL,'Aktif'),(2,'KLS-2026-002','Matematika SD',NULL,NULL,NULL,15,NULL,NULL,NULL,'Aktif'),(3,'KLS-2026-003','Bahasa Inggris SD',NULL,NULL,NULL,15,NULL,NULL,NULL,'Aktif'),(4,'KLS-2026-004','Matematika SMP',NULL,NULL,NULL,15,NULL,NULL,NULL,'Aktif'),(5,'KLS-2026-005','IPA SMP',NULL,NULL,NULL,15,NULL,NULL,NULL,'Aktif'),(6,'KLS-2026-006','Matematika SMA',NULL,NULL,NULL,15,NULL,NULL,NULL,'Aktif'),(7,'KLS-2026-007','Fisika SMA',NULL,NULL,NULL,15,NULL,NULL,NULL,'Aktif'),(8,'KLS-2026-008','Kimia SMA',NULL,NULL,NULL,15,NULL,NULL,NULL,'Aktif'),(9,'KLS-2026-009','Privat SD',NULL,NULL,NULL,15,NULL,NULL,NULL,'Aktif'),(10,'KLS-2026-010','Privat SMP',NULL,NULL,NULL,15,NULL,NULL,NULL,'Aktif');
/*!40000 ALTER TABLE `kelas` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifikasi`
--

DROP TABLE IF EXISTS `notifikasi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifikasi` (
  `id_notifikasi` int NOT NULL AUTO_INCREMENT,
  `id_siswa` int NOT NULL,
  `judul` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `pesan` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status_baca` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Belum Dibaca',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_notifikasi`),
  KEY `idx_notifikasi_siswa` (`id_siswa`),
  CONSTRAINT `fk_notifikasi_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifikasi`
--

LOCK TABLES `notifikasi` WRITE;
/*!40000 ALTER TABLE `notifikasi` DISABLE KEYS */;
INSERT INTO `notifikasi` VALUES (1,8,'Pengingat Pembayaran','Yth. Siswa/Orang Tua dari Fajar Maulana, terdapat 1 pembayaran yang masih menunggu penyelesaian dengan total nominal Rp220.000. Silakan periksa dan selesaikan pembayaran melalui sistem Smart Education.','Belum Dibaca','2026-11-27 01:13:52');
/*!40000 ALTER TABLE `notifikasi` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `orang_tua`
--

DROP TABLE IF EXISTS `orang_tua`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `orang_tua` (
  `id_orang_tua` int NOT NULL AUTO_INCREMENT,
  `id_siswa` int NOT NULL,
  `nama_ayah` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_ibu` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_pemberi_informasi` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `alamat_rumah` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `no_hp_ayah` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `no_hp_ibu` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id_orang_tua`),
  UNIQUE KEY `id_siswa` (`id_siswa`),
  CONSTRAINT `fk_orang_tua_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `orang_tua`
--

LOCK TABLES `orang_tua` WRITE;
/*!40000 ALTER TABLE `orang_tua` DISABLE KEYS */;
INSERT INTO `orang_tua` VALUES (1,1,'Budi Santoso','Siti Rahmawati','Siti Rahmawati','Jl. Jenderal Sudirman No. 15, Parepare','081234567891','081234567892'),(2,2,'Andi Basri','Nurhayati','Nurhayati','Jl. Jenderal Sudirman, Parepare','08210000000002','08520000000002'),(3,3,'Ahmad Yusuf','Siti Aminah','Ahmad Yusuf','Jl. Bau Massepe, Parepare','08210000000003','08520000000003'),(4,4,'Muhammad Arif','Rosdiana','Rosdiana','Jl. Mattirotasi, Parepare','08210000000004','08520000000004'),(5,5,'Abdul Rahman','Hasnah','Abdul Rahman','Jl. Veteran, Parepare','08210000000005','08520000000005'),(6,6,'Hendra Wijaya','Dewi Sartika','Dewi Sartika','Jl. Lasinrang, Parepare','08210000000006','08520000000006'),(7,7,'Ismail','Marlina','Marlina','Jl. Andi Makkasau, Parepare','08210000000007','08520000000007'),(8,8,'Baharuddin','Nursiah','Nursiah','Jl. Abu Bakar Lambogo, Parepare','08210000000008','08520000000008'),(9,9,'Muhammad Said','Fatimah','Fatimah','Jl. Bau Massepe, Parepare','08210000000009','08520000000009'),(10,10,'Syamsuddin','Rahmawati','Syamsuddin','Jl. Pinggir Laut, Parepare','08210000000010','08520000000010'),(11,11,'Ruslan','Nur Aini','Nur Aini','Jl. Jenderal Ahmad Yani, Parepare','08210000000011','08520000000011'),(17,12,'fsdf','dfsdf','fdfddffsd','fsdf','ds','fsd'),(18,13,'Budi','Rahma','Rahma','Jl. Jati Putih','0812345678902','0812345678903'),(19,14,'IDRIS','LINAnu','LINA','ttd','081234567891','081234567892');
/*!40000 ALTER TABLE `orang_tua` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `paket_belajar`
--

DROP TABLE IF EXISTS `paket_belajar`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `paket_belajar` (
  `id_paket` int NOT NULL AUTO_INCREMENT,
  `nama_paket` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `jenjang` enum('TK','SD','SMP','SMA','Semua') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `harga` decimal(12,2) NOT NULL,
  `deskripsi` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` enum('aktif','nonaktif') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'aktif',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_paket`)
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `paket_belajar`
--

LOCK TABLES `paket_belajar` WRITE;
/*!40000 ALTER TABLE `paket_belajar` DISABLE KEYS */;
INSERT INTO `paket_belajar` VALUES (1,'Calistung Reguler','TK',190000.00,'Program belajar membaca, menulis, dan berhitung','aktif','2026-11-26 12:31:20','2026-11-26 12:31:20'),(2,'Paket 2 Mapel','SD',200000.00,'Matematika dan English','aktif','2026-11-26 12:31:20','2026-11-26 12:31:20'),(3,'Paket 2 Mapel','SMP',225000.00,'Matematika dan English','aktif','2026-11-26 12:31:20','2026-11-26 12:31:20'),(4,'Paket 2 Mapel','SMA',290000.00,'Matematika dan English','aktif','2026-11-26 12:31:20','2026-11-26 12:31:20'),(5,'Paket 3 Mapel','SD',310000.00,'Matematika, English, Bahasa Indonesia, IPA, dan IPS','aktif','2026-11-26 12:31:20','2026-11-26 12:31:20'),(6,'Paket 3 Mapel','SMP',380000.00,'Matematika, English, Bahasa Indonesia, IPA, dan IPS','aktif','2026-11-26 12:31:20','2026-11-26 12:31:20'),(7,'Paket 3 Mapel','SMA',480000.00,'Matematika, English, Bahasa Indonesia, IPA, dan IPS','aktif','2026-11-26 12:31:20','2026-11-26 12:31:20'),(8,'Paket Privat','SD',340000.00,'Program bimbingan belajar privat','aktif','2026-11-26 12:31:20','2026-11-26 12:31:20'),(9,'Paket Privat','SMP',395000.00,'Program bimbingan belajar privat','aktif','2026-11-26 12:31:20','2026-11-26 12:31:20'),(10,'Paket Privat Plus','SD',380000.00,'Program bimbingan belajar privat plus','aktif','2026-11-26 12:31:20','2026-11-26 12:31:20'),(11,'Paket Anak Sholeh','Semua',50000.00,'Program mengaji dan menghafal surah','aktif','2026-11-26 12:31:20','2026-11-26 14:16:10');
/*!40000 ALTER TABLE `paket_belajar` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pembayaran`
--

DROP TABLE IF EXISTS `pembayaran`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pembayaran` (
  `id_pembayaran` int NOT NULL AUTO_INCREMENT,
  `id_pendaftaran` int NOT NULL,
  `jenis_pembayaran` enum('Pendaftaran','Bulanan') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `jumlah_bayar` decimal(12,2) NOT NULL,
  `tanggal_bayar` date NOT NULL,
  `metode_pembayaran` enum('Tunai','QRIS') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `bukti_pembayaran` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status_pembayaran` enum('Menunggu','Berhasil','Ditolak') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'Menunggu',
  `keterangan` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_pembayaran`),
  KEY `fk_pembayaran_pendaftaran` (`id_pendaftaran`),
  CONSTRAINT `fk_pembayaran_pendaftaran` FOREIGN KEY (`id_pendaftaran`) REFERENCES `pendaftaran` (`id_pendaftaran`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=31 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pembayaran`
--

LOCK TABLES `pembayaran` WRITE;
/*!40000 ALTER TABLE `pembayaran` DISABLE KEYS */;
INSERT INTO `pembayaran` VALUES (1,2,'Pendaftaran',220000.00,'2026-11-01','Tunai',NULL,'Berhasil','Pembayaran pendaftaran lunas','2026-11-26 13:57:49'),(2,3,'Pendaftaran',220000.00,'2026-11-02','QRIS',NULL,'Berhasil','Pembayaran melalui QRIS','2026-11-26 13:57:49'),(3,4,'Pendaftaran',220000.00,'2026-11-03','Tunai',NULL,'Menunggu','Menunggu konfirmasi pembayaran','2026-11-26 13:57:49'),(4,5,'Pendaftaran',220000.00,'2026-11-04','QRIS',NULL,'Berhasil','Pembayaran pendaftaran lunas','2026-11-26 13:57:49'),(5,6,'Pendaftaran',220000.00,'2026-11-05','Tunai',NULL,'Ditolak','Pembayaran ditolak karena nominal tidak sesuai','2026-11-26 13:57:49'),(6,7,'Pendaftaran',220000.00,'2026-11-06','QRIS',NULL,'Berhasil','Pembayaran pendaftaran lunas','2026-11-26 13:57:49'),(8,9,'Pendaftaran',220000.00,'2026-11-08','QRIS',NULL,'Berhasil','Pembayaran pendaftaran lunas','2026-11-26 13:57:49'),(9,10,'Pendaftaran',220000.00,'2026-11-09','Tunai',NULL,'Berhasil','Pembayaran pendaftaran lunas','2026-11-26 13:57:49'),(10,11,'Pendaftaran',220000.00,'2026-11-10','QRIS',NULL,'Ditolak','Bukti pembayaran belum valid','2026-11-26 13:57:49'),(11,2,'Bulanan',200000.00,'2026-11-11','Tunai',NULL,'Berhasil','Pembayaran bulanan November 2026','2026-11-26 14:00:05'),(12,3,'Bulanan',310000.00,'2026-11-12','QRIS',NULL,'Berhasil','Pembayaran bulanan November 2026','2026-11-26 14:00:05'),(14,5,'Bulanan',200000.00,'2026-11-14','QRIS',NULL,'Berhasil','Pembayaran bulanan November 2026','2026-11-26 14:00:05'),(15,6,'Bulanan',395000.00,'2026-11-15','Tunai',NULL,'Ditolak','Pembayaran bulanan November 2026','2026-11-26 14:00:05'),(16,7,'Bulanan',200000.00,'2026-11-16','QRIS',NULL,'Berhasil','Pembayaran bulanan November 2026','2026-11-26 14:00:05'),(17,8,'Bulanan',290000.00,'2026-11-17','Tunai',NULL,'Berhasil','Pembayaran bulanan November 2026','2026-11-26 14:00:05'),(18,9,'Bulanan',395000.00,'2026-11-18','QRIS',NULL,'Berhasil','Pembayaran bulanan November 2026','2026-11-26 14:00:05'),(19,10,'Bulanan',310000.00,'2026-11-19','Tunai',NULL,'Berhasil','Pembayaran bulanan November 2026','2026-11-26 14:00:05'),(20,11,'Bulanan',480000.00,'2026-11-20','QRIS',NULL,'Ditolak','Pembayaran bulanan November 2026','2026-11-26 14:00:05'),(26,17,'Bulanan',340000.00,'2026-11-26','Tunai','file_6b085682f3d9e8.42376673.jpg','Berhasil','BBBBBBB','2026-11-26 15:55:47'),(27,17,'Pendaftaran',220000.00,'2026-11-27','QRIS','file_6b09b9c95c4695.32169914.png','Berhasil','BISMILLAH MEMBAYAR','2026-11-27 17:11:37'),(28,17,'Bulanan',340000.00,'2026-11-28','Tunai',NULL,'Menunggu','TUNGGU YACH','2026-11-28 06:45:48'),(29,18,'Pendaftaran',220000.00,'2026-11-29','Tunai','file_6b0c26c6d9eec6.93536620.jpg','Berhasil',NULL,'2026-11-29 13:21:10'),(30,18,'Bulanan',225000.00,'2026-11-29','Tunai',NULL,'Berhasil',NULL,'2026-11-29 13:26:46');
/*!40000 ALTER TABLE `pembayaran` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pendaftaran`
--

DROP TABLE IF EXISTS `pendaftaran`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `pendaftaran` (
  `id_pendaftaran` int NOT NULL AUTO_INCREMENT,
  `nomor_registrasi` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_siswa` int NOT NULL,
  `id_paket` int NOT NULL,
  `tanggal_pendaftaran` date NOT NULL,
  `jenis_program` enum('Reguler','Privat') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `pilihan_hari` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `pilihan_jam` time NOT NULL,
  `biaya_pendaftaran` decimal(12,2) NOT NULL DEFAULT '220000.00',
  `status_pendaftaran` enum('Menunggu','Diterima','Ditolak') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'Menunggu',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_pendaftaran`),
  UNIQUE KEY `nomor_registrasi` (`nomor_registrasi`),
  KEY `fk_pendaftaran_siswa` (`id_siswa`),
  KEY `fk_pendaftaran_paket` (`id_paket`),
  CONSTRAINT `fk_pendaftaran_paket` FOREIGN KEY (`id_paket`) REFERENCES `paket_belajar` (`id_paket`),
  CONSTRAINT `fk_pendaftaran_siswa` FOREIGN KEY (`id_siswa`) REFERENCES `siswa` (`id_siswa`)
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pendaftaran`
--

LOCK TABLES `pendaftaran` WRITE;
/*!40000 ALTER TABLE `pendaftaran` DISABLE KEYS */;
INSERT INTO `pendaftaran` VALUES (1,'REG-20261126-10646D',1,2,'2026-11-26','Reguler','Senin, Rabu, Jumat','15:30:00',220000.00,'Menunggu','2026-11-26 13:27:00'),(2,'DEMO-2026-001',2,2,'2026-11-26','Reguler','Senin, Rabu','15:00:00',220000.00,'Diterima','2026-11-26 13:54:14'),(3,'DEMO-2026-002',3,5,'2026-11-26','Reguler','Selasa, Kamis','15:30:00',220000.00,'Diterima','2026-11-26 13:54:14'),(4,'DEMO-2026-003',4,9,'2026-11-26','Privat','Senin, Rabu','16:00:00',220000.00,'Diterima','2026-11-26 13:54:14'),(5,'DEMO-2026-004',5,2,'2026-11-26','Reguler','Selasa, Jumat','14:00:00',220000.00,'Diterima','2026-11-26 13:54:14'),(6,'DEMO-2026-005',6,9,'2026-11-26','Privat','Rabu, Jumat','16:30:00',220000.00,'Diterima','2026-11-26 13:54:14'),(7,'DEMO-2026-006',7,2,'2026-11-26','Reguler','Senin, Kamis','14:30:00',220000.00,'Diterima','2026-11-26 13:54:14'),(8,'DEMO-2026-007',8,4,'2026-11-26','Reguler','Selasa, Kamis','17:00:00',220000.00,'Diterima','2026-11-26 13:54:14'),(9,'DEMO-2026-008',9,9,'2026-11-26','Privat','Senin, Jumat','17:30:00',220000.00,'Diterima','2026-11-26 13:54:14'),(10,'DEMO-2026-009',10,5,'2026-11-26','Reguler','Rabu, Sabtu','15:00:00',220000.00,'Diterima','2026-11-26 13:54:14'),(11,'DEMO-2026-010',11,7,'2026-11-26','Reguler','Selasa, Jumat','18:00:00',220000.00,'Diterima','2026-11-26 13:54:14'),(17,'REG202611268FF68E',12,8,'2026-11-26','Privat','Rabu','15:00:00',220000.00,'Menunggu','2026-11-26 15:00:41'),(18,'REG20261127A077BE',13,3,'2026-11-27','Reguler','Selasa','15:00:00',220000.00,'Menunggu','2026-11-27 03:57:27'),(19,'REG-20261128-79FD07',14,4,'2026-11-28','Reguler','SENIN, JUMAT','14:00:00',220000.00,'Menunggu','2026-11-28 06:55:24');
/*!40000 ALTER TABLE `pendaftaran` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ruangan`
--

DROP TABLE IF EXISTS `ruangan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ruangan` (
  `id_ruangan` int NOT NULL AUTO_INCREMENT,
  `nama_ruangan` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `kapasitas` int NOT NULL,
  `lokasi` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `fasilitas` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status_ruangan` enum('Aktif','Non-Aktif') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Aktif',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_ruangan`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ruangan`
--

LOCK TABLES `ruangan` WRITE;
/*!40000 ALTER TABLE `ruangan` DISABLE KEYS */;
INSERT INTO `ruangan` VALUES (2,'Ruang Belajar 2',20,'Lantai 1','Papan tulis, meja, kursi, kipas angin','Aktif','2026-11-26 15:23:43','2026-11-26 15:23:43'),(3,'Ruang Belajar 3',15,'Lantai 2','Papan tulis, meja, kursi','Aktif','2026-11-26 15:23:43','2026-11-26 15:23:43'),(4,'Ruang Privat',5,'Lantai 2','Meja, kursi, papan tulis','Aktif','2026-11-26 15:23:43','2026-11-26 15:23:43'),(5,'Ruang Calistung',10,'Lantai 1','Papan tulis, meja belajar, alat peraga','Aktif','2026-11-26 15:23:43','2026-11-26 15:23:43');
/*!40000 ALTER TABLE `ruangan` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `siswa`
--

DROP TABLE IF EXISTS `siswa`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `siswa` (
  `id_siswa` int NOT NULL AUTO_INCREMENT,
  `nama_lengkap` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `alamat_rumah` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `sekolah_asal` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `kelas` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `agama` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `tempat_lahir` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `tanggal_lahir` date NOT NULL,
  `no_hp` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `no_rumah` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `status_siswa` enum('Aktif','Nonaktif') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Aktif',
  PRIMARY KEY (`id_siswa`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `siswa`
--

LOCK TABLES `siswa` WRITE;
/*!40000 ALTER TABLE `siswa` DISABLE KEYS */;
INSERT INTO `siswa` VALUES (1,'Ahmad Rizky Pratama','Jl. Jenderal Sudirman No. 15, Parepare','SD Negeri 3 Parepare hnghgh','Kelas 5 SD','Islam','Parepare','2015-08-15','081234567890','0421-234567','2026-11-26 13:27:00','2026-11-26 13:52:39','Aktif'),(2,'Andi Muhammad Fadli','Jl. Jenderal Sudirman, Parepare','SD Negeri 1 Parepare','Kelas 5 SD','Islam','Parepare','2015-03-12','081234560001','0421-100001','2026-11-26 13:54:14','2026-11-26 13:54:14','Aktif'),(3,'Nur Aisyah Putri','Jl. Bau Massepe, Parepare','SD Negeri 2 Parepare','Kelas 4 SD','Islam','Parepare','2016-06-20','081234560002','0421-100002','2026-11-26 13:54:14','2026-11-26 13:54:14','Aktif'),(4,'Muhammad Alif Ramadhan','Jl. Mattirotasi, Parepare','SMP Negeri 1 Parepare','Kelas 7 SMP','Islam','Pinrang','2013-08-15','081234560003','0421-100003','2026-11-26 13:54:14','2026-11-26 13:54:14','Aktif'),(5,'Siti Nurhaliza','Jl. Veteran, Parepare','SD Negeri 3 Parepare','Kelas 6 SD','Islam','Parepare','2014-02-11','081234560004','0421-100004','2026-11-26 13:54:14','2026-11-26 13:54:14','Aktif'),(6,'Rizky Pratama','Jl. Lasinrang, Parepare','SMP Negeri 2 Parepare','Kelas 8 SMP','Islam','Sidrap','2012-11-25','081234560005','0421-100005','2026-11-26 13:54:14','2026-11-26 13:54:14','Aktif'),(7,'Aulia Rahma','Jl. Andi Makkasau, Parepare','SD Negeri 4 Parepare','Kelas 3 SD','Islam','Parepare','2017-04-18','081234560006','0421-100006','2026-11-26 13:54:14','2026-11-26 13:54:14','Aktif'),(8,'Fajar Maulana','Jl. Abu Bakar Lambogo, Parepare','SMA Negeri 1 Parepare','Kelas 10 SMA','Islam','Barru','2010-09-09','081234560007','0421-100007','2026-11-26 13:54:14','2026-11-26 13:54:14','Aktif'),(9,'Nabila Zahra','Jl. Bau Massepe, Parepare','SMP Negeri 3 Parepare','Kelas 9 SMP','Islam','Parepare','2011-12-05','081234560008','0421-100008','2026-11-26 13:54:14','2026-11-26 13:54:14','Aktif'),(10,'Muhammad Farhan','Jl. Pinggir Laut, Parepare','SD Negeri 5 Parepare','Kelas 5 SD','Islam','Pinrang','2015-07-22','081234560009','0421-100009','2026-11-26 13:54:14','2026-11-26 13:54:14','Aktif'),(11,'Dinda Permatasari','Jl. Jenderal Ahmad Yani, Parepare','SMA Negeri 2 Parepare','Kelas 11 SMA','Islam','Parepare','2009-05-14','081234560010','0421-100010','2026-11-26 13:54:14','2026-11-26 13:54:14','Aktif'),(12,'frfr','dfsd','fdfffsdf','fsdfsf','Hindu','sdffdsfsfsdf','2026-11-26','fddfsd','ddfsdf','2026-11-26 15:00:41','2026-11-26 15:00:41','Aktif'),(13,'Meyrani. R','Jl. Jati Putih','SMP 1 Parepare','7 SMP','Islam','Parepare','2026-11-27','0812345678901','15','2026-11-27 03:57:27','2026-11-27 14:44:50','Aktif'),(14,'INDAH NUR','Jl. Jati Putih','SMA 3 SIDRAP','11 SMA','ISLAM','PAREPARE','2006-06-22','081234567890','06','2026-11-28 06:55:24','2026-11-28 06:55:24','Aktif');
/*!40000 ALTER TABLE `siswa` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tutor`
--

DROP TABLE IF EXISTS `tutor`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tutor` (
  `id_tutor` int NOT NULL AUTO_INCREMENT,
  `nip` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_tutor` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `no_telepon` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `keahlian` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status_tutor` enum('Aktif','Cuti','Non-Aktif') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Aktif',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_tutor`),
  UNIQUE KEY `unique_nip` (`nip`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tutor`
--

LOCK TABLES `tutor` WRITE;
/*!40000 ALTER TABLE `tutor` DISABLE KEYS */;
INSERT INTO `tutor` VALUES (1,'TTR001','Andi Saputra','081234567801','andi.tutor@example.com','Matematika dan Fisika','Aktif','2026-11-26 15:08:28','2026-11-26 15:08:28'),(2,'TTR002','Siti Rahmawati','081234567802','siti.tutor@example.com','Bahasa Inggris','Aktif','2026-11-26 15:08:28','2026-11-26 15:08:28'),(3,'TTR003','Muhammad Rizal','081234567803','rizal.tutor@example.com','Bahasa Indonesia','Aktif','2026-11-26 15:08:28','2026-11-26 15:08:28'),(4,'TTR004','Nur Aisyah','081234567804','aisyah.tutor@example.com','Kimia dan Biologi','Cuti','2026-11-26 15:08:28','2026-11-26 15:08:28'),(5,'TTR005','Fajar Maulana','081234567805','fajar.tutor@example.com','Matematika','Non-Aktif','2026-11-26 15:08:28','2026-11-26 15:08:28');
/*!40000 ALTER TABLE `tutor` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `nama_lengkap` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role` enum('superadmin','admin','siswa_orang_tua') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `id_siswa` int DEFAULT NULL,
  `foto` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'superadmin','$2y$12$2XruUy2p7.q8eL.EbPtQ0eRMMgcMxx/m2Wlk.ZS43NLXjaM5/kzWi','Super Admin',NULL,'superadmin',NULL,NULL,'2026-11-26 12:23:03','2026-11-26 12:23:03'),(2,'admin','$2y$12$4Zfj4ZgA5VqboKd6tmSNeuVOGDhZefKpCXBLKbRvLKjZyh91sP0O.','Admin Smart Education','smarteducationparepare@gmail.com','admin',NULL,NULL,'2026-11-26 12:28:30','2026-11-26 16:10:07'),(3,'ywyetwetrytewy','$2y$12$61eH/Djr.dVdSntBlaVdMuzaxWx7QZ18Y41CKDiOqrijqLnYhpDUa','frfr','hdydyewyrywe@gmail.com','siswa_orang_tua',12,NULL,'2026-11-26 15:00:42','2026-11-26 15:00:42'),(4,'fajar','Siswa12345','Fajar Maulana','fajar@gmail.com','siswa_orang_tua',8,NULL,'2026-11-27 03:50:35','2026-11-27 03:52:41'),(6,'Meyrani','$2y$12$pc.BrjscvJvIHyJgMxJWa.RmzTJJEhg3cxqAvDcbk5x5S5YnGzh9a','Meyrani. R','meyrani@gmail.com','siswa_orang_tua',13,NULL,'2026-11-27 03:57:27','2026-11-27 03:57:27');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-30 18:36:46
