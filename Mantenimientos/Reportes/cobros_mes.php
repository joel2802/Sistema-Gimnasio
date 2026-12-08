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

$mes_actual  = (int) date('m');
$anio_actual = (int) date('Y');

$mes_filtro  = isset($_GET['mes'])  ? (int) $_GET['mes']  : $mes_actual;
$anio_filtro = isset($_GET['anio']) ? (int) $_GET['anio'] : $anio_actual;

if ($mes_filtro  < 1  || $mes_filtro  > 12)    $mes_filtro  = $mes_actual;
if ($anio_filtro < 2000 || $anio_filtro > 2100) $anio_filtro = $anio_actual;

$meses_nombres = [
    1=>'Enero', 2=>'Febrero', 3=>'Marzo', 4=>'Abril', 5=>'Mayo', 6=>'Junio',
    7=>'Julio', 8=>'Agosto',  9=>'Septiembre', 10=>'Octubre', 11=>'Noviembre', 12=>'Diciembre'
];

$busqueda = trim($_GET['buscar'] ?? '');

// ── RESUMEN ──────────────────────────────────────────────────────────
$stmt_res = mysqli_prepare($conexion,
    "SELECT COUNT(*) AS cantidad,
            COALESCE(SUM(monto),0) AS total,
            COALESCE(SUM(CASE WHEN metodo_pago='Efectivo'      THEN monto ELSE 0 END),0) AS total_efectivo,
            COALESCE(SUM(CASE WHEN metodo_pago='Tarjeta'       THEN monto ELSE 0 END),0) AS total_tarjeta,
            COALESCE(SUM(CASE WHEN metodo_pago='Transferencia' THEN monto ELSE 0 END),0) AS total_transferencia,
            COUNT(DISTINCT id_cliente) AS clientes_unicos
     FROM cobros WHERE MONTH(fecha_cobro)=? AND YEAR(fecha_cobro)=?");
mysqli_stmt_bind_param($stmt_res,"ii",$mes_filtro,$anio_filtro);
mysqli_stmt_execute($stmt_res);
$resumen = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_res));
mysqli_stmt_close($stmt_res);

// ── RANKING POR PLAN ─────────────────────────────────────────────────
$stmt_planes = mysqli_prepare($conexion,
    "SELECT p.nombre AS nombre_plan, COUNT(*) AS cantidad, SUM(co.monto) AS total
     FROM cobros co INNER JOIN planes p ON co.id_plan=p.id_plan
     WHERE MONTH(co.fecha_cobro)=? AND YEAR(co.fecha_cobro)=?
     GROUP BY co.id_plan,p.nombre ORDER BY total DESC");
mysqli_stmt_bind_param($stmt_planes,"ii",$mes_filtro,$anio_filtro);
mysqli_stmt_execute($stmt_planes);
$cobros_por_plan = mysqli_fetch_all(mysqli_stmt_get_result($stmt_planes),MYSQLI_ASSOC);
mysqli_stmt_close($stmt_planes);

// ── DETALLE ───────────────────────────────────────────────────────────
$where_busqueda = '';
$params_tipos   = 'ii';
$params_valores = [$mes_filtro,$anio_filtro];
if ($busqueda !== '') {
    $like = '%'.strtolower($busqueda).'%';
    $where_busqueda = " AND (LOWER(CONCAT_WS(' ', pe.nombre, pe.nombre_dos, pe.apellido_p, pe.apellido_m)) LIKE ? OR LOWER(c.celular) LIKE ? OR LOWER(p.nombre) LIKE ?)";
    $params_tipos  .= 'sss';
    $params_valores[] = $like; $params_valores[] = $like; $params_valores[] = $like;
}
$stmt_det = mysqli_prepare($conexion,
    "SELECT co.*, p.nombre AS nombre_plan,
            CONCAT_WS(' ', pe.nombre, pe.nombre_dos, pe.apellido_p, pe.apellido_m) AS nombre_cliente,
            c.celular AS telefono_cliente
     FROM cobros co
     INNER JOIN planes   p ON co.id_plan=p.id_plan
     INNER JOIN clientes c ON co.id_cliente=c.id_cliente
     INNER JOIN persona  pe ON c.id_persona = pe.id_persona
     WHERE MONTH(co.fecha_cobro)=? AND YEAR(co.fecha_cobro)=?
     $where_busqueda
     ORDER BY co.fecha_cobro DESC, co.id_cobro DESC");
mysqli_stmt_bind_param($stmt_det,$params_tipos,...$params_valores);
mysqli_stmt_execute($stmt_det);
$cobros_detalle = mysqli_fetch_all(mysqli_stmt_get_result($stmt_det),MYSQLI_ASSOC);
mysqli_stmt_close($stmt_det);

// ── AÑOS DISPONIBLES ─────────────────────────────────────────────────
$res_anios = mysqli_query($conexion,"SELECT DISTINCT YEAR(fecha_cobro) AS anio FROM cobros ORDER BY anio DESC");
$anios_disponibles = [];
while ($fila = mysqli_fetch_assoc($res_anios)) $anios_disponibles[] = (int)$fila['anio'];
if (empty($anios_disponibles)) $anios_disponibles[] = $anio_actual;

// ── EXPORTAR CSV ─────────────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export']==='csv') {
    $nombre = 'cobros_mes_'.$anio_filtro.'_'.str_pad($mes_filtro,2,'0',STR_PAD_LEFT).'.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$nombre.'"');
    $out = fopen('php://output','w');
    fprintf($out,chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out,['Fecha','Cliente','Teléfono','Plan','Periodo inicio','Periodo fin','Método','Monto','Cajero']);
    foreach ($cobros_detalle as $d)
        fputcsv($out,[$d['fecha_cobro'],$d['nombre_cliente'],$d['telefono_cliente']??'',$d['nombre_plan'],
                      $d['periodo_inicio'],$d['periodo_fin'],$d['metodo_pago'],
                      number_format((float)$d['monto'],2,'.',''),$d['usuario']]);
    fputcsv($out,[]);
    fputcsv($out,['','','','','','TOTAL',number_format((float)$resumen['total'],2,'.',''),'']);
    fclose($out); exit();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Cobros por Mes - Mi Gimnasio</title>
    <link rel="stylesheet" href="../../recursos/estilo/style.css">
    <link rel="stylesheet" href="../../recursos/estilo/dashboard.css">
    <style>
        body { background: #f0f2f5; }

        /* ── CAJA FILTROS ── */
        .caja-filtros {
            background: #fff;
            border-radius: 10px;
            padding: 18px 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            margin-bottom: 20px;
            display: flex;
            flex-direction: row;
            align-items: flex-end;
            gap: 15px;
            flex-wrap: nowrap;
            box-sizing: border-box;
        }

        .caja-filtros .cf-grupo {
            display: flex;
            flex-direction: column;
            gap: 6px;
            flex-shrink: 0;
        }

        .caja-filtros .cf-grupo.cf-largo {
            flex: 1 1 auto;
            flex-shrink: 1;
            min-width: 0;
        }

        .caja-filtros label {
            font-size: 13px;
            font-weight: 600;
            color: #444;
            white-space: nowrap;
            display: block;
        }

        .caja-filtros select {
            height: 40px;
            padding: 0 12px;
            border: 1px solid #e0e0e0;
            border-radius: 5px;
            font-size: 14px;
            color: #1a1a2e;
            background: #fafafa;
            box-sizing: border-box;
            width: 130px;
        }

        .caja-filtros input[type="text"] {
            height: 40px;
            padding: 0 12px;
            border: 1px solid #e0e0e0;
            border-radius: 5px;
            font-size: 14px;
            color: #1a1a2e;
            background: #fafafa;
            box-sizing: border-box;
            width: 100%;
        }

        .caja-filtros input[type="text"]:focus,
        .caja-filtros select:focus {
            outline: none;
            border-color: #17a2b8;
            background: #fff;
        }

        /* ── BOTONES ── */
        .btn-rep {
            height: 40px;
            padding: 0 22px;
            border: none;
            border-radius: 5px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            white-space: nowrap;
            text-decoration: none;
            flex-shrink: 0;
            width: auto;
        }

        .btn-rep-buscar { background: #17a2b8; color: #fff; }
        .btn-rep-buscar:hover { background: #148a9c; }
        .btn-rep-pdf    { background: #e63946; color: #fff; }
        .btn-rep-pdf:hover { background: #c62a36; }

        /* ── TARJETAS RESUMEN ── */
        .grilla-cards {
            display: flex;
            gap: 14px;
            margin-bottom: 22px;
        }

        .r-card {
            flex: 1;
            background: #fff;
            border-radius: 10px;
            padding: 18px 20px;
            box-shadow: 0 1px 5px rgba(0,0,0,0.08);
            border-left: 4px solid #ddd;
        }

        .r-card .rc-label {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .6px;
            color: #888;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .r-card .rc-valor {
            font-size: 22px;
            font-weight: 800;
            color: #1a1a2e;
            line-height: 1;
        }

        .r-card.c-verde  { border-left-color: #28a745; }
        .r-card.c-morado { border-left-color: #6f42c1; }
        .r-card.c-azul   { border-left-color: #2f6fed; }
        .r-card.c-ambar  { border-left-color: #f4a800; }
        .r-card.c-cyan   { border-left-color: #17a2b8; }

        /* ── RANKING POR PLAN ── */
        .bloque-ranking {
            background: #fff;
            border-radius: 8px;
            padding: 18px 20px;
            margin-bottom: 22px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.08);
        }

        .bloque-ranking h3 {
            margin: 0 0 14px;
            font-size: 14px;
            font-weight: 700;
            color: #1a1a2e;
        }

        .rk-fila {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 7px 0;
            border-bottom: 1px solid #f0f0f0;
            font-size: 13px;
        }

        .rk-fila:last-child { border-bottom: none; }
        .rk-nombre   { flex: 1; font-weight: 700; }
        .rk-cantidad { color: #888; min-width: 65px; }
        .rk-barra    { flex: 2; height: 6px; background: #e8edf8; border-radius: 3px; overflow: hidden; }
        .rk-relleno  { height: 100%; background: #17a2b8; border-radius: 3px; }
        .rk-total    { font-weight: 800; color: #17a2b8; min-width: 110px; text-align: right; }

        /* ── BLOQUE TABLA (fondo blanco con borde redondeado) ── */
        .bloque-tabla {
            background: #fff;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.08);
        }

        .bloque-tabla h2 {
            font-size: 17px;
            font-weight: 800;
            color: #1a1a2e;
            margin: 0 0 4px;
        }

        .subtitulo-tabla {
            font-size: 13px;
            color: #888;
            font-style: italic;
            margin-bottom: 16px;
        }

        /* ── TABLA (header cyan igual a imagen) ── */
        .t-cobros {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        .t-cobros thead tr {
            background: #e63946;
        }

        .t-cobros thead th {
            padding: 12px 16px;
            text-align: left;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .5px;
            white-space: nowrap;
            border: none;
            color: #ffffff !important;
        }

        .t-cobros tbody tr {
            border-bottom: 1px solid #f2f4f8;
            transition: background .1s;
        }

        .t-cobros tbody tr:hover { background: #f8fbff; }

        .t-cobros tbody td {
            padding: 12px 16px;
            color: #1a1a2e;
            vertical-align: middle;
            border: none;
        }

        .t-cobros tfoot td {
            padding: 12px 16px;
            font-weight: 800;
            background: #f4f6fb;
            border-top: 2px solid #e0e4ef;
            color: #1a1a2e;
        }

        /* ── BADGES ── */
        .badge-plan {
            background: #2f6fed;
            color: #fff;
            padding: 3px 10px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 700;
        }

        .badge-met {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }

        .b-efectivo      { background: #d4edda; color: #155724; }
        .b-tarjeta       { background: #d1ecf1; color: #0c5460; }
        .b-transferencia { background: #fff3cd; color: #856404; }

        /* ── PAGINACIÓN ── */
        .pag-wrap {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 14px 0 0;
            font-size: 13px;
            color: #666;
        }

        .pag-lista { display: flex; list-style: none; margin: 0; padding: 0; gap: 4px; }

        .pag-lista li a,
        .pag-lista li span {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 6px;
            border: 1px solid #ddd;
            font-size: 13px;
            color: #333;
            text-decoration: none;
            background: #fff;
            cursor: pointer;
        }

        .pag-lista li a:hover           { background: #fdecea; border-color: #e63946; color: #e63946; }
        .pag-lista li.pag-act span      { background: #e63946; color: #fff; border-color: #e63946; font-weight: 700; }
        .pag-lista li.pag-dis span      { color: #bbb; background: #f9f9f9; cursor: default; }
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
            <li class="menu-item abierto">
                <a href="#" class="submenu-toggle">
                    <span class="menu-label"><i data-lucide="trending-up"></i> Reportes</span>
                    <span class="flecha">▾</span>
                </a>
                <ul class="submenu">
                    <li><a href="balance_pendiente.php"><i data-lucide="wallet"></i> Balance Pendiente</a></li>
                    <li><a href="clientes.php"><i data-lucide="users"></i> Clientes</a></li>
                    <li><a href="membresias.php"><i data-lucide="tag"></i> Membresías</a></li>
                    <li><a href="cobros_fecha.php"><i data-lucide="credit-card"></i> Cobros por Fecha</a></li>
                    <li><a href="ventas_fecha.php"><i data-lucide="shopping-cart"></i> Ventas por Fecha</a></li>
                    <li><a href="compras_fecha.php"><i data-lucide="package"></i> Compras por Fecha</a></li>
                    <li><a href="cargos_pendientes.php"><i data-lucide="circle-alert"></i> Cargos Pendientes</a></li>
                    <li><a href="cobros_mes.php" class="activo"><i data-lucide="chart-no-axes-combined"></i> Cobros por Mes</a></li>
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

        <!-- TOPBAR -->
        <div class="topbar">
            <h1>📊 Reporte de Cobros por Mes</h1>
            <div class="usuario-info">
                Usuario: <strong><?php echo htmlspecialchars($_SESSION['usuario']); ?></strong>
            </div>
        </div>

        <!-- ── CAJA DE FILTROS (misma fila que ventas_fecha) ─────────── -->
        <form method="GET" class="caja-filtros">

            <div class="cf-grupo">
                <label>Mes:</label>
                <select name="mes">
                    <?php foreach ($meses_nombres as $n => $nombre): ?>
                        <option value="<?php echo $n; ?>" <?php echo $n===$mes_filtro?'selected':''; ?>>
                            <?php echo $nombre; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="cf-grupo">
                <label>Año:</label>
                <select name="anio">
                    <?php foreach ($anios_disponibles as $ay): ?>
                        <option value="<?php echo $ay; ?>" <?php echo $ay===$anio_filtro?'selected':''; ?>>
                            <?php echo $ay; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="cf-grupo cf-largo">
                <label>Valor a buscar:</label>
                <input type="text" name="buscar" id="inputBuscar"
                       placeholder="Buscar cliente, teléfono o plan..."
                       value="<?php echo htmlspecialchars($busqueda); ?>"
                       autocomplete="off">
            </div>

            <button type="submit" class="btn-rep btn-rep-buscar">🔍 Buscar</button>

            <a href="cobros_mes_pdf.php?mes=<?php echo $mes_filtro; ?>&anio=<?php echo $anio_filtro;
               echo $busqueda!==''?'&buscar='.urlencode($busqueda):''; ?>"
               class="btn-rep btn-rep-pdf" target="_blank">
                🖨️ Imprimir PDF
            </a>

        </form>

        <!-- ── 5 TARJETAS (idénticas a ventas_fecha en color y tamaño) ── -->
        <div class="grilla-cards">
            <div class="r-card c-verde">
                <div class="rc-label">🔥 Total cobrado</div>
                <div class="rc-valor">RD$ <?php echo number_format((float)$resumen['total'],2); ?></div>
            </div>
            <div class="r-card c-morado">
                <div class="rc-label">🧾 Transacciones</div>
                <div class="rc-valor"><?php echo (int)$resumen['cantidad']; ?></div>
            </div>
            <div class="r-card c-azul">
                <div class="rc-label">💵 Efectivo</div>
                <div class="rc-valor">RD$ <?php echo number_format((float)$resumen['total_efectivo'],2); ?></div>
            </div>
            <div class="r-card c-ambar">
                <div class="rc-label">💳 Tarjeta</div>
                <div class="rc-valor">RD$ <?php echo number_format((float)$resumen['total_tarjeta'],2); ?></div>
            </div>
            <div class="r-card c-cyan">
                <div class="rc-label">🏦 Transferencia</div>
                <div class="rc-valor">RD$ <?php echo number_format((float)$resumen['total_transferencia'],2); ?></div>
            </div>
        </div>

        <!-- ── RANKING POR PLAN ─────────────────────────────────────── -->
        <div id="bloquePrincipal">
        <?php if (!empty($cobros_por_plan)):
            $max_plan = max(array_column($cobros_por_plan,'total'));
            if ($max_plan<=0) $max_plan=1; ?>
        <div class="bloque-ranking">
            <h3>📊 Recaudación por plan — <?php echo $meses_nombres[$mes_filtro].' '.$anio_filtro; ?></h3>
            <?php foreach ($cobros_por_plan as $cp): ?>
            <div class="rk-fila">
                <span class="rk-nombre"><?php echo htmlspecialchars($cp['nombre_plan']); ?></span>
                <span class="rk-cantidad"><?php echo (int)$cp['cantidad']; ?> cobro<?php echo (int)$cp['cantidad']!==1?'s':''; ?></span>
                <div class="rk-barra"><div class="rk-relleno" style="width:<?php echo round(($cp['total']/$max_plan)*100); ?>%;"></div></div>
                <span class="rk-total">RD$ <?php echo number_format((float)$cp['total'],2); ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- ── TABLA PRINCIPAL ──────────────────────────────────────── -->
        <div class="bloque-tabla">

            <h2>≡ Listado de Cobros</h2>
            <p class="subtitulo-tabla">
                Mostrando
                <?php
                $total_det = count($cobros_detalle);
                if ($total_det > 10) echo '10 de <strong>'.$total_det.'</strong>';
                else echo '<strong>'.$total_det.'</strong>';
                ?>
                registro<?php echo $total_det!==1?'s':''; ?> encontrado<?php echo $total_det!==1?'s':''; ?>
            </p>

            <?php if (empty($cobros_detalle)): ?>
                <p style="text-align:center;padding:30px;color:#888;">
                    No hay cobros registrados para <?php echo $meses_nombres[$mes_filtro].' '.$anio_filtro; ?>.
                </p>
            <?php else: ?>

            <table class="t-cobros">
                <thead>
                    <tr>
                        <th>Fecha cobro</th>
                        <th>Cliente</th>
                        <th>Plan</th>
                        <th>Periodo</th>
                        <th>Tipo pago</th>
                        <th>Monto</th>
                        <th>Cajero</th>
                    </tr>
                </thead>
                <tbody id="tbodyCobros">
                    <?php foreach ($cobros_detalle as $d):
                        $cm = 'b-tarjeta';
                        if ($d['metodo_pago']==='Efectivo')       $cm='b-efectivo';
                        elseif($d['metodo_pago']==='Transferencia') $cm='b-transferencia';
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($d['fecha_cobro']); ?></td>
                        <td><strong><?php echo htmlspecialchars($d['nombre_cliente']); ?></strong></td>
                        <td><span class="badge-plan"><?php echo htmlspecialchars(strtoupper($d['nombre_plan'])); ?></span></td>
                        <td style="white-space:nowrap;">
                            <?php echo htmlspecialchars($d['periodo_inicio']); ?> →
                            <?php echo htmlspecialchars($d['periodo_fin']); ?>
                        </td>
                        <td><?php echo htmlspecialchars($d['metodo_pago']); ?></td>
                        <td><strong>RD$ <?php echo number_format((float)$d['monto'],2); ?></strong></td>
                        <td><?php echo htmlspecialchars($d['usuario']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="5" style="text-align:right;">TOTAL DEL MES</td>
                        <td><strong style="font-size:15px;">RD$ <?php echo number_format((float)$resumen['total'],2); ?></strong></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>

            <div class="pag-wrap">
                <div id="infoPagina"></div>
                <ul class="pag-lista" id="paginacionTabla"></ul>
            </div>

            <?php endif; ?>
        </div>

        </div><!-- /bloquePrincipal -->

    </main>
</div>

<script src="../../recursos/scripts/dashboard.js"></script>
<script>
// ── BÚSQUEDA AUTOMÁTICA CON FETCH (sin recargar página) ──
(function() {
    var input  = document.getElementById('inputBuscar');
    var form   = input ? input.closest('form') : null;
    var bloque = document.getElementById('bloquePrincipal');
    var timer  = null;
    if (!input || !form) return;

    function buscarAJAX() {
        var params = new URLSearchParams(new FormData(form)).toString();
        var url    = window.location.pathname + '?' + params;
        window.history.replaceState(null, '', url);

        fetch(url)
            .then(function(r) { return r.text(); })
            .then(function(html) {
                var doc      = new DOMParser().parseFromString(html, 'text/html');
                var nuevo    = doc.getElementById('bloquePrincipal');
                if (nuevo && bloque) {
                    bloque.innerHTML = nuevo.innerHTML;
                    // Re-inicializar paginación
                    initPaginacion();
                }
            })
            .catch(function(e) { console.error(e); });
    }

    input.addEventListener('input', function() {
        clearTimeout(timer);
        timer = setTimeout(buscarAJAX, 400);
    });

    // Cambio de mes/año también actualiza sin recargar
    form.querySelectorAll('select').forEach(function(sel) {
        sel.addEventListener('change', buscarAJAX);
    });

    form.addEventListener('submit', function(e) {
        e.preventDefault();
        buscarAJAX();
    });
})();

// ── PAGINACIÓN ──
function initPaginacion() {
    var tbody2        = document.getElementById('tbodyCobros');
    var todasLasFilas = tbody2 ? Array.from(tbody2.querySelectorAll('tr')) : [];
    var FILAS_POR_PAG = 10;
    var paginaActual  = 1;

    function renderPagina(p) {
        if (!todasLasFilas.length) return;
        paginaActual = p;
        var total     = todasLasFilas.length;
        var totalPags = Math.max(1, Math.ceil(total / FILAS_POR_PAG));
        if (paginaActual < 1) paginaActual = 1;
        if (paginaActual > totalPags) paginaActual = totalPags;
        var ini = (paginaActual-1)*FILAS_POR_PAG, fin = ini+FILAS_POR_PAG;
        todasLasFilas.forEach(function(f,i) { f.style.display = (i>=ini&&i<fin)?'':'none'; });

        var info = document.getElementById('infoPagina');
        if (info) info.textContent = 'Página '+paginaActual+' de '+totalPags+' ('+total+' registros en total)';

        var ul = document.getElementById('paginacionTabla');
        if (!ul) return;
        ul.innerHTML = '';

        var lp = document.createElement('li');
        if (paginaActual>1) { lp.innerHTML='<a href="#" onclick="pag('+(paginaActual-1)+');return false;">‹ Anterior</a>'; }
        else { lp.className='pag-dis'; lp.innerHTML='<span>‹ Anterior</span>'; }
        ul.appendChild(lp);

        var la = document.createElement('li'); la.className='pag-act';
        la.innerHTML='<span>'+paginaActual+'</span>'; ul.appendChild(la);

        var ln = document.createElement('li');
        if (paginaActual<totalPags) { ln.innerHTML='<a href="#" onclick="pag('+(paginaActual+1)+');return false;">Siguiente ›</a>'; }
        else { ln.className='pag-dis'; ln.innerHTML='<span>Siguiente ›</span>'; }
        ul.appendChild(ln);
    }

    // Exponer globalmente para los onclick
    window.pag = function(p) { renderPagina(p); };

    if (todasLasFilas.length) renderPagina(1);
}

initPaginacion();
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