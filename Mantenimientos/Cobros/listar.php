<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: ../../login/login.php");
    exit();
}

require_once '../../config/conexion.php';
/** @var mysqli $conexion */

// ============================================
// DATOS DEL NEGOCIO PARA EL TICKET DE COBRO
// ============================================
define('NEGOCIO_NOMBRE', 'MI GIMNASIO');
define('NEGOCIO_RUC', '000-0000000');
define('NEGOCIO_DIRECCION', 'Dirección del gimnasio');
define('NEGOCIO_TELEFONO', '000-000-0000');

// ============================================
// MARCAR AUTOMÁTICAMENTE CXC VENCIDAS
// Toda cuenta Pendiente o Parcial cuya fecha límite (o periodo_fin)
// ya pasó se marca Vencida al cargar la página.
// ============================================
mysqli_query($conexion,
    "UPDATE cuentas_por_cobrar
        SET estado = 'Vencida'
      WHERE estado = 'Pendiente'
        AND COALESCE(NULLIF(fecha_limite,''), periodo_fin) < CURDATE()"
);

// ============================================
// SERVICIOS DISPONIBLES Y SALDOS PENDIENTES
// ============================================
$sql_servicios = "SELECT s.id_servicio, s.fecha_vencimiento, s.estado AS estado_servicio,
                          p.id_plan, p.nombre AS nombre_plan, p.precio,
                          c.id_cliente, pe.nombre AS nombre,
                          CONCAT_WS(' ', pe.apellido_p, pe.apellido_m) AS apellido,
                          c.celular AS telefono_cliente,
                          cxc.id_cuenta_por_cobrar AS id_cxc, 
                          COALESCE(cxc.saldo_pendiente, p.precio) AS saldo_pendiente, 
                          COALESCE(cxc.monto_pagado, 0) AS monto_pagado, 
                          COALESCE(cxc.monto_total, p.precio) AS monto_total, 
                          cxc.estado AS estado_cxc
                   FROM servicios s
                   INNER JOIN planes p ON s.id_plan = p.id_plan
                   INNER JOIN clientes c ON s.id_cliente = c.id_cliente
                   INNER JOIN persona pe ON c.id_persona = pe.id_persona
                   LEFT JOIN cuentas_por_cobrar cxc ON (cxc.id_servicio = s.id_servicio AND cxc.estado IN ('Pendiente', 'Vencida') AND cxc.saldo_pendiente > 0)
                   WHERE c.estado = 'activo'
                   ORDER BY pe.nombre ASC";
$res_servicios = mysqli_query($conexion, $sql_servicios);

$lista_servicios = [];
if ($res_servicios && mysqli_num_rows($res_servicios) > 0) {
    $hoy_lista = date('Y-m-d');
    while ($row = mysqli_fetch_assoc($res_servicios)) {
        // Cobros solo ofrece lo que realmente se puede cobrar:
        //  - servicios con saldo pendiente (cuenta por cobrar abierta), o
        //  - servicios con el periodo ya vencido (hay que cobrar la renovación).
        // Un servicio vigente y ya pagado NO aparece (no hay nada que cobrar).
        $tiene_deuda = !empty($row['id_cxc']) && (float) $row['saldo_pendiente'] > 0;
        $esta_vencido = !empty($row['fecha_vencimiento']) && $row['fecha_vencimiento'] < $hoy_lista;
        if ($tiene_deuda || $esta_vencido) {
            $lista_servicios[] = $row;
        }
    }
}

// ============================================
// RESUMEN: TOTAL COBRADO EN EL MES ACTUAL
// ============================================
$sql_resumen = "SELECT COUNT(*) AS cantidad, COALESCE(SUM(monto), 0) AS total
                 FROM cobros
                 WHERE estado = 'Aceptado' AND MONTH(fecha_cobro) = MONTH(CURDATE()) AND YEAR(fecha_cobro) = YEAR(CURDATE())";
$resumen_mes = mysqli_fetch_assoc(mysqli_query($conexion, $sql_resumen));

// ============================================
// RESUMEN: CUENTAS POR COBRAR
// ============================================
$resumen_cxc = mysqli_fetch_assoc(mysqli_query($conexion,
    "SELECT
        COALESCE(SUM(saldo_pendiente), 0)                                      AS total_pendiente,
        COALESCE(SUM(estado = 'Pendiente'), 0)                                 AS cant_pendiente,
        COALESCE(SUM(estado = 'Vencida'), 0)                                   AS cant_vencida,
        COALESCE(SUM(estado = 'Pagada'), 0)                                    AS cant_pagada
     FROM cuentas_por_cobrar"
));
if (!$resumen_cxc) {
    $resumen_cxc = ['total_pendiente' => 0, 'cant_pendiente' => 0, 'cant_vencida' => 0, 'cant_pagada' => 0];
}

// ============================================
// TODOS LOS COBROS PARA EL HISTORIAL (paginación JS, sin recargar página)
// ============================================
$sql_todos = "SELECT co.fecha_cobro, co.metodo_pago, co.monto, co.usuario,
                     p.nombre AS nombre_plan,
                     CONCAT_WS(' ', pe.nombre, pe.apellido_p, pe.apellido_m) AS nombre_cliente
              FROM cobros co
              INNER JOIN planes p ON co.id_plan = p.id_plan
              INNER JOIN clientes c ON co.id_cliente = c.id_cliente
              INNER JOIN persona pe ON c.id_persona = pe.id_persona
              WHERE co.estado = 'Aceptado'
              ORDER BY co.id_cobro DESC";
$res_todos   = mysqli_query($conexion, $sql_todos);
$todos_cobros = [];
while ($f = mysqli_fetch_assoc($res_todos)) {
    $todos_cobros[] = $f;
}

// ============================================
// PAGINACIÓN DE COBROS (HISTORIAL)
// ============================================
$cobros_por_pagina = 10;
$pagina_actual = isset($_GET['pagina']) ? (int) $_GET['pagina'] : 1;
if ($pagina_actual < 1) $pagina_actual = 1;

$total_cobros = mysqli_fetch_assoc(mysqli_query($conexion, "SELECT COUNT(*) AS total FROM cobros WHERE estado = 'Aceptado'"))['total'];
$total_paginas = max(1, (int) ceil($total_cobros / $cobros_por_pagina));
if ($pagina_actual > $total_paginas) $pagina_actual = $total_paginas;

$offset = ($pagina_actual - 1) * $cobros_por_pagina;

$sql = "SELECT co.*,
               p.nombre AS nombre_plan,
               CONCAT_WS(' ', pe.nombre, pe.apellido_p, pe.apellido_m) AS nombre_cliente,
               c.celular AS telefono_cliente
        FROM cobros co
        INNER JOIN planes p ON co.id_plan = p.id_plan
        INNER JOIN clientes c ON co.id_cliente = c.id_cliente
        INNER JOIN persona pe ON c.id_persona = pe.id_persona
        WHERE co.estado = 'Aceptado'
        ORDER BY co.id_cobro DESC
        LIMIT ? OFFSET ?";

$stmt = mysqli_prepare($conexion, $sql);
mysqli_stmt_bind_param($stmt, "ii", $cobros_por_pagina, $offset);
mysqli_stmt_execute($stmt);
$resultado = mysqli_stmt_get_result($stmt);

$cobros = [];
while ($fila = mysqli_fetch_assoc($resultado)) {
    $cobros[] = $fila;
}

// ============================================
// CUENTAS POR COBRAR CON FILTRO DE ESTADO Y PAGINACIÓN
// ============================================
$filtro_cxc = $_GET['estado_cxc'] ?? 'Todas';
$estados_validos_cxc = ['Todas', 'Pendiente', 'Parcial', 'Vencida', 'Pagada'];
if (!in_array($filtro_cxc, $estados_validos_cxc, true)) {
    $filtro_cxc = 'Todas';
}

$cxc_por_pagina = 10;
$pagina_cxc = isset($_GET['pagina_cxc']) ? (int) $_GET['pagina_cxc'] : 1;
if ($pagina_cxc < 1) $pagina_cxc = 1;

// Estados reales en BD: Pendiente | Vencida | Pagada.
// "Parcial" es solo visual: Pendiente/Vencida con algo ya abonado.
$where_cxc = match ($filtro_cxc) {
    'Pendiente' => "WHERE cxc.estado IN ('Pendiente','Vencida') AND cxc.saldo_pendiente > 0",
    'Parcial'   => "WHERE cxc.estado IN ('Pendiente','Vencida') AND cxc.monto_pagado > 0 AND cxc.saldo_pendiente > 0",
    'Vencida'   => "WHERE cxc.estado = 'Vencida'",
    'Pagada'    => "WHERE cxc.estado = 'Pagada'",
    default     => ""
};

$res_count_cxc = mysqli_query($conexion, "SELECT COUNT(*) AS t FROM cuentas_por_cobrar cxc $where_cxc");
$total_cxc = $res_count_cxc ? (int) mysqli_fetch_assoc($res_count_cxc)['t'] : 0;
$total_paginas_cxc = max(1, (int) ceil($total_cxc / $cxc_por_pagina));
if ($pagina_cxc > $total_paginas_cxc) $pagina_cxc = $total_paginas_cxc;
$offset_cxc = ($pagina_cxc - 1) * $cxc_por_pagina;

$cuentas = [];
$sql_cxc = "SELECT cxc.*,
                   p.nombre AS nombre_plan,
                   CONCAT_WS(' ', pe.nombre, pe.apellido_p, pe.apellido_m) AS nombre_cliente,
                   s.fecha_vencimiento AS servicio_vencimiento,
                   COALESCE(cxc.fecha_limite, cxc.periodo_fin) AS fecha_vencimiento_real,
                   CASE WHEN cxc.estado = 'Pendiente' AND cxc.monto_pagado > 0 AND cxc.saldo_pendiente > 0
                        THEN 'Parcial' ELSE cxc.estado END AS estado_real
            FROM cuentas_por_cobrar cxc
            INNER JOIN planes p    ON cxc.id_plan    = p.id_plan
            INNER JOIN clientes c  ON cxc.id_cliente = c.id_cliente
            INNER JOIN persona pe  ON c.id_persona   = pe.id_persona
            LEFT JOIN servicios s  ON cxc.id_servicio = s.id_servicio
            $where_cxc
            ORDER BY FIELD(cxc.estado, 'Vencida', 'Pendiente', 'Pagada'), cxc.fecha_registro DESC
            LIMIT $cxc_por_pagina OFFSET $offset_cxc";
$res_cxc = mysqli_query($conexion, $sql_cxc);
if ($res_cxc) {
    while ($fila = mysqli_fetch_assoc($res_cxc)) {
        $cuentas[] = $fila;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Cobros - Mi Gimnasio</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
    <style>
        .badge-plan { background-color: #2f6fed; color: #fff; padding: 4px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: bold; }
        .tarjetas-resumen { display: flex; gap: 16px; margin-bottom: 18px; }
        .tarjeta-resumen { flex: 1; background: #fff; border-radius: 8px; padding: 16px 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.12); }
        .tarjeta-resumen .etiqueta { font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; color: #888; display: block; margin-bottom: 6px; }
        .tarjeta-resumen .valor { font-size: 22px; font-weight: bold; color: #1a1a2e; }
        .tarjeta-resumen.destacada .valor { color: #1a1a2e; }
        .enlace-reporte { display: inline-block; margin-top: 4px; font-size: 13px; color: #2f6fed; text-decoration: none; font-weight: 600; }
        .enlace-reporte:hover { text-decoration: underline; }
        
        .badge {
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.75rem;
            font-weight: bold;
            display: inline-block;
            text-align: center;
        }
        .badge-vencido  { background-color: #f4b400; color: #fff; }
        .badge-inactivo { background-color: #d9435e; color: #fff; }
        .badge-activo   { background-color: #28a745; color: #fff; }
        .badge-parcial  { background-color: #6f42c1; color: #fff; }

        .info-servicio-seleccionado {
            background: #f8fdfa;
            border-left: 4px solid #28a745;
            border-radius: 6px;
            padding: 12px 14px;
            font-size: 13px;
            margin-top: 10px;
            margin-bottom: 14px;
            display: none;
            line-height: 1.5;
        }
        .info-servicio-seleccionado.visible { display: block; }
        .info-servicio-seleccionado.alerta-cxc {
            background: #fcf2f3;
            border-left: 4px solid #d9435e;
            color: #721c24;
        }
        .info-servicio-seleccionado .titulo-alerta {
            color: #d9435e;
            font-weight: bold;
            margin-bottom: 4px;
            display: block;
        }
        .info-servicio-seleccionado .subtexto {
            color: #999;
            font-size: 11px;
            display: block;
            margin-top: 3px;
        }

        .cxc-filtros-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 15px;
        }
        .btn-tab-filtro {
            background-color: #e9ecef;
            color: #495057;
            border: none;
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
        }
        .btn-tab-filtro:hover {
            background-color: #dde2e6;
        }
        .btn-tab-filtro.activo {
            background-color: #1a1a2e;
            color: #fff;
        }

        .paginacion-contenedor {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 15px;
            padding: 0 5px;
            font-size: 13px;
            color: #666;
        }
        .paginacion-lista {
            display: flex;
            list-style: none;
            gap: 4px;
            margin: 0;
            padding: 0;
            align-items: center;
        }
        .paginacion-lista a, .paginacion-lista span {
            padding: 6px 12px;
            border: 1px solid #dee2e6;
            border-radius: 4px;
            text-decoration: none;
            color: #495057;
            background: #fff;
            font-weight: 500;
        }
        .paginacion-lista a:hover {
            background-color: #e9ecef;
        }
        .paginacion-lista .activo span {
            background-color: #d9435e;
            border-color: #d9435e;
            color: white;
        }
        .paginacion-lista .deshabilitado span {
            color: #6c757d;
            background-color: #fff;
            border-color: #dee2e6;
            cursor: not-allowed;
        }

        .success-animation-container {
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 10px 0 20px 0;
        }
        .checkmark {
            width: 75px;
            height: 75px;
            border-radius: 50%;
            display: block;
            stroke-width: 3;
            stroke: #28a745;
            stroke-miterlimit: 10;
            box-shadow: inset 0px 0px 0px #28a745;
            animation: fill .4s ease-in-out .4s forwards, scale .3s ease-in-out .9s both;
            margin: 0 auto;
        }
        .checkmark-circle {
            stroke-dasharray: 166;
            stroke-dashoffset: 166;
            stroke-width: 3;
            stroke-miterlimit: 10;
            stroke: #28a745;
            fill: none;
            animation: stroke 0.6s cubic-bezier(0.65, 0, 0.45, 1) forwards;
        }
        .checkmark-check {
            transform-origin: 50% 50%;
            stroke-dasharray: 48;
            stroke-dashoffset: 48;
            animation: stroke 0.3s cubic-bezier(0.65, 0, 0.45, 1) 0.8s forwards;
        }
        @keyframes stroke {
            100% { stroke-dashoffset: 0; }
        }
        @keyframes scale {
            0%, 100% { transform: none; }
            50% { transform: scale3d(1.1, 1.1, 1); }
        }
        @keyframes fill {
            100% { box-shadow: inset 0px 0px 0px 40px rgba(40, 167, 69, 0.1); }
        }
    </style>
</head>
<body>

    <div class="layout">

        <!-- SIDEBAR -->
        <aside class="sidebar">
            <div class="logo">
                <img src="../../recursos/imagenes/fondoP.jpeg" alt="Logo Gimnasio">
                <span>MI GIMNASIO</span>
            </div>
            <ul class="menu">
                <li><a href="../../Menu/menu.php"><i data-lucide="layout-dashboard"></i> Panel administrativo</a></li>
                <li><a href="../Ventas/listar.php"><i data-lucide="shopping-cart"></i> Ventas</a></li>
                <li><a href="../Compras/listar.php"><i data-lucide="shopping-bag"></i> Compras</a></li>
                <li><a href="../Cobros/listar.php"><i data-lucide="credit-card"></i> Cobros</a></li>
                <li><a href="../Reservas/listar.php"><i data-lucide="calendar-days"></i> Reservas de Clases</a></li>
                <li><a href="../Entrenamiento/listar.php"><i data-lucide="dumbbell"></i> Entrenamiento Personalizado</a></li>
                <li><a href="../AccesoQR/listar.php"><i data-lucide="scan-qr-code"></i> Acceso con QR</a></li>
                <li><a href="../MantenimientoMaquinas/listar.php"><i data-lucide="wrench"></i> Reparación de Equipos</a></li>

                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        <span class="menu-label"><i data-lucide="folder"></i> Mantenimientos</span>
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../Clientes/listar.php"><i data-lucide="users"></i> Clientes</a></li>
                        <li><a href="../Entrenadores/listar.php"><i data-lucide="user-round"></i> Entrenadores</a></li>
                        <li><a href="../Planes/listar.php"><i data-lucide="clipboard-list"></i> Planes</a></li>
                        <li><a href="../Servicios/listar.php"><i data-lucide="wrench"></i> Servicios</a></li>
                        <li><a href="../Usuarios/listar.php"><i data-lucide="circle-user"></i> Usuarios</a></li>
                        <li><a href="../Productos/listar.php"><i data-lucide="package"></i> Productos</a></li>
                        <li><a href="../Categorias/listar.php"><i data-lucide="layers"></i> Categorías</a></li>
                        <li><a href="../Proveedores/listar.php"><i data-lucide="truck"></i> Proveedores</a></li>
                        <li><a href="../Horarios/listar.php"><i data-lucide="clock"></i> Horarios de Clases</a></li>
                        <li><a href="../Clases/listar.php"><i data-lucide="trophy"></i> Clases y Actividades</a></li>
                        <li><a href="../Maquinas/listar.php"><i data-lucide="cog"></i> Máquinas</a></li>
                    </ul>
                </li>

                <!-- ✅ REPORTES -->
                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        <span class="menu-label"><i data-lucide="trending-up"></i> Reportes</span>
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../../Mantenimientos/Reportes/balance_pendiente.php"><i data-lucide="wallet"></i> Balance Pendiente</a></li>
                        <li><a href="../../Mantenimientos/Reportes/clientes.php"><i data-lucide="users"></i> Clientes</a></li>
                        <li><a href="../../Mantenimientos/Reportes/membresias.php"><i data-lucide="tag"></i> Membresías</a></li>
                        <li><a href="../../Mantenimientos/Reportes/cobros_fecha.php"><i data-lucide="credit-card"></i> Cobros por Fecha</a></li>
                        <li><a href="../../Mantenimientos/Reportes/ventas_fecha.php"><i data-lucide="shopping-cart"></i> Ventas por Fecha</a></li>
                        <li><a href="../../Mantenimientos/Reportes/compras_fecha.php"><i data-lucide="package"></i> Compras por Fecha</a></li>
                        <li><a href="../../Mantenimientos/Reportes/cargos_pendientes.php"><i data-lucide="circle-alert"></i> Cargos Pendientes</a></li>
                        <li><a href="../../Mantenimientos/Reportes/cobros_mes.php"><i data-lucide="chart-no-axes-combined"></i> Cobros por Mes</a></li>
                    </ul>
                </li>

                <!-- ✅ CONSULTAS -->
                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        <span class="menu-label"><i data-lucide="search"></i> Consultas</span>
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../../consultas/ventas.php"><i data-lucide="shopping-cart"></i> Ventas</a></li>
                        <li><a href="../../consultas/cobros.php"><i data-lucide="credit-card"></i> Cobros</a></li>
                        <li><a href="../../consultas/compras.php"><i data-lucide="package"></i> Compras</a></li>
                        <li><a href="../../consultas/membresias.php"><i data-lucide="tag"></i> Membresías</a></li>
                        <li><a href="../../consultas/entrenadores.php"><i data-lucide="dumbbell"></i> Entrenadores</a></li>
                        <li><a href="../../consultas/productos.php"><i data-lucide="store"></i> Productos</a></li>
                        <li><a href="../../consultas/reservas.php"><i data-lucide="calendar-days"></i> Reservas</a></li>
                        <li><a href="../../consultas/clases.php"><i data-lucide="trophy"></i> Clases</a></li>
                        <li><a href="../../consultas/proveedores.php"><i data-lucide="truck"></i> Proveedores</a></li>
                    </ul>
                </li>

                <li><a href="../../login/login.php"><i data-lucide="log-out"></i> Cerrar sesión</a></li>
            </ul>
        </aside>

<!-- Iconos (librería local, funciona sin internet) -->
    <script src="../../recursos/scripts/lucide.min.js"></script>
    <script>lucide.createIcons();</script>

        <!-- CONTENIDO MAIN -->
        <main class="contenido">
            <div class="topbar">
                <h1>Cobros de Membresías</h1>
                <div class="usuario-info">
                    Usuario: <strong><?php echo htmlspecialchars($_SESSION['usuario']); ?></strong>
                </div>
            </div>

            <div class="tabla-clientes">
                <!-- RESUMEN EN TARJETAS -->
                <div class="tarjetas-resumen">
                    <div class="tarjeta-resumen destacada">
                        <span class="etiqueta">Cobrado este mes</span>
                        <span class="valor">RD$ <?php echo number_format((float) $resumen_mes['total'], 2); ?></span>
                        <a href="reporte.php" class="enlace-reporte">Ver reporte de ingresos »</a>
                    </div>
                    <div class="tarjeta-resumen">
                        <span class="etiqueta">Cobros registrados este mes</span>
                        <span class="valor"><?php echo (int) $resumen_mes['cantidad']; ?></span>
                    </div>
                </div>

                <div class="tarjetas-resumen" style="margin-bottom:24px;">
                    <div class="tarjeta-resumen" style="border-left:4px solid #2f6fed;">
                        <span class="etiqueta">Total por cobrar</span>
                        <span class="valor" style="color:#1a1a2e;">RD$ <?php echo number_format((float) $resumen_cxc['total_pendiente'], 2); ?></span>
                    </div>
                    <div class="tarjeta-resumen" style="border-left:4px solid #f4b400;">
                        <span class="etiqueta">Pendientes</span>
                        <span class="valor" style="color:#f4b400;"><?php echo (int) $resumen_cxc['cant_pendiente']; ?></span>
                    </div>
                    <div class="tarjeta-resumen" style="border-left:4px solid #d9435e;">
                        <span class="etiqueta">Vencidas</span>
                        <span class="valor" style="color:#d9435e;"><?php echo (int) $resumen_cxc['cant_vencida']; ?></span>
                    </div>
                    <div class="tarjeta-resumen" style="border-left:4px solid #28a745;">
                        <span class="etiqueta">Pagadas</span>
                        <span class="valor" style="color:#28a745;"><?php echo (int) $resumen_cxc['cant_pagada']; ?></span>
                    </div>
                </div>

                <div class="encabezado-tabla" style="margin-bottom:10px;">
                    <div class="encabezado-texto">
                        <h2>Cuentas por cobrar</h2>
                        <p style="font-size: 13px; color: #666; margin-top: 2px;">Membresías con saldo pendiente. Se generan automáticamente al registrar el servicio.</p>
                    </div>
                    <div style="display:flex; gap:8px;">
                        <button type="button" class="btn-nuevo" style="background:#17a2b8;" onclick="abrirModalHistorial();">
                            📋 Ver historial de cobros
                        </button>
                        <button type="button" class="btn-nuevo" onclick="prepararModalNuevo(); abrirModal();">
                            + Nuevo cobro
                        </button>
                    </div>
                </div>

                <!-- PESTAÑAS DE FILTRADO DE CUENTAS POR COBRAR -->
                <div class="cxc-filtros-tabs">
                    <a href="?estado_cxc=Todas"     class="btn-tab-filtro <?php echo ($filtro_cxc === 'Todas')     ? 'activo' : ''; ?>">Todas</a>
                    <a href="?estado_cxc=Pendiente" class="btn-tab-filtro <?php echo ($filtro_cxc === 'Pendiente') ? 'activo' : ''; ?>">Pendientes</a>
                    <a href="?estado_cxc=Parcial"   class="btn-tab-filtro <?php echo ($filtro_cxc === 'Parcial')   ? 'activo' : ''; ?>">Parciales</a>
                    <a href="?estado_cxc=Vencida"   class="btn-tab-filtro <?php echo ($filtro_cxc === 'Vencida')   ? 'activo' : ''; ?>">Vencidas</a>
                    <a href="?estado_cxc=Pagada"    class="btn-tab-filtro <?php echo ($filtro_cxc === 'Pagada')    ? 'activo' : ''; ?>">Pagadas</a>
                </div>

                <!-- TABLA CUENTAS POR COBRAR -->
                <table class="tabla-estilizada" style="margin-bottom:10px;">
                    <thead>
                        <tr>
                            <th>Cliente</th>
                            <th>Plan</th>
                            <th>Periodo cubierto</th>
                            <th>Total</th>
                            <th>Pagado</th>
                            <th>Saldo pendiente</th>
                            <th>Vence el</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($cuentas)): ?>
                        <tr>
                            <td colspan="9" style="text-align:center; padding:18px; color:#888;">
                                No hay cuentas registradas con este filtro.
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($cuentas as $cta): ?>
                        <tr>
                            <td><?php echo htmlspecialchars(strtolower($cta['nombre_cliente'])); ?></td>
                            <td><span class="badge-plan"><?php echo htmlspecialchars(strtoupper($cta['nombre_plan'])); ?></span></td>
                            <td><?php echo htmlspecialchars($cta['periodo_inicio'] . ' → ' . $cta['periodo_fin']); ?></td>
                            <td>RD$ <?php echo number_format((float) $cta['monto_total'], 2); ?></td>
                            <td>RD$ <?php echo number_format((float) $cta['monto_pagado'], 2); ?></td>
                            <td><strong>RD$ <?php echo number_format((float) $cta['saldo_pendiente'], 2); ?></strong></td>
                            <td><?php echo !empty($cta['fecha_vencimiento_real']) ? htmlspecialchars($cta['fecha_vencimiento_real']) : '—'; ?></td>
                            <td>
                                <?php
                                $estado_actual = $cta['estado_real'];
                                $badge_cxc = match($estado_actual) {
                                    'Pendiente' => 'badge-vencido',
                                    'Parcial'   => 'badge-parcial',
                                    'Vencida'   => 'badge-inactivo',
                                    'Pagada'    => 'badge-activo',
                                    default     => 'badge-vencido'
                                };
                                ?>
                                <span class="badge <?php echo $badge_cxc; ?>"><?php echo htmlspecialchars($estado_actual); ?></span>
                            </td>
                            <td>
                                <?php if ($estado_actual !== 'Pagada'): ?>
                                <a href="#" class="btn-circulo btn-editar" title="Registrar pago"
                                   onclick="seleccionarYModalCobro(<?php echo $cta['id_servicio']; ?>); return false;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                        <line x1="12" y1="1" x2="12" y2="23"/>
                                        <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
                                    </svg>
                                </a>
                                <?php else: ?>
                                <span style="color: #28a745; font-size: 13px; font-weight: 600;">✓ Saldada</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

                <!-- PAGINACIÓN DE CUENTAS POR COBRAR -->
                <div class="paginacion-contenedor" style="margin-bottom:20px;">
                    <div>
                        Página <?php echo $pagina_cxc; ?> de <?php echo max(1, $total_paginas_cxc); ?> (<?php echo $total_cxc; ?> cuentas en total)
                    </div>
                    <ul class="paginacion-lista">
                        <?php if ($pagina_cxc > 1): ?>
                            <li><a href="?estado_cxc=<?php echo $filtro_cxc; ?>&pagina_cxc=<?php echo $pagina_cxc - 1; ?>&pagina=<?php echo $pagina_actual; ?>">&lsaquo; Anterior</a></li>
                        <?php else: ?>
                            <li class="deshabilitado"><span>&lsaquo; Anterior</span></li>
                        <?php endif; ?>

                        <li class="activo"><span><?php echo $pagina_cxc; ?></span></li>

                        <?php if ($pagina_cxc < $total_paginas_cxc): ?>
                            <li><a href="?estado_cxc=<?php echo $filtro_cxc; ?>&pagina_cxc=<?php echo $pagina_cxc + 1; ?>&pagina=<?php echo $pagina_actual; ?>">Siguiente &rsaquo;</a></li>
                        <?php else: ?>
                            <li class="deshabilitado"><span>Siguiente &rsaquo;</span></li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
        </main>
    </div>

    <!-- MODAL REGISTRAR COBRO -->
    <div class="modal-overlay" id="modalServicio" style="display:none;">
        <div class="modal-caja modal-caja-ancha">
            <div class="modal-header">
                <h2>Registrar cobro</h2>
                <span class="modal-cerrar" onclick="cerrarModal()">&times;</span>
            </div>

            <form id="formCobro" action="../../procesos/procesar_cobro.php" method="POST" class="form-modal" onsubmit="return validarClienteCobro();">
                <!-- accion cambia a 'registrar_pago' cuando el cliente tiene CXC pendiente -->
                <input type="hidden" name="accion" id="campoAccion" value="guardar_cobro">
                <!-- id_cuenta se llena solo cuando es un abono a CXC existente -->
                <input type="hidden" name="id_cuenta" id="campoIdCxc" value="">

                <div class="campo">
                    <label>Cliente / Servicio</label>
                    <!-- Buscador visible -->
                    <div style="position:relative;">
                        <input type="text" id="buscadorCliente" autocomplete="off"
                               placeholder="🔍 Buscar por nombre..."
                               style="width:100%; padding:9px 12px; border:1px solid #ccc; border-radius:6px; font-size:14px; box-sizing:border-box;"
                               oninput="escribirBuscadorCliente(this.value)"
                               onfocus="mostrarDropdown()"
                               onblur="setTimeout(ocultarDropdown, 200)">
                        <!-- campo hidden real que se envía al form -->
                        <input type="hidden" name="id_servicio" id="campoServicio" required>
                        <!-- Dropdown resultados -->
                        <div id="dropdownClientes"
                             style="display:none; position:absolute; top:100%; left:0; right:0; max-height:240px;
                                    overflow-y:auto; background:#fff; border:1px solid #ccc; border-top:none;
                                    border-radius:0 0 6px 6px; z-index:9999; box-shadow:0 4px 12px rgba(0,0,0,0.12);">
                        </div>
                    </div>
                    <!-- Select oculto con todos los datos (lo usa el JS) -->
                    <select id="campoServicioData" style="display:none;">
                        <option value="">Seleccione...</option>
                        <?php foreach ($lista_servicios as $sv): 
                            $saldo = (float) $sv['saldo_pendiente'];
                            $tiene_cxc = !empty($sv['id_cxc']);
                            $estado_cxc = $sv['estado_cxc'] ?? '';
                            if (empty($estado_cxc)) $estado_cxc = 'Pendiente';
                            
                            $label_texto = $sv['nombre'] . ' ' . $sv['apellido'] . ' (' . strtolower($sv['nombre_plan']) . ')';
                            if ($tiene_cxc && $saldo > 0) {
                                $icono = ($estado_cxc === 'Vencida') ? '🔴' : '⚠️';
                                $label_texto .= ' ' . $icono . ' Saldo: RD$ ' . number_format($saldo, 2);
                                if ($estado_cxc === 'Vencida') $label_texto .= ' (Vencida)';
                            } else {
                                $label_texto .= ' - RD$ ' . number_format((float)$sv['precio'], 2);
                            }
                        ?>
                            <option value="<?php echo $sv['id_servicio']; ?>"
                                data-id-cxc="<?php echo !empty($sv['id_cxc']) ? $sv['id_cxc'] : ''; ?>"
                                data-precio="<?php echo $sv['precio'] ?? 0; ?>"
                                data-saldo="<?php echo $saldo; ?>"
                                data-pagado="<?php echo $sv['monto_pagado'] ?? 0; ?>"
                                data-total="<?php echo $sv['monto_total'] ?? $sv['precio']; ?>"
                                data-plan="<?php echo htmlspecialchars(strtolower($sv['nombre_plan'])); ?>"
                                data-label="<?php echo htmlspecialchars($label_texto); ?>">
                                <?php echo htmlspecialchars($label_texto); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- CONTENEDOR DE ALERTA -->
                <div id="infoServicioAlert" class="info-servicio-seleccionado"></div>

                <div style="display:flex; gap:12px;">
                    <div class="campo" style="flex:0 0 120px;" id="wrapMeses">
                        <label>Meses a cobrar</label>
                        <input type="number" name="cantidad_meses" id="campoMeses" min="1" max="24" value="1"
                               oninput="recalcularMonto()">
                    </div>
                    <div class="campo" style="flex:1;">
                        <label>Fecha de cobro</label>
                        <input type="date" name="fecha_cobro" id="campoFecha" value="<?php echo date('Y-m-d'); ?>" required
                               oninput="document.getElementById('campoFechaPago').value = this.value">
                        <!-- registrar_pago espera 'fecha_pago'; guardar_cobro espera 'fecha_cobro'. Enviamos ambos. -->
                        <input type="hidden" name="fecha_pago" id="campoFechaPago" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="campo" style="flex:1;">
                        <label>Método de pago</label>
                        <select name="metodo_pago" required>
                            <option value="">Seleccione...</option>
                            <option value="Efectivo" selected>Efectivo</option>
                            <option value="Transferencia">Transferencia</option>
                            <option value="Tarjeta">Tarjeta</option>
                        </select>
                    </div>
                </div>

                <div class="campo">
                    <label>Monto cobrado (RD$)</label>
                    <input type="number" step="0.01" min="0.01" name="monto" id="campoMonto" placeholder="0.00" required
                           oninput="document.getElementById('campoMontoPago').value = this.value">
                    <!-- registrar_pago espera 'monto_pago'; guardar_cobro espera 'monto'. Enviamos ambos. -->
                    <input type="hidden" name="monto_pago" id="campoMontoPago" value="">
                </div>

                <div class="modal-acciones">
                    <button type="button" class="btn-cancelar" onclick="cerrarModal()">Cancelar</button>
                    <button type="submit" class="btn-guardar" id="btnSubmitCobro" style="background:#28a745; color:white;">Registrar cobro</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL HISTORIAL -->
    <div class="modal-overlay" id="modalHistorial" style="display:none;">
        <div class="modal-caja modal-caja-ancha" style="max-height:85vh; overflow-y:auto;">
            <div class="modal-header">
                <h2>Historial de cobros</h2>
                <span class="modal-cerrar" onclick="cerrarModalHistorial()">&times;</span>
            </div>
            <table class="tabla-estilizada" style="margin-bottom:10px;">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Cliente</th>
                        <th>Plan</th>
                        <th>Método</th>
                        <th>Monto</th>
                        <th>Cajero</th>
                    </tr>
                </thead>
                <tbody id="tbodyHistorial">
                    <tr><td colspan="6" style="text-align:center;padding:18px;color:#888;">Cargando...</td></tr>
                </tbody>
            </table>

            <!-- PAGINACIÓN JS DEL HISTORIAL -->
            <div class="paginacion-contenedor" style="margin-top:10px;">
                <div id="infoPaginaHistorial" style="font-size:13px;color:#666;"></div>
                <ul class="paginacion-lista" id="paginacionHistorial"></ul>
            </div>

            <div class="modal-acciones" style="margin-top:20px;">
                <button type="button" class="btn-cancelar" onclick="cerrarModalHistorial()">Cerrar</button>
            </div>
        </div>
    </div>

    <!-- MODAL DE ALERTA PERSONALIZADA ESTILO IMAGEN -->
    <div class="modal-overlay" id="modalAlertaCustom" style="display:none; align-items:center; justify-content:center; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:9999;">
        <div class="modal-caja" style="background:white; padding:35px 25px; border-radius:12px; text-align:center; max-width:380px; width:90%; box-shadow:0 4px 20px rgba(0,0,0,0.15);">
            
            <div id="alertaIconoContainer" style="margin-bottom:20px;">
                <!-- Aquí se inyecta el SVG Animado vía JavaScript, o el de Error -->
            </div>
            
            <h2 id="alertaTitulo" style="margin-bottom:10px; font-size:24px; color:#1a1a2e; font-weight:bold;">¡Listo!</h2>
            <p id="alertaMensaje" style="color:#666; font-size:14px; margin-bottom:25px; line-height:1.5;">Operación realizada correctamente</p>
            <button type="button" onclick="cerrarAlertaCustom()" style="width:100%; background:#5a48ef; color:white; padding:12px; border-radius:8px; font-weight:bold; border:none; cursor:pointer; font-size:15px;">Continuar</button>
        </div>
    </div>

    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const params = new URLSearchParams(window.location.search);
            
            if (params.has('exito')) {
                const exito = params.get('exito');
                let mensaje = 'Operación realizada correctamente';
                
                if (exito === 'cobro_registrado') mensaje = 'Cobro registrado correctamente';
                else if (exito === 'cuenta_creada') mensaje = 'Cuenta por cobrar creada exitosamente';
                else if (exito === 'cuenta_pagada_total') mensaje = 'Pago registrado: Cuenta saldada totalmente';
                else if (exito === 'pago_registrado') mensaje = 'Abono registrado correctamente';
                else if (exito === 'cobro_anulado') mensaje = 'Cobro anulado correctamente';
                
                mostrarAlertaCustom('¡Listo!', mensaje, 'success');
            }
            
            if (params.has('error')) {
                const errorMsg = params.get('error');
                const errores = {
                    sin_saldo:     'Este servicio está al día y no tiene nada pendiente por cobrar.',
                    monto_excede:  'El monto no puede ser mayor que el saldo pendiente.',
                    ya_pagada:     'Esta cuenta ya está pagada.',
                    monto_invalido:'El monto no es válido.'
                };
                mostrarAlertaCustom('¡Atención!', errores[errorMsg] || ('Hubo un error al procesar la solicitud: ' + errorMsg), 'error');
            }
        });

        function mostrarAlertaCustom(titulo, mensaje, tipo) {
            document.getElementById('alertaTitulo').innerText = titulo;
            document.getElementById('alertaMensaje').innerText = mensaje;
            
            const iconoContainer = document.getElementById('alertaIconoContainer');
            
            if (tipo === 'error') {
                document.getElementById('alertaTitulo').style.color = '#d9435e';
                iconoContainer.innerHTML = `
                    <svg width="75" height="75" viewBox="0 0 24 24" fill="none" stroke="#d9435e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin:0 auto; display:block;">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="15" y1="9" x2="9" y2="15"></line>
                        <line x1="9" y1="9" x2="15" y2="15"></line>
                    </svg>
                `;
            } else {
                document.getElementById('alertaTitulo').style.color = '#1a1a2e';
                iconoContainer.innerHTML = `
                    <div class="success-animation-container">
                      <svg class="checkmark" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 52 52">
                        <circle class="checkmark-circle" cx="26" cy="26" r="25" fill="none"/>
                        <path class="checkmark-check" fill="none" d="M14.1 27.2l7.1 7.2 16.7-16.8"/>
                      </svg>
                    </div>
                `;
            }
            
            document.getElementById('modalAlertaCustom').style.display = 'flex';
        }

        function cerrarAlertaCustom() {
            document.getElementById('modalAlertaCustom').style.display = 'none';
            limpiarURL();
        }

        function limpiarURL() {
            const urlLimpia = window.location.protocol + "//" + window.location.host + window.location.pathname;
            window.history.replaceState({path: urlLimpia}, '', urlLimpia);
        }

        function abrirModal() {
            document.getElementById('modalServicio').style.display = 'flex';
        }

        function cerrarModal() {
            document.getElementById('modalServicio').style.display = 'none';
        }

        // ── HISTORIAL DE COBROS — PAGINACIÓN EN CLIENTE ──────────────
        const TODOS_COBROS = <?php echo json_encode($todos_cobros); ?>;
        const HIST_POR_PAG = 10;
        let histPaginaActual = 1;

        function renderHistorial(pagina) {
            histPaginaActual = pagina;
            var total     = TODOS_COBROS.length;
            var totalPags = Math.max(1, Math.ceil(total / HIST_POR_PAG));
            if (pagina < 1) pagina = 1;
            if (pagina > totalPags) pagina = totalPags;

            var inicio = (pagina - 1) * HIST_POR_PAG;
            var slice  = TODOS_COBROS.slice(inicio, inicio + HIST_POR_PAG);

            var tbody = document.getElementById('tbodyHistorial');
            if (slice.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:18px;color:#888;">No hay cobros registrados.</td></tr>';
            } else {
                tbody.innerHTML = slice.map(function(co) {
                    var monto = parseFloat(co.monto || 0).toFixed(2);
                    return '<tr>' +
                        '<td>' + co.fecha_cobro + '</td>' +
                        '<td>' + co.nombre_cliente + '</td>' +
                        '<td><span class="badge-plan">' + co.nombre_plan.toUpperCase() + '</span></td>' +
                        '<td>' + co.metodo_pago + '</td>' +
                        '<td><strong>RD$ ' + monto + '</strong></td>' +
                        '<td>' + co.usuario + '</td>' +
                    '</tr>';
                }).join('');
            }

            // Info de página
            document.getElementById('infoPaginaHistorial').textContent =
                'Página ' + pagina + ' de ' + totalPags + ' (' + total + ' cobros en total)';

            // Paginación
            var ul = document.getElementById('paginacionHistorial');
            ul.innerHTML = '';

            var liPrev = document.createElement('li');
            if (pagina > 1) {
                liPrev.innerHTML = '<a href="#" onclick="renderHistorial(' + (pagina-1) + ');return false;">&lsaquo; Anterior</a>';
            } else {
                liPrev.className = 'deshabilitado';
                liPrev.innerHTML = '<span>&lsaquo; Anterior</span>';
            }
            ul.appendChild(liPrev);

            var liAct = document.createElement('li');
            liAct.className = 'activo';
            liAct.innerHTML = '<span>' + pagina + '</span>';
            ul.appendChild(liAct);

            var liNext = document.createElement('li');
            if (pagina < totalPags) {
                liNext.innerHTML = '<a href="#" onclick="renderHistorial(' + (pagina+1) + ');return false;">Siguiente &rsaquo;</a>';
            } else {
                liNext.className = 'deshabilitado';
                liNext.innerHTML = '<span>Siguiente &rsaquo;</span>';
            }
            ul.appendChild(liNext);
        }

        function abrirModalHistorial() {
            renderHistorial(1);
            document.getElementById('modalHistorial').style.display = 'flex';
        }
        // ─────────────────────────────────────────────────────────────

        function cerrarModalHistorial() {
            document.getElementById('modalHistorial').style.display = 'none';
        }

        function setMonto(valor) {
            var v = parseFloat(valor) || 0;
            document.getElementById('campoMonto').value     = v.toFixed(2);
            document.getElementById('campoMontoPago').value = v.toFixed(2);
        }

        // ── BUSCADOR DE CLIENTES ──────────────────────────────────────
        function filtrarClientes(query) {
            var dropdown = document.getElementById('dropdownClientes');
            var opciones = document.querySelectorAll('#campoServicioData option');
            var q = query.toLowerCase().trim();
            dropdown.innerHTML = '';
            var encontrados = 0;

            opciones.forEach(function(opt) {
                if (!opt.value) return;
                var label = opt.getAttribute('data-label') || opt.textContent;
                if (!q || label.toLowerCase().includes(q)) {
                    var item = document.createElement('div');
                    item.style.cssText = 'padding:10px 14px; cursor:pointer; font-size:13px; border-bottom:1px solid #f0f0f0; transition:background 0.15s;';
                    item.textContent = label;

                    // Color de fondo según estado
                    var tieneSaldo = opt.getAttribute('data-id-cxc') && parseFloat(opt.getAttribute('data-saldo')) > 0;
                    var esVencida  = label.includes('Vencida');
                    if (esVencida)   item.style.background = '#fff5f5';
                    else if (tieneSaldo) item.style.background = '#fffbf0';

                    item.addEventListener('mouseover', function() { this.style.background = esVencida ? '#ffe0e0' : (tieneSaldo ? '#fff3cd' : '#f0f4ff'); });
                    item.addEventListener('mouseout',  function() { this.style.background = esVencida ? '#fff5f5' : (tieneSaldo ? '#fffbf0' : ''); });

                    item.addEventListener('mousedown', function() {
                        seleccionarClienteDesdeDropdown(opt, label);
                    });
                    dropdown.appendChild(item);
                    encontrados++;
                }
            });

            if (encontrados === 0) {
                var sinRes = document.createElement('div');
                sinRes.style.cssText = 'padding:12px 14px; font-size:13px; color:#999;';
                sinRes.textContent = q ? 'No se encontraron clientes.' : 'No hay clientes con cobros pendientes.';
                dropdown.appendChild(sinRes);
            }

            dropdown.style.display = 'block';
        }

        function seleccionarClienteDesdeDropdown(opt, label) {
            document.getElementById('buscadorCliente').value = label;
            document.getElementById('campoServicio').value   = opt.value;
            document.getElementById('dropdownClientes').style.display = 'none';

            // Ya elegido el cliente, el campo se bloquea: solo se cobra.
            // Para cambiar de cliente se cierra el modal y se abre otro cobro.
            bloquearCampoCliente(true);

            // Simular el cambio para actualizarInfoServicio
            // Pasamos el option directamente
            var fakeSelect = { value: opt.value, options: [null], selectedIndex: 0 };
            fakeSelect.options[0] = opt;
            actualizarInfoServicio(fakeSelect);
        }

        function mostrarDropdown() {
            // Si el cliente viene fijo (botón $ de una cuenta), no se abre la lista
            if (document.getElementById('buscadorCliente').readOnly) return;
            filtrarClientes(document.getElementById('buscadorCliente').value);
        }

        // Bloquea / desbloquea el campo Cliente / Servicio.
        // Bloqueado = el cobro es de una cuenta concreta y no se puede cambiar el cliente.
        function bloquearCampoCliente(bloquear) {
            var campo = document.getElementById('buscadorCliente');
            campo.readOnly = bloquear;
            campo.style.background = bloquear ? '#f1f3f5' : '';
            campo.style.cursor     = bloquear ? 'not-allowed' : '';
            campo.tabIndex         = bloquear ? -1 : 0;
            if (bloquear) document.getElementById('dropdownClientes').style.display = 'none';
        }

        // Si se escribe a mano después de elegir un cliente, la elección se anula:
        // hay que volver a elegir de la lista (evita cobrar a otro cliente por error).
        function escribirBuscadorCliente(texto) {
            var oculto = document.getElementById('campoServicio');
            if (oculto.value) {
                oculto.value = '';
                actualizarInfoServicio({ value: '', options: [null], selectedIndex: 0 });
            }
            filtrarClientes(texto);
        }

        function validarClienteCobro() {
            if (!document.getElementById('campoServicio').value) {
                mostrarAlertaCustom('Atención', 'Selecciona un cliente de la lista antes de registrar el cobro.', 'error');
                return false;
            }
            return true;
        }

        function ocultarDropdown() {
            document.getElementById('dropdownClientes').style.display = 'none';
        }
        // ─────────────────────────────────────────────────────────────

        function prepararModalNuevo() {
            bloquearCampoCliente(false);
            document.getElementById('formCobro').reset();
            document.getElementById('buscadorCliente').value  = '';
            document.getElementById('campoServicio').value    = '';
            document.getElementById('dropdownClientes').style.display = 'none';
            document.getElementById('campoIdCxc').value   = '';
            document.getElementById('campoAccion').value  = 'guardar_cobro';
            var hoy = new Date().toISOString().split('T')[0];
            document.getElementById('campoFecha').value     = hoy;
            document.getElementById('campoFechaPago').value = hoy;
            document.getElementById('campoMeses').value   = 1;
            document.getElementById('wrapMeses').style.display = '';
            document.getElementById('campoMonto').removeAttribute('max');
            document.getElementById('campoMontoPago').value = '';
            var alertBox = document.getElementById('infoServicioAlert');
            alertBox.className   = 'info-servicio-seleccionado';
            alertBox.style.display = 'none';
            document.getElementById('btnSubmitCobro').innerText = 'Registrar cobro';
            document.getElementById('btnSubmitCobro').style.background = '#28a745';
        }

        function actualizarInfoServicio(selectEl) {
            var selectedOpt = selectEl.options[selectEl.selectedIndex];
            var alertBox    = document.getElementById('infoServicioAlert');
            var campoMonto  = document.getElementById('campoMonto');
            var campoIdCxc  = document.getElementById('campoIdCxc');
            var campoAccion = document.getElementById('campoAccion');
            var btnSubmit   = document.getElementById('btnSubmitCobro');
            var wrapMeses   = document.getElementById('wrapMeses');

            if (!selectEl.value) {
                alertBox.style.display = 'none';
                campoMonto.value  = '';
                campoIdCxc.value  = '';
                campoAccion.value = 'guardar_cobro';
                wrapMeses.style.display = '';
                btnSubmit.innerText = 'Registrar cobro';
                return;
            }

            var idCxc  = selectedOpt.getAttribute('data-id-cxc');
            var saldo  = parseFloat(selectedOpt.getAttribute('data-saldo'))  || 0;
            var precio = parseFloat(selectedOpt.getAttribute('data-precio')) || 0;
            var pagado = parseFloat(selectedOpt.getAttribute('data-pagado')) || 0;
            var total  = parseFloat(selectedOpt.getAttribute('data-total'))  || precio;
            var plan   = selectedOpt.getAttribute('data-plan');

            // ── MODO ABONO: el cliente tiene CXC abierta (Pendiente / Parcial / Vencida) ──
            // Solo se paga la deuda existente — NO se renueva la membresía.
            if (idCxc && idCxc !== '' && idCxc !== 'null' && idCxc !== 'undefined' && saldo > 0) {

                campoIdCxc.value  = idCxc;
                campoAccion.value = 'registrar_pago';   // ← clave: va a la acción correcta

                // Precargar el saldo pendiente; el cajero puede bajar el monto si abona parcial
                setMonto(saldo);
                campoMonto.max = saldo.toFixed(2);    // no puede pagar más del saldo

                // Ocultar "Meses a cobrar" porque no se renueva nada
                wrapMeses.style.display = 'none';
                document.getElementById('campoMeses').value = 1; // reset silencioso

                alertBox.className = 'info-servicio-seleccionado alerta-cxc visible';
                alertBox.innerHTML =
                    '<span class="titulo-alerta">⚠️ Este cliente tiene saldo pendiente de su membresía.</span>' +
                    'Plan: <strong>' + plan.toUpperCase() + '</strong>' +
                    ' &nbsp;·&nbsp; Total membresía: <strong>RD$ ' + total.toFixed(2) + '</strong>' +
                    ' &nbsp;·&nbsp; Ya pagó: <strong>RD$ ' + pagado.toFixed(2) + '</strong>' +
                    ' &nbsp;·&nbsp; Saldo: <strong style="color:#d9435e;">RD$ ' + saldo.toFixed(2) + '</strong>' +
                    '<span class="subtexto">Puedes abonar parcial o el monto exacto del saldo. ' +
                    'No se modifican las fechas del servicio.</span>';

                btnSubmit.style.background  = '#28a745';
                btnSubmit.innerText = 'Registrar abono';

            // ── MODO COBRO NUEVO: sin deuda pendiente → renueva membresía ──
            } else {

                campoIdCxc.value  = '';
                campoAccion.value = 'guardar_cobro';

                setMonto(total);
                campoMonto.removeAttribute('max');

                wrapMeses.style.display = '';   // mostrar campo meses

                alertBox.className = 'info-servicio-seleccionado visible';
                alertBox.style.background      = '#f4f6fb';
                alertBox.style.borderLeftColor = '#17a2b8';
                alertBox.style.color           = '#333';
                alertBox.innerHTML =
                    'Plan: <strong>' + plan.toUpperCase() + '</strong>' +
                    ' &nbsp;·&nbsp; Costo del plan: <strong>RD$ ' + total.toFixed(2) + '</strong>' +
                    '<span class="subtexto">Cobro regular. Se renovará la membresía según los meses indicados.</span>';

                btnSubmit.style.background  = '#28a745';
                btnSubmit.innerText = 'Registrar cobro';
            }
        }

        function recalcularMonto() {
            var accion = document.getElementById('campoAccion').value;
            if (accion === 'registrar_pago') return;

            var idServicio = document.getElementById('campoServicio').value;
            if (!idServicio) return;

            var opt = document.querySelector('#campoServicioData option[value="' + idServicio + '"]');
            if (!opt) return;

            var precio = parseFloat(opt.getAttribute('data-precio')) || 0;
            var meses  = parseInt(document.getElementById('campoMeses').value) || 1;
            setMonto(precio * meses);
        }

        function seleccionarYModalCobro(idServicio) {
            prepararModalNuevo();
            var opt = document.querySelector('#campoServicioData option[value="' + idServicio + '"]');
            if (opt) {
                var label = opt.getAttribute('data-label') || opt.textContent;
                document.getElementById('buscadorCliente').value = label;
                document.getElementById('campoServicio').value   = idServicio;
                var fakeSelect = { value: idServicio, options: [null], selectedIndex: 0 };
                fakeSelect.options[0] = opt;
                actualizarInfoServicio(fakeSelect);
                // El cobro es de esta cuenta: el cliente no se puede cambiar
                bloquearCampoCliente(true);
            }
            abrirModal();
        }
    </script>
<script src="../../recursos/scripts/dashboard.js"></script>

<!-- Modal Cerrar Sesión -->
<div id="modalCerrarSesion" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:9999; justify-content:center; align-items:center;">
    <div style="background:#fff; border-radius:12px; padding:40px 30px; max-width:400px; width:90%; text-align:center; box-shadow:0 10px 30px rgba(0,0,0,0.2);">
        <div style="width:70px; height:70px; border-radius:50%; border:3px solid #2563eb; display:flex; align-items:center; justify-content:center; margin:0 auto 20px;">
            <span style="font-size:32px; color:#2563eb; font-weight:bold;">✕</span>
        </div>
        <h2 style="margin:0 0 10px; font-size:1.4rem; color:#1e293b;">Cerrar sesión</h2>
        <p style="color:#64748b; margin:0 0 30px;">¿Estás seguro de que deseas cerrar sesión del sistema?</p>
        <div style="display:flex; gap:12px; justify-content:center; align-items:center;">
            <a href="#" onclick="cerrarModalSesion(); return false;" style="box-sizing:border-box; height:42px; line-height:42px; padding:0 24px; border-radius:6px; background:#e2e8f0; color:#1e293b; font-size:0.95rem; font-weight:600; text-decoration:none; white-space:nowrap; display:inline-block;">Cancelar</a>
            <a href="../../login/login.php" style="box-sizing:border-box; height:42px; line-height:42px; padding:0 24px; border-radius:6px; background:#2563eb; color:#fff; font-size:0.95rem; font-weight:600; text-decoration:none; white-space:nowrap; display:inline-block;">Sí, cerrar sesión</a>
        </div>
    </div>
</div>

<script>
    document.querySelector('a[href="../../login/login.php"]').addEventListener('click', function(e) {
        e.preventDefault();
        document.getElementById('modalCerrarSesion').style.display = 'flex';
    });

    function cerrarModalSesion() {
        document.getElementById('modalCerrarSesion').style.display = 'none';
    }

    document.getElementById('modalCerrarSesion').addEventListener('click', function(e) {
        if (e.target === this) cerrarModalSesion();
    });
</script>


</body>
</html>