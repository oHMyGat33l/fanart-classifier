-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Waktu pembuatan: 28 Des 2026 pada 07.53
-- Versi server: 8.4.3
-- Versi PHP: 8.5.5

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Basis data: `fanart_classifier_db`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `classifications`
--

CREATE TABLE `classifications` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED DEFAULT NULL COMMENT 'NULL jika dilakukan oleh pengunjung anonim',
  `image_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `predicted_label` enum('ai','human') COLLATE utf8mb4_unicode_ci NOT NULL,
  `confidence_human` decimal(6,5) NOT NULL,
  `confidence_ai` decimal(6,5) NOT NULL,
  `xai_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_feedback` enum('Correct','Incorrect') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `classifications`
--

INSERT INTO `classifications` (`id`, `user_id`, `image_path`, `predicted_label`, `confidence_human`, `confidence_ai`, `xai_path`, `user_feedback`, `created_at`) VALUES
(55, 1, 'uploads/inputs/fanart_20261126_101614_a39adcc2.jpg', 'human', 0.70359, 0.29641, 'uploads/xai/fanart_20261126_101614_a39adcc2', 'Correct', '2026-11-26 10:16:15'),
(56, 1, 'uploads/inputs/fanart_20261126_101650_188addf8.jpg', 'ai', 0.00129, 0.99871, 'uploads/xai/fanart_20261126_101650_188addf8', 'Correct', '2026-11-26 10:16:51'),
(58, 1, 'uploads/inputs/fanart_20261126_101800_a9753ec3.jpg', 'ai', 0.01890, 0.98110, 'uploads/xai/fanart_20261126_101800_a9753ec3', 'Correct', '2026-11-26 10:18:00'),
(62, 1, 'uploads/inputs/fanart_20261127_230701_b4a26e2e.jpg', 'ai', 0.00736, 0.99264, 'uploads/xai/fanart_20261127_230701_b4a26e2e', 'Correct', '2026-11-27 23:07:01'),
(87, 1, 'uploads/inputs/fanart_20261128_075626_d41996a5.jpg', 'human', 0.70359, 0.29641, 'uploads/xai/fanart_20261128_075626_d41996a5', 'Correct', '2026-11-28 07:56:27'),
(88, 1, 'uploads/inputs/fanart_20261128_075646_86f331b5.jpg', 'human', 0.70359, 0.29641, 'uploads/xai/fanart_20261128_075646_86f331b5', NULL, '2026-11-28 07:56:47'),
(89, 6, 'uploads/inputs/fanart_20261129_052443_508f8836.jpg', 'human', 0.70359, 0.29641, 'uploads/xai/fanart_20261129_052443_508f8836', 'Correct', '2026-11-29 05:24:45'),
(90, 4, 'uploads/inputs/fanart_20261129_054307_7c460161.jpg', 'human', 0.70359, 0.29641, 'uploads/xai/fanart_20261129_054307_7c460161', 'Incorrect', '2026-11-29 05:43:08'),
(91, 4, 'uploads/inputs/fanart_20261129_054458_5764ea46.jpg', 'human', 0.70359, 0.29641, 'uploads/xai/fanart_20261129_054458_5764ea46', 'Correct', '2026-11-29 05:44:59'),
(92, 4, 'uploads/inputs/fanart_20261129_054600_a12f944f.jpg', 'ai', 0.00129, 0.99871, 'uploads/xai/fanart_20261129_054600_a12f944f', 'Incorrect', '2026-11-29 05:46:00'),
(93, 4, 'uploads/inputs/fanart_20261201_174656_67d18a7f.jpg', 'ai', 0.43271, 0.56729, 'uploads/xai/fanart_20261201_174656_67d18a7f', 'Correct', '2026-12-01 17:46:57'),
(94, 4, 'uploads/inputs/fanart_20261201_175928_64f8af08.jpg', 'ai', 0.43271, 0.56729, 'uploads/xai/fanart_20261201_175928_64f8af08', 'Correct', '2026-12-01 17:59:29'),
(95, 4, 'uploads/inputs/fanart_20261204_135338_4b1e288b.jpg', 'ai', 0.00045, 0.99955, 'uploads/xai/fanart_20261204_135338_4b1e288b', 'Correct', '2026-12-04 13:53:39'),
(96, 6, 'uploads/inputs/fanart_20261205_092635_0903984d.jpg', 'ai', 0.00045, 0.99955, 'uploads/xai/fanart_20261205_092635_0903984d', 'Correct', '2026-12-05 09:26:36'),
(97, NULL, 'uploads/inputs/fanart_20261205_094920_e7b0fa54.jpg', 'ai', 0.00045, 0.99955, 'uploads/xai/fanart_20261205_094920_e7b0fa54', NULL, '2026-12-05 09:49:20'),
(98, 4, 'uploads/inputs/fanart_20261205_095002_3adbd600.jpg', 'ai', 0.00045, 0.99955, 'uploads/xai/fanart_20261205_095002_3adbd600', NULL, '2026-12-05 09:50:02'),
(99, 4, 'uploads/inputs/fanart_20261205_095149_012bd7ef.jpg', 'ai', 0.00045, 0.99955, 'uploads/xai/fanart_20261205_095149_012bd7ef', NULL, '2026-12-05 09:51:50'),
(100, 4, 'uploads/inputs/fanart_20261208_111849_bcde1305.jpg', 'human', 0.71877, 0.28123, 'uploads/xai/fanart_20261208_111849_bcde1305', NULL, '2026-12-08 11:18:50'),
(101, 4, 'uploads/inputs/fanart_20261208_111934_34ed72f6.jpg', 'human', 0.96427, 0.03573, 'uploads/xai/fanart_20261208_111934_34ed72f6', NULL, '2026-12-08 11:19:35'),
(102, 4, 'uploads/inputs/fanart_20261208_112150_c26278e0.jpg', 'human', 0.96427, 0.03573, 'uploads/xai/fanart_20261208_112150_c26278e0', NULL, '2026-12-08 11:21:51'),
(103, 4, 'uploads/inputs/fanart_20261208_112216_cde3518b.jpg', 'human', 0.54515, 0.45485, 'uploads/xai/fanart_20261208_112216_cde3518b', NULL, '2026-12-08 11:22:17'),
(104, 4, 'uploads/inputs/fanart_20261208_112256_879cd76d.jpg', 'human', 0.60351, 0.39649, 'uploads/xai/fanart_20261208_112256_879cd76d', 'Incorrect', '2026-12-08 11:22:57'),
(105, 4, 'uploads/inputs/fanart_20261208_115843_5ef0d3eb.jpg', 'human', 0.67722, 0.32278, 'uploads/xai/fanart_20261208_115843_5ef0d3eb', NULL, '2026-12-08 11:58:46'),
(106, 4, 'uploads/inputs/fanart_20261208_115901_91dcc186.png', 'ai', 0.12711, 0.87289, 'uploads/xai/fanart_20261208_115901_91dcc186', NULL, '2026-12-08 11:59:02'),
(107, 4, 'uploads/inputs/fanart_20261208_115908_116af503.png', 'ai', 0.05688, 0.94312, 'uploads/xai/fanart_20261208_115908_116af503', NULL, '2026-12-08 11:59:09'),
(108, 4, 'uploads/inputs/fanart_20261208_115913_ec91559e.jpg', 'human', 0.73540, 0.26460, 'uploads/xai/fanart_20261208_115913_ec91559e', NULL, '2026-12-08 11:59:13'),
(109, 4, 'uploads/inputs/fanart_20261208_115919_753bd01d.jpg', 'human', 0.67722, 0.32278, 'uploads/xai/fanart_20261208_115919_753bd01d', NULL, '2026-12-08 11:59:20'),
(110, 4, 'uploads/inputs/fanart_20261208_115930_f1f480c6.jpg', 'human', 0.99287, 0.00713, 'uploads/xai/fanart_20261208_115930_f1f480c6', NULL, '2026-12-08 11:59:32'),
(111, 4, 'uploads/inputs/fanart_20261208_115939_168cb9dd.png', 'human', 0.97752, 0.02248, 'uploads/xai/fanart_20261208_115939_168cb9dd', NULL, '2026-12-08 11:59:40'),
(112, 4, 'uploads/inputs/fanart_20261208_120100_aece9983.jpg', 'ai', 0.00248, 0.99752, 'uploads/xai/fanart_20261208_120100_aece9983', NULL, '2026-12-08 12:01:02'),
(113, 4, 'uploads/inputs/fanart_20261208_120151_977fe1de.jpg', 'human', 0.67556, 0.32444, 'uploads/xai/fanart_20261208_120151_977fe1de', NULL, '2026-12-08 12:01:53'),
(114, 4, 'uploads/inputs/fanart_20261208_120212_694f8b18.jpg', 'human', 0.97209, 0.02791, 'uploads/xai/fanart_20261208_120212_694f8b18', NULL, '2026-12-08 12:02:14'),
(115, 4, 'uploads/inputs/fanart_20261208_120224_83615c5d.jpg', 'human', 0.66096, 0.33904, 'uploads/xai/fanart_20261208_120224_83615c5d', NULL, '2026-12-08 12:02:25'),
(116, 4, 'uploads/inputs/fanart_20261208_120248_0aeaa6ce.jpg', 'ai', 0.01408, 0.98592, 'uploads/xai/fanart_20261208_120248_0aeaa6ce', NULL, '2026-12-08 12:02:49'),
(117, 6, 'uploads/inputs/fanart_20261210_001322_fc8e1918.jpg', 'human', 0.59830, 0.40170, 'uploads/xai/fanart_20261210_001322_fc8e1918', NULL, '2026-12-10 00:13:24'),
(118, 4, 'uploads/inputs/fanart_20261210_001407_ff773172.jpg', 'ai', 0.43661, 0.56339, 'uploads/xai/fanart_20261210_001407_ff773172', 'Correct', '2026-12-10 00:14:07'),
(119, 4, 'uploads/inputs/fanart_20261210_001445_d69fadab.jpg', 'human', 0.57706, 0.42294, 'uploads/xai/fanart_20261210_001445_d69fadab', 'Incorrect', '2026-12-10 00:14:45'),
(120, 4, 'uploads/inputs/fanart_20261210_001500_e282bce2.jpg', 'ai', 0.39091, 0.60910, 'uploads/xai/fanart_20261210_001500_e282bce2', 'Correct', '2026-12-10 00:15:00'),
(121, 4, 'uploads/inputs/fanart_20261210_001524_368f350e.jpg', 'human', 0.52502, 0.47499, 'uploads/xai/fanart_20261210_001524_368f350e', NULL, '2026-12-10 00:15:25'),
(122, 4, 'uploads/inputs/fanart_20261210_001542_c8f5721a.jpg', 'human', 0.52502, 0.47499, 'uploads/xai/fanart_20261210_001542_c8f5721a', 'Incorrect', '2026-12-10 00:15:42'),
(123, 4, 'uploads/inputs/fanart_20261210_001615_3e937380.jpg', 'ai', 0.39494, 0.60506, 'uploads/xai/fanart_20261210_001615_3e937380', 'Correct', '2026-12-10 00:16:15'),
(124, 4, 'uploads/inputs/fanart_20261210_001628_8ed525d7.jpg', 'ai', 0.30633, 0.69367, 'uploads/xai/fanart_20261210_001628_8ed525d7', 'Correct', '2026-12-10 00:16:28'),
(125, 4, 'uploads/inputs/fanart_20261210_001656_24f84e99.jpg', 'ai', 0.24538, 0.75463, 'uploads/xai/fanart_20261210_001656_24f84e99', 'Correct', '2026-12-10 00:16:57'),
(126, 4, 'uploads/inputs/fanart_20261210_001710_bd20571b.jpg', 'human', 0.76041, 0.23960, 'uploads/xai/fanart_20261210_001710_bd20571b', 'Incorrect', '2026-12-10 00:17:11'),
(127, 4, 'uploads/inputs/fanart_20261210_003324_d761df67.jpg', 'human', 0.56451, 0.43549, 'uploads/xai/fanart_20261210_003324_d761df67', NULL, '2026-12-10 00:33:26'),
(128, 4, 'uploads/inputs/fanart_20261210_003422_b8b7a0ed.jpg', 'human', 0.67968, 0.32032, 'uploads/xai/fanart_20261210_003422_b8b7a0ed', NULL, '2026-12-10 00:34:23'),
(129, 4, 'uploads/inputs/fanart_20261210_003432_33177b83.jpg', 'ai', 0.04916, 0.95084, 'uploads/xai/fanart_20261210_003432_33177b83', 'Correct', '2026-12-10 00:34:33'),
(130, 4, 'uploads/inputs/fanart_20261210_003440_d0e4a077.jpg', 'ai', 0.18740, 0.81260, 'uploads/xai/fanart_20261210_003440_d0e4a077', NULL, '2026-12-10 00:34:41'),
(131, 4, 'uploads/inputs/fanart_20261210_003455_7d1e7130.jpg', 'ai', 0.49732, 0.50268, 'uploads/xai/fanart_20261210_003455_7d1e7130', NULL, '2026-12-10 00:34:55'),
(132, 4, 'uploads/inputs/fanart_20261210_003511_5562ca7a.jpg', 'human', 0.60138, 0.39862, 'uploads/xai/fanart_20261210_003511_5562ca7a', NULL, '2026-12-10 00:35:12'),
(133, 4, 'uploads/inputs/fanart_20261210_003529_945f6fff.jpg', 'human', 0.72686, 0.27314, 'uploads/xai/fanart_20261210_003529_945f6fff', NULL, '2026-12-10 00:35:30'),
(134, 4, 'uploads/inputs/fanart_20261210_003537_a76e5977.jpg', 'human', 0.90989, 0.09011, 'uploads/xai/fanart_20261210_003537_a76e5977', NULL, '2026-12-10 00:35:37'),
(135, 4, 'uploads/inputs/fanart_20261210_003548_ccca3171.jpg', 'human', 0.90406, 0.09594, 'uploads/xai/fanart_20261210_003548_ccca3171', NULL, '2026-12-10 00:35:49'),
(136, 4, 'uploads/inputs/fanart_20261210_003558_82cc0e10.jpg', 'ai', 0.00263, 0.99737, 'uploads/xai/fanart_20261210_003558_82cc0e10', NULL, '2026-12-10 00:35:58'),
(137, 4, 'uploads/inputs/fanart_20261210_003712_7b359b95.jpg', 'ai', 0.49888, 0.50112, 'uploads/xai/fanart_20261210_003712_7b359b95', NULL, '2026-12-10 00:37:13'),
(138, 4, 'uploads/inputs/fanart_20261210_003720_b19a309e.jpg', 'human', 0.69317, 0.30683, 'uploads/xai/fanart_20261210_003720_b19a309e', NULL, '2026-12-10 00:37:21'),
(139, 4, 'uploads/inputs/fanart_20261210_003725_79ef1a56.jpg', 'human', 0.95363, 0.04638, 'uploads/xai/fanart_20261210_003725_79ef1a56', NULL, '2026-12-10 00:37:25'),
(140, 4, 'uploads/inputs/fanart_20261210_003729_0ee43c3a.jpg', 'human', 0.61040, 0.38960, 'uploads/xai/fanart_20261210_003729_0ee43c3a', NULL, '2026-12-10 00:37:30'),
(141, 4, 'uploads/inputs/fanart_20261210_003748_f5d22609.jpg', 'ai', 0.00125, 0.99876, 'uploads/xai/fanart_20261210_003748_f5d22609', 'Correct', '2026-12-10 00:37:48'),
(142, 4, 'uploads/inputs/fanart_20261210_070914_f023af08.jpg', 'human', 0.60138, 0.39862, 'uploads/xai/fanart_20261210_070914_f023af08', 'Incorrect', '2026-12-10 07:09:15'),
(143, 4, 'uploads/inputs/fanart_20261210_071145_dd4a200a.jpg', 'human', 0.61802, 0.38198, 'uploads/xai/fanart_20261210_071145_dd4a200a', 'Correct', '2026-12-10 07:11:45'),
(144, 4, 'uploads/inputs/fanart_20261210_071720_6b8354ab.jpg', 'human', 0.69829, 0.30171, 'uploads/xai/fanart_20261210_071720_6b8354ab', 'Correct', '2026-12-10 07:17:21'),
(145, 4, 'uploads/inputs/fanart_20261210_071835_d3fe9e79.jpg', 'ai', 0.00159, 0.99841, 'uploads/xai/fanart_20261210_071835_d3fe9e79', 'Correct', '2026-12-10 07:18:36'),
(146, 4, 'uploads/inputs/fanart_20261210_071852_3ba2c35d.png', 'human', 0.71731, 0.28269, 'uploads/xai/fanart_20261210_071852_3ba2c35d', 'Correct', '2026-12-10 07:18:52'),
(147, 4, 'uploads/inputs/fanart_20261210_071903_ebadc472.jpg', 'human', 0.84583, 0.15417, 'uploads/xai/fanart_20261210_071903_ebadc472', 'Incorrect', '2026-12-10 07:19:03'),
(148, 4, 'uploads/inputs/fanart_20261210_071953_842efea2.jpg', 'human', 0.59159, 0.40841, 'uploads/xai/fanart_20261210_071953_842efea2', 'Correct', '2026-12-10 07:19:53'),
(149, NULL, 'uploads/inputs/fanart_20261210_083855_870c7d7e.jpg', 'ai', 0.00120, 0.99880, 'uploads/xai/fanart_20261210_083855_870c7d7e', NULL, '2026-12-10 08:38:57'),
(150, 6, 'uploads/inputs/fanart_20261210_084021_90f70c20.jpg', 'ai', 0.00120, 0.99880, 'uploads/xai/fanart_20261210_084021_90f70c20', 'Correct', '2026-12-10 08:40:21'),
(151, 4, 'uploads/inputs/fanart_20261210_084827_fbd9aeee.jpg', 'ai', 0.00259, 0.99741, 'uploads/xai/fanart_20261210_084827_fbd9aeee', 'Correct', '2026-12-10 08:48:28'),
(152, 4, 'uploads/inputs/fanart_20261210_090038_4f5157dc.jpg', 'human', 0.60138, 0.39862, 'uploads/xai/fanart_20261210_090038_4f5157dc', 'Correct', '2026-12-10 09:00:39'),
(154, 4, 'uploads/inputs/fanart_20261212_105926_59e7d0de.jpg', 'ai', 0.00259, 0.99741, 'uploads/xai/fanart_20261212_105926_59e7d0de', 'Correct', '2026-12-12 10:59:28'),
(155, 4, 'uploads/inputs/fanart_20261212_113311_fae625e3.jpg', 'ai', 0.00259, 0.99741, 'uploads/xai/fanart_20261212_113311_fae625e3', 'Incorrect', '2026-12-12 11:33:12'),
(156, 4, 'uploads/inputs/fanart_20261212_114416_d2dda25c.jpg', 'ai', 0.07901, 0.92099, 'uploads/xai/fanart_20261212_114416_d2dda25c', 'Correct', '2026-12-12 11:44:16'),
(157, 6, 'uploads/inputs/fanart_20261212_121306_64220d90.jpg', 'ai', 0.00282, 0.99718, 'uploads/xai/fanart_20261212_121306_64220d90', NULL, '2026-12-12 12:13:06'),
(158, 6, 'uploads/inputs/fanart_20261212_121310_4da43dd0.jpg', 'ai', 0.00681, 0.99319, 'uploads/xai/fanart_20261212_121310_4da43dd0', NULL, '2026-12-12 12:13:10'),
(159, 6, 'uploads/inputs/fanart_20261212_121315_3d549650.jpg', 'ai', 0.00408, 0.99592, 'uploads/xai/fanart_20261212_121315_3d549650', NULL, '2026-12-12 12:13:15'),
(160, 6, 'uploads/inputs/fanart_20261212_121322_202c96e2.jpg', 'ai', 0.00465, 0.99535, 'uploads/xai/fanart_20261212_121322_202c96e2', 'Correct', '2026-12-12 12:13:22'),
(161, 6, 'uploads/inputs/fanart_20261212_121328_804b0c52.jpg', 'ai', 0.00517, 0.99483, 'uploads/xai/fanart_20261212_121328_804b0c52', 'Correct', '2026-12-12 12:13:28'),
(162, 6, 'uploads/inputs/fanart_20261212_121338_f9d0e38a.jpg', 'ai', 0.00034, 0.99966, 'uploads/xai/fanart_20261212_121338_f9d0e38a', 'Correct', '2026-12-12 12:13:39'),
(163, 4, 'uploads/inputs/fanart_20261212_122403_9ffff120.jpg', 'ai', 0.00465, 0.99535, 'uploads/xai/fanart_20261212_122403_9ffff120', 'Correct', '2026-12-12 12:24:03'),
(164, 6, 'uploads/inputs/fanart_20261215_091617_fbfe7d76.jpg', 'ai', 0.00282, 0.99718, 'uploads/xai/fanart_20261215_091617_fbfe7d76', NULL, '2026-12-15 09:16:18'),
(165, 4, 'uploads/inputs/fanart_20261227_075126_556a3ce1.jpg', 'ai', 0.01127, 0.98873, 'uploads/xai/fanart_20261227_075126_556a3ce1', 'Correct', '2026-12-27 07:51:38');

-- --------------------------------------------------------

--
-- Struktur dari tabel `classification_details`
--

CREATE TABLE `classification_details` (
  `id` bigint UNSIGNED NOT NULL,
  `classification_id` bigint UNSIGNED NOT NULL,
  `model_id` bigint UNSIGNED NOT NULL,
  `predicted_label` enum('ai','human') COLLATE utf8mb4_unicode_ci NOT NULL,
  `prob_human` decimal(6,5) NOT NULL,
  `prob_ai` decimal(6,5) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `classification_details`
--

INSERT INTO `classification_details` (`id`, `classification_id`, `model_id`, `predicted_label`, `prob_human`, `prob_ai`) VALUES
(163, 55, 1, 'ai', 0.24549, 0.75451),
(164, 55, 2, 'human', 0.87531, 0.12469),
(165, 55, 3, 'human', 0.98987, 0.01013),
(166, 56, 1, 'ai', 0.00047, 0.99953),
(167, 56, 2, 'ai', 0.00328, 0.99672),
(168, 56, 3, 'ai', 0.00012, 0.99988),
(172, 58, 1, 'ai', 0.02235, 0.97765),
(173, 58, 2, 'ai', 0.03381, 0.96619),
(174, 58, 3, 'ai', 0.00054, 0.99946),
(184, 62, 1, 'ai', 0.00001, 0.99999),
(185, 62, 2, 'ai', 0.02063, 0.97937),
(186, 62, 3, 'ai', 0.00143, 0.99857),
(252, 87, 1, 'ai', 0.24549, 0.75451),
(253, 87, 2, 'human', 0.87531, 0.12469),
(254, 87, 3, 'human', 0.98987, 0.01013),
(255, 88, 1, 'ai', 0.24549, 0.75451),
(256, 88, 2, 'human', 0.87531, 0.12469),
(257, 88, 3, 'human', 0.98987, 0.01013),
(258, 89, 1, 'ai', 0.24549, 0.75451),
(259, 89, 2, 'human', 0.87531, 0.12469),
(260, 89, 3, 'human', 0.98987, 0.01013),
(261, 90, 1, 'ai', 0.24549, 0.75451),
(262, 90, 2, 'human', 0.87531, 0.12469),
(263, 90, 3, 'human', 0.98987, 0.01013),
(264, 91, 1, 'ai', 0.24549, 0.75451),
(265, 91, 2, 'human', 0.87531, 0.12469),
(266, 91, 3, 'human', 0.98987, 0.01013),
(267, 92, 1, 'ai', 0.00047, 0.99953),
(268, 92, 2, 'ai', 0.00328, 0.99672),
(269, 92, 3, 'ai', 0.00012, 0.99988),
(270, 93, 2, 'ai', 0.43271, 0.56729),
(271, 94, 2, 'ai', 0.43271, 0.56729),
(272, 95, 1, 'ai', 0.00000, 1.00000),
(273, 95, 2, 'ai', 0.00096, 0.99904),
(274, 95, 3, 'ai', 0.00040, 0.99960),
(275, 96, 1, 'ai', 0.00000, 1.00000),
(276, 96, 2, 'ai', 0.00096, 0.99904),
(277, 96, 3, 'ai', 0.00040, 0.99960),
(278, 97, 1, 'ai', 0.00000, 1.00000),
(279, 97, 2, 'ai', 0.00096, 0.99904),
(280, 97, 3, 'ai', 0.00040, 0.99960),
(281, 98, 1, 'ai', 0.00000, 1.00000),
(282, 98, 2, 'ai', 0.00096, 0.99904),
(283, 98, 3, 'ai', 0.00040, 0.99960),
(284, 99, 1, 'ai', 0.00000, 1.00000),
(285, 99, 2, 'ai', 0.00096, 0.99904),
(286, 99, 3, 'ai', 0.00040, 0.99960),
(287, 100, 1, 'human', 0.70176, 0.29824),
(288, 100, 2, 'ai', 0.46451, 0.53549),
(289, 100, 3, 'human', 0.98995, 0.01005),
(290, 101, 1, 'human', 0.98583, 0.01417),
(291, 101, 2, 'human', 0.94839, 0.05161),
(292, 101, 3, 'human', 0.95858, 0.04142),
(293, 102, 1, 'human', 0.98583, 0.01417),
(294, 102, 2, 'human', 0.94839, 0.05161),
(295, 102, 3, 'human', 0.95858, 0.04142),
(296, 103, 1, 'human', 0.65052, 0.34948),
(297, 103, 2, 'ai', 0.00802, 0.99198),
(298, 103, 3, 'human', 0.97678, 0.02322),
(299, 104, 1, 'ai', 0.39909, 0.60091),
(300, 104, 2, 'ai', 0.41561, 0.58439),
(301, 104, 3, 'human', 0.99572, 0.00428),
(302, 105, 1, 'ai', 0.37482, 0.62518),
(303, 105, 2, 'human', 0.67982, 0.32018),
(304, 105, 3, 'human', 0.97693, 0.02307),
(305, 106, 1, 'ai', 0.10819, 0.89181),
(306, 106, 2, 'ai', 0.00904, 0.99096),
(307, 106, 3, 'ai', 0.26407, 0.73593),
(308, 107, 1, 'ai', 0.06501, 0.93499),
(309, 107, 2, 'ai', 0.00322, 0.99678),
(310, 107, 3, 'ai', 0.10239, 0.89761),
(311, 108, 1, 'human', 0.59228, 0.40772),
(312, 108, 2, 'human', 0.69730, 0.30270),
(313, 108, 3, 'human', 0.91656, 0.08344),
(314, 109, 1, 'ai', 0.37482, 0.62518),
(315, 109, 2, 'human', 0.67982, 0.32018),
(316, 109, 3, 'human', 0.97693, 0.02307),
(317, 110, 1, 'human', 0.99020, 0.00980),
(318, 110, 2, 'human', 0.99895, 0.00105),
(319, 110, 3, 'human', 0.98945, 0.01055),
(320, 111, 1, 'human', 0.99868, 0.00132),
(321, 111, 2, 'human', 0.99999, 0.00001),
(322, 111, 3, 'human', 0.93391, 0.06609),
(323, 112, 1, 'ai', 0.00726, 0.99274),
(324, 112, 2, 'ai', 0.00000, 1.00000),
(325, 112, 3, 'ai', 0.00019, 0.99981),
(326, 113, 1, 'human', 0.94282, 0.05718),
(327, 113, 2, 'human', 1.00000, 0.00000),
(328, 113, 3, 'ai', 0.08404, 0.91596),
(329, 114, 1, 'human', 0.93964, 0.06036),
(330, 114, 2, 'human', 1.00000, 0.00000),
(331, 114, 3, 'human', 0.97662, 0.02338),
(332, 115, 1, 'human', 0.94844, 0.05156),
(333, 115, 2, 'human', 0.94387, 0.05613),
(334, 115, 3, 'ai', 0.09074, 0.90926),
(335, 116, 1, 'ai', 0.03979, 0.96021),
(336, 116, 2, 'ai', 0.00004, 0.99996),
(337, 116, 3, 'ai', 0.00240, 0.99760),
(338, 117, 1, 'human', 0.57247, 0.42753),
(339, 117, 2, 'ai', 0.30075, 0.69925),
(340, 117, 3, 'human', 0.92157, 0.07843),
(341, 118, 1, 'human', 0.57247, 0.42753),
(342, 118, 2, 'ai', 0.30075, 0.69925),
(343, 119, 1, 'human', 0.77296, 0.22704),
(344, 119, 2, 'ai', 0.38116, 0.61884),
(345, 120, 1, 'ai', 0.00232, 0.99768),
(346, 120, 2, 'human', 0.77949, 0.22051),
(347, 121, 1, 'ai', 0.39318, 0.60682),
(348, 121, 2, 'human', 0.65685, 0.34315),
(349, 122, 1, 'ai', 0.39318, 0.60682),
(350, 122, 2, 'human', 0.65685, 0.34315),
(351, 123, 1, 'ai', 0.39318, 0.60682),
(352, 123, 3, 'ai', 0.39670, 0.60330),
(353, 124, 1, 'ai', 0.00232, 0.99768),
(354, 124, 3, 'human', 0.61034, 0.38966),
(355, 125, 1, 'ai', 0.00063, 0.99937),
(356, 125, 3, 'ai', 0.49012, 0.50988),
(357, 126, 1, 'human', 0.77296, 0.22704),
(358, 126, 3, 'human', 0.74785, 0.25215),
(359, 127, 2, 'ai', 0.38116, 0.61884),
(360, 127, 3, 'human', 0.74785, 0.25215),
(361, 128, 1, 'human', 0.59535, 0.40465),
(362, 128, 2, 'human', 0.77322, 0.22678),
(363, 128, 3, 'human', 0.67047, 0.32953),
(364, 129, 1, 'ai', 0.00510, 0.99490),
(365, 129, 2, 'ai', 0.00066, 0.99934),
(366, 129, 3, 'ai', 0.14170, 0.85830),
(367, 130, 1, 'ai', 0.17575, 0.82425),
(368, 130, 2, 'ai', 0.04751, 0.95249),
(369, 130, 3, 'ai', 0.33890, 0.66110),
(370, 131, 1, 'human', 0.62266, 0.37734),
(371, 131, 2, 'ai', 0.11255, 0.88745),
(372, 131, 3, 'human', 0.75667, 0.24333),
(373, 132, 1, 'ai', 0.01208, 0.98792),
(374, 132, 2, 'human', 0.98569, 0.01431),
(375, 132, 3, 'human', 0.80632, 0.19368),
(376, 133, 1, 'human', 0.76007, 0.23993),
(377, 133, 2, 'human', 0.62627, 0.37373),
(378, 133, 3, 'human', 0.79423, 0.20577),
(379, 134, 1, 'human', 0.99985, 0.00015),
(380, 134, 2, 'human', 0.99841, 0.00159),
(381, 134, 3, 'human', 0.73147, 0.26853),
(382, 135, 1, 'human', 0.95881, 0.04119),
(383, 135, 2, 'human', 0.99921, 0.00079),
(384, 135, 3, 'human', 0.75419, 0.24581),
(385, 136, 1, 'ai', 0.00003, 0.99997),
(386, 136, 2, 'ai', 0.00002, 0.99998),
(387, 136, 3, 'ai', 0.00783, 0.99217),
(388, 137, 1, 'ai', 0.01208, 0.98792),
(389, 137, 2, 'human', 0.98569, 0.01431),
(390, 138, 1, 'human', 0.76007, 0.23993),
(391, 138, 2, 'human', 0.62627, 0.37373),
(392, 139, 1, 'human', 0.96095, 0.03905),
(393, 139, 2, 'human', 0.94630, 0.05370),
(394, 140, 1, 'ai', 0.22118, 0.77882),
(395, 140, 2, 'human', 0.99962, 0.00038),
(396, 141, 1, 'ai', 0.00005, 0.99995),
(397, 141, 2, 'ai', 0.00244, 0.99756),
(398, 142, 1, 'ai', 0.01208, 0.98792),
(399, 142, 2, 'human', 0.98569, 0.01431),
(400, 142, 3, 'human', 0.80632, 0.19368),
(401, 143, 1, 'ai', 0.01208, 0.98792),
(402, 143, 2, 'human', 0.98569, 0.01431),
(403, 143, 3, 'human', 0.80632, 0.19368),
(404, 144, 1, 'human', 0.76007, 0.23993),
(405, 144, 2, 'human', 0.62627, 0.37373),
(406, 144, 3, 'human', 0.79423, 0.20577),
(407, 145, 1, 'ai', 0.00005, 0.99995),
(408, 145, 2, 'ai', 0.00088, 0.99912),
(409, 145, 3, 'ai', 0.00753, 0.99247),
(410, 146, 1, 'ai', 0.20874, 0.79126),
(411, 146, 2, 'human', 0.99534, 0.00466),
(412, 146, 3, 'human', 0.97718, 0.02282),
(413, 147, 1, 'human', 0.67555, 0.32445),
(414, 147, 2, 'human', 0.99832, 0.00168),
(415, 147, 3, 'human', 0.73483, 0.26517),
(416, 148, 1, 'ai', 0.04832, 0.95168),
(417, 148, 2, 'human', 0.89228, 0.10772),
(418, 148, 3, 'human', 0.85693, 0.14307),
(419, 149, 1, 'ai', 0.00000, 1.00000),
(420, 149, 2, 'ai', 0.00010, 0.99990),
(421, 149, 3, 'ai', 0.00768, 0.99232),
(422, 150, 1, 'ai', 0.00000, 1.00000),
(423, 150, 2, 'ai', 0.00010, 0.99990),
(424, 150, 3, 'ai', 0.00768, 0.99232),
(425, 151, 1, 'ai', 0.00000, 1.00000),
(426, 151, 2, 'ai', 0.00010, 0.99990),
(427, 151, 3, 'ai', 0.00768, 0.99232),
(428, 152, 1, 'ai', 0.01208, 0.98792),
(429, 152, 2, 'human', 0.98569, 0.01431),
(430, 152, 3, 'human', 0.80632, 0.19368),
(434, 154, 1, 'ai', 0.00000, 1.00000),
(435, 154, 2, 'ai', 0.00010, 0.99990),
(436, 154, 3, 'ai', 0.00768, 0.99232),
(437, 155, 1, 'ai', 0.00000, 1.00000),
(438, 155, 2, 'ai', 0.00010, 0.99990),
(439, 155, 3, 'ai', 0.00768, 0.99232),
(440, 156, 1, 'ai', 0.00000, 1.00000),
(441, 156, 2, 'ai', 0.10942, 0.89058),
(442, 156, 3, 'ai', 0.12760, 0.87240),
(443, 157, 1, 'ai', 0.00005, 0.99995),
(444, 157, 2, 'ai', 0.00088, 0.99912),
(445, 157, 3, 'ai', 0.00753, 0.99247),
(446, 158, 1, 'ai', 0.00197, 0.99803),
(447, 158, 2, 'ai', 0.00259, 0.99741),
(448, 158, 3, 'ai', 0.01588, 0.98412),
(449, 159, 1, 'ai', 0.00007, 0.99993),
(450, 159, 2, 'ai', 0.00020, 0.99980),
(451, 159, 3, 'ai', 0.01198, 0.98802),
(452, 160, 1, 'ai', 0.00160, 0.99840),
(453, 160, 2, 'ai', 0.00334, 0.99666),
(454, 160, 3, 'ai', 0.00900, 0.99100),
(455, 161, 1, 'ai', 0.00002, 0.99998),
(456, 161, 2, 'ai', 0.00083, 0.99917),
(457, 161, 3, 'ai', 0.01467, 0.98533),
(458, 162, 1, 'ai', 0.00000, 1.00000),
(459, 162, 2, 'ai', 0.00000, 1.00000),
(460, 162, 3, 'ai', 0.00103, 0.99897),
(461, 163, 1, 'ai', 0.00160, 0.99840),
(462, 163, 2, 'ai', 0.00334, 0.99666),
(463, 163, 3, 'ai', 0.00900, 0.99100),
(464, 164, 1, 'ai', 0.00005, 0.99995),
(465, 164, 2, 'ai', 0.00088, 0.99912),
(466, 164, 3, 'ai', 0.00753, 0.99247),
(467, 165, 1, 'ai', 0.00008, 0.99992),
(468, 165, 2, 'ai', 0.00705, 0.99295),
(469, 165, 3, 'ai', 0.02668, 0.97332);

-- --------------------------------------------------------

--
-- Struktur dari tabel `models`
--

CREATE TABLE `models` (
  `id` bigint UNSIGNED NOT NULL,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `architecture` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `checkpoint_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `weight` decimal(5,4) NOT NULL DEFAULT '0.3333',
  `is_active` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1 = aktif, 0 = nonaktif',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `models`
--

INSERT INTO `models` (`id`, `code`, `name`, `architecture`, `checkpoint_path`, `weight`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'resnet50', 'ResNet-50', 'ResNet-50 (CNN)', 'C:\\laragon\\www\\fanart-classifier\\model/resnet50_best.pth', 0.3333, 1, '2026-11-24 10:08:37', '2026-12-27 07:41:29'),
(2, 'efficientnet_b3', 'EfficientNet-B3', 'EfficientNet-B3 (CNN)', 'C:\\laragon\\www\\fanart-classifier\\model/efficientnet_b3_best.pth', 0.3333, 1, '2026-11-24 10:08:37', '2026-12-27 07:41:35'),
(3, 'vit_b16', 'ViT-B/16', 'ViT-B/16 (Vision Transformer)', 'C:\\laragon\\www\\fanart-classifier\\model/vit_b16_best.pth', 0.3334, 1, '2026-11-24 10:08:37', '2026-12-27 07:41:46');

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id` bigint UNSIGNED NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('admin','user') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'user',
  `is_active` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1 = aktif, 0 = nonaktif',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id`, `name`, `username`, `password`, `role`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'muhammad luqman', 'LastCode', '$2y$12$3Cxlyda1EahEPClqsWZfCuOZLWwvkqUYNuO6t7T4HpWTVh/E6p04q', 'admin', 1, '2026-11-25 09:29:11', '2026-11-29 05:41:07'),
(4, 'admin1', 'adminutama', '$2y$12$8uRc.Vv6OvkRav1VxjEEx.mciu9IIhXW1SIrSV2xegBb4fDIfngVW', 'admin', 1, '2026-11-25 09:38:11', '2026-11-25 09:38:26'),
(5, 'admin2', 'adminsecond', '$2y$12$dWyYfmMlJ3XrgPfesYWCFOudA2Mvwu2UAssRBYPXfLS6VCAa0sVBa', 'user', 1, '2026-11-25 09:39:16', '2026-11-25 09:39:16'),
(6, 'nurmah lestari', 'uma123', '$2y$12$WL3gXPJBPvbBm5pHTxc.7uuSgBMG6/SUYtzsEPj8BGSmvqZxB1Hom', 'user', 1, '2026-11-25 09:42:56', '2026-11-25 09:42:56');

--
-- Indeks untuk tabel yang dibuang
--

--
-- Indeks untuk tabel `classifications`
--
ALTER TABLE `classifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_classifications_user_id` (`user_id`);

--
-- Indeks untuk tabel `classification_details`
--
ALTER TABLE `classification_details`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_details_classification_id` (`classification_id`),
  ADD KEY `idx_details_model_id` (`model_id`);

--
-- Indeks untuk tabel `models`
--
ALTER TABLE `models`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `classifications`
--
ALTER TABLE `classifications`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=166;

--
-- AUTO_INCREMENT untuk tabel `classification_details`
--
ALTER TABLE `classification_details`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=470;

--
-- AUTO_INCREMENT untuk tabel `models`
--
ALTER TABLE `models`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `classifications`
--
ALTER TABLE `classifications`
  ADD CONSTRAINT `fk_classifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `classification_details`
--
ALTER TABLE `classification_details`
  ADD CONSTRAINT `fk_details_classification` FOREIGN KEY (`classification_id`) REFERENCES `classifications` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_details_model` FOREIGN KEY (`model_id`) REFERENCES `models` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
