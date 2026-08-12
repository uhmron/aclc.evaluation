-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Apr 01, 2026 at 12:01 PM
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
(1, 'admin', '0192023a7bbd73250516f069df18b500', 'admin@aclc.edu.ph', 'college_admin', '2026-03-10 04:51:38', 'admin_1_1774874391.png'),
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

--
-- Dumping data for table `answers`
--

INSERT INTO `answers` (`id`, `evaluation_id`, `question_id`, `rating`, `comment`) VALUES
(301, 16, 1, 3, NULL),
(302, 16, 2, 3, NULL),
(303, 16, 3, 3, NULL),
(304, 16, 4, 3, NULL),
(305, 16, 5, 3, NULL),
(306, 16, 6, 3, NULL),
(307, 16, 7, 3, NULL),
(308, 16, 8, 3, NULL),
(309, 16, 9, 3, NULL),
(310, 16, 10, 3, NULL),
(311, 16, 11, 3, NULL),
(312, 16, 12, 3, NULL),
(313, 16, 13, 3, NULL),
(314, 16, 14, 3, NULL),
(315, 16, 15, 3, NULL),
(316, 16, 16, 3, NULL),
(317, 16, 17, 3, NULL),
(318, 16, 18, 3, NULL),
(319, 16, 19, 3, NULL),
(320, 16, 20, 3, NULL),
(321, 17, 1, 5, NULL),
(322, 17, 2, 5, NULL),
(323, 17, 3, 5, NULL),
(324, 17, 4, 5, NULL),
(325, 17, 5, 5, NULL),
(326, 17, 6, 5, NULL),
(327, 17, 7, 5, NULL),
(328, 17, 8, 5, NULL),
(329, 17, 9, 5, NULL),
(330, 17, 10, 5, NULL),
(331, 17, 11, 5, NULL),
(332, 17, 12, 5, NULL),
(333, 17, 13, 5, NULL),
(334, 17, 14, 5, NULL),
(335, 17, 15, 5, NULL),
(336, 17, 16, 5, NULL),
(337, 17, 17, 5, NULL),
(338, 17, 18, 5, NULL),
(339, 17, 19, 5, NULL),
(340, 17, 20, 5, NULL),
(341, 18, 1, 4, NULL),
(342, 18, 2, 4, NULL),
(343, 18, 3, 4, NULL),
(344, 18, 4, 4, NULL),
(345, 18, 5, 4, NULL),
(346, 18, 6, 4, NULL),
(347, 18, 7, 4, NULL),
(348, 18, 8, 4, NULL),
(349, 18, 9, 4, NULL),
(350, 18, 10, 4, NULL),
(351, 18, 11, 4, NULL),
(352, 18, 12, 4, NULL),
(353, 18, 13, 4, NULL),
(354, 18, 14, 4, NULL),
(355, 18, 15, 4, NULL),
(356, 18, 16, 4, NULL),
(357, 18, 17, 4, NULL),
(358, 18, 18, 4, NULL),
(359, 18, 19, 4, NULL),
(360, 18, 20, 4, NULL);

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
  `comments` text DEFAULT NULL,
  `evaluation_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `department` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `evaluations`
--

INSERT INTO `evaluations` (`id`, `teacher_id`, `subject_id`, `evaluator_name`, `evaluator_email`, `comments`, `evaluation_date`, `department`) VALUES
(16, 1, 16, 'Anonymous', '', '3', '2026-03-31 12:45:19', 'college'),
(17, 14, 1, 'Anonymous', '', '5', '2026-04-01 08:41:56', 'college'),
(18, 17, 12, 'Anonymous', '', '4', '2026-04-01 09:20:53', 'college');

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
(1, 1, '1st Semester', '2025-2026', NULL, NULL, 1, '2026-03-28 04:51:20', '2026-03-31 11:31:58'),
(2, 2, '2nd Semester', '2025-2026', NULL, NULL, 0, '2026-03-28 04:51:20', '2026-03-31 11:31:58');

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
(1, 'Web Development', '234', 1, 'college', 1, '2026-03-15 07:36:48'),
(12, 'IS Design', '123', 1, 'college', 1, '2026-03-15 09:01:10'),
(14, 'Rizal', '1234', 2, 'shs', 0, '2026-03-28 05:26:05'),
(15, 'PAGBASA', '456', 1, 'shs', 1, '2026-03-28 14:19:33'),
(16, 'IAS', '1234', 1, 'college', 1, '2026-03-28 19:53:48'),
(18, 'Technopreneurship', '123', 2, 'college', 0, '2026-03-30 06:14:58'),
(19, 'Ethics', '123', 1, 'college', 1, '2026-03-30 06:15:13'),
(20, 'Ethics 2', '123', 2, 'college', 0, '2026-03-30 06:15:21'),
(21, 'Webdev 1', '123', 1, 'college', 1, '2026-03-30 06:15:35'),
(22, 'Webdev 2', '123', 2, 'college', 0, '2026-03-30 06:15:46'),
(23, 'asd', '123', 1, 'shs', 1, '2026-03-31 08:18:53'),
(24, '456', '456', 1, 'college', 1, '2026-03-31 09:01:01'),
(25, 'IS Design', '123', 1, 'shs', 1, '2026-03-15 09:01:10');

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
(23, 'josh', 'College', 'josh@gmail.com', '2026-03-31 10:04:55');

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
(1, 16, '2026-03-30 06:38:31'),
(14, 1, '2026-03-15 09:02:33'),
(17, 12, '2026-03-15 09:02:19');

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
-- Indexes for table `evaluations`
--
ALTER TABLE `evaluations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `teacher_id` (`teacher_id`),
  ADD KEY `subject_id` (`subject_id`);

--
-- Indexes for table `questions`
--
ALTER TABLE `questions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `part_id` (`part_id`);

--
-- Indexes for table `question_parts`
--
ALTER TABLE `question_parts`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `semesters`
--
ALTER TABLE `semesters`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `semester_number_year` (`semester_number`,`academic_year`);

--
-- Indexes for table `subjects`
--
ALTER TABLE `subjects`
  ADD PRIMARY KEY (`id`),
  ADD KEY `semester_id` (`semester_id`);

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
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=361;

--
-- AUTO_INCREMENT for table `evaluations`
--
ALTER TABLE `evaluations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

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
-- AUTO_INCREMENT for table `subjects`
--
ALTER TABLE `subjects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `teachers`
--
ALTER TABLE `teachers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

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
