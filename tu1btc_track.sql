-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1
-- Tiempo de generación: 29-11-2026 a las 15:49:46
-- Versión del servidor: 10.4.32-MariaDB
-- Versión de PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `tu1btc_track`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `email_codes`
--

CREATE TABLE `email_codes` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `purpose` enum('login','enable_2fa') NOT NULL,
  `code_hash` varchar(255) NOT NULL,
  `attempts` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `email_codes`
--

INSERT INTO `email_codes` (`id`, `user_id`, `purpose`, `code_hash`, `attempts`, `expires_at`, `used_at`, `ip`, `created_at`) VALUES
(6, 1, 'enable_2fa', '$2y$10$w7iT/Zr5zKRd223uwu6Rm..n9Hkd3yIwsnNzAQa8NQ4YMiq2XZvoi', 1, '2026-11-02 23:44:33', '2026-11-02 23:35:09', '::1', '2026-11-02 23:34:33'),
(7, 1, 'login', '$2y$10$u.EvZiulCIvSTwjbh/cJ/OTJm3SIOt/shVJyuV6SYzUqZpgrTC6X2', 1, '2026-11-02 23:46:07', '2026-11-02 23:36:32', '::1', '2026-11-02 23:36:07'),
(8, 1, 'login', '$2y$10$2vfog4Z.waEbgWHplByc9OgerC6Ld3coUZxjlIX/SCXvXGKnmEQzS', 1, '2026-11-02 23:54:50', '2026-11-02 23:45:35', '::1', '2026-11-02 23:44:50'),
(9, 1, 'enable_2fa', '$2y$10$mGGg7J4zFu6Rw5QodairN.P7E8UcRLKWcWyDcfr8sFEmFQgzNfueO', 1, '2026-11-02 23:57:17', '2026-11-02 23:47:36', '::1', '2026-11-02 23:47:17'),
(10, 1, 'login', '$2y$10$p9B/eNTwnIAj0Vpwpj4QS.xcgPdmFKi4FZ3q1fdhPKdIq1EdWFmPu', 1, '2026-11-02 23:57:56', '2026-11-02 23:48:20', '::1', '2026-11-02 23:47:56'),
(11, 1, 'login', '$2y$10$j21y1F3.uHjLAClmXJNCOORblU0ZRr9OhvLDmM2.aXLds2tWdliVS', 1, '2026-11-03 22:16:57', '2026-11-03 22:07:22', '::1', '2026-11-03 22:06:57'),
(12, 1, 'enable_2fa', '$2y$10$cNc0X6mU2ObMLQM/Rq6aX.kqpRJpQ1GpNTx8cl7V2B.friGLUx.Qa', 1, '2026-11-03 22:42:13', '2026-11-03 22:32:44', '::1', '2026-11-03 22:32:13'),
(13, 1, 'login', '$2y$10$pSnqpV5Piw4bzerBf85yNuJy6G0nHMts.y97Jc/Z.BZovpRHQKBtu', 1, '2026-11-03 22:43:14', '2026-11-03 22:33:39', '::1', '2026-11-03 22:33:14'),
(14, 1, 'login', '$2y$10$dBpbRTXbhXiTRpKu8YVFHOjL8Z8Tgwq/rZvQMg.xwaqy9hwHg94l.', 1, '2026-11-15 18:35:17', '2026-11-15 18:25:40', '::1', '2026-11-15 18:25:17'),
(15, 1, 'login', '$2y$10$TwFntaCYKF6P28piHCjg0Ou8e/uI8DTJH8K8lhTuT3JiMkqiY2EAq', 1, '2026-11-15 20:26:46', '2026-11-15 20:17:08', '::1', '2026-11-15 20:16:46'),
(16, 1, 'login', '$2y$10$Bqze9k9Qr.Nihq9OPGtgf.WdQp2xvH1bpe/ee2IH0mW20KrlH.sCy', 1, '2026-11-15 20:29:07', '2026-11-15 20:19:29', '::1', '2026-11-15 20:19:07'),
(17, 1, 'login', '$2y$10$JvM/MeFtOmAxfmJZ9zN1UOdY.iDZIAyuW0tqsn/CR.kO/3xm.VHS6', 1, '2026-11-17 22:33:00', '2026-11-17 22:23:18', '::1', '2026-11-17 22:23:00'),
(18, 1, 'login', '$2y$10$1k8SVgCGZRHbzZMSbPLLDO5mIdf7JKbZx9YTlF0dhXdSSLyQGb.Oe', 1, '2026-11-17 23:14:54', '2026-11-17 23:05:13', '::1', '2026-11-17 23:04:54');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `futures_plans`
--

CREATE TABLE `futures_plans` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `capital` decimal(18,2) NOT NULL,
  `risk_pct` decimal(6,2) NOT NULL,
  `max_ops` smallint(5) UNSIGNED NOT NULL,
  `max_loss_pct` decimal(6,2) NOT NULL,
  `rules` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`rules`)),
  `note` varchar(160) NOT NULL DEFAULT '',
  `valid_from` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `futures_plans`
--

INSERT INTO `futures_plans` (`id`, `user_id`, `capital`, `risk_pct`, `max_ops`, `max_loss_pct`, `rules`, `note`, `valid_from`, `created_at`) VALUES
(3, 4, 1000.00, 1.00, 5, 3.00, '[{\"id\":\"r1\",\"text\":\"No superar el riesgo máximo por operación.\",\"auto\":\"risk\"},{\"id\":\"r2\",\"text\":\"No exceder el límite diario de operaciones.\",\"auto\":\"maxops\"},{\"id\":\"r3\",\"text\":\"No superar el límite de pérdida diaria.\",\"auto\":\"dayloss\"},{\"id\":\"r4\",\"text\":\"No aumentar el riesgo después de una pérdida.\",\"auto\":\"riskup\"}]', 'Plan inicial', '2000-01-01 00:00:00', '2026-11-15 19:36:20');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `futures_trades`
--

CREATE TABLE `futures_trades` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `traded_at` datetime NOT NULL,
  `asset` varchar(20) NOT NULL,
  `side` enum('LONG','SHORT') NOT NULL,
  `cap_ref` decimal(18,2) NOT NULL,
  `margin` decimal(18,2) NOT NULL,
  `leverage` decimal(6,2) NOT NULL,
  `result` enum('WIN','LOSS','BE') NOT NULL,
  `pnl` decimal(18,2) NOT NULL,
  `risk_usd` decimal(18,2) NOT NULL,
  `followed_plan` tinyint(1) NOT NULL,
  `broken_rules` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`broken_rules`)),
  `notes` varchar(500) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `futures_trades`
--

INSERT INTO `futures_trades` (`id`, `user_id`, `traded_at`, `asset`, `side`, `cap_ref`, `margin`, `leverage`, `result`, `pnl`, `risk_usd`, `followed_plan`, `broken_rules`, `notes`, `created_at`, `updated_at`) VALUES
(3, 4, '2026-11-15 19:36:00', 'BTCUSDT', 'LONG', 1000.00, 100.00, 10.00, 'BE', 0.00, 10.00, 1, NULL, 'probando carga de operacion', '2026-11-15 19:38:08', '2026-11-15 19:38:08');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `email` varchar(190) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `success` tinyint(1) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `login_attempts`
--

INSERT INTO `login_attempts` (`id`, `email`, `ip`, `success`, `created_at`) VALUES
(17, 'eduardo@afer.com.ar', '::1', 1, '2026-11-02 23:34:06'),
(18, 'eduardo@afer.com.ar', '::1', 1, '2026-11-02 23:36:07'),
(19, 'eduardo@afer.com.ar', '::1', 1, '2026-11-02 23:44:50'),
(20, 'eduardo@afer.com.ar', '::1', 1, '2026-11-02 23:45:20'),
(21, 'eduardo@afer.com.ar', '::1', 1, '2026-11-02 23:47:10'),
(22, 'eduardo@afer.com.ar', '::1', 1, '2026-11-02 23:47:56'),
(23, 'eduardo@afer.com.ar', '::1', 1, '2026-11-03 22:06:57'),
(24, 'eduardo@afer.com.ar', '::1', 1, '2026-11-03 22:07:59'),
(25, 'eduardo@afer.com.ar', '::1', 1, '2026-11-03 22:31:54'),
(26, 'eduardo@afer.com.ar', '::1', 1, '2026-11-03 22:33:14'),
(27, 'eduardo@afer.com.ar', '::1', 1, '2026-11-15 18:25:17'),
(28, 'edulanzara@gmail.com', '::1', 1, '2026-11-15 18:47:48'),
(29, 'edulanzara@gmail.com', '::1', 1, '2026-11-15 19:25:45'),
(30, 'edulanzara@gmail.com', '::1', 1, '2026-11-15 19:47:36'),
(31, 'edulanzara@gmail.com', '::1', 1, '2026-11-15 20:14:55'),
(32, 'eduardo@afer.com.ar', '::1', 1, '2026-11-15 20:16:46'),
(33, 'edulanzara@gmail.com', '::1', 1, '2026-11-15 20:18:32'),
(34, 'eduardo@afer.com.ar', '::1', 1, '2026-11-15 20:19:07'),
(35, 'edulanzara@gmail.com', '::1', 1, '2026-11-15 20:20:18'),
(36, 'eduardo@afer.com.ar', '::1', 1, '2026-11-17 22:23:00'),
(37, 'edulanzara@gmail.com', '::1', 1, '2026-11-17 22:24:24'),
(38, 'eduardo@afer.com.ar', '::1', 1, '2026-11-17 23:04:54'),
(39, 'edulanzara@gmail.com', '::1', 1, '2026-11-17 23:06:04');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `nombre` varchar(80) NOT NULL,
  `apellido` varchar(80) NOT NULL DEFAULT '',
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `rol` enum('superadmin','usuario') NOT NULL DEFAULT 'usuario',
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `two_factor_enabled` tinyint(1) NOT NULL DEFAULT 0,
  `auth_version` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `ultimo_login_at` datetime DEFAULT NULL,
  `ultimo_login_ip` varchar(45) DEFAULT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `users`
--

INSERT INTO `users` (`id`, `nombre`, `apellido`, `email`, `password_hash`, `rol`, `activo`, `two_factor_enabled`, `auth_version`, `ultimo_login_at`, `ultimo_login_ip`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'Eduardo', 'Admin', 'eduardo@afer.com.ar', '$2y$10$whY3pIAKvOoKQ.N.0VCiHeJ5GF43euD8de2mEJN7ewplXjsjttdAa', 'superadmin', 1, 1, 1, '2026-11-17 23:05:13', '::1', NULL, '2026-11-02 23:16:27', '2026-11-17 23:05:13'),
(4, 'Edu', 'Lanzara', 'edulanzara@gmail.com', '$2y$10$0irmROwLrem5cyc2M4/qeekINxjopX1wKb0PYndLOXeg1lVG6MSJi', 'usuario', 1, 0, 1, '2026-11-17 23:06:04', '::1', NULL, '2026-11-15 18:45:20', '2026-11-17 23:06:04');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `user_permissions`
--

CREATE TABLE `user_permissions` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `perm` varchar(64) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `user_permissions`
--

INSERT INTO `user_permissions` (`user_id`, `perm`) VALUES
(4, 'americano'),
(4, 'argentino'),
(4, 'crypto'),
(4, 'crypto.atrevida'),
(4, 'crypto.futuros'),
(4, 'crypto.scaloneta'),
(4, 'crypto.spot');

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `email_codes`
--
ALTER TABLE `email_codes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ec_user_purpose` (`user_id`,`purpose`,`created_at`);

--
-- Indices de la tabla `futures_plans`
--
ALTER TABLE `futures_plans`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_fp_user` (`user_id`,`valid_from`);

--
-- Indices de la tabla `futures_trades`
--
ALTER TABLE `futures_trades`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ft_user_time` (`user_id`,`traded_at`);

--
-- Indices de la tabla `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_la_email_time` (`email`,`success`,`created_at`),
  ADD KEY `idx_la_ip_time` (`ip`,`success`,`created_at`);

--
-- Indices de la tabla `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_email` (`email`),
  ADD KEY `idx_users_rol_activo` (`rol`,`activo`),
  ADD KEY `idx_users_created_at` (`created_at`);

--
-- Indices de la tabla `user_permissions`
--
ALTER TABLE `user_permissions`
  ADD PRIMARY KEY (`user_id`,`perm`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `email_codes`
--
ALTER TABLE `email_codes`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT de la tabla `futures_plans`
--
ALTER TABLE `futures_plans`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `futures_trades`
--
ALTER TABLE `futures_trades`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=40;

--
-- AUTO_INCREMENT de la tabla `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `email_codes`
--
ALTER TABLE `email_codes`
  ADD CONSTRAINT `fk_ec_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `futures_plans`
--
ALTER TABLE `futures_plans`
  ADD CONSTRAINT `fk_fp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `futures_trades`
--
ALTER TABLE `futures_trades`
  ADD CONSTRAINT `fk_ft_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `user_permissions`
--
ALTER TABLE `user_permissions`
  ADD CONSTRAINT `fk_up_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
