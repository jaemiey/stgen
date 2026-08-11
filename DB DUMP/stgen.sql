-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost:8889
-- Generation Time: Jul 30, 2026 at 01:13 AM
-- Server version: 8.0.40
-- PHP Version: 8.3.14

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `stgen`
--

-- --------------------------------------------------------

--
-- Table structure for table `csv_uploads`
--

CREATE TABLE `csv_uploads` (
  `id` bigint UNSIGNED NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `stored_path` varchar(255) NOT NULL,
  `row_count` int NOT NULL DEFAULT '0',
  `header_json` json NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `csv_uploads`
--

INSERT INTO `csv_uploads` (`id`, `original_name`, `stored_path`, `row_count`, `header_json`, `created_at`) VALUES
(1, 'sample-letter.csv', 'csv/20260709150123-62c62114.csv', 3, '[\"first_name\", \"last_name\", \"address_line1\", \"address_line2\", \"city\", \"postal_code\", \"country\", \"reference_no\", \"issue_date\", \"body_paragraph\", \"email\"]', '2026-07-09 23:01:23');

-- --------------------------------------------------------

--
-- Table structure for table `email_deliveries`
--

CREATE TABLE `email_deliveries` (
  `id` bigint UNSIGNED NOT NULL,
  `job_id` bigint UNSIGNED NOT NULL,
  `output_id` bigint UNSIGNED DEFAULT NULL,
  `row_index` int NOT NULL,
  `recipient_email` varchar(190) NOT NULL,
  `channel` varchar(20) NOT NULL DEFAULT 'email',
  `subject_line` varchar(255) NOT NULL,
  `status` enum('queued','sent','failed') NOT NULL DEFAULT 'queued',
  `error_message` text,
  `sent_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `generation_jobs`
--

CREATE TABLE `generation_jobs` (
  `id` bigint UNSIGNED NOT NULL,
  `template_id` bigint UNSIGNED NOT NULL,
  `csv_upload_id` bigint UNSIGNED DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `mapping_json` json NOT NULL,
  `email_column` varchar(120) DEFAULT NULL,
  `status` enum('draft','ready','generating','generated','sending','completed','failed') NOT NULL DEFAULT 'draft',
  `total_rows` int NOT NULL DEFAULT '0',
  `generated_rows` int NOT NULL DEFAULT '0',
  `emailed_rows` int NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `delivery_mode` varchar(20) NOT NULL DEFAULT 'email',
  `whatsapp_column` varchar(120) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `generation_jobs`
--

INSERT INTO `generation_jobs` (`id`, `template_id`, `csv_upload_id`, `name`, `mapping_json`, `email_column`, `status`, `total_rows`, `generated_rows`, `emailed_rows`, `created_at`, `updated_at`, `delivery_mode`, `whatsapp_column`) VALUES
(1, 1, NULL, 'No CSV Job', '[]', NULL, 'generated', 0, 1, 0, '2026-07-09 22:39:49', '2026-07-09 22:39:49', 'email', NULL),
(2, 1, NULL, 'TEst Batch', '[]', NULL, 'generated', 0, 1, 0, '2026-07-09 22:40:53', '2026-07-09 22:40:55', 'email', NULL),
(3, 1, NULL, 'TEst Batch', '[]', NULL, 'ready', 0, 0, 0, '2026-07-09 23:01:08', '2026-07-09 23:01:08', 'email', NULL),
(4, 1, 1, 'TEst Batch', '[]', 'email', 'ready', 3, 0, 0, '2026-07-09 23:01:32', '2026-07-09 23:01:32', 'email', NULL),
(5, 1, NULL, 'TEst Batch', '[]', NULL, 'generated', 0, 1, 0, '2026-07-09 23:29:12', '2026-07-09 23:29:14', 'email', NULL),
(6, 1, NULL, 'TEst Batch', '[]', NULL, 'generated', 0, 1, 0, '2026-07-09 23:44:51', '2026-07-09 23:44:52', 'email', NULL),
(7, 1, NULL, 'TEst Batch', '[]', NULL, 'generated', 0, 1, 0, '2026-07-09 23:45:26', '2026-07-09 23:45:30', 'email', NULL),
(8, 1, NULL, 'Test PDF Fix', '[]', NULL, 'ready', 0, 0, 0, '2026-07-09 23:53:03', '2026-07-09 23:53:03', 'email', NULL),
(9, 1, NULL, 'Test PDF Fix 2', '[]', NULL, 'generated', 0, 1, 0, '2026-07-09 23:53:03', '2026-07-09 23:53:03', 'email', NULL),
(10, 1, NULL, 'TEst Batch', '[]', NULL, 'generated', 0, 1, 0, '2026-07-09 23:54:40', '2026-07-09 23:54:52', 'email', NULL),
(11, 1, NULL, 'TEst Batch', '[]', NULL, 'generated', 0, 1, 0, '2026-07-09 23:54:56', '2026-07-09 23:54:56', 'email', NULL),
(12, 1, NULL, 'TEst Batch', '[]', NULL, 'generated', 0, 1, 0, '2026-07-09 23:55:42', '2026-07-09 23:55:45', 'email', NULL),
(13, 1, NULL, 'Test Y Fix', '[]', NULL, 'generated', 0, 1, 0, '2026-07-09 23:57:57', '2026-07-09 23:57:57', 'email', NULL),
(14, 1, NULL, 'TEst Batch', '[]', NULL, 'generated', 0, 1, 0, '2026-07-10 00:01:28', '2026-07-10 00:01:29', 'email', NULL),
(15, 1, NULL, 'Test Fixed', '[]', NULL, 'generated', 0, 1, 0, '2026-07-10 00:13:59', '2026-07-10 00:13:59', 'email', NULL),
(16, 1, NULL, 'Test Y Flip', '[]', NULL, 'generated', 0, 1, 0, '2026-07-10 00:16:18', '2026-07-10 00:16:18', 'email', NULL),
(17, 1, NULL, 'Test Final', '[]', NULL, 'generated', 0, 1, 0, '2026-07-10 00:17:37', '2026-07-10 00:17:37', 'email', NULL),
(18, 1, NULL, 'TEst Batch', '[]', NULL, 'generated', 0, 1, 0, '2026-07-10 00:18:41', '2026-07-10 00:18:42', 'email', NULL),
(19, 2, NULL, 'Tets2 Batch', '[]', NULL, 'ready', 0, 0, 0, '2026-07-28 10:37:17', '2026-07-28 10:37:17', 'email', NULL),
(20, 2, NULL, 'Tets2 Batch', '[]', NULL, 'ready', 0, 0, 0, '2026-07-28 11:27:38', '2026-07-28 11:27:38', 'email', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `generation_outputs`
--

CREATE TABLE `generation_outputs` (
  `id` bigint UNSIGNED NOT NULL,
  `job_id` bigint UNSIGNED NOT NULL,
  `row_index` int NOT NULL,
  `row_identifier` varchar(190) DEFAULT NULL,
  `output_path` varchar(255) NOT NULL,
  `output_filename` varchar(255) NOT NULL,
  `status` enum('pending','generated','failed') NOT NULL DEFAULT 'pending',
  `error_message` text,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `generation_outputs`
--

INSERT INTO `generation_outputs` (`id`, `job_id`, `row_index`, `row_identifier`, `output_path`, `output_filename`, `status`, `error_message`, `created_at`) VALUES
(1, 1, 0, 'Template Preview 1', 'generated/1/document-0001.svg', 'document-0001.svg', 'generated', NULL, '2026-07-09 22:39:49'),
(2, 2, 0, 'Template Preview 1', 'generated/2/document-0001.svg', 'document-0001.svg', 'generated', NULL, '2026-07-09 22:40:55'),
(3, 5, 0, 'Template Preview 1', 'generated/5/document-0001.pdf', 'document-0001.pdf', 'generated', NULL, '2026-07-09 23:29:14'),
(4, 6, 0, 'Template Preview 1', 'generated/6/document-0001.pdf', 'document-0001.pdf', 'generated', NULL, '2026-07-09 23:44:52'),
(5, 7, 0, 'Template Preview 1', 'generated/7/document-0001.pdf', 'document-0001.pdf', 'generated', NULL, '2026-07-09 23:45:30'),
(6, 9, 0, 'Template Preview 1', 'generated/9/document-0001.pdf', 'document-0001.pdf', 'generated', NULL, '2026-07-09 23:53:03'),
(9, 10, 0, 'Template Preview 1', 'generated/10/document-0001.pdf', 'document-0001.pdf', 'generated', NULL, '2026-07-09 23:54:52'),
(10, 11, 0, 'Template Preview 1', 'generated/11/document-0001.pdf', 'document-0001.pdf', 'generated', NULL, '2026-07-09 23:54:56'),
(11, 12, 0, 'Template Preview 1', 'generated/12/document-0001.pdf', 'document-0001.pdf', 'generated', NULL, '2026-07-09 23:55:45'),
(12, 13, 0, 'Template Preview 1', 'generated/13/document-0001.pdf', 'document-0001.pdf', 'generated', NULL, '2026-07-09 23:57:57'),
(13, 14, 0, 'Template Preview 1', 'generated/14/document-0001.pdf', 'document-0001.pdf', 'generated', NULL, '2026-07-10 00:01:29'),
(14, 15, 0, 'Template Preview 1', 'generated/15/document-0001.pdf', 'document-0001.pdf', 'generated', NULL, '2026-07-10 00:13:59'),
(15, 16, 0, 'Template Preview 1', 'generated/16/document-0001.pdf', 'document-0001.pdf', 'generated', NULL, '2026-07-10 00:16:18'),
(16, 17, 0, 'Template Preview 1', 'generated/17/document-0001.pdf', 'document-0001.pdf', 'generated', NULL, '2026-07-10 00:17:37'),
(17, 18, 0, 'Template Preview 1', 'generated/18/document-0001.pdf', 'document-0001.pdf', 'generated', NULL, '2026-07-10 00:18:42');

-- --------------------------------------------------------

--
-- Table structure for table `templates`
--

CREATE TABLE `templates` (
  `id` bigint UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `background_path` varchar(255) NOT NULL,
  `canvas_width` int NOT NULL,
  `canvas_height` int NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `email_subject` varchar(255) NOT NULL DEFAULT '',
  `email_body_html` longtext,
  `whatsapp_body_text` longtext
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `templates`
--

INSERT INTO `templates` (`id`, `name`, `background_path`, `canvas_width`, `canvas_height`, `is_active`, `created_at`, `updated_at`, `email_subject`, `email_body_html`, `whatsapp_body_text`) VALUES
(1, 'My Letter', 'uploads/backgrounds/20260709142533-f46d39d2.jpg', 1200, 675, 1, '2026-07-09 22:26:30', '2026-07-28 10:08:14', '', NULL, NULL),
(2, 'Tets2', 'uploads/backgrounds/20260728020152-411cbb72.png', 2480, 3508, 1, '2026-07-28 10:03:25', '2026-07-28 10:03:25', '', NULL, NULL),
(4, 'Untitled Template', 'uploads/backgrounds/20260729031548-8290e23f.png', 1200, 675, 1, '2026-07-29 11:16:03', '2026-07-29 11:16:03', '', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `template_attachments`
--

CREATE TABLE `template_attachments` (
  `id` bigint UNSIGNED NOT NULL,
  `template_id` bigint UNSIGNED NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `relative_path` varchar(500) NOT NULL,
  `mime_type` varchar(120) NOT NULL DEFAULT 'application/pdf',
  `file_size` int NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `template_layers`
--

CREATE TABLE `template_layers` (
  `id` bigint UNSIGNED NOT NULL,
  `template_id` bigint UNSIGNED NOT NULL,
  `layer_type` enum('text','image') NOT NULL,
  `source_mode` enum('static','placeholder') NOT NULL DEFAULT 'static',
  `label` varchar(120) NOT NULL,
  `placeholder_key` varchar(120) DEFAULT NULL,
  `pos_x` decimal(10,2) NOT NULL DEFAULT '0.00',
  `pos_y` decimal(10,2) NOT NULL DEFAULT '0.00',
  `box_width` decimal(10,2) DEFAULT NULL,
  `box_height` decimal(10,2) DEFAULT NULL,
  `rotation_deg` decimal(7,2) NOT NULL DEFAULT '0.00',
  `z_index` int NOT NULL DEFAULT '1',
  `opacity` decimal(4,2) NOT NULL DEFAULT '1.00',
  `is_visible` tinyint(1) NOT NULL DEFAULT '1',
  `text_content` longtext,
  `image_path` varchar(255) DEFAULT NULL,
  `style_json` json NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `template_layers`
--

INSERT INTO `template_layers` (`id`, `template_id`, `layer_type`, `source_mode`, `label`, `placeholder_key`, `pos_x`, `pos_y`, `box_width`, `box_height`, `rotation_deg`, `z_index`, `opacity`, `is_visible`, `text_content`, `image_path`, `style_json`, `created_at`, `updated_at`) VALUES
(9, 1, 'text', 'static', 'Fixed Text', NULL, 781.00, 39.00, 320.00, 90.00, 0.00, 1, 1.00, 1, 'TEST TEMPLATE', '', '{\"color\": \"#ffffff\", \"fontSize\": 32, \"textAlign\": \"left\", \"fontFamily\": \"Helvetica, Arial, sans-serif\", \"fontWeight\": \"700\", \"letterSpacing\": 0}', '2026-07-09 22:26:40', '2026-07-09 22:26:40'),
(10, 3, 'text', 'static', 'Fixed Text', NULL, 781.00, 39.00, 320.00, 90.00, 0.00, 1, 1.00, 1, 'TEST TEMPLATE', '', '{\"color\": \"#ffffff\", \"fontSize\": 32, \"textAlign\": \"left\", \"fontFamily\": \"Helvetica, Arial, sans-serif\", \"fontWeight\": \"700\", \"letterSpacing\": 0}', '2026-07-28 10:08:14', '2026-07-28 10:08:14'),
(13, 2, 'text', 'placeholder', 'Dynamic Text', 'field_1', 702.00, 931.00, 320.00, 90.00, 0.00, 1, 1.00, 1, 'Sample Text', '', '{\"color\": \"#111111\", \"fontSize\": 32, \"textAlign\": \"left\", \"fontFamily\": \"Helvetica, Arial, sans-serif\", \"fontWeight\": \"700\", \"letterSpacing\": 0}', '2026-07-28 11:25:44', '2026-07-28 11:25:44'),
(14, 2, 'text', 'placeholder', 'Dynamic Text', 'field_2', 733.00, 601.00, 320.00, 90.00, 0.00, 2, 1.00, 1, 'Sample Text', '', '{\"color\": \"#111111\", \"fontSize\": 32, \"textAlign\": \"left\", \"fontFamily\": \"Helvetica, Arial, sans-serif\", \"fontWeight\": \"700\", \"letterSpacing\": 0}', '2026-07-28 11:25:44', '2026-07-28 11:25:44'),
(15, 4, 'text', 'static', 'Fixed Text', NULL, 348.00, 187.00, 320.00, 90.00, 0.00, 1, 1.00, 1, 'tesy\n', '', '{\"color\": \"#111111\", \"fontSize\": 32, \"textAlign\": \"left\", \"fontFamily\": \"Helvetica, Arial, sans-serif\", \"fontWeight\": \"700\", \"letterSpacing\": 0}', '2026-07-29 11:16:03', '2026-07-29 11:16:03');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `csv_uploads`
--
ALTER TABLE `csv_uploads`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `email_deliveries`
--
ALTER TABLE `email_deliveries`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_deliveries_job` (`job_id`),
  ADD KEY `idx_deliveries_status` (`status`),
  ADD KEY `idx_deliveries_recipient` (`recipient_email`);

--
-- Indexes for table `generation_jobs`
--
ALTER TABLE `generation_jobs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_jobs_template` (`template_id`),
  ADD KEY `idx_jobs_status` (`status`);

--
-- Indexes for table `generation_outputs`
--
ALTER TABLE `generation_outputs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_output_row` (`job_id`,`row_index`),
  ADD KEY `idx_outputs_job` (`job_id`),
  ADD KEY `idx_outputs_status` (`status`);

--
-- Indexes for table `templates`
--
ALTER TABLE `templates`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_templates_active` (`is_active`),
  ADD KEY `idx_templates_name` (`name`);

--
-- Indexes for table `template_attachments`
--
ALTER TABLE `template_attachments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_attachments_template` (`template_id`);

--
-- Indexes for table `template_layers`
--
ALTER TABLE `template_layers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_template_placeholder` (`template_id`,`placeholder_key`),
  ADD KEY `idx_layers_template` (`template_id`),
  ADD KEY `idx_layers_order` (`template_id`,`z_index`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `csv_uploads`
--
ALTER TABLE `csv_uploads`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `email_deliveries`
--
ALTER TABLE `email_deliveries`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `generation_jobs`
--
ALTER TABLE `generation_jobs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `generation_outputs`
--
ALTER TABLE `generation_outputs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `templates`
--
ALTER TABLE `templates`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `template_attachments`
--
ALTER TABLE `template_attachments`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `template_layers`
--
ALTER TABLE `template_layers`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `template_attachments`
--
ALTER TABLE `template_attachments`
  ADD CONSTRAINT `fk_attachments_template` FOREIGN KEY (`template_id`) REFERENCES `templates` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
