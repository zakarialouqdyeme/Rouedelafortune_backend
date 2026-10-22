-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Oct 22, 2026 at 11:52 PM
-- Server version: 10.4.28-MariaDB
-- PHP Version: 8.2.4

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `rouefortunerafia`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `email` varchar(191) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('super_admin','admin','staff') NOT NULL DEFAULT 'staff',
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`id`, `name`, `email`, `password_hash`, `role`, `active`, `last_login_at`, `created_at`, `updated_at`) VALUES
(1, 'zakariae', 'admin@gmail.com', '$2y$10$iXAcKas.o.16qKA6X7dpdeT0sAQk75h2Insy8/BC8n38Cf/8AI/Z2', 'super_admin', 1, '2026-10-22 22:45:58', '2026-10-16 03:22:02', '2026-10-22 22:45:58');

-- --------------------------------------------------------

--
-- Table structure for table `admin_audit_logs`
--

CREATE TABLE `admin_audit_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `admin_id` bigint(20) UNSIGNED DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `entity_type` varchar(100) NOT NULL,
  `entity_id` bigint(20) UNSIGNED DEFAULT NULL,
  `details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`details`)),
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_audit_logs`
--

INSERT INTO `admin_audit_logs` (`id`, `admin_id`, `action`, `entity_type`, `entity_id`, `details`, `created_at`) VALUES
(1, 1, 'gift_updated', 'gift', 1, NULL, '2026-10-16 03:23:34'),
(2, NULL, 'gift_created', 'gift', 5, NULL, '2026-10-16 03:38:59'),
(3, NULL, 'gift_updated', 'gift', 5, NULL, '2026-10-16 03:38:59'),
(4, NULL, 'gift_created', 'gift', 6, NULL, '2026-10-16 03:39:47'),
(5, NULL, 'gift_updated', 'gift', 6, NULL, '2026-10-16 03:39:47'),
(6, NULL, 'gift_created', 'gift', 7, NULL, '2026-10-16 03:40:19'),
(7, NULL, 'gift_updated', 'gift', 7, NULL, '2026-10-16 03:40:19'),
(8, NULL, 'gift_updated', 'gift', 7, NULL, '2026-10-16 03:40:19'),
(9, NULL, 'gift_updated', 'gift', 7, NULL, '2026-10-16 03:40:19'),
(10, NULL, 'gift_created', 'gift', 8, NULL, '2026-10-16 03:40:48'),
(11, NULL, 'gift_created', 'gift', 9, NULL, '2026-10-16 03:40:48'),
(12, NULL, 'gift_updated', 'gift', 9, NULL, '2026-10-16 03:40:48'),
(13, NULL, 'gift_updated', 'gift', 9, NULL, '2026-10-16 03:40:48'),
(14, NULL, 'gift_updated', 'gift', 9, NULL, '2026-10-16 03:40:48'),
(15, 1, 'gift_updated', 'gift', 1, NULL, '2026-10-16 03:43:30'),
(16, 1, 'settings_updated', 'settings', NULL, NULL, '2026-10-16 03:47:42'),
(17, 1, 'gift_updated', 'gift', 2, NULL, '2026-10-16 03:49:17'),
(18, 1, 'gift_updated', 'gift', 3, NULL, '2026-10-16 03:50:31'),
(19, 1, 'winner_confirm', 'winner', 28, NULL, '2026-10-16 04:54:35'),
(20, 1, 'settings_updated', 'settings', NULL, '{\"old_mode\":\"random_probability\",\"new_mode\":\"fixed_quota_20\",\"prize_system_configured\":false}', '2026-10-21 23:38:05'),
(21, 1, 'stock_updated', 'stock', NULL, '{\"date\":\"2026-10-22\",\"location_id\":9}', '2026-10-22 03:02:31'),
(22, 1, 'gift_probabilities_updated', 'probability_configuration', NULL, '{\"scope\":\"global\",\"inherit\":false,\"version\":2}', '2026-10-22 03:02:54'),
(23, 1, 'gift_probabilities_updated', 'probability_configuration', NULL, '{\"scope\":\"global\",\"inherit\":false,\"version\":3}', '2026-10-22 03:03:24'),
(24, 1, 'gift_probabilities_updated', 'probability_configuration', NULL, '{\"scope\":\"global\",\"inherit\":false,\"version\":4}', '2026-10-22 03:29:24'),
(25, 1, 'settings_updated', 'settings', NULL, '{\"old_mode\":\"fixed_quota\",\"new_mode\":\"fixed_quota\"}', '2026-10-22 03:33:23'),
(26, 1, 'settings_updated', 'settings', NULL, '{\"old_mode\":\"fixed_quota\",\"new_mode\":\"fixed_quota\"}', '2026-10-22 03:40:50'),
(27, 1, 'settings_updated', 'settings', NULL, '{\"old_mode\":\"fixed_quota\",\"new_mode\":\"fixed_quota\"}', '2026-10-22 03:44:25'),
(28, 1, 'location_created', 'location', 11, '{\"mode_override\":null}', '2026-10-22 06:00:56'),
(29, 1, 'location_toggled', 'location', 11, NULL, '2026-10-22 06:01:13'),
(30, 1, 'gift_toggled', 'gift', 4, NULL, '2026-10-22 06:03:16'),
(31, 1, 'location_removed', 'location', 11, '{\"mode\":\"delete\"}', '2026-10-22 06:19:37'),
(32, 1, 'gift_created', 'gift', 10, NULL, '2026-10-22 06:27:41'),
(33, 1, 'gift_toggled', 'gift', 10, NULL, '2026-10-22 06:27:50'),
(34, 1, 'gift_removed', 'gift', 10, '{\"mode\":\"delete\"}', '2026-10-22 06:27:52'),
(35, 1, 'gift_removed', 'gift', 4, '{\"mode\":\"archive\"}', '2026-10-22 20:43:11'),
(36, 1, 'settings_updated', 'settings', NULL, '{\"old_mode\":\"fixed_quota\",\"new_mode\":\"fixed_quota\"}', '2026-10-22 21:00:33');

-- --------------------------------------------------------

--
-- Table structure for table `devices`
--

CREATE TABLE `devices` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `device_uuid` varchar(191) NOT NULL,
  `name` varchar(120) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `last_seen_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `devices`
--

INSERT INTO `devices` (`id`, `device_uuid`, `name`, `active`, `last_seen_at`, `created_at`, `updated_at`) VALUES
(1, '8e288e6e-af61-48ad-95de-23c9757c4ecb', NULL, 1, '2026-10-16 04:55:43', '2026-10-16 04:53:41', '2026-10-16 04:55:43'),
(2, '4f32d154-4c5b-48dc-a3e7-fffb85c7c2a7', NULL, 1, '2026-10-22 06:22:37', '2026-10-22 04:02:13', '2026-10-22 06:22:37'),
(3, '8a93fb1d-ef3f-4cd5-9007-0c6f6168085b', NULL, 1, '2026-10-22 06:55:12', '2026-10-22 06:54:47', '2026-10-22 06:55:12'),
(4, '71b82565-e545-4adc-8ced-42e39c0863eb', NULL, 1, '2026-10-22 21:09:53', '2026-10-22 21:09:53', '2026-10-22 21:09:53'),
(5, '408e859f-01f9-4f7a-beab-9a9422386156', NULL, 1, '2026-10-22 22:45:33', '2026-10-22 22:45:33', '2026-10-22 22:45:33');

-- --------------------------------------------------------

--
-- Table structure for table `fixed_batches`
--

CREATE TABLE `fixed_batches` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `location_id` bigint(20) UNSIGNED NOT NULL,
  `batch_number` bigint(20) UNSIGNED NOT NULL,
  `configuration_version` bigint(20) UNSIGNED DEFAULT NULL,
  `batch_length` int(10) UNSIGNED DEFAULT NULL,
  `configuration_snapshot` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`configuration_snapshot`)),
  `status` enum('active','completed','cancelled') NOT NULL DEFAULT 'active',
  `completed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `fixed_batches`
--

INSERT INTO `fixed_batches` (`id`, `location_id`, `batch_number`, `configuration_version`, `batch_length`, `configuration_snapshot`, `status`, `completed_at`, `created_at`, `updated_at`) VALUES
(1, 9, 1, 4, 20, '{\"scale\":20,\"guaranteed_gift_id\":1,\"quotas\":{\"2\":1,\"3\":2}}', 'active', NULL, '2026-10-22 04:02:13', '2026-10-22 22:45:33'),
(2, 1, 1, 4, 20, '{\"scale\":20,\"guaranteed_gift_id\":1,\"quotas\":{\"2\":1,\"3\":2}}', 'active', NULL, '2026-10-22 06:54:24', '2026-10-22 06:54:24');

-- --------------------------------------------------------

--
-- Table structure for table `fixed_batch_positions`
--

CREATE TABLE `fixed_batch_positions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `batch_id` bigint(20) UNSIGNED NOT NULL,
  `position_number` int(10) UNSIGNED NOT NULL,
  `outcome` enum('base','apron','trivet','bonus') NOT NULL,
  `gift_id` bigint(20) UNSIGNED DEFAULT NULL,
  `spin_id` bigint(20) UNSIGNED DEFAULT NULL,
  `consumed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL
) ;

--
-- Dumping data for table `fixed_batch_positions`
--

INSERT INTO `fixed_batch_positions` (`id`, `batch_id`, `position_number`, `outcome`, `gift_id`, `spin_id`, `consumed_at`, `created_at`) VALUES
(1, 1, 1, 'base', NULL, 31, '2026-10-22 04:02:13', '2026-10-22 04:02:13'),
(2, 1, 2, 'bonus', 3, 32, '2026-10-22 04:02:52', '2026-10-22 04:02:13'),
(3, 1, 3, 'base', NULL, 33, '2026-10-22 04:03:19', '2026-10-22 04:02:13'),
(4, 1, 4, 'base', NULL, 34, '2026-10-22 04:03:52', '2026-10-22 04:02:13'),
(5, 1, 5, 'base', NULL, 35, '2026-10-22 04:04:38', '2026-10-22 04:02:13'),
(6, 1, 6, 'base', NULL, 36, '2026-10-22 04:05:36', '2026-10-22 04:02:13'),
(7, 1, 7, 'base', NULL, 37, '2026-10-22 04:06:00', '2026-10-22 04:02:13'),
(8, 1, 8, 'base', NULL, 38, '2026-10-22 04:20:21', '2026-10-22 04:02:13'),
(9, 1, 9, 'base', NULL, 39, '2026-10-22 04:20:50', '2026-10-22 04:02:13'),
(10, 1, 10, 'bonus', 2, 40, '2026-10-22 04:27:35', '2026-10-22 04:02:13'),
(11, 1, 11, 'base', NULL, 41, '2026-10-22 04:28:59', '2026-10-22 04:02:13'),
(12, 1, 12, 'base', NULL, 42, '2026-10-22 05:59:36', '2026-10-22 04:02:13'),
(13, 1, 13, 'base', NULL, 43, '2026-10-22 06:22:37', '2026-10-22 04:02:13'),
(14, 1, 14, 'bonus', 3, 44, '2026-10-22 06:54:47', '2026-10-22 04:02:13'),
(15, 1, 15, 'base', NULL, 45, '2026-10-22 06:55:12', '2026-10-22 04:02:13'),
(16, 1, 16, 'base', NULL, 46, '2026-10-22 21:09:53', '2026-10-22 04:02:13'),
(17, 1, 17, 'base', NULL, 47, '2026-10-22 22:45:33', '2026-10-22 04:02:13'),
(18, 1, 18, 'base', NULL, NULL, NULL, '2026-10-22 04:02:13'),
(19, 1, 19, 'base', NULL, NULL, NULL, '2026-10-22 04:02:13'),
(20, 1, 20, 'base', NULL, NULL, NULL, '2026-10-22 04:02:13'),
(21, 2, 1, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(22, 2, 2, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(23, 2, 3, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(24, 2, 4, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(25, 2, 5, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(26, 2, 6, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(27, 2, 7, 'bonus', 3, NULL, NULL, '2026-10-22 06:54:24'),
(28, 2, 8, 'bonus', 2, NULL, NULL, '2026-10-22 06:54:24'),
(29, 2, 9, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(30, 2, 10, 'bonus', 3, NULL, NULL, '2026-10-22 06:54:24'),
(31, 2, 11, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(32, 2, 12, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(33, 2, 13, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(34, 2, 14, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(35, 2, 15, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(36, 2, 16, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(37, 2, 17, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(38, 2, 18, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(39, 2, 19, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24'),
(40, 2, 20, 'base', NULL, NULL, NULL, '2026-10-22 06:54:24');

-- --------------------------------------------------------

--
-- Table structure for table `gifts`
--

CREATE TABLE `gifts` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(160) NOT NULL,
  `description` text DEFAULT NULL,
  `image_path` varchar(255) DEFAULT NULL,
  `probability_weight` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `is_no_prize` tinyint(1) NOT NULL DEFAULT 0,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `display_order` int(11) NOT NULL DEFAULT 0,
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ;

--
-- Dumping data for table `gifts`
--

INSERT INTO `gifts` (`id`, `name`, `description`, `image_path`, `probability_weight`, `is_no_prize`, `active`, `display_order`, `deleted_at`, `created_at`, `updated_at`) VALUES
(1, 'Rafia', 'Rafia', 'uploads/gifts/b71b64abd59efa0185a6be138709898d.png', 30, 0, 1, 1, NULL, '2026-10-16 02:21:21', '2026-10-16 03:43:30'),
(2, 'Mug', 'Mug promotionnel', 'uploads/gifts/64b9fbae7f1659dc022456db9f54cd53.png', 20, 0, 1, 2, NULL, '2026-10-16 02:21:21', '2026-10-16 03:49:17'),
(3, 'AirPods', 'Écouteurs sans fil', 'uploads/gifts/b8deee611572e4506e86540c1c999d7d.png', 2, 0, 1, 3, NULL, '2026-10-16 02:21:21', '2026-10-16 03:50:31'),
(4, 'Merci pour votre participation', 'Résultat sans gain', NULL, 60, 1, 0, 4, '2026-10-22 20:43:11', '2026-10-16 02:21:21', '2026-10-22 20:43:11');

-- --------------------------------------------------------

--
-- Table structure for table `gift_daily_stock`
--

CREATE TABLE `gift_daily_stock` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `gift_id` bigint(20) UNSIGNED NOT NULL,
  `location_id` bigint(20) UNSIGNED DEFAULT NULL,
  `stock_date` date NOT NULL,
  `initial_stock` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `remaining_stock` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ;

--
-- Dumping data for table `gift_daily_stock`
--

INSERT INTO `gift_daily_stock` (`id`, `gift_id`, `location_id`, `stock_date`, `initial_stock`, `remaining_stock`, `created_at`, `updated_at`) VALUES
(1, 1, NULL, '2026-10-16', 30, 29, '2026-10-16 02:21:21', '2026-10-16 04:53:41'),
(2, 2, NULL, '2026-10-16', 20, 20, '2026-10-16 02:21:21', '2026-10-16 02:21:21'),
(3, 3, NULL, '2026-10-16', 2, 2, '2026-10-16 02:21:21', '2026-10-16 02:21:21'),
(4, 1, 9, '2026-10-22', 30, 14, '2026-10-22 03:02:31', '2026-10-22 22:45:33'),
(5, 2, 9, '2026-10-22', 50, 49, '2026-10-22 03:02:31', '2026-10-22 04:27:35'),
(6, 3, 9, '2026-10-22', 10, 8, '2026-10-22 03:02:31', '2026-10-22 06:54:47');

-- --------------------------------------------------------

--
-- Table structure for table `gift_probability_rules`
--

CREATE TABLE `gift_probability_rules` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `location_id` bigint(20) UNSIGNED DEFAULT NULL,
  `gift_id` bigint(20) UNSIGNED NOT NULL,
  `campaign_role` enum('guaranteed','bonus','disabled') NOT NULL DEFAULT 'disabled',
  `numerator` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `denominator` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `active` tinyint(1) NOT NULL DEFAULT 0,
  `scope_location_id` bigint(20) UNSIGNED GENERATED ALWAYS AS (coalesce(`location_id`,0)) STORED,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ;

--
-- Dumping data for table `gift_probability_rules`
--

INSERT INTO `gift_probability_rules` (`id`, `location_id`, `gift_id`, `campaign_role`, `numerator`, `denominator`, `active`, `created_at`, `updated_at`) VALUES
(9, NULL, 1, 'guaranteed', 0, 1, 1, '2026-10-22 03:29:24', '2026-10-22 03:29:24'),
(10, NULL, 2, 'bonus', 1, 20, 1, '2026-10-22 03:29:24', '2026-10-22 03:29:24'),
(11, NULL, 3, 'bonus', 1, 10, 1, '2026-10-22 03:29:24', '2026-10-22 03:29:24'),
(12, NULL, 4, 'disabled', 0, 1, 0, '2026-10-22 03:29:24', '2026-10-22 20:43:11');

-- --------------------------------------------------------

--
-- Table structure for table `locations`
--

CREATE TABLE `locations` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(160) NOT NULL,
  `slug` varchar(191) NOT NULL,
  `web_link_code` varchar(64) NOT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `distribution_mode_override` enum('random_probability','fixed_quota') DEFAULT NULL,
  `probability_rules_override` tinyint(1) NOT NULL DEFAULT 0,
  `deleted_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `locations`
--

INSERT INTO `locations` (`id`, `name`, `slug`, `web_link_code`, `active`, `distribution_mode_override`, `probability_rules_override`, `deleted_at`, `created_at`, `updated_at`) VALUES
(1, 'Marjane Aïn Sebaâ', 'marjane-ain-sebaa', 'lljpEmOOMj3Q0WIpuzgEYfqU', 1, NULL, 0, NULL, '2026-10-21 22:27:53', '2026-10-21 22:27:53'),
(2, 'Marjane Hay Hassani', 'marjane-hay-hassani', 'w87bztuokBXepzIHfxIu_8sI', 1, NULL, 0, NULL, '2026-10-21 22:27:53', '2026-10-21 22:27:53'),
(3, 'Marjane Riad', 'marjane-riad', 'PAnKuHtDCtok68RryVzfRkV-', 1, NULL, 0, NULL, '2026-10-21 22:27:53', '2026-10-21 22:27:53'),
(4, 'Marjane Tanger Médina', 'marjane-tanger-medina', 'loKmAZcDW9OCmSvnCbd8AufT', 1, NULL, 0, NULL, '2026-10-21 22:27:53', '2026-10-21 22:27:53'),
(5, 'Marjane Fès Saïss', 'marjane-fes-saiss', 'Ng7wC_td5SODAFZw4yNtBKBf', 1, NULL, 0, NULL, '2026-10-21 22:27:53', '2026-10-21 22:27:53'),
(6, 'Marjane Meknès Route de Rabat', 'marjane-meknes-route-de-rabat', 'daesoxIMjJ8p9dR7ChvGcFBW', 1, NULL, 0, NULL, '2026-10-21 22:27:53', '2026-10-21 22:27:53'),
(7, 'Marjane Oujda', 'marjane-oujda', 'PellALCpFK13MbQLmhLebl0m', 1, NULL, 0, NULL, '2026-10-21 22:27:53', '2026-10-21 22:27:53'),
(8, 'Marjane Marrakech Ménara', 'marjane-marrakech-menara', 'I-pfIw9VP-bHPhSm58yAVUyN', 1, NULL, 0, NULL, '2026-10-21 22:27:53', '2026-10-21 22:27:53'),
(9, 'Marjane Agadir', 'marjane-agadir', '6SWhPoEy0yvRisLKYmF8PBPu', 1, NULL, 0, NULL, '2026-10-21 22:27:53', '2026-10-21 22:27:53'),
(10, 'Marjane Mohammedia', 'marjane-mohammedia', 'sXt3PtxI_gL0uUn8OGuV5Bkg', 1, NULL, 0, NULL, '2026-10-21 22:27:53', '2026-10-21 22:27:53');

-- --------------------------------------------------------

--
-- Table structure for table `participants`
--

CREATE TABLE `participants` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `phone_original` varchar(50) NOT NULL,
  `phone_normalized` varchar(20) NOT NULL,
  `email` varchar(191) DEFAULT NULL,
  `external_reference` varchar(191) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `participants`
--

INSERT INTO `participants` (`id`, `full_name`, `phone_original`, `phone_normalized`, `email`, `external_reference`, `created_at`, `updated_at`) VALUES
(29, 'Zakariae Louqdyeme Louqdyeme', '0691061429', '212691061429', NULL, NULL, '2026-10-16 04:53:41', '2026-10-16 04:53:41'),
(30, 'louqdyeme zakariae', '0691061422', '212691061422', NULL, NULL, '2026-10-16 04:55:43', '2026-10-16 04:55:43'),
(31, 'Zakaria Louqdyeme Louqdyeme', '0636327931', '212636327931', NULL, NULL, '2026-10-22 04:02:13', '2026-10-22 04:02:13'),
(32, 'Zakariae Louqdyeme Louqdyeme', '0659685909', '212659685909', NULL, NULL, '2026-10-22 04:02:52', '2026-10-22 04:02:52'),
(33, 'Zakariae Louqdyeme Louqdyeme', '0694849584', '212694849584', NULL, NULL, '2026-10-22 04:03:19', '2026-10-22 04:03:19'),
(34, 'Zakariae Louqdyeme Louqdyeme', '0698985787', '212698985787', NULL, NULL, '2026-10-22 04:03:52', '2026-10-22 04:03:52'),
(35, 'Zakariae Louqdyeme Louqdyeme', '0683456544', '212683456544', NULL, NULL, '2026-10-22 04:04:38', '2026-10-22 04:04:38'),
(36, 'Zakariae Louqdyeme Louqdyeme', '0756958983', '212756958983', NULL, NULL, '2026-10-22 04:05:36', '2026-10-22 04:05:36'),
(37, 'Zakariae Louqdzezyeme Louqdyeme', '0656453465', '212656453465', NULL, NULL, '2026-10-22 04:06:00', '2026-10-22 04:06:00'),
(38, 'Zakaria Louqdyeme Louqdyeme', '0636327937', '212636327937', NULL, NULL, '2026-10-22 04:20:21', '2026-10-22 04:20:21'),
(39, 'Zakaria Louqdyeme Louqdyeme', '0636327988', '212636327988', NULL, NULL, '2026-10-22 04:20:50', '2026-10-22 04:20:50'),
(40, 'Zakaria Louqdyeme Louqdyeme', '0636327900', '212636327900', NULL, NULL, '2026-10-22 04:27:35', '2026-10-22 04:27:35'),
(41, 'Zakaria Louqdyeme Louqdyeme', '0646327931', '212646327931', NULL, NULL, '2026-10-22 04:28:59', '2026-10-22 04:28:59'),
(42, 'Zakaria Louqdyeme Louqdyeme', '0636327966', '212636327966', NULL, NULL, '2026-10-22 05:59:36', '2026-10-22 05:59:36'),
(43, 'Zakaria Louqdyeme Louqdyeme', '0636327967', '212636327967', NULL, NULL, '2026-10-22 06:22:37', '2026-10-22 06:22:37'),
(44, 'Test Tedt', '0698959325', '212698959325', NULL, NULL, '2026-10-22 06:54:47', '2026-10-22 06:54:47'),
(45, 'Tttt Ttt', '0698959663', '212698959663', NULL, NULL, '2026-10-22 06:55:12', '2026-10-22 06:55:12'),
(46, 'Yy Tt', '0696959863', '212696959863', NULL, NULL, '2026-10-22 21:09:53', '2026-10-22 21:09:53'),
(47, 'Yyy Tt', '0696989695', '212696989695', NULL, NULL, '2026-10-22 22:45:33', '2026-10-22 22:45:33');

-- --------------------------------------------------------

--
-- Table structure for table `participations`
--

CREATE TABLE `participations` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `participant_id` bigint(20) UNSIGNED NOT NULL,
  `phone_normalized` varchar(20) NOT NULL,
  `status` enum('reserved','completed','cancelled') NOT NULL DEFAULT 'reserved',
  `device_id` bigint(20) UNSIGNED DEFAULT NULL,
  `location_id` bigint(20) UNSIGNED DEFAULT NULL,
  `reserved_at` datetime NOT NULL,
  `completed_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `active_phone` varchar(20) GENERATED ALWAYS AS (case when `status` in ('reserved','completed') then `phone_normalized` else NULL end) STORED
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `participations`
--

INSERT INTO `participations` (`id`, `participant_id`, `phone_normalized`, `status`, `device_id`, `location_id`, `reserved_at`, `completed_at`, `cancelled_at`, `created_at`, `updated_at`) VALUES
(29, 29, '212691061429', 'completed', 1, NULL, '2026-10-16 04:53:41', '2026-10-16 04:53:41', NULL, '2026-10-16 04:53:41', '2026-10-16 04:53:41'),
(30, 30, '212691061422', 'completed', 1, NULL, '2026-10-16 04:55:43', '2026-10-16 04:55:43', NULL, '2026-10-16 04:55:43', '2026-10-16 04:55:43'),
(31, 31, '212636327931', 'completed', 2, 9, '2026-10-22 04:02:13', '2026-10-22 04:02:13', NULL, '2026-10-22 04:02:13', '2026-10-22 04:02:13'),
(32, 32, '212659685909', 'completed', 2, 9, '2026-10-22 04:02:52', '2026-10-22 04:02:52', NULL, '2026-10-22 04:02:52', '2026-10-22 04:02:52'),
(33, 33, '212694849584', 'completed', 2, 9, '2026-10-22 04:03:19', '2026-10-22 04:03:19', NULL, '2026-10-22 04:03:19', '2026-10-22 04:03:19'),
(34, 34, '212698985787', 'completed', 2, 9, '2026-10-22 04:03:52', '2026-10-22 04:03:52', NULL, '2026-10-22 04:03:52', '2026-10-22 04:03:52'),
(35, 35, '212683456544', 'completed', 2, 9, '2026-10-22 04:04:38', '2026-10-22 04:04:38', NULL, '2026-10-22 04:04:38', '2026-10-22 04:04:38'),
(36, 36, '212756958983', 'completed', 2, 9, '2026-10-22 04:05:36', '2026-10-22 04:05:36', NULL, '2026-10-22 04:05:36', '2026-10-22 04:05:36'),
(37, 37, '212656453465', 'completed', 2, 9, '2026-10-22 04:06:00', '2026-10-22 04:06:00', NULL, '2026-10-22 04:06:00', '2026-10-22 04:06:00'),
(38, 38, '212636327937', 'completed', 2, 9, '2026-10-22 04:20:21', '2026-10-22 04:20:21', NULL, '2026-10-22 04:20:21', '2026-10-22 04:20:21'),
(39, 39, '212636327988', 'completed', 2, 9, '2026-10-22 04:20:50', '2026-10-22 04:20:50', NULL, '2026-10-22 04:20:50', '2026-10-22 04:20:50'),
(40, 40, '212636327900', 'completed', 2, 9, '2026-10-22 04:27:35', '2026-10-22 04:27:35', NULL, '2026-10-22 04:27:35', '2026-10-22 04:27:35'),
(41, 41, '212646327931', 'completed', 2, 9, '2026-10-22 04:28:59', '2026-10-22 04:28:59', NULL, '2026-10-22 04:28:59', '2026-10-22 04:28:59'),
(42, 42, '212636327966', 'completed', 2, 9, '2026-10-22 05:59:36', '2026-10-22 05:59:36', NULL, '2026-10-22 05:59:36', '2026-10-22 05:59:36'),
(43, 43, '212636327967', 'completed', 2, 9, '2026-10-22 06:22:37', '2026-10-22 06:22:37', NULL, '2026-10-22 06:22:37', '2026-10-22 06:22:37'),
(44, 44, '212698959325', 'completed', 3, 9, '2026-10-22 06:54:47', '2026-10-22 06:54:47', NULL, '2026-10-22 06:54:47', '2026-10-22 06:54:47'),
(45, 45, '212698959663', 'completed', 3, 9, '2026-10-22 06:55:12', '2026-10-22 06:55:12', NULL, '2026-10-22 06:55:12', '2026-10-22 06:55:12'),
(46, 46, '212696959863', 'completed', 4, 9, '2026-10-22 21:09:53', '2026-10-22 21:09:53', NULL, '2026-10-22 21:09:53', '2026-10-22 21:09:53'),
(47, 47, '212696989695', 'completed', 5, 9, '2026-10-22 22:45:33', '2026-10-22 22:45:33', NULL, '2026-10-22 22:45:33', '2026-10-22 22:45:33');

-- --------------------------------------------------------

--
-- Table structure for table `receipts`
--

CREATE TABLE `receipts` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `public_id` char(32) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `private_path` varchar(255) NOT NULL,
  `mime_type` varchar(32) NOT NULL,
  `file_size` int(10) UNSIGNED NOT NULL,
  `phone_normalized` varchar(20) NOT NULL,
  `location_id` bigint(20) UNSIGNED NOT NULL,
  `participation_id` bigint(20) UNSIGNED DEFAULT NULL,
  `device_uuid` varchar(191) DEFAULT NULL,
  `request_ip_hash` char(64) DEFAULT NULL,
  `status` enum('pending','claimed','expired') NOT NULL DEFAULT 'pending',
  `expires_at` datetime NOT NULL,
  `uploaded_at` datetime NOT NULL,
  `claimed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `receipts`
--

INSERT INTO `receipts` (`id`, `public_id`, `token_hash`, `private_path`, `mime_type`, `file_size`, `phone_normalized`, `location_id`, `participation_id`, `device_uuid`, `request_ip_hash`, `status`, `expires_at`, `uploaded_at`, `claimed_at`) VALUES
(1, '5ee4a87586da9d0f88cdc3908521e4b9', 'f9d132a9dbcc380f603bb78c03c7a765136e35557940fa871c05c4814b715420', '2ce16aed5f78eb87dc7fb7809f5a659c91cdc30030a0f90b.jpg', 'image/jpeg', 3848782, '212696959863', 9, 46, '71b82565-e545-4adc-8ced-42e39c0863eb', '7a6d80e050b1031184c91006bbc74e538f1ad12be5dfae36bac65147ce4b588a', 'claimed', '2026-10-22 21:24:48', '2026-10-22 21:09:48', '2026-10-22 21:09:53'),
(2, '8a82792e12ac460b63865ef1ac51a3a0', 'd94c6ee0628a88b84a8a09abd11cd30639f6387dda62104682a3973d3b0aa5e5', 'aad8d93ab75752ffd0158289db70e8b41b7a0798a7dacff9.png', 'image/png', 1129, '212699999998', 1, NULL, '00000000-0000-4000-8000-000000000001', 'bd211e6143a1b6aecbd3b77aa59fc1bc8ee861908178b9be38c3efe59225a28c', 'expired', '2026-10-22 21:57:31', '2026-10-22 21:42:31', NULL),
(3, 'f9cc4b858f9158f845482a3c01072144', '6f322bfd4d0356b4f20eccd3e72012ee4f6f529402c3286197c75896928f48fa', '3a7bc9c76ff9e46637c1a34fc7f1ef26e04655c088ecf299.jpg', 'image/jpeg', 582583, '212696989695', 9, 47, '408e859f-01f9-4f7a-beab-9a9422386156', 'bd211e6143a1b6aecbd3b77aa59fc1bc8ee861908178b9be38c3efe59225a28c', 'claimed', '2026-10-22 23:00:28', '2026-10-22 22:45:28', '2026-10-22 22:45:33');

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `setting_key` varchar(120) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `updated_at`) VALUES
(1, 'campaign_name', 'Roue de la Fortune', '2026-10-22 21:00:33'),
(2, 'campaign_description', 'Tentez votre chance et gagnez un cadeau.', '2026-10-22 21:00:33'),
(3, 'campaign_active', '1', '2026-10-22 21:00:33'),
(4, 'timezone', 'Africa/Casablanca', '2026-10-22 21:00:33'),
(5, 'max_spins_per_phone', '1', '2026-10-22 21:00:33'),
(6, 'allow_admin_reset', '1', '2026-10-22 21:00:33'),
(7, 'device_validation_enabled', '0', '2026-10-22 21:00:33'),
(8, 'logo_path', 'uploads/branding/c5228eb5313e609d2282fc5a3d514871.png', '2026-10-22 21:00:33'),
(9, 'primary_color', '#4a4a4a', '2026-10-22 21:00:33'),
(19, 'web_frontend_base_url', 'http://192.168.11.234:8081/', '2026-10-22 21:00:33'),
(20, 'campaign_prize_mode', 'fixed_quota', '2026-10-22 21:00:33'),
(21, 'guaranteed_base_gift_id', '0', '2026-10-21 23:38:05'),
(22, 'apron_bonus_gift_id', '0', '2026-10-21 23:38:05'),
(23, 'trivet_bonus_gift_id', '0', '2026-10-21 23:38:05'),
(24, 'prize_system_configured', '1', '2026-10-22 03:29:24'),
(40, 'gift_probability_config_version', '4', '2026-10-22 03:29:24'),
(41, 'fixed_max_batch_size', '10000', '2026-10-22 21:00:33'),
(86, 'campaign_reset_lock', '0', '2026-10-22 05:19:27');

-- --------------------------------------------------------

--
-- Table structure for table `spins`
--

CREATE TABLE `spins` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `participant_id` bigint(20) UNSIGNED NOT NULL,
  `participation_id` bigint(20) UNSIGNED NOT NULL,
  `device_id` bigint(20) UNSIGNED DEFAULT NULL,
  `location_id` bigint(20) UNSIGNED DEFAULT NULL,
  `gift_id` bigint(20) UNSIGNED DEFAULT NULL,
  `result` enum('winner','no_prize','rejected') NOT NULL,
  `distribution_mode` varchar(32) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `spins`
--

INSERT INTO `spins` (`id`, `participant_id`, `participation_id`, `device_id`, `location_id`, `gift_id`, `result`, `distribution_mode`, `ip_address`, `user_agent`, `created_at`) VALUES
(29, 29, 29, 1, NULL, 1, 'winner', NULL, '192.168.11.103', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1', '2026-10-16 04:53:41'),
(30, 30, 30, 1, NULL, 4, 'no_prize', NULL, '192.168.11.103', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1', '2026-10-16 04:55:43'),
(31, 31, 31, 2, 9, 1, 'winner', 'fixed_quota', '::1', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1', '2026-10-22 04:02:13'),
(32, 32, 32, 2, 9, 3, 'winner', 'fixed_quota', '::1', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1', '2026-10-22 04:02:52'),
(33, 33, 33, 2, 9, 1, 'winner', 'fixed_quota', '::1', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1', '2026-10-22 04:03:19'),
(34, 34, 34, 2, 9, 1, 'winner', 'fixed_quota', '::1', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1', '2026-10-22 04:03:52'),
(35, 35, 35, 2, 9, 1, 'winner', 'fixed_quota', '::1', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1', '2026-10-22 04:04:38'),
(36, 36, 36, 2, 9, 1, 'winner', 'fixed_quota', '::1', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1', '2026-10-22 04:05:36'),
(37, 37, 37, 2, 9, 1, 'winner', 'fixed_quota', '::1', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1', '2026-10-22 04:06:00'),
(38, 38, 38, 2, 9, 1, 'winner', 'fixed_quota', '::1', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1', '2026-10-22 04:20:21'),
(39, 39, 39, 2, 9, 1, 'winner', 'fixed_quota', '::1', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1', '2026-10-22 04:20:50'),
(40, 40, 40, 2, 9, 2, 'winner', 'fixed_quota', '::1', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-22 04:27:35'),
(41, 41, 41, 2, 9, 1, 'winner', 'fixed_quota', '::1', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-22 04:28:59'),
(42, 42, 42, 2, 9, 1, 'winner', 'fixed_quota', '::1', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-22 05:59:36'),
(43, 43, 43, 2, 9, 1, 'winner', 'fixed_quota', '::1', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', '2026-10-22 06:22:37'),
(44, 44, 44, 3, 9, 3, 'winner', 'fixed_quota', '192.168.11.115', 'okhttp/4.9.2', '2026-10-22 06:54:47'),
(45, 45, 45, 3, 9, 1, 'winner', 'fixed_quota', '192.168.11.115', 'okhttp/4.9.2', '2026-10-22 06:55:12'),
(46, 46, 46, 4, 9, 1, 'winner', 'fixed_quota', '192.168.11.236', 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_6_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/155.0.8059.37 Mobile/15E148 Safari/604.1', '2026-10-22 21:09:53'),
(47, 47, 47, 5, 9, 1, 'winner', 'fixed_quota', '192.168.11.248', 'okhttp/4.9.2', '2026-10-22 22:45:33');

-- --------------------------------------------------------

--
-- Table structure for table `spin_awards`
--

CREATE TABLE `spin_awards` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `spin_id` bigint(20) UNSIGNED NOT NULL,
  `gift_id` bigint(20) UNSIGNED NOT NULL,
  `quantity` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `collection_status` enum('pending','collected','cancelled') NOT NULL DEFAULT 'pending',
  `collected_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ;

--
-- Dumping data for table `spin_awards`
--

INSERT INTO `spin_awards` (`id`, `spin_id`, `gift_id`, `quantity`, `collection_status`, `collected_at`, `created_at`, `updated_at`) VALUES
(1, 29, 1, 1, 'pending', NULL, '2026-10-16 04:53:41', '2026-10-16 04:54:35'),
(2, 31, 1, 1, 'pending', NULL, '2026-10-22 04:02:13', '2026-10-22 04:02:13'),
(3, 32, 1, 1, 'pending', NULL, '2026-10-22 04:02:52', '2026-10-22 04:02:52'),
(4, 32, 3, 1, 'pending', NULL, '2026-10-22 04:02:52', '2026-10-22 04:02:52'),
(5, 33, 1, 1, 'pending', NULL, '2026-10-22 04:03:19', '2026-10-22 04:03:19'),
(6, 34, 1, 1, 'pending', NULL, '2026-10-22 04:03:52', '2026-10-22 04:03:52'),
(7, 35, 1, 1, 'pending', NULL, '2026-10-22 04:04:38', '2026-10-22 04:04:38'),
(8, 36, 1, 1, 'pending', NULL, '2026-10-22 04:05:36', '2026-10-22 04:05:36'),
(9, 37, 1, 1, 'pending', NULL, '2026-10-22 04:06:00', '2026-10-22 04:06:00'),
(10, 38, 1, 1, 'pending', NULL, '2026-10-22 04:20:21', '2026-10-22 04:20:21'),
(11, 39, 1, 1, 'pending', NULL, '2026-10-22 04:20:50', '2026-10-22 04:20:50'),
(12, 40, 1, 1, 'pending', NULL, '2026-10-22 04:27:35', '2026-10-22 04:27:35'),
(13, 40, 2, 1, 'pending', NULL, '2026-10-22 04:27:35', '2026-10-22 04:27:35'),
(14, 41, 1, 1, 'pending', NULL, '2026-10-22 04:28:59', '2026-10-22 04:28:59'),
(15, 42, 1, 1, 'pending', NULL, '2026-10-22 05:59:36', '2026-10-22 05:59:36'),
(16, 43, 1, 1, 'pending', NULL, '2026-10-22 06:22:37', '2026-10-22 06:22:37'),
(17, 44, 3, 1, 'pending', NULL, '2026-10-22 06:54:47', '2026-10-22 06:54:47'),
(18, 45, 1, 1, 'pending', NULL, '2026-10-22 06:55:12', '2026-10-22 06:55:12'),
(19, 46, 1, 1, 'pending', NULL, '2026-10-22 21:09:53', '2026-10-22 21:09:53'),
(20, 47, 1, 1, 'pending', NULL, '2026-10-22 22:45:33', '2026-10-22 22:45:33');

-- --------------------------------------------------------

--
-- Table structure for table `winners`
--

CREATE TABLE `winners` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `spin_id` bigint(20) UNSIGNED NOT NULL,
  `participant_id` bigint(20) UNSIGNED NOT NULL,
  `gift_id` bigint(20) UNSIGNED NOT NULL,
  `location_id` bigint(20) UNSIGNED DEFAULT NULL,
  `reference_code` varchar(40) NOT NULL,
  `status` enum('won','confirmed','collected','cancelled') NOT NULL DEFAULT 'won',
  `won_at` datetime NOT NULL,
  `confirmed_at` datetime DEFAULT NULL,
  `collected_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `winners`
--

INSERT INTO `winners` (`id`, `spin_id`, `participant_id`, `gift_id`, `location_id`, `reference_code`, `status`, `won_at`, `confirmed_at`, `collected_at`, `cancelled_at`, `created_at`, `updated_at`) VALUES
(28, 29, 29, 1, NULL, 'WIN-20261016-94CBAA', 'confirmed', '2026-10-16 04:53:41', '2026-10-16 04:54:35', NULL, NULL, '2026-10-16 04:53:41', '2026-10-16 04:54:35'),
(29, 31, 31, 1, 9, 'WIN-20261022-AA32E6', 'won', '2026-10-22 04:02:13', NULL, NULL, NULL, '2026-10-22 04:02:13', '2026-10-22 04:02:13'),
(30, 32, 32, 3, 9, 'WIN-20261022-241CCD', 'won', '2026-10-22 04:02:52', NULL, NULL, NULL, '2026-10-22 04:02:52', '2026-10-22 04:02:52'),
(31, 33, 33, 1, 9, 'WIN-20261022-655C18', 'won', '2026-10-22 04:03:19', NULL, NULL, NULL, '2026-10-22 04:03:19', '2026-10-22 04:03:19'),
(32, 34, 34, 1, 9, 'WIN-20261022-8DCDF0', 'won', '2026-10-22 04:03:52', NULL, NULL, NULL, '2026-10-22 04:03:52', '2026-10-22 04:03:52'),
(33, 35, 35, 1, 9, 'WIN-20261022-46CFDE', 'won', '2026-10-22 04:04:38', NULL, NULL, NULL, '2026-10-22 04:04:38', '2026-10-22 04:04:38'),
(34, 36, 36, 1, 9, 'WIN-20261022-5D5832', 'won', '2026-10-22 04:05:36', NULL, NULL, NULL, '2026-10-22 04:05:36', '2026-10-22 04:05:36'),
(35, 37, 37, 1, 9, 'WIN-20261022-D016DE', 'won', '2026-10-22 04:06:00', NULL, NULL, NULL, '2026-10-22 04:06:00', '2026-10-22 04:06:00'),
(36, 38, 38, 1, 9, 'WIN-20261022-90FDC8', 'won', '2026-10-22 04:20:21', NULL, NULL, NULL, '2026-10-22 04:20:21', '2026-10-22 04:20:21'),
(37, 39, 39, 1, 9, 'WIN-20261022-24FB7C', 'won', '2026-10-22 04:20:50', NULL, NULL, NULL, '2026-10-22 04:20:50', '2026-10-22 04:20:50'),
(38, 40, 40, 2, 9, 'WIN-20261022-772D8E', 'won', '2026-10-22 04:27:35', NULL, NULL, NULL, '2026-10-22 04:27:35', '2026-10-22 04:27:35'),
(39, 41, 41, 1, 9, 'WIN-20261022-1A432A', 'won', '2026-10-22 04:28:59', NULL, NULL, NULL, '2026-10-22 04:28:59', '2026-10-22 04:28:59'),
(40, 42, 42, 1, 9, 'WIN-20261022-32B999', 'won', '2026-10-22 05:59:36', NULL, NULL, NULL, '2026-10-22 05:59:36', '2026-10-22 05:59:36'),
(41, 43, 43, 1, 9, 'WIN-20261022-B74448', 'won', '2026-10-22 06:22:37', NULL, NULL, NULL, '2026-10-22 06:22:37', '2026-10-22 06:22:37'),
(42, 44, 44, 3, 9, 'WIN-20261022-72C619', 'won', '2026-10-22 06:54:47', NULL, NULL, NULL, '2026-10-22 06:54:47', '2026-10-22 06:54:47'),
(43, 45, 45, 1, 9, 'WIN-20261022-6ECD26', 'won', '2026-10-22 06:55:12', NULL, NULL, NULL, '2026-10-22 06:55:12', '2026-10-22 06:55:12'),
(44, 46, 46, 1, 9, 'WIN-20261022-83F54A', 'won', '2026-10-22 21:09:53', NULL, NULL, NULL, '2026-10-22 21:09:53', '2026-10-22 21:09:53'),
(45, 47, 47, 1, 9, 'WIN-20261022-9C5DAD', 'won', '2026-10-22 22:45:33', NULL, NULL, NULL, '2026-10-22 22:45:33', '2026-10-22 22:45:33');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_admins_email` (`email`),
  ADD KEY `idx_admins_active` (`active`);

--
-- Indexes for table `admin_audit_logs`
--
ALTER TABLE `admin_audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_audit_admin_date` (`admin_id`,`created_at`),
  ADD KEY `idx_audit_entity` (`entity_type`,`entity_id`);

--
-- Indexes for table `devices`
--
ALTER TABLE `devices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_devices_uuid` (`device_uuid`),
  ADD KEY `idx_devices_active` (`active`);

--
-- Indexes for table `fixed_batches`
--
ALTER TABLE `fixed_batches`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_location_batch_number` (`location_id`,`batch_number`),
  ADD KEY `idx_fixed_batch_active` (`location_id`,`status`);

--
-- Indexes for table `fixed_batch_positions`
--
ALTER TABLE `fixed_batch_positions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_batch_position` (`batch_id`,`position_number`),
  ADD UNIQUE KEY `uq_fixed_position_spin` (`spin_id`),
  ADD KEY `idx_fixed_position_gift` (`gift_id`);

--
-- Indexes for table `gifts`
--
ALTER TABLE `gifts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_gifts_wheel` (`active`,`deleted_at`,`display_order`);

--
-- Indexes for table `gift_daily_stock`
--
ALTER TABLE `gift_daily_stock`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_location_gift_stock_date` (`location_id`,`gift_id`,`stock_date`),
  ADD KEY `idx_stock_date` (`stock_date`),
  ADD KEY `idx_stock_gift` (`gift_id`),
  ADD KEY `idx_stock_location_date` (`location_id`,`stock_date`);

--
-- Indexes for table `gift_probability_rules`
--
ALTER TABLE `gift_probability_rules`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_probability_scope_gift` (`scope_location_id`,`gift_id`),
  ADD KEY `idx_probability_location` (`location_id`),
  ADD KEY `idx_probability_gift` (`gift_id`);

--
-- Indexes for table `locations`
--
ALTER TABLE `locations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_locations_slug` (`slug`),
  ADD UNIQUE KEY `uq_locations_web_link_code` (`web_link_code`),
  ADD KEY `idx_locations_active_name` (`active`,`deleted_at`,`name`);

--
-- Indexes for table `participants`
--
ALTER TABLE `participants`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_participants_phone` (`phone_normalized`),
  ADD KEY `idx_participants_name` (`full_name`);

--
-- Indexes for table `participations`
--
ALTER TABLE `participations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_participations_active_phone` (`active_phone`),
  ADD KEY `idx_participations_phone` (`phone_normalized`),
  ADD KEY `idx_participations_status_date` (`status`,`created_at`),
  ADD KEY `fk_participation_participant` (`participant_id`),
  ADD KEY `fk_participation_device` (`device_id`),
  ADD KEY `idx_participation_location_date` (`location_id`,`created_at`);

--
-- Indexes for table `receipts`
--
ALTER TABLE `receipts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_receipts_public_id` (`public_id`),
  ADD UNIQUE KEY `uq_receipts_token_hash` (`token_hash`),
  ADD UNIQUE KEY `uq_receipts_participation` (`participation_id`),
  ADD KEY `idx_receipts_phone_status` (`phone_normalized`,`status`,`expires_at`),
  ADD KEY `idx_receipts_location_status` (`location_id`,`status`,`expires_at`),
  ADD KEY `idx_receipts_ip_uploaded` (`request_ip_hash`,`uploaded_at`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_settings_key` (`setting_key`);

--
-- Indexes for table `spins`
--
ALTER TABLE `spins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_spins_participation` (`participation_id`),
  ADD KEY `idx_spins_date_result` (`created_at`,`result`),
  ADD KEY `idx_spins_gift` (`gift_id`),
  ADD KEY `fk_spin_participant` (`participant_id`),
  ADD KEY `fk_spin_device` (`device_id`),
  ADD KEY `idx_spin_location_date` (`location_id`,`created_at`);

--
-- Indexes for table `spin_awards`
--
ALTER TABLE `spin_awards`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_spin_award_gift` (`spin_id`,`gift_id`),
  ADD KEY `idx_awards_gift_status` (`gift_id`,`collection_status`);

--
-- Indexes for table `winners`
--
ALTER TABLE `winners`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_winners_spin` (`spin_id`),
  ADD UNIQUE KEY `uq_winners_reference` (`reference_code`),
  ADD KEY `idx_winners_status_date` (`status`,`won_at`),
  ADD KEY `idx_winners_gift` (`gift_id`),
  ADD KEY `fk_winner_participant` (`participant_id`),
  ADD KEY `idx_winner_location_date` (`location_id`,`won_at`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `admin_audit_logs`
--
ALTER TABLE `admin_audit_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=37;

--
-- AUTO_INCREMENT for table `devices`
--
ALTER TABLE `devices`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `fixed_batches`
--
ALTER TABLE `fixed_batches`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `fixed_batch_positions`
--
ALTER TABLE `fixed_batch_positions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `gifts`
--
ALTER TABLE `gifts`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `gift_daily_stock`
--
ALTER TABLE `gift_daily_stock`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `gift_probability_rules`
--
ALTER TABLE `gift_probability_rules`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `locations`
--
ALTER TABLE `locations`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `participants`
--
ALTER TABLE `participants`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=48;

--
-- AUTO_INCREMENT for table `participations`
--
ALTER TABLE `participations`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=48;

--
-- AUTO_INCREMENT for table `receipts`
--
ALTER TABLE `receipts`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=99;

--
-- AUTO_INCREMENT for table `spins`
--
ALTER TABLE `spins`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=48;

--
-- AUTO_INCREMENT for table `spin_awards`
--
ALTER TABLE `spin_awards`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `winners`
--
ALTER TABLE `winners`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=46;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `admin_audit_logs`
--
ALTER TABLE `admin_audit_logs`
  ADD CONSTRAINT `fk_audit_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `fixed_batches`
--
ALTER TABLE `fixed_batches`
  ADD CONSTRAINT `fk_fixed_batch_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`);

--
-- Constraints for table `fixed_batch_positions`
--
ALTER TABLE `fixed_batch_positions`
  ADD CONSTRAINT `fk_fixed_position_batch` FOREIGN KEY (`batch_id`) REFERENCES `fixed_batches` (`id`),
  ADD CONSTRAINT `fk_fixed_position_gift` FOREIGN KEY (`gift_id`) REFERENCES `gifts` (`id`),
  ADD CONSTRAINT `fk_fixed_position_spin` FOREIGN KEY (`spin_id`) REFERENCES `spins` (`id`);

--
-- Constraints for table `gift_daily_stock`
--
ALTER TABLE `gift_daily_stock`
  ADD CONSTRAINT `fk_stock_gift` FOREIGN KEY (`gift_id`) REFERENCES `gifts` (`id`),
  ADD CONSTRAINT `fk_stock_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`);

--
-- Constraints for table `gift_probability_rules`
--
ALTER TABLE `gift_probability_rules`
  ADD CONSTRAINT `fk_probability_gift` FOREIGN KEY (`gift_id`) REFERENCES `gifts` (`id`),
  ADD CONSTRAINT `fk_probability_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`);

--
-- Constraints for table `participations`
--
ALTER TABLE `participations`
  ADD CONSTRAINT `fk_participation_device` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_participation_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`),
  ADD CONSTRAINT `fk_participation_participant` FOREIGN KEY (`participant_id`) REFERENCES `participants` (`id`);

--
-- Constraints for table `receipts`
--
ALTER TABLE `receipts`
  ADD CONSTRAINT `fk_receipt_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`),
  ADD CONSTRAINT `fk_receipt_participation` FOREIGN KEY (`participation_id`) REFERENCES `participations` (`id`);

--
-- Constraints for table `spins`
--
ALTER TABLE `spins`
  ADD CONSTRAINT `fk_spin_device` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_spin_gift` FOREIGN KEY (`gift_id`) REFERENCES `gifts` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_spin_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`),
  ADD CONSTRAINT `fk_spin_participant` FOREIGN KEY (`participant_id`) REFERENCES `participants` (`id`),
  ADD CONSTRAINT `fk_spin_participation` FOREIGN KEY (`participation_id`) REFERENCES `participations` (`id`);

--
-- Constraints for table `spin_awards`
--
ALTER TABLE `spin_awards`
  ADD CONSTRAINT `fk_award_gift` FOREIGN KEY (`gift_id`) REFERENCES `gifts` (`id`),
  ADD CONSTRAINT `fk_award_spin` FOREIGN KEY (`spin_id`) REFERENCES `spins` (`id`);

--
-- Constraints for table `winners`
--
ALTER TABLE `winners`
  ADD CONSTRAINT `fk_winner_gift` FOREIGN KEY (`gift_id`) REFERENCES `gifts` (`id`),
  ADD CONSTRAINT `fk_winner_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`),
  ADD CONSTRAINT `fk_winner_participant` FOREIGN KEY (`participant_id`) REFERENCES `participants` (`id`),
  ADD CONSTRAINT `fk_winner_spin` FOREIGN KEY (`spin_id`) REFERENCES `spins` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
