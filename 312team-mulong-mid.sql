-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Generation Time: Dec 01, 2026 at 02:55 AM
-- Server version: 8.2.0
-- PHP Version: 8.2.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `312team-mulong-mid`
--

-- --------------------------------------------------------

--
-- Table structure for table `check_ins`
--

DROP TABLE IF EXISTS `check_ins`;
CREATE TABLE IF NOT EXISTS `check_ins` (
  `checkin_id` int NOT NULL AUTO_INCREMENT,
  `member_id` int NOT NULL,
  `checkin_date` date NOT NULL,
  `time_in` time NOT NULL,
  `time_out` time DEFAULT NULL,
  PRIMARY KEY (`checkin_id`),
  KEY `member_id` (`member_id`)
) ENGINE=MyISAM AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `check_ins`
--

INSERT INTO `check_ins` (`checkin_id`, `member_id`, `checkin_date`, `time_in`, `time_out`) VALUES
(1, 1, '2026-10-01', '17:30:00', '19:00:00'),
(2, 1, '2026-10-03', '18:00:00', '19:30:00'),
(3, 1, '2026-10-06', '17:45:00', '19:15:00'),
(4, 2, '2026-10-02', '16:00:00', '17:30:00'),
(5, 2, '2026-10-05', '16:15:00', '18:00:00'),
(6, 3, '2026-10-01', '07:00:00', '08:30:00'),
(7, 3, '2026-10-04', '07:15:00', '08:45:00'),
(8, 3, '2026-10-07', '07:00:00', '08:30:00'),
(9, 4, '2026-09-25', '18:00:00', '19:00:00'),
(10, 5, '2026-09-28', '17:30:00', '19:00:00'),
(11, 6, '2026-10-05', '08:00:00', '09:30:00'),
(12, 7, '2026-09-20', '18:30:00', '20:00:00'),
(13, 8, '2026-10-03', '17:00:00', '18:30:00');

-- --------------------------------------------------------

--
-- Table structure for table `custom_workouts`
--

DROP TABLE IF EXISTS `custom_workouts`;
CREATE TABLE IF NOT EXISTS `custom_workouts` (
  `custom_workout_id` int NOT NULL AUTO_INCREMENT,
  `member_id` int NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'strength',
  `duration` int NOT NULL DEFAULT '30',
  `intensity` enum('low','medium','high') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `kcal` int NOT NULL DEFAULT '0',
  `exercises` json DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`custom_workout_id`),
  KEY `member_id` (`member_id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `custom_workouts`
--

INSERT INTO `custom_workouts` (`custom_workout_id`, `member_id`, `name`, `type`, `duration`, `intensity`, `kcal`, `exercises`, `created_at`, `updated_at`) VALUES
(1, 9, 'qweqweqwe', 'cardio', 1, 'low', 5, '[{\"name\": \"Arm Circles\", \"reps\": 10, \"sets\": 3}]', '2026-10-24 21:22:48', NULL),
(2, 9, 'asdasd', 'cardio', 1, 'low', 5, '[{\"name\": \"Ab Wheel Rollout\", \"reps\": 10, \"sets\": 3}]', '2026-10-24 21:55:40', NULL),
(3, 9, 'qweqwe', 'strength', 1, 'medium', 8, '[{\"name\": \"Arnold Press\", \"reps\": 10, \"sets\": 3}]', '2026-10-24 22:47:50', NULL),
(4, 9, 'tryrty', 'yoga', 1, 'high', 12, '[{\"name\": \"Barbell Curl\", \"reps\": 10, \"sets\": 3}]', '2026-10-24 22:51:00', NULL),
(5, 9, 'kahdahwodoad', 'yoga', 2, 'high', 24, '[{\"name\": \"Bench Dip\", \"reps\": 10, \"sets\": 3}]', '2026-10-24 22:55:42', NULL),
(6, 9, 'adwadregagregaerg', 'hiit', 71, 'medium', 568, '[{\"name\": \"Bulgarian Split Squat\", \"reps\": 10, \"sets\": 3}, {\"name\": \"Chest Dip\", \"reps\": 10, \"sets\": 3}, {\"name\": \"Dumbbell Fly\", \"reps\": 10, \"sets\": 3}]', '2026-10-24 22:56:07', NULL),
(7, 9, 'qweqwbdivqwlidboqwdboquwbdoubqdquwbd', 'cardio', 120, 'low', 600, '[{\"name\": \"Box Jump\", \"reps\": 10, \"sets\": 3}, {\"name\": \"Foam Roll Back\", \"reps\": 10, \"sets\": 3}]', '2026-10-24 22:57:11', NULL),
(8, 9, 'hodhnzxcnzxcn,mzxcz,bvcnzbxc,', 'hiit', 5, 'high', 60, '[{\"name\": \"Ab Wheel Rollout\", \"reps\": 10, \"sets\": 3}, {\"name\": \"Arm Circles\", \"reps\": 10, \"sets\": 3}]', '2026-10-24 22:57:26', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `members`
--

DROP TABLE IF EXISTS `members`;
CREATE TABLE IF NOT EXISTS `members` (
  `member_id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `address` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contact_no` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `emergency_contact_no` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `starting_date` date NOT NULL,
  `expiration_date` date NOT NULL,
  `membership_type_id` int NOT NULL,
  `offline_id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`member_id`),
  UNIQUE KEY `offline_id` (`offline_id`),
  KEY `membership_type_id` (`membership_type_id`)
) ENGINE=MyISAM AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `members`
--

INSERT INTO `members` (`member_id`, `name`, `address`, `contact_no`, `emergency_contact_no`, `starting_date`, `expiration_date`, `membership_type_id`, `offline_id`) VALUES
(1, 'Juan Dela Cruz', 'Meycauayan, Bulacan', '09171234567', '09181234567', '2026-09-01', '2026-10-01', 1, NULL),
(2, 'Maria Santos', 'Malolos, Bulacan', '09201234567', '09211234567', '2026-08-15', '2026-11-13', 2, NULL),
(3, 'Carlo Reyes', 'Marilao, Bulacan', '09301234567', '09311234567', '2026-07-01', '2027-06-30', 4, NULL),
(4, 'Angela Garcia', 'Bocaue, Bulacan', '09401234567', '09411234567', '2026-09-20', '2026-10-20', 1, NULL),
(5, 'Mark Mendoza', 'Valenzuela City', '09501234567', '09511234567', '2026-08-01', '2026-10-30', 2, NULL),
(6, 'Sofia Cruz', 'Meycauayan, Bulacan', '09601234567', '09611234567', '2026-06-01', '2027-05-31', 4, NULL),
(7, 'Daniel Flores', 'Obando, Bulacan', '09701234567', '09711234567', '2026-09-10', '2026-10-10', 1, NULL),
(8, 'Patricia Ramos', 'Marilao, Bulacan', '09801234567', '09811234567', '2026-08-20', '2026-11-18', 2, NULL),
(9, 'GymTrack Demo', 'Demo Account', '09170000009', '09180000009', '2026-10-01', '2026-11-01', 1, NULL),
(10, 'Roejahn Florido', 'baguio', '09629830829', '09913304782', '2026-10-24', '2026-11-23', 1, 'b04b5fda-45c9-4144-b0ab-e098bbb7f679');

-- --------------------------------------------------------

--
-- Table structure for table `membership_types`
--

DROP TABLE IF EXISTS `membership_types`;
CREATE TABLE IF NOT EXISTS `membership_types` (
  `membership_type_id` int NOT NULL AUTO_INCREMENT,
  `type_name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `duration_days` int NOT NULL,
  PRIMARY KEY (`membership_type_id`)
) ENGINE=MyISAM AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `membership_types`
--

INSERT INTO `membership_types` (`membership_type_id`, `type_name`, `price`, `duration_days`) VALUES
(1, 'Promo', 1500.00, 30),
(2, 'Regular', 1750.00, 30),
(3, 'Premium', 2500.00, 30);

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

DROP TABLE IF EXISTS `payments`;
CREATE TABLE IF NOT EXISTS `payments` (
  `payment_id` int NOT NULL AUTO_INCREMENT,
  `member_id` int NOT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` enum('Cash','GCash','Card','Bank Transfer') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `payment_status` enum('Paid','Pending','Refunded') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'Paid',
  PRIMARY KEY (`payment_id`),
  KEY `member_id` (`member_id`)
) ENGINE=MyISAM AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`payment_id`, `member_id`, `payment_date`, `amount`, `payment_method`, `payment_status`) VALUES
(1, 1, '2026-09-01', 1500.00, 'GCash', 'Paid'),
(2, 2, '2026-08-15', 4000.00, 'Cash', 'Paid'),
(3, 3, '2026-07-01', 12000.00, 'Bank Transfer', 'Paid'),
(4, 4, '2026-09-20', 1500.00, 'GCash', 'Paid'),
(5, 5, '2026-08-01', 4000.00, 'Card', 'Paid'),
(6, 6, '2026-06-01', 12000.00, 'Bank Transfer', 'Paid'),
(7, 7, '2026-09-10', 1500.00, 'Cash', 'Paid'),
(8, 8, '2026-08-20', 4000.00, 'GCash', 'Paid'),
(9, 1, '2026-10-01', 1500.00, 'GCash', 'Paid'),
(10, 2, '2026-10-01', 4000.00, 'Cash', 'Paid');

-- --------------------------------------------------------

--
-- Table structure for table `personal_records`
--

DROP TABLE IF EXISTS `personal_records`;
CREATE TABLE IF NOT EXISTS `personal_records` (
  `pr_id` int NOT NULL AUTO_INCREMENT,
  `member_id` int NOT NULL,
  `exercise_id` int NOT NULL,
  `weight` decimal(6,2) NOT NULL,
  `reps` int NOT NULL,
  `date_achieved` date NOT NULL,
  PRIMARY KEY (`pr_id`),
  KEY `member_id` (`member_id`),
  KEY `exercise_id` (`exercise_id`)
) ENGINE=MyISAM AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `personal_records`
--

INSERT INTO `personal_records` (`pr_id`, `member_id`, `exercise_id`, `weight`, `reps`, `date_achieved`) VALUES
(1, 1, 1, 50.00, 1, '2026-10-06'),
(2, 1, 3, 80.00, 1, '2026-10-03'),
(3, 2, 8, 70.00, 1, '2026-10-05'),
(4, 3, 1, 100.00, 1, '2026-10-01'),
(5, 3, 3, 130.00, 1, '2026-10-01'),
(6, 3, 2, 140.00, 1, '2026-10-04'),
(7, 4, 1, 40.00, 1, '2026-09-25'),
(8, 5, 3, 90.00, 1, '2026-09-28');

-- --------------------------------------------------------

--
-- Table structure for table `progress_photos`
--

DROP TABLE IF EXISTS `progress_photos`;
CREATE TABLE IF NOT EXISTS `progress_photos` (
  `photo_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `description` varchar(300) DEFAULT NULL,
  `upload_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`photo_id`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=MyISAM AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `progress_photos`
--

INSERT INTO `progress_photos` (`photo_id`, `user_id`, `file_name`, `description`, `upload_date`) VALUES
(16, 1, '32fc47bdfea0be0225b29344d9bddfff.webp', '', '2026-12-01 02:04:32'),
(15, 1, '543ac0e473c8ef00203837580bd75269.webp', '', '2026-12-01 01:52:28');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
CREATE TABLE IF NOT EXISTS `users` (
  `user_id` int NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `username`, `password`) VALUES
(1, 'juandelacruz', '$2y$10$Zsjg1uWpvm/a85Al/wbfWeGhNGQkyFyMZ0Yhp1IeaXxMCUZ09QnGW'),
(2, 'mariasantos', '$2y$10$akAvaXJ0c5nw.FXKp4J7fuXotZKqD9ko23EdBwaxKDEpL.czR8DTe'),
(3, 'carlosreyes', '$2y$10$30EiNprQ4jaG4y99stO57.epZikdF54uK6bGlu9UCXecnLlTCHHO.'),
(4, 'angelagarcia', '$2y$10$XYDlNmQ9.o1tU1l8OWcvO.IiCd1E0kuKUhJTmzJ.Bx2vfsEabxvUO'),
(5, 'markmendoza', '$2y$10$VTODUbp1VM2bIhihVNpoRO3.10lOc8QIEOrLO/G5fwYX0AI9WOKgi'),
(6, 'sofiacruz', '$2y$10$YrXAFhPrVxkohJ7Rsmg5fOvB.4xgtfnvTqNPKuOeKWq6xMlgmmToq');

-- --------------------------------------------------------

--
-- Table structure for table `workout_logs`
--

DROP TABLE IF EXISTS `workout_logs`;
CREATE TABLE IF NOT EXISTS `workout_logs` (
  `workout_log_id` int NOT NULL AUTO_INCREMENT,
  `member_id` int NOT NULL,
  `exercise_id` int NOT NULL,
  `workout_date` date NOT NULL,
  `sets` int NOT NULL,
  `reps` int NOT NULL,
  `previous_weight` decimal(6,2) DEFAULT '0.00',
  `present_weight` decimal(6,2) DEFAULT '0.00',
  `workout_time` int DEFAULT NULL COMMENT 'Workout duration in minutes',
  PRIMARY KEY (`workout_log_id`),
  KEY `member_id` (`member_id`),
  KEY `exercise_id` (`exercise_id`)
) ENGINE=MyISAM AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `workout_logs`
--

INSERT INTO `workout_logs` (`workout_log_id`, `member_id`, `exercise_id`, `workout_date`, `sets`, `reps`, `previous_weight`, `present_weight`, `workout_time`) VALUES
(1, 1, 1, '2026-10-01', 4, 10, 40.00, 45.00, 20),
(2, 1, 4, '2026-10-01', 3, 10, 20.00, 22.50, 15),
(3, 1, 6, '2026-10-01', 3, 12, 25.00, 30.00, 10),
(4, 1, 3, '2026-10-03', 4, 8, 60.00, 65.00, 25),
(5, 1, 7, '2026-10-03', 3, 10, 45.00, 50.00, 15),
(6, 2, 11, '2026-10-02', 1, 30, 0.00, 0.00, 30),
(7, 2, 8, '2026-10-02', 3, 15, 50.00, 55.00, 15),
(8, 2, 10, '2026-10-05', 3, 30, 0.00, 0.00, 10),
(9, 3, 1, '2026-10-01', 5, 8, 80.00, 85.00, 25),
(10, 3, 3, '2026-10-01', 5, 5, 100.00, 110.00, 30),
(11, 3, 2, '2026-10-04', 5, 8, 100.00, 105.00, 25),
(12, 4, 1, '2026-09-25', 3, 12, 25.00, 30.00, 20),
(13, 5, 3, '2026-09-28', 4, 6, 70.00, 75.00, 25),
(14, 6, 2, '2026-10-05', 4, 10, 50.00, 55.00, 20),
(15, 8, 7, '2026-10-03', 3, 12, 40.00, 45.00, 15);

-- --------------------------------------------------------

--
-- Table structure for table `workout_plans`
--

DROP TABLE IF EXISTS `workout_plans`;
CREATE TABLE IF NOT EXISTS `workout_plans` (
  `workout_plan_id` int NOT NULL AUTO_INCREMENT,
  `member_id` int NOT NULL,
  `trainer_id` int NOT NULL,
  `plan_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `start_date` date NOT NULL,
  PRIMARY KEY (`workout_plan_id`),
  KEY `member_id` (`member_id`),
  KEY `trainer_id` (`trainer_id`)
) ENGINE=MyISAM AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `workout_plans`
--

INSERT INTO `workout_plans` (`workout_plan_id`, `member_id`, `trainer_id`, `plan_name`, `start_date`) VALUES
(1, 1, 1, 'Push Pull Legs', '2026-09-01'),
(2, 2, 2, 'Weight Loss Program', '2026-08-15'),
(3, 3, 3, 'Bodybuilding Program', '2026-07-01'),
(4, 4, 4, 'Full Body Program', '2026-09-20'),
(5, 5, 1, 'Strength Program', '2026-08-01');

-- --------------------------------------------------------

--
-- Table structure for table `workout_sessions`
--

DROP TABLE IF EXISTS `workout_sessions`;
CREATE TABLE IF NOT EXISTS `workout_sessions` (
  `session_id` int NOT NULL AUTO_INCREMENT,
  `member_id` int NOT NULL,
  `workout_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `started_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `finished_at` datetime DEFAULT NULL,
  `duration_seconds` int DEFAULT NULL,
  `status` enum('in_progress','completed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'in_progress',
  PRIMARY KEY (`session_id`),
  KEY `member_id` (`member_id`)
) ENGINE=MyISAM AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `workout_sessions`
--

INSERT INTO `workout_sessions` (`session_id`, `member_id`, `workout_name`, `started_at`, `finished_at`, `duration_seconds`, `status`) VALUES
(2, 9, 'Upper Lower (UL)', '2026-10-24 02:42:56', '2026-10-24 02:43:03', 4, 'completed'),
(5, 9, 'Lower', '2026-10-24 03:01:04', '2026-10-24 03:01:05', 1, 'completed'),
(4, 9, 'High intensity', '2026-10-24 03:00:59', '2026-10-24 03:00:59', 1, 'completed'),
(6, 9, 'Full Body Power', '2026-10-24 03:01:08', '2026-10-24 03:02:37', 5, 'completed'),
(18, 9, 'Chest day!', '2026-10-25 18:47:37', '2026-10-25 18:48:38', 61, 'completed'),
(17, 9, 'Test', '2026-10-25 18:42:52', '2026-10-25 18:43:52', 60, 'completed'),
(16, 9, 'Lower', '2026-10-24 18:05:35', '2026-10-24 18:06:35', 60, 'completed'),
(15, 9, 'Upper Lower (UL)', '2026-10-24 18:03:52', '2026-10-24 18:04:52', 60, 'completed'),
(14, 9, 'legss', '2026-10-24 17:58:42', '2026-10-24 17:58:44', 2, 'completed');
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
