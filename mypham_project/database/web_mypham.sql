-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 06, 2026 at 01:49 PM
-- Server version: 10.11.19-MariaDB
-- PHP Version: 8.4.28

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `web_mypham`
--

-- --------------------------------------------------------

--
-- Table structure for table `chi_tiet_don_hang`
--

CREATE TABLE `chi_tiet_don_hang` (
  `id` int(11) NOT NULL,
  `don_hang_id` int(11) NOT NULL,
  `san_pham_id` int(11) NOT NULL,
  `ten_san_pham` varchar(255) NOT NULL,
  `gia` decimal(12,2) NOT NULL,
  `so_luong` int(11) NOT NULL,
  `thanh_tien` decimal(12,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `chi_tiet_don_hang`
--

INSERT INTO `chi_tiet_don_hang` (`id`, `don_hang_id`, `san_pham_id`, `ten_san_pham`, `gia`, `so_luong`, `thanh_tien`) VALUES
(1, 1, 8, 'Body lotion', 220000.00, 1, 220000.00),
(2, 2, 3, 'Serum dưỡng da', 329000.00, 1, 329000.00),
(3, 3, 6, 'Tẩy trang', 215000.00, 1, 215000.00),
(4, 4, 9, 'Nước hoa chiết hương hoa', 159000.00, 1, 159000.00),
(5, 5, 6, 'Tẩy trang', 215000.00, 1, 215000.00),
(6, 6, 5, 'Kem chống nắng', 299000.00, 2, 598000.00);

-- --------------------------------------------------------

--
-- Table structure for table `chi_tiet_gio_hang`
--

CREATE TABLE `chi_tiet_gio_hang` (
  `id` int(11) NOT NULL,
  `gio_hang_id` int(11) NOT NULL,
  `san_pham_id` int(11) NOT NULL,
  `so_luong` int(11) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `danh_gia_san_pham`
--

CREATE TABLE `danh_gia_san_pham` (
  `id` int(11) NOT NULL,
  `san_pham_id` int(11) NOT NULL,
  `nguoi_dung_id` int(11) NOT NULL,
  `don_hang_id` int(11) NOT NULL,
  `so_sao` tinyint(4) NOT NULL,
  `noi_dung` text NOT NULL,
  `ngay_tao` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `danh_muc`
--

CREATE TABLE `danh_muc` (
  `id` int(11) NOT NULL,
  `ten_danh_muc` varchar(100) NOT NULL,
  `danh_muc_cha_id` int(11) DEFAULT NULL,
  `mo_ta` text DEFAULT NULL,
  `trang_thai` varchar(20) NOT NULL DEFAULT 'hoat_dong'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `danh_muc`
--

INSERT INTO `danh_muc` (`id`, `ten_danh_muc`, `danh_muc_cha_id`, `mo_ta`, `trang_thai`) VALUES
(1, 'Chăm sóc da', NULL, 'Các sản phẩm chăm sóc da', 'hoat_dong'),
(2, 'Trang điểm', NULL, 'Các sản phẩm trang điểm', 'hoat_dong'),
(3, 'Chăm sóc tóc', NULL, 'Các sản phẩm chăm sóc tóc', 'hoat_dong'),
(4, 'Chăm sóc cơ thể', NULL, 'Các sản phẩm chăm sóc cơ thể', 'hoat_dong'),
(5, 'Nước hoa', NULL, 'Các sản phẩm nước hoa', 'hoat_dong'),
(6, 'Son', NULL, 'Bóng nhãy sắc sảo', 'hoat_dong'),
(7, 'kem dưỡng thể hhh', NULL, 'phương linh vợ hhh', 'an'),
(8, 'Skin Care', NULL, 'Chăm sóc da mặt', 'hoat_dong'),
(9, 'Makeup', NULL, 'Trang điểm', 'hoat_dong'),
(10, 'Chăm sóc cơ thể & tóc', NULL, 'Chăm sóc body và tóc', 'hoat_dong'),
(11, 'Nước hoa & hương thơm', NULL, 'Nước hoa và sản phẩm tạo hương', 'hoat_dong'),
(12, 'Dụng cụ & phụ kiện', NULL, 'Dụng cụ và phụ kiện làm đẹp', 'hoat_dong'),
(13, 'Sữa rửa mặt', 8, 'Sản phẩm làm sạch da mặt', 'hoat_dong'),
(14, 'Toner', 8, 'Nước cân bằng da', 'hoat_dong'),
(15, 'Serum', 8, 'Tinh chất dưỡng da', 'hoat_dong'),
(16, 'Kem dưỡng ẩm', 8, 'Sản phẩm dưỡng ẩm da mặt', 'hoat_dong'),
(17, 'Kem chống nắng', 8, 'Sản phẩm bảo vệ da khỏi tia UV', 'hoat_dong'),
(18, 'Mặt nạ', 8, 'Các loại mặt nạ chăm sóc da', 'hoat_dong'),
(19, 'Kem nền', 9, 'Sản phẩm nền trang điểm', 'hoat_dong'),
(20, 'Phấn phủ', 9, 'Sản phẩm phủ và cố định lớp nền', 'hoat_dong'),
(21, 'Son môi', 9, 'Các sản phẩm trang điểm môi', 'hoat_dong'),
(22, 'Má hồng', 9, 'Sản phẩm trang điểm má', 'hoat_dong'),
(23, 'Kẻ mắt', 9, 'Sản phẩm kẻ viền mắt', 'hoat_dong'),
(24, 'Mascara', 9, 'Sản phẩm trang điểm mi', 'hoat_dong'),
(25, 'Bảng màu mắt', 9, 'Các bảng màu trang điểm mắt', 'hoat_dong'),
(26, 'Sữa tắm', 10, 'Sản phẩm làm sạch cơ thể', 'hoat_dong'),
(27, 'Tẩy tế bào chết body', 10, 'Sản phẩm tẩy tế bào chết cơ thể', 'hoat_dong'),
(28, 'Dưỡng thể', 10, 'Sản phẩm dưỡng da cơ thể', 'hoat_dong'),
(29, 'Dầu gội', 10, 'Sản phẩm làm sạch tóc', 'hoat_dong'),
(30, 'Dầu xả', 10, 'Sản phẩm chăm sóc tóc', 'hoat_dong'),
(31, 'Tinh dầu dưỡng tóc', 10, 'Sản phẩm dưỡng tóc', 'hoat_dong'),
(32, 'Nước hoa chiết', 11, 'Nước hoa dạng chiết', 'hoat_dong'),
(33, 'Nước hoa fullsize', 11, 'Nước hoa dung tích đầy đủ', 'hoat_dong'),
(34, 'Body mist', 11, 'Xịt thơm toàn thân', 'hoat_dong'),
(35, 'Nến thơm', 11, 'Sản phẩm tạo hương thơm', 'hoat_dong'),
(36, 'Cọ trang điểm', 12, 'Các loại cọ trang điểm', 'hoat_dong'),
(37, 'Bông mút', 12, 'Dụng cụ tán mỹ phẩm', 'hoat_dong'),
(38, 'Kẹp bấm mi', 12, 'Dụng cụ bấm mi', 'hoat_dong'),
(39, 'Máy rửa mặt', 12, 'Thiết bị làm sạch da mặt', 'hoat_dong'),
(40, 'Bông tẩy trang', 12, 'Sản phẩm hỗ trợ tẩy trang', 'hoat_dong'),
(41, 'Hộp/set quà tặng làm đẹp', 12, 'Hộp và bộ quà tặng mỹ phẩm', 'hoat_dong'),
(47, 'Tẩy trang', 8, 'Sản phẩm làm sạch lớp trang điểm và bụi bẩn', 'hoat_dong');

-- --------------------------------------------------------

--
-- Table structure for table `don_hang`
--

CREATE TABLE `don_hang` (
  `id` int(11) NOT NULL,
  `nguoi_dung_id` int(11) NOT NULL,
  `ho_ten_nguoi_nhan` varchar(100) NOT NULL,
  `so_dien_thoai` varchar(15) NOT NULL,
  `dia_chi` text NOT NULL,
  `tong_tien` decimal(12,2) NOT NULL DEFAULT 0.00,
  `phuong_thuc_thanh_toan` varchar(50) DEFAULT NULL,
  `trang_thai` varchar(50) DEFAULT 'cho_xac_nhan',
  `ngay_dat` timestamp NULL DEFAULT current_timestamp(),
  `kho_da_xu_ly` tinyint(1) NOT NULL DEFAULT 0,
  `ma_khuyen_mai_ap_dung` varchar(50) DEFAULT NULL,
  `tien_giam` decimal(12,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `don_hang`
--

INSERT INTO `don_hang` (`id`, `nguoi_dung_id`, `ho_ten_nguoi_nhan`, `so_dien_thoai`, `dia_chi`, `tong_tien`, `phuong_thuc_thanh_toan`, `trang_thai`, `ngay_dat`, `kho_da_xu_ly`, `ma_khuyen_mai_ap_dung`, `tien_giam`) VALUES
(1, 8, 'Phanh', '0339562867', 'hu', 220000.00, 'COD', 'da_huy', '2026-12-03 18:07:17', 0, NULL, 0.00),
(2, 8, 'Phanh', '0339562867', 'bg', 329000.00, 'Chuyển khoản ngân hàng', 'da_huy', '2026-12-03 18:09:54', 0, NULL, 0.00),
(3, 8, 'Phanh', '0339562867', 'nh', 215000.00, 'COD', 'hoan_thanh', '2026-12-04 01:42:07', 1, NULL, 0.00),
(4, 8, 'Phanh', '0339562867', 'nhi', 159000.00, 'COD', 'da_xac_nhan', '2026-12-04 02:15:09', 1, NULL, 0.00),
(5, 8, 'Phanh', '0339562867', 'só 48 bala bala', 215000.00, 'COD', 'hoan_thanh', '2026-12-04 02:22:25', 1, NULL, 0.00),
(6, 8, 'Phanh', '0339562867', 'cc', 598000.00, 'COD', 'hoan_thanh', '2026-12-05 15:09:24', 1, NULL, 0.00);

-- --------------------------------------------------------

--
-- Table structure for table `gio_hang`
--

CREATE TABLE `gio_hang` (
  `id` int(11) NOT NULL,
  `nguoi_dung_id` int(11) NOT NULL,
  `ngay_tao` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `khuyen_mai`
--

CREATE TABLE `khuyen_mai` (
  `id` int(11) NOT NULL,
  `ten_khuyen_mai` varchar(150) NOT NULL,
  `ma_khuyen_mai` varchar(50) DEFAULT NULL,
  `mo_ta` text DEFAULT NULL,
  `loai_giam` varchar(20) NOT NULL,
  `gia_tri` decimal(12,2) NOT NULL,
  `don_hang_toi_thieu` decimal(12,2) NOT NULL DEFAULT 0.00,
  `ngay_bat_dau` datetime NOT NULL,
  `ngay_ket_thuc` datetime NOT NULL,
  `trang_thai` varchar(20) NOT NULL DEFAULT 'hoat_dong',
  `ngay_tao` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `khuyen_mai`
--

INSERT INTO `khuyen_mai` (`id`, `ten_khuyen_mai`, `ma_khuyen_mai`, `mo_ta`, `loai_giam`, `gia_tri`, `don_hang_toi_thieu`, `ngay_bat_dau`, `ngay_ket_thuc`, `trang_thai`, `ngay_tao`) VALUES
(1, 'Mua 1 Tặng 1', 'NHI20', NULL, 'tien_mat', 0.08, 10000.00, '2026-12-16 11:40:00', '2026-12-31 12:46:00', 'hoat_dong', '2026-12-03 13:40:53');

-- --------------------------------------------------------

--
-- Table structure for table `lich_su_kho`
--

CREATE TABLE `lich_su_kho` (
  `id` int(11) NOT NULL,
  `san_pham_id` int(11) DEFAULT NULL,
  `ten_san_pham` varchar(255) NOT NULL,
  `so_luong_cu` int(11) NOT NULL,
  `so_luong_moi` int(11) NOT NULL,
  `chenh_lech` int(11) NOT NULL,
  `ghi_chu` varchar(500) NOT NULL,
  `nguoi_thuc_hien_id` int(11) DEFAULT NULL,
  `ngay_dieu_chinh` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `lich_su_kho`
--

INSERT INTO `lich_su_kho` (`id`, `san_pham_id`, `ten_san_pham`, `so_luong_cu`, `so_luong_moi`, `chenh_lech`, `ghi_chu`, `nguoi_thuc_hien_id`, `ngay_dieu_chinh`) VALUES
(1, 18, 'Hộp quà tặng làm đẹp', 10, 22, 12, 'mf', 4, '2026-12-05 21:56:56'),
(2, 18, 'Hộp quà tặng làm đẹp', 22, 15, -7, 'điều chỉnh', 4, '2026-12-05 21:59:13'),
(3, 18, 'Hộp quà tặng làm đẹp', 15, 0, -15, 'hết hàng', 4, '2026-12-05 22:01:54'),
(4, 18, 'Hộp quà tặng làm đẹp', 0, 5, 5, 'mmm', 4, '2026-12-05 22:04:14'),
(5, 18, 'Hộp quà tặng làm đẹp', 5, 18, 13, 'm', 4, '2026-12-05 22:06:16');

-- --------------------------------------------------------

--
-- Table structure for table `nguoi_dung`
--

CREATE TABLE `nguoi_dung` (
  `id` int(11) NOT NULL,
  `ho_ten` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `mat_khau` varchar(255) NOT NULL,
  `so_dien_thoai` varchar(15) DEFAULT NULL,
  `vai_tro` varchar(30) DEFAULT 'khach_hang',
  `ngay_tao` timestamp NULL DEFAULT current_timestamp(),
  `trang_thai` varchar(20) NOT NULL DEFAULT 'hoat_dong'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `nguoi_dung`
--

INSERT INTO `nguoi_dung` (`id`, `ho_ten`, `email`, `mat_khau`, `so_dien_thoai`, `vai_tro`, `ngay_tao`, `trang_thai`) VALUES
(1, 'Phương Ng Uyển', 'anhhziyy@gmail.com', '$2y$12$did7wNB5D0Ju06ulfS6nQO9Pj.ct4PkH4W5.fXoSZkux8wlQqzIXS', '0339562867', 'khach_hang', '2026-11-29 19:20:26', 'khoa'),
(2, 'Phương Ng Uyển', 'nhi@gmail.com', '$2y$12$LCdGyZHu.mPUCVZ2RTqrP.y55QN0ePIHT.U7v8nHC6FzMcO.158NW', '033956286e', 'khach_hang', '2026-11-30 01:18:21', 'khoa'),
(3, 'Phương Ng Uyển', 'anhh@gmail.com', '$2y$12$RQUnpm8InUk1Ae6HvdMtSe9Uwl36PQ5EEmiDEQ.ZdTTAF.Tk9VUq2', '0339562867', 'khach_hang', '2026-11-30 01:19:32', 'khoa'),
(4, 'Quan Tri Vien', 'admin@lumibeauty.vn', '$2y$12$s0WQkbKapHvga7UJzFJ1WuBW41KuOU7fAVPRem9eBN5W.imrRwDh2', '0123456789', 'quan_tri', '2026-11-30 01:33:19', 'hoat_dong'),
(5, 'Phương Ng Uyển', 'phanh@gmail.com', '$2y$12$YiF6qH0jEdMTeFJE1qaTBOpWnKHSFBkh62srOecARD4suT20fW0XG', '0339562867', 'khach_hang', '2026-11-30 03:16:17', 'khoa'),
(6, 'thầy chí', 'chi@gmail.com', '$2y$12$G0qtaiHlO1kjtcLU3F6nK.wMYFsUGKUh3OVvVAa7MJ61SoNf8NTPK', '0000000000', 'khach_hang', '2026-11-30 03:29:55', 'hoat_dong'),
(7, 'Phạm Thị Thu Trang', 'phamthutrang05072006@gmail.com', '$2y$12$U9ZqaxvhQPTONvB0C2TGs.gybWS7y6u8sJlY3Gmk8REJyvCP.PF2O', '0973019614', 'khach_hang', '2026-12-03 14:37:34', 'hoat_dong'),
(8, 'Phanh', 'phanh00@gmail.com', '$2y$12$3qptGFK1aTNlta8jeTWrH..V7hxlZm/H7SPM810Jyz1A6GjkBRCh6', '0435611854', 'khach_hang', '2026-12-03 14:51:40', 'hoat_dong'),
(9, 'Anh', 'anh00@gmail.com', '$2y$12$NP/WH2/JVQ4cJyiSIJXobe4LjBJjq3r/E3bid2ywY0pLwf/O8/YEW', '098765432', 'quan_ly', '2026-12-05 16:34:35', 'hoat_dong');

-- --------------------------------------------------------

--
-- Table structure for table `san_pham`
--

CREATE TABLE `san_pham` (
  `id` int(11) NOT NULL,
  `ma_san_pham` varchar(50) DEFAULT NULL,
  `ten_san_pham` varchar(255) NOT NULL,
  `danh_muc_id` int(11) DEFAULT NULL,
  `gia` decimal(12,2) NOT NULL,
  `so_luong` int(11) DEFAULT 0,
  `mo_ta` text DEFAULT NULL,
  `hinh_anh` varchar(255) DEFAULT NULL,
  `trang_thai` varchar(30) DEFAULT 'dang_ban',
  `ngay_tao` timestamp NULL DEFAULT current_timestamp(),
  `thuong_hieu` varchar(150) DEFAULT NULL,
  `dung_tich` varchar(100) DEFAULT NULL,
  `xuat_xu` varchar(150) DEFAULT NULL,
  `thanh_phan` text DEFAULT NULL,
  `cong_dung` text DEFAULT NULL,
  `huong_dan_su_dung` text DEFAULT NULL,
  `ngay_cap_nhat` datetime DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `san_pham`
--

INSERT INTO `san_pham` (`id`, `ma_san_pham`, `ten_san_pham`, `danh_muc_id`, `gia`, `so_luong`, `mo_ta`, `hinh_anh`, `trang_thai`, `ngay_tao`, `thuong_hieu`, `dung_tich`, `xuat_xu`, `thanh_phan`, `cong_dung`, `huong_dan_su_dung`, `ngay_cap_nhat`) VALUES
(1, NULL, 'Sữa rửa mặt dịu nhẹ', 13, 189000.00, 50, 'Sữa rửa mặt dùng trong chăm sóc da hằng ngày', 'sua_rua_mat.jpg', 'dang_ban', '2026-11-29 18:47:23', NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-03 23:27:58'),
(2, NULL, 'Kem dưỡng ẩm', 16, 259000.00, 30, 'Kem dưỡng ẩm cho da', 'kem_duong_am.jpg', 'dang_ban', '2026-11-29 18:47:23', NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-03 23:27:58'),
(3, NULL, 'Serum dưỡng da', 15, 329000.00, 25, 'Serum chăm sóc da', 'serum.jpg', 'dang_ban', '2026-11-29 18:47:23', NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-03 23:27:58'),
(4, NULL, 'Son môi', 21, 199000.00, 40, 'Sản phẩm trang điểm môi', 'son_moi.jpg', 'dang_ban', '2026-11-29 18:47:23', NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-03 23:27:58'),
(5, NULL, 'Kem chống nắng', 17, 299000.00, 33, 'Kem chống nắng chăm sóc da', 'kem_chong_nang.jpg', 'dang_ban', '2026-11-29 18:47:23', NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-05 22:10:27'),
(6, NULL, 'Tẩy trang', 47, 215000.00, 38, 'Sản phẩm làm sạch lớp trang điểm', 'tay_trang.jpg', 'dang_ban', '2026-11-29 18:47:23', NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-05 22:16:49'),
(7, NULL, 'Dầu gội', 29, 175000.00, 22, 'Sản phẩm chăm sóc tóc', 'dau_goi.jpg', 'dang_ban', '2026-11-29 18:47:23', NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-03 23:27:58'),
(8, NULL, 'Body lotion', 28, 220000.00, 22, 'Sản phẩm dưỡng da cơ thể', 'body_lotion.jpg', 'dang_ban', '2026-11-29 18:47:23', NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-03 23:27:58'),
(9, 'SP009', 'Nước hoa chiết hương hoa', 32, 159000.00, 29, 'Nước hoa chiết với hương thơm nhẹ nhàng.', NULL, 'dang_ban', '2026-12-03 17:04:56', 'Lumi Beauty', '10ml', 'Pháp', 'Hương hoa và tinh dầu thơm', 'Tạo hương thơm dễ chịu', 'Xịt lên vùng da hoặc quần áo phù hợp.', '2026-12-05 20:48:10'),
(10, 'SP010', 'Nước hoa fullsize', 33, 899000.00, 20, 'Nước hoa dung tích lớn với hương thơm thanh lịch.', NULL, 'dang_ban', '2026-12-03 17:04:56', 'Lumi Beauty', '50ml', 'Pháp', 'Tinh dầu tạo hương', 'Lưu giữ hương thơm', 'Sử dụng lượng vừa đủ.', NULL),
(11, 'SP011', 'Body mist hương dịu nhẹ', 34, 199000.00, 35, 'Xịt thơm toàn thân với mùi hương nhẹ nhàng.', NULL, 'dang_ban', '2026-12-03 17:04:56', 'Lumi Beauty', '150ml', 'Hàn Quốc', 'Nước và thành phần tạo hương', 'Mang lại hương thơm cho cơ thể', 'Xịt lên cơ thể sau khi vệ sinh.', NULL),
(12, 'SP012', 'Nến thơm thư giãn', 35, 249000.00, 15, 'Nến thơm dùng để tạo không gian thư giãn.', NULL, 'dang_ban', '2026-12-03 17:04:56', 'Lumi Beauty', '200g', 'Việt Nam', 'Sáp nến và tinh dầu tạo hương', 'Tạo hương thơm cho không gian', 'Đặt trên bề mặt phẳng và sử dụng an toàn.', NULL),
(13, 'SP013', 'Bộ cọ trang điểm', 36, 299000.00, 25, 'Bộ cọ hỗ trợ các bước trang điểm cơ bản.', NULL, 'dang_ban', '2026-12-03 17:04:56', 'Lumi Beauty', 'Bộ 8 cây', 'Trung Quốc', 'Sợi cọ mềm và cán cọ', 'Hỗ trợ tán phấn và mỹ phẩm', 'Vệ sinh cọ thường xuyên sau khi sử dụng.', NULL),
(14, 'SP014', 'Bông mút trang điểm', 37, 59000.00, 50, 'Bông mút hỗ trợ tán kem nền và kem che khuyết điểm.', NULL, 'dang_ban', '2026-12-03 17:04:56', 'Lumi Beauty', '1 chiếc', 'Trung Quốc', 'Chất liệu mút mềm', 'Tán đều sản phẩm trang điểm', 'Làm ẩm nhẹ trước khi sử dụng.', NULL),
(15, 'SP015', 'Kẹp bấm mi', 38, 89000.00, 30, 'Dụng cụ hỗ trợ làm cong mi.', NULL, 'dang_ban', '2026-12-03 17:04:56', 'Lumi Beauty', '1 chiếc', 'Trung Quốc', 'Kim loại và đệm silicon', 'Hỗ trợ tạo độ cong cho mi', 'Sử dụng nhẹ nhàng trước khi chuốt mascara.', NULL),
(16, 'SP016', 'Máy rửa mặt mini', 39, 399000.00, 12, 'Thiết bị hỗ trợ làm sạch da mặt.', NULL, 'dang_ban', '2026-12-03 17:04:56', 'Lumi Beauty', '1 chiếc', 'Trung Quốc', 'Silicon và linh kiện điện tử', 'Hỗ trợ làm sạch da', 'Sử dụng theo hướng dẫn của nhà sản xuất.', NULL),
(17, 'SP017', 'Bông tẩy trang cotton', 40, 39000.00, 60, 'Bông cotton dùng để tẩy trang và chăm sóc da.', NULL, 'dang_ban', '2026-12-03 17:04:56', 'Lumi Beauty', '150 miếng', 'Việt Nam', 'Cotton', 'Hỗ trợ làm sạch lớp trang điểm', 'Thấm dung dịch tẩy trang và lau nhẹ nhàng.', NULL),
(18, 'SP018', 'Hộp quà tặng làm đẹp', 41, 499000.00, 18, 'Hộp quà tặng gồm các phụ kiện làm đẹp.', NULL, 'dang_ban', '2026-12-03 17:04:56', 'Lumi Beauty', '1 hộp', 'Việt Nam', 'Các sản phẩm làm đẹp và phụ kiện', 'Làm quà tặng', 'Sử dụng các sản phẩm theo hướng dẫn riêng.', '2026-12-05 22:06:16');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `chi_tiet_don_hang`
--
ALTER TABLE `chi_tiet_don_hang`
  ADD PRIMARY KEY (`id`),
  ADD KEY `don_hang_id` (`don_hang_id`),
  ADD KEY `san_pham_id` (`san_pham_id`);

--
-- Indexes for table `chi_tiet_gio_hang`
--
ALTER TABLE `chi_tiet_gio_hang`
  ADD PRIMARY KEY (`id`),
  ADD KEY `gio_hang_id` (`gio_hang_id`),
  ADD KEY `san_pham_id` (`san_pham_id`);

--
-- Indexes for table `danh_gia_san_pham`
--
ALTER TABLE `danh_gia_san_pham`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_danhgia_donhang_sanpham` (`don_hang_id`,`san_pham_id`,`nguoi_dung_id`),
  ADD KEY `idx_danhgia_sanpham` (`san_pham_id`);

--
-- Indexes for table `danh_muc`
--
ALTER TABLE `danh_muc`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_danh_muc_cha` (`danh_muc_cha_id`);

--
-- Indexes for table `don_hang`
--
ALTER TABLE `don_hang`
  ADD PRIMARY KEY (`id`),
  ADD KEY `nguoi_dung_id` (`nguoi_dung_id`);

--
-- Indexes for table `gio_hang`
--
ALTER TABLE `gio_hang`
  ADD PRIMARY KEY (`id`),
  ADD KEY `nguoi_dung_id` (`nguoi_dung_id`);

--
-- Indexes for table `khuyen_mai`
--
ALTER TABLE `khuyen_mai`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `ma_khuyen_mai` (`ma_khuyen_mai`);

--
-- Indexes for table `lich_su_kho`
--
ALTER TABLE `lich_su_kho`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_san_pham_id` (`san_pham_id`),
  ADD KEY `idx_ngay_dieu_chinh` (`ngay_dieu_chinh`);

--
-- Indexes for table `nguoi_dung`
--
ALTER TABLE `nguoi_dung`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `uq_nguoi_dung_email` (`email`);

--
-- Indexes for table `san_pham`
--
ALTER TABLE `san_pham`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_san_pham_danh_muc` (`danh_muc_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `chi_tiet_don_hang`
--
ALTER TABLE `chi_tiet_don_hang`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `chi_tiet_gio_hang`
--
ALTER TABLE `chi_tiet_gio_hang`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `danh_gia_san_pham`
--
ALTER TABLE `danh_gia_san_pham`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `danh_muc`
--
ALTER TABLE `danh_muc`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=48;

--
-- AUTO_INCREMENT for table `don_hang`
--
ALTER TABLE `don_hang`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `gio_hang`
--
ALTER TABLE `gio_hang`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `khuyen_mai`
--
ALTER TABLE `khuyen_mai`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `lich_su_kho`
--
ALTER TABLE `lich_su_kho`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `nguoi_dung`
--
ALTER TABLE `nguoi_dung`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `san_pham`
--
ALTER TABLE `san_pham`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `chi_tiet_don_hang`
--
ALTER TABLE `chi_tiet_don_hang`
  ADD CONSTRAINT `chi_tiet_don_hang_ibfk_1` FOREIGN KEY (`don_hang_id`) REFERENCES `don_hang` (`id`),
  ADD CONSTRAINT `chi_tiet_don_hang_ibfk_2` FOREIGN KEY (`san_pham_id`) REFERENCES `san_pham` (`id`);

--
-- Constraints for table `chi_tiet_gio_hang`
--
ALTER TABLE `chi_tiet_gio_hang`
  ADD CONSTRAINT `chi_tiet_gio_hang_ibfk_1` FOREIGN KEY (`gio_hang_id`) REFERENCES `gio_hang` (`id`),
  ADD CONSTRAINT `chi_tiet_gio_hang_ibfk_2` FOREIGN KEY (`san_pham_id`) REFERENCES `san_pham` (`id`);

--
-- Constraints for table `danh_muc`
--
ALTER TABLE `danh_muc`
  ADD CONSTRAINT `fk_danh_muc_cha` FOREIGN KEY (`danh_muc_cha_id`) REFERENCES `danh_muc` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `don_hang`
--
ALTER TABLE `don_hang`
  ADD CONSTRAINT `don_hang_ibfk_1` FOREIGN KEY (`nguoi_dung_id`) REFERENCES `nguoi_dung` (`id`);

--
-- Constraints for table `gio_hang`
--
ALTER TABLE `gio_hang`
  ADD CONSTRAINT `gio_hang_ibfk_1` FOREIGN KEY (`nguoi_dung_id`) REFERENCES `nguoi_dung` (`id`);

--
-- Constraints for table `san_pham`
--
ALTER TABLE `san_pham`
  ADD CONSTRAINT `fk_san_pham_danh_muc` FOREIGN KEY (`danh_muc_id`) REFERENCES `danh_muc` (`id`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
