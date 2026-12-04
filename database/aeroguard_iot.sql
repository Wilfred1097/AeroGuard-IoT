-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 04, 2026 at 07:57 AM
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
-- Database: `aeroguard_iot`
--

-- --------------------------------------------------------

--
-- Table structure for table `devices`
--

CREATE TABLE `devices` (
  `device_id` varchar(50) NOT NULL,
  `device_name` varchar(100) NOT NULL,
  `microcontroller` enum('ESP8266','ESP32') NOT NULL DEFAULT 'ESP32',
  `sensor_model` varchar(30) NOT NULL DEFAULT 'MQ-2',
  `location_zone` varchar(100) NOT NULL,
  `warning_threshold_ppm` int(10) UNSIGNED NOT NULL DEFAULT 250,
  `critical_threshold_ppm` int(10) UNSIGNED NOT NULL DEFAULT 400,
  `api_key` varchar(64) NOT NULL,
  `is_online` tinyint(1) NOT NULL DEFAULT 0,
  `last_rssi` int(11) DEFAULT NULL,
  `last_seen_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `devices`
--

INSERT INTO `devices` (`device_id`, `device_name`, `microcontroller`, `sensor_model`, `location_zone`, `warning_threshold_ppm`, `critical_threshold_ppm`, `api_key`, `is_online`, `last_rssi`, `last_seen_at`, `created_at`) VALUES
('ESP8266-MQ2-01', 'Primary Gas Sensor Node 01', 'ESP8266', 'MQ-2', 'Kitchen / Lab Bay', 250, 400, 'ag_live_9f8e7d6c5b4a3f2e1d0c9b8a7f6e5d4c', 1, -52, '2026-12-04 14:53:42', '2026-12-04 08:33:18');

-- --------------------------------------------------------

--
-- Table structure for table `sensor_telemetry`
--

CREATE TABLE `sensor_telemetry` (
  `telemetry_id` bigint(20) UNSIGNED NOT NULL,
  `device_id` varchar(50) NOT NULL,
  `raw_adc` smallint(5) UNSIGNED NOT NULL,
  `sensor_voltage` decimal(4,2) NOT NULL,
  `gas_ppm` int(10) UNSIGNED NOT NULL,
  `relay_shutoff_active` tinyint(1) NOT NULL DEFAULT 0,
  `wifi_rssi` int(11) DEFAULT NULL,
  `recorded_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `sensor_telemetry`
--

INSERT INTO `sensor_telemetry` (`telemetry_id`, `device_id`, `raw_adc`, `sensor_voltage`, `gas_ppm`, `relay_shutoff_active`, `wifi_rssi`, `recorded_at`) VALUES
(1, 'ESP8266-MQ2-01', 512, 0.41, 125, 0, -52, '2026-12-04 08:54:33'),
(2, 'ESP8266-MQ2-01', 512, 0.41, 130, 0, -52, '2026-12-04 14:01:01'),
(3, 'ESP8266-MQ2-01', 512, 0.41, 130, 0, -52, '2026-12-04 14:21:29'),
(4, 'ESP8266-MQ2-01', 512, 0.41, 126, 0, -52, '2026-12-04 14:21:47'),
(5, 'ESP8266-MQ2-01', 512, 0.41, 250, 0, -52, '2026-12-04 14:26:54'),
(6, 'ESP8266-MQ2-01', 512, 0.41, 190, 0, -52, '2026-12-04 14:27:21'),
(7, 'ESP8266-MQ2-01', 512, 0.41, 120, 0, -52, '2026-12-04 14:31:48'),
(8, 'ESP8266-MQ2-01', 512, 0.41, 145, 0, -52, '2026-12-04 14:53:28'),
(9, 'ESP8266-MQ2-01', 512, 0.41, 147, 0, -52, '2026-12-04 14:53:42');

-- --------------------------------------------------------

--
-- Table structure for table `triggered_events`
--

CREATE TABLE `triggered_events` (
  `event_id` int(10) UNSIGNED NOT NULL,
  `event_code` varchar(20) NOT NULL,
  `device_id` varchar(50) NOT NULL,
  `gas_ppm` int(10) UNSIGNED NOT NULL,
  `event_type` enum('CRITICAL_LEAK','WARNING_ALERT','SYSTEM_INFO') NOT NULL,
  `status` enum('Active Alarm','Acknowledged','Resolved','Completed') NOT NULL DEFAULT 'Active Alarm',
  `action_taken` varchar(255) NOT NULL,
  `acknowledged_by` int(10) UNSIGNED DEFAULT NULL,
  `acknowledged_at` datetime DEFAULT NULL,
  `triggered_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `triggered_events`
--

INSERT INTO `triggered_events` (`event_id`, `event_code`, `device_id`, `gas_ppm`, `event_type`, `status`, `action_taken`, `acknowledged_by`, `acknowledged_at`, `triggered_at`) VALUES
(1, 'EVT-1045', 'ESP8266-MQ2-01', 615, 'CRITICAL_LEAK', 'Resolved', 'Solenoid gas valve closed & exhaust fan activated', NULL, NULL, '2026-12-03 08:33:18'),
(2, 'EVT-8584', 'ESP8266-MQ2-01', 250, 'WARNING_ALERT', 'Active Alarm', 'Elevated gas concentration detected; ventilation standby alerted', NULL, NULL, '2026-12-04 14:26:54');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `role` enum('admin','operator','viewer') NOT NULL DEFAULT 'operator',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `username`, `password_hash`, `full_name`, `role`, `is_active`, `last_login_at`, `created_at`) VALUES
(1, 'admin', '$2y$10$Vf.TPQdEtUqGB/8vxddHUeBziVBRFGkuH9JTM.Csaf8S7XgOJV42S', 'Safety Supervisor', 'admin', 1, '2026-12-04 14:39:31', '2026-12-04 13:59:09');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `devices`
--
ALTER TABLE `devices`
  ADD PRIMARY KEY (`device_id`),
  ADD UNIQUE KEY `api_key` (`api_key`);

--
-- Indexes for table `sensor_telemetry`
--
ALTER TABLE `sensor_telemetry`
  ADD PRIMARY KEY (`telemetry_id`),
  ADD KEY `idx_telemetry_device_time` (`device_id`,`recorded_at`);

--
-- Indexes for table `triggered_events`
--
ALTER TABLE `triggered_events`
  ADD PRIMARY KEY (`event_id`),
  ADD UNIQUE KEY `event_code` (`event_code`),
  ADD KEY `idx_events_type_time` (`event_type`,`triggered_at`),
  ADD KEY `idx_events_device_time` (`device_id`,`triggered_at`),
  ADD KEY `fk_events_user` (`acknowledged_by`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `sensor_telemetry`
--
ALTER TABLE `sensor_telemetry`
  MODIFY `telemetry_id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `triggered_events`
--
ALTER TABLE `triggered_events`
  MODIFY `event_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `sensor_telemetry`
--
ALTER TABLE `sensor_telemetry`
  ADD CONSTRAINT `fk_telemetry_device` FOREIGN KEY (`device_id`) REFERENCES `devices` (`device_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `triggered_events`
--
ALTER TABLE `triggered_events`
  ADD CONSTRAINT `fk_events_device` FOREIGN KEY (`device_id`) REFERENCES `devices` (`device_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_events_user` FOREIGN KEY (`acknowledged_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
