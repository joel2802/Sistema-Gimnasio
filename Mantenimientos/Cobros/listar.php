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
      WHERE COALESCE(NULLIF(estado,''), 'Pendiente') IN ('Pendiente', 'Parcial')
        AND COALESCE(NULLIF(fecha_limite,''), periodo_fin) < CURDATE()"
);

// ============================================
// SERVICIOS DISPONIBLES Y SALDOS PENDIENTES
// ============================================
$sql_servicios = "SELECT s.id AS id_servicio, s.fecha_vencimiento, s.estado AS estado_servicio,
                          p.id AS id_plan, p.nombre AS nombre_plan, p.precio,
                          c.id AS id_cliente, c.nombre, c.apellido, c.celular AS telefono_cliente,
                          cxc.id AS id_cxc, 
                          COALESCE(cxc.saldo_pendiente, p.precio) AS saldo_pendiente, 
                          COALESCE(cxc.monto_pagado, 0) AS monto_pagado, 
                          COALESCE(cxc.monto_total, p.precio) AS monto_total, 
                          cxc.estado AS estado_cxc
                   FROM servicios s
                   INNER JOIN planes p ON s.id_plan = p.id
                   INNER JOIN clientes c ON s.id_cliente = c.id
                   LEFT JOIN cuentas_por_cobrar cxc ON (cxc.id_servicio = s.id AND COALESCE(NULLIF(cxc.estado, ''), 'Pendiente') IN ('Pendiente', 'Parcial', 'Vencida'))
                   WHERE c.estado = 'Activo'
                   ORDER BY c.nombre ASC";
$res_servicios = mysqli_query($conexion, $sql_servicios);

$lista_servicios = [];
if ($res_servicios && mysqli_num_rows($res_servicios) > 0) {
    while ($row = mysqli_fetch_assoc($res_servicios)) {
        $lista_servicios[] = $row;
    }
}

// ============================================
// RESUMEN: TOTAL COBRADO EN EL MES ACTUAL
// ============================================
$sql_resumen = "SELECT COUNT(*) AS cantidad, COALESCE(SUM(monto), 0) AS total
                 FROM cobros
                 WHERE MONTH(fecha_cobro) = MONTH(CURDATE()) AND YEAR(fecha_cobro) = YEAR(CURDATE())";
$resumen_mes = mysqli_fetch_assoc(mysqli_query($conexion, $sql_resumen));

// ============================================
// RESUMEN: CUENTAS POR COBRAR
// ============================================
$resumen_cxc = mysqli_fetch_assoc(mysqli_query($conexion,
    "SELECT
        COALESCE(SUM(saldo_pendiente), 0)                                      AS total_pendiente,
        SUM(COALESCE(NULLIF(estado, ''), 'Pendiente') = 'Pendiente')           AS cant_pendiente,
        SUM(COALESCE(estado, '') = 'Vencida')                                  AS cant_vencida,
        SUM(COALESCE(estado, '') = 'Pagada')                                   AS cant_pagada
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
                     CONCAT(c.nombre, ' ', c.apellido) AS nombre_cliente
              FROM cobros co
              INNER JOIN planes p ON co.id_plan = p.id
              INNER JOIN clientes c ON co.id_cliente = c.id
              ORDER BY co.id DESC";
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

$total_cobros = mysqli_fetch_assoc(mysqli_query($conexion, "SELECT COUNT(*) AS total FROM cobros"))['total'];
$total_paginas = max(1, (int) ceil($total_cobros / $cobros_por_pagina));
if ($pagina_actual > $total_paginas) $pagina_actual = $total_paginas;

$offset = ($pagina_actual - 1) * $cobros_por_pagina;

$sql = "SELECT co.*,
               p.nombre AS nombre_plan,
               CONCAT(c.nombre, ' ', c.apellido) AS nombre_cliente,
               c.celular AS telefono_cliente
        FROM cobros co
        INNER JOIN planes p ON co.id_plan = p.id
        INNER JOIN clientes c ON co.id_cliente = c.id
        ORDER BY co.id DESC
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

if ($filtro_cxc === 'Todas') {
    $res_count_cxc = mysqli_query($conexion, "SELECT COUNT(*) AS t FROM cuentas_por_cobrar");
} elseif ($filtro_cxc === 'Pendiente') {
    // "Pendientes" = todo lo que tiene saldo sin pagar (Pendiente + Parcial + Vencida con saldo)
    $res_count_cxc = mysqli_query($conexion,
        "SELECT COUNT(*) AS t FROM cuentas_por_cobrar
          WHERE COALESCE(NULLIF(estado,''),'Pendiente') IN ('Pendiente','Parcial','Vencida')
            AND saldo_pendiente > 0"
    );
} else {
    $stmt_count_cxc = mysqli_prepare($conexion, "SELECT COUNT(*) AS t FROM cuentas_por_cobrar WHERE COALESCE(NULLIF(estado, ''), 'Pendiente') = ?");
    mysqli_stmt_bind_param($stmt_count_cxc, "s", $filtro_cxc);
    mysqli_stmt_execute($stmt_count_cxc);
    $res_count_cxc = mysqli_stmt_get_result($stmt_count_cxc);
}
$total_cxc = $res_count_cxc ? (int) mysqli_fetch_assoc($res_count_cxc)['t'] : 0;
$total_paginas_cxc = max(1, (int) ceil($total_cxc / $cxc_por_pagina));
if ($pagina_cxc > $total_paginas_cxc) $pagina_cxc = $total_paginas_cxc;
$offset_cxc = ($pagina_cxc - 1) * $cxc_por_pagina;

$cuentas = [];
// CORRECCIÓN APLICADA AQUÍ: Se eliminó s.fecha_vencimiento del COALESCE
$sql_cxc_base = "SELECT cxc.*,
                        p.nombre AS nombre_plan,
                        CONCAT(c.nombre, ' ', c.apellido) AS nombre_cliente,
                        s.fecha_vencimiento AS servicio_vencimiento,
                        COALESCE(NULLIF(cxc.fecha_limite, ''), cxc.periodo_fin) AS fecha_vencimiento_real,
                        COALESCE(NULLIF(cxc.estado, ''), 'Pendiente') AS estado_real
                 FROM cuentas_por_cobrar cxc
                 INNER JOIN planes p   ON cxc.id_plan    = p.id
                 INNER JOIN clientes c ON cxc.id_cliente = c.id
                 LEFT JOIN servicios s ON cxc.id_servicio = s.id";

if ($filtro_cxc === 'Todas') {
    $sql_cxc = $sql_cxc_base . " ORDER BY CASE COALESCE(NULLIF(cxc.estado, ''), 'Pendiente') WHEN 'Pendiente' THEN 1 WHEN 'Vencida' THEN 2 ELSE 3 END, cxc.fecha_registro DESC LIMIT ? OFFSET ?";
    $stmt_cxc = mysqli_prepare($conexion, $sql_cxc);
    mysqli_stmt_bind_param($stmt_cxc, "ii", $cxc_por_pagina, $offset_cxc);
} elseif ($filtro_cxc === 'Pendiente') {
    // Muestra todo con saldo pendiente sin importar el estado exacto
    $sql_cxc = $sql_cxc_base . " WHERE COALESCE(NULLIF(cxc.estado,''),'Pendiente') IN ('Pendiente','Parcial','Vencida') AND cxc.saldo_pendiente > 0 ORDER BY CASE COALESCE(NULLIF(cxc.estado,''),'Pendiente') WHEN 'Pendiente' THEN 1 WHEN 'Parcial' THEN 2 WHEN 'Vencida' THEN 3 ELSE 4 END, cxc.fecha_registro DESC LIMIT ? OFFSET ?";
    $stmt_cxc = mysqli_prepare($conexion, $sql_cxc);
    mysqli_stmt_bind_param($stmt_cxc, "ii", $cxc_por_pagina, $offset_cxc);
} else {
    $sql_cxc = $sql_cxc_base . " WHERE COALESCE(NULLIF(cxc.estado, ''), 'Pendiente') = ? ORDER BY cxc.fecha_registro DESC LIMIT ? OFFSET ?";
    $stmt_cxc = mysqli_prepare($conexion, $sql_cxc);
    mysqli_stmt_bind_param($stmt_cxc, "sii", $filtro_cxc, $cxc_por_pagina, $offset_cxc);
}
if ($stmt_cxc) {
    mysqli_stmt_execute($stmt_cxc);
    $res_cxc = mysqli_stmt_get_result($stmt_cxc);
    while ($fila = mysqli_fetch_assoc($res_cxc)) {
        $cuentas[] = $fila;
    }
    mysqli_stmt_close($stmt_cxc);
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
        .tarjeta-resumen.destacada .valor { color: #2f6fed; }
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
                <li><a href="../../Menu/menu.php">📊 Panel administrativo</a></li>
                <li><a href="../Ventas/listar.php">🛒 Ventas</a></li>
                <li><a href="../Compras/listar.php">🛍️ Compras</a></li>
                <li><a href="../Cobros/listar.php">💳 Cobros</a></li>
                <li><a href="../Reservas/listar.php">&#128197; Reservas de Clases</a></li>

                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        🗂️ Mantenimientos
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../Clientes/listar.php">👥 Clientes</a></li>
                        <li><a href="../Entrenadores/listar.php">🏋️ Entrenadores</a></li>
                        <li><a href="../Planes/listar.php">📋 Planes</a></li>
                        <li><a href="../Servicios/listar.php">🛠️ Servicios</a></li>
                        <li><a href="../Usuarios/listar.php">👤 Usuarios</a></li>
                        <li><a href="../Productos/listar.php">📦 Productos</a></li>
                        <li><a href="../Categorias/listar.php">🏷️Categorías</a></li>
                        <li><a href="../Proveedores/listar.php">🚚 Proveedores</a></li>
                        <li><a href="../Horarios/listar.php">&#128337; Horarios de Clases</a></li>
                        <li><a href="../Clases/listar.php">&#127941; Clases y Actividades</a></li>
                        
                    </ul>
                </li>


                <!-- ✅ REPORTES -->
                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        📈 Reportes
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../../Mantenimientos/Reportes/balance_pendiente.php">💰 Balance Pendiente</a></li>
                        <li><a href="../../Mantenimientos/Reportes/clientes.php">👥 Clientes</a></li>
                        <li><a href="../../Mantenimientos/Reportes/membresias.php">🏷️ Membresías</a></li>
                        <li><a href="../../Mantenimientos/Reportes/cobros_fecha.php">💳 Cobros por Fecha</a></li>
                        <li><a href="../../Mantenimientos/Reportes/ventas_fecha.php">🛒 Ventas por Fecha</a></li>
                        <li><a href="../../Mantenimientos/Reportes/compras_fecha.php">📦 Compras por Fecha</a></li>
                        <li><a href="../../Mantenimientos/Reportes/cargos_pendientes.php">🔴 Cargos Pendientes</a></li>
                        <li><a href="../../Mantenimientos/Reportes/cobros_mes.php">📊 Cobros por Mes</a></li>
                    </ul>
                </li>

                <!-- ✅ CONSULTAS -->
                <li class="menu-item">
                    <a href="#" class="submenu-toggle">
                        🔍 Consultas
                        <span class="flecha">▾</span>
                    </a>
                    <ul class="submenu">
                        <li><a href="../../consultas/ventas.php">🛒 Ventas</a></li>
                        <li><a href="../../consultas/cobros.php">💳 Cobros</a></li>
                        <li><a href="../../consultas/compras.php">📦 Compras</a></li>
                        <li><a href="../../consultas/membresias.php">🏷️ Membresías</a></li>
                        <li><a href="../../consultas/entrenadores.php">🏋️ Entrenadores</a></li>
                        <li><a href="../../consultas/productos.php">📦 Productos</a></li>
                        <li><a href="../../consultas/reservas.php">📅 Reservas</a></li>
                        <li><a href="../../consultas/clases.php">🎯 Clases</a></li>
                        <li><a href="../../consultas/proveedores.php">🚚 Proveedores</a></li>
                    </ul>
                </li>

                

                <li><a href="../../login/login.php">🚪 Cerrar sesión</a></li>
            </ul>
        </aside>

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
                        <a href="reporte.php" class="enlace-reporte">📊 Ver reporte de ingresos »</a>
                    </div>
                    <div class="tarjeta-resumen">
                        <span class="etiqueta">Cobros registrados este mes</span>
                        <span class="valor"><?php echo (int) $resumen_mes['cantidad']; ?></span>
                    </div>
                </div>

                <div class="tarjetas-resumen" style="margin-bottom:24px;">
                    <div class="tarjeta-resumen" style="border-left:4px solid #2f6fed;">
                        <span class="etiqueta">🔥 Total por cobrar</span>
                        <span class="valor" style="color:#2f6fed;">RD$ <?php echo number_format((float) $resumen_cxc['total_pendiente'], 2); ?></span>
                    </div>
                    <div class="tarjeta-resumen" style="border-left:4px solid #f4b400;">
                        <span class="etiqueta">⏳ Pendientes</span>
                        <span class="valor" style="color:#f4b400;"><?php echo (int) $resumen_cxc['cant_pendiente']; ?></span>
                    </div>
                    <div class="tarjeta-resumen" style="border-left:4px solid #d9435e;">
                        <span class="etiqueta">⚠ Vencidas</span>
                        <span class="valor" style="color:#d9435e;"><?php echo (int) $resumen_cxc['cant_vencida']; ?></span>
                    </div>
                    <div class="tarjeta-resumen" style="border-left:4px solid #28a745;">
                        <span class="etiqueta">✅ Pagadas</span>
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

            <form id="formCobro" action="../../procesos/procesar_cobro.php" method="POST" class="form-modal">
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
                               oninput="filtrarClientes(this.value)"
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
                mostrarAlertaCustom('¡Atención!', 'Hubo un error al procesar la solicitud: ' + errorMsg, 'error');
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
                sinRes.textContent = 'No se encontraron clientes.';
                dropdown.appendChild(sinRes);
            }

            dropdown.style.display = 'block';
        }

        function seleccionarClienteDesdeDropdown(opt, label) {
            document.getElementById('buscadorCliente').value = label;
            document.getElementById('campoServicio').value   = opt.value;
            document.getElementById('dropdownClientes').style.display = 'none';

            // Simular el cambio para actualizarInfoServicio
            // Pasamos el option directamente
            var fakeSelect = { value: opt.value, options: [null], selectedIndex: 0 };
            fakeSelect.options[0] = opt;
            actualizarInfoServicio(fakeSelect);
        }

        function mostrarDropdown() {
            filtrarClientes(document.getElementById('buscadorCliente').value);
        }

        function ocultarDropdown() {
            document.getElementById('dropdownClientes').style.display = 'none';
        }
        // ─────────────────────────────────────────────────────────────

        function prepararModalNuevo() {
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