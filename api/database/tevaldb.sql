-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 01, 2026 at 09:50 AM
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
-- Database: `tevaldb`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin_users`
--

CREATE TABLE `admin_users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `role` enum('super_admin','college_admin','shs_admin') DEFAULT 'college_admin',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `profile_picture` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admin_users`
--

INSERT INTO `admin_users` (`id`, `username`, `password`, `email`, `role`, `created_at`, `profile_picture`) VALUES
(1, 'admin', '0192023a7bbd73250516f069df18b500', 'admin@aclc.edu.ph', 'college_admin', '2026-03-10 04:51:38', NULL),
(2, 'shs_admin', '1a145a23d6e47aadfe2063f1f951e691', 'shsadmin@gmail.com', 'shs_admin', '2026-03-31 07:22:40', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `answers`
--

CREATE TABLE `answers` (
  `id` int(11) NOT NULL,
  `evaluation_id` int(11) DEFAULT NULL,
  `question_id` int(11) DEFAULT NULL,
  `rating` int(11) DEFAULT NULL CHECK (`rating` >= 1 and `rating` <= 5),
  `comment` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `api_rate_limits`
--

CREATE TABLE `api_rate_limits` (
  `identifier_hash` char(64) NOT NULL,
  `window_start` timestamp NOT NULL DEFAULT current_timestamp(),
  `request_count` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `api_rate_limits`
--

INSERT INTO `api_rate_limits` (`identifier_hash`, `window_start`, `request_count`) VALUES
('0039e5a105e34ddcb2741545a38daab177c93cd50bc381e9be66c726e83e2e42', '2026-04-30 09:31:11', 2),
('010af93968a70d53aaaff444e163d6cd3d2eceea445c3ddf2ad4bdc61734243d', '2026-04-27 07:18:37', 2),
('02fe5670fcdaa4e9b9946a0e2bb91b0981ca14be163ecd3f3cd42d732589f69c', '2026-04-26 17:02:40', 1),
('109586aa2b8d914c816fa4ef57c49334002dcdfe1231d002456fe6879e0aa9b8', '2026-04-27 07:30:30', 1),
('10f26cc1317f85925e908eba60c6e58a2c26c22c1b01e006f2f833811eaa2a6c', '2026-04-30 09:24:26', 1),
('1b8fc650c41b74bf693a92eca1c4b1b80487317a064beb35e04d0f1474b61d4a', '2026-04-27 04:26:29', 1),
('1b9934a912389abba4ef2beff5e65f742f2ff4e469a54c190cd4e3a018ff6e96', '2026-04-27 07:26:37', 1),
('1dbe9d75b852a03bed66097ccd584c9e145f64324834ebc3b1f4740c99084c5f', '2026-04-27 07:35:04', 1),
('20fa84ae0738d7c1c5807e497722c9ab057dac0bc6673538a289f9f493027b29', '2026-04-27 04:10:25', 1),
('26485184c1c1d99ffd7b3dd9ded80872c98d03073f6615e59a0729a495a0d77f', '2026-04-27 04:26:29', 1),
('2dc05e396a2d17b1f272469d19c0caad1102e6a67c4b0d3c7e78812861ef31c7', '2026-04-27 07:10:20', 1),
('3e5b9e39eca2e72286b36e2926a15425851be80b45b90029e73da1059d75b8fd', '2026-04-27 04:26:17', 1),
('3f24b96062f06a0e2bbc12269a81afb42e22470e81ce3f2ff35313e879c72631', '2026-04-27 07:49:11', 2),
('3f331a994ace85971208e3c4b702c026c223e6837cf698b35fe7604d0fc509d3', '2026-04-27 03:46:46', 1),
('50d34a173e8c4007ef28ec900a0bd5a93b6eab921d77235a58066c75742057ed', '2026-04-27 08:47:48', 2),
('51f5b21e8e1db4a9d1ba34b8252a7a0cc6468046cf800feb0b460d08155fc70c', '2026-04-26 17:05:56', 1),
('6c19f743f0c5260f1a8511c9dc740c94771c4a52a77d75f6a31467ff8d5740b0', '2026-04-30 09:27:10', 1),
('76fe5f261739c825662d9b2c89999641ef201aa6728d38436b873681e611b5c3', '2026-04-27 16:26:32', 2),
('7881efc3654f42cc7128af272c8e2a0ef52b10d1fe3aa86549e14b3d1a3cd193', '2026-04-27 07:15:56', 2),
('86f2ff163cd996102dfbe610160dfbc4cb07d9e0a2a2265ac521367f552993e2', '2026-04-26 16:49:25', 1),
('8c88345eae11b9edc50b674eddb86c2900e3a2accfd332d799ed2c9504535cfc', '2026-04-27 04:26:17', 1),
('93fdfe41c6d7b8b7ebfcb4f03e54e375fb0d6e47c7a24030de7274a56d302213', '2026-04-27 07:55:29', 1),
('9a7a6f23add0b091e971b36a6640080cfebc64cf7feca635b3c2e5c3590917f9', '2026-04-27 08:53:36', 1),
('a6dad73444980fe8c473f895138e4a3dd23db53d4abbc94afd08629a9bd9f8bf', '2026-04-30 09:21:16', 4),
('beae58b8ca6885b18502b4d740c41f999166e8549d729187fe51fc0868700e1f', '2026-04-27 07:48:11', 3),
('c2a5a3b73c3e4f23fdfb5eafd0087a6d30930eea2ec2bf0b1275a0297ec04156', '2026-04-26 17:00:07', 2),
('c4963b9eaea2787499267d600fb537d9c32aa367cb6395e5433216eedb4ccafb', '2026-04-27 04:26:17', 1),
('c641f41c23498d4dadf6a33de11a1ac472c7a0693eb1fda59224222d7932950f', '2026-04-27 03:57:18', 2),
('d36c9eb989088fd5faee1ded3438718559780e20c409c4e868f05bb88284a896', '2026-04-30 09:24:07', 1),
('d3c1b0489e17e1e9d4f00d3650e6e841c846660f10a8c58ef255225dd26b627c', '2026-04-27 03:40:04', 3),
('d84dd40f02ba3d0466d66295b09a4b433c494d63f1adb99d046632faea8f9891', '2026-04-27 16:19:00', 2),
('e0c3add9d1e9c86d2b76b59482b9b8033c67f37b8f32d14d624d495c384fccac', '2026-04-26 16:49:25', 1),
('e0e7a5e6007e2286ff422a5cdc86ec1ef545e2750ef9c4a04a04087f8c895961', '2026-04-26 16:49:05', 1),
('e370fbb39deac50c8ec4c4806e39c8460478311c94227525b61400902ab8ac5e', '2026-04-27 07:55:55', 1),
('eabdf2412f2d3a27121546cab7b9ed9a38f0b5f57878819d59bc49b9ca27f156', '2026-04-27 09:55:50', 1),
('eff8e7ca506627fe15dda5e0e512fcaad70b6d520f37cc76597fdb4f2d83a1a3', '2026-04-30 09:27:04', 2);

-- --------------------------------------------------------

--
-- Table structure for table `api_tokens`
--

CREATE TABLE `api_tokens` (
  `id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `admin_user_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `last_used_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `revoked_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `api_tokens`
--

INSERT INTO `api_tokens` (`id`, `token_hash`, `admin_user_id`, `created_at`, `last_used_at`, `revoked_at`) VALUES
(1, '6967b6e65696a4bebe919aaec6f78c92f9418e531f2634f4b40170616a62e1bb', 1, '2026-04-26 16:30:14', '2026-04-26 16:30:14', '2026-04-26 17:00:19'),
(2, 'a5dfde8265fd555e211e3f6172b561e2d2531675b50f7f408b0965ab34e7f2e7', 1, '2026-04-26 16:30:22', '2026-04-26 16:30:22', '2026-04-26 17:00:34'),
(3, 'fb0aa1b1717d968c1025eb663dd438099b8668d5ffb9e8c98c6f85f0beb60b81', 1, '2026-04-26 16:32:43', '2026-04-26 16:33:06', '2026-04-26 17:03:43'),
(4, 'e17799529e54caaa94ba68319a4666c4b03dbf6ad867502ce2ed9728e848973c', 1, '2026-04-26 16:34:25', '2026-04-26 16:34:25', '2026-04-26 16:34:25'),
(5, '7b465d71706d0c325fc6fd0c8507fe1def8f77457d8e68e23de12368989e938b', 1, '2026-04-26 16:36:07', '2026-04-26 16:36:23', '2026-04-26 16:36:23'),
(6, 'c2a5a3b73c3e4f23fdfb5eafd0087a6d30930eea2ec2bf0b1275a0297ec04156', 1, '2026-04-26 16:37:37', '2026-04-26 16:37:47', '2026-04-26 16:37:47'),
(7, '2d88b891f04e04b46a549a19268caa6de0f0bb1fff0d6f59b6bbcafdbb771e66', 1, '2026-04-26 16:41:01', '2026-04-26 16:41:01', '2026-04-26 18:10:02'),
(8, 'd53007f4a67525921d632b8ab583a89e9defab4f039d116aaed1c810ff5ef483', 1, '2026-04-26 16:41:16', '2026-04-26 16:41:16', '2026-04-26 18:10:02'),
(9, 'e0e7a5e6007e2286ff422a5cdc86ec1ef545e2750ef9c4a04a04087f8c895961', 1, '2026-04-26 16:49:05', '2026-04-26 16:49:05', '2026-04-26 18:10:02'),
(10, 'e0c3add9d1e9c86d2b76b59482b9b8033c67f37b8f32d14d624d495c384fccac', 1, '2026-04-26 16:49:25', '2026-04-26 16:49:25', '2026-04-26 18:10:02'),
(11, '86f2ff163cd996102dfbe610160dfbc4cb07d9e0a2a2265ac521367f552993e2', 1, '2026-04-26 16:49:25', '2026-04-26 16:49:25', '2026-04-26 18:10:02'),
(12, '02fe5670fcdaa4e9b9946a0e2bb91b0981ca14be163ecd3f3cd42d732589f69c', 1, '2026-04-26 17:00:19', '2026-04-26 17:01:10', '2026-04-26 17:01:10'),
(13, '51f5b21e8e1db4a9d1ba34b8252a7a0cc6468046cf800feb0b460d08155fc70c', 1, '2026-04-26 17:02:40', '2026-04-26 17:05:56', '2026-04-26 17:05:56'),
(14, '544b252287fb17bbaab2ac7a31d72c9edf4d1699ba63b09404f7fe1bde76d89f', 1, '2026-04-26 17:06:08', '2026-04-26 17:06:08', '2026-04-26 18:10:02'),
(15, 'ffbc5c1bb83da826695d1f978fc9349fc086fce6f2585c43d9223eb72196f0e1', 1, '2026-04-26 18:10:02', '2026-04-26 18:10:02', '2026-04-27 03:37:44'),
(16, 'd3c1b0489e17e1e9d4f00d3650e6e841c846660f10a8c58ef255225dd26b627c', 1, '2026-04-27 03:37:44', '2026-04-27 03:40:27', '2026-04-27 03:40:27'),
(17, '3f331a994ace85971208e3c4b702c026c223e6837cf698b35fe7604d0fc509d3', 1, '2026-04-27 03:41:04', '2026-04-27 03:42:02', '2026-04-27 03:42:02'),
(18, 'c641f41c23498d4dadf6a33de11a1ac472c7a0693eb1fda59224222d7932950f', 2, '2026-04-27 03:46:46', '2026-04-27 03:57:18', '2026-04-27 03:57:18'),
(19, '20fa84ae0738d7c1c5807e497722c9ab057dac0bc6673538a289f9f493027b29', 1, '2026-04-27 03:58:05', '2026-04-27 04:10:25', '2026-04-27 04:10:25'),
(20, '2dc05e396a2d17b1f272469d19c0caad1102e6a67c4b0d3c7e78812861ef31c7', 1, '2026-04-27 04:11:35', '2026-04-27 04:28:10', '2026-04-27 07:10:20'),
(21, 'c4963b9eaea2787499267d600fb537d9c32aa367cb6395e5433216eedb4ccafb', 1, '2026-04-27 04:26:17', '2026-04-27 04:26:17', '2026-04-27 07:10:20'),
(22, '3e5b9e39eca2e72286b36e2926a15425851be80b45b90029e73da1059d75b8fd', 1, '2026-04-27 04:26:17', '2026-04-27 04:26:17', '2026-04-27 07:10:20'),
(23, '8c88345eae11b9edc50b674eddb86c2900e3a2accfd332d799ed2c9504535cfc', 1, '2026-04-27 04:26:17', '2026-04-27 04:26:17', '2026-04-27 07:10:20'),
(24, '1b8fc650c41b74bf693a92eca1c4b1b80487317a064beb35e04d0f1474b61d4a', 1, '2026-04-27 04:26:28', '2026-04-27 04:26:29', '2026-04-27 07:10:20'),
(25, '26485184c1c1d99ffd7b3dd9ded80872c98d03073f6615e59a0729a495a0d77f', 1, '2026-04-27 04:26:28', '2026-04-27 04:26:29', '2026-04-27 07:10:20'),
(26, '7881efc3654f42cc7128af272c8e2a0ef52b10d1fe3aa86549e14b3d1a3cd193', 1, '2026-04-27 07:10:20', '2026-04-27 07:15:56', '2026-04-27 07:15:56'),
(27, '010af93968a70d53aaaff444e163d6cd3d2eceea445c3ddf2ad4bdc61734243d', 2, '2026-04-27 07:16:15', '2026-04-27 07:18:37', '2026-04-27 07:18:37'),
(28, '1b9934a912389abba4ef2beff5e65f742f2ff4e469a54c190cd4e3a018ff6e96', 1, '2026-04-27 07:18:50', '2026-04-27 07:25:46', '2026-04-27 07:25:46'),
(29, '109586aa2b8d914c816fa4ef57c49334002dcdfe1231d002456fe6879e0aa9b8', 2, '2026-04-27 07:26:37', '2026-04-27 07:30:30', '2026-04-27 08:04:24'),
(30, '1dbe9d75b852a03bed66097ccd584c9e145f64324834ebc3b1f4740c99084c5f', 1, '2026-04-27 07:34:31', '2026-04-27 07:35:04', '2026-04-27 08:47:48'),
(31, 'beae58b8ca6885b18502b4d740c41f999166e8549d729187fe51fc0868700e1f', 2, '2026-04-27 07:48:00', '2026-04-27 07:48:23', '2026-04-27 08:47:48'),
(32, '3f24b96062f06a0e2bbc12269a81afb42e22470e81ce3f2ff35313e879c72631', 1, '2026-04-27 07:48:55', '2026-04-27 07:49:14', '2026-04-27 08:47:48'),
(33, '93fdfe41c6d7b8b7ebfcb4f03e54e375fb0d6e47c7a24030de7274a56d302213', 1, '2026-04-27 07:52:54', '2026-04-27 07:55:29', '2026-04-27 07:55:29'),
(34, 'e370fbb39deac50c8ec4c4806e39c8460478311c94227525b61400902ab8ac5e', 1, '2026-04-27 07:55:41', '2026-04-27 07:55:55', '2026-04-27 07:55:55'),
(35, '50d34a173e8c4007ef28ec900a0bd5a93b6eab921d77235a58066c75742057ed', 1, '2026-04-27 07:56:12', '2026-04-27 07:59:17', '2026-04-27 08:47:48'),
(36, '9364e3251d1d999905dd857bedf2d8d4e8e8a054b258b201fd3e55955d755539', 1, '2026-04-27 08:04:24', '2026-04-27 08:04:24', '2026-04-27 08:47:48'),
(37, '9a7a6f23add0b091e971b36a6640080cfebc64cf7feca635b3c2e5c3590917f9', 1, '2026-04-27 08:48:06', '2026-04-27 08:53:36', '2026-04-27 09:55:46'),
(38, 'eabdf2412f2d3a27121546cab7b9ed9a38f0b5f57878819d59bc49b9ca27f156', 1, '2026-04-27 09:55:46', '2026-04-27 09:55:50', '2026-04-27 16:17:48'),
(39, 'd84dd40f02ba3d0466d66295b09a4b433c494d63f1adb99d046632faea8f9891', 1, '2026-04-27 16:17:48', '2026-04-27 16:19:14', '2026-04-30 09:21:09'),
(40, '76fe5f261739c825662d9b2c89999641ef201aa6728d38436b873681e611b5c3', 1, '2026-04-27 16:26:28', '2026-04-27 16:26:40', '2026-04-30 09:21:09'),
(41, '40c1afd2fa65df1a6218911c57917d082cf398b22e98aded4bcc39779cb4457c', 1, '2026-04-30 09:21:09', '2026-04-30 09:21:09', NULL),
(42, 'a6dad73444980fe8c473f895138e4a3dd23db53d4abbc94afd08629a9bd9f8bf', 1, '2026-04-30 09:21:09', '2026-04-30 09:21:57', NULL),
(43, 'd36c9eb989088fd5faee1ded3438718559780e20c409c4e868f05bb88284a896', 1, '2026-04-30 09:24:04', '2026-04-30 09:24:07', NULL),
(44, '10f26cc1317f85925e908eba60c6e58a2c26c22c1b01e006f2f833811eaa2a6c', 1, '2026-04-30 09:24:23', '2026-04-30 09:24:26', NULL),
(45, '6c19f743f0c5260f1a8511c9dc740c94771c4a52a77d75f6a31467ff8d5740b0', 1, '2026-04-30 09:27:04', '2026-04-30 09:27:04', NULL),
(46, '565931af7e5a33291716632d006e40ba36b780da2ddb5661ad354150b5c1b329', 1, '2026-04-30 09:27:10', '2026-04-30 09:27:10', NULL),
(47, '0039e5a105e34ddcb2741545a38daab177c93cd50bc381e9be66c726e83e2e42', 1, '2026-04-30 09:27:31', '2026-04-30 09:31:19', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `evaluations`
--

CREATE TABLE `evaluations` (
  `id` int(11) NOT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `evaluator_name` varchar(100) DEFAULT 'Anonymous',
  `evaluator_email` varchar(100) DEFAULT NULL,
  `student_number` varchar(50) DEFAULT NULL,
  `comments` text DEFAULT NULL,
  `evaluation_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `department` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `evaluation_tokens`
--

CREATE TABLE `evaluation_tokens` (
  `id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `token_value` varchar(128) DEFAULT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `student_number` varchar(50) DEFAULT NULL,
  `department` varchar(50) NOT NULL,
  `opens_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `used_ip` varchar(45) DEFAULT NULL,
  `used_user_agent` varchar(255) DEFAULT NULL,
  `created_by_admin_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `evaluation_tokens`
--

INSERT INTO `evaluation_tokens` (`id`, `token_hash`, `token_value`, `teacher_id`, `subject_id`, `student_number`, `department`, `opens_at`, `expires_at`, `used_at`, `used_ip`, `used_user_agent`, `created_by_admin_id`, `created_at`) VALUES
(1, 'b0d3dfc2065f47a45579daa9567800eb2cae51cac96426bf27a1f1e6c2730fb6', 'c93a19162a7fc9ebe26234f4d61fa16f893909333b4492061ce95236ff93616d', 1, 16, NULL, 'college', '2026-04-27 18:55:42', '2026-05-04 18:55:42', '2026-04-27 23:48:04', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', 1, '2026-04-27 10:55:42'),
(2, '4d4e5d733ee6b9fe7e4be52d95f9414094912e8078139ac60baa41c57d45af5e', 'd7796cfc432b27a4493f069a56b3eda0419b58731018bd25af7805fc8435c1a9', NULL, NULL, NULL, 'college', '2026-04-27 22:21:00', '2026-05-04 22:21:00', '2026-04-27 23:47:32', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', 1, '2026-04-27 14:21:21'),
(3, '6e7e6bbffbb6e48cab15fb9aa796e11f326d8159d7a30a76fac0b37813071c5e', '216e4dec6be915ae32fc92d9c437799ed3e506a2f82b64df3722ecdaeeceb29c', NULL, NULL, NULL, 'college', '2026-04-27 22:00:00', '2026-05-04 22:21:00', '2026-04-27 23:45:53', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', 1, '2026-04-27 14:22:17'),
(4, 'd13cf683112348f734169b9ad4475a29545366aebdee519adb746c36f627dd3d', '50ead8a391f7c989b24ed4ba25f93d7eadbe9b76f0e6755a751ba2b76b10e51d', NULL, NULL, NULL, 'college', '2026-04-27 22:29:00', '2026-05-04 22:29:00', '2026-04-27 23:45:47', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', 1, '2026-04-27 14:29:38'),
(5, 'cf070a333c62803ecf70ccc8e135ee3fe378b1b3c4e5a7b5b67de3818a140fc0', NULL, NULL, NULL, '21000631100', 'college', '2026-04-27 22:00:00', '2026-05-04 22:29:00', '2026-04-27 22:32:32', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', 1, '2026-04-27 14:29:50'),
(6, 'a55404547b70183a4a4a84fc4b70df2b7e854626eec6cbd997bce41672582bc4', NULL, NULL, NULL, '21000631100', 'college', '2026-04-27 22:00:00', '2026-05-04 22:29:00', '2026-04-27 22:34:40', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', 1, '2026-04-27 14:33:33'),
(7, '803d0a375b53b3b9e8e25a0bfea507bf74366607be3a3f3ce8205d2fa23190d5', 'ea548e974a7e50ab5e11301b02d54d10729ef153779d8582c41c8a1636a3a2b8', NULL, NULL, '21000631100', 'college', '2026-04-27 22:57:00', '2026-05-04 22:57:00', '2026-04-27 23:45:39', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', 1, '2026-04-27 14:59:04'),
(8, 'b07198588fe58050a1b3169e160ab90c1edb3f73fa9dc31cfe33116564de94da', '623638c322aacea6e895ca08980e1d40b22e62cfada5d03d105975248422fb2e', NULL, NULL, '21000631100', 'college', '2026-04-27 23:01:00', '2026-05-04 23:01:00', '2026-04-27 23:19:13', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', 1, '2026-04-27 15:03:32'),
(9, 'f5ee35bde25d172b76b5deae16517e1f4578083cffbbc08184492f7ef461adf4', '0c46e76da4aa702ba6459a2c4a2690a1f91e4d7132742257e75da154d9d28af5', NULL, NULL, NULL, 'college', '2026-04-27 23:48:00', '2026-05-04 23:48:00', '2026-04-27 23:51:26', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', 1, '2026-04-27 15:48:12'),
(10, 'b1672db80bdf891c4da53b39a7c0fb85ed426a47fc89a391bea52f27ce9b5835', '3a354be32637571c0d724843dfd082161c6a4b9da93fdf40227c90c7b15aa39c', NULL, NULL, '21000631100', 'college', '2026-04-27 23:51:00', '2026-05-04 23:51:00', '2026-04-28 00:19:51', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', 1, '2026-04-27 15:51:30'),
(11, 'cf5729c99b298447a12d4f63e3317f2eae68396f876affca433aed4f6fc880fc', 'cc93d5af68296ed4eb29884bad5e99a6d6b0dfe58580370eae4bcb2e8c8837c1', NULL, NULL, NULL, 'college', '2026-04-28 00:24:00', '2026-05-05 00:24:00', '2026-04-28 00:27:46', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', 1, '2026-04-27 16:24:31'),
(12, '618e592550fc4c3e9d877e037795520f17bfc93f665beb0687981a97cf3fa027', '8a88b80fad82c393ac702783a90b56cbf32d42dfe436203bcd8a70dd6e826a4c', NULL, NULL, NULL, 'college', '2026-05-01 14:39:00', '2026-05-08 14:39:00', '2026-05-01 15:26:29', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', 1, '2026-05-01 06:41:36'),
(15, '3c3c9faca1946a00ecb42933c977336618c69db8e241f8072b73b784f586601a', 'fa8d8ce13ed992264eba2cbcde445cbf4a432e69a969d20e2dd94a27a7ee3976', NULL, NULL, NULL, 'college', '2026-05-01 15:26:00', '2026-05-08 15:26:00', '2026-05-01 15:26:37', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/147.0.0.0 Safari/537.36', 1, '2026-05-01 07:26:33'),
(16, '5c35c331da4b7d3134269576529d351f182be1881bd6b185732ac657b2cbdf1e', 'd13ef77de778c702eb0aa9c4c40df69ab5cb6059db210b2fa68d9d72e996ad80', NULL, NULL, NULL, 'college', '2026-05-01 15:26:00', '2026-05-08 15:26:00', NULL, NULL, NULL, 1, '2026-05-01 07:26:41');

-- --------------------------------------------------------

--
-- Table structure for table `questions`
--

CREATE TABLE `questions` (
  `id` int(11) NOT NULL,
  `part_id` int(11) DEFAULT NULL,
  `question_text` text NOT NULL,
  `question_order` int(11) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `questions`
--

INSERT INTO `questions` (`id`, `part_id`, `question_text`, `question_order`, `is_active`, `created_at`) VALUES
(1, 1, 'Demonstrates mastery of the subject matter', 1, 1, '2026-03-10 04:51:38'),
(2, 1, 'Explains lessons clearly and effectively', 2, 1, '2026-03-10 04:51:38'),
(3, 1, 'Uses appropriate teaching strategies and methodologies', 3, 1, '2026-03-10 04:51:38'),
(4, 1, 'Integrates technology effectively in teaching', 4, 1, '2026-03-10 04:51:38'),
(5, 1, 'Provides relevant examples and applications', 5, 1, '2026-03-10 04:51:38'),
(6, 1, 'Encourages critical thinking and problem-solving', 6, 1, '2026-03-10 04:51:38'),
(7, 2, 'Maintains discipline and order in the classroom', 1, 1, '2026-03-10 04:51:38'),
(8, 2, 'Creates a conducive learning environment', 2, 1, '2026-03-10 04:51:38'),
(9, 2, 'Manages class time efficiently', 3, 1, '2026-03-10 04:51:38'),
(10, 2, 'Handles diverse student needs effectively', 4, 1, '2026-03-10 04:51:38'),
(11, 2, 'Promotes student participation and engagement', 5, 1, '2026-03-10 04:51:38'),
(12, 3, 'Keeps updated with developments in the field', 1, 1, '2026-03-10 04:51:38'),
(13, 3, 'Participates in professional development activities', 2, 1, '2026-03-10 04:51:38'),
(14, 3, 'Shares knowledge and best practices with colleagues', 3, 1, '2026-03-10 04:51:38'),
(15, 3, 'Demonstrates commitment to continuous learning', 4, 1, '2026-03-10 04:51:38'),
(16, 4, 'Shows enthusiasm and passion for teaching', 1, 1, '2026-03-10 04:51:38'),
(17, 4, 'Is approachable and responsive to student needs', 2, 1, '2026-03-10 04:51:38'),
(18, 4, 'Demonstrates fairness and impartiality', 3, 1, '2026-03-10 04:51:38'),
(19, 4, 'Maintains professional ethics and conduct', 4, 1, '2026-03-10 04:51:38'),
(20, 4, 'Shows respect for students and colleagues', 5, 1, '2026-03-10 04:51:38');

-- --------------------------------------------------------

--
-- Table structure for table `question_parts`
--

CREATE TABLE `question_parts` (
  `id` int(11) NOT NULL,
  `part_number` int(11) NOT NULL,
  `part_name` varchar(100) NOT NULL,
  `part_description` text DEFAULT NULL,
  `part_order` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `question_parts`
--

INSERT INTO `question_parts` (`id`, `part_number`, `part_name`, `part_description`, `part_order`, `created_at`) VALUES
(1, 1, 'Instructional Competence', 'Evaluation of teaching methods and subject matter expertise', 1, '2026-03-10 04:51:38'),
(2, 2, 'Classroom Management', 'Assessment of classroom control and learning environment', 2, '2026-03-10 04:51:38'),
(3, 3, 'Professional Development', 'Evaluation of professional growth and development activities', 3, '2026-03-10 04:51:38'),
(4, 4, 'Personal and Social Qualities', 'Assessment of interpersonal skills and professional conduct', 4, '2026-03-10 04:51:38');

-- --------------------------------------------------------

--
-- Table structure for table `semesters`
--

CREATE TABLE `semesters` (
  `id` int(11) NOT NULL,
  `semester_number` int(11) NOT NULL COMMENT '1 for 1st Sem, 2 for 2nd Sem',
  `semester_name` varchar(50) NOT NULL,
  `academic_year` varchar(20) DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 0 COMMENT '1 = active semester, 0 = inactive',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `semesters`
--

INSERT INTO `semesters` (`id`, `semester_number`, `semester_name`, `academic_year`, `start_date`, `end_date`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 1, '1st Semester', '2025-2026', NULL, NULL, 0, '2026-03-28 04:51:20', '2026-05-01 06:06:26'),
(2, 2, '2nd Semester', '2025-2026', NULL, NULL, 1, '2026-03-28 04:51:20', '2026-05-01 06:06:26');

-- --------------------------------------------------------

--
-- Table structure for table `student_evaluation_attempts`
--

CREATE TABLE `student_evaluation_attempts` (
  `id` int(11) NOT NULL,
  `student_number` varchar(50) NOT NULL,
  `token_hash` char(64) DEFAULT NULL,
  `teacher_id` int(11) NOT NULL,
  `subject_id` int(11) DEFAULT NULL,
  `department` varchar(50) NOT NULL DEFAULT 'college',
  `evaluation_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student_evaluation_attempts`
--

INSERT INTO `student_evaluation_attempts` (`id`, `student_number`, `token_hash`, `teacher_id`, `subject_id`, `department`, `evaluation_id`, `created_at`) VALUES
(1, '21000631100', NULL, 1, NULL, 'college', 23, '2026-04-27 14:32:32'),
(2, '21000631100', NULL, 14, NULL, 'college', 24, '2026-04-27 14:34:40'),
(3, '21000631100', NULL, 17, NULL, 'college', 25, '2026-04-27 15:19:13'),
(11, '21000631100', '5c35c331da4b7d3134269576529d351f182be1881bd6b185732ac657b2cbdf1e', 14, NULL, 'college', 30, '2026-05-01 07:35:06');

-- --------------------------------------------------------

--
-- Table structure for table `student_numbers`
--

CREATE TABLE `student_numbers` (
  `id` int(11) NOT NULL,
  `student_number` varchar(50) NOT NULL,
  `student_name` varchar(255) DEFAULT NULL,
  `section` varchar(100) DEFAULT NULL,
  `department` varchar(50) NOT NULL DEFAULT 'college',
  `created_by_admin_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by_admin_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student_numbers`
--

INSERT INTO `student_numbers` (`id`, `student_number`, `student_name`, `section`, `department`, `created_by_admin_id`, `created_at`, `updated_at`, `deleted_at`, `deleted_by_admin_id`) VALUES
(1, '21000631100', 'Josh Amron S. Awitan', 'BSIS 42B', 'college', 1, '2026-04-27 14:57:43', '2026-05-01 05:49:53', NULL, NULL),
(2, '22000640900', 'Simeon M. Kulalo', 'BSIS 42B', 'college', 1, '2026-04-27 15:01:47', '2026-05-01 05:50:14', NULL, NULL),
(3, '20002085700', 'Jasmine G. Española', 'BSIS 42B', 'college', 1, '2026-04-27 15:58:05', '2026-05-01 05:50:07', NULL, NULL),
(7, '20000000000', 'Juan Dela Cruz', NULL, 'college', 1, '2026-04-30 09:21:57', NULL, NULL, NULL),
(8, '20260063000', 'Maria Santos', NULL, 'college', 1, '2026-04-30 09:28:24', NULL, NULL, NULL),
(15, '20002791600', 'Kurtnie Love D. Delos Santos', 'BSIS 42B', 'college', 1, '2026-05-01 07:49:53', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `student_subject_assignments`
--

CREATE TABLE `student_subject_assignments` (
  `student_number_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student_subject_assignments`
--

INSERT INTO `student_subject_assignments` (`student_number_id`, `teacher_id`, `subject_id`, `assigned_at`) VALUES
(1, 13, 18, '2026-05-01 06:38:07'),
(1, 14, 22, '2026-05-01 06:38:07'),
(1, 17, 30, '2026-05-01 06:38:07'),
(1, 29, 29, '2026-05-01 06:38:07'),
(2, 13, 18, '2026-05-01 06:38:07'),
(2, 14, 22, '2026-05-01 06:38:07'),
(2, 17, 30, '2026-05-01 06:38:07'),
(2, 29, 29, '2026-05-01 06:38:07'),
(3, 13, 18, '2026-05-01 06:38:07'),
(3, 14, 22, '2026-05-01 06:38:07'),
(3, 17, 30, '2026-05-01 06:38:07'),
(3, 29, 29, '2026-05-01 06:38:07'),
(15, 13, 18, '2026-05-01 07:49:53'),
(15, 14, 22, '2026-05-01 07:49:53'),
(15, 17, 30, '2026-05-01 07:49:53'),
(15, 29, 29, '2026-05-01 07:49:53');

-- --------------------------------------------------------

--
-- Table structure for table `student_teacher_assignments`
--

CREATE TABLE `student_teacher_assignments` (
  `student_number_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student_teacher_assignments`
--

INSERT INTO `student_teacher_assignments` (`student_number_id`, `teacher_id`, `assigned_at`) VALUES
(1, 13, '2026-05-01 06:38:07'),
(1, 14, '2026-05-01 06:38:07'),
(1, 17, '2026-05-01 06:38:07'),
(1, 29, '2026-05-01 06:38:07'),
(2, 13, '2026-05-01 06:38:07'),
(2, 14, '2026-05-01 06:38:07'),
(2, 17, '2026-05-01 06:38:07'),
(2, 29, '2026-05-01 06:38:07'),
(3, 13, '2026-05-01 06:38:07'),
(3, 14, '2026-05-01 06:38:07'),
(3, 17, '2026-05-01 06:38:07'),
(3, 29, '2026-05-01 06:38:07'),
(15, 13, '2026-05-01 07:49:53'),
(15, 14, '2026-05-01 07:49:53'),
(15, 17, '2026-05-01 07:49:53'),
(15, 29, '2026-05-01 07:49:53');

-- --------------------------------------------------------

--
-- Table structure for table `subjects`
--

CREATE TABLE `subjects` (
  `id` int(11) NOT NULL,
  `subject_name` varchar(255) NOT NULL,
  `subject_code` varchar(50) DEFAULT NULL,
  `semester_id` int(11) DEFAULT NULL,
  `department` varchar(100) DEFAULT NULL,
  `is_active` tinyint(4) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `subjects`
--

INSERT INTO `subjects` (`id`, `subject_name`, `subject_code`, `semester_id`, `department`, `is_active`, `created_at`) VALUES
(12, 'IS Design Project 1', 'IS6398', 1, 'college', 0, '2026-03-15 09:01:10'),
(14, 'Rizal', '1234', 2, 'shs', 1, '2026-03-28 05:26:05'),
(15, 'PAGBASA', '456', 1, 'shs', 0, '2026-03-28 14:19:33'),
(18, 'Technopreneurship', 'ITE6301', 2, 'college', 1, '2026-03-30 06:14:58'),
(21, 'Webdev 1', '123', 1, 'college', 0, '2026-03-30 06:15:35'),
(22, 'XML-Based Web Applications', 'IT6316', 2, 'college', 1, '2026-03-30 06:15:46'),
(23, 'asd', '123', 1, 'shs', 0, '2026-03-31 08:18:53'),
(25, 'IS Design', '123', 1, 'shs', 0, '2026-03-15 09:01:10'),
(28, 'IS Major Elective 2', '123', 1, 'college', 0, '2026-05-01 05:25:37'),
(29, 'Life and Works of Jose Rizal', 'GE6300', 2, 'college', 1, '2026-05-01 05:28:55'),
(30, 'Unified Functional Testing', 'CS6306', 2, 'college', 1, '2026-05-01 05:29:22'),
(31, 'IS Design Project 2', 'IS6399', 2, 'college', 1, '2026-05-01 05:32:51'),
(32, 'Art Appreciation', 'GE6115', 1, 'college', 0, '2026-05-01 05:38:43');

-- --------------------------------------------------------

--
-- Table structure for table `subjects_backup`
--

CREATE TABLE `subjects_backup` (
  `id` int(11) NOT NULL DEFAULT 0,
  `teacher_id` int(11) NOT NULL,
  `subject_name` varchar(255) NOT NULL,
  `subject_code` varchar(50) DEFAULT NULL,
  `department` varchar(100) DEFAULT NULL,
  `is_active` tinyint(4) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `subjects_backup`
--

INSERT INTO `subjects_backup` (`id`, `teacher_id`, `subject_name`, `subject_code`, `department`, `is_active`, `created_at`) VALUES
(1, 5, 'Web Development', '234', '123', 1, '2026-03-15 07:36:48');

-- --------------------------------------------------------

--
-- Table structure for table `teachers`
--

CREATE TABLE `teachers` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `department` varchar(100) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `teachers`
--

INSERT INTO `teachers` (`id`, `name`, `department`, `email`, `created_at`) VALUES
(1, 'Dr. Cristan Marquez', 'College', 'marquez@gmail.com', '2026-03-10 04:51:38'),
(2, 'Mrs. Marina Legaspi', 'College/Senior High School', 'legaspi@gmail.com', '2026-03-10 04:51:38'),
(3, 'Mr. Joselito Zacarias', 'Senior High School', 'zacarias@gmail.com', '2026-03-10 04:51:38'),
(4, 'Mrs. Armida D. De Guzman', 'College', 'deguzman@gmail.com', '2026-03-10 04:51:38'),
(5, 'Mr. Renato Guina', 'Senior High School', 'guina@gmail.com', '2026-03-10 04:58:24'),
(6, 'Atty. Rigel Kent F. Villacarlos', 'College', 'rigel.villacarlos@aclc.edu.ph', '2026-03-15 08:35:57'),
(7, 'Ms. Jennifer O. Dimacyat', 'College/Senior High School', 'jennifer.dimacyat@aclc.edu.ph', '2026-03-15 08:35:57'),
(8, 'Ms. Susan Erpelo', 'College', 'susan.erpelo@aclc.edu.ph', '2026-03-15 08:35:57'),
(9, 'Dr. Jomart Redubla', 'College', 'jomart.redubla@aclc.edu.ph', '2026-03-15 08:35:57'),
(10, 'Mr. Francis Limpin', 'College', 'francis.limpin@aclc.edu.ph', '2026-03-15 08:35:57'),
(11, 'Mr. Jason Romeo Reyes', 'College/Senior High School', 'jason.reyes@aclc.edu.ph', '2026-03-15 08:35:57'),
(12, 'Mrs. Catherine De Guzman', 'College', 'catherine.deguzman@aclc.edu.ph', '2026-03-15 08:35:57'),
(13, 'Mr. Erjohn Paul Ostani', 'College', 'erjohn.ostani@aclc.edu.ph', '2026-03-15 08:35:57'),
(14, 'Mr. Joseph Domingo', 'College', 'joseph.domingo@aclc.edu.ph', '2026-03-15 08:35:57'),
(15, 'Mr. Ronnie Gatdula', 'College', 'ronnie.gatdula@aclc.edu.ph', '2026-03-15 08:35:57'),
(16, 'Mr. Ricky Bambilla', 'College', 'ricky.bambilla@aclc.edu.ph', '2026-03-15 08:35:57'),
(17, 'Mr. Geovani Jomoc', 'College', 'geovani.jomoc@aclc.edu.ph', '2026-03-15 08:35:57'),
(18, 'Mr. Karl Baguio', 'College', 'karl.baguio@aclc.edu.ph', '2026-03-15 08:35:57'),
(27, 'amron suaze', 'Senior High School', 'amronsuaze@gmail.com', '2026-04-27 07:23:59'),
(29, 'Mr. Aljun Cruz', 'College', 'aljuncruz@gmail.com', '2026-05-01 06:07:21');

-- --------------------------------------------------------

--
-- Table structure for table `teacher_subjects`
--

CREATE TABLE `teacher_subjects` (
  `teacher_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `teacher_subjects`
--

INSERT INTO `teacher_subjects` (`teacher_id`, `subject_id`, `assigned_at`) VALUES
(13, 18, '2026-05-01 05:41:04'),
(14, 22, '2026-05-01 05:40:48'),
(14, 28, '2026-05-01 05:40:48'),
(17, 12, '2026-05-01 06:37:55'),
(17, 30, '2026-05-01 06:37:55'),
(29, 29, '2026-05-01 06:07:21');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin_users`
--
ALTER TABLE `admin_users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_id` (`id`),
  ADD KEY `idx_email` (`email`),
  ADD KEY `idx_username` (`username`);

--
-- Indexes for table `answers`
--
ALTER TABLE `answers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `evaluation_id` (`evaluation_id`),
  ADD KEY `question_id` (`question_id`);

--
-- Indexes for table `api_rate_limits`
--
ALTER TABLE `api_rate_limits`
  ADD PRIMARY KEY (`identifier_hash`),
  ADD KEY `idx_window_start` (`window_start`);

--
-- Indexes for table `api_tokens`
--
ALTER TABLE `api_tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token_hash` (`token_hash`),
  ADD KEY `idx_token_hash` (`token_hash`),
  ADD KEY `idx_admin_user_id` (`admin_user_id`),
  ADD KEY `idx_last_used_at` (`last_used_at`);

--
-- Indexes for table `evaluations`
--
ALTER TABLE `evaluations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `teacher_id` (`teacher_id`),
  ADD KEY `subject_id` (`subject_id`),
  ADD KEY `idx_eval_student_token_flow` (`student_number`,`teacher_id`,`subject_id`);

--
-- Indexes for table `evaluation_tokens`
--
ALTER TABLE `evaluation_tokens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token_hash` (`token_hash`),
  ADD KEY `idx_token_hash` (`token_hash`),
  ADD KEY `idx_teacher_subject` (`teacher_id`,`subject_id`),
  ADD KEY `idx_expires_at` (`expires_at`),
  ADD KEY `idx_used_at` (`used_at`);

--
-- Indexes for table `questions`
--
ALTER TABLE `questions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `part_id` (`part_id`),
  ADD KEY `idx_part_active_order` (`part_id`,`is_active`,`question_order`);

--
-- Indexes for table `question_parts`
--
ALTER TABLE `question_parts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_part_order` (`part_order`);

--
-- Indexes for table `semesters`
--
ALTER TABLE `semesters`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `semester_number_year` (`semester_number`,`academic_year`);

--
-- Indexes for table `student_evaluation_attempts`
--
ALTER TABLE `student_evaluation_attempts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_token_student_teacher_subject` (`token_hash`,`student_number`,`teacher_id`,`subject_id`),
  ADD KEY `idx_student_number` (`student_number`),
  ADD KEY `idx_teacher_id` (`teacher_id`),
  ADD KEY `idx_department` (`department`),
  ADD KEY `idx_token_hash` (`token_hash`),
  ADD KEY `idx_student_token_lookup` (`student_number`,`token_hash`),
  ADD KEY `idx_eval_attempt_insert` (`student_number`,`token_hash`,`teacher_id`,`subject_id`),
  ADD KEY `idx_subject_id` (`subject_id`);

--
-- Indexes for table `student_numbers`
--
ALTER TABLE `student_numbers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `student_number` (`student_number`),
  ADD KEY `idx_student_number` (`student_number`),
  ADD KEY `idx_department` (`department`),
  ADD KEY `idx_student_lookup_active` (`student_number`,`department`,`deleted_at`);

--
-- Indexes for table `student_subject_assignments`
--
ALTER TABLE `student_subject_assignments`
  ADD PRIMARY KEY (`student_number_id`,`teacher_id`,`subject_id`),
  ADD KEY `idx_teacher_id` (`teacher_id`),
  ADD KEY `idx_subject_id` (`subject_id`);

--
-- Indexes for table `student_teacher_assignments`
--
ALTER TABLE `student_teacher_assignments`
  ADD PRIMARY KEY (`student_number_id`,`teacher_id`),
  ADD KEY `idx_teacher_id` (`teacher_id`);

--
-- Indexes for table `subjects`
--
ALTER TABLE `subjects`
  ADD PRIMARY KEY (`id`),
  ADD KEY `semester_id` (`semester_id`),
  ADD KEY `idx_active_semester_name` (`is_active`,`semester_id`,`subject_name`);

--
-- Indexes for table `teachers`
--
ALTER TABLE `teachers`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `teacher_subjects`
--
ALTER TABLE `teacher_subjects`
  ADD PRIMARY KEY (`teacher_id`,`subject_id`),
  ADD KEY `subject_id` (`subject_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin_users`
--
ALTER TABLE `admin_users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `answers`
--
ALTER TABLE `answers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=672;

--
-- AUTO_INCREMENT for table `api_tokens`
--
ALTER TABLE `api_tokens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=48;

--
-- AUTO_INCREMENT for table `evaluations`
--
ALTER TABLE `evaluations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=35;

--
-- AUTO_INCREMENT for table `evaluation_tokens`
--
ALTER TABLE `evaluation_tokens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `questions`
--
ALTER TABLE `questions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `question_parts`
--
ALTER TABLE `question_parts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `semesters`
--
ALTER TABLE `semesters`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `student_evaluation_attempts`
--
ALTER TABLE `student_evaluation_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `student_numbers`
--
ALTER TABLE `student_numbers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `subjects`
--
ALTER TABLE `subjects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=33;

--
-- AUTO_INCREMENT for table `teachers`
--
ALTER TABLE `teachers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `answers`
--
ALTER TABLE `answers`
  ADD CONSTRAINT `answers_ibfk_1` FOREIGN KEY (`evaluation_id`) REFERENCES `evaluations` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `answers_ibfk_2` FOREIGN KEY (`question_id`) REFERENCES `questions` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `api_tokens`
--
ALTER TABLE `api_tokens`
  ADD CONSTRAINT `fk_api_tokens_admin_user` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `evaluations`
--
ALTER TABLE `evaluations`
  ADD CONSTRAINT `evaluations_ibfk_1` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `evaluations_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `questions`
--
ALTER TABLE `questions`
  ADD CONSTRAINT `questions_ibfk_1` FOREIGN KEY (`part_id`) REFERENCES `question_parts` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `student_subject_assignments`
--
ALTER TABLE `student_subject_assignments`
  ADD CONSTRAINT `student_subject_assignments_student_fk` FOREIGN KEY (`student_number_id`) REFERENCES `student_numbers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `student_subject_assignments_subject_fk` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `student_subject_assignments_teacher_fk` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `student_teacher_assignments`
--
ALTER TABLE `student_teacher_assignments`
  ADD CONSTRAINT `student_teacher_assignments_student_fk` FOREIGN KEY (`student_number_id`) REFERENCES `student_numbers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `student_teacher_assignments_teacher_fk` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `subjects`
--
ALTER TABLE `subjects`
  ADD CONSTRAINT `subjects_ibfk_1` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `teacher_subjects`
--
ALTER TABLE `teacher_subjects`
  ADD CONSTRAINT `teacher_subjects_ibfk_1` FOREIGN KEY (`teacher_id`) REFERENCES `teachers` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `teacher_subjects_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
