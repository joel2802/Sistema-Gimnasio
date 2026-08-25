-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1
-- Tiempo de generación: 25-08-2026 a las 21:16:07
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
-- Base de datos: `gimnasio`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `categorias`
--

CREATE TABLE `categorias` (
  `id` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `descripcion` varchar(255) DEFAULT NULL,
  `estado` enum('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `categorias`
--

INSERT INTO `categorias` (`id`, `nombre`, `descripcion`, `estado`, `fecha_registro`) VALUES
(1, 'hadas', 'ninguna', 'Inactivo', '2026-08-03 04:01:24'),
(2, 'hada', NULL, 'Activo', '2026-08-03 04:10:59'),
(4, 'Suplementos', NULL, 'Activo', '2026-08-03 04:15:48'),
(5, 'Accesorios', NULL, 'Activo', '2026-08-03 04:16:13');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `clases_actividades`
--

CREATE TABLE `clases_actividades` (
  `id` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `categoria` varchar(60) NOT NULL,
  `duracion_minutos` int(11) NOT NULL DEFAULT 60,
  `capacidad_maxima` int(11) NOT NULL DEFAULT 20,
  `nivel` enum('Basico','Intermedio','Avanzado','Todos') NOT NULL DEFAULT 'Todos',
  `entrenador_id` int(11) DEFAULT NULL,
  `costo_extra` decimal(10,2) DEFAULT 0.00,
  `foto` varchar(255) DEFAULT NULL,
  `estado` enum('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
  `fecha_registro` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `clases_actividades`
--

INSERT INTO `clases_actividades` (`id`, `nombre`, `descripcion`, `categoria`, `duracion_minutos`, `capacidad_maxima`, `nivel`, `entrenador_id`, `costo_extra`, `foto`, `estado`, `fecha_registro`) VALUES
(1, 'zumba', '', 'Cardio', 60, 10, 'Basico', 3, 0.00, NULL, 'Activo', '2026-08-22 11:44:22');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `clientes`
--

CREATE TABLE `clientes` (
  `id` int(11) NOT NULL,
  `cedula` varchar(20) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `apellido` varchar(100) NOT NULL,
  `sexo` enum('Masculino','Femenino') NOT NULL DEFAULT 'Masculino',
  `celular` varchar(20) NOT NULL,
  `correo` varchar(150) DEFAULT NULL,
  `nacimiento` date NOT NULL,
  `estado` enum('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
  `foto` varchar(255) DEFAULT NULL,
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `clientes`
--

INSERT INTO `clientes` (`id`, `cedula`, `nombre`, `apellido`, `sexo`, `celular`, `correo`, `nacimiento`, `estado`, `foto`, `fecha_registro`) VALUES
(1, '12309875', 'joel', 'peralta', 'Masculino', '8097437661', 'joel123@gmail.com', '2010-02-18', 'Activo', NULL, '2026-07-20 08:23:26'),
(2, '000-45545-33444', 'emmanuel', 'grullon', 'Masculino', '829255489', 'emmanuekgrullon123@gmail.com', '2005-02-17', 'Activo', NULL, '2026-07-20 08:27:02'),
(3, 'trhyt', 'ghrgh', 'tyey', 'Masculino', 'rytryetytr', 'fdfhfdh@gmail.com', '2026-07-15', 'Activo', NULL, '2026-07-20 08:29:15'),
(4, '0225255445', 'luissss', 'angell', 'Masculino', '8545516565', 'luis@gmail.com', '2005-06-24', 'Inactivo', 'cliente_6a64da433d363.jpg', '2026-07-20 08:38:37'),
(5, '402-4711787-8', 'Emmanuel', 'Grullon', 'Masculino', '809-452-1885', 'grullonennmanuel@gamil.com', '2005-10-19', 'Inactivo', 'cliente_6a6a6ec559f88.jpg', '2026-07-21 23:10:04'),
(9, '13354123346', 'rosa', 'jaquez', 'Femenino', '283659784', 'rosa@gmail.com', '2026-07-16', 'Activo', 'cliente_6a64dbe940cdc.jpg', '2026-07-22 01:11:40'),
(11, '12345678', 'wilmerr nada', 'olivossp', 'Masculino', '809492658', 'wilmerolivo@gmail.comm', '2006-02-25', 'Activo', 'cliente_6a64d9c43ec6e.png', '2026-07-25 05:59:03'),
(13, '6789556566868', 'hada', 'angel', 'Femenino', '334546567577', 'joel@123.com', '2026-07-26', 'Activo', 'cliente_6a6a6ed5b3395.jpg', '2026-07-27 09:38:18'),
(15, '2165156418484', 'hadaaa', 'angelllll', 'Femenino', '8545516565', 'joel@123.commmm', '2026-08-01', 'Activo', NULL, '2026-07-27 09:46:47'),
(16, '40213223343', 'armando', 'diaz', 'Masculino', '8095788301', 'armandodiaz@gmail.com', '2005-02-12', 'Activo', NULL, '2026-08-12 23:26:22'),
(17, '2435435656665', 'endy', 'nada', 'Masculino', '897346652523', 'endy@gmail.com', '2025-12-14', 'Activo', NULL, '2026-08-14 06:51:59'),
(18, '4456657657576', 'nati', 'peralta', 'Femenino', '213565789787', 'nati@gmail.com', '2026-08-22', 'Activo', NULL, '2026-08-14 06:58:03'),
(19, '8734873568734', 'domingo', 'brisita', 'Masculino', '324325465656', 'domingo@gmail.com', '2026-08-15', 'Activo', NULL, '2026-08-14 20:44:41'),
(20, '3425435345435', 'jeremi', 'espinal', 'Masculino', '224354354356', 'jeremy@gmail.com', '2026-08-15', 'Activo', NULL, '2026-08-14 20:59:12');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `cobros`
--

CREATE TABLE `cobros` (
  `id` int(11) NOT NULL,
  `id_servicio` int(11) NOT NULL,
  `id_cliente` int(11) NOT NULL,
  `id_plan` int(11) NOT NULL,
  `fecha_cobro` date NOT NULL,
  `metodo_pago` enum('Efectivo','Tarjeta','Transferencia') NOT NULL,
  `monto` decimal(10,2) NOT NULL,
  `periodo_inicio` date NOT NULL,
  `periodo_fin` date NOT NULL,
  `usuario` varchar(100) NOT NULL,
  `estado` enum('Aceptado','Anulado') NOT NULL DEFAULT 'Aceptado',
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `cobros`
--

INSERT INTO `cobros` (`id`, `id_servicio`, `id_cliente`, `id_plan`, `fecha_cobro`, `metodo_pago`, `monto`, `periodo_inicio`, `periodo_fin`, `usuario`, `estado`, `fecha_registro`) VALUES
(1, 11, 11, 2, '2026-08-14', 'Efectivo', 300.00, '2026-10-12', '2026-11-12', 'admin', 'Aceptado', '2026-08-14 06:14:04'),
(2, 4, 2, 1, '2026-08-14', 'Efectivo', 100.01, '2026-09-12', '2026-10-12', 'admin', 'Aceptado', '2026-08-14 06:44:44'),
(3, 13, 17, 2, '2026-08-14', 'Efectivo', 300.00, '2026-09-14', '2026-10-14', 'admin', 'Aceptado', '2026-08-14 06:52:49'),
(4, 15, 19, 1, '2026-08-14', 'Efectivo', 30.00, '2026-09-14', '2026-10-14', 'admin', 'Aceptado', '2026-08-14 20:49:39'),
(5, 15, 19, 1, '2026-08-14', 'Efectivo', 100.01, '2026-10-14', '2026-11-14', 'admin', 'Aceptado', '2026-08-14 20:50:14'),
(6, 16, 20, 1, '2026-08-14', 'Efectivo', 10.00, '2026-08-14', '2026-09-14', 'admin', 'Aceptado', '2026-08-14 21:00:32'),
(7, 16, 20, 1, '2026-08-14', 'Efectivo', 10.00, '2026-08-14', '2026-09-14', 'admin', 'Aceptado', '2026-08-14 21:15:23'),
(8, 16, 20, 1, '2026-08-14', 'Efectivo', 10.00, '2026-08-14', '2026-09-14', 'admin', 'Aceptado', '2026-08-14 21:23:18'),
(9, 16, 20, 1, '2026-08-14', 'Efectivo', 10.00, '2026-08-14', '2026-09-14', 'admin', 'Aceptado', '2026-08-14 21:24:09'),
(10, 16, 20, 1, '2026-08-14', 'Efectivo', 30.00, '2026-09-14', '2026-10-14', 'admin', 'Aceptado', '2026-08-14 23:01:24'),
(11, 16, 20, 1, '2026-08-14', 'Efectivo', 10.00, '2026-10-14', '2026-11-14', 'admin', 'Aceptado', '2026-08-14 23:01:52'),
(12, 16, 20, 1, '2026-08-14', 'Efectivo', 1.00, '2026-11-14', '2026-12-14', 'admin', 'Aceptado', '2026-08-14 23:14:34'),
(13, 16, 20, 1, '2026-08-14', 'Transferencia', 2.01, '2026-12-14', '2027-01-14', 'admin', 'Aceptado', '2026-08-14 23:14:47'),
(14, 16, 20, 1, '2026-08-14', 'Efectivo', 1.00, '2027-01-14', '2027-02-14', 'admin', 'Aceptado', '2026-08-14 23:16:03'),
(15, 16, 20, 1, '2026-08-14', 'Efectivo', 1.00, '2027-02-14', '2027-03-14', 'admin', 'Aceptado', '2026-08-14 23:19:44'),
(16, 16, 20, 1, '2026-08-14', 'Efectivo', 1.00, '2027-03-14', '2027-04-14', 'admin', 'Aceptado', '2026-08-14 23:20:00'),
(17, 16, 20, 1, '2026-08-14', 'Efectivo', 1.00, '2027-04-14', '2027-05-14', 'admin', 'Aceptado', '2026-08-14 23:28:57'),
(18, 16, 20, 1, '2026-08-14', 'Efectivo', 1.00, '2027-05-14', '2027-06-14', 'admin', 'Aceptado', '2026-08-14 23:32:32'),
(19, 16, 20, 1, '2026-08-14', 'Efectivo', 1.00, '2027-06-14', '2027-07-14', 'admin', 'Aceptado', '2026-08-14 23:34:26'),
(20, 16, 20, 1, '2026-08-14', 'Efectivo', 1.00, '2027-07-14', '2027-08-14', 'admin', 'Aceptado', '2026-08-14 23:34:44'),
(21, 16, 20, 1, '2026-08-14', 'Efectivo', 1.00, '2027-08-14', '2027-09-14', 'admin', 'Aceptado', '2026-08-14 23:35:05'),
(22, 16, 20, 1, '2026-08-14', 'Efectivo', 1.00, '2027-09-14', '2027-10-14', 'admin', 'Aceptado', '2026-08-14 23:48:02'),
(23, 16, 20, 1, '2026-08-14', 'Efectivo', 1.00, '2027-10-14', '2027-11-14', 'admin', 'Aceptado', '2026-08-14 23:53:31'),
(24, 16, 20, 1, '2026-08-14', 'Efectivo', 1.00, '2027-11-14', '2027-12-14', 'admin', 'Aceptado', '2026-08-14 23:56:48'),
(25, 16, 20, 1, '2026-08-15', 'Efectivo', 1.00, '2027-12-14', '2028-01-14', 'admin', 'Aceptado', '2026-08-15 00:01:57'),
(26, 16, 20, 1, '2026-08-15', 'Efectivo', 1.00, '2026-08-14', '2026-09-14', 'admin', 'Aceptado', '2026-08-15 00:10:31'),
(27, 7, 2, 1, '2026-08-15', 'Efectivo', 100.01, '2026-11-03', '2026-12-03', 'admin', 'Aceptado', '2026-08-15 00:19:33'),
(28, 16, 20, 1, '2026-08-15', 'Efectivo', 4.00, '2026-08-14', '2026-09-14', 'admin', 'Aceptado', '2026-08-15 00:23:33'),
(29, 16, 20, 1, '2026-08-15', 'Efectivo', 100.01, '2028-01-14', '2028-02-14', 'admin', 'Aceptado', '2026-08-15 07:22:14'),
(30, 15, 19, 1, '2026-08-15', 'Efectivo', 100.01, '2026-09-14', '2026-10-14', 'admin', 'Aceptado', '2026-08-15 07:23:02'),
(31, 15, 19, 1, '2026-08-15', 'Efectivo', 100.01, '2026-10-14', '2026-11-14', 'admin', 'Aceptado', '2026-08-15 07:23:47'),
(32, 14, 18, 1, '2026-08-15', 'Efectivo', 100.01, '2026-09-14', '2026-10-14', 'admin', 'Aceptado', '2026-08-15 07:30:49'),
(33, 16, 20, 1, '2026-08-15', 'Efectivo', 100.01, '2028-02-14', '2028-03-14', 'admin', 'Aceptado', '2026-08-15 07:35:57'),
(34, 15, 19, 1, '2026-08-15', 'Efectivo', 100.01, '2026-11-14', '2026-12-14', 'admin', 'Aceptado', '2026-08-15 07:49:15'),
(35, 16, 20, 1, '2026-08-15', 'Efectivo', 100.01, '2028-03-14', '2028-04-14', 'admin', 'Aceptado', '2026-08-15 07:49:49'),
(36, 7, 2, 1, '2026-08-15', 'Efectivo', 100.01, '2026-12-03', '2027-02-03', 'admin', 'Aceptado', '2026-08-15 07:53:52'),
(37, 13, 17, 2, '2026-08-15', 'Efectivo', 300.00, '2026-10-14', '2026-11-14', 'admin', 'Aceptado', '2026-08-15 07:54:48'),
(38, 16, 20, 1, '2026-08-15', 'Efectivo', 100.01, '2028-04-14', '2028-05-14', 'admin', 'Aceptado', '2026-08-15 07:59:49'),
(39, 16, 20, 1, '2026-08-15', 'Efectivo', 100.01, '2028-05-14', '2028-06-14', 'admin', 'Aceptado', '2026-08-15 08:00:18'),
(40, 16, 20, 1, '2026-08-15', 'Efectivo', 100.01, '2028-06-14', '2028-07-14', 'admin', 'Aceptado', '2026-08-15 08:00:42'),
(41, 16, 20, 1, '2026-08-15', 'Efectivo', 100.01, '2028-07-14', '2028-08-14', 'admin', 'Aceptado', '2026-08-15 08:02:02'),
(42, 15, 19, 1, '2026-08-15', 'Efectivo', 100.01, '2026-12-14', '2027-01-14', 'admin', 'Aceptado', '2026-08-15 08:08:27'),
(43, 15, 19, 1, '2026-08-15', 'Efectivo', 100.01, '2027-01-14', '2027-02-14', 'admin', 'Aceptado', '2026-08-15 08:08:52'),
(44, 15, 19, 1, '2026-08-15', 'Efectivo', 100.01, '2027-02-14', '2027-03-14', 'admin', 'Aceptado', '2026-08-15 08:09:12'),
(45, 16, 20, 1, '2026-08-15', 'Efectivo', 100.01, '2028-08-14', '2028-09-14', 'admin', 'Aceptado', '2026-08-15 08:15:41'),
(46, 16, 20, 1, '2026-08-15', 'Efectivo', 100.01, '2028-09-14', '2028-10-14', 'admin', 'Aceptado', '2026-08-15 08:19:12'),
(47, 16, 20, 1, '2026-08-15', 'Efectivo', 200.00, '2028-10-14', '2028-12-14', 'admin', 'Aceptado', '2026-08-15 08:19:28'),
(48, 16, 20, 1, '2026-08-15', 'Efectivo', 100.01, '2028-12-14', '2029-01-14', 'admin', 'Aceptado', '2026-08-15 08:20:02'),
(49, 16, 20, 1, '2026-08-15', 'Efectivo', 200.00, '2029-01-14', '2029-03-14', 'admin', 'Aceptado', '2026-08-15 08:20:34'),
(50, 16, 20, 1, '2026-08-15', 'Efectivo', 100.01, '2029-03-14', '2029-04-14', 'admin', 'Aceptado', '2026-08-15 08:21:38'),
(51, 14, 18, 1, '2026-08-15', 'Efectivo', 300.00, '2026-10-14', '2027-01-14', 'admin', 'Aceptado', '2026-08-15 08:22:25'),
(52, 16, 20, 1, '2026-08-15', 'Efectivo', 100.00, '2026-09-15', '2026-10-15', 'admin', 'Aceptado', '2026-08-15 08:33:48'),
(53, 16, 20, 1, '2026-08-15', 'Transferencia', 20.00, '2026-09-15', '2026-10-15', 'admin', 'Aceptado', '2026-08-15 08:37:05'),
(54, 16, 20, 1, '2026-08-15', 'Efectivo', 20.00, '2026-09-15', '2026-10-15', 'admin', 'Aceptado', '2026-08-15 08:40:07'),
(55, 16, 20, 1, '2026-08-15', 'Efectivo', 10.00, '2026-08-15', '2026-09-15', 'admin', 'Aceptado', '2026-08-15 08:51:22'),
(56, 16, 20, 1, '2026-08-15', 'Efectivo', 10.00, '2026-08-15', '2026-09-15', 'admin', 'Aceptado', '2026-08-15 09:08:32'),
(57, 16, 20, 1, '2026-08-15', 'Efectivo', 80.01, '2026-08-15', '2026-09-15', 'admin', 'Aceptado', '2026-08-15 09:11:38'),
(58, 16, 20, 1, '2026-08-15', 'Efectivo', 100.01, '2026-07-15', '2026-08-07', 'admin', 'Aceptado', '2026-08-15 09:11:44'),
(59, 16, 20, 1, '2026-08-15', 'Efectivo', 10.00, '2026-07-15', '2026-08-07', 'admin', 'Aceptado', '2026-08-15 09:20:15'),
(60, 16, 20, 1, '2026-08-15', 'Efectivo', 10.00, '2026-07-15', '2026-08-07', 'admin', 'Aceptado', '2026-08-15 09:28:56'),
(61, 16, 20, 1, '2026-08-15', 'Efectivo', 1.00, '2026-07-15', '2026-08-07', 'admin', 'Aceptado', '2026-08-15 09:29:37'),
(62, 16, 20, 1, '2026-08-15', 'Efectivo', 79.01, '2026-07-15', '2026-08-07', 'admin', 'Aceptado', '2026-08-15 09:34:09'),
(63, 16, 20, 1, '2026-08-15', 'Tarjeta', 20.00, '2026-08-15', '2026-09-15', 'admin', 'Aceptado', '2026-08-15 09:45:32'),
(64, 16, 20, 1, '2026-08-15', 'Efectivo', 10.00, '2026-08-15', '2026-09-15', 'admin', 'Aceptado', '2026-08-15 15:25:46'),
(65, 17, 1, 1, '2026-08-18', 'Efectivo', 20.00, '2026-08-16', '2026-10-16', 'admin', 'Aceptado', '2026-08-18 09:15:42'),
(66, 17, 1, 1, '2026-08-25', 'Efectivo', 10.00, '2026-08-16', '2026-10-16', 'admin', 'Aceptado', '2026-08-25 09:10:48');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `compras`
--

CREATE TABLE `compras` (
  `id` int(11) NOT NULL,
  `id_proveedor` int(11) NOT NULL,
  `comprobante` varchar(20) NOT NULL,
  `tipo_pago` varchar(20) NOT NULL,
  `fecha` date NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `estado` varchar(20) NOT NULL DEFAULT 'Aceptado',
  `fecha_reg` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `compras`
--

INSERT INTO `compras` (`id`, `id_proveedor`, `comprobante`, `tipo_pago`, `fecha`, `total`, `estado`, `fecha_reg`) VALUES
(1, 1, 'Ticket', 'Efectivo', '2026-08-20', 400.00, 'Aceptado', '2026-08-20 00:13:41'),
(2, 1, 'Ticket', 'Tarjeta', '2026-08-20', 700.00, 'Aceptado', '2026-08-20 00:27:46'),
(3, 1, 'Ticket', 'Efectivo', '2026-08-20', 108.00, 'Aceptado', '2026-08-20 02:07:08'),
(4, 1, 'Ticket', 'Tarjeta', '2026-08-20', 10.00, 'Aceptado', '2026-08-20 02:14:57'),
(5, 1, 'Ticket', 'Tarjeta', '2026-08-25', 100.00, 'Aceptado', '2026-08-24 20:15:10');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `compra_detalle`
--

CREATE TABLE `compra_detalle` (
  `id` int(11) NOT NULL,
  `id_compra` int(11) NOT NULL,
  `id_producto` int(11) NOT NULL,
  `nombre_producto` varchar(150) NOT NULL,
  `precio_unitario` decimal(10,2) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `subtotal` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `compra_detalle`
--

INSERT INTO `compra_detalle` (`id`, `id_compra`, `id_producto`, `nombre_producto`, `precio_unitario`, `cantidad`, `subtotal`) VALUES
(1, 1, 4, 'agua', 100.00, 4, 400.00),
(2, 2, 3, 'Guantes', 100.00, 7, 700.00),
(3, 3, 4, 'agua', 100.00, 1, 100.00),
(4, 3, 2, 'Producto01', 3.00, 1, 3.00),
(5, 3, 1, 'Producto03', 5.00, 1, 5.00),
(6, 4, 4, 'agua', 10.00, 1, 10.00),
(7, 5, 4, 'agua', 100.00, 1, 100.00);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `cuentas_por_cobrar`
--

CREATE TABLE `cuentas_por_cobrar` (
  `id` int(11) NOT NULL,
  `id_servicio` int(11) NOT NULL,
  `id_cliente` int(11) NOT NULL,
  `id_plan` int(11) NOT NULL,
  `monto_total` decimal(10,2) NOT NULL,
  `monto_pagado` decimal(10,2) NOT NULL DEFAULT 0.00,
  `saldo_pendiente` decimal(10,2) NOT NULL,
  `periodo_inicio` date NOT NULL,
  `periodo_fin` date NOT NULL,
  `fecha_limite` date DEFAULT NULL,
  `observaciones` varchar(255) DEFAULT NULL,
  `estado` enum('Pendiente','Vencida','Pagada') NOT NULL DEFAULT 'Pendiente',
  `usuario` varchar(100) NOT NULL,
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `cuentas_por_cobrar`
--

INSERT INTO `cuentas_por_cobrar` (`id`, `id_servicio`, `id_cliente`, `id_plan`, `monto_total`, `monto_pagado`, `saldo_pendiente`, `periodo_inicio`, `periodo_fin`, `fecha_limite`, `observaciones`, `estado`, `usuario`, `fecha_registro`) VALUES
(1, 7, 2, 1, 100.02, 100.02, 0.00, '2026-09-03', '2026-10-03', '2026-08-15', '', 'Pagada', 'admin', '2026-08-14 06:05:37'),
(2, 1, 2, 1, 100.01, 100.01, 0.00, '2026-10-31', '2026-12-01', '2026-08-15', '', 'Pagada', 'admin', '2026-08-14 06:09:37'),
(3, 12, 16, 1, 100.01, 100.01, 0.00, '2026-08-14', '2026-09-14', NULL, NULL, 'Pagada', 'admin', '2026-08-14 06:45:28'),
(4, 13, 17, 2, 300.00, 300.00, 0.00, '2026-08-14', '2026-09-14', NULL, NULL, 'Pagada', 'admin', '2026-08-14 06:52:28'),
(5, 14, 18, 1, 300.00, 300.00, 0.00, '2026-10-14', '2027-01-14', NULL, NULL, 'Pagada', 'admin', '2026-08-14 06:58:27'),
(6, 15, 19, 1, 100.01, 100.01, 0.00, '2027-02-14', '2027-03-14', NULL, NULL, 'Pagada', 'admin', '2026-08-14 20:44:55'),
(7, 16, 20, 1, 100.01, 100.01, 0.00, '2026-08-14', '2026-09-14', NULL, NULL, 'Pagada', 'admin', '2026-08-14 20:59:57'),
(8, 16, 20, 1, 100.01, 100.01, 0.00, '2028-04-14', '2028-05-14', NULL, NULL, 'Pagada', 'admin', '2026-08-15 07:59:49'),
(9, 16, 20, 1, 100.01, 100.01, 0.00, '2028-05-14', '2028-06-14', NULL, NULL, 'Pagada', 'admin', '2026-08-15 08:00:18'),
(10, 16, 20, 1, 100.01, 100.01, 0.00, '2028-06-14', '2028-07-14', NULL, NULL, 'Pagada', 'admin', '2026-08-15 08:00:42'),
(11, 16, 20, 1, 100.01, 100.01, 0.00, '2029-03-14', '2029-04-14', NULL, NULL, 'Pagada', 'admin', '2026-08-15 08:02:02'),
(12, 16, 20, 1, 100.00, 100.00, 0.00, '2026-09-15', '2026-10-15', NULL, NULL, 'Pagada', 'admin', '2026-08-15 08:33:01'),
(13, 16, 20, 1, 20.00, 20.00, 0.00, '2026-09-15', '2026-10-15', NULL, NULL, 'Pagada', 'admin', '2026-08-15 08:36:32'),
(14, 16, 20, 1, 20.00, 20.00, 0.00, '2026-09-15', '2026-10-15', NULL, NULL, 'Pagada', 'admin', '2026-08-15 08:39:42'),
(15, 16, 20, 1, 100.01, 100.01, 0.00, '2026-08-15', '2026-09-15', NULL, NULL, 'Pagada', 'admin', '2026-08-15 08:46:47'),
(16, 16, 20, 1, 100.01, 100.01, 0.00, '2026-07-15', '2026-08-07', NULL, NULL, 'Pagada', 'admin', '2026-08-15 09:09:52'),
(17, 16, 20, 1, 100.01, 100.01, 0.00, '2026-07-15', '2026-08-07', NULL, NULL, 'Pagada', 'admin', '2026-08-15 09:19:27'),
(18, 16, 20, 1, 100.01, 30.00, 70.01, '2026-08-15', '2026-09-15', NULL, NULL, '', 'admin', '2026-08-15 09:34:38'),
(19, 17, 1, 1, 100.01, 30.00, 70.01, '2026-08-16', '2026-10-16', NULL, NULL, '', 'admin', '2026-08-16 00:16:27');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `cxc_pagos`
--

CREATE TABLE `cxc_pagos` (
  `id` int(11) NOT NULL,
  `id_cuenta` int(11) NOT NULL,
  `monto_pago` decimal(10,2) NOT NULL,
  `metodo_pago` enum('Efectivo','Tarjeta','Transferencia') NOT NULL,
  `fecha_pago` date NOT NULL,
  `usuario` varchar(100) NOT NULL,
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `cxc_pagos`
--

INSERT INTO `cxc_pagos` (`id`, `id_cuenta`, `monto_pago`, `metodo_pago`, `fecha_pago`, `usuario`, `fecha_registro`) VALUES
(1, 1, 50.00, 'Efectivo', '2026-08-14', 'admin', '2026-08-14 06:05:37'),
(2, 2, 100.01, 'Efectivo', '2026-08-14', 'admin', '2026-08-14 06:10:20'),
(3, 1, 40.02, 'Efectivo', '2026-08-14', 'admin', '2026-08-14 06:11:19'),
(4, 1, 10.00, 'Efectivo', '2026-08-14', 'admin', '2026-08-14 06:44:55'),
(5, 6, 20.00, 'Efectivo', '2026-08-14', 'admin', '2026-08-14 20:46:21');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `entrenadores`
--

CREATE TABLE `entrenadores` (
  `id` int(11) NOT NULL,
  `cedula` varchar(20) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `apellido` varchar(100) NOT NULL,
  `sexo` enum('Masculino','Femenino') NOT NULL,
  `celular` varchar(20) NOT NULL,
  `correo` varchar(150) DEFAULT NULL,
  `nacimiento` date NOT NULL,
  `especialidad` varchar(100) NOT NULL,
  `fecha_contratacion` date NOT NULL,
  `horario` enum('Mañana','Tarde','Noche') NOT NULL,
  `estado` enum('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
  `foto` varchar(255) DEFAULT NULL,
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `entrenadores`
--

INSERT INTO `entrenadores` (`id`, `cedula`, `nombre`, `apellido`, `sexo`, `celular`, `correo`, `nacimiento`, `especialidad`, `fecha_contratacion`, `horario`, `estado`, `foto`, `fecha_registro`) VALUES
(1, '4554646666644', 'wilsn', 'hgrth', 'Masculino', '547656765767', 'nada@123.com', '2026-07-09', 'Cardio', '2026-07-08', 'Mañana', 'Activo', NULL, '2026-07-27 08:56:54'),
(2, '12345678', 'wilmerr na', 'angel', 'Masculino', '8545516565', 'grullonennmanuel@gamil.com', '2026-07-10', 'Yoga', '2026-07-30', 'Tarde', 'Activo', NULL, '2026-07-27 09:40:12'),
(3, '03600042463', 'hadass', 'peraltaa', 'Masculino', '809-452-1885', 'hada@gmail.com', '2026-07-03', 'Yoga', '2026-07-17', 'Tarde', 'Activo', 'entrenador_6a67289a1fa45.jpg', '2026-07-27 09:41:55');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `horarios_clases`
--

CREATE TABLE `horarios_clases` (
  `id` int(11) NOT NULL,
  `clase_id` int(11) NOT NULL,
  `entrenador_id` int(11) DEFAULT NULL,
  `dia_semana` enum('Lunes','Martes','Miercoles','Jueves','Viernes','Sabado','Domingo') NOT NULL,
  `hora_inicio` time NOT NULL,
  `hora_fin` time NOT NULL,
  `aula` varchar(60) DEFAULT NULL,
  `cupos_disponibles` int(11) NOT NULL DEFAULT 0,
  `estado` enum('Activo','Inactivo','Cancelado') NOT NULL DEFAULT 'Activo',
  `fecha_registro` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `horarios_clases`
--

INSERT INTO `horarios_clases` (`id`, `clase_id`, `entrenador_id`, `dia_semana`, `hora_inicio`, `hora_fin`, `aula`, `cupos_disponibles`, `estado`, `fecha_registro`) VALUES
(1, 1, 3, 'Lunes', '03:46:00', '11:48:00', 'hyuuyi', 20, 'Activo', '2026-08-22 11:49:00');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `planes`
--

CREATE TABLE `planes` (
  `id` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `descripcion` varchar(255) DEFAULT NULL,
  `precio` decimal(10,2) NOT NULL,
  `estado` varchar(20) NOT NULL DEFAULT 'Activo',
  `foto` varchar(255) DEFAULT NULL,
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `planes`
--

INSERT INTO `planes` (`id`, `nombre`, `descripcion`, `precio`, `estado`, `foto`, `fecha_registro`) VALUES
(1, 'plan basico', 'nada', 100.01, 'Activo', 'plan_6a6ac848bbb0b.jpg', '2026-07-30 03:43:04'),
(2, 'plan estandar', 'nada', 300.00, 'Activo', NULL, '2026-07-30 20:23:31');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `productos`
--

CREATE TABLE `productos` (
  `id` int(11) NOT NULL,
  `codigo` varchar(50) NOT NULL,
  `nombre` varchar(150) NOT NULL,
  `categoria` varchar(100) NOT NULL,
  `stock` int(11) NOT NULL DEFAULT 0,
  `precio` decimal(10,2) NOT NULL,
  `vencimiento` date DEFAULT NULL,
  `estado` enum('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
  `foto` varchar(255) DEFAULT NULL,
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `productos`
--

INSERT INTO `productos` (`id`, `codigo`, `nombre`, `categoria`, `stock`, `precio`, `vencimiento`, `estado`, `foto`, `fecha_registro`) VALUES
(1, 'PROD-0001', 'Producto03', 'Accesorios', 41, 5.00, NULL, 'Activo', 'producto_6a6cfb6b910ce.png', '2026-07-31 19:18:41'),
(2, 'PROD-0002', 'Producto01', 'Suplementos', 25, 3.00, '2026-10-10', 'Activo', 'producto_6a6cfb2570dcf.png', '2026-07-31 19:18:41'),
(3, 'PROD-0003', 'Guantes', 'Suplementos', 14, 200.00, NULL, 'Activo', 'producto_6a6d0cfbbc320.png', '2026-07-31 20:59:13'),
(4, 'PROD-0005', 'agua', 'Suplementos', 15, 100.00, NULL, 'Activo', 'producto_6a7c019079383.webp', '2026-08-08 16:10:30');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `proveedores`
--

CREATE TABLE `proveedores` (
  `id` int(11) NOT NULL,
  `rnc` varchar(20) NOT NULL,
  `nombre_empresa` varchar(150) NOT NULL,
  `categoria` varchar(50) NOT NULL,
  `contacto` varchar(100) NOT NULL,
  `telefono` varchar(20) NOT NULL,
  `correo` varchar(150) DEFAULT NULL,
  `direccion` varchar(255) DEFAULT NULL,
  `estado` enum('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
  `foto` varchar(255) DEFAULT NULL,
  `fecha_registro` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `proveedores`
--

INSERT INTO `proveedores` (`id`, `rnc`, `nombre_empresa`, `categoria`, `contacto`, `telefono`, `correo`, `direccion`, `estado`, `foto`, `fecha_registro`) VALUES
(1, '55645656767', 'nadies', 'Accesorios', 'joel', '8097437661', NULL, NULL, 'Activo', 'proveedor_6a702a3bae460.png', '2026-08-03 01:41:48');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `reservas_clases`
--

CREATE TABLE `reservas_clases` (
  `id` int(11) NOT NULL,
  `cliente_id` int(11) NOT NULL,
  `horario_id` int(11) NOT NULL,
  `fecha_reserva` date NOT NULL COMMENT 'Fecha en que el cliente asistira',
  `estado` enum('Pendiente','Confirmada','Cancelada','Asistio','No_Asistio') NOT NULL DEFAULT 'Pendiente',
  `observaciones` text DEFAULT NULL,
  `fecha_registro` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Reservas de clientes a horarios de clases';

--
-- Volcado de datos para la tabla `reservas_clases`
--

INSERT INTO `reservas_clases` (`id`, `cliente_id`, `horario_id`, `fecha_reserva`, `estado`, `observaciones`, `fecha_registro`, `fecha_actualizacion`) VALUES
(1, 16, 1, '2026-08-24', 'Asistio', '', '2026-08-24 02:01:03', '2026-08-24 15:21:36'),
(2, 19, 1, '2026-08-24', 'Confirmada', '', '2026-08-24 15:27:12', '2026-08-24 15:28:25');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `servicios`
--

CREATE TABLE `servicios` (
  `id` int(11) NOT NULL,
  `id_plan` int(11) NOT NULL,
  `id_cliente` int(11) NOT NULL,
  `fecha_inicio` date NOT NULL,
  `fecha_vencimiento` date NOT NULL,
  `metodo_pago` varchar(50) NOT NULL,
  `cancelo` decimal(10,2) NOT NULL DEFAULT 0.00,
  `estado` enum('Activo','Inactivo','Vencido') NOT NULL DEFAULT 'Activo',
  `foto` varchar(255) DEFAULT NULL,
  `fecha_registro` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `servicios`
--

INSERT INTO `servicios` (`id`, `id_plan`, `id_cliente`, `fecha_inicio`, `fecha_vencimiento`, `metodo_pago`, `cancelo`, `estado`, `foto`, `fecha_registro`) VALUES
(1, 1, 2, '2026-12-01', '2027-01-01', 'Efectivo', 0.00, 'Activo', NULL, '2026-07-30 13:20:25'),
(2, 2, 13, '2026-08-13', '2026-09-12', 'Efectivo', 300.00, 'Activo', NULL, '2026-07-30 13:32:23'),
(3, 2, 5, '2026-07-30', '2026-08-14', 'Tarjeta', 300.00, 'Inactivo', NULL, '2026-07-30 13:33:01'),
(4, 1, 2, '2026-09-12', '2026-10-12', 'Efectivo', 0.00, 'Activo', NULL, '2026-07-30 19:36:12'),
(5, 1, 2, '2026-08-13', '2026-09-12', 'Efectivo', 100.01, 'Activo', NULL, '2026-07-30 19:37:07'),
(6, 1, 3, '2026-09-13', '2026-10-12', 'Tarjeta', 100.01, 'Activo', NULL, '2026-07-31 14:18:07'),
(7, 1, 2, '2026-12-03', '2027-02-03', 'Efectivo', 0.00, 'Activo', NULL, '2026-08-03 00:35:13'),
(8, 1, 5, '2026-08-04', '2026-09-05', 'Efectivo', 100.01, 'Inactivo', NULL, '2026-08-04 19:35:36'),
(9, 1, 9, '2026-09-09', '2026-10-08', 'Transferencia', 700.01, 'Activo', NULL, '2026-08-08 09:55:49'),
(10, 1, 9, '2026-08-12', '2026-09-11', 'Efectivo', 100.01, 'Activo', NULL, '2026-08-12 19:42:23'),
(11, 2, 11, '2026-10-12', '2026-11-12', 'Efectivo', 0.00, 'Activo', NULL, '2026-08-13 16:26:14'),
(12, 1, 16, '2026-08-14', '2026-09-14', 'Efectivo', 100.01, 'Activo', NULL, '2026-08-14 02:45:28'),
(13, 2, 17, '2026-10-14', '2026-11-14', 'Tarjeta', 0.00, 'Activo', NULL, '2026-08-14 02:52:28'),
(14, 1, 18, '2026-10-14', '2027-01-14', 'Transferencia', 0.00, 'Activo', NULL, '2026-08-14 02:58:27'),
(15, 1, 19, '2027-02-14', '2027-03-14', 'Efectivo', 0.00, 'Activo', NULL, '2026-08-14 16:44:55'),
(16, 1, 20, '2026-08-15', '2026-09-15', 'Efectivo', 0.00, 'Activo', NULL, '2026-08-14 16:59:57'),
(17, 1, 1, '2026-08-16', '2026-10-16', 'Transferencia', 0.00, 'Activo', NULL, '2026-08-15 20:16:27');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `usuarios`
--

CREATE TABLE `usuarios` (
  `id_usuario` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `apellido` varchar(100) NOT NULL,
  `usuario` varchar(50) NOT NULL,
  `correo` varchar(150) DEFAULT NULL,
  `contraseña` varchar(255) NOT NULL,
  `rol` enum('Administrador','Recepcionista') NOT NULL,
  `estado` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `usuarios`
--

INSERT INTO `usuarios` (`id_usuario`, `nombre`, `apellido`, `usuario`, `correo`, `contraseña`, `rol`, `estado`) VALUES
(1, 'Joel', 'Peralta', 'admin', NULL, '$2y$10$8oV7L495VdMNegFdp6jDM.jmOUBjiKPmtkNjRug6IIhx5X9kr.3hC', 'Administrador', 1),
(2, 'hada', 'peralta', 'hadita', 'hada@gmail.com', '$2y$10$mixi..fXPi5p8jHEtxYR.O85iQBN/IHrgS28YXHtnDPgDXHM9ul5K', 'Recepcionista', 1),
(3, 'Luis Angel', 'Diaz', 'luis', 'luis123@gmail.com', '$2y$10$LHXwqfjf74.m7/sxTQDVaeekj4nd2I.bDTNBGDD2BsZ5zUOpGgJsO', 'Administrador', 1),
(4, 'emmanuel', 'Grullon', 'emmanuel', 'grullonennmanuel@gamil.com', '$2y$10$49LNHmnUERbRg28Dfyb6C.H75bUeixV8OzD7LSZJCInzpnBvMmgtm', 'Administrador', 1);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `ventas`
--

CREATE TABLE `ventas` (
  `id` int(11) NOT NULL,
  `id_cliente` int(11) NOT NULL,
  `comprobante` varchar(20) NOT NULL,
  `tipo_pago` varchar(30) NOT NULL,
  `fecha` date NOT NULL,
  `total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `estado` varchar(20) NOT NULL DEFAULT 'Aceptado',
  `fecha_registro` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `ventas`
--

INSERT INTO `ventas` (`id`, `id_cliente`, `comprobante`, `tipo_pago`, `fecha`, `total`, `estado`, `fecha_registro`) VALUES
(1, 2, 'Ticket', 'Efectivo', '2026-08-08', 200.00, 'Anulado', '2026-08-08 11:53:30'),
(2, 15, 'Boleta', 'Tarjeta', '2026-08-08', 208.00, 'Aceptado', '2026-08-08 11:59:28'),
(3, 15, 'Ticket', 'Transferencia', '2026-08-08', 211.00, 'Aceptado', '2026-08-08 12:01:26'),
(4, 11, 'Ticket', 'Tarjeta', '2026-08-08', 3.00, 'Aceptado', '2026-08-08 12:05:42'),
(5, 2, 'Ticket', 'Tarjeta', '2026-08-08', 500.00, 'Aceptado', '2026-08-08 12:11:07'),
(6, 2, 'Ticket', 'Efectivo', '2026-08-12', 308.00, 'Aceptado', '2026-08-11 20:52:13'),
(7, 3, 'Ticket', 'Tarjeta', '2026-08-11', 300.00, 'Aceptado', '2026-08-11 21:02:25'),
(8, 15, 'Ticket', 'Efectivo', '2026-08-12', 200.00, 'Aceptado', '2026-08-12 01:29:33'),
(9, 9, 'Ticket', 'Efectivo', '2026-08-12', 100.00, 'Aceptado', '2026-08-12 01:30:06'),
(10, 3, 'Factura', 'Efectivo', '2026-08-12', 308.00, 'Aceptado', '2026-08-12 01:42:55'),
(11, 2, 'Ticket', 'Efectivo', '2026-08-12', 100.00, 'Aceptado', '2026-08-12 01:53:37'),
(12, 2, 'Ticket', 'Efectivo', '2026-08-12', 508.00, 'Aceptado', '2026-08-12 16:08:46'),
(13, 2, 'Factura', 'Tarjeta', '2026-08-12', 700.00, 'Aceptado', '2026-08-12 16:13:12'),
(14, 16, 'Ticket', 'Efectivo', '2026-08-15', 100.00, 'Aceptado', '2026-08-14 20:16:21'),
(15, 17, 'Ticket', 'Tarjeta', '2026-08-15', 105.00, 'Anulado', '2026-08-14 20:17:02'),
(16, 16, 'Ticket', 'Tarjeta', '2026-08-14', 105.00, 'Aceptado', '2026-08-14 20:17:58');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `venta_detalle`
--

CREATE TABLE `venta_detalle` (
  `id` int(11) NOT NULL,
  `id_venta` int(11) NOT NULL,
  `id_producto` int(11) NOT NULL,
  `nombre_producto` varchar(150) NOT NULL,
  `precio_unitario` decimal(10,2) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `subtotal` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `venta_detalle`
--

INSERT INTO `venta_detalle` (`id`, `id_venta`, `id_producto`, `nombre_producto`, `precio_unitario`, `cantidad`, `subtotal`) VALUES
(1, 1, 3, 'Guantes', 200.00, 1, 200.00),
(2, 2, 3, 'Guantes', 200.00, 1, 200.00),
(3, 2, 2, 'Producto01', 3.00, 1, 3.00),
(4, 2, 1, 'Producto03', 5.00, 1, 5.00),
(5, 3, 3, 'Guantes', 200.00, 1, 200.00),
(6, 3, 2, 'Producto01', 3.00, 2, 6.00),
(7, 3, 1, 'Producto03', 5.00, 1, 5.00),
(8, 4, 2, 'Producto01', 3.00, 1, 3.00),
(9, 5, 4, 'agua', 100.00, 5, 500.00),
(10, 6, 3, 'Guantes', 200.00, 1, 200.00),
(11, 6, 4, 'agua', 100.00, 1, 100.00),
(12, 6, 1, 'Producto03', 5.00, 1, 5.00),
(13, 6, 2, 'Producto01', 3.00, 1, 3.00),
(14, 7, 4, 'agua', 100.00, 3, 300.00),
(15, 8, 3, 'Guantes', 200.00, 1, 200.00),
(16, 9, 4, 'agua', 100.00, 1, 100.00),
(17, 10, 4, 'agua', 100.00, 1, 100.00),
(18, 10, 3, 'Guantes', 200.00, 1, 200.00),
(19, 10, 2, 'Producto01', 3.00, 1, 3.00),
(20, 10, 1, 'Producto03', 5.00, 1, 5.00),
(21, 11, 4, 'agua', 100.00, 1, 100.00),
(22, 12, 4, 'agua', 100.00, 1, 100.00),
(23, 12, 3, 'Guantes', 200.00, 2, 400.00),
(24, 12, 2, 'Producto01', 3.00, 1, 3.00),
(25, 12, 1, 'Producto03', 5.00, 1, 5.00),
(26, 13, 4, 'agua', 100.00, 7, 700.00),
(27, 14, 4, 'agua', 100.00, 1, 100.00),
(28, 15, 4, 'agua', 100.00, 1, 100.00),
(29, 15, 1, 'Producto03', 5.00, 1, 5.00),
(30, 16, 4, 'agua', 100.00, 1, 100.00),
(31, 16, 1, 'Producto03', 5.00, 1, 5.00);

-- --------------------------------------------------------

--
-- Estructura Stand-in para la vista `v_reservas_detalle`
-- (Véase abajo para la vista actual)
--
CREATE TABLE `v_reservas_detalle` (
`id` int(11)
,`estado` enum('Pendiente','Confirmada','Cancelada','Asistio','No_Asistio')
,`fecha_reserva` date
,`observaciones` text
,`fecha_registro` datetime
,`fecha_actualizacion` datetime
,`cliente_id` int(11)
,`cliente_cedula` varchar(20)
,`cliente_nombre` varchar(100)
,`cliente_apellido` varchar(100)
,`cliente_celular` varchar(20)
,`cliente_correo` varchar(150)
,`horario_id` int(11)
,`dia_semana` enum('Lunes','Martes','Miercoles','Jueves','Viernes','Sabado','Domingo')
,`hora_inicio` time
,`hora_fin` time
,`aula` varchar(60)
,`cupos_disponibles` int(11)
,`clase_id` int(11)
,`clase_nombre` varchar(100)
,`clase_categoria` varchar(60)
,`clase_nivel` enum('Basico','Intermedio','Avanzado','Todos')
,`duracion_minutos` int(11)
,`costo_extra` decimal(10,2)
,`entrenador_id` int(11)
,`entrenador_nombre` varchar(100)
,`entrenador_apellido` varchar(100)
);

-- --------------------------------------------------------

--
-- Estructura para la vista `v_reservas_detalle`
--
DROP TABLE IF EXISTS `v_reservas_detalle`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_reservas_detalle`  AS SELECT `r`.`id` AS `id`, `r`.`estado` AS `estado`, `r`.`fecha_reserva` AS `fecha_reserva`, `r`.`observaciones` AS `observaciones`, `r`.`fecha_registro` AS `fecha_registro`, `r`.`fecha_actualizacion` AS `fecha_actualizacion`, `c`.`id` AS `cliente_id`, `c`.`cedula` AS `cliente_cedula`, `c`.`nombre` AS `cliente_nombre`, `c`.`apellido` AS `cliente_apellido`, `c`.`celular` AS `cliente_celular`, `c`.`correo` AS `cliente_correo`, `h`.`id` AS `horario_id`, `h`.`dia_semana` AS `dia_semana`, `h`.`hora_inicio` AS `hora_inicio`, `h`.`hora_fin` AS `hora_fin`, `h`.`aula` AS `aula`, `h`.`cupos_disponibles` AS `cupos_disponibles`, `ca`.`id` AS `clase_id`, `ca`.`nombre` AS `clase_nombre`, `ca`.`categoria` AS `clase_categoria`, `ca`.`nivel` AS `clase_nivel`, `ca`.`duracion_minutos` AS `duracion_minutos`, `ca`.`costo_extra` AS `costo_extra`, `e`.`id` AS `entrenador_id`, `e`.`nombre` AS `entrenador_nombre`, `e`.`apellido` AS `entrenador_apellido` FROM ((((`reservas_clases` `r` join `clientes` `c` on(`r`.`cliente_id` = `c`.`id`)) join `horarios_clases` `h` on(`r`.`horario_id` = `h`.`id`)) join `clases_actividades` `ca` on(`h`.`clase_id` = `ca`.`id`)) left join `entrenadores` `e` on(`h`.`entrenador_id` = `e`.`id`)) ;

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `categorias`
--
ALTER TABLE `categorias`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `nombre` (`nombre`);

--
-- Indices de la tabla `clases_actividades`
--
ALTER TABLE `clases_actividades`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_clase_nombre` (`nombre`),
  ADD KEY `idx_clase_estado` (`estado`),
  ADD KEY `idx_clase_entrenador` (`entrenador_id`);

--
-- Indices de la tabla `clientes`
--
ALTER TABLE `clientes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `cedula` (`cedula`);

--
-- Indices de la tabla `cobros`
--
ALTER TABLE `cobros`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_cobros_plan` (`id_plan`),
  ADD KEY `idx_cobros_fecha` (`fecha_cobro`),
  ADD KEY `idx_cobros_cliente` (`id_cliente`),
  ADD KEY `idx_cobros_servicio` (`id_servicio`);

--
-- Indices de la tabla `compras`
--
ALTER TABLE `compras`
  ADD PRIMARY KEY (`id`),
  ADD KEY `id_proveedor` (`id_proveedor`);

--
-- Indices de la tabla `compra_detalle`
--
ALTER TABLE `compra_detalle`
  ADD PRIMARY KEY (`id`),
  ADD KEY `id_compra` (`id_compra`),
  ADD KEY `id_producto` (`id_producto`);

--
-- Indices de la tabla `cuentas_por_cobrar`
--
ALTER TABLE `cuentas_por_cobrar`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_cxc_servicio` (`id_servicio`),
  ADD KEY `fk_cxc_plan` (`id_plan`),
  ADD KEY `idx_cxc_estado` (`estado`),
  ADD KEY `idx_cxc_cliente` (`id_cliente`);

--
-- Indices de la tabla `cxc_pagos`
--
ALTER TABLE `cxc_pagos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_cxc_pagos_cuenta` (`id_cuenta`);

--
-- Indices de la tabla `entrenadores`
--
ALTER TABLE `entrenadores`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `cedula` (`cedula`);

--
-- Indices de la tabla `horarios_clases`
--
ALTER TABLE `horarios_clases`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_horario_aula_dia_hora` (`aula`,`dia_semana`,`hora_inicio`),
  ADD KEY `idx_horario_clase` (`clase_id`),
  ADD KEY `idx_horario_entrenador` (`entrenador_id`),
  ADD KEY `idx_horario_dia` (`dia_semana`),
  ADD KEY `idx_horario_estado` (`estado`);

--
-- Indices de la tabla `planes`
--
ALTER TABLE `planes`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `productos`
--
ALTER TABLE `productos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `codigo` (`codigo`);

--
-- Indices de la tabla `proveedores`
--
ALTER TABLE `proveedores`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_proveedores_rnc` (`rnc`);

--
-- Indices de la tabla `reservas_clases`
--
ALTER TABLE `reservas_clases`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_reserva_unica` (`cliente_id`,`horario_id`,`fecha_reserva`),
  ADD KEY `idx_reserva_cliente` (`cliente_id`),
  ADD KEY `idx_reserva_horario` (`horario_id`),
  ADD KEY `idx_reserva_fecha` (`fecha_reserva`),
  ADD KEY `idx_reserva_estado` (`estado`);

--
-- Indices de la tabla `servicios`
--
ALTER TABLE `servicios`
  ADD PRIMARY KEY (`id`),
  ADD KEY `id_plan` (`id_plan`),
  ADD KEY `id_cliente` (`id_cliente`);

--
-- Indices de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id_usuario`),
  ADD UNIQUE KEY `usuario` (`usuario`);

--
-- Indices de la tabla `ventas`
--
ALTER TABLE `ventas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ventas_fecha` (`fecha`),
  ADD KEY `idx_ventas_estado` (`estado`),
  ADD KEY `idx_ventas_cliente` (`id_cliente`);

--
-- Indices de la tabla `venta_detalle`
--
ALTER TABLE `venta_detalle`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_venta_detalle_venta` (`id_venta`),
  ADD KEY `idx_venta_detalle_producto` (`id_producto`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `categorias`
--
ALTER TABLE `categorias`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT de la tabla `clases_actividades`
--
ALTER TABLE `clases_actividades`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de la tabla `clientes`
--
ALTER TABLE `clientes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT de la tabla `cobros`
--
ALTER TABLE `cobros`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=67;

--
-- AUTO_INCREMENT de la tabla `compras`
--
ALTER TABLE `compras`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT de la tabla `compra_detalle`
--
ALTER TABLE `compra_detalle`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT de la tabla `cuentas_por_cobrar`
--
ALTER TABLE `cuentas_por_cobrar`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT de la tabla `cxc_pagos`
--
ALTER TABLE `cxc_pagos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT de la tabla `entrenadores`
--
ALTER TABLE `entrenadores`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `horarios_clases`
--
ALTER TABLE `horarios_clases`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de la tabla `planes`
--
ALTER TABLE `planes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `productos`
--
ALTER TABLE `productos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT de la tabla `proveedores`
--
ALTER TABLE `proveedores`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de la tabla `reservas_clases`
--
ALTER TABLE `reservas_clases`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `servicios`
--
ALTER TABLE `servicios`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `id_usuario` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT de la tabla `ventas`
--
ALTER TABLE `ventas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT de la tabla `venta_detalle`
--
ALTER TABLE `venta_detalle`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=32;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `clases_actividades`
--
ALTER TABLE `clases_actividades`
  ADD CONSTRAINT `fk_clase_entrenador` FOREIGN KEY (`entrenador_id`) REFERENCES `entrenadores` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Filtros para la tabla `cobros`
--
ALTER TABLE `cobros`
  ADD CONSTRAINT `fk_cobros_cliente` FOREIGN KEY (`id_cliente`) REFERENCES `clientes` (`id`),
  ADD CONSTRAINT `fk_cobros_plan` FOREIGN KEY (`id_plan`) REFERENCES `planes` (`id`),
  ADD CONSTRAINT `fk_cobros_servicio` FOREIGN KEY (`id_servicio`) REFERENCES `servicios` (`id`);

--
-- Filtros para la tabla `compras`
--
ALTER TABLE `compras`
  ADD CONSTRAINT `compras_ibfk_1` FOREIGN KEY (`id_proveedor`) REFERENCES `proveedores` (`id`);

--
-- Filtros para la tabla `compra_detalle`
--
ALTER TABLE `compra_detalle`
  ADD CONSTRAINT `compra_detalle_ibfk_1` FOREIGN KEY (`id_compra`) REFERENCES `compras` (`id`),
  ADD CONSTRAINT `compra_detalle_ibfk_2` FOREIGN KEY (`id_producto`) REFERENCES `productos` (`id`);

--
-- Filtros para la tabla `cuentas_por_cobrar`
--
ALTER TABLE `cuentas_por_cobrar`
  ADD CONSTRAINT `fk_cxc_cliente` FOREIGN KEY (`id_cliente`) REFERENCES `clientes` (`id`),
  ADD CONSTRAINT `fk_cxc_plan` FOREIGN KEY (`id_plan`) REFERENCES `planes` (`id`),
  ADD CONSTRAINT `fk_cxc_servicio` FOREIGN KEY (`id_servicio`) REFERENCES `servicios` (`id`);

--
-- Filtros para la tabla `cxc_pagos`
--
ALTER TABLE `cxc_pagos`
  ADD CONSTRAINT `fk_cxc_pagos_cuenta` FOREIGN KEY (`id_cuenta`) REFERENCES `cuentas_por_cobrar` (`id`);

--
-- Filtros para la tabla `horarios_clases`
--
ALTER TABLE `horarios_clases`
  ADD CONSTRAINT `fk_horario_clase` FOREIGN KEY (`clase_id`) REFERENCES `clases_actividades` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_horario_entrenador` FOREIGN KEY (`entrenador_id`) REFERENCES `entrenadores` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Filtros para la tabla `reservas_clases`
--
ALTER TABLE `reservas_clases`
  ADD CONSTRAINT `fk_reserva_cliente` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_reserva_horario` FOREIGN KEY (`horario_id`) REFERENCES `horarios_clases` (`id`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `servicios`
--
ALTER TABLE `servicios`
  ADD CONSTRAINT `servicios_ibfk_1` FOREIGN KEY (`id_plan`) REFERENCES `planes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `servicios_ibfk_2` FOREIGN KEY (`id_cliente`) REFERENCES `clientes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Filtros para la tabla `ventas`
--
ALTER TABLE `ventas`
  ADD CONSTRAINT `fk_venta_cliente` FOREIGN KEY (`id_cliente`) REFERENCES `clientes` (`id`);

--
-- Filtros para la tabla `venta_detalle`
--
ALTER TABLE `venta_detalle`
  ADD CONSTRAINT `fk_detalle_venta` FOREIGN KEY (`id_venta`) REFERENCES `ventas` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
