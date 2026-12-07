-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 07, 2026 at 07:29 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_peminjaman_barang`
--

DELIMITER $$
--
-- Procedures
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_ajukan_peminjaman` (IN `p_id_user` INT, IN `p_id_barang` INT, IN `p_jumlah` INT, IN `p_tgl_pinjam` DATE, IN `p_tgl_kembali` DATE)   BEGIN
    DECLARE v_tersedia INT DEFAULT 0;
    DECLARE v_diproses INT DEFAULT 0;
    DECLARE v_id_unit INT DEFAULT NULL;
    DECLARE v_last_unit INT DEFAULT 0;
    DECLARE v_id_terakhir INT DEFAULT 0;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    IF p_jumlah <= 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Jumlah unit harus lebih dari nol';
    END IF;

    IF fn_pinjam_aktif(p_id_user) + p_jumlah > 3 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Maksimal 3 unit peminjaman aktif';
    END IF;

    SELECT COUNT(*) INTO v_tersedia
    FROM unit_barang
    WHERE id_barang = p_id_barang
    AND status_unit = 'tersedia';

    IF v_tersedia < p_jumlah THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Unit barang tidak mencukupi';
    END IF;

    WHILE v_diproses < p_jumlah DO

        SELECT MIN(id_unit) INTO v_id_unit
        FROM unit_barang
        WHERE id_barang = p_id_barang
        AND status_unit = 'tersedia'
        AND id_unit > v_last_unit;

        IF v_id_unit IS NULL THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Unit tersedia tidak ditemukan';
        END IF;

        UPDATE unit_barang
        SET status_unit = 'menunggu'
        WHERE id_unit = v_id_unit
        AND status_unit = 'tersedia';

        IF ROW_COUNT() = 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Unit sudah dipesan pengguna lain';
        END IF;

        INSERT INTO peminjaman (
            id_user,
            id_unit,
            tgl_pinjam,
            tgl_kembali_rencana
        )
        VALUES (
            p_id_user,
            v_id_unit,
            p_tgl_pinjam,
            p_tgl_kembali
        );

        SET v_id_terakhir = LAST_INSERT_ID();
        SET v_last_unit = v_id_unit;
        SET v_diproses = v_diproses + 1;

    END WHILE;

    COMMIT;

    SELECT v_diproses AS jumlah_peminjaman,
           v_id_terakhir AS id_peminjaman_terakhir;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_proses_pengembalian` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT, IN `p_tgl_kembali` DATE, IN `p_kondisi` VARCHAR(20))   BEGIN
    DECLARE v_rencana DATE;
    DECLARE v_status VARCHAR(20);
    DECLARE v_hari INT DEFAULT 0;
    DECLARE v_denda DECIMAL(10,2) DEFAULT 0;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SELECT tgl_kembali_rencana, status
    INTO v_rencana, v_status
    FROM peminjaman
    WHERE id_peminjaman = p_id_peminjaman
    FOR UPDATE;

    IF v_status IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Peminjaman tidak ditemukan';
    END IF;

    IF v_status <> 'disetujui' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Peminjaman belum disetujui atau sudah dikembalikan';
    END IF;

    IF p_tgl_kembali IS NULL OR p_tgl_kembali < v_rencana THEN
        SET v_hari = 0;
    ELSE
        SET v_hari = GREATEST(
            DATEDIFF(p_tgl_kembali, v_rencana),
            0
        );
    END IF;

    SET v_denda = fn_hitung_denda(
        v_rencana,
        p_tgl_kembali,
        1
    );

    INSERT INTO pengembalian (
        id_peminjaman,
        id_petugas,
        tgl_kembali,
        kondisi_kembali,
        hari_terlambat,
        denda
    )
    VALUES (
        p_id_peminjaman,
        p_id_petugas,
        p_tgl_kembali,
        p_kondisi,
        v_hari,
        v_denda
    );

    COMMIT;

    SELECT
        v_hari AS hari_terlambat,
        v_denda AS total_denda,
        'Pengembalian berhasil diproses' AS pesan;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_setujui_peminjaman` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT)   BEGIN
    DECLARE v_id_unit INT DEFAULT NULL;
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_status_unit VARCHAR(20) DEFAULT NULL;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SELECT p.id_unit, p.status, u.status_unit
    INTO v_id_unit, v_status, v_status_unit
    FROM peminjaman p
    JOIN unit_barang u ON p.id_unit = u.id_unit
    WHERE p.id_peminjaman = p_id_peminjaman
    FOR UPDATE;

    IF v_status IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Data peminjaman tidak ditemukan';
    END IF;

    IF v_status <> 'menunggu' OR v_status_unit <> 'menunggu' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Peminjaman tidak dapat disetujui';
    END IF;

    UPDATE unit_barang
    SET status_unit = 'dipinjam'
    WHERE id_unit = v_id_unit;

    UPDATE peminjaman
    SET status = 'disetujui',
        id_petugas = p_id_petugas
    WHERE id_peminjaman = p_id_peminjaman;

    COMMIT;

    SELECT 'Peminjaman berhasil disetujui' AS pesan;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_tolak_peminjaman` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT, IN `p_catatan` VARCHAR(255))   BEGIN
    DECLARE v_id_unit INT DEFAULT NULL;
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_status_unit VARCHAR(20) DEFAULT NULL;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SELECT p.id_unit, p.status, u.status_unit
    INTO v_id_unit, v_status, v_status_unit
    FROM peminjaman p
    JOIN unit_barang u ON p.id_unit = u.id_unit
    WHERE p.id_peminjaman = p_id_peminjaman
    FOR UPDATE;

    IF v_status IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Peminjaman tidak ditemukan';
    END IF;

    IF v_status <> 'menunggu' OR v_status_unit <> 'menunggu' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Peminjaman tidak dapat ditolak';
    END IF;

    UPDATE peminjaman
    SET status = 'ditolak',
        id_petugas = p_id_petugas,
        catatan = p_catatan
    WHERE id_peminjaman = p_id_peminjaman;

    UPDATE unit_barang
    SET status_unit = 'tersedia'
    WHERE id_unit = v_id_unit;

    COMMIT;

    SELECT 'Peminjaman berhasil ditolak' AS pesan;
END$$

--
-- Functions
--
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_hitung_denda` (`p_rencana` DATE, `p_kembali` DATE, `p_jumlah` INT) RETURNS DECIMAL(10,2) DETERMINISTIC BEGIN
    DECLARE v_hari INT;

    SET v_hari = DATEDIFF(p_kembali, p_rencana);

    IF v_hari > 0 THEN
        RETURN v_hari * p_jumlah * 2000;
    END IF;

    RETURN 0;
END$$

CREATE DEFINER=`root`@`localhost` FUNCTION `fn_pinjam_aktif` (`p_id_user` INT) RETURNS INT(11) READS SQL DATA BEGIN
    DECLARE v_total INT DEFAULT 0;

    SELECT COUNT(*)
    INTO v_total
    FROM peminjaman
    WHERE id_user = p_id_user
    AND status IN ('menunggu', 'disetujui');

    RETURN v_total;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `barang`
--

CREATE TABLE `barang` (
  `id_barang` int(11) NOT NULL,
  `id_kategori` int(11) NOT NULL,
  `kode_barang` varchar(20) NOT NULL,
  `barcode_pabrik` varchar(30) DEFAULT NULL,
  `nama_barang` varchar(100) NOT NULL,
  `keterangan` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `barang`
--

INSERT INTO `barang` (`id_barang`, `id_kategori`, `kode_barang`, `barcode_pabrik`, `nama_barang`, `keterangan`) VALUES
(1, 1, 'BRG-001', NULL, 'Laptop Praktik', NULL),
(2, 1, 'BRG-002', NULL, 'Mouse USB', NULL),
(3, 2, 'BRG-003', NULL, 'Router MikroTik', NULL),
(4, 2, 'BRG-004', NULL, 'Switch 8 Port', NULL),
(5, 2, 'BRG-005', NULL, 'Crimping Tool', NULL),
(6, 3, 'BRG-006', NULL, 'Multimeter Digital', NULL),
(7, 3, 'BRG-007', NULL, 'Solder Set', NULL),
(8, 4, 'BRG-008', NULL, 'Proyektor', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `kategori`
--

CREATE TABLE `kategori` (
  `id_kategori` int(11) NOT NULL,
  `nama_kategori` varchar(50) NOT NULL,
  `deskripsi` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `kategori`
--

INSERT INTO `kategori` (`id_kategori`, `nama_kategori`, `deskripsi`) VALUES
(1, 'Komputer', NULL),
(2, 'Jaringan', NULL),
(3, 'Elektronika', NULL),
(4, 'Presentasi', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `log_aktivitas`
--

CREATE TABLE `log_aktivitas` (
  `id_log` int(11) NOT NULL,
  `id_user` int(11) DEFAULT NULL,
  `aktivitas` varchar(100) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `log_aktivitas`
--

INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES
(1, 3, 'PENGAJUAN PEMINJAMAN', 'ID peminjaman: 2, ID unit: 16', '2026-12-07 03:05:57'),
(2, 2, 'STATUS DITOLAK', 'Status berubah dari menunggu menjadi ditolak. ID peminjaman: 2', '2026-12-07 03:06:05'),
(3, 2, 'STATUS DIKEMBALIKAN', 'Status berubah dari disetujui menjadi dikembalikan. ID peminjaman: 1', '2026-12-07 03:06:13'),
(4, 3, 'PENGAJUAN PEMINJAMAN', 'ID peminjaman: 3, ID unit: 1', '2026-12-07 03:10:00'),
(5, 3, 'PENGAJUAN PEMINJAMAN', 'ID peminjaman: 4, ID unit: 16', '2026-12-07 03:10:00'),
(6, 3, 'PENGAJUAN PEMINJAMAN', 'ID peminjaman: 5, ID unit: 38', '2026-12-07 03:10:00'),
(7, 1, 'STATUS DISETUJUI', 'Status berubah dari menunggu menjadi disetujui. ID peminjaman: 3', '2026-12-07 04:06:07'),
(8, 1, 'STATUS DIKEMBALIKAN', 'Status berubah dari disetujui menjadi dikembalikan. ID peminjaman: 3', '2026-12-07 04:06:17');

-- --------------------------------------------------------

--
-- Table structure for table `peminjaman`
--

CREATE TABLE `peminjaman` (
  `id_peminjaman` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `id_unit` int(11) NOT NULL,
  `id_petugas` int(11) DEFAULT NULL,
  `tgl_pengajuan` datetime NOT NULL DEFAULT current_timestamp(),
  `tgl_pinjam` date NOT NULL,
  `tgl_kembali_rencana` date NOT NULL,
  `status` enum('menunggu','disetujui','ditolak','dikembalikan') NOT NULL DEFAULT 'menunggu',
  `catatan` varchar(255) DEFAULT NULL
) ;

--
-- Dumping data for table `peminjaman`
--

INSERT INTO `peminjaman` (`id_peminjaman`, `id_user`, `id_unit`, `id_petugas`, `tgl_pengajuan`, `tgl_pinjam`, `tgl_kembali_rencana`, `status`, `catatan`) VALUES
(1, 4, 1, 2, '2026-12-07 10:00:15', '2026-12-07', '2026-12-09', 'dikembalikan', NULL),
(2, 3, 16, 2, '2026-12-07 10:05:57', '2026-12-07', '2026-12-09', 'ditolak', 'Pengajuan ditolak untuk pengujian'),
(3, 3, 1, 1, '2026-12-07 10:10:00', '2026-12-07', '2026-12-10', 'dikembalikan', NULL),
(4, 3, 16, NULL, '2026-12-07 10:10:00', '2026-12-07', '2026-12-10', 'menunggu', NULL),
(5, 3, 38, NULL, '2026-12-07 10:10:00', '2026-12-07', '2026-12-10', 'menunggu', NULL);

--
-- Triggers `peminjaman`
--
DELIMITER $$
CREATE TRIGGER `trg_peminjaman_ai_log` AFTER INSERT ON `peminjaman` FOR EACH ROW BEGIN
    INSERT INTO log_aktivitas (
        id_user,
        aktivitas,
        keterangan
    )
    VALUES (
        NEW.id_user,
        'PENGAJUAN PEMINJAMAN',
        CONCAT(
            'ID peminjaman: ', NEW.id_peminjaman,
            ', ID unit: ', NEW.id_unit
        )
    );
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_peminjaman_au_log` AFTER UPDATE ON `peminjaman` FOR EACH ROW BEGIN
    IF OLD.status <> NEW.status THEN
        INSERT INTO log_aktivitas (
            id_user,
            aktivitas,
            keterangan
        )
        VALUES (
            COALESCE(NEW.id_petugas, NEW.id_user),
            CONCAT('STATUS ', UPPER(NEW.status)),
            CONCAT(
                'Status berubah dari ',
                OLD.status,
                ' menjadi ',
                NEW.status,
                '. ID peminjaman: ',
                NEW.id_peminjaman
            )
        );
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `pengembalian`
--

CREATE TABLE `pengembalian` (
  `id_pengembalian` int(11) NOT NULL,
  `id_peminjaman` int(11) NOT NULL,
  `id_petugas` int(11) NOT NULL,
  `tgl_kembali` date NOT NULL,
  `kondisi_kembali` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `hari_terlambat` int(11) NOT NULL DEFAULT 0,
  `denda` decimal(10,2) NOT NULL DEFAULT 0.00,
  `catatan` varchar(255) DEFAULT NULL
) ;

--
-- Dumping data for table `pengembalian`
--

INSERT INTO `pengembalian` (`id_pengembalian`, `id_peminjaman`, `id_petugas`, `tgl_kembali`, `kondisi_kembali`, `hari_terlambat`, `denda`, `catatan`) VALUES
(1, 1, 2, '2026-12-12', 'baik', 3, 6000.00, NULL),
(2, 3, 1, '2026-12-07', 'baik', 0, 0.00, NULL);

--
-- Triggers `pengembalian`
--
DELIMITER $$
CREATE TRIGGER `trg_pengembalian_ai` AFTER INSERT ON `pengembalian` FOR EACH ROW BEGIN

    UPDATE unit_barang u
    JOIN peminjaman p
        ON p.id_unit = u.id_unit
    SET
        u.kondisi = NEW.kondisi_kembali,
        u.status_unit = CASE
            WHEN NEW.kondisi_kembali = 'baik'
                THEN 'tersedia'
            ELSE 'perbaikan'
        END
    WHERE p.id_peminjaman = NEW.id_peminjaman;

    UPDATE peminjaman
    SET status = 'dikembalikan'
    WHERE id_peminjaman = NEW.id_peminjaman;

END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `unit_barang`
--

CREATE TABLE `unit_barang` (
  `id_unit` int(11) NOT NULL,
  `id_barang` int(11) NOT NULL,
  `kode_aset` varchar(30) NOT NULL,
  `nomor_seri` varchar(100) DEFAULT NULL,
  `tahun_perolehan` year(4) DEFAULT NULL,
  `lokasi` varchar(100) DEFAULT NULL,
  `kelompok_meja` varchar(50) DEFAULT NULL,
  `kondisi` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `status_unit` enum('tersedia','menunggu','dipinjam','perbaikan','hilang') NOT NULL DEFAULT 'tersedia',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `unit_barang`
--

INSERT INTO `unit_barang` (`id_unit`, `id_barang`, `kode_aset`, `nomor_seri`, `tahun_perolehan`, `lokasi`, `kelompok_meja`, `kondisi`, `status_unit`, `created_at`) VALUES
(1, 1, 'LPT-0001', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(2, 1, 'LPT-0002', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(3, 1, 'LPT-0003', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(4, 1, 'LPT-0004', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(5, 1, 'LPT-0005', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(6, 1, 'LPT-0006', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(7, 1, 'LPT-0007', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(8, 1, 'LPT-0008', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(9, 1, 'LPT-0009', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(10, 1, 'LPT-0010', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(16, 2, 'MSE-0001', NULL, NULL, NULL, NULL, 'baik', 'menunggu', '2026-12-07 02:55:49'),
(17, 2, 'MSE-0002', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(18, 2, 'MSE-0003', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(19, 2, 'MSE-0004', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(20, 2, 'MSE-0005', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(21, 2, 'MSE-0006', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(22, 2, 'MSE-0007', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(23, 2, 'MSE-0008', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(24, 2, 'MSE-0009', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(25, 2, 'MSE-0010', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(26, 2, 'MSE-0011', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(27, 2, 'MSE-0012', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(28, 2, 'MSE-0013', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(29, 2, 'MSE-0014', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(30, 2, 'MSE-0015', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(31, 3, 'RTR-0001', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(32, 3, 'RTR-0002', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(33, 3, 'RTR-0003', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(34, 3, 'RTR-0004', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(35, 3, 'RTR-0005', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(38, 4, 'SWT-0001', NULL, NULL, NULL, NULL, 'baik', 'menunggu', '2026-12-07 02:55:49'),
(39, 4, 'SWT-0002', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(40, 4, 'SWT-0003', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(41, 4, 'SWT-0004', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(42, 4, 'SWT-0005', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(43, 4, 'SWT-0006', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(45, 5, 'TLS-0001', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(46, 5, 'TLS-0002', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(47, 5, 'TLS-0003', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(48, 5, 'TLS-0004', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(49, 5, 'TLS-0005', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(50, 5, 'TLS-0006', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(51, 5, 'TLS-0007', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(52, 5, 'TLS-0008', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(60, 6, 'MTR-0001', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(61, 6, 'MTR-0002', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(62, 6, 'MTR-0003', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(63, 6, 'MTR-0004', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(64, 6, 'MTR-0005', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(65, 6, 'MTR-0006', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(67, 7, 'TLS-0009', NULL, NULL, NULL, NULL, 'rusak ringan', 'tersedia', '2026-12-07 02:55:49'),
(68, 7, 'TLS-0010', NULL, NULL, NULL, NULL, 'rusak ringan', 'tersedia', '2026-12-07 02:55:49'),
(69, 7, 'TLS-0011', NULL, NULL, NULL, NULL, 'rusak ringan', 'tersedia', '2026-12-07 02:55:49'),
(70, 7, 'TLS-0012', NULL, NULL, NULL, NULL, 'rusak ringan', 'tersedia', '2026-12-07 02:55:49'),
(71, 7, 'TLS-0013', NULL, NULL, NULL, NULL, 'rusak ringan', 'tersedia', '2026-12-07 02:55:49'),
(74, 8, 'PRJ-0001', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(75, 8, 'PRJ-0002', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49'),
(76, 8, 'PRJ-0003', NULL, NULL, NULL, NULL, 'baik', 'tersedia', '2026-12-07 02:55:49');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id_user` int(11) NOT NULL,
  `nama_lengkap` varchar(100) NOT NULL,
  `kelas_instansi` varchar(100) DEFAULT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','petugas','peminjam') NOT NULL DEFAULT 'peminjam',
  `no_telp` varchar(15) DEFAULT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id_user`, `nama_lengkap`, `kelas_instansi`, `username`, `password`, `role`, `no_telp`, `status`, `created_at`) VALUES
(1, 'Administrator', NULL, 'admin', '$2y$10$GYI.0o7eLt9X2Ohmmcy11ucygSAYb9k87M2nbamJ7VBBV1SQGLdvO', 'admin', '081200000001', 'aktif', '2026-12-07 02:55:49'),
(2, 'Budi Petugas', NULL, 'petugas1', '$2y$10$80YVhF40Q5srZLH8gUlblO75DwtznUI.5ZjgHs1Yx9v/hbQk63Wj2', 'petugas', '081200000002', 'aktif', '2026-12-07 02:55:49'),
(3, 'Siti Aminah', NULL, 'siswa1', '$2y$10$/yy5aU6xlVEguo3IPQ0Z3eTBQAQh4HhshYBLOEkRdH1eWUm53HNC2', 'peminjam', '081200000003', 'aktif', '2026-12-07 02:55:49'),
(4, 'Andi Pratama', NULL, 'siswa2', '$2y$10$c/hy2sModFVPKcjKA1c7YOT7ORvCjhb.eKrp1eUz51F9yYka/9Zmu', 'peminjam', '081200000004', 'aktif', '2026-12-07 02:55:49');

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_inventaris_barang`
-- (See below for the actual view)
--
CREATE TABLE `v_inventaris_barang` (
`id_barang` int(11)
,`kode_barang` varchar(20)
,`barcode_pabrik` varchar(30)
,`nama_barang` varchar(100)
,`nama_kategori` varchar(50)
,`kondisi_unit` mediumtext
,`stok_tersedia` decimal(22,0)
,`sedang_dipinjam` decimal(22,0)
,`menunggu_persetujuan` decimal(22,0)
,`dalam_perbaikan` decimal(22,0)
,`total_aset` bigint(21)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_label_aset`
-- (See below for the actual view)
--
CREATE TABLE `v_label_aset` (
`id_unit` int(11)
,`kode_aset` varchar(30)
,`nomor_seri` varchar(100)
,`kode_barang` varchar(20)
,`barcode_pabrik` varchar(30)
,`nama_barang` varchar(100)
,`nama_kategori` varchar(50)
,`tahun_perolehan` year(4)
,`lokasi` varchar(100)
,`kelompok_meja` varchar(50)
,`kondisi` enum('baik','rusak ringan','rusak berat')
,`status_unit` enum('tersedia','menunggu','dipinjam','perbaikan','hilang')
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_laporan_peminjaman`
-- (See below for the actual view)
--
CREATE TABLE `v_laporan_peminjaman` (
`id_peminjaman` int(11)
,`peminjam` varchar(100)
,`nama_barang` varchar(100)
,`nama_kategori` varchar(50)
,`kode_aset` varchar(30)
,`jumlah` int(1)
,`tgl_pinjam` date
,`tgl_kembali_rencana` date
,`tgl_kembali` date
,`denda` decimal(10,2)
,`status` enum('menunggu','disetujui','ditolak','dikembalikan')
);

-- --------------------------------------------------------

--
-- Structure for view `v_inventaris_barang`
--
DROP TABLE IF EXISTS `v_inventaris_barang`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_inventaris_barang`  AS SELECT `b`.`id_barang` AS `id_barang`, `b`.`kode_barang` AS `kode_barang`, `b`.`barcode_pabrik` AS `barcode_pabrik`, `b`.`nama_barang` AS `nama_barang`, `k`.`nama_kategori` AS `nama_kategori`, group_concat(distinct `ub`.`kondisi` order by `ub`.`kondisi` ASC separator ', ') AS `kondisi_unit`, sum(case when `ub`.`status_unit` = 'tersedia' then 1 else 0 end) AS `stok_tersedia`, sum(case when `ub`.`status_unit` = 'dipinjam' then 1 else 0 end) AS `sedang_dipinjam`, sum(case when `ub`.`status_unit` = 'menunggu' then 1 else 0 end) AS `menunggu_persetujuan`, sum(case when `ub`.`status_unit` = 'perbaikan' then 1 else 0 end) AS `dalam_perbaikan`, count(`ub`.`id_unit`) AS `total_aset` FROM ((`barang` `b` join `kategori` `k` on(`b`.`id_kategori` = `k`.`id_kategori`)) left join `unit_barang` `ub` on(`b`.`id_barang` = `ub`.`id_barang`)) GROUP BY `b`.`id_barang`, `b`.`kode_barang`, `b`.`barcode_pabrik`, `b`.`nama_barang`, `k`.`nama_kategori` ;

-- --------------------------------------------------------

--
-- Structure for view `v_label_aset`
--
DROP TABLE IF EXISTS `v_label_aset`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_label_aset`  AS SELECT `ub`.`id_unit` AS `id_unit`, `ub`.`kode_aset` AS `kode_aset`, `ub`.`nomor_seri` AS `nomor_seri`, `b`.`kode_barang` AS `kode_barang`, `b`.`barcode_pabrik` AS `barcode_pabrik`, `b`.`nama_barang` AS `nama_barang`, `k`.`nama_kategori` AS `nama_kategori`, `ub`.`tahun_perolehan` AS `tahun_perolehan`, `ub`.`lokasi` AS `lokasi`, `ub`.`kelompok_meja` AS `kelompok_meja`, `ub`.`kondisi` AS `kondisi`, `ub`.`status_unit` AS `status_unit` FROM ((`unit_barang` `ub` join `barang` `b` on(`ub`.`id_barang` = `b`.`id_barang`)) join `kategori` `k` on(`b`.`id_kategori` = `k`.`id_kategori`)) ;

-- --------------------------------------------------------

--
-- Structure for view `v_laporan_peminjaman`
--
DROP TABLE IF EXISTS `v_laporan_peminjaman`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_laporan_peminjaman`  AS SELECT `p`.`id_peminjaman` AS `id_peminjaman`, `u`.`nama_lengkap` AS `peminjam`, `b`.`nama_barang` AS `nama_barang`, `k`.`nama_kategori` AS `nama_kategori`, `ub`.`kode_aset` AS `kode_aset`, 1 AS `jumlah`, `p`.`tgl_pinjam` AS `tgl_pinjam`, `p`.`tgl_kembali_rencana` AS `tgl_kembali_rencana`, `pg`.`tgl_kembali` AS `tgl_kembali`, coalesce(`pg`.`denda`,0) AS `denda`, `p`.`status` AS `status` FROM (((((`peminjaman` `p` join `users` `u` on(`p`.`id_user` = `u`.`id_user`)) join `unit_barang` `ub` on(`p`.`id_unit` = `ub`.`id_unit`)) join `barang` `b` on(`ub`.`id_barang` = `b`.`id_barang`)) join `kategori` `k` on(`b`.`id_kategori` = `k`.`id_kategori`)) left join `pengembalian` `pg` on(`p`.`id_peminjaman` = `pg`.`id_peminjaman`)) ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `barang`
--
ALTER TABLE `barang`
  ADD PRIMARY KEY (`id_barang`),
  ADD UNIQUE KEY `kode_barang` (`kode_barang`),
  ADD KEY `fk_barang_kategori` (`id_kategori`),
  ADD KEY `idx_barang_nama` (`nama_barang`);

--
-- Indexes for table `kategori`
--
ALTER TABLE `kategori`
  ADD PRIMARY KEY (`id_kategori`),
  ADD UNIQUE KEY `nama_kategori` (`nama_kategori`);

--
-- Indexes for table `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  ADD PRIMARY KEY (`id_log`),
  ADD KEY `fk_log_user` (`id_user`),
  ADD KEY `idx_log_waktu` (`waktu`);

--
-- Indexes for table `peminjaman`
--
ALTER TABLE `peminjaman`
  ADD PRIMARY KEY (`id_peminjaman`),
  ADD KEY `fk_pinjam_unit` (`id_unit`),
  ADD KEY `fk_pinjam_petugas` (`id_petugas`),
  ADD KEY `idx_peminjaman_status` (`status`),
  ADD KEY `idx_peminjaman_user` (`id_user`);

--
-- Indexes for table `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD PRIMARY KEY (`id_pengembalian`),
  ADD UNIQUE KEY `id_peminjaman` (`id_peminjaman`),
  ADD KEY `fk_kembali_petugas` (`id_petugas`);

--
-- Indexes for table `unit_barang`
--
ALTER TABLE `unit_barang`
  ADD PRIMARY KEY (`id_unit`),
  ADD UNIQUE KEY `kode_aset` (`kode_aset`),
  ADD UNIQUE KEY `nomor_seri` (`nomor_seri`),
  ADD KEY `fk_unit_barang` (`id_barang`),
  ADD KEY `idx_unit_status` (`status_unit`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id_user`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `barang`
--
ALTER TABLE `barang`
  MODIFY `id_barang` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `kategori`
--
ALTER TABLE `kategori`
  MODIFY `id_kategori` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  MODIFY `id_log` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `peminjaman`
--
ALTER TABLE `peminjaman`
  MODIFY `id_peminjaman` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pengembalian`
--
ALTER TABLE `pengembalian`
  MODIFY `id_pengembalian` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `unit_barang`
--
ALTER TABLE `unit_barang`
  MODIFY `id_unit` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=77;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id_user` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `barang`
--
ALTER TABLE `barang`
  ADD CONSTRAINT `fk_barang_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON UPDATE CASCADE;

--
-- Constraints for table `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  ADD CONSTRAINT `fk_log_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `peminjaman`
--
ALTER TABLE `peminjaman`
  ADD CONSTRAINT `fk_pinjam_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pinjam_unit` FOREIGN KEY (`id_unit`) REFERENCES `unit_barang` (`id_unit`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pinjam_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE;

--
-- Constraints for table `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD CONSTRAINT `fk_kembali_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_kembali_pinjam` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON UPDATE CASCADE;

--
-- Constraints for table `unit_barang`
--
ALTER TABLE `unit_barang`
  ADD CONSTRAINT `fk_unit_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
