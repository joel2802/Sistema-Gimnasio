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
// FILTRO DE MES Y AÑO (por defecto: mes actual)
// ============================================
$mes_actual = (int) date('m');
$anio_actual = (int) date('Y');

$mes_filtro  = isset($_GET['mes'])  ? (int) $_GET['mes']  : $mes_actual;
$anio_filtro = isset($_GET['anio']) ? (int) $_GET['anio'] : $anio_actual;

// Sanitizar rango válido
if ($mes_filtro  < 1  || $mes_filtro  > 12) $mes_filtro  = $mes_actual;
if ($anio_filtro < 2000 || $anio_filtro > 2100) $anio_filtro = $anio_actual;

$meses_nombres = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo',    4 => 'Abril',
    5 => 'Mayo',  6 => 'Junio',   7 => 'Julio',     8 => 'Agosto',
    9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
];

// ============================================
// RESUMEN DEL MES FILTRADO
// ============================================
$sql_resumen = "SELECT
                    COUNT(*)                                   AS cantidad,
                    COALESCE(SUM(monto), 0)                    AS total,
                    COALESCE(SUM(CASE WHEN metodo_pago = 'Efectivo'      THEN monto ELSE 0 END), 0) AS total_efectivo,
                    COALESCE(SUM(CASE WHEN metodo_pago = 'Tarjeta'       THEN monto ELSE 0 END), 0) AS total_tarjeta,
                    COALESCE(SUM(CASE WHEN metodo_pago = 'Transferencia' THEN monto ELSE 0 END), 0) AS total_transferencia,
                    COUNT(DISTINCT id_cliente)                 AS clientes_unicos
                FROM cobros
                WHERE estado = 'Aceptado' AND MONTH(fecha_cobro) = ? AND YEAR(fecha_cobro) = ?";
$stmt_res = mysqli_prepare($conexion, $sql_resumen);
mysqli_stmt_bind_param($stmt_res, "ii", $mes_filtro, $anio_filtro);
mysqli_stmt_execute($stmt_res);
$resumen = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_res));
mysqli_stmt_close($stmt_res);

// ============================================
// COBROS DÍA A DÍA (para el gráfico de barras)
// ============================================
$sql_dias = "SELECT DAY(fecha_cobro) AS dia, COUNT(*) AS cantidad, SUM(monto) AS total
             FROM cobros
             WHERE estado = 'Aceptado' AND MONTH(fecha_cobro) = ? AND YEAR(fecha_cobro) = ?
             GROUP BY DAY(fecha_cobro)
             ORDER BY dia ASC";
$stmt_dias = mysqli_prepare($conexion, $sql_dias);
mysqli_stmt_bind_param($stmt_dias, "ii", $mes_filtro, $anio_filtro);
mysqli_stmt_execute($stmt_dias);
$res_dias = mysqli_stmt_get_result($stmt_dias);

$datos_dias = [];
$dias_en_mes = (int) date('t', mktime(0, 0, 0, $mes_filtro, 1, $anio_filtro));
for ($d = 1; $d <= $dias_en_mes; $d++) {
    $datos_dias[$d] = ['dia' => $d, 'cantidad' => 0, 'total' => 0];
}
while ($fila = mysqli_fetch_assoc($res_dias)) {
    $datos_dias[(int) $fila['dia']] = $fila;
}
mysqli_stmt_close($stmt_dias);

// ============================================
// COBROS POR PLAN (ranking del mes)
// ============================================
$sql_planes = "SELECT p.nombre AS nombre_plan,
                      COUNT(*) AS cantidad,
                      SUM(co.monto) AS total
               FROM cobros co
               INNER JOIN planes p ON co.id_plan = p.id_plan
               WHERE co.estado = 'Aceptado' AND MONTH(co.fecha_cobro) = ? AND YEAR(co.fecha_cobro) = ?
               GROUP BY co.id_plan, p.nombre
               ORDER BY total DESC";
$stmt_planes = mysqli_prepare($conexion, $sql_planes);
mysqli_stmt_bind_param($stmt_planes, "ii", $mes_filtro, $anio_filtro);
mysqli_stmt_execute($stmt_planes);
$res_planes = mysqli_stmt_get_result($stmt_planes);
$cobros_por_plan = [];
while ($fila = mysqli_fetch_assoc($res_planes)) {
    $cobros_por_plan[] = $fila;
}
mysqli_stmt_close($stmt_planes);

// ============================================
// LISTADO DETALLADO DE COBROS DEL MES
// ============================================
$sql_det = "SELECT co.*,
                   p.nombre AS nombre_plan,
                   CONCAT_WS(' ', pe.nombre, pe.apellido_p, pe.apellido_m) AS nombre_cliente
            FROM cobros co
            INNER JOIN planes p ON co.id_plan = p.id_plan
            INNER JOIN clientes c ON co.id_cliente = c.id_cliente
            INNER JOIN persona pe ON c.id_persona = pe.id_persona
            WHERE co.estado = 'Aceptado' AND MONTH(co.fecha_cobro) = ? AND YEAR(co.fecha_cobro) = ?
            ORDER BY co.fecha_cobro DESC, co.id_cobro DESC";
$stmt_det = mysqli_prepare($conexion, $sql_det);
mysqli_stmt_bind_param($stmt_det, "ii", $mes_filtro, $anio_filtro);
mysqli_stmt_execute($stmt_det);
$res_det = mysqli_stmt_get_result($stmt_det);
$cobros_detalle = [];
while ($fila = mysqli_fetch_assoc($res_det)) {
    $cobros_detalle[] = $fila;
}
mysqli_stmt_close($stmt_det);

// Años disponibles para el filtro (desde el primer cobro registrado)
$sql_anios = "SELECT DISTINCT YEAR(fecha_cobro) AS anio FROM cobros WHERE estado = 'Aceptado' ORDER BY anio DESC";
$res_anios = mysqli_query($conexion, $sql_anios);
$anios_disponibles = [];
while ($fila = mysqli_fetch_assoc($res_anios)) {
    $anios_disponibles[] = (int) $fila['anio'];
}
// Si aún no hay cobros, mostramos el año actual como mínimo
if (empty($anios_disponibles)) {
    $anios_disponibles[] = $anio_actual;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Cobros - Mi Gimnasio</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
    <style>
        /* ── PAGINACIÓN ── */
        .paginacion-contenedor {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 4px;
            font-size: 13px;
            color: #666;
        }

        .paginacion-lista {
            display: flex;
            list-style: none;
            margin: 0;
            padding: 0;
            gap: 4px;
        }

        .paginacion-lista li a,
        .paginacion-lista li span {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 6px;
            border: 1px solid #ddd;
            font-size: 13px;
            color: #333;
            text-decoration: none;
            background: #fff;
            cursor: pointer;
            transition: background 0.15s;
        }

        .paginacion-lista li a:hover {
            background: #f0f4ff;
            border-color: #2f6fed;
            color: #2f6fed;
        }

        .paginacion-lista li.activo span {
            background: #c0392b;
            color: #fff;
            border-color: #c0392b;
            font-weight: bold;
        }

        .paginacion-lista li.deshabilitado span {
            color: #bbb;
            background: #f9f9f9;
            cursor: default;
        }

        .badge-plan {
            background-color: #2f6fed;
            color: #fff;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.75rem;
            font-weight: bold;
        }

        /* Tarjetas de resumen */
        .tarjetas-resumen {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-bottom: 24px;
        }

        .tarjeta-resumen {
            background: #fff;
            border-radius: 10px;
            padding: 18px 22px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.10);
        }

        .tarjeta-resumen .etiqueta {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #888;
            display: block;
            margin-bottom: 6px;
        }

        .tarjeta-resumen .valor {
            font-size: 24px;
            font-weight: bold;
            color: #1a1a2e;
        }

        .tarjeta-resumen.destacada { border-left: 4px solid #2f6fed; }
        .tarjeta-resumen.destacada .valor { color: #2f6fed; }
        .tarjeta-resumen.verde { border-left: 4px solid #28a745; }
        .tarjeta-resumen.verde .valor { color: #28a745; }

        /* Bloque de tarjetas pequeñas de métodos de pago */
        .metodos-pago {
            display: flex;
            gap: 12px;
            margin-bottom: 24px;
        }

        .metodo-card {
            flex: 1;
            background: #f4f6fb;
            border-radius: 8px;
            padding: 12px 16px;
            font-size: 13px;
        }

        .metodo-card strong {
            display: block;
            font-size: 16px;
            color: #1a1a2e;
            margin-top: 4px;
        }

        /* Filtro de mes/año */
        .filtro-reporte {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .filtro-reporte label {
            font-size: 13px;
            color: #555;
            font-weight: 600;
        }

        .filtro-reporte select {
            padding: 6px 10px;
            border-radius: 6px;
            border: 1px solid #ddd;
            font-size: 13px;
        }

        .filtro-reporte button {
            padding: 7px 18px;
            background: #2f6fed;
            color: #fff;
            border: none;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
        }

        .filtro-reporte button:hover { background: #1e5cd8; }

        /* Gráfico de barras simple */
        .grafico-barras {
            background: #fff;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 24px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.08);
            overflow-x: auto;
        }

        .grafico-barras h3 {
            margin: 0 0 16px;
            font-size: 14px;
            color: #1a1a2e;
        }

        .barras-contenedor {
            display: flex;
            align-items: flex-end;
            gap: 4px;
            height: 120px;
        }

        .barra-columna {
            display: flex;
            flex-direction: column;
            align-items: center;
            flex: 1;
            min-width: 20px;
        }

        .barra {
            width: 100%;
            background: #2f6fed;
            border-radius: 3px 3px 0 0;
            min-height: 2px;
            transition: opacity 0.2s;
            position: relative;
        }

        .barra:hover { opacity: 0.8; }

        .barra-etiqueta {
            font-size: 9px;
            color: #888;
            margin-top: 4px;
        }

        /* Tabla de ranking por plan */
        .ranking-planes {
            background: #fff;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 24px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.08);
        }

        .ranking-planes h3 {
            margin: 0 0 14px;
            font-size: 14px;
            color: #1a1a2e;
        }

        .ranking-fila {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 0;
            border-bottom: 1px solid #f0f0f0;
            font-size: 13px;
        }

        .ranking-fila:last-child { border-bottom: none; }

        .ranking-nombre { flex: 1; font-weight: 600; }
        .ranking-cantidad { color: #888; min-width: 60px; }
        .ranking-total { font-weight: bold; color: #2f6fed; min-width: 110px; text-align: right; }

        .ranking-barra-fondo {
            height: 6px;
            background: #e8edf8;
            border-radius: 3px;
            flex: 2;
            overflow: hidden;
        }

        .ranking-barra-relleno {
            height: 100%;
            background: #2f6fed;
            border-radius: 3px;
        }

        .vacio-reporte {
            text-align: center;
            padding: 30px;
            color: #888;
            font-size: 14px;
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
                <li><a href="../Entrenamiento/listar.php" class="activo"><i data-lucide="dumbbell"></i> Entrenamiento Personalizado</a></li>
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

        <!-- CONTENIDO -->
        <main class="contenido">

            <div class="topbar">
                <h1>Reporte de Cobros por Membresía</h1>
                <div style="display:flex; align-items:center; gap:16px;">
                    <a href="listar.php" style="font-size:13px; color:#fff; opacity:.85; text-decoration:none;">← Volver a cobros</a>
                    <div class="usuario-info">
                        Usuario: <strong><?php echo htmlspecialchars($_SESSION['usuario']); ?></strong>
                    </div>
                </div>
            </div>

            <!-- MODAL FILTRO MES / AÑO -->
            <div id="modalFiltro" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%;
                 background:rgba(0,0,0,0.45); z-index:9999; align-items:center; justify-content:center;">
                <div style="background:#fff; border-radius:12px; padding:32px 28px; width:340px;
                            box-shadow:0 8px 32px rgba(0,0,0,0.18); position:relative;">
                    <!-- Cerrar -->
                    <span onclick="document.getElementById('modalFiltro').style.display='none'"
                          style="position:absolute; top:14px; right:18px; font-size:20px; cursor:pointer; color:#888; line-height:1;">&times;</span>

                    <h3 style="margin:0 0 22px; font-size:16px; color:#1a1a2e;">🗓️ Filtrar por mes y año</h3>

                    <form method="GET">
                        <div style="margin-bottom:16px;">
                            <label style="display:block; font-size:12px; font-weight:600; color:#555; margin-bottom:6px; text-transform:uppercase; letter-spacing:.5px;">Mes</label>
                            <select name="mes" style="width:100%; padding:9px 12px; border:1px solid #ddd; border-radius:7px; font-size:14px;">
                                <?php foreach ($meses_nombres as $num => $nombre): ?>
                                    <option value="<?php echo $num; ?>" <?php echo ($num === $mes_filtro) ? 'selected' : ''; ?>>
                                        <?php echo $nombre; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div style="margin-bottom:24px;">
                            <label style="display:block; font-size:12px; font-weight:600; color:#555; margin-bottom:6px; text-transform:uppercase; letter-spacing:.5px;">Año</label>
                            <select name="anio" style="width:100%; padding:9px 12px; border:1px solid #ddd; border-radius:7px; font-size:14px;">
                                <?php foreach ($anios_disponibles as $anio): ?>
                                    <option value="<?php echo $anio; ?>" <?php echo ($anio === $anio_filtro) ? 'selected' : ''; ?>>
                                        <?php echo $anio; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div style="display:flex; gap:10px;">
                            <button type="button"
                                    onclick="document.getElementById('modalFiltro').style.display='none'"
                                    style="flex:1; padding:9px; background:#f0f0f0; color:#555; border:none; border-radius:7px; font-size:14px; cursor:pointer;">
                                Cancelar
                            </button>
                            <button type="submit"
                                    style="flex:1; padding:9px; background:#2f6fed; color:#fff; border:none; border-radius:7px; font-size:14px; font-weight:600; cursor:pointer;">
                                Filtrar
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- TÍTULO DEL MES + BOTONES DE ACCIÓN -->
            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:20px; flex-wrap:wrap; gap:10px;">
                <h2 style="font-size:16px; color:#1a1a2e; margin:0;">
                    Resultados de <strong><?php echo $meses_nombres[$mes_filtro] . ' ' . $anio_filtro; ?></strong>
                </h2>
                <div style="display:flex; gap:10px; align-items:center;">
                    <!-- Botón filtrar -->
                    <button onclick="document.getElementById('modalFiltro').style.display='flex'"
                            style="width:200px; padding:10px 20px; background:#2a9d8f; color:#fff; border:none;
                                   border-radius:8px; font-size:14px; font-weight:600; cursor:pointer;
                                   display:flex; align-items:center; justify-content:center; gap:8px; white-space:nowrap;">
                        🗓️ <?php echo $meses_nombres[$mes_filtro] . ' ' . $anio_filtro; ?>
                    </button>
                    <!-- Botón detalle de cobros -->
                    <?php if (!empty($cobros_detalle)): ?>
                    <button onclick="abrirModalDetalle()"
                            style="width:200px; padding:10px 20px; background:#e63946; color:#fff; border:none;
                                   border-radius:8px; font-size:14px; font-weight:600; cursor:pointer;
                                   display:flex; align-items:center; justify-content:center; gap:8px; white-space:nowrap;">
                        📋 Ver detalle de cobros
                        <span style="background:rgba(255,255,255,0.25); border-radius:20px; padding:1px 9px; font-size:12px; flex-shrink:0;">
                            <?php echo count($cobros_detalle); ?>
                        </span>
                    </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- TARJETAS RESUMEN -->
            <div class="tarjetas-resumen">
                <div class="tarjeta-resumen destacada">
                    <span class="etiqueta">💰 Total recaudado</span>
                    <span class="valor">RD$ <?php echo number_format((float) $resumen['total'], 2); ?></span>
                </div>
                <div class="tarjeta-resumen verde">
                    <span class="etiqueta">🧾 Cobros registrados</span>
                    <span class="valor"><?php echo (int) $resumen['cantidad']; ?></span>
                </div>
                <div class="tarjeta-resumen">
                    <span class="etiqueta">👥 Clientes cobrados</span>
                    <span class="valor"><?php echo (int) $resumen['clientes_unicos']; ?></span>
                </div>
            </div>

            <!-- DESGLOSE POR MÉTODO DE PAGO -->
            <div class="metodos-pago">
                <div class="metodo-card">
                    💵 Efectivo
                    <strong>RD$ <?php echo number_format((float) $resumen['total_efectivo'], 2); ?></strong>
                </div>
                <div class="metodo-card">
                    💳 Tarjeta
                    <strong>RD$ <?php echo number_format((float) $resumen['total_tarjeta'], 2); ?></strong>
                </div>
                <div class="metodo-card">
                    🏦 Transferencia
                    <strong>RD$ <?php echo number_format((float) $resumen['total_transferencia'], 2); ?></strong>
                </div>
            </div>

            <?php if (empty($cobros_detalle)): ?>
                <div class="vacio-reporte">No hay cobros registrados para <?php echo $meses_nombres[$mes_filtro] . ' ' . $anio_filtro; ?>.</div>
            <?php else: ?>

            <!-- GRÁFICO DE BARRAS: COBROS POR DÍA -->
            <?php
            $max_total_dia = max(array_column($datos_dias, 'total'));
            if ($max_total_dia <= 0) $max_total_dia = 1;
            ?>
            <div class="grafico-barras">
                <h3>Ingresos por día — <?php echo $meses_nombres[$mes_filtro] . ' ' . $anio_filtro; ?></h3>
                <div class="barras-contenedor">
                    <?php foreach ($datos_dias as $dia => $dato): ?>
                    <?php
                        $altura_pct = ($dato['total'] > 0)
                            ? round(($dato['total'] / $max_total_dia) * 100)
                            : 0;
                        $titulo_barra = $dato['total'] > 0
                            ? 'Día ' . $dia . ': RD$ ' . number_format((float)$dato['total'], 2) . ' (' . $dato['cantidad'] . ' cobro' . ($dato['cantidad'] != 1 ? 's' : '') . ')'
                            : 'Día ' . $dia . ': sin cobros';
                    ?>
                    <div class="barra-columna" title="<?php echo $titulo_barra; ?>">
                        <div class="barra" style="height: <?php echo max($altura_pct, $dato['total'] > 0 ? 4 : 0); ?>px;
                             background: <?php echo $dato['total'] > 0 ? '#2f6fed' : '#e0e0e0'; ?>"></div>
                        <?php if ($dias_en_mes <= 15 || $dia % 5 === 0 || $dia === 1): ?>
                            <span class="barra-etiqueta"><?php echo $dia; ?></span>
                        <?php else: ?>
                            <span class="barra-etiqueta">&nbsp;</span>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- RANKING POR PLAN -->
            <?php if (!empty($cobros_por_plan)): ?>
            <?php $max_plan = max(array_column($cobros_por_plan, 'total')); if ($max_plan <= 0) $max_plan = 1; ?>
            <div class="ranking-planes">
                <h3>Recaudación por plan</h3>
                <?php foreach ($cobros_por_plan as $cp): ?>
                <div class="ranking-fila">
                    <span class="ranking-nombre"><?php echo htmlspecialchars($cp['nombre_plan']); ?></span>
                    <span class="ranking-cantidad"><?php echo (int) $cp['cantidad']; ?> cobro<?php echo ((int)$cp['cantidad'] !== 1) ? 's' : ''; ?></span>
                    <div class="ranking-barra-fondo">
                        <div class="ranking-barra-relleno" style="width: <?php echo round(($cp['total'] / $max_plan) * 100); ?>%;"></div>
                    </div>
                    <span class="ranking-total">RD$ <?php echo number_format((float) $cp['total'], 2); ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php endif; ?>

        </main>
    </div>

    <!-- MODAL DETALLE DE COBROS -->
    <div id="modalDetalle" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%;
         background:rgba(0,0,0,0.5); z-index:9998; align-items:center; justify-content:center;">
        <div style="background:#fff; border-radius:12px; width:92%; max-width:1100px; max-height:88vh;
                    display:flex; flex-direction:column; box-shadow:0 8px 32px rgba(0,0,0,0.2); overflow:hidden;">

            <!-- Header del modal -->
            <div style="display:flex; align-items:center; justify-content:space-between;
                        padding:18px 24px; border-bottom:1px solid #eee; flex-shrink:0;">
                <h2 style="margin:0; font-size:16px; color:#1a1a2e;">
                    📋 Detalle de cobros —
                    <span style="color:#2f6fed;"><?php echo $meses_nombres[$mes_filtro] . ' ' . $anio_filtro; ?></span>
                </h2>
                <span onclick="cerrarModalDetalle()"
                      style="font-size:22px; cursor:pointer; color:#888; line-height:1; padding:4px 8px;">&times;</span>
            </div>

            <!-- Cuerpo scrolleable -->
            <div style="overflow-y:auto; flex:1; padding:0 24px 16px;">
                <table class="tabla-estilizada" style="width:100%;">
                    <thead>
                        <tr>
                            <th>Fecha cobro</th>
                            <th>Cliente</th>
                            <th>Plan</th>
                            <th>Periodo renovado</th>
                            <th>Método</th>
                            <th>Monto</th>
                            <th>Cajero</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyDetalle"></tbody>
                    <tfoot id="tfootDetalle">
                        <tr>
                            <td colspan="5" style="text-align:right; font-weight:bold; padding:10px 12px;">TOTAL DEL MES</td>
                            <td colspan="2" style="font-weight:bold; color:#2f6fed; padding:10px 12px;">
                                RD$ <?php echo number_format((float) $resumen['total'], 2); ?>
                            </td>
                        </tr>
                    </tfoot>
                </table>

                <!-- PAGINACIÓN -->
                <div class="paginacion-contenedor" style="margin-top:10px; margin-bottom:0;">
                    <div id="infoDetalle" style="font-size:13px; color:#666;"></div>
                    <ul class="paginacion-lista" id="paginacionDetalle"></ul>
                </div>
            </div>

            <!-- Footer del modal -->
            <div style="padding:12px 24px; border-top:1px solid #eee; text-align:right; flex-shrink:0;">
                <button onclick="cerrarModalDetalle()"
                        style="padding:9px 28px; background:#e63946; color:#fff; border:none;
                               border-radius:7px; font-size:14px; cursor:pointer; font-weight:600;">
                    Cerrar
                </button>
            </div>
        </div>
    </div>

    <script src="../../recursos/scripts/dashboard.js"></script>
    <script>
    function abrirModalDetalle() {
        renderDetalle(1);
        document.getElementById('modalDetalle').style.display = 'flex';
    }

    function cerrarModalDetalle() {
        document.getElementById('modalDetalle').style.display = 'none';
    }

    // Cerrar al hacer clic fuera del modal
    document.getElementById('modalDetalle').addEventListener('click', function(e) {
        if (e.target === this) cerrarModalDetalle();
    });

    // ── PAGINACIÓN TABLA DETALLE DE COBROS ───────────────────────────
    const COBROS_DETALLE = <?php echo json_encode(array_values($cobros_detalle)); ?>;
    const DET_POR_PAG    = 10;
    let detPagina        = 1;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
        });
    }

    function renderDetalle(pagina) {
        detPagina = pagina;
        var total     = COBROS_DETALLE.length;
        var totalPags = Math.max(1, Math.ceil(total / DET_POR_PAG));
        if (pagina < 1) pagina = 1;
        if (pagina > totalPags) pagina = totalPags;

        var inicio = (pagina - 1) * DET_POR_PAG;
        var slice  = COBROS_DETALLE.slice(inicio, inicio + DET_POR_PAG);

        var tbody = document.getElementById('tbodyDetalle');
        if (slice.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:18px;color:#888;">No hay cobros registrados.</td></tr>';
        } else {
            tbody.innerHTML = slice.map(function(co) {
                var monto   = parseFloat(co.monto || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                var periodo = (co.periodo_inicio || '') + ' → ' + (co.periodo_fin || '');
                return '<tr>' +
                    '<td>' + esc(co.fecha_cobro) + '</td>' +
                    '<td>' + esc(co.nombre_cliente) + '</td>' +
                    '<td><span class="badge-plan">' + esc((co.nombre_plan || '').toUpperCase()) + '</span></td>' +
                    '<td>' + esc(periodo) + '</td>' +
                    '<td>' + esc(co.metodo_pago) + '</td>' +
                    '<td><strong>RD$ ' + monto + '</strong></td>' +
                    '<td>' + esc(co.usuario) + '</td>' +
                '</tr>';
            }).join('');
        }

        // Info
        document.getElementById('infoDetalle').textContent =
            'Página ' + pagina + ' de ' + totalPags + ' (' + total + ' cobros en total)';

        // Botones de paginación
        var ul = document.getElementById('paginacionDetalle');
        ul.innerHTML = '';

        // Anterior
        var liPrev = document.createElement('li');
        if (pagina > 1) {
            liPrev.innerHTML = '<a href="#" onclick="renderDetalle(' + (pagina - 1) + ');return false;">&lsaquo; Anterior</a>';
        } else {
            liPrev.className = 'deshabilitado';
            liPrev.innerHTML = '<span>&lsaquo; Anterior</span>';
        }
        ul.appendChild(liPrev);

        // Número de página actual
        var liAct = document.createElement('li');
        liAct.className = 'activo';
        liAct.innerHTML = '<span>' + pagina + '</span>';
        ul.appendChild(liAct);

        // Siguiente
        var liNext = document.createElement('li');
        if (pagina < totalPags) {
            liNext.innerHTML = '<a href="#" onclick="renderDetalle(' + (pagina + 1) + ');return false;">Siguiente &rsaquo;</a>';
        } else {
            liNext.className = 'deshabilitado';
            liNext.innerHTML = '<span>Siguiente &rsaquo;</span>';
        }
        ul.appendChild(liNext);
    }

    // Se inicializa al abrir el modal (abrirModalDetalle → renderDetalle(1))
    // ─────────────────────────────────────────────────────────────────
    </script>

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