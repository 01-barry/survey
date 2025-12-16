-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Sep 30, 2025 at 08:22 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `ks_survey`
--

-- --------------------------------------------------------

--
-- Table structure for table `areas`
--

CREATE TABLE `areas` (
  `id_area` int(11) NOT NULL,
  `id_floor` int(11) NOT NULL,
  `name_area` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `areas`
--

INSERT INTO `areas` (`id_area`, `id_floor`, `name_area`) VALUES
(1, 1, 'Khu xạ trị'),
(2, 2, 'Giữ xe+Kho+Khu nhân viên'),
(5, 3, 'Khuôn viên'),
(6, 4, 'Hành lang+Nhà vệ sinh'),
(8, 5, 'Phòng khám+VIP'),
(10, 6, 'Hành lang+Nhà vệ sinh'),
(12, 7, 'PK Sản+Phòng sanh'),
(14, 8, 'GMHS+Nội soi'),
(16, 8, 'Xét nghiệm+Nhi'),
(18, 9, 'Khoa Ngoại'),
(19, 10, 'Khoa Nhi+Nội'),
(21, 11, 'Khoa Sản'),
(22, 11, 'Văn phòng'),
(23, 11, 'Kho Dược'),
(24, 11, 'Ung bướu'),
(25, 11, 'VIP+Chỉnh hình+Xét nghiệm\n'),
(28, 11, 'Sân thượng');

-- --------------------------------------------------------

--
-- Table structure for table `floors`
--

CREATE TABLE `floors` (
  `id_floor` int(11) NOT NULL,
  `name_floor` varchar(10) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `floors`
--

INSERT INTO `floors` (`id_floor`, `name_floor`) VALUES
(4, ' T2'),
(5, ' T3'),
(6, ' T4'),
(2, 'B1'),
(1, 'B2'),
(3, 'T1'),
(7, 'T5'),
(8, 'T6'),
(9, 'T7'),
(10, 'T8'),
(11, 'T9');

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id_role` int(11) NOT NULL,
  `name_role` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id_role`, `name_role`) VALUES
(1, 'Admin'),
(2, 'Nhân viên'),
(3, 'Khách hàng');

-- --------------------------------------------------------

--
-- Table structure for table `sections`
--

CREATE TABLE `sections` (
  `id_section` int(11) NOT NULL,
  `name_section` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `sections`
--

INSERT INTO `sections` (`id_section`, `name_section`) VALUES
(5, 'An toàn và vệ sinh'),
(4, 'Cửa'),
(2, 'Sàn'),
(3, 'Trần'),
(1, 'Tường');

-- --------------------------------------------------------

--
-- Table structure for table `section_options`
--

CREATE TABLE `section_options` (
  `id_option` int(11) NOT NULL,
  `id_section` int(11) NOT NULL,
  `option_text` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `section_options`
--

INSERT INTO `section_options` (`id_option`, `id_section`, `option_text`) VALUES
(1, 1, 'Bong tróc, nứt nẻ, ẩm mốc'),
(2, 1, 'Dơ, dễ lau chùi'),
(3, 1, 'Dơ, cần sơn lại'),
(4, 1, 'Khe tường bị nứt'),
(5, 1, 'Không'),
(6, 2, 'Nứt, lún, bong gạch, rạn men'),
(7, 2, 'Lớp phủ (vinyl, epoxy) bị trầy xước, phồng rộp'),
(8, 2, 'Trơn trượt gây nguy hiểm'),
(9, 2, 'Không'),
(10, 3, 'Thấm nước, ố vàng roan, nứt mối nối'),
(11, 3, 'Cong vênh, bung, mất liên kết'),
(12, 3, 'Đèn mờ, cháy bóng'),
(13, 3, 'Máy điều hòa dơ, lỗi'),
(14, 3, 'Không'),
(15, 4, 'Cửa ra vào, cửa sổ khó đóng mở'),
(16, 4, 'Hỏng khóa, tay nắm'),
(17, 4, 'Có Khe hở gây thấm nước, bụi'),
(18, 4, 'Khung có gỉ sét, biến dạng'),
(19, 4, 'Lưới chống muỗi hỏng'),
(20, 4, 'Cửa dơ'),
(21, 4, 'Không'),
(22, 5, 'Mùi ẩm mốc'),
(23, 5, 'Có mùi khó chịu từ sàn/ tường'),
(24, 5, 'Gặp vấn đề KSNK'),
(25, 5, 'Không');

-- --------------------------------------------------------

--
-- Table structure for table `survey`
--

CREATE TABLE `survey` (
  `id_survey` int(11) NOT NULL,
  `id_floor` int(11) NOT NULL,
  `id_area` int(11) NOT NULL,
  `id_section` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `status_option` varchar(255) NOT NULL,
  `image` longblob DEFAULT NULL,
  `image_name` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_deleted` tinyint(1) DEFAULT 0,
  `review` varchar(50) DEFAULT NULL,
  `approved` tinyint(1) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `survey`
--

INSERT INTO `survey` (`id_survey`, `id_floor`, `id_area`, `id_section`, `id_user`, `status_option`, `image`, `image_name`, `created_at`, `is_deleted`, `review`, `approved`) VALUES
(139, 3, 5, 1, 17, 'Bong tróc, nứt nẻ, ẩm mốc', NULL, NULL, '2025-09-30 03:09:19', 0, 'OK', 1),
(140, 3, 5, 2, 17, 'Nứt, lún, bong gạch, rạn men', NULL, NULL, '2025-09-30 03:09:19', 0, 'sssssssssssssssssssssaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 1),
(141, 3, 5, 3, 17, 'Thấm nước, ố vàng roan, nứt mối nối', NULL, NULL, '2025-09-30 03:09:19', 0, '', 2),
(142, 3, 5, 4, 17, 'Cửa ra vào, cửa sổ khó đóng mở', NULL, NULL, '2025-09-30 03:09:19', 0, '', 1),
(143, 3, 5, 5, 17, 'Mùi ẩm mốc', NULL, NULL, '2025-09-30 03:09:19', 0, '', 1);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id_user` int(11) NOT NULL,
  `username` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `id_role` int(11) DEFAULT 3,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=active, 0=inactive'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id_user`, `username`, `password`, `id_role`, `created_at`, `status`) VALUES
(1, 'admin', '$2y$10$W.YToTpuvgWZpxtKpt21m.kNwOHbMxv5E4Bu7ZZIs7c3bCpqy1ufW', 1, '2025-09-25 07:05:42', 1),
(16, 'nguyenduykhanh', '$2y$10$MIq4Tk1H5Q8lStM1cEYRr.cEDyU3KslsJcia9VrYp6Zf.2Ijps9r6', 2, '2025-09-29 06:17:43', 1),
(17, 'luumanhviet', '$2y$10$MIq4Tk1H5Q8lStM1cEYRr.cEDyU3KslsJcia9VrYp6Zf.2Ijps9r6', 2, '2025-09-29 06:17:43', 1),
(18, 'dothithuan', '$2y$10$MIq4Tk1H5Q8lStM1cEYRr.cEDyU3KslsJcia9VrYp6Zf.2Ijps9r6', 2, '2025-09-29 06:17:43', 1),
(19, 'caothithutrang', '$2y$10$MIq4Tk1H5Q8lStM1cEYRr.cEDyU3KslsJcia9VrYp6Zf.2Ijps9r6', 2, '2025-09-29 06:17:43', 1),
(20, 'thaithinga', '$2y$10$MIq4Tk1H5Q8lStM1cEYRr.cEDyU3KslsJcia9VrYp6Zf.2Ijps9r6', 2, '2025-09-29 06:17:43', 1),
(21, 'tranthihien', '$2y$10$MIq4Tk1H5Q8lStM1cEYRr.cEDyU3KslsJcia9VrYp6Zf.2Ijps9r6', 2, '2025-09-29 06:17:43', 1),
(22, 'nguyenthidieu', '$2y$10$MIq4Tk1H5Q8lStM1cEYRr.cEDyU3KslsJcia9VrYp6Zf.2Ijps9r6', 2, '2025-09-29 06:17:43', 1),
(23, 'thanthinhhuan', '$2y$10$MIq4Tk1H5Q8lStM1cEYRr.cEDyU3KslsJcia9VrYp6Zf.2Ijps9r6', 2, '2025-09-29 06:17:43', 1),
(24, 'nguyenthiphu', '$2y$10$MIq4Tk1H5Q8lStM1cEYRr.cEDyU3KslsJcia9VrYp6Zf.2Ijps9r6', 2, '2025-09-29 06:17:43', 1),
(25, 'fatimah', '*$2y$10$MIq4Tk1H5Q8lStM1cEYRr.cEDyU3KslsJcia9VrYp6Zf.2Ijps9r6', 2, '2025-09-29 06:17:43', 1),
(26, 'nghiemthithanhvan', '*$2y$10$MIq4Tk1H5Q8lStM1cEYRr.cEDyU3KslsJcia9VrYp6Zf.2Ijps9r6', 2, '2025-09-29 06:17:43', 1),
(27, 'nguyendinhchienthang', '*$2y$10$MIq4Tk1H5Q8lStM1cEYRr.cEDyU3KslsJcia9VrYp6Zf.2Ijps9r6', 2, '2025-09-29 06:17:43', 1),
(29, 'dd', '$2y$10$.Fi2ITjnTARNZyqs9qtLrujSN.MdMuQh7nTmAoGLPlWGzHnj3yC8K', 2, '2025-09-30 03:37:10', 0);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `areas`
--
ALTER TABLE `areas`
  ADD PRIMARY KEY (`id_area`),
  ADD KEY `floor_id` (`id_floor`);

--
-- Indexes for table `floors`
--
ALTER TABLE `floors`
  ADD PRIMARY KEY (`id_floor`),
  ADD UNIQUE KEY `name` (`name_floor`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id_role`);

--
-- Indexes for table `sections`
--
ALTER TABLE `sections`
  ADD PRIMARY KEY (`id_section`),
  ADD UNIQUE KEY `name` (`name_section`);

--
-- Indexes for table `section_options`
--
ALTER TABLE `section_options`
  ADD PRIMARY KEY (`id_option`),
  ADD KEY `id_section` (`id_section`);

--
-- Indexes for table `survey`
--
ALTER TABLE `survey`
  ADD PRIMARY KEY (`id_survey`),
  ADD KEY `a` (`id_area`),
  ADD KEY `f` (`id_floor`),
  ADD KEY `s` (`id_section`),
  ADD KEY `u` (`id_user`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id_user`),
  ADD UNIQUE KEY `username` (`username`),
  ADD KEY `role_id` (`id_role`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `areas`
--
ALTER TABLE `areas`
  MODIFY `id_area` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;

--
-- AUTO_INCREMENT for table `floors`
--
ALTER TABLE `floors`
  MODIFY `id_floor` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id_role` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `sections`
--
ALTER TABLE `sections`
  MODIFY `id_section` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `section_options`
--
ALTER TABLE `section_options`
  MODIFY `id_option` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `survey`
--
ALTER TABLE `survey`
  MODIFY `id_survey` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=144;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id_user` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=31;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `areas`
--
ALTER TABLE `areas`
  ADD CONSTRAINT `areas_ibfk_1` FOREIGN KEY (`id_floor`) REFERENCES `floors` (`id_floor`) ON DELETE CASCADE;

--
-- Constraints for table `section_options`
--
ALTER TABLE `section_options`
  ADD CONSTRAINT `section_options_ibfk_1` FOREIGN KEY (`id_section`) REFERENCES `sections` (`id_section`);

--
-- Constraints for table `survey`
--
ALTER TABLE `survey`
  ADD CONSTRAINT `a` FOREIGN KEY (`id_area`) REFERENCES `areas` (`id_area`),
  ADD CONSTRAINT `f` FOREIGN KEY (`id_floor`) REFERENCES `floors` (`id_floor`),
  ADD CONSTRAINT `s` FOREIGN KEY (`id_section`) REFERENCES `sections` (`id_section`),
  ADD CONSTRAINT `u` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`);

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_ibfk_1` FOREIGN KEY (`id_role`) REFERENCES `roles` (`id_role`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
